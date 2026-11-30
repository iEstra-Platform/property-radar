# CondoRadar frontend

Owns discovery filters, project details, comparisons, developer profiles, and saved developments under `src/features/condo-radar`. Atomic controls remain presentational; API calls and business state belong in the feature module. Development facts distinguish source claims from verified records, keep unknown values explicit, and use source links for disclosed offers, payments, construction updates and documents. The public listing uses cursor pagination; detail sections have separate bounded requests.
