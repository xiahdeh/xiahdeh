#!/usr/bin/env bash
# Read-only audit of the VPS, run through bin/audit.sh (ssh ... bash -s). One line per point: "ok", "WARN" (to fix soon) or "BAD" (now).
# Changes nothing. Updates themselves are applied by hand, after saying so (a Docker or kernel update restarts things).
set -u
ok()   { echo "ok    $*"; }
warn() { echo "WARN  $*"; }
bad()  { echo "BAD   $*"; }

# --- system updates -----------------------------------------------------------------------------------------------------
sudo apt-get update -qq > /dev/null 2>&1 || warn "apt update failed"
upgradable=$(apt list --upgradable 2>/dev/null | tail -n +2)
total=$(printf '%s' "$upgradable" | grep -c . || true)
security=$(printf '%s' "$upgradable" | grep -c -- '-security' || true)
if [ "$security" -gt 0 ]; then bad "$security security update(s) waiting ($total in all): $(printf '%s' "$upgradable" | grep -- '-security' | cut -d/ -f1 | head -8 | tr '\n' ' ')"
elif [ "$total" -gt 0 ]; then warn "$total package update(s) waiting: $(printf '%s' "$upgradable" | cut -d/ -f1 | head -8 | tr '\n' ' ')"
else ok "system packages up to date"; fi
[ -e /var/run/reboot-required ] && warn "reboot required ($(cat /var/run/reboot-required.pkgs 2>/dev/null | head -3 | tr '\n' ' '))" || ok "no reboot pending (kernel $(uname -r))"
if systemctl is-enabled unattended-upgrades > /dev/null 2>&1 && grep -q 'Unattended-Upgrade "1"' /etc/apt/apt.conf.d/20auto-upgrades 2>/dev/null; then ok "automatic security updates on (unattended-upgrades)"
else warn "unattended-upgrades is not enabled: security fixes are applied only when we run apt"; fi

# --- access -------------------------------------------------------------------------------------------------------------
ssh_conf=$(sudo sshd -T 2>/dev/null)
echo "$ssh_conf" | grep -q '^passwordauthentication no' && ok "ssh: password login disabled" || bad "ssh: password login is ENABLED"
root=$(echo "$ssh_conf" | awk '/^permitrootlogin/{print $2}')
case "$root" in no|prohibit-password|without-password) ok "ssh: root login $root";; *) bad "ssh: root login allowed ($root)";; esac
keys=$(grep -c . "$HOME/.ssh/authorized_keys" 2>/dev/null || echo 0)
ok "ssh: $keys authorized key(s) for $(whoami); other login users: $(awk -F: '$3>=1000 && $3<60000 && $7!~/nologin|false/{print $1}' /etc/passwd | grep -v "^$(whoami)$" | tr '\n' ' ' | sed 's/^$/none/')"
failed=$( (sudo journalctl -u ssh -u sshd --since '24 hours ago' --no-pager 2>/dev/null | grep -cE 'Failed password|Invalid user|Connection closed by authenticating') || true)
if systemctl is-active fail2ban > /dev/null 2>&1; then ok "fail2ban active ($failed failed ssh attempts in 24 h; $(sudo fail2ban-client status sshd 2>/dev/null | awk '/Currently banned/{print $NF}') banned now)"
else warn "no fail2ban: $failed failed ssh attempt(s) in 24 h, nothing bans the sources (key-only login makes them harmless, but they fill the logs)"; fi
echo "last logins: $(last -n 3 -a -w 2>/dev/null | head -3 | awk '{print $1" "$5" "$6" "$7" from "$NF}' | tr '\n' ';')"

# --- network ------------------------------------------------------------------------------------------------------------
sudo ufw status 2>/dev/null | grep -q 'Status: active' && ok "firewall (ufw) active: $(sudo ufw status | awk '/ALLOW/{print $1}' | sort -u | tr '\n' ' ')" || bad "firewall (ufw) is not active"
open=$(ss -tlnH 2>/dev/null | awk '{print $4}' | grep -vE '^(127\.|\[::1\]|::1)' | sed 's/.*://' | sort -un | tr '\n' ' ')
ok "listening on all interfaces: $open(expected: 22 80 443)"
echo "$(sudo docker ps --format '{{.Names}}: {{.Ports}}')" | grep -v '^$' | sed 's/^/  docker ports  /'
if sudo docker ps --format '{{.Names}} {{.Ports}}' | grep -E '^(site|engine) ' | grep -q '0.0.0.0'; then bad "site or engine published on the internet (Docker bypasses ufw)"; else ok "site and engine are reachable only through Caddy"; fi

# --- containers ---------------------------------------------------------------------------------------------------------
for c in $(sudo docker ps --format '{{.Names}}'); do
  info=$(sudo docker inspect -f 'user={{.Config.User}} privileged={{.HostConfig.Privileged}} capdrop={{.HostConfig.CapDrop}} readonly={{.HostConfig.ReadonlyRootfs}} nonewpriv={{.HostConfig.SecurityOpt}}' "$c")
  echo "$info" | grep -q 'privileged=true' && bad "$c is privileged" || ok "$c: $info"
done
sudo docker ps --filter health=unhealthy -q | grep -q . && bad "an unhealthy container" || ok "all containers healthy"
oldest=0
for img in $(sudo docker ps --format '{{.Image}}'); do
  created=$(sudo docker image inspect -f '{{.Created}}' "$img" 2>/dev/null | cut -c1-10); [ -z "$created" ] && continue
  age=$(( ( $(date +%s) - $(date -d "$created" +%s) ) / 86400 )); [ "$age" -gt "$oldest" ] && oldest=$age
done
[ "$oldest" -gt 30 ] && warn "oldest running image is $oldest days old: rebuild with bin/deploy.sh (build --pull)" || ok "images rebuilt within 30 days (oldest $oldest d)"
echo "docker $(sudo docker --version | awk '{print $3}' | tr -d ,), compose $(sudo docker compose version --short)"

# --- secrets, certificate, resources ------------------------------------------------------------------------------------
for f in /opt/apps/xiahdeh/site/.env /opt/apps/xiahdeh/api/.env; do
  mode=$(stat -c '%a' "$f" 2>/dev/null); case "$mode" in 600|640|400) ok "$f mode $mode";; *) warn "$f mode $mode (should be 600 or 640)";; esac
done
end=$(echo | timeout 10 openssl s_client -connect app.xiahdeh.com:443 -servername app.xiahdeh.com 2>/dev/null | openssl x509 -noout -enddate 2>/dev/null | cut -d= -f2)
if [ -n "$end" ]; then left=$(( ( $(date -d "$end" +%s) - $(date +%s) ) / 86400 )); [ "$left" -lt 15 ] && warn "certificate expires in $left days" || ok "certificate valid $left more days"; else warn "could not read the certificate"; fi
disk=$(df / | awk 'NR==2{gsub("%","",$5); print $5}'); [ "$disk" -ge 85 ] && warn "disk ${disk}% full" || ok "disk ${disk}% used"
ok "memory: $(free -m | awk 'NR==2{print $7" MB available"} NR==3{print "swap used "$3" MB"}' | tr '\n' ' ')"
