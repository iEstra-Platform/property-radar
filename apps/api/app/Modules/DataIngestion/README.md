# DataIngestion

Owns: Licensed sources, adapters, ingestion runs, provenance and deduplication.

Add Domain, Application, Infrastructure and Presentation directories when needed. Cross-module writes go through owning application actions. Share read contracts or IDs. Eloquent models belong in Infrastructure. Do not wrap every model in a repository.
