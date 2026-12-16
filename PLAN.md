# Fund API: plan

## Context
This is an interview task (docs/brief.pdf): fetch 4 AJ Bell fund JSON files, store them, and serve a filterable, sortable REST API to web/app consumers. The brief is judged on clarity, standardisation, relevant tech, performance, error handling and tests.

The repo holds only CLAUDE.md, composer.json/lock (no deps yet), .gitignore and the brief. Local PHP is 8.5.4 with pdo_sqlite. The PHP floor becomes `^8.4` in step 1 (it is currently `^8.3`). Step 1 also saves this plan as `PLAN.md` in the repo.

## 1. Source data check (fetched live 2026-12-16)

| SEDOL | Name | Price | Ccy | OCF | Rating | SRRI | Sector | Asset sum |
|---|---|---|---|---|---|---|---|---|
| BYW8RV9 | VT AJ Bell Cautious I Acc | 118.561 | GBX | 0.31 | 4 Neutral | 4 | Mixed Investment 0-35% Shares | 100.49 |
| BYW8RX1 | VT AJ Bell Balanced I Acc | 146.588 | GBX | 0.31 | 4 Neutral | **null** | Mixed Investment 40-85% Shares | 101.21 |
| BYW8VG2 | VT AJ Bell Adventurous I Acc | 168.202 | GBX | 0.31 | 4 Neutral | 5 | Flexible Investment | 101.36 |
| BN0S2V9 | VT AJ Bell Responsible Gr I GBP Acc | 1.20138 | **GBP** | 0.45 | 4 Neutral | 5 | Flexible Investment | 101.94 |

**Data rules confirmed by the files:**
- Every file has the same shape, `data.{quote, profile, ratings, documents, portfolio}`.
- `marketCode` is `FUND:<SEDOL>` and matches the URL.
- Prices come in both GBX and GBP.
- SRRI is null for one fund.
- The files contain `__typename` and the `SRRI` casing, which we map to our own names.
- `lastPriceDate` is a date with no time.
- Asset allocations sum to more than 100, so we don't validate the total.

**Open questions (in DECISIONS.md):**
- **Ongoing charge unit.** The files can't tell us whether 0.31 means 0.31%, so we don't assume it. Values are stored and exposed exactly as received, with no rescaling and no unit stated.
- **Analyst rating direction.** All four funds are 4 / "Neutral", so we can't tell whether higher is better. The filter is exact-match only.

**Handled beyond the rules:**
- `Property: 0` arrives as an int among floats, so the mapper accepts int or float.
- Document `id`s are strings.
- Holding names contain `£`, so responses are UTF-8 JSON.
- An unknown SEDOL on the CDN returns **403 application/xml**. Any non-200 status, or any non-JSON body, counts as a failed fetch.
- The CDN sends ETag and Last-Modified headers. Using them for conditional GET goes in FUTURE.md.

## 2. Design (against the brief)

**Kept:**
- Slim 4 for HTTP only, plain PHP elsewhere, with PDO/SQLite and Guzzle.
- All persistence behind `FundRepository`, with one shared contract test.
- A cron CLI refresh that keeps each fund's last good record.
- RFC 9457 errors.

**Revisions:**
1. **Dependencies land when first used.** Step 1 adds dev tooling only. Guzzle arrives in step 10 and Slim in step 12, each with a justification.
2. **Setup.** `composer setup` runs install, migrate and refresh. `composer serve` starts the server. Without this, the API is empty on first run.
3. **Deterministic sorting.**
   - Sort fields are allow-listed: `name, ongoingCharge, analystRating, srri, price, sector`.
   - `price` sorts on the GBP-normalised value, because a GBP fund at 1.20 would otherwise rank below a GBX fund at 118.56.
   - SEDOL is always the final tie-breaker.
   - Null SRRI sorts last in both directions.
   - Every rule is covered by the contract test.
