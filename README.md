# iestra

Real estate, in perspective. iestra unifies the internally named PropertyRadar and CondoRadar applications, beginning in Cebu. Phases 01–09 establish shared application foundations and public/product workflows; Phase 10 hardening and production readiness are in progress. The next phases are described in [the integration roadmap](docs/INTEGRATION_ROADMAP.md) and require separate instructions. Implementation status and launch blockers are tracked in `docs/IMPLEMENTATION_PROGRESS.md`. Production property inventory and paid functionality are not bundled as demo data. Customer-facing rebranding is planned for Phase 11.

## Local setup

Prerequisites: Docker Desktop with Linux containers, Docker Compose v2 and Python 3 (bootstrap only). Native development additionally uses Node 22.14+ or 24, pnpm 11.25.0, PHP 8.5 with PostgreSQL/Redis/pcntl/posix extensions, Composer 2 and uv. Queue processing requires Linux; use Docker on Windows.

```sh
python scripts/bootstrap.py
docker compose up --build --wait --wait-timeout 300
```

Bootstrap generates ignored `.env` with unique local credentials and preserves existing files. Compose builds from lockfiles, starts database and Redis, applies migrations once, and starts API, Next.js web/admin, Horizon, scheduler, Python heartbeat, Nginx, MinIO and Mailpit. Initial builds need internet and several minutes. Migration auto-run is development only, never a production deployment policy.

Phase 12 fixture development is in progress. The current identity-only, disabled-by-default local seeder and its safety limitations are documented in [demo seeders](docs/DEMO_SEEDERS.md); property fixtures and simulated payments are not yet available.

- Public application: [localhost:8080](http://localhost:8080)
- Administration: [localhost:8081](http://localhost:8081)
- API: [liveness](http://localhost:8080/api/v1/health), [readiness](http://localhost:8080/api/v1/ready)
- Mail: [localhost:8025](http://localhost:8025)
- Storage console: [localhost:9001](http://localhost:9001) (credentials in ignored `.env`)

Change GATEWAY_PORT/ADMIN_PORT in `.env` if ports conflict, and set SANCTUM_STATEFUL_DOMAINS to include those exact first-party hosts/ports. Frontends run development servers in Docker; after edits rebuild affected service (`docker compose up -d --build web`) because source is copied, not bind mounted. Stop with `docker compose down`; named data volumes remain. Never remove volumes without explicitly deciding to discard local data. Existing Postgres volumes created before test-DB initialization may need the test database created manually; do not reset volumes.

## Checks

```sh
pnpm install --frozen-lockfile
pnpm check
pnpm exec playwright install chromium
pnpm test:browser
docker compose exec api php artisan test
docker compose exec api composer lint
docker compose exec api composer analyse
docker compose exec api composer audit
python -m uv sync --frozen --project apps/workers
python -m uv run --project apps/workers ruff check apps/workers
python -m uv run --project apps/workers pytest apps/workers/tests
python -m uv run --project apps/workers pip-audit
pnpm audit --audit-level high
python scripts/smoke.py
```

Laravel integration tests use a separate `propertyradar_test` database. Never run RefreshDatabase against a live or development data database. CI runs the same PostgreSQL/PostGIS integration and frontend production builds; it does not deploy.

## Repository and decisions

See [architecture](docs/ARCHITECTURE.md), [database](docs/DATABASE.md), [API](docs/API.md), [design](docs/DESIGN_SYSTEM.md), [security](docs/SECURITY.md), [performance](docs/PERFORMANCE.md), [billing](docs/BILLING.md), [Phase 10 operations and release gate](docs/PHASE_10_OPERATIONS.md), [ADRs](docs/adr), and [implementation progress](docs/IMPLEMENTATION_PROGRESS.md). The Compose stack is local-development only; the Phase 10 runbook lists the missing production controls. Permanent instructions live in [AGENTS.md](AGENTS.md).

Framework references: [Laravel installation](https://laravel.com/docs/13.x/installation), [Next.js App Router](https://nextjs.org/docs/app), [MUI server data](https://mui.com/x/react-data-grid/server-side-data/). Exact installed versions are recorded in independent lockfiles.

## Identity and administrator setup

Rebuild/start the stack after updating source: `docker compose up -d --build --wait`. The migrate service applies additive schema and installs configured identity defaults. Register at `/register` and follow the verification link in Mailpit. Queue services must be healthy for mail delivery. There are no seeded users or default privileged passwords.

To initialize the first platform owner, use an existing active verified account:

```sh
docker compose exec api php artisan identity:bootstrap-owner owner@example.com --reason="Initial platform ownership setup"
```

This command refuses when an owner already exists, creates an audit event and revokes old sessions. Sign in again through administration and enroll MFA. Subsequent assignments use authorized Roles/User administration with recent password/MFA and a reason. Configure role/permission/free-entitlement defaults in apps/api/config/identity.php; `identity:configure` installs missing definitions and synchronizes free entitlements while preserving edited permission grants. Review configuration changes rather than embedding business rules in components.

`pnpm test:browser` builds against the optional browser-tests profile and creates only a separate propertyradar_browser_test database with explicitly reserved fixtures. It stops its API/queue afterwards. Normal local accounts remain separate. Integration tests use propertyradar_test and reject accidental fallback. Do not run fixture scripts against application databases. Development fixture passwords are test-only and never create accounts in the normal stack.

Account deletion submits a persisted request for privacy review; automated irreversible erasure/retention decisions are not performed. Saved properties await real Catalog listings, and subscription summaries await Phase 07. No property or financial data is fabricated.

### Ingestion operations

Phase 05 adds `/ingestion/sources`, schedules, runs, failed jobs, raw records, extraction/verification, duplicate/conflict, AI usage/budget and source-health administration. New sources are disabled. Before enabling any feed, verify written permission for commercial reuse and record its exact allowed data scope, rate terms and evidence URL. Start only with the reviewed REST/CSV adapters; other parsers are not yet connected to Laravel collection. Never configure authentication bypasses, CAPTCHA or paywall handling. Raw evidence has no automated retention job yet, and no AI provider is enabled. See [API](docs/API.md), [security](docs/SECURITY.md), [performance](docs/PERFORMANCE.md) and [ADR 0007](docs/adr/0007-authorized-ingestion.md).

The Phase 11 redesign is in progress. See [brand guidelines](docs/BRAND_GUIDELINES.md) and the [design review](docs/PHASE_11_DESIGN_REVIEW.md); visual, accessibility, performance and full-route acceptance remain incomplete.
