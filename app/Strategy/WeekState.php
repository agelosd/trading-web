<?php

namespace App\Strategy;

use Carbon\CarbonImmutable;

/**
 * How far this week's work of the weekly program is, from what the program has written into the database.
 *
 * The program decides on Monday at 00:00 UTC and trades in the first full hour in which the computer is on, until the
 * end of Thursday. The page shows one of six states (waiting, trading, done, late, missed, error); the situation says
 * which words belong to it.
 */
final class WeekState
{
    /**
     * situation => state
     */
    public const STATES = [
        'first' => 'waiting',       // nothing has ever been decided
        'deciding' => 'waiting',    // the program is running, this Monday has no wish list yet
        'ready' => 'waiting',       // the wish list is there, its trading hour comes
        'trading' => 'trading',
        'done' => 'done',
        'passed' => 'late',         // the trading hour has passed without the program; it is running again and takes the next one
        'stopped' => 'late',        // the program is not running, and this Monday is not done
        'missed' => 'missed',
        'error' => 'error',
    ];

    /**
     * Minutes after Monday 00:00 UTC until which it helps to start the program: the last trading hour begins on Thursday
     * at 23:00 UTC, and the program needs a few minutes before it.
     */
    private const LAST_START = (3 * 24 + 23) * 60 - 10;

    /**
     * What the program calls the pieces of work in which it gives no sign for some minutes. Otherwise it gives one every minute.
     */
    private const BUSY = ['starting', 'Checking', 'Deciding', 'Learning', 'Calculating the result'];

    private const SILENT_MINUTES = 3;

    private const SILENT_MINUTES_BUSY = 15;

    /**
     * Whoever comes later into the trading hour gets another one.
     */
    private const LATE_MINUTES = 1;

    /**
     * After the trading hour the program still needs a moment to finish.
     */
    private const FINISHING_MINUTES = 10;

    /**
     * @param  bool  $everDecided  whether there is any wish list
     * @param  array{state: string, trade_from: CarbonImmutable|null, trade_until: CarbonImmutable|null}|null  $list  of this Monday
     * @param  array{started_at: CarbonImmutable, sign_at: CarbonImmutable, ended_at: CarbonImmutable|null, doing: string, problem: string|null}|null  $run  the last start of the program
     */
    public static function situation(CarbonImmutable $now, bool $everDecided, ?array $list, ?array $run): string
    {
        $running = $run !== null && self::isRunning($now, $run);

        if ($running && $run['problem'] !== null) {
            return 'error';
        }
        if ($list !== null && in_array($list['state'], ['done', 'missed'], true)) {
            return $list['state'];
        }
        if (! $everDecided) {
            return $running && $run['doing'] === 'Deciding' ? 'deciding' : 'first';
        }
        if (! $running) {
            return $now > self::lastStart($now) ? 'missed' : 'stopped';
        }
        if ($list === null) {
            return 'deciding';
        }

        $from = $list['trade_from']?->addMinutes(self::LATE_MINUTES);
        if ($list['state'] === 'decided' && $now <= $from) {
            return 'ready';
        }
        if ($list['state'] === 'trading' && $run['started_at'] <= $from && $now <= $list['trade_until']?->addMinutes(self::FINISHING_MINUTES)) {
            return 'trading';
        }

        return 'passed';
    }

    /**
     * Whether the program is running: it has not been closed, and its last sign is not too old.
     *
     * @param  array{sign_at: CarbonImmutable, ended_at: CarbonImmutable|null, doing: string}  $run  its last start
     */
    public static function isRunning(CarbonImmutable $now, array $run): bool
    {
        $silent = in_array($run['doing'], self::BUSY, true) ? self::SILENT_MINUTES_BUSY : self::SILENT_MINUTES;

        return $run['ended_at'] === null && $run['sign_at'] >= $now->subMinutes($silent);
    }

    /**
     * The last Monday 00:00 UTC.
     */
    public static function monday(CarbonImmutable $now): CarbonImmutable
    {
        return $now->utc()->startOfWeek(CarbonImmutable::MONDAY);
    }

    /**
     * Until when it helps to start the program for this Monday.
     */
    public static function lastStart(CarbonImmutable $now): CarbonImmutable
    {
        return self::monday($now)->addMinutes(self::LAST_START);
    }
}
