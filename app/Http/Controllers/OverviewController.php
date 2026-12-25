<?php

namespace App\Http\Controllers;

use App\Engine\EngineOverview;
use App\Engine\EngineReader;
use App\Engine\EngineReading;
use App\History\HistoryReading;
use App\Protection\ProtectionReader;
use Carbon\CarbonImmutable;
use Inertia\Inertia;
use Inertia\Response;

class OverviewController extends Controller
{
    /**
     * Show the overview; the page asks again every few seconds for fresh numbers, and more often for the prices.
     * The paper account is read once after the page is shown (deferred: a question to Alpaca must not slow the
     * page down) and again only when asked for, never by the polling.
     */
    public function __invoke(EngineOverview $overview, EngineReader $reader, ProtectionReader $protection): Response
    {
        return Inertia::render('Dashboard', [
            'overview' => fn () => $overview->snapshot(),
            'notes' => fn () => HistoryReading::attempt(fn () => $protection->notes(CarbonImmutable::now())),
            'prices' => fn () => EngineReading::attempt(fn () => $reader->prices()),
            'account' => Inertia::defer(fn () => EngineReading::attempt(fn () => $reader->account())),
        ]);
    }
}
