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
# Los paquetes Debian conservan los nombres de Tlania y no llevan ninguna
# relación de actualización con los nombres de paquete de los proyectos originales. La spec RPM los declaraba
# Obsoletes y Provides; un sistema Debian nunca tuvo esos paquetes, así que las
# líneas Provides/Replaces/Breaks/Conflicts se eliminan, no se traducen.
# Paquetes: $TLANIA_DEB_DIR, el directorio de los paquetes .deb construidos (exportado por
# .github/ci/deb13.sh). La prueba falla, nunca omite, cuando no está definido o no contiene ningún paquete.
# Usage: bash tests/rename_obsoletes_test.sh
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
extra=$TLANIA_DEB_DIR/tlania-framework-themes-extra_${ver}_all.deb
for f in "$main" "$extra"; do
    [ -f "$f" ] || { bad "built package $(basename "$f") in $TLANIA_DEB_DIR"; finish; }
done
field() { dpkg-deb -f "$1" "$2"; }

check "main package is named tlania-framework" '[ "$(field "$main" Package)" = tlania-framework ]'
check "subpackage is named tlania-framework-themes-extra" '[ "$(field "$extra" Package)" = tlania-framework-themes-extra ]'
check "both packages carry the changelog version $ver" '[ "$(field "$main" Version)" = "$ver" ] && [ "$(field "$extra" Version)" = "$ver" ]'
for f in Provides Replaces Breaks Conflicts; do
    check "R3: no $f field in either package" '[ -z "$(field "$main" $f)$(field "$extra" $f)" ]'
done
rel=$(for f in Depends Pre-Depends Recommends Suggests Enhances Provides Replaces Breaks Conflicts; do
    field "$main" "$f"; field "$extra" "$f"; done)
check "R3: no relation names issabel, elastix or an EL kernel-module package" '! grep -qiE "issabel|elastix|kmod-|kernel-module" <<< "$rel"'
finish
