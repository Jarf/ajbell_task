# Decisions

Each entry records the decision and its trade-off.

## PHP 8.4 floor
`require.php` is `^8.4`: 8.3 is out of active support. `config.platform.php`
(8.4.0) and PHPStan's `phpVersion` (80400) hold dependencies and analysis to
the floor, even on an 8.5 machine.
Trade-off: hosts on 8.3 are excluded, and packages needing a later 8.4 patch
release cannot be installed.

## Failed fetches
Any status other than 200, or any body that is not JSON, is a failed fetch.
The CDN answers an unknown SEDOL with 403 and XML, not 404.
Trade-off: there is no special handling per status code.

## Open question: ongoing charge unit
The data does not show whether `0.31` means 0.31%. Charges and percentages are
stored and exposed exactly as received, with no unit claimed.
**To clarify with AJ Bell.**
Trade-off: consumers must be told the unit separately once it is confirmed.

## Open question: analyst rating direction
Every fund is 4 / "Neutral", so it is unknown whether higher is better. The
API offers an exact `analystRating` filter only.
**To clarify with AJ Bell.**
Trade-off: consumers cannot ask for "this rating or better".

## Strict payload validation
Every field except SRRI is required. An invalid payload is rejected and the
fund's last good record is kept. Empty documents and holdings are allowed.
Trade-off: a source change to any required field stops that fund updating.

Further rules:
- A negative price or ongoing charge is rejected. Negative allocation and
  holding weightings are accepted, as short positions can be real.
- An empty string is treated as missing.
- A missing `SRRI` key is rejected; only an explicit `null` means no SRRI, so a
  renamed source key cannot silently blank it.

`FundMapper` takes decoded JSON: transport and parsing stay in `FundSource`.

## lastRefreshedAt and health
`lastRefreshedAt` is the newest `fetched_at` across funds; there is no refresh
run table. `/health` returns 503 while no fund is stored.
Trade-off: a partial failure is not visible in this value.

## Child tables, not a JSON column
Documents, asset allocations and holdings have their own tables.
Trade-off: the detail view needs four reads instead of one, but the data stays
relational and queryable.

## Prices as REAL
GBX prices carry fractional pence (118.561), so integer minor units do not fit.
Trade-off: binary floating point is not exact. Prices are displayed and
sorted, never summed.

## Strict query parameters
Unknown, repeated or invalid query parameters return 400, listing every
offender in `invalidParams`.
Trade-off: less forgiving for clients, but a typo cannot silently return
unfiltered results.

## PHPUnit version
PHPUnit 12.5 because 13 needs PHP >= 8.4.1 and I have pinned it to 8.4.0 as per the current supported PHP versions

## Source fixtures
`tests/fixtures/{SEDOL}.json` are the four live responses saved unchanged on
2026-12-16, so tests never reach the live URLs.
Trade-off: they are a snapshot, so tests will not notice the source changing.

## GBP price rounding
The GBP value of a GBX price is rounded to 8 decimal places, so 146.588 gives
1.46588 and not 1.4658799999999998. The original value is stored as received.
Trade-off: precision beyond 8 decimal places is dropped from the GBP value.

## fetchedAt is UTC, to the second
`Fund` converts `fetchedAt` to UTC and drops microseconds, so every repository
returns the same value and stored text sorts in time order.
Trade-off: sub-second precision and the original offset are lost.

## Search ordering
Ties are broken by SEDOL ascending, even when `order=desc`, and a null SRRI
sorts last in both directions. Text filters and sorts ignore ASCII case only,
which PHP's `strcasecmp` and SQLite's `NOCASE` share.
Trade-off: `desc` is not the exact reverse of `asc`, and accented letters sort
by their bytes.

## Migrations and connections
Each `.sql` file is applied once, in name order, in one transaction with its
`schema_migrations` row. `SqliteConnection` is the only place PDO is opened, so
foreign keys and WAL are always set.
Trade-off: there are no down migrations, and a migration cannot use statements
that SQLite forbids inside a transaction.

## SQLite 3.30.0 minimum
`PdoFundRepository` uses UPSERT (3.24.0) and `NULLS LAST` (3.30.0).
`EnvironmentTest` fails on anything older.
Trade-off: very old system SQLite libraries are not supported.

## PDO repository
- Floats are bound as full-precision text, because PDO has no float type and
  casts to 14 significant digits. SQLite's text conversion can still differ in
  the last digit for some long values; the source's short decimals are exact.
- `fetched_at` is always `YYYY-MM-DDTHH:MM:SS+00:00`, so `MAX` finds the newest.
- Lists are loaded in one query per table for the whole page, and not at all
  when the page is empty.
- Reads run in a transaction, so a concurrent refresh cannot mix old and new
  rows.

## Fetching
`FundSource` fetches all funds with Guzzle, concurrently when `curl` is
available. Only a 200 with a body
that parses as JSON counts; redirects are not followed, so a moved source is
noticed. Any Guzzle exception is a failed fetch for that fund alone.
Trade-off: a permanent redirect needs a config change.

## No retries
A failed fetch is not retried: cron runs again in 15 minutes and the last good
record is kept meanwhile.
Trade-off: a brief fault or a 429 delays that fund's update by one cycle.

## Each fund catches Exception
`RefreshFunds` catches `Exception` around one fund's map and save, so a bad
payload or a database error is reported for that fund and the others still
update. PHP `Error`s are not caught: they mean a bug and stop the run. Nothing
is swallowed, as every failure is printed and the exit code is 1.
Trade-off: a fault that hits every fund, such as a full disk, is reported once
per fund.

## Refresh needs a migrated database
`bin/refresh` exits 1 before fetching if any migration is pending.
Trade-off: it will not apply migrations itself.

## Problem details
Every error uses `type: about:blank`, so `title` is the status phrase and
`detail` carries the explanation. A 500 has a fixed detail; the cause is logged.
Trade-off: clients cannot tell two problems with one status apart by `type`.

## Health and startup failures
`/health` returns 503 when no fund is stored or the query fails. If startup
itself fails, for example the database cannot be opened, Slim's handler does
not exist yet, so `public/index.php` returns a 500 problem from any URL.
Trade-off: the front controller holds a little error handling, and `/health`
answers 500, not 503, when the database cannot even be opened.

## One fund shape
`GET /funds` items and `GET /funds/{sedol}` use the same shape, inside `data`.
Trade-off: a list page carries objectives, documents and holdings that a list
view may not need, in exchange for one contract.

## Unknown SEDOL
The path SEDOL is upper-cased. A 404 does not repeat it, as it may not be valid
UTF-8. There is no format check: anything not stored is simply not found.

## Query parsing
`ListFundsQuery` reads the raw query string, so a repeated name is seen and
rejected rather than silently overwritten. Whole numbers are limited to nine
digits with no leading zeros. An unknown sector is an empty result, not a 400.
Trade-off: a little parsing of our own, and stricter number formats than PHP
would accept.

## List metadata
`lastRefreshedAt` in `meta` covers all funds, not only the matches. With no
funds stored, `GET /funds` is a 200 with an empty list; `/health` is what
reports unavailable.
Trade-off: it is read separately from the page, so during a refresh it can be
newer than the funds listed.

## pdo_sqlite is a declared requirement
`composer.json` requires `ext-pdo_sqlite`, so a machine without it fails at
install rather than at the first migration.

## Dependencies are not committed
`vendor/` is left out of the repository, so the first `composer setup` needs
access to Packagist as well as the fund URLs.
Trade-off: the brief asks for no external access beyond the fund data; after
installation that holds.
