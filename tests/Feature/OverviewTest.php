<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The overview page with a pretend engine: no test reaches a real engine.
 */
class OverviewTest extends TestCase
{
    use RefreshDatabase;

    private const ENGINE = 'http://engine.test';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('trading.engine.url', self::ENGINE);
        $this->actingAs(User::factory()->create());
    }

    /**
     * Answers of a running engine; $risk replaces parts of the /risk answer.
     *
     * @param  array<string, mixed>  $risk
     */
    private function fakeEngine(array $risk = []): void
    {
        $instance = fn (string $id, string $status) => ['id' => $id, 'status' => $status];

        Http::fake([
            self::ENGINE.'/feed' => Http::response(['feed' => 'running', 'connected' => true]),
            self::ENGINE.'/prices' => Http::response(['prices' => [
                ['symbol' => 'BTC/USD', 'price' => 97412.5, 'quantity' => 0.0031, 'trade_id' => 7, 'exchange_timestamp_ms' => 1_766_000_000_000, 'timestamp_ms' => 1_766_000_000_050],
            ]]),
            self::ENGINE.'/risk' => Http::response([
                'orders_last_minute' => 2,
                'max_orders_per_minute' => 60,
                'daily_pnl' => -12.5,
                'max_daily_loss' => 500.0,
                'kill_switch' => ['engaged' => false, 'reason' => ''],
                ...$risk,
            ]),
            self::ENGINE.'/strategies' => Http::response([
                'kill_switch' => ['engaged' => false, 'reason' => ''],
                'instances' => [
                    $instance('ma-1h', 'running'),
                    $instance('ma-4h', 'running'),
                    $instance('bo-1d', 'stopped'),
                    $instance('bo-4h', 'created'),
                    $instance('broken', 'failed'),
                ],
            ]),
            self::ENGINE.'/metrics' => Http::response([
                'clock' => ['enabled' => true, 'synced' => true, 'offset_ms' => 1.25],
                'feed' => ['trades' => 12345],
            ]),
            self::ENGINE.'/account' => Http::response([
                'cash' => 98000.5,
                'equity' => 100000.25,
                'buying_power' => 196001.0,
                'currency' => 'USD',
                'status' => 'ACTIVE',
                'paper_budgets' => 90000.0,
                'manual_holdings' => 1500.0,
                'fits' => true,
                'account_number' => 'PA-not-shown',
            ]),
        ]);
    }

    public function test_the_paper_account_is_read_after_the_page_with_only_the_shown_fields()
    {
        $this->fakeEngine();

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->missing('account')
                ->loadDeferredProps(fn (Assert $reload) => $reload
                    ->where('account.reachable', true)
                    ->where('account.data', [
                        'cash' => 98000.5,
                        'equity' => 100000.25,
                        'buying_power' => 196001,
                        'currency' => 'USD',
                        'status' => 'ACTIVE',
                        'paper_budgets' => 90000,
                        'manual_holdings' => 1500,
                        'fits' => true,
                    ])));
    }

    public function test_the_polling_never_asks_alpaca_for_the_account()
    {
        $this->fakeEngine();

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->reloadOnly('overview', fn (Assert $reload) => $reload->missing('account'))
                ->reloadOnly('prices', fn (Assert $reload) => $reload->missing('account')));

        Http::assertNotSent(fn ($request) => $request->url() === self::ENGINE.'/account');
    }

    public function test_an_account_alpaca_cannot_answer_shows_why()
    {
        Http::fake([self::ENGINE.'/account' => Http::response(['error' => 'cannot ask the broker: timeout'], 503)]);
        $this->fakeEngine();

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->loadDeferredProps(fn (Assert $reload) => $reload
                    ->where('account.reachable', false)
                    ->where('account.error', 'The engine answered /account with 503: cannot ask the broker: timeout')));
    }

    public function test_an_engine_older_than_the_account_check_only_affects_the_account_card()
    {
        Http::fake([self::ENGINE.'/account' => Http::response(['error' => 'not found'], 404)]);
        $this->fakeEngine();

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('overview.reachable', true)
                ->loadDeferredProps(fn (Assert $reload) => $reload
                    ->where('account.reachable', false)
                    ->where('account.error', 'This engine has no account check yet: start it again from a new build.')));
    }

    public function test_it_shows_the_latest_prices_with_only_the_shown_fields()
    {
        $this->fakeEngine();

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('prices.reachable', true)
                ->where('prices.data', [
                    ['symbol' => 'BTC/USD', 'price' => 97412.5, 'quantity' => 0.0031, 'time_ms' => 1_766_000_000_000],
                ]));
    }

    public function test_an_engine_older_than_the_price_list_only_affects_the_prices_card()
    {
        // Registered first, so it wins over the /prices answer of fakeEngine().
        Http::fake([self::ENGINE.'/prices' => Http::response(['error' => 'not found'], 404)]);
        $this->fakeEngine();

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('overview.reachable', true)
                ->where('prices.reachable', false)
                ->where('prices.error', 'This engine has no price list yet: start it again from a new build.'));
    }

    public function test_the_prices_alone_can_be_asked_again()
    {
        $this->fakeEngine();

        $page = $this->get(route('dashboard'))->assertOk();

        $page->assertInertia(fn (Assert $page) => $page->reloadOnly('prices', fn (Assert $reload) => $reload
            ->where('prices.data.0.symbol', 'BTC/USD')
            ->missing('overview')));

        // 5 reads for the full page, then only /prices for the reload.
        Http::assertSentCount(6);
        Http::assertSent(fn ($request) => $request->url() === self::ENGINE.'/prices');
    }

    public function test_it_shows_a_running_engine()
    {
        $this->fakeEngine();

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('overview.reachable', true)
                ->where('overview.feed', ['running' => true, 'connected' => true, 'trades' => 12345])
                ->where('overview.kill_switch', ['engaged' => false, 'reason' => ''])
                ->where('overview.risk', [
                    'orders_last_minute' => 2,
                    'max_orders_per_minute' => 60,
                    'daily_pnl' => -12.5,
                    'max_daily_loss' => 500,
                ])
                ->where('overview.instances', ['total' => 5, 'running' => 2, 'stopped' => 2, 'failed' => 1])
                ->where('overview.clock', ['enabled' => true, 'synced' => true, 'offset_ms' => 1.25])
            );
    }

    public function test_it_shows_an_engaged_kill_switch_and_no_loss_limit()
    {
        $this->fakeEngine([
            'kill_switch' => ['engaged' => true, 'reason' => 'reconciliation: positions differ'],
            'max_daily_loss' => null,
        ]);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('overview.kill_switch', ['engaged' => true, 'reason' => 'reconciliation: positions differ'])
                ->where('overview.risk.max_daily_loss', null)
            );
    }

    public function test_it_says_so_when_the_engine_is_off()
    {
        Http::fake([self::ENGINE.'/*' => Http::failedConnection()]);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('overview.reachable', false)
                ->where('overview.error', 'The engine does not answer at '.self::ENGINE.'.')
                ->missing('overview.feed')
            );
    }

    public function test_it_says_so_when_the_engine_answers_with_an_error()
    {
        Http::fake([self::ENGINE.'/*' => Http::response(['error' => 'not ready'], 503)]);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('overview.reachable', false)
                ->where('overview.error', 'The engine answered /feed with 503: not ready')
            );
    }

    public function test_it_asks_the_engine_only_for_reading()
    {
        $this->fakeEngine();

        $this->get(route('dashboard'))->assertOk();

        Http::assertSentCount(5);
        Http::assertNotSent(fn ($request) => $request->method() !== 'GET');
    }
}
