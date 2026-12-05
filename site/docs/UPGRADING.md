# Mises à jour et maintenance

Objectif : monter de version est une routine, pas un événement. Ce qui le permet : peu de dépendances, des tests qui vérifient le
comportement, l'analyse statique, et un code métier (les `Actions`) qui ne dépend pas des entrailles du framework.

**Un seul numéro de version pour tout le produit** : `YYYY.MM.DD`, puis `.1`, `.2` pour un deuxième changement le même jour. Le moteur
(`api/package.json`) et le site (`site/VERSION`) portent le même ; `bin\version.ps1 2026.12.04.1` écrit les deux, un test
(`VersionTest`) échoue s'ils diffèrent. Une copie installée porte aussi son identifiant dans `release.json`, qui prime.

## Politique de dépendances

| Couche | Paquets | Règle |
|---|---|---|
| Framework | `laravel/framework`, `livewire/livewire` | Majeurs planifiés à la main, un à la fois : Laravel → Livewire |
| Qualité (dev) | Pint, Larastan, PHPUnit, Collision | Mis à jour librement quand tout est vert (PHPUnit 13 : pas tant que Laravel ne l'exige pas) |
| Le reste | `composer/semver`… | **N'en ajouter qu'à regret** : chaque paquet est une future mise à jour |

Audit **une fois par jour de travail** (règle permanente de `CLAUDE.md`) : `composer outdated`, `composer audit`, `npm outdated`,
`npm audit`, images Docker reconstruites avec `--pull`, correctifs du VPS.

## Mise à jour mineure ou correctif (routine)

```powershell
& $php composer.phar update --with-all-dependencies
& $php composer.phar audit
& $php vendor\bin\pint ; & $php vendor\bin\phpstan analyse --no-progress ; & $php artisan test --compact
```
Vert = on livre. Lire les notes de version de Livewire (il bouge vite), pas des autres.

## Majeur (Laravel N → N+1, Livewire)

1. Lire le guide officiel ; noter ce qui touche Eloquent et le cycle de vie de Livewire.
2. Monter les contraintes de `composer.json`, `composer update`.
3. `artisan test` (architecture, traductions, isolation, journal, mises à jour, notifications…), puis `phpstan` : les dépréciations y apparaissent d'abord.
4. Parcourir l'appli (`bin\serve.ps1`) : connexion, nouvelle analyse, rapport, administration, système.
5. Livrer un patch d'abord sur la copie de production, garder la version précédente (ZIP ou image) pour revenir en arrière.

Le rayon d'action reste petit : toute l'interface utilise nos composants Blade, les règles métier sont des `Actions` en PHP simple.
Un majeur de Livewire ne touche que `Http/Livewire`.

## Migrations : élargir puis resserrer

Un déploiement et sa migration ne sont jamais parfaitement simultanés, et le retour en arrière doit rester possible :

1. **Élargir** : ajouter la nouvelle colonne/table (nullable) dans la version N (l'ancien code l'ignore).
2. La version N+1 écrit et lit le nouvel endroit ; rattrapage dans une migration.
3. **Resserrer** : supprimer l'ancienne colonne dans la version N+2.

Jamais renommer ni supprimer une colonne dans la version qui cesse de l'utiliser. Jamais modifier une migration qui a tourné ailleurs
que sur votre PC : corriger des données = une nouvelle migration.

## Livrer : deux voies

### 1. Image Docker (moteur ET site)

C'est la seule voie pour le moteur (`api/`), et pour tout changement d'infra (Dockerfile, Caddy, PHP, Node, Chromium).
`docker compose build --pull && docker compose up -d` sur le VPS. Le **code du site vit sur un volume** (`site_code:/app`) :
l'entrypoint (`site/docker/entrypoint.sh`) ne remplace son contenu que si l'image est **nouvelle et plus récente** que le volume,
de sorte qu'une mise à jour installée depuis l'Administration (ou un retour en arrière) survit à un simple redémarrage.
`FORCE_CODE_SYNC=true` force l'application du code de l'image (le dossier `storage` n'est jamais touché).

### 2. Mise à jour signée, installée depuis l'Administration (site seulement)

`.\bin\publish-release.bat` (double-clic) ou `site\bin\release.ps1 -Publish -Type patch|minor|major` :

1. construit le ZIP (dépendances de production, assets publiés, sans tests ni secrets) dans `site\dist\` ;
2. le **signe** (RSA-4096 / SHA-256 sur `xiahdeh-release\<id>\<type>\<sha256 du ZIP>`) avec la clé privée gardée **hors du projet**
   (`%USERPROFILE%\.xiahdeh\release-signing-key.pem`, ou `XIAHDEH_SIGNING_KEY`) ;
3. avec `-Publish`, le publie comme *Release* GitHub du dépôt `xiahdeh/xiahdeh` (brouillon, envoi des deux fichiers, puis publication).

Le site le trouve (Administration > Système > « Rechercher une mise à jour ») ou le reçoit par FTP dans
`storage/app/updates/incoming/` (le ZIP et son `.sig`), puis l'installe en deux temps (mode maintenance entre les deux).

**Mise en place, une seule fois** :

```powershell
& $php bin\release-keys.php      # crée la paire de clés ; la privée reste hors du projet, la publique va dans config/release-public-key.pem
```
Sauvegarder la clé privée (gestionnaire de mots de passe, disque chiffré) : sans elle, plus aucune mise à jour ne peut être signée.
`config/release-public-key.pem` est livré avec le site : **sans lui, aucune mise à jour ne se vérifie et rien ne s'installe** (échec fermé).
Côté serveur (`site/.env`) : `XIAHDEH_UPDATE_REPO=xiahdeh/xiahdeh` et, si le dépôt est privé, `XIAHDEH_UPDATE_TOKEN` (jeton en **lecture seule**).

| Protection | Comment |
|---|---|
| Seulement vos versions | Signature vérifiée à la recherche, à la mise en file et à l'installation ; clé absente, octet modifié ou autre clé : rien ne s'installe |
| Pas de rejeu | Une version qui n'est pas plus récente que celle installée est refusée |
| Archive hostile | Chemins qui sortent du site (`..`, absolus, lecteurs, `\`), liens symboliques, trop de fichiers ou d'octets : refusés avant toute extraction |
| Vos données | `.env`, `storage/`, `bootstrap/cache/` et `*.sqlite` ne sont jamais écrits, remplacés ni supprimés |
| Retour en arrière | Chaque fichier remplacé est sauvegardé (les deux dernières sauvegardes sont gardées). Une migration qui échoue ou un module qui ne démarre pas remet l'ancien ; une exécution morte en route est reprise à la minute suivante ; « Revenir à la version X » le fait à la main |
| Copie de développement | Une copie sans `release.json` ne se met jamais à jour |
| Pré-vol | « Ce serveur peut-il se mettre à jour ? » : clé, `openssl`, `zip`, droits d'écriture, disque libre, planificateur passé récemment, PHP 8.4+ |

**Mode automatique** (désactivé par défaut) : correctifs seulement, ou toutes les versions. Une version que l'installateur a abandonnée
(échec, retour arrière) n'est pas remise en file toute seule. Le **planificateur** (`schedule:run` chaque minute) tourne dans le conteneur du site
(`RUN_SCHEDULER=true`) ; la page Système dit s'il est passé récemment.

### 3. Le moteur suit tout seul (mise à jour automatique côté serveur)

`release.ps1` fabrique **deux paquets signés avec la même clé** : le site (`xiahdeh-<id>.zip`) et le moteur
(`xiahdeh-engine-<id>.tgz`, le dossier `api/` sans `node_modules`, `data`, `.env`, tests ni docs, + leurs `.sig`). Avec `-Publish`, les quatre
fichiers partent dans la même Release GitHub ; sans, on dépose le `.tgz` et son `.sig` dans `/opt/apps/xiahdeh/updates/incoming/`.

Le site n'a pas accès à Docker : c'est un **programme du serveur** (`server/engine-update.sh`, unités systemd `xiahdeh-engine-update.*`) qui
installe le moteur. Il se réveille : (1) **dès qu'une mise à jour du site vient de s'installer** (le site dépose un fichier vide dans
`updates/trigger/`, une unité `.path` le voit), (2) toutes les 5 minutes et 3 minutes après un démarrage (il cherche alors dans `incoming/`
et dans le dépôt GitHub). Il ne lit **rien** de ce que le site lui dit : il vérifie lui-même la signature avec la clé publique (copie dans
`updates/release-public-key.pem`), refuse un paquet plus ancien ou égal, attend qu'aucun scan ne tourne, sauvegarde le code
(`updates/backups/`), remplace `api/`, reconstruit l'image (`docker compose build --pull engine`), relance le conteneur et attend qu'il soit
sain **avec la bonne version**. En cas d'échec il remet l'ancien code et l'ancienne image (`xiahdeh-engine:previous`).

- **Mise en place, une fois par serveur** : `sudo bash server/install-updater.sh` (avant le premier `docker compose up`). Il crée `updates/`,
  `updater.env` (renseigner `XIAHDEH_UPDATE_REPO=xiahdeh/xiahdeh` et, si le dépôt est privé, `XIAHDEH_UPDATE_TOKEN` en lecture seule) et active
  les unités. Le `docker-compose.yml` monte `updates/` dans le site (lecture seule, sauf `trigger/`).
- **Suivi** : `updates/status.json` (affiché par la page Système, ligne « Engine updates » : avertissement si l'outil ne tourne plus ou n'a
  jamais tourné, problème si le dernier essai a échoué) et `updates/engine-update.log`. `sudo bash server/engine-update.sh --check` regarde
  sans rien installer.
- **Un changement d'infra** (Dockerfile, Chromium, Caddy, image de base) reste une reconstruction à la main (voie 1) ; le `.tgz` contient le
  `Dockerfile` du moteur, donc une montée de Node ou de Playwright qui y est écrite est reprise.

## Administration > Système

Page `/administration/systeme` (premier onglet de l'Administration) : état condensé (application, sécurité, serveur, modules, services dont le
moteur, Turnstile et le dépôt des versions), actions sûres (rechercher une mise à jour, mode maintenance, migrations, caches), mises à jour, et
**écosystème** : version de chaque paquet direct (installée / dernière) et **avis de sécurité** (Packagist), demandés **seulement quand l'écran est ouvert**.
Un nouvel avis est annoncé une fois aux administrateurs (cloche et/ou e-mail, selon leurs réglages de notifications, section « Système »).

## Tâches régulières

| Quand | Quoi |
|---|---|
| Chaque jour de travail | Audit des mises à jour (voir plus haut), noté dans `CHANGELOG.md` (section Infra) |
| Chaque livraison | `migrate --force`, `optimize`, `xiahdeh:modules` (l'entrypoint le fait) |
| Chaque mois | Espace disque (`api/data`, volume `site_storage`), expiration des clés (PageSpeed, Gemini, Turnstile, SMTP) |
| Chaque trimestre | Restaurer une sauvegarde sur une machine d'essai ; tourner les clés |
| Chaque année | Planifier le majeur de Laravel (sorties vers le premier trimestre) |
