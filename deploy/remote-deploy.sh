#!/usr/bin/env bash
# ─────────────────────────────────────────────────────────────────────────────
# Déploiement côté serveur LWS — lancé par GitHub Actions après l'envoi des fichiers.
#
#   bash deploy/remote-deploy.sh /chemin/vers/l/application
#
# Étapes : contrôle du .env → sauvegarde complète de la base → maintenance →
#          migrations (uniquement celles en attente) → caches de production → remise en ligne.
# Les données ne sont jamais supprimées : les migrations du projet ne font qu'ajouter
# des tables / colonnes. En cas d'erreur, le site est remis en ligne et la sauvegarde
# prise juste avant permet de revenir en arrière.
#
# Variables facultatives :
#   PHP_BIN       binaire PHP 8.2+ en ligne de commande (défaut : php)
#   BACKUP_DIR    dossier des sauvegardes (défaut : ~/backups/dashboard-endure-net)
#   KEEP_BACKUPS  nombre de sauvegardes conservées (défaut : 20)
#   SKIP_BACKUP=1 déployer sans sauvegarde (déconseillé)
# ─────────────────────────────────────────────────────────────────────────────
set -euo pipefail

APP_DIR="${1:-$(cd "$(dirname "$0")/.." && pwd)}"
PHP="${PHP_BIN:-php}"
BACKUP_DIR="${BACKUP_DIR:-$HOME/backups/dashboard-endure-net}"
KEEP="${KEEP_BACKUPS:-20}"
STAMP="$(date +%Y%m%d-%H%M%S)"

cd "$APP_DIR"
log() { printf '\n\033[1;34m▶ %s\033[0m\n' "$*"; }

# ── 1. Contrôles ────────────────────────────────────────────────────────────
log "Contrôles ($APP_DIR, $("$PHP" -r 'echo PHP_VERSION;'))"
"$PHP" -r 'exit(version_compare(PHP_VERSION, "8.2.0", ">=") ? 0 : 1);' \
    || { echo "PHP 8.2 minimum requis en ligne de commande : définissez PHP_BIN (secret LWS_PHP_BIN)."; exit 1; }
[ -f .env ] || { echo "Fichier .env absent dans $APP_DIR : déploiement arrêté."; exit 1; }

env_get() { grep -E "^$1=" .env | tail -n 1 | cut -d= -f2- | sed -e 's/^"\(.*\)"$/\1/' -e "s/^'\(.*\)'$/\1/"; }

# Clés présentes dans .env.example mais absentes du .env du serveur (nouvelles fonctionnalités)
# (pas de « <(…) » : /dev/fd est absent sur l'hébergement LWS)
missing=$(grep -oE '^[A-Z0-9_]+=' .env.example | sort -u | while read -r k; do
    grep -q "^$k" .env || printf '%s ' "${k%=}"
done)
[ -z "$missing" ] || echo "⚠ Clés absentes du .env du serveur (à compléter si la fonctionnalité est utilisée) : $missing"

# ── 2. Sauvegarde de la base ─────────────────────────────────────────────────
if [ "${SKIP_BACKUP:-0}" != "1" ]; then
    log "Sauvegarde de la base"
    command -v mysqldump >/dev/null || { echo "mysqldump introuvable : impossible de sauvegarder (SKIP_BACKUP=1 pour forcer)."; exit 1; }
    mkdir -p "$BACKUP_DIR" && chmod 700 "$BACKUP_DIR"
    db="$(env_get DB_DATABASE)"; port="$(env_get DB_PORT || true)"
    file="$BACKUP_DIR/$db-$STAMP.sql.gz"
    MYSQL_PWD="$(env_get DB_PASSWORD || true)" mysqldump --single-transaction --quick --no-tablespaces --routines \
        -h "$(env_get DB_HOST)" -P "${port:-3306}" -u "$(env_get DB_USERNAME)" "$db" \
        | gzip > "$file"
    [ -s "$file" ] || { echo "Sauvegarde vide : déploiement arrêté."; exit 1; }
    echo "Sauvegarde : $file ($(du -h "$file" | cut -f1))"
    # Rotation : on garde les $KEEP plus récentes
    ls -1t "$BACKUP_DIR"/*.sql.gz 2>/dev/null | tail -n +"$((KEEP + 1))" | xargs -r rm -f --
fi

# ── 3. Maintenance + migrations ──────────────────────────────────────────────
log "Mise en maintenance"
"$PHP" artisan down --retry=30 || true
trap 'echo "✖ Échec du déploiement : remise en ligne. Sauvegarde : ${file:-aucune}"; "$PHP" artisan up || true' ERR

log "Migrations en attente"
"$PHP" artisan migrate:status --pending 2>/dev/null || "$PHP" artisan migrate:status
"$PHP" artisan migrate --force

# ── 4. Caches de production ──────────────────────────────────────────────────
log "Caches (configuration, routes, vues, événements)"
"$PHP" artisan config:cache
"$PHP" artisan route:cache
"$PHP" artisan view:cache
"$PHP" artisan event:cache
[ -e public/storage ] || "$PHP" artisan storage:link || true

# ── 5. Remise en ligne ───────────────────────────────────────────────────────
log "Remise en ligne"
"$PHP" artisan up
trap - ERR
echo "✔ Déploiement terminé ($STAMP)"
