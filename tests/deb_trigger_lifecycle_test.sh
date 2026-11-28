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
# shellcheck disable=SC2016,SC2317,SC2034  # check() evaluates its condition text later, in eval (variables are read there)
# The tlania-framework dpkg file trigger with real module packages (D25, D40, T15.2b): throwaway
# module .debs (built with dpkg-deb in the shape every component package has: installer
# directory + module.conf, a postrm purge that files the purge request; tests/deb_lib.sh) are
# installed, upgraded, removed, reinstalled and purged with dpkg on a system where
# tlania-framework is installed:
#   - the lifecycle twice: a sqlite database with ignore_backup = yes and with = no (the
#     shape of the real modules; T15.2 F10); every step runs exactly one pass for the module
#   - "needs attention": a database of the module exists before its first install
#   - F5: a mysql module installed while MariaDB is down is pending (--check 1) until a pass
#     with MariaDB up creates its database (with systemd: tlania-module-sync.service, started
#     by MariaDB)
#   - F4: purging tlania-framework keeps the records of removed modules (their later purge is
#     served by the next framework install), and a joint purge (modules + framework in one
#     dpkg run) deletes the module databases
#   - T15.5 D1: the order of an apt-get purge of the whole set (every package removed, all
#     selected for purge, the framework's purge first) still deletes the module data
#   - T15.5 D3: remove/purge of the framework turn off the Apache modules it enabled (and the
#     PHP state of its ini files), never one another package enables or an enabled module needs
#   - T15.2c: without tlania-system (no acl_user_profile) menu removal works; one dpkg run that
#     unpacks the framework and modules together defers the modules at the framework's
#     configure and applies them in the "triggered" pass, a parent menu module before the
#     child module named before it; a mysql module whose GRANT needs an account created later
#     is rolled back (no half-created database, never "needs attention") and installed by
#     the first pass after the account exists
#   - FX-80: with MariaDB up, a delete script that fails names the database that "could not be
#     deleted" (never "MariaDB not reachable"), a database already dropped counts as purged,
#     and a quote in a database name does not abort the framework's postrm
#   - FX-22: SQL queued while MariaDB was down whose GRANT needs an account created later (the
#     first boot of an ISO install) stays pending across failed passes and is applied, GRANT
#     included, by the first pass after the account exists
#   - asteriskuser (from-zero run 14): with MariaDB up, install SQL that GRANTs to asteriskuser (the account install_amp
#     creates, deferred to the first boot) before that account exists is queued and pending
#     (module recorded, menus merged), never failed and rolled back; the first pass after the
#     account exists applies it, GRANT included
# Runs as root (.github/ci/asroot) with the built packages in $TLANIA_DEB_DIR (the F4 part
# purges and reinstalls tlania-framework); leaves the modules purged and the framework installed.
# Usage: bash tests/deb_trigger_lifecycle_test.sh
set -u
top=$(cd "$(dirname "$0")/.." && pwd)
pass=0; fail=0
ok()  { pass=$((pass + 1)); echo "PASS: $*"; }
bad() { fail=$((fail + 1)); echo "FAIL: $*"; }
check() { if eval "$2"; then ok "$1"; else bad "$1"; return 1; fi; }
finish() { echo "tests: pass=$pass fail=$fail"; [ "$fail" -eq 0 ]; exit $?; }
# shellcheck source=tests/deb_lib.sh
. "$top/tests/deb_lib.sh"

[ "$(id -u)" = 0 ] || { bad "runs as root (.github/ci/asroot)"; finish; }
[ "$(dpkg-query -W -f='${db:Status-Status}' tlania-framework 2>/dev/null)" = installed ] \
    || { bad "tlania-framework is installed"; finish; }
ver=$(dpkg-query -W -f='${Version}' tlania-framework)
FW=( "${TLANIA_DEB_DIR:-}/tlania-framework_${ver}_all.deb" )
[ -f "${FW[0]}" ] || { bad "the installed version's package ${FW[0]} (TLANIA_DEB_DIR)"; finish; }
FWPKGS=tlania-framework
if [ "$(dpkg-query -W -f='${db:Status-Status}' tlania-framework-themes-extra 2>/dev/null)" = installed ]; then
    FW+=( "$TLANIA_DEB_DIR/tlania-framework-themes-extra_${ver}_all.deb" )
    FWPKGS="tlania-framework-themes-extra tlania-framework"
fi
STATE=/var/lib/tlania/modules; LOG=/var/log/tlania/module-sync.log
MODS="tlania-zz-trigyes tlania-zz-trigno tlania-zz-trigatt tlania-zz-trigmy tlania-zz-trigf4 tlania-zz-trigkeep
      tlania-zz-triga tlania-zz-trigp tlania-zz-triggr tlania-zz-apacheuser tlania-zz-trigfx tlania-zz-triglate tlania-zz-trigq tlania-zz-trigau"
