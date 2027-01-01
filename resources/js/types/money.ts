// What the server sends to every page about money that has to go from one broker to another one (app/Money/MoneyReader.php).

// Why it has to go there, in the words of the engine.
export type TransferReason =
    | 'little free'
    | 'order refused'
    | 'new broker'
    | 'off the list';

// All amounts are in euros. free: so much was free at the receiver when it was decided. needed: that is less than a day ago.
export type Transfer = {
    from: string;
    to: string;
    amount: number;
    reason: TransferReason;
    free: number;
    sent_at: string;
    arrives_at: string;
    needed: boolean;
};

// least_free: so much has to stay free at every broker. nothing_free: the brokers where not even that is there that is needed as a security.
export type MoneyAlerts = {
    least_free: number;
    transfers: Transfer[];
    nothing_free: string[];
};
