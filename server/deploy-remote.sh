#!/usr/bin/env bash
# Runs ON THE VPS, called by bin/deploy.sh (which first copies it and the archive to /tmp). Back up, replace the code, rebuild the images,
# restart, then check: a few lines of output on purpose. Usage: deploy-remote.sh <version>
set -eu
VERSION="${1:?version}"
APP=/opt/apps/xiahdeh
STAGE=/tmp/xiahdeh-stage
ARCHIVE=/tmp/xiahdeh-deploy.tgz
# What belongs to the server alone: never touched, never deleted.
EXCLUDES=(--exclude=/site/.env --exclude='/site/.env.bak*' --exclude=/api/.env --exclude='/api/.env.bak*' --exclude=/api/data
          --exclude=/site/storage --exclude=/notes --exclude=/.claude --exclude=/updates)

BACKUP="/opt/backups/pre-$VERSION-$(date +%Y%m%d-%H%M%S)"
sudo mkdir -p "$BACKUP"
sudo cp -a /var/lib/docker/volumes/xiahdeh_site_storage/_data/database "$BACKUP/site-database"
sudo sh -c "cp -a $APP/api/data/*.sqlite* $BACKUP/ 2>/dev/null || true"
sudo cp -a $APP/site/.env "$BACKUP/site.env"
sudo cp -a $APP/api/.env "$BACKUP/api.env"
sudo chmod -R go-rwx "$BACKUP"
echo "backup   $BACKUP ($(sudo du -sh "$BACKUP" | cut -f1))"

sudo rm -rf $STAGE && mkdir $STAGE && tar -xzf $ARCHIVE -C $STAGE
deleted=$(sudo rsync -a --delete -n -i "${EXCLUDES[@]}" $STAGE/ $APP/ | grep -c '^\*deleting' || true)
echo "files    $deleted deleted by the sync (anything else than a retired file: stop here)"
sudo rsync -a --delete "${EXCLUDES[@]}" $STAGE/ $APP/
sudo bash $APP/server/install-updater.sh > /dev/null
cd $APP

if ! sudo docker compose build --pull > /tmp/build.log 2>&1; then
  tail -n 25 /tmp/build.log
  echo "BUILD FAILED: the old containers are still running (code on disk is the new one)."
  exit 1
fi
# Images we do not build (Caddy) are pulled too: a deploy is the moment the whole stack gets its base-image fixes.
sudo docker compose pull -q --ignore-buildable > /dev/null 2>&1 || echo "WARN  could not pull the base images"
sudo docker compose up -d > /dev/null 2>&1
for _ in $(seq 1 30); do
  [ "$(sudo docker ps --filter health=healthy -q | wc -l)" -ge 2 ] && break
  sleep 10
done
sudo docker ps --format 'containers  {{.Names}} {{.Status}}'
sudo docker logs site 2>&1 | grep -E '^Code:' | tail -1
sleep 50 # the scheduler's heartbeat
sudo docker exec site php -r '
  require "/app/vendor/autoload.php"; $a = require "/app/bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
  $beat = Illuminate\Support\Facades\Cache::get(Modules\Admin\Console\Heartbeat::CACHE_KEY);
  echo "heartbeat  ".($beat ? (time() - $beat["at"])." s ago" : "NONE")."\n";
  $http = Illuminate\Support\Facades\Http::withHeaders(["X-API-Key" => config("xiahdeh.engine.key")]);
  $base = rtrim(config("xiahdeh.engine.url"), "/");
  echo "engine     ".$http->get("$base/v1/me")->json("version")."\n";
  $stats = $http->get("$base/v1/stats");
  echo "scan time  ".$stats->status()." ".$stats->body()."\n";'
echo "site       $(sudo docker exec site cat /app/VERSION)  login $(curl -s -o /dev/null -w '%{http_code}' https://app.xiahdeh.com/connexion)  up $(curl -s -o /dev/null -w '%{http_code}' https://app.xiahdeh.com/up)"
echo "server     $(df -h / | tail -1 | awk '{print $5" disk, "}')$(free -m | awk 'NR==2{print $7" MB available"}')$([ -e /var/run/reboot-required ] && echo ', REBOOT REQUIRED')  upgradable: $(apt list --upgradable 2>/dev/null | tail -n +2 | wc -l)"
# Old build cache and untagged images pile up (several GB after a few deploys); the tagged `previous` images (engine rollback) stay.
echo "cleanup    $(sudo docker builder prune -f --filter until=72h 2>/dev/null | tail -1), $(sudo docker image prune -f 2>/dev/null | tail -1)"
rm -rf $STAGE $ARCHIVE /tmp/deploy-remote.sh
