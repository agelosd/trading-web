<?php

namespace Tests\Feature;

use App\Strategy\WeekState;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The state of the week for everything that the weekly program can have written. This Monday is 4 January 2027.
 */
class WeekStateTest extends TestCase
{
    private const WAITING = 'Waiting for the trading hour, it begins Mon 04 Jan 02:00 (01:00 UTC)';

    /**
     * @return array<string, array{string, string, array<string, string>|null, array<string, string|null>|null}> now, situation, list, run
     */
    public static function situations(): array
    {
        $decided = ['state' => 'decided', 'trade_from' => '2027-01-04 01:00', 'trade_until' => '2027-01-04 02:00'];
        $trading = ['state' => 'trading'] + $decided;
        $since = fn (string $started, string $sign, string $doing, ?string $problem = null, ?string $ended = null) => ['started_at' => $started, 'sign_at' => $sign, 'ended_at' => $ended, 'doing' => $doing, 'problem' => $problem];
        $closed = $since('2026-12-28 00:00', '2026-12-28 03:00', 'closed', null, '2026-12-28 03:00');

        return [
            'running, no list for this Monday yet' => ['2027-01-04 00:03', 'deciding', null, $since('2027-01-03 20:00', '2027-01-04 00:01', 'Deciding')],
            'silent for 15 minutes while it works' => ['2027-01-04 00:16', 'deciding', null, $since('2027-01-03 20:00', '2027-01-04 00:01', 'Learning')],
            'silent for longer while it works' => ['2027-01-04 00:16:01', 'stopped', null, $since('2027-01-03 20:00', '2027-01-04 00:01', 'Learning')],
            'closed, no list for this Monday yet' => ['2027-01-04 09:00', 'stopped', null, $closed],
            'never started since' => ['2027-01-04 09:00', 'stopped', null, null],
            'closed with a problem' => ['2027-01-04 09:00', 'stopped', null, ['problem' => 'The disk is full.'] + $closed],
            'closed on Thursday, just in time' => ['2027-01-07 22:50', 'stopped', null, $closed],
            'closed on Thursday, too late' => ['2027-01-07 22:50:01', 'missed', null, $closed],
            'closed on Sunday, and never traded' => ['2027-01-10 23:59:59', 'missed', $decided, $closed],
            'the next Monday begins' => ['2027-01-11 00:00', 'stopped', null, $closed],

            'the list is ready' => ['2027-01-04 00:30', 'ready', $decided, $since('2027-01-03 20:00', '2027-01-04 00:29', self::WAITING)],
            'silent for three minutes while it waits' => ['2027-01-04 00:32', 'ready', $decided, $since('2027-01-03 20:00', '2027-01-04 00:29', self::WAITING)],
            'silent for longer while it waits' => ['2027-01-04 00:32:01', 'stopped', $decided, $since('2027-01-03 20:00', '2027-01-04 00:29', self::WAITING)],
            'the trading hour is about to begin' => ['2027-01-04 01:01', 'ready', $decided, $since('2027-01-03 20:00', '2027-01-04 01:00', self::WAITING)],
            'the trading hour has passed without the program' => ['2027-01-04 01:01:01', 'passed', $decided, $since('2027-01-04 01:00', '2027-01-04 01:01', 'Checking')],

            'in the trading hour' => ['2027-01-04 01:30', 'trading', $trading, $since('2027-01-03 20:00', '2027-01-04 01:29', 'Trading hour')],
            'started in the first minute of the trading hour' => ['2027-01-04 01:30', 'trading', $trading, $since('2027-01-04 01:01', '2027-01-04 01:29', 'Trading hour')],
            'the trading hour is being finished' => ['2027-01-04 02:10', 'trading', $trading, $since('2027-01-03 20:00', '2027-01-04 02:09', 'Trading hour')],
            'the trading hour was never finished' => ['2027-01-04 02:10:01', 'passed', $trading, $since('2027-01-03 20:00', '2027-01-04 02:09', 'Trading hour')],
            'started again in the trading hour' => ['2027-01-04 01:30', 'passed', $trading, $since('2027-01-04 01:29', '2027-01-04 01:29', 'Checking')],
            'stopped in the trading hour' => ['2027-01-04 01:30', 'stopped', $trading, $since('2027-01-03 20:00', '2027-01-04 01:26', 'Trading hour')],

            'done, and running' => ['2027-01-04 09:00', 'done', ['state' => 'done'] + $decided, $since('2027-01-03 20:00', '2027-01-04 08:59', 'This week is done.')],
            'done, and closed' => ['2027-01-10 09:00', 'done', ['state' => 'done'] + $decided, $closed],
            'missed' => ['2027-01-08 09:00', 'missed', ['state' => 'missed', 'trade_from' => null, 'trade_until' => null], $since('2027-01-08 08:00', '2027-01-08 08:59', 'This week is missed.')],

            'a problem' => ['2027-01-04 00:30', 'error', null, $since('2027-01-03 20:00', '2027-01-04 00:29', 'Deciding', 'The disk is full.')],
            'a problem after the trading hour' => ['2027-01-04 02:30', 'error', ['state' => 'done'] + $decided, $since('2027-01-03 20:00', '2027-01-04 02:29', 'Calculating the result', 'Kraken gives no answer.')],
        ];
    }

