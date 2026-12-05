#!/bin/bash
# Installs (or refreshes) the engine updater on this server: the folders, the public key, and the systemd units that run
# server/engine-update.sh every 5 minutes and as soon as the site asks for it. Safe to run again after every deployment.
#
#   sudo /opt/apps/xiahdeh/server/install-updater.sh
set -eu

ROOT="${XIAHDEH_ROOT:-/opt/apps/xiahdeh}"
U="$ROOT/updates"
[ "$(id -u)" = 0 ] || { echo "Run it with sudo." >&2; exit 1; }

install -d -m 755 "$U" "$U/incoming" "$U/backups"
# The site (www-data, uid 33 in its container) drops a request file here after installing a release; only root reads it.
install -d -m 770 -o 33 -g 33 "$U/trigger"
install -m 644 "$ROOT/site/config/release-public-key.pem" "$U/release-public-key.pem"
if [ ! -f "$U/updater.env" ]; then
    install -m 600 /dev/null "$U/updater.env"
    cat > "$U/updater.env" <<'EOF'
# Where engine packages are looked for besides updates/incoming (the GitHub Releases of this repository, "owner/name").
# A READ-ONLY token is needed only if the repository is private. Never put a write token here.
XIAHDEH_UPDATE_REPO=
XIAHDEH_UPDATE_TOKEN=
EOF
fi
chmod 755 "$ROOT/server/engine-update.sh" "$ROOT/server/install-updater.sh"

cat > /etc/systemd/system/xiahdeh-engine-update.service <<EOF
[Unit]
Description=XIAHDEH: install a new version of the scan engine (signed package)
After=docker.service
Requires=docker.service

[Service]
Type=oneshot
ExecStart=$ROOT/server/engine-update.sh
TimeoutStartSec=45min
Nice=10
EOF
cat > /etc/systemd/system/xiahdeh-engine-update.timer <<EOF
[Unit]
Description=XIAHDEH: look for a new scan engine every 5 minutes

[Timer]
OnBootSec=3min
OnUnitInactiveSec=5min
RandomizedDelaySec=20

[Install]
WantedBy=timers.target
EOF
cat > /etc/systemd/system/xiahdeh-engine-update.path <<EOF
[Unit]
Description=XIAHDEH: the site asked for an engine update

[Path]
PathExistsGlob=$U/trigger/*
Unit=xiahdeh-engine-update.service

[Install]
WantedBy=multi-user.target
EOF

systemctl daemon-reload
systemctl enable --now xiahdeh-engine-update.timer xiahdeh-engine-update.path
systemctl list-timers xiahdeh-engine-update.timer --no-pager | head -3
echo "Updater installed. Settings: $U/updater.env ; log: $U/engine-update.log ; state: $U/status.json"
