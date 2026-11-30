# Design system

`packages/design-tokens/src/tokens.json` is the canonical source. Typed exports consume it and `pnpm tokens:generate` creates CSS variables. `pnpm check` detects drift. Primary #173D35, secondary #526A60, accent #338B75, background #F7F8F6, surface #FFFFFF, text #202722, muted #68736C, border #E0E5E1. Arial/Helvetica is a readable system sans-serif alternative without a third-party font request. Spacing follows 4/8/16/24/32/64px; corners 4px controls and 8px panels. Use visible focus, semantic labels, adequate contrast and restrained borders. Accent supports focus/decorative use, not small white button text.

Public components follow practical Atomic Design: atoms are controls and typography; molecules include search fields, accessible dialog, states, pagination and breadcrumbs; organisms include site chrome and property-card foundation; templates compose complete layouts. Application-specific behavior belongs in features. Do not fetch in atoms. Server components are the default; dialog/error retry use client components.

Homepage uses editorial typography and two product entry points. There are no fabricated listings, photographs, market statistics, decorative charts or dead actions. Only authorized facts may populate cards. Images must be local/allowlisted and licensed; no remote image sources are enabled now.

Admin uses MUI theme tokens, compact Community DataGrid, paired Community DatePickers for date ranges and responsive navigation. Charts dependency is Community and has no fake chart. No Pro/Premium dependency is authorized. Date selections use business calendar dates; API filters must convert Asia/Manila day boundaries into UTC with an exclusive end boundary in the relevant phase.

## Account and administration flows

Account forms use existing atomic inputs/buttons with visible labels, password-manager autocomplete, inline validation and focus states. MFA displays a manual authenticator setup key locally and single-use recovery codes without a third-party QR service. Public account navigation separates profile, security, notifications, activity, saved property foundation and organizations. Empty states describe actual availability without fabricated properties or subscriptions.

Administration uses MUI Community grids with server filtering/sorting/pagination, restrained action dialogs, required administrative reasons and read-only audit details. Available actions follow server-reported authorization, while APIs independently enforce it. Login/MFA precedes the administration shell. Existing design tokens remain authoritative for brand colors/spacing.
