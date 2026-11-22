#!/bin/bash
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
# Runs as root (.github/ci/asroot) with the built packages in $TLANIA_DEB_DIR (the F4 part
# purges and reinstalls tlania-framework); leaves the modules purged and the framework installed.
# Usage: bash tests/deb_trigger_lifecycle_test.sh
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
MODS="tlania-zz-trigyes tlania-zz-trigno tlania-zz-trigatt tlania-zz-trigmy tlania-zz-trigf4 tlania-zz-trigkeep"
T=$(mktemp -d)
db_was_up=0; db_up && db_was_up=1
cleanup() {
    # shellcheck disable=SC2086
    dpkg --purge $MODS >/dev/null 2>&1
    rm -f /var/www/db/tlaniazztrig*.db
    [ "$(dpkg-query -W -f='${db:Status-Status}' tlania-framework 2>/dev/null)" = installed ] \
        || dpkg -i "${FW[@]}" >/dev/null 2>&1
    if db_up; then mariadb -e "DROP DATABASE IF EXISTS tlaniazztrigmy" >/dev/null 2>&1; fi
    [ "$db_was_up" = 1 ] || db_stop
    rm -rf "$T"
}
trap cleanup EXIT
# shellcheck disable=SC2086
dpkg --purge $MODS >/dev/null 2>&1
acl_profile_tables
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

# --- F4: records and module data across a framework purge -------------------------------------
reinstall_fw() { dpkg -i "${FW[@]}" > "$T/fw.out" 2>&1; local r=$?; acl_profile_tables; return $r; }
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
reinstall_fw; rc=$?
check "framework installed again at the end, --check exits 0" '[ "$rc" = 0 ] && tlania-module-sync --check >/dev/null'
finish
