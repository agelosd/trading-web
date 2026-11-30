<?php

namespace App\Http\Controllers;

use App\Engine\EngineOverview;
use Inertia\Inertia;
use Inertia\Response;

class OverviewController extends Controller
{
    /**
     * Show the overview; the page asks again every few seconds for fresh numbers.
     */
    public function __invoke(EngineOverview $overview): Response
    {
        return Inertia::render('Dashboard', [
            'overview' => fn () => $overview->snapshot(),
        ]);
    }
}
