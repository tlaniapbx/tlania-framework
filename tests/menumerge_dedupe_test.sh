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
# tlania-menumerge junta los menús y los recursos ACL repetidos (F-033). Issabel 5 puede traer el mismo
# menú dos veces en menu.db y dos recursos con el mismo nombre en acl.db (control_panel, ids 94 y 96),
# con los permisos repartidos entre ellos; un respaldo o una exportación los conserva y el menú sale
# repetido. Se ejecuta como cualquier usuario contra un árbol temporal (TLANIA_ROOT y TLANIA_DB_DIR,
# como tests/menu_tools_no_create_test.sh).
# Casos:
#   D1  menu.db: una sola fila del menú repetido
#   D2  acl.db: un solo recurso por nombre, el de id menor
#   D3  permisos de grupo: la unión de los dos recursos en el que se queda, sin filas repetidas
#   D4  permisos de usuario, accesos directos y avisos pasan al recurso que se queda
#   D5  la fusión se informa en la salida de errores
#   D6  una segunda ejecución no cambia nada ni informa nada (idempotente)
#   D7  el elemento de menu.xml se sigue agregando
#   D8  un privilegio repetido se quita y sus permisos de usuario y de grupo pasan al que se queda, sin filas repetidas
#   D9  con índices UNIQUE en las tablas de permisos y privilegios, la fusión termina sin error y no deja filas repetidas
#   D10 los privilegios se identifican por su columna id, no por rowid (una tabla con «id INT PRIMARY KEY» los separa)
#   D11 el historial de accesos (type history) se junta: misc.lib.php guarda cada menú una sola vez por usuario
# Uso: bash tests/menumerge_dedupe_test.sh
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
if [ "$(id -u)" = 0 ] && ! id asterisk >/dev/null 2>&1; then
    bad "runs as a regular user, or as root with the user asterisk"; 
# D9-D11: otro recurso repetido (zzdup, 200 y 201) sobre un acl.db con índices UNIQUE y con
# acl_module_privileges declarada «id INT PRIMARY KEY» (id no es alias de rowid); los rowid de los
# privilegios quedan en orden contrario a sus id
acl "CREATE UNIQUE INDEX u_gp ON acl_group_permission (id_action, id_group, id_resource);
    CREATE UNIQUE INDEX u_us ON acl_user_shortcut (id_user, id_resource, type);
    DROP TABLE acl_module_privileges;
    CREATE TABLE acl_module_privileges (id INT NOT NULL PRIMARY KEY, id_resource INTEGER NOT NULL, privilege VARCHAR(32) NOT NULL, desc_privilege TEXT);
    CREATE UNIQUE INDEX u_mp ON acl_module_privileges (id_resource, privilege);
    CREATE UNIQUE INDEX u_mgp ON acl_module_group_permissions (id_group, id_module_privilege);
    DELETE FROM acl_module_user_permissions; DELETE FROM acl_module_group_permissions;
    INSERT INTO acl_resource (id, name, description) VALUES (200, 'zzdup', 'Z'), (201, 'zzdup', 'Z');
    INSERT INTO acl_group_permission (id_action, id_group, id_resource) VALUES (1, 1, 200), (1, 1, 201), (1, 2, 201);
    INSERT INTO acl_user_shortcut (id_user, id_resource, type, description) VALUES (1, 200, 'history', 'a'), (1, 201, 'history', 'b');
    INSERT INTO acl_module_privileges (id, id_resource, privilege, desc_privilege) VALUES (31, 201, 'edit', 'Edit'), (30, 200, 'edit', 'Edit'), (40, 200, 'view', 'View'), (41, 201, 'view', 'View');
    INSERT INTO acl_module_user_permissions (id_user, id_module_privilege) VALUES (1, 31), (1, 41);
    INSERT INTO acl_module_group_permissions (id_group, id_module_privilege) VALUES (1, 30), (1, 31), (2, 31);"
run tlania-menumerge "$T/menu.xml"
check "D9: the merge with UNIQUE indexes exits 0 (rc=$rc)" '[ "$rc" = 0 ]'
check "D9: one zzdup resource (200) and its group permissions are the union, without repeated rows" \
    '[ "$(acl "SELECT (SELECT group_concat(id) FROM acl_resource WHERE name = '"'zzdup'"') || '"' '"' || (SELECT group_concat(g) FROM (SELECT id_group || '"':'"' || id_resource AS g FROM acl_group_permission WHERE id_resource IN (200, 201) ORDER BY 1))")" = "200 1:200,2:200" ]'
check "D10: the privileges kept are the lower ids (30 edit, 40 view) and the permissions point to those ids" \
    '[ "$(acl "SELECT (SELECT group_concat(p) FROM (SELECT id || '"':'"' || privilege AS p FROM acl_module_privileges WHERE id_resource IN (200, 201) ORDER BY 1)) || '"' '"' || (SELECT group_concat(u) FROM (SELECT id_user || '"':'"' || id_module_privilege AS u FROM acl_module_user_permissions ORDER BY 1)) || '"' '"' || (SELECT group_concat(g) FROM (SELECT id_group || '"':'"' || id_module_privilege AS g FROM acl_module_group_permissions ORDER BY 1))")" = "30:edit,40:view 1:30,1:40 1:30,2:30" ]'
