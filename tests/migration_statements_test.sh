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
# shellcheck disable=SC2016,SC2317  # las cadenas de check se evalúan después con eval; el código PHP es texto literal
# Pruebas de las sentencias de migración de nombres:
# additionals/usr/share/tlania/migration/{statements.tsv,keep.tsv,mariadb/,sqlite/} y su
# ejecutor tlania-name-migration. Un fixture sintético con los nombres antiguos de Issabel se carga en una
# instancia privada de MariaDB y en archivos SQLite; el efecto de cada sentencia se comprueba por su id,
# y luego: los recuentos de filas y las sumas de verificación de todo lo que una sentencia no nombra no cambian, una
# segunda ejecución aplica 0 sentencias, --dry-run no cambia nada, un conflicto (ambos nombres) se rechaza
# sin cambiar nada, una ejecución interrumpida se reanuda hasta el mismo estado final, un origen que
# ya usa los nombres de Tlania se deja intacto, una tabla MyISAM/latin1 (forma de EL7) se maneja, y
# el escaneo de sobrantes clasifica cada coincidencia restante mediante keep.tsv.
#
# Uso: bash tests/migration_statements_test.sh
#   TLANIA_MIGRATION_DIR=DIR  directorio de sentencias que se prueba (por omisión, el de este repositorio)
# Requiere bash, php con pdo_sqlite (SKIP sin él); la sección de MariaDB requiere mariadbd,
# mariadb-install-db, el cliente mariadb y php pdo_mysql (SKIP sin ellos). Se ejecuta como
# usuario normal; el estado temporal vive en mktemp -d y se elimina al salir. Sin datos reales: cada
# valor de abajo es inventado para la prueba.
set -u
here=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
repo=$(dirname "$here")
mdir=${TLANIA_MIGRATION_DIR:-$repo/additionals/usr/share/tlania/migration}
tool=$mdir/tlania-name-migration
fail=0
check() { if eval "$2"; then echo "PASS: $1"; else echo "FAIL: $1"; fail=1; fi; }

command -v php > /dev/null || { echo "SKIP: php not installed"; exit 0; }
php -r 'exit(extension_loaded("pdo_sqlite") ? 0 : 1);' || { echo "SKIP: php pdo_sqlite not installed"; exit 0; }
scratch=$(mktemp -d)
LIVE_PID=""
cleanup() { [ -n "$LIVE_PID" ] && kill "$LIVE_PID" 2> /dev/null && wait "$LIVE_PID" 2> /dev/null; rm -rf "$scratch"; }
trap cleanup EXIT

tnm() { php "$tool" "$@"; }

echo "# statement files"
check "the runner exists and the statement files load (--list)" "[ -f '$tool' ] && tnm --list > '$scratch/list' 2> '$scratch/list.err'"
ids=$(cut -f1 "$scratch/list" 2> /dev/null | paste -sd' ')
check "every statement of the T18.4 list is defined (M1-M6, Q1-Q3): $ids" "[ \"\$ids\" = 'M1 M2 M3 M4 M5a M5b M5c M5d M5e M5f M5g M5h M5i M5j M5k M5l M5m M5n M5o M5p M5q M6 Q1a Q1b Q1c Q2a Q2b Q2c Q2d Q2e Q3' ]"
check "every statement names its source" "[ -s '$scratch/list' ] && ! awk -F'\t' '\$5 == \"\" { bad = 1 } END { exit !bad }' '$scratch/list'"
check "a statement file with two statements in one block is refused (exit 2)" "cp -r '$mdir' '$scratch/bad' && printf -- '-- @id X1\nSELECT 1;\nSELECT 2;\n' >> '$scratch/bad/sqlite/30-meet.sql' && php '$scratch/bad/tlania-name-migration' --list > /dev/null 2>&1; [ \$? = 2 ]"
check "a block without a statements.tsv row is refused (exit 2)" "cp -r '$mdir' '$scratch/bad2' && printf -- '-- @id X2\nSELECT 1;\n' >> '$scratch/bad2/sqlite/30-meet.sql' && php '$scratch/bad2/tlania-name-migration' --list > /dev/null 2>&1; [ \$? = 2 ]"

