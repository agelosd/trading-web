<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ThrowawayTradeDatabase;
use Tests\TestCase;

/**
 * The page "Strategy" against a throwaway PostgreSQL database with the tables of the weekly program. Coins, exchanges and
 * numbers are invented. 28 December 2026 is a rehearsal, the weeks from 4 January 2027 on count.
 */
class StrategyPageTest extends TestCase
{
    use RefreshDatabase;
    use ThrowawayTradeDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createThrowawayTradeDatabase();
        $this->actingAs(User::factory()->create());
    }

    protected function tearDown(): void
    {
        $this->dropThrowawayTradeDatabase();

        parent::tearDown();
    }

    public function test_only_after_login()
    {
        auth()->logout();

        $this->get('/strategy')->assertRedirect(route('login'));
    }

    public function test_before_the_program_has_created_its_tables()
    {
        $this->get(route('strategy'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Strategy')
            ->where('strategy.readable', true)
            ->where('strategy.data', null)
        );
    }

    public function test_before_the_program_has_added_its_newest_tables()
    {
        $this->createStrategyTables();
        DB::connection('trade')->unprepared('DROP TABLE strategy.positions; DROP TABLE strategy.results;');

        $this->get(route('strategy'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('strategy.readable', true)
            ->where('strategy.data', null)
        );
    }

    public function test_it_says_so_when_the_database_cannot_be_read()
    {
        $this->dropThrowawayTradeDatabase();
        config()->set('database.connections.trade.database', 'trade_web_test_missing');

        $this->get(route('strategy'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('strategy.readable', false)
            ->where('strategy.data', null)
            ->where('strategy.error', fn (string $error) => str_contains($error, 'trade_web_test_missing'))
        );
    }

    public function test_before_anything_was_decided()
    {
        $this->createStrategyTables();
        $this->travelTo('2026-12-24 10:00:00+00');

        $this->get(route('strategy'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('strategy.data.state', 'waiting')
            ->where('strategy.data.situation', 'first')
            ->where('strategy.data.checked_at', '2026-12-24T10:00:00.000000Z')
            ->where('strategy.data.next_monday', '2026-12-28T00:00:00.000000Z')
            ->where('strategy.data.last_start', '2026-12-24T22:50:00.000000Z')
            ->where('strategy.data.list', null)
            ->where('strategy.data.program', null)
            ->where('strategy.data.learned_until', null)
            ->where('strategy.data.result', ['since' => null, 'weeks' => 0, 'latest' => null, 'curve' => []])
            ->where('strategy.data.wishes', null)
            ->where('strategy.data.mondays', [])
        );
    }

    public function test_the_state_of_this_week()
    {
        $this->createStrategyTables();
        $this->saveList('2026-12-28', 'done', '2026-12-28 00:02', '2026-12-28 01:00');
        $this->saveList('2027-01-04', 'trading', '2027-01-04 09:03', '2027-01-04 10:00', note: 'Without DDD: their prices were not complete.');
        $this->saveRun('2026-12-28 00:00', '2027-01-03 20:00', 'closed', null, '2027-01-03 20:00');
        $this->saveRun('2027-01-04 09:00', '2027-01-04 10:29', 'Trading hour');

        $this->travelTo('2027-01-04 10:30:00+00');
        $this->get(route('strategy'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('strategy.data.state', 'trading')
            ->where('strategy.data.situation', 'trading')
            ->where('strategy.data.list', [
                'monday' => '2027-01-04',
                'state' => 'trading',
                'decided_at' => '2027-01-04T09:03:00.000000Z',
                'trade_from' => '2027-01-04T10:00:00.000000Z',
                'trade_until' => '2027-01-04T11:00:00.000000Z',
                'coins' => 3,
                'note' => 'Without DDD: their prices were not complete.',
            ])
            ->where('strategy.data.next_monday', '2027-01-11T00:00:00.000000Z')
            ->where('strategy.data.program', [
                'running' => true,
                'started_at' => '2027-01-04T09:00:00.000000Z',
                'sign_at' => '2027-01-04T10:29:00.000000Z',
                'ended_at' => null,
                'doing' => 'Trading hour',
                'problem' => null,
            ])
            ->where('strategy.data.learned_until', '2027-03-31')
        );

        // One week later this list is an old one, and the new Monday has none.
        $this->travelTo('2027-01-11 07:00:00+00');
        $this->get(route('strategy'))->assertInertia(fn (Assert $page) => $page
            ->where('strategy.data.state', 'late')
            ->where('strategy.data.situation', 'stopped')
            ->where('strategy.data.list', null)
            ->where('strategy.data.program.running', false)
        );
    }

    public function test_the_reason_of_a_problem()
    {
        $this->createStrategyTables();
        $this->saveRun('2026-12-28 00:00', '2026-12-28 00:04', 'Deciding', 'The disk is full.');
        $this->travelTo('2026-12-28 00:05:00+00');

        $this->get(route('strategy'))->assertInertia(fn (Assert $page) => $page
            ->where('strategy.data.state', 'error')
            ->where('strategy.data.program.problem', 'The disk is full.')
            ->where('strategy.data.program.running', true)
        );
    }

    public function test_the_results_of_all_weeks()
    {
        $this->createStrategyTables();
        $this->saveList('2026-12-28', 'done', '2026-12-28 00:02', '2026-12-28 01:00');
        $this->saveList('2027-01-04', 'done', '2027-01-04 00:02', '2027-01-04 01:00');
        $this->saveList('2027-01-11', 'missed', null, null, note: 'The program did not run in this week.');
        $this->saveList('2027-01-18', 'done', '2027-01-18 09:02', '2027-01-18 10:00');
        $this->saveResult('2026-12-28', 'A', '2027-01-04 01:00', true, false, [900, -10, -40, -50]);
        $this->saveResult('2026-12-28', 'B', '2027-01-04 01:00', true, false, [800, -20, -40, -40]);
        $this->saveResult('2027-01-04', 'A', '2027-01-18 10:00', true, true, [500, 25, -38, -12], 'Closed because they have ended: CCC.');
        $this->saveResult('2027-01-04', 'B', '2027-01-18 10:00', true, true, [450, 20, -38, -7]);
        $this->saveResult('2027-01-18', 'A', '2027-01-20 16:01', false, true, [-600, 5, -20, -10]);
        $this->saveResult('2027-01-18', 'B', '2027-01-20 16:01', false, true, [-590, 6, -20, -6]);
        $this->travelTo('2027-01-20 17:00:00+00');

        $this->get(route('strategy'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('strategy.data.result.since', '2027-01-04')
            ->where('strategy.data.result.weeks', 2)
            ->where('strategy.data.result.latest', [
                'monday' => '2027-01-18',
                'begins' => '2027-01-18T10:00:00.000000Z',
                'until' => '2027-01-20T16:01:00.000000Z',
                'final' => false,
                'counts' => true,
                'accounts' => [
                    'A' => ['traded' => 70000, 'price' => -600, 'payments' => 5, 'fee' => -20, 'gap' => -10, 'result' => -625, 'together' => -150, 'note' => ''],
                    'B' => ['traded' => 70000, 'price' => -590, 'payments' => 6, 'fee' => -20, 'gap' => -6, 'result' => -610, 'together' => -185, 'note' => ''],
                ],
            ])
            ->where('strategy.data.result.curve', [
                ['time' => '2027-01-04T01:00:00.000000Z', 'A' => 0, 'B' => 0],
                ['time' => '2027-01-18T10:00:00.000000Z', 'A' => 475, 'B' => 425],
                ['time' => '2027-01-20T16:01:00.000000Z', 'A' => -150, 'B' => -185],
            ])
            ->has('strategy.data.mondays', 4)
            ->where('strategy.data.mondays.0.monday', '2027-01-18')
            ->where('strategy.data.mondays.0.result.accounts.B.result', -610)
            ->where('strategy.data.mondays.1', ['monday' => '2027-01-11', 'state' => 'missed', 'decided_at' => null, 'trade_from' => null, 'trade_until' => null, 'coins' => 0, 'note' => 'The program did not run in this week.', 'result' => null])
            ->where('strategy.data.mondays.2.result.final', true)
            ->where('strategy.data.mondays.2.result.accounts.A.note', 'Closed because they have ended: CCC.')
            ->where('strategy.data.mondays.2.result.accounts.A.together', 475)
            ->where('strategy.data.mondays.3.monday', '2026-12-28')
            ->where('strategy.data.mondays.3.result.counts', false)
            ->where('strategy.data.mondays.3.result.accounts.A.result', 800)
            ->where('strategy.data.mondays.3.result.accounts.A.together', null)
        );
    }

    public function test_only_the_rehearsal_has_a_result()
    {
        $this->createStrategyTables();
        $this->saveList('2026-12-28', 'done', '2026-12-28 00:02', '2026-12-28 01:00');
        $this->saveResult('2026-12-28', 'A', '2026-12-30 01:00', false, false, [900, -10, -40, -50]);
        $this->saveResult('2026-12-28', 'B', '2026-12-30 01:00', false, false, [800, -20, -40, -40]);

        $this->get(route('strategy'))->assertInertia(fn (Assert $page) => $page
            ->where('strategy.data.result.since', null)
            ->where('strategy.data.result.weeks', 0)
            ->where('strategy.data.result.curve', [])
            ->where('strategy.data.result.latest.monday', '2026-12-28')
            ->where('strategy.data.result.latest.counts', false)
        );
    }

    public function test_the_wish_list_and_what_has_changed()
    {
        $this->createStrategyTables();
        $this->saveList('2026-12-28', 'done', '2026-12-28 00:02', '2026-12-28 01:00');
        $this->saveWish('2026-12-28', 'AAA', 0.03);
        $this->saveWish('2026-12-28', 'BBB', 0.01);
        $this->saveWish('2026-12-28', 'CCC#2', -0.02);
        $this->saveWish('2026-12-28', 'DDD', 0);
        $this->saveList('2027-01-04', 'decided', '2027-01-04 00:02', '2027-01-04 01:00');
        $this->saveWish('2027-01-04', 'AAA', 0.0425, ['North' => 'AAA-1', 'South' => 'AAA-2']);
        $this->saveWish('2027-01-04', 'BBB', -0.05, ['North' => 'BBB-1']);
        $this->saveWish('2027-01-04', 'CCC#2', 0, ['North' => 'CCC-1']);
        $this->saveWish('2027-01-04', 'DDD', 0);
        $this->saveWish('2027-01-04', 'EEE', 0.01, ['South' => 'EEE-2']);
        $this->travelTo('2027-01-04 00:30:00+00');

        $this->get(route('strategy'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('strategy.data.money', 100000)
            ->where('strategy.data.wishes.monday', '2027-01-04')
            ->where('strategy.data.wishes.state', 'decided')
            ->where('strategy.data.wishes.before', '2026-12-28')
            ->where('strategy.data.wishes.traded', false)
            ->where('strategy.data.wishes.coins', [
                ['coin' => 'BBB', 'part' => -0.05, 'money' => -5000, 'before' => 1000, 'change' => -6000, 'exchanges' => ['North']],
                ['coin' => 'AAA', 'part' => 0.0425, 'money' => 4250, 'before' => 3000, 'change' => 1250, 'exchanges' => ['North', 'South']],
                ['coin' => 'EEE', 'part' => 0.01, 'money' => 1000, 'before' => 0, 'change' => 1000, 'exchanges' => ['South']],
                ['coin' => 'CCC', 'part' => 0, 'money' => 0, 'before' => -2000, 'change' => 2000, 'exchanges' => []],
            ])
        );

        // As soon as there is a result, the page knows which exchange holds the coin: AAA with two contracts at one of them. EEE could
        // not be bought, and the rest of CCC could not be sold.
        DB::connection('trade')->table('strategy.lists')->where('monday', '2027-01-04')->update(['state' => 'done']);
        $this->saveResult('2027-01-04', 'A', '2027-01-04 02:01', false, true, [0, 0, -5, -5]);
        $this->saveResult('2027-01-04', 'B', '2027-01-04 02:01', false, true, [0, 0, -5, -4]);
        $this->savePosition('2027-01-04', 'A', 'Elsewhere', 'AAA', 425);
        $this->savePosition('2027-01-04', 'B', 'South', 'AAA', 425);
        $this->savePosition('2027-01-04', 'B', 'South', 'AAA', 3, 'AAA-y');
        $this->savePosition('2027-01-04', 'B', 'North', 'AAA', 0);
        $this->savePosition('2027-01-04', 'B', 'North', 'BBB', -50);
        $this->savePosition('2027-01-04', 'B', 'South', 'BBB', 2);
        $this->savePosition('2027-01-04', 'B', 'North', 'CCC#2', -1);

        $this->get(route('strategy'))->assertInertia(fn (Assert $page) => $page
            ->where('strategy.data.wishes.traded', true)
            ->where('strategy.data.wishes.coins.0.exchanges', ['North', 'South'])
            ->where('strategy.data.wishes.coins.1.exchanges', ['South'])
            ->where('strategy.data.wishes.coins.2.exchanges', [])
            ->where('strategy.data.wishes.coins.3.exchanges', ['North'])
        );
    }

    public function test_after_a_missed_monday_the_last_list_stays()
    {
        $this->createStrategyTables();
        $this->saveList('2026-12-28', 'done', '2026-12-28 00:02', '2026-12-28 01:00');
        $this->saveWish('2026-12-28', 'AAA', 0.03);
        $this->saveList('2027-01-04', 'missed', '2027-01-07 22:02', '2027-01-07 23:00');
        $this->saveWish('2027-01-04', 'AAA', -0.01);
        $this->travelTo('2027-01-08 09:00:00+00');

        $this->get(route('strategy'))->assertInertia(fn (Assert $page) => $page
            ->where('strategy.data.state', 'missed')
            ->where('strategy.data.wishes.monday', '2026-12-28')
            ->where('strategy.data.wishes.before', null)
            ->where('strategy.data.wishes.coins.0.money', 3000)
            ->where('strategy.data.wishes.coins.0.change', 3000)
        );

        // The next list is compared with the one that was traded, not with the missed one.
        $this->saveList('2027-01-11', 'done', '2027-01-11 00:02', '2027-01-11 01:00');
        $this->saveWish('2027-01-11', 'AAA', 0.05);

        $this->get(route('strategy'))->assertInertia(fn (Assert $page) => $page
            ->where('strategy.data.wishes.monday', '2027-01-11')
            ->where('strategy.data.wishes.before', '2026-12-28')
            ->where('strategy.data.wishes.coins.0.change', 2000)
        );
    }

    public function test_the_version_in_charge()
    {
        $this->createStrategyTables();
        $this->saveList('2027-01-04', 'done', '2027-01-04 00:02', '2027-01-04 01:00');
        DB::connection('trade')->table('strategy.versions')->insert(['version' => 'version-2', 'commit' => 'b', 'since' => '2027-01-01 00:00+00']);
        DB::connection('trade')->table('strategy.lists')->insert(['version' => 'version-2', 'monday' => '2027-01-11', 'state' => 'missed']);
        DB::connection('trade')->table('strategy.results')->insert(['version' => 'version-2', 'monday' => '2027-01-11', 'account' => 'A', 'begins' => '2027-01-11 01:00+00', 'until' => '2027-01-11 02:00+00', 'final' => false, 'counts' => true, 'traded' => 0, 'price' => 9, 'payments' => 0, 'fee' => 0, 'gap' => 0]);

        $this->get(route('strategy'))->assertInertia(fn (Assert $page) => $page
            ->has('strategy.data.mondays', 1)
            ->where('strategy.data.mondays.0.monday', '2027-01-04')
            ->where('strategy.data.result.latest', null)
        );
    }

    private function saveList(string $monday, string $state, ?string $decided, ?string $from, string $note = ''): void
    {
        $quarter = $monday < '2027-01-01' ? '2026-10-01' : '2027-01-01';
        $db = DB::connection('trade');
        $db->table('strategy.versions')->insertOrIgnore(['version' => 'version-1', 'commit' => 'a', 'since' => '2026-12-28 00:00+00']);
        $db->table('strategy.learned')->insertOrIgnore(['version' => 'version-1', 'quarter' => $quarter, 'fingerprint' => 'x', 'settings' => '{}']);
        $db->table('strategy.lists')->insert([
            'version' => 'version-1',
            'monday' => $monday,
            'state' => $state,
            'decided_at' => $decided === null ? null : "{$decided}+00",
            'trade_from' => $from === null ? null : "{$from}+00",
            'trade_until' => $from === null ? null : CarbonImmutable::parse("{$from}+00")->addHour()->toIso8601String(),
            'quarter' => $decided === null ? null : $quarter,
            'coins' => $decided === null ? 0 : 3,
            'fingerprint' => $decided === null ? null : 'y',
            'note' => $note,
        ]);
    }

    private function saveRun(string $started, string $sign, string $doing, ?string $problem = null, ?string $ended = null): void
    {
        DB::connection('trade')->table('strategy.runs')->insert(['started_at' => "{$started}+00", 'sign_at' => "{$sign}+00", 'ended_at' => $ended === null ? null : "{$ended}+00", 'doing' => $doing, 'problem' => $problem]);
    }

    /**
     * @param  array{int, int, int, int}  $parts  price, payments, fee, gap
     */
    private function saveResult(string $monday, string $account, string $until, bool $final, bool $counts, array $parts, string $note = ''): void
    {
        $begins = DB::connection('trade')->table('strategy.lists')->where('monday', $monday)->value('trade_from');
        [$price, $payments, $fee, $gap] = $parts;
        DB::connection('trade')->table('strategy.results')->insert([
            'version' => 'version-1', 'monday' => $monday, 'account' => $account, 'begins' => $begins, 'until' => "{$until}+00", 'final' => $final, 'counts' => $counts,
            'traded' => 70000, 'price' => $price, 'payments' => $payments, 'fee' => $fee, 'gap' => $gap, 'note' => $note,
        ]);
    }

    /**
     * @param  array<string, string>  $offers
     */
    private function saveWish(string $monday, string $coin, float $part, array $offers = []): void
    {
        DB::connection('trade')->table('strategy.wishes')->insert(['version' => 'version-1', 'monday' => $monday, 'coin' => $coin, 'wish' => 0.5, 'part' => $part, 'price' => 10, 'offers' => json_encode((object) $offers)]);
    }

    private function savePosition(string $monday, string $account, string $exchange, string $coin, float $units, string $contract = ''): void
    {
        DB::connection('trade')->table('strategy.positions')->insert([
            'version' => 'version-1', 'monday' => $monday, 'account' => $account, 'exchange' => $exchange, 'contract' => $contract ?: "{$coin}-x", 'coin' => $coin, 'before' => 0, 'units' => $units,
            'traded' => 0, 'worth' => 0, 'price' => 0, 'payments' => 0, 'fee' => 0, 'gap' => 0, 'ended' => false,
        ]);
    }
}
