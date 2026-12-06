# Changelog

Versions au format `YYYY.MM.DD[.n]`. Le moteur (`api/`) suit `api/package.json` ; le site (`site/`) affiche la date de son dernier fichier modifié.
L'historique d'avant le redémarrage est dans `BACKUP/CHANGELOG.md` (versions jusqu'à 2026.11.17.5, plugin WordPress compris).

## 2026.12.06.2 — Scores en tags partout, plannings avec début et fin, renvoi du dernier e-mail, dates jj/mm/aaaa

### API (`api/`, version `2026.12.06.2`)
- **Un planning peut avoir un début et une fin** (`startsAt`, `endsAt`, millisecondes, facultatifs) : la première analyse est la première occurrence à partir du début, plus aucune après la fin (`invalid_start` / `invalid_end` si la date est hors 2020–2100 ou si la fin n'est pas après le début). Migration automatique ; contrat et `docs/` mis à jour, tests ajoutés.

### Site (`site/`, version `2026.12.06.2`)
- **Plus d'hexagones : un score est toujours un tag** (lettre • pourcentage), dans la page, le PDF et les e-mails ; sa taille et sa graisse suivent le texte à côté. « Note » devient **« Score »** partout.
- **Détails de l'analyse** : tags à droite des noms (qualité, piliers, sous-piliers) avec les flèches conservées ; sur tablette et mobile la toile garde les noms de rubriques (texte réduit) ; mêmes règles dans l'infobulle de l'historique, émoji collé au nom sans retour à la ligne.
- **Modale d'un sous-pilier** : tag de score à droite du nom de l'outil, anneau à gauche et plus grand avec sa légende à sa droite, bulles de comptage en couleur primaire / texte blanc. **Panneau d'une règle** : chaque élément concerné est dans son propre bloc.
- **Comparatif** : noms alignés à gauche sans indentation, sans retour à la ligne avec l'émoji, adresses centrées, flèche de retour comme les autres pages, variation (`+4%`, `−3%`) à droite du tag, cellules plus serrées sous 478 px.
- **Dates en jj/mm/aaaa** (mm/jj/aaaa en anglais) partout, par `Format::shortDate/dateTime/shortDay` ; **toute variation porte un « % »** (comparatif, historique, e-mails, PDF).
- **Listes cochables** (analyses, plannings) : un clic sur la ligne coche, un clic sur l'adresse ouvre l'analyse.
- **Planification** : début et fin à partir d'une date + heure (Paris) ; plus de case « active » à la création (active d'office), bascule Activer / Désactiver à la modification ; champ des destinataires resserré ; Enregistrer / Annuler à 50 % sur tablette et mobile, Annuler en rouge ; barre de sélection : « Lancer maintenant » (éclair) en premier ; icône Modifier juste avant Supprimer. **Nouveau : renvoyer le dernier e-mail** d'un planning (ou de plusieurs d'un coup), 30 envois par heure et par compte.
- **Connexion** : titres, textes et Turnstile centrés. **Notifications** : bouton retour (page précédente) tout en haut avec les icônes d'action, filtre en onglets comme la liste des analyses. Champs de formulaire : un texte d'aide voisin n'étire plus le champ d'à côté.

### Infra
- Audit du jour (npm, composer, système, ssh, pare-feu, conteneurs, certificat, disque) : rien à monter, tout est sain ; image la plus ancienne reconstruite au déploiement (`build --pull`).

## 2026.12.06.1 — Descriptions d'outils de la v1

### API (`api/`, version `2026.12.06.1`)
- Aucun changement de contrat (numéro de version aligné sur le site).

### Site (`site/`, version `2026.12.06.1`)
- **Descriptions des outils reprises de la v1** (Axe, PageSpeed Insights, Opquast) dans le panneau d'outil et le PDF, mot pour mot. EcoIndex, GreenIT et les en-têtes de sécurité gardent leur texte actuel : la v1 n'en affichait pas.

### Infra
- Rien à signaler (audit du jour déjà fait : tout est à jour et sain).
## 2026.12.06 — Plan d'action en frise, e-mails refaits comme la page, vue simplifiée

### API (`api/`, version `2026.12.06`)
- **L'étape `browser` renvoie aussi les règles axe « à vérifier à la main »** dans `axe.rules` (`status: incomplete`, avec leurs éléments) ; `scores.incomplete` en donne le nombre. Elles n'entrent pas dans la note (`passRate`). `docs/openapi.yaml` et `docs/README.md` à jour.

### Site (`site/`, version `2026.12.06`)
- **Plan d'action refait en frise** : 3 cartes numérotées, les piliers **du plus faible au meilleur** ; dans chacune, les sous-piliers du plus faible au meilleur (tag de score) et, pour chaque outil, ses **5 premières règles non respectées** en tags (comme les listes d'outils côté client). Ni points gagnables, ni durée, ni bouton de rendez-vous (la barre collante en tient lieu). Le PDF garde sa version courte.
- **E-mails alignés sur la page** (visiteur et analyse planifiée) : qualité, **détails de l'analyse** (la toile en image, puis la liste des scores avec l'évolution depuis l'analyse précédente), **historique des analyses** (le même graphique que dans l'application, en image) et **plan d'action**. Celui d'un visiteur liste 5 règles par outil ; celui d'une **analyse planifiée liste toutes les règles non respectées**. Le bloc « Ce qui a changé » disparaît (les évolutions sont dans la liste) ; le résumé et les actions rédigés par l'IA, supprimés depuis la .25, quittent aussi l'e-mail du visiteur.
- **Images des e-mails** : `RadarImage` et `HistoryImage` dessinent les deux graphiques en PNG avec GD (un client de messagerie n'affiche pas le SVG) ; les lettres viennent d'une image faite avec DM Sans (`resources/mail/font.png`, `resources/mail/radar/`), car GD n'a pas de police ici. Les images voyagent dans le message (`cid:`).
- **« Vue client » devient « Vue simplifiée »** et passe juste avant la corbeille dans l'en-tête d'une analyse.
- **Toile « Détails de l'analyse »** : 5 anneaux de 20 %, infobulle au clic (qualité au centre), descriptions grises des piliers et sous-piliers sous leur nom, tags de score à largeur uniforme avec flèche d'ouverture ; historique : infobulle avec séparateurs et tags de score.
- **Listes de règles** : pastille d'état, tag IA à droite, petite bulle chiffrée (éléments concernés), tableau PageSpeed à colonnes fixes (aussi en vue simplifiée) ; « Plan d'action » et « Historique des analyses » remplacent les anciens titres.
- **Modale plein écran** : contenu sur toute la largeur ; tous les boutons icônes ont la même taille ; champs à icône à espacement régulier.

### Infra
- **Image du site : extension PHP `gd` ajoutée** (images des e-mails) — l'image est reconstruite au déploiement.
- Audit du jour (npm, composer, système, ssh, pare-feu, conteneurs, certificat, disque) : rien à monter, tout est sain.
## 2026.12.05.25 — Sous-piliers en modale, vue client, plan d'action sans IA

### API (`api/`, version `2026.12.05.25`)
- **L'étape `analysis` (résumé et actions rédigés par l'IA) est supprimée** : le rapport n'a plus de champ `analysis` ni d'`errors.analysis`, et `steps` n'a plus de clé `analysis` (contrat et `docs/` mis à jour). Les anciens rapports gardent leur champ, que le site ne lit plus. Les appels à l'IA ne servent plus que pour Opquast (`gemini`).

### Site (`site/`, version `2026.12.05.25`)
- **Plus de switch « Analyse simple / complète »** : le rôle décide. Un membre et un visiteur voient 5 éléments par liste et le bandeau de rendez-vous ; un administrateur voit tout.
- **Un sous-pilier s'ouvre dans une modale plein écran** (fermable par la croix ou Échap ; Échap ferme d'abord le panneau d'une règle ouvert dessus) : outils, appareil, filtres et règles. La carte devient « Détails sur les piliers et sous-piliers ».
- **Bouton « Vue client » (administrateurs)** entre favoris et téléchargement : icône de présentation (celle de Caravane), barrée quand elle est active, `?client=1`. La page montre alors ce que voit un client : 5 éléments par liste, note en pointillés, bandeau en couleur primaire.
- **« Analyse et plan d'action » sans IA** : une phrase par niveau de qualité (A à F), puis les 3 piliers du plus faible au plus fort, numérotés 1 à 3 sur la couleur de leur note, avec leurs 2 sous-piliers en tags colorés et une phrase par pilier et par note (même tournure). Le texte « Rédigé par une IA… » disparaît ; même plan dans le PDF.
- **Textes de la v1 pour le plan d'action** : l'intro reprend les phrases de la v1 par niveau de qualité (A à F) ; chaque pilier a la phrase de la v1 à trois niveaux (A-B bon, C-D lacunes, E-F problèmes).
- **Émojis devant les noms de piliers et de sous-piliers** (🌍 ⚡ 🛡️ 👤 🌿 🎯 👁️ 💗 ⚖️, ceux de la v1), partout : rapport, modale, plan d'action, graphique, comparaison, e-mail, PDF (`Domain/Support/Pillars`).
- **Onglets sans retour à la ligne** : les onglets à colonnes égales gardent chaque libellé sur une ligne (la barre défile sur les écrans étroits plutôt que de couper « PageSpeed Insights »).
- En-tête d'une analyse : **pastille d'état** à côté du nom, centrée verticalement.
- **Tags de note des piliers** : largeur naturelle (comme dans la liste des analyses), alignés à droite.
- Note de la liste limitée : « Vous êtes limité à 5 éléments par catégorie. », avec les pointillés d'avant.
- Étapes de progression : « Préparation du rapport » démarre quand les trois piliers sont finis.

### Infra
- Audit du jour (npm, composer, système, ssh, pare-feu, conteneurs, certificat, disque) : rien à monter, tout est sain.
## 2026.12.05.24 — Barre de navigation du bas dès la tablette

### API (`api/`, version `2026.12.05.24`)
- Aucun changement de contrat (numéro de version aligné sur le site).

### Site (`site/`, version `2026.12.05.24`)
- **Barre de navigation fixe en bas (raccourcis)** : elle s'affiche maintenant sur téléphone **et** tablette (moins de 992 px), comme la disposition mobile (en-tête, page qui défile, barre en bas). Avant, elle disparaissait entre 768 et 991 px. Les notifications, les messages (toasts) et le sélecteur d'analyses s'arrêtent au-dessus de la barre.
- **Bannière « Besoin d'améliorer… »** : sur téléphone et tablette elle touche la barre du bas (la page n'a plus de marge basse quand elle l'affiche) ; dans l'iframe, elle n'est plus décalée sous l'écran.

### Infra
- Rien à signaler.
## 2026.12.05.23 — Badge de note des piliers centré verticalement

### API (`api/`, version `2026.12.05.23`)
- Aucun changement de contrat (numéro de version aligné sur le site).

### Site (`site/`, version `2026.12.05.23`)
- **Badge de note de chaque pilier** (Responsabilité, Performance, Sécurité) : centré verticalement sur le bloc titre + texte, au lieu d'être collé en haut.

### Infra
- Rien à signaler.
## 2026.12.05.22 — Bannière pleine largeur, badges de note alignés

### API (`api/`, version `2026.12.05.22`)
- Aucun changement de contrat (numéro de version aligné sur le site).

### Site (`site/`, version `2026.12.05.22`)
- **Bannière « Besoin d'améliorer la qualité de votre site internet ? »** : pleine largeur, d'un bord à l'autre de la zone de contenu (plus de carte arrondie avec marges), sur ordinateur, tablette et téléphone ; elle reste collée en bas.
- **Badges de note des piliers** : même largeur pour tous, alignés en colonne (pilier et sous-piliers), y compris quand le badge passe sous le titre sur petit écran.

