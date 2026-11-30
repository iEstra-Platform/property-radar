# Billing boundary

Billing owns plans, configurable prices, subscriptions, entitlements, immutable transactions and provider events. No payment or subscription UI/API is exposed in Phase 01. Do not hardcode plans, roles, pricing or entitlements.

The initial gateway will be PayMongo behind a provider-independent contract, designed alongside actual provider integration. Use hosted/tokenized flows, integer minor-unit amounts, currency PHP and authenticated server-side provider verification. Never trust redirect success pages. Never store card numbers, CVV, PIN or wallet credentials.

Before release implement webhook authentication, duplicate-event protection, idempotency, transaction integrity, reconciliation, refunds, supported retries, subscription state transitions, immutable history, audits and administrative reporting. Provider integration requires current official documentation and dedicated tests. These are not Phase 01 implementations.

## Phase 02 entitlement boundary

FeatureEntitlements supports boolean access, atomic usage limits, inventory/member limits and minimum alert intervals. config/identity.php defines a temporary free set persisted by migrations/identity:configure; there are no subscription plans or investor administrator roles. Organization APIs enforce daily API usage and member capacity. Saved search, AI and listing allowances are declared now for future owning modules to enforce when implemented. Account recovery remains available when commercial allowance is exhausted. Phase 07 will supply subscriptions/PayMongo behind this contract; no payment processing or fake subscription summaries exist yet.

Phase 03 uses this contract for PropertyRadar: saved listing access is a boolean entitlement; per-user saved searches have a configurable limit; alert delivery exposes a minimum interval; AI use is a configurable monthly allowance; organization membership has a capacity; property listings have a configurable capacity; and API requests have a configurable daily allowance. Identity persists these temporary free values from environment-backed configuration and enforces consumption where the owning workflow exists. Catalog discovery remains public and is not unlocked by hiding UI controls. Phase 07 may resolve entitlement values from subscriptions without changing the `FeatureEntitlements` authorization interface. No prices, plans, payment flows or investor admin roles are introduced here.
