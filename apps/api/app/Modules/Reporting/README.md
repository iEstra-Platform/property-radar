# Reporting

Owns: Reporting query services, precomputed read models and report-export orchestration; never owns source business records.

The Phase 08 foundation contains a permission-gated, date-bounded overview query, paginated financial transaction detail, and audited queued CSV exports. It reads source aggregates without changing Billing, Identity, Catalog or Ingestion records. MRR/ARR return null until recurring billing is implemented and evidenced. Cross-module writes go through owning application actions. Share read contracts or IDs. Eloquent models belong in Infrastructure. Do not wrap every model in a repository. XLSX/PDF exports, periodic aggregates, the remaining report families and approval workflows remain incomplete.
