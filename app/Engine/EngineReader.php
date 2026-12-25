<?php

namespace App\Engine;

/**
 * Reads the engine's strategy instances, positions and orders, and keeps only the fields the pages show,
 * so a new field in the engine's answers never reaches the browser by accident.
 */
class EngineReader
{
    public function __construct(private readonly EngineClient $engine) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function instances(): array
    {
        $answer = $this->engine->get('/strategies');

        return array_map(self::instance(...), self::rows(data_get($answer, 'instances')));
    }

    /**
     * @return array<string, mixed>
     *
     * @throws EngineNotFound
     */
    public function instanceById(string $id): array
    {
        return self::instance($this->engine->get('/strategies/'.rawurlencode($id)));
    }

    /**
     * The engine's record of every symbol next to what the broker account holds.
     *
     * @return array{match: bool, positions: list<array<string, mixed>>}
     */
    public function positions(): array
    {
        $answer = $this->engine->get('/positions');

        $positions = array_map(fn (array $row) => [
            'symbol' => (string) data_get($row, 'symbol'),
            'engine' => data_get($row, 'engine'),
            'broker' => data_get($row, 'broker'),
            'broker_average_price' => data_get($row, 'broker_average_price'),
            'match' => (bool) data_get($row, 'match', false),
            'owners' => self::owners(data_get($row, 'owners')),
        ], self::rows(data_get($answer, 'positions')));

        return ['match' => (bool) data_get($answer, 'match', false), 'positions' => $positions];
    }

    /**
     * Newest orders first, as the engine lists them.
     *
     * @return list<array<string, mixed>>
     */
    public function orders(bool $openOnly, ?string $instance, int $limit): array
    {
        $query = ['limit' => $limit];
        if ($openOnly) {
            $query['open'] = 'true';
        }
        if ($instance !== null) {
            $query['instance'] = $instance;
        }

        $answer = $this->engine->get('/orders', $query);

        return array_map(fn (array $order) => [
            'client_order_id' => (string) data_get($order, 'client_order_id'),
            'instance' => (string) data_get($order, 'instance'),
            'symbol' => (string) data_get($order, 'symbol'),
            'side' => (string) data_get($order, 'side'),
            'type' => (string) data_get($order, 'type'),
            'qty' => data_get($order, 'qty'),
            'limit_price' => data_get($order, 'limit_price'),
            'status' => (string) data_get($order, 'status'),
            'filled_qty' => data_get($order, 'filled_qty'),
            'average_fill_price' => data_get($order, 'average_fill_price'),
            'reason' => (string) data_get($order, 'reason', ''),
            'updated_ms' => data_get($order, 'updated_ms'),
            'simulated' => (bool) data_get($order, 'simulated', false),
        ], self::rows(data_get($answer, 'orders')));
    }

    /**
     * The latest trade of every symbol the feed has seen, by symbol.
     *
     * @return list<array{symbol: string, price: mixed, quantity: mixed, time_ms: mixed}>
     *
     * @throws EngineUnavailable also when the engine is older than GET /prices (2026-12-19)
     */
    public function prices(): array
    {
        try {
            $answer = $this->engine->get('/prices');
        } catch (EngineNotFound) {
            throw new EngineUnavailable('This engine has no price list yet: start it again from a new build.');
        }

        return array_map(fn (array $tick) => [
            'symbol' => (string) data_get($tick, 'symbol'),
            'price' => data_get($tick, 'price'),
            'quantity' => data_get($tick, 'quantity'),
            'time_ms' => data_get($tick, 'exchange_timestamp_ms'),
        ], self::rows(data_get($answer, 'prices')));
    }

    /**
     * The paper account's money at the broker next to the budgets of the engine's paper instances. Each call is a
     * question to Alpaca, which limits questions per minute (shared with the orders): ask it on demand, not by polling.
     *
     * @return array<string, mixed>
     *
     * @throws EngineUnavailable also when the engine is older than GET /account (2026-12-20)
     */
    public function account(): array
    {
        try {
            $answer = $this->engine->get('/account');
        } catch (EngineNotFound) {
            throw new EngineUnavailable('This engine has no account check yet: start it again from a new build.');
        }

        return [
            'cash' => data_get($answer, 'cash'),
            'equity' => data_get($answer, 'equity'),
            'buying_power' => data_get($answer, 'buying_power'),
            'currency' => (string) data_get($answer, 'currency', ''),
            'status' => (string) data_get($answer, 'status', ''),
            'paper_budgets' => data_get($answer, 'paper_budgets'),
            'manual_holdings' => data_get($answer, 'manual_holdings'),
            'fits' => (bool) data_get($answer, 'fits', false),
        ];
    }

