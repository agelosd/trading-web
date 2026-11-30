<?php

namespace App\Backtests;

use Illuminate\Support\Facades\File;
use SplFileObject;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Reads the engine's backtest result files (`trading_backtest` writes them; see config/trading.php):
 *
 *   <results>/<run>/summary.json              one entry per instance
 *   <results>/<run>/<instance>/report.json    the instance's numbers and the run's settings
 *   <results>/<run>/<instance>/equity.csv     time_utc,equity,profit,realized,unrealized
 *   <results>/<run>/<instance>/fills.csv      time_utc,client_order_id,symbol,side,quantity,price,fee,fee_usd
 *   <results>/<run>/<instance>/round_trips.csv symbol,direction,opened_utc,closed_utc,quantity,entry_price,exit_price,profit
 *
 * Run and instance names only ever come from the folder listing, never straight from the URL into a path.
 */
class BacktestResults
{
    public function __construct(private readonly string $root) {}

    /**
     * Every run, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function runs(): array
    {
        $runs = [];
        foreach ($this->runNames() as $name) {
            $summary = $this->summary($name);
            $returns = array_map(fn (array $entry) => (float) ($entry['return_pct'] ?? 0), $summary);
            $first = $summary[0] ?? [];

            $runs[] = [
                'name' => $name,
                'written_at' => date(DATE_ATOM, (int) filemtime($this->root.'/'.$name.'/summary.json')),
                'from' => $first['from'] ?? null,
                'to' => $first['to'] ?? null,
                'instances' => count($summary),
                'best_return_pct' => $returns === [] ? null : max($returns),
                'benchmark_return_pct' => data_get($first, 'benchmark.return_pct'),
            ];
        }

        usort($runs, fn (array $a, array $b) => strcmp($b['written_at'], $a['written_at']));

        return $runs;
    }

    /**
     * One run: its settings, every instance's numbers, and every instance's profit curve (thinned out).
     *
     * @return array<string, mixed>
     */
    public function run(string $run, int $curvePoints = 500): array
    {
        $this->assertRun($run);
        $summary = $this->summary($run);

        $curves = [];
        foreach ($summary as $entry) {
            $instance = (string) ($entry['instance'] ?? '');
            if (in_array($instance, $this->instanceNames($run), true)) {
                $curves[] = ['instance' => $instance, 'points' => $this->equity($run, $instance, $curvePoints)];
            }
        }

        $firstInstance = (string) data_get($summary, '0.instance', '');

        return [
            'name' => $run,
            'settings' => $firstInstance === '' ? null : data_get($this->report($run, $firstInstance), 'settings'),
            'instances' => array_map(self::numbers(...), $summary),
            'curves' => $curves,
        ];
    }

    /**
     * One instance of a run: its numbers, profit curve, round trips and fills.
     *
     * @return array<string, mixed>
     */
    public function instance(string $run, string $instance, int $curvePoints = 2000): array
    {
        $this->assertRun($run);
        if (! in_array($instance, $this->instanceNames($run), true)) {
            throw new NotFoundHttpException("No instance {$instance} in backtest run {$run}.");
        }

        $report = $this->report($run, $instance);
        $folder = $this->root.'/'.$run.'/'.$instance;

        return [
            'run' => $run,
            'report' => self::numbers($report) + ['settings' => $report['settings'] ?? null],
            'equity' => $this->equity($run, $instance, $curvePoints),
            'round_trips' => array_map(fn (array $row) => [
                'symbol' => $row['symbol'],
                'direction' => $row['direction'],
                'opened' => $row['opened_utc'],
                'closed' => $row['closed_utc'],
                'quantity' => (float) $row['quantity'],
                'entry_price' => (float) $row['entry_price'],
                'exit_price' => (float) $row['exit_price'],
                'profit' => (float) $row['profit'],
            ], self::csv($folder.'/round_trips.csv')),
            'fills' => array_map(fn (array $row) => [
                'time' => $row['time_utc'],
                'symbol' => $row['symbol'],
                'side' => $row['side'],
                'quantity' => (float) $row['quantity'],
                'price' => (float) $row['price'],
                'fee_usd' => (float) $row['fee_usd'],
            ], self::csv($folder.'/fills.csv')),
        ];
    }

