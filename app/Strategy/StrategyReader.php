<?php

namespace App\Strategy;

use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;

/**
 * Reads what the weekly program has written into the engine's database, in the schema `strategy` (connection "trade", a
 * read-only login). The program creates the tables; the columns read here are the contract with it.
 *
 * Every week has two results: account A as in the final test of the strategy, account B at the exchanges we can use.
 *
 * @phpstan-type WishList array{monday: string, state: string, decided_at: CarbonImmutable|null, trade_from: CarbonImmutable|null, trade_until: CarbonImmutable|null, coins: int, note: string}
 * @phpstan-type Account array{traded: float, price: float, payments: float, fee: float, gap: float, result: float, together: float|null, note: string}
 * @phpstan-type Week array{monday: string, begins: CarbonImmutable, until: CarbonImmutable, final: bool, counts: bool, accounts: array<string, Account>}
 * @phpstan-type Run array{started_at: CarbonImmutable, sign_at: CarbonImmutable, ended_at: CarbonImmutable|null, doing: string, problem: string|null}
 */
class StrategyReader
{
    /**
     * Euros of play money with which every week begins. The parts of a wish list are parts of this amount.
     */
    public const MONEY = 100_000;

    public function __construct(private readonly ConnectionInterface $db) {}

    /**
     * Everything the page shows, or null as long as the weekly program has not created all its tables.
     *
     * @return array<string, mixed>|null
     */
    public function page(CarbonImmutable $now): ?array
    {
        if (! $this->select("SELECT to_regclass('strategy.positions') IS NOT NULL AS there")[0]['there']) {
            return null;
        }

        // There is only one version so far. When others run beside it, the page has to know which one is in charge.
        $version = (string) ($this->select('SELECT version FROM strategy.versions ORDER BY since, version LIMIT 1')[0]['version'] ?? '');
        $run = $this->lastRun();
        $lists = $this->lists($version);
        $weeks = $this->weeks($version);
        $monday = WeekState::monday($now);
        $list = $lists[$monday->toDateString()] ?? null;
        $situation = WeekState::situation($now, $lists !== [], $list, $run);

        return [
            'checked_at' => $now,
            'money' => self::MONEY,
            'state' => WeekState::STATES[$situation],
            'situation' => $situation,
            'list' => $list,
            'next_monday' => $monday->addWeek(),
            'last_start' => WeekState::lastStart($now),
            'learned_until' => $this->learnedUntil($version),
            'program' => $run === null ? null : ['running' => WeekState::isRunning($now, $run), ...$run],
            'result' => $this->result($weeks),
            'wishes' => $this->wishes($version, $lists, $weeks),
            'mondays' => array_map(fn (array $one) => [...$one, 'result' => $weeks[$one['monday']] ?? null], array_values($lists)),
        ];
    }

    /**
     * The last start of the weekly program.
     *
     * @return Run|null
     */
    private function lastRun(): ?array
    {
        $rows = $this->select('SELECT started_at, sign_at, ended_at, doing, problem FROM strategy.runs ORDER BY run DESC LIMIT 1');

        return $rows === [] ? null : [
            'started_at' => CarbonImmutable::parse($rows[0]['started_at']),
            'sign_at' => CarbonImmutable::parse($rows[0]['sign_at']),
            'ended_at' => self::moment($rows[0]['ended_at']),
            'doing' => (string) $rows[0]['doing'],
            'problem' => $rows[0]['problem'] === null ? null : (string) $rows[0]['problem'],
        ];
    }

    /**
     * The last day for which the version has learned. It learns for three months at a time.
     */
    private function learnedUntil(string $version): ?string
    {
        $quarter = self::moment($this->select('SELECT max(quarter) AS quarter FROM strategy.learned WHERE version = ?', [$version])[0]['quarter']);

        return $quarter?->addMonths(3)->subDay()->toDateString();
    }

    /**
     * All Mondays, newest first: what was decided and traded when, or why not.
     *
     * @return array<string, WishList> Monday => its list
     */
    private function lists(string $version): array
    {
        $lists = [];
        foreach ($this->select('SELECT monday, state, decided_at, trade_from, trade_until, coins, note FROM strategy.lists WHERE version = ? ORDER BY monday DESC', [$version]) as $row) {
            $lists[(string) $row['monday']] = [
                'monday' => (string) $row['monday'],
                'state' => (string) $row['state'],
                'decided_at' => self::moment($row['decided_at']),
                'trade_from' => self::moment($row['trade_from']),
                'trade_until' => self::moment($row['trade_until']),
                'coins' => (int) $row['coins'],
                'note' => (string) $row['note'],
            ];
        }

        return $lists;
    }

