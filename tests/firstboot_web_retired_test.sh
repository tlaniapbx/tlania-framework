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
# El formulario web de primer arranque (libs/TlaniaFirstBoot.class.php, que muestra index.php mientras
# existe /etc/asterisk/firstboot) y su ayudante de root change_tlania_passwords están retirados: ningún
# paquete de Tlania crea esa marca en Debian; el primer arranque lo hace tlania-firstboot
# (diálogo en tty1 o archivo de respuestas) y los cambios de contraseña posteriores /usr/bin/change-passwords como root.
# El ayudante permitía al usuario web fijar la contraseña de root; no debe volver al árbol de código fuente,
# al empaquetado ni al paquete construido, y la página de inicio de sesión no debe cargar la clase.
# Paquetes: cuando $TLANIA_DEB_DIR (exportado por .github/ci/deb13.sh) contiene el .deb construido de
# tlania-framework, también se comprueba su contenido.
# Uso: bash tests/firstboot_web_retired_test.sh
set -u
top=$(cd "$(dirname "$0")/.." && pwd)
html=$top/framework/html
priv=$top/framework/setup/usr/share/tlania/privileged
pass=0; fail=0
ok()  { pass=$((pass + 1)); echo "PASS: $*"; }
bad() { fail=$((fail + 1)); echo "FAIL: $*"; }
check() { if eval "$2"; then ok "$1"; else bad "$1"; fi; }

check "root helper change_tlania_passwords removed from the source tree" "[ ! -e '$priv/change_tlania_passwords' ]"
check "other privileged helpers still shipped (applychanges)" "[ -x '$priv/applychanges' ]"
check "no debian/*.install names change_tlania_passwords" "! grep -q 'change_tlania_passwords' '$top'/debian/*.install"
check "first-boot web form class removed" "[ ! -e '$html/libs/TlaniaFirstBoot.class.php' ]"
check "index.php does not load TlaniaFirstBoot" "! grep -q 'TlaniaFirstBoot' '$html/index.php'"
check "index.php does not look for /etc/asterisk/firstboot" "! grep -q 'etc/asterisk/firstboot' '$html/index.php'"
check "nothing under framework/ or additionals/ references the form or the helper" \
    "! grep -rqE 'TlaniaFirstBoot|change_tlania_passwords' '$top/framework' '$top/additionals'"
check "the removed helper test is not listed in .github/ci/asroot" "! grep -q 'change_tlania_passwords' '$top/.github/ci/asroot'"

# toda clase que instancia index.php es una clase de PHP o una que define el directorio libs: la página de
# inicio de sesión no puede alcanzar una clase que ya no existe (index.php carga automáticamente libs/<Clase>.class.php; una
# clase ausente allí es un error fatal en cada carga de página)
missing=$(php -r '
    $html = $argv[1];
    $index = file_get_contents("$html/index.php");
    preg_match_all("/\\bnew\\s+([A-Za-z_]\\w*)/", $index, $m);
    $libs = "";
    foreach (glob("$html/libs/*.php") as $f) $libs .= file_get_contents($f);
    foreach (array_unique($m[1]) as $c) {
        if (class_exists($c, false)) continue;
        if (is_file("$html/libs/$c.class.php")) continue;
        // a module class index.php includes by path itself (sec_2fa ships in tlania-security)
        if (strpos($index, "/libs/$c.class.php") !== false) continue;
        if (preg_match("/\\bclass\\s+$c\\b/i", $libs)) continue;
        echo "$c\n";
    }' "$html" 2>&1)
check "every class index.php instantiates exists${missing:+ (missing: $(echo $missing))}" "[ -z \"\$missing\" ]"
check "index.php is valid PHP" "php -l '$html/index.php' >/dev/null 2>&1"

if [ -n "${TLANIA_DEB_DIR:-}" ]; then
    deb=$(ls "$TLANIA_DEB_DIR"/tlania-framework_*_all.deb 2>/dev/null | head -1)
    if [ -n "$deb" ] && command -v dpkg-deb >/dev/null; then
        list=$(dpkg-deb -c "$deb" | awk '{ print $6 }')
        check "built package does not ship /usr/share/tlania/privileged/change_tlania_passwords" \
            "! grep -q 'usr/share/tlania/privileged/change_tlania_passwords\$' <<<\"\$list\""
        check "built package does not ship TlaniaFirstBoot.class.php" "! grep -q 'TlaniaFirstBoot' <<<\"\$list\""
        check "built package still ships the privileged helpers (applychanges)" \
            "grep -q 'usr/share/tlania/privileged/applychanges\$' <<<\"\$list\""
    else
        bad "TLANIA_DEB_DIR holds a tlania-framework .deb and dpkg-deb is available"
    fi
fi

echo "tests: pass=$pass fail=$fail"
[ "$fail" -eq 0 ]
