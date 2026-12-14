# Déploiement automatique sur LWS (CI/CD)

Le SSH de LWS n'est pas joignable depuis GitHub (filtrage par adresse IP). Le déploiement est donc
**tiré par le serveur** :

1. À chaque `push` sur `main`, GitHub Actions ([.github/workflows/deploy.yml](../.github/workflows/deploy.yml))
   lance les **tests**. Seulement s'ils passent, il publie une version prête à installer
   (Release GitHub `deploy-N` : code + `vendor`, sans `.env` ni `storage/`).
2. Sur le serveur, une **tâche cron** lance [deploy/server-pull.sh](server-pull.sh) toutes les 5 minutes.
   S'il y a une nouvelle version : téléchargement, contrôle SHA-256, maintenance, copie des fichiers,
   puis [deploy/remote-deploy.sh](remote-deploy.sh) : **sauvegarde complète de la base** → migrations en
   attente → caches → remise en ligne → contrôle de `APP_URL/login`.
3. Sinon, il ne fait rien.

Ce qui n'est **jamais** envoyé ni écrasé sur le serveur : `.env`, `storage/` (journaux, sessions, fichiers),
les caches générés sur le serveur, les fichiers de `config/` déjà présents (seuls les nouveaux fichiers de
configuration sont ajoutés). Aucun fichier du serveur n'est supprimé. Les migrations ne font qu'ajouter
des tables ou des colonnes. Une version en échec n'est pas retentée en boucle.

Valeurs pour ce serveur : utilisateur `cp2164318p43`, application dans
`/home/cp2164318p43/public_html/endure-project`.

---

## 1. Préparation (une seule fois)

### 1.1 Jeton GitHub en lecture seule

<https://github.com/settings/personal-access-tokens/new> (jeton *fine-grained*) :

