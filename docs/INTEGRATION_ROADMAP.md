# iestra integration and refinement roadmap

Owner correction: this is a centrally managed platform of individual accounts. Organization workspaces, membership, invitations, switching and organization billing are superseded; business profiles are not tenants. Complete the migration and account-isolation review in ADR 0015 within the current work before advancing beyond Phase 12/12A. Historical data and immutable finance and audit records must be preserved.

This roadmap records the product owner's post-development milestone. Each phase requires its own implementation instructions and acceptance review. It does not establish that any future phase is implemented or that the platform is ready for production. Preserve the Laravel modular monolith, Next.js applications, PostgreSQL/PostGIS, Redis, Horizon, Python workers, shared design tokens and existing domain boundaries.

| Phase | Scope and acceptance direction |
| --- | --- |
| 11 | Apply the iestra name, “Real estate, in perspective.” tagline and approved owner-supplied logo across customer-facing surfaces; refine public and administration UX, accessibility, mobile layouts, search, maps and comparisons. Use authorized imagery. Internal names may remain. The owner confirmed the horizontal logo at `packages/design-tokens/assets/brand/iestra-logo.png`; additional approved variants remain outstanding. |
| 12 | Create explicitly fictional development-only demo profiles in the existing local development stack, with tracked batches and selective seed/status/purge/reset guards protecting unrelated data and production. Reuse local Redis and storage with selective ownership; provide a disabled-by-default offline payment simulator. |
| 13 | Integrate OpenAI through the existing provider abstraction for structured extraction, search, assistance and source-grounded summaries. Keep secrets server-side; use deterministic parsing first, enforce application budgets, track usage and validate facts against evidence. |
| 14 | Implement controlled Cebu acquisition and source-specific adapters, starting from the candidate institutions and official sources identified by the owner. Review terms, robots rules, permission and reuse rights; keep every new source disabled until approved. Preserve evidence, verification, deduplication, reversible merges and controlled publication; do not bypass access controls. |
| 15 | Retain PayMongo and implement Xendit as the preferred alternative through the payment contract, with Maya optional if onboarding fails. Test hosted checkout and complete authenticated webhook, idempotency, verification, retries, refunds and reconciliation in sandbox. Live payments require explicit approval; automatic recurring billing remains disabled until its entire supported lifecycle is tested. |
| 16 | Prepare AWS EC2, Docker Compose and ECR templates and GitHub Actions OIDC with short-lived credentials, restricted IAM, scanning, Systems Manager, protected environments, secrets, health checks, compatible migrations, rollback and backups. Build immutable API, web, admin, worker and gateway images; reuse API for Horizon and Scheduler. Do not provision or deploy. |
| 17 | Complete cross-phase functional, security, performance and recovery acceptance with measured evidence, including unresolved prior-phase requirements. |
| 18 | Complete commercial launch preparation only after the relevant implementation, provider, operational, security and approval gates have been satisfied. |

Public product names: iestra Properties, iestra Condos, iestra Deals, iestra Insights, iestra Tools, iestra Partners, iestra Console and iestra Pro. Do not generate a substitute logo or alter the owner's approved identity.

Phase 14 candidates are BPI Buena Mano, Security Bank, Metrobank, Cebu Landmasters, PrimaryHomes and Priland Development Corporation, plus PSA PSGC, Pag-IBIG acquired assets, DHSUD regulatory records, BSP property price indices and BIR zonal values. Candidate status grants no permission to collect or republish data.

## Existing gaps and dependencies

- Phase 04 still needs condo document/source mutations, phase management, media processing, browser verification, representative query plans and route authorization review.
- Phase 05 has disabled, permission-reviewed REST/CSV collection foundations. Python extraction is not integrated end-to-end; source-specific adapters, retained-evidence lifecycle, reversible merges, publication, recovery and operational acceptance remain unfinished.
- Phase 06 has a deterministic assistant and limited market summaries, not an AI provider or complete intelligence and alert delivery. Condo rollups, alerts, administration, comparables and representative performance verification remain open.
- Phase 07 remains a manual-renewal PayMongo foundation. Provider confirmation, full payment lifecycle, refunds, reconciliation, tax-reviewed documents and sandbox acceptance remain incomplete. No Xendit or Maya implementation is claimed.
- Phase 08 reporting and Phase 09 marketplace and public launch contain substantial unfinished workflows, listed in `IMPLEMENTATION_PROGRESS.md`.
- Phase 10 has local hardening and a database restore drill, but representative load, browser profiling, security and payment reviews, production images and infrastructure, external monitoring, object recovery and release acceptance remain open. The root Compose stack is development-only; see `PHASE_10_OPERATIONS.md`.

The historical phase records contain time-specific observations. Recheck current code and configuration before implementation, and report fresh test results and remaining blockers after each phase. No provider credentials, logo rights, source permissions, AWS account configuration, production deployment or commercial launch are implied by this roadmap.
