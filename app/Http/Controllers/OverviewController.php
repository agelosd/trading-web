<?php

namespace App\Http\Controllers;

use App\Engine\EngineOverview;
use App\Engine\EngineReader;
use App\Engine\EngineReading;
use Inertia\Inertia;
use Inertia\Response;

class OverviewController extends Controller
{
    /**
     * Show the overview; the page asks again every few seconds for fresh numbers, and more often for the prices.
     */
    public function __invoke(EngineOverview $overview, EngineReader $reader): Response
    {
        return Inertia::render('Dashboard', [
            'overview' => fn () => $overview->snapshot(),
            'prices' => fn () => EngineReading::attempt(fn () => $reader->prices()),
        ]);
    }
}