check "D11: one history shortcut of user 1 for zzdup" \
    '[ "$(acl "SELECT count(*) FROM acl_user_shortcut WHERE id_user = 1 AND type = '"'history'"' AND id_resource IN (200, 201)")" = 1 ]'
finish
fi

BIN=$top/additionals/usr/bin
T=$(mktemp -d); trap 'rm -rf "$T"' EXIT
DB=$T/db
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
acl() { sqlite3 "$DB/acl.db" "$1"; }

# las bases de datos del framework, como en una instalación
cp -R "$top/framework/setup/db" "$T/fw"
sed -i "s|^path = /var/www/db|path = $DB|" "$T/fw/db.info"
run tlania-dbprocess install "$T/fw"
[ "$rc" = 0 ] || { bad "test setup: dbprocess installs the framework databases (rc=$rc)"; cat "$T/out"; finish; }

# el menú control_panel repetido, con los permisos repartidos entre sus dos recursos (94 y 96)
sqlite3 "$DB/menu.db" "INSERT INTO menu (id, IdParent, Link, Name, Type, order_no) VALUES
    ('control_panel', 'pbxconfig', '', 'Operator Panel', 'module', 5), ('control_panel', 'pbxconfig', '', 'Operator Panel', 'module', 5);"
acl "INSERT INTO acl_group (id, name, description) VALUES (2, 'operator', 'operators');
    INSERT INTO acl_resource (id, name, description) VALUES (94, 'control_panel', 'Operator Panel'), (96, 'control_panel', 'Operator Panel');
    INSERT INTO acl_group_permission (id_action, id_group, id_resource) VALUES (1, 1, 94), (1, 1, 96), (1, 2, 96);
    INSERT INTO acl_user_permission (id_action, id_user, id_resource) VALUES (1, 1, 96);
    INSERT INTO acl_user_shortcut (id_user, id_resource, type, description) VALUES (1, 96, 'history', 'x');
    INSERT INTO acl_notification (datetime_create, level, id_user, id_resource, content) VALUES ('2026-12-06 00:00:00', 'info', 1, 96, 'x');
    INSERT INTO acl_module_privileges (id, id_resource, privilege, desc_privilege) VALUES (10, 94, 'edit', 'Edit'), (11, 96, 'edit', 'Edit');
    INSERT INTO acl_module_user_permissions (id_user, id_module_privilege) VALUES (1, 11);
    INSERT INTO acl_module_group_permissions (id_group, id_module_privilege) VALUES (1, 10), (1, 11), (2, 11);"

cat > "$T/menu.xml" <<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<module>
  <menulist>
    <menuitem menuid="zzmenutool" desc="ZZ menu tool" parent="system" module="no" link="" order="99">
      <permissions><group id="1" name="administrator" desc="total access"/></permissions>
    </menuitem>
  </menulist>
</module>
XML

run tlania-menumerge "$T/menu.xml"
check "menumerge exits 0 (rc=$rc)" '[ "$rc" = 0 ]'
check "D1: one control_panel row in menu.db" \
    '[ "$(sqlite3 "$DB/menu.db" "SELECT count(*) FROM menu WHERE id = '"'control_panel'"'")" = 1 ]'
check "D2: one control_panel resource, the lower id (94)" \
    '[ "$(acl "SELECT group_concat(id) FROM acl_resource WHERE name = '"'control_panel'"'")" = 94 ]'
check "D3: group permissions are the union on id 94, without repeated rows" \
    '[ "$(acl "SELECT group_concat(id_group || '"':'"' || id_resource) FROM (SELECT id_group, id_resource FROM acl_group_permission WHERE id_resource IN (94, 96) ORDER BY 1, 2)")" = "1:94,2:94" ]'
check "D4: user permission, shortcut and notification moved to id 94" \
    '[ "$(acl "SELECT (SELECT group_concat(id_resource) FROM acl_user_permission WHERE id_user = 1 AND id_resource IN (94, 96)) || '"' '"' || (SELECT group_concat(id_resource) FROM acl_user_shortcut) || '"' '"' || (SELECT group_concat(id_resource) FROM acl_notification)")" = "94 94 94" ]'
check "D5: the merge is reported" \
    'grep -q "1 repeated menu rows removed" "$T/out" && grep -q "resource control_panel id 96 merged into id 94" "$T/out"'
check "D8: one edit privilege (id 10); user and group permissions point to it, without repeated rows" \
    '[ "$(acl "SELECT (SELECT group_concat(id) FROM acl_module_privileges WHERE privilege = '"'edit'"') || '"' '"' || (SELECT group_concat(id_user || '"':'"' || id_module_privilege) FROM acl_module_user_permissions) || '"' '"' || (SELECT group_concat(g) FROM (SELECT id_group || '"':'"' || id_module_privilege AS g FROM acl_module_group_permissions ORDER BY 1))")" = "10 1:10 1:10,2:10" ]'
