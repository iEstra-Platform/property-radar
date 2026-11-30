#!/usr/bin/env bash
set -euo pipefail

if [[ $# -ne 1 ]]; then
  echo "Usage: $0 /protected/path/database-timestamp.dump" >&2
  exit 2
fi
: "${RESTORE_VERIFICATION_CONFIRM:?Set RESTORE_VERIFICATION_CONFIRM=YES_I_AM_USING_AN_ISOLATED_DATABASE only for a disposable/test PostgreSQL instance}"
if [[ "$RESTORE_VERIFICATION_CONFIRM" != "YES_I_AM_USING_AN_ISOLATED_DATABASE" ]]; then
  echo "Restore verification requires an explicit isolated-database confirmation." >&2
  exit 2
fi

artifact="$(realpath "$1")"
if [[ ! -s "$artifact" || "$artifact" != *.dump ]]; then
  echo "Provide a non-empty custom-format .dump file." >&2
  exit 2
fi
if [[ ! -s "$artifact.sha256" ]]; then
  echo "The adjacent SHA-256 checksum file is required." >&2
  exit 2
fi
(cd "$(dirname "$artifact")" && sha256sum --check "$(basename "$artifact").sha256")

token="$(od -An -N4 -tx1 /dev/urandom | tr -d ' \n')"
database="propertyradar_restore_${token}"
case "$database" in propertyradar_restore_[0-9a-f][0-9a-f][0-9a-f][0-9a-f][0-9a-f][0-9a-f][0-9a-f][0-9a-f]) ;; *) exit 2 ;; esac
created=0
cleanup() {
  if [[ "$created" == 1 ]]; then
    docker compose exec -T postgres dropdb --if-exists --force --username="${POSTGRES_USER:-propertyradar}" "$database" >/dev/null
  fi
}
trap cleanup EXIT

docker compose exec -T postgres createdb --username="${POSTGRES_USER:-propertyradar}" "$database"
created=1
docker compose exec -T postgres pg_restore \
  --exit-on-error --no-owner --no-privileges \
  --username="${POSTGRES_USER:-propertyradar}" \
  --dbname="$database" < "$artifact"
docker compose exec -T postgres psql -v ON_ERROR_STOP=1 --username="${POSTGRES_USER:-propertyradar}" --dbname="$database" \
  -c "DO \$\$ BEGIN IF to_regclass('public.migrations') IS NULL OR to_regclass('public.audit_events') IS NULL OR to_regclass('public.billing_transactions') IS NULL THEN RAISE EXCEPTION 'Required application tables are missing from restored backup'; END IF; END \$\$; SELECT current_database() AS verified_database;"
echo "Backup restore verification succeeded in isolated database $database; the temporary database will now be removed."
