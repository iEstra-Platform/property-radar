# ADR 0007: Permission-gated staged ingestion

## Status

Accepted for Phase 05 implementation; autonomous extraction and publication workflows remain incomplete.

## Context

PropertyRadar and CondoRadar need durable provenance-backed source intake, while source access and commercial reuse rights vary. Raw content can be untrusted, large, duplicated or conflicting, and publishing uncertain facts would harm users. The existing platform is a Laravel modular monolith with Horizon/Scheduler and a bounded Python worker.

## Decision

Keep source permissions, collection runs, immutable evidence, staged candidate review and AI budgets in an Ingestion module. Do not let ingestion write Catalog or CondoRadar records directly. Sources default disabled and require an explicit permission decision, evidence URL and allowed scope. Initial unattended collection is limited to bounded HTTPS REST/CSV; adapters that need credentials, uploads, browser interaction or external callback signatures stay disabled until purpose-built security integration exists. Hash raw content for idempotent capture, record field-level evidence, and queue possible duplicates/conflicts for an explicit administrator decision. No candidate is merged or published automatically. AI providers are behind a contract and must pass budgets before use; provider output cannot publish data without validation and review. Never bypass authentication, access controls, CAPTCHA or paywalls.

## Consequences

The design supports traceability, retry and source health without coupling Catalog to adapters. It requires an operator to validate licenses and scope before enabling a source. Phase 05 does not yet provide Python-to-Laravel task/result integration, secure document upload, a signed partner-webhook flow, reversible domain merges, publication, raw-data retention, dead-letter review or a configured AI provider. No commercial collection should start until these controls and realistic query/volume checks are finished.
