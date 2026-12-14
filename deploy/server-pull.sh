#!/usr/bin/env bash
# ─────────────────────────────────────────────────────────────────────────────
# Déploiement « tiré » par le serveur LWS (le SSH de LWS n'est pas joignable depuis GitHub).
#
# Lancé par une tâche cron (toutes les 5 minutes) :
#   1. demande à GitHub la dernière version publiée (Release « deploy-N », créée seulement
#      si les tests sont passés) ;
#   2. si elle est nouvelle : téléchargement, contrôle de la somme SHA-256, maintenance,
#      copie des fichiers (sans rien supprimer, sans toucher .env ni storage/,
#      sans écraser les fichiers de config/ déjà présents),
#      puis deploy/remote-deploy.sh (sauvegarde de la base, migrations, caches, remise en ligne) ;
#   3. contrôle que le site répond.
# S'il n'y a rien de nouveau, le script ne fait rien et n'écrit rien.
#
# Usage :
#   bash server-pull.sh            installe la dernière version si elle est nouvelle
#   bash server-pull.sh --status   affiche la version installée et la dernière publiée
#   bash server-pull.sh --force    réinstalle la dernière version (même déjà installée ou en échec)
#
# Configuration : ~/.deploy-endure/config (chmod 600), voir deploy/DEPLOIEMENT.md :
#   GITHUB_TOKEN=…            jeton GitHub en lecture seule sur le dépôt
#   GITHUB_REPO=propriétaire/dépôt
#   APP_DIR=/home/…/endure-project
#   PHP_BIN=/chemin/vers/php  (PHP 8.2+, chemin complet : la tâche cron a un PATH minimal)
#   APP_URL=https://…         (facultatif : contrôle final)
# ─────────────────────────────────────────────────────────────────────────────
set -euo pipefail
export PATH="${PATH:+$PATH:}/usr/local/bin:/usr/bin:/bin"

CONF="${DEPLOY_CONF:-$HOME/.deploy-endure/config}"
STATE="$(dirname "$CONF")"
LOG="$STATE/deploy.log"
MODE="${1:-}"

[ -f "$CONF" ] || { echo "Configuration absente : $CONF (voir deploy/DEPLOIEMENT.md)"; exit 1; }
# shellcheck disable=SC1090
. "$CONF"
: "${GITHUB_TOKEN:?GITHUB_TOKEN manquant dans $CONF}"
: "${GITHUB_REPO:?GITHUB_REPO manquant dans $CONF}"
: "${APP_DIR:?APP_DIR manquant dans $CONF}"
PHP="${PHP_BIN:-php}"
export PHP_BIN="$PHP"

# Journal : dans le fichier quand on est lancé par cron, à l'écran sinon
if [ ! -t 1 ] && [ "$MODE" != "--status" ]; then
    [ ! -f "$LOG" ] || [ "$(wc -c < "$LOG")" -lt 5000000 ] || mv -f "$LOG" "$LOG.1"
    exec >>"$LOG" 2>&1
fi

log() { printf '[%s] %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$*"; }
api() {
    curl -fsS --retry 2 --max-time 300 \
        -H "Authorization: Bearer $GITHUB_TOKEN" -H "X-GitHub-Api-Version: 2022-11-28" "$@"
}

# ── Dernière version publiée ─────────────────────────────────────────────────
json="$(api -H 'Accept: application/vnd.github+json' "https://api.github.com/repos/$GITHUB_REPO/releases/latest")" \
    || { log "GitHub injoignable ou jeton refusé (dépôt $GITHUB_REPO)."; exit 1; }
# Pas de « < <(…) » : /dev/fd est absent sur l'hébergement LWS
parsed="$(printf '%s' "$json" | "$PHP" -r '
    $r = json_decode(stream_get_contents(STDIN), true) ?: [];
    $ids = [];
    foreach ($r["assets"] ?? [] as $a) { $ids[$a["name"]] = $a["id"]; }
    echo ($r["tag_name"] ?? "-"), " ", ($ids["release.tar.gz"] ?? "-"), " ", ($ids["release.tar.gz.sha256"] ?? "-");')" \
    || { log "Réponse de GitHub illisible (PHP : $PHP)."; exit 1; }
# shellcheck disable=SC2086
set -- $parsed
TAG="${1:--}"; TAR_ID="${2:--}"; SHA_ID="${3:--}"

CURRENT="$(cat "$STATE/current" 2>/dev/null || echo aucune)"
FAILED="$(cat "$STATE/failed" 2>/dev/null || true)"

if [ "$MODE" = "--status" ]; then
    echo "Installée : $CURRENT"
    echo "Publiée   : $TAG"
    [ -z "$FAILED" ] || echo "En échec  : $FAILED (relancer avec --force après correction)"
    exit 0
fi

case "$TAG" in deploy-*) ;; *) log "Aucune version « deploy-N » publiée."; exit 0 ;; esac
[ "$TAR_ID" != "-" ] && [ "$SHA_ID" != "-" ] || { log "$TAG : fichiers de la version incomplets."; exit 1; }
if [ "$MODE" != "--force" ]; then
    [ "$TAG" != "$CURRENT" ] || exit 0        # déjà installée : rien à faire, rien à écrire
    [ "$TAG" != "$FAILED" ]  || exit 0        # déjà tentée sans succès : on ne réessaie pas en boucle
