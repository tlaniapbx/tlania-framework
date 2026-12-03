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
# shellcheck disable=SC2016,SC2317  # check() evalúa más tarde el texto de su condición, en eval (allí se llama a las funciones)
# Los archivos de /etc que crea tlania-framework deben tener un paquete dueño, para que dpkg los siga
# y una instalación limpia los reproduzca:
#  - /etc/sudoers.d/tlania: se entrega como conffile, 0440 (root:root: Rules-Requires-Root: no
#    asigna root:root a toda ruta), los mismos bytes que additionals/etc/sudoers; válido para visudo;
#    nunca lo escribe un script de mantenedor.
#  - el ini de zona horaria de PHP: no se entrega (lo genera postinst a partir de la zona horaria del sistema y luego
#    lo mantiene el módulo de fecha y hora de tlania-system); postinst lo escribe y postrm purge
#    lo elimina, así que el paquete sigue siendo dueño de su ciclo de vida.
# Se comprueba sobre el paquete construido con dpkg-deb (contenido, conffiles, scripts de mantenedor extraídos).
# Paquetes: $TLANIA_DEB_DIR, el directorio de los paquetes .deb construidos (exportado por
# .github/ci/deb13.sh). La prueba falla, nunca omite, cuando no está definido o no contiene ningún paquete.
# Usage: bash tests/etc_files_owned_test.sh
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
dpkg-deb -x "$main" "$T/x"
mode() { awk -v p="$1" '$3 == p { print $1, $2 }' "$T/list"; }

# --- /etc/sudoers.d/tlania ---------------------------------------------------------------------
check "sudoers.d/tlania shipped root:root 0440" '[ "$(mode /etc/sudoers.d/tlania)" = "-r--r----- root/root" ]'
check "sudoers.d/tlania is a conffile (dpkg asks before replacing a hand edit)" \
    'grep -qx /etc/sudoers.d/tlania "$T/ctl/conffiles"'
check "sudoers.d/tlania holds additionals/etc/sudoers" 'cmp -s "$T/x/etc/sudoers.d/tlania" "$top/additionals/etc/sudoers"'
check "no maintainer script writes /etc/sudoers.d" \
    '! grep -l "sudoers" "$T/ctl/postinst" "$T/ctl/prerm" "$T/ctl/postrm" "$T/ctl/preinst" 2>/dev/null | grep -q .'
check "no copy in /usr/share/tlania/sudoers" '! grep -q " /usr/share/tlania/sudoers" "$T/list"'
if command -v visudo >/dev/null 2>&1; then
    check "visudo -cf accepts the shipped drop-in" 'visudo -cf "$T/x/etc/sudoers.d/tlania" >/dev/null 2>&1'
else
    bad "visudo available (sudo, .github/ci/deps)"
fi

# --- PHP timezone ini --------------------------------------------------------------------------
check "no timezone ini shipped (generated per system)" '! grep -qi timezone "$T/list"'
check "the timezone ini is not a conffile" '! grep -qi timezone "$T/ctl/conffiles"'
check "postinst configure writes the timezone ini named by the platform layer" \
    'grep -q "tz_ini=\$(platform_get file.php_timezone_ini)" "$T/ctl/postinst" && grep -qx "        write_timezone_ini \"\$tz_ini\"" "$T/ctl/postinst"'
check "postrm purge removes the generated timezone ini" \
    'sed -n "/^    purge)/,/^        ;;\$/p" "$T/ctl/postrm" | grep -q "rm -f /etc/php/8.4/mods-available/tlania-timezone.ini"'
finish
