# Performance evidence and guidance

Current Phase 12 local bounded feed observations are recorded below under “Phase 12 local bounded feed observations (2 December 2026).” Earlier foundation and empty-database notes remain historical; they do not describe the current Standard local fixture database.

Phase 12 local sample (24 fixture listings, 16 developments): representative simplified six-row SQL joins, not the complete production API queries, were measured with `EXPLAIN (ANALYZE, BUFFERS)`. The property sample used `catalog_feed_recent`, returned six rows, 51 shared-buffer hits, 1.793 ms planning and 0.199 ms execution. The development sample used a top-N sort over 16 rows, 37 shared-buffer hits, 0.534 ms planning and 0.142 ms execution. These tiny local samples do not establish production-scale performance or replace full endpoint plans and query-count review.

Historical implementation note: the initial Phase 12 seeder only generated identities. The current local Standard profile has 100 users, 24 properties, 16 developments and 60 free subscriptions. The present measurements are still small local observations, not production-scale or capacity acceptance.

Public homepage and product entries prerender; query results render on demand. Public discovery submits a bounded native GET form, avoiding unnecessary client bundles and requests. No listings are fetched, no images are downloaded and no table aggregates run during page rendering.

Health readiness executes one constant `SELECT 1` and Redis PING. Dependency connection timeouts must remain bounded; frontend client timeout is 10 seconds. Grid rows are virtualized with server sorting/filtering/pagination, 25/50/100 row sizes and a 1000-page cap. Grid filters debounce 350ms and TanStack abort signals cancel obsolete loads. The server remains responsible for authorization, size bounds and whitelist enforcement. Concrete grid requests extend the fail-closed base request. Identity administration queries use real persisted account records; there is no property inventory dataset.

Future public feeds use cursor pagination with deterministic indexed tie-breakers. Admin offset pagination is bounded and reviewed against real query plans; avoid large COUNT(*) operations. Use selective columns, bounded eager loading, lazy-loading detection, chunkById jobs, idempotency and cached reporting projections with explicit invalidation. Never run AI synchronously.

Run EXPLAIN (ANALYZE, BUFFERS) on realistic, isolated fixture volumes before accepting important domain queries. Phase 01 has no listing query to benchmark. Record actual foundation verification and observations in IMPLEMENTATION_PROGRESS.md; do not claim future query performance from an empty database.

## Measured foundation baseline (2026-11-30)

Five requests per route through the local development gateway after startup: median liveness 21.17ms, readiness 18.50ms and homepage 38.93ms. Public-ID lookup on the empty isolated test table used an Index Only Scan on users_public_id_unique, no heap fetches, 0.056ms execution. These observations validate wiring and index availability, not production capacity or real listing performance.

## Identity and administration

All grids execute database filtering/sorting and fetch at most per_page+1 rows, capped100 and offset page1000. No full total COUNT query is performed; MUI uses unknown totals and hasNextPage. Administrative audits/activity require at most31 days and use stable (occurred_at,id) cursors. Membership details and session/activity collections are bounded too. Correlated member/role summaries operate only for selected users and indexed relations; there are no per-row controller queries.

Trigram indexes support substring searches; use selective projections and chronological/membership indexes. Tiny development tables may correctly choose sequential scans. Validate realistic fixture-volume EXPLAIN ANALYZE in isolated test databases as query patterns change. TOTP, owner changes, entitlement consumption and organization capacity use short database locks for consistency. Account session activity writes are coalesced to once/minute. Mail is queued; no AI, ingestion or aggregate analytics run during identity requests.

## Phase 12 local bounded feed observations (2 December 2026)

On the local Standard database (24 property listings, 16 condo developments), reconstructed bounded feed-equivalent `EXPLAIN (ANALYZE, BUFFERS)` queries returned 24 property rows in 0.327 ms (248 shared-buffer hits) and 16 condo rows in 0.262 ms (120 hits); the city-name lookup plan returned in 0.224 ms. These are PostgreSQL core-query plans reconstructed from the public feed joins, predicates, ordering and limits, not captured SQL from Laravel's full HTTP serialization path. The tables are small, warm-cache local fixtures; sequential scans can be appropriate at this size.

