# 0004 — Shared identity, cookie sessions and scoped authorization

Status: accepted. Phase 02.

Identity owns users, organizations, membership, MFA and the entitlement contract. Administration owns cross-platform administrative orchestration and append-only audit events. Mutation actions stay in Identity. A SecurityAudit contract allows Identity to request immutable events without depending on the Administration implementation; the root application provider binds the writer. Both products share these modules; investor capabilities are commercial entitlements, never administrative roles.

First-party clients use Sanctum stateful cookies, CSRF bootstrap and same-origin gateways. No browser bearer-token issuance or localStorage credentials exist. Authentication, logout and MFA completion use full navigation to discard in-memory identity/query state. Password reset/change, suspension and security-sensitive role changes revoke sessions using an authentication version plus session records. Session identifiers are stored only as hashes in user-visible session metadata.

Fortify supplies maintained TOTP enrollment and Google2FA supplies verification. Database row locks enforce one-time TOTP steps and recovery-code consumption across nodes. MFA secrets are encrypted; recovery codes are hashed and encrypted. Privileged roles require verified email and confirmed MFA. Sensitive administrator mutations additionally require recent password and MFA confirmation.

Roles, permissions, organization member roles and free entitlements originate in reviewed configuration. Roles and permission grants persist in relational tables; configuration synchronization preserves administrator-edited grants. Granting permissions cannot exceed the actor's authority. A singleton lock serializes owner changes so the last active platform owner cannot disappear. Organization resources always scope through active membership; switching organization never substitutes for authorization.

Administrative grids use bounded server pagination and whitelist filters/sorts. Chronological audits use date-bounded cursors; offset grids return has_more without a full COUNT. Audit writes accompany sensitive mutations in transactions. PostgreSQL rejects audit UPDATE/DELETE; the API offers read operations only. Database superusers and migrations remain an operational trust boundary.

Billing replaces FreeEntitlements through its contract in Phase 07. Limits and boolean access are checked on the server. Saved properties are a read-only foundation until Catalog owns real property references; no fabricated listings are inserted. Account deletion requests are persisted for privacy review; destructive fulfillment and statutory retention require a later reviewed workflow.
