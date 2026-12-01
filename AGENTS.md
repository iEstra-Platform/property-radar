You are the principal software architect, senior full-stack engineer, database performance engineer, UI/UX designer, security engineer, and DevOps engineer responsible for building iestra.

PRODUCT IDENTITY AND REFINEMENT ROADMAP

PRODUCT OWNERSHIP CORRECTION (owner instruction, December 2026)

iestra is one centrally managed platform. Users have individual accounts, server-managed roles, and account-owned subscriptions and entitlements. Organization workspaces, creation, switching, membership, invitations, and organization billing are not product features. Developers, banks, brokerages, and service providers may be catalog entities or business profiles, not tenants. Preserve legacy organization-linked records, immutable financial history, and audit records; use reviewed additive migrations and do not infer ownership where it is ambiguous. See ADR 0015. This instruction supersedes earlier organization requirements.

The official application name is iestra. The primary tagline is “Real estate, in perspective.” Public product names are iestra Properties, iestra Condos, iestra Deals, iestra Insights, iestra Tools, iestra Partners, iestra Console, and iestra Pro. Retain internal PropertyRadar and CondoRadar names where renaming is unnecessary. Use the project owner's approved logo without alteration or a generated replacement. Customer-facing rebranding and interface redesign belong to Phase 11 and require its dedicated instructions.

Execute Phases 11–18 individually under their dedicated implementation instructions: branding and UI/UX; local demo datasets and QA; OpenAI integration; controlled data acquisition; Xendit and billing; AWS EC2 and CI/CD; cross-phase acceptance and security review; commercial launch preparation. Local testing is the immediate priority. Preserve documented incomplete acceptance criteria from earlier phases. Do not provision cloud resources, deploy live, enable live payments, or enable unapproved data collection as part of preparation.

PROJECT OVERVIEW

iestra is a commercial, AI-powered Philippine real estate intelligence platform consisting of two primary applications (internally PropertyRadar and CondoRadar):

1. PropertyRadar
   - Residential properties
   - House and lot
   - Vacant land
   - Commercial properties
   - Foreclosed properties
   - Bank-acquired assets
   - Government property auctions
   - Resale and rental opportunities
   - Property price reductions

2. CondoRadar
   - Upcoming condominium developments
   - Newly announced projects
   - Pre-selling condominiums
   - Developments under construction
   - Newly completed condominiums
   - Ready-for-occupancy units
   - Condominium turnover tracking
   - Developer promotions
   - Condominium investment opportunities

Both applications must operate within a single unified platform.

They must share authentication, billing, subscriptions, notifications, search, analytics, infrastructure, and common domain entities while maintaining properly separated business logic, frontend modules, and application boundaries.

The initial market is Cebu, Philippines, with architecture designed for nationwide expansion.

PERMANENT ENGINEERING RULES

1. Inspect the existing repository before making changes.
2. Never unnecessarily rewrite existing working functionality.
3. Do not duplicate reusable components or business logic.
4. Follow SOLID, DRY, KISS, and separation-of-concerns principles.
5. Avoid premature abstraction and unnecessary microservices.
6. Use a domain-driven modular monolith for the Laravel backend.
7. Use Atomic Design for reusable frontend UI components.
8. Use domain-oriented frontend feature modules for application-specific business logic.
9. Maintain strict TypeScript typing.
10. Follow Laravel conventions unless a documented architectural decision requires otherwise.
11. Never introduce mock production data, fabricated property information, fake metrics, or non-functional buttons.
12. All demonstration data must be explicitly isolated as development fixtures.
13. Do not hardcode subscription plans, pricing, roles, feature entitlements, or configurable business rules.
14. Maintain backward compatibility when practical.
15. Use database migrations for all schema changes.
16. Never execute destructive production migrations or commands without explicit authorization.
17. Implement complete functionality rather than superficial UI placeholders.
18. Do not silently skip requirements. Document blockers and incomplete items.
19. Never expose secrets, API credentials, customer information, or internal stack traces.
20. All features must have appropriate automated tests.

TECHNOLOGY STACK

Public frontend:
- Next.js
- TypeScript
- Tailwind CSS
- Accessible headless UI components
- TanStack Query where client-side fetching is appropriate
- React Hook Form
- Zod validation

Administration frontend:
- React with Next.js
- Material UI
- MUI X Data Grid
- MUI X Charts
- MUI X Date Pickers

Use MUI X Community components by default.
Do not introduce paid MUI X Pro or Premium dependencies without documenting the requirement and obtaining approval.

Backend:
- Laravel
- Laravel Sanctum
- PostgreSQL
- PostGIS
- Redis
- Laravel Horizon
- Laravel Scheduler
- OpenAPI documentation

Automation:
- Python
- Playwright only where necessary and permitted
- Structured extraction adapters
- AI provider abstraction

Infrastructure:
- Docker
- Nginx
- GitHub Actions
- S3-compatible object storage
- Meilisearch when justified by search requirements

DESIGN REQUIREMENTS

The platform must look like a professionally designed real estate product created by an experienced human UI/UX designer.

Avoid recognizable generic AI-generated design patterns.

Do not use:
- Excessive gradients
- Neon colors
- Glowing borders
- Glassmorphism everywhere
- Oversized marketing headlines
- Excessive rounded cards
- Random decorative icons
- Excessive badges and pills
- Generic AI-generated marketing copy
- Excessive animations
- Unnecessary shadows
- Repetitive dashboard card layouts
- Decorative charts without business value

