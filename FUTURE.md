# Future work

- `minAnalystRating` filter, once the rating direction is confirmed: compare
  with `>=` or `<=` accordingly, and add it to the repository contract test.
- Report a stale feed in `/health` once a staleness threshold is defined.
- Revisit the required-field list after feedback (only SRRI is nullable now).
- Conditional GET using the CDN's `ETag` / `Last-Modified`.
- CORS for browser consumers on another origin.
- OpenAPI description.
- `/v1` versioning.
- A user interface.
- Test against a file database that the API keeps reading, without mixing old
  and new rows, while a refresh writes (WAL). The tests use `:memory:`, where
  WAL does not apply.
- Retry failed fetches with exponential backoff and jitter, honouring
  `Retry-After` on a 429, with a cap so a run finishes before the next starts.
- I'd like to add security and authentication with API keys or OAuth client credentials