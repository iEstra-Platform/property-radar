# ADR 0012: Separate local development from production operations

Status: accepted as the Phase 10 operating boundary; production deployment remains unimplemented.

## Context

The checked-in Compose stack is optimized for local development and integration testing. The repository has no selected production provider, TLS edge, monitoring account, backup destination, RPO/RTO approval, or deployment credentials. Treating the local Compose stack as a production deployment would expose development servers and unreviewed defaults.

## Decision

Keep local Compose loopback-bound and explicitly classify its Laravel/Next.js development servers as non-production. Add operational scripts for PostgreSQL dumps and isolated restore verification, a conservative public-feed load profile, and a documented production release gate. Require the eventual production environment to provide immutable production runtime images, TLS, private service networking and egress policy, secret-manager/workload identity, external metrics/alerts, independent encrypted backups, restore drills, and protected human approval.

Database backups use custom-format PostgreSQL archives and checksums. Restore verification may only create a randomly named database with the `propertyradar_restore_` prefix and drops that generated database on completion. It never overwrites a source database. Object storage and secret-manager recovery remain separately operated until a production storage provider is selected.

## Consequences

Local smoke tests and modest load profiles can catch regressions but cannot establish production capacity. DNS preflight checks in ingestion do not alone prevent DNS rebinding; production network egress controls are mandatory. RPO/RTO, retention, provider, OIDC trust, and production rollout configuration remain explicit owner decisions and release blockers.
