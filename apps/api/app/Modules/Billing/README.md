# Billing

Owns: Plans, entitlements, subscriptions, provider transactions and immutable financial history.

Add Domain, Application, Infrastructure and Presentation directories when needed. Cross-module writes go through owning application actions. Share read contracts or IDs. Eloquent models belong in Infrastructure. Do not wrap every model in a repository.
