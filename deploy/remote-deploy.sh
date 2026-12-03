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

# Clés présentes dans .env.example mais absentes du .env du serveur (nouvelles fonctionnalités)
# (pas de « <(…) » : /dev/fd est absent sur l'hébergement LWS)
missing=$(grep -oE '^[A-Z0-9_]+=' .env.example | sort -u | while read -r k; do
    grep -q "^$k" .env || printf '%s ' "${k%=}"
done)
[ -z "$missing" ] || echo "⚠ Clés absentes du .env du serveur (à compléter si la fonctionnalité est utilisée) : $missing"

# ── 2. Base de données : identifiants et cohérence .env / cache ─────────────
# Identifiants lus par Laravel lui-même, indépendamment de la mise en forme du .env
# (espaces, guillemets, fins de ligne Windows…). Valeurs encodées en base64.
laravel_db() {
    "$PHP" -r '
        error_reporting(E_ALL & ~E_DEPRECATED);
        require "vendor/autoload.php";
        $app = require "bootstrap/app.php";
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        // Configuration effective de la connexion (DB_URL, s il est défini, déjà fusionné)
        $c = $app["db"]->connection()->getConfig();
        foreach (["host", "port", "database", "username", "password", "unix_socket"] as $k) {
            echo $k, " ", base64_encode((string) ($c[$k] ?? "")), "\n";
        }'
}
db_get()  { printf '%s\n' "$1" | awk -v k="$2" '$1 == k { print $2 }' | base64 -d; }
db_desc() {
    local where pwd
    where="$(db_get "$1" unix_socket)"; where="${where:+socket $where}"; where="${where:-$(db_get "$1" host):$(db_get "$1" port)}"
    pwd="$(db_get "$1" password)"; pwd="${pwd:+défini}"
    echo "base « $(db_get "$1" database) » sur $where, utilisateur « $(db_get "$1" username) », mot de passe ${pwd:-VIDE}"
}

# conf     : configuration utilisée actuellement par le site (cache de configuration s'il existe)
# conf_env : configuration que donnera le .env une fois les caches reconstruits (étape 4)
conf="$(laravel_db)" || { echo "Configuration de la base illisible par Laravel : déploiement arrêté."; exit 1; }
conf_env="$(APP_CONFIG_CACHE="storage/framework/no-config-cache.php" laravel_db)" \
    || { echo "Configuration du .env illisible par Laravel : déploiement arrêté."; exit 1; }
if [ "$conf" != "$conf_env" ]; then
    echo "✖ Le .env du serveur ne donne pas la même base que celle utilisée par le site (cache de configuration) :"
    echo "    site actuel : $(db_desc "$conf")"
    echo "    .env        : $(db_desc "$conf_env")"
    echo "  Reconstruire les caches casserait le site : corriger les lignes DB_* du .env, puis relancer. Rien n'a été modifié."
    exit 1
fi
db="$(db_get "$conf" database)"; port="$(db_get "$conf" port)"
[ -n "$db" ] && [ -n "$(db_get "$conf" username)" ] || { echo "Base ou utilisateur non défini dans la configuration Laravel : déploiement arrêté."; exit 1; }
echo "Base : $(db_desc "$conf")"

# ── Sauvegarde de la base ────────────────────────────────────────────────────
if [ "${SKIP_BACKUP:-0}" != "1" ]; then
    log "Sauvegarde de la base"
    command -v mysqldump >/dev/null || { echo "mysqldump introuvable : impossible de sauvegarder (SKIP_BACKUP=1 pour forcer)."; exit 1; }
    mkdir -p "$BACKUP_DIR" && chmod 700 "$BACKUP_DIR"
    file="$BACKUP_DIR/$db-$STAMP.sql.gz"
    sock="$(db_get "$conf" unix_socket)"
    if [ -n "$sock" ]; then where=(-S "$sock"); else where=(-h "$(db_get "$conf" host)" -P "${port:-3306}"); fi
    MYSQL_PWD="$(db_get "$conf" password)" mysqldump --single-transaction --quick --no-tablespaces --routines \
        "${where[@]}" -u "$(db_get "$conf" username)" "$db" \
        | gzip > "$file" || { rm -f "$file"; echo "Échec de la sauvegarde : déploiement arrêté (rien n'a été modifié dans la base)."; exit 1; }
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