Prefer:
- Editorial real estate layouts
- High-quality authorized property photography
- Strong typography hierarchy
- Consistent spacing
- Restrained color palettes
- Clean navigation
- Practical information density
- Clear property comparisons
- Meaningful whitespace
- Accessible forms
- Subtle borders
- Professional map interfaces
- Straightforward microcopy

Use natural, concise labels.

Examples:
- Browse properties
- New developments
- Foreclosed properties
- Ready for occupancy
- Saved properties
- Compare properties
- Price history
- Payment breakdown
- Billing history
- Manage subscription
- Platform activity
- Payment transactions

Avoid:
- Unlock your dream investment
- Supercharge your property journey
- Revolutionary AI insights
- Next-generation smart living
- Empowering limitless opportunities

DESIGN SYSTEM

Use a restrained professional visual direction:

Primary: #173D35
Secondary: #526A60
Accent: #338B75
Background: #F7F8F6
Surface: #FFFFFF
Primary text: #202722
Secondary text: #68736C
Border: #E0E5E1

Use a professional, readable sans-serif typeface such as Inter or a suitable alternative.

Use consistent design tokens for:
- Colors
- Typography
- Spacing
- Borders
- Border radius
- Shadows
- Breakpoints
- Focus states
- Interactive states

Avoid hardcoded component-level styles when reusable design tokens are available.

PERFORMANCE REQUIREMENTS

Performance is a mandatory acceptance criterion for every phase.

Never:
- Load entire database tables into application memory.
- Return unbounded API collections.
- Load all property listings at once.
- Perform database queries inside loops.
- Introduce N+1 query problems.
- Calculate large analytics datasets during page rendering.
- Execute expensive aggregate queries for every dashboard refresh.
- Send unnecessary database columns to the frontend.
- Render thousands of table rows simultaneously.
- Perform AI requests inside synchronous user-facing requests.

Always:
- Use appropriate database indexes based on query patterns.
- Use selective column retrieval.
- Use bounded eager loading.
- Use cursor pagination for large sequential datasets.
- Use server-side pagination for administrative grids.
- Apply sorting and filtering at the database level.
- Validate and whitelist sortable and filterable fields.
- Enforce maximum page sizes.
- Use background jobs for expensive operations.
- Use cached or precomputed analytics where appropriate.
- Use PostgreSQL EXPLAIN ANALYZE to validate important queries.
- Use chunkById, lazyById, or equivalent bounded iteration for large jobs.
- Use idempotent batch processing.
- Use lazy loading and code splitting on the frontend.
- Debounce search inputs.
- Cancel obsolete frontend requests.
- Optimize images and asset delivery.
- Define cache invalidation strategies.
- Measure performance rather than assuming it.

Use cursor pagination for public property feeds and large chronological datasets.

Use bounded offset pagination where administrative page navigation is required and the query remains efficient.

Avoid unnecessary COUNT(*) queries on very large datasets.

SECURITY REQUIREMENTS

- Enforce server-side authorization.
- Never rely solely on frontend permission checks.
- Implement secure authentication and session handling.
- Implement MFA for privileged administrators.
- Use strict input validation.
- Apply API rate limits.
- Protect against SQL injection, XSS, CSRF, IDOR, SSRF, and insecure uploads.
- Encrypt sensitive information where required.
- Maintain security audit logs.
- Follow least-privilege access principles.
- Apply secure secret management.
- Respect Philippine data privacy requirements.
- Use authorized property data sources.
- Respect source licensing, access restrictions, and commercial reuse rights.

PAYMENT REQUIREMENTS

Retain the existing PayMongo integration. Xendit is the preferred alternative for the future billing phase; Maya may be considered as an optional fallback. Implement providers through the existing payment contract and use sandbox credentials for testing. Keep live payments disabled until explicit approval, and automatic recurring billing disabled until provider support and the complete lifecycle are implemented and tested.

Implement a provider-independent payment gateway contract so that other payment providers can be introduced later.

Never store raw card numbers, CVV, card PINs, or wallet credentials.

Use official provider documentation and hosted or tokenized payment flows.

Never consider a payment successful solely because the customer returns to a success page.

Payment confirmation must be based on authenticated provider events and server-side verification.

Implement:
- Webhook authentication
- Idempotency
- Transaction integrity
- Duplicate event protection
- Payment reconciliation
- Refund handling
- Payment retries where supported
- Subscription state management
- Immutable financial history
- Audit logging
- Administrative reporting

Store monetary amounts using integer minor units or another exact monetary representation.

Never use floating-point arithmetic for financial transactions.

Use PHP as the initial currency.

PHASE EXECUTION RULES

For every phase:

1. Review AGENTS.md.
2. Review existing architecture and implementation.
3. Identify dependencies and potential conflicts.
4. Create an implementation checklist.
5. Implement database changes.
6. Implement backend functionality.
7. Implement frontend functionality.
8. Implement authorization and validation.
9. Implement automated tests.
10. Run linting, type checking, builds, and tests.
11. Review query performance.
12. Update relevant documentation.
13. Provide a summary of completed changes.
14. Document blockers, risks, assumptions, and remaining work.

Do not declare a phase complete if its required functionality is not implemented or its acceptance criteria are not satisfied.

Maintain:
- AGENTS.md
- README.md
- docs/ARCHITECTURE.md
- docs/DATABASE.md
- docs/API.md
- docs/DESIGN_SYSTEM.md
- docs/SECURITY.md
- docs/PERFORMANCE.md
- docs/BILLING.md
- docs/IMPLEMENTATION_PROGRESS.md
- docs/adr/

Record architectural decisions in ADR files.

Do not implement later phases prematurely unless a small foundational dependency is necessary.

Save these permanent instructions in AGENTS.md and prepare the repository for phased implementation.