T=$(mktemp -d)
db_was_up=0; db_up && db_was_up=1
au_created=0   # this test created asteriskuser (dropped again by cleanup)
cleanup() {
    # shellcheck disable=SC2086
    dpkg --purge $MODS >/dev/null 2>&1
    rm -f /var/www/db/tlaniazztrig*.db
    [ "$(dpkg-query -W -f='${db:Status-Status}' tlania-framework 2>/dev/null)" = installed ] \
        || dpkg -i "${FW[@]}" >/dev/null 2>&1
    if db_up; then
        mariadb -e "DROP DATABASE IF EXISTS tlaniazztrigmy; DROP DATABASE IF EXISTS tlaniazztriggr;
            DROP DATABASE IF EXISTS tlaniazztrigfx; DROP DATABASE IF EXISTS tlaniazztrigq; DROP USER IF EXISTS 'tlaniazzlate'@'localhost';
            DROP USER IF EXISTS 'tlaniazzfx'@'localhost'; DROP DATABASE IF EXISTS tlaniazztrigau" >/dev/null 2>&1
        [ "$au_created" = 1 ] && mariadb -e "DROP USER IF EXISTS 'asteriskuser'@'localhost'" >/dev/null 2>&1
    fi
    [ "$had_profile" = 1 ] && acl_profile_tables
    [ "$db_was_up" = 1 ] || db_stop
    rm -rf "$T"
}
trap cleanup EXIT
# shellcheck disable=SC2086
dpkg --purge $MODS >/dev/null 2>&1
# T15.2c: the menu removals of this test run without the tables only tlania-system creates
# (the helper of deb_lib.sh may have created them for an earlier test; restored at the end)
had_profile=0
if [ "$(dpkg-query -W -f='${db:Status-Status}' tlania-system 2>/dev/null)" != installed ] \
    && [ -n "$(sqlite3 /var/www/db/acl.db "select name from sqlite_master where name='acl_user_profile'")" ]; then
    had_profile=1
    runuser -u asterisk -- sqlite3 /var/www/db/acl.db "DROP TABLE acl_user_profile; DROP TABLE IF EXISTS acl_profile_properties;"
fi
check "T15.2c: acl.db has no acl_user_profile (framework only, as without tlania-system)" \
    '[ "$(dpkg-query -W -f="\${db:Status-Status}" tlania-system 2>/dev/null)" = installed ] || [ -z "$(sqlite3 /var/www/db/acl.db "select name from sqlite_master where name='"'"'acl_user_profile'"'"'")" ]'
menu() { sqlite3 /var/www/db/menu.db "select count(*) from menu where id='m$1'"; }
rows() { sqlite3 "/var/www/db/$1.db" "select count(*) from t" 2>/dev/null; }
passes() { grep -c " $1 " "$LOG" 2>/dev/null; }

# --- the lifecycle, with ignore_backup = yes and = no (F10) ----------------------------------
lifecycle() { # ignore_backup
    local P=tlania-zz-trig$1 DB=tlaniazztrig$1 n0 rc
    mkmoddeb "$T" "$P" 1.0.1 "$DB" sqlite3 "$1"; mkmoddeb "$T" "$P" 1.0.2 "$DB" sqlite3 "$1"
    n0=$(passes "$P")
    dpkg -i "$T/${P}_1.0.1.deb" > "$T/out" 2>&1; rc=$?
    check "[$1] install: dpkg -i succeeds" '[ "$rc" = 0 ]'
    check "[$1] install: the trigger ran one pass for the module" '[ "$(passes "$P")" = $((n0 + 1)) ] && tail -1 "$LOG" | grep -q "$P install ok"'
    check "[$1] install: menu row present" '[ "$(menu "$DB")" = 1 ]'
    check "[$1] install: module database created, owned by asterisk" '[ "$(rows "$DB")" = 1 ] && [ "$(stat -c %U "/var/www/db/$DB.db")" = asterisk ]'
    check "[$1] install: record 1.0.1" '[ "$(cat "$STATE/$P.version")" = 1.0.1 ]'
    check "[$1] install: nothing left in the installer directory by dbprocess" '[ -z "$(find "/usr/share/tlania/module_installer/$P" -name 1_sqlFile.sql)" ]'
    runuser -u asterisk -- sqlite3 "/var/www/db/$DB.db" "insert into t values (100, 'user data')"

    n0=$(passes "$P")
    dpkg -i "$T/${P}_1.0.2.deb" > "$T/out" 2>&1; rc=$?; [ "$rc" = 0 ] || { echo "dpkg rc=$rc"; cat "$T/out"; }
    check "[$1] upgrade: one pass, action update" '[ "$(passes "$P")" = $((n0 + 1)) ] && tail -1 "$LOG" | grep -q "$P update ok"'
    check "[$1] upgrade: update script applied, user row kept" '[ "$(rows "$DB")" = 3 ] && [ "$(sqlite3 "/var/www/db/$DB.db" "select v from t where id=100")" = "user data" ]'
    check "[$1] upgrade: record 1.0.2" '[ "$(cat "$STATE/$P.version")" = 1.0.2 ]'

    n0=$(passes "$P")
    dpkg -r "$P" > "$T/out" 2>&1; rc=$?; [ "$rc" = 0 ] || { echo "dpkg rc=$rc"; cat "$T/out"; }
    check "[$1] remove: the trigger fired with the files gone (one pass)" '[ "$(passes "$P")" = $((n0 + 1)) ] && tail -1 "$LOG" | grep -q "$P removed ok"'
    check "[$1] remove: menu row gone" '[ "$(menu "$DB")" = 0 ]'
    check "[$1] remove: database and user data kept (D40)" '[ "$(rows "$DB")" = 3 ]'
    check "[$1] remove: record kept with state removed" '[ "$(cat "$STATE/$P.version")" = 1.0.2 ] && [ -e "$STATE/$P.removed" ]'

    dpkg -i "$T/${P}_1.0.2.deb" > "$T/out" 2>&1; rc=$?; [ "$rc" = 0 ] || { echo "dpkg rc=$rc"; cat "$T/out"; }
    check "[$1] reinstall after remove: update, never install (no rename)" 'tail -1 "$LOG" | grep -q "$P update ok" && [ "$(rows "$DB")" = 3 ] && [ -z "$(ls /var/www/db | grep "^${DB}_")" ]'
    check "[$1] reinstall after remove: menu row back" '[ "$(menu "$DB")" = 1 ] && [ ! -e "$STATE/$P.removed" ]'

    dpkg --purge "$P" > "$T/out" 2>&1; rc=$?
    check "[$1] purge (remove + purge in one dpkg run): dpkg succeeds" '[ "$rc" = 0 ]'
    check "[$1] purge: database deleted" '[ ! -e "/var/www/db/$DB.db" ]'
    check "[$1] purge: record, snapshot and request gone" '[ -z "$(ls "$STATE" | grep "^$P\.")" ]'
    check "[$1] purge: menu row gone" '[ "$(menu "$DB")" = 0 ]'
    check "[$1] purge: the log names the purge" 'grep -q "$P purged ok" "$LOG"'
}
lifecycle yes
lifecycle no
check "tlania-module-sync --check exits 0 after both lifecycles" 'tlania-module-sync --check >/dev/null'

