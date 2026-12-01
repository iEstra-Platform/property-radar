# Implementation progress

## Phase 12/12A current checkpoint — 2 December 2026

The repository's Standard operator targets are met by the local generated batch: 100 users, 24 properties, 16 developments and 60 account-owned free subscriptions. A generated finance account completed MFA setup through the normal UI, retired all 60 free subscriptions, and regenerated 59 while skipping one account with active billing; the repeat created none. A generated buyer completed the local pricing checkout. Read-only verification found the invoice, attempt and transaction paid/confirmed, the subscription active with `renewal_at` unset, and balanced ledger entries totaling 14,990,000 minor units. Finance then retired that paid demo entitlement while retaining financial and audit history. Demo seed and payment flags were restored to disabled.

The local-only payment simulator and PayMongo attempt binding have isolated coverage. The location resolver caches the pinned 10-shape GeoJSON representation; 15 local HTTP requests resolved Cebu with p50 267.86 ms and p95 283.30 ms, a small local end-to-end sample only. The populated reset now has a durable actor/source/target/replacement operation journal and isolated retries after identity, catalog/media, and billing commits. Small and Standard profiles both have isolated populated-reset coverage; Standard verifies 100 identities, 24 properties, 16 developments, 60 free subscriptions and 3+3 ready illustrations, then confirms catalog retry does not duplicate media registrations. The normal stack remains preview-only because no eligible MFA actor currently holds all required permissions.

Phase 12/12A remain incomplete. Three property fixtures and three fictional condo developments now have locally served stock illustrations with photographer/source/license provenance and visible “Illustrative demo image” disclosures; the same Jakarta building image may be shared by the condo fixtures and does not depict Cebu or those developments. The populated reset/regeneration workflow previews before confirmation, retains old identities and immutable histories, and creates a distinct replacement batch. Durable append-only operation events bind the source, target, actor and replacement ID; isolated failure tests cover retries after identity, catalog/media and billing commits. The expanded axe-core 4.14.1 WCAG 2.1 A/AA audit passed 2 cases across 11 rendered routes: public home, property/condo feeds and details, pricing; buyer saved properties/developments and billing; MFA-authenticated Console catalog sources and billing plans. Tags were `wcag2a`, `wcag2aa`, `wcag21a`, and `wcag21aa`. It found and fixed inline prose-link distinguishability and Console list/listitem semantics; the earlier condo fallback contrast issue was also corrected. Focused audit passed 2/2; full isolated browser suite passed 27/27. Manual screen-reader testing remains open. The unit suite passed 26 tests; the full Laravel suite passed 130 tests / 1,551 assertions. Focused authorization/account-isolation checks passed 4 tests / 124 assertions; `pnpm check` passed design token validation, lint, workspace TypeScript, 26 unit tests and both builds. Pint and Larastan passed. Twelve-request local HTTP samples and reconstructed feed-equivalent EXPLAIN ANALYZE plans are recorded in `PERFORMANCE.md`; they use small warm local data and do not establish capacity. A read-only normal-stack check found no eligible actor for reset preview; no role changes or reset were made. Broader screen-reader, role, route and scenario acceptance remain open. Historical entries below document earlier states and are not current status.

The dated Phase 12/12A entries below this checkpoint are implementation history. Any statement there that fixtures, media, the simulator, or populated reset were absent describes that earlier state and is superseded by this checkpoint.

## Phase 12 fixture refinement in progress

New fictional fixtures distinguish monthly rent from sale pricing and omit inapplicable room counts; null remains available for missing values. A nullable, validated rental-period field is exposed in listing APIs and UI. Existing local fixtures were not overwritten and still need a reviewed correction; their period is shown as unknown. Condominium fixture summaries are now calculated by `RefreshDevelopmentSummary`, including when the guarded catalog command is repeated; the existing local batch was refreshed through that job. The additive migration was applied after creating a local database archive (not restore-tested). The current local database still has 101 users, 60 subscriptions and no transactions.

Fresh checks: isolated Laravel suite 118 tests / 1,276 assertions; `pnpm check` (including 18 frontend tests and both builds); Pint (175 files); and Larastan passed. The DemoSeeder test specifically covers rental values, absent room counts, unknown prices and summary regeneration. A new local desktop screenshot is `artifacts/phase12a/rental-period-desktop.png`; the populated account/Console and accessibility matrix was not completed. Populated cleanup/reset remains blocked by protected histories; a proposed non-destructive retirement workflow is documented in `DEMO_SEEDERS.md` but is not implemented. The payment simulator, authorized fixture photography, remaining domains and full acceptance remain open. No Phase 13 work was started.

## Phase 12 local fixture continuation

Added explicit guarded catalog and free-billing fixture commands. The existing Standard batch now contains 24 fictional properties, 16 fictional condominium projects and 60 free individual subscriptions; no real payment or external data collection occurred. Repeat calls were idempotent and the public Cebu APIs each returned six records. Catalog and billing records remain protected from cleanup; a dry-run reported 39 eligible users and 408 blocked registered records/users. The generator creates immutable listing and offer history and does not bypass triggers. Full domain coverage, paid simulation, imagery, broader cleanup and reset remain open; see `DEMO_SEEDERS.md` and `PHASE_12_ACCEPTANCE.md`. The isolated DemoSeederTest suite passed 13 tests and 90 assertions.

The complete isolated Laravel suite subsequently passed 118 tests and 1,269 assertions; Pint (174 files) and Larastan passed. Updated marketplace OpenAPI sort and pagination descriptions, captured populated local desktop/mobile homepage screenshots, and recorded limited local SQL samples. A complete ownership/OpenAPI review, visual/accessibility/role matrix and representative-volume performance analysis remain outstanding.

