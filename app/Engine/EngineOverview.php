<?php

namespace App\Engine;

/**
 * The overview page's picture of the engine: is it up, is the feed live, is the kill switch on, how close
 * are the risk limits, and how many strategy instances run.
 */
class EngineOverview
{
    public function __construct(private readonly EngineClient $engine) {}

    /**
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        $checkedAt = now()->toIso8601String();

        try {
            $feed = $this->engine->get('/feed');
            $risk = $this->engine->get('/risk');
            $strategies = $this->engine->get('/strategies');
            $metrics = $this->engine->get('/metrics');
        } catch (EngineUnavailable|EngineNotFound $exception) {
            return ['reachable' => false, 'error' => $exception->getMessage(), 'checked_at' => $checkedAt];
        }

        $instances = data_get($strategies, 'instances', []);
        $statuses = is_array($instances) ? array_count_values(array_map('strval', array_column($instances, 'status'))) : [];

        return [
            'reachable' => true,
            'error' => null,
            'checked_at' => $checkedAt,
            'feed' => [
                'running' => data_get($feed, 'feed') === 'running',
                'connected' => (bool) data_get($feed, 'connected', false),
                'trades' => data_get($metrics, 'feed.trades'),
            ],
            'kill_switch' => [
                'engaged' => (bool) data_get($risk, 'kill_switch.engaged', false),
                'reason' => (string) data_get($risk, 'kill_switch.reason', ''),
            ],
            'risk' => [
                'orders_last_minute' => data_get($risk, 'orders_last_minute'),
                'max_orders_per_minute' => data_get($risk, 'max_orders_per_minute'),
                'daily_pnl' => data_get($risk, 'daily_pnl'),
                'max_daily_loss' => data_get($risk, 'max_daily_loss'),
            ],
            'instances' => [
                'total' => array_sum($statuses),
                'running' => $statuses['running'] ?? 0,
                'stopped' => ($statuses['stopped'] ?? 0) + ($statuses['created'] ?? 0),
                'failed' => $statuses['failed'] ?? 0,
            ],
            'clock' => [
                'enabled' => (bool) data_get($metrics, 'clock.enabled', false),
                'synced' => (bool) data_get($metrics, 'clock.synced', false),
                'offset_ms' => data_get($metrics, 'clock.offset_ms'),
            ],
        ];
    }
}
