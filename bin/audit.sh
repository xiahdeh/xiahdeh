#!/usr/bin/env bash
# The updates-and-security audit to run at every "maj" or commit (read-only, short output). From Git Bash:
#   bash bin/audit.sh           # dependencies (engine, site) + the VPS
#   bash bin/audit.sh server    # the VPS only
set -u
cd "$(dirname "$0")/.."
ROOT="$PWD"
KEY="${XIAHDEH_SSH_KEY:-$HOME/.ssh/xiahdeh_vps}"
HOST="${XIAHDEH_SSH_HOST:-ubuntu@83.228.213.37}"
PHP="${XIAHDEH_PHP:-/c/Users/XIAHDEH/kDrive/COWORK/php-8.4/php.exe}"
COMPOSER="${XIAHDEH_COMPOSER:-/c/Users/XIAHDEH/kDrive/COWORK/composer/composer.phar}"
export OPENSSL_CONF="${OPENSSL_CONF:-C:/Users/XIAHDEH/kDrive/COWORK/php-8.4/extras/ssl/openssl.cnf}"
export PATH="/c/Users/XIAHDEH/kDrive/COWORK/nodejs-24.22.3:$PATH"

if [ "${1:-}" != "server" ]; then
  echo "== engine (npm)"
  cd "$ROOT/api"
  out=$(npm outdated 2>&1); [ -z "$out" ] && echo "ok    nothing outdated" || { echo "WARN  outdated:"; echo "$out" | head -12; }
  npm audit --omit=dev 2>&1 | grep -E 'vulnerabilit|found 0' | head -2 | sed 's/^/ok    /'
  echo "node $(node -v)"
  echo "== site (composer)"
  cd "$ROOT/site"
  "$PHP" "$COMPOSER" audit --no-ansi 2>&1 | grep -E 'No security|Found|advisories' | head -3 | sed 's/^/ok    /'
  out=$("$PHP" "$COMPOSER" outdated --direct --no-ansi 2>&1 | grep -vE '^$|Deprecated|^Color|up to date'); [ -z "$out" ] && echo "ok    nothing outdated" || { echo "WARN  outdated (direct):"; echo "$out" | head -12; }
  echo "php $("$PHP" -r 'echo PHP_VERSION;')"
fi
echo "== server"
ssh -i "$KEY" -o ServerAliveInterval=30 "$HOST" "tr -d '\r' | bash -s" < "$ROOT/server/audit.sh"
