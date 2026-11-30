// What the server sends from the engine's database (see app/History/TradeHistory.php).

import type { EquityPoint } from '@/types/backtests';

// One read from the database (app/History/HistoryReading.php): the data, or why it could not be read.
export type HistoryReading<T> =
    | { readable: true; error: null; data: T }
    | { readable: false; error: string; data: null };

export type RangeOption = { value: string; label: string };

export type Candle = {
    time: number;
    open: number;
    high: number;
    low: number;
    close: number;
    volume: number;
};

export type ProfitCurve = {
    instance: string;
    simulated: boolean;
    points: EquityPoint[];
};

export type InstanceRun = {
    instance: string;
    type: string;
    mode: string;
    symbols: string[];
    started_at: string | null;
    ended_at: string | null;
    failed: boolean | null;
    error: string;
};

export type Fill = {
    time: string | null;
    instance: string;
    symbol: string;
    side: string;
    quantity: number;
    price: number;
    fee: number;
    simulated: boolean;
};
