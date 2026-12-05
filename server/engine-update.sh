#!/bin/bash
# Installs a new version of the scan engine (api/) on this server, from a SIGNED package.
#
# The site updates itself from Administration > System; the engine is a Docker image, so it is rebuilt here, by the host (the
# site container has no access to Docker, on purpose). Run by systemd (server/install-updater.sh): every 5 minutes, and at once
# when the site drops a request file after installing a release (updates/trigger/).
#
# Where a package comes from (the channel is NOT trusted: only a package whose signature verifies is ever used):
#   - updates/incoming/xiahdeh-engine-<id>.tgz + .sig   (dropped by hand, scp or FTP), or
#   - the GitHub Releases of XIAHDEH_UPDATE_REPO (updates/updater.env), assets of the same names, built by site/bin/release.ps1.
# The signature is the one of the site's releases: JSON {id, type, sha256, signature} over "xiahdeh-release\n<id>\n<type>\n<sha256>",
# checked with updates/release-public-key.pem (the public key of the site).
#
# What it does: waits for a quiet moment (no scan running), backs the current code up, replaces api/ (never data/ nor .env),
# rebuilds the image, restarts the engine and waits for its health check; if the new engine is not healthy it puts the previous
# code and image back. A release that failed is not tried again by itself (status.json says which one).
#
# Run it by hand:  sudo /opt/apps/xiahdeh/server/engine-update.sh        (--check = look only, change nothing)
set -u
export LC_ALL=C

ROOT="${XIAHDEH_ROOT:-/opt/apps/xiahdeh}"
U="$ROOT/updates"
ENV_FILE="$U/updater.env"
PUBKEY="$U/release-public-key.pem"
STATUS="$U/status.json"
LOG="$U/engine-update.log"
LOCK="$U/.lock"
CHECK_ONLY=0
[ "${1:-}" = "--check" ] && CHECK_ONLY=1

mkdir -p "$U/incoming" "$U/backups" "$U/trigger"
log() { printf '%s %s\n' "$(date -u +%FT%TZ)" "$*" | tee -a "$LOG" >&2; }

# The request file of the site only means "look now": nothing in it is read. Removed first, or systemd would start us again at once.
rm -f "$U"/trigger/* 2>/dev/null

# One run at a time (the timer and the trigger can overlap).
exec 9>"$LOCK"
flock -n 9 || exit 0

[ -f "$ENV_FILE" ] && { set -a; . "$ENV_FILE"; set +a; }
REPO="${XIAHDEH_UPDATE_REPO:-}"
TOKEN="${XIAHDEH_UPDATE_TOKEN:-}"
WORK="$(mktemp -d /tmp/xiahdeh-engine-update.XXXXXX)"
trap 'rm -rf "$WORK"' EXIT

# status.json: what the System page shows. Keeps the last failure and the last success between runs.
write_status() { # ok(true|false) message [installed]
    local ok="$1" message="$2" installed="${3:-}" previous="{}"
    [ -f "$STATUS" ] && previous="$(cat "$STATUS")"
    echo "$previous" | jq --argjson ok "$ok" --arg message "$message" --arg installed "$installed" --arg current "$CURRENT" --argjson now "$(date +%s)" \
        '. + {checked_at: $now, ok: $ok, message: $message, current: $current} + (if $installed != "" then {installed: $installed, installed_at: $now} else {} end)' \
        > "$STATUS.tmp" && mv "$STATUS.tmp" "$STATUS"
    chmod 644 "$STATUS"
}
fail_release() { # id: remembered so that a broken release is not retried every 5 minutes
    local previous="{}"
    [ -f "$STATUS" ] && previous="$(cat "$STATUS")"
    echo "$previous" | jq --arg id "$1" '. + {failed: $id}' > "$STATUS.tmp" && mv "$STATUS.tmp" "$STATUS"
}
failed_id() { jq -r '.failed // empty' "$STATUS" 2>/dev/null; }

newer() { [ "$1" != "$2" ] && [ "$(printf '%s\n%s\n' "$1" "$2" | sort -V | tail -n 1)" = "$1" ]; }  # is $1 newer than $2?
valid_id() { [[ "$1" =~ ^[0-9]{4}\.[0-9]{2}\.[0-9]{2}(\.[0-9]{1,6})?$ ]]; }

CURRENT="$(jq -r '.version // empty' "$ROOT/api/package.json" 2>/dev/null)"
valid_id "$CURRENT" || { CURRENT="unknown"; write_status false "Cannot read the engine version in api/package.json."; exit 1; }

if [ ! -s "$PUBKEY" ]; then
    write_status false "No public key ($PUBKEY): no package can be verified."
    exit 1
fi

# --- 1. Look for a newer package: the incoming folder, then GitHub. -------------------------------------------------------------
BEST_ID=""; BEST_TGZ=""; BEST_SIG=""
consider() { # id tgz sig
    valid_id "$1" && newer "$1" "$CURRENT" && { [ -z "$BEST_ID" ] || newer "$1" "$BEST_ID"; } && [ "$1" != "$(failed_id)" ] && { BEST_ID="$1"; BEST_TGZ="$2"; BEST_SIG="$3"; }
}
for f in "$U"/incoming/xiahdeh-engine-*.tgz; do
    [ -f "$f" ] || continue
    id="${f##*/xiahdeh-engine-}"; id="${id%.tgz}"
    [ -f "$f.sig" ] && consider "$id" "$f" "$f.sig"
