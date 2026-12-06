# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

**Projet : XIAHDEH App** — un scanner de qualité web (une URL, plus tard des sites entiers). Trois briques dans un même dépôt, déployées ensemble sur un VPS (Docker, Infomaniak) et servies sur **`https://app.xiahdeh.com`** :

- **`api/`** — le moteur de scan (Node.js), API générique sous `/v1`.
- **`site/`** — l'application web (Laravel 13, Livewire 4) : connexion, menu latéral, compte, administration, formulaire de scan, suivi et résultats. Elle appelle le moteur côté serveur.
- **`docker-compose.yml` + `Caddyfile`** — Caddy (HTTPS auto) route `/v1/*` vers le moteur et le reste vers le site.

L'utilisateur parle français : répondre en français. Le site vitrine `www.xiahdeh.com` (Bricks) reste à part ; le formulaire public y sera intégré plus tard (iframe vers `app.xiahdeh.com`).

> **Historique (2026-11-21)** : le projet est reparti de zéro. L'ancien plugin WordPress (`php-v2/`), le moteur d'origine (`app-v2/`), la v1 (`api-v1/`, `php-v1/`), `nodejs/`, les maquettes (`Screenshots/`) et les références (`examples/`, `docs/`, `scripts/`, `templates/`, `scans/`) sont dans **`BACKUP/`** : lecture seule, source des formules, catalogues de règles (Opquast, GreenIT), wording et captures à porter. `api.xiahdeh.com` n'existe plus : tout passe par `app.xiahdeh.com`.

---

## Règles permanentes (à chaque changement, sans attendre qu'on les rappelle)

**Tout changement dans `api/` ou `site/` — même petit — déclenche une revue complète des fichiers touchés et de leurs dépendances directes :**
- Supprimer le code mort (variables, imports, fonctions, blocs commentés, fichiers inutilisés) ; factoriser les doublons ; simplifier ; ne commenter que le *pourquoi* non évident.
- Chercher bugs, régressions, erreurs de logique dans les chemins modifiés.
- Sécurité : validation des entrées, CSRF, autorisations (Gates/politiques), échappement, SSRF (`safeRequest` côté moteur, jamais un `fetch` nu sur une URL issue du site scanné), traversée de chemin, injection/XSS, comparaisons à temps constant, secrets jamais exposés au navigateur.
- Performance, accessibilité (WCAG/RGAA), éco-conception ; UX fluide (Livewire, pas de rechargement) ; largeur minimale gérée 300 px.
- **Mises à jour de TOUT, au moins une fois par jour de travail ET à chaque push / déploiement** (Laravel, Livewire, paquets tiers, outils de scan embarqués, images, serveur : tout ce qui peut monter monte, dans la limite « dernières versions mais qui tournent bien »), sans qu'on le demande. Pas de système de mise à jour intégré à l'application : **on met à jour en reconstruisant et en redéployant des images Docker à jour** (accord du 2026-11-22). Toujours **les dernières versions, mais qui tournent bien** : vérifier la compatibilité avant de déployer (notes de version, tests verts, essai en local, puis contrôle en production), et ne pas monter une version qui casse quelque chose sans le dire.
  - **Moteur** : `npm outdated`, `npm audit`, Node LTS, Playwright / Chromium (`api/Dockerfile`).
  - **Site** : `composer outdated`, `composer audit`, PHP 8.4 et son image FrankenPHP, Laravel, Livewire, Alpine, paquets front.
  - **Images de base** (`node`, `dunglas/frankenphp`, `caddy`) : tags à jour, reconstruites avec `--pull` pour recevoir les correctifs système.
  - **Serveur (VPS)** : `apt list --upgradable` et correctifs de sécurité, noyau (`/var/run/reboot-required`), Docker et Compose, disque, certificats ; appliquer, puis vérifier que `caddy`, `engine` et `site` redémarrent sains. Un redémarrage du serveur ou toute action risquée : le dire avant.
  - **Outils de scan embarqués** (quand il y en aura : Retire.js, collecteurs de preuves, règles/signatures…) : versions et bases de règles à jour à chaque push, notées dans le CHANGELOG (Infra).
  - **Autour** : réglages Cloudflare (SSL Full strict…), expiration des clés/API (PageSpeed, Gemini, Turnstile, SMTP), modèles Gemini (identifiants encore valides).
  - Noter dans le `CHANGELOG.md` (section Infra) ce qui a été monté, et dire à l'utilisateur ce qui est resté de côté (incompatible, majeur à planifier) et pourquoi.