# --- needs attention: a database of the module exists before its first install --------------
P=tlania-zz-trigatt; DB=tlaniazztrigatt
mkmoddeb "$T" "$P" 1.0.1 "$DB" sqlite3 no
runuser -u asterisk -- sqlite3 "/var/www/db/$DB.db" "CREATE TABLE t (id INTEGER PRIMARY KEY, v TEXT); INSERT INTO t VALUES (7, 'old data');"
dpkg -i "$T/${P}_1.0.1.deb" > "$T/out" 2>&1; rc=$?
check "attention: dpkg succeeds (a module never fails the framework trigger)" '[ "$rc" = 0 ]'
check "attention: not installed over the data, no record, logged" '[ "$(rows "$DB")" = 1 ] && [ ! -e "$STATE/$P.version" ] && grep -q "$P attention needs-attention" "$LOG" && [ -z "$(ls /var/www/db | grep "^${DB}_")" ]'
check "attention: --check exits 1" '! tlania-module-sync --check >/dev/null 2>&1'
grep -q "$STATE/$P.dbinstalled" "$T/out"; advice=$?
echo 1.0.1 > "$STATE/$P.dbinstalled"; tlania-module-sync > "$T/out" 2>&1
check "attention: the advice printed (version into <pkg>.dbinstalled) adopts the data and merges the menus" \
    '[ "$advice" = 0 ] && tail -1 "$LOG" | grep -q "$P update ok" && [ "$(menu "$DB")" = 1 ] && [ "$(sqlite3 "/var/www/db/$DB.db" "select v from t where id=7")" = "old data" ] && tlania-module-sync --check >/dev/null'
dpkg --purge "$P" >/dev/null 2>&1

# --- F5: a mysql module installed while MariaDB is down ---------------------------------------
P=tlania-zz-trigmy; DB=tlaniazztrigmy
mkmoddeb "$T" "$P" 1.0.1 "$DB" mysql no
if ! db_stop; then bad "F5: MariaDB stops"; fi
dpkg -i "$T/${P}_1.0.1.deb" > "$T/out" 2>&1; rc=$?
check "F5: install with MariaDB down: dpkg succeeds" '[ "$rc" = 0 ]'
check "F5: recorded as pending (queued SQL), never as installed" 'tail -1 "$LOG" | grep -q "$P install pending" && [ -e "$STATE/$P.queued" ]'
check "F5: --check exits 1 while the SQL is queued" '! tlania-module-sync --check >/dev/null 2>&1'
if db_start; then
    if db_systemd; then
        for i in $(seq 60); do [ -e "$STATE/$P.queued" ] || break; sleep 0.5; done
        check "F5: starting MariaDB ran the pass (tlania-module-sync.service)" '[ ! -e "$STATE/$P.queued" ] && db_exists "$DB"'
    fi
    tlania-module-sync > "$T/out" 2>&1; rc=$?
    check "F5: MariaDB up: the pass applies the queued SQL, database created" '[ "$rc" = 0 ] && db_exists "$DB" && grep -q "$P install ok(queued SQL applied)" "$LOG"'
    check "F5: --check exits 0 once applied" 'tlania-module-sync --check >/dev/null'
    check "F5: nothing left in the first-boot spool" '[ -z "$(ls /var/spool/tlania-mysqldbscripts 2>/dev/null | grep "^$DB")" ]'
else
    bad "F5: MariaDB starts"
fi

