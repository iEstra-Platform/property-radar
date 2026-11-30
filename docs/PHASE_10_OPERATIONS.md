# Phase 10 operations and production-hardening record

## Status

This document is an operator checklist and a record of current evidence. It does not assert production readiness. No production cloud account, DNS zone, TLS issuer, monitoring account, backup bucket, or PayMongo merchant credentials are configured in this repository.

## Environment boundaries

The root `compose.yaml` is a local development stack. It runs Laravel's development server and Next.js development servers, and the checked-in Nginx listener binds to loopback. Do not publish these services directly to the internet. A production deployment needs separate immutable production images, a PHP-FPM or production HTTP runtime, Next.js standalone runtime images, TLS termination, trusted-proxy configuration, private dependency networks, least-privilege database credentials, secret-manager integration, and a deployment rollback target. Do not set `APP_DEBUG=true` or `SESSION_SECURE_COOKIE=false` in a public environment.

The application currently defaults PayMongo to test mode. Live mode stays disabled until merchant activation, live credentials, production webhook registration and signature verification, finance/legal approval, outage/retry drills, and reconciliation acceptance are complete. Never place production credentials in Compose files, CI variables with broad scope, build arguments, logs, or container images. For AWS, prefer GitHub Actions OIDC and workload identity; do not create long-lived deployment keys.

## Database and object-storage recovery

The PostgreSQL backup script writes a custom-format dump and adjacent SHA-256 file under a protected path outside the repository. It requires an explicit database and backup directory:

```sh
BACKUP_DIR=/secure/backups/propertyradar \
BACKUP_DATABASE=propertyradar \
BACKUP_RETENTION_DAYS=35 \
bash scripts/backup-postgres.sh
```

Verify the dump checksum and restore it into a disposable database whose name is generated with the `propertyradar_restore_` prefix:

```sh
RESTORE_VERIFICATION_CONFIRM=YES_I_AM_USING_AN_ISOLATED_DATABASE \
bash scripts/verify-postgres-backup.sh /secure/backups/propertyradar/propertyradar-YYYYMMDDTHHMMSSZ.dump
```

The restore verifier requires an explicit isolated-database confirmation and never targets the source database; it creates, inspects, and drops only its uniquely generated scratch database. Run it on a protected operations host with enough free disk for a full additional restore. Keep backups encrypted at rest and in transit, use a separate backup identity, deny application write access to the backup destination, and monitor age, size, checksum, and restore success.

PostgreSQL automation does not back up S3-compatible object contents or secret-manager configuration. Configure versioning/replication or an independently credentialed object-store mirror, and test restoring objects into a separate bucket before any cutover. Preserve code/configuration by immutable release revision; back up secrets only through the chosen encrypted secret manager. Never archive `.env` into the repository or an unencrypted backup path.

The business owner must set and approve numeric RPO/RTO targets, retention by data class, encryption-key recovery, and incident contacts before production. No values are inferred here because they affect privacy, finance, and service commitments.

## Query plans and load profile

Existing reproducible PostgreSQL plans are in `apps/api/tests/Performance/identity.sql` and `catalog.sql`. They guard an isolated test database and roll back fixtures. Prior Phase 02 and Phase 03 timings are local 10k-row observations, not service-level objectives. CondoRadar, reporting, billing, ingestion, and high-volume watchlist paths still need representative-volume plans and review.

`tests/load/public-discovery.js` exercises bounded PropertyRadar, CondoRadar, developer, and comparable feeds with k6. Use only a separately provisioned staging/test stack containing synthetic fixtures; the script has a conservative default (10 virtual users, 2 minutes), and its thresholds are starter regression guards rather than production capacity claims. Supply an approved k6 image by digest and run, for example:

```sh
docker run --rm -i --network host \
  -e BASE_URL=https://staging.example.invalid \
  -e VUS=25 -e DURATION=5m \
  approved-k6-image@sha256:REPLACE_WITH_REVIEWED_DIGEST \
  run - < tests/load/public-discovery.js
```

Record CPU/memory limits, database pool and connection caps, PostgreSQL `pg_stat_statements`, Redis and queue configuration, fixture row counts, concurrency, warm/cold cache state, p50/p95/p99, errors, database CPU/connections, query latency, queue delay, and cache hit ratio with each run. The requested 100k properties, 250k listings, 10k developments, 1m history rows, 100k users, and 1m financial records have not yet been loaded or benchmarked. Authentication, admin, payment, report-export, and ingestion concurrency profiles are also pending.

## Current cache contract