## Owner correction — individual accounts

The owner has removed organization workspaces and organization billing from the product model. ADR 0015 records the target, legacy dependencies and preservation constraints. Phase 12/12A remain in progress; Phase 13 has not started. Historical phase entries are retained as records of earlier implementation and tests, not current requirements.

Implementation in progress: additive account references for business profiles, listing contacts and inquiry recipients; account-scoped marketplace routes and recipient consent; personal-only customer billing selection and user history; removal of organization workspace routes and navigation; administrative listing-contact assignment and audit; corrected profile review and account screens. Legacy rows are neither dropped nor automatically reassigned. Published legacy profiles need an explicit reviewed mapping before they can appear in the corrected directory; legacy organization status remains part of existing listing visibility pending a reviewed migration. Existing personal data and financial history are untouched. The additive migration was applied to the normal local database after a custom-format archive was created and its table of contents inspected (not restored). Local organization/profile/inquiry counts were zero before and after; one billing account, zero transactions and 11 audit events remained. The public and Console endpoints returned HTTP 200 and the retired workspace API returned 404 after rebuilding the local services.

Verification: isolated Laravel suite passed 114 tests and 1,235 assertions, including recipient and personal billing isolation, role and MFA checks, and retirement of workspace routes. A subsequent focused marketplace run passed four tests and 45 assertions, including preservation and non-disclosure of a legacy inquiry. The isolated browser suite passed 18 tests, including individual profile submission, mandatory administrator MFA and administrative grids. `pnpm check`, Pint (172 files) and Larastan passed; the final profile-grid label changes were followed by type checking and linting. Complete OpenAPI schema reconciliation, broader account-focused business workflow review, deterministic individual subscription fixtures, populated demo inventory, simulator, selective multi-domain reset and prior Phase 12/12A visual and performance criteria remain open. No Phase 13 work was started.

## Phase 12A — UI review in progress

Discovery layout, accessible condominium date labels and failed-request result messages were corrected. Populated fixtures and broader visual, role and accessibility acceptance remain outstanding; see `PHASE_12A_UI_REVIEW.md`.

## Phase 12 — development fixtures in progress

Historical initial Phase 12 checkpoint: the owner revised Phase 12 to use the existing local development stack. At that time, only an initial guarded, tracked identity and shared Cebu geography batch and conservative identity cleanup were implemented; a 100-user identity-only batch was created. The local database had no owner, so a demo owner was omitted. Later Phase 12 entries below record catalog, billing, simulator, media and retirement work. Populated reset/regeneration and acceptance remain outstanding. See `DEMO_SEEDERS.md` and `PHASE_12_ACCEPTANCE.md`; earlier phase gaps remain open.

## Phase 11B — visual and workspace refinement in progress

Implemented an original generated promotional hero illustration, segmented search modes, and genuine city lookup/selection using existing bounded geography endpoints and public IDs. The Console now has user-scoped non-sensitive favorites/recent/group/theme preferences, permission-filtered quick actions with keyboard controls, an account menu, a reporting-permission-gated overview, and viewport-aware server grids. The subsequent bounded home-locations endpoint uses existing geography tables; no database schema was introduced. See `PHASE_11B_REVIEW.md` and ADR 0014.

Configured Cebu shortcuts use real public IDs from existing city records linked to the configured province or, for configured highly urbanized cities, directly to an allowed region. Coverage depends on the stored geography. Acceptance is incomplete: comprehensive detail/map/comparison/account/pricing refinement, full accessible contrast and screen-reader testing, six-viewport screenshot review, Lighthouse and production-like performance measurements, and original Phase 11 logo variants and other gaps remain. The requested reference screenshots were subsequently supplied and reviewed. Limited local before/after measurements, including a cold-load layout shift requiring investigation, are documented in `PERFORMANCE.md`. The reporting overview still runs aggregate queries on uncached requests and needs representative-volume analysis.

## Phase 11 — iestra branding and interface redesign in progress

The owner confirmed `packages/design-tokens/assets/brand/iestra-logo.png` as the approved horizontal logo. Both application shells use this single asset. Public titles, navigation, pages and local mail sender display name use iestra. The original internal identifiers and URL routes remain. The inquiry consent copy uses a distinct version while preserving historical records. See `BRAND_GUIDELINES.md`, `PHASE_11_DESIGN_REVIEW.md`, and ADR 0013.

Implemented: search-first homepage with four modes mapped to real discovery routes; bounded feed failures distinguished from empty data; responsive navigation with session-aware account links and Escape handling; mobile filter dialogs using existing controls; neutral property image fallback; permission-filtered Console navigation groups; improved PHP display and exact string conversion in billing and condo entry paths; updated metadata and sage design token. No source collection, AI, live payments, AWS deployment or demo seed was introduced. Public homepage text search searches listing/project names, not geography; location lookup remains available inside discovery filters.

The owner-supplied favicon is used by both applications. Phase 11 acceptance remains incomplete: finish other owner-approved icon/dark/social variants, customer email template branding and branding regression coverage; complete redesign and route-by-route testing of property/condo details, comparisons, maps, account, pricing, intelligence and administration; complete currency formatting and exact entry audit across all surfaces; comprehensive accessible keyboard, screen-reader, color-contrast and six-viewport review; capture and inspect the full requested screenshot matrix; and measure before/after Lighthouse, LCP, CLS, bundles and request counts with documented conditions. The existing sitemap and other Phase 04–10 gaps remain. No accessibility conformance or production readiness is claimed.