fi

# ── Verrou (une seule installation à la fois) ───────────────────────────────
LOCK="$STATE/lock"
if ! mkdir "$LOCK" 2>/dev/null; then
    if [ -n "$(find "$LOCK" -maxdepth 0 -mmin +60 2>/dev/null)" ]; then rmdir "$LOCK"; mkdir "$LOCK"
    else exit 0; fi
fi
WORK="$STATE/work"
cleanup() { rm -rf "$WORK"; rmdir "$LOCK" 2>/dev/null || true; }
trap cleanup EXIT

MAINT=0
fail() {
    log "✖ $TAG : $*"
    echo "$TAG" > "$STATE/failed"
    # Si ce script a mis le site en maintenance, on le remet en ligne
    if [ "$MAINT" = "1" ]; then
        if (cd "$APP_DIR" && "$PHP" artisan up); then log "Site remis en ligne"
        else log "⚠ Remise en ligne impossible : lancer « php artisan up » dans $APP_DIR"; fi
    fi
    exit 1
}

log "══ Installation de $TAG (installée jusqu'ici : $CURRENT)"

# ── Téléchargement et contrôle ───────────────────────────────────────────────
rm -rf "$WORK"; mkdir -p "$WORK/src"
api -L -H 'Accept: application/octet-stream' -o "$WORK/release.tar.gz" \
    "https://api.github.com/repos/$GITHUB_REPO/releases/assets/$TAR_ID" || fail "téléchargement impossible"
expected="$(api -L -H 'Accept: application/octet-stream' \
    "https://api.github.com/repos/$GITHUB_REPO/releases/assets/$SHA_ID" | tr -d '[:space:]')" || fail "somme de contrôle introuvable"
actual="$(sha256sum "$WORK/release.tar.gz" | cut -d' ' -f1)"
[ "$expected" = "$actual" ] || fail "somme de contrôle différente (archive corrompue)"
tar -xzf "$WORK/release.tar.gz" -C "$WORK/src" || fail "archive illisible"
[ -f "$WORK/src/artisan" ] && [ -f "$WORK/src/vendor/autoload.php" ] || fail "archive incomplète"
log "Archive vérifiée ($(du -h "$WORK/release.tar.gz" | cut -f1), $(cat "$WORK/src/RELEASE" 2>/dev/null))"

# ── Copie des fichiers (site en maintenance) ─────────────────────────────────
cd "$APP_DIR"
"$PHP" artisan down --retry=30 || true
MAINT=1
rsync -rlt --chmod=Du=rwx,Dgo=rx,Fu=rw,Fgo=r \
    --exclude='/.env' --exclude='/storage/' --exclude='/bootstrap/cache/*.php' --exclude='/public/storage' \
    --exclude='/config/' \
    "$WORK/src/" "$APP_DIR/" \
    || fail "copie des fichiers interrompue"
# config/ : réglages propres au serveur, jamais écrasés ; seuls les fichiers absents sont ajoutés
rsync -rlt --ignore-existing --chmod=Du=rwx,Dgo=rx,Fu=rw,Fgo=r \
    "$WORK/src/config/" "$APP_DIR/config/" \
    || fail "copie des fichiers de configuration interrompue"
# Liste des paquets en cache : à régénérer pour la nouvelle installation (vendor sans paquets de développement),
# sinon Laravel cherche des paquets absents (ex. « Laravel\Pail\PailServiceProvider not found »)
rm -f "$APP_DIR/bootstrap/cache/packages.php" "$APP_DIR/bootstrap/cache/services.php"
log "Fichiers copiés"

# ── Sauvegarde, migrations, caches, remise en ligne ──────────────────────────
bash "$APP_DIR/deploy/remote-deploy.sh" "$APP_DIR" || fail "voir les messages ci-dessus"

# ── Contrôle du site ─────────────────────────────────────────────────────────
if [ -n "${APP_URL:-}" ]; then
    code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 30 "${APP_URL%/}/login" || true)"
    [ "$code" = "200" ] && log "Site en ligne : ${APP_URL%/}/login → $code" \
                        || log "⚠ ${APP_URL%/}/login répond $code : à vérifier"
fi

echo "$TAG" > "$STATE/current"
rm -f "$STATE/failed"
log "✔ $TAG installée"
