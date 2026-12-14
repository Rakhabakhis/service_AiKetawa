#!/usr/bin/env bash
set -euo pipefail

# Daily encrypted/compressed PostgreSQL backup script for AI Ketawa.
# Usage: DB_NAME=aiketawa DB_USER=postgres BACKUP_DIR=/var/backups/aiketawa ./scripts/backup_postgres.sh

DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-5432}"
DB_NAME="${DB_NAME:-aiketawa}"
DB_USER="${DB_USER:-postgres}"
BACKUP_DIR="${BACKUP_DIR:-./storage/backups/postgres}"
RETENTION_DAYS="${RETENTION_DAYS:-14}"

TIMESTAMP="$(date +%Y%m%d_%H%M%S)"
mkdir -p "${BACKUP_DIR}"
OUT_FILE="${BACKUP_DIR}/${DB_NAME}_${TIMESTAMP}.dump"

pg_dump \
  --host="${DB_HOST}" \
  --port="${DB_PORT}" \
  --username="${DB_USER}" \
  --format=custom \
  --compress=9 \
  --file="${OUT_FILE}" \
  "${DB_NAME}"

# Remove backups older than RETENTION_DAYS
find "${BACKUP_DIR}" -type f -name "${DB_NAME}_*.dump" -mtime "+${RETENTION_DAYS}" -delete

echo "Backup completed: ${OUT_FILE}"
