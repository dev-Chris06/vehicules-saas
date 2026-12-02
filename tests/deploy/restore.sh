#!/usr/bin/env bash
# Régressions isolées du script de restauration ; aucune donnée du projet n'est utilisée.
set -euo pipefail

ROOT=$(CDPATH='' cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd)
WORK=$(mktemp -d "${TMPDIR:-/tmp}/vehicules-restore-test-XXXXXXXX")
trap 'rm -rf -- "$WORK"' EXIT
CASE_DIR="$WORK/project"
STAMP=20261202T000000Z
COUNT=0

fail() { echo "ÉCHEC : $*" >&2; exit 1; }
pass() { COUNT=$((COUNT + 1)); echo "OK : $*"; }
fixture() {
    rm -rf -- "$CASE_DIR"
    mkdir -p "$CASE_DIR/deploy" "$CASE_DIR/bin" "$CASE_DIR/var/private" "$CASE_DIR/var/backups" "$CASE_DIR/snapshot/var/private"
    cp "$ROOT/deploy/restore.sh" "$CASE_DIR/deploy/restore.sh"
    cp "$ROOT/deploy/backup.sh" "$CASE_DIR/deploy/backup.sh"
    printf 'sauvegarde\n' > "$CASE_DIR/snapshot/var/private/document.txt"
    printf 'modification\n' > "$CASE_DIR/var/private/document.txt"
    printf 'ajout ultérieur\n' > "$CASE_DIR/var/private/.apres.txt"
    printf 'dump simulé\n' > "$CASE_DIR/var/backups/database-$STAMP.dump"
    cat > "$CASE_DIR/bin/pg_restore" <<'SH'
#!/usr/bin/env bash
printf '%s\n' "$@" > "$RESTORE_TEST_LOG"
exit "${RESTORE_TEST_PG_FAIL:-0}"
SH
    printf '#!/usr/bin/env bash\nexit "${RESTORE_TEST_PHP_FAIL:-0}"\n' > "$CASE_DIR/bin/php"
    chmod +x "$CASE_DIR/bin/pg_restore" "$CASE_DIR/bin/php"
    archive
}
manifest() {
    (cd "$CASE_DIR/var/backups" && sha256sum "database-$STAMP.dump" "private-$STAMP.tar.gz" > "manifest-$STAMP.sha256")
}
archive() {
    tar -czf "$CASE_DIR/var/backups/private-$STAMP.tar.gz" -C "$CASE_DIR/snapshot" var/private
    manifest
}
restore() {
    DATABASE_URL=postgresql://demo:demo@localhost/restore_test \
    PG_BIN="$CASE_DIR/bin" PHP_BIN="$CASE_DIR/bin/php" \
    RESTORE_TEST_LOG="$CASE_DIR/pg.log" \
        bash "$CASE_DIR/deploy/restore.sh" "$@" "$STAMP" > "$CASE_DIR/output.log" 2>&1
}
unchanged() {
    [ "$(cat "$CASE_DIR/var/private/document.txt")" = modification ] || fail 'fichier courant modifié'
    [ -f "$CASE_DIR/var/private/.apres.txt" ] || fail 'fichier courant supprimé'
}

fixture
restore --yes
[ "$(cat "$CASE_DIR/var/private/document.txt")" = sauvegarde ] || fail 'fichier non restauré'
[ ! -e "$CASE_DIR/var/private/.apres.txt" ] || fail 'fichier ajouté après la sauvegarde conservé'
grep -qx -- --single-transaction "$CASE_DIR/pg.log" || fail 'transaction PostgreSQL absente'
pass 'remplacement exact, y compris les fichiers cachés'

fixture
mkdir "$CASE_DIR/empty"
tar -czf "$CASE_DIR/var/backups/private-$STAMP.tar.gz" -C "$CASE_DIR/empty" .
manifest
restore --yes
[ -d "$CASE_DIR/var/private" ] && [ -z "$(ls -A "$CASE_DIR/var/private")" ] || fail 'ancienne sauvegarde vide non restaurée'
pass 'ancienne sauvegarde sans fichiers privés'

fixture
rm -rf "$CASE_DIR/var/private"
restore --yes
[ -f "$CASE_DIR/var/private/document.txt" ] || fail 'stockage absent non créé'
pass 'restauration sans dossier privé existant'

fixture
printf 'altération\n' >> "$CASE_DIR/var/backups/private-$STAMP.tar.gz"
if restore --yes; then fail 'empreinte invalide acceptée'; fi
unchanged
[ ! -f "$CASE_DIR/pg.log" ] || fail 'base touchée malgré une empreinte invalide'
pass 'empreinte invalide refusée avant toute écriture'

fixture
printf 'pas une archive\n' > "$CASE_DIR/var/backups/private-$STAMP.tar.gz"
manifest
if restore --yes; then fail 'archive illisible acceptée'; fi
unchanged
[ ! -f "$CASE_DIR/pg.log" ] || fail 'base touchée malgré une archive illisible'
pass 'archive illisible refusée avant toute écriture'

fixture
printf 'contenu inattendu\n' > "$CASE_DIR/snapshot/autre.txt"
tar -czf "$CASE_DIR/var/backups/private-$STAMP.tar.gz" -C "$CASE_DIR/snapshot" autre.txt
manifest
if restore --yes; then fail 'archive hors stockage acceptée'; fi
unchanged
[ ! -f "$CASE_DIR/pg.log" ] || fail 'base touchée malgré un contenu inattendu'
pass 'contenu extérieur au stockage refusé'

