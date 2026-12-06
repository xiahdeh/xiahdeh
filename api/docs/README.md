# API XIAHDEH Scan — v1

API serveur à serveur du scanner de qualité web : on lui donne une URL, elle renvoie des scores
(accessibilité, sobriété, performance, sécurité…) et un rapport. Elle est servie sur
`https://app.xiahdeh.com`, préfixe `/v1`. Le contrat complet est dans [`openapi.yaml`](openapi.yaml)
(OpenAPI 3.1).

L'API ne connaît aucun site en particulier : le site Laravel, un autre site PHP
ou un tiers l'appellent de la même façon. Elle conserve tout (scans, rapports, planning, clients) ;
celui qui l'appelle n'a rien à stocker.

## Authentification et rôles

Chaque appelant est un **client** avec une clé, à envoyer dans l'en-tête `X-API-Key`.
La clé est secrète : elle reste côté serveur, jamais dans une page ou un script navigateur.

| Rôle | Peut | Usage typique |
|---|---|---|
| `public` | créer un scan (e-mail + consentement obligatoires), lire la vue visiteur des scans **qu'il a créés** | pages ouvertes aux visiteurs |
| `client` | tout ce que fait `public`, plus lister, lire en détail et supprimer **ses** scans | un tiers (prévu, non utilisé aujourd'hui) |
| `admin` | tout : tous les scans, import en masse, épinglage, file d'attente | l'administration du propriétaire |

Un client qui demande le scan d'un autre reçoit `404` (pas `403`), pour ne pas révéler son existence.
Aujourd'hui : un client `admin` (`site`) utilisé par le site Laravel, et un client `public` prévu pour les pages visiteurs. La clé
`public` est celle des pages visiteurs : même si elle fuitait, elle ne permet ni de lister ni de supprimer.

### Gérer les clients (sur le VPS)

Les clés et les webhooks sont en base. On les gère avec un petit outil, depuis le dossier de l'application :

```bash
docker compose exec engine node bin/clients.js create --name site  --role admin  --webhook-url https://app.xiahdeh.com/…
docker compose exec engine node bin/clients.js create --name site-public --role public
docker compose exec engine node bin/clients.js list
docker compose exec engine node bin/clients.js rotate-key  --name site-public
docker compose exec engine node bin/clients.js set-webhook --name site --webhook-url https://…   # sans URL : supprime
docker compose exec engine node bin/clients.js revoke      --name site-public
```

La clé (`xhd_` + 64 caractères) et le secret de webhook ne sont affichés **qu'à la création**
(ou à la rotation) : la base ne garde que l'empreinte de la clé. Une clé perdue se remplace avec `rotate-key`.

## Utilisation

```bash
# Lancer un scan avec la clé « public » (e-mail et consentement obligatoires)
curl -X POST https://app.xiahdeh.com/v1/scans \
  -H "X-API-Key: $KEY" -H "Content-Type: application/json" \
  -d '{"url":"https://www.example.com/","email":"visiteur@example.com","consent":true,"locale":"fr"}'
# → 202 {"id":"…","token":"…","status":"queued","position":0}

# Suivre le scan et lire le rapport (vue visiteur, par jeton)
curl https://app.xiahdeh.com/v1/public/$TOKEN -H "X-API-Key: $KEY"
```

```php
// Depuis PHP (Laravel : Http::withHeaders([...])->post() fonctionne de la même façon)
$ch = curl_init('https://app.xiahdeh.com/v1/scans');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => ['X-API-Key: ' . $key, 'Content-Type: application/json'],
    CURLOPT_POSTFIELDS => json_encode(['url' => $url, 'email' => $email, 'consent' => true]),
    CURLOPT_TIMEOUT => 15,
]);
$scan = json_decode(curl_exec($ch), true); // ['token' => …, 'position' => …]
```

Principaux appels (détail dans `openapi.yaml`) :

| Appel | Rôles | Rôle de l'appel |
|---|---|---|
| `GET /health` | aucune clé | état du service |
| `GET /v1/me` | tous | identifiant, nom et rôle de la clé, version du moteur |
| `POST /v1/scans` | tous | lancer un scan |
| `GET /v1/public/{token}` | tous | progression + rapport (vue visiteur) |
| `GET /v1/scans` | client, admin | liste paginée (`limit`, `offset`, `status`, `owner` et `kind` — plusieurs valeurs séparées par des virgules —, `pinned`, `schedule`, `host`, `q` (+ `q_owner`, propriétaires qui correspondent aussi à la recherche) ; l'administrateur peut ajouter `client` ou `not_client` pour ne voir que les scans d'un client, ou de tous les autres) |
| `GET /v1/scans/{id}` · `DELETE` | client, admin | détail + rapport + `previous` (le scan précédent du même site) + `history` (toute la série du même propriétaire) · suppression |
| `POST /v1/scans/{id}/cancel` | client, admin | annuler un scan en file ou en cours |
| `POST /v1/public/{token}/cancel` | tous | annuler le scan dont on connaît le jeton |
| `POST /v1/scans/bulk` | admin | jusqu'à 500 URL, priorité la plus basse ; la réponse donne `batch`, l'identifiant de la liste (filtre `batch` de `GET /v1/scans`) |
| `POST /v1/scans/{id}/pin` | client, admin | épingler (jamais purgé) |
| `GET/POST /v1/schedules` · `GET/PATCH/DELETE /v1/schedules/{id}` · `POST …/run` | client, admin | plannings : un scan récurrent (jour, semaine, mois, année, à l'heure dite) dont le rapport est envoyé aux `recipients` |
| `POST /v1/pdf` | admin | imprime un document HTML en PDF (voir ci-dessous) |
| `GET /v1/queue` | admin | file d'attente et stockage |
| `GET /v1/stats` | admin | durée moyenne d'un scan, sur tous les scans terminés depuis toujours (gardée même si les anciens scans sont purgés) |

Un scan passe par `queued` → `running` → `done`, `error` ou `canceled`. Pendant l'exécution, `progress` (0-100)
et `steps` indiquent l'avancement ; interroger `GET /v1/public/{token}` toutes les 2 à 3 secondes suffit.
Un scan en échec est relancé 3 fois (après 1, 5 puis 10 minutes) avant de passer en `error`.

Identifiants : `id` (interne, à ne jamais exposer aux visiteurs) et `token` (lien de partage, 128 bits).

Étapes (`steps`) : `security_headers`, `psi_mobile`, `psi_desktop` (obligatoires : un échec relance le scan), puis les étapes
facultatives : `browser` (EcoIndex + axe-core dans un Chromium du serveur), `page` (code HTML, sondes du serveur, validateur W3C,
hébergement vert), `greenit` et `opquast` (règles évaluées à partir des étapes précédentes) ; `gemini` lit la page avec une IA pour les
règles Opquast que ni le HTML ni les sondes ne tranchent (sans clé `GEMINI_API_KEY`, l'étape se termine sans rien juger). Le résumé et le plan
d'action ne viennent plus du moteur (plus d'étape `analysis` depuis 2026.12.05.25) : le site les écrit d'après les notes. Une étape facultative en échec
n'arrête pas le scan : le rapport porte `errors.<étape>` et les outils qui en dépendent sont réduits ou absents.
Le rapport (`tools`) contient `pagespeedinsights`, `securityheaders`, `ecoindex`, `axe`, `greenit` et `opquast`.

## Propriétaire, destinataires, plannings, annulation

- **`owner`** : à la création d'un scan ou d'un planning, un client (`client`, `admin`) peut donner une référence opaque (≤ 64 caractères : `[\w.:@-]`), par
  exemple l'identifiant d'un utilisateur de son application. Elle ne sert qu'à filtrer les listes (`GET /v1/scans?owner=…`) ; **qui a le droit de voir quoi
  reste à la charge du client** (le moteur ne connaît que ses propres clients). Le rôle `public` ne peut pas en donner.
- **`recipients`** (≤ 10 adresses) : les personnes qui doivent recevoir le rapport. Le moteur n'envoie aucun e-mail : le webhook du client les reçoit dans
  `scan.finished`, c'est à lui d'écrire le message.
- **Liste** (`POST /v1/scans/bulk`) : les scans d'une même requête partagent un `batch`. Chaque événement le porte, avec `batchOpen` (analyses de la liste encore
  en attente ou en cours, relances comprises) : sur le dernier événement de la liste `batchOpen` vaut 0, c'est le moment d'envoyer **un seul** message pour
  toute la liste (`GET /v1/scans?batch=…` donne ses analyses). Annuler la dernière analyse en attente envoie `scan.canceled`, pour que la liste puisse se clore.
- **Plannings** : `frequency` (`daily`, `weekly`, `monthly` — le 1er par défaut —, `yearly`), `time` (`HH:MM`, 08:00 par défaut), `day`, `month`, `timezone`
  (`Europe/Paris` par défaut ; l'heure d'été est gérée), `startsAt` et `endsAt` facultatifs (millisecondes : le planning commence à la première occurrence à partir du début et s'arrête après la fin ; `nextRunAt` vaut alors `null`). Toutes les 30 secondes le moteur lance les scans échus (type `schedule`, priorité sous les visiteurs et les
  scans manuels). Un planning dont le scan précédent attend encore est sauté pour ce tour ; un tour manqué pendant un arrêt est rattrapé une seule fois. Les scans
  d'un site sous planning actif ne sont jamais purgés.
- **Annulation** : un scan en file ou en cours passe à `canceled` (il reste dans la liste) ; s'il tournait, son navigateur est fermé aussitôt. Supprimer un scan en
  cours l'annule d'abord.
- **Avant / après** : `GET /v1/scans/{id}` renvoie `previous`, le scan terminé qui précède celui-ci pour le même client et le même site (pour un visiteur
  `public`, le même e-mail), avec ses scores, et `history` : toute la série (même client, même adresse, **même propriétaire** `owner` ou même e-mail ; 100 au plus,
  de la plus ancienne à la plus récente, celle-ci comprise) pour tracer une évolution sans jamais mêler les analyses d'autres utilisateurs. Chaque scan porte
  `engineVersion` (la version du moteur qui l'a fait).
- **PDF** : `POST /v1/pdf {"html": "…"}` (admin) imprime un document HTML autonome en PDF A4 (polices et images en `data:`) dans un navigateur sans JavaScript et sans
  accès au réseau. Un PDF à la fois, et seulement s'il reste de la mémoire : sinon `503 {"error":"busy"}` avec `Retry-After`, à réessayer ou à remplacer par un lien.

## Webhook (fin de scan)

Si le client a une URL de webhook, l'API y envoie un `POST` JSON quand un scan est terminé
(`scan.finished`) ou définitivement en échec (`scan.failed`) ; `scan.canceled` ne part que si l'annulation règle la dernière analyse en attente d'une liste. Les événements sont stockés avant l'envoi
et réessayés avec un délai croissant jusqu'à 7 jours : une panne du site ne perd rien.

En-têtes : `X-Xiahdeh-Event`, `X-Xiahdeh-Event-Id`, `X-Xiahdeh-Timestamp` (secondes),
`X-Xiahdeh-Signature` (`sha256=` + HMAC-SHA256 de `<timestamp>.<corps brut>`).

```php
$body = file_get_contents('php://input');
$ts   = $_SERVER['HTTP_X_XIAHDEH_TIMESTAMP'] ?? '';
$sig  = $_SERVER['HTTP_X_XIAHDEH_SIGNATURE'] ?? '';
$expected = 'sha256=' . hash_hmac('sha256', $ts . '.' . $body, $secret);

if (!hash_equals($expected, $sig) || abs(time() - (int) $ts) > 300) { http_response_code(401); exit; }
// Dédoublonner par X-Xiahdeh-Event-Id (une livraison peut être répétée), puis répondre 2xx.
```

## Erreurs et limites

- Erreur : statut HTTP + `{"error":"<code>"}` ; les codes sont stables (liste dans `openapi.yaml`).
- `400` donnée invalide · `401` clé invalide ou révoquée · `403` rôle insuffisant · `404` introuvable (ou non à vous)
  · `429` trop de scans en attente pour cet e-mail (3) ou limite de débit (600 requêtes/minute par adresse IP)
  · `507` stockage plein.
- URL scannées : http(s), ports 80/443, hôte public uniquement (les adresses privées, locales ou réservées sont refusées).
- Stockage : plafond de 5 Go ; au-delà, les plus anciens scans sont supprimés (sauf épinglés).

## Évolutions prévues (non disponibles en v1)

Comparaison de scans (`/v1/compare`), historique d'un site, sites et destinataires, planification des scans,
rapport allégé en langage courant pour le rôle `public`, restriction des clients par adresse IP.
