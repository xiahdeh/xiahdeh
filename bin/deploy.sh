#!/usr/bin/env bash
# Deploys the working tree to the VPS (backup, sync, image rebuild, restart, checks). Run from Git Bash after bin/check.sh is green:
#   bash bin/deploy.sh
# Needs the SSH key copy described in site/docs/UPGRADING.md (default ~/.ssh/xiahdeh_vps); XIAHDEH_SSH_KEY / XIAHDEH_SSH_HOST override.
# The build takes about 5 minutes: run it in the background from a tool. Nothing here ever touches server-only files (.env, api/data, volumes).
set -eu
cd "$(dirname "$0")/.."

KEY="${XIAHDEH_SSH_KEY:-$HOME/.ssh/xiahdeh_vps}"
HOST="${XIAHDEH_SSH_HOST:-ubuntu@83.228.213.37}"
VERSION="$(tr -d '[:space:]' < site/VERSION)"
SSH=(ssh -i "$KEY" -o ServerAliveInterval=30 "$HOST")
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

grep -q "^## $VERSION " CHANGELOG.md || { echo "CHANGELOG.md has no entry for $VERSION: write it first."; exit 1; }

tar --force-local -czf "$TMP/xiahdeh-deploy.tgz" \
  --exclude=node_modules --exclude=vendor --exclude='.env' --exclude='.env.bak*' --exclude=api/data --exclude=site/storage \
  --exclude=site/public/modules --exclude='site/bootstrap/cache/*.php' --exclude='*.sqlite' --exclude='*.sqlite-*' --exclude=site/dist \
  .gitignore .gitattributes CHANGELOG.md CLAUDE.md README.md Caddyfile docker-compose.yml api bin server site
echo "deploying $VERSION ($(du -h "$TMP/xiahdeh-deploy.tgz" | cut -f1))"

tr -d '\r' < server/deploy-remote.sh > "$TMP/deploy-remote.sh" # never ship CRLF to the server
scp -q -i "$KEY" "$TMP/xiahdeh-deploy.tgz" "$TMP/deploy-remote.sh" "$HOST:/tmp/"
"${SSH[@]}" "bash /tmp/deploy-remote.sh $VERSION"
