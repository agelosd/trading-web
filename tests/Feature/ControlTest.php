<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * The commands to the engine, with a pretend engine: no test reaches a real engine.
 */
class ControlTest extends TestCase
{
    use RefreshDatabase;

    private const ENGINE = 'http://engine.test';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('trading.engine.url', self::ENGINE);
    }

    private function login(): User
    {
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->actingAs($user);

        return $user;
    }

    /**
     * The message the page shows after a command.
     *
     * @return array{type: string, message: string}|null
     */
    private function toast(): ?array
    {
        $flash = session('inertia.flash_data');

        return is_array($flash) ? ($flash['toast'] ?? null) : null;
    }

    public function test_commands_need_a_login()
    {
        Http::fake();

        $this->post(route('control.kill-switch.release'))->assertRedirect(route('login'));
        $this->post(route('control.feed.start'))->assertRedirect(route('login'));
        $this->post(route('control.instance.stop', ['id' => 'ma-1h']))->assertRedirect(route('login'));

        Http::assertNothingSent();
    }

    public function test_starting_and_stopping_the_market_feed()
    {
        $this->login();
        Log::spy();
        Http::fake([
            self::ENGINE.'/feed/start' => Http::response(['feed' => 'running', 'connected' => false]),
            self::ENGINE.'/feed/stop' => Http::response(['feed' => 'stopped', 'connected' => false]),
        ]);

        $this->from(route('dashboard'))->post(route('control.feed.start'))->assertRedirect(route('dashboard'));
        $this->assertSame(['type' => 'info', 'message' => 'Market feed started; it connects to Alpaca within a few seconds.'], $this->toast());

        $this->from(route('dashboard'))->post(route('control.feed.stop'))->assertRedirect(route('dashboard'));
        $this->assertSame(['type' => 'success', 'message' => 'Market feed stopped: running strategies see no new prices.'], $this->toast());

        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && $request->url() === self::ENGINE.'/feed/start' && $request->body() === '{}');
        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && $request->url() === self::ENGINE.'/feed/stop');
        Log::shouldHaveReceived('info')->with('Dashboard command by owner@example.com: start the market feed');
    }

    public function test_a_feed_that_connects_at_once_is_shown_as_connected()
    {
        $this->login();
        Http::fake([self::ENGINE.'/feed/start' => Http::response(['feed' => 'running', 'connected' => true])]);

        $this->from(route('dashboard'))->post(route('control.feed.start'));

        $this->assertSame(['type' => 'success', 'message' => 'Market feed started and connected.'], $this->toast());
    }

    public function test_engaging_the_kill_switch_sends_the_reason_and_logs_who()
    {
        $this->login();
        Log::spy();
        Http::fake([self::ENGINE.'/kill-switch/engage' => Http::response(['engaged' => true, 'reason' => 'x'])]);

        $this->from(route('dashboard'))
            ->post(route('control.kill-switch.engage'), ['reason' => 'checking positions'])
            ->assertRedirect(route('dashboard'));

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === self::ENGINE.'/kill-switch/engage'
            && $request->data() === ['reason' => 'checking positions (from the dashboard)']);
        $this->assertSame('success', $this->toast()['type'] ?? null);
        Log::shouldHaveReceived('info')->with('Dashboard command by owner@example.com: engage the kill switch: checking positions (from the dashboard)');
    }

    public function test_engaging_needs_a_reason()
    {
        $this->login();
        Http::fake();

        $this->from(route('dashboard'))
            ->post(route('control.kill-switch.engage'), ['reason' => ''])
            ->assertSessionHasErrors('reason');

        Http::assertNothingSent();
    }

    public function test_releasing_the_kill_switch()
    {
        $this->login();
        Http::fake([self::ENGINE.'/kill-switch/release' => Http::response(['engaged' => false, 'reason' => ''])]);

        $this->from(route('dashboard'))->post(route('control.kill-switch.release'))->assertRedirect(route('dashboard'));

        Http::assertSent(fn (Request $request) => $request->url() === self::ENGINE.'/kill-switch/release' && $request->body() === '{}');
        $this->assertSame('success', $this->toast()['type'] ?? null);
    }

    public function test_starting_and_stopping_an_instance()
    {
        $this->login();
        Http::fake([
            self::ENGINE.'/strategies/ma-1h/start' => Http::response(['id' => 'ma-1h', 'status' => 'running']),
            self::ENGINE.'/strategies/ma-1h/stop' => Http::response(['id' => 'ma-1h', 'status' => 'stopped']),
        ]);

        $this->from(route('instances'))->post(route('control.instance.start', ['id' => 'ma-1h']))->assertRedirect(route('instances'));
        $this->assertSame(['type' => 'success', 'message' => 'ma-1h is running.'], $this->toast());

        $this->from(route('instances'))->post(route('control.instance.stop', ['id' => 'ma-1h']))->assertRedirect(route('instances'));
        $this->assertSame(['type' => 'success', 'message' => 'ma-1h stopped.'], $this->toast());
    }

    public function test_a_start_may_take_longer_than_other_commands()
    {
        $this->login();
        config()->set('trading.engine.timeout', 3);
        config()->set('trading.engine.start_timeout', 45);
        $timeouts = [];
        Http::fake(function (Request $request, array $options) use (&$timeouts) {
            $timeouts[parse_url($request->url(), PHP_URL_PATH)] = $options['timeout'];

            return Http::response(['id' => 'ma-1h', 'status' => 'running']);
        });

        $this->from(route('instances'))->post(route('control.instance.start', ['id' => 'ma-1h']));
        $this->from(route('instances'))->post(route('control.instance.stop', ['id' => 'ma-1h']));

        $this->assertEquals(['/strategies/ma-1h/start' => 45, '/strategies/ma-1h/stop' => 3], $timeouts);
    }

    public function test_a_start_that_fails_is_shown_as_an_error()
    {
        $this->login();
        Http::fake([self::ENGINE.'/strategies/*' => Http::response(['id' => 'ma-1h', 'status' => 'failed', 'error' => 'onStart threw'])]);

        $this->from(route('instances'))->post(route('control.instance.start', ['id' => 'ma-1h']));

        $this->assertSame(['type' => 'error', 'message' => 'ma-1h failed to start: onStart threw'], $this->toast());
    }

    public function test_cancelling_an_order_and_the_engines_refusal()
    {
        $this->login();
        Http::fake([
            self::ENGINE.'/orders/ma-1h.abc.1/cancel' => Http::response(['status' => 'cancel requested'], 202),
            self::ENGINE.'/orders/ma-1h.abc.2/cancel' => Http::response(['error' => 'order is already filled'], 409),
        ]);

        $this->from(route('orders'))->post(route('control.order.cancel', ['clientOrderId' => 'ma-1h.abc.1']));
        $this->assertSame('info', $this->toast()['type'] ?? null);

        $this->from(route('orders'))->post(route('control.order.cancel', ['clientOrderId' => 'ma-1h.abc.2']));
        $this->assertSame(['type' => 'error', 'message' => 'The engine answered /orders/ma-1h.abc.2/cancel with 409: order is already filled'], $this->toast());
    }

    public function test_adopting_alpacas_positions()
    {
        $this->login();
        Http::fake([self::ENGINE.'/positions/adopt' => Http::response([
            'adopted' => [['symbol' => 'BTC/USD', 'side' => 'buy', 'qty' => 0.01, 'price' => 60000, 'client_order_id' => 'manual.x.1']],
            'kill_switch' => ['engaged' => false, 'reason' => ''],
        ])]);

        $this->from(route('positions'))->post(route('control.positions.adopt'))->assertRedirect(route('positions'));

        $this->assertSame(['type' => 'success', 'message' => 'Adopted 1 difference(s) as manual holdings. The kill switch is off.'], $this->toast());
    }

    public function test_an_engine_that_is_off_is_shown_as_an_error()
    {
        $this->login();
        Http::fake([self::ENGINE.'/*' => Http::failedConnection()]);

        $this->from(route('dashboard'))->post(route('control.kill-switch.release'))->assertRedirect(route('dashboard'));

        $this->assertSame(['type' => 'error', 'message' => 'The engine does not answer at '.self::ENGINE.'.'], $this->toast());
    }

    public function test_there_is_no_way_to_place_an_order()
    {
        $this->login();
        Http::fake();

        $this->post('/controls/orders', ['symbol' => 'BTC/USD', 'side' => 'buy', 'qty' => 1])->assertNotFound();

        Http::assertNothingSent();
    }
}
