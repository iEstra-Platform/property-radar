# ADR 0001: Modular monolith and independent application boundaries

Status: accepted, 2026-11-30.

Start with a Laravel 13 API, Next.js 16 App Router public web and independent Next.js administration app, plus Python 3.13 workers. JavaScript uses pnpm workspaces and a single lock; PHP uses Composer and Python uses uv with independent locks. Deployments can scale independently without creating domain microservices.

Domain modules live under `app/Modules`. Introduce four layers only where code needs them. Eloquent is allowed inside module infrastructure; avoid generic repository wrappers. Owning modules handle all writes. IDs, immutable DTOs, application actions and events form explicit integration boundaries. Reporting uses derived models rather than owning other modules' tables. Shared technical HTTP infrastructure lives in `app/Support`.

Only Identity has persistence in Phase 01. Other module README files reserve ownership without empty abstractions. Later module implementations must add boundary tests for actual dependencies. Public and admin apps share tokens, contracts and validation, not business UI.