Twelve direct HTTP requests per public endpoint against the same local Standard stack returned p50/p95 of 31.62/181.07 ms for `/api/v1/properties?per_page=24`, 26.51/30.68 ms for `/api/v1/condos?per_page=24`, and 24.06/27.80 ms for `/api/v1/catalog/lookups/locations?q=Cebu`. The first property request included local warm-up/container overhead. This small serial sample is descriptive only and does not establish capacity or production latency. Resolver POST latency was measured separately earlier and is not equivalent to the city lookup endpoint.

Client requests accept AbortSignal, admin filters debounce350ms, grids virtualize rows, and feature routes split bundles. Mutation screens refresh affected data; identity transitions clear query memory via navigation. Entitlements query current persisted configuration/usage and require no distributed cache invalidation in this phase. Billing may replace the provider without changing authorization gates.

## Identity query observations (2026-11-30)

Ran tests/Performance/identity.sql in propertyradar_browser_test with 10,000 temporary users and 50,000 temporary audit events, then rolled back every fixture record. Selective name/email substring search with indexed membership/role summaries returned one row in 11.253ms; PostgreSQL selected a sequential user scan for this freshly inserted fixture distribution. The date-bounded newest 26 audits used the composite timestamp/ID index in 0.037ms. These local EXPLAIN ANALYZE observations are not production latency guarantees. Raw plans are in ignored phase02-query-plans.log; the guarded SQL is reproducible. No planner setting was forced.

## PropertyRadar bounds and indexes

Public discovery uses a selective joined projection and keyset cursor, default 24/max 50. Separate detail, offer, media and price-history endpoints bound their own related rows; no feed returns descriptions, full media, contacts or histories. Stable orders use `(published_at,id)` or generated null-safe price-order keys plus `id`. Admin catalogs use 25/50/100-page Community grids, `simplePaginate` without `COUNT(*)`, whitelisted sorts and a 1000-page cap. Bulk work is queued and capped at 100 IDs. Image decoding caps upload bytes and dimensions before queuing. Map requests validate ordered WGS84 viewport bounds, cap each dimension, sample a bounded point set and return grid clusters rather than all markers. No country-wide marker response exists.

Composite/partial feed and organization/source/location/property indexes, trigram search indexes, geography GIST indexes, and ordered history indexes follow these query patterns. The Phase 03 acceptance record includes isolated `EXPLAIN (ANALYZE, BUFFERS)` plans and fixture scale. These local plans are evidence of index selection, not production performance guarantees.

## PropertyRadar catalog EXPLAIN observations (2026-11-30)

Ran `apps/api/tests/Performance/catalog.sql` in `propertyradar_browser_test` with 10,000 isolated physical properties and 10,000 published offers, then rolled the transaction back. The `price_low` feed with a bounded price and city filter used the partial `catalog_feed_price` B-tree with an index condition on the generated `price_sort`; it returned 25 rows in 0.388ms with 161 shared buffers hit. The map viewport query used `catalog_public_location_gist` through a Bitmap Index Scan, selected 200 rows from 900 viewport candidates and completed in 3.690ms with 393 buffers hit. The queries include the current property revision verification condition. These local observations depend on fixture distribution and are not production latency guarantees. The initial range plan filtered through the recent-order index; using the indexed null-safe generated price key fixed that case. Both plans ran without planner settings changes.

## CondoRadar discovery bounds

CondoRadar public feeds use an indexed `(status,city_id,id DESC)` partial index over published developments and cursor pagination (default 24, maximum 50). Result projections contain project identity, location labels, verified summary columns and one media identifier; amenity/tower/unit/offer/payment/document/history reads use separate endpoints bounded to 20–100 rows. Search uses the development name trigram index, while city and status filters use the feed index. Verified monthly equity uses an indexed relationship existence query; price, monthly equity, turnover and construction summaries are refreshed by a queued job. Administrative grids use `simplePaginate` at 25/50/100 with a 1000-page ceiling and do not execute full counts. Representative CondoRadar `EXPLAIN ANALYZE` timings remain pending in the isolated PostgreSQL test environment; no measured latency is claimed here.

