<?php

namespace App\Protection;

use App\Strategy\StrategyReader;
use App\Strategy\WeekState;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Reads the protection of the weekly strategy from the engine's database (connection "trade", a read-only login): its
 * limits, how far each version is away from being stopped, and everything that has happened. The engine creates the tables;
 * the columns read here are the contract with it. Which numbers are allowed only the engine itself knows (EngineReader).
 *
 * A version trades with a pool of money (trading.pools), and it is the pool that has a value and that is stopped. The one in
 * charge trades with the pool that counts, and every version that only runs beside it with one of its own.
 *
 * The engine counts in dollars. Here everything is in euros: the money with which a pool begins is MONEY euros.
 *
 * @phpstan-type Stop array{at: CarbonImmutable, value: float, highest: float, largest_fall: float}
 * @phpstan-type Limits array{limits: array<string, float>, standards: array<string, float>}
 * @phpstan-type WishList array{monday: string, values: array<string, float|int>}
 * @phpstan-type Version array{name: string, valued_at: CarbonImmutable|null, value: float, highest: float, highest_at: CarbonImmutable, limits: array<string, float>, standards: array<string, float>, last_list: WishList|null, stop: Stop|null, open_positions: int}
 * @phpstan-type Change array{at: CarbonImmutable, what: string, version: string|null, limit: string|null, before: float|null, after: float|null, reason: string|null}
 */
class ProtectionReader
{
    /**
     * Euros of play money with which every pool begins. The limits are parts of this amount.
     */
    public const MONEY = StrategyReader::MONEY;

    /**
     * The engine decides by the middle one of so many values.
     */
    private const VALUES = 3;

    /**
     * So many lines of a list, the newest ones.
     */
    private const SHOWN = 100;

    public function __construct(private readonly ConnectionInterface $db) {}

    /**
     * Everything the page shows, or null as long as the engine has not created its tables.
     *
     * @return array<string, mixed>|null
     */
    public function page(CarbonImmutable $now): ?array
    {
        if (! $this->isThere()) {
            return null;
        }
        $limits = $this->limits();

        return [
            'checked_at' => $now,
            'money' => self::MONEY,
            'kill_switch' => $this->killSwitch(),
            ...$limits[''],
            'versions' => array_map(fn (array $row) => $this->version($row, $limits), $this->select('SELECT instance_id, pool, money, valued_at, array_to_json(last_values) AS last, highest, highest_at FROM trading.accounts JOIN trading.pools ON pools.name = pool ORDER BY accounts.opened_at, instance_id')),
            'refused' => $this->refused($now),
            'history' => $this->history(),
        ];
    }

    /**
     * What somebody has to look at, for the other pages.
     *
     * @return array{kill_switch: string|null, stopped: list<string>, refused: int}
     */
    public function notes(CarbonImmutable $now): array
    {
        if (! $this->isThere()) {
            return ['kill_switch' => null, 'stopped' => [], 'refused' => 0];
        }
        $killSwitch = $this->killSwitch();

        return [
            'kill_switch' => $killSwitch['engaged'] ? $killSwitch['reason'] : null,
            'stopped' => array_column($this->select('SELECT instance_id FROM trading.stops JOIN trading.accounts USING (pool) WHERE went_on_at IS NULL ORDER BY instance_id'), 'instance_id'),
            'refused' => $this->refused($now)['count'],
        ];
    }

    private function isThere(): bool
    {
        return (bool) $this->select("SELECT to_regclass('trading.pools') IS NOT NULL AS there")[0]['there'];
    }

    /**
     * @return array{engaged: bool, reason: string, since: CarbonImmutable|null}
     */
    private function killSwitch(): array
    {
        $row = $this->select('SELECT engaged, reason, changed_at FROM trading.kill_switch ORDER BY id DESC LIMIT 1')[0] ?? null;

        return ['engaged' => (bool) ($row['engaged'] ?? false), 'reason' => (string) ($row['reason'] ?? ''), 'since' => self::moment($row['changed_at'] ?? null)];
    }

    /**
     * The newest value of every limit, and as "standards" the one that the engine has set by itself: that is always the first. The
     * limits for all versions together are under "".
     *
     * @return array<string, Limits>
     */
    private function limits(): array
    {
        $limits = ['' => ['limits' => [], 'standards' => []]];
        foreach ($this->select('SELECT DISTINCT ON (instance_id, name) instance_id, name, value, first_value(value) OVER (PARTITION BY instance_id, name ORDER BY id) AS standard FROM trading.limits ORDER BY instance_id, name, id DESC') as $row) {
            $version = (string) $row['instance_id'];
            $limits[$version] ??= ['limits' => [], 'standards' => []];
            $limits[$version]['limits'][(string) $row['name']] = (float) $row['value'];
            $limits[$version]['standards'][(string) $row['name']] = (float) $row['standard'];
        }

        return $limits;
    }

