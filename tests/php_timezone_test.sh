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
# shellcheck disable=SC2016  # check() evalúa más tarde el texto de su condición, en eval
# PHP fuera de la interfaz web (install_amp, crons, AGI, ayudantes, el registro de tlaniaPBX) usaba UTC:
# solo index.php y rest.php derivaban la zona horaria de /etc/localtime. postinst configure escribe
# el ini de zona horaria que nombra la capa de plataforma (file.php_timezone_ini, el archivo que mantiene el módulo de
# fecha y hora de tlania-system) a partir de la zona horaria del sistema cuando aún no existe, y
# lo habilita para cada SAPI.
# Se comprueba sobre el paquete construido: write_timezone_ini() del postinst extraído se ejecuta contra una
# raíz falsa (/etc/timezone, /etc/localtime y /usr/share/zoneinfo reescritos dentro de ella).
# Paquetes: $TLANIA_DEB_DIR, el directorio de los paquetes .deb construidos (exportado por
# .github/ci/deb13.sh). La prueba falla, nunca omite, cuando no está definido o no contiene ningún paquete.
# Uso: bash tests/php_timezone_test.sh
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
dpkg-deb -e "$main" "$T/ctl"
post=$T/ctl/postinst

check "postinst configure calls write_timezone_ini with the platform file" \
    'grep -q "tz_ini=\$(platform_get file.php_timezone_ini)" "$post" && grep -qx "        write_timezone_ini \"\$tz_ini\"" "$post"'
check "postinst enables the timezone ini for every SAPI with tlania.ini" \
    'grep -qF "for mod in tlania \"\$(basename \"\$tz_ini\" .ini)\"; do" "$post"'

# write_timezone_ini() del postinst, con sus rutas del sistema movidas a la raíz falsa $T/r
sed -n '/^write_timezone_ini() {/,/^}/p' "$post" \
    | sed -e "s|/etc/timezone|$T/r/etc/timezone|g" -e "s|/etc/localtime|$T/r/etc/localtime|g" \
          -e "s|/usr/share/zoneinfo/|$T/r/zoneinfo/|g" > "$T/fn"
check "postinst defines write_timezone_ini() reading /etc/timezone, /etc/localtime and zoneinfo" \
    '[ "$(grep -c "$T/r/" "$T/fn")" -ge 3 ]'
mkdir -p "$T/r/etc" "$T/r/zoneinfo/America" "$T/r/zoneinfo/Europe" "$T/php"
touch "$T/r/zoneinfo/America/Mexico_City" "$T/r/zoneinfo/Europe/Madrid"
ini=$T/php/tlania-timezone.ini
run() { sh -c ". '$T/fn'; write_timezone_ini '$ini'"; }

echo America/Mexico_City > "$T/r/etc/timezone"
run; rc=$?
check "configure succeeds (rc=$rc)" '[ "$rc" -eq 0 ]'
check "ini created from /etc/timezone" 'grep -qx "date.timezone='"'"'America/Mexico_City'"'"'" "$ini"'
check "ini is 0644" '[ "$(stat -c %a "$ini")" = 644 ]'

printf "date.timezone='Europe/Madrid'\n" > "$ini"
run
check "an existing ini (set from the GUI) is kept" 'grep -qx "date.timezone='"'"'Europe/Madrid'"'"'" "$ini"'

rm -f "$ini" "$T/r/etc/timezone"
ln -s "$T/r/zoneinfo/Europe/Madrid" "$T/r/etc/localtime"
run
check "without /etc/timezone the zone comes from the /etc/localtime link" 'grep -qx "date.timezone='"'"'Europe/Madrid'"'"'" "$ini"'

rm -f "$ini" "$T/r/etc/localtime"
printf '../../x;rm -rf /\n' > "$T/r/etc/timezone"
run
check "an invalid timezone name writes nothing" '[ ! -e "$ini" ]'
echo Mars/Olympus > "$T/r/etc/timezone"
run
check "a zone without a zoneinfo file writes nothing" '[ ! -e "$ini" ]'
finish
