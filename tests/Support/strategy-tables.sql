-- The tables of the weekly program, as it creates them itself. The dashboard only reads them; the tests fill them with invented data.

CREATE SCHEMA strategy;
CREATE TABLE strategy.versions (
    version TEXT PRIMARY KEY,
    commit TEXT NOT NULL,
    since TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE TABLE strategy.learned (
    version TEXT NOT NULL REFERENCES strategy.versions,
    quarter DATE NOT NULL,
    fingerprint TEXT NOT NULL,
    settings JSONB NOT NULL,
    PRIMARY KEY (version, quarter)
);
CREATE TABLE strategy.lists (
    version TEXT NOT NULL REFERENCES strategy.versions,
    monday DATE NOT NULL CHECK (extract(isodow FROM monday) = 1),
    state TEXT NOT NULL CHECK (state IN ('decided', 'trading', 'done', 'missed')),
    decided_at TIMESTAMPTZ,
    trade_from TIMESTAMPTZ,
    trade_until TIMESTAMPTZ,
    quarter DATE,
    coins INTEGER NOT NULL DEFAULT 0,
    fingerprint TEXT,
    note TEXT NOT NULL DEFAULT '',
    PRIMARY KEY (version, monday),
    FOREIGN KEY (version, quarter) REFERENCES strategy.learned,
    CHECK (state = 'missed' OR (decided_at IS NOT NULL AND trade_from < trade_until AND quarter IS NOT NULL AND fingerprint IS NOT NULL))
);
CREATE TABLE strategy.wishes (
    version TEXT NOT NULL,
    monday DATE NOT NULL,
    coin TEXT NOT NULL,
    wish DOUBLE PRECISION NOT NULL,
    part DOUBLE PRECISION NOT NULL CHECK (abs(part) <= 1),
    price DOUBLE PRECISION NOT NULL CHECK (price > 0),
    offers JSONB NOT NULL,
    PRIMARY KEY (version, monday, coin),
    FOREIGN KEY (version, monday) REFERENCES strategy.lists
);
CREATE TABLE strategy.runs (
    run BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    started_at TIMESTAMPTZ NOT NULL,
    sign_at TIMESTAMPTZ NOT NULL,
    ended_at TIMESTAMPTZ,
    doing TEXT NOT NULL,
    problem TEXT
);
CREATE TABLE strategy.results (
    version TEXT NOT NULL,
    monday DATE NOT NULL,
    account TEXT NOT NULL CHECK (account IN ('A', 'B')),
    begins TIMESTAMPTZ NOT NULL,
    until TIMESTAMPTZ NOT NULL CHECK (until > begins),
    final BOOLEAN NOT NULL,
    counts BOOLEAN NOT NULL,
    traded DOUBLE PRECISION NOT NULL,
    price DOUBLE PRECISION NOT NULL,
    payments DOUBLE PRECISION NOT NULL,
    fee DOUBLE PRECISION NOT NULL CHECK (fee <= 0),
    gap DOUBLE PRECISION NOT NULL CHECK (gap <= 0),
    result DOUBLE PRECISION NOT NULL GENERATED ALWAYS AS (price + payments + fee + gap) STORED,
    note TEXT NOT NULL DEFAULT '',
    PRIMARY KEY (version, monday, account),
    FOREIGN KEY (version, monday) REFERENCES strategy.lists
);
CREATE TABLE strategy.positions (
    version TEXT NOT NULL,
    monday DATE NOT NULL,
    account TEXT NOT NULL,
    exchange TEXT NOT NULL,
    contract TEXT NOT NULL,
    coin TEXT NOT NULL,
    before DOUBLE PRECISION NOT NULL,
    units DOUBLE PRECISION NOT NULL,
    traded DOUBLE PRECISION NOT NULL,
    worth DOUBLE PRECISION NOT NULL,
    price DOUBLE PRECISION NOT NULL,
    payments DOUBLE PRECISION NOT NULL,
    fee DOUBLE PRECISION NOT NULL CHECK (fee <= 0),
    gap DOUBLE PRECISION NOT NULL CHECK (gap <= 0),
    ended BOOLEAN NOT NULL,
    PRIMARY KEY (version, monday, account, exchange, contract),
    FOREIGN KEY (version, monday, account) REFERENCES strategy.results ON DELETE CASCADE
);
