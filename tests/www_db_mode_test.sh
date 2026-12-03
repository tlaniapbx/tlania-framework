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
# shellcheck disable=SC2016,SC2034  # check() evalúa más tarde el texto de su condición, en eval (allí se leen las variables)
# /var/www/db contiene acl.db (usuarios web), settings.db, email.db...: no debe ser
# escribible por cualquier cuenta local. php-fpm y Asterisk
# se ejecutan como asterisk (dueño); prosody lee acl.db en solo lectura, así que el directorio sigue siendo
# transitable (0755), nunca escribible por todos.
# El paquete .deb registra cada ruta como root:root (Rules-Requires-Root: no); postinst entrega
# /var/www/db al usuario PHP con un dpkg statoverride. Se comprueba sobre el paquete construido: la
# entrada de directorio, y la lista statoverrides() del postinst extraído ejecutada para asterisk.
# Paquetes: $TLANIA_DEB_DIR, el directorio de los paquetes .deb construidos (exportado por
# .github/ci/deb13.sh). La prueba falla, nunca omite, cuando no está definido o no contiene ningún paquete.
# Uso: bash tests/www_db_mode_test.sh
set -u
top=$(cd "$(dirname "$0")/.." && pwd)
pass=0; fail=0
ok()  { pass=$((pass + 1)); echo "PASS: $*"; }
bad() { fail=$((fail + 1)); echo "FAIL: $*"; }
check() { if eval "$2"; then ok "$1"; else bad "$1"; fi; }
finish() { echo "tests: pass=$pass fail=$fail"; [ "$fail" -eq 0 ]; exit $?; }

[ -n "${TLANIA_DEB_DIR:-}" ] || { bad "TLANIA_DEB_DIR names the directory of the built packages"; finish; }
command -v dpkg-deb >/dev/null || { bad "dpkg-deb available"; finish; }
ver=$(dpkg-parsechangelog -l "$top/debian/changelog" -S Version 2>/dev/null)
[ -n "$ver" ] || { bad "version read from debian/changelog"; finish; }
main=$TLANIA_DEB_DIR/tlania-framework_${ver}_all.deb
[ -f "$main" ] || { bad "built package $(basename "$main") in $TLANIA_DEB_DIR"; finish; }
T=$(mktemp -d); trap 'rm -rf "$T"' EXIT
dpkg-deb -c "$main" | awk '{ print $1, $2, $6 }' | sed 's| \./| /|' > "$T/list"
dpkg-deb -e "$main" "$T/ctl"
mode() { awk -v p="$1" '$3 == p { print $1 }' "$T/list"; }

check "/var/www/db shipped as a drwxr-xr-x directory (got '$(mode /var/www/db/)')" '[ "$(mode /var/www/db/)" = drwxr-xr-x ]'
check "/var/www/backup is still shipped (previous behaviour)" '[ "$(mode /var/www/backup/)" = drwxr-xr-x ]'

# statoverrides() del postinst, ejecutada por sí sola: el dueño y el modo que dpkg aplica
sed -n '/^statoverrides() {/,/^}/p' "$T/ctl/postinst" > "$T/fn"
check "postinst defines statoverrides()" '[ -s "$T/fn" ]'
list=$(sh -c ". '$T/fn'; statoverrides /var/lib/php/session-asterisk asterisk" 2>/dev/null)
check "statoverride: /var/www/db is asterisk:asterisk 0755" \
    'grep -qx "asterisk asterisk 0755 /var/www/db" <<< "$list"'
check "no statoverride makes /var/www/db group- or world-writable" \
    '! awk "\$4 == \"/var/www/db\" && \$3 !~ /^0?7[0-5][0-5]\$/" <<< "$list" | grep -q .'
for s in preinst postinst prerm postrm; do
    [ -f "$T/ctl/$s" ] || continue
    check "$s never chmods /var/www/db world-writable" '! grep -qE "chmod +(-R +)?0?[0-7]?[0-7][2367] +[^ ]*/var/www/db" "$T/ctl/$s"'
done
finish