check "D8: no user or group permission points to a missing privilege" \
    '[ "$(acl "SELECT (SELECT count(*) FROM acl_module_user_permissions WHERE id_module_privilege NOT IN (SELECT id FROM acl_module_privileges)) + (SELECT count(*) FROM acl_module_group_permissions WHERE id_module_privilege NOT IN (SELECT id FROM acl_module_privileges))")" = 0 ]'
check "D7: the menu.xml item is still added" \
    '[ "$(sqlite3 "$DB/menu.db" "SELECT count(*) FROM menu WHERE id = '"'zzmenutool'"'")" = 1 ]'

snap() { sqlite3 "$DB/menu.db" .dump; sqlite3 "$DB/acl.db" .dump; }
before=$(snap | cksum)
run tlania-menumerge "$T/menu.xml"
check "D6: a second run changes nothing and reports nothing (rc=$rc)" \
    '[ "$rc" = 0 ] && [ "$(snap | cksum)" = "$before" ] && ! grep -q -e "merged into" -e "repeated" "$T/out"'

# D9-D11: otro recurso repetido (zzdup, 200 y 201) sobre un acl.db con índices UNIQUE y con
# acl_module_privileges declarada «id INT PRIMARY KEY» (id no es alias de rowid); los rowid de los
# privilegios quedan en orden contrario a sus id
acl "CREATE UNIQUE INDEX u_gp ON acl_group_permission (id_action, id_group, id_resource);
    CREATE UNIQUE INDEX u_us ON acl_user_shortcut (id_user, id_resource, type);
    DROP TABLE acl_module_privileges;
    CREATE TABLE acl_module_privileges (id INT NOT NULL PRIMARY KEY, id_resource INTEGER NOT NULL, privilege VARCHAR(32) NOT NULL, desc_privilege TEXT);
    CREATE UNIQUE INDEX u_mp ON acl_module_privileges (id_resource, privilege);
    CREATE UNIQUE INDEX u_mgp ON acl_module_group_permissions (id_group, id_module_privilege);
    DELETE FROM acl_module_user_permissions; DELETE FROM acl_module_group_permissions;
    INSERT INTO acl_resource (id, name, description) VALUES (200, 'zzdup', 'Z'), (201, 'zzdup', 'Z');
    INSERT INTO acl_group_permission (id_action, id_group, id_resource) VALUES (1, 1, 200), (1, 1, 201), (1, 2, 201);
    INSERT INTO acl_user_shortcut (id_user, id_resource, type, description) VALUES (1, 200, 'history', 'a'), (1, 201, 'history', 'b');
    INSERT INTO acl_module_privileges (id, id_resource, privilege, desc_privilege) VALUES (31, 201, 'edit', 'Edit'), (30, 200, 'edit', 'Edit'), (40, 200, 'view', 'View'), (41, 201, 'view', 'View');
    INSERT INTO acl_module_user_permissions (id_user, id_module_privilege) VALUES (1, 31), (1, 41);
    INSERT INTO acl_module_group_permissions (id_group, id_module_privilege) VALUES (1, 30), (1, 31), (2, 31);"
run tlania-menumerge "$T/menu.xml"
check "D9: the merge with UNIQUE indexes exits 0 (rc=$rc)" '[ "$rc" = 0 ]'
check "D9: one zzdup resource (200) and its group permissions are the union, without repeated rows" \
    '[ "$(acl "SELECT (SELECT group_concat(id) FROM acl_resource WHERE name = '"'zzdup'"') || '"' '"' || (SELECT group_concat(g) FROM (SELECT id_group || '"':'"' || id_resource AS g FROM acl_group_permission WHERE id_resource IN (200, 201) ORDER BY 1))")" = "200 1:200,2:200" ]'
check "D10: the privileges kept are the lower ids (30 edit, 40 view) and the permissions point to those ids" \
    '[ "$(acl "SELECT (SELECT group_concat(p) FROM (SELECT id || '"':'"' || privilege AS p FROM acl_module_privileges WHERE id_resource IN (200, 201) ORDER BY 1)) || '"' '"' || (SELECT group_concat(u) FROM (SELECT id_user || '"':'"' || id_module_privilege AS u FROM acl_module_user_permissions ORDER BY 1)) || '"' '"' || (SELECT group_concat(g) FROM (SELECT id_group || '"':'"' || id_module_privilege AS g FROM acl_module_group_permissions ORDER BY 1))")" = "30:edit,40:view 1:30,1:40 1:30,2:30" ]'
check "D11: one history shortcut of user 1 for zzdup" \
    '[ "$(acl "SELECT count(*) FROM acl_user_shortcut WHERE id_user = 1 AND type = '"'history'"' AND id_resource IN (200, 201)")" = 1 ]'
finish
