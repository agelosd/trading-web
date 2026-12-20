<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The instances, positions and orders pages with a pretend engine: no test reaches a real engine.
 */
class EnginePagesTest extends TestCase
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
     * @return array<string, mixed>
     */
    private static function fakeInstance(string $id, string $status = 'running'): array
    {
        return [
            'id' => $id,
            'type' => 'MovingAverageCross',
            'symbols' => ['BTC/USD'],
            'mode' => 'paper',
            'status' => $status,
            'error' => $status === 'failed' ? 'onStart threw' : '',
            'metrics' => [
                'trades' => 100,
                'bars' => 10,
                'timers' => 3,
                'orders_submitted' => 4,
                'orders_rejected' => 1,
                'fills' => 3,
                'unknown_order_events' => 0,
                'late_trades' => 0,
            ],
            'positions' => [
                ['symbol' => 'BTC/USD', 'quantity' => 0.01, 'average_price' => 60000.0, 'realized_pnl' => 5.0, 'unrealized_pnl' => -1.5],
            ],
            'pnl' => ['realized' => 5.0, 'unrealized' => -1.5, 'today' => 3.5],
            'money' => ['budget' => 1000.0, 'cash' => 400.0, 'reserved' => 50.0, 'available' => 350.0, 'equity' => 998.5],
            'open_orders' => 1,
            'consumer' => ['name' => 'strategy.'.$id, 'queued' => 0],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function fakeOrder(string $id, string $instance, string $status): array
    {
        return [
            'client_order_id' => $id,
            'instance' => $instance,
            'number' => 7,
            'symbol' => 'BTC/USD',
            'side' => 'buy',
            'type' => 'limit',
            'qty' => 0.01,
            'limit_price' => 59000.0,
            'status' => $status,
            'filled_qty' => 0.0,
            'average_fill_price' => 0.0,
            'reason' => '',
            'broker_order_id' => 'abc-123',
            'updated_ms' => 1764500000000,
            'simulated' => false,
        ];
    }

    public function test_the_instances_page_lists_every_instance()
    {
        Http::fake([self::ENGINE.'/strategies' => Http::response([
            'kill_switch' => ['engaged' => false, 'reason' => ''],
            'instances' => [self::fakeInstance('ma-1h'), self::fakeInstance('broken', 'failed')],
        ])]);

        $this->get(route('instances'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('instances/Index')
                ->where('engine.reachable', true)
                ->has('engine.data', 2)
                ->where('engine.data.0.id', 'ma-1h')
                ->where('engine.data.0.pnl', ['realized' => 5, 'unrealized' => -1.5, 'today' => 3.5])
                ->where('engine.data.0.money', ['budget' => 1000, 'cash' => 400, 'reserved' => 50, 'available' => 350, 'equity' => 998.5])
                ->where('engine.data.0.positions.0.symbol', 'BTC/USD')
                ->where('engine.data.1.status', 'failed')
                ->where('engine.data.1.error', 'onStart threw')
                ->missing('engine.data.0.consumer')
            );
    }

    public function test_an_instance_page_shows_the_instance_and_its_orders()
    {
        Http::fake([
            self::ENGINE.'/strategies/ma-1h' => Http::response(self::fakeInstance('ma-1h')),
            self::ENGINE.'/orders*' => Http::response(['orders' => [self::fakeOrder('o-1', 'ma-1h', 'accepted')]]),
        ]);

        $this->get(route('instance', ['id' => 'ma-1h']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('instances/Show')
                ->where('id', 'ma-1h')
                ->where('engine.data.instance.metrics.orders_rejected', 1)
                ->where('engine.data.instance.money.available', 350)
                ->where('engine.data.orders.0.client_order_id', 'o-1')
                ->missing('engine.data.orders.0.broker_order_id')
            );

        Http::assertSent(fn (Request $request) => $request->url() === self::ENGINE.'/orders?limit=50&instance=ma-1h');
    }

    public function test_an_unknown_instance_is_not_found()
    {
        Http::fake([self::ENGINE.'/strategies/*' => Http::response(['error' => "no strategy instance 'nope'"], 404)]);

        $this->get(route('instance', ['id' => 'nope']))->assertNotFound();
    }

    public function test_the_positions_page_shows_engine_and_broker_side_by_side()
    {
        Http::fake([self::ENGINE.'/positions' => Http::response([
            'match' => false,
            'positions' => [
                ['symbol' => 'BTC/USD', 'engine' => 0.02, 'broker' => 0.03, 'broker_average_price' => 61000.0, 'match' => false, 'owners' => ['ma-1h' => 0.01, 'manual' => 0.01]],
            ],
        ])]);

        $this->get(route('positions'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Positions')
                ->where('engine.data.match', false)
                ->where('engine.data.positions.0.broker', 0.03)
                ->where('engine.data.positions.0.owners', [
                    ['owner' => 'ma-1h', 'quantity' => 0.01],
                    ['owner' => 'manual', 'quantity' => 0.01],
                ])
            );
    }

    public function test_the_positions_page_says_when_alpaca_cannot_be_asked()
    {
        Http::fake([self::ENGINE.'/positions' => Http::response(['error' => 'cannot ask the broker: timeout'], 503)]);

        $this->get(route('positions'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('engine.reachable', false)
                ->where('engine.error', 'The engine answered /positions with 503: cannot ask the broker: timeout')
            );
    }

    public function test_the_orders_page_shows_recent_or_open_orders()
    {
        Http::fake([self::ENGINE.'/orders*' => Http::response(['orders' => [
            self::fakeOrder('o-2', 'ma-1h', 'accepted'),
            self::fakeOrder('o-1', 'manual', 'filled'),
        ]])]);

        $this->get(route('orders'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Orders')
                ->where('open', false)
                ->has('engine.data', 2)
                ->where('engine.data.1.instance', 'manual')
            );

        $this->get(route('orders', ['open' => 1]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('open', true));

        Http::assertSent(fn (Request $request) => $request->url() === self::ENGINE.'/orders?limit=200');
        Http::assertSent(fn (Request $request) => $request->url() === self::ENGINE.'/orders?limit=200&open=true');
    }

    public function test_every_page_says_so_when_the_engine_is_off()
    {
        Http::fake([self::ENGINE.'/*' => Http::failedConnection()]);

        foreach (['instances', 'positions', 'orders'] as $page) {
            $this->get(route($page))
                ->assertOk()
                ->assertInertia(fn (Assert $inertia) => $inertia
                    ->where('engine.reachable', false)
                    ->where('engine.data', null)
                );
        }
    }

    public function test_the_pages_only_read_from_the_engine()
    {
        Http::fake([
            self::ENGINE.'/strategies*' => Http::response(['instances' => [self::fakeInstance('ma-1h')]]),
            self::ENGINE.'/positions' => Http::response(['match' => true, 'positions' => []]),
            self::ENGINE.'/orders*' => Http::response(['orders' => []]),
        ]);

        $this->get(route('instances'))->assertOk();
        $this->get(route('positions'))->assertOk();
        $this->get(route('orders'))->assertOk();

        Http::assertNotSent(fn (Request $request) => $request->method() !== 'GET');
    }
}
