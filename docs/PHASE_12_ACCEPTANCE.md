# Phase 12 implementation checklist

## Current checklist (1 December 2026)

This is the current status; dated observations below are historical evidence, not additional current checklists. Phase 12 and 12A remain incomplete.

| Area | Implementation | Verification / remaining work |
| --- | --- | --- |
| Individual identities and geography | Guarded batches, personal personas and shared Cebu geography exist. | Identity repeat and conservative cleanup have isolated tests; full role and MFA browser review remains open. |
| Catalog and condo summaries | The local Standard batch has 24 properties and 16 developments; new catalog generation uses rental periods, applicable room facts and the existing summary job. A guarded catalog action corrected 17 original batch-owned fixtures, appending synthetic verification, status and price histories and audit events. | A subsequent local read found zero missing rental periods, nonresidential room counts or land floor areas; all 24 listings have current verification. The isolated test covers a manually edited fixture and repeat execution; fuller correction edge-case coverage, full profile targets and scenarios remain open. |
| Subscriptions | The local batch has 60 individual free subscriptions. | Paid scenarios and billing lifecycle verification remain open. |
| Selective cleanup and reset | Identity cleanup checks references and retains immutable records. A separate guarded listing-retirement action archives eligible registered listings through the catalog lifecycle, checks inbound foreign-key references and preserves immutable history. | Isolated mixed-data and repeat tests pass; a normal-stack preview identified 24 eligible listings. Condo and billing retirement, retained-identity regeneration, complete mixed-data recovery and populated reset remain open. Do not bypass history protections or reset the database. |
| Free subscription retirement and regeneration | Guarded billing actions cancel and recreate eligible free fixtures on retained individual accounts, preserving previous subscriptions and history. | Isolated mixed-data and repeated retire/regenerate tests pass. Normal-stack verification needs an MFA-enrolled finance administrator or platform owner. Paid billing and integrated populated reset remain open. |
| Demo payments | Configuration flag exists. | Simulator, authenticated events, outcomes, accounting, isolation and tests are not implemented. |
| Demo media | Neutral fallback is supported. | Owner-authorized, licensed and clearly identified local fixture photographs and their asset lifecycle remain open. |
| UI and performance | Earlier populated desktop/mobile captures and limited isolated tests exist. | Full normal-stack workflow, source visibility, role isolation, accessibility, responsive states and representative performance evidence remain open. |
| Location-aware homepage | Manual city selection and city-scoped feeds use existing public identifiers; a device preference contains only the city ID. | Automatic location resolution, permission and ambiguity handling remain unimplemented: city boundaries or an approved reverse-geocoder are required. Complete the location-specific browser and accessibility matrix before acceptance. |
| Account transition and contracts | Individual-account transition is partially implemented. | Complete legacy mapping review and reconcile every relevant route, field and sort option. |

Fresh checks on 1 December: before correction, the guarded normal-stack cleanup preview reported 39 eligible users and 408 blocked registered records or users; no cleanup was executed. The public Cebu property and development endpoints each returned six records. After correction the isolated `DemoSeederTest` suite passed 15 tests with 120 assertions. Pint and Larastan (512 MB) passed. These checks do not establish populated reset, simulator, image or UI acceptance.

## Historical evidence

Latest refinement is incomplete: new fixtures now model rental periods and type-dependent room counts, and condominium summaries use the application refresh job. Existing local fixtures have not yet been corrected; populated cleanup/reset, simulator, media and full acceptance still require implementation and verification.

Latest local continuation: the existing Standard identity batch was extended with 24 fictional properties, 16 fictional developments and 60 individual free subscriptions. Repeat commands did not duplicate registered records. Both public Cebu feeds returned six results. This is partial domain coverage: there is no authorized fixture photography, paid simulator, financial transactions, full domain generator, or complete selective cleanup/reset. Normal-stack acceptance remains open.

