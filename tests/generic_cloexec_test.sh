#!/bin/bash
# generic-cloexec se ejecuta como root mediante sudo para el usuario asterisk (interfaz web).
# Solo puede cambiar el estado (start/stop/restart/reload/enable/disable) de los
# servicios que gestiona la interfaz; cualquier unidad puede consultarse. Antes de esto, el usuario de la interfaz
# podía detener o deshabilitar issabel-firewall, nftables o fail2ban.
# Los rechazos terminan con código 2 antes de ejecutar nada; una llamada aceptada continúa hacia
# close-on-exec.pl (ausente aquí, por lo que falla con otro código).
# Ejecutar: bash tests/generic_cloexec_test.sh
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
