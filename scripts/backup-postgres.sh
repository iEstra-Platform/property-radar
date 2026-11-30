#!/usr/bin/env bash
set -euo pipefail

: "${BACKUP_DIR:?Set BACKUP_DIR to a protected path outside the repository}"
: "${BACKUP_DATABASE:?Set BACKUP_DATABASE to the intended PostgreSQL database}"
if ! [[ "$BACKUP_DATABASE" =~ ^[A-Za-z_][A-Za-z0-9_-]{0,62}$ ]]; then
  echo "BACKUP_DATABASE must be a PostgreSQL identifier (1-63 letters, digits, underscores, or hyphens)." >&2
  exit 2
fi

backup_dir="$(realpath -m "$BACKUP_DIR")"
repo_dir="$(realpath "$(dirname "$0")/..")"
if [[ "$backup_dir" == "$repo_dir" || "$backup_dir" == "$repo_dir"/* || "$backup_dir" == "/" ]]; then
  echo "Refusing to place database backups in the repository or filesystem root." >&2
  exit 2
fi

retention_days="${BACKUP_RETENTION_DAYS:-35}"
if ! [[ "$retention_days" =~ ^[1-9][0-9]{0,2}$ ]]; then
  echo "BACKUP_RETENTION_DAYS must be an integer from 1 to 999." >&2
  exit 2
fi

umask 077
mkdir -p "$backup_dir"
chmod 700 "$backup_dir"
stamp="$(date -u +%Y%m%dT%H%M%SZ)"
artifact="$backup_dir/${BACKUP_DATABASE}-${stamp}.dump"
temporary="$artifact.partial"
trap 'rm -f "$temporary"' EXIT

docker compose exec -T postgres pg_dump \
  --format=custom --no-owner --no-privileges \
  --username="${POSTGRES_USER:-propertyradar}" \
  --dbname="$BACKUP_DATABASE" > "$temporary"
test -s "$temporary"
mv "$temporary" "$artifact"
sha256sum "$artifact" > "$artifact.sha256"
find "$backup_dir" -maxdepth 1 -type f \
  \( -name "${BACKUP_DATABASE}-*.dump" -o -name "${BACKUP_DATABASE}-*.dump.sha256" \) \
  -mtime "+$retention_days" -delete

printf 'PostgreSQL backup created: %s\n' "$artifact"
