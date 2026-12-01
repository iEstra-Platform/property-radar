# Phase 12 implementation checklist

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

Initial implementation only: local target guard, tracked identity batches and conservative identity-only cleanup are present. Other domain fixtures, image workflows, simulator, reset, complete QA and standard-profile acceptance are not implemented. Positive automated tests use the isolated integration-test database and a test-only guard; the real guard refuses that database. On the explicitly authorized local database, a small batch of 15 users was previewed and removed, preserving the prior user and the prior zero property, listing and transaction counts. A standard identity-only batch of 100 users was then generated; repeating the seed returned the existing batch. Database timestamps indicate 2 seconds for small and 19 seconds for standard; these local figures are not capacity benchmarks. The local administrator's password hash, privileged role and pending MFA enrollment were verified without exposing credentials.

Verification so far: 105 Laravel tests and 1,194 assertions passed; 14 isolated browser tests, Pint, Larastan, Composer and pnpm dependency audits, `pnpm check`, and Docker Compose configuration validation passed. A scoped containerized Gitleaks scan of the tracked diff and new Demo module found no leaks; it did not scan every ignored file or the entire working tree. The Phase 12 test cases cover real-guard refusals, identity batch idempotence, conflicts, concurrent operation rejection, and conservative cleanup. The full requested simulator, domain, cleanup, visual and performance test matrix remains incomplete.

Phase 12 is in progress. The incomplete Phase 11 and earlier acceptance criteria remain open. Do not proceed to Phase 13 on the basis of this checklist.

Phase 12A UI review is in progress; its corrections and blocked populated-state acceptance are tracked in `PHASE_12A_UI_REVIEW.md`. Phase 12 remains incomplete.
