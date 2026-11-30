# ADR 0003: Local runtime and gateway

Status: accepted, 2026-11-30.

Compose is a local development stack. Public and administration use separate gateway ports to preserve independent routes and bundles. Browser API requests are same-origin `/api/v1`; Next.js servers use explicit internal URLs when necessary. No public cross-origin API access is enabled. Laravel serves via its development server; production FPM/TLS, ingress trust, secret injection and image hardening belong to deployment work.

Use non-root application, frontend, Python, Redis and Nginx processes where practical; PostgreSQL and MinIO retain upstream entrypoints. Local credentials are randomly generated into ignored `.env` and supplied at runtime. The local Postgres role can migrate PostGIS; production roles must be separate. Images include development tools so checks can run consistently; these are not production runtime images.

Python does not consume Laravel's private queue format. It currently only publishes a health heartbeat; source adapters and AI contracts follow their owning phases. Use idempotent, bounded job contracts when integration work is authorized.
