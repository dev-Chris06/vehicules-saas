#!/usr/bin/env bash
# Sauvegarde la base PostgreSQL et le stockage privé local.
# Usage : deploy/backup.sh
# Variables : DATABASE_URL (ou .env/.env.local), BACKUP_DIR, RETENTION_DAYS, PG_BIN.
set -euo pipefail

APP_DIR=$(CDPATH='' cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)
cd "$APP_DIR"

preset_database_url=${DATABASE_URL:-}
for env_file in .env .env.local; do
    if [ -f "$env_file" ]; then
        set -a
        # shellcheck disable=SC1090
        . "./$env_file"
        set +a
    fi
done
# Une variable fournie par l’appelant prime sur les fichiers .env.
if [ -n "$preset_database_url" ]; then DATABASE_URL=$preset_database_url; fi

: "${DATABASE_URL:?Définis DATABASE_URL dans .env.local ou dans l’environnement.}"
# Les options Symfony serverVersion et charset ne sont pas acceptées par pg_dump.
PG_URL=${DATABASE_URL%%\?*}
BACKUP_DIR="${BACKUP_DIR:-$APP_DIR/var/backups}"
RETENTION_DAYS="${RETENTION_DAYS:-14}"
PG_BIN="${PG_BIN:-}"
pg_dump_bin="${PG_BIN:+$PG_BIN/}pg_dump"
PRIVATE_DIR="${PRIVATE_STORAGE_DIR:-$APP_DIR/var/private}"

if ! command -v "$pg_dump_bin" >/dev/null 2>&1; then
    echo "pg_dump introuvable. Installe le client PostgreSQL ou renseigne PG_BIN." >&2
    exit 1
fi

umask 077
mkdir -p "$BACKUP_DIR"
stamp=$(date -u '+%Y%m%dT%H%M%SZ')

echo "Sauvegarde de la base…"
"$pg_dump_bin" --dbname="$PG_URL" --format=custom --no-owner --no-privileges \
    --file="$BACKUP_DIR/database-$stamp.dump"

echo "Sauvegarde des fichiers privés…"
if [ -d "$PRIVATE_DIR" ]; then
    tar -czf "$BACKUP_DIR/private-$stamp.tar.gz" -C "$APP_DIR" "${PRIVATE_DIR#"$APP_DIR"/}"
else
    mkdir -p "$BACKUP_DIR/empty-private"
    tar -czf "$BACKUP_DIR/private-$stamp.tar.gz" -C "$BACKUP_DIR/empty-private" .
    rmdir "$BACKUP_DIR/empty-private"
fi

(
    cd "$BACKUP_DIR"
    sha256sum "database-$stamp.dump" "private-$stamp.tar.gz" > "manifest-$stamp.sha256"
)

if [ "$RETENTION_DAYS" -gt 0 ]; then
    find "$BACKUP_DIR" -maxdepth 1 -type f \
        \( -name 'database-*.dump' -o -name 'private-*.tar.gz' -o -name 'manifest-*.sha256' \) \
        -mtime "+$RETENTION_DAYS" -delete
fi

echo "Sauvegarde terminée : $BACKUP_DIR (préfixe $stamp)"