Local verification: 97 Laravel tests passed with 1,147 assertions on the rebuilt image, Pint and Larastan passed, and Composer and pnpm audits reported no known advisories. Frontend token checks, lint, strict type checking, 15 unit tests and both production builds passed during implementation. Browser testing uses the isolated browser database; final results and screenshot inspection are recorded in the design review. These are local results, not hosted CI evidence. Full performance measurements and secret scanning remain outstanding.

## Post-development integration milestone — preparation

The product is now named iestra, with the tagline “Real estate, in perspective.” The separately instructed Phases 11–18 are planned, not implemented or accepted. See `docs/INTEGRATION_ROADMAP.md` for their sequence, dependencies and the existing acceptance gaps. At preparation time the approved owner-supplied logo had not been identified. It was subsequently confirmed for Phase 11; see the Phase 11 section above. Customer-facing rebranding remains in progress. Xendit is the preferred alternative to the existing PayMongo integration, but no Xendit integration or sandbox validation is claimed. AWS EC2 is the intended deployment target, not an existing deployment.

This preparation updates instructions and documentation only; no application, database, production environment, data source, payment provider or cloud resource was changed. Prior test results below are historical; no application tests were run for this documentation-only update.

## Phase 10 — production hardening and deployment review in progress

- [x] Review the local stack, CI workflow, monitoring notes, query-plan fixtures, security controls, and applicable architecture instructions.
- [x] Add an isolated PostgreSQL custom-dump procedure with checksums, retention bounds, and a restore verifier restricted to generated `propertyradar_restore_*` databases; complete a local schema restore drill against `propertyradar_test` and confirm the scratch database is removed.
- [x] Add a conservative k6 public-discovery profile and document required test-scale, resource, latency, and cache measurements.
- [x] Add baseline framing, content-type, referrer, object, and base-URI response headers at the local Nginx edge; validate Nginx configuration and add a loopback-SSRF regression test that proves no fetch is sent.
- [x] Document the observed cache TTLs, existing EXPLAIN evidence, production boundary, migration/rollback approach, and concrete release blockers; record ADR 0012.
- [ ] Complete the requested representative-scale dataset generation and load matrix for catalog, CondoRadar, Identity, billing, reports, ingestion, and alerts.
- [ ] Profile Lighthouse/Core Web Vitals and browser traces; review every primary query family with representative PostgreSQL plans and before/after evidence.
- [ ] Close the full application security, DNS-rebinding/egress, payment concurrency/out-of-order, outage/replay, and financial reconciliation reviews.
- [ ] Select and implement production PHP/Next.js images, TLS/proxy trust, least-privilege database roles, worker egress policy, OIDC deployment, protected staging/production workflows, container scanning, and rollback/smoke automation.
- [ ] Configure external error/trace/metrics/queue/payment/source/storage alerting, object/config backup, approved RPO/RTO and retention, then pass isolated restore drills.
- [ ] Complete final cross-phase browser, sandbox payment, backup, security and production-scale acceptance.

Phase 10 is in progress and does not establish production readiness. Local verification passed 97 Laravel tests (1,147 assertions), Larastan, Pint (157 files), `pnpm check` (14 frontend tests and both production builds), Composer/pnpm audits, Nginx config validation, and an isolated PostgreSQL test-database restore drill. The local Compose stack remains development-only. Production provider, DNS/TLS edge, external monitoring, object backup destination, OIDC trust, PayMongo merchant approval, retention, and RPO/RTO are not configured. The Python dependency audit could not run on the current Windows host because `uv` is unavailable; although CI contains the audit command, its hosted result was not inspected in this phase. Representative-scale load and browser profiling are not run. See `docs/PHASE_10_OPERATIONS.md` for the operational record and release gate.

## Phase 06 — real estate intelligence foundation in progress

- [x] Reuse immutable catalog and CondoRadar history and add a bounded, cursor-paginated asking-price history summary.
- [x] Add limited same-city/type/area comparable selection with minimum sample suppression, method notes and asking-price disclosures.
- [x] Add versioned configurable scoring profiles with component weights, available evidence, missing information and explicit unknown-risk behavior.
- [x] Add integer-minor-unit mortgage, equity, acquisition-cost and rental-yield/cash-flow calculators with assumptions.
- [x] Add scheduled daily PropertyRadar market summaries and bounded/cached market reads.
- [x] Add an entitlement-checked, rate-limited deterministic assistant parser that reuses allowlisted Catalog/CondoRadar public discovery queries.
- [x] Add saved-search storage, validated filters, ownership isolation and entitlement-based alert-frequency enforcement; expose an account list and removal screen.
- [x] Add mortgage, equity, acquisition-cost and rental calculator UI; add a bounded daily market activity page and asking-price summary to property history.
- [x] Add API tests, methodology, API/performance documentation and ADR.
- [ ] Add CondoRadar market rollups and source-backed history for promotion/turnover schedule revisions; expand comparables with spatial distance, configuration and condition.
- [ ] Implement asynchronous saved-search matching, deduplicated alert delivery, unsubscribe handling and monitoring/admin workflows.
- [ ] Add MUI X intelligence administration for scoring configuration, analytics jobs/coverage, AI usage, alert delivery/failures, and historical observations.
- [ ] Add scenario comparison and score presentation; browser-test the calculator, market and history workflows.
- [ ] Add integration coverage for market job idempotency, comparable sample suppression, assistant filter results and saved-search owner/entitlement constraints; run representative EXPLAIN ANALYZE.