4. **Filters.**
   - `maxOngoingCharge` matches values ≤ the given number.
   - `analystRating` is an exact match.
   - `srri` is an exact match from 1 to 7, and a null SRRI never matches.
   - `sector` is an exact, case-insensitive match with no LIKE. Sector names contain spaces and `%`.
   - All values are bound parameters.
   - Filtering and sorting run in SQL in PdoFundRepository. Indexes exist but are token at 4 rows, and DECISIONS.md says so.
5. **Refresh.**
   - Guzzle's Pool fetches all four funds concurrently, with timeouts from config.
   - Each fund is mapped and validated before anything is written.
   - Each fund is saved in its own transaction, which replaces its child rows.
   - `bin/refresh` exits non-zero if any fund fails.
   - SQLite runs in WAL mode, so reads continue during a refresh.
6. **Validation.** FundMapper is strict: every field except SRRI is required, and empty documents or holdings arrays are allowed. It throws `InvalidFundPayload` for a missing or wrongly typed field, an unknown currency, or a marketCode that doesn't match the SEDOL. A rejected fund keeps its last good record.
7. **Errors.**
   - Every error is `application/problem+json`, including Slim's own 404, 405 and 500.
   - A 500 never leaks internals.
   - A 400 lists **every** invalid parameter in the RFC 9457 extension member `invalidParams: [{name, reason}]`.
   - A page past the end returns 200 with an empty `data` array.
8. **Prices** are exposed as `price: {value, currency, valueGbp}` and stored as REAL, because GBX prices have fractional pence. The float trade-off goes in DECISIONS.md.
9. **Clock.** `App\Clock\Clock` is an in-repo interface with `SystemClock` and `FixedClock` implementations, so `fetchedAt` is deterministic in tests. Using it adds no dependency.
10. **SEDOL in the path** is upper-cased before lookup. A SEDOL that isn't found returns 404.

**API contract:**
- `GET /funds`
  - Filters: `maxOngoingCharge`, `analystRating`, `srri`, `sector`.
  - Sorting: `sort`, `order`. Defaults are `sort=name`, `order=asc`, with SEDOL as the tie-breaker.
  - Paging: `page` (default 1) and `perPage` (default 10, maximum 100).
  - Strict 400 for an unknown or repeated parameter, any out-of-range value, an unknown `sort`, or an unknown `order`.
  - Response: `{data, meta: {page, perPage, total, totalPages, lastRefreshedAt}}`.
- `GET /funds/{sedol}` returns the full detail, including documents, asset allocation and top 10 holdings. An unknown SEDOL returns a 404 problem.
- `GET /health` returns `200 {"status":"ok","lastRefreshedAt":...}`. An empty DB returns a 503 problem.
- `lastRefreshedAt` is `MAX(fetched_at)`. There is no refresh_runs table.

**Out of scope, recorded in FUTURE.md:**
- `minAnalystRating`, once the rating direction is confirmed.
- A staleness threshold in `/health`.
- Revisiting the required fields after feedback.
- Conditional GET.
- CORS, OpenAPI and `/v1` versioning.
- A UI.

**Assumed unless you object:**
- A fund removed from config keeps its stored row.
- `analystRatingLabel` is exposed as-is.
- Filters take single values, with no comma lists.
- Timestamps are ISO 8601 UTC.
- `lastPriceDate` is `YYYY-MM-DD`.
- JSON field names are camelCase.

## 3. FundRepository interface (src/Fund/FundRepository.php)
```php
public function save(Fund $fund): void;                 // upsert, replaces child rows atomically
public function findBySedol(string $sedol): ?Fund;      // null when unknown
public function search(FundFilter $filter): FundPage;   // filter + sort + page
public function lastRefreshedAt(): ?DateTimeImmutable;  // MAX(fetched_at), null when empty
```
`search` joins the interface in step 6, with `FundFilter` and `FundPage`.

## 4. SQLite schema (migrations/001_create_funds.sql)
```sql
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
-- Migrator also creates: schema_migrations (version TEXT PRIMARY KEY, applied_at TEXT NOT NULL)
-- PRAGMA foreign_keys = ON and journal_mode = WAL are set per connection in code.
```
Documents, allocations and holdings go in child tables rather than a JSON column. They stay relational and queryable, and the detail view costs 4 primary-key reads. The trade-off goes in DECISIONS.md.

