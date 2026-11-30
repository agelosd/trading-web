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
        Http::preventStrayRequests();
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
        ]);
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

        Http::assertSentCount(4);
        Http::assertNotSent(fn ($request) => $request->method() !== 'GET');
    }
}
