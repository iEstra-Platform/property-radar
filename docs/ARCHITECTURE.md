# Architecture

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
