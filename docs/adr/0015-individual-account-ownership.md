# ADR 0015: Individual account ownership

Status: accepted owner direction; implementation and migration review in progress.

iestra is a single centrally administered platform. Each user owns their private records, subscription and entitlements. Roles remain assigned by authorized administrators; privileged MFA remains mandatory. A business profile describes a business and has an explicit individual owner; it does not grant a workspace, membership or tenant boundary. Listing inquiry recipients are individual accounts and each inquiry remains visible only to its recorded recipient and authorized administrative processes. Source authorization and publication rules remain independent of ownership.

## Inspected legacy dependencies

Identity has organizations, memberships, invitations, switching, verification and account state. Billing supports organization billing accounts through owner membership. Marketplace profiles require an organization; listings reference one and inquiries record a recipient organization, with consent to that recipient. Discovery checks the status of listing organizations. Catalog administration selects organizations. Finance reports and user history join organization billing accounts. Console and account pages expose these workflows. The current Phase 12 seeder creates individual identities and shared geography; it does not create organization fixtures or subscriptions.

## Migration and security decisions

Use additive nullable account references with indexed account-scoped reads and writes, while retaining historical organization references and financial and audit records. New ownership comes from authenticated users or explicitly authorized administrative assignment, never a client-selected owner on a self-service request. Existing organization-linked records require a reviewed mapping; do not silently transfer historical inquiries or financial rights to an organization owner, since consent and membership may have changed. Preserve unassigned legacy records for administrative review and do not expose their private data as a fallback. Historical finance reports may continue to identify legacy counterparties. Business profile publication remains subject to explicit administrator review. Remove organization workspace routes and navigation only as their account-based replacements are implemented; preserve authorization, rate limits, entitlement checks, consent and MFA.

## Outstanding work

Inventory legacy rows, design and verify mapping and consent handling, account ownership for listings and profiles, individual inquiry routing, subscription and history access, account-focused UI and contracts, fixture subscriptions, automated account-isolation tests, and Phase 12/12A acceptance. Preserve all existing organization tables and linked records. No automatic full reset or production data migration is authorized. No Phase 13 work is implied.