# --- FX-22: queued SQL whose GRANT needs an account the first boot creates later --------------
# (an ISO install: MariaDB is down in d-i, the module SQL is queued; at the first boot MariaDB
# starts before tlania-firstboot creates asteriskuser). The failed retry stays pending, even
# though tlania-dbprocess already removed the spool script, and leaves no half-created database.
PF=tlania-zz-trigfx; DBF=tlaniazztrigfx
db_start || bad "FX-22: MariaDB starts"
mariadb -e "DROP USER IF EXISTS 'tlaniazzfx'@'localhost'" >/dev/null 2>&1
MKMOD_SQL="GRANT SELECT ON $DBF.* TO 'tlaniazzfx'@'localhost';" mkmoddeb "$T" "$PF" 1.0.1 "$DBF" mysql no
if ! db_stop; then bad "FX-22: MariaDB stops"; fi
dpkg -i "$T/${PF}_1.0.1.deb" > "$T/out" 2>&1; rc=$?
check "FX-22: install with MariaDB down: queued" '[ "$rc" = 0 ] && [ -e "$STATE/$PF.queued" ] && [ -e "/var/spool/tlania-mysqldbscripts/${DBF}_install.sql" ]'
db_start || bad "FX-22: MariaDB starts again"
for i in 1 2; do
    tlania-module-sync > "$T/out" 2>&1; rc=$?
    check "FX-22: pass $i without the account: pending (exit 1), queue kept, no database, never logged applied" \
        '[ "$rc" = 1 ] && [ -e "$STATE/$PF.queued" ] && ! db_exists "$DBF" && ! grep -q "$PF install ok" "$LOG"'
done
check "FX-22: --check reports the module pending" '! tlania-module-sync --check >/dev/null 2>&1'
mariadb -e "CREATE USER 'tlaniazzfx'@'localhost'"
tlania-module-sync > "$T/out" 2>&1; rc=$?
check "FX-22: the account exists: the next pass applies the queued SQL (database and GRANT)" \
    '[ "$rc" = 0 ] && [ ! -e "$STATE/$PF.queued" ] && db_exists "$DBF" && grep -q "$PF install ok(queued SQL applied)" "$LOG" && mariadb -N -e "show grants for '"'"'tlaniazzfx'"'"'@'"'"'localhost'"'"'" | grep -q "$DBF"'
dpkg --purge "$PF" >/dev/null 2>&1
mariadb -e "DROP USER IF EXISTS 'tlaniazzfx'@'localhost'" >/dev/null 2>&1

# --- asteriskuser: MariaDB up, install SQL GRANTs to asteriskuser before install_amp created it -------
# (an apt-get install on a running system, e.g. the netinstall or a systemd build host: MariaDB
# runs at the module pass, but install_amp is deferred to the first boot). The SQL is queued
# exactly as with MariaDB down: the module is recorded and its menus merged (a module whose menu
# hangs from it does not wait forever), the pass reports it pending, never failed/rolled back.
PU=tlania-zz-trigau; DBU=tlaniazztrigau
db_start || bad "asteriskuser: MariaDB starts"
if [ -n "$(mariadb -N -e "SELECT 1 FROM mysql.user WHERE User = 'asteriskuser' AND Host = 'localhost'" 2>/dev/null)" ]; then
    ok "asteriskuser: skipped (asteriskuser@localhost already exists on this host; never dropped by a test)"
else
    MKMOD_SQL="GRANT SELECT, UPDATE, INSERT, DELETE ON \`$DBU\`.* to asteriskuser@localhost;" mkmoddeb "$T" "$PU" 1.0.1 "$DBU" mysql no
    n0=$(wc -l < "$LOG")
    dpkg -i "$T/${PU}_1.0.1.deb" > "$T/out" 2>&1; rc=$?
    tail -n +$((n0 + 1)) "$LOG" > "$T/log.new"
    check "asteriskuser: install with MariaDB up and no asteriskuser: dpkg succeeds, pending (queued SQL)" \
        '[ "$rc" = 0 ] && grep -q "$PU install pending(queued SQL)" "$T/log.new" && [ -e "$STATE/$PU.queued" ] && [ -e "/var/spool/tlania-mysqldbscripts/${DBU}_install.sql" ]'
    check "asteriskuser: never failed nor rolled back; recorded with its menu, no database yet" \
        '! grep -q "$PU install failed" "$T/log.new" && ! grep -q "$PU install rolled-back" "$T/log.new" && [ "$(cat "$STATE/$PU.version")" = 1.0.1 ] && [ "$(menu "$DBU")" = 1 ] && ! db_exists "$DBU"'
    check "asteriskuser: --check reports the module pending" '! tlania-module-sync --check >/dev/null 2>&1'
    tlania-module-sync > "$T/out" 2>&1; rc=$?
    check "asteriskuser: a pass still without the account: pending (exit 1), queue and spool kept, no database" \
        '[ "$rc" = 1 ] && [ -e "$STATE/$PU.queued" ] && [ -e "/var/spool/tlania-mysqldbscripts/${DBU}_install.sql" ] && ! db_exists "$DBU" && ! grep -q "$PU install ok" "$LOG"'
    mariadb -e "CREATE USER 'asteriskuser'@'localhost'" && au_created=1
    tlania-module-sync > "$T/out" 2>&1; rc=$?
    check "asteriskuser: the account exists: the next pass applies the queued SQL (database and GRANT)" \
        '[ "$rc" = 0 ] && [ ! -e "$STATE/$PU.queued" ] && db_exists "$DBU" && grep -q "$PU install ok(queued SQL applied)" "$LOG" && mariadb -N -e "show grants for '"'"'asteriskuser'"'"'@'"'"'localhost'"'"'" | grep -q "$DBU"'
    check "asteriskuser: --check exits 0 once applied" 'tlania-module-sync --check >/dev/null'
    dpkg --purge "$PU" >/dev/null 2>&1
    mariadb -e "DROP USER IF EXISTS 'asteriskuser'@'localhost'" >/dev/null 2>&1 && au_created=0
