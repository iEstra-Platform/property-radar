# Performance foundation

Public homepage and product entries prerender; query results render on demand. Public discovery submits a bounded native GET form, avoiding unnecessary client bundles and requests. No listings are fetched, no images are downloaded and no table aggregates run during page rendering.

Health readiness executes one constant `SELECT 1` and Redis PING. Dependency connection timeouts must remain bounded; frontend client timeout is 10 seconds. Grid rows are virtualized with server sorting/filtering/pagination, 25/50/100 row sizes and a 1000-page cap. Grid filters debounce 350ms and TanStack abort signals cancel obsolete loads. The server remains responsible for authorization, size bounds and whitelist enforcement. Concrete grid requests extend the fail-closed base request. Identity administration queries use real persisted account records; there is no property inventory dataset.

Future public feeds use cursor pagination with deterministic indexed tie-breakers. Admin offset pagination is bounded and reviewed against real query plans; avoid large COUNT(*) operations. Use selective columns, bounded eager loading, lazy-loading detection, chunkById jobs, idempotency and cached reporting projections with explicit invalidation. Never run AI synchronously.

Run EXPLAIN (ANALYZE, BUFFERS) on realistic, isolated fixture volumes before accepting important domain queries. Phase 01 has no listing query to benchmark. Record actual foundation verification and observations in IMPLEMENTATION_PROGRESS.md; do not claim future query performance from an empty database.

## Measured foundation baseline (2026-11-30)

Five requests per route through the local development gateway after startup: median liveness 21.17ms, readiness 18.50ms and homepage 38.93ms. Public-ID lookup on the empty isolated test table used an Index Only Scan on users_public_id_unique, no heap fetches, 0.056ms execution. These observations validate wiring and index availability, not production capacity or real listing performance.

## Identity and administration

All grids execute database filtering/sorting and fetch at most per_page+1 rows, capped100 and offset page1000. No full total COUNT query is performed; MUI uses unknown totals and hasNextPage. Administrative audits/activity require at most31 days and use stable (occurred_at,id) cursors. Membership details and session/activity collections are bounded too. Correlated member/role summaries operate only for selected users and indexed relations; there are no per-row controller queries.

Trigram indexes support substring searches; use selective projections and chronological/membership indexes. Tiny development tables may correctly choose sequential scans. Validate realistic fixture-volume EXPLAIN ANALYZE in isolated test databases as query patterns change. TOTP, owner changes, entitlement consumption and organization capacity use short database locks for consistency. Account session activity writes are coalesced to once/minute. Mail is queued; no AI, ingestion or aggregate analytics run during identity requests.

Client requests accept AbortSignal, admin filters debounce350ms, grids virtualize rows, and feature routes split bundles. Mutation screens refresh affected data; identity transitions clear query memory via navigation. Entitlements query current persisted configuration/usage and require no distributed cache invalidation in this phase. Billing may replace the provider without changing authorization gates.

## Identity query observations (2026-11-30)

Ran tests/Performance/identity.sql in propertyradar_browser_test with 10,000 temporary users and 50,000 temporary audit events, then rolled back every fixture record. Selective name/email substring search with indexed membership/role summaries returned one row in 11.253ms; PostgreSQL selected a sequential user scan for this freshly inserted fixture distribution. The date-bounded newest 26 audits used the composite timestamp/ID index in 0.037ms. These local EXPLAIN ANALYZE observations are not production latency guarantees. Raw plans are in ignored phase02-query-plans.log; the guarded SQL is reproducible. No planner setting was forced.