Phase 06 remains in progress. The current score uses evidence completeness and freshness only; the assistant is a deterministic limited parser with no AI provider; market rollups cover PropertyRadar daily snapshots only and require a city/type pair; saved searches are persisted but alerts are not delivered. Calculator screens cover mortgage, equity, acquisition costs and rental estimates, but scenario comparison is missing. See `docs/INTELLIGENCE_METHODOLOGY.md` for calculation and confidence limitations.

Local Phase 06 verification: additive intelligence migration applied to development and isolated `propertyradar_test`; full Laravel/PostgreSQL suite passed 79 tests and 886 assertions, including calculator arithmetic, bounded API validation, assistant authentication, and empty-catalog market refresh idempotency. Pint and Larastan level 6 passed. Root `pnpm check` passed design-token validation, ESLint, all workspace TypeScript checks, 14 frontend tests, and production builds for both apps. OpenAPI JSON parsed successfully. Earlier runtime smoke checks returned HTTP 200 for the calculator page and API health; rental calculator API returned expected fixed-point results. Representative intelligence query plans, browser flows and pending workflows above remain unverified/incomplete.

## Phase 05 — authorized ingestion and automation in progress

- [x] Review Phase 01–04 modular boundaries, Laravel queue/scheduler, Python worker, permissions, audit, and existing Catalog/CondoRadar entities.
- [x] Build disabled-by-default source registry with rights/config review and source-specific schedules.
- [x] Implement bounded HTTPS REST/CSV collection, durable recoverable runs, conditional requests, source locks, content hashing, and idempotent raw capture.
- [x] Implement deterministic field mapping, append-only provenance, validation/review, conservative duplicate/conflict queues, and reasoned decisions without automatic merge/publication.
- [x] Add provider-independent AI extraction contract and enforce configurable daily/monthly budgets before provider calls.
- [x] Add permission-gated MUI X operational pages for source health, schedules, runs, raw evidence, verification, duplicates/conflicts, failed jobs, and AI usage/budgets.
- [x] Add permission, disabled-by-default, bounded-pagination, audited-review, idempotent-capture and provenance integration tests; pass PHP lint/static analysis, frontend lint/type checks/builds and bounded Python adapter tests.
- [ ] Add queue recovery/dead-letter and adversarial source network tests; document representative query plans at realistic volume.
- [x] Document operator onboarding, adapter development limits, API, architecture, security, performance, OpenAPI, ADR and progress.

### Phase 05 acceptance and current limitations

Implemented foundations are intentionally not yet a production autonomous data-discovery service. No candidate sources are contacted and all newly registered sources are disabled. The Laravel collector currently permits only reviewed REST/CSV sources; Python provides bounded parsers for REST JSON, RSS, HTML metadata, PDF, Excel, CSV and verified webhook payloads, but the Python result queue is not yet dispatched/consumed by Laravel. Browser automation, secure manual document upload/object storage, partner webhook signature integration, and source-specific checkpoint recovery beyond ETag/Last-Modified are pending. AI has provider/budget/evidence contracts but no provider is configured or invoked. Candidate approval only approves a staged candidate; reversible Catalog/CondoRadar merge and publication actions are not implemented. Raw evidence is append-only and configurable retention/expiry and dead-letter management remain pending. Phase 05 must remain in progress until those workflows and their tests are complete.

No candidate source is presumed accessible or commercially reusable. Source candidates remain disabled until an administrator supplies evidence of permission, allowed scope, and any required configuration reference. No production data collection is enabled by this phase work.

Local Phase 05 verification: Laravel/PostgreSQL/PostGIS suite passed 67 tests and 859 assertions; targeted Ingestion tests passed source permission, privilege, pagination, audit, duplicate review, raw idempotency and provenance checks. Composer Pint and Larastan level 6 passed. `pnpm check` passed design-token validation, ESLint, workspace TypeScript, 14 frontend tests, and production builds for both apps. Worker Ruff and 6 parser/task tests passed; pip-audit found no known third-party vulnerabilities after updating pypdf to 7.2.0 (the unpublished local worker package is not available on PyPI for audit). OpenAPI JSON parsed successfully. Browser flows, ingestion-specific EXPLAIN ANALYZE and several unfinished workflows below remain outstanding.

## Phase 04 — CondoRadar implementation in progress

- [x] Review Phase 01–03 architecture and establish CondoRadar ownership over shared Catalog and Geography references.
- [x] Add normalized developer, development, tower, phase, unit, offer, payment, source, regulatory, construction, turnover, inventory, summary, and history schema.
- [x] Add public bounded discovery/detail/comparison/developer/saved-development APIs and CondoRadar routes.
- [x] Add permission-gated administrative queries, server-side MUI grids, source/developer/project/offer/payment/timeline entry forms and async relation lookup.
- [x] Add public CondoRadar discovery, lifecycle pages, details, comparison, developer profiles and account saved developments.
- [x] Add append-only price/status history, payment-schedule version guard, source-aware publishing, audit events and async summary refresh.
- [ ] Finish regulatory document/source-reference writes, phase-level management, and project media upload/processing UI.
- [x] Run the additive PostgreSQL/PostGIS migration and four isolated API integration tests (39 assertions), including cursor limits, public-ID isolation, admin permission/audit behavior, and immutable payment schedule versions.
- [x] Run the complete Laravel/PostgreSQL suite: 63 tests and 757 assertions, including Phase 01–03 regression coverage.
- [x] Run `pnpm check`: design-token check, ESLint, TypeScript, 14 frontend tests, and production builds for both Next.js apps.
- [x] Pass Laravel Pint across all 112 API files; fix the queued-summary trait import found by administrator integration testing.
- [ ] Run CondoRadar browser flows, representative-volume EXPLAIN ANALYZE, and route authorization review.
- [ ] Finish regulatory document/source-reference writes, phase-level management, project media upload/processing UI, and the full acceptance review.

