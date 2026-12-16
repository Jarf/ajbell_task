# Fund API (AJ Bell Task)

## Goal
Fetch fund data from four AJ Bell URLs.
Store the data.
Expose a filterable and sortable REST API.
Evaluated on: clarity, standardisation, relevant tech, performance, error handling, tests.

## Stack
- PHP 8.4+, plain PHP for all domain, ingest and storage code.
- Slim 4 + slim/psr7 for the HTTP layer only.
- PDO + SQLite 3.30+ for storage. No ORM.
- Guzzle for fetching the source data.
- Dev only: PHPUnit, PHPStan, PHP-CS-Fixer.

## Constraints
- Runs locally with one command. No external services except the AJ Bell URLs.
- No Docker requirement, no auth, no cloud, no queue, no cache server.
- No DI container: objects are wired by hand in bootstrap.php.
- Justify every new Composer package before adding it.
- declare(strict_types=1) in every file. PSR-12. PSR-4 under App\ => src/.

## Layout
- public/index.php      front controller, plus a last-resort problem response
- bootstrap.php         builds and wires every object
- config/funds.php      source URLs, database path, timeouts
- migrations/           plain .sql files, applied in order by bin/migrate
- bin/migrate           create or update the SQLite schema
- bin/refresh           fetch and store all funds
- var/                  SQLite database (not committed)
- src/Fund/             Fund, Price, Currency, Document, AssetAllocation,
                        Holding, FundFilter, FundSort, SortOrder, FundPage,
                        FundRepository (interface: save, findBySedol, search,
                        lastRefreshedAt)
- src/Clock/            Clock (interface), SystemClock, FixedClock
- src/Storage/          PdoFundRepository, InMemoryFundRepository, Migrator,
                        SqliteConnection (the only place PDO is opened)
- src/Ingest/           FundSource (HTTP client), SourceResult, FundMapper,
                        InvalidFundPayload, RefreshFunds, RefreshReport
- src/Http/             AppFactory (routes), HealthHandler, ListFundsHandler,
                        ShowFundHandler,
                        FundResource, JsonResponse, ListFundsQuery, InvalidQuery,
                        ErrorHandler, ProblemDetails
- tests/                mirrors src/, plus tests/fixtures/*.json and
                        tests/FundFactory.php
- README.md             setup, cron and API reference
- PLAN.md               build plan
- DECISIONS.md          design decisions, trade-offs and open questions
- FUTURE.md             ideas outside the brief

## Data rules
- Source shape: data.{quote, profile, ratings, documents, portfolio}.
- Fund id is the SEDOL: strip the "FUND:" prefix from marketCode.
- Prices arrive in GBX or GBP. Store the original and a normalised GBP value.
- SRRI is nullable. Null never matches a numeric filter and sorts last.
- 0 is a valid value. Use strict comparisons; never empty() on numbers.
- Do not validate that asset allocations sum to 100.
- Store ongoingCharge and percentages exactly as received; do not rescale.
  Unit unconfirmed (see DECISIONS.md).
- Map source keys to our own names. Do not expose __typename or SRRI casing.
- Store fetchedAt separately from lastPriceDate.
- A failed or invalid fetch for one fund must not affect the others or
  overwrite its last good record.

## Commands
- Setup:    composer install && php bin/migrate
- Run:      php -S localhost:8000 -t public
- One step setup: composer setup                    (install + migrate + refresh)
- Serve:    composer serve
- Refresh:  php bin/refresh
- Schedule: */15 * * * * cd /path/to/project && php bin/refresh >> var/refresh.log 2>&1
            (cron example, README only)
- Test:     vendor/bin/phpunit
- One test: vendor/bin/phpunit --filter FundRepositoryContractTest
- Format:   vendor/bin/php-cs-fixer fix --dry-run --diff    (drop the flags to fix)
- Analyse:  vendor/bin/phpstan analyse
- All:      composer check                           (format + analyse + tests)

## Working rules
- No features beyond the brief. Put ideas in FUTURE.md.
- Record each design decision and its trade-off in DECISIONS.md.
- Tests never reach the live URLs. FundSource tests use Guzzle's MockHandler
  with saved fixtures, plus synthetic ones (varied charge, rating, null SRRI,
  GBX and GBP, malformed payload, timeout, 404, 500, 403 with XML body,
  non-JSON body).
- HTTP tests call the Slim app in-process with InMemoryFundRepository.
  No test starts a web server.
- All error responses are RFC 9457 problem details (application/problem+json) with type, title, status and detail. No other error shape.
- 400 responses list every invalid parameter in the RFC 9457 extension member
  invalidParams: [{name, reason}].

## Execution rules
1. Plan first: list the files to change and the tests to add. Wait for approval.
2. One step per turn. A step is one behaviour, its tests, and nothing else.
3. Tests go in the same step as the code. Never edit a test just to make it pass.
4. After each step run test and lint, and show the real output.
5. Never say "done" or "passing" without having run the commands in this turn.
6. On a failure, find the root cause. No skipped tests, no swallowed errors.
7. Ask before: adding a dependency, changing the schema, changing an API
   contract, deleting files, or touching anything outside the repo.
8. If the brief or data is ambiguous, stop and ask. Do not guess silently.
9. Commit after each green step with a conventional commit message. Do not push.
10. End each step with: what changed, what was verified, what is next.