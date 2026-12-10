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
# T6B-02: caché de plantillas compiladas de Smarty obsoleta después de actualizar un paquete de componente.
# Smarty 5 (libs/smarty/src/Template/Compiled.php) vuelve a compilar una plantilla solo cuando la mtime
# del .tpl es MAYOR que la del archivo compilado. Los .deb son reproducibles: dpkg instala cada archivo con
# la mtime registrada en el paquete (la fecha de debian/changelog), así que un .tpl nuevo puede quedar
# más viejo que su versión compilada en /var/www/html/var/templates_c y Smarty sigue sirviendo la
# plantilla anterior (Grabaciones vacía tras instalar tlania-pbx). El disparador de archivo
# /var/www/html del framework vacía esa caché en cada ejecución de dpkg que cambia archivos web.
# Se comprueba sobre el postinst del árbol de fuentes, sin paquetes construidos ni root:
#   1. clear_template_cache() contra un árbol desechable (mktemp -d): borra lo compilado, conserva el
#      directorio con su modo y dueño, rechaza un enlace simbólico, tolera un directorio ausente y no toca
#      nada fuera; como root borra como el dueño del directorio (runuser simulado);
#   2. el archivo triggers declara /var/www/html y "postinst triggered /var/www/html" vacía la caché
#      (y sigue recargando php-fpm) sin hacer fallar nunca la ejecución de dpkg; configure también la vacía.
# Uso: bash tests/upgrade_templates_cache_test.sh
set -u
top=$(cd "$(dirname "$0")/.." && pwd)
pass=0; fail=0
ok()  { pass=$((pass + 1)); echo "PASS: $*"; }
bad() { fail=$((fail + 1)); echo "FAIL: $*"; }
check() { if eval "$2"; then ok "$1"; else bad "$1"; fi; }
finish() { echo "tests: pass=$pass fail=$fail"; [ "$fail" -eq 0 ]; exit $?; }

POSTINST=$top/debian/tlania-framework.postinst
TRIGGERS=$top/debian/tlania-framework.triggers
T=$(mktemp -d); trap 'rm -rf "$T"' EXIT

# --- 2 (estático) -------------------------------------------------------------------------------------
check "postinst is valid sh (sh -n)" 'sh -n "$POSTINST"'
check "file trigger declared on /var/www/html (covers modules/, themes/ and admin/)" \
    'grep -qx "interest-noawait /var/www/html" "$TRIGGERS"'
check "triggers file holds only interest-noawait lines" \
    '! grep -v "^interest-noawait /[^ ]*\$" "$TRIGGERS" | grep -q .'
check "postinst keeps the #DEBHELPER# token" 'grep -qx "#DEBHELPER#" "$POSTINST"'
check "postinst names the compile dir of getSmarty() in TEMPLATES_C=" \
    'grep -qx "TEMPLATES_C=/var/www/html/var/templates_c" "$POSTINST" &&
     grep -q "setCompileDir(\"\$basedir/var/templates_c/\")" "$top/framework/html/libs/misc.lib.php"'

# --- 1: clear_template_cache() por sí sola ----------------------------------------------------------
sed -n '/^clear_template_cache() {/,/^}/p' "$POSTINST" > "$T/fn"
check "postinst defines clear_template_cache()" '[ -s "$T/fn" ]'

tree() { # árbol desechable: base/var/templates_c con artefactos y vecinos que no se tocan
    rm -rf "$T/base"; mkdir -p "$T/base/var/templates_c/sub" "$T/outside"
    echo keep > "$T/base/var/sentinel"; echo keep > "$T/outside/target.php"
    echo old > "$T/base/var/templates_c/312da72b_0.file_datatables.tpl.php"
    echo old > "$T/base/var/templates_c/sub/f.tpl.php"
    ln -s "$T/outside/target.php" "$T/base/var/templates_c/link.php"
    chmod 0751 "$T/base/var/templates_c"
}
call() { # dir [PATH extra]
    PATH="${2:+$2:}$PATH" sh -c ". '$T/fn'; clear_template_cache '$1'" >"$T/out" 2>&1
}
tree; TC=$T/base/var/templates_c; before=$(stat -c '%U:%G %a' "$TC")
call "$TC"; rc=$?
check "clear: exits 0" '[ $rc -eq 0 ]'
check "clear: compiled files (also in subdirectories) removed" '[ -d "$TC" ] && [ -z "$(ls -A "$TC")" ]'
check "clear: the directory keeps owner and mode ($before)" '[ "$(stat -c "%U:%G %a" "$TC")" = "$before" ]'
check "clear: nothing outside touched (sibling file, link target)" \
    '[ "$(cat "$T/base/var/sentinel")" = keep ] && [ "$(cat "$T/outside/target.php")" = keep ]'

