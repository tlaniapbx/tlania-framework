#!/usr/bin/env bash
# logrotate policies shipped by issabel-framework (/etc/logrotate.d/issabelAudit.logrotate,
# issabelEmailStats.logrotate) for the logs in /var/log/issabel.
#
# Unlike /var/log/asterisk (0775 asterisk, needs "su"), /var/log/issabel is owned by the
# package as root:root 0755, so logrotate accepts it without "su" (on the reference server
# both files rotate without errors). The test pins that ownership in the spec and runs
# "logrotate -d" against a fake tree with the same permissions. Runs as any user; SKIPs
# the logrotate run when logrotate is not installed, except in CI (CI set), where that fails.
set -uo pipefail
here=$(cd "$(dirname "$0")" && pwd)
spec=$here/../issabel-framework.spec
src=$here/../additionals/etc/logrotate.d
tmp=$(mktemp -d); trap 'rm -rf "$tmp"' EXIT
pass=0; fail=0
ok()  { pass=$((pass+1)); echo "PASS $*"; }
bad() { fail=$((fail+1)); echo "FAIL $*"; }

files=$(sed -n '/^%files$/,/^%files /p' "$spec")
grep -qxF '%dir %attr(0755, root, root) /var/log/issabel' <<< "$files" \
    && ok "spec owns /var/log/issabel as root:root 0755" || bad "spec does not own /var/log/issabel root:root 0755"
# root 0755 works because asterisk (the web code) never creates files there: writeLOG() is its
# only writer and appends to audit.log, a packaged file owned by asterisk
asterisk_block=$(sed -n '/^%defattr(-, asterisk, asterisk)$/,/^%defattr/p' <<< "$files")
grep -qxF '/var/log/issabel/audit.log' <<< "$asterisk_block" \
    && ok "audit.log packaged as asterisk (the web code appends to it)" || bad "audit.log not owned by asterisk"
grep -q 'logPATH = "/var/log/issabel"' "$here/../framework/html/libs/misc.lib.php" \
    && ok "writeLOG() writes in /var/log/issabel" || bad "writeLOG() path changed: review the directory owner"
calls=$(grep -rhoE 'writeLOG\([^,]*' --include=*.php "$here/../framework" | grep -v 'writeLOG(\$logFILE' | sort -u)
others=$(grep -vE "^writeLOG\([\"']audit\.log[\"']$" <<< "$calls" || true)
[ -n "$calls" ] && [ -z "$others" ] && ok "every writeLOG() call writes audit.log" \
    || bad "writeLOG() writes other files (asterisk would need to create them): $others"
for f in issabelAudit.logrotate issabelEmailStats.logrotate; do
    [ -f "$src/$f" ] && ok "$f shipped" || bad "$f missing"
    grep -qxF "%config(noreplace) /etc/logrotate.d/$f" <<< "$files" && ok "$f is %config(noreplace)" \
        || bad "$f not in %files"
    grep -qE '^[[:space:]]*su ' "$src/$f" && bad "$f has su (not needed in a root 0755 directory)" \
        || ok "$f without su"
done

# CI (CI or GITHUB_ACTIONS set; .github/ci/deps installs logrotate) must run it, never skip
in_ci() { [ -n "${CI:-}" ] || [ -n "${GITHUB_ACTIONS:-}" ]; }
if ! command -v logrotate >/dev/null 2>&1; then
    if in_ci; then bad "logrotate not installed in CI (.github/ci/deps)"; else echo "SKIP logrotate not installed"; fi
    echo "pass=$pass fail=$fail"; [ "$fail" = 0 ]; exit
fi

d=$tmp/var/log/issabel; mkdir -p "$d"; chmod 0755 "$tmp" "$tmp/var" "$tmp/var/log" "$d"
echo x > "$d/audit.log"; echo x > "$d/postfix_stats.log"
user=asterisk; group=asterisk
# as root the real account when it exists; any other user can only "su" to itself
[ "$(id -u)" = 0 ] && getent passwd asterisk >/dev/null || { user=$(id -un); group=$(id -gn); }
mkdir "$tmp/conf"
for f in issabelAudit.logrotate issabelEmailStats.logrotate; do
    sed -e "s|/var/log/issabel|$d|g" -e "s|create 0640 asterisk asterisk|create 0640 $user $group|" \
        -e "s|create 0640 root root|create 0640 $(id -un) $(id -gn)|" "$src/$f" > "$tmp/conf/$f"
done
out=$(logrotate -d -s "$tmp/state" "$tmp/conf" 2>&1)
if printf '%s\n' "$out" | grep -q 'error:'; then
    bad "logrotate -d: $(printf '%s\n' "$out" | grep 'error:' | head -3)"
else
    ok "logrotate -d without errors"
fi
for l in audit.log postfix_stats.log; do
    printf '%s\n' "$out" | grep -q "considering log $d/$l" && ok "$l considered" || bad "$l not considered"
done
echo "pass=$pass fail=$fail"
[ "$fail" = 0 ]
