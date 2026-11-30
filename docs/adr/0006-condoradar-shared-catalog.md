# ADR 0006: CondoRadar lifecycle over shared Catalog and Geography

Status: Accepted

CondoRadar owns developer, development, tower, phase, unit-type, offer, payment schedule, source, regulatory document, construction, turnover and inventory facts. Geography remains the authoritative owner of places. A condominium resale/rental/auction uses a Catalog `Property` and `PropertyListing`; CondoRadar offers may point to that listing when the same unit is represented, so CondoRadar does not create another physical property.

Public project summaries and detail sections are separate reads. Feed summaries are stored and refreshed by bounded queue work instead of aggregating offer, schedule and update history during each request. Offers, payment schedules and source claims carry provenance and verification state; missing facts remain unknown. Payment schedule revisions are new immutable rows, and project/tower lifecycle changes append immutable history.

Administration uses Identity-configured `condo.read`, `condo.manage`, and `condo.verify` permissions. Publishing and verified fields require `condo.verify`; writes require recent authentication, a reason and an audit event. This preserves distinct CondoRadar and PropertyRadar application boundaries while sharing identity, billing entitlements, geography and Catalog identifiers.