No real project facts or property fixtures are seeded. The phase remains in progress: document/source-reference mutations, phase-level management, a project media upload/processing flow, browser-level verification, representative query plans, and the full route authorization review remain incomplete. Do not treat the currently read-only regulatory and verification grids as complete management workflows.

## Phase 03 — implemented; local acceptance verified

- [x] Review instructions, existing Identity/Administration boundaries and Phase 03 requirements.
- [x] Normalized Catalog/Geography schema, ownership, provenance, privacy and lifecycle rules.
- [x] Public bounded discovery/detail/map APIs, saved properties and reports.
- [x] Authorized management APIs, media processing and idempotent bulk jobs.
- [x] Public discovery/detail/compare and nine required MUI management pages (plus taxonomy editors).
- [x] PostgreSQL integration, browser tests, query counts and representative EXPLAIN ANALYZE.
- [x] Lint, type checking, builds, security review, documentation and local acceptance record.

### Phase 03 acceptance evidence

Verified locally on 2026-11-30 (Asia/Manila):

- Laravel PostgreSQL/PostGIS suite: 59 tests, 696 assertions; includes canonical-property/listing separation, duplicate prevention, lifecycle guards and transitions, stale-verification invalidation, minor-unit price history, sanitized previous/new audit values, query counts, page bounds, filters, PostGIS privacy/viewport bounds, auctions, acquired assets, reports, saved references, comparison, bulk idempotency, listing expiry, media re-encoding and all Phase 01/02 regressions.
- Browser suite: 9 Chromium tests passed against isolated browser DB and production Next builds, including public listing search/detail/source links, sale filter/search state, account/session and administrator workflows, all seven Phase 02 grids and mobile layouts. Property data is explicitly marked test-only and seeded only by the guarded `propertyradar_browser_test` script.
- `pnpm check` passed: canonical token drift check, zero-warning ESLint, all workspace TypeScript checks, 14 unit/component tests and production builds for both applications. Frontend route output includes all seven required `/properties` routes and all catalog administration pages.
- `pnpm audit --prod` reported no known production dependency vulnerabilities.
- Laravel Pint passed and Larastan level 6 reported no errors. API Docker image includes GD with JPEG/WebP support; upload limits match the 5 MiB application cap. Both catalog migrations applied to the development database. Browser fixtures remain in the separate test database; the development database contains no catalog fixtures.
- OpenAPI JSON syntax validated. API, architecture, database, design, security, performance, billing and README documentation updated; ADR 0005 records the model boundaries and verification/location decisions.
- `EXPLAIN (ANALYZE, BUFFERS)` in the isolated browser DB with 10,000 temporary properties and offers used `catalog_feed_price` for a bounded low-price feed (25 rows, 0.388ms, 161 shared buffers hit) and `catalog_public_location_gist` for a bounded viewport (200 rows from 900 candidates, 3.690ms, 393 shared buffers hit). The guarded SQL rolls back all fixtures; plans and limits are recorded in `docs/PERFORMANCE.md`.

Phase 03 delivers a publishable property catalog and UI foundation, not a populated commercial inventory. Licensed, verified source records must be supplied before the public discovery pages contain real listings. Sale/rental marketplace submission flows, automated source ingestion, condominium lifecycle, billing-based entitlement resolution and production media/licensing operations remain separate owner workflows/later phases. Hosted CI and production readiness remain unverified.

## Phase 01 — foundation implemented; local acceptance verified

Date: 2026-11-30 (Asia/Manila). Hosted CI verification remains pending. Do not treat the hosted CI acceptance criterion as satisfied until its first successful GitHub run.

## Implementation checklist

- [x] Review permanent instructions and inspect repository. Only AGENTS.md existed; no working application was replaced.
- [x] Initialize monorepo with four applications, four shared packages, independent pnpm/Composer/uv locks, infrastructure, scripts and CI.
- [x] Establish all twelve domain ownership boundaries. Identity owns the first model and tables; remaining modules reserve documented boundaries without speculative business code.
- [x] PostgreSQL/PostGIS migration, BIGINT internals, unique public ULIDs, indexed foreign keys, UTC connection conventions and isolated test database.
- [x] Laravel /api/v1 envelopes, safe errors, validation format, request IDs, pagination helpers, configurable rate limiting and dependency readiness.
- [x] Sanctum installation and token migration; fail-closed grid request and Horizon authorization. No privileged business endpoint is exposed.
- [x] Public Atomic Design controls, states, dialog, breadcrumbs, pagination, property-card foundation, homepage, product entries and validated search shell.
- [x] Separate MUI application, responsive shell, theme provider, Community server grid, Community paired date pickers, loading/error boundaries and request cancellation.
- [x] Canonical design tokens with generated CSS drift check. No fabricated inventory, prices, market metrics or charts.
- [x] Docker API/web/admin/Python/PostGIS/Redis/Horizon/scheduler/Nginx/S3/mail services, health checks, persisted volumes and randomly generated local credentials.
- [x] Automated tests, lint, type checks, formatting, static analysis, audits, redacted secret scanning and production frontend builds.
- [x] Architecture, API/OpenAPI, database, design, security, performance, billing, setup documentation and three ADRs.
- [x] Local acceptance and query-plan review.
- [ ] Hosted GitHub Actions run. The repository has no remote; workflow execution cannot be verified here.