fixture
ln -s /tmp "$CASE_DIR/snapshot/var/private/lien"
archive
if restore --yes; then fail 'lien symbolique accepté'; fi
unchanged
[ ! -f "$CASE_DIR/pg.log" ] || fail 'base touchée malgré un lien symbolique'
pass 'liens symboliques refusés'

fixture
if RESTORE_TEST_PG_FAIL=1 restore --yes; then fail 'échec PostgreSQL ignoré'; fi
unchanged
pass 'anciens fichiers remis en place après échec PostgreSQL'

fixture
rm -rf "$CASE_DIR/var/private"
if RESTORE_TEST_PG_FAIL=1 restore --yes; then fail 'échec PostgreSQL ignoré'; fi
[ ! -e "$CASE_DIR/var/private" ] || fail 'stockage créé malgré un échec PostgreSQL'
pass 'absence initiale de stockage préservée après échec'

fixture
restore --yes --database-only
unchanged
pass 'option database-only sans modification des fichiers'

fixture
if RESTORE_TEST_PHP_FAIL=1 restore --yes; then fail 'échec de vidage du cache ignoré'; fi
[ "$(cat "$CASE_DIR/var/private/document.txt")" = sauvegarde ] || fail 'fichiers restaurés annulés après validation de la base'
[ ! -e "$CASE_DIR/var/private/.apres.txt" ] || fail 'anciens fichiers réintroduits après validation de la base'
pass 'données restaurées conservées si le vidage du cache échoue'

fixture
if printf 'NON\n' | restore; then fail 'annulation ignorée'; fi
unchanged
[ ! -f "$CASE_DIR/pg.log" ] || fail 'base touchée après annulation'
pass 'annulation sans modification'

if [ -n "${RESTORE_TEST_DATABASE_URL:-}" ]; then
    # L'appelant fournit une base de test dédiée et vide, jamais la base applicative.
    [[ "$RESTORE_TEST_DATABASE_URL" =~ /[a-zA-Z0-9_]+_restore_test$ ]] || fail 'URL de base de test dédiée attendue'
    fixture
    psql "$RESTORE_TEST_DATABASE_URL" -v ON_ERROR_STOP=1 -c "CREATE TABLE restore_probe (id integer PRIMARY KEY, value text); INSERT INTO restore_probe VALUES (1, 'sauvegarde');" > /dev/null
    cp "$CASE_DIR/snapshot/var/private/document.txt" "$CASE_DIR/var/private/document.txt"
    rm "$CASE_DIR/var/private/.apres.txt" "$CASE_DIR"/var/backups/*
    DATABASE_URL="$RESTORE_TEST_DATABASE_URL" RETENTION_DAYS=0 \
        bash "$CASE_DIR/deploy/backup.sh" > "$CASE_DIR/backup.log" 2>&1
    for dump in "$CASE_DIR"/var/backups/database-*.dump; do
        STAMP=${dump##*/database-}
        STAMP=${STAMP%.dump}
    done
    psql "$RESTORE_TEST_DATABASE_URL" -v ON_ERROR_STOP=1 -c "UPDATE restore_probe SET value = 'modification';" > /dev/null
    printf 'modification\n' > "$CASE_DIR/var/private/document.txt"
    printf 'ajout ultérieur\n' > "$CASE_DIR/var/private/.apres.txt"
    DATABASE_URL="$RESTORE_TEST_DATABASE_URL" PHP_BIN="$CASE_DIR/bin/php" \
        bash "$CASE_DIR/deploy/restore.sh" --yes "$STAMP" > "$CASE_DIR/output.log" 2>&1
    [ "$(psql "$RESTORE_TEST_DATABASE_URL" -Atc 'SELECT value FROM restore_probe WHERE id = 1')" = sauvegarde ] || fail 'données PostgreSQL non restaurées'
    [ ! -e "$CASE_DIR/var/private/.apres.txt" ] || fail 'fichier supplémentaire conservé'
    pass 'cycle réel de sauvegarde et restauration de la base et des fichiers'

    # Provoquer une erreur SQL après une première suppression réussie dans la transaction.
    psql "$RESTORE_TEST_DATABASE_URL" -v ON_ERROR_STOP=1 -c "UPDATE restore_probe SET value = 'modification'; CREATE VIEW restore_dependency AS SELECT * FROM restore_probe;" > /dev/null
    printf 'modification\n' > "$CASE_DIR/var/private/document.txt"
    printf 'ajout ultérieur\n' > "$CASE_DIR/var/private/.apres.txt"
    if DATABASE_URL="$RESTORE_TEST_DATABASE_URL" PHP_BIN="$CASE_DIR/bin/php" \
        bash "$CASE_DIR/deploy/restore.sh" --yes "$STAMP" > "$CASE_DIR/output.log" 2>&1; then fail 'échec SQL attendu absent'; fi
    [ "$(psql "$RESTORE_TEST_DATABASE_URL" -Atc 'SELECT value FROM restore_probe WHERE id = 1')" = modification ] || fail 'base partiellement restaurée malgré échec'
    [ "$(psql "$RESTORE_TEST_DATABASE_URL" -Atc 'SELECT count(*) FROM pg_constraint WHERE conrelid = '\''restore_probe'\''::regclass AND contype = '\''p'\''')" = 1 ] || fail 'clé primaire supprimée malgré annulation SQL'
    unchanged
    pass 'échec SQL réel : transaction annulée et anciens fichiers remis en place'
fi

echo "$COUNT scénarios de restauration réussis."
