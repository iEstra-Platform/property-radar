# ADR 0013: iestra branding and discovery boundary

## Status

Accepted for the Phase 11 work in progress.

## Decision

Keep existing internal PropertyRadar and CondoRadar namespaces, URLs and API endpoints. The owner-confirmed horizontal PNG in the shared design-token package is the sole source for the public and Console logo. Approved icon-only, dark and social variants remain a separate dependency; do not synthesize them. Display source-backed information without fabricating imagery or facts.

The existing `/search` endpoint validates input and redirects to the corresponding existing discovery route, retaining the query in URL state. The homepage retains bounded cached feeds and reports feed failures separately from empty results. Public mobile navigation and filter dialogs manage keyboard dismissal; backend data authorization remains unchanged. The Console groups existing routes while filtering visibility by server-provided permissions. The API continues to enforce its own authorization.

The inquiry consent text now names iestra and receives a new version; historical records are not altered. Preserve the existing application name in internal local configuration for session and cache-key compatibility, but use the iestra sender display name for local mail. New money-entry paths convert decimal strings to integer minor units before submitting.

## Consequences

No schema or endpoint migration is needed. Navigation grouping is presentation, not a permission boundary. Homepage session lookup and responsive components require performance and accessibility measurement. Other financial surfaces and previous-phase gaps remain subject to review. Further brand asset variants require the owner’s approval.
