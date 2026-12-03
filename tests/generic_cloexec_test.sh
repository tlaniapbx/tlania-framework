#!/bin/bash
# Tlania PBX
# Open Source IP Telephony and Unified Communications
# https://github.com/tlaniapbx
# Based on Issabel 5
#
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# This program is free software; you can redistribute it and/or modify
# it under the terms of the GNU General Public License as published by
# the Free Software Foundation; either version 2 of the License, or
# (at your option) any later version.
#
# This program is distributed in the hope that it will be useful,
# but WITHOUT ANY WARRANTY; without even the implied warranty of
# MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
# GNU General Public License for more details.
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-2.0-or-later
# shellcheck disable=SC2015  # echo nunca falla
# /usr/sbin/tlania-service (antes /etc/init.d/generic-cloexec) se ejecuta como root mediante
# sudo para el usuario asterisk (GUI web). Solo los servicios que administra la GUI pueden cambiar de estado
# (start/stop/restart/reload/enable/disable); cualquier unidad puede consultarse. Antes de esta regla el usuario
# de la GUI podía detener o deshabilitar tlania-firewall, nftables o fail2ban.
# Los rechazos salen con 2 antes de ejecutar nada. Los nombres lógicos se asignan a unidades mediante la capa de plataforma
# (httpd/apache2 -> unit.apache, mysqld/mariadb -> unit.mariadb).
# La capa de plataforma se instala con tlania-config-helpers: la prueba necesita el clon hermano
# ../tlania-config_helpers junto a este repositorio y falla cuando falta.
# La prueba ejecuta una copia del envoltorio cuyas rutas fijas (platform.sh, close-on-exec.pl) apuntan
# al clon hermano y a un stub que imprime el comando que ejecutaría.
# Uso: bash tests/generic_cloexec_test.sh
top=$(cd "$(dirname "$0")/.." && pwd)
SRC=$top/additionals/usr/sbin/tlania-service
LAYER=$(dirname "$top")/tlania-config_helpers
PSH=$LAYER/platform/platform.sh
DATA=$LAYER/platform/platform.d/debian13.conf
EL10=$LAYER/tests/fixtures/platform.d/test-el10.conf
fails=0
check() { if "$@"; then echo "PASS: ${*:2}"; else echo "FAIL: ${*:2}"; fails=$((fails + 1)); fi; }

if [ ! -f "$SRC" ]; then
    echo "FAIL: additionals/usr/sbin/tlania-service exists"; echo "1 check(s) failed"; exit 1
fi
for f in "$PSH" "$DATA" "$EL10"; do
    if [ ! -f "$f" ]; then
        echo "FAIL: platform layer file $f is missing: clone tlania-config_helpers next to" \
             "tlania-framework (../tlania-config_helpers, branch debian13)"
        echo "1 check(s) failed"; exit 1
    fi
done
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
printf '#!/bin/sh\necho "RUN $*"\n' > "$tmp/close-on-exec.pl"
chmod 755 "$tmp/close-on-exec.pl"
sed -e "s#/usr/share/tlania/platform.sh#$PSH#g" \
    -e "s#/usr/sbin/close-on-exec.pl#$tmp/close-on-exec.pl#g" "$SRC" > "$tmp/tlania-service"
GC=$tmp/tlania-service
export TLANIA_PLATFORM_FILE=$DATA

refused() { bash "$GC" "$@" >/dev/null 2>&1; [ $? -eq 2 ]; }
runs() { # <comando esperado> <args...>
    local want=$1; shift
    [ "$(bash "$GC" "$@" 2>/dev/null)" = "RUN $want" ]
}

# comportamiento anterior: los mismos rechazos y los mismos nombres aceptados
for u in tlania-firewall nftables fail2ban sshd ssh firewalld auditd; do
    for v in stop disable restart start enable reload; do
        check refused "$u" "$v"
    done
done
for u in asterisk httpd apache2 postfix mariadb mysqld prosody openfire hylafax tlania-portknock; do
    for v in start stop restart reload enable disable; do
        check eval "! refused $u $v"
    done
done
for u in sshd fail2ban tlania-firewall asterisk nftables; do
    for v in status is-active is-enabled; do
        check eval "! refused $u $v"
    done
done
check refused ../../../var/tmp/x --full-restart
check refused asterisk link
check refused asterisk edit
check refused asterisk mask
check refused '' status
check refused a/b status
check refused -x status
check refused 'asterisk status' ''
check refused asterisk 'status x'

# tlaniadialer (callcenter, fuera de alcance) ya no se administra
for v in start stop restart; do check refused tlaniadialer "$v"; done

# unidades de Debian mediante la capa de plataforma
check runs "/usr/bin/systemctl restart apache2.service" httpd restart
check runs "/usr/bin/systemctl reload apache2.service" apache2 reload
check runs "/usr/bin/systemctl restart mariadb.service" mysqld restart
check runs "/usr/bin/systemctl stop mariadb.service" mariadb stop
check runs "/usr/bin/systemctl start asterisk.service" asterisk start
check runs "/usr/bin/systemctl restart postfix.service" postfix restart
check runs "/usr/bin/systemctl restart prosody.service" prosody restart
check runs "/usr/bin/systemctl restart tlania-portknock.service" tlania-portknock restart
check runs "/usr/bin/systemctl status apache2.service" httpd status
check runs "/usr/bin/systemctl is-active fail2ban.service" fail2ban is-active
check runs "/usr/bin/systemctl is-enabled ssh.service" ssh is-enabled
# comportamiento anterior: los argumentos después del verbo se ignoran (sudo nunca los deja pasar)
check runs "/usr/bin/systemctl status asterisk.service" asterisk status extra
# los datos de EL10 devuelven los nombres de unidad de EL (el mismo envoltorio, otro archivo de datos)
check eval "TLANIA_PLATFORM_FILE=$EL10 runs '/usr/bin/systemctl restart httpd.service' httpd restart"
check eval "TLANIA_PLATFORM_FILE=$EL10 runs '/usr/bin/systemctl restart mariadb.service' mysqld restart"

# sin respaldo SysV, y la anulación del archivo de datos se descarta cuando se ejecuta como root
check eval "! grep -q '/etc/init.d' '$SRC'"
check eval "grep -q 'unset TLANIA_PLATFORM_FILE' '$SRC'"
check eval "[ ! -e '$top/additionals/etc/init.d/generic-cloexec' ]"

echo
[ $fails -eq 0 ] && echo "all checks passed" || { echo "$fails check(s) failed"; exit 1; }