- **À chaque « maj » ou commit, lancer `bash bin/audit.sh`** (dépendances moteur et site, mises à jour système et de sécurité, ssh, pare-feu, ports, conteneurs, images, secrets, certificat, disque) : appliquer ce qui est sûr, dire ce qui demande un accord (redémarrage, Docker, noyau), le noter dans le CHANGELOG (Infra).
- Monter la version et ajouter une entrée au `CHANGELOG.md` (français, sections API / Site / Infra).

**Versions** = date du jour (horloge système), jamais une ancienne : `YYYY.MM.DD`, puis `.1`, `.2` pour les changements du même jour. **Un seul numéro pour le moteur ET le site** (`api/package.json` = `site/VERSION`, affiché en bas du menu) : on le change avec `.\bin\version.ps1 2026.12.04.1`, qui écrit les deux ; `VersionTest` échoue s'ils diffèrent. Une copie installée par le système de mise à jour porte aussi son identifiant dans `release.json` (qui prime).

**Git** : dépôt prévu `https://github.com/xiahdeh/xiahdeh.git` (`.gitignore` racine + `site/.gitignore` : `BACKUP/`, `notes/`, `.env`, `vendor`, `node_modules`, `api/data` restent hors dépôt). **Ne rien commiter ni pousser sans l'accord de l'utilisateur.** Garder `CHANGELOG.md` exact. Relire un fichier avant de le réécrire.

**Mises à jour installées depuis l'Administration** (site seulement ; voir `site/docs/UPGRADING.md`) : `site\bin\release.ps1 -Publish` ou `bin\publish-release.bat` construit un ZIP signé (clé privée hors du projet, `%USERPROFILE%\.xiahdeh\release-signing-key.pem`, créée une fois par `php bin\release-keys.php` ; la clé publique `site/config/release-public-key.pem` part avec le site : **sans elle rien ne s'installe**). Le même `release.ps1` fabrique aussi le paquet signé du moteur (`xiahdeh-engine-<id>.tgz` + `.sig`) : un programme du **serveur** (`server/engine-update.sh`, unités systemd posées une fois par `server/install-updater.sh`) le vérifie lui-même, reconstruit l'image, relance le moteur et revient en arrière en cas d'échec ; il est réveillé par chaque mise à jour du site (fichier vide dans `updates/trigger/`) et toutes les 5 min (dossier `/opt/apps/xiahdeh/updates/incoming`, ou Release GitHub si `updates/updater.env` la nomme) ; état dans `updates/status.json`, ligne « Engine updates » de la page Système. Un changement d'infra (Dockerfile, Caddy, images de base, système) passe toujours par une image Docker reconstruite à la main (`site/docs/UPGRADING.md`, section 3). Le code du site vit sur un volume Docker (`site_code`) : l'entrypoint ne le remplace que par une image nouvelle ET plus récente.

**Livraison** : l'utilisateur a demandé que, quand tout est prêt et vérifié en local, **les fichiers soient envoyés directement sur le VPS pour tester en production** (accord du 2026-11-21). Ne déployer que ce qui est vérifié (tests verts), garder les secrets sur le serveur, ne jamais supprimer des données de production sans accord, annoncer ce qui a été fait. **Deux commandes (Git Bash), sans sortie bavarde** : `bash bin/check.sh` (version, CHANGELOG, pint, phpstan, assets, langues, tests site et moteur : une ligne par contrôle) puis `bash bin/deploy.sh` (archive, sauvegarde, synchro, `build --pull`, relance, contrôles ; ~5 min : à lancer en arrière-plan ; la moitié serveur est `server/deploy-remote.sh`). Ne plus recréer de scripts jetables.

