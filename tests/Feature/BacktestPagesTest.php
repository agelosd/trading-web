<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The backtest pages with small made-up result files in a throwaway folder.
 */
class BacktestPagesTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = sys_get_temp_dir().'/trading-web-backtests-'.uniqid();
        File::ensureDirectoryExists($this->root);
        config()->set('trading.backtest_results_path', $this->root);
        $this->actingAs(User::factory()->create());
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    /**
     * @return array<string, mixed>
     */
    private static function numbers(string $instance, float $returnPct, bool $ruined = false): array
    {
        return [
            'instance' => $instance,
            'type' => 'Breakout',
            'symbols' => ['BTC/USD'],
            'params' => ['entry' => 55, 'exit' => 20],
            'status' => 'stopped',
            'error' => '',
            'from' => '2025-09-30T00:00:00Z',
            'to' => '2026-09-30T00:00:00Z',
            'capital' => 10000.0,
            'net_profit' => $returnPct * 100,
            'return_pct' => $returnPct,
            'fees_paid' => 141.36,
            'max_drawdown_pct' => 14.4,
            'sharpe' => $ruined ? null : -0.56,
            'ruined' => $ruined,
            'round_trips' => 1,
            'win_rate_pct' => 0.0,
            'average_round_trip' => -927.02,
            'exposure_pct' => 22.5,
            'fills' => 2,
            'trades_replayed' => 2044448,
            'benchmark' => ['symbol' => 'BTC/USD', 'return_pct' => -26.86, 'max_drawdown_pct' => 53.8],
        ];
    }

    /**
     * Writes a run the way trading_backtest does; $equityRows hourly points per instance.
     *
     * @param  array<string, float>  $returns  instance => return in percent
     */
    private function writeRun(string $run, array $returns, int $equityRows = 5): void
    {
        $summary = [];
        foreach ($returns as $instance => $returnPct) {
            $numbers = self::numbers($instance, $returnPct, $returnPct < -100);
            $summary[] = $numbers;

            $folder = "{$this->root}/{$run}/{$instance}";
            File::ensureDirectoryExists($folder);
            File::put("{$folder}/report.json", json_encode($numbers + ['settings' => ['fees' => 'alpaca', 'data' => 'bars:1m']]));

            $equity = "time_utc,equity,profit,realized,unrealized\n";
            for ($hour = 0; $hour < $equityRows; $hour++) {
                $time = gmdate('Y-m-d\TH:i:s\Z', 1759190400 + $hour * 3600);
                $equity .= "{$time},".(10000 + $hour).",{$hour},0,{$hour}\n";
            }
            File::put("{$folder}/equity.csv", $equity);
            File::put("{$folder}/fills.csv", "time_utc,client_order_id,symbol,side,quantity,price,fee,fee_usd\n2026-01-14T00:00:00Z,{$instance}.1,BTC/USD,buy,0.1,95407.06,0.00025,23.85\n2026-01-26T00:00:00Z,{$instance}.2,BTC/USD,sell,0.09975,86569.16,21.59,21.59\n");
            File::put("{$folder}/round_trips.csv", "symbol,direction,opened_utc,closed_utc,quantity,entry_price,exit_price,profit\nBTC/USD,long,2026-01-14T00:00:00Z,2026-01-26T00:00:00Z,0.1,95407.06,86569.16,-927.02\n");
        }
        File::put("{$this->root}/{$run}/summary.json", json_encode($summary));
    }

    public function test_the_list_shows_every_run()
    {
        $this->writeRun('btc-12m', ['bo-1d' => -8.5, 'ma-1h' => -87.9]);
        File::ensureDirectoryExists("{$this->root}/not-a-run");

        $this->get(route('backtests'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('backtests/Index')
                ->has('runs', 1)
                ->where('runs.0.name', 'btc-12m')
                ->where('runs.0.instances', 2)
                ->where('runs.0.best_return_pct', -8.5)
                ->where('runs.0.benchmark_return_pct', -26.86)
            );
    }

    public function test_the_list_is_empty_without_a_results_folder()
    {
        config()->set('trading.backtest_results_path', $this->root.'/missing');

        $this->get(route('backtests'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('runs', 0));
    }

    public function test_a_run_page_shows_numbers_settings_and_thinned_curves()
    {
        $this->writeRun('btc-12m', ['bo-1d' => -8.5, 'ma-15m' => -295.0], 1200);

        $this->get(route('backtest', ['run' => 'btc-12m']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('backtests/Show')
                ->where('run.name', 'btc-12m')
                ->where('run.settings', ['fees' => 'alpaca', 'data' => 'bars:1m'])
                ->has('run.instances', 2)
                ->where('run.instances.1.ruined', true)
                ->where('run.instances.1.sharpe', null)
                ->missing('run.instances.0.trades_replayed')
                ->has('run.curves', 2)
                ->has('run.curves.0.points', 401)
                ->where('run.curves.0.points.0', ['time' => 1759190400, 'equity' => 10000])
                ->where('run.curves.0.points.399.equity', 11197)
                ->where('run.curves.0.points.400.equity', 11199)
            );
    }

    public function test_an_instance_page_shows_curve_round_trips_and_fills()
    {
        $this->writeRun('btc-12m', ['bo-1d' => -8.5]);

        $this->get(route('backtest.instance', ['run' => 'btc-12m', 'instance' => 'bo-1d']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('backtests/Instance')
                ->where('result.report.instance', 'bo-1d')
                ->where('result.report.params', ['entry' => 55, 'exit' => 20])
                ->has('result.equity', 5)
                ->where('result.round_trips.0.profit', -927.02)
                ->has('result.fills', 2)
                ->where('result.fills.1.side', 'sell')
            );
    }

    public function test_unknown_runs_and_instances_are_not_found()
    {
        $this->writeRun('btc-12m', ['bo-1d' => -8.5]);

        $this->get(route('backtest', ['run' => 'nope']))->assertNotFound();
        $this->get(route('backtest.instance', ['run' => 'btc-12m', 'instance' => 'nope']))->assertNotFound();
        $this->get('/backtests/..')->assertNotFound();
        $this->get('/backtests/btc-12m/..')->assertNotFound();
        $this->get('/backtests/%2E%2E/btc-12m')->assertNotFound();
    }
}