fi

# --- T15.2c: one dpkg run unpacks the framework and the modules together ---------------------
# (an apt-get install of the whole system: the framework's configure runs with the modules only
# unpacked). tlania-zz-triga's menu hangs from tlania-zz-trigp's (name order is the wrong
# order); tlania-zz-triggr's install script GRANTs to an account that does not exist yet.
db_start || bad "T15.2c: MariaDB starts"
mariadb -e "DROP USER IF EXISTS 'tlaniazzlate'@'localhost'" >/dev/null 2>&1
PA=tlania-zz-triga; PP=tlania-zz-trigp; PG=tlania-zz-triggr
MKMOD_PARENT=mtlaniazztrigp mkmoddeb "$T" "$PA" 1.0.1 tlaniazztriga sqlite3 no
mkmoddeb "$T" "$PP" 1.0.1 tlaniazztrigp sqlite3 no
MKMOD_SQL="GRANT SELECT ON tlaniazztriggr.* TO 'tlaniazzlate'@'localhost';" mkmoddeb "$T" "$PG" 1.0.1 tlaniazztriggr mysql no
n0=$(wc -l < "$LOG")
dpkg -i "${FW[@]}" "$T/${PA}_1.0.1.deb" "$T/${PP}_1.0.1.deb" "$T/${PG}_1.0.1.deb" > "$T/out" 2>&1; rc=$?
tail -n +$((n0 + 1)) "$LOG" > "$T/log.new"
check "T15.2c: one dpkg run with the framework and three modules succeeds" '[ "$rc" = 0 ]'
check "T15.2c: the framework's configure deferred the unpacked modules" 'grep -q "$PA install deferred(package not configured yet)" "$T/log.new" && grep -q "$PP install deferred" "$T/log.new"'
check "T15.2c: dpkg ran the triggered pass after configuring them" 'grep -q "Processing triggers for tlania-framework" "$T/out"'
check "T15.2c: the parent module and then its child (named first) installed, menus present" \
    'grep -n "install ok" "$T/log.new" | grep -E "$PP|$PA" | cut -d: -f2- | awk "{print \$2}" | tr "\n" " " | grep -qx "$PP $PA " && [ "$(menu tlaniazztrigp)" = 1 ] && [ "$(menu tlaniazztriga)" = 1 ]'
check "T15.2c: no menumerge failure in the run" '! grep -q "failed(menumerge)" "$T/log.new"'
check "T15.2c: the module whose GRANT fails: rolled back, no record, no database left" \
    'grep -q "$PG install rolled-back" "$T/log.new" && [ ! -e "$STATE/$PG.version" ] && [ ! -e "$STATE/$PG.installing" ] && ! db_exists tlaniazztriggr'
check "T15.2c: never needs attention, --check: pending install" \
    '! grep -q "$PG attention" "$LOG" && tlania-module-sync --check 2>&1 | grep -q "pending: $PG (install)"'
mariadb -e "CREATE USER 'tlaniazzlate'@'localhost'"
tlania-module-sync > "$T/out" 2>&1; rc=$?
check "T15.2c: the account exists: the next pass installs the module (database, GRANT, record)" \
    '[ "$rc" = 0 ] && tail -1 "$LOG" | grep -q "$PG install ok" && db_exists tlaniazztriggr && [ "$(cat "$STATE/$PG.version")" = 1.0.1 ] && mariadb -N -e "show grants for '"'"'tlaniazzlate'"'"'@'"'"'localhost'"'"'" | grep -q tlaniazztriggr'
check "T15.2c: --check exits 0 at the end" 'tlania-module-sync --check >/dev/null'
dpkg -r "$PA" "$PP" > "$T/out" 2>&1; rc=$?
check "T15.2c: removing the modules without acl_user_profile removes their menus (tlania-menuremove)" \
    '[ "$rc" = 0 ] && [ "$(menu tlaniazztriga)" = 0 ] && [ "$(menu tlaniazztrigp)" = 0 ] && grep -q "$PA removed ok" "$LOG" && grep -q "$PP removed ok" "$LOG"'
dpkg --purge "$PA" "$PP" "$PG" >/dev/null 2>&1
mariadb -e "DROP USER IF EXISTS 'tlaniazzlate'@'localhost'" >/dev/null 2>&1

