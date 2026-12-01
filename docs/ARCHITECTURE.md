# Architecture

> Owner correction: iestra is a single centrally managed platform with individual account ownership. Historical descriptions of organization workspaces below describe legacy implementation, not the target model. Migration and outstanding dependencies are recorded in ADR 0015; do not delete historical records.

Phase 12's initial Demo module tracks local identity fixture batches in the existing database. It is explicitly enabled and target-guarded; it does not introduce a new stack or a payment simulator. See `DEMO_SEEDERS.md` for scope and outstanding work.

See ADRs for decisions. One platform, two product domains and four application processes.

| Path | Responsibility |
| --- | --- |
| apps/api | Laravel modular monolith, Sanctum, Horizon, versioned API |
| apps/web | Public App Router, Tailwind, Atomic Design and domain features |
| apps/admin | Independent App Router, MUI and MUI X Community |
| apps/workers | Python automation, no source access in Phase 01 |
| packages/design-tokens | Colors, type, spacing, borders, focus and interaction |
| packages/api-client | Same-origin JSON transport, cancellation, safe errors |
| packages/shared-types | API envelopes and pagination contracts |
| packages/validation | Zod bounds for shared client inputs |
| infrastructure | Local Docker, gateway and monitoring documentation |

## Domain ownership

| Module | Owns |
| --- | --- |
| Identity | Users, credentials, sessions, roles, MFA, organizations and entitlement contract |
| Catalog | Canonical properties, listings, media, source references |
| PropertyRadar | Property discovery, foreclosure and price-history behavior |
| CondoRadar | Developments, buildings, units and turnover |
| Geography | Regions, provinces, cities, barangays, spatial boundaries |
| Intelligence | Derived asynchronous insights |
| DataIngestion | Authorized sources, ingestion runs, provenance |
| Billing | Plans, entitlements, subscriptions, payments, financial history |
| Notifications | Preferences, delivery and attempts |
| Marketplace | Offers and marketplace transactions |
| Reporting | Derived read models and reports |
| Administration | Operational audits and privileged orchestration |

Identity and Administration tables are implemented; Laravel infrastructure owns queue/cache support tables. Public property facts belong to Catalog, condominium lifecycle to CondoRadar. Both reference Geography IDs and Identity users. Billing subscriptions and entitlements reference Identity. Notifications reference recipient IDs. Cross-module writes use application actions or events. No circular module dependencies or direct writes to another module's tables.

Route pages compose templates/features. Atoms contain no API calls. Shared client data fetching belongs in services or domain hooks. Public discovery is a GET form with server validation; it needs no synchronous client fetch. Interactive admin grids use TanStack Query with cancellation, debounced filtering and bounded server pagination. React Hook Form and Zod validate interactive account forms; native GET search remains simpler.

No privileged operation is exposed. Authentication, administrator MFA, audit persistence, payments, ingestion and real search are later implementation work, not simulated features.

## Phase 02 identity implementation

Identity now contains Application services, Domain/FeatureEntitlements, Infrastructure persistence/queued encrypted mail, and Presentation controllers/middleware. Administration owns queries, permission-protected HTTP orchestration and Audit. Identity owns user/organization mutation actions; its SecurityAudit contract is bound to the Administration writer at the application composition root. Identity has no concrete dependency on Administration. No services or alternate authentication stores were introduced. See ADR 0004.

Public features/authentication and features/account compose existing atoms and forms. Shared api-client transport handles cookies/CSRF/cancellation, with React session/MFA hooks in a separate export. Admin AccessBoundary prevents child private queries until verified privileged MFA authentication; server middleware independently enforces each permission. All seven resource pages share ServerGrid and a domain resource/details component. Logout/login and MFA completion discard client memory through navigation. Mutations reload affected collections/details; organization screens refresh scoped data after changes.

Organizations and invitations use membership-scoped access, hashed expiring email-bound tokens, serialized capacity checks and explicit ownership transfer. Queued mail must run for verification, reset and invitation delivery. The optional browser-tests Compose profile uses a separate database, Redis prefix and cookie; its guarded fixture script never seeds development application data.

## Phase 03 PropertyRadar

Catalog owns canonical physical properties, property types/features, source authorizations, media and offer/listing history. A property can have several source-identified listings, while one-to-one location stays on the canonical property. PropertyRadar owns public discovery, comparisons, saved listings, reports, foreclosure views and map queries; it reads Catalog through bounded query services. Geography owns hierarchical PSGC places and a read-only `geographic_places` projection. PostGIS stores private geography points separately from public snapped geometry. CondoRadar references future development/building/unit-type IDs from `properties`; Catalog does not own condominium lifecycle.

Administration owns catalog queries and orchestration; Catalog and Geography application services authorize writes. Listing evidence stores the physical-property revision checked by the reviewer. Publication and physical edits acquire locks in property-then-listing order, so stale verification cannot race a change. Immutable database triggers protect price/status histories, and sensitive catalog mutations use the SecurityAudit contract. CondoRadar now references the shared Catalog listing/property for identified condominium resales rather than duplicating the physical unit.

The public Next module uses route templates for required category pages, shared discovery and details/compare/saved flows. List filters serialize to URL search state. The lazy Leaflet map requests server-clustered points for a debounced viewport and uses configured tiles/attribution. The MUI administration application adds shared catalog grids/editors and resource pages; every grid delegates search, sorting, filters and bounded pagination to the API. Image uploads remain private until a bounded queue job strips metadata and generates derivative thumbnails.

## Phase 04 CondoRadar