done

github_curl() { curl -fsS --max-time 30 -H 'Accept: application/vnd.github+json' -H 'X-GitHub-Api-Version: 2022-11-28' -H 'User-Agent: xiahdeh-engine-updater' "$@"; }
if [[ "$REPO" =~ ^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$ ]]; then
    auth=(); [ -n "$TOKEN" ] && auth=(-H "Authorization: Bearer $TOKEN")
    if github_curl "${auth[@]}" "https://api.github.com/repos/$REPO/releases?per_page=20" -o "$WORK/releases.json" 2>"$WORK/curl.err"; then
        while IFS=$'\t' read -r tag tgz_id tgz_size sig_id sig_size; do
            id="${tag#v}"
            valid_id "$id" && newer "$id" "$CURRENT" || continue
            { [ -z "$BEST_ID" ] || newer "$id" "$BEST_ID"; } && [ "$id" != "$(failed_id)" ] || continue
            [ "$tgz_size" -ge 1 ] && [ "$tgz_size" -le 104857600 ] && [ "$sig_size" -ge 1 ] && [ "$sig_size" -le 8192 ] || continue
            # The API answers with a redirect to a signed address on GitHub's download hosts: followed by hand, so the token never goes there.
            fetch() { # asset_id destination
                local location
                location="$(curl -sS --max-time 30 -o /dev/null -w '%{redirect_url}' -H 'Accept: application/octet-stream' -H 'User-Agent: xiahdeh-engine-updater' "${auth[@]}" "https://api.github.com/repos/$REPO/releases/assets/$1")"
                [[ "$location" =~ ^https://[A-Za-z0-9.-]+\.githubusercontent\.com/ ]] || return 1
                curl -fsS --max-time 300 -o "$2" -H 'User-Agent: xiahdeh-engine-updater' "$location"
            }
            if [ "$CHECK_ONLY" = 1 ]; then BEST_ID="$id"; BEST_TGZ="(GitHub)"; BEST_SIG=""; continue; fi
            if fetch "$tgz_id" "$WORK/xiahdeh-engine-$id.tgz" && fetch "$sig_id" "$WORK/xiahdeh-engine-$id.tgz.sig"; then
                BEST_ID="$id"; BEST_TGZ="$WORK/xiahdeh-engine-$id.tgz"; BEST_SIG="$WORK/xiahdeh-engine-$id.tgz.sig"
            else
                log "Release $id: the files could not be downloaded."
            fi
        done < <(jq -r '.[]? | select((.draft // false) == false and (.prerelease // false) == false)
            | . as $r | ($r.tag_name // "") as $tag | ("xiahdeh-engine-" + ($tag | ltrimstr("v")) + ".tgz") as $n
            | [($r.assets // [])[] | select(.name == $n)][0] as $t | [($r.assets // [])[] | select(.name == ($n + ".sig"))][0] as $s
            | select($t != null and $s != null) | [$tag, $t.id, $t.size, $s.id, $s.size] | @tsv' "$WORK/releases.json")
    else
        log "GitHub could not be asked: $(head -c 200 "$WORK/curl.err")"
    fi
fi

if [ -z "$BEST_ID" ]; then
    write_status true "Up to date (engine $CURRENT)."
    exit 0
fi
if [ "$CHECK_ONLY" = 1 ]; then
    echo "A newer engine is available: $BEST_ID (running $CURRENT)."
    exit 0
fi

# --- 2. Verify: the signature, the exact bytes, the content. ---------------------------------------------------------------------
verify() { # tgz sig id
    local tgz="$1" sig="$2" id="$3" jid jtype jsha jsig
    jid="$(jq -r '.id // empty' "$sig")"; jtype="$(jq -r '.type // empty' "$sig")"; jsha="$(jq -r '.sha256 // empty' "$sig")"; jsig="$(jq -r '.signature // empty' "$sig")"
    [ "$jid" = "$id" ] && [[ "$jtype" =~ ^(patch|minor|major)$ ]] && [[ "$jsha" =~ ^[0-9a-f]{64}$ ]] && [ -n "$jsig" ] || return 1
    [ "$(sha256sum "$tgz" | cut -d' ' -f1)" = "$jsha" ] || return 1
    printf 'xiahdeh-release\n%s\n%s\n%s' "$jid" "$jtype" "$jsha" > "$WORK/message"
    printf '%s' "$jsig" | base64 -d > "$WORK/signature" 2>/dev/null || return 1
    openssl dgst -sha256 -verify "$PUBKEY" -signature "$WORK/signature" "$WORK/message" >/dev/null 2>&1
}
if ! verify "$BEST_TGZ" "$BEST_SIG" "$BEST_ID"; then
    log "Engine package $BEST_ID does not carry a valid signature: refused."
    write_status false "Package $BEST_ID refused: its signature does not verify."
    fail_release "$BEST_ID"
    [ "${BEST_TGZ#"$U"/incoming/}" != "$BEST_TGZ" ] && rm -f "$BEST_TGZ" "$BEST_SIG"
    exit 1
fi

# The archive must stay inside its own folder: no absolute path, no "..", no links, no device files.
if tar -tzf "$BEST_TGZ" | grep -Eq '(^/|(^|/)\.\.(/|$))' || tar -tvzf "$BEST_TGZ" | grep -Eq '^[lhcbp]'; then
    log "Engine package $BEST_ID contains unsafe paths or links: refused."
    write_status false "Package $BEST_ID refused: unsafe content."
    fail_release "$BEST_ID"
    exit 1
fi
mkdir "$WORK/new" && tar -xzf "$BEST_TGZ" -C "$WORK/new" --no-same-owner --no-same-permissions
NEW_VERSION="$(jq -r '.version // empty' "$WORK/new/package.json" 2>/dev/null)"
if [ "$NEW_VERSION" != "$BEST_ID" ] || [ ! -f "$WORK/new/Dockerfile" ] || [ ! -f "$WORK/new/server.js" ]; then
    log "Engine package $BEST_ID is not an engine (version '$NEW_VERSION'): refused."
    write_status false "Package $BEST_ID refused: it does not hold the engine of that version."
    fail_release "$BEST_ID"
    exit 1
fi

# --- 3. A quiet moment: a running scan is allowed to finish (it would otherwise be retried, but there is no hurry). -----------------
running="$(docker exec engine node -e "const {DatabaseSync}=require('node:sqlite');const d=new DatabaseSync('/app/data/engine.db',{readOnly:true});console.log(d.prepare(\"SELECT COUNT(*) AS n FROM scans WHERE status='running'\").get().n)" 2>/dev/null || echo 0)"
if [ "${running:-0}" -gt 0 ]; then
    since="$(jq -r '.waiting_since // empty' "$STATUS" 2>/dev/null)"
    [ -z "$since" ] && since="$(date +%s)" && jq --argjson s "$since" '. + {waiting_since: $s}' "$STATUS" > "$STATUS.tmp" 2>/dev/null && mv "$STATUS.tmp" "$STATUS"
    if [ $(( $(date +%s) - since )) -lt 7200 ]; then
        write_status true "Engine $BEST_ID is ready; waiting for $running running scan(s) to finish."
        exit 0
    fi
    log "A scan has been running for over 2 hours: updating anyway."
fi

# --- 4. Back up, replace, rebuild, restart, check. ---------------------------------------------------------------------------------
COMPOSE=(docker compose -f "$ROOT/docker-compose.yml" --project-directory "$ROOT")
BACKUP="$U/backups/engine-$CURRENT-$(date +%Y%m%d-%H%M%S).tgz"
tar -czf "$BACKUP" -C "$ROOT" --exclude=api/data --exclude=api/node_modules --exclude='api/.env*' api || { log "Backup failed: nothing was changed."; write_status false "Backup failed: nothing was changed."; exit 1; }
docker tag xiahdeh-engine:latest xiahdeh-engine:previous 2>/dev/null || true
RSYNC_KEEP=(--exclude=/data --exclude=/node_modules '--exclude=/.env*')

healthy() { # waits up to $1 seconds for the engine container to be healthy
    local i
    for ((i = 0; i < $1; i += 5)); do
        [ "$(docker inspect -f '{{.State.Health.Status}}' engine 2>/dev/null)" = "healthy" ] && return 0
        sleep 5
    done
    return 1
}
roll_back() {
    log "Putting engine $CURRENT back."
    rsync -a --delete "${RSYNC_KEEP[@]}" "$WORK/old/api/" "$ROOT/api/"
    docker tag xiahdeh-engine:previous xiahdeh-engine:latest 2>/dev/null || true
    "${COMPOSE[@]}" up -d --no-build --force-recreate engine >>"$LOG" 2>&1
    if healthy 120; then log "Engine $CURRENT is back and healthy."; else log "The previous engine is not healthy either: look at the server."; fi
}
mkdir "$WORK/old" && tar -xzf "$BACKUP" -C "$WORK/old"

log "Installing engine $BEST_ID (running $CURRENT)."
rsync -a --delete "${RSYNC_KEEP[@]}" "$WORK/new/" "$ROOT/api/" || { log "Copying the new code failed."; roll_back; write_status false "Engine $BEST_ID could not be copied: $CURRENT is still running."; fail_release "$BEST_ID"; exit 1; }
if ! "${COMPOSE[@]}" build --pull engine >>"$LOG" 2>&1; then
    log "The image of engine $BEST_ID does not build."
    roll_back; write_status false "Engine $BEST_ID does not build: $CURRENT is still running."; fail_release "$BEST_ID"; exit 1
fi
"${COMPOSE[@]}" up -d engine >>"$LOG" 2>&1
RUNNING_VERSION="$(sleep 3; docker exec engine node -p "require('/app/package.json').version" 2>/dev/null)"
if healthy 180 && [ "$RUNNING_VERSION" = "$BEST_ID" ]; then
    CURRENT="$BEST_ID"
    log "Engine $BEST_ID installed and healthy."
    write_status true "Engine $BEST_ID installed." "$BEST_ID"
    jq 'del(.failed, .waiting_since)' "$STATUS" > "$STATUS.tmp" && mv "$STATUS.tmp" "$STATUS"
    rm -f "$U/incoming/xiahdeh-engine-$BEST_ID.tgz" "$U/incoming/xiahdeh-engine-$BEST_ID.tgz.sig"
    ls -1t "$U"/backups/engine-*.tgz 2>/dev/null | tail -n +4 | xargs -r rm -f   # keep the last three
    docker image prune -f >/dev/null 2>&1
    exit 0
fi
log "Engine $BEST_ID is not healthy (running: ${RUNNING_VERSION:-nothing})."
roll_back
write_status false "Engine $BEST_ID did not start healthy: $CURRENT was put back."
fail_release "$BEST_ID"
exit 1
