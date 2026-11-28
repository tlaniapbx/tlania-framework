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
# tlania-dbprocess with MariaDB running queues (exit 3, first-boot spool) a script that GRANTs to
# an asteriskuser account that does not exist yet (install_amp of tlaniaPBX creates it), and
# runs every other script at once (follow-ups of 5.0.0.49, its verifier's probes):
#   P2   a second run of a queued install leaves one spool script, never a duplicate
#   P3   asteriskuser named only in a comment (--, #, /* */) or a string: runs at once
#   P4   list form "TO other@localhost, asteriskuser@localhost" and "TO/**/asteriskuser": queued;
#        a GRANT inside an executable comment (/*!50000 ... */) is still a GRANT: queued
#   P7   asteriskuser@localhost exists: runs at once, nothing queued
#   P10  update script with the account missing: queued (<db>_update.sql), not applied
#   HOST a GRANT to asteriskuser@'%' looks up the account host it names (@localhost is not it)
#   CU   a script that creates asteriskuser itself (CREATE USER) is never queued
#   WHY  TLANIA_DBPROCESS_REASONS gets the reason of each queued script ("asteriskuser", or
#        "mariadb" while MariaDB is down)
# Runs the tlania-dbprocess of this tree as root against a local MariaDB (started with
# mariadbd when none runs: .github/ci/asroot); drops what it creates, never an asteriskuser
# account it did not create (the account cases are skipped on a host that has one).
# Usage: bash tests/dbprocess_asteriskuser_test.sh
set -u
top=$(cd "$(dirname "$0")/.." && pwd)
pass=0; fail=0
ok()  { pass=$((pass + 1)); echo "PASS: $*"; }
bad() { fail=$((fail + 1)); echo "FAIL: $*"; }
check() { if eval "$2"; then ok "$1"; else bad "$1"; fi; }
finish() { echo "tests: pass=$pass fail=$fail"; [ "$fail" -eq 0 ]; exit $?; }
# shellcheck source=tests/deb_lib.sh
. "$top/tests/deb_lib.sh"

[ "$(id -u)" = 0 ] || { bad "runs as root (.github/ci/asroot)"; finish; }
for t in php mariadb mariadbd; do
    command -v "$t" >/dev/null || { bad "$t available"; finish; }
done
DBP=$top/additionals/usr/bin/tlania-dbprocess
SP=/var/spool/tlania-mysqldbscripts
T=$(mktemp -d)
DBS="zzauplain zzaucomm zzaulist zzaucmt zzauexec zzauexist zzaupct zzaucu zzauupd"
db_was_up=0; db_up && db_was_up=1
cleanup() {
    local d
    if db_up; then
        for d in $DBS; do mariadb -e "DROP DATABASE IF EXISTS $d" >/dev/null 2>&1; rm -f "$SP/${d}_"*.sql; done
        mariadb -e "DROP USER IF EXISTS 'zzauother'@'localhost'" >/dev/null 2>&1
        [ -f "$T/au-created" ] && mariadb -e "DROP USER IF EXISTS 'asteriskuser'@'localhost';
            DROP USER IF EXISTS 'asteriskuser'@'%'" >/dev/null 2>&1
    fi
    [ "$db_was_up" = 1 ] || db_stop
    rm -rf "$T"
}
trap cleanup EXIT
db_start || { bad "MariaDB starts"; finish; }

mk() { # name db sql...: a db folder whose install script creates <db>.t and then runs the SQL
    local d=$T/$1 db=$2; shift 2
    rm -rf "$d"; mkdir -p "$d/install/$db"
    printf '[%s]\nignore_backup = no\nengine = mysql\npath = /var/lib/mysql\n' "$db" > "$d/db.info"
    { printf 'CREATE DATABASE IF NOT EXISTS `%s`;\nUSE `%s`;\nCREATE TABLE t (a int);\n' "$db" "$db"
      printf '%s\n' "$@"; } > "$d/install/$db/1_schema.sql"
}
dbp() { # action folder [from] -> $rc, output in $T/out, reasons in $T/why
    rm -f "$T/why"
    TLANIA_ROOT=$top/framework/html TLANIA_DBPROCESS_REASONS=$T/why php "$DBP" "$@" > "$T/out" 2>&1; rc=$?
}
spooled() { find "$SP" -maxdepth 1 -name "$1_*.sql" 2>/dev/null | wc -l; }
au_any() { [ -n "$(mariadb -N -e "SELECT 1 FROM mysql.user WHERE User = 'asteriskuser'" 2>/dev/null)" ]; }

if au_any; then
    ok "asteriskuser cases skipped (an asteriskuser account already exists on this host; never dropped by a test)"
    finish
fi
gr() { printf 'GRANT SELECT ON `%s`.* TO asteriskuser@localhost;' "$1"; }

# --- P2: queued, then run again: one spool script, the reason recorded ------------------------
mk plain zzauplain "$(gr zzauplain)"
dbp install "$T/plain"
check "P2: missing account: exit 3, queued, no database" '[ "$rc" = 3 ] && [ "$(spooled zzauplain)" = 1 ] && ! db_exists zzauplain'
check "WHY: the reason of the queued script is asteriskuser" '[ "$(cat "$T/why" 2>/dev/null)" = asteriskuser ]'
dbp install "$T/plain"
check "P2: a second run: exit 3, still one spool script" '[ "$rc" = 3 ] && [ "$(spooled zzauplain)" = 1 ] && [ -f "$SP/zzauplain_install.sql" ]'