## Verified results

| Check | Result |
| --- | --- |
| pnpm check | Passed token drift check, ESLint, all workspace TypeScript checks, 11 unit/component tests and both Next.js production builds |
| Chromium browser tests | 4 passed against production builds: search/navigation, invalid input, mobile layout and runtime errors |
| Laravel in Linux Docker | 16 tests passed, 111 assertions, including real PostGIS migration and identity checks |
| PHP quality | Composer validation, Pint and Larastan level 6 passed |
| Python | Ruff and 3 tests passed on Windows and Linux Docker with Python 3.13 |
| Dependency audits | pnpm, Composer and pip-audit reported no known third-party vulnerabilities; the local unpublished Python package is not a PyPI audit target |
| Secret scanning | Gitleaks passed with redaction; generated caches and ignored local credentials excluded |
| Compose | Final image builds and startup passed; 11 runtime services healthy; migration and storage initialization jobs exited successfully |
| Fresh database bootstrap | Separate temporary Compose project created both development and test databases from an empty volume; temporary project and its volumes were removed |
| Gateway smoke | Public homepage, both product routes, search, admin, liveness, PostgreSQL/Redis readiness and safe 404 envelope passed |
| Database plan | Public-ID lookup used users_public_id_unique via Index Only Scan, 0 heap fetches, 0.056ms execution on the empty local test table |
| Schema review | User public-ID/email indexes and session user-ID/last-activity indexes present |
| Visual review | Desktop public/admin and 390px mobile screenshots inspected; no horizontal overflow in browser checks |

Measured five consecutive requests per route through the local Docker gateway after startup. Median response times: liveness 21.17ms, readiness 18.50ms, public homepage 38.93ms. These are local development observations, not production throughput or realistic property-query benchmarks. Raw samples and screenshots are in ignored artifacts/.

## Corrections made during verification

- Replaced a Windows-mounted shell initializer with SQL for portable fresh database startup.
- Corrected non-root working-directory ownership and separated dependency layers from source copies for rebuild caching.
- Added dynamic Docker DNS resolution to Nginx upstreams for container replacement.
- Forced both server and environment test settings and added a pre-migration database guard; tests cannot silently fall back to the development database.
- Matched Laravel 13 lowercase ULID generation using framework validation.
- Updated the vulnerable Python test-runner dependency and reran its audit.
- Made technical health probes independent of rate-limiter cache availability; business API routes retain rate limiting.
- Kept queue blocking shorter than Redis read timeout and queue timeout shorter than retry_after.

## Scope, assumptions and remaining work

No Git remote or commit was created. Git was initialized locally. Hosted CI is configured but has not run; no deployment was performed.

This is a development Docker stack, not a production deployment recipe. Production TLS/FPM or equivalent runtime, separate database roles, privileged administrator MFA, audit persistence, operational alerting, backups and restore validation must be implemented in their relevant phases before release.

Search accepts and validates queries and product selection, then shows an explicit empty-coverage state. There is no inventory or licensed data source yet. The administration shell contains no sensitive records or privileged operations. Grid and date-range foundations are reusable components, not simulated business screens.

Authentication workflows, role/entitlement configuration, actual property search, ingestion adapters, AI provider integration, billing/PayMongo and subscription management remain later-phase work. Python currently publishes a health heartbeat and does not consume Laravel queue internals. No mock production data or fake market analytics was introduced.

No listing query or large dataset exists to benchmark. Realistic fixture-volume EXPLAIN ANALYZE and cache invalidation must accompany future domain queries. Current static shells change on rebuild; admin query caching has a 30-second stale time and cancellation, with no mutation invalidation needed yet.

Windows native PHP lacks PostgreSQL/Redis/process extensions used by the full stack. Run integration and Horizon checks in Linux Docker. The repository retains AGENTS.md as the permanent engineering contract.

## Phase 02 — implemented; local acceptance verified

Implementation checklist:
- [x] Inspect Phase 01, instructions, dependencies and application boundaries.
- [x] Database identity/RBAC/organizations, configurable entitlements and append-only audits.
- [x] Cookie/CSRF authentication, verification/recovery, sessions and account lifecycle.
- [x] MFA enrollment/challenge/recovery and mandatory privileged MFA.
- [x] Policy-protected organization and administrative APIs with bounded queries.
- [x] Public account/security/organization UI and MUI administration pages.
- [x] Security/isolation tests, browser flows, static checks, builds and query plans.
- [x] Documentation, ADRs and final acceptance review.

Decisions: keep shared organizations in Identity; use Laravel Fortify's maintained TOTP provider, Sanctum session cookies, configurable database roles/permissions, and explicit ownership invariants. No billing implementation or fabricated records.


### Phase 02 acceptance evidence

Verified locally on 2026-11-30 (Asia/Manila):

