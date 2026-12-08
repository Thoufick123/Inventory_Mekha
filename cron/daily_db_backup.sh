#!/usr/bin/env bash
# Automated streaming daily MariaDB backup for Linux production hosts (no 512 MB cap).
# Streams mysqldump -> gzip -> SHA-256, prunes local copies > 30 days, and optionally syncs off-server.

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_ROOT="$(dirname "$SCRIPT_DIR")"
ENV_FILE="$PROJECT_ROOT/.env"
BACKUP_ROOT="${BACKUP_ROOT:-/var/backups/invento_db}"
RETENTION_DAYS="${RETENTION_DAYS:-30}"
REMOTE_DEST="${REMOTE_DEST:-}" # Optional e.g. s3://bucket/invento_db or rclone_remote:invento_db

mkdir -p "$BACKUP_ROOT"

read_env() {
  local key="$1" default="$2" val=""
  if [[ -f "$ENV_FILE" ]]; then
    val="$(grep -E "^${key}=" "$ENV_FILE" | head -n1 | cut -d= -f2- | tr -d '"' | tr -d "'" | tr -d '\r' || true)"
  fi
  echo "${val:-$default}"
}

DB_HOST="$(read_env DB_HOST 127.0.0.1)"
DB_PORT="$(read_env DB_PORT 3306)"
DB_NAME="$(read_env DB_DATABASE invento_db)"
DB_USER="$(read_env DB_USERNAME root)"
DB_PASS="$(read_env DB_PASSWORD '')"

CNF_FILE="$(mktemp)"
chmod 600 "$CNF_FILE"
trap 'rm -f "$CNF_FILE"' EXIT
{
  echo "[client]"
  echo "host=$DB_HOST"
  echo "port=$DB_PORT"
  echo "user=$DB_USER"
  [[ -n "$DB_PASS" ]] && echo "password=$DB_PASS"
} > "$CNF_FILE"

TS="$(date +%Y%m%d_%H%M%S)"
OUT_GZ="$BACKUP_ROOT/${DB_NAME}_${TS}.sql.gz"

mysqldump --defaults-extra-file="$CNF_FILE" \
  --single-transaction --quick --routines --triggers --events --hex-blob \
  --databases "$DB_NAME" | gzip -c > "$OUT_GZ"

sha256sum "$OUT_GZ" > "${OUT_GZ}.sha256"

# Prune archives older than RETENTION_DAYS
find "$BACKUP_ROOT" -maxdepth 1 -name "${DB_NAME}_*.sql.gz*" -mtime "+${RETENTION_DAYS}" -delete

# Optional external object storage sync (S3 / Backblaze / R2 via aws or rclone)
if [[ -n "$REMOTE_DEST" ]]; then
  if command -v rclone >/dev/null 2>&1; then
    rclone copy "$OUT_GZ" "$REMOTE_DEST" && rclone copy "${OUT_GZ}.sha256" "$REMOTE_DEST"
  elif command -v aws >/dev/null 2>&1; then
    aws s3 cp "$OUT_GZ" "$REMOTE_DEST/" && aws s3 cp "${OUT_GZ}.sha256" "$REMOTE_DEST/"
  fi
fi

echo "[$(date '+%F %T')] Backup complete: $OUT_GZ ($(stat -c%s "$OUT_GZ") bytes)"
