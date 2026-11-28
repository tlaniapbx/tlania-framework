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
# shellcheck disable=SC2016,SC2034,SC2317  # check() evaluates its condition text later, in eval (variables are read there)
# tlania-dbprocess, tlania-menumerge and tlania-menuremove never create a framework database
# they do not install: module-sync runs them as root, and an open of a missing sqlite file
# creates it (0 bytes, root-owned). Before 5.0.0.55 the three loaded configs/default.conf.php,
# whose load_theme()/load_version_tlania() opened settings.db; a first install then found that
# empty settings.db, renamed it to settings_<date> (the postinst removed such leftovers), and
# menumerge/menuremove created a missing menu.db/acl.db.
# Runs as any user against a temporary tree: TLANIA_ROOT is a copy of the framework web
# configuration whose tlania_dbdir is a temporary directory, and TLANIA_DB_DIR names the same
# directory (the scripts' own database directory, /var/www/db by default).
# Cases:
#   DBP   dbprocess install of the framework databases into an empty directory: the four
#         databases with their tables, no other file (no settings_<date> leftover)
#   DBP0  dbprocess install of a module sqlite database: settings/menu/acl.db never created
#   MM0   menumerge with no menu.db/acl.db: fails, names the file, creates nothing
#   MR0   menuremove with no menu.db/acl.db: fails, names the file, creates nothing
#   MM    menumerge with the databases: the menu item is added; settings.db never created
#   MR    menuremove: the menu item is removed
#   LNK   a menu.db that is a symbolic link is refused, the link target is left untouched
# Usage: bash tests/menu_tools_no_create_test.sh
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
# as root tlania-dbprocess gives each new database to asterisk (the CI runs this as a regular user)
if [ "$(id -u)" = 0 ] && ! id asterisk >/dev/null 2>&1; then
    bad "runs as a regular user, or as root with the user asterisk"; finish
fi

BIN=$top/additionals/usr/bin
T=$(mktemp -d); trap 'rm -rf "$T"' EXIT
DB=$T/db
# the web tree: libraries of this tree, a configuration copy that points tlania_dbdir at $DB
mkdir -p "$T/html/configs" "$DB"
ln -s "$top/framework/html/libs" "$T/html/libs"
ln -s "$top/framework/html/themes" "$T/html/themes"
cp "$top"/framework/html/configs/*.php "$T/html/configs/"
sed -i "s|'/var/www/db'|'$DB'|" "$T/html/configs/default.conf.php"
grep -q "'$DB'" "$T/html/configs/default.conf.php" || { bad "test setup: tlania_dbdir rewritten"; finish; }
export TLANIA_ROOT=$T/html TLANIA_DB_DIR=$DB

run() { # tool args... -> $rc, output in $T/out
    php "$BIN/$1" "${@:2}" > "$T/out" 2>&1; rc=$?
}
files() { (cd "$1" && find . -mindepth 1 -maxdepth 1 | sed 's|^\./||' | sort | xargs); }
tables() { sqlite3 "$1" "SELECT count(*) FROM sqlite_master WHERE type = 'table'" 2>/dev/null || echo 0; }

# --- MM0/MR0: no databases --------------------------------------------------------------------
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

# --- DBP0: a module database only -------------------------------------------------------------
mkdir -p "$T/mod/install/zzmodtool" "$T/moddb"
printf '[zzmodtool]\nignore_backup = no\nengine = sqlite3\npath = %s\n' "$T/moddb" > "$T/mod/db.info"
printf 'CREATE TABLE t (a int);\n' > "$T/mod/install/zzmodtool/1_schema.sql"
run tlania-dbprocess install "$T/mod"
check "DBP0: dbprocess installs a module sqlite database (rc=$rc)" \
    '[ "$rc" = 0 ] && [ "$(tables "$T/moddb/zzmodtool.db")" = 1 ]'
check "DBP0: no framework database created ($(files "$DB"))" '[ -z "$(files "$DB")" ]'

# --- DBP: the framework databases into an empty directory -------------------------------------
rm -f "$DB"/*   # an empty directory, as on a first install
cp -R "$top/framework/setup/db" "$T/fw"
sed -i "s|^path = /var/www/db|path = $DB|" "$T/fw/db.info"
run tlania-dbprocess install "$T/fw"
check "DBP: dbprocess installs the framework databases (rc=$rc)" '[ "$rc" = 0 ]'
check "DBP: exactly acl/menu/samples/settings.db, no leftover ($(files "$DB"))" \
    '[ "$(files "$DB")" = "acl.db menu.db samples.db settings.db" ]'
check "DBP: each has its tables" \
    '(for d in acl menu samples settings; do [ "$(tables "$DB/$d.db")" -gt 0 ] || exit 1; done)'

# --- MM/MR: with the databases; settings.db is never opened -----------------------------------
mv "$DB/settings.db" "$T/settings.db.away"
run tlania-menumerge "$T/menu.xml"
check "MM: menumerge adds the menu item (rc=$rc)" \
    '[ "$rc" = 0 ] && [ "$(sqlite3 "$DB/menu.db" "SELECT count(*) FROM menu WHERE id = '"'zzmenutool'"'")" = 1 ]'
check "MM: settings.db not created" '[ ! -e "$DB/settings.db" ]'
run tlania-menuremove zzmenutool
check "MR: menuremove removes the menu item (rc=$rc)" \
    '[ "$rc" = 0 ] && [ "$(sqlite3 "$DB/menu.db" "SELECT count(*) FROM menu WHERE id = '"'zzmenutool'"'")" = 0 ]'
check "MR: settings.db not created" '[ ! -e "$DB/settings.db" ]'

# --- LNK: a symbolic link planted as menu.db ----------------------------------------------------
mv "$DB/menu.db" "$T/menu.db.real"
ln -s "$T/menu.db.real" "$DB/menu.db"
sum=$(cksum < "$T/menu.db.real")
run tlania-menumerge "$T/menu.xml"
check "LNK: menumerge refuses a menu.db link" '[ "$rc" != 0 ] && grep -q "menu.db" "$T/out"'
run tlania-menuremove zzmenutool
check "LNK: menuremove refuses a menu.db link" '[ "$rc" != 0 ] && grep -q "menu.db" "$T/out"'
check "LNK: the link target is untouched" '[ "$(cksum < "$T/menu.db.real")" = "$sum" ]'
finish
