<?php

namespace App\Http\Controllers;

use App\Engine\EngineClient;
use App\Engine\EngineNotFound;
use App\Engine\EngineUnavailable;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

/**
 * The dashboard's commands to the engine. Each one is confirmed in the browser first, written to the log with
 * who sent it, and answered with a message on the page. Placing orders is deliberately not among them.
 */
class ControlController extends Controller
{
    public function __construct(private readonly EngineClient $engine) {}

    public function startFeed(Request $request): RedirectResponse
    {
        return $this->send($request, 'start the market feed', function () {
            $answer = $this->engine->post('/feed/start');

            // Connecting to Alpaca takes a moment, so the first answer usually says "not connected yet".
            if (data_get($answer, 'connected') === true) {
                return ['success', 'Market feed started and connected.'];
            }

            return ['info', 'Market feed started; it connects to Alpaca within a few seconds.'];
        });
    }

    public function stopFeed(Request $request): RedirectResponse
    {
        return $this->send($request, 'stop the market feed', function () {
            $this->engine->post('/feed/stop');

            return ['success', 'Market feed stopped: running strategies see no new prices.'];
        });
    }

    public function engageKillSwitch(Request $request): RedirectResponse
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'max:200']]);
        $reason = $validated['reason'].' (from the dashboard)';

        return $this->send($request, "engage the kill switch: {$reason}", function () use ($reason) {
            $this->engine->post('/kill-switch/engage', ['reason' => $reason]);

            return ['success', 'Kill switch engaged: every strategy order is rejected.'];
        });
    }

    public function releaseKillSwitch(Request $request): RedirectResponse
    {
        return $this->send($request, 'release the kill switch', function () {
            $this->engine->post('/kill-switch/release');

            return ['success', 'Kill switch released: strategies may place orders again.'];
        });
    }

    /**
     * A limit of one version of the weekly strategy, or, without a version, of all versions together. Which numbers are allowed
     * the engine decides.
     */
    public function changeLimit(Request $request): RedirectResponse
    {
        $change = $request->validate([
            'version' => ['nullable', 'string', 'max:100'],
            'limit' => ['required', 'string', 'max:100'],
            'value' => ['required', 'numeric'],
        ]);
        $version = $change['version'] ?? null;
        $path = $version === null ? '/protection/limits' : '/strategies/'.rawurlencode($version).'/limits';
        $what = "set the limit {$change['limit']} of ".($version ?? 'all versions together')." to {$change['value']}";

        return $this->send($request, $what, function () use ($path, $change) {
            $this->engine->post($path, [$change['limit'] => (float) $change['value']]);

            return ['success', 'Saved. The new number counts from now on.'];
        });
    }

    public function goOn(Request $request, string $version): RedirectResponse
    {
        return $this->send($request, "let {$version} go on", function () use ($version) {
            $this->engine->post('/strategies/'.rawurlencode($version).'/go-on');

            return ['success', "{$version} goes on: it trades its next wish list."];
        });
    }

    public function startInstance(Request $request, string $id): RedirectResponse
    {
        return $this->send($request, "start instance {$id}", function () use ($id) {
            $instance = $this->engine->post('/strategies/'.rawurlencode($id).'/start', timeout: (float) config('trading.engine.start_timeout'));

            // The engine answers with the instance; a strategy that throws while starting shows as failed.
            if (data_get($instance, 'status') === 'failed') {
                return ['error', "{$id} failed to start: ".data_get($instance, 'error')];
            }

            return ['success', "{$id} is ".data_get($instance, 'status', 'started').'.'];
        });
    }

    public function stopInstance(Request $request, string $id): RedirectResponse
    {
        return $this->send($request, "stop instance {$id}", function () use ($id) {
            $this->engine->post('/strategies/'.rawurlencode($id).'/stop');

            return ['success', "{$id} stopped."];
        });
    }

    public function cancelOrder(Request $request, string $clientOrderId): RedirectResponse
    {
        return $this->send($request, "cancel order {$clientOrderId}", function () use ($clientOrderId) {
            $this->engine->post('/orders/'.rawurlencode($clientOrderId).'/cancel');

            return ['info', 'Cancel requested; the order shows as canceled once Alpaca confirms.'];
        });
    }

    public function adoptPositions(Request $request): RedirectResponse
    {
        return $this->send($request, "adopt Alpaca's positions", function () {
            $answer = $this->engine->post('/positions/adopt');
            $adopted = count((array) data_get($answer, 'adopted', []));
            $killSwitch = data_get($answer, 'kill_switch.engaged') ? 'The kill switch is still engaged.' : 'The kill switch is off.';

            return ['success', "Adopted {$adopted} difference(s) as manual holdings. {$killSwitch}"];
        });
    }

    /**
     * Logs the command, runs it, and shows its result (or why the engine refused) as a message on the page.
     *
     * @param  Closure(): array{0: 'success'|'info'|'error', 1: string}  $command
     */
    private function send(Request $request, string $what, Closure $command): RedirectResponse
    {
        $user = $request->user()?->email;
        Log::info("Dashboard command by {$user}: {$what}");

        try {
            [$type, $message] = $command();
        } catch (EngineUnavailable|EngineNotFound $exception) {
            Log::warning("Dashboard command by {$user} failed: {$what}: {$exception->getMessage()}");
            [$type, $message] = ['error', $exception->getMessage()];
        }

        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return back();
    }
}
