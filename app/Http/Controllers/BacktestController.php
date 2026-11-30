<?php

namespace App\Http\Controllers;

use App\Backtests\BacktestResults;
use Inertia\Inertia;
use Inertia\Response;

class BacktestController extends Controller
{
    /**
     * Every backtest run in the results folder.
     */
    public function index(BacktestResults $results): Response
    {
        return Inertia::render('backtests/Index', [
            'folder' => (string) config('trading.backtest_results_path'),
            'runs' => $results->runs(),
        ]);
    }

    /**
     * One run: every instance's numbers and profit curve.
     */
    public function show(BacktestResults $results, string $run): Response
    {
        return Inertia::render('backtests/Show', [
            'run' => $results->run($run),
        ]);
    }

    /**
     * One instance of a run: numbers, profit curve, round trips and fills.
     */
    public function instance(BacktestResults $results, string $run, string $instance): Response
    {
        return Inertia::render('backtests/Instance', [
            'result' => $results->instance($run, $instance),
        ]);
    }
}