## 5. Build plan
Each step is one behaviour plus its tests. It ends with `composer check` output and a conventional commit, with no push.

1. **Tooling, docs and rules.**
   - Save this plan as **PLAN.md**.
   - In `composer.json`:
     - `require.php` changes from `^8.3` to `^8.4`.
     - `config.platform.php` is set to `8.4.0`.
     - Dev deps: phpunit, phpstan, php-cs-fixer.
     - Scripts: `check`, `setup` and `serve`.
   - Config files:
     - `phpunit.xml.dist`.
     - `phpstan.neon.dist`: level max over src and tests, `phpVersion: 80400`.
     - `.php-cs-fixer.dist.php`: @PSR12 plus strict_types.
   - Test: `tests/EnvironmentTest.php` checks PHP ≥ 8.4 and that pdo_sqlite is loaded.
   - **DECISIONS.md** records:
     - the PHP 8.4 floor and the platform pin;
     - non-200 or non-JSON responses count as failed fetches;
     - the ongoing-charge unit, as an **open question**;
     - the analyst-rating direction, as an **open question**, so exact-match only;
     - strict validation, with only SRRI nullable;
     - `lastRefreshedAt` is MAX(fetched_at), and an empty DB gives 503 on /health;
     - child tables rather than a JSON column;
     - REAL prices;
     - strict query params with `invalidParams`.
   - **FUTURE.md** records the items in section 2.
   - **CLAUDE.md** edits:
     - Stack: "PHP 8.3+" becomes "PHP 8.4+".
     - Layout:
       - `src/Clock/` holds the Clock interface, SystemClock and FixedClock.
       - `src/Storage/Migrator` is listed.
       - The `FundRepository` line lists `save`, `findBySedol`, `search` and `lastRefreshedAt`.
       - PLAN.md, DECISIONS.md and FUTURE.md are listed.
     - Data rules: "Percentages are plain numbers (0.31 means 0.31%)" becomes "Store ongoingCharge and percentages exactly as received; do not rescale. Unit unconfirmed (see DECISIONS.md)."
     - Commands: add `composer setup` (install + migrate + refresh) and `composer serve`.
     - Working rules:
       - The FundSource test list adds "403 with XML body, non-JSON body".
       - The error rule adds: "400 responses list every invalid parameter in the RFC 9457 extension member invalidParams: [{name, reason}]."
2. **Save the source fixtures.**
   - A one-off `curl` saves the four live responses byte for byte to `tests/fixtures/{BYW8RV9,BYW8RX1,BYW8VG2,BN0S2V9}.json`.
   - The fetch date goes in DECISIONS.md.
   - This step has no test of its own. The step-4 mapper tests cover the fixtures.
3. **Fund domain model.**
   - First remove `src/.gitkeep`, before adding the first `src/` file.
   - `src/Fund/`: Fund, Price (GBX→GBP), Document, AssetAllocation and Holding, all readonly value objects.
   - Tests cover price normalisation, 0 values and a null SRRI.
4. **FundMapper.**
   - It turns source JSON into a Fund.
   - Tests use the 4 real fixtures and check the shape, mapped names, the stripped `FUND:` prefix, the null SRRI and GBP vs GBX.
   - Synthetic tests cover a missing section, a wrong type, an unknown currency, a marketCode mismatch and an int zero.
5. **Repository contract: save and findBySedol.**
   - `FundRepository` (`save`, `findBySedol`, `lastRefreshedAt`), `InMemoryFundRepository`, and the abstract `FundRepositoryContractTestCase` with an InMemory subclass.
   - `Fund` normalises `fetchedAt` to UTC and drops microseconds.
   - Cases:
     - a save followed by a find round-trips;
     - an unknown SEDOL returns null;
     - a re-save replaces the record;
     - `lastRefreshedAt` is null when empty and MAX otherwise.
