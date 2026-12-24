// What the server sends about the weekly strategy (see app/Strategy/StrategyReader.php). All moments are UTC, all
// amounts are euros of play money.

export type StrategyState =
    | 'waiting'
    | 'trading'
    | 'done'
    | 'late'
    | 'missed'
    | 'error';

// Why the week is in this state (app/Strategy/WeekState.php).
export type StrategySituation =
    | 'first'
    | 'deciding'
    | 'ready'
    | 'trading'
    | 'done'
    | 'passed'
    | 'stopped'
    | 'missed'
    | 'error';

export type WishListState = 'decided' | 'trading' | 'done' | 'missed';

export type WishList = {
    monday: string;
    state: WishListState;
    decided_at: string | null;
    trade_from: string | null;
    trade_until: string | null;
    coins: number;
    note: string;
};

export type WeeklyProgram = {
    running: boolean;
    started_at: string;
    sign_at: string;
    ended_at: string | null;
    doing: string;
    problem: string | null;
};

// What one account has earned in one week. "together" is the sum of all weeks that count until then, null before the
// first of them.
export type AccountResult = {
    traded: number;
    price: number;
    payments: number;
    fee: number;
    gap: number;
    result: number;
    together: number | null;
    note: string;
};

// Account A: as in the final test of the strategy. Account B: at the exchanges we can use.
export type AccountName = 'A' | 'B';

export type WeekResult = {
    monday: string;
    begins: string;
    until: string;
    final: boolean;
    counts: boolean;
    accounts: Record<AccountName, AccountResult>;
};

export type CurvePoint = { time: string } & Record<AccountName, number>;

export type ResultSummary = {
    since: string | null;
    weeks: number;
    latest: WeekResult | null;
    curve: CurvePoint[];
};

// exchanges: where the coin is held; before the first result where it is offered.
export type WishedCoin = {
    coin: string;
    part: number;
    money: number;
    before: number;
    change: number;
    exchanges: string[];
};

export type Wishes = {
    monday: string;
    state: WishListState;
    before: string | null;
    traded: boolean;
    coins: WishedCoin[];
};

export type Strategy = {
    checked_at: string;
    money: number;
    state: StrategyState;
    situation: StrategySituation;
    list: WishList | null;
    next_monday: string;
    last_start: string;
    learned_until: string | null;
    program: WeeklyProgram | null;
    result: ResultSummary;
    wishes: Wishes | null;
    mondays: (WishList & { result: WeekResult | null })[];
};
