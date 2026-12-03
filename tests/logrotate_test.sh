#!/usr/bin/env bash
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
# shellcheck disable=SC2015,SC2016,SC2034  # ok/bad nunca fallan; check() evalúa más tarde el texto de su condición, en eval (allí se leen las variables)
# Políticas de logrotate que instala tlania-framework (/etc/logrotate.d/tlaniaAudit,
# tlaniaEmailStats) para los registros en /var/log/tlania.
#
# A diferencia de /var/log/asterisk (0775 asterisk, necesita "su"), /var/log/tlania es root:root 0755
# (lo instala el paquete, sin statoverride), así que logrotate lo acepta sin "su" (en el
# servidor de referencia ambos archivos rotan sin errores). La prueba lee el paquete construido (la
# entrada de directorio, los conffiles, el postinst extraído) y ejecuta "logrotate -d" con los
# archivos incluidos contra un árbol falso con los mismos permisos. La CI la ejecuta como root
# (.github/ci/asroot); si falta logrotate falla en la CI (con CI definido) y en otros entornos solo omite esa ejecución.
# Paquetes: $TLANIA_DEB_DIR, el directorio de los paquetes .deb construidos (exportado por
# .github/ci/deb13.sh). La prueba falla, nunca omite, cuando no está definido o no contiene ningún paquete.
set -uo pipefail
here=$(cd "$(dirname "$0")" && pwd)
top=$here/..
pass=0; fail=0
ok()  { pass=$((pass+1)); echo "PASS $*"; }
bad() { fail=$((fail+1)); echo "FAIL $*"; }
check() { if eval "$2"; then ok "$1"; else bad "$1"; fi; }
finish() { echo "pass=$pass fail=$fail"; [ "$fail" = 0 ]; exit $?; }

[ -n "${TLANIA_DEB_DIR:-}" ] || { bad "TLANIA_DEB_DIR names the directory of the built packages"; finish; }
command -v dpkg-deb >/dev/null || { bad "dpkg-deb available"; finish; }
ver=$(dpkg-parsechangelog -l "$top/debian/changelog" -S Version 2>/dev/null)
[ -n "$ver" ] || { bad "version read from debian/changelog"; finish; }
main=$TLANIA_DEB_DIR/tlania-framework_${ver}_all.deb
[ -f "$main" ] || { bad "built package $(basename "$main") in $TLANIA_DEB_DIR"; finish; }
tmp=$(mktemp -d); trap 'rm -rf "$tmp"' EXIT
dpkg-deb -c "$main" | awk '{ print $1, $2, $6 }' | sed 's| \./| /|' > "$tmp/list"
dpkg-deb -e "$main" "$tmp/ctl"
dpkg-deb -x "$main" "$tmp/x"
src=$tmp/x/etc/logrotate.d

check "package ships /var/log/tlania as root:root 0755" \
    '[ "$(awk "\$3 == \"/var/log/tlania/\" { print \$1, \$2 }" "$tmp/list")" = "drwxr-xr-x root/root" ]'
sed -n '/^statoverrides() {/,/^}/p' "$tmp/ctl/postinst" > "$tmp/fn"
overrides=$(sh -c ". '$tmp/fn'; statoverrides /var/lib/php/session-asterisk asterisk" 2>/dev/null)
check "postinst statoverrides() lists /var/www/db but no /var/log/tlania" \
    'grep -q " /var/www/db\$" <<< "$overrides" && ! grep -q " /var/log/tlania\$" <<< "$overrides"'
# root 0755 funciona porque asterisk (el código web) nunca crea archivos allí: writeLOG() es su
# único escritor y agrega a audit.log, que el postinst crea con el usuario PHP como dueño
check "postinst creates audit.log owned by the PHP user (the web code appends to it)" \
    'grep -qF "install -o \"\$php_user\" -g \"\$php_user\" -m 0640 /dev/null /var/log/tlania/audit.log" "$tmp/ctl/postinst"'
grep -q 'logPATH = "/var/log/tlania"' "$top/framework/html/libs/misc.lib.php" \
    && ok "writeLOG() writes in /var/log/tlania" || bad "writeLOG() path changed: review the directory owner"
calls=$(grep -rhoE 'writeLOG\([^,]*' --include=*.php "$top/framework" | grep -v 'writeLOG(\$logFILE' | sort -u)
others=$(grep -vE "^writeLOG\([\"']audit\.log[\"']$" <<< "$calls" || true)
[ -n "$calls" ] && [ -z "$others" ] && ok "every writeLOG() call writes audit.log" \
    || bad "writeLOG() writes other files (asterisk would need to create them): $others"
for f in tlaniaAudit tlaniaEmailStats; do
    [ -f "$src/$f" ] && ok "$f shipped in /etc/logrotate.d" || bad "$f missing"
    grep -qx "/etc/logrotate.d/$f" "$tmp/ctl/conffiles" && ok "$f is a conffile" || bad "$f not a conffile"
    grep -qE '^[[:space:]]*su ' "$src/$f" && bad "$f has su (not needed in a root 0755 directory)" \
        || ok "$f without su"
done

# la CI (con CI o GITHUB_ACTIONS definidos; .github/ci/deps instala logrotate) debe ejecutarla, nunca omitirla
in_ci() { [ -n "${CI:-}" ] || [ -n "${GITHUB_ACTIONS:-}" ]; }
if ! command -v logrotate >/dev/null 2>&1; then
    if in_ci; then bad "logrotate not installed in CI (.github/ci/deps)"; else echo "SKIP logrotate not installed"; fi
    finish
fi

d=$tmp/var/log/tlania; mkdir -p "$d"; chmod 0755 "$tmp" "$tmp/var" "$tmp/var/log" "$d"
echo x > "$d/audit.log"; echo x > "$d/postfix_stats.log"
user=asterisk; group=asterisk
# como root, la cuenta real cuando existe; cualquier otro usuario solo puede hacer "su" a sí mismo
[ "$(id -u)" = 0 ] && getent passwd asterisk >/dev/null || { user=$(id -un); group=$(id -gn); }
mkdir "$tmp/conf"
for f in tlaniaAudit tlaniaEmailStats; do
    sed -e "s|/var/log/tlania|$d|g" -e "s|create 0640 asterisk asterisk|create 0640 $user $group|" \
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
finish
