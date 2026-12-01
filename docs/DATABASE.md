# Database conventions

Phase 12 adds `demo_seed_batches` and `demo_seed_records` to track fixture ownership and removal. Current generation and selective cleanup cover identities only; they do not disable append-only triggers. The guard refuses the test and browser databases for real demo operations. See `DEMO_SEEDERS.md` for limits and the safe preview process.

PostgreSQL/PostGIS is required, including in integration tests. All connection sessions use UTC. Tables use Laravel snake_case conventions. Internal keys are BIGINT; exposed resources use unique ULID public IDs where appropriate. Identity User resolves routes by public_id and hides internal ID, password and remember token. Do not serialize raw models for future public APIs; use selective API resources.

Current relationships: sessions.user_id is a nullable indexed foreign key to users.id with SET NULL on deletion. Users have unique email and public_id indexes. Sanctum token polymorphic ownership uses its indexed tokenable pair (polymorphic relations cannot have a conventional single-table foreign key); application deletion must revoke tokens. Password-reset email is a primary key. Queue jobs and failed jobs retain Laravel indexes. Redis handles live cache, sessions and queues.

Add migrations for changes, explicit FK constraints and indexes, and document new relationships. Use timestampTz for future domain events and store UTC. Existing framework timestamps are written/read as UTC. Future financial columns: BIGINT amount_minor, CHAR(3) currency with constraints; no float.

PostGIS is installed by migration. Production migration credentials need permission to enable it, or an operator must pre-provision the extension. Runtime roles must be least privilege. Test database is `propertyradar_test`, created only by local Postgres initialization; tests never target the development database.

No speculative Catalog/CondoRadar/property schema or fabricated records exists. Source licensing, query patterns and phase requirements must precede those migrations.

## Phase 06 intelligence

`intelligence_market_daily` stores daily PropertyRadar active listing counts and median asking prices by city, property type and transaction. It intentionally does not store completed transaction prices. `intelligence_saved_searches` stores account-scoped allowlisted filter JSON and entitled alert frequency. `intelligence_alert_deliveries` reserves unique per-search event keys and bounded delivery states for future asynchronous matching. New tables have lookup and queue indexes. Historical listing prices and condo offer/status/payment histories remain in their owning modules and are not copied into a mutable intelligence table.

## Phase 02 tables and invariants

Users gain status, authentication version, encrypted MFA material and last accepted TOTP step. Relational roles/permissions/user_roles/role_permissions support configurable authorization. identity_locks serializes owner invariants. account_sessions keeps hashed session references, bounded device descriptions and revocation metadata; Redis remains the encrypted session store.

organizations, organization_members and organization_invitations represent ownership, per-organization roles, status/verification and hashed single-use invitation tokens. Both membership directions are indexed. notification_preferences, account_deletion_requests, verification_requests, feature_entitlements, feature_usage and saved_property_references provide account foundations. Partial unique indexes allow only one pending deletion or organization verification request. Usage has a unique user/feature/period key and row-locked increments.

audit_events stores actor, action, public target, request UUID, timestamp, allowlisted before/after JSON, administrative reason and safe context. Immutable triggers block ordinary UPDATE/DELETE. Chronological, actor, action and resource indexes support bounded date/cursor queries. No audit CRUD writes are exposed. Retention/export must use a separately reviewed operational policy.

Search uses pg_trgm GIN indexes for user name/email, organization name and audit action; lowercase email has a unique index. Existing deployments with case-insensitive duplicate emails must reconcile them before migration rather than deleting records automatically. Migrations add schema without dropping Phase 01 data. Tests require propertyradar_test; browser fixtures require propertyradar_browser_test and APP_ENV=local. Never redirect either test runner to normal application databases.

## Phase 03 catalog and Geography

