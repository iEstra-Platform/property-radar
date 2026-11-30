# ADR 0014: Console workspace and city search

## Status

Accepted for Phase 11B in progress.

## Decision

Generate Console navigation and quick-action entries from the existing permission-filtered route registry. Store only route favorites, recently visited registered routes, group expansion and appearance preference in browser storage scoped by authenticated user public ID. Filter stored routes against current permissions on each render. Server-side authorization remains authoritative, and commands do not execute privileged mutations or query private records.

Use the existing `reporting.read` overview projection for the platform snapshot and chart, with a bounded default reporting period and 60-second client stale time. This avoids introducing separate dashboard aggregates, but does not replace representative-load review of the current reporting query. Show only actionable queue links permitted to the user.

The homepage search uses a city-only existing geography lookup and passes selected public IDs to existing property or condo filters. Preserve server-side validation and reject unselected free-text location input. The hero is an original generated promotional illustration, never listing evidence.

## Consequences

The current lookup returns bounded pages; no national marker or table download is introduced. Permission changes affect visible commands on next authenticated session-state refresh; all protected requests still require server authorization. Appearance storage is applied once the authenticated user is known, so a possible initial light-to-dark transition requires further review. The owner subsequently supplied the reference screenshots for review; original Phase 11 acceptance and asset gaps remain.
