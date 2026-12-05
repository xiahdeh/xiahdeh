# XIAHDEH App

Scanner de qualité web (responsabilité, performance, sécurité), servi sur **https://app.xiahdeh.com**.

| Dossier | Rôle |
|---|---|
| [`api/`](api/) | Moteur de scan (Node.js), API générique sous `/v1` — contrat dans [`api/docs/openapi.yaml`](api/docs/openapi.yaml) |
| [`site/`](site/) | Application web (Laravel 13, Livewire 4, SQLite) : connexion, compte, administration, formulaire de scan, suivi, résultats |
| `docker-compose.yml`, `Caddyfile` | Pile de production : Caddy (HTTPS, `/v1/*` → moteur, reste → site), site, moteur |
| `BACKUP/` | Ancienne version (plugin WordPress, v1, maquettes, références) — lecture seule |

Conventions, commandes de développement et règles du projet : [`CLAUDE.md`](CLAUDE.md) (et [`site/CLAUDE.md`](site/CLAUDE.md)). Historique : [`CHANGELOG.md`](CHANGELOG.md).

## Production (VPS)

```bash
cd /opt/apps/xiahdeh
sudo docker compose build && sudo docker compose up -d
sudo docker compose exec engine node bin/clients.js list
sudo docker compose exec site php artisan xiahdeh:user:create contact@example.com "Nom" --admin
```

Fichiers qui ne vivent que sur le serveur : `site/.env`, `api/.env`, `api/data/`.

Le moteur et le site portent **le même numéro de version** (`.\bin\version.ps1`). Le site peut aussi se mettre à jour depuis *Administration > Système* avec un ZIP signé (FTP ou Release GitHub) : voir [`site/docs/UPGRADING.md`](site/docs/UPGRADING.md).
