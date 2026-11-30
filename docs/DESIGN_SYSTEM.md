# Design system

`packages/design-tokens/src/tokens.json` is the canonical source. Typed exports consume it and `pnpm tokens:generate` creates CSS variables. `pnpm check` detects drift. Primary #173D35, secondary #526A60, accent #338B75, background #F7F8F6, surface #FFFFFF, text #202722, muted #68736C, border #E0E5E1. Arial/Helvetica is a readable system sans-serif alternative without a third-party font request. Spacing follows 4/8/16/24/32/64px; corners 4px controls and 8px panels. Use visible focus, semantic labels, adequate contrast and restrained borders. Accent supports focus/decorative use, not small white button text.

Public components follow practical Atomic Design: atoms are controls and typography; molecules include search fields, accessible dialog, states, pagination and breadcrumbs; organisms include site chrome and property-card foundation; templates compose complete layouts. Application-specific behavior belongs in features. Do not fetch in atoms. Server components are the default; dialog/error retry use client components.

Homepage uses editorial typography and two product entry points. There are no fabricated listings, photographs, market statistics, decorative charts or dead actions. Only authorized facts may populate cards. Images must be local/allowlisted and licensed; no remote image sources are enabled now.

Admin uses MUI theme tokens, compact Community DataGrid, paired Community DatePickers for date ranges and responsive navigation. Charts dependency is Community and has no fake chart. No Pro/Premium dependency is authorized. Date selections use business calendar dates; API filters must convert Asia/Manila day boundaries into UTC with an exclusive end boundary in the relevant phase.

## Account and administration flows

Account forms use existing atomic inputs/buttons with visible labels, password-manager autocomplete, inline validation and focus states. MFA displays a manual authenticator setup key locally and single-use recovery codes without a third-party QR service. Public account navigation separates profile, security, notifications, activity, saved property foundation and organizations. Empty states describe actual availability without fabricated properties or subscriptions.

Administration uses MUI Community grids with server filtering/sorting/pagination, restrained action dialogs, required administrative reasons and read-only audit details. Available actions follow server-reported authorization, while APIs independently enforce it. Login/MFA precedes the administration shell. Existing design tokens remain authoritative for brand colors/spacing.

## PropertyRadar screens

Discovery pages share a practical filter form, explicit result state, cursor navigation and a list/map switch; category routes preserve filters in the URL. Property cards show source, last check, PHP price, area and public place hierarchy with a licensed thumbnail when available. Details keep foreclosure terms, auction date, occupancy and appraisal source visible with unknown values stated as unknown. Comparison is limited to four. Saved-property and report actions require a signed-in account and show a useful state when inventory is empty. The map is lazy loaded, viewport bounded and carries tile attribution.

Catalog administration uses the shared MUI X Community grid with page sizes 25/50/100 and server-side filters, sort and search. Editors use explicit source, geography, type, feature and organization selectors, evidence fields and administrative reasons. Detail/history remains a separate read, while bulk controls are limited to supported listing actions and show queued/completed state. No placeholder metrics or decorative charts are used.

## iestra Phase 11 work in progress

The owner-confirmed horizontal logo is sourced from `packages/design-tokens/assets/brand/iestra-logo.png`; see `BRAND_GUIDELINES.md` for usage and missing variants. The public header uses responsive navigation, account-aware actions, active-page indicators and Escape dismissal. The homepage retains bounded, five-minute revalidated feeds and distinguishes an unavailable feed from an empty one; search modes redirect to the existing property and condo discovery routes with the query in the URL. The Console uses grouped permission-filtered navigation, with authorization still enforced by the API. Missing listing images use a neutral reserved area. Existing system sans-serif typography avoids external font requests; Inter is not bundled.

These changes do not constitute a complete Phase 11 design-system, accessibility or visual acceptance. The full responsive/keyboard review, map/card synchronization, detailed property and condominium redesign, complete shared component audit, and financial presentation across every admin screen remain open. The approved logo currently has only the supplied horizontal light-background asset.

## Phase 11B workspace and search

The Console uses the existing permission-filtered route registry for its sidebar and local command palette. Favorites, recent routes, expanded groups and appearance preference are stored under the authenticated user's public ID; stored preferences contain no tokens or records, and favorites/recent entries are filtered against current permissions. The palette searches local navigation labels and groups without making search requests. The workspace is light by default, with optional dark and system appearance using shared semantic color tokens. Final screen-reader and contrast validation remain outstanding.

The homepage uses a priority-loaded original generated hero illustration, a native keyboard-accessible radio group for search mode, and a city-only selector backed by the existing public geography lookup. An unselected typed location is rejected rather than silently ignored. Selected city public IDs are passed to the property `location` filter or condominium `city` filter. No location shortcut is shown without verified geography records; the requested Explore Cebu shortcuts remain outstanding.