    /**
     * Run folders: folders of the results folder that hold a summary.json.
     *
     * @return list<string>
     */
    private function runNames(): array
    {
        if (! File::isDirectory($this->root)) {
            return [];
        }

        $names = array_map('basename', File::directories($this->root));

        return array_values(array_filter($names, fn (string $name) => File::isFile($this->root.'/'.$name.'/summary.json')));
    }

    /**
     * @return list<string>
     */
    private function instanceNames(string $run): array
    {
        return array_values(array_map('basename', File::directories($this->root.'/'.$run)));
    }

    private function assertRun(string $run): void
    {
        if (! in_array($run, $this->runNames(), true)) {
            throw new NotFoundHttpException("No backtest run {$run}.");
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function summary(string $run): array
    {
        $entries = json_decode((string) File::get($this->root.'/'.$run.'/summary.json'), true);

        return is_array($entries) ? array_values(array_filter($entries, 'is_array')) : [];
    }

    /**
     * @return array<string, mixed>
     */
    private function report(string $run, string $instance): array
    {
        $path = $this->root.'/'.$run.'/'.$instance.'/report.json';
        $report = File::isFile($path) ? json_decode((string) File::get($path), true) : null;

        return is_array($report) ? $report : [];
    }

    /**
     * The profit curve as {time (Unix seconds), equity}, thinned out to at most $maxPoints (the last point is kept).
     *
     * @return list<array{time: int, equity: float}>
     */
    private function equity(string $run, string $instance, int $maxPoints): array
    {
        $rows = self::csv($this->root.'/'.$run.'/'.$instance.'/equity.csv');
        // Every step-th row, plus the last one: leave room for it.
        $step = count($rows) <= $maxPoints ? 1 : (int) ceil(count($rows) / max(1, $maxPoints - 1));

        $points = [];
        foreach ($rows as $index => $row) {
            if ($index % $step === 0 || $index === count($rows) - 1) {
                $points[] = ['time' => (int) strtotime($row['time_utc']), 'equity' => (float) $row['equity']];
            }
        }

        return $points;
    }

    /**
     * The numbers the pages show of one summary.json entry or report.json.
     *
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    private static function numbers(array $entry): array
    {
        return [
            'instance' => (string) ($entry['instance'] ?? ''),
            'type' => (string) ($entry['type'] ?? ''),
            'symbols' => $entry['symbols'] ?? [],
            'params' => $entry['params'] ?? [],
            'status' => (string) ($entry['status'] ?? ''),
            'error' => (string) ($entry['error'] ?? ''),
            'from' => $entry['from'] ?? null,
            'to' => $entry['to'] ?? null,
            'capital' => $entry['capital'] ?? null,
            'net_profit' => $entry['net_profit'] ?? null,
            'return_pct' => $entry['return_pct'] ?? null,
            'fees_paid' => $entry['fees_paid'] ?? null,
            'max_drawdown_pct' => $entry['max_drawdown_pct'] ?? null,
            'sharpe' => $entry['sharpe'] ?? null,
            'ruined' => (bool) ($entry['ruined'] ?? false),
            'round_trips' => $entry['round_trips'] ?? null,
            'win_rate_pct' => $entry['win_rate_pct'] ?? null,
            'average_round_trip' => $entry['average_round_trip'] ?? null,
            'exposure_pct' => $entry['exposure_pct'] ?? null,
            'fills' => $entry['fills'] ?? null,
            'benchmark_return_pct' => data_get($entry, 'benchmark.return_pct'),
        ];
    }

    /**
     * The rows of a CSV file with a header line, as header => value; a missing file has no rows.
     *
     * @return list<array<string, string>>
     */
    private static function csv(string $path): array
    {
        if (! File::isFile($path)) {
            return [];
        }

        $file = new SplFileObject($path);
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::READ_AHEAD | SplFileObject::DROP_NEW_LINE);

        $header = null;
        $rows = [];
        foreach ($file as $line) {
            if (! is_array($line) || $line === [null]) {
                continue;
            }
            $line = array_map('strval', $line);
            if ($header === null) {
                $header = $line;

                continue;
            }
            if (count($line) === count($header)) {
                $rows[] = array_combine($header, $line);
            }
        }

        return $rows;
    }
}
