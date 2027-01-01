<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ThrowawayTradeDatabase;
use Tests\TestCase;

/**
 * What every page says at its top about money that has to go from one broker to another one, against a throwaway PostgreSQL
 * database with the engine's tables. All numbers are invented. The pool begins with $107,000, which the pages show as 100,000 euros.
 */
class MoneyNoticesTest extends TestCase
{
    use RefreshDatabase;
    use ThrowawayTradeDatabase;

    private const NOTHING = ['least_free' => 12_000, 'transfers' => [], 'nothing_free' => []];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createThrowawayTradeDatabase();
        $this->actingAs(User::factory()->create());
        $this->travelTo('2027-01-13 10:00:00+00');
        config()->set('trading.engine.url', 'http://engine.test');
        Http::fake(['http://engine.test/*' => Http::failedConnection()]);
    }

    protected function tearDown(): void
    {
        $this->dropThrowawayTradeDatabase();

        parent::tearDown();
    }

    public function test_every_page_shows_it()
    {
        $this->savePools();
        $this->saveTransfer('Kraken', 'Backpack EU', 8_988, 'little free', 11_663);

        foreach (['dashboard', 'strategy', 'protection', 'instances', 'positions', 'orders', 'history', 'history.fills', 'profile.edit', 'appearance.edit'] as $name) {
            $this->get(route($name))->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('money.readable', true)
                ->where('money.data', [
                    'least_free' => 12_000,
                    'transfers' => [['from' => 'Kraken', 'to' => 'Backpack EU', 'amount' => 8_400, 'reason' => 'little free', 'free' => 10_900, 'sent_at' => '2027-01-13T09:49:00.000000Z', 'arrives_at' => '2027-01-25T09:49:00.000000Z', 'needed' => true]],
                    'nothing_free' => [],
                ])
            );
        }
    }

    public function test_nobody_sees_it_without_a_login()
    {
        $this->savePools();
        $this->saveTransfer('Kraken', 'Backpack EU', 8_988, 'little free', 11_663);
        auth()->logout();

        $this->get(route('login'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('money', null));
    }

    public function test_it_is_needed_for_a_day_and_then_on_its_way_until_it_has_arrived()
    {
        $this->savePools();
        $this->saveTransfer('Kraken', 'Backpack EU', 8_988, 'order refused', 12_893.50, sentAt: '2027-01-13 09:49:00+00', arrivesAt: '2027-01-25 09:49:00+00');

        foreach (['2027-01-13 09:49:00+00' => true, '2027-01-14 09:48:59+00' => true, '2027-01-14 09:49:00+00' => false, '2027-01-25 09:48:59+00' => false] as $now => $needed) {
            $this->travelTo($now);
            $this->assertSame([['order refused', 12_050, $needed]], array_map(fn (array $one) => [$one['reason'], $one['free'], $one['needed']], $this->money()['transfers']), $now);
        }
        $this->travelTo('2027-01-25 09:49:00+00');
        $this->assertSame(self::NOTHING, $this->money(), 'it has arrived');
    }

    public function test_only_what_is_moved_within_the_pool_that_counts()
    {
        $this->savePools();
        $this->saveTransfer(null, 'Kraken', 35_666.67, 'beginning', null);
        $this->saveTransfer('Kraken', 'OKX Europe', 5_350, 'little free', 9_630, pool: 'version-2');
        $this->assertSame(self::NOTHING, $this->money());

        $this->saveTransfer('Backpack EU', 'Newcomer', 8_881, 'new broker', 0, sentAt: '2027-01-12 08:00+00');
        $this->saveTransfer('Kraken', 'Newcomer', 8_774, 'new broker', 0, sentAt: '2027-01-12 08:00+00');
        $this->saveTransfer('North', 'OKX Europe', 12_345.67, 'off the list', 26_785.66, sentAt: '2027-01-13 08:00+00');
        $this->assertSame([['North', 'OKX Europe', 11_538.01, true], ['Backpack EU', 'Newcomer', 8_300, false], ['Kraken', 'Newcomer', 8_200, false]], array_map(fn (array $one) => [$one['from'], $one['to'], $one['amount'], $one['needed']], $this->money()['transfers']), 'the newest first');
    }

    public function test_nothing_is_free_any_more_at_a_broker()
    {
        $this->savePools();
        $this->assertSame([], $this->money()['nothing_free'], 'before there is a value');
        $this->saveValue('2027-01-13 09:19+00', ['Kraken' => -900, 'Newcomer' => 0, 'North' => null, 'OKX Europe' => 100]);
        $this->saveValue('2027-01-13 09:29+00', ['Kraken' => 200, 'Newcomer' => 0, 'North' => null, 'OKX Europe' => -100]);
        $this->saveValue('2027-01-13 09:39+00', ['Kraken' => 100, 'Newcomer' => 0, 'North' => null, 'OKX Europe' => 200]);
        $this->saveValue('2027-01-13 09:49+00', ['Kraken' => -100], pool: 'version-2');
        $this->assertSame([], $this->money()['nothing_free'], 'one wrong price must not alarm anybody, and a new broker has had nothing yet');

        $this->saveValue('2027-01-13 09:49+00', ['Kraken' => -100, 'Newcomer' => 0, 'North' => null, 'OKX Europe' => -300]);
        $this->assertSame(['OKX Europe'], $this->money()['nothing_free']);
        $this->saveValue('2027-01-13 09:59+00', ['Kraken' => -100, 'Newcomer' => 0, 'North' => null, 'OKX Europe' => -300]);
        $this->assertSame(['Kraken', 'OKX Europe'], $this->money()['nothing_free']);
    }

    /**
     * The new dashboard may be there before the new engine has been started.
     */
    public function test_a_database_from_before_money_could_be_moved()
    {
        $this->assertSame(self::NOTHING, $this->money());
    }

    public function test_every_page_works_when_the_database_cannot_be_read()
    {
        $this->dropThrowawayTradeDatabase();
        config()->set('database.connections.trade.database', 'trade_web_test_missing');

        foreach (['dashboard', 'positions', 'profile.edit'] as $name) {
            $this->get(route($name))->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('money.readable', false)
                ->where('money.data', null)
                ->where('money.error', fn (string $error) => str_contains($error, 'trade_web_test_missing'))
            );
        }
    }

    /**
     * @return array{least_free: float|int, transfers: list<array<string, mixed>>, nothing_free: list<string>}
     */
    private function money(): array
    {
        $found = [];
        $this->get(route('positions'))->assertOk()->assertInertia(function (Assert $page) use (&$found) {
            $page->where('money.readable', true);
            $found = $page->toArray()['props']['money']['data'];
        });

        return $found;
    }

    private function savePools(): void
    {
        $this->createProtectionTables();
        foreach (['pool', 'version-2'] as $name) {
            DB::connection('trade')->table('trading.pools')->insert(['name' => $name, 'money' => 107_000, 'opened_at' => '2027-01-02 18:00+00', 'highest' => 107_000, 'highest_at' => '2027-01-02 18:00+00']);
        }
    }

    private function saveTransfer(?string $from, string $to, float $dollars, string $reason, ?float $free, string $sentAt = '2027-01-13 09:49+00', ?string $arrivesAt = null, string $pool = 'pool'): void
    {
        DB::connection('trade')->table('trading.transfers')->insert([
            'pool' => $pool, 'sender' => $from, 'receiver' => $to, 'amount' => $dollars, 'reason' => $reason, 'free' => $free,
            'sent_at' => $sentAt, 'arrives_at' => $arrivesAt ?? DB::raw("timestamptz '{$sentAt}' + interval '12 days'"),
        ]);
    }

    /**
     * @param  array<string, int|null>  $free  dollars at each broker. null: the engine does not know it
     */
    private function saveValue(string $at, array $free, string $pool = 'pool'): void
    {
        $brokers = array_map(fn (?int $dollars) => ['money' => 30_000, 'blocked' => $dollars === null ? null : 30_000 - $dollars, 'free' => $dollars], $free);
        DB::connection('trade')->table('trading.equity')->insert(['time' => $at, 'instance_id' => $pool, 'realized_pnl' => 0, 'unrealized_pnl' => 0, 'simulated' => true, 'brokers' => json_encode($brokers)]);
    }
}
