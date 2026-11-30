// What the server sends about backtest result files (see app/Backtests/BacktestResults.php).

export type EquityPoint = { time: number; equity: number };

export type BacktestRunListItem = {
    name: string;
    written_at: string;
    from: string | null;
    to: string | null;
    instances: number;
    best_return_pct: number | null;
    benchmark_return_pct: number | null;
};

export type BacktestNumbers = {
    instance: string;
    type: string;
    symbols: string[];
    params: Record<string, string | number | boolean>;
    status: string;
    error: string;
    from: string | null;
    to: string | null;
    capital: number | null;
    net_profit: number | null;
    return_pct: number | null;
    fees_paid: number | null;
    max_drawdown_pct: number | null;
    sharpe: number | null;
    ruined: boolean;
    round_trips: number | null;
    win_rate_pct: number | null;
    average_round_trip: number | null;
    exposure_pct: number | null;
    fills: number | null;
    benchmark_return_pct: number | null;
};

export type BacktestSettings = Record<string, string | number | boolean>;

export type BacktestRun = {
    name: string;
    settings: BacktestSettings | null;
    instances: BacktestNumbers[];
    curves: { instance: string; points: EquityPoint[] }[];
};

export type BacktestInstance = {
    run: string;
    report: BacktestNumbers & { settings: BacktestSettings | null };
    equity: EquityPoint[];
    round_trips: {
        symbol: string;
        direction: string;
        opened: string;
        closed: string;
        quantity: number;
        entry_price: number;
        exit_price: number;
        profit: number;
    }[];
    fills: {
        time: string;
        symbol: string;
        side: string;
        quantity: number;
        price: number;
        fee_usd: number;
    }[];
};
