#!/usr/bin/env bash
#
# Restore a PostgreSQL backup into a configured database.
#
# Restores are destructive. This script requires an explicit confirmation and
# should be pointed at a separate recovery Supabase project first.
#
# Usage:
#   ./scripts/restore.sh <dump.sql> --database postgres
#
# Verification prints row counts for the key tables so the restore can be
# recorded in the Deployment and Operations Manual.

set -euo pipefail

DUMP_FILE="${1:-}"
DATABASE=""
CONFIRM_RESTORE="false"

shift || true

while [[ $# -gt 0 ]]; do
    case "$1" in
        --database) DATABASE="$2"; shift 2 ;;
        --confirm-restore) CONFIRM_RESTORE="true"; shift ;;
        *) echo "Unknown option: $1" >&2; exit 1 ;;
    esac
done

if [[ -z "$DUMP_FILE" || ! -f "$DUMP_FILE" ]]; then
    echo "Usage: $0 <dump.sql> --database <name> --confirm-restore" >&2
    exit 1
fi

if [[ -z "$DATABASE" ]]; then
    echo "ERROR: --database is required." >&2
    exit 1
fi

if [[ "$CONFIRM_RESTORE" != "true" ]]; then
    echo "ERROR: restoring can overwrite data in the configured Supabase database." >&2
    echo "Verify Backend/.env targets the intended recovery project, then add --confirm-restore." >&2
    exit 1
fi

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

if [[ -z "${DB_HOST:-}" || -z "${DB_USERNAME:-}" || -z "${DB_PASSWORD:-}" ]]; then
    echo "ERROR: configure DB_HOST, DB_USERNAME and DB_PASSWORD in Backend/.env." >&2
    exit 1
fi

if [[ -n "${DB_SSLMODE:-}" ]]; then
    export PGSSLMODE="$DB_SSLMODE"
fi

echo "Restoring ${DUMP_FILE} into the configured PostgreSQL database '${DATABASE}'"
PGPASSWORD="$DB_PASSWORD" psql \
    --no-psqlrc \
    --set=ON_ERROR_STOP=1 \
    --host="$DB_HOST" \
    --port="${DB_PORT:-5432}" \
    --username="$DB_USERNAME" \
    --dbname="$DATABASE" < "$DUMP_FILE"

echo
echo "Verification (record these numbers in the manual):"
PGPASSWORD="$DB_PASSWORD" psql \
    --no-psqlrc \
    --host="$DB_HOST" \
    --port="${DB_PORT:-5432}" \
    --username="$DB_USERNAME" \
    --dbname="$DATABASE" \
    --command="SELECT 'users' AS table_name, COUNT(*) AS rows_restored FROM users
      UNION ALL SELECT 'inventories', COUNT(*) FROM inventories
      UNION ALL SELECT 'inventory_categories', COUNT(*) FROM inventory_categories
      UNION ALL SELECT 'bookings', COUNT(*) FROM bookings
      UNION ALL SELECT 'borrow_requests', COUNT(*) FROM borrow_requests
      UNION ALL SELECT 'borrow_items', COUNT(*) FROM borrow_items
      UNION ALL SELECT 'roles', COUNT(*) FROM roles;"

echo
echo "Restore complete. Compare the counts above with the source database."
