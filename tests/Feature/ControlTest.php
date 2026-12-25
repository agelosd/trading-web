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
        $this->post(route('control.limit.change'), ['version' => null, 'limit' => 'most_orders_a_minute', 'value' => 100])->assertRedirect(route('login'));
        $this->post(route('control.version.go-on', ['version' => 'version-1']))->assertRedirect(route('login'));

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

    public function test_changing_a_limit_of_one_version_and_of_all_together()
    {
        $this->login();
        Log::spy();
        Http::fake([self::ENGINE.'/*' => Http::response(['limits' => []])]);

        $this->from(route('protection'))
            ->post(route('control.limit.change'), ['version' => 'version-1', 'limit' => 'largest_fall', 'value' => 0.25])
            ->assertRedirect(route('protection'));
        $this->assertSame(['type' => 'success', 'message' => 'Saved. The new number counts from now on.'], $this->toast());
        $this->from(route('protection'))
            ->post(route('control.limit.change'), ['version' => null, 'limit' => 'most_orders_a_minute', 'value' => '100'])
            ->assertRedirect(route('protection'));

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === self::ENGINE.'/strategies/version-1/limits'
            && $request->data() === ['largest_fall' => 0.25]);
        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === self::ENGINE.'/protection/limits'
            && $request->body() === '{"most_orders_a_minute":100}');
        Log::shouldHaveReceived('info')->with('Dashboard command by owner@example.com: set the limit largest_fall of version-1 to 0.25');
        Log::shouldHaveReceived('info')->with('Dashboard command by owner@example.com: set the limit most_orders_a_minute of all versions together to 100');
    }

    public function test_a_limit_needs_its_name_and_a_number()
    {
        $this->login();
        Http::fake();

        foreach ([['value' => 0.2], ['limit' => 'largest_fall'], ['limit' => 'largest_fall', 'value' => 'much'], ['limit' => ['largest_fall'], 'value' => 0.2], ['limit' => 'largest_fall', 'value' => 0.2, 'version' => ['version-1']]] as $nonsense) {
            $this->from(route('protection'))->post(route('control.limit.change'), $nonsense)->assertRedirect(route('protection'))->assertSessionHasErrors();
        }

        Http::assertNothingSent();
    }

    public function test_the_engine_refuses_a_number()
    {
        $this->login();
        Http::fake([self::ENGINE.'/*' => Http::response(['error' => 'largest_fall cannot be 0.01: it must be from 0.05 to 0.5'], 400)]);

        $this->from(route('protection'))->post(route('control.limit.change'), ['version' => 'version-1', 'limit' => 'largest_fall', 'value' => 0.01])->assertRedirect(route('protection'));

        $this->assertSame(['type' => 'error', 'message' => 'The engine answered /strategies/version-1/limits with 400: largest_fall cannot be 0.01: it must be from 0.05 to 0.5'], $this->toast());
    }

    public function test_letting_a_stopped_version_go_on()
    {
        $this->login();
        Http::fake([
            self::ENGINE.'/strategies/version-1/go-on' => Http::response(['name' => 'version-1', 'stopped' => null]),
            self::ENGINE.'/strategies/version-2/go-on' => Http::response(['error' => 'version-2 is not stopped'], 409),
        ]);

        $this->from(route('protection'))->post(route('control.version.go-on', ['version' => 'version-1']))->assertRedirect(route('protection'));
        $this->assertSame(['type' => 'success', 'message' => 'version-1 goes on: it trades its next wish list.'], $this->toast());

        $this->from(route('protection'))->post(route('control.version.go-on', ['version' => 'version-2']));
        $this->assertSame(['type' => 'error', 'message' => 'The engine answered /strategies/version-2/go-on with 409: version-2 is not stopped'], $this->toast());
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