| Data | Current behavior | Invalidation / boundary |
| --- | --- | --- |
| Homepage public feeds | Next.js revalidation at 300 seconds; bounded rows | Time-based; newly published content may take up to 5 minutes to appear |
| Static sitemap | Revalidation at 3600 seconds | Time-based; dynamic catalog sitemaps are still capped at the first 50 API rows |
| Property/development sitemap | Revalidation at 3600 seconds | Time-based; needs cursor-backed sitemap segmentation before catalog growth |
| Market summary | Laravel cache using configured `intelligence.market_cache_seconds` | Normalized public query key; explicit write invalidation and stale bound still require acceptance review |
| Admin TanStack queries | 30-second client stale time | Client memory only; sensitive data must not be persisted/shared across accounts |
| Entitlements, reports, organization data | No shared application cache in the current foundation | Keep database authoritative; any future cache key must include account/organization scope and invalidate on confirmed payment, cancellation, role/membership change, and suspension |

Do not cache authenticated account, inquiry, billing, payment, audit, or organization data in a public CDN. CDN rules must bypass API and account paths and honor `private`/`no-store` responses.

## Security review findings

- Authentication uses first-party Sanctum cookies, CSRF checks, encrypted sessions, MFA for privileged roles, and bounded authentication/security throttles. Continue browser acceptance after every auth/proxy change.
- Server-side policies, organization scoping, and finance permissions exist. Phase-specific gaps in billing lifecycle, refunds, reconciliation, notification delivery, and administrative workflows remain release blockers.
- Ingestion checks HTTPS, rejects URL credentials and redirects, resolves A and AAAA records and rejects private/reserved IPv4 and IPv6 targets, and bounds streamed responses. DNS is checked before the HTTP connection, so DNS rebinding cannot be ruled out at application level. Production egress must pass through a policy-enforcing proxy/firewall that blocks loopback, private, link-local, reserved, and cloud-metadata ranges after resolution; deny direct worker egress.
- Public/admin Nginx responses now include `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, and a restrictive framing/object/base-uri CSP fragment. HSTS, full CSP with nonce/reporting, and TLS must be configured only at the real HTTPS edge and verified against all Next.js/auth flows.
- Current Composer and pnpm audits report no known advisories in the local run. The Python audit could not run because `uv` is unavailable in the Windows host; rerun in CI/container. Container image scanning and continuous monitoring are not configured.
- Logs are structured with request IDs and omit request bodies. External error tracking, distributed tracing, API latency/database metrics, queue/source/payment/webhook/AI/storage alerts, and tested alert delivery are not configured.

## CI, release, and rollback

GitHub Actions currently runs frontend checks, PHP lint/static-analysis/tests and Composer audit, worker lint/tests/audit, secret scanning, plus Docker Compose/browser integration. It does not publish immutable images, scan container images, deploy staging, run post-deploy smoke/rollback checks, or gate production with a protected environment approval. No deployment target or OIDC trust policy is configured.

Use expand/contract migrations: deploy nullable/additive schema first, deploy code that can read old and new representations, backfill in bounded idempotent jobs, switch reads/writes, then remove obsolete schema in a later approved release. Review migration lock duration and rollback compatibility on a production-shaped clone. Never automatically run destructive down-migrations during rollback; roll application images back while retaining compatible expanded schema, then schedule schema cleanup after data validation.

Before deployment, build and scan immutable artifacts, deploy to staging, run readiness and synthetic-user smoke checks, verify queue/scheduler health, run a backup and restore drill, inspect error/query/queue metrics, and obtain an explicit approval through the protected production environment. A rollback decision must include database compatibility, queue draining, webhook replay/idempotency, and cache invalidation.

## Acceptance still required

Run the requested representative-scale datasets and concurrent workload matrix; profile both frontends with Lighthouse/browser traces; review every enumerated high-volume query family; complete security and payment concurrency/out-of-order/outage simulations; perform object-store and secret recovery drills; configure external monitoring/alerts; run PayMongo sandbox through merchant-supported events; and verify end-to-end application/browser behavior. Until these are complete and the Phase 07/09 commercial workflows are closed, the platform is not production-ready.

## Local verification snapshot

The Phase 10 local verification run passed 97 Laravel/PostgreSQL tests (1,147 assertions), Larastan level 6, Pint over 157 PHP files, `pnpm check` (including strict TypeScript, 14 frontend tests, and both Next.js production builds), pnpm audit, Composer audit, Nginx configuration validation, and HTTP smoke checks for readiness/security headers. A custom-format backup of the isolated `propertyradar_test` database passed checksum validation and restored successfully to a generated scratch database; the verifier removed the scratch database afterward. IPv4 and IPv6 loopback regression tests confirm ingestion sends no HTTP request to those targets. `git diff --check` passes. `uv` is unavailable on the Windows host; while CI is configured to run the worker audit, no hosted CI result was inspected in this phase. No requested-scale load run or production recovery test has been performed.