    /**
     * The results of all weeks, oldest first. "together" is what all weeks that count have brought until then, null before
     * the first of them.
     *
     * @return array<string, Week> Monday => its week
     */
    private function weeks(string $version): array
    {
        $weeks = [];
        $together = [];
        foreach ($this->select('SELECT monday, account, begins, until, final, counts, traded, price, payments, fee, gap, result, note FROM strategy.results WHERE version = ? ORDER BY monday, account', [$version]) as $row) {
            [$monday, $account, $counts] = [(string) $row['monday'], (string) $row['account'], (bool) $row['counts']];
            if ($counts) {
                $together[$account] = ($together[$account] ?? 0.0) + (float) $row['result'];
            }
            $weeks[$monday] ??= ['monday' => $monday, 'begins' => CarbonImmutable::parse($row['begins']), 'until' => CarbonImmutable::parse($row['until']), 'final' => (bool) $row['final'], 'counts' => $counts, 'accounts' => []];
            $weeks[$monday]['accounts'][$account] = [
                'traded' => (float) $row['traded'],
                'price' => (float) $row['price'],
                'payments' => (float) $row['payments'],
                'fee' => (float) $row['fee'],
                'gap' => (float) $row['gap'],
                'result' => (float) $row['result'],
                'together' => $together[$account] ?? null,
                'note' => (string) $row['note'],
            ];
        }

        return $weeks;
    }

    /**
     * What has been earned: since the first week that counts, and in the latest week. The curve begins with nothing at the
     * first trading hour and has one point for the end of every week.
     *
     * @param  array<string, Week>  $weeks
     * @return array{since: string|null, weeks: int, latest: Week|null, curve: list<array{time: CarbonImmutable, A: float|null, B: float|null}>}
     */
    private function result(array $weeks): array
    {
        $counting = array_filter($weeks, fn (array $week) => $week['counts']);
        $since = array_key_first($counting);
        $curve = $since === null ? [] : [['time' => $counting[$since]['begins'], 'A' => 0.0, 'B' => 0.0]];
        foreach ($counting as $week) {
            $curve[] = ['time' => $week['until'], 'A' => $week['accounts']['A']['together'], 'B' => $week['accounts']['B']['together']];
        }

        return ['since' => $since, 'weeks' => count($counting), 'latest' => $weeks === [] ? null : end($weeks), 'curve' => $curve];
    }

    /**
     * The newest wish list that was not missed, compared with the last one that was traded before it. Coins that are not
     * wished any more are at the end, with nothing. The exchanges are those that hold the coin (account B); before the first
     * result those that offer it.
     *
     * @param  array<string, WishList>  $lists
     * @param  array<string, Week>  $weeks
     * @return array<string, mixed>|null
     */
    private function wishes(string $version, array $lists, array $weeks): ?array
    {
        $list = array_values(array_filter($lists, fn (array $one) => $one['state'] !== 'missed'))[0] ?? null;
        if ($list === null) {
            return null;
        }
        $monday = $list['monday'];
        $before = array_values(array_filter($lists, fn (array $one) => $one['state'] === 'done' && $one['monday'] < $monday))[0]['monday'] ?? null;
        $traded = isset($weeks[$monday]);

        $coins = array_map(function (array $row) use ($traded): array {
            [$money, $before] = [round($row['part'] * self::MONEY, 2), round($row['old'] * self::MONEY, 2)];

            return [
                'coin' => Str::before((string) $row['coin'], '#'),
                'part' => (float) $row['part'],
                'money' => $money,
                'before' => $before,
                'change' => round($money - $before, 2),
                'exchanges' => $traded ? json_decode($row['held'] ?? '[]', true) : array_keys(json_decode($row['offers'] ?? '[]', true)),
            ];
        }, $this->select(<<<'SQL'
            SELECT coin, coalesce(wished.part, 0) AS part, coalesce(last.part, 0) AS old, wished.offers, held.exchanges AS held
            FROM (SELECT coin, part, offers FROM strategy.wishes WHERE version = ? AND monday = ? AND part <> 0) AS wished
            FULL JOIN (SELECT coin, part FROM strategy.wishes WHERE version = ? AND monday = ? AND part <> 0) AS last USING (coin)
            LEFT JOIN (
                SELECT coin, json_agg(DISTINCT exchange) AS exchanges FROM strategy.positions
                WHERE version = ? AND monday = ? AND account = 'B' AND units <> 0
                GROUP BY coin
            ) AS held USING (coin)
            ORDER BY abs(coalesce(wished.part, 0)) DESC, coin
            SQL, [$version, $monday, $version, $before, $version, $monday]));

        return ['monday' => $monday, 'state' => $list['state'], 'before' => $before, 'traded' => $traded, 'coins' => $coins];
    }

    /**
     * @param  list<mixed>  $bindings
     * @return list<array<string, mixed>>
     */
    private function select(string $sql, array $bindings = []): array
    {
        return array_values(array_map(fn (mixed $row) => (array) $row, $this->db->select($sql, $bindings)));
    }

    private static function moment(mixed $value): ?CarbonImmutable
    {
        return $value === null ? null : CarbonImmutable::parse((string) $value);
    }
}
