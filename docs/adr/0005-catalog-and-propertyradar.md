# 0005 — Physical catalog, listing provenance and public discovery

Status: accepted, Phase 03.

Catalog owns physical properties, taxonomy, locations, media, offers, contacts, provenance, verification, price/status history, auctions and acquired inventory. PropertyRadar owns discovery queries, reporting and public presentation. Geography owns the Philippine hierarchy with nullable province for independent/highly urbanized cities; official PSGC codes remain strings, with source/revision recorded. Administration routes orchestrate owning module actions. Identity continues to own saved references and entitlements.

Every listing references a canonical property. Canonical references are unique; source/external advertisement references are unique independently. Choosing an existing property is explicit; advertisements never silently create physical records. Potential matching properties can be searched before creation; uncertain matches must be reviewed, not automatically merged. CondoRadar identifiers remain reserved nullable columns until its real entities and foreign keys arrive.

Private coordinates use PostGIS geography; public coordinates use a separate spatially indexed geometry. Approximate publication uses a coarse grid; exact publication requires a recorded authorization. Public spatial predicates use only public geometry. Unknown coordinates, occupancy, condition and valuations stay null/unknown. Source licensing and verification gate publication. Media is uploaded with a reuse authorization, validated and re-encoded by a queued job; arbitrary remote image fetching is prohibited.

Public feeds use deterministic cursors, 24 default/50 maximum, selective projections and bounded detail subresources. Viewport maps query only a bounded geographic area and cluster in PostgreSQL, with capped output. Administrative grids use 25/50/100 count-free offset pages. Price and lifecycle histories are append-only. Bulk transitions use bounded persistent batches, current permission rechecks and transactional idempotency. No source ingestion or CondoRadar behavior is implemented in this phase.