**Design** : simple, propre, moderne, pro. Tout passe par des variables CSS (tokens de `site/modules/Core/resources/assets/css/01-tokens.css`) pour appliquer une charte plus tard. Charte relevée sur www.xiahdeh.com (à re-vérifier là-bas avant de la modifier) : police **DM Sans**, bleu `#117db0`, bleu clair `#90d4f4`, beige `#e6e6dc`, noir `#000`, fond `#f2f7ff` ; scores en tags (lettre + pourcentage sur la couleur de la note, `<x-scans::grade-tag>` ; plus d’hexagone), pastilles en capitales espacées. Logo officiel : `img/xiahdeh-logo.png` et `xiahdeh-mark.png` (le globe seul) dans `site/modules/Core/resources/assets/img/`.

**Stack** : PHP 8.4 (Laravel 13, Livewire 4, Alpine CSP, SQLite) ; Node LTS (moteur, `node:sqlite`). Demander à l'utilisateur dès que quelque chose est ambigu. Quand il dit « dis-moi avant de coder », ne pas coder avant sa validation.

---

## Environnement local (Windows / PowerShell)

Outils portables dans `C:\Users\XIAHDEH\kDrive\COWORK\` : `php-8.4`, `composer\composer.phar`, `nodejs-24.22.3`. Docker n'est **pas** installé : Dockerfile/compose se valident par relecture et se construisent **sur le VPS**.

```powershell
$php  = "C:\Users\XIAHDEH\kDrive\COWORK\php-8.4\php.exe"
$env:PATH = 'C:\Users\XIAHDEH\kDrive\COWORK\nodejs-24.22.3;' + $env:PATH      # si `node` est introuvable
# Moteur (api/)
cd api; npm ci; npm test; node --env-file-if-exists=.env server.js             # port 3001
node bin/clients.js create --name site --role admin                             # clé affichée une seule fois
# Site (site/)
cd site; & $php "C:\Users\XIAHDEH\kDrive\COWORK\composer\composer.phar" install
& $php artisan test --compact ; & $php vendor\bin\pint ; & $php vendor\bin\phpstan analyse --no-progress
& $php artisan xiahdeh:assets ; & $php artisan xiahdeh:lang:check ; & $php artisan migrate:fresh --seed --force
.\bin\serve.ps1            # serveur de dev (OPcache), http://127.0.0.1:8000 ; comptes admin@/user@xiahdeh.test, mot de passe xiahdeh-dev-2026
```

Un seul test : moteur `node --test test/<fichier>.test.js` (ou `--test-name-pattern "<texte>"`), site `& $php artisan test --compact --filter=NomDuTest`. Version unique : `.\bin\version.ps1 AAAA.MM.JJ[.n]`. Livraison : `site\bin\release.ps1 -Type patch|minor|major [-Publish]` (construit et signe `site\dist\xiahdeh-<id>.zip` et `xiahdeh-engine-<id>.tgz` ; variables `XIAHDEH_PHP`, `XIAHDEH_COMPOSER`, `OPENSSL_CONF`, `CURL_CA_BUNDLE` à définir sous Windows ; vérifier que la sortie dit « signed »). `server/` contient les scripts qui tournent **sur le VPS** (`engine-update.sh`, `install-updater.sh`), pas dans un conteneur.

Le `.env` local du site contient `ENGINE_URL=http://127.0.0.1:3001` et la clé d'un client `site` du moteur local (`api/data/`). Le navigateur intégré peut refuser `localhost` : tester alors par `Invoke-WebRequest`, tests Livewire et script PHP jetable (dans le scratchpad).

---

## Architecture

