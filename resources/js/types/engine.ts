// What the server sends about the trading engine (see app/Engine).

type EngineUnreachable = {
    reachable: false;
    error: string;
    checked_at: string;
};

type EngineReachable = {
    reachable: true;
    error: null;
    checked_at: string;
    feed: {
        running: boolean;
        connected: boolean;
        trades: number | null;
    };
    kill_switch: {
        engaged: boolean;
        reason: string;
    };
    risk: {
        orders_last_minute: number | null;
        max_orders_per_minute: number | null;
        daily_pnl: number | null;
        max_daily_loss: number | null;
    };
    instances: {
        total: number;
        running: number;
        stopped: number;
        failed: number;
    };
    clock: {
        enabled: boolean;
        synced: boolean;
        offset_ms: number | null;
    };
};

export type EngineOverview = EngineUnreachable | EngineReachable;

// One read from the engine (app/Engine/EngineReading.php): the data, or why it could not be read.
export type EngineReading<T> =
    | { reachable: true; error: null; checked_at: string; data: T }
    | { reachable: false; error: string; checked_at: string; data: null };

export type InstancePosition = {
    symbol: string;
    quantity: number | null;
    average_price: number | null;
    realized_pnl: number | null;
    unrealized_pnl: number | null;
};

export type Instance = {
    id: string;
    type: string;
    symbols: string[];
    mode: string;
    status: string;
    error: string;
    pnl: {
        realized: number | null;
        unrealized: number | null;
        today: number | null;
    };
    // The instance's money (engine: budget required since 2026-12-19); all null from an older engine.
    money: {
        budget: number | null;
        cash: number | null;
        reserved: number | null;
        available: number | null;
        equity: number | null;
    };
    open_orders: number | null;
    metrics: {
        trades: number | null;
        bars: number | null;
        orders_submitted: number | null;
        orders_rejected: number | null;
        fills: number | null;
        late_trades: number | null;
    };
    positions: InstancePosition[];
};

export type AccountPosition = {
    symbol: string;
    engine: number | null;
    broker: number | null;
    broker_average_price: number | null;
    match: boolean;
    owners: { owner: string; quantity: number | null }[];
};

export type Positions = {
    match: boolean;
    positions: AccountPosition[];
};

export type Order = {
    client_order_id: string;
    instance: string;
    symbol: string;
    side: string;
    type: string;
    qty: number | null;
    limit_price: number | null;
    status: string;
    filled_qty: number | null;
    average_fill_price: number | null;
    reason: string;
    updated_ms: number | null;
    simulated: boolean;
};

// The latest trade of one symbol, from the engine's market feed (EngineReader::prices).
export type LatestPrice = {
    symbol: string;
    price: number | null;
    quantity: number | null;
    time_ms: number | null;
};

// The paper account at Alpaca next to the engine's paper budgets (EngineReader::account).
export type PaperAccount = {
    cash: number | null;
    equity: number | null;
    buying_power: number | null;
    currency: string;
    status: string;
    paper_budgets: number | null;
    manual_holdings: number | null;
    fits: boolean;
};
