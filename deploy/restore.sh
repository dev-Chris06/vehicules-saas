#!/usr/bin/env bash
# Restaure une sauvegarde produite par deploy/backup.sh.
# Usage : deploy/restore.sh [--yes] [--database-only] [PREFIXE]
# PREFIXE : horodatage affiché par backup.sh. Par défaut, la sauvegarde la plus récente.
# --yes : ne pose pas la question de confirmation (à réserver aux automatisations).
# --database-only : restaure la base sans remplacer var/private.
set -euo pipefail

APP_DIR=$(CDPATH='' cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)
cd "$APP_DIR"

ASSUME_YES=0
DATABASE_ONLY=0
STAMP=""
for argument in "$@"; do
    case "$argument" in
        --yes) ASSUME_YES=1 ;;
        --database-only) DATABASE_ONLY=1 ;;
        -*) echo "Option inconnue : $argument" >&2; exit 2 ;;
        *) STAMP="$argument" ;;
    esac
done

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
# Les options Symfony serverVersion et charset ne sont pas acceptées par pg_restore.
PG_URL=${DATABASE_URL%%\?*}
BACKUP_DIR="${BACKUP_DIR:-$APP_DIR/var/backups}"
PG_BIN="${PG_BIN:-}"
pg_restore_bin="${PG_BIN:+$PG_BIN/}pg_restore"
PHP_BIN="${PHP_BIN:-php}"

if ! command -v "$pg_restore_bin" >/dev/null 2>&1; then
    echo "pg_restore introuvable. Installe le client PostgreSQL ou renseigne PG_BIN." >&2
    exit 1
fi

if [ -z "$STAMP" ]; then
    STAMP=$(find "$BACKUP_DIR" -maxdepth 1 -name 'database-*.dump' -printf '%f\n' 2>/dev/null \
        | sed 's/^database-//; s/\.dump$//' | sort | tail -1)
    [ -n "$STAMP" ] || { echo "Aucune sauvegarde trouvée dans $BACKUP_DIR." >&2; exit 1; }
fi

DUMP="$BACKUP_DIR/database-$STAMP.dump"
ARCHIVE="$BACKUP_DIR/private-$STAMP.tar.gz"
MANIFEST="$BACKUP_DIR/manifest-$STAMP.sha256"
[ -f "$DUMP" ] || { echo "Sauvegarde introuvable : $DUMP" >&2; exit 1; }
[ -f "$MANIFEST" ] || { echo "Manifeste introuvable : $MANIFEST" >&2; exit 1; }

(
    cd "$BACKUP_DIR"
    sha256sum --check "manifest-$STAMP.sha256" --quiet
)

echo "Sauvegarde vérifiée : $STAMP"
echo "Base cible : $(printf '%s' "$PG_URL" | sed -E 's#(://)[^@]*@#\1***@#')"
if [ "$DATABASE_ONLY" -eq 0 ]; then
    echo "Les fichiers de var/private seront remplacés par ceux de la sauvegarde."
fi
echo "Arrête l’application avant de continuer."

if [ "$ASSUME_YES" -ne 1 ]; then
    read -r -p "Tape RESTAURER pour confirmer : " answer
    [ "$answer" = "RESTAURER" ] || { echo "Restauration annulée."; exit 1; }
fi

echo "Restauration de la base…"
"$pg_restore_bin" --dbname="$PG_URL" --clean --if-exists --no-owner --no-privileges "$DUMP"

if [ "$DATABASE_ONLY" -eq 0 ]; then
    echo "Restauration des fichiers privés…"
    tar -xzf "$ARCHIVE" -C "$APP_DIR"
fi

echo "Vidage du cache…"
"$PHP_BIN" bin/console cache:clear --no-warmup

echo "Restauration terminée. Vérifie la connexion, les annonces et les documents privés."
