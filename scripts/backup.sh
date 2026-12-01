#!/usr/bin/env bash
#
# Back up the Supabase PostgreSQL database for the RGV system.
#
# This script creates a PostgreSQL dump. See restore.sh for the guarded
# recovery procedure.
#
# Usage:
#   ./scripts/backup.sh
#
# Connection values are read from Backend/.env. Keep backups encrypted and
# outside the repository.

set -euo pipefail

BACKUP_DIR="${BACKUP_DIR:-$HOME/backups}"
TIMESTAMP="$(date -u +%Y%m%dT%H%M%SZ)"

# Load the backend's database settings without printing credentials.
if [[ -f Backend/.env ]]; then
    set -a
    # shellcheck disable=SC1091
    source Backend/.env
    set +a
elif [[ -f .env ]]; then
    set -a
    # shellcheck disable=SC1091
    source .env
    set +a
fi

DB_DATABASE="${DB_DATABASE:-postgres}"
DB_USERNAME="${DB_USERNAME:-}"
DB_PASSWORD="${DB_PASSWORD:-}"

mkdir -p "$BACKUP_DIR"
OUTPUT="$BACKUP_DIR/${DB_DATABASE}_${TIMESTAMP}.sql"

echo "Backing up database '${DB_DATABASE}' to ${OUTPUT}"

if [[ -z "${DB_HOST:-}" || -z "$DB_USERNAME" || -z "$DB_PASSWORD" ]]; then
    echo "ERROR: configure DB_HOST, DB_USERNAME and DB_PASSWORD in Backend/.env." >&2
    exit 1
fi

DUMP_BINARY="${DB_DUMP_BINARY_PATH:-pg_dump}"
if [[ -d "$DUMP_BINARY" ]]; then
    DUMP_BINARY="${DUMP_BINARY%/}/pg_dump"
fi
if [[ -n "${DB_SSLMODE:-}" ]]; then
    export PGSSLMODE="$DB_SSLMODE"
fi
PGPASSWORD="$DB_PASSWORD" "$DUMP_BINARY" \
    --host="$DB_HOST" \
    --port="${DB_PORT:-5432}" \
    --username="$DB_USERNAME" \
    --no-owner \
    --no-acl \
    --schema=public \
    "$DB_DATABASE" > "$OUTPUT"

# A dump smaller than a few hundred bytes is almost certainly an error page.
SIZE=$(wc -c < "$OUTPUT")
if [[ "$SIZE" -lt 200 ]]; then
    echo "ERROR: dump is only ${SIZE} bytes; treating as failed." >&2
    exit 1
fi

echo "Backup complete: ${SIZE} bytes"
echo "$OUTPUT"