Owner correction: demo personas, subscriptions and private data belong to individual accounts. Organization fixtures, membership, invitations, switching, isolation between organizations and organization billing are no longer acceptance requirements. Account-to-account isolation, server-managed roles and administrator MFA remain required. Existing incomplete items remain open; see ADR 0015.

- [ ] Generate and selectively manage individual subscription fixtures without mutating genuine financial or audit history.
- [ ] Review existing legacy profiles, listing contacts, inquiry consent and financial records; establish a safe, auditable account-mapping procedure without automatic reassignment.
- [ ] Complete account-owned business and billing interface, API contract, browser and role-isolation review.

- [x] Inspect the permanent instructions, roadmap, identity fixtures and selected schema and billing boundaries.
- [ ] Reuse the existing local stack and guard all demo operations against unsafe targets.
- [ ] Implement target verification and negative tests before any seed or destructive command.
- [ ] Implement deterministic, idempotent small and standard datasets, manifests and recovery.
- [ ] Exercise role-appropriate demo accounts and mandatory administrator MFA.
- [ ] Implement and verify a demo-only payment simulator through the existing billing lifecycle.
- [ ] Implement selective dry-run, purge and reset while preserving unrelated records and immutable history.
- [ ] Complete the QA scenario matrix and populated visual, accessibility and performance review.
- [ ] Run applicable automated tests, security checks and the full demo lifecycle.
- [ ] Update architecture, security, billing, performance and operator documentation.

Initial implementation only: local target guard, tracked identity batches, shared Cebu geography and conservative identity-only cleanup are present. Other domain fixtures, image workflows, simulator, complete QA and standard-profile acceptance are not implemented. Positive automated tests use the isolated integration-test database and a test-only guard; the real guard refuses that database. On the explicitly authorized local database, a small batch of 15 users was previewed and removed, preserving the prior user and the prior zero property, listing and transaction counts. A standard identity-only batch of 100 users was then generated; repeating the seed returned the existing batch. Database timestamps indicate 2 seconds for small and 19 seconds for standard; these local figures are not capacity benchmarks. The local administrator's password hash, privileged role and pending MFA enrollment were verified without exposing credentials.

Verification so far: 105 Laravel tests and 1,194 assertions passed; 14 isolated browser tests, Pint, Larastan, Composer and pnpm dependency audits, `pnpm check`, and Docker Compose configuration validation passed. A scoped containerized Gitleaks scan of the tracked diff and new Demo module found no leaks; it did not scan every ignored file or the entire working tree. The Phase 12 test cases cover real-guard refusals, identity batch idempotence, conflicts, concurrent operation rejection, and conservative cleanup. The full requested simulator, domain, cleanup, visual and performance test matrix remains incomplete.

Phase 12 is in progress. The incomplete Phase 11 and earlier acceptance criteria remain open. Do not proceed to Phase 13 on the basis of this checklist.

Phase 12A UI review is in progress; its corrections and blocked populated-state acceptance are tracked in `PHASE_12A_UI_REVIEW.md`. Phase 12 remains incomplete.

A guarded, identity-only reset is implemented and tested against the isolated integration database. It refuses unsupported or protected references and never resets the database. It does not complete the required multi-domain reset, fixture generation, or payment simulator.

The local existing Standard batch now tracks 100 users and 12 shared geography records (one region, one province and ten cities/municipalities). Repeating the seed reused the batch. A dry-run reported 100 eligible users and no blocked users; no cleanup was executed. Shared geography is retained. The database archive created before this change was checked with `pg_restore -l`, not restored. Other domain fixtures, assets, payment simulator and populated normal-stack acceptance remain open.

Latest continuation verification: 115 Laravel tests passed with 1,278 assertions; 18 isolated browser tests passed; `pnpm check`, full Pint, and Larastan passed. This includes the geography and source visibility changes but does not establish full normal-stack demo acceptance. A 15-second sample after the local seed showed one document navigation and one same-document history event per app, with no 429 responses; the original sustained Fast Refresh loop was not reproduced.