    /**
     * Its value is the one by which the engine decides: the middle one of the last three. Before there are three, the money at
     * the beginning takes the place of the missing ones.
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, Limits>  $limits
     * @return Version
     */
    private function version(array $row, array $limits): array
    {
        $name = (string) $row['instance_id'];
        $money = (float) $row['money'];
        $values = array_pad((array) json_decode((string) $row['last'], true), self::VALUES, $money);
        sort($values);
        $euros = fn (mixed $dollars) => round((float) $dollars / $money * self::MONEY, 2);

        $stop = $this->select('SELECT stopped_at, value, highest, largest_fall FROM trading.stops WHERE pool = ? AND went_on_at IS NULL', [$row['pool']])[0] ?? null;
        $open = $stop === null ? 0 : $this->select('SELECT count(*) AS open FROM (SELECT 1 FROM trading.fills WHERE instance_id = ? GROUP BY exchange, contract HAVING sum(contracts::numeric) <> 0) AS positions', [$name])[0]['open'];

        return [
            'name' => $name,
            'valued_at' => self::moment($row['valued_at']),
            'value' => $euros($values[intdiv(self::VALUES, 2)]),
            'highest' => $euros($row['highest']),
            'highest_at' => CarbonImmutable::parse((string) $row['highest_at']),
            ...($limits[$name] ?? ['limits' => [], 'standards' => []]),
            'last_list' => $this->lastList($name),
            'stop' => $stop === null ? null : ['at' => CarbonImmutable::parse((string) $stop['stopped_at']), 'value' => $euros($stop['value']), 'highest' => $euros($stop['highest']), 'largest_fall' => $euros($stop['largest_fall'])],
            'open_positions' => (int) $open,
        ];
    }

    /**
     * The newest wish list that the engine has accepted. Its numbers have the names of the limits with which they are compared.
     *
     * @return WishList|null
     */
    private function lastList(string $name): ?array
    {
        $row = $this->select('SELECT monday, max(abs(part)) AS largest, sum(abs(part)) AS together, count(*) FILTER (WHERE part <> 0) AS coins FROM trading.wishes WHERE instance_id = ? AND monday = (SELECT max(monday) FROM trading.wish_lists WHERE instance_id = ?) GROUP BY monday', [$name, $name])[0] ?? null;

        return $row === null ? null : ['monday' => (string) $row['monday'], 'values' => ['list_most_in_one_coin' => (float) $row['largest'], 'list_most_together' => (float) $row['together'], 'list_fewest_coins' => (int) $row['coins']]];
    }

    /**
     * The orders that were not traded because of a limit, since Monday 00:00 UTC. The newest are first.
     *
     * @return array{since: CarbonImmutable, count: int, orders: list<array<string, mixed>>}
     */
    private function refused(CarbonImmutable $now): array
    {
        $since = WeekState::monday($now);
        // The time goes to the database as a text with its zone. Laravel would leave the zone out, and the week would begin at another hour.
        $rows = $this->select('SELECT updated_at, instance_id, symbol, exchange, turn + 1 AS part, reason, count(*) OVER () AS together FROM trading.orders WHERE limit_reached AND updated_at >= ? ORDER BY updated_at DESC, instance_id, symbol LIMIT '.self::SHOWN, [$since->toIso8601ZuluString()]);

        return [
            'since' => $since,
            'count' => (int) ($rows[0]['together'] ?? 0),
            'orders' => array_map(fn (array $row) => [
                'at' => CarbonImmutable::parse((string) $row['updated_at']),
                'version' => (string) $row['instance_id'],
                'coin' => (string) $row['symbol'],
                'exchange' => (string) $row['exchange'],
                'part' => (int) $row['part'],
                'reason' => (string) $row['reason'],
            ], $rows),
        ];
    }

    /**
     * Everything that has been changed and has happened, the newest first. The value of a pool is in euros, the value of a
     * limit as the engine keeps it.
     *
     * @return list<Change>
     */
    private function history(): array
    {
        $rows = $this->select(<<<'SQL'
            SELECT changed_at AS at, 'limit' AS what, instance_id AS version, name AS limit, before, value AS after, NULL AS reason, id FROM trading.limits WHERE before IS NOT NULL
            UNION ALL
            SELECT changed_at, CASE WHEN engaged THEN 'engaged' ELSE 'released' END, NULL, NULL, NULL, NULL, reason, id FROM trading.kill_switch
            UNION ALL
            SELECT stopped_at, 'stopped', instance_id, NULL, stops.highest / money * ?, stops.value / money * ?, NULL, id FROM trading.stops JOIN trading.pools ON pools.name = pool JOIN trading.accounts USING (pool)
            UNION ALL
            SELECT went_on_at, 'went on', instance_id, NULL, NULL, NULL, NULL, id FROM trading.stops JOIN trading.accounts USING (pool) WHERE went_on_at IS NOT NULL
            ORDER BY at DESC, what, id DESC
            SQL.' LIMIT '.self::SHOWN, [self::MONEY, self::MONEY]);

        return array_map(fn (array $row) => [
            'at' => CarbonImmutable::parse((string) $row['at']),
            'what' => (string) $row['what'],
            'version' => $row['version'] === null ? null : (string) $row['version'],
            'limit' => $row['limit'] === null ? null : (string) $row['limit'],
            'before' => $row['before'] === null ? null : (float) $row['before'],
            'after' => $row['after'] === null ? null : (float) $row['after'],
            'reason' => $row['reason'] === null ? null : (string) $row['reason'],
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

    private static function moment(mixed $value): ?CarbonImmutable
    {
        return $value === null ? null : CarbonImmutable::parse((string) $value);
    }
}