- PostgreSQL/PostGIS PHP suite: 44 tests, 403 assertions, including role/last-owner safeguards, mandatory/optional MFA and replay protection, signed verification/password recovery, sessions/expiry/revocation, rate limits, organization isolation/invitations and entitlements. Route inspection tests require every administration operation to declare authentication, session, verification, privileged MFA and permission middleware, plus recent authentication for mutations. Multi-page account/audit tests verify safe public IDs and valid cursors.
- Frontend: token drift, zero-warning ESLint, strict TypeScript, 14 unit tests and production builds for both Next.js applications passed.
- Chromium: 7 tests passed against an isolated browser database. Covered CSRF rejection, HttpOnly/Lax cookie handling, registration, queued Mailpit verification and reset links, login with the reset password, logout, denied buyer administration, mandatory owner MFA, all seven server-backed grids, page navigation, reason-required suspension, independent organization verification, and mobile layouts. Screenshots/traces are in ignored artifacts. Browser-only rate settings accommodate exercising all screens rapidly; normal stack throttles are unchanged.
- Laravel Pint (77 PHP application files), Larastan level 6, Composer validation and dependency audit passed. pnpm audit and redacted Gitleaks scan found no known vulnerabilities/leaked secrets. Unchanged Python checks passed (3 tests).
- Local Docker stack rebuilt and healthy; additive migrations applied. Gateway/public/admin/readiness/error smoke checks passed. Main development database contains zero user fixtures; browser fixtures remain isolated.
- EXPLAIN ANALYZE on 10,000 temporary users and 50,000 temporary audits: selective user search 11.253ms; bounded audit index scan 0.037ms. All performance fixtures rolled back. These are local observations, not production benchmarks. The guarded SQL lives in apps/api/tests/Performance/identity.sql.

### Corrections and scope

Preserved Phase 01 boundaries: Identity owns all user/organization mutation actions; Administration orchestrates and owns immutable audits through the SecurityAudit contract. Fixed non-JSON authentication redirects, malformed structured email validation, first-party origin enforcement before account/mail writes, TOTP replay handling, cursor alias mapping, grid pagination loading state, and cached-navigation assumptions in browser checks. Audit writes accompany sensitive mutations in transactions. Indexed date/ID ordering matches chronological cursor queries.

No hosted CI run, remote repository or deployment exists yet. CI is configured for the same checks but remains unverified on GitHub. Production TLS, least-privilege database users, backup/restore operations, retention policy and deployment hardening remain release requirements. No production-readiness claim is made.

Saved properties are a real empty, read-only foundation until licensed Catalog records exist. Account deletion requests are persisted and visible in authorized user details; irreversible fulfillment/retention is a reviewed future workflow. Subscription summaries, billing plans/PayMongo, actual saved searches/alerts/listings/AI consumption and paid entitlement resolution remain their later phases. The free provider already declares the required boolean, usage, frequency, member, listing, API and AI allowance contracts. No fake property/financial records or default privileged users were introduced. Owner bootstrap requires an existing verified account and an audit reason; MFA is enforced before administration access.

## Phase 07 — billing foundation implemented; acceptance incomplete

Implemented: additive normalized billing schema; environment-configurable five plans and prices; immutable price versions; personal and organization billing accounts; first-party customer pricing/subscription/invoice/payment pages; server-authoritative hosted checkout; signed environment-specific PayMongo webhook ingestion with safe payload allowlisting and deduplication; pending-to-active payment confirmation with amount/currency checks and balanced ledger entries; cancellation scheduling/expiry; configurable entitlement resolution and metered usage; finance-protected plan price publication and complimentary entitlement grants; paginated administration resources; six focused billing tests.

Verified locally: targeted `BillingTest` passes (6 tests, 29 assertions), and container migrations/configuration complete. The Phase 07 acceptance criteria are not complete. The current checkout is one-time/manual renewal. Automated recurring lifecycle, payment retrieval/retries, failed renewals, out-of-order events, refund request/approval/provider confirmation, dispute/chargeback handling, scheduled provider reconciliation, settlement import, invoice downloads/tax calculation, payment-method management, plan-change proration, grant UI revocation, and organization entitlement selection remain incomplete. No merchant credentials were available, so no live/sandbox provider transaction was run. PayMongo recurring capability must be enabled for the merchant before that workflow can be completed. No BIR-compliance claim is made. Representative billing EXPLAIN plans are pending.

To complete acceptance: enable and test merchant-supported recurring payment methods or explicitly keep manual renewal; implement and test lifecycle/webhook transitions, refund separation and provider confirmation, settlement reconciliation, tax-reviewed document generation, customer retry/payment-method workflows, organization account context, and operational retention/alerting; then run the full Laravel suite, frontend lint/type/build/test, and isolated sandbox test suite. Phase 07 must remain in progress until these are satisfied.

## Phase 08 — reporting and enterprise administration foundation; acceptance incomplete

Implemented: added a Reporting module with an MFA/permission-protected overview API, Manila date filters capped at 366 days, platform/user/subscription/catalog/ingestion/AI aggregates, registration time-series points, and actual confirmed financial aggregates. Added `reporting.read` for platform and finance administrators and `reporting.export` for finance administrators with additive role-permission migrations. Added bounded transaction search/pagination/detail endpoints and a finance reporting UI with MUI X charts, date filters and transaction grid/detail view. Added separately paginated user billing-history endpoints for subscriptions, payments, invoices and usage; account history includes the user’s own and member-organization accounts and financial history requires `billing.read`. Plan rows expose active subscriber count and confirmed gross collections. Shared `ServerGrid` supports unknown totals, refresh and retry. Added reasoned/audited asynchronous CSV export jobs for transactions, failed payment attempts and outstanding invoices, bounded to at most 366 days, chunked at 500 rows, formula-safe and stored privately; requester/platform owner downloads expire after 24 hours.

