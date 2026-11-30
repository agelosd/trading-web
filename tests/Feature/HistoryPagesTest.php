<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ThrowawayTradeDatabase;
use Tests\TestCase;

/**
 * The History pages against a throwaway PostgreSQL database with the engine's tables.
 */
class HistoryPagesTest extends TestCase
{
    use RefreshDatabase;
    use ThrowawayTradeDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createThrowawayTradeDatabase();
        $this->actingAs(User::factory()->create());
    }

    protected function tearDown(): void
    {
        $this->dropThrowawayTradeDatabase();

        parent::tearDown();
    }

    /**
     * Two hours of 1-minute bars ending at 2026-09-30 01:59 UTC; the price rises by 1 each minute.
     */
    private function insertBars(string $symbol, float $start): void
    {
        $rows = [];
        for ($minute = 0; $minute < 120; $minute++) {
            $price = $start + $minute;
            $rows[] = [
                'symbol' => $symbol,
                'timeframe' => '1m',
                'time' => gmdate('Y-m-d H:i:sP', strtotime('2026-09-30 00:00:00 UTC') + $minute * 60),
                'open' => $price,
                'high' => $price + 0.5,
                'low' => $price - 0.5,
                'close' => $price + 1,
                'volume' => 2,
            ];
        }
        DB::connection('trade')->table('market.bars')->insert($rows);
        DB::connection('trade')->table('market.bars')->insert(['symbol' => $symbol, 'timeframe' => '1h'] + array_slice($rows[0], 2));
    }

    public function test_the_prices_page_builds_candles_from_the_minute_bars()
    {
        $this->insertBars('BTC/USD', 100);
        $this->insertBars('ETH/USD', 10);

        $this->get(route('history', ['range' => '1w']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('history/Prices')
                ->where('range', '1w')
                ->where('history.readable', true)
                ->where('history.data.symbols', ['BTC/USD', 'ETH/USD'])
                ->where('history.data.symbol', 'BTC/USD')
                ->has('history.data.candles', 2)
                ->where('history.data.candles.0', [
                    'time' => strtotime('2026-09-30 00:00:00 UTC'),
                    'open' => 100,
                    'high' => 159.5,
                    'low' => 99.5,
                    'close' => 160,
                    'volume' => 120,
                ])
                ->where('history.data.candles.1.close', 220)
            );
    }

    public function test_the_prices_page_takes_the_range_before_the_newest_bar_and_another_symbol()
    {
        $this->insertBars('ETH/USD', 10);

        $this->get(route('history', ['symbol' => 'ETH/USD', 'range' => '1d']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('history.data.symbol', 'ETH/USD')
                ->has('history.data.candles', 24)
                ->where('history.data.candles.23.close', 130)
            );

        $this->get(route('history', ['symbol' => 'NOPE/USD']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('history.data.symbol', 'ETH/USD')->where('range', '1m'));

        $this->get(route('history', ['range' => 'forever']))->assertSessionHasErrors('range');
    }

    public function test_the_prices_page_without_history()
    {
        $this->get(route('history'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('history.data.symbol', null)
                ->where('history.data.candles', [])
            );
    }

    public function test_the_instances_page_shows_profit_curves_and_runs()
    {
        $trade = DB::connection('trade');
        $trade->statement(<<<'SQL'
            INSERT INTO trading.equity (time, instance_id, realized_pnl, unrealized_pnl, simulated) VALUES
                (date_trunc('hour', now()) - interval '2 hours' + interval '10 minutes', 'ma-1h', 1, 1, false),
                (date_trunc('hour', now()) - interval '2 hours' + interval '50 minutes', 'ma-1h', 3, 2, false),
                (date_trunc('hour', now()) - interval '1 hours' + interval '5 minutes',  'ma-1h', 4, 0, false),
                (date_trunc('hour', now()) - interval '1 hours', 'ma-1h', -7, 0, true),
                (now() - interval '40 days', 'ma-1h', 99, 0, false)
            SQL);
        $trade->statement(<<<'SQL'
            INSERT INTO trading.instance_runs (instance_id, run_token, type, mode, symbols, started_at, ended_at, failed, error) VALUES
                ('ma-1h', 'a', 'MovingAverageCross', 'dry-run', ARRAY['BTC/USD'], now() - interval '3 days', now() - interval '2 days', false, NULL),
                ('ma-1h', 'b', 'MovingAverageCross', 'paper', ARRAY['BTC/USD'], now() - interval '1 day', NULL, NULL, NULL),
                ('bo-4h', 'c', 'Breakout', 'paper', ARRAY['BTC/USD', 'ETH/USD'], now() - interval '5 days', now() - interval '4 days', true, 'onStart threw')
            SQL);

        $this->get(route('history.instances', ['range' => '1w']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('history/Instances')
                ->has('history.data.curves', 2)
                ->where('history.data.curves.0.instance', 'ma-1h')
                ->where('history.data.curves.0.simulated', false)
                ->has('history.data.curves.0.points', 2)
                ->where('history.data.curves.0.points.0.equity', 5)
                ->where('history.data.curves.0.points.1.equity', 4)
                ->where('history.data.curves.1.simulated', true)
                ->has('history.data.runs', 3)
                ->where('history.data.runs.0.mode', 'paper')
                ->where('history.data.runs.0.ended_at', null)
                ->where('history.data.runs.2.symbols', ['BTC/USD', 'ETH/USD'])
                ->where('history.data.runs.2.failed', true)
                ->where('history.data.runs.2.error', 'onStart threw')
            );
    }

    public function test_the_fills_page_filters_by_instance_and_dry_runs()
    {
        $trade = DB::connection('trade');
        $fill = fn (string $instance, string $time, bool $simulated) => [
            'instance_id' => $instance,
            'client_order_id' => "{$instance}.x.1",
            'symbol' => 'BTC/USD',
            'side' => 'buy',
            'quantity' => 0.1,
            'price' => 60000,
            'fee' => 0.00025,
            'fill_time' => $time,
            'simulated' => $simulated,
        ];
        $trade->table('trading.fills')->insert([
            $fill('ma-1h', '2026-11-01 10:00:00+00', false),
            $fill('ma-1h', '2026-11-02 10:00:00+00', true),
            $fill('bo-4h', '2026-11-03 10:00:00+00', false),
        ]);

        $this->get(route('history.fills'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('history/Fills')
                ->where('history.data.instances', ['bo-4h', 'ma-1h'])
                ->has('history.data.fills', 3)
                ->where('history.data.fills.0.instance', 'bo-4h')
                ->where('history.data.fills.0.time', '2026-11-03T10:00:00+00:00')
            );

        $this->get(route('history.fills', ['instance' => 'ma-1h', 'real' => 1]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('instance', 'ma-1h')
                ->where('real', true)
                ->has('history.data.fills', 1)
                ->where('history.data.fills.0.simulated', false)
            );
    }

    public function test_the_pages_say_so_when_the_database_cannot_be_read()
    {
        $this->dropThrowawayTradeDatabase();
        config()->set('database.connections.trade.database', 'trade_web_test_missing');

        foreach (['history', 'history.instances', 'history.fills'] as $route) {
            $this->get(route($route))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('history.readable', false)
                    ->where('history.data', null)
                    ->where('history.error', fn (string $error) => str_contains($error, 'trade_web_test_missing'))
                );
        }
    }
}
