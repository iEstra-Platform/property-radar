# Local demo fixtures — initial identity-only implementation

Phase 12 is incomplete. The current implementation creates **only demo identities**; it does not populate property, condominium, billing, marketplace, ingestion or other requested domains. The payment simulator and reset command are not implemented. Do not use the identity-only dataset as evidence of Phase 12 acceptance.

Demo operations are disabled by default. The current guard requires `DEMO_SEED_ENABLED=true`, Laravel `local`, the PostgreSQL connection named `pgsql` configured for host `postgres`, database and role `propertyradar`, no database URL, and verification of the actual database, role and resolved server address. This intentionally refuses the automated test and browser databases and non-Compose hosts. The seeders do not send mail or invoke payment, ingestion or AI providers.

After the additive migration has been reviewed and applied in the local environment, explicitly set `DEMO_SEED_ENABLED=true` in the ignored root `.env`, then recreate the API service to pass the new configuration. Never enable it in production. For the current partial implementation:

```sh
docker compose exec api php artisan iestra:demo:seed --profile=small --seed=12345
docker compose exec api php artisan iestra:demo:status
docker compose exec api php artisan iestra:demo:accounts
docker compose exec api php artisan iestra:demo:purge --dry-run
docker compose exec api php artisan iestra:demo:purge --confirm
```

The small profile targets 15 users and standard targets 100. The current names and role distribution are fixed; the seed is recorded for future generators. Random credentials are generated independently for every account and stored in a mode-0600 file in the API storage volume, never in Git. The accounts command prints credentials deliberately; protect its output. Administrator MFA is still required, using the existing Console security setup. The investor persona is a buyer without a paid subscription: billing and entitlements are not yet seeded. If there is no existing platform owner, the demo owner is omitted to avoid creating a sole owner that cannot be safely removed. Existing matching emails cause the batch to fail rather than overwrite an account.

To explicitly enable a single command without changing `.env`, use `docker compose run --rm --no-deps -e DEMO_SEED_ENABLED=true api php artisan iestra:demo:accounts`. The local standard identity-only batch is already present; its credentials are in the private storage volume. It does not populate public property pages.

The seed operation is serialized by a PostgreSQL advisory lock and uses a transaction for its identity records. A completed batch with the same profile and seed is reused. Other active or partially removed batches block a new batch. `demo_seed_records` tracks public identifiers and removal timestamps. The purge is intentionally limited to identity-only batches: it checks PostgreSQL foreign keys and protects users with related data, password resets, tokens or the last owner. It removes only eligible registered users and their role links; blocked records remain and are reported. Immutable audit events remain. Credentials are retained when cleanup is partial and removed after complete cleanup. It does not flush Redis, remove unrelated storage objects, disable triggers, or reset a database. Manual review is required for users with references, unimplemented resources and cleanup failures.

The shared local database can contain genuine development records. Before running fixture or cleanup operations, maintain a tested backup and inspect the preview. No generic database reset is provided.