Metric definitions: active in the last 30 days means an active account with any recorded session activity in the last 30 days; later logout/revocation does not erase that period activity. Current subscriptions count active, scheduled-cancellation and past-due states; trialing is separate. Collection aggregates include confirmed charge transactions by paid_at; refunds and chargebacks are separate deductions; fees and settlements are provider-recorded values only; open invoices are shown at face value. AI cost is the ingestion system's estimated cost, not an accounting expense. Condo verification count is labeled unverified source claims because there is no separate pending condo verification table. MRR/ARR return null because current billing uses manual one-time renewal and no recorded consent can prove a recurring commitment. Overview freshness is request time, not a cached projection timestamp.

Acceptance incomplete: recurring MRR/ARR, subscription cohort/churn/revenue-churn/ARPA analytics, full financial report families and report reconciliation, XLSX/PDF summary exports, periodic aggregate tables and idempotent refresh, report caching, financial approval thresholds, plan create/edit UI and configuration preview, transaction settlement/reconciliation detail and correlated sanitized webhook references, downloadable customer statements, and realistic reporting EXPLAIN ANALYZE remain outstanding. Existing Phase 07 refund/reconciliation provider workflows are also absent and block full financial acceptance. No synthetic metrics were added.

Verification: full Laravel suite passes in Linux Docker (92 tests, 1,088 assertions); Larastan level 6 and Pint pass; `pnpm check` passes design-token drift check, ESLint, all strict workspace TypeScript checks, 14 tests, and production builds for web/admin. The native Windows PHP lacks PostgreSQL PDO, so PostgreSQL acceptance ran in Docker. OpenAPI JSON parses successfully. Security scan, browser review and measured reporting EXPLAIN ANALYZE remain pending. Do not mark Phase 08 complete until these checks and remaining workflows are implemented.

## Phase 09 — public launch and marketplace foundation; acceptance incomplete

Implemented: responsive navigation with requested discovery destinations; public homepage cards are server-fetched from bounded, authorized PropertyRadar and CondoRadar feeds and omit empty sections; recent foreclosure and verified development sections show only real current data. Detail metadata uses record titles and canonical URLs; filtered property/development listing combinations are noindex; robots directives and a sitemap index with static/property/development segments are configured. Added service-provider directory entries gated by active, verified organizations and approved business profiles. Business organizations can submit a profile for review; a privileged, MFA-protected MUI X server-side grid reviews profiles with reasoned immutable audit events. Brokers can view organization listing status. Buyers can submit rate-limited listing inquiries only with explicit recorded consent; inquiry messages are encrypted at rest, notification email omits contact details, 24-hour duplicate submissions are blocked, and only recipient-organization members can retrieve consented buyer contact details and change inquiry status. Marketing email preferences default off and record per-category consent/withdrawal. Added mobile homepage styles, account email-preference and business-portal screens, API/OpenAPI/security/architecture docs, and migration-based Marketplace storage.

Acceptance incomplete: broker listing create/edit and performance analytics; saved CRM/customer inquiry workflows and recipient notifications beyond email notice; developer tower/offer/schedule/promotion/stock management, validated spreadsheet imports and claim review; complete broker/developer/service-provider credential verification; service provider enquiry dispatch/areas taxonomy management; advertising inventory, campaigns, budgets, placements, impression/click reports, sponsored ranking separation; paid entitlement enforcement for partner tools and listings; newsletter double opt-in, content delivery, saved-search/project/price-drop/market-report notifications, unsubscribe delivery integration, upgrade and renewal reminders; admin inquiry monitoring and marketing-content management; public developer/city/type/turnover landing-page expansion, structured data, redirects and XML sitemap cursor segmentation beyond the current first 50 property/development feed rows; real phone/SMS channel; realistic browser visual review and search-engine validation. No sponsored content, transaction commission, fabricated property records, or unsolicited marketing was introduced. The current manual-renewal billing model and incomplete Phase 07 refund/reconciliation paths also remain commercial launch blockers.

Verification completed locally: the additive Phase 09 migration and prior pending additive reporting migrations are applied to the development database; the full Laravel/PostgreSQL/PostGIS suite passes (95 tests, 1,139 assertions), including consent-required inquiry submission, encrypted-at-rest messages, duplicate throttling, organization isolation, inquiry status auditing, profile review and server pagination bounds, and consent withdrawal. Larastan level 6 reports no errors and Pint passes all 157 PHP files. `pnpm check` passes design-token validation, ESLint, strict workspace TypeScript, 14 tests and production builds for both Next.js apps. OpenAPI JSON parses successfully and `git diff --check` passes. Browser visual review, search-engine validation, representative-volume query plans, and the unfinished workflows above remain outstanding. No production data or `phase-development` contents are included.

Current Phase 12/12A state: the normal local Standard batch contains generated identities, catalog and account-owned billing scenarios; three property fixtures and three condo developments have licensed, disclosed images. The normal `/condos` list and one development detail were visually inspected, with media HTTP 200 and screenshots recorded in `artifacts/phase12a/`. Small and Standard populated reset/regeneration have isolated mixed-data, target-count, media-idempotency and phase-resume coverage; no normal-stack preview or confirmation was run because no eligible MFA actor has all required permissions. Broader UI, source-rights workflow, data combinations and performance acceptance remain open. Older identity-only observations in dated progress entries describe earlier states. See `PHASE_12A_UI_REVIEW.md`.

Historical Phase 12 continuation (earlier checkpoint): a guarded identity-only reset previewed cleanup and refused referenced or unsupported batches. Public catalog source checks were tightened, and condo source changes invalidate affected summaries. Subsequent Phase 12 implementation added the guarded catalog, local simulator and licensed images, plus per-domain retirement; the populated reset/regeneration protocol and full acceptance remain incomplete.
