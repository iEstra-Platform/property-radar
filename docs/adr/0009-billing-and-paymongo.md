# ADR 0009: Billing and manual PayMongo renewal foundation

Status: accepted for Phase 07 foundation; complete financial lifecycle remains pending.

## Context

PropertyRadar and CondoRadar need shared subscription entitlements and financial history. PayMongo hosted checkout is available, while merchant recurring capability depends on account activation and approved recurring methods. Financial records must remain immutable and a redirect cannot confirm payment.

## Decision

Keep billing in the Laravel modular monolith and define a provider-independent payment contract. Store PHP minor units, immutable plan versions, invoice snapshots, idempotent attempts, signed environment-specific events and balanced ledger postings. Resolve entitlements through the existing Identity interface; organization billing accounts are separate from users. The first supported checkout is a one-time hosted payment with manual renewal. Automatic charges remain disabled until recurring merchant capabilities and all required lifecycle events are verified. No BIR-compliant invoice claim is made without legal/accounting verification.

## Consequences

Manual checkout and webhook-confirmed activation can be tested without persisting credentials. Existing invoice/price snapshots remain stable after plan changes. Refunds, reconciliation, settlement import, recurring lifecycle, tax documents, and account-specific entitlement switching are explicit remaining work. Phase 07 must not be marked accepted until those workflows and acceptance tests are completed or their scope is explicitly revised.