### Moteur (`api/`) — API générique sous `/v1`
Ne connaît ni Laravel ni aucun site : vocabulaire neutre (clients, rôles, kinds), contrat stable et documenté (`api/docs/openapi.yaml` + `api/docs/README.md` — **à mettre à jour à chaque changement d'API**). Tout le persistant est sur le VPS : SQLite (WAL) + un rapport JSON gzip par scan (`api/data/`). Chaque appelant est un **client** en base (clé SHA-256, rôle `public`/`client`/`admin`, webhook propre), géré par `node bin/clients.js create|list|rotate-key|set-webhook|revoke` (secrets affichés une fois). Le `kind` d'un scan (public/manual/schedule/bulk → priorité de file) est déduit du rôle et de la route, jamais envoyé. Le scan d'un autre client répond 404, pas 403. API : `GET /v1/me`, `POST /v1/scans` (`owner`, `recipients`), `POST /v1/scans/bulk` (les scans d'une liste partagent un `batch` ; le webhook de la dernière analyse, `batchOpen` à 0, déclenche **un seul** e-mail pour toute la liste), `GET /v1/scans` (filtres, dont `batch`), `GET|DELETE /v1/scans/:id` (+ `previous` pour le avant/après et `history` : toute la série de la même adresse pour le même propriétaire, jamais celle des autres ; chaque scan porte `engineVersion`), `POST /v1/scans/:id/cancel|pin`, `GET /v1/public/:token` et `POST …/cancel`, plannings `/v1/schedules` (CRUD + `/run`), `POST /v1/pdf` (HTML → PDF, admin), admin : `POST /v1/scans/bulk`, `GET /v1/queue` ; `GET /health` public. Webhook signé par client (HMAC `X-Xiahdeh-Signature`, https obligatoire).
Fichiers : `server.js`, `src/{config,db,scans,queue,pipeline,scoring,outbox,clients,routes,auth,urlGuard,http,logger}.js`, `src/tools/{securityHeaders,psi}.js`, `bin/clients.js`. Pour ajouter un outil : une étape dans `pipeline.js`, un module dans `tools/`, ses entrées dans `scoring.js`. **Étapes actuelles** : `security_headers`, `psi_mobile`, `psi_desktop` (obligatoires) ; facultatives : `browser` (EcoIndex + axe-core + requêtes de la visite, via Chromium/Playwright ; chaque requête du navigateur passe par le garde SSRF, via `route()` + `resolvesToPublic`), `page` (HTML + sondes serveur + W3C + hébergement vert, via `safeRequest`), `gemini` (l'IA juge les règles Opquast que le HTML et les sondes ne tranchent pas ; le HTML y est traité en donnée hostile), puis `greenit` et `opquast` (verdicts programmatiques prioritaires sur l'IA), qui ont des `needs` et se lancent quand leurs entrées sont prêtes ; plus d'étape `analysis` depuis 2026.12.05.25 (le résumé et le plan d'action sont écrits par le site d'après les notes, sans IA). Le moteur ne renvoie **que des identifiants de règles et des mesures** (pas de libellés ; seule exception : la phrase de l'IA d'une règle `ai` en échec) : les titres sont dans le site (`site/modules/Scans/resources/catalog/`, copiés de `BACKUP/api-v1/languages`).
File : un scan local à la fois (Chromium 0,5–1 Go), PSI/Gemini en parallèle ; priorités visiteur > admin manuel > planifié > masse ; reprise au redémarrage ; 3 relances (1, 5, 10 min) ; jamais deux scans du même hôte en même temps ; **pas de Lighthouse local** (sature 1 CPU). Plafond de stockage 5 Go : purge automatique des plus anciens jusqu'à 80 %, **seuls les scans épinglés et ceux d'un site sous suivi (planning actif) sont protégés** ; la protection « suivi » (planning actif) est dans `purgeable` de `src/scans.js`. Le moteur n'envoie aucun e-mail : il appelle le webhook du client, et le site écrit le message. PDF non stockés (régénérés à la demande).

### Site (`site/`) — Laravel modulaire
Monolithe modulaire hérité de la coquille de `caravane-immo` (même structure, règles et UI kit). Lire **`site/CLAUDE.md`** pour les conventions détaillées. Modules (`site/config/modules.php`) : `core` (noyau : UI kit `<x-ui::…>`, layouts, menus `Nav`, onglets `Tabs`, zones `Slots`, en-têtes de sécurité, langues, assets), `accounts` (connexion, mot de passe, mon compte, liste des utilisateurs ; **pas d'inscription publique** : l'administrateur crée les comptes ; première admin : `php artisan xiahdeh:user:create <email> "<nom>" --admin`), `admin` (journal des actions sensibles), `scans` (formulaire, liste, suivi/résultats ; client `Engine` HTTP, aucune table : le moteur est la source de vérité). Textes sources en **anglais**, français dans `modules/<Nom>/resources/lang/fr.json`.
**Le site peut écrire en base** (SQLite : utilisateurs, sessions, cache, réglages, journal) — l'ancienne règle « le plugin WordPress n'écrit jamais en base » est caduque. Les données du scanner restent côté moteur.

