CREATE TABLE funds (
    sedol                TEXT PRIMARY KEY,                 -- 'BYW8RV9'
    name                 TEXT NOT NULL,
    sector               TEXT NOT NULL,
    currency             TEXT NOT NULL CHECK (currency IN ('GBX','GBP')),
    last_price           REAL NOT NULL,                    -- as received
    last_price_gbp       REAL NOT NULL,                    -- GBX / 100
    last_price_date      TEXT NOT NULL,                    -- 'YYYY-MM-DD'
    ongoing_charge       REAL NOT NULL,                    -- as received, unit unconfirmed
    analyst_rating       INTEGER NOT NULL,                 -- direction unconfirmed
    analyst_rating_label TEXT NOT NULL,
    srri                 INTEGER NULL CHECK (srri BETWEEN 1 AND 7),
    objective            TEXT NOT NULL,
    fetched_at           TEXT NOT NULL                     -- ISO 8601 UTC
);
CREATE INDEX funds_ongoing_charge ON funds (ongoing_charge);
CREATE INDEX funds_analyst_rating ON funds (analyst_rating);
CREATE INDEX funds_srri           ON funds (srri);
CREATE INDEX funds_sector         ON funds (sector COLLATE NOCASE);

CREATE TABLE fund_documents (
    sedol     TEXT    NOT NULL REFERENCES funds (sedol) ON DELETE CASCADE,
    position  INTEGER NOT NULL,
    source_id TEXT    NOT NULL,
    type      TEXT    NOT NULL,
    url       TEXT    NOT NULL,
    PRIMARY KEY (sedol, position)
);
CREATE TABLE fund_asset_allocations (
    sedol      TEXT    NOT NULL REFERENCES funds (sedol) ON DELETE CASCADE,
    position   INTEGER NOT NULL,
    label      TEXT    NOT NULL,
    percentage REAL    NOT NULL,     -- as received, unit unconfirmed
    PRIMARY KEY (sedol, position)
);
CREATE TABLE fund_holdings (
    sedol     TEXT    NOT NULL REFERENCES funds (sedol) ON DELETE CASCADE,
    position  INTEGER NOT NULL,      -- 1..10 rank
    name      TEXT    NOT NULL,
    weighting REAL    NOT NULL,      -- as received, unit unconfirmed
    PRIMARY KEY (sedol, position)
);