### Infra
- Rien à signaler.
## 2026.12.05.21 — Analyse simple et complète unifiées, cloche et fenêtres retouchées

### API (`api/`, version `2026.12.05.21`)
- Aucun changement de contrat (numéro de version aligné sur le site).

### Site (`site/`, version `2026.12.05.21`)
- **« Rapport simple / complet » devient « Analyse simple / complète »** partout. Les deux onglets se partagent la largeur (50/50) sur tous les écrans.
- **Une seule exploration** (`<x-scans::report>` + trait `ExploresReport`, qui remplacent `simple-report` et `full-report`) : piliers et sous-piliers, onglets d'outils, appareil (Mobile / Ordinateur à 50/50), filtres À corriger / Respectées / Toutes. L'analyse simple (page visiteur, onglet de l'admin) fait pareil mais ne liste que 5 règles par liste, avec l'encart bleu « Analyse simple limitée à 5 éléments par catégorie. » ; une règle hors liste ne s'ouvre pas, même par l'adresse. La page visiteur ciblée par `?section=` s'ouvre sur son sous-pilier.
- **Piliers** : le grand encart gris « Choisissez un sous-pilier… » disparaît ; un second clic sur le sous-pilier ouvert revient à la vue d'ensemble ; les textes des sous-piliers sont alignés sur ceux du pilier ; le badge de note devient une étiquette « B • 78% » (plus d'hexagones dans les listes d'outils) et passe sous le titre quand celui-ci devrait se couper au milieu d'un mot.
- **Onglets à largeur égale** : colonnes strictement égales (un libellé long passe à la ligne au lieu d'élargir sa colonne), police et marges réduites sous 478 px, plus aucun mot coupé à 300 px.
- **Bandeau de rendez-vous** sur toute la largeur : bouton à droite sur ordinateur, titre et bouton empilés à droite de l'icône sur téléphone.
- **Cloche** : « tout marquer comme lu / non lu » en boutons-icônes avec `title` et libellé accessible (l'icône et le texte changent).
- **Évolution** : fenêtre Du / Au à 50/50 avec les bonnes marges, « Fermer » sur toute la largeur ; la plage de dates avec l'icône d'agenda tient sur une ligne entre les flèches (dates raccourcies, flèches réduites sous 360 px).
- **Fenêtre d'une règle** : la croix de fermeture est carrée (elle était écrasée).
- **Infobulle d'un point du graphique** : sur ordinateur (≥ 992 px), elle se place sous le point et sa flèche le désigne (l'encart reste dans le graphique) ; sur tablette et téléphone, elle reste centrée.

### Infra
- Rien à monter (audit propre le même jour).

## 2026.12.05.20 — Encart « Liste non exhaustive », bandeau de rendez-vous collé en bas

### API (`api/`, version `2026.12.05.20`)
- Aucun changement de contrat (numéro de version aligné sur le site).

### Site (`site/`, version `2026.12.05.20`)
- **« D'autres points sont à améliorer »** : l'ampoule et le bouton disparaissent. L'encart porte maintenant une icône d'information (blanche sur fond de la couleur primaire) et un texte court, « Liste non exhaustive » ; l'invitation à prendre rendez-vous n'est plus répétée là. (Le PDF garde son paragraphe avec le lien.)
- **Rendez-vous** : le grand encart bleu « Besoin d'aide pour améliorer… » en bas du rapport est remplacé par un bandeau de la couleur primaire collé en bas de la page, juste au-dessus de la barre du bas sur téléphone : icône d'information à gauche, à droite le petit titre blanc « Besoin d'améliorer la qualité de votre site internet ? » puis, dessous, le bouton agenda « Prendre rendez-vous ». Il prend toute la largeur du contenu sur ordinateur aussi, et reste lisible à 300 px.

### Infra
- Rien à monter (audit propre le même jour).

## 2026.12.05.19 — En-tête sur une ligne, infobulle sous le point, badge sans icône, cadran fermé au clic

### API (`api/`, version `2026.12.05.19`)
- Aucun changement de contrat (numéro de version aligné sur le site).

### Site (`site/`, version `2026.12.05.19`)
- **En-tête d'une analyse et comparaison** : le bouton de retour est à gauche (avant le titre, sur la comparaison) ; dans l'analyse, les actions (favori, PDF, historique, corbeille) sont sur la même ligne que le retour, à l'opposé (à droite), puis viennent le titre et les tags, sur tous les écrans. En dessous de 400 px les boutons passent à 36 px pour tenir sur une seule ligne.
- **Infobulle d'un point, position** : elle se place juste sous le point de qualité de l'analyse (le point reste visible, les lignes du graphique ne sont plus masquées autour de lui) ; noms en noir, carrés de lettre toujours carrés. L'info-bulle native du navigateur (le titre du dessin, qui s'affichait par-dessus) est retirée : le graphique garde son nom accessible par `aria-label`.
- **Badge de note** : « B • 78% », une puce entre la lettre et le pourcentage, sans icône.
- **Infobulle de l'anneau** : un clic ou un toucher ailleurs que sur un arc la ferme, sur tous les appareils (au toucher, elle restait ouverte).

### Infra
- Rien à monter (audit propre le même jour). Le code du site ne se remplace sur le serveur que par une image de version plus récente : un correctif livré sous le même numéro n'est pas appliqué, d'où ce numéro .19.

## 2026.12.05.18 — Anneau coloré par note, graphique en bleu et noir, infobulles, badge de note, correctif mobile

### API (`api/`, version `2026.12.05.18`)
- Aucun changement de contrat (numéro de version aligné sur le site).

### Site (`site/`, version `2026.12.05.18`)
- **Carte de qualité** : chaque arc de l'anneau et chaque pastille de la liste prend la couleur de sa note (A vert à F rouge foncé, mêmes couleurs que les hexagones), au lieu d'une couleur par pilier.
- **Infobulle de l'anneau** : au survol (souris) ou au toucher d'un arc, une petite boîte donne le nom du pilier ou du sous-pilier et son score ; la liste à côté dit déjà la même chose pour les lecteurs d'écran, l'image reste cachée d'eux.
- **Graphique d'évolution** : la qualité en bleu épais, les piliers en traits noirs pleins, les sous-piliers en traits noirs en tirets (légende comprise, PDF aussi) ; les anciennes couleurs par pilier et leurs jeux de pointillés sont retirés. Pour savoir quelle ligne est laquelle : survol ou clic de la légende, ou infobulle d'un point.
- **Infobulle d'un point** : posée par-dessus la grille (et non en dessous), centrée sur tous les écrans, avec sa flèche en haut au milieu ; les pourcentages y prennent la couleur de leur note, comme dans la carte de qualité.
- **Infobulle d'un point, présentation et ouverture** : chaque ligne reprend celle de la carte de qualité (petit carré de la couleur de la note devant le nom, carré de lettre juste après le pourcentage, puis l'évolution). Elle s'ouvre maintenant au survol à la souris (elle laisse passer le pointeur et disparaît avec lui) ; un clic, Entrée ou un toucher l'épingle ouverte (flèches et lien utilisables), Échap ou un clic ailleurs la ferme.
- **Badge de note** : dans la liste des analyses et en tête de l'analyse détaillée, la note devient le premier badge (« B 78% », fond de la couleur de la note, texte blanc) ; l'hexagone à côté des favoris et de la corbeille disparaît de la liste.
- **Mobile (Firefox Android)** : la mise en page téléphone n'est plus dimensionnée avec `100vh`/`100dvh`, que Firefox Android interprète autrement que la zone visible (défilement latéral et vertical du document, barre du bas poussée hors écran). Le corps est épinglé à l'écran (`position: fixed; inset: 0`), seul le contenu défile, et tout débordement horizontal du contenu est coupé. Mesuré à 300 et 450 px sur les pages Planification, Analyses, Nouvelle analyse, Compte et Système : aucun défilement du document, barre du bas toujours visible (à confirmer sur le téléphone après déploiement).

### Infra
- Rien à monter (audit propre le même jour).

## 2026.12.05.17 — Période « Personnaliser » comme avant, flèche sur l'encart du graphique

### API (`api/`, version `2026.12.05.17`)
- Aucun changement de contrat (numéro de version aligné sur le site).

### Site (`site/`, version `2026.12.05.17`)
- **Personnaliser** : le comportement du .16 (la boîte des dates s'ouvrait dès l'ouverture de la liste, par-dessus elle) est retiré. Quand « Personnaliser » est déjà la période, la liste affiche un espace réservé caché à la place : on peut donc re-choisir « Personnaliser » pour faire revenir la boîte des dates, y compris après une actualisation de la page. Le sélecteur n'est plus lié directement à la page : il envoie la période à Livewire depuis le script du graphique.
- **Encart de détail d'un point** : une petite flèche centrée en haut (vers le graphique) quand l'encart est sous le graphique ou sous son point, en bas quand il est au-dessus.

### Infra
- Rien à monter (audit propre le même jour).

## 2026.12.05.16 — Graphique d'évolution : pleine largeur, boutons d'affichage justes

### API (`api/`, version `2026.12.05.16`)
- Aucun changement de contrat (numéro de version aligné sur le site).

