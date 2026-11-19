#!/bin/bash
# generic-cloexec runs as root through sudo for the asterisk user (web GUI).
# It may change the state (start/stop/restart/reload/enable/disable) only of the
# services the GUI manages; any unit may be queried. Before this, the GUI user
# could stop or disable issabel-firewall, nftables or fail2ban.
# Refusals exit 2 before running anything; an accepted call goes on to
# close-on-exec.pl (absent here, so it fails with another code).
# Run: bash tests/generic_cloexec_test.sh
GC=$(cd "$(dirname "$0")/.." && pwd)/additionals/etc/init.d/generic-cloexec
fails=0
refused() { bash "$GC" "$@" >/dev/null 2>&1; [ $? -eq 2 ]; }
check() { if "$@"; then echo "PASS: ${*:2}"; else echo "FAIL: ${*:2}"; fails=$((fails + 1)); fi; }

for u in issabel-firewall nftables fail2ban sshd firewalld auditd; do
    for v in stop disable restart start enable reload; do
        check refused "$u" "$v"
    done
done
for u in asterisk httpd postfix mariadb mysqld prosody openfire hylafax issabeldialer issabel-portknock; do
    for v in start stop restart reload enable disable; do
        check eval "! refused $u $v"
    done
done
for u in sshd fail2ban issabel-firewall asterisk; do
    for v in status is-active is-enabled; do
        check eval "! refused $u $v"
    done
done
check refused ../../../var/tmp/x --full-restart
check refused asterisk link
check refused '' status

echo
[ $fails -eq 0 ] && echo "all checks passed" || { echo "$fails check(s) failed"; exit 1; }
