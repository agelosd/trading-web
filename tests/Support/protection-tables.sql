-- The tables of the engine that the page "Protection" and the notices about money read, with only the columns that they read. The
-- engine creates the real ones (repo trade, db/migrations).
CREATE TABLE trading.pools (
    name text PRIMARY KEY, money double precision NOT NULL, opened_at timestamptz NOT NULL, valued_at timestamptz,
    last_values double precision[] NOT NULL DEFAULT '{}', highest double precision NOT NULL, highest_at timestamptz NOT NULL
);
CREATE TABLE trading.accounts (instance_id text PRIMARY KEY, pool text NOT NULL REFERENCES trading.pools, opened_at timestamptz NOT NULL);
CREATE TABLE trading.limits (
    id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, instance_id text REFERENCES trading.accounts, name text NOT NULL,
    changed_at timestamptz NOT NULL, before double precision, value double precision NOT NULL
);
CREATE TABLE trading.stops (
    id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, pool text NOT NULL REFERENCES trading.pools, stopped_at timestamptz NOT NULL,
    value double precision NOT NULL, highest double precision NOT NULL, largest_fall double precision NOT NULL, went_on_at timestamptz
);
CREATE TABLE trading.kill_switch (
    id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, changed_at timestamptz NOT NULL, engaged boolean NOT NULL, reason text NOT NULL
);
CREATE TABLE trading.wish_lists (instance_id text NOT NULL REFERENCES trading.accounts, monday date NOT NULL, PRIMARY KEY (instance_id, monday));
CREATE TABLE trading.wishes (
    instance_id text NOT NULL, monday date NOT NULL, coin text NOT NULL, part double precision NOT NULL,
    PRIMARY KEY (instance_id, monday, coin), FOREIGN KEY (instance_id, monday) REFERENCES trading.wish_lists
);
CREATE TABLE trading.orders (
    client_order_id text PRIMARY KEY, instance_id text NOT NULL, symbol text NOT NULL, updated_at timestamptz NOT NULL,
    reason text NOT NULL DEFAULT '', turn smallint, exchange text, limit_reached boolean NOT NULL DEFAULT false
);
CREATE TABLE trading.transfers (
    id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, pool text NOT NULL REFERENCES trading.pools, sender text, receiver text NOT NULL,
    amount double precision NOT NULL, sent_at timestamptz NOT NULL, arrives_at timestamptz NOT NULL, reason text NOT NULL, free double precision
);
ALTER TABLE trading.fills ADD COLUMN exchange text, ADD COLUMN contract text, ADD COLUMN contracts double precision;
ALTER TABLE trading.equity ADD COLUMN brokers jsonb;