The additive catalog migration defines `geography_regions`, `geography_provinces`, `geography_cities`, `geography_barangays`, `property_types`, `property_features`, `property_sources`, `properties`, `property_locations`, `property_feature_values`, `property_media`, `property_listings`, `listing_contacts`, `listing_verifications`, append-only `listing_price_history` and `listing_status_history`, `auctions`, `auction_schedules`, `acquired_asset_inventory`, `listing_reports`, and `catalog_bulk_batches`. Internal foreign keys are BIGINTs; public identifiers are unique ULIDs. Identity owns users and organizations. No demonstration geography or property records are seeded.

`properties` is the canonical physical asset; `property_listings` represents source-specific advertisements and offers with unique `(source_id, external_reference)`. Sale/rent/auction, status, PHP minor-unit price, foreclosure/acquisition flags, source/license data, dates and provenance live on the offer. CondoRadar references remain nullable until that module exists. Official PSA geographic codes require ten digits, a source URL and revision date when supplied; local non-official places may omit them. The geographic view exposes a bounded hierarchy lookup.

`property_locations` stores encrypted private address, PostGIS `geography(Point,4326)` private coordinates and separately generated public `geometry(Point,4326)`. Exact public publication requires authorization. GIST indexes cover both geometries; public results use snapped points only. Catalog feed composite/partial indexes follow published/status, transaction, price, foreclosure and chronological filters; listing title and place names use trigram indexes. Histories are immutable at the database layer. Appraised amounts require a supplied source URL; no valuation or occupancy default implies a known fact.

## Phase 04 CondoRadar

The additive CondoRadar migration creates developers, developments, towers, phases, unit types, identified units, amenities, project sources/references/media/documents, license-to-sell records, construction updates, turnover schedules, offers, property payment schedules, promotions, inventory snapshots, offer-price history, development-status history, precomputed summaries and account-scoped saved development references. Public identifiers are ULIDs; all internal relations are BIGINT foreign keys. Developments reference the existing `geography_cities` table. Offers may reference `property_listings.id` for the same marketed physical unit, while shared Catalog `properties.development_public_id`, `building_public_id` and `unit_type_public_id` remain references rather than duplicating the asset.

PHP values are integer minor units. Offer price history and status history reject UPDATE/DELETE. Payment schedule versions retain their values and reject rewrite/deletion; only a one-time `superseded_at` transition is allowed. Per-development summaries hold verified offer price bounds, minimum verified monthly equity, available unit type count, latest verified construction update and turnover summary; bounded queue jobs refresh them. Indexes align with status/city/keyset feed, source/name lookups, offers/payment history and bounded development timeline reads. No project fixtures are seeded.

## Phase 05 ingestion schema

`ingestion_sources` holds explicit permission status/evidence/scope, adapter/access configuration, rates, schedule, conditional-request tokens and health/circuit state. `ingestion_runs` records safe status, trigger/request identifiers, bounded counters, checkpoints and retry links. `ingestion_raw_records` is uniquely keyed by source plus SHA-256 content hash and is database-protected against edits/deletion. `ingestion_candidates` stores staged, domain-tagged normalized payloads and confidence; `ingestion_field_provenance` links each proposed field to exact evidence text/URL/date and is append-only. Duplicate candidates and field conflicts are separate reasoned review queues. AI budgets are unique by period/provider/model; AI usage records are append-only. Review/schedule/source indexes align to status and timestamp filters. Retention/expiry is not yet implemented; raw evidence volume therefore needs an operator policy before production use.

## Phase 07 billing schema

Billing's additive migration creates accounts, plan definitions/immutable versions, feature catalog, subscriptions/history, usage counters, invoices/line snapshots, payment attempts, provider transactions, refunds, grants, webhook events, reconciliation runs/exceptions, payment method metadata, settlements, disputes, credit notes, adjustments, ledger entries and promo codes. Monetary values use BIGINT minor units and currency codes. Unique constraints protect plan version publication, active subscription per account, payment attempts, provider transaction references and provider event IDs. Account/date, status, provider reference and queue indexes bound financial history and background work. The initial transaction ledger rule posts equal clearing debit/revenue credit for a confirmed subscription charge. Refunds/chargebacks require new reversal postings; they must never rewrite a confirmed transaction.
