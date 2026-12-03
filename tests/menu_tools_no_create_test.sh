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
# shellcheck disable=SC2016,SC2034,SC2317  # check() evalúa más tarde el texto de su condición, en eval (allí se leen las variables)
# tlania-dbprocess, tlania-menumerge y tlania-menuremove nunca crean una base de datos del framework
# que no instalan: module-sync los ejecuta como root, y abrir un archivo sqlite inexistente
# lo crea (0 bytes, de root). Antes de 5.0.0.55 los tres cargaban configs/default.conf.php,
# cuyo load_theme()/load_version_tlania() abría settings.db; una primera instalación encontraba entonces ese
# settings.db vacío, lo renombraba a settings_<fecha> (el postinst quitaba esos restos), y
# menumerge y menuremove creaban un menu.db o acl.db inexistente.
# Se ejecuta como cualquier usuario contra un árbol temporal: TLANIA_ROOT es una copia de la configuración
# web del framework cuyo tlania_dbdir es un directorio temporal, y TLANIA_DB_DIR nombra el mismo
# directorio (el directorio de bases de datos de los propios scripts, /var/www/db por omisión).
# Casos:
#   DBP  dbprocess install de las bases de datos del framework en un directorio vacío: las cuatro
#        bases de datos con sus tablas, ningún otro archivo (sin restos settings_<fecha>)
#   DBP0 dbprocess install de una base de datos sqlite de un módulo: settings/menu/acl.db nunca se crean
#   MM0  menumerge sin menu.db ni acl.db: falla, nombra el archivo y no crea nada
#   MR0  menuremove sin menu.db ni acl.db: falla, nombra el archivo y no crea nada
#   MM   menumerge con las bases de datos: se agrega el elemento de menú; settings.db nunca se crea
#   MR   menuremove: se quita el elemento de menú
#   LNK  un menu.db que es un enlace simbólico se rechaza y el destino del enlace queda intacto
# Uso: bash tests/menu_tools_no_create_test.sh
set -u
top=$(cd "$(dirname "$0")/.." && pwd)
pass=0; fail=0
ok()  { pass=$((pass + 1)); echo "PASS: $*"; }
bad() { fail=$((fail + 1)); echo "FAIL: $*"; }
check() { if eval "$2"; then ok "$1"; else bad "$1"; fi; }
finish() { echo "tests: pass=$pass fail=$fail"; [ "$fail" -eq 0 ]; exit $?; }

for t in php sqlite3; do
    command -v "$t" >/dev/null || { bad "$t available"; finish; }
done
php -r 'exit(extension_loaded("pdo_sqlite") ? 0 : 1);' || { bad "php pdo_sqlite loaded"; finish; }
# como root tlania-dbprocess entrega cada base de datos nueva a asterisk (la CI ejecuta esto como usuario normal)
if [ "$(id -u)" = 0 ] && ! id asterisk >/dev/null 2>&1; then
    bad "runs as a regular user, or as root with the user asterisk"; finish
fi

