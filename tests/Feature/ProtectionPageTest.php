<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ThrowawayTradeDatabase;
use Tests\TestCase;

/**
 * The page "Protection" and its notes on other pages, against a throwaway PostgreSQL database with the engine's tables and a
 * pretend engine. All numbers are invented. Every pool begins with $107,000, which the pages show as 100,000 euros. The first
 * version trades with the pool that counts, as in the engine, and each of the others with one that has its own name.
 */
class ProtectionPageTest extends TestCase
{
    use RefreshDatabase;
    use ThrowawayTradeDatabase;

    private const ENGINE = 'http://engine.test';

    /**
     * A Wednesday. The week has begun on Monday, 11 January 2027.
     */
    private const NOW = '2027-01-13 10:00:00+00';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createThrowawayTradeDatabase();
        $this->actingAs(User::factory()->create());
        $this->travelTo(self::NOW);
        config()->set('trading.engine.url', self::ENGINE);
        Http::fake([self::ENGINE.'/*' => Http::failedConnection()]);
    }

    protected function tearDown(): void
    {
        $this->dropThrowawayTradeDatabase();

        parent::tearDown();
    }

    public function test_only_after_login()
    {
        auth()->logout();

        $this->get('/protection')->assertRedirect(route('login'));
    }

    public function test_before_the_engine_has_created_its_tables()
    {
        $this->get(route('protection'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Protection')
            ->where('protection.readable', true)
            ->where('protection.data', null)
        );
        $this->assertNotes(['kill_switch' => null, 'stopped' => [], 'refused' => 0]);
    }

    /**
     * The new dashboard may be there before the new engine has been started.
     */
    public function test_a_database_from_before_there_was_a_pool()
    {
        $this->createProtectionTables();
        DB::connection('trade')->statement('DROP TABLE trading.pools, trading.transfers CASCADE');

        $this->get(route('protection'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('protection.readable', true)->where('protection.data', null));
        $this->assertNotes(['kill_switch' => null, 'stopped' => [], 'refused' => 0]);
    }

    public function test_it_says_so_when_the_database_cannot_be_read()
    {
        $this->dropThrowawayTradeDatabase();
        config()->set('database.connections.trade.database', 'trade_web_test_missing');

        $this->get(route('protection'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('protection.readable', false)
            ->where('protection.data', null)
            ->where('protection.error', fn (string $error) => str_contains($error, 'trade_web_test_missing'))
        );
        $this->get(route('dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('notes.readable', false)
            ->where('notes.error', fn (string $error) => str_contains($error, 'trade_web_test_missing'))
        );
    }

    public function test_before_a_version_has_an_account()
    {
        $this->createProtectionTables();

        $this->get(route('protection'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('protection.data', [
                'checked_at' => '2027-01-13T10:00:00.000000Z',
                'money' => 100_000,
                'kill_switch' => ['engaged' => false, 'reason' => '', 'since' => null],
                'limits' => [],
                'standards' => [],
                'versions' => [],
                'refused' => ['since' => '2027-01-11T00:00:00.000000Z', 'count' => 0, 'orders' => []],
                'history' => [],
            ])
        );
    }

    public function test_how_far_a_version_is_away_from_its_stop()
    {
        $this->createProtectionTables();
        // The newest value comes from one wrong price. The middle one counts, as it does for the engine.
        $this->saveAccount('version-1', [109_140, 108_070, 21_400], highest: 112_350);
        $this->saveLimit('version-1', 'largest_fall', 0.2);

        $this->get(route('protection'))->assertInertia(fn (Assert $page) => $page
            ->where('protection.data.versions', [[
                'name' => 'version-1',
                'valued_at' => '2027-01-13T09:49:00.000000Z',
                'value' => 101_000,
                'highest' => 105_000,
                'highest_at' => '2027-01-08T12:19:00.000000Z',
                'limits' => ['largest_fall' => 0.2],
                'standards' => ['largest_fall' => 0.2],
                'last_list' => null,
                'stop' => null,
                'open_positions' => 0,
            ]])
        );
    }

    public function test_who_has_begun_first_comes_first()
    {
        $this->createProtectionTables();
        $this->saveAccount('version-1', [107_000], highest: 107_000);
        $this->saveAccount('version-2', [107_000], highest: 107_000);
        DB::connection('trade')->table('trading.accounts')->where('instance_id', 'version-2')->update(['opened_at' => '2027-01-02 17:00+00']);

        $this->get(route('protection'))->assertInertia(fn (Assert $page) => $page
            ->where('protection.data.versions.0.name', 'version-2')
            ->where('protection.data.versions.1.name', 'version-1')
        );
    }

    public function test_the_first_values_of_an_account()
    {
        $this->createProtectionTables();
        $this->saveAccount('version-1', [], highest: 107_000, valuedAt: null);
        $this->saveAccount('version-2', [96_300], highest: 107_000);
        $this->saveAccount('version-3', [96_300, 85_600], highest: 107_000);

        $this->get(route('protection'))->assertInertia(fn (Assert $page) => $page
            ->where('protection.data.versions.0.value', 100_000)
            ->where('protection.data.versions.0.valued_at', null)
            ->where('protection.data.versions.1.value', 100_000)
            ->where('protection.data.versions.2.value', 90_000)
        );
    }

    public function test_the_newest_number_of_each_limit_counts_and_every_change_is_shown()
    {
        $this->createProtectionTables();
        $this->saveAccount('version-1');
        $this->saveAccount('version-2');
        $this->saveLimit(null, 'most_orders_a_minute', 150);
        $this->saveLimit('version-1', 'list_most_in_one_coin', 0.05);
        $this->saveLimit('version-1', 'largest_fall', 0.2);
        $this->saveLimit('version-2', 'largest_fall', 0.3);
        $this->saveLimit('version-1', 'list_most_in_one_coin', 0.07, before: 0.05, at: '2027-01-12 08:00+00');
        $this->saveLimit(null, 'most_orders_a_minute', 300, before: 150, at: '2027-01-12 09:00+00');
        $this->saveLimit('version-1', 'list_most_in_one_coin', 0.06, before: 0.07, at: '2027-01-13 07:00+00');

        $this->get(route('protection'))->assertInertia(fn (Assert $page) => $page
            ->where('protection.data.limits', ['most_orders_a_minute' => 300])
            ->where('protection.data.standards', ['most_orders_a_minute' => 150])
            ->where('protection.data.versions.0.limits', ['largest_fall' => 0.2, 'list_most_in_one_coin' => 0.06])
            ->where('protection.data.versions.0.standards', ['largest_fall' => 0.2, 'list_most_in_one_coin' => 0.05])
            ->where('protection.data.versions.1.limits', ['largest_fall' => 0.3])
            ->where('protection.data.versions.1.standards', ['largest_fall' => 0.3])
            ->where('protection.data.history', [
                ['at' => '2027-01-13T07:00:00.000000Z', 'what' => 'limit', 'version' => 'version-1', 'limit' => 'list_most_in_one_coin', 'before' => 0.07, 'after' => 0.06, 'reason' => null],
                ['at' => '2027-01-12T09:00:00.000000Z', 'what' => 'limit', 'version' => null, 'limit' => 'most_orders_a_minute', 'before' => 150, 'after' => 300, 'reason' => null],
                ['at' => '2027-01-12T08:00:00.000000Z', 'what' => 'limit', 'version' => 'version-1', 'limit' => 'list_most_in_one_coin', 'before' => 0.05, 'after' => 0.07, 'reason' => null],
            ])
        );
    }

    public function test_the_newest_wish_list_of_each_version()
    {
        $this->createProtectionTables();
        $this->saveAccount('version-1');
        $this->saveAccount('version-2');
        $this->saveAccount('version-3');
        $this->saveAccount('version-4');
        $this->saveList('version-1', '2027-01-04', ['AAA' => 0.75, 'BBB' => 0.125, 'CCC' => 0.125, 'DDD' => 0.5]);
        $this->saveList('version-1', '2027-01-11', ['AAA' => 0.25, 'BBB' => -0.5, 'CCC' => 0]);
        $this->saveList('version-2', '2027-01-04', ['AAA' => 0.0625]);
        $this->saveList('version-3', '2027-01-11', ['AAA' => 1]);

        $this->get(route('protection'))->assertInertia(fn (Assert $page) => $page
            ->where('protection.data.versions.0.last_list', ['monday' => '2027-01-11', 'values' => ['list_most_in_one_coin' => 0.5, 'list_most_together' => 0.75, 'list_fewest_coins' => 2]])
            ->where('protection.data.versions.1.last_list', ['monday' => '2027-01-04', 'values' => ['list_most_in_one_coin' => 0.0625, 'list_most_together' => 0.0625, 'list_fewest_coins' => 1]])
            ->where('protection.data.versions.2.last_list', ['monday' => '2027-01-11', 'values' => ['list_most_in_one_coin' => 1, 'list_most_together' => 1, 'list_fewest_coins' => 1]])
            ->where('protection.data.versions.3.last_list', null)
        );
    }

    public function test_a_version_that_is_stopped_and_what_it_still_holds()
    {
        $this->createProtectionTables();
        $this->saveAccount('version-1', [85_600, 85_600, 86_670], highest: 107_000);
        $this->saveAccount('version-2');
        $this->saveStop('version-1', '2027-01-05 03:09+00', value: 80_250, highest: 107_000, fall: 21_400, wentOnAt: '2027-01-06 08:00+00');
        $this->saveStop('version-1', '2027-01-13 09:39+00', value: 85_600, highest: 107_000, fall: 21_400);
        $this->saveStop('version-2', '2027-01-04 03:19+00', value: 53_500, highest: 107_000, fall: 53_500, wentOnAt: '2027-01-04 09:00+00');
        $this->saveTrade('version-1', 'North', 'AAA-1', 0.3);
        $this->saveTrade('version-1', 'North', 'AAA-1', -0.1);
        $this->saveTrade('version-1', 'South', 'AAA-1', -5);
        $this->saveTrade('version-1', 'North', 'BBB-1', 0.1);           // closed again: 0.1 + 0.2 - 0.3 must be nothing
        $this->saveTrade('version-1', 'North', 'BBB-1', 0.2);
        $this->saveTrade('version-1', 'North', 'BBB-1', -0.3);
        $this->saveTrade('version-2', 'North', 'CCC-1', 7);
        $this->saveTrade('version-1', null, null, null);                // from the time before the contracts

        $this->get(route('protection'))->assertInertia(fn (Assert $page) => $page
            ->where('protection.data.versions.0.stop', ['at' => '2027-01-13T09:39:00.000000Z', 'value' => 80_000, 'highest' => 100_000, 'largest_fall' => 20_000])
            ->where('protection.data.versions.0.open_positions', 2)
            ->where('protection.data.versions.1.stop', null)
            ->where('protection.data.versions.1.open_positions', 0)
            ->where('protection.data.history', [
                ['at' => '2027-01-13T09:39:00.000000Z', 'what' => 'stopped', 'version' => 'version-1', 'limit' => null, 'before' => 100_000, 'after' => 80_000, 'reason' => null],
                ['at' => '2027-01-06T08:00:00.000000Z', 'what' => 'went on', 'version' => 'version-1', 'limit' => null, 'before' => null, 'after' => null, 'reason' => null],
                ['at' => '2027-01-05T03:09:00.000000Z', 'what' => 'stopped', 'version' => 'version-1', 'limit' => null, 'before' => 100_000, 'after' => 75_000, 'reason' => null],
                ['at' => '2027-01-04T09:00:00.000000Z', 'what' => 'went on', 'version' => 'version-2', 'limit' => null, 'before' => null, 'after' => null, 'reason' => null],
                ['at' => '2027-01-04T03:19:00.000000Z', 'what' => 'stopped', 'version' => 'version-2', 'limit' => null, 'before' => 100_000, 'after' => 50_000, 'reason' => null],
            ])
        );
        $this->assertNotes(['kill_switch' => null, 'stopped' => ['version-1'], 'refused' => 0]);
    }

    public function test_the_orders_that_a_limit_has_refused_since_monday()
    {
        $this->createProtectionTables();
        $this->saveAccount('version-1');
        $this->saveOrder('AAA', '2027-01-10 23:59:59+00', 'last week');
        $this->saveOrder('BBB', '2027-01-11 00:00:00+00', 'too much in one coin');
        $this->saveOrder('CCC', '2027-01-11 01:20:03+00', 'too many', turn: 2);
        $this->saveOrder('DDD', '2027-01-11 01:30:00+00', 'below the smallest order', refused: false);

        $this->get(route('protection'))->assertInertia(fn (Assert $page) => $page
            ->where('protection.data.refused', ['since' => '2027-01-11T00:00:00.000000Z', 'count' => 2, 'orders' => [
                ['at' => '2027-01-11T01:20:03.000000Z', 'version' => 'version-1', 'coin' => 'CCC', 'exchange' => 'North', 'part' => 3, 'reason' => 'too many'],
                ['at' => '2027-01-11T00:00:00.000000Z', 'version' => 'version-1', 'coin' => 'BBB', 'exchange' => 'North', 'part' => 1, 'reason' => 'too much in one coin'],
            ]])
        );
        $this->assertNotes(['kill_switch' => null, 'stopped' => [], 'refused' => 2]);
    }

    public function test_only_the_newest_lines_are_shown_but_all_refused_orders_are_counted()
    {
        $this->createProtectionTables();
        $this->saveAccount('version-1');
        DB::connection('trade')->statement("INSERT INTO trading.orders (client_order_id, instance_id, symbol, updated_at, turn, exchange, limit_reached) SELECT n::text, 'version-1', 'C' || n, timestamptz '2027-01-11 01:00+00' + n * interval '1 second', 0, 'North', true FROM generate_series(1, 130) AS n");
        DB::connection('trade')->statement("INSERT INTO trading.kill_switch (changed_at, engaged, reason) SELECT timestamptz '2027-01-12 01:00+00' + n * interval '1 minute', n % 2 = 1, 'number ' || n FROM generate_series(1, 130) AS n");

        $this->get(route('protection'))->assertInertia(fn (Assert $page) => $page
            ->where('protection.data.refused.count', 130)
            ->has('protection.data.refused.orders', 100)
            ->where('protection.data.refused.orders.0.coin', 'C130')
            ->has('protection.data.history', 100)
            ->where('protection.data.history.0.reason', 'number 130')
        );
        $this->assertNotes(['kill_switch' => null, 'stopped' => [], 'refused' => 130]);
    }

    public function test_the_kill_switch()
    {
        $this->createProtectionTables();
        DB::connection('trade')->table('trading.kill_switch')->insert(['changed_at' => '2027-01-13 08:00+00', 'engaged' => true, 'reason' => 'a strange price']);

        $this->get(route('protection'))->assertInertia(fn (Assert $page) => $page
            ->where('protection.data.kill_switch', ['engaged' => true, 'reason' => 'a strange price', 'since' => '2027-01-13T08:00:00.000000Z'])
            ->where('protection.data.history.0', ['at' => '2027-01-13T08:00:00.000000Z', 'what' => 'engaged', 'version' => null, 'limit' => null, 'before' => null, 'after' => null, 'reason' => 'a strange price'])
        );
        $this->assertNotes(['kill_switch' => 'a strange price', 'stopped' => [], 'refused' => 0]);

        DB::connection('trade')->table('trading.kill_switch')->insert(['changed_at' => '2027-01-13 08:30+00', 'engaged' => false, 'reason' => '']);

        $this->get(route('protection'))->assertInertia(fn (Assert $page) => $page
            ->where('protection.data.kill_switch.engaged', false)
            ->where('protection.data.history.0.what', 'released')
        );
        $this->assertNotes(['kill_switch' => null, 'stopped' => [], 'refused' => 0]);
    }

    public function test_the_engine_says_which_numbers_are_allowed()
    {
        $fall = ['value' => 0.3, 'standard' => 0.2, 'smallest' => 0.05, 'largest' => 0.5, 'whole' => false];
        $orders = ['value' => 150, 'standard' => 150, 'smallest' => 30, 'largest' => 600, 'whole' => true];
        $this->pretendEngine(Http::response([
            'kill_switch' => ['engaged' => true, 'reason' => 'too many orders'],
            'limits' => ['most_orders_a_minute' => $orders],
            'versions' => [['name' => 'version-1', 'limits' => ['largest_fall' => $fall], 'stopped' => null]],
        ]));

        $this->get(route('protection'))->assertInertia(fn (Assert $page) => $page
            ->where('engine.reachable', true)
            ->where('engine.data', [
                'kill_switch' => ['engaged' => true, 'reason' => 'too many orders'],
                'limits' => ['most_orders_a_minute' => ['standard' => 150, 'smallest' => 30, 'largest' => 600, 'whole' => true]],
                'versions' => ['version-1' => ['largest_fall' => ['standard' => 0.2, 'smallest' => 0.05, 'largest' => 0.5, 'whole' => false]]],
            ])
        );
    }

    public function test_the_numbers_are_there_when_the_engine_is_off()
    {
        $this->createProtectionTables();
        $this->saveAccount('version-1');

        $this->get(route('protection'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('engine.reachable', false)
            ->where('engine.error', 'The engine does not answer at '.self::ENGINE.'.')
            ->has('protection.data.versions', 1)
        );
    }

    public function test_an_engine_from_before_the_protection()
    {
        $this->pretendEngine(Http::response(['error' => 'not found'], 404));

        $this->get(route('protection'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('engine.reachable', false)
            ->where('engine.error', 'This engine has no protection yet: start it again from a new build.')
        );
    }

    /**
     * What the pages "Overview" and "Strategy" get for their red notes.
     *
     * @param  array{kill_switch: string|null, stopped: list<string>, refused: int}  $expected
     */
    private function assertNotes(array $expected): void
    {
        foreach (['dashboard', 'strategy'] as $name) {
            $this->get(route($name))->assertOk()->assertInertia(fn (Assert $page) => $page->where('notes.readable', true)->where('notes.data', $expected));
        }
    }

    private function pretendEngine(mixed $answer): void
    {
        Http::swap(new Factory);
        Http::fake([self::ENGINE.'/protection' => $answer]);
    }

    /**
     * @param  list<int>  $values  in dollars, the newest is the last one
     */
    private function saveAccount(string $version, array $values = [107_000, 107_000, 107_000], int $highest = 107_000, ?string $valuedAt = '2027-01-13 09:49+00'): void
    {
        DB::connection('trade')->table('trading.pools')->insert([
            'name' => self::poolOf($version), 'money' => 107_000, 'opened_at' => '2027-01-02 18:00+00', 'valued_at' => $valuedAt,
            'last_values' => '{'.implode(',', $values).'}', 'highest' => $highest, 'highest_at' => '2027-01-08 12:19+00',
        ]);
        DB::connection('trade')->table('trading.accounts')->insert(['instance_id' => $version, 'pool' => self::poolOf($version), 'opened_at' => '2027-01-02 18:00+00']);
    }

    private static function poolOf(string $version): string
    {
        return $version === 'version-1' ? 'pool' : $version;
    }

    private function saveLimit(?string $version, string $name, float $value, ?float $before = null, string $at = '2027-01-02 18:00+00'): void
    {
        DB::connection('trade')->table('trading.limits')->insert(['instance_id' => $version, 'name' => $name, 'changed_at' => $at, 'before' => $before, 'value' => $value]);
    }

    /**
     * @param  array<string, float|int>  $parts  coin => part of the money
     */
    private function saveList(string $version, string $monday, array $parts): void
    {
        DB::connection('trade')->table('trading.wish_lists')->insert(['instance_id' => $version, 'monday' => $monday]);
        foreach ($parts as $coin => $part) {
            DB::connection('trade')->table('trading.wishes')->insert(['instance_id' => $version, 'monday' => $monday, 'coin' => $coin, 'part' => $part]);
        }
    }

    private function saveStop(string $version, string $at, int $value, int $highest, int $fall, ?string $wentOnAt = null): void
    {
        DB::connection('trade')->table('trading.stops')->insert(['pool' => self::poolOf($version), 'stopped_at' => $at, 'value' => $value, 'highest' => $highest, 'largest_fall' => $fall, 'went_on_at' => $wentOnAt]);
    }

    private function saveTrade(string $version, ?string $exchange, ?string $contract, ?float $contracts): void
    {
        DB::connection('trade')->table('trading.fills')->insert([
            'instance_id' => $version, 'client_order_id' => uniqid(more_entropy: true), 'symbol' => 'ANY', 'side' => 'buy', 'quantity' => 1, 'price' => 100, 'fill_time' => '2027-01-11 01:00+00',
            'exchange' => $exchange, 'contract' => $contract, 'contracts' => $contracts,
        ]);
    }

    private function saveOrder(string $coin, string $at, string $reason, int $turn = 0, bool $refused = true): void
    {
        DB::connection('trade')->table('trading.orders')->insert([
            'client_order_id' => uniqid(more_entropy: true), 'instance_id' => 'version-1', 'symbol' => $coin, 'updated_at' => $at, 'reason' => $reason, 'turn' => $turn, 'exchange' => 'North', 'limit_reached' => $refused,
        ]);
    }
}