    /**
     * @param  array<string, string>|null  $list
     * @param  array<string, string|null>|null  $run
     */
    #[DataProvider('situations')]
    public function test_the_situation(string $now, string $expected, ?array $list, ?array $run): void
    {
        $this->assertSame($expected, WeekState::situation(self::moment($now), true, self::moments($list), self::moments($run)));
    }

    public function test_before_the_first_list_of_all(): void
    {
        $running = ['started_at' => '2026-12-24 09:00', 'sign_at' => '2026-12-24 09:59', 'ended_at' => null, 'doing' => 'Nothing to do until Mon 28 Dec', 'problem' => null];

        $this->assertSame('first', WeekState::situation(self::moment('2026-12-24 10:00'), false, null, null));
        $this->assertSame('first', WeekState::situation(self::moment('2026-12-24 10:00'), false, null, self::moments($running)));
        $this->assertSame('first', WeekState::situation(self::moment('2026-12-24 10:00'), false, null, self::moments(['doing' => 'Checking'] + $running)));
        $this->assertSame('deciding', WeekState::situation(self::moment('2026-12-28 10:00'), false, null, self::moments(['doing' => 'Deciding', 'sign_at' => '2026-12-28 09:59'] + $running)));
        $this->assertSame('first', WeekState::situation(self::moment('2026-12-28 10:15'), false, null, self::moments(['doing' => 'Deciding', 'sign_at' => '2026-12-28 09:59'] + $running)));
        $this->assertSame('error', WeekState::situation(self::moment('2026-12-24 10:00'), false, null, self::moments(['problem' => 'The disk is full.'] + $running)));
    }

    public function test_how_long_the_program_may_be_silent(): void
    {
        $now = self::moment('2027-01-04 09:15');
        $run = fn (string $doing, string $sign, ?string $ended = null) => self::moments(['doing' => $doing, 'sign_at' => $sign, 'ended_at' => $ended]);

        foreach (['starting', 'Checking', 'Deciding', 'Learning', 'Calculating the result'] as $doing) {
            $this->assertTrue(WeekState::isRunning($now, $run($doing, '2027-01-04 09:00')), $doing);
            $this->assertFalse(WeekState::isRunning($now, $run($doing, '2027-01-04 08:59:59')), $doing);
        }
        foreach (['Trading hour', self::WAITING] as $doing) {
            $this->assertTrue(WeekState::isRunning($now, $run($doing, '2027-01-04 09:12')), $doing);
            $this->assertFalse(WeekState::isRunning($now, $run($doing, '2027-01-04 09:11:59')), $doing);
        }
        $this->assertFalse(WeekState::isRunning($now, $run('closed', '2027-01-04 09:14', '2027-01-04 09:14')));
    }

    public function test_every_situation_has_a_state(): void
    {
        $states = ['first' => 'waiting', 'deciding' => 'waiting', 'ready' => 'waiting', 'trading' => 'trading', 'done' => 'done', 'passed' => 'late', 'stopped' => 'late', 'missed' => 'missed', 'error' => 'error'];

        $this->assertEquals($states, WeekState::STATES);
        $this->assertEqualsCanonicalizing([...array_unique(array_column(self::situations(), 1)), 'first'], array_keys(WeekState::STATES));
    }

    public function test_the_week_begins_on_monday_at_midnight_utc(): void
    {
        $this->assertSame('2026-12-28T00:00:00+00:00', WeekState::monday(self::moment('2027-01-03 23:59:59'))->toIso8601String());
        $this->assertSame('2027-01-04T00:00:00+00:00', WeekState::monday(self::moment('2027-01-04 00:00'))->toIso8601String());
        $this->assertSame('2026-12-28T00:00:00+00:00', WeekState::monday(CarbonImmutable::parse('2027-01-04 01:30', 'Europe/Athens'))->toIso8601String());
        $this->assertSame('2027-01-07T22:50:00+00:00', WeekState::lastStart(self::moment('2027-01-05 12:00'))->toIso8601String());
    }

    private static function moment(string $text): CarbonImmutable
    {
        return CarbonImmutable::parse($text, 'UTC');
    }

    /**
     * @param  array<string, string|null>|null  $row
     * @return array<string, mixed>|null
     */
    private static function moments(?array $row): ?array
    {
        if ($row === null) {
            return null;
        }
        foreach (['started_at', 'sign_at', 'ended_at', 'trade_from', 'trade_until'] as $name) {
            if (isset($row[$name])) {
                $row[$name] = self::moment($row[$name]);
            }
        }

        return $row;
    }
}