# --- F4: records and module data across a framework purge -------------------------------------
reinstall_fw() { dpkg -i "${FW[@]}" > "$T/fw.out" 2>&1; }
P2=tlania-zz-trigf4; DB2=tlaniazztrigf4
mkmoddeb "$T" "$P2" 1.0.1 "$DB2" sqlite3 no
dpkg -i "$T/${P2}_1.0.1.deb" > "$T/out" 2>&1
# A: modules removed, framework purged, modules purged later
dpkg -r "$P" "$P2" > "$T/out" 2>&1
# shellcheck disable=SC2086
dpkg --purge $FWPKGS > "$T/out" 2>&1; rc=$?
check "F4: framework purge with removed modules: dpkg succeeds" '[ "$rc" = 0 ]'
check "F4: framework purge keeps the module records and deletes its own" '[ -e "$STATE/$P.version" ] && [ -e "$STATE/$P2.removed" ] && [ ! -e "$STATE/tlania-framework.version" ]'
check "F4: framework purge keeps the module data" '[ -f "/var/www/db/$DB2.db" ] && db_exists "$DB"'
dpkg --purge "$P" "$P2" > "$T/out" 2>&1; rc=$?
check "F4: module purge without the framework: dpkg succeeds, request kept" '[ "$rc" = 0 ] && [ -e "$STATE/$P.purge" ] && [ -e "$STATE/$P2.purge" ]'
reinstall_fw; rc=$?
check "F4: the next framework install serves the requests: module data deleted" '[ "$rc" = 0 ] && [ ! -e "/var/www/db/$DB2.db" ] && ! db_exists "$DB" && [ -z "$(ls "$STATE" | grep "^tlania-zz-")" ]'
# B: joint purge, modules and framework in one dpkg run; P3's database is deletable = no
P3=tlania-zz-trigkeep; DB3=tlaniazztrigkeep
mkmoddeb "$T" "$P3" 1.0.1 "$DB3" sqlite3 no none no
dpkg -i "$T/${P}_1.0.1.deb" "$T/${P2}_1.0.1.deb" "$T/${P3}_1.0.1.deb" > "$T/out" 2>&1
check "F4: modules reinstalled for the joint purge" 'db_exists "$DB" && [ -f "/var/www/db/$DB2.db" ] && [ -f "/var/www/db/$DB3.db" ]'
# shellcheck disable=SC2086
dpkg --purge "$P" "$P2" "$P3" $FWPKGS > "$T/out" 2>&1; rc=$?
check "F4: joint purge: dpkg succeeds" '[ "$rc" = 0 ]'
check "F4: joint purge deletes the module data (sqlite deletable = yes, mysql delete script)" '[ ! -e "/var/www/db/$DB2.db" ] && ! db_exists "$DB"'
check "F4: joint purge keeps a database marked deletable = no" '[ -f "/var/www/db/$DB3.db" ]'
check "F4: joint purge leaves no module record" '[ -z "$(ls "$STATE" 2>/dev/null | grep "^tlania-zz-")" ]'

