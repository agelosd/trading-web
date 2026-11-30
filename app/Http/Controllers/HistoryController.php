<?php

namespace App\Http\Controllers;

use App\History\HistoryReading;
use App\History\TradeHistory;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class HistoryController extends Controller
{
    public const RUNS_LIMIT = 50;

    public const FILLS_LIMIT = 500;

    /**
     * The price chart from the stored bars.
     */
    public function prices(Request $request, TradeHistory $history): Response
    {
        $range = $this->range($request);

        return Inertia::render('history/Prices', [
            'ranges' => $this->rangeOptions(),
            'range' => $range,
            'history' => HistoryReading::attempt(function () use ($request, $history, $range) {
                $symbols = $history->symbols();
                $symbol = in_array($request->query('symbol'), $symbols, true) ? (string) $request->query('symbol') : ($symbols[0] ?? null);

                return [
                    'symbols' => $symbols,
                    'symbol' => $symbol,
                    'candles' => $symbol === null ? [] : $history->candles($symbol, $range),
                ];
            }),
        ]);
    }

    /**
     * The instances' profit curves and their latest runs.
     */
    public function instances(Request $request, TradeHistory $history): Response
    {
        $range = $this->range($request);

        return Inertia::render('history/Instances', [
            'ranges' => $this->rangeOptions(),
            'range' => $range,
            'history' => HistoryReading::attempt(fn () => [
                'curves' => $history->profitCurves($range),
                'runs' => $history->runs(self::RUNS_LIMIT),
            ]),
        ]);
    }

    /**
     * The latest fills.
     */
    public function fills(Request $request, TradeHistory $history): Response
    {
        $validated = $request->validate([
            'instance' => ['nullable', 'string', 'max:200'],
            'real' => ['nullable', 'boolean'],
        ]);
        $instance = $validated['instance'] ?? null;
        $realOnly = (bool) ($validated['real'] ?? false);

        return Inertia::render('history/Fills', [
            'instance' => $instance,
            'real' => $realOnly,
            'limit' => self::FILLS_LIMIT,
            'history' => HistoryReading::attempt(fn () => [
                'instances' => $history->fillInstances(),
                'fills' => $history->fills($instance, $realOnly, self::FILLS_LIMIT),
            ]),
        ]);
    }

    private function range(Request $request): string
    {
        $validated = $request->validate(['range' => ['nullable', Rule::in(array_keys(TradeHistory::RANGES))]]);

        return $validated['range'] ?? TradeHistory::DEFAULT_RANGE;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function rangeOptions(): array
    {
        return array_map(
            fn (string $key) => ['value' => $key, 'label' => TradeHistory::RANGES[$key]['label']],
            array_keys(TradeHistory::RANGES),
        );
    }
}
