# ADR 0011: Consent-bound Marketplace profiles and inquiries

Status: Accepted for the Phase 09 foundation

## Context

Broker, developer, and service-provider workspaces need to share Identity organizations while preserving the Catalog and CondoRadar domain boundaries. A property inquiry can expose a buyer's account identity to a business, and public business claims require verification before they are promoted as platform-approved.

## Decision

Marketplace stores business profiles linked to organizations, inquiry records linked to published Catalog listings, and user/category-specific marketing consents. Buyer contact information is resolved from Identity only when the recipient organization's active member opens an inquiry. The inquiry message is encrypted at rest; audit records include state transitions and identifiers but exclude message/contact content. Public service-provider listings require an active, verified organization and separately approved profile. Edits send a previously published profile back to review. Administrative review uses the shared MUI X server grid and a required reason.

Inquiry submission is user-initiated and requires affirmative consent. Duplicate submissions for the same listing/account are blocked for 24 hours under an account-row transaction lock. A queued notification is sent to the organization owner without buyer contact details. Marketing preference records default to no consent and support withdrawal; recording a preference does not trigger marketing delivery.

No ad campaign, sponsored ranking, property transaction commission, partner inventory mutation, or automated marketing delivery is enabled by this decision. Those capabilities require independent entitlement, legal, disclosure, privacy, and operational review.

## Consequences

The public service directory cannot accidentally publish unverified business profiles. Organization members only see leads addressed to their organization, and contact data is exposed after a consent record exists. The initial business portal is intentionally limited to profile review, broker listing visibility, and consented inquiries; full partner CRUD and campaign/reporting workflows remain outstanding.