# --- P3: asteriskuser only in comments or a string: not a GRANT, runs at once ------------------
mk comm zzaucomm '-- later: GRANT SELECT ON x.* TO asteriskuser@localhost;' \
    '# GRANT SELECT ON x.* TO asteriskuser@localhost;' \
    '/* GRANT SELECT ON x.* TO '"'asteriskuser'@'localhost'"'; */' \
    "INSERT INTO t VALUES (1); SELECT 'grant to asteriskuser@localhost';"
dbp install "$T/comm"
check "P3: comments and strings naming asteriskuser: exit 0, database created, nothing queued" '[ "$rc" = 0 ] && db_exists zzaucomm && [ "$(spooled zzaucomm)" = 0 ]'

# --- P4: list form, comment between TO and the user, executable comment: queued ---------------
mariadb -e "CREATE USER IF NOT EXISTS 'zzauother'@'localhost'"
mk list zzaulist 'GRANT SELECT ON `zzaulist`.* TO zzauother@localhost, asteriskuser@localhost;'
dbp install "$T/list"
check "P4: TO other@localhost, asteriskuser@localhost: exit 3, queued" '[ "$rc" = 3 ] && [ "$(spooled zzaulist)" = 1 ] && ! db_exists zzaulist'
mk cmt zzaucmt 'GRANT SELECT ON `zzaucmt`.* TO/**/asteriskuser@localhost;'
dbp install "$T/cmt"
check "P4: TO/**/asteriskuser@localhost: exit 3, queued" '[ "$rc" = 3 ] && [ "$(spooled zzaucmt)" = 1 ] && ! db_exists zzaucmt'
mk exec zzauexec '/*!50000 GRANT SELECT ON `zzauexec`.* TO asteriskuser@localhost */;'
dbp install "$T/exec"
check "P4: GRANT in an executable comment /*!50000 ... */: exit 3, queued" '[ "$rc" = 3 ] && [ "$(spooled zzauexec)" = 1 ] && ! db_exists zzauexec'

# --- P10: update path with the account missing: queued, not applied ---------------------------
mk upd zzauupd
dbp install "$T/upd"
mkdir -p "$T/upd/update/zzauupd/version_sql"
printf 'CREATE TABLE t2 (a int);\n%s\n' "$(gr zzauupd)" > "$T/upd/update/zzauupd/version_sql/1_1.0.0-1_1.0.0-2.sql"
dbp update "$T/upd" 1.0.0-1
check "P10: update script with a GRANT to the missing account: exit 3, <db>_update.sql queued, t2 not created" \
    '[ "$rc" = 3 ] && [ -f "$SP/zzauupd_update.sql" ] && [ -z "$(mariadb -N -e "SHOW TABLES FROM zzauupd LIKE '"'t2'"'")" ]'

# --- CU: the script creates asteriskuser itself: never queued ---------------------------------
mk cu zzaucu "CREATE USER asteriskuser@localhost;" "$(gr zzaucu)"
dbp install "$T/cu"
[ -n "$(mariadb -N -e "SELECT 1 FROM mysql.user WHERE User = 'asteriskuser'" 2>/dev/null)" ] && : > "$T/au-created"
check "CU: CREATE USER asteriskuser then GRANT in one script: exit 0, run at once, account and grant there" \
    '[ "$rc" = 0 ] && db_exists zzaucu && [ "$(spooled zzaucu)" = 0 ] && mariadb -N -e "SHOW GRANTS FOR asteriskuser@localhost" | grep -q zzaucu'

# --- P7: the account exists: runs at once -----------------------------------------------------
mariadb -e "CREATE USER IF NOT EXISTS 'asteriskuser'@'localhost'"; : > "$T/au-created"
mk exist zzauexist "$(gr zzauexist)"
dbp install "$T/exist"
check "P7: asteriskuser@localhost exists: exit 0, database and GRANT there, nothing queued" \
    '[ "$rc" = 0 ] && db_exists zzauexist && [ "$(spooled zzauexist)" = 0 ] && mariadb -N -e "SHOW GRANTS FOR asteriskuser@localhost" | grep -q zzauexist'

# --- HOST: a GRANT to asteriskuser@'%' looks up asteriskuser@'%' -------------------------------
mk pct zzaupct "GRANT SELECT ON \`zzaupct\`.* TO asteriskuser@'%';"
dbp install "$T/pct"
check "HOST: only asteriskuser@localhost exists, GRANT to asteriskuser@'%': exit 3, queued" '[ "$rc" = 3 ] && [ "$(spooled zzaupct)" = 1 ] && ! db_exists zzaupct'
mariadb -e "CREATE USER IF NOT EXISTS 'asteriskuser'@'%'"
dbp install "$T/pct"
check "HOST: asteriskuser@'%' exists: exit 0, run at once, spool script removed" '[ "$rc" = 0 ] && db_exists zzaupct && [ "$(spooled zzaupct)" = 0 ]'

# --- WHY: MariaDB down: the reason is "mariadb" ----------------------------------------------
db_stop
dbp install "$T/plain"
check "WHY: MariaDB down: exit 3, the reason of the queued script is mariadb" '[ "$rc" = 3 ] && [ "$(cat "$T/why" 2>/dev/null)" = mariadb ]'
db_start || bad "MariaDB starts again"

finish