### Infra (VPS `ubuntu@83.228.213.37`, Infomaniak, Ubuntu 26.04, 1 CPU, 2 Go + 2 Go de swap)
Dossier `/opt/apps/xiahdeh/` = le contenu de ce dépôt hors `BACKUP/`, `.env`, `node_modules`, `vendor`, `api/data`. Fichiers qui ne vivent que sur le serveur : `site/.env`, `api/.env`, `api/data/` (propriétaire uid 1000), volumes Docker `caddy_data`, `site_storage` (base SQLite, journaux) et `site_code` (le code vivant du site) ; sauvegardes avant déploiement dans `/opt/backups/`. Redéployer proprement : extraire l'archive dans un dossier d'attente puis `rsync -a --delete` vers `/opt/apps/xiahdeh/` en protégeant `site/.env*`, `api/.env*`, `api/data`. Accès SSH et emplacement des clés : mémoire `vps-ssh-access`. Redéployer : archive `tar` (barres obliques, jamais `Compress-Archive`) → `scp` → extraction → `sudo docker compose build && sudo docker compose up -d`.
**Cloudflare** (nuage orange sur `app.xiahdeh.com`) : mode SSL/TLS **Full (strict)** obligatoire, pas de Rocket Loader ni de minification automatique (cassent Livewire/CSP), règle WAF/Bot « skip » pour `/v1/*` si des serveurs tiers appellent l'API. Caddy reconnaît les plages Cloudflare (`trusted_proxies`) pour retrouver l'IP réelle.

