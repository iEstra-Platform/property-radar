# ADR 0015: Individual account ownership

Status: accepted owner direction; implementation and migration review in progress.

iestra is a single centrally administered platform. Each user owns their private records, subscription and entitlements. Roles remain assigned by authorized administrators; privileged MFA remains mandatory. A business profile describes a business and has an explicit individual owner; it does not grant a workspace, membership or tenant boundary. Listing inquiry recipients are individual accounts and each inquiry remains visible only to its recorded recipient and authorized administrative processes. Source authorization and publication rules remain independent of ownership.

## Inspected legacy dependencies

Identity retains organizations, memberships, invitations, verification and legacy account state. Billing retains organization-kind accounts and their linked subscription and financial histories. Marketplace profiles can retain `organization_id`; listings can retain `organization_id`; inquiries can retain `recipient_organization_id` and consent recorded for that recipient. The additive ownership migration introduced nullable individual references but deliberately performed no backfill. Current Phase 12 fixtures use individual identities, catalog records and personal subscriptions, and do not provide evidence for mapping legacy records. Existing legacy profiles, listings, inquiries and organization billing histories remain unresolved until a record-level evidence and consent review approves a mapping.

## Migration and security decisions

Use additive nullable account references with indexed account-scoped reads and writes, while retaining historical organization references and financial and audit records. New ownership comes from authenticated users or explicitly authorized administrative assignment, never a client-selected owner on a self-service request. Existing organization-linked records require a reviewed mapping; do not silently transfer historical inquiries or financial rights to an organization owner, since consent and membership may have changed. Preserve unassigned legacy records for administrative review and do not expose their private data as a fallback. Historical finance reports may continue to identify legacy counterparties. Business profile publication remains subject to explicit administrator review. Remove organization workspace routes and navigation only as their account-based replacements are implemented; preserve authorization, rate limits, entitlement checks, consent and MFA.

## Outstanding work

Inventory legacy rows; design and verify mapping and consent handling; implement account ownership for listings and profiles, individual inquiry routing, and legacy subscription/history access; complete account-focused UI and contracts; and close the broader Phase 12/12A acceptance matrix. Preserve all existing organization tables and linked records. No automatic full reset or production data migration is authorized. No Phase 13 work is implied.
