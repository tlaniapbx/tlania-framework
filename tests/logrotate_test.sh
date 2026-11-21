#!/usr/bin/env bash
# logrotate policies shipped by issabel-framework (/etc/logrotate.d/issabelAudit.logrotate,
# issabelEmailStats.logrotate) for the logs in /var/log/issabel.
#
# Unlike /var/log/asterisk (0775 asterisk, needs "su"), /var/log/issabel is owned by the
# package as root:root 0755, so logrotate accepts it without "su" (on the reference server
# both files rotate without errors). The test pins that ownership in the spec and runs
# "logrotate -d" against a fake tree with the same permissions. Runs as any user; SKIPs
# the logrotate run when logrotate is not installed.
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
for f in issabelAudit.logrotate issabelEmailStats.logrotate; do
    [ -f "$src/$f" ] && ok "$f shipped" || bad "$f missing"
    grep -qxF "%config(noreplace) /etc/logrotate.d/$f" <<< "$files" && ok "$f is %config(noreplace)" \
        || bad "$f not in %files"
    grep -qE '^[[:space:]]*su ' "$src/$f" && bad "$f has su (not needed in a root 0755 directory)" \
        || ok "$f without su"
done

if ! command -v logrotate >/dev/null 2>&1; then
    echo "SKIP logrotate not installed"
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
