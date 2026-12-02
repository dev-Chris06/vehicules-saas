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
[[ "$STAMP" =~ ^[0-9]{8}T[0-9]{6}Z$ ]] || { echo "Préfixe de sauvegarde invalide." >&2; exit 1; }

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

umask 077
STAGING=""
FILES_REPLACED=0
HAD_PRIVATE=0
DATABASE_RESTORED=0
cleanup() {
    local status=$?
    trap - EXIT
    if [ "$FILES_REPLACED" -eq 1 ] && [ "$DATABASE_RESTORED" -eq 0 ]; then
        echo "Échec de la restauration : remise en place des fichiers précédents." >&2
        if [ -d "$APP_DIR/var/private" ]; then
            if ! mv "$APP_DIR/var/private" "$STAGING/failed-private"; then
                echo "Reprise manuelle nécessaire ; fichiers conservés dans $STAGING." >&2
                exit 1
            fi
        fi
        if [ "$HAD_PRIVATE" -eq 1 ] && ! mv "$STAGING/previous-private" "$APP_DIR/var/private"; then
            echo "Reprise manuelle nécessaire ; fichiers conservés dans $STAGING." >&2
            exit 1
        fi
    fi
    if [ -n "$STAGING" ]; then rm -rf -- "$STAGING"; fi
    exit "$status"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

if [ "$DATABASE_ONLY" -eq 0 ]; then
    # Extraire et contrôler toute l'archive avant de toucher aux données en place.
    # Le répertoire temporaire reste sur le même système de fichiers que var/private.
    mkdir -p "$APP_DIR/var"
    [ ! -L "$APP_DIR/var/private" ] || { echo "var/private ne doit pas être un lien symbolique." >&2; exit 1; }
    [ ! -e "$APP_DIR/var/private" ] || [ -d "$APP_DIR/var/private" ] || { echo "var/private doit être un dossier." >&2; exit 1; }
    STAGING=$(mktemp -d "$APP_DIR/var/.restore-XXXXXXXX")
    tar -tzf "$ARCHIVE" > "$STAGING/members"
    while IFS= read -r member; do
        case "$member" in
            /*|../*|*/../*|*/..|..) echo "Chemin interdit dans la sauvegarde : $member" >&2; exit 1 ;;
            .|./|var/|var/private|var/private/|var/private/*) ;;
            *) echo "Contenu inattendu dans la sauvegarde : $member" >&2; exit 1 ;;
        esac
    done < "$STAGING/members"
    # Les sauvegardes du stockage applicatif ne contiennent que dossiers et fichiers.
    tar -tvzf "$ARCHIVE" > "$STAGING/details"
    if ! awk 'substr($0, 1, 1) != "d" && substr($0, 1, 1) != "-" { exit 1 }' "$STAGING/details"; then
        echo "Les liens et fichiers spéciaux ne sont pas acceptés dans la sauvegarde." >&2
        exit 1
    fi
    mkdir "$STAGING/extracted"
    tar -xzf "$ARCHIVE" -C "$STAGING/extracted" --no-same-owner --no-same-permissions
    # Les anciennes sauvegardes d'un stockage absent contiennent seulement ./.
    mkdir -p "$STAGING/extracted/var/private"

    echo "Remplacement des fichiers privés…"
    if [ -d "$APP_DIR/var/private" ]; then
        mv "$APP_DIR/var/private" "$STAGING/previous-private"
        HAD_PRIVATE=1
    fi
    FILES_REPLACED=1
    mv "$STAGING/extracted/var/private" "$APP_DIR/var/private"
fi

echo "Restauration de la base…"
"$pg_restore_bin" --dbname="$PG_URL" --clean --if-exists --no-owner --no-privileges --single-transaction "$DUMP"
DATABASE_RESTORED=1

echo "Vidage du cache…"
"$PHP_BIN" bin/console cache:clear --no-warmup

echo "Restauration terminée. Vérifie la connexion, les annonces et les documents privés."