### Phases
1. **Fondation de bout en bout** : formulaire → file → scan → suivi → résultat. **Fait (2026-11-22)** : formulaire public `/scanner` (iframe sur `www`, Turnstile), page de résultat visiteur `/rapport/{token}`, e-mail de marque à la fin du scan (webhook signé du moteur → `/api/v1/webhooks/engine`), analyse rédigée par l'IA (étape `analysis`, remplacée le 2026-12-05 par des phrases toutes faites côté site), rapport admin détaillé (PageSpeed, en-têtes de sécurité) imprimable en PDF. Reste : intégrer l'iframe dans les pages Bricks de `www`. **Fait (2026-11-22, .2)** : menus Nouvelle analyse / Analyses / Mes analyses / Planification, onglets d'état, annuler/supprimer/épingler/comparer, plannings avec destinataires multiples, rapport simple (5 points par outil + bandeau RDV) et rapport complet (panneaux latéraux), PDF imprimé par le moteur et joint à l'e-mail, avant/après, iframe par sous-pilier (`/scanner?section=…`), code de connexion par e-mail, inscription avec validation (fermée par défaut).
2. Porter Opquast, Axe, EcoIndex, GreenIT, en-têtes de sécurité + scoring complet (voir « Logique de scan à porter »). **Fait (2026-11-21) : Axe + EcoIndex (`browser`), GreenIT (34 règles mesurables sur 119), Opquast programmatique (27 règles sur 245). Fait (2026-11-22) : étape `gemini` (Opquast lu par l'IA : ~207 règles tranchées, Opquast vote dans les notes, seuil de 100). Phase 2 terminée.**
3. Pages admin (rapport complet, comparaison, historique, graphiques).
4. Plannings récurrents, clients/destinataires, scans en masse (webhook signé → e-mail de marque, lien de désinscription, consentement obligatoire).
5. Plus tard : ChatSEO, analyse Gemini, sites entiers. **Un brief / brainstorming sur les fonctionnalités attendues est prévu avec l'utilisateur** avant d'aller plus loin.

### Défauts de la v1 à ne pas reproduire
- `HEALTHCHECK` Docker construit avec `'…'+process.env.PORT||3001+'/health'` (précédence des opérateurs).
- SSE gardant un worker PHP-FPM jusqu'à 290 s par visiteur : utiliser une interrogation légère (`wire:poll`).

---

## Logique de scan à porter (depuis `BACKUP/api-v1/src/`)

Formules et catalogues sont réutilisés, seulement réorganisés. Fichiers v1 : `scanner.js` (orchestration), `psi.js` (PSI + Playwright EcoIndex/Axe + HAR), `ecoindex.js`, `opquast.js` (245 règles + Gemini + surcharges programmatiques), `greenit.js` (119 règles : 34 auto / 85 ignorées), `scoring.js`, `urlGuard.js`, `webhook.js`, `i18n.js` + `languages/{fr,en}.json`. Wording visiteur de l'ancien plugin : `BACKUP/php-v2/wording/fr.php`.

**Pipeline v1** : tout démarre en parallèle — PSI mobile + desktop, en-têtes de sécurité, EcoIndex + Axe (Playwright, renvoie aussi le HAR pour GreenIT), pré-collecte Opquast, Opquast Gemini, GreenIT (validateur W3C + Green Web Foundation) → `evaluateGreenit()` → `computeScores()` → stockage → notification.
**Piliers (0–100)** : 6 sous-piliers `accessibility`, `sobriety`, `efficiency`, `visibility`, `stability`, `conformity` ; 3 méta `responsibility` = moy(accessibility, sobriety), `performance` = moy(efficiency, visibility), `security` = moy(stability, conformity) ; `quality` = moy des 3 méta. PSI = un seul vote (mobile et desktop moyennés d'abord) ; + Axe (accessibility), + EcoIndex (sobriety), + en-têtes (stability). Notes : A≥90, B≥75, C≥60, D≥45, E≥30, F<30 ; EcoIndex a ses seuils A–G.
**Opquast** : `checkOpquastPre` (HTML + sondes) puis `checkOpquastGemini` (température 0, préférer `passed` dans le doute) et surcharges programmatiques ; revérifier l'identifiant du modèle Gemini avant de porter. **GreenIT** : 119 règles RWEB, sans Gemini.
**Sécurité sortante** : toute requête influencée par le site scanné passe par le garde SSRF (`isValidUrl`, `redirectGuard`) avec plafond `maxContentLength` ; URL de webhook revalidées à la livraison ; clés comparées à temps constant.

Variables du moteur (`api/.env`) : `PORT`, `LOG_LEVEL`, `PSI_API_KEY`, `APP_ORIGIN` (Referer envoyé à PSI), `DATA_DIR`, `MAX_STORAGE_GB`, `MAX_CONCURRENT_SCANS`, `TOOL_TIMEOUT_S`, `BROWSER_PATH` (Chromium de développement ; Edge sert en local : `C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe`), `GEMINI_API_KEY`, `GEMINI_MODEL` (`gemini-flash-lite-latest` depuis le 2026-11-22), `GEMINI_FALLBACK_MODEL` (`gemini-3.5-flash-lite`), `MAX_SCANS_PER_DAY` (100 : scans démarrés par jour, heure de Paris ; les autres attendent le lendemain). Palier gratuit : 500 requêtes par jour pour les Flash-Lite, 20 seulement pour les Flash tout court.
Variables du site (`site/.env`) : `ENGINE_PUBLIC_KEY` et `ENGINE_WEBHOOK_SECRET` (client moteur `site-public`, rôle `public`, webhook `https://app.xiahdeh.com/api/v1/webhooks/engine` ; créés sur le VPS seulement), `XIAHDEH_EMBED_ANCESTORS`, `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY` (clés de test Cloudflare en local, vraies clés sur le VPS seulement), `MAIL_*` (SMTP Infomaniak actif sur le VPS depuis le 2026-11-21 ; `MAIL_MAILER=log` en local). Les secrets sont dans `Outils\VPS\xiahdeh-app.txt` (fichier unique : SMTP, PSI, Gemini, Turnstile).
