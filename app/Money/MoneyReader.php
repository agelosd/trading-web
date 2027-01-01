<?php

namespace App\Money;

use App\Strategy\StrategyReader;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Reads from the engine's database (connection "trade", a read-only login) whether money has to go from one broker to another
 * one. The engine decides that, and with play money it also moves it at once. The owner sees every such case at the top of every
 * page, because with real money it would be their work.
 *
 * Only the pool that counts matters here. A version that runs beside the one in charge has a pool of its own, which is only
 * calculated. The engine counts in dollars. Here everything is in euros: the money with which a pool begins is MONEY euros.
 *
 * @phpstan-type Transfer array{from: string, to: string, amount: float, reason: string, free: float, sent_at: CarbonImmutable, arrives_at: CarbonImmutable, needed: bool}
 */
class MoneyReader
{
    /**
     * Euros of play money with which the pool begins.
     */
    public const MONEY = StrategyReader::MONEY;

    /**
     * The part of this money that has to stay free at every broker (FreeMoney::kReserve in the engine).
     */
    private const LEAST_FREE = 0.12;

    /**
     * The name of the pool that counts (PoolTypes.hpp in the engine).
     */
    private const POOL = 'pool';

    /**
     * The engine sends play money in the same moment in which it is needed. The page still says for so many hours that it is needed.
     */
    private const NEEDED_FOR = 24;

    public function __construct(private readonly ConnectionInterface $db) {}

    /**
     * Everything that has not arrived yet, the newest first, and the brokers where nothing is free any more. For those the middle
     * one of the last three values counts, as for the engine: a single wrong price must not alarm anybody.
     *
     * @return array{least_free: float, transfers: list<Transfer>, nothing_free: list<string>}
     */
    public function alerts(CarbonImmutable $now): array
    {
        $found = ['least_free' => self::LEAST_FREE * self::MONEY, 'transfers' => [], 'nothing_free' => []];
        if (! $this->db->scalar("SELECT to_regclass('trading.transfers') IS NOT NULL")) {
            return $found;
        }
        // The time goes to the database as a text with its zone. Laravel would leave the zone out.
        $transfers = $this->db->select('SELECT sender, receiver, amount / money * ? AS amount, reason, free / money * ? AS free, sent_at, arrives_at FROM trading.transfers JOIN trading.pools ON pools.name = pool WHERE pool = ? AND sender IS NOT NULL AND arrives_at > ? ORDER BY sent_at DESC, id', [self::MONEY, self::MONEY, self::POOL, $now->toIso8601ZuluString()]);
        $brokers = $this->db->select(<<<'SQL'
            SELECT broker.key AS name
            FROM (SELECT brokers FROM trading.equity WHERE instance_id = ? AND brokers IS NOT NULL ORDER BY time DESC LIMIT 3) AS newest, jsonb_each(brokers) AS broker
            GROUP BY broker.key
            HAVING percentile_disc(0.5) WITHIN GROUP (ORDER BY (broker.value->>'free')::float8) < 0
            ORDER BY broker.key
            SQL, [self::POOL]);

        return [
            ...$found,
            'transfers' => array_values(array_map(fn (object $row) => self::transfer((array) $row, $now), $transfers)),
            'nothing_free' => array_column($brokers, 'name'),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return Transfer
     */
    private static function transfer(array $row, CarbonImmutable $now): array
    {
        $sent = CarbonImmutable::parse((string) $row['sent_at']);

        return [
            'from' => (string) $row['sender'],
            'to' => (string) $row['receiver'],
            'amount' => round((float) $row['amount'], 2),
            'reason' => (string) $row['reason'],
            'free' => round((float) $row['free'], 2),
            'sent_at' => $sent,
            'arrives_at' => CarbonImmutable::parse((string) $row['arrives_at']),
            'needed' => $sent->addHours(self::NEEDED_FOR)->isAfter($now),
        ];
    }
}