# --- T15.5 D3: what the framework turned on in Apache and PHP goes with its purge -------------
D3MODS="headers proxy proxy_fcgi rewrite socache_shmcb ssl"
any_on() { local m; for m in "$@"; do a2query -q -m "$m" 2>/dev/null && return 0; done; return 1; }
all_on() { local m; for m in "$@"; do a2query -q -m "$m" 2>/dev/null || return 1; done; }
apache_markers() { local m; for m in "$@"; do ls /var/lib/apache2/module/*/"$m" 2>/dev/null; done; }
php_state() { find /var/lib/php/modules /etc/php/8.4 \( -name tlania -o -name tlania-timezone \
    -o -name '*-tlania.ini' -o -name '*-tlania-timezone.ini' \) 2>/dev/null; }
check "D3: framework purge turned off the Apache modules it enabled ($D3MODS)" '! any_on $D3MODS'
check "D3: framework purge left no maintainer-script marker of them" '[ -z "$(apache_markers $D3MODS)" ]'
check "D3: setenvif (enabled by apache2 itself) stays enabled" 'a2query -q -m setenvif'
check "D3: framework purge left no PHP state of tlania/tlania-timezone (markers of cli and fpm, registry, links)" '[ -z "$(php_state)" ]'
# --- first install racing the sampler cron job (from-zero run 15) ------------------------------
# configure puts /etc/cron.d/tlania in place before the postinst runs; when cron fires in that
# window, sampler.php (as root) opens settings.db and samples.db before the module pass and
# leaves them empty (0 bytes, root-owned). The first install still creates the framework
# databases, owned by asterisk, records itself and the version reaches settings.db.
rm -f /var/www/db/acl.db /var/www/db/menu.db /var/www/db/samples.db /var/www/db/settings.db
dpkg --unpack "${FW[@]}" > "$T/fw.out" 2>&1
php -q /usr/share/tlania/sampler.php > /dev/null 2>&1
check "sampler race: the sampler creates no database before the module pass" \
    '[ ! -e /var/www/db/settings.db ] && [ ! -e /var/www/db/samples.db ]'
: > /var/www/db/settings.db; : > /var/www/db/samples.db   # leftover of an older sampler (5.0.0.51 and earlier)
check "sampler race: empty settings.db and samples.db before the module pass" \
    '[ -f /var/www/db/settings.db ] && [ ! -s /var/www/db/settings.db ] && [ -f /var/www/db/samples.db ] && [ ! -s /var/www/db/samples.db ]'
n0=$(wc -l < "$LOG" 2>/dev/null || echo 0)
# shellcheck disable=SC2086
dpkg --configure $FWPKGS >> "$T/fw.out" 2>&1; rc=$?
check "sampler race: the module pass installs the framework (never needs attention)" \
    '[ "$rc" = 0 ] && tail -n +$((n0 + 1)) "$LOG" | grep -q "tlania-framework install ok" && ! grep -q "needs attention" "$T/fw.out" && [ "$(cat "$STATE/tlania-framework.version")" = "$ver" ]'
check "sampler race: acl, menu, samples and settings databases created, owned by asterisk" \
    '(for d in acl menu samples settings; do [ -s "/var/www/db/$d.db" ] && [ "$(stat -c %U "/var/www/db/$d.db")" = asterisk ] || exit 1; done)'
check "sampler race: the version is recorded in settings.db" \
    '[ "$(sqlite3 /var/www/db/settings.db "SELECT value FROM settings WHERE key = '"'"'tlania_version_release'"'"'")" = "$ver" ]'
check "sampler race: no empty leftover renamed aside" '[ -z "$(find /var/www/db -maxdepth 1 -type f -size 0)" ]'
check "framework installed again, --check exits 0" '[ "$rc" = 0 ] && tlania-module-sync --check >/dev/null'
check "D3: the install records the Apache modules it enabled" \
    '[ "$(sort /var/lib/tlania-framework/apache-modules 2>/dev/null | xargs)" = "$D3MODS" ] && all_on $D3MODS'

# --- C (T15.5 D1, D3): the order of apt-get purge of the whole set ----------------------------
# apt removes every package, sets the selection of all of them to purge and then purges them in
# an order of its own: here the framework's purge runs before the modules' (T15.5 seam: the data
# of agenda, control-panel, my-extension, reports and security stayed). A package of another
# vendor enables rewrite and proxy_http (which depends on proxy): those stay on.
PU=tlania-zz-apacheuser
mkdir -p "$T/pu/DEBIAN"
printf 'Package: %s\nVersion: 1.0\nArchitecture: all\nMaintainer: Tlania CI <ci@invalid>\nDepends: apache2\nDescription: throwaway Apache module user\n Not shipped.\n' "$PU" > "$T/pu/DEBIAN/control"
cat > "$T/pu/DEBIAN/postinst" <<'SCRIPT'
#!/bin/sh
set -e
if [ "$1" = configure ] && [ -e /usr/share/apache2/apache2-maintscript-helper ]; then
    . /usr/share/apache2/apache2-maintscript-helper
    apache2_invoke enmod rewrite
    apache2_invoke enmod proxy_http
fi
exit 0
SCRIPT
chmod 755 "$T/pu/DEBIAN/postinst"
dpkg-deb --root-owner-group -b "$T/pu" "$T/${PU}_1.0.deb" >/dev/null
dpkg -i "$T/${PU}_1.0.deb" "$T/${P}_1.0.1.deb" "$T/${P2}_1.0.1.deb" > "$T/out" 2>&1; rc=$?
check "C: modules and the other vendor's package installed" '[ "$rc" = 0 ] && db_exists "$DB" && [ -f "/var/www/db/$DB2.db" ] && all_on rewrite proxy proxy_http'
# shellcheck disable=SC2086
dpkg -r "$P" "$P2" $FWPKGS > "$T/out" 2>&1; rc=$?
check "C: remove of the modules and the framework: dpkg succeeds" '[ "$rc" = 0 ]'
check "D3: framework remove turns off headers proxy_fcgi socache_shmcb ssl (disabled_by_maint)" \
    '! any_on headers proxy_fcgi socache_shmcb ssl && [ -e /var/lib/apache2/module/disabled_by_maint/ssl ]'
check "D3: framework remove keeps rewrite (enabled by another package) and proxy (proxy_http needs it)" 'all_on rewrite proxy proxy_http'
# shellcheck disable=SC2086
printf '%s purge\n' $FWPKGS "$P" "$P2" | dpkg --set-selections
# shellcheck disable=SC2086
dpkg --purge $FWPKGS "$P" "$P2" > "$T/out" 2>&1; rc=$?
check "D1: purge with the framework first (apt order, selections purge): dpkg succeeds" '[ "$rc" = 0 ]'
check "D1: the framework served the purge of the modules purged after it: data deleted" '[ ! -e "/var/www/db/$DB2.db" ] && ! db_exists "$DB"'
check "D1: no record, snapshot or request of the modules left" '[ -z "$(ls "$STATE" 2>/dev/null | grep "^tlania-zz-")" ] && [ ! -d "$STATE" ]'
check "D3: framework purge leaves no marker of the modules it turned off" '[ -z "$(apache_markers headers proxy_fcgi socache_shmcb ssl)" ] && [ -z "$(php_state)" ]'
check "D3: framework purge still keeps rewrite, proxy and proxy_http on" 'all_on rewrite proxy proxy_http'
dpkg --purge "$PU" >/dev/null 2>&1
a2dismod -p -f -q proxy_http rewrite proxy >/dev/null 2>&1
reinstall_fw; rc=$?
check "framework installed again at the end, --check exits 0" '[ "$rc" = 0 ] && tlania-module-sync --check >/dev/null'

# --- FX-75: the order of C with MariaDB already gone -------------------------------------------
# The seam purge of the whole set removed mariadb-server in the same apt run, before the
# framework's purge: the mysql delete of a module could not run. The framework is going away and
# no pass will ever serve that request again, so its record goes with the framework and the
# output names the database that was NOT deleted; the modules whose postrm runs after the
# framework's purge file no request any more ($STATE is gone): nothing is left, whatever the order.
P4=tlania-zz-triglate; DB4=tlaniazztriglate
mkmoddeb "$T" "$P4" 1.0.1 "$DB4" sqlite3 no
dpkg -i "$T/${P}_1.0.1.deb" "$T/${P2}_1.0.1.deb" "$T/${P4}_1.0.1.deb" > "$T/out" 2>&1; rc=$?
check "FX-75: mysql and sqlite modules installed" '[ "$rc" = 0 ] && db_exists "$DB" && [ -f "/var/www/db/$DB2.db" ] && [ -f "/var/www/db/$DB4.db" ]'
# shellcheck disable=SC2086
dpkg -r "$P" "$P2" "$P4" $FWPKGS > "$T/out" 2>&1
db_stop || bad "FX-75: MariaDB stops"
# shellcheck disable=SC2086
printf '%s purge\n' $FWPKGS "$P" "$P2" "$P4" | dpkg --set-selections
# shellcheck disable=SC2086
dpkg --purge $FWPKGS "$P" "$P2" "$P4" > "$T/fx75.out" 2>&1; rc=$?
check "FX-75: purge with the framework first and MariaDB down: dpkg succeeds" '[ "$rc" = 0 ]'
check "FX-75: the sqlite data of the modules is deleted" '[ ! -e "/var/www/db/$DB2.db" ] && [ ! -e "/var/www/db/$DB4.db" ]'
check "FX-75: the output names the database NOT deleted and never says the module data was purged" \
    'grep -q "$P: MariaDB not reachable: database $DB NOT deleted" "$T/fx75.out" && ! grep -q "purged the data of $P " "$T/fx75.out"'
check "FX-75: the output says the data of the sqlite modules was deleted" \
    'grep -q "purged the data of $P2 " "$T/fx75.out" && grep -q "purged the data of $P4 " "$T/fx75.out"'
check "FX-75: no record, snapshot or request left (deterministic: no pass can serve one)" \
    '[ -z "$(ls "$STATE" 2>/dev/null | grep "^tlania-zz-")" ] && [ ! -d "$STATE" ]' || ls -la "$STATE"
db_start || bad "FX-75: MariaDB starts again"
check "FX-75: the database the output names is really still there" 'db_exists "$DB"'
mariadb -e "DROP DATABASE IF EXISTS $DB" >/dev/null 2>&1
reinstall_fw; rc=$?
check "FX-75: framework installed again, --check exits 0" '[ "$rc" = 0 ] && tlania-module-sync --check >/dev/null'
# --- FX-80: the joint purge with MariaDB up and delete scripts that fail ------------------------
# P's database was dropped by hand and its delete script is a plain DROP DATABASE (fails with
# "Can't drop database"): already purged, never "MariaDB not reachable". P5's snapshot names a
# second database with a quote in its name whose script fails: "could not be deleted" with the
# error, and the postrm (set -e) still finishes.
P5=tlania-zz-trigq; DB5=tlaniazztrigq; QN="tlaniazz'q"
mkmoddeb "$T" "$P5" 1.0.1 "$DB5" mysql no
dpkg -i "$T/${P}_1.0.1.deb" "$T/${P5}_1.0.1.deb" > "$T/out" 2>&1; rc=$?
check "FX-80: two mysql modules installed" '[ "$rc" = 0 ] && db_exists "$DB" && db_exists "$DB5"'
# shellcheck disable=SC2086
dpkg -r "$P" "$P5" $FWPKGS > "$T/out" 2>&1
mariadb -e "DROP DATABASE IF EXISTS $DB" >/dev/null 2>&1
for f in $(find "$STATE/$P.d" -path "*/delete/$DB/*.sql"); do printf 'DROP DATABASE %s;\n' "$DB" > "$f"; done
info5=$(find "$STATE/$P5.d" -name db.info | head -n 1)
if [ -n "$info5" ]; then
    printf '[%s]\nengine = mysql\npath = /var/lib/mysql\ndeletable = yes\n' "$QN" >> "$info5"
    mkdir -p "$(dirname "$info5")/delete/$QN"
    printf "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fx80 refused';\n" > "$(dirname "$info5")/delete/$QN/1_fail.sql"
fi
check "FX-80: snapshots prepared (plain DROP of a database already gone; a quoted name)" \
    '[ -n "$info5" ] && grep -qx "DROP DATABASE $DB;" $(find "$STATE/$P.d" -path "*/delete/$DB/*.sql") && ! db_exists "$DB"'
# shellcheck disable=SC2086
printf '%s purge\n' $FWPKGS "$P" "$P5" | dpkg --set-selections
# shellcheck disable=SC2086
dpkg --purge $FWPKGS "$P" "$P5" > "$T/fx80.out" 2>&1; rc=$?
check "FX-80: purge with MariaDB up and failing delete scripts: dpkg succeeds (a quote in a name does not abort the postrm)" \
    '[ "$rc" = 0 ]' || cat "$T/fx80.out"
check "FX-80: MariaDB up: never \"MariaDB not reachable\"" '! grep -q "MariaDB not reachable" "$T/fx80.out"'
check "FX-80: a database already dropped counts as purged" \
    'grep -q "$P: database $DB was already deleted" "$T/fx80.out" && grep -q "purged the data of $P " "$T/fx80.out"'
check "FX-80: a failing script names the database that could not be deleted, with the error" \
    'grep -qF "$P5: database $QN could not be deleted (ERROR 1644" "$T/fx80.out" && grep -q "fx80 refused" "$T/fx80.out" && ! grep -q "purged the data of $P5 " "$T/fx80.out"'
check "FX-80: the other database of that module is deleted" '! db_exists "$DB5"'
check "FX-80: no record, snapshot or request left" '[ -z "$(ls "$STATE" 2>/dev/null | grep "^tlania-zz-")" ] && [ ! -d "$STATE" ]'
reinstall_fw; rc=$?
check "FX-80: framework installed again, --check exits 0" '[ "$rc" = 0 ] && tlania-module-sync --check >/dev/null'
finish
