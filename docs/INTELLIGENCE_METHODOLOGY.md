# Phase 06 intelligence methodology

## Asking price history and comparables

Catalog `listing_price_history` and CondoRadar's append-only offer-price, development-status and payment-schedule records are source observations. The Phase 06 listing history endpoint reports asking-price changes, first and last recorded observation and days between observations. It never labels an asking price as a completed transaction price. Public history responses are cursor-paginated; consumers should downsample when drawing long charts.

Comparable selection currently uses the same city and property type, publication in the prior 365 days, and a 30% area band when the subject has a known floor or lot area. It returns at most 50 rows and uses asking prices only. Fewer than three comparable listings suppress the median and range. Confidence is low below five observations, medium from five, and high from ten; confidence labels describe sample size only and are not valuation certification. Development/building/unit configuration, property condition, and spatial-distance weighting are not yet included.

## Deterministic calculations

Calculator APIs accept and return integer PHP minor units. Interest and vacancy percentages use basis points (100 bps = 1%). The mortgage calculator uses a fixed-point monthly annuity calculation and rounds the scheduled payment up to the next minor unit so the principal is not underpaid at zero interest. Equity, acquisition, vacancy-adjusted rent, yields, net operating income, monthly cash flow, and simple payback are derived directly from supplied values. No appreciation or future resale assumption is included. Association dues, income taxes, insurance, maintenance, renovation, furnishing, closing fees and financing terms are estimates unless the user supplies them.

## Opportunity scores

Scores are deterministic and versioned by `config/intelligence.php`. Profiles define weights; only components with current evidence contribute to the weighted score. Missing data is returned explicitly, and unobserved risks are never treated as low risk. Paid placement is not a scoring input. The current implementation has data-completeness and freshness components; price competitiveness, affordability, rental potential, accessibility and developer delivery history remain unavailable until corresponding verified inputs and samples exist. The current score must not be treated as investment advice.

## Market summaries

`RefreshMarketSummaries` runs as a scheduled database aggregation and stores daily active listing counts, median asking price, asking price per square meter, new listings and price reductions by city/type/transaction. Reads require a specific city and property type and return the stored daily rows without recomputing nationwide aggregates. Weekly/monthly resampling is withheld until source distributions support exact medians. The initial rollup is PropertyRadar catalog data only; CondoRadar trends, project counts, turnover projections, promotion history, and data-coverage/confidence breakdowns are not included yet. Summaries report asking prices, not transacted prices.

## Assistant filters

The assistant currently uses a bounded deterministic phrase parser rather than a generative provider. It converts a limited set of phrases into allowlisted filters, passes them to the existing Catalog/CondoRadar query paths, and returns published/source-backed records only. It cannot construct SQL, write data, or invent listings. Unsupported words may be omitted from the interpreted filter set; the caller should inspect those filters. Usage consumes the configured `ai.allowance` entitlement and is rate-limited. No provider is configured or invoked.

## Saved searches

Saved searches store only validated filter keys and an entitled alert interval. Existing saved property and development references remain their owning modules' records. Delivery scheduling, event matching, deduplication, unsubscribe processing and operational monitoring are not yet implemented; selecting an alert frequency does not mean that notifications are currently sent.