BIN=$top/additionals/usr/bin
T=$(mktemp -d); trap 'rm -rf "$T"' EXIT
DB=$T/db
# el árbol web: bibliotecas de este árbol, una copia de la configuración que apunta tlania_dbdir a $DB
mkdir -p "$T/html/configs" "$DB"
ln -s "$top/framework/html/libs" "$T/html/libs"
ln -s "$top/framework/html/themes" "$T/html/themes"
cp "$top"/framework/html/configs/*.php "$T/html/configs/"
sed -i "s|'/var/www/db'|'$DB'|" "$T/html/configs/default.conf.php"
grep -q "'$DB'" "$T/html/configs/default.conf.php" || { bad "test setup: tlania_dbdir rewritten"; finish; }
export TLANIA_ROOT=$T/html TLANIA_DB_DIR=$DB

run() { # herramienta args... -> $rc, salida en $T/out
    php "$BIN/$1" "${@:2}" > "$T/out" 2>&1; rc=$?
}
files() { (cd "$1" && find . -mindepth 1 -maxdepth 1 | sed 's|^\./||' | sort | xargs); }
tables() { sqlite3 "$1" "SELECT count(*) FROM sqlite_master WHERE type = 'table'" 2>/dev/null || echo 0; }

# --- MM0/MR0: sin bases de datos ------------------------------------------------------------------------
cat > "$T/menu.xml" <<'EOF'
<?xml version="1.0" encoding="UTF-8"?>
<module>
  <menulist>
    <menuitem menuid="zzmenutool" desc="ZZ menu tool" parent="system" module="no" link="" order="99">
      <permissions><group id="1" name="administrator" desc="total access"/></permissions>
    </menuitem>
  </menulist>
</module>
EOF
run tlania-menumerge "$T/menu.xml"
check "MM0: menumerge without menu.db/acl.db fails and names the file" \
    '[ "$rc" != 0 ] && grep -q "menu.db" "$T/out"'
check "MM0: no database created ($(files "$DB"))" '[ -z "$(files "$DB")" ]'
run tlania-menuremove zzmenutool
check "MR0: menuremove without menu.db/acl.db fails and names the file" \
    '[ "$rc" != 0 ] && grep -q "menu.db" "$T/out"'
check "MR0: no database created ($(files "$DB"))" '[ -z "$(files "$DB")" ]'

# --- DBP0: solo una base de datos de módulo ----------------------------------------------------------
mkdir -p "$T/mod/install/zzmodtool" "$T/moddb"
printf '[zzmodtool]\nignore_backup = no\nengine = sqlite3\npath = %s\n' "$T/moddb" > "$T/mod/db.info"
printf 'CREATE TABLE t (a int);\n' > "$T/mod/install/zzmodtool/1_schema.sql"
run tlania-dbprocess install "$T/mod"
check "DBP0: dbprocess installs a module sqlite database (rc=$rc)" \
    '[ "$rc" = 0 ] && [ "$(tables "$T/moddb/zzmodtool.db")" = 1 ]'
check "DBP0: no framework database created ($(files "$DB"))" '[ -z "$(files "$DB")" ]'

# --- DBP: las bases de datos del framework en un directorio vacío -----------------------------------
rm -f "$DB"/*   # un directorio vacío, como en una primera instalación
cp -R "$top/framework/setup/db" "$T/fw"
sed -i "s|^path = /var/www/db|path = $DB|" "$T/fw/db.info"
run tlania-dbprocess install "$T/fw"
check "DBP: dbprocess installs the framework databases (rc=$rc)" '[ "$rc" = 0 ]'
check "DBP: exactly acl/menu/samples/settings.db, no leftover ($(files "$DB"))" \
    '[ "$(files "$DB")" = "acl.db menu.db samples.db settings.db" ]'
check "DBP: each has its tables" \
    '(for d in acl menu samples settings; do [ "$(tables "$DB/$d.db")" -gt 0 ] || exit 1; done)'

# --- MM/MR: con las bases de datos; settings.db nunca se abre -----------------------------------------
mv "$DB/settings.db" "$T/settings.db.away"
run tlania-menumerge "$T/menu.xml"
check "MM: menumerge adds the menu item (rc=$rc)" \
    '[ "$rc" = 0 ] && [ "$(sqlite3 "$DB/menu.db" "SELECT count(*) FROM menu WHERE id = '"'zzmenutool'"'")" = 1 ]'
check "MM: settings.db not created" '[ ! -e "$DB/settings.db" ]'
run tlania-menuremove zzmenutool
check "MR: menuremove removes the menu item (rc=$rc)" \
    '[ "$rc" = 0 ] && [ "$(sqlite3 "$DB/menu.db" "SELECT count(*) FROM menu WHERE id = '"'zzmenutool'"'")" = 0 ]'
check "MR: settings.db not created" '[ ! -e "$DB/settings.db" ]'

# --- LNK: un enlace simbólico plantado como menu.db --------------------------------------------------
mv "$DB/menu.db" "$T/menu.db.real"
ln -s "$T/menu.db.real" "$DB/menu.db"
sum=$(cksum < "$T/menu.db.real")
run tlania-menumerge "$T/menu.xml"
check "LNK: menumerge refuses a menu.db link" '[ "$rc" != 0 ] && grep -q "menu.db" "$T/out"'
run tlania-menuremove zzmenutool
check "LNK: menuremove refuses a menu.db link" '[ "$rc" != 0 ] && grep -q "menu.db" "$T/out"'
check "LNK: the link target is untouched" '[ "$(cksum < "$T/menu.db.real")" = "$sum" ]'
finish
