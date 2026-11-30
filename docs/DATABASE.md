# Database conventions

PostgreSQL/PostGIS is required, including in integration tests. All connection sessions use UTC. Tables use Laravel snake_case conventions. Internal keys are BIGINT; exposed resources use unique ULID public IDs where appropriate. Identity User resolves routes by public_id and hides internal ID, password and remember token. Do not serialize raw models for future public APIs; use selective API resources.

Current relationships: sessions.user_id is a nullable indexed foreign key to users.id with SET NULL on deletion. Users have unique email and public_id indexes. Sanctum token polymorphic ownership uses its indexed tokenable pair (polymorphic relations cannot have a conventional single-table foreign key); application deletion must revoke tokens. Password-reset email is a primary key. Queue jobs and failed jobs retain Laravel indexes. Redis handles live cache, sessions and queues.

Add migrations for changes, explicit FK constraints and indexes, and document new relationships. Use timestampTz for future domain events and store UTC. Existing framework timestamps are written/read as UTC. Future financial columns: BIGINT amount_minor, CHAR(3) currency with constraints; no float.

PostGIS is installed by migration. Production migration credentials need permission to enable it, or an operator must pre-provision the extension. Runtime roles must be least privilege. Test database is `propertyradar_test`, created only by local Postgres initialization; tests never target the development database.

No speculative Catalog/CondoRadar/property schema or fabricated records exists. Source licensing, query patterns and phase requirements must precede those migrations.

## Phase 02 tables and invariants

Users gain status, authentication version, encrypted MFA material and last accepted TOTP step. Relational roles/permissions/user_roles/role_permissions support configurable authorization. identity_locks serializes owner invariants. account_sessions keeps hashed session references, bounded device descriptions and revocation metadata; Redis remains the encrypted session store.

organizations, organization_members and organization_invitations represent ownership, per-organization roles, status/verification and hashed single-use invitation tokens. Both membership directions are indexed. notification_preferences, account_deletion_requests, verification_requests, feature_entitlements, feature_usage and saved_property_references provide account foundations. Partial unique indexes allow only one pending deletion or organization verification request. Usage has a unique user/feature/period key and row-locked increments.

audit_events stores actor, action, public target, request UUID, timestamp, allowlisted before/after JSON, administrative reason and safe context. Immutable triggers block ordinary UPDATE/DELETE. Chronological, actor, action and resource indexes support bounded date/cursor queries. No audit CRUD writes are exposed. Retention/export must use a separately reviewed operational policy.

Search uses pg_trgm GIN indexes for user name/email, organization name and audit action; lowercase email has a unique index. Existing deployments with case-insensitive duplicate emails must reconcile them before migration rather than deleting records automatically. Migrations add schema without dropping Phase 01 data. Tests require propertyradar_test; browser fixtures require propertyradar_browser_test and APP_ENV=local. Never redirect either test runner to normal application databases.