### Site (`site/`, version `2026.12.05.16`)
- **Évolution dans le temps** : le graphique prend toute la largeur de la carte (plafond relevé de 620 à 900 px) ; l'étiquette de date de l'analyse affichée n'est plus dessinée quand elle chevauche celle du début ou de la fin.
- **Tout afficher / Tout masquer** : l'état se calcule d'après les lignes réellement affichées, donc « Tout afficher » est grisé dès que tout est visible (y compris au chargement ou à l'actualisation de la page) et « Tout masquer » dès que tout est caché.
- **Personnaliser** : après une actualisation sur cette période, ouvrir la liste des périodes redonne la boîte des dates (choisir à nouveau la même entrée n'envoie aucun événement au navigateur).

### Infra
- Rien à monter (audit propre le même jour).

## 2026.12.05.15 — Rapport complet : hexagones alignés, noms d'outils sans doublon

### API (`api/`, version `2026.12.05.15`)
- Aucun changement de contrat (numéro de version aligné sur le site).

### Site (`site/`, version `2026.12.05.15`)
- **Rapport complet** : les hexagones des sous-piliers s'alignent verticalement sur ceux des piliers (le bouton du sous-pilier les décalait de 11 px vers la gauche).
- **Nom de l'outil** : il n'est plus répété sous l'hexagone quand un titre le dit déjà (panneau d'un outil, carte d'un sous-pilier dans une iframe) ; il reste lu par les lecteurs d'écran.

### Infra
- Rien à monter (audit propre le même jour).

## 2026.12.05.14 — Notes en % dans les e-mails et le PDF, écarts en couleur

### API (`api/`, version `2026.12.05.14`)
- Aucun changement de contrat (numéro de version aligné sur le site).

### Site (`site/`, version `2026.12.05.14`)
- **E-mails et PDF** : les notes passent de « 78/100 » à « 78% » (objet et aperçu du suivi, rapport simple, version texte, liste d'analyses en masse, PDF).
- **Écarts entre deux analyses** (« +1 », « −2 », « = ») : vert quand ça progresse, rouge quand ça recule, noir quand rien ne change, partout (infobulle du graphique, comparaison de plusieurs analyses, e-mails, PDF). L'infobulle du graphique n'affichait pas les couleurs (une règle de gris les écrasait).

### Infra
- Rien à monter (audit propre le même jour).

## 2026.12.05.13 — Notes en %, graphique plus lisible

### API (`api/`, version `2026.12.05.13`)
- Aucun changement de contrat (numéro de version aligné sur le site).

### Site (`site/`, version `2026.12.05.13`)
- **Notes en %** partout dans l'application (« 78% » au lieu de « 78/100 ») ; les e-mails et le PDF gardent « /100 » pour l'instant. Dans l'hexagone des listes et du rapport, la note s'affiche en petit sous la lettre.
- **Anneau des sous-piliers** : le grand chiffre de qualité prend la couleur de la note globale.
- **Évolution dans le temps** : « Tout afficher » / « Tout masquer » sont grisés une fois cliqués (ils redeviennent actifs dès qu'on touche aux lignes) ; survoler ou cliquer une ligne de la légende la met en avant sur le graphique ; l'infobulle d'un point indique l'écart avec l'analyse précédente ; « Période personnalisée » devient « Personnaliser » et ouvre un sélecteur de plage flottant (dates saisies ou calendrier) sans déplacer la liste, sans débordement jusqu'à 300 px.
- « Analyses de cette adresse » devient « Historique des analyses ».

### Infra
- Rien à monter (audit à jour).

## 2026.12.05.12 — Listes, plannings et graphique retouchés

### API (`api/`, version `2026.12.05.12`)
- `GET /v1/scans` : nouveau paramètre `q_owner` (propriétaires, séparés par des virgules, 50 au plus) : avec `q`, leurs scans correspondent aussi à la recherche, même si l'URL et l'e-mail ne contiennent pas le texte. Documenté (`openapi.yaml`, `README.md`) et testé.

### Site (`site/`, version `2026.12.05.12`)
- **Analyses** : la note globale (hexagone, même hauteur que les boutons) passe à côté du bouton favori, au-dessus de lui sur tablette et téléphone ; la bulle d'état et le nom sont centrés verticalement ; toute la ligne ouvre l'analyse. Le champ de recherche devient « Site internet, courriel ou utilisateur… » (la recherche trouve aussi les analyses d'un compte par son nom ou son e-mail, administrateur) ; le filtre « Filtrer par utilisateur… » devient « Utilisateur » et, sur tablette et téléphone, les deux filtres se partagent la ligne à 50 %.
- **Planification** : boutons sur une seule ligne dans l'ordre Lancer maintenant (éclair), Modifier, Pause / Reprendre (un seul bouton, selon l'état), Supprimer ; l'œil disparaît, toute la ligne ouvre la dernière analyse (quand il y en a une).
- **Boutons « Nouvelle analyse » et « Nouvelle planification »** en pleine largeur sur tablette et téléphone.
- **Évolution dans le temps** (tablette, téléphone) : la liste des périodes occupe toute la largeur ; le détail d'un point s'affiche centré sous le graphique, toujours au même endroit, pour qu'il ne bouge plus en passant à l'analyse suivante ou précédente.
- **Encart « Besoin d'aide… »** : icône, texte et bouton centrés sur tablette et téléphone.

### Infra
- Rien à monter (audit propre le même jour).

## 2026.12.05.11 — Listes plus sobres, favoris en fond plein

### API (`api/`, version `2026.12.05.11`)
- Aucun changement de contrat (numéro de version aligné sur le site).

### Site (`site/`, version `2026.12.05.11`)
- **Favoris** : le bouton étoile activé a un fond plein jaune et une icône blanche (liste et page d'une analyse) ; la petite étoile à côté de l'état « Terminée » disparaît de la liste (le bouton suffit).
- **Listes d'analyses et de plannings** : plus de badge d'état (« Terminée »…) mais une petite bulle de la couleur de l'état avant le nom (verte terminée, rouge échouée, bleue en cours avec son pourcentage à côté du nom, orange en attente, grise annulée ; plannings : verte active, grise en pause), avec le libellé en infobulle et pour les lecteurs d'écran. Sur tablette et téléphone, les boutons d'action sont empilés à droite, les uns sous les autres ; sous 478 px la note passe au-dessus du texte pour laisser de la place (vérifié à 300 px).

### Infra
- Rien à monter (audit propre le même jour).

## 2026.12.05.10 — Page Système triée par ordre alphabétique

### API (`api/`, version `2026.12.05.10`)
- Aucun changement de contrat (numéro de version aligné sur le site).

### Site (`site/`, version `2026.12.05.10`)
- **Administration > Système** : les lignes de chaque pli (Sécurité, Serveur, Modules, Services, Auto-mise à jour, Versions, Composants, Failles) sont triées par ordre alphabétique (accents ignorés) ; les composants n'étaient plus classés « à traiter d'abord » : la puce d'état suffit à les repérer.
- **Espace disque** (Système › Serveur) : OK à partir de 30 % libres, « Attention » de 20 à 30 %, « Problème » en dessous de 20 % (avant : 20 % et 10 %).

### Infra
- Audit du jour (`bin/audit.sh`) : rien à monter côté npm (0 vulnérabilité) ni composer (aucun avis), serveur à jour, pas de redémarrage en attente. Règle permanente : cet audit et les mises à jour se font à chaque push, y compris Laravel, paquets tiers et (plus tard) outils de scan.

## 2026.12.05.9 — Un seul e-mail pour une liste d'analyses

### API (`api/`, version `2026.12.05.9`)
- **Listes** : les scans d'un même `POST /v1/scans/bulk` partagent un `batch` (renvoyé par la requête, filtre `batch` de `GET /v1/scans`, retiré de la vue visiteur). Chaque événement de webhook porte `batch` et `batchOpen` (analyses de la liste encore en attente ou en cours, relances comprises) : 0 sur le dernier. Annuler la dernière analyse en attente d'une liste envoie `scan.canceled`, pour que la liste puisse se clore. Migration : colonne `batch` + index. Contrat documenté (`openapi.yaml`, `README.md`).

### Site (`site/`, version `2026.12.05.9`)
- **Liste d'analyses avec destinataires** : un seul e-mail pour toute la liste, envoyé quand la dernière analyse est réglée (terminée, en échec ou annulée), avec un lien vers le rapport de chaque analyse (note et lettre). Une liste d'une seule analyse garde le rapport habituel avec son PDF ; une liste entièrement annulée n'envoie rien ; le message n'est envoyé qu'une fois même si le webhook est rejoué. Les cloches (une par analyse) ne changent pas.
- **Anti-robot (Cloudflare Turnstile)** sur la connexion, la demande de compte et « mot de passe oublié » (composant commun `ChecksHumanity`, repris par le formulaire d'analyse) ; sans clés (développement) la vérification est sautée, une réponse refusée bloque le formulaire et relance le widget.
- **Favoris** : « épingler / épinglé » devient « favori » partout dans l'interface (boutons, onglet, messages) ; le contrat du moteur garde `pin` / `pinned`.
- **Formulaire de nouvelle analyse** : le champ des listes (puces) a le même remplissage latéral que les autres champs, le texte commence au même endroit partout.
- **Espacements** : les groupes de boutons (pagination, formulaires, panneau latéral, flèches du graphique et de l'infobulle) utilisent tous le même écart que la barre d'action d'une analyse ; les icônes de boutons avaient déjà la même taille partout (vérifié).

### Infra
- **fail2ban installé sur le serveur** (jail `sshd`, 5 échecs en 10 min = 1 h de blocage par ufw) ; 990 tentatives ssh par jour étaient visibles dans les journaux.
- **PHPUnit 12 → 13** (`phpunit/phpunit ^13.5`) : 272 tests verts, phpstan et pint propres.

## 2026.12.05.8 — Mots de passe visibles, en-tête et formulaire harmonisés, barre du bas sur Firefox

### API (`api/`, version `2026.12.05.8`)
- Aucun changement de contrat (numéro de version aligné sur le site).

### Site (`site/`, version `2026.12.05.8`)
- **Mots de passe** : un œil afficher / masquer sur tous les champs mot de passe (connexion, inscription, nouveau mot de passe, mon compte), repris de caravane-immo (`passwordToggle`, libellés traduits, accessible au clavier).
- **En-tête (téléphone et tablette)** : le logo a la même hauteur que les boutons ronds.
- **Nouvelle analyse** : le texte et le texte indicatif des champs ont la même taille partout (le champ d'adresse seul gardait une police plus grande) ; les puces de « L'analyse se base sur : » sont centrées.
- **Connexion** : les liens (mot de passe oublié, nouveau code, autre compte, retour) sont centrés.
- **Menu Langue** : les drapeaux ont la largeur de l'icône Langue.
- **Barre du bas (téléphone)** : Firefox pour Android déclare la barre système comme marge de sécurité en bas, ce qui ajoutait ~44 px de blanc sous les icônes ; cette marge n'est plus appliquée.

### Infra
- Aucun changement.

## 2026.12.05.7 — Drapeaux dans le menu Langue, nettoyage du serveur

### API (`api/`, version `2026.12.05.7`)
- Aucun changement de contrat (numéro de version aligné sur le site).

### Site (`site/`, version `2026.12.05.7`)
- **Menu Langue** : le drapeau de chaque langue (SVG en ligne, car les drapeaux emoji ne s'affichent pas sous Windows) remplace le tiret, dans le menu du compte et sur la page de connexion. Nouveau composant `<x-ui::flag>`.

### Infra
- **Audit du 2026-12-05 (`bin/audit.sh`)** : moteur — rien d'obsolète, 0 vulnérabilité (Node 24.22.3). Site — `composer audit` propre ; seul PHPUnit 13 (majeur) est laissé de côté, à planifier. Serveur — système à jour, pas de redémarrage en attente, mises à jour de sécurité automatiques actives, ssh par clé seulement, pare-feu actif (22/80/443), site et moteur joignables seulement par Caddy, conteneurs sans privilèges, secrets en 600, certificat valide 58 jours. À traiter : **pas de fail2ban** (990 tentatives ssh en 24 h, sans effet puisque le mot de passe est refusé), **cache de build Docker de 6,9 Go** (disque à 79 %) et **Caddy vieux de 4 semaines**.
- `server/deploy-remote.sh` tire maintenant aussi les images non construites (Caddy) avant de relancer et nettoie le cache de build de plus de 72 h et les images sans nom (les images `previous` du moteur restent pour le retour arrière).
- `CLAUDE.md` : `bin/audit.sh` à chaque « maj » ou commit.
- `bin/check.sh` refuse les scripts shell enregistrés en CRLF (ils cassaient le déploiement sur le serveur) ; `bin/deploy.sh` et `bin/audit.sh` retirent les retours chariot avant d'envoyer un script au serveur.

## 2026.12.05.6 — Formulaire identique en mode simple et liste, plage de dates, flèches de l'infobulle, audit

### API (`api/`, version `2026.12.05.6`)
- `POST /v1/scans/bulk` accepte `recipients` (administrateur) : les adresses reçoivent le rapport de **chaque** scan de la liste, un e-mail par scan (documenté dans `openapi.yaml`). Test ajouté.

### Site (`site/`, version `2026.12.05.6`)
- **Nouvelle analyse** : le champ du mode simple est le même que celui de la liste (sans icône, même hauteur et même largeur) ; « Envoyer le rapport à » et le Turnstile sont communs aux deux modes (destinataires valables aussi pour une liste) ; libellés réservés aux lecteurs d'écran (placeholders pour tout le monde) ; aides « Appuyez sur Entrée après chaque site internet / courriel ou collez toute une liste. » ; onglets qui se partagent la largeur à 300 px.
- **Évolution** : « Période personnalisée » montre toujours ses deux champs de date (calendrier du navigateur, du / au, préremplis sur le dernier mois), message si le début est après la fin ; les flèches déplacent aussi une plage personnalisée de sa propre durée (jamais au-delà d'aujourd'hui) ; l'infobulle d'un point a ses boutons précédent / suivant de part et d'autre d'« Ouvrir cette analyse » (centré), pour les écrans tactiles sans clavier.
- **Mobile (≤ 767 px), fin des sauts de la barre du bas** : la page est une colonne de la hauteur de l'écran (en-tête, contenu qui est seul à défiler, barre du bas) ; la barre n'est plus `position: fixed`, donc la barre d'adresse du navigateur ne bouge plus et ne la fait plus sauter. Vérifié à 336 px (le document ne défile pas, barre à 640/640, navigation et panneau de notifications OK) ; à confirmer sur Android.
- **Boutons-icône** : au survol, au focus et au clic, ils se remplissent de leur couleur et l'icône passe en blanc (bleu pour les neutres, rouge pour supprimer, jaune pour l'étoile qui se remplit).
- Tests : plage personnalisée (champs, dates inversées, flèches), destinataires d'une liste.

### Infra
- **Audit en une commande** : `bash bin/audit.sh` (dépendances du moteur et du site + `server/audit.sh` sur le VPS : mises à jour système et de sécurité, redémarrage, ssh, pare-feu, ports, conteneurs, images, secrets, certificat, disque), en lecture seule.

## 2026.12.05.5 — Onglets « Une analyse / Plusieurs analyses », durée des scans

### API (`api/`, version `2026.12.05.5`)
- **Durée des scans** : chaque scan terminé ajoute sa durée (du dernier démarrage à la fin) à un cumul tenu dans sa propre table (`scan_totals`, migration avec reprise des scans déjà terminés) : la purge des anciens scans ne change donc pas la moyenne. Nouvelle route admin `GET /v1/stats` → `{ completed, averageMs, totalMs }` (documentée dans `openapi.yaml` et `docs/README.md`). Rien n'est affiché : c'est une donnée interne, à reprendre plus tard comme argument.
- Tests : durée moyenne inchangée après une purge, droits de `/v1/stats`.

### Site (`site/`, version `2026.12.05.5`)
- **Nouvelle analyse** : deux onglets sous le titre (« Une analyse » / « Plusieurs analyses »), accessibles (`tablist`), à la place du bouton de bascule sous le formulaire ; sous-titre « Analysez un ou plusieurs sites internet… » ; « L'analyse se base sur : » devant les outils. Mode « Plusieurs analyses » aligné sur le mode simple : libellé « Adresses de sites internet » réservé aux lecteurs d'écran, bouton « Analyser » avec sa loupe.

### Infra
- Migration SQLite du moteur (additive) appliquée au démarrage du moteur ; sauvegarde faite avant le déploiement.
- **Livraison en deux commandes** : `bin/check.sh` (une ligne par contrôle, détails seulement en cas d'échec) et `bin/deploy.sh` + `server/deploy-remote.sh` (archive, sauvegarde, synchro protégée, build, relance, contrôles : version, santé, pulsation, moteur, durée moyenne, disque).

## 2026.12.05.4 — Langue du navigateur, formulaire repensé, graphique par période, boutons en icônes

### API (`api/`, version `2026.12.05.4`)
- Aucun changement de contrat (numéro de version aligné sur le site).

### Site (`site/`, version `2026.12.05.4`)
- **Langue** : par défaut, celle du navigateur (français si le navigateur est en français, sinon anglais) ; le réglage `XIAHDEH_LOCALE_DETECT` disparaît (détection toujours active). Le choix de langue est retiré du formulaire de nouvelle analyse (le rapport suit la langue de l'interface ; le menu permet de la changer).
- **Nouvelle analyse** : un seul formulaire pour les deux modes, même largeur : adresse + bouton, « Envoyer le rapport à » (administrateur, sans cadre), Turnstile, puis un unique bouton de bascule « Plusieurs analyses » / « Une seule analyse ». Mode liste ouvert à tous : 10 adresses pour un membre, illimité (500, plafond du moteur) pour l'administrateur ; changer de mode sans rien saisir n'affiche aucune erreur. Le **Turnstile** protège désormais aussi ce formulaire (ignoré si les clés sont absentes) et la CSP autorise Cloudflare Turnstile sur toutes les pages quand les clés sont définies. Les outils sous le formulaire sont des pastilles bleues comme dans Analyses.
- **Suivi** : étape en cours en noir (point qui pulse, texte gras), étape finie en bleu (point et texte gras).
- **Évolution dans le temps** : filtre de période (1 semaine, 1 mois par défaut, 3, 6, 9 mois, 1 an, plage précise), flèches gauche/droite pour naviguer dans le passé, l'analyse affichée reste toujours visible ; l'infobulle ne déborde plus du graphique.
- **Mise en page mobile** : retrait de `viewport-fit=cover` (la barre du bas restait flottante sur Android en plein écran), barre simplifiée ; même écart entre les icônes de l'en-tête (notifications, menu) que dans les barres d'action.
- **Boutons** : variantes de couleur sur les boutons-icône (principal, rouge, favori jaune) ; tous les boutons textuels ont une icône (Enregistrer, Annuler, connexion, etc.) ; barres d'actions des listes (analyses, plannings, membres) et de la page Notifications réduites aux icônes ; suppression de toutes les notifications = bouton direct.
- Notifications : plus de débordement dans la zone « … ».
- Tests : `ChartWindowTest`, `ManagementTest`/`ScansTest`/`VisitorTest`/`LocaleTest`/`FrenchLocaleTest` adaptés.

### Infra
- Aucune montée de version aujourd'hui en plus de l'audit du .3 (rien d'outdated). À noter : la migration `email_changes` du .3 doit tourner sur les bases locales (`php artisan migrate`).

## 2026.12.05.3 — Compte complet, formulaire à puces, suivi par pilier, heure de Paris

### API (`api/`, version `2026.12.05.3`)
- Aucun changement de contrat (numéro de version aligné sur le site). Supprimer une analyse encore en cours l'arrête d'abord (comportement déjà en place, maintenant couvert côté site).

### Site (`site/`, version `2026.12.05.3`)
- **Mon compte** (comme caravane) : changement d'e-mail **confirmé depuis la nouvelle adresse** (mot de passe redemandé, lien d'une heure, ancienne adresse prévenue, demande annulable), code de connexion par e-mail, **export de mes données** (JSON : compte, préférences, analyses, plannings), **suppression de mon compte** (mot de passe + case à cocher ; analyses et plannings supprimés d'abord ; le dernier administrateur ne peut pas partir ; journal `user.deleted_self` ; e-mail de confirmation). Nouveau registre `PersonalData` (Core) : chaque module déclare ce qu'il exporte et efface.
- **Formulaire d'analyse** : titre « Votre site internet est-il de qualité ? », « Envoyer le rapport à » ; champs à puces réutilisables (`tags-input`) pour les adresses et les destinataires : Entrée valide, puces retirables, Retour arrière, collage d'une liste détecté (e-mails ou URL), accessible (annonces, aide liée). Le Turnstile reste réservé au formulaire public `/scanner` (utilisateur connecté = pas de robot).
- **Suivi d'une analyse** : cinq étapes lisibles — Initialisation, Analyse de la Responsabilité / de la Performance / de la Sécurité, Préparation du rapport (`ScanSteps` : une étape est finie quand tous les outils de son pilier le sont ; un outil partagé compte pour les deux) ; point qui **pulse** en cours (texte bleu gras), vert gras quand c'est fini ; respect de `prefers-reduced-motion`. La corbeille d'une analyse en cours demande « Arrêter et supprimer ? », l'arrête, la supprime et revient à **Nouvelle analyse**.
- **Heure de Paris partout** (`Format::moment/at/date`) : une analyse planifiée à minuit s'affiche 0 h, plus 23 h.
- **Analyses** : tag « Planifiée » et filtre « Planifiées » à côté d'« Épinglées ».
- **Graphique d'évolution** : clic ailleurs = ferme le détail ; flèches gauche/droite (Début/Fin) pour passer d'un point à l'autre, annonces pour lecteurs d'écran.
- **Mise en page** : barre du bas opaque et sur sa propre couche (fin des sauts sous Firefox Android), menu de bascule sous la barre, icônes de l'en-tête espacées, historique qui ne déborde plus.
- **E-mails** : bouton sans soulignement, thème clair/sombre.
- **Boutons** : hiérarchie unifiée — principal plein (action principale), secondaire beige (neutre / annuler un formulaire), contour (alternative), rouge (supprimer, refuser, suspendre, arrêter) qui se remplit au survol.
- Tests : `AccountSelfServiceTest`, `ScanStepsTest`, `FormatTest` ; les anciens tests de la page de compte sont adaptés.

### Infra
- **Audit des mises à jour (2026-12-05)** : moteur — `npm outdated` vide, `npm audit` 0 vulnérabilité (axe-core 4.14.1, playwright-core 1.65.1, Node 24 LTS). Site — `composer audit` propre ; seul PHPUnit 13 (majeur) est laissé de côté, à planifier.

## 2026.12.05.2 — Le moteur se met à jour tout seul, synchronisé avec le site

(Regroupe 2026.12.05, .05.1 et .05.2 : même chantier, déployés et essayés en production le jour même.)

### API (`api/`, version `2026.12.05.2`)
- Aucun changement de contrat. Le moteur est maintenant **livré comme un paquet signé** (`xiahdeh-engine-<id>.tgz` + `.sig`, fabriqué par `release.ps1`) et installé par un programme du serveur.

### Site (`site/`, version `2026.12.05.2`)
- **Synchro site → moteur** : quand une mise à jour du site s'installe (Administration ou automatique), le site dépose un fichier **vide** dans `updates/trigger/` (`EngineUpdater`, `LaravelSiteOperations::notify`) ; le serveur s'en charge, le site ne lui transmet rien.
- **Page Système** : nouvelle ligne « Engine updates » (dernier passage de l'outil du serveur, dernière version installée, avertissement s'il ne tourne plus ou n'a jamais tourné, problème si le dernier essai a échoué) ; le message de retard du moteur dit désormais que le serveur installe le moteur de lui-même.
- `release.ps1` fabrique et signe aussi le paquet du moteur et `github-release.ps1` envoie les quatre fichiers dans la même Release.
- **Nouvelle paire de clés de signature** (l'ancienne clé privée avait disparu du poste) : la publique est dans `config/release-public-key.pem` (déployée), la privée est sauvegardée dans `Outils\VPS\xiahdeh-release-signing-key.pem` (à mettre aussi dans un gestionnaire de mots de passe).
- Tests : `EngineUpdaterTest` (demande = fichier vide, rien sans dossier, rien si l'installation du site échoue, ligne de la page Système) ; `SystemPageTest` (en-tête `X-API-Key`).

### Infra
- **`server/engine-update.sh`** + **`server/install-updater.sh`** (à lancer une fois par serveur, avant `up`) : unités systemd `xiahdeh-engine-update.{service,timer,path}` (réveil dès qu'un fichier arrive dans `updates/trigger/`, puis toutes les 5 min). Il cherche un paquet dans `updates/incoming/` ou dans la Release GitHub (`updates/updater.env`), **vérifie lui-même la signature** (RSA-4096/SHA-256, clé publique copiée dans `updates/`), contrôle l'archive, refuse un paquet qui n'est pas plus récent, attend qu'aucun scan ne tourne, sauvegarde le code, reconstruit l'image avec `--pull`, relance le conteneur, vérifie santé **et version**, et **revient en arrière** (code + image `xiahdeh-engine:previous`) en cas d'échec. Détails : `site/docs/UPGRADING.md`, section 3.
- `docker-compose.yml` : le site reçoit `updates/` (lecture seule) et `updates/trigger/` (seule partie en écriture).
- **Essai de bout en bout en production (2026-12-05)** : paquets 2026.12.05.2 signés déposés, installation demandée comme le fait le bouton « Installer » → site en 2026.12.05.2 en moins d'une minute, déclencheur vu par le serveur, moteur reconstruit et relancé en 2026.12.05.2 (sain, ~2 min 30 de construction) ; un paquet **falsifié d'un octet** est refusé (« does not carry a valid signature »), le moteur n'est pas touché et la page Système le signale.
- **Reste à faire** (une fois le dépôt GitHub poussé) : renseigner `XIAHDEH_UPDATE_REPO` (et le jeton en lecture seule si le dépôt est privé) dans `/opt/apps/xiahdeh/updates/updater.env` pour que le serveur trouve aussi les Releases ; en attendant, il lit seulement `incoming/`.

## 2026.12.04.2 — Clé publique de signature des mises à jour

### API (`api/`, version `2026.12.04.2`)
- Aucun changement de contrat (numéro de version aligné sur le site).

### Site (`site/`, version `2026.12.04.2`)
- **Paire de clés de signature créée** (`php bin\release-keys.php`) : la clé **privée** est dans `%USERPROFILE%\.xiahdeh\release-signing-key.pem` (hors du projet, jamais commitée : **à sauvegarder** dans un gestionnaire de mots de passe ou un disque chiffré, elle est irremplaçable) ; la clé **publique** `config/release-public-key.pem` part avec le site, qui peut maintenant vérifier les paquets. Essai de bout en bout : un ZIP signé se vérifie, un ZIP modifié d'un octet est refusé. 241 tests verts.

### Infra
- Déployé en production le jour même ; le contrôle « Clé de signature » de la page Système passe au vert.

## 2026.12.04.1 — Correctif : contrôle du moteur sur la page Système

### API (`api/`, version `2026.12.04.1`)
- Aucun changement de contrat (numéro de version aligné sur le site).

### Site (`site/`, version `2026.12.04.1`)
- **Page Système > Services** : le contrôle du moteur envoyait la clé du site dans un en-tête `Authorization: Bearer`, que le moteur ne lit pas (il attend `X-API-Key`) : il répondait 401 et la page signalait un faux « Problème ». Corrigé, avec un test (clé dans le bon en-tête, version différente = avertissement, clé inconnue = problème). 241 tests verts.
- Reste normalement en rouge tant que la paire de clés n'existe pas : **Mise à jour automatique > Clé de signature** (`config/release-public-key.pem` absent : aucun paquet ne peut être vérifié, donc aucun n'est installé).

### Infra
- Redéployé en production le jour même (même procédure : sauvegarde, `rsync`, images reconstruites, contrôle de santé).

## 2026.12.04 — Un seul numéro de version, mises à jour signées, système, notifications, e-mail de suivi

### API (`api/`, version `2026.12.04`)
- **Un seul numéro pour tout le produit** : le moteur et le site portent la même version (`bin/version.ps1` écrit `api/package.json` et `site/VERSION`). `GET /v1/me` renvoie `version` (doc `openapi.yaml` et `docs/README.md` à jour) : la page Système du site compare.
- `playwright-core` 1.65.2.

### Site (`site/`, version `2026.12.04`)
- **Mises à jour installées depuis l'Administration** (portées de caravane-immo) : ZIP **signé** (RSA-4096 / SHA-256) déposé par FTP dans `storage/app/updates/incoming/` ou publié comme Release GitHub (`xiahdeh/xiahdeh`) ; installation en deux temps avec mode maintenance, sauvegarde des fichiers remplacés, retour arrière automatique ou manuel, pré-vol, mode automatique (désactivé par défaut). **Sans `config/release-public-key.pem`, rien ne s'installe** (échec fermé). Outils : `bin/release.ps1`, `release-keys.php`, `release-sign.php`, `release-verify.php`, `github-release.ps1`, `publish-release.bat` ; mode d'emploi dans `site/docs/UPGRADING.md`.
- **Page Système** (`/administration/systeme`, premier onglet de l'Administration) : état condensé (application, sécurité, serveur, modules, services : moteur avec sa version, Turnstile, dépôt des versions), planificateur (« Scheduler »), actions sûres, mises à jour et écosystème (paquets installés / derniers, **avis de sécurité Packagist** ; `composer/semver` ajouté pour cela). Le moteur ne se met pas à jour par là : la page signale son retard (image à reconstruire).
- **Notifications** (module `notifications`) : cloche dans la barre du haut, page `/notifications`, et choix par catégorie et par canal (application / e-mail) dans « Mon compte > Notifications » ; catégories système (avis de sécurité, mises à jour) réservées aux administrateurs ; nettoyage de nuit `notifications:prune`.
- **Gabarit d'e-mail unique** pour tous les messages du site (compte, notifications, rapports) ; messages de compte toujours dans la langue du destinataire.
- **Membres** : actions `CreateUser`, `ApproveUser`, `RejectUser`, `SuspendUser`, `ChangeUserRole`, `SendPasswordLink`, `ChangeUserEmail`, `DeleteUser` (chacune journalisée, e-mail au membre), filtre par statut, motif demandé pour refuser ou suspendre ; pas d'inscription publique pour l'instant. **Journal** : phrases lisibles par action.
- **E-mail de suivi** des analyses programmées (`ScheduleReportMail`) : où en est le site, **graphique d'évolution** et variations par pilier depuis l'analyse précédente, lien vers le rapport ; ni détail des règles ni texte de l'IA (le rapport d'une analyse ponctuelle reste inchangé).
- Tests : 240 verts (notifications, version, système, membres, mises à jour, traductions des catégories) ; `pint`, `phpstan` (0 erreur) et `xiahdeh:lang:check` (0 manquant).

### Infra
- **Code du site sur un volume Docker** (`site_code:/app`) : l'entrypoint ne remplace le code que si l'image est nouvelle **et** plus récente (`/app/.image-release`), pour qu'une mise à jour installée depuis l'Administration survive à un redémarrage ; `FORCE_CODE_SYNC=true` force. **Planificateur** Laravel dans le conteneur (`RUN_SCHEDULER=true`, chaque minute). OPcache revalide les fichiers (2 s). Limite mémoire du conteneur du site portée à 448 Mo (à surveiller). **Non construit en local** (pas de Docker) : à valider au premier `docker compose build` sur le VPS.
- **Déployé en production le 2026-12-04** (avant tout commit Git) : sauvegarde préalable de la base du site, de celle du moteur et des `.env` dans `/opt/backups/pre-2026.12.04-*` (serveur seulement) ; fichiers synchronisés par `rsync --delete` (secrets, `api/data`, `.env.bak*` protégés ; supprimés : l'ancien `geminiBudget.js` orphelin et des composants Blade retirés) ; images reconstruites avec `--pull` (PHP 8.4.28) ; migrations appliquées au démarrage (`notifications`, préférences) ; volume `site_code` créé et rempli par l'image ; planificateur actif (pulsation vue dans la minute) ; `/v1/me` répond `version=2026.12.04` ; site 204 Mo sur 448, moteur 111 Mo. **Serveur** : libdrm mis à jour. **Même jour, après accord** : Docker 29.10.0 → 29.10.1 et Compose 5.8.0 → 5.8.1, puis **redémarrage du serveur** (noyau 7.0.0-44 actif, plus de redémarrage requis, 0 paquet à mettre à jour) ; aucun scan en cours à ce moment (file vide) ; les trois conteneurs sont revenus sains, planificateur et moteur (`2026.12.04`) répondent, disque à 67 %.
- `.env` et `.env.example` du site et du moteur rangés en sections numérotées ; `.gitignore` racine ; dépôt prévu : `https://github.com/xiahdeh/xiahdeh.git` (aucun envoi sans accord).
- **Mises à jour du jour** : Laravel 13.45.0, Livewire 4.4.11, Symfony 8.2.0 et le reste de `composer update` (`composer audit` : 0 avis) ; `composer/semver` ajouté. Laissé de côté : PHPUnit 12 → 13 (majeur d'outil de test, pas exigé). Moteur : `npm outdated` / `npm audit` à vérifier au prochain passage sur le VPS (apt, Docker, certificats non revus aujourd'hui).
- **RGAA 5** : publication annoncée par la DINUM pour décembre 2026 (WCAG 2.2, EN 301 549 v4.1.1), décret attendu en 2027 ; le RGAA 4.1.2 reste en vigueur. Axe-core 4.14.1 tourne déjà avec les règles WCAG 2.2 AA : rien à changer dans le moteur pour l'instant, à revoir à la publication officielle.

## 2026.11.22.11 — Audit des mises à jour (premier audit du jour)

### Infra
- **Règle permanente** (`CLAUDE.md`, mémoire) : à chaque jour de travail, vérifier et appliquer les mises à jour de tout (moteur, site, images Docker, serveur), dernières versions **mais compatibles**. Pas de système de mise à jour intégré : on reconstruit et redéploie des images à jour.
- **Moteur** : `npm outdated` vide, `npm audit` : 0 vulnérabilité (Node 24.22.3). **Site** : `composer audit` : 0 avis ; seul `phpunit` 12 → 13 (majeur, outil de test) laissé de côté volontairement tant que Laravel 13 ne l'exige pas.
- **VPS** : 69 paquets système mis à jour (dont systemd) ; Docker Compose 5.7.2 → 5.8.0 ; images reconstruites avec `--pull` (PHP 8.4.28, Node 24.22.3, Caddy 2.11.9 : déjà les dernières) ; cache de construction Docker élagué. Les trois services redémarrent sains.
- **Serveur redémarré** (noyau 7.0.0-14 → 7.0.0-43, plus de redémarrage requis) : les trois services sont revenus sains en moins d'une minute. À surveiller : disque à 73 %.
## 2026.11.22.10 — Origines simplifiées, filtre par utilisateur

### API (`api/`, version `2026.11.22.10`)
- `GET /v1/scans` : `owner` et `kind` acceptent **plusieurs valeurs séparées par des virgules** ; l'administrateur peut ajouter `client` (les scans d'un client) ou `not_client` (ceux de tous les autres). `GET /v1/me` renvoie aussi l'`id` du client. 105 tests (dont un pour ces filtres), `openapi.yaml` et `docs/README.md` à jour.

### Site Laravel (`site/`)
- **Origines** : « Toutes les origines » devient **« Toutes »**, puis **Utilisateurs, Visiteurs, API** (plus de Manuelles, Planification, En masse). Une analyse a forcément un compte, « Visiteur » ou « API » : les tags ne montrent plus l'origine « Planification / En masse ». Utilisateurs = analyses faites par le site, API = celles des autres clients du moteur (hors visiteurs).
- **Filtre par utilisateur** (administrateur, liste de toutes les analyses) : une liste pour ajouter un compte existant, des pastilles pour en retirer ; plusieurs comptes possibles (20 au plus). Choisir un compte bascule l'origine sur « Utilisateurs » ; passer à Visiteurs ou API vide les comptes. Dans l'adresse : `?origine=users&utilisateurs[0]=1`.
- **Qualité / Évolution** : les deux blocs ont la même hauteur (le graphique est centré dans le sien).
- **Sous-piliers mieux distingués** : le **pilier prend la teinte la plus foncée** de sa couleur (Responsabilité `#11b044`, Performance `#b04411`, Sécurité `#b0117d`), ses deux sous-piliers la couleur de base puis une teinte plus claire (anneau, liste et graphique ; tokens `--pillar-*` et `--chart-*`). **Le graphique d'évolution trace aussi les six sous-piliers** (traits plus fins, même motif que leur pilier), avec leurs légendes cliquables et leurs notes dans l'infobulle. `Domain/Support/ChartSeries` donne la liste des séries.
- **Hexagone et anneau** un peu plus petits (5,4 rem) et exactement de la même hauteur (l'anneau remplit désormais toute sa boîte).
- **Puce « IA »** : fond bleu XIAHDEH, texte blanc (`chip--solid`).
- **Liens soulignés** : tous les liens de texte (« Découvrir l'outil », « Voir la règle », adresse du site, connexion…) ; menus, onglets, boutons et choix de langue gardent leur aspect.
- **Graphique** : « Tout afficher » / « Tout masquer » au-dessus des légendes.
- **En-tête de l'analyse**, de gauche à droite : retour, favoris, télécharger, historique, supprimer (visiteur : télécharger, historique).- **Outils du rapport** : l'hexagone de note et l'anneau des règles ont la **même hauteur** (6 rem) et sont **alignés en haut**.
- 137 tests verts.

## 2026.11.22.9 — Qualité en anneaux, blocs 50 / 50, étoile et corbeille dans l'en-tête

### Site Laravel (`site/`)
- **Carte « Qualité » en graphique annulaire** (fini les hexagones pour la qualité, les piliers et les sous-piliers) : anneau intérieur = 3 piliers, anneau extérieur = 6 sous-piliers, chaque arc rempli selon sa note ; la note de qualité au centre ; à côté, la liste (pastille de couleur, nom, note /100, lettre A–F). Les hexagones restent pour les outils du rapport.
- **Couleurs** : Responsabilité `#11b044`, Performance `#b04411`, Sécurité `#b0117d`, Qualité en bleu XIAHDEH — les mêmes dans l'anneau et dans le graphique d'évolution (`--chart-*`).
- **Deux blocs à 50 % / 50 %** sur ordinateur ; pleine largeur sur tablette et mobile.
- **En-tête de l'analyse** : boutons **étoile (épingler)** et **corbeille (supprimer, avec confirmation, retour à la liste)** en plus de l'historique, du PDF et du retour ; boutons **plus espacés** (en-tête et lignes de liste), qui passent à la ligne sur petit écran (300 px sans débordement).
- 134 tests verts.
## 2026.11.22.8 — Évolution : graphique réduit avec infobulle, deux blocs côte à côte, nettoyage

### Site Laravel (`site/`)
- **Deux blocs côte à côte** sur ordinateur : « Qualité » (renommé, ex-« Qualité globale ») à gauche, « Évolution dans le temps » à droite (l'un sous l'autre sur mobile). Une adresse analysée une seule fois n'a que le bloc de qualité, pleine largeur.
- **Graphique réduit** ; **un clic sur un point** (Entrée / Espace au clavier, Échap pour fermer) ouvre une infobulle : date, quatre notes, lien « Ouvrir cette analyse ». **Les légendes se cliquent** pour afficher ou cacher une courbe (les points d'analyse restent).
- **Couleurs du graphique** : Qualité en bleu XIAHDEH, puis trois tons froids autour du bleu (turquoise, indigo, violet) — vert, rouge, orange et gris restent réservés à l'interface ; tokens `--chart-*`, courbes aussi différenciées par leur tracé (plein, tirets, pointillés).
- **Changer d'analyse** : bouton d'action (horloge) dans l'en-tête, à côté du PDF et du retour, qui liste les analyses de l'adresse (note et date). Plus de liste « Comparer avec », plus de comparaison dans la carte de qualité, plus de chronologie : le graphique suffit. Le PDF garde son tableau avant / après.
- **Tags** plus petits ; **sélecteurs d'onglets** (Mobile / Ordinateur de PageSpeed…) : icône et texte sur une ligne.
- **Nettoyage** : paramètre `?comparer=` et propriété `baseline`, clé `previous` du moteur côté site, composants `rules` et `security-headers`, règles CSS orphelines (`scans__eco`, `scans__pager`, `page__actions`, comparaison, chronologie), script Alpine `analysisSwitch`, 23 textes de traduction inutilisés (Scans, Comptes) ; `SeriesLink` partage la construction des liens d'une série.
- 133 tests verts ; vérifié à l'écran (bureau, 300 px sans débordement).
## 2026.11.22.7 — Tags, en-tête d'analyse, évolution sur toutes les analyses, anneau de règles, arrondi commun

### API (`api/`, version `2026.11.22.7`)
- **`history`** dans `GET /v1/scans/{id}` et `GET /v1/public/{token}` : toutes les analyses terminées de la même adresse pour le même client **et le même propriétaire** (`owner`, ou même e-mail pour un visiteur), de la plus ancienne à la plus récente, 100 au plus. Jamais les analyses d'un autre utilisateur ou d'un visiteur. `previous` en est déduit. Index `scans_series`.
- **`engineVersion`** : chaque scan garde la version du moteur qui l'a fait (migration 5 ; `null` pour les anciens).
- Doc (`openapi.yaml`, `docs/README.md`) à jour ; 104 tests verts.

### Site Laravel (`site/`)
- **Tags** (date, heure, version, qui l'a demandée : nom de l'utilisateur, « Visiteur », « API », « Planification », « En masse », destinataires — deux au plus puis « +N ») dans les listes, l'en-tête de l'analyse, la comparaison, le PDF (couverture) et l'e-mail. `Domain/Support/ScanTags` + composants `scan-tags` et `scan-header`.
- **Page d'une analyse** : encart d'en-tête, puis tout ce qui est commun aux deux onglets **avant** « Rapport simple / complet » (qualité globale, évolution, analyse et plan d'action).
- **Évolution sur toutes les analyses de l'adresse** (celles de l'utilisateur seulement) : graphique SVG (qualité, responsabilité, performance, sécurité), chronologie pour passer d'une analyse à une autre, comparaison au choix (« Comparer avec » : l'analyse précédente ou n'importe quelle autre). Aussi dans le PDF. Page visiteur : même chose pour ses propres analyses.
- **Règles** : « Jugé par l'IA, peut se tromper » devient **« IA seulement »** ; « N respectées · N en échec » remplacé par le total de règles analysées, des compteurs verts / rouges / orange / gris et un **anneau** découpé en parties, de la taille de l'hexagone.
- **Invitation** : « Et N autres points à améliorer » devient **« D'autres points sont à améliorer. Voyons-les ensemble »** avec le lien de prise de rendez-vous (en-ligne, PDF).
- **Prise de rendez-vous** : lien par défaut `https://meet.brevo.com/xiahdeh` (réglable dans Réglages › Rapports).
- **Charte** : cartes blanches ; `.scans__rule`, `code` des détails et fiches en `--white-color-alt` ; **même arrondi `--radius` (8 px)** pour champs, boutons, menus, cartes (sauf les onglets). Page de comparaison : date, heure et version en tags centrés sur plusieurs lignes.
- **Libellés** : « Plannings » → **« Planification »**.
- 132 tests verts ; vérifié à l'écran (bureau et 300 px).

## 2026.11.22.6 — Interface : fond blanc, boutons carrés, logo, tout cocher, pagination partout

### API (`api/`, version `2026.11.22.5`)
- `GET /v1/scans` : `limit` jusqu'à **200** (au lieu de 100) pour les listes de 200 lignes par page.

### Site Laravel (`site/`)
- **Charte** : fond de page **blanc** ; cartes et conteneur des onglets en `--white-color-alt` (le bleu pâle `#f2f7ff`, par variable) ; barre du haut blanche.
- **Boutons carrés avec icône** (nom accessible = `aria-label` + `title`) pour « Télécharger le PDF » et le retour « Mes analyses » ; nouveau `square` sur `<x-ui::icon-button>`. Les boutons de pagination sont carrés aussi.
- **Logo** : l'image fournie remplace `xiahdeh-mark.png` (favicon, menu latéral replié, toasts, panneau de CTA du PDF) ; les états vides (« aucun résultat », « aucun planning »…) affichent le **logo entier**.
- **Libellés** : « Les analyses » devient **« Analyses »** ; l'origine « Planifiées » devient **« Plannings »**.
- **Tout cocher et actions en masse** : sur Analyses / Mes analyses, case « Sélectionner toutes les analyses de cette page », lien « Sélectionner les N résultats » (toutes pages, 200 au plus par action), « Effacer la sélection » ; actions : comparer (2 ou 3), épingler, désépingler, arrêter, supprimer. Sur Plannings : cases à cocher, tout cocher, actions en masse (pause, reprise, lancer maintenant, supprimer). Chaque élément est revérifié (propriété) avant l'action.
- **Pagination partout, 100 par page par défaut** (choix 25 / 50 / 100 / 200 sur place, page et taille dans l'adresse `?page=2&par=50`) : Analyses, Mes analyses, Plannings, Utilisateurs, Journal. Trait `Core\Support\Concerns\Paginates` + composant `<x-ui::pager>` ; une page au-delà de la dernière revient à la dernière.
- 128 tests verts, vérifié à l'écran (bureau et 320 px, sans débordement horizontal).
## 2026.11.22.5 — Supprimer un compte supprime ses analyses, numéros de compte qui se suivent

### Site Laravel (`site/`)
- **Supprimer un compte supprime aussi ses analyses et ses plannings** sur le moteur (une analyse en cours est d'abord arrêtée), puis ses sessions et ses demandes de mot de passe. Si le moteur ne répond pas, le compte est **conservé** (message à l'écran) : jamais d'analyses sans propriétaire. Modules découplés par deux événements (`UserDeleting` écouté par `scans`, `UserDeleted` écouté par `admin`).
- **Les numéros de compte se suivent** : la table `users` n'utilise plus `AUTOINCREMENT` (migration `users_ids_follow`, données conservées) et un nouveau compte prend **le plus petit numéro libre** (1, 2, 3… sans trou, y compris au milieu). Sans danger puisque plus rien ne pointe vers le numéro d'un compte supprimé : le journal d'administration garde les noms mais n'a plus le numéro.
- 122 tests verts.
## 2026.11.22.4 — Limite de 100 scans par jour, modèles Gemini

### API (`api/`, version `2026.11.22.4`)
- **Limite générale** `MAX_SCANS_PER_DAY` (100 par défaut, 0 = aucune) : au-delà de 100 scans démarrés depuis minuit (heure de Paris), tous types confondus, plus rien ne démarre ; **les scans en attente patientent jusqu'au lendemain** (ils ne sont pas refusés). Une relance d'un scan déjà démarré ne compte pas deux fois. `GET /v1/queue` indique `startedToday` et `dailyLimit`. Index sur `started_at` (migration 4).
- **Gemini** : le compteur d'appels par modèle (version .3) est retiré (la limite de scans suffit : 100 scans = environ 200 appels, loin des 500 par jour du palier gratuit des Flash-Lite). Modèle principal `gemini-flash-lite-latest`, repli `gemini-3.5-flash-lite` quand le premier reste occupé (429/5xx) après sa nouvelle tentative ; une clé refusée (403) n'essaie pas le suivant. Table `ai_usage` supprimée (migration 4).
- **Tests** : 103 (3 ignorés sans navigateur).
## 2026.11.22.2 — Gestion des analyses, plannings, rapports simple et complet, PDF, code de connexion

### API (`api/`, version `2026.11.22.2`)
- **Annulation** : `POST /v1/scans/{id}/cancel` (propriétaire ou admin) et `POST /v1/public/{token}/cancel` (le visiteur qui patiente). Nouvel état `canceled` ; un scan en cours est arrêté et son Chromium fermé aussitôt (signal d'annulation passé au pipeline) ; supprimer un scan en cours l'annule d'abord. Un résultat qui arrive après l'annulation est ignoré. **Migration 2** de la base (table `scans` reconstruite : état `canceled`, `owner`, `recipients`, `schedule_id`).
- **Propriétaire et destinataires** : `owner` (référence opaque, filtre des listes) et `recipients` (≤ 10 adresses, transmises au webhook) à la création d'un scan ; interdits au rôle `public`. Épingler est ouvert au propriétaire. Listes filtrables : plusieurs états, `owner`, `pinned`, `kind`, `schedule`.
- **Plannings** (`/v1/schedules`) : jour, semaine, mois (le 1er par défaut), année, à l'heure dite (08:00, Europe/Paris par défaut, heure d'été gérée) ; planificateur toutes les 30 s ; un planning dont le scan précédent attend encore est sauté, un tour manqué est rattrapé une fois ; « lancer maintenant ». **Les scans d'un site sous planning actif ne sont plus jamais purgés.**
- **Avant / après** : `GET /v1/scans/{id}` renvoie `previous` (scan précédent du même site, même client ; même e-mail pour un visiteur) ; `GET /v1/public/{token}` en renvoie les dates et les scores seulement.
- **`POST /v1/pdf`** (admin) : imprime un document HTML en PDF A4 dans un Chromium sans JavaScript ni réseau (seules les URL `data:` du document passent) ; un PDF à la fois et seulement s'il reste de la mémoire (sinon 503 `busy`). Le rapport porte désormais les sous-piliers de chaque règle GreenIT et Opquast. Délai du webhook porté à 60 s (le site imprime le PDF avant de répondre).
- **Tests** : 100 verts (dont le PDF réel avec Edge). `openapi.yaml` et `docs/README.md` à jour.

### Site Laravel (`site/`)
- **Menus** : Nouvelle analyse · **Les analyses** (administrateur : visiteurs, manuelles, planifiées, en masse, API) · **Mes analyses** · **Plannings**. Onglets par état (Toutes, En cours, Terminées, Échouées, Annulées, Épinglées), filtre d'origine, recherche, pagination ; **annuler, supprimer, épingler** une analyse ou plusieurs, **comparer 2 ou 3 analyses** (notes côte à côte et écarts). Bouton **Annuler** pendant l'attente (page admin et page visiteur). Chaque action revérifie la propriété de l'analyse auprès du moteur : un utilisateur ne voit ni n'agit sur celles des autres (l'administrateur voit tout).
- **Nouvelle analyse** : l'administrateur peut donner les destinataires du rapport (un prospect, un client), la langue, ou envoyer **une liste d'adresses** d'un coup (200 max). Les autres utilisateurs ne peuvent envoyer de rapport qu'à leur propre adresse.
- **Plannings** : nom du suivi, site, fréquence, jour, heure, destinataires multiples, actif/en pause, lancer maintenant ; le rapport part à chaque échéance à tous les destinataires (un seul message).
- **Rapport simple** (celui des prospects et des visiteurs) : note et phrase de bilan, évolution depuis l'analyse précédente, analyse rédigée, **les 5 premiers points de chaque outil** (clic = panneau latéral avec objectifs, solutions et moyens de contrôle, textes de la v1), bandeau bleu de prise de rendez-vous (page réglable dans Réglages > Rapports).
- **Rapport complet** (administrateur, onglet à côté du rapport simple) : piliers et sous-piliers cliquables, outils de chaque sous-pilier avec leur note, toutes les règles (à corriger / respectées / toutes), PageSpeed mobile/ordinateur, panneau latéral par règle (adresse partageable `?regle=…`).
- **PDF** : bouton « Télécharger le PDF » (admin et visiteur) ; page de couverture, résultats, évolution, analyse, points à améliorer, invitation à prendre rendez-vous ; imprimé par le moteur. **L'e-mail du rapport** joint ce PDF, ajoute la phrase de bilan et le bandeau de rendez-vous ; si le moteur est occupé, l'e-mail part sans PDF (avec le lien).
- **Iframe par sous-pilier** : `/scanner?section=sobriety` (ou accessibility, efficiency, visibility, stability, conformity) : le rapport affiche ce sous-pilier et ses outils.
- **Comptes** : **code de connexion à 6 chiffres envoyé par e-mail** (obligatoire pour les administrateurs, facultatif pour les autres ; 10 min, 5 essais, 3 envois) ; **inscription avec validation** (fermée par défaut ; ouverte par l'administrateur, chaque compte attend d'être validé ou refusé dans Administration > Utilisateurs, avec e-mails).
- 119 tests verts, `pint`, `phpstan`, `xiahdeh:lang:check`.

### Infra
- Client moteur `site` : webhook vers `https://app.xiahdeh.com/api/v1/webhooks/engine` ; son secret va dans `site/.env` (`ENGINE_WEBHOOK_SECRET_SITE`). `XIAHDEH_2FA_ADMINS=false` coupe le code des administrateurs (dépannage). `XIAHDEH_BOOKING_URL` : page de rendez-vous par défaut.
## 2026.11.22.1 — Formulaire public, e-mail de marque, analyse rédigée, rapport imprimable

### API (`api/`, version `2026.11.22.1`)
- **Étape `analysis`** (toujours la dernière, facultative) : Gemini rédige un résumé en langage courant (600 caractères au plus) et 3 à 5 actions classées par priorité (titre, bénéfice, sous-pilier, effort), dans la langue du scan. Il ne reçoit que des chiffres et des titres de règles (aucun texte du site scanné) ; la réponse est contrainte par un schéma JSON puis nettoyée et bornée. Rapport : `analysis`, ou `errors.analysis` si l'IA a échoué. Sans `GEMINI_API_KEY`, pas d'analyse. Écrite en français et en anglais sur des données réelles (2,8 s).
- Le transport Gemini est factorisé (`geminiClient.js` : en-tête de clé, une nouvelle tentative sur 429/5xx), partagé avec l'étape `gemini`. Nouveaux fichiers de données `opquastPrompt.json` / `greenitTitles.json` (titres du référentiel en français, CC BY-SA).
- **Tests** : 77 verts + 1 ignoré. `openapi.yaml` (schéma `Analysis`, étape `analysis`) et `docs/README.md` mis à jour.

### Site Laravel (`site/`)
- **Formulaire public `/scanner`** pour l'iframe de `www.xiahdeh.com` : adresse, e-mail, consentement, **Cloudflare Turnstile** vérifié côté serveur (fermé si les clés manquent) ; 10 essais / 10 min par IP, 5 rapports / heure par e-mail ; le scan part avec le client moteur `site-public` (rôle `public`).
- **Page de résultat visiteur `/rapport/{token}`** : progression en direct, puis note, piliers et analyse rédigée (pas de détail technique) ; dans la langue du scan.
- **E-mail de marque** à la fin du scan (ou à son échec définitif) : webhook du moteur `POST /api/v1/webhooks/engine`, signature HMAC vérifiée en temps constant, horodatage ≤ 5 min, déduplication par identifiant d'événement, 5xx si l'envoi échoue (le moteur réessaie jusqu'à 7 jours). HTML en tables avec la charte + version texte.
- **Cadrage en iframe** limité aux pages visiteur et au site `www` (`XIAHDEH_EMBED_ANCESTORS`) : middleware `embeddable` ; tout le reste reste `X-Frame-Options: DENY`. Turnstile n'est autorisé (CSP) que sur le formulaire.
- **Rapport détaillé** (administration) : carte d'analyse et d'actions, tableau PageSpeed (mobile / ordinateur), en-têtes de sécurité. Bouton **Imprimer ou enregistrer en PDF** avec feuille de style d'impression (`05-print.css`).
- Nettoyage : composants `progress`, `scores`, `analysis` partagés entre les pages admin et visiteur ; entête/pied de `guest` et `embed` factorisés (`layouts/partials`) ; `StartScan::acceptable()` partagé. 79 tests verts (18 nouveaux), `pint`, `phpstan`, `xiahdeh:lang:check`.

### Infra
- **Client moteur `site-public`** (rôle `public`) avec webhook `https://app.xiahdeh.com/api/v1/webhooks/engine` ; sa clé et son secret de webhook vont dans `site/.env` du VPS (`ENGINE_PUBLIC_KEY`, `ENGINE_WEBHOOK_SECRET`), jamais dans le dépôt.

## 2026.11.22 — Opquast lu par l'IA (Gemini)

### API (`api/`, version `2026.11.22`)
- **Nouvelle étape `gemini`** (facultative, après `page` et `security_headers`) : Gemini (`gemini-3.1-flash-lite`, température 0, réponse JSON contrainte par un schéma) juge les règles Opquast que ni le HTML ni les sondes ne tranchent (218 sur 245 pour www.xiahdeh.com). L'étape `opquast` fusionne ensuite : **les verdicts programmatiques gardent le dernier mot**. Sur www.xiahdeh.com : 207 règles tranchées sur 245 (dont 180 par l'IA) en 9 s d'appel, donc Opquast **vote désormais dans les notes** (seuil de 100 règles).
- **Garde-fous** : le HTML de la page est une donnée hostile : encadré par des balises, le modèle a l'ordre de ne jamais lui obéir ; on ne garde que les ids demandés, les statuts valides, une raison de 150 caractères au plus et seulement pour un échec ; clé dans l'en-tête `x-goog-api-key`, jamais dans l'URL ; une seule nouvelle tentative sur 429/5xx. En cas d'échec de l'IA, le scan se termine avec les règles programmatiques (`errors.gemini` dans le rapport). Sans `GEMINI_API_KEY`, l'étape se termine sans rien juger. « Dans le doute, `passed` » (comme en v1) : l'IA est indulgente.
- **Données** : `src/tools/opquastPrompt.json` (titres et moyens de contrôle Opquast en français, tirés de la v1, CC BY-SA) ; `GEMINI_MODEL` vaut `gemini-3.1-flash-lite` par défaut.
- **Tests** : 73 verts + 1 ignoré (7 nouveaux : nettoyage du HTML, prompt, tri des verdicts, clé en en-tête, nouvelle tentative, réponse bloquée). `npm audit` : 0 vulnérabilité, `npm outdated` : rien.
- `openapi.yaml` et `docs/README.md` mis à jour (étape `gemini`, règles `ai`, phrase de l'IA non fiable).

### Site Laravel (`site/`)
- Nouvelle étape « Lecture de la page par l'IA » dans la progression ; la raison donnée par l'IA s'affiche en texte (échappé), pas en code ; mention que ces règles viennent d'une IA qui peut se tromper ; message si l'étape a échoué. 61 tests verts, `pint`, `phpstan`, `xiahdeh:lang:check`.

## 2026.11.21.4 — Préparation des variables d'environnement (clés)

### Infra
- **`api/.env.example`** : `GEMINI_API_KEY` et `GEMINI_MODEL` documentés. Le modèle `gemini-3.1-flash-lite` a été vérifié avec la clé (liste des modèles et appel de test). Le moteur ne lit pas encore ces variables : l'analyse Opquast par Gemini est à venir.
- **`site/.env.example`** : `TURNSTILE_SITE_KEY` / `TURNSTILE_SECRET_KEY` (anti-robots du formulaire public) et rappel des réglages SMTP Infomaniak.
- **Local** : clés de test publiées par Cloudflare pour Turnstile (le widget réussit toujours).
- **VPS** : `TURNSTILE_SITE_KEY` / `TURNSTILE_SECRET_KEY` ajoutées à `site/.env` (copie de sauvegarde `.env.bak-…` à côté ; droits `600`). Rien n'est redéployé ni redémarré : aucune ligne de code ne les lit encore. Les clés PageSpeed et Gemini y étaient déjà. - **SMTP Infomaniak activé en production** : `MAIL_MAILER=smtp` (hôte, port 587 STARTTLS, boîte d'envoi, expéditeur) dans `site/.env` du VPS, sauvegarde `.env.bak-mail-…` à côté. Conteneur `site` recréé (`--force-recreate`) ; un e-mail de test est bien parti vers contact@xiahdeh.com. Les liens de mot de passe (création de compte, oubli) partent désormais par e-mail réel. En local, `MAIL_MAILER=log` reste.

## 2026.11.21.3 — GreenIT et Opquast (partie programmatique)

### API (`api/`, version `2026.11.21.2`)
- **Étape `page`** : récupère la page comme un navigateur (compressée, redirections suivies, plafond 3 Mo) et lance les sondes du serveur : `robots.txt`, `sitemap.xml`, page 404 (statut et page personnalisée), `www` / sans `www`, négociation de langue, redirection mobile, compression, cache, charset. Ajoute le validateur W3C et l'hébergement vert (Green Web Foundation), deux services publics sans clé ; une sonde en échec vaut « inconnu », jamais un verdict.
- **Étape `greenit`** : les 119 règles du Référentiel Web Écoresponsable. 34 sont mesurables depuis une URL (requêtes de la visite, HTML, sondes, PageSpeed, en-têtes) ; les 85 autres (conception, backend, process) restent `skipped` et ne comptent jamais. Une donnée manquante laisse la règle `skipped`, jamais `failed`.
- **Étape `opquast`** : les 245 règles Opquast. 27 sont tranchées sans IA (HTML et sondes) ; les autres attendent Gemini (clé à fournir). Opquast ne vote dans les notes qu'à partir de 100 règles tranchées : avec 27 règles seulement, un sous-pilier serait noté sur une poignée de contrôles.
- **Notes** : GreenIT vote dans chaque sous-pilier lié à ses règles (comme dans la v1).
- **Pipeline** : les étapes ont des dépendances (`needs`) : `greenit` attend `page`, `browser`, PageSpeed et les en-têtes ; `opquast` attend `page`. Une dépendance en échec n'arrête rien, l'étape travaille avec ce qui existe.
- **Format du rapport** : le moteur renvoie des identifiants de règles, un statut, la valeur mesurée, son seuil et quelques éléments en cause, **sans libellés** (le texte appartient à qui affiche : le site, un partenaire, le PDF). `tools.greenit` / `tools.opquast` = `{ evaluated, rules }`.
- **Navigateur** : l'étape `browser` renvoie aussi un résumé de chaque requête (type, protocole, compression, cache, cookie) ; `safeRequest` sait décompresser gzip, deflate et brotli avec plafond sur les octets décompressés, et compte les redirections.
- **Tests** : 66 verts (GreenIT, Opquast, scoring, EcoIndex) + le test SSRF du navigateur. Vérifié en local sur www.xiahdeh.com : 29 règles GreenIT et 27 règles Opquast tranchées, 40 requêtes, HTTP/2 et HTTP/3 reconnus.
- `openapi.yaml`, `docs/README.md` mis à jour.

### Site Laravel (`site/`)
- Deux nouvelles cartes de résultat : **Éco-conception (GreenIT)** et **Qualité web (Opquast)** (règles vérifiées sur le total, règles en échec avec valeur mesurée, seuil et éléments en cause ; 10 d'abord, bouton « Afficher plus »). Le contenu du site scanné est échappé.
- **Catalogues** des titres de règles en français et en anglais (`modules/Scans/resources/catalog/`, tirés de la v1 ; le français comble les 8 titres GreenIT absents en anglais) ; mention de la licence CC BY-SA des deux référentiels.
- Nouvelles étapes dans la progression ; message quand `page` a échoué. 60 tests verts, `pint`, `phpstan`, `xiahdeh:lang:check`.

## 2026.11.21.2 — EcoIndex et Axe : première brique du moteur complet

### API (`api/`, version `2026.11.21.1`)
- **Nouvelle étape `browser`** (facultative) : une seule visite de la page dans Chromium (Playwright) mesure l'EcoIndex (éléments du DOM, requêtes, octets compressés sur le réseau, y compris les iframes) puis lance axe-core (WCAG 2.0 à 2.2 A/AA + bonnes pratiques). Mêmes pauses et même défilement que le scraper EcoIndex de référence. Si elle échoue, le scan se termine sans ces deux outils et le rapport porte `errors.browser`.
- **Rapport** : `tools.ecoindex` (score, note A–G, DOM, requêtes, Mo, eau, gaz, images surdimensionnées) et `tools.axe` (règles en échec triées par gravité, 10 éléments au plus par règle, extraits de 300 caractères ; règles réussies sans détail).
- **Notes** : Axe vote pour l'accessibilité (part de règles réussies), EcoIndex pour la sobriété, chacun comme une voix au même titre que PageSpeed Insights.
- **Sécurité** : le navigateur lit une page hostile. Toute requête qu'il émet (page, redirections, sous-ressources) est interceptée et refusée si l'hôte ne se résout pas vers une adresse publique (`resolvesToPublic`) ; WebSockets bloqués, service workers et téléchargements désactivés, délai maximal de l'ensemble de la visite. `bypassCSP` n'est utilisé que pour injecter axe-core. Limite connue : une réponse DNS qui change entre notre vérification et celle de Chromium (rebinding) n'est pas couverte.
- **Dépendances** : `playwright-core` 1.65.1, `axe-core` 4.14.1, `express-rate-limit` 8.7.5 ; `npm audit` : 0 vulnérabilité. Variable facultative `BROWSER_PATH` (Chromium de développement ; en local, Edge convient).
- **Tests** : 54 verts (EcoIndex, scoring avec Axe/EcoIndex) + un test SSRF du navigateur lancé avec `BROWSER_PATH`. Vérifié en local sur www.xiahdeh.com (EcoIndex D, 3 règles Axe en échec, 11 s) ; `127.0.0.1`, `localhost` et `169.254.169.254` refusés.
- `openapi.yaml`, `docs/README.md` et `.env.example` mis à jour.

### Site Laravel (`site/`)
- La page de résultat affiche deux cartes : **Impact environnemental (EcoIndex)** (hexagone A–G avec sa couleur, DOM, requêtes, poids, eau, gaz) et **Accessibilité (axe-core)** (règles en échec par gravité, 10 au plus ; un lien n'est affiché que s'il pointe vers dequeuniversity.com). Un message dit quand les mesures de la page n'ont pas pu être faites (l'erreur technique reste côté moteur). Nouvelle étape « Mesures de la page » dans la progression.
- Nettoyage : classe `chip--energy` supprimée (inutilisée, couleur en dur).
- 57 tests verts, `pint`, `phpstan`, `xiahdeh:lang:check`.

### Infra
- **Image du moteur** : Chromium « headless shell » installé par Playwright (`/ms-playwright`) avec ses bibliothèques système. `/tmp` du conteneur (lecture seule) devient un `tmpfs` de 256 Mo pour le profil du navigateur, compté dans la limite de 1,25 Go.

## 2026.11.21.1 — Vraie charte XIAHDEH (logo, police, couleurs)

### Site Laravel (`site/`)
- **Logo officiel** (`xiahdeh-logo-horizontal-bleu.png` de www.xiahdeh.com) à la place du logo de remplacement : `img/xiahdeh-logo.png` (320 px, 18 Ko) et `img/xiahdeh-mark.png` (le globe seul, 160 px, pour le menu replié, le favicon, les toasts et les pages vides). Les anciens SVG sont supprimés ; dimensions des `<img>` corrigées (le logo est plus large que haut).
- **Police DM Sans** (la même, variable, que www.xiahdeh.com) à la place d'Inter ; préchargée sur toutes les pages, y compris la connexion. `fonts/inter.ttf` supprimé.
- **Couleurs relevées sur www.xiahdeh.com** : primaire `#117db0`, secondaire `#90d4f4`, tertiaire (beige des survols, pastilles et barres) `#e6e6dc`, noir `#000`, fond de page `#f2f7ff` (aussi `theme-color`). L'initiale des avatars passe en `--primary-dark` : le secondaire clair n'y serait pas lisible. Gris neutre et notes A–F inchangés (contraste AA).
- Vérifié : 55 tests verts, `pint`, `phpstan` (0 erreur), `xiahdeh:lang:check`.

## 2026.11.21 — Redémarrage : Laravel à la place de WordPress, tout sur `app.xiahdeh.com`

Le plugin WordPress est abandonné (conservé dans `BACKUP/php-v2/`, marqué obsolète). Le projet est réorganisé en trois briques : `api/` (moteur Node), `site/` (Laravel) et le `docker-compose.yml` + `Caddyfile` racine. `api.xiahdeh.com` disparaît : l'API est servie sous **`https://app.xiahdeh.com/v1`**, le site sur le même domaine.

### API (`api/`)
- **Déplacée** depuis `app-v2/` (copie, historique conservé dans `BACKUP/`), version `2026.11.21`.
- **Adresse** : `https://app.xiahdeh.com/v1` (contrat inchangé, seul le nom d'hôte change) ; `openapi.yaml`, `docs/README.md`, commentaires et exemples mis à jour, plus aucune mention d'`api.xiahdeh.com` ni de WordPress (clients d'exemple : `site`, `site-public`).

### Site Laravel (`site/`)
- **Nouvelle application** Laravel 13 / Livewire 4 / SQLite, coquille reprise de `caravane-immo` (UI kit, menu latéral repliable, barre du bas mobile, onglets, toasts, CSP stricte, langues fr/en, erreurs de marque), **sans** ses modules métier (bulles, crédits, messagerie, signatures, paiements, carte, notifications, mode client, PWA).
- **Charte XIAHDEH** : tokens (bleu `#117db0`, texte `#0f172a`, fond `#f4f7fb`, police Inter, notes A–F), logo et favicon **de remplacement** en SVG (hexagones).
- **Module `accounts`** : connexion (limitée), mot de passe oublié/réinitialisé, « Mon compte » (nom, e-mail avec mot de passe, mot de passe), liste des utilisateurs en administration (créer — lien de choix du mot de passe envoyé —, suspendre, rôle, supprimer, journalisé). Pas d'inscription publique. Commande `xiahdeh:user:create`.
- **Module `scans`** : formulaire de scan (adresse normalisée, validée ici puis par le moteur, limite d'essais), suivi en direct (barre `<progress>`, étapes, interrogation seulement tant que le scan tourne), liste « Mes analyses », résultat avec badges hexagonaux (qualité, 3 piliers, 6 sous-piliers). Client `Engine` : clé côté serveur, erreurs du moteur traduites en messages clairs, panne du moteur sans page d'erreur.
- **Module `admin`** : journal des actions sensibles (conservé).
- **Noyau allégé** : suppression du code inutilisé (mode client, registres de notifications/canaux/blocage, export de données, traitement d'image, enregistrement automatique), service de fichiers `storage/` désactivé.
- **Tests** : 55 tests verts (comptes, scans avec `Http::fake`, menus, langues, CSP, isolation des modules, traductions), `phpstan` à 0 erreur, `pint`.
- **Vérifié de bout en bout en local** : site → moteur local → création, lecture, liste, 404 et refus d'hôte privé.

### Infra
- **`docker-compose.yml` + `Caddyfile`** à la racine : Caddy (HTTPS auto, `/v1/*` → moteur, reste → site), image du site (FrankenPHP, SQLite en volume), moteur (inchangé : lecture seule, 1,25 Go max). Caddy reconnaît les plages Cloudflare pour l'IP réelle (nuage orange).
- **Dockerfile du site** et entrypoint réécrits (SQLite, migrations au démarrage, garde `xiahdeh:modules`).
- **Documentation** : `CLAUDE.md` (racine et `site/`) réécrits pour la nouvelle organisation.

### À savoir
- La clé PageSpeed répond `403` depuis le poste de développement (quel que soit le `Referer`) mais `200` depuis le VPS : elle est limitée au serveur. Les vrais scans se testent donc sur le VPS.