6. **Repository contract: search.**
   - Add `search(FundFilter $filter): FundPage` to the interface, with `FundFilter` and `FundPage`; InMemory implements it.
   - Contract cases:
     - each filter, including 0 as a valid value;
     - **sector matches case-insensitively**, so `flexible investment` matches `Flexible Investment`;
     - **null SRRI sorts last for `order=asc` AND `order=desc`**;
     - null SRRI never matches `srri=N`;
     - the SEDOL tie-breaker;
     - price sorts on the GBP value;
     - paging and totals;
     - a page past the end is empty.
7. **Migrations.**
   - `migrations/001_create_funds.sql`, `src/Storage/Migrator.php` and `bin/migrate`.
   - `config/funds.php` (database path only), `src/Storage/SqliteConnection.php` and `var/.gitkeep`.
   - Tests: files apply in order, a re-run is a no-op, and applied versions are recorded.
8–9. **PdoFundRepository** (built as one step).
   - `save`, `findBySedol`, `lastRefreshedAt` and `search` pass the whole contract on SQLite `:memory:`, including the case-insensitive sector test and both null-SRRI ordering tests.
   - Child rows are replaced inside a transaction; lists are loaded in three queries per page.
   - Needs SQLite 3.30.0 or later.
10. **FundSource**, which adds guzzlehttp/guzzle.
    - It fetches the configured URLs concurrently, with timeouts.
    - Anything other than a 200 with valid JSON counts as a failed fetch for that fund.
    - `config/funds.php` gains the source URLs and timeouts.
    - MockHandler tests:
      - 200 (fixtures);
      - 403 with an XML body;
      - 404;
      - 500;
      - timeout;
      - malformed JSON;
      - 200 with a non-JSON body (`tests/fixtures/non-json-body.xml`).
11. **RefreshFunds and bin/refresh.**
    - `bootstrap.php` is created here, and `bin/migrate` and `bin/refresh` use it.
    - `bin/refresh` exits non-zero with a message if migrations are pending.
    - Tests:
      - one bad fund leaves the others updated;
      - the last good record is untouched;
      - fetchedAt comes from FixedClock;
      - the exit code reflects failures.
12. **HTTP skeleton and /health**, which adds slim/slim and slim/psr7.
    - `public/index.php`, a problem+json error handler, and the HTTP app wired in `bootstrap.php`.
    - Tests:
      - /health returns 200 with data;
      - /health returns a 503 problem when the DB is empty;
      - an unknown route returns 404;
      - the wrong method returns 405;
      - a thrown exception returns 500 with no leak.
13. **GET /funds/{sedol}.** The detail response, a lower-case SEDOL, and a 404 problem, all tested in-process.
14. **GET /funds query validation.**
    - Defaults apply when a parameter is omitted.
    - One test per rule: unknown, repeated, non-numeric, out of range, bad sort, bad order.
    - One test where several invalid parameters are all listed in `invalidParams`.
15. **GET /funds list response.** It returns data plus meta (page, perPage, total, totalPages, lastRefreshedAt), tested end to end through InMemory.
    - Each item in `data` has the same shape as `GET /funds/{sedol}`, built by `FundResource`.
16. **README.** Covers setup, serve, the cron example and the API reference, plus a manual smoke run against live data with its real output.
    - `composer.json` also requires `ext-pdo_sqlite`.
    - Verified from a fresh copy of the working tree with an empty Composer cache.

## Verification
- Every step runs `composer check` (php-cs-fixer dry-run, phpstan, phpunit) and shows the real output.
- At the end:
  - `composer setup` runs install, migrate and refresh, and the refresh exits 0.
  - `composer serve` starts the server.
  - Then these curl checks:
    - `/health`
    - `/funds?maxOngoingCharge=0.31&sort=price&order=desc`
    - `/funds?srri=5`, which excludes the null-SRRI fund
    - `/funds?sort=srri&order=desc`, where the null-SRRI fund is last
    - `/funds?sector=flexible%20investment`, which returns 2 funds
    - `/funds/byw8rx1`
    - `/funds/NOPE`, which returns a 404 problem
    - `/funds?perPage=abc&colour=red`, which returns a 400 listing both parameters
