# Fund data service

Fetches fund data from AJ Bell, stores it, and serves it through a filterable,
sortable REST API.

```
AJ Bell CDN  -->  bin/refresh (cron)  -->  SQLite  -->  REST API
```

## Requirements

- PHP 8.4 or later, with `pdo_sqlite`
- SQLite 3.30 or later
- Composer 2
- For the development tools: `dom`, `filter`, `iconv`, `libxml`, `phar`,
  `tokenizer` and `xmlwriter` (all included in most PHP builds)
- The `curl` extension to fetch the data. Without it, `allow_url_fopen` also
  works, but the funds are fetched one at a time

## Quick start

```bash
composer setup    # install packages, create the database, first refresh
composer serve    # then open http://localhost:8000/funds
```

The first `composer setup` downloads packages from Packagist. After that, the
only external access is to the fund data hosted by AJ Bell.

The same steps one at a time:

```bash
composer install
php bin/migrate
php bin/refresh
php -S localhost:8000 -t public
```

If the refresh fails, the database is still created. Run `php bin/refresh`
again once the source is reachable. `composer serve` uses PHP's built-in web
server, which is for local use only.

## Keeping the data fresh

`php bin/refresh` fetches all the funds, in parallel where `curl` is available,
and stores each one that is valid. A fund that fails to fetch or fails validation keeps its last good
record, and does not affect the others.

| Exit code | Meaning |
|---|---|
| 0 | every fund was updated |
| 1 | at least one fund failed, or the database is not migrated; the reason is printed to stderr |

To refresh every 15 minutes with cron:

```cron
*/15 * * * * cd /path/to/project && php bin/refresh >> var/refresh.log 2>&1
```

The source URLs, database path and timeouts are in `config/funds.php`.

## API

All responses are JSON. Only `GET` is supported.

### `GET /funds`

| Parameter | Accepts | Default |
|---|---|---|
| `maxOngoingCharge` | a number, 0 or more; funds at or below it | |
| `analystRating` | a whole number; exact match | |
| `srri` | 1 to 7; exact match | |
| `sector` | the full sector name, any case | |
| `sort` | `name`, `ongoingCharge`, `analystRating`, `srri`, `price`, `sector` | `name` |
| `order` | `asc`, `desc` | `asc` |
| `page` | 1 or more | 1 |
| `perPage` | 1 to 100 | 10 |

Filters combine with AND. Ties are broken by SEDOL, and a fund with no SRRI
sorts last in both directions. Unknown, repeated or invalid parameters are
rejected rather than ignored. A `%` in a sector name must be sent as `%25`.

```bash
curl 'http://localhost:8000/funds'
curl 'http://localhost:8000/funds?maxOngoingCharge=0.31&sort=price&order=desc'
curl 'http://localhost:8000/funds?srri=5'
curl 'http://localhost:8000/funds?sector=Mixed%20Investment%200-35%25%20Shares'
curl 'http://localhost:8000/funds?page=2&perPage=2'
```

```json
{
    "data": [ { "sedol": "BYW8VG2", "...": "one object per fund, as below" } ],
    "meta": {
        "page": 1,
        "perPage": 10,
        "total": 4,
        "totalPages": 1,
        "lastRefreshedAt": "2026-12-16T13:33:09+00:00"
    }
}
```

No matches, or a page past the end, returns an empty `data` list.
`lastRefreshedAt` is the newest fetch across all funds, and `null` when none
are stored.

### `GET /funds/{sedol}`

```bash
curl 'http://localhost:8000/funds/BYW8RV9'
```

```json
{
    "data": {
        "sedol": "BYW8RV9",
        "name": "VT AJ Bell Cautious I Acc",
        "sector": "Mixed Investment 0-35% Shares",
        "price": { "value": 118.561, "currency": "GBX", "valueGbp": 1.18561 },
        "lastPriceDate": "2024-06-04",
        "ongoingCharge": 0.31,
        "analystRating": 4,
        "analystRatingLabel": "Neutral",
        "srri": 4,
        "objective": "The investment objective of the fund is ...",
        "documents": [ { "id": "511596587", "type": "Factsheet", "url": "https://..." } ],
        "assetAllocation": [ { "label": "Stock", "percentage": 25.53738 } ],
        "topHoldings": [ { "name": "Vanguard UK Invm Grd Bd Idx Ins Pl £ Acc", "weighting": 16.0041 } ],
        "fetchedAt": "2026-12-16T13:33:09+00:00"
    }
}
```

- `price.value` is as received; `price.valueGbp` is the same price in pounds,
  and is what `sort=price` uses.
- `lastPriceDate` is the date of the price; `fetchedAt` is when this service
  last stored the fund.
- `srri` can be `null`.

### `GET /health`

```bash
curl 'http://localhost:8000/health'
```

```json
{ "status": "ok", "lastRefreshedAt": "2026-12-16T13:33:09+00:00" }
```

Returns 503 when no fund is stored or the database query fails.

### Errors

Every error is an [RFC 9457](https://www.rfc-editor.org/rfc/rfc9457) problem
(`application/problem+json`). Invalid query parameters are all listed:

```bash
curl 'http://localhost:8000/funds?perPage=abc&colour=red'
```

```json
{
    "type": "about:blank",
    "title": "Bad Request",
    "status": 400,
    "detail": "The query parameters are invalid.",
    "invalidParams": [
        { "name": "perPage", "reason": "must be a whole number from 1 to 100" },
        { "name": "colour", "reason": "is not a recognised parameter" }
    ]
}
```

| Status | When |
|---|---|
| 400 | invalid query parameters |
| 404 | unknown URL or SEDOL |
| 405 | a method other than `GET` |
| 500 | an unexpected failure, including a database that cannot be opened |
| 503 | `/health` only |

## Open questions for AJ Bell

- **Ongoing charge and percentages:** does `0.31` mean 0.31%? Values are passed
  through exactly as received, with no unit claimed.
- **Analyst rating:** is a higher number better? Every fund is currently 4,
  "Neutral", so only an exact filter is offered.

## Development

```bash
composer check    # code style, static analysis and tests
vendor/bin/phpunit --filter FundRepositoryContractTest
```

No test reaches the live URLs.

| Path | Holds |
|---|---|
| `src/Fund/` | the domain model and the `FundRepository` interface |
| `src/Ingest/` | fetching, validating and refreshing |
| `src/Storage/` | SQLite and in-memory repositories, migrations |
| `src/Http/` | the Slim app, handlers and errors |
| `bootstrap.php` | builds and wires every object |

## Design

- Plain PHP for the domain; Slim for HTTP and Guzzle for fetching.
- All storage is behind `FundRepository`, and one contract test runs against
  both the SQLite and the in-memory versions.
- Validation is strict: every field except SRRI is required.

[DECISIONS.md](DECISIONS.md) records each choice and its trade-off,
[FUTURE.md](FUTURE.md) what comes next, and [PLAN.md](PLAN.md) the build plan.