- **Token name** : `LWS endure-project (lecture)`
- **Expiration** : 1 an (noter la date : il faudra le renouveler, voir § 4)
- **Repository access** : *Only select repositories* → `project-endure-net-dashboard`
- **Permissions → Repository permissions → Contents** : *Read-only* (rien d'autre)

**Generate token** → copier la valeur `github_pat_…` (elle ne sera plus affichée).

### 1.2 Configuration sur le serveur (terminal SSH du panneau LWS)

```bash
which php && php -v            # chemin complet de PHP 8.2 → PHP_BIN ci-dessous
mkdir -p ~/.deploy-endure && chmod 700 ~/.deploy-endure
nano ~/.deploy-endure/config
```

Contenu du fichier (remplacer les valeurs) :

```
GITHUB_TOKEN=github_pat_xxxxxxxxxxxxxxxx
GITHUB_REPO=FrancoDebord/project-endure-net-dashboard
APP_DIR=/home/cp2164318p43/public_html/endure-project
PHP_BIN=/usr/local/bin/php
APP_URL=https://adresse-du-dashboard
```

```bash
chmod 600 ~/.deploy-endure/config
```

### 1.3 Sécurité (une fois)

- Depuis votre poste : `curl -s -o /dev/null -w "%{http_code}\n" https://adresse-du-dashboard/.env`
  doit répondre **403 ou 404** (si 200 : le `.env` est public, corriger la racine du site avant tout).
- Sur le serveur :
  ```bash
  cd ~/public_html/endure-project
  chmod 600 .env
  find . -path ./vendor -prune -o -perm -o+w -exec chmod o-w {} +
  ```

---

## 2. Premier déploiement et transfert des tirages Cohorte B

Les tirages Cohorte B (tables `cb_selection_plans`, `cb_selection_draws`, `cb_selected_households`)
n'existent qu'en local. Ils sont recopiés **une seule fois**, à l'identique (mêmes identifiants, mêmes graines).
Les autres données (AE, comptes…) sont déjà en ligne et ne sont pas touchées.

> ⚠ À partir de l'export (étape 1), ne plus faire de tirage, complément, libération ni remplacement en local :
> ces actions se font désormais sur le site en ligne.

1. **Export en local** (lecture seule) :
   ```bash
   php artisan cb:selection-export
   # → storage/app/cb-selection-export.json (non versionné)
   ```
2. **Pousser le code sur `main`** → onglet *Actions* du dépôt : les tests passent, puis la version
   `deploy-1` apparaît dans *Releases*.
3. **Première installation, à la main** (terminal du serveur) — le script n'est pas encore sur le serveur,
   on le télécharge une fois :
   ```bash
   . ~/.deploy-endure/config
   curl -fsSL -H "Authorization: Bearer $GITHUB_TOKEN" -H "Accept: application/vnd.github.raw" \
     "https://api.github.com/repos/$GITHUB_REPO/contents/deploy/server-pull.sh" -o ~/.deploy-endure/server-pull.sh
   bash ~/.deploy-endure/server-pull.sh
   ```
   Le déroulé s'affiche : sauvegarde de la base (`~/backups/dashboard-endure-net/`), migrations
   (création des tables Cohorte B, vides), caches, remise en ligne. Doit finir par `✔ deploy-1 installée`.
4. **Tâche cron** — panneau LWS → *Tâches Cron* → toutes les 5 minutes (`*/5 * * * *`), commande :
   ```
   /bin/bash /home/cp2164318p43/public_html/endure-project/deploy/server-pull.sh
   ```
5. **Envoyer le fichier d'export** : panneau LWS → *Gestionnaire de fichiers* →
   `public_html/endure-project/storage/app/` → *Charger* → `storage/app/cb-selection-export.json` du poste local.
6. **Importer** (terminal du serveur) — d'abord à blanc, puis pour de vrai :
   ```bash
   cd ~/public_html/endure-project
   php artisan cb:selection-import storage/app/cb-selection-export.json --dry-run
   php artisan cb:selection-import storage/app/cb-selection-export.json
   rm storage/app/cb-selection-export.json
   ```
   L'import refuse d'écrire si une des tables contient déjà des lignes, vérifie la somme de contrôle du fichier,
   et rattache les auteurs des tirages aux comptes en ligne par leur e-mail.
7. **Vérifier** sur le site : page *Sélection Cohorte B* → mêmes ménages, même ordre, journal des tirages
   « ✓ identique » au rejeu.

---

## 3. Ensuite, au quotidien

```bash
git add … && git commit -m "…" && git push origin main
```

- Tests : onglet *Actions* du dépôt. Un échec bloque la publication : rien n'arrive sur le serveur.
- Mise en ligne : dans les 5 minutes qui suivent la fin des tests.
- Suivi sur le serveur :
  ```bash
  bash ~/public_html/endure-project/deploy/server-pull.sh --status   # version installée / publiée
  tail -n 40 ~/.deploy-endure/deploy.log                             # journal des installations
  ```
- Une version **en échec** n'est pas retentée automatiquement (le site est remis en ligne, la sauvegarde
  est gardée). Corriger puis pousser une nouvelle version, ou relancer :
  `bash ~/public_html/endure-project/deploy/server-pull.sh --force`.
- Lancement manuel des tests + publication : *Actions → Tests et déploiement LWS → Run workflow*.

## 4. Renouveler le jeton GitHub

Avant son expiration (sinon le journal affiche « jeton refusé ») : régénérer le jeton sur
<https://github.com/settings/personal-access-tokens> puis remplacer `GITHUB_TOKEN` dans `~/.deploy-endure/config`.

## 5. Retour arrière

- **Code** : `git revert <commit>` puis `git push` → nouvelle version testée, installée automatiquement.
- **Base** : sauvegardes dans `~/backups/dashboard-endure-net/` (20 dernières conservées) :
  ```bash
  gunzip < ~/backups/dashboard-endure-net/BASE-AAAAMMJJ-HHMMSS.sql.gz | mysql -h HOTE -u UTILISATEUR -p BASE
  ```
  ⚠ restaure **toute** la base à l'état de la sauvegarde : à faire seulement en connaissance de cause.
