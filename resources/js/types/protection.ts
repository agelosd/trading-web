// What the server sends about the protection of the weekly strategy (app/Protection, EngineReader::protection).

// Name of a limit => its value, as the engine keeps it: money is a part of the money at the beginning, 0.05 is 5 %.
export type LimitValues = Record<string, number>;

// Which numbers are allowed. Only the engine knows them.
export type LimitRule = {
    standard: number;
    smallest: number;
    largest: number;
    whole: boolean;
};

export type LimitRules = Record<string, LimitRule>;

// The newest wish list that the engine has accepted. Its numbers have the names of the limits with which they are compared.
export type WishListFacts = { monday: string; values: LimitValues };

// All amounts are in euros. standards: the numbers that the engine has set by itself. The value is the one by which the engine decides: the middle one of the last three.
export type ProtectedVersion = {
    name: string;
    valued_at: string | null;
    value: number;
    highest: number;
    highest_at: string;
    limits: LimitValues;
    standards: LimitValues;
    last_list: WishListFacts | null;
    stop: {
        at: string;
        value: number;
        highest: number;
        largest_fall: number;
    } | null;
    open_positions: number;
};

export type RefusedOrders = {
    since: string;
    count: number;
    orders: {
        at: string;
        version: string;
        coin: string;
        exchange: string;
        part: number;
        reason: string;
    }[];
};

// limit: before and after are values of that limit. stopped: the highest value and the one at which it was stopped, in euros.
export type ProtectionChange = {
    at: string;
    what: 'limit' | 'engaged' | 'released' | 'stopped' | 'went on';
    version: string | null;
    limit: string | null;
    before: number | null;
    after: number | null;
    reason: string | null;
};

export type Protection = {
    checked_at: string;
    money: number;
    kill_switch: { engaged: boolean; reason: string; since: string | null };
    limits: LimitValues;
    standards: LimitValues;
    versions: ProtectedVersion[];
    refused: RefusedOrders;
    history: ProtectionChange[];
};

export type EngineProtection = {
    kill_switch: { engaged: boolean; reason: string };
    limits: LimitRules;
    versions: Record<string, LimitRules>;
};

// What somebody has to look at, for the other pages.
export type ProtectionNotes = {
    kill_switch: string | null;
    stopped: string[];
    refused: number;
};