# ---------------------------------------------------------------------------------------------
echo "# SQLite"
sq() { php -r '$c = new PDO("sqlite:".$argv[1]); foreach (explode(";\n", $argv[2]) as $s) if (trim($s) !== "") { $r = $c->query($s); if ($r->columnCount() > 0) foreach ($r->fetchAll(PDO::FETCH_NUM) as $row) echo implode("|", array_map(function ($v) { return is_null($v) ? "NULL" : $v; }, $row)), "\n"; }' "$@"; }
MEET_OLD="Howdy!<br/><br/>You have been invited to a Video Conference, please <a href=''{LINK}''>click here</a> to join or go to https://issabel.video and enter the Room ID {ROOMID}"
mk_sqlite() { # DIR: settings.db, menu.db, acl.db, meet.db con los nombres antiguos (formas de la VM)
    local d=$1; mkdir -p "$d"; rm -f "$d"/*.db
    sq "$d/settings.db" "CREATE TABLE settings (key varchar(32), value varchar(32));
INSERT INTO settings VALUES ('issabel_version_release', '5.0.0-1'), ('uissabel', 'u-1234'), ('activatedIssabelPBX', '1'), ('language', 'es'), ('theme', 'tenant')"
    sq "$d/menu.db" "CREATE TABLE menu (id varchar(40), IdParent varchar(40), Link varchar(250), Name varchar(250), Type varchar(20), order_no Integer);
INSERT INTO menu VALUES ('_issabelutils', '', '', 'Utilities', 'module', 0), ('helper', '_issabelutils', '', 'Helper', 'module', 1), ('meet', 'extras', '', 'Issabel Meet', 'module', 1), ('extras', '', '', 'Extras', 'module', 9), ('mine', 'extras', '', 'Issabel Meet notes of the admin', 'module', 2)"
    sq "$d/acl.db" "CREATE TABLE acl_resource (id INTEGER PRIMARY KEY, name varchar(50), description varchar(180));
CREATE TABLE acl_group_permission (id INTEGER PRIMARY KEY, id_action INTEGER, id_group INTEGER, id_resource INTEGER);
INSERT INTO acl_resource VALUES (1, 'pbxconfig', 'PBX Configuration'), (2, '_issabelpanel', 'Panels'), (85, 'meet', 'Issabel Meet');
INSERT INTO acl_group_permission VALUES (1, 1, 1, 1), (2, 1, 1, 2), (3, 1, 1, 85)"
    sq "$d/meet.db" "CREATE TABLE emailconfig (id integer primary key, subject varchar(255) not null, content text);
INSERT INTO emailconfig VALUES (1, 'Issabel Meet Invitation', '$MEET_OLD')"
}
sha() { sha256sum "$@" | cut -d' ' -f1 | paste -sd' '; }
S=$scratch/sqlite; mk_sqlite "$S"
SQL_ARGS=(--sqlite "$S/settings.db" --sqlite "$S/menu.db" --sqlite "$S/acl.db" --sqlite "$S/meet.db")
inv_sq() { tnm --inventory "${SQL_ARGS[@]}"; }
inv_sq > "$scratch/sq.inv0"
before=$(sha "$S"/*.db)
out=$(tnm --dry-run "${SQL_ARGS[@]}"); rc=$?
check "sqlite --dry-run exits 0 and lists WOULD for Q1a Q1b Q1c Q2a Q2b Q2c Q2d Q2e Q3" "[ $rc = 0 ] && [ \"\$(echo \"\$out\" | awk '/^WOULD/ {print \$2}' | paste -sd' ')\" = 'Q1a Q1b Q1c Q2a Q2b Q2c Q2d Q2e Q3' ]"
check "sqlite --dry-run changes no file" "[ \"\$(sha '$S'/*.db)\" = '$before' ]"
out=$(tnm "${SQL_ARGS[@]}"); rc=$?
echo "$out" > "$scratch/sq.run1"
check "sqlite apply exits 0 (rc=$rc)" "[ $rc = 0 ]"
check "Q1a settings key issabel_version_release -> tlania_version_release, value kept" "[ \"\$(sq '$S/settings.db' \"SELECT value FROM settings WHERE key = 'tlania_version_release'\")\" = 5.0.0-1 ] && [ -z \"\$(sq '$S/settings.db' \"SELECT 1 FROM settings WHERE key = 'issabel_version_release'\")\" ]"
check "Q1b settings key uissabel -> utlania, value kept" "[ \"\$(sq '$S/settings.db' \"SELECT value FROM settings WHERE key = 'utlania'\")\" = u-1234 ]"
check "Q1c settings key activatedIssabelPBX -> activatedTlaniaPBX, value kept" "[ \"\$(sq '$S/settings.db' \"SELECT value FROM settings WHERE key = 'activatedTlaniaPBX'\")\" = 1 ]"
check "Q2a menu id _issabelutils -> _tlaniautils" "[ \"\$(sq '$S/menu.db' \"SELECT Name FROM menu WHERE id = '_tlaniautils'\")\" = Utilities ]"
check "Q2b menu IdParent _issabelutils -> _tlaniautils" "[ \"\$(sq '$S/menu.db' \"SELECT IdParent FROM menu WHERE id = 'helper'\")\" = _tlaniautils ]"
check "Q2c menu Name 'Issabel Meet' -> 'Tlania Meet'; a different administrator text is kept" "[ \"\$(sq '$S/menu.db' \"SELECT Name FROM menu WHERE id = 'meet'\")\" = 'Tlania Meet' ] && [ \"\$(sq '$S/menu.db' \"SELECT Name FROM menu WHERE id = 'mine'\")\" = 'Issabel Meet notes of the admin' ]"
check "Q2d acl_resource name _issabelpanel -> _tlaniapanel, same id" "[ \"\$(sq '$S/acl.db' \"SELECT id FROM acl_resource WHERE name = '_tlaniapanel'\")\" = 2 ]"
check "Q2e acl_resource description 'Issabel Meet' -> 'Tlania Meet'" "[ \"\$(sq '$S/acl.db' \"SELECT description FROM acl_resource WHERE id = 85\")\" = 'Tlania Meet' ]"
check "Q3 meet subject -> 'Tlania Meet Invitation'; the shipped content is kept" "[ \"\$(sq '$S/meet.db' 'SELECT subject FROM emailconfig')\" = 'Tlania Meet Invitation' ] && sq '$S/meet.db' 'SELECT content FROM emailconfig' | grep -q 'https://issabel.video and enter'"
check "every APPLY line reports equal row counts and an equal checksum of the untouched columns" "[ \"\$(grep -c '^APPLY' '$scratch/sq.run1')\" = 9 ] && ! grep '^APPLY' '$scratch/sq.run1' | grep -qv 'rows \([0-9]*\) = \1, untouched columns .* equal'"
inv_sq > "$scratch/sq.inv1"
check "row counts of every SQLite table unchanged" "[ \"\$(awk '{print \$3, \$5}' '$scratch/sq.inv0')\" = \"\$(awk '{print \$3, \$5}' '$scratch/sq.inv1')\" ]"
check "permissions (acl_group_permission) untouched: same checksum" "[ \"\$(grep acl_group_permission '$scratch/sq.inv0')\" = \"\$(grep acl_group_permission '$scratch/sq.inv1')\" ]"
check "PRAGMA integrity_check ok on every file" "(for f in '$S'/*.db; do [ \"\$(sq \"\$f\" 'PRAGMA integrity_check')\" = ok ] || exit 1; done)"
after=$(sha "$S"/*.db)
out=$(tnm "${SQL_ARGS[@]}"); rc=$?
check "second sqlite run: exit 0, 0 statements applied, files byte-identical" "[ $rc = 0 ] && [ \"\$(echo \"\$out\" | grep -c '^SUMMARY sqlite .*: applied 0,')\" = 4 ] && [ \"\$(sha '$S'/*.db)\" = '$after' ]"
out=$(tnm --scan "${SQL_ARGS[@]}"); rc=$?
check "scan after the statements: the Meet content KEPT by keep.tsv, settings/acl/meet 0 unclassified" "echo \"\$out\" | grep -q '^KEPT sqlite meet.db.emailconfig.content: 1 of 1' && [ \"\$(echo \"\$out\" | grep -c '^SCAN sqlite \\(settings\\|acl\\|meet\\).db: 0 unclassified$')\" = 3 ]"
check "scan: the administrator's menu text is the only unclassified match (exit 3)" "[ $rc = 3 ] && [ \"\$(echo \"\$out\" | grep '^UNCLASSIFIED')\" = 'UNCLASSIFIED value sqlite menu.db.menu.Name: 1' ]"
sq "$S/menu.db" "INSERT INTO menu VALUES ('custom', 'extras', '', 'Issabel legacy link', 'module', 3)"
out=$(tnm --scan --sqlite "$S/menu.db"); rc=$?
check "scan counts a further unclassified value (exit 3)" "[ $rc = 3 ] && echo \"\$out\" | grep -q '^UNCLASSIFIED value sqlite menu.db.menu.Name: 2$'"

# conflicto: existen ambas claves -> se rechaza, y la sentencia anterior del mismo archivo se revierte
C=$scratch/sqconf; mk_sqlite "$C"
sq "$C/settings.db" "INSERT INTO settings VALUES ('utlania', 'u-new')"
before=$(sha "$C/settings.db")
out=$(tnm --sqlite "$C/settings.db"); rc=$?
check "sqlite conflict (uissabel and utlania both exist): exit 1, FAIL Q1b names the conflict" "[ $rc = 1 ] && echo \"\$out\" | grep -q '^FAIL Q1b sqlite settings.db.settings: conflict'"
check "sqlite conflict: the whole file transaction is rolled back (Q1a undone, file unchanged)" "echo \"\$out\" | grep -q '^ROLLBACK sqlite settings.db' && [ \"\$(sha '$C/settings.db')\" = '$before' ]"

# ejecución interrumpida (se detiene tras Q2a, como lo haría un kill) se reanuda hasta el mismo estado final
I=$scratch/sqint; mk_sqlite "$I"
TLANIA_MIGRATION_STOP_AFTER=Q2a tnm --sqlite "$I/menu.db" > "$scratch/sqint.out"
check "interrupted sqlite file transaction leaves menu.db unchanged" "[ \"\$(sq '$I/menu.db' \"SELECT count(*) FROM menu WHERE id = '_issabelutils'\")\" = 1 ]"
tnm --sqlite "$I/settings.db" --sqlite "$I/menu.db" --sqlite "$I/acl.db" --sqlite "$I/meet.db" > /dev/null
check "the resumed run reaches the same content as an uninterrupted run" "[ \"\$(tnm --inventory --sqlite '$I/settings.db' --sqlite '$I/menu.db' --sqlite '$I/acl.db' --sqlite '$I/meet.db')\" = \"\$(cat '$scratch/sq.inv1')\" ]"

# un origen que ya usa los nombres de Tlania
T=$scratch/sqtl; mkdir -p "$T"
sq "$T/settings.db" "CREATE TABLE settings (key varchar(32), value varchar(32)); INSERT INTO settings VALUES ('tlania_version_release', '5.0.0-30'), ('utlania', 'x')"
before=$(sha "$T/settings.db")
out=$(tnm --sqlite "$T/settings.db"); rc=$?
check "Tlania-named settings.db: 0 applied, unchanged" "[ $rc = 0 ] && echo \"\$out\" | grep -q '^SUMMARY sqlite settings.db: applied 0, skipped 3, failed 0' && [ \"\$(sha '$T/settings.db')\" = '$before' ]"
check "a file name without statements is skipped" "tnm --sqlite '$S/menu.db' > /dev/null && cp '$S/menu.db' '$scratch/other.db' && tnm --sqlite '$scratch/other.db' | grep -q '^SKIP sqlite other.db: no statements'"
check "a symlinked SQLite file is refused (exit 2)" "ln -s '$S/menu.db' '$scratch/link.db'; tnm --sqlite '$scratch/link.db' > /dev/null 2>&1; [ \$? = 2 ]"

# ---------------------------------------------------------------------------------------------
echo "# live MariaDB (private instance, synthetic fixture)"
MDB=$(PATH=$PATH:/usr/sbin:/usr/libexec command -v mariadbd || true)
MDI=$(PATH=$PATH:/usr/sbin:/usr/bin command -v mariadb-install-db || true)
CLI=$(command -v mariadb || command -v mysql || true)
if [ -z "$MDB" ] || [ -z "$MDI" ] || [ -z "$CLI" ]; then
    echo "SKIP: mariadbd, mariadb-install-db or the mariadb client not installed (MariaDB section)"
    exit $fail
fi
if ! php -r 'exit(extension_loaded("pdo_mysql") ? 0 : 1);'; then
    echo "SKIP: php pdo_mysql not installed (MariaDB section)"
    exit $fail
fi
L=$scratch/mdb; mkdir -p "$L"; SOCK=$L/sock
"$MDI" --no-defaults --auth-root-authentication-method=normal --user="$(id -un)" --datadir="$L/data" > "$L/install.log" 2>&1
"$MDB" --no-defaults --user="$(id -un)" --datadir="$L/data" --socket="$SOCK" --skip-networking --pid-file="$L/pid" --log-error="$L/err.log" & LIVE_PID=$!
for _ in $(seq 150); do [ -S "$SOCK" ] && break; sleep 0.2; done
check "private MariaDB started" "[ -S '$SOCK' ]"
db() { "$CLI" --no-defaults -S "$SOCK" -uroot -N "$@"; }
M=(--socket "$SOCK")

fixture() { # $1: el10 (InnoDB utf8mb4) | el7 (MyISAM latin1, an Issabel 4 shape)
    local eng=InnoDB cs=utf8mb4
    [ "$1" = el7 ] && { eng=MyISAM; cs=latin1; }
    db -e "DROP DATABASE IF EXISTS asterisk; DROP DATABASE IF EXISTS asteriskcdrdb"
    db << EOF
CREATE DATABASE asterisk; USE asterisk;
CREATE TABLE issabelpbx_settings (keyword varchar(50) NOT NULL, value varchar(255), name varchar(80), level tinyint(1), description text, type varchar(25), options text, defaultval varchar(255), readonly tinyint(1), hidden tinyint(1), category varchar(50), module varchar(25), emptyok tinyint(1), sortorder int(11), PRIMARY KEY (keyword)) ENGINE=$eng DEFAULT CHARSET=$cs;
INSERT INTO issabelpbx_settings (keyword, value, name, description, options, defaultval, category) VALUES
 ('DIE_ISSABELPBX_VERBOSE', '1', 'Provide Verbose Tracebacks', 'when die_issabelpbx() is called', '', '0', 'Developer'),
 ('USE_ISSABELPBX_MENU_CONF', '0', 'Use issabelpbx_menu.conf Configuration', 'IssabelPBX menu', '', '0', 'GUI'),
 ('BRAND_IMAGE_ISSABELPBX_FOOT', 'images/issabelpbx_small.png', 'Image: Footer', '', '', 'images/issabelpbx_small.png', 'Styling'),
 ('BRAND_IMAGE_ISSABELPBX_LINK_FOOT', 'https://www.issabel.org', 'Link', '', '', 'https://www.issabel.org', 'Styling'),
 ('BRAND_IMAGE_ISSABELPBX_LINK_LEFT', 'https://example.test/', 'Link', '', '', 'https://www.issabel.org', 'Styling'),
 ('BRAND_ISSABELPBX_ALT_FOOT', 'IssabelPBX;', 'Alt', '', '', 'IssabelPBX;', 'Styling'),
 ('BRAND_ISSABELPBX_ALT_LEFT', 'Acme PBX', 'Alt', '', '', 'IssabelPBX', 'Styling'),
 ('VIEW_ISSABELPBX', 'views/issabelpbx.php', 'View: issabelpbx.php', '', '', 'views/issabelpbx.php', 'Styling'),
 ('VIEW_ISSABELPBX_ADMIN', 'views/issabelpbx_admin.php', 'View', '', '', 'views/issabelpbx_admin.php', 'Styling'),
 ('VIEW_ISSABELPBX_RELOAD', 'views/issabelpbx_reload.php', 'View', '', '', 'views/issabelpbx_reload.php', 'Styling'),
 ('VIEW_ISSABELPBX_RELOADBAR', 'views/custom_reloadbar.php', 'View', '', '', 'views/issabelpbx_reloadbar.php', 'Styling'),
 ('BRAND_TITLE', 'IssabelPBX', 'Page Title', '', '', 'IssabelPBX', 'Styling'),
 ('IPBXDBUGFILE', '/var/log/asterisk/issabelpbx_dbug', 'Debug File', 'IssabelPBX debug file', '', '/var/log/asterisk/issabelpbx_dbug', 'Developer'),
 ('IPBX_LOG_FILE', '/srv/logs/pbx.log', 'IssabelPBX Log File', '', '', '/var/log/asterisk/issabelpbx.log', 'System'),
 ('PDFAUTHOR', 'www.issabel.org', 'tiff2pdf Author', '', '', 'www.issabel.org', 'Styling'),
 ('MODULE_REPO', 'http://cloud.issabel.org,http://cloud2.issabel.org', 'Repo Server', '', '', 'http://cloud.issabel.org,http://cloud2.issabel.org', 'Internal'),
 ('PHP_ERROR_HANDLER_OUTPUT', 'issabelpbxlog', 'PHP Error Log Output', '', 'dbug,issabelpbxlog,off', 'issabelpbxlog', 'System'),
 ('AMPDBENGINE', 'mysql', 'Database Engine', 'IssabelPBX database', '', 'mysql', 'System'),
 ('AMPMGRPASS', 'synthetic-ami-secret', 'Asterisk Manager Password', '', '', 'amp111', 'Asterisk Manager'),
 ('BRAND_TITLE_LOWER', 'issabelpbx', 'lower case admin value of another keyword', '', '', '', 'Styling');
UPDATE issabelpbx_settings SET emptyok = 0 WHERE keyword = 'MODULE_REPO';
CREATE TABLE issabelpbx_log (id int NOT NULL AUTO_INCREMENT PRIMARY KEY, time datetime, section varchar(50), level varchar(20), status int, message text) ENGINE=$eng DEFAULT CHARSET=$cs;
INSERT INTO issabelpbx_log (time, section, level, status, message) VALUES ('2026-01-01 10:00:00', 'retrieve_conf', 'devel-debug', 0, 'IssabelPBX reload'), ('2026-01-01 10:01:00', 'core', 'error', 1, 'other');
CREATE TABLE issabelpbx_users (id int NOT NULL PRIMARY KEY, username varchar(150)) ENGINE=$eng DEFAULT CHARSET=$cs;
INSERT INTO issabelpbx_users VALUES (1, 'alice'), (2, 'bob');
CREATE TABLE issabelpbx_users_settings (uid int NOT NULL, \`key\` varchar(255) NOT NULL, val text, PRIMARY KEY (uid, \`key\`)) ENGINE=$eng DEFAULT CHARSET=$cs;
INSERT INTO issabelpbx_users_settings VALUES (1, 'lang', 'es');
CREATE TABLE notifications (module varchar(24) NOT NULL, id varchar(24) NOT NULL, level int NOT NULL, display_text varchar(255) NOT NULL, extended_text text NOT NULL, link varchar(255) NOT NULL, reset tinyint(1) NOT NULL, candelete tinyint(1) NOT NULL, timestamp int NOT NULL, PRIMARY KEY (module, id)) ENGINE=$eng DEFAULT CHARSET=$cs;
INSERT INTO notifications VALUES ('issabelpbx', 'NEWUPDATES', 300, 'There is 1 module available', '', '', 0, 0, 1700000000), ('issabelpbx', 'NOEMAIL', 600, 'No email address', '', '', 0, 1, 1700000001), ('retrieve_conf', 'SYMLINKNOTICE', 500, 'Symlink Conflict Resolved', '', '', 0, 1, 1700000002);
CREATE TABLE users (extension varchar(20) NOT NULL PRIMARY KEY, name varchar(50)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO users VALUES ('100', 'Reception'), ('101', 'Issabel test phone');
CREATE TABLE fax_details (id int NOT NULL PRIMARY KEY, name varchar(20)) ENGINE=MyISAM DEFAULT CHARSET=latin1;
INSERT INTO fax_details VALUES (1, 'fax');
CREATE TABLE module_xml (id varchar(20) NOT NULL PRIMARY KEY, time int, data longblob) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO module_xml VALUES ('module_repo', 1700000000, 'http://cloud.issabel.org');
CREATE DATABASE asteriskcdrdb; USE asteriskcdrdb;
CREATE TABLE cdr (uniqueid varchar(32) NOT NULL PRIMARY KEY, dcontext varchar(80), lastdata varchar(80)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO cdr VALUES ('1', 'issabel-test-echo', ''), ('2', 'from-internal', 'issabel-tts.agi,hello');
EOF
}
inv_db() { tnm --inventory --mariadb asterisk,asteriskcdrdb "${M[@]}"; }
get() { db -e "SELECT CONCAT_WS('|', keyword, value, defaultval, options) FROM asterisk.tlaniapbx_settings WHERE keyword = BINARY '$1'"; }

fixture el10
inv_db > "$scratch/db.inv0"
check "fixture loaded (8 tables in asterisk, 20 settings rows)" "[ \"\$(db -e \"SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = 'asterisk'\")\" = 8 ] && [ \"\$(db -e 'SELECT COUNT(*) FROM asterisk.issabelpbx_settings')\" = 20 ]"
out=$(tnm --dry-run --mariadb asterisk "${M[@]}"); rc=$?
echo "$out" > "$scratch/db.dry"
check "mariadb --dry-run exits 0 and would apply M1-M4, M5a-M5q, M6" "[ $rc = 0 ] && [ \"\$(awk '/^WOULD/ {print \$2}' '$scratch/db.dry' | paste -sd' ')\" = 'M1 M2 M3 M4 M5a M5b M5c M5d M5e M5f M5g M5h M5i M5j M5k M5l M5m M5n M5o M5p M5q M6' ]"
check "mariadb --dry-run changes nothing (inventory identical)" "[ \"\$(inv_db)\" = \"\$(cat '$scratch/db.inv0')\" ]"
out=$(tnm --mariadb asterisk "${M[@]}"); rc=$?
echo "$out" > "$scratch/db.run1"
check "mariadb apply exits 0 (rc=$rc)" "[ $rc = 0 ]"
tables=$(db -e "SELECT GROUP_CONCAT(table_name ORDER BY table_name SEPARATOR ' ') FROM information_schema.tables WHERE table_schema = 'asterisk'")
check "M1 issabelpbx_settings -> tlaniapbx_settings with its 20 rows" "[ \"\$(db -e 'SELECT COUNT(*) FROM asterisk.tlaniapbx_settings')\" = 20 ] && ! echo '$tables' | grep -qw issabelpbx_settings"
check "M2 issabelpbx_log -> tlaniapbx_log with its 2 rows" "[ \"\$(db -e 'SELECT COUNT(*) FROM asterisk.tlaniapbx_log')\" = 2 ] && ! echo '$tables' | grep -qw issabelpbx_log"
check "M3 issabelpbx_users -> tlaniapbx_users (userman present)" "[ \"\$(db -e 'SELECT COUNT(*) FROM asterisk.tlaniapbx_users')\" = 2 ]"
check "M4 issabelpbx_users_settings -> tlaniapbx_users_settings" "[ \"\$(db -e 'SELECT COUNT(*) FROM asterisk.tlaniapbx_users_settings')\" = 1 ]"
check "M5a DIE_ISSABELPBX_VERBOSE -> DIE_TLANIAPBX_VERBOSE, administrator value 1 kept" "[ \"\$(get DIE_TLANIAPBX_VERBOSE)\" = 'DIE_TLANIAPBX_VERBOSE|1|0|' ]"
check "M5b USE_ISSABELPBX_MENU_CONF -> USE_TLANIAPBX_MENU_CONF" "[ \"\$(get USE_TLANIAPBX_MENU_CONF)\" = 'USE_TLANIAPBX_MENU_CONF|0|0|' ]"
check "M5c BRAND_IMAGE_TLANIAPBX_FOOT, old default value replaced" "[ \"\$(get BRAND_IMAGE_TLANIAPBX_FOOT)\" = 'BRAND_IMAGE_TLANIAPBX_FOOT|images/tlaniapbx_small.png|images/tlaniapbx_small.png|' ]"
check "M5d BRAND_IMAGE_TLANIAPBX_LINK_FOOT, old default link emptied" "[ \"\$(get BRAND_IMAGE_TLANIAPBX_LINK_FOOT)\" = 'BRAND_IMAGE_TLANIAPBX_LINK_FOOT|||' ]"
check "M5e BRAND_IMAGE_TLANIAPBX_LINK_LEFT, administrator link kept, defaultval updated" "[ \"\$(get BRAND_IMAGE_TLANIAPBX_LINK_LEFT)\" = 'BRAND_IMAGE_TLANIAPBX_LINK_LEFT|https://example.test/||' ]"
check "M5f BRAND_TLANIAPBX_ALT_FOOT 'TlaniaPBX;'" "[ \"\$(get BRAND_TLANIAPBX_ALT_FOOT)\" = 'BRAND_TLANIAPBX_ALT_FOOT|TlaniaPBX;|TlaniaPBX;|' ]"
check "M5g BRAND_TLANIAPBX_ALT_LEFT, administrator text 'Acme PBX' kept" "[ \"\$(get BRAND_TLANIAPBX_ALT_LEFT)\" = 'BRAND_TLANIAPBX_ALT_LEFT|Acme PBX|TlaniaPBX|' ]"
check "M5h VIEW_TLANIAPBX" "[ \"\$(get VIEW_TLANIAPBX)\" = 'VIEW_TLANIAPBX|views/tlaniapbx.php|views/tlaniapbx.php|' ]"
check "M5i VIEW_TLANIAPBX_ADMIN" "[ \"\$(get VIEW_TLANIAPBX_ADMIN)\" = 'VIEW_TLANIAPBX_ADMIN|views/tlaniapbx_admin.php|views/tlaniapbx_admin.php|' ]"
check "M5j VIEW_TLANIAPBX_RELOAD" "[ \"\$(get VIEW_TLANIAPBX_RELOAD)\" = 'VIEW_TLANIAPBX_RELOAD|views/tlaniapbx_reload.php|views/tlaniapbx_reload.php|' ]"
check "M5k VIEW_TLANIAPBX_RELOADBAR, administrator view kept" "[ \"\$(get VIEW_TLANIAPBX_RELOADBAR)\" = 'VIEW_TLANIAPBX_RELOADBAR|views/custom_reloadbar.php|views/tlaniapbx_reloadbar.php|' ]"
check "M5l BRAND_TITLE IssabelPBX -> TlaniaPBX" "[ \"\$(get BRAND_TITLE)\" = 'BRAND_TITLE|TlaniaPBX|TlaniaPBX|' ]"
check "M5m IPBXDBUGFILE default path renamed" "[ \"\$(get IPBXDBUGFILE)\" = 'IPBXDBUGFILE|/var/log/asterisk/tlaniapbx_dbug|/var/log/asterisk/tlaniapbx_dbug|' ]"
check "M5n IPBX_LOG_FILE administrator path kept, defaultval renamed" "[ \"\$(get IPBX_LOG_FILE)\" = 'IPBX_LOG_FILE|/srv/logs/pbx.log|/var/log/asterisk/tlaniapbx.log|' ]"
check "M5o PDFAUTHOR www.issabel.org -> TlaniaPBX" "[ \"\$(get PDFAUTHOR)\" = 'PDFAUTHOR|TlaniaPBX|TlaniaPBX|' ]"
check "M5p MODULE_REPO old repository default emptied (D12)" "[ \"\$(get MODULE_REPO)\" = 'MODULE_REPO|||' ]"
check "M5p MODULE_REPO may stay empty: emptyok 0 -> 1 like a fresh install (T18.5 D1)" "[ \"\$(db -e \"SELECT emptyok FROM asterisk.tlaniapbx_settings WHERE keyword = BINARY 'MODULE_REPO'\")\" = 1 ]"
check "M5q PHP_ERROR_HANDLER_OUTPUT option token renamed" "[ \"\$(get PHP_ERROR_HANDLER_OUTPUT)\" = 'PHP_ERROR_HANDLER_OUTPUT|tlaniapbxlog|tlaniapbxlog|dbug,tlaniapbxlog,off' ]"
check "rows without a statement are untouched (secret, case-insensitive look-alike value)" "[ \"\$(get AMPMGRPASS)\" = 'AMPMGRPASS|synthetic-ami-secret|amp111|' ] && [ \"\$(get BRAND_TITLE_LOWER)\" = 'BRAND_TITLE_LOWER|issabelpbx||' ]"
check "M6 notifications module issabelpbx -> tlaniapbx, other modules kept" "[ \"\$(db -e \"SELECT GROUP_CONCAT(CONCAT(module, '/', id) ORDER BY id) FROM asterisk.notifications\")\" = 'tlaniapbx/NEWUPDATES,tlaniapbx/NOEMAIL,retrieve_conf/SYMLINKNOTICE' ]"
check "every APPLY line reports equal row counts and an equal checksum of the untouched columns" "[ \"\$(grep -c '^APPLY' '$scratch/db.run1')\" = 22 ] && ! grep '^APPLY' '$scratch/db.run1' | grep -qv 'rows \([0-9]*\) = \1, untouched columns .* equal'"
check "row statements on InnoDB ran in a transaction (no non-transactional note)" "! grep -q 'non-transactional' '$scratch/db.run1'"
inv_db > "$scratch/db.inv1"
strip() { sed -E 's/asterisk\.(issabel|tlania)pbx_/asterisk.Xpbx_/' "$1" | sort; }
check "row count of every table equal before and after (renamed tables compared by name)" "[ \"\$(strip '$scratch/db.inv0' | awk '{print \$3, \$5}')\" = \"\$(strip '$scratch/db.inv1' | awk '{print \$3, \$5}')\" ]"
check "tables no statement names keep their checksum (users, fax_details MyISAM, module_xml, cdr, log, userman)" "(for t in asterisk.users asterisk.fax_details asterisk.module_xml asteriskcdrdb.cdr asterisk.Xpbx_log asterisk.Xpbx_users asterisk.Xpbx_users_settings; do [ -n \"\$(strip '$scratch/db.inv0' | grep \" \$t \")\" ] && [ \"\$(strip '$scratch/db.inv0' | grep \" \$t \")\" = \"\$(strip '$scratch/db.inv1' | grep \" \$t \")\" ] || exit 1; done)"
check "mariadb-check: CHECK TABLE status OK for the touched tables" "[ \"\$(db -e 'CHECK TABLE asterisk.tlaniapbx_settings, asterisk.notifications, asterisk.tlaniapbx_log' | awk '\$3 == \"status\" && \$4 != \"OK\"' | wc -l)\" = 0 ]"
out=$(tnm --mariadb asterisk "${M[@]}"); rc=$?
check "second run: exit 0, applied 0, inventory identical" "[ $rc = 0 ] && echo \"\$out\" | grep -q '^SUMMARY mariadb asterisk: applied 0, skipped 22, failed 0' && [ \"\$(inv_db)\" = \"\$(cat '$scratch/db.inv1')\" ]"
out=$(tnm --scan --mariadb asterisk,asteriskcdrdb "${M[@]}"); rc=$?
echo "$out" > "$scratch/db.scan"
check "scan prints the query it runs" "grep -qF \"SCAN query per text column: MariaDB SELECT COUNT(*) FROM \\\`<table>\\\` WHERE LOWER(CONVERT(\\\`<column>\\\` USING utf8mb4)) LIKE '%issabel%'\" '$scratch/db.scan'"
check "scan: settings labels/help, module_xml and CDR are KEPT with their reason" "grep -q '^KEPT mariadb asterisk.tlaniapbx_settings.name: ' '$scratch/db.scan' && grep -q '^KEPT mariadb asterisk.module_xml.data: 1 of 1' '$scratch/db.scan' && grep -q '^KEPT mariadb asteriskcdrdb.cdr.dcontext: 1 of 1 (call history' '$scratch/db.scan'"
check "scan: the only unclassified matches are the administrator text and the look-alike value (exit 3)" "[ $rc = 3 ] && [ \"\$(grep '^UNCLASSIFIED' '$scratch/db.scan' | paste -sd'|')\" = 'UNCLASSIFIED value mariadb asterisk.tlaniapbx_settings.value: 1|UNCLASSIFIED value mariadb asterisk.users.name: 1' ]"
check "scan: no table or column name with the old name remains" "! grep -q 'UNCLASSIFIED \(table\|column\)-name' '$scratch/db.scan'"

# ejecución interrumpida: se detiene tras M5c (un kill entre sentencias) y luego se reanuda
fixture el10
TLANIA_MIGRATION_STOP_AFTER=M5c tnm --mariadb asterisk "${M[@]}" > "$scratch/db.int"
check "interrupted run stops after M5c with M1-M5c applied" "grep -q 'applied 7, .*(stopped after M5c)' '$scratch/db.int' && [ \"\$(db -e \"SELECT COUNT(*) FROM asterisk.tlaniapbx_settings WHERE keyword = BINARY 'BRAND_ISSABELPBX_ALT_FOOT'\")\" = 1 ]"
tnm --mariadb asterisk "${M[@]}" > "$scratch/db.res"
check "the resumed run applies the rest and reaches the same final state" "grep -q '^SUMMARY mariadb asterisk: applied 15, skipped 7, failed 0' '$scratch/db.res' && [ \"\$(inv_db)\" = \"\$(cat '$scratch/db.inv1')\" ]"

# conflicto: existen ambos nombres de tabla
fixture el10
db -e "CREATE TABLE asterisk.tlaniapbx_settings LIKE asterisk.issabelpbx_settings; INSERT INTO asterisk.tlaniapbx_settings (keyword, value) VALUES ('AMPDBENGINE', 'mysql')"
inv_db > "$scratch/db.conf0"
out=$(tnm --mariadb asterisk "${M[@]}"); rc=$?
check "both issabelpbx_settings and tlaniapbx_settings: exit 1, FAIL M1 conflict naming the table" "[ $rc = 1 ] && echo \"\$out\" | grep -q '^FAIL M1 mariadb asterisk.issabelpbx_settings>tlaniapbx_settings: conflict'"
check "conflict: nothing dropped or changed (inventory identical)" "[ \"\$(inv_db)\" = \"\$(cat '$scratch/db.conf0')\" ]"

# conflicto de palabra clave dentro de la tabla renombrada
fixture el10
db -e "INSERT INTO asterisk.issabelpbx_settings (keyword, value) VALUES ('VIEW_TLANIAPBX', 'views/x.php')"
out=$(tnm --mariadb asterisk "${M[@]}"); rc=$?
check "a keyword present under both names: exit 1 at M5h, rows unchanged" "[ $rc = 1 ] && echo \"\$out\" | grep -q '^FAIL M5h .*conflict' && [ \"\$(db -e \"SELECT COUNT(*) FROM asterisk.tlaniapbx_settings WHERE keyword IN ('VIEW_ISSABELPBX', 'VIEW_TLANIAPBX')\")\" = 2 ]"

# Issabel 4 / EL7 shape: MyISAM latin1 tables (no transaction possible)
fixture el7
inv_db > "$scratch/el7.inv0"
out=$(tnm --mariadb asterisk "${M[@]}"); rc=$?
echo "$out" > "$scratch/el7.run"
check "MyISAM latin1 source: exit 0, 22 applied" "[ $rc = 0 ] && grep -q '^SUMMARY mariadb asterisk: applied 22, skipped 0, failed 0' '$scratch/el7.run'"
check "MyISAM: row statements say they ran without a transaction (idempotent WHERE)" "grep '^APPLY M5' '$scratch/el7.run' | grep -q 'non-transactional MyISAM: idempotent WHERE'"
check "MyISAM: same values as the InnoDB run (BRAND_TITLE, M5q, M5g)" "[ \"\$(get BRAND_TITLE)\" = 'BRAND_TITLE|TlaniaPBX|TlaniaPBX|' ] && [ \"\$(get PHP_ERROR_HANDLER_OUTPUT)\" = 'PHP_ERROR_HANDLER_OUTPUT|tlaniapbxlog|tlaniapbxlog|dbug,tlaniapbxlog,off' ] && [ \"\$(get BRAND_TLANIAPBX_ALT_LEFT)\" = 'BRAND_TLANIAPBX_ALT_LEFT|Acme PBX|TlaniaPBX|' ]"
check "MyISAM: row counts equal and the second run applies 0" "[ \"\$(strip '$scratch/el7.inv0' | awk '{print \$3, \$5}')\" = \"\$(inv_db > '$scratch/el7.inv1'; strip '$scratch/el7.inv1' | awk '{print \$3, \$5}')\" ] && tnm --mariadb asterisk ${M[*]} | grep -q 'applied 0, skipped 22'"

# un origen que ya usa los nombres de Tlania (el10-tlania)
db -e "DROP DATABASE IF EXISTS asterisk; CREATE DATABASE asterisk; CREATE TABLE asterisk.tlaniapbx_settings (keyword varchar(50) NOT NULL PRIMARY KEY, value varchar(255), defaultval varchar(255), options text); INSERT INTO asterisk.tlaniapbx_settings VALUES ('BRAND_TITLE', 'TlaniaPBX', 'TlaniaPBX', ''), ('VIEW_TLANIAPBX', 'views/tlaniapbx.php', 'views/tlaniapbx.php', ''); CREATE TABLE asterisk.notifications (module varchar(24) NOT NULL, id varchar(24) NOT NULL, PRIMARY KEY (module, id)); INSERT INTO asterisk.notifications VALUES ('tlaniapbx', 'NEWUPDATES')"
before=$(inv_db)
out=$(tnm --mariadb asterisk "${M[@]}"); rc=$?
check "Tlania-named source: 0 applied, nothing changed" "[ $rc = 0 ] && echo \"\$out\" | grep -q '^SUMMARY mariadb asterisk: applied 0, skipped 22, failed 0' && [ \"\$(inv_db)\" = \"\$before\" ]"
check "a database without statements or absent is skipped" "tnm --mariadb asteriskcdrdb,nosuchdb ${M[*]} | paste -sd'|' | grep -q '^SKIP mariadb asteriskcdrdb: no statements for this database|SKIP mariadb nosuchdb: database absent$'"

# enlace con la exportación: las bases de datos de origen sintéticas de tests/fixtures/export (sección viva de tlania-export)
src=$repo/tests/fixtures/export/source.sql
if [ -f "$src" ]; then
    db -e "DROP DATABASE IF EXISTS asterisk; DROP DATABASE IF EXISTS asteriskcdrdb; DROP DATABASE IF EXISTS meetme; DROP DATABASE IF EXISTS endpointconfig; DROP DATABASE IF EXISTS third_party"
    db < "$src"
    out=$(tnm --mariadb asterisk "${M[@]}"); rc=$?
    # su issabelpbx_settings solo tiene (keyword, value): las sentencias que necesitan las columnas reales
    # (defaultval, options) se rechazan en lugar de adivinar
    check "export fixture: M1 renames its issabelpbx_settings (3 rows, BRAND_TITLE 'Test' kept); M5c refuses the reduced schema naming the statement (exit 1)" "[ $rc = 1 ] && [ \"\$(db -e 'SELECT COUNT(*) FROM asterisk.tlaniapbx_settings')\" = 3 ] && [ \"\$(db -e \"SELECT value FROM asterisk.tlaniapbx_settings WHERE keyword = 'BRAND_TITLE'\")\" = Test ] && echo \"\$out\" | grep -q \"^FAIL mariadb asterisk: M5c mariadb asterisk.tlaniapbx_settings: guard: .*Unknown column 'defaultval'.*; nothing changed\""
    out=$(tnm --scan --mariadb asterisk,asteriskcdrdb,meetme,endpointconfig "${M[@]}"); rc=$?
    check "export fixture: scan finds 0 unclassified" "[ $rc = 0 ] && [ \"\$(echo \"\$out\" | grep -c ' 0 unclassified$')\" = 4 ]"
else
    echo "SKIP: tests/fixtures/export/source.sql not found (T18.2 seam)"
fi
exit $fail
