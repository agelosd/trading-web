<?php

namespace App\Http\Controllers;

use App\History\HistoryReading;
use App\Strategy\StrategyReader;
use Carbon\CarbonImmutable;
use Inertia\Inertia;
use Inertia\Response;

class StrategyController extends Controller
{
    /**
     * What the weekly strategy is doing, what it has earned and what it wants to hold. The page only reads.
     */
    public function __invoke(StrategyReader $strategy): Response
    {
        return Inertia::render('Strategy', [
            'strategy' => fn () => HistoryReading::attempt(fn () => $strategy->page(CarbonImmutable::now())),
        ]);
    }
}
