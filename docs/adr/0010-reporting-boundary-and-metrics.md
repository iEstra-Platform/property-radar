# ADR 0010: Reporting boundary and metric definitions

Status: Accepted for Phase 08 reporting foundation

## Context

Administration needs a combined overview while identity, catalog, ingestion and billing retain ownership of source facts. Billing currently supports manual one-time renewal; the plan interval and a consent timestamp do not prove an automatic recurring charge exists.

## Decision

Reporting is a read-only modular-monolith module. It uses bounded PostgreSQL aggregate queries and selective joins, without copying or mutating source records. Collections include confirmed charge transactions by `paid_at`; successful refunds and confirmed chargebacks are separate deductions; fee and settlement figures include only known source values. Open invoice face values are labeled outstanding. User activity means an active account with any recorded session activity in the last 30 days; a subsequent logout/revocation does not erase historical period activity. Current subscription count includes active, scheduled-cancellation and past-due states; trialing is reported separately. Report ranges use Manila calendar dates and a 366-day maximum. Administrative transaction pages use simple offset pagination with unique ID tie-breaking and no total count. Reasoned CSV exports run as queued jobs with bounded chunk processing, private storage, formula-injection mitigation, requester-scoped download and 24-hour expiry.

Paid MRR and ARR are unavailable until an implemented recurring payment lifecycle records enforceable commitments. Manual one-time prices are excluded rather than presented as recurring revenue. A later implementation may add daily read models and asynchronous private exports when measured source volume requires them.

## Consequences

The API remains traceable to source tables and avoids estimate-based financial values. Report refresh still reads source tables and therefore needs representative query-plan review and precomputed aggregates before high-volume deployment. XLSX/PDF formats, report families and financial approval flows remain future work.
