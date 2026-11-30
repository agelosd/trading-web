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