CondoRadar owns project lifecycle and developer marketing/regulatory source records. Geography and Catalog remain shared owners; condominium offers that advertise a separately identified unit can reference a Catalog listing and property, while development/tower/unit-type public IDs connect without cloning physical assets. Public discovery and each detail section have independent query methods so feeds do not hydrate towers, schedules or histories. An asynchronous summary refresh job maintains verified ranges and activity summaries. Administration uses `condo.read`, `condo.manage` and `condo.verify` capabilities seeded through Identity, with reasoned immutable audit events. The Next feature module remains separate from PropertyRadar, though both share site navigation, identity and account collections. ADR 0006 records the source and lifecycle boundaries.

## Phase 05 authorized ingestion

The Ingestion module owns source permission records, collection schedules/runs, immutable raw payload hashes, normalized candidates, field-level provenance, duplicate/conflict review and AI usage/budgets. It stages facts for Catalog/CondoRadar rather than writing those domains directly. Laravel Scheduler queues bounded source runs to Horizon; the collector uses source-level cache locks, request bounds, idempotent unique hashes, retry/circuit state and safe error messages. The Python worker contains deterministic bounded document/feed parsers behind an adapter registry, with a Redis extraction task/result channel. Laravel dispatch/result integration is still pending, so live collection remains REST/CSV only. Source registration, permission review, enable/pause, run/retry, candidate review, duplicate/conflict decisions and budgets are exposed through reasoned administration routes and MUI server grids. Sources remain disabled unless explicit commercial reuse evidence and scope are reviewed. ADR 0007 records this staged boundary and operational limits.

## Phase 06 intelligence

Intelligence owns derived metrics and analysis; Catalog/PropertyRadar and CondoRadar remain owners of source facts and mutation actions. Read APIs reuse published, source-authorized domain queries. Comparables are bounded and explicitly asking-price based; daily PropertyRadar aggregates are scheduled into a read model and cached. Calculators use integer minor-unit amounts and basis-point rates. Scoring weights and version are configuration, and unsupported components are disclosed as missing. Natural-language search currently parses into a bounded filter allowlist and cannot issue SQL. Saved searches are owned by the account and rate-limited alerts remain inactive until a notification matching/delivery worker is implemented. ADR 0008 records methodology and limitations.

## Billing module (Phase 07)

Billing is an additive domain module shared by PropertyRadar and CondoRadar. Identity continues to own user and organization authorization and the `FeatureEntitlements` contract; Billing resolves that contract from current paid subscriptions, temporary configurable free entitlements, and audited complimentary grants. `PaymentGateway` isolates PayMongo. Checkout writes internal invoice/attempt state before external checkout creation, and a signed asynchronous event confirms transactions and a balanced ledger posting. Financial history is not represented as editable generic CRUD.

The initial recurring billing scope is deliberately gated: the implemented checkout is manual one-time renewal. Merchant activation for recurring PayMongo subscriptions, automated renewal state, refunds, reconciliation, settlement import, and tax-document generation remain pending capabilities. See ADR 0009 and `docs/BILLING.md` for the boundary and prerequisites.

## Reporting module (Phase 08 foundation)

Reporting owns read-only cross-domain query services and future aggregate/export orchestration. It does not own billing, user, catalog, condo or ingestion records. Its first endpoints aggregate bounded metrics in PostgreSQL, paginate transaction records, and return bounded transaction detail; the Administration UI uses the shared MUI X server grid. Financial reports require `reporting.read`, and customer billing history also requires `billing.read`. Recurring metrics remain unavailable until the billing lifecycle can demonstrate recurring commitments. Daily aggregate tables, export jobs, approval workflows and the remaining report families have not been implemented.

## Public product and Marketplace (Phase 09 foundation)

Next.js renders the public homepage from bounded, cache-revalidated PropertyRadar and CondoRadar APIs; sections are omitted without current published/verified records. Public metadata, robots rules, canonicals, and a sitemap index are generated in the web application. Marketplace owns organization business profiles, consent records and property inquiries. It references Identity organization membership and Catalog listings; it does not create a second listing or allow partner writes into catalog facts. Inquiry reads and status updates are restricted to the exact recipient organization. Profile publication requires independent admin review and verified organization status. Advertising campaign delivery, developer inventory write/import workflows, and automated marketing delivery remain later implementation work.

## Production operations boundary (Phase 10)

The root Compose topology serves local development and integration tests. It is not the production runtime: Laravel and Next.js use development servers and the repository has no selected provider, production TLS edge, workload identity, external observability, or approved backup/recovery objectives. Production packaging and deployment must be added as an environment-specific architecture decision without exposing database, Redis, Horizon, or worker services. The current release gate and operator procedures are in `docs/PHASE_10_OPERATIONS.md`.

## Phase 11 frontend boundary

The public homepage search uses `/search` as a validated compatibility redirect into existing URL-backed property or condominium discovery. Homepage feed retrieval remains bounded and cached for five minutes; a failed feed now has an explicit unavailable state. The header reads the existing first-party session endpoint for account links. The Console derives visible grouped navigation from the same server-provided permission list as before; route/API authorization remains independent. The inquiry consent record stores updated iestra wording under a new version without rewriting historical records. No authentication or financial API contract changed.

## Phase 11B refinement

The homepage includes an original generated architectural hero illustration and four search modes. Name search and city selection use existing bounded endpoints; city selections are passed as public identifiers to the relevant property or condo filter. The Console derives commands and favorites from the same permission-filtered route registry used for navigation. Preferences are non-sensitive and scoped by authenticated user. The reporting overview is read only and requires existing `reporting.read`; privileged API enforcement remains unchanged.