## Phase 05 ingestion bounds

The scheduler claims at most 50 due sources per minute; each run processes at most 500 records from a response bounded to 2 MiB. Conditional requests avoid repeat payload transfers when supported. Unique `(source_id, content_hash)` raw capture makes retries idempotent. Python CSV/Excel iterators stop after 500 rows and PDF parsing stops at 20 pages. Admin grids use 25/50/100 simple pagination without a full count, allowlisted sorting and 1,000-page maximum. Composite source schedule/health/run/raw/review indexes support these filters. Representative `EXPLAIN ANALYZE` evidence and realistic ingestion volumes remain pending; no throughput claim is made.

## Phase 06 intelligence bounds

Listing price history uses keyset pagination (default 50, maximum 250); comparable search is limited to 50 same-city/type records published within 365 days and uses existing catalog publication indexes. Market reads require a city/type pair and date bounds no longer than 1,095 days, query the daily summary table, limit returned rows and cache normalized filter keys. Daily summary refresh is a scheduler job rather than page-time work. Assistant search is limited to 10 requests/minute and uses the existing bounded public feed queries (12 rows); parsed text is never interpolated into SQL. The comparable and market aggregation plans still require representative `EXPLAIN ANALYZE` verification before Phase 06 acceptance. No production-scale latency claim is made.

## Billing query and processing bounds

Billing public plans are a bounded configured set. Customer invoice/payment history uses indexed account plus descending timestamp/ID cursor pagination (default 25, max 50). Admin billing grids permit 25/50/100 rows and apply search, filters, sort, and date bounds in PostgreSQL with no full-count query. Webhook payloads are capped at 1 MiB and unique provider IDs avoid duplicate queue work. The current implementation has not yet recorded representative billing `EXPLAIN ANALYZE` plans or implemented scheduled provider reconciliation; no billing latency or settlement completeness claim is made.

## Reporting query bounds (Phase 08 foundation)

The overview validates a Manila date range of at most 366 days, aggregates in PostgreSQL and bounds chart output to one row per day. A fixed set of aggregates reads users/sessions, billing, listings/developments, ingestion and AI usage without loading source records into PHP. Transactions use `simplePaginate` (25 default, 25/50/100 allowed), selective joins and deterministic ID tie-breaking without `COUNT(*)`. Transaction details cap attempts/refunds/audit/reconciliation rows at 50 each. User billing-history sections are independently paginated. Reporting has no cache yet; each refresh queries source tables, so daily aggregate/read models and realistic `EXPLAIN (ANALYZE, BUFFERS)` review remain required before high-volume deployment. Exact platform and catalog counts may become expensive at scale and should move to refreshed aggregate projections.

CSV export requests always persist a bounded date range (default30, maximum366 days) and dispatch after commit. Jobs iterate in 500-row chunks into a temporary stream and write to private object storage; request handling never builds export contents. Exports expire after 24 hours and are downloadable only by their requester or platform owner. Periodic storage cleanup and failed-job observability remain pending.

## Public acquisition pages (Phase 09 foundation)

Homepage data uses three bounded public reads (six current listings, four foreclosures, six developments) and a five-minute Next.js revalidation window. Source modules keep feed selection bounded, selective and cursor-paginated. Sitemap dynamic segments are cached for up to an hour and currently export only the first 50 feed records per domain; add cursor-backed segmented sitemaps before public catalog volume exceeds that bound. Business/admin history grids are server paginated. No large-volume public web vitals or search crawl metrics have been measured yet.

## Phase 10 performance verification status

