# ADR 0002: PostgreSQL, spatial data and resource identifiers

Status: accepted, 2026-11-30.

Use PostgreSQL 17 with PostGIS 3.5. BIGINT identity keys support compact joins; unique ULID public IDs avoid exposing sequential resource IDs. Public IDs are identifiers, never authorization. Store UTC and present business dates in Asia/Manila. Store money as integer minor units plus ISO currency (PHP initially). No float amounts.

Migrations own extensions and tables. PostGIS extension creation requires an extension-capable migration account; production runtime credentials must not have DDL privileges. Do not drop the shared extension in rollback. Index foreign keys and actual filter/sort patterns. Spatial indexes follow real geometry query design, not speculative tables. No property tables are created before their owning phase.
