#!/usr/bin/env bash
# Every check before a delivery, with only the verdicts on screen (a failure prints its own details). Run from Git Bash:
#   bash bin/check.sh          # everything (about 2 min)
#   bash bin/check.sh quick    # without the full test suites
set -u
cd "$(dirname "$0")/.."
ROOT="$PWD"
PHP="${XIAHDEH_PHP:-/c/Users/XIAHDEH/kDrive/COWORK/php-8.4/php.exe}"
export OPENSSL_CONF="${OPENSSL_CONF:-C:/Users/XIAHDEH/kDrive/COWORK/php-8.4/extras/ssl/openssl.cnf}"
export PATH="/c/Users/XIAHDEH/kDrive/COWORK/nodejs-24.22.3:$PATH"
fail=0

step() { # step <label> <command...>: prints one line; on failure, the tail of the output
  local label="$1"; shift
  local out; out="$("$@" 2>&1)"; local code=$?
  if [ $code -eq 0 ]; then echo "ok    $label"; else echo "FAIL  $label"; echo "$out" | sed 's/\x1b\[[0-9;]*m//g' | tail -n 30; fail=1; fi
}

V_API="$(grep -m1 '"version"' api/package.json | sed 's/.*: "\(.*\)".*/\1/')"; V_SITE="$(tr -d '[:space:]' < site/VERSION)"
[ "$V_API" = "$V_SITE" ] && echo "ok    version $V_SITE" || { echo "FAIL  versions differ: api $V_API, site $V_SITE"; fail=1; }
grep -q "^## $V_SITE " CHANGELOG.md && echo "ok    changelog" || { echo "FAIL  no CHANGELOG.md entry for $V_SITE"; fail=1; }

# A script saved with CRLF breaks on the server ("set: -: invalid option"): catch it here.
crlf=$(file bin/*.sh server/*.sh | grep CRLF || true)
[ -z "$crlf" ] && echo "ok    shell scripts use LF" || { echo "FAIL  CRLF line endings:"; echo "$crlf"; fail=1; }

cd "$ROOT/site"
step "pint"      "$PHP" vendor/bin/pint --test
step "phpstan"   "$PHP" vendor/bin/phpstan analyse --no-progress
step "assets"    "$PHP" artisan xiahdeh:assets
step "languages" bash -c "'$PHP' artisan xiahdeh:lang:check | grep -E ' 0 missing, 0 conflicting' "
if [ "${1:-}" != "quick" ]; then
  step "site tests" bash -c "'$PHP' artisan test --compact --no-ansi | grep -E 'Tests:' | grep -v failed"
  cd "$ROOT/api"
  step "engine tests" bash -c "npm test 2>&1 | grep -E '^ℹ fail 0'"
fi
[ $fail -eq 0 ] && echo "ALL GOOD" || { echo "SOMETHING FAILED"; exit 1; }