tree; mv "$T/base/var/templates_c" "$T/real"; ln -s "$T/real" "$TC"
call "$TC"; rc=$?
check "symlink: refused, exit 0 with a warning" '[ $rc -eq 0 ] && grep -q "symbolic link" "$T/out"'
check "symlink: the link target is untouched" '[ -f "$T/real/312da72b_0.file_datatables.tpl.php" ] && [ -L "$TC" ]'
rm -rf "$T/real" "$TC"

call "$T/base/var/missing"; rc=$?
check "missing directory: tolerated (exit 0, nothing created)" '[ $rc -eq 0 ] && [ ! -e "$T/base/var/missing" ]'
call ""; rc=$?
check "empty path: tolerated, nothing removed" '[ $rc -eq 0 ] && [ -f "$T/base/var/sentinel" ]'

# como root: find se ejecuta como el dueño del directorio (id y runuser simulados)
mkdir -p "$T/bin"
printf '#!/bin/sh\n[ "$1" = -u ] && { echo 0; exit 0; }\nexec /usr/bin/id "$@"\n' > "$T/bin/id"
printf '#!/bin/sh\necho "$*" >> "%s/runuser.calls"\nshift 3\nexec "$@"\n' "$T" > "$T/bin/runuser"
chmod 0755 "$T/bin/id" "$T/bin/runuser"
tree; me=$(id -un)
call "$TC" "$T/bin"; rc=$?
if [ "$me" = root ]; then
    check "as root, owned by root: find runs directly" '[ $rc -eq 0 ] && [ -z "$(ls -A "$TC")" ]'
else
    check "as root: find runs as the directory owner ($me) through runuser" \
        '[ $rc -eq 0 ] && grep -q "^-u $me -- find $TC " "$T/runuser.calls" && [ -z "$(ls -A "$TC")" ]'
fi

# un fallo al borrar solo deja una advertencia
tree; printf '#!/bin/sh\nexit 1\n' > "$T/bin/find"; chmod 0755 "$T/bin/find"
PATH="$T/bin:$PATH" sh -c "set -e; . '$T/fn'; clear_template_cache '$TC'; echo after" >"$T/out" 2>&1; rc=$?
check "a failing delete never fails the caller under set -e (warning logged)" \
    '[ $rc -eq 0 ] && grep -qx after "$T/out" && grep -q "tlania-framework: .*templates" "$T/out"'
rm -f "$T/bin/find" "$T/bin/id" "$T/bin/runuser"

# --- 2: postinst triggered /var/www/html y configure -----------------------------------------------
cat > "$T/platform.sh" <<'EOS'
platform_unit() { printf 'stub-%s.service\n' "$1"; }
platform_get() { echo stub; }
EOS
printf '#!/bin/sh\necho "$*" >> "%s/calls"\nexit 0\n' "$T" > "$T/bin/deb-systemd-invoke"
chmod 0755 "$T/bin/deb-systemd-invoke"
tree
sed -e "s|^PLATFORM=.*|PLATFORM=$T/platform.sh|" -e "s|^TEMPLATES_C=.*|TEMPLATES_C=$TC|" "$POSTINST" > "$T/postinst"
PATH="$T/bin:$PATH" sh "$T/postinst" triggered /var/www/html >"$T/out" 2>&1; rc=$?
check "triggered /var/www/html exits 0" '[ $rc -eq 0 ]'
check "triggered /var/www/html empties the compiled templates" '[ -d "$TC" ] && [ -z "$(ls -A "$TC")" ]'
check "triggered /var/www/html still reloads php-fpm once (previous behaviour)" \
    '[ "$(cat "$T/calls" 2>/dev/null)" = "try-reload-or-restart stub-php_fpm.service" ]'
tree; rm -f "$T/calls"
PATH="$T/bin:$PATH" sh "$T/postinst" triggered /usr/share/tlania/module_installer/none >"$T/out" 2>&1
check "an unrelated trigger name leaves the cache alone" '[ -n "$(ls -A "$TC")" ]'
check "configure clears the cache through clear_template_cache (also on first install)" \
    'awk "/^    configure\\)/,/^        ;;/" "$POSTINST" | grep -q "clear_template_cache \"\$TEMPLATES_C\""'
finish