    /**
     * The limits of the weekly strategy that may be changed, and which numbers are allowed: those for all versions together,
     * and those of every version the engine runs.
     *
     * @return array{kill_switch: array{engaged: bool, reason: string}, limits: array<string, array<string, mixed>>, versions: array<string, array<string, array<string, mixed>>>}
     *
     * @throws EngineUnavailable also when the engine is older than GET /protection (2026-12-25)
     */
    public function protection(): array
    {
        try {
            $answer = $this->engine->get('/protection');
        } catch (EngineNotFound) {
            throw new EngineUnavailable('This engine has no protection yet: start it again from a new build.');
        }

        $versions = [];
        foreach (self::rows(data_get($answer, 'versions')) as $version) {
            $versions[(string) data_get($version, 'name')] = self::limits(data_get($version, 'limits'));
        }

        return [
            'kill_switch' => ['engaged' => (bool) data_get($answer, 'kill_switch.engaged', false), 'reason' => (string) data_get($answer, 'kill_switch.reason', '')],
            'limits' => self::limits(data_get($answer, 'limits')),
            'versions' => $versions,
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function limits(mixed $limits): array
    {
        $rules = [];
        foreach (is_array($limits) ? array_filter($limits, 'is_array') : [] as $name => $rule) {
            $rules[(string) $name] = [
                'standard' => data_get($rule, 'standard'),
                'smallest' => data_get($rule, 'smallest'),
                'largest' => data_get($rule, 'largest'),
                'whole' => (bool) data_get($rule, 'whole', false),
            ];
        }

        return $rules;
    }

    /**
     * @param  array<mixed>  $instance
     * @return array<string, mixed>
     */
    private static function instance(array $instance): array
    {
        $positions = array_map(fn (array $position) => [
            'symbol' => (string) data_get($position, 'symbol'),
            'quantity' => data_get($position, 'quantity'),
            'average_price' => data_get($position, 'average_price'),
            'realized_pnl' => data_get($position, 'realized_pnl'),
            'unrealized_pnl' => data_get($position, 'unrealized_pnl'),
        ], self::rows(data_get($instance, 'positions')));

        return [
            'id' => (string) data_get($instance, 'id'),
            'type' => (string) data_get($instance, 'type'),
            'symbols' => array_values(array_map('strval', (array) data_get($instance, 'symbols', []))),
            'mode' => (string) data_get($instance, 'mode'),
            'status' => (string) data_get($instance, 'status'),
            'error' => (string) data_get($instance, 'error', ''),
            'pnl' => [
                'realized' => data_get($instance, 'pnl.realized'),
                'unrealized' => data_get($instance, 'pnl.unrealized'),
                'today' => data_get($instance, 'pnl.today'),
            ],
            'money' => [
                'budget' => data_get($instance, 'money.budget'),
                'cash' => data_get($instance, 'money.cash'),
                'reserved' => data_get($instance, 'money.reserved'),
                'available' => data_get($instance, 'money.available'),
                'equity' => data_get($instance, 'money.equity'),
            ],
            'open_orders' => data_get($instance, 'open_orders'),
            'metrics' => [
                'trades' => data_get($instance, 'metrics.trades'),
                'bars' => data_get($instance, 'metrics.bars'),
                'orders_submitted' => data_get($instance, 'metrics.orders_submitted'),
                'orders_rejected' => data_get($instance, 'metrics.orders_rejected'),
                'fills' => data_get($instance, 'metrics.fills'),
                'late_trades' => data_get($instance, 'metrics.late_trades'),
            ],
            'positions' => $positions,
        ];
    }

    /**
     * The engine sends owners as {"instance id or manual": quantity}.
     *
     * @return list<array{owner: string, quantity: mixed}>
     */
    private static function owners(mixed $owners): array
    {
        if (! is_array($owners)) {
            return [];
        }

        $rows = [];
        foreach ($owners as $owner => $quantity) {
            $rows[] = ['owner' => (string) $owner, 'quantity' => $quantity];
        }

        return $rows;
    }

    /**
     * The array rows of a JSON list; anything else is skipped.
     *
     * @return list<array<mixed>>
     */
    private static function rows(mixed $list): array
    {
        return is_array($list) ? array_values(array_filter($list, 'is_array')) : [];
    }
}
