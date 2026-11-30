# iestra brand guidelines

The official name is **iestra**, styled in lowercase. The primary tagline is “Real estate, in perspective.” Public product names are iestra Properties, iestra Condos, iestra Deals, iestra Insights, iestra Tools, iestra Partners, iestra Console and iestra Pro. Existing internal namespaces, routes, database names and package names remain unchanged.

## Asset inventory

| Asset | Source and permission | Intended use | Attribution |
| --- | --- | --- | --- |
| `packages/design-tokens/assets/brand/iestra-logo.png` | Project owner confirmed this file as the approved iestra logo during Phase 11. | Horizontal logo on light backgrounds in the public header and Console. | None specified by the owner. |
| `apps/web/public/favicon.ico`, `apps/admin/public/favicon.ico` | Identical copies of the favicon supplied by the project owner. | Public and Console browser icons. | None specified by the owner. |

Preserve the supplied logo's aspect ratio, colors, typography and proportions. It is the authoritative horizontal logo imported by both applications. The supplied favicon is used unchanged. Other icon-only, dark-background and social-sharing adaptations require approved assets or approval of an adaptation. Do not create a replacement. Use only authorized listing-specific media or a neutral unavailable state.

## Design language

The canonical palette is in `packages/design-tokens/src/tokens.json`: forest green `#173D35`, secondary `#526A60`, accent `#338B75`, sage `#8FC4AA`, background `#F7F8F6`, white surface, text `#202722`, muted text `#68736C`, and border `#E0E5E1`. Use primary rather than the accent for small white-on-green text; verify contrast on each new combination.

Use the current Arial/Helvetica system sans-serif stack as a technically justified fallback: it avoids network font loading and bundled font licensing. Availability and license terms depend on the user's operating system. No Inter font file is distributed in this repository. Shared tokens govern spacing, type sizes, focus, borders and control radii. Follow restrained, information-first layouts, source attribution and clear unknown states. All user-facing photos require documented permission and must not imply that unrelated images depict a listing.

Public navigation links to existing property, condominium, foreclosure, market and calculator routes, with saved items and account actions in the account menu. The Console groups actual routes by domain and filters them by reported permissions; server authorization remains authoritative.

## Phase 11B hero asset

| Asset | Provenance | Use | Attribution |
| --- | --- | --- | --- |
| `apps/web/public/images/hero/iestra-home-hero.webp` | Original AI-generated illustrative architecture created for this project using the built-in image generation tool; converted to WebP for delivery. It is not a photograph of an identified development or a listing. | Promotional homepage hero only. | No third-party source attribution specified. |

The generated hero is an illustration and must never be reused as a photograph of a particular property. The original generation prompt requested a wide, photorealistic tropical residential architecture scene with Cebu-inspired coastal atmosphere and no text, logos, people, or identifiable property. The final WebP is approximately 295 KB before Next.js optimization. The owner-approved iestra logo remains unchanged.