`tests/load/public-discovery.js` provides a modest k6 regression workload for bounded PropertyRadar, CondoRadar, developer, and comparable feeds. It is not a capacity test. No requested-scale synthetic dataset has been generated, and no concurrent p50/p95/p99, database CPU/connection, memory, queue latency, cache-hit, or frontend Lighthouse measurements are available. The only representative query plans currently recorded are the isolated identity and PropertyRadar plans above; CondoRadar, intelligence, reporting, billing, ingestion, and watchlist plan reviews remain open. See `docs/PHASE_10_OPERATIONS.md` for reproducible test setup, cache boundaries, and evidence requirements.

## Phase 11 measurement status

The homepage continues to request only 6 property, 4 foreclosure and 6 condominium rows, with a five-minute revalidation window; no query or pagination change was introduced. The client header adds a first-party session-state request; its effect on initial page load and repeated account-page requests requires measurement. Local before/after Lighthouse, Core Web Vitals, bundle-size and representative-fixture measurements have not been completed, so the Phase 11 performance targets are not yet accepted. Screenshots are lab artifacts, not performance evidence.

## Phase 11B performance boundary

The promotional hero is an original generated WebP of 295,384 bytes before Next image optimization, loaded as the priority image. Homepage search uses the existing bounded, debounced geography lookup; no database-wide loading or new aggregate endpoint was introduced. The Console overview reuses the existing `reporting.read` endpoint and its bounded reporting-period behavior, with a 60-second client stale time. This endpoint still executes aggregate queries per uncached request and needs representative-load review.

Local Chromium measurements on the normal development stack, without throttling, used three fresh pages at each of 390 and 1440 pixels. Before: 20 requests, 839,853 JavaScript transfer bytes, LCP 120–300 ms (390) and 112–140 ms (1440), observed CLS 0. After on a warmed server: 22 requests, 843,772 JavaScript transfer bytes, LCP 144–708 ms (390) and 128–188 ms (1440), observed CLS 0. Immediately after a container restart, a cold mobile sample measured 3,544 ms LCP and 0.9 CLS; this needs investigation in a production build. These are small local samples, not production bundle sizes or representative user metrics. Raw local artifacts are `artifacts/phase11b/{before,after,after-warm}-metrics.json`. Lighthouse, accessibility scores, production-like measurements and target acceptance remain outstanding.

The homepage location shortcuts add one cached server-side lookup per five-minute revalidation, bounded to 20 rows. A local empty-development-database `EXPLAIN (ANALYZE, BUFFERS)` on the equivalent province join showed 0.073 ms execution time, a province sequential scan and an indexed city `province_id` lookup (not executed because no province matched). This is not representative of populated production geography; verify the plan with real records before drawing capacity conclusions.

An additional unthrottled Chromium run against the local Next production build with isolated browser fixtures measured three fresh pages per viewport: mobile LCP 104–256 ms and desktop 72–124 ms, with observed CLS 0 in all six loads. This differs from the earlier normal development database and server, so it is not a comparable before/after result and does not explain the cold development-server shift. The measurements are in `artifacts/phase11b/production-fixture-metrics.json`; Lighthouse and realistic network/CPU measurements remain outstanding.

The two Cebu homepage inventory sections request at most six records each from their existing public discovery feeds. The feeds use one bounded SQL query per request including a single selected thumbnail subquery, with no per-card application query. Home requests use fresh server-side reads to avoid retaining revoked source/publication eligibility; this trades per-request database work for freshness and requires representative-volume monitoring and an explicit invalidation strategy before caching. The location shortcut remains separately cached. The direct browser test uses isolated fixture records and no listing images; it does not measure image delivery or production-scale capacity.

A condo source edit invalidates affected summary rows with set-based subqueries instead of loading development IDs into application memory. The resulting values are unknown until a later summary rebuild; source edits do not enqueue a job per affected project. Public media uses `no-store` and property thumbnails bypass the Next image optimizer to honor visibility changes. Source edits and summary jobs share a transaction advisory lock to prevent stale rebuilds; that global serialization can create contention. The extra visibility subquery, lock, and cache tradeoff require representative-volume EXPLAIN ANALYZE, contention and image-delivery measurements.
