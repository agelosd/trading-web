<?php

namespace App\History;

use Illuminate\Database\ConnectionInterface;

/**
 * Reads the engine's database (connection "trade", a read-only login): the instances' profit records, their runs and
 * their fills. Only plain PostgreSQL, no TimescaleDB functions.
 *
 * The columns read here are the contract with the engine's schema `trading`.
 */
class TradeHistory
{
    /**
     * Time ranges the pages offer: how far back, and how long one point of a curve is.
     */
    public const RANGES = [
        '1d' => ['label' => '1 day', 'span' => '1 day', 'bucket' => '5 minutes'],
        '1w' => ['label' => '1 week', 'span' => '7 days', 'bucket' => '1 hour'],
        '1m' => ['label' => '1 month', 'span' => '30 days', 'bucket' => '4 hours'],
        '3m' => ['label' => '3 months', 'span' => '90 days', 'bucket' => '12 hours'],
        '1y' => ['label' => '1 year', 'span' => '365 days', 'bucket' => '1 day'],
    ];

    public const DEFAULT_RANGE = '1m';

    public function __construct(private readonly ConnectionInterface $db) {}

    /**
     * Each instance's profit (realized + unrealized) over the range up to now: the last record in each period.
     * Dry runs and paper runs of one instance are separate curves.
     *
     * @return list<array{instance: string, simulated: bool, points: list<array{time: int, equity: float}>}>
     */
    public function profitCurves(string $range): array
    {
        $settings = self::RANGES[$range];

        $rows = $this->select(<<<'SQL'
            SELECT instance_id,
                   simulated,
                   extract(epoch FROM date_bin(?::interval, time, timestamptz '2000-01-01 00:00:00+00'))::bigint AS bucket,
                   (array_agg(realized_pnl + unrealized_pnl ORDER BY time DESC))[1] AS profit
            FROM trading.equity
            WHERE time > now() - ?::interval
            GROUP BY instance_id, simulated, bucket
            ORDER BY instance_id, simulated, bucket
            SQL, [$settings['bucket'], $settings['span']]);

        $curves = [];
        foreach ($rows as $row) {
            $key = $row['instance_id'].'|'.($row['simulated'] ? 'dry' : 'paper');
            $curves[$key] ??= ['instance' => (string) $row['instance_id'], 'simulated' => (bool) $row['simulated'], 'points' => []];
            $curves[$key]['points'][] = ['time' => (int) $row['bucket'], 'equity' => (float) $row['profit']];
        }

        return array_values($curves);
    }

    /**
     * The latest runs of every instance, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function runs(int $limit): array
    {
        $rows = $this->select(<<<'SQL'
            SELECT instance_id, type, mode, array_to_json(symbols) AS symbols, started_at, ended_at, failed, error
            FROM trading.instance_runs
            ORDER BY started_at DESC
            LIMIT ?
            SQL, [$limit]);

        return array_map(fn (array $row) => [
            'instance' => (string) $row['instance_id'],
            'type' => (string) $row['type'],
            'mode' => (string) $row['mode'],
            'symbols' => json_decode((string) $row['symbols'], true) ?? [],
            'started_at' => self::time($row['started_at']),
            'ended_at' => self::time($row['ended_at']),
            'failed' => $row['failed'] === null ? null : (bool) $row['failed'],
            'error' => (string) ($row['error'] ?? ''),
        ], $rows);
    }

    /**
     * Instance ids that have fills, for the filter.
     *
     * @return list<string>
     */
    public function fillInstances(): array
    {
        $rows = $this->select('SELECT DISTINCT instance_id FROM trading.fills ORDER BY instance_id');

        return array_map(fn (array $row) => (string) $row['instance_id'], $rows);
    }

    /**
     * The latest fills, newest first; optionally of one instance, and real ones only.
     *
     * @return list<array<string, mixed>>
     */
    public function fills(?string $instance, bool $realOnly, int $limit): array
    {
        $rows = $this->select(<<<'SQL'
            SELECT fill_time, instance_id, symbol, side, quantity, price, fee, simulated
            FROM trading.fills
            WHERE (?::text IS NULL OR instance_id = ?) AND (NOT ?::boolean OR NOT simulated)
            ORDER BY fill_time DESC, id DESC
            LIMIT ?
            SQL, [$instance, $instance, $realOnly ? 'true' : 'false', $limit]);

        return array_map(fn (array $row) => [
            'time' => self::time($row['fill_time']),
            'instance' => (string) $row['instance_id'],
            'symbol' => (string) $row['symbol'],
            'side' => (string) $row['side'],
            'quantity' => (float) $row['quantity'],
            'price' => (float) $row['price'],
            'fee' => (float) $row['fee'],
            'simulated' => (bool) $row['simulated'],
        ], $rows);
    }

    /**
     * @param  list<mixed>  $bindings
     * @return list<array<string, mixed>>
     */
    private function select(string $sql, array $bindings = []): array
    {
        return array_values(array_map(fn (mixed $row) => (array) $row, $this->db->select($sql, $bindings)));
    }

    private static function time(mixed $value): ?string
    {
        return $value === null ? null : date(DATE_ATOM, (int) strtotime((string) $value));
    }
}
