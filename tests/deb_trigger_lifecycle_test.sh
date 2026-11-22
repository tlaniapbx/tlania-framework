#!/bin/bash
# shellcheck disable=SC2016,SC2317,SC2034  # check() evaluates its condition text later, in eval (variables are read there)
# The tlania-framework dpkg file trigger with a real module package (D25, D40, T15.2b): a
# throwaway module .deb (tlania-zz-triggertest, built here with dpkg-deb, the shape every
# component package will have: installer directory + module.conf, a postrm purge that files
# the purge request) is installed, upgraded, removed, reinstalled and purged with dpkg on a
# system where tlania-framework is installed. Asserts menu rows, the module's sqlite database,
# the per-module record and the pass log after each step, and that every step runs exactly
# one pass for the module. Runs as root (.github/ci/asroot); leaves the module purged.
# Usage: bash tests/deb_trigger_lifecycle_test.sh
set -u
pass=0; fail=0
ok()  { pass=$((pass + 1)); echo "PASS: $*"; }
bad() { fail=$((fail + 1)); echo "FAIL: $*"; }
check() { if eval "$2"; then ok "$1"; else bad "$1"; fi; }
finish() { echo "tests: pass=$pass fail=$fail"; [ "$fail" -eq 0 ]; exit $?; }

[ "$(id -u)" = 0 ] || { bad "runs as root (.github/ci/asroot)"; finish; }
[ "$(dpkg-query -W -f='${db:Status-Status}' tlania-framework 2>/dev/null)" = installed ] \
    || { bad "tlania-framework is installed"; finish; }
P=tlania-zz-triggertest; DB=/var/www/db/tlaniazztrig.db; STATE=/var/lib/tlania/modules
LOG=/var/log/tlania/module-sync.log
T=$(mktemp -d); trap 'dpkg --purge "$P" >/dev/null 2>&1; rm -rf "$T"' EXIT
dpkg --purge "$P" >/dev/null 2>&1

mkdeb() { # version -> $T/$P_<version>.deb
    local v=$1 r=$T/build-$1 d
    d=$r/usr/share/tlania/module_installer/$P
    mkdir -p "$r/DEBIAN" "$d/setup/db/install/tlaniazztrig" "$d/setup/db/update/tlaniazztrig/version_sql"
    cat > "$r/DEBIAN/control" <<EOF
Package: $P
Version: $v
Architecture: all
Maintainer: Tlania CI <ci@invalid>
Depends: tlania-framework
Description: throwaway module for the trigger test
 Not shipped.
EOF
    cat > "$r/DEBIAN/postrm" <<'EOF'
#!/bin/sh
set -e
case "$1" in
    purge)
        # T15.2b: ask the framework pass to delete the module data (D40: purge only)
        if [ -d /var/lib/tlania/modules ]; then
            : > /var/lib/tlania/modules/tlania-zz-triggertest.purge
            if command -v dpkg-trigger >/dev/null; then
                dpkg-trigger --no-await /usr/share/tlania/module_installer || true
            fi
        fi
        ;;
    remove|upgrade|failed-upgrade|abort-install|abort-upgrade|disappear) ;;
    *) echo "postrm called with unknown argument '$1'" >&2; exit 1 ;;
esac
exit 0
EOF
    chmod 755 "$r/DEBIAN/postrm"
    printf 'menu_remove=zztrig\nmenu_obsolete=\ninstaller=none\ndb=setup/db\n' > "$d/module.conf"
    cat > "$d/menu.xml" <<'EOF'
<?xml version="1.0" encoding="UTF-8"?>
<module>
  <menulist>
    <menuitem menuid="zztrig" desc="Trigger test" parent="system" order="99">
      <permissions>
        <group id="1" name="administrator" desc="total access"/>
      </permissions>
    </menuitem>
  </menulist>
</module>
EOF
    printf '[tlaniazztrig]\nignore_backup = yes\nengine = sqlite3\npath = /var/www/db\ndeletable = yes\n' > "$d/setup/db/db.info"
    printf 'CREATE TABLE t (id INTEGER PRIMARY KEY, v TEXT);\nINSERT INTO t VALUES (1, %s);\n' "'seed'" \
        > "$d/setup/db/install/tlaniazztrig/1_schema.sql"
    # install applies every shipped update script: only 1.0.2 ships the 1.0-1 -> 1.0-2 one
    if [ "$v" = 1.0.2 ]; then
        printf "INSERT INTO t VALUES (2, 'from-1.0-1');\n" > "$d/setup/db/update/tlaniazztrig/version_sql/1_1.0-1_1.0-2.sql"
    fi
    dpkg-deb --root-owner-group -b "$r" "$T/${P}_$v.deb" >/dev/null
}
mkdeb 1.0.1; mkdeb 1.0.2
# tlania-menuremove (paloACL::deleteIdResource) deletes from acl_user_profile, a table only
# tlania-system creates (setup/db/install/acl/1_userlist-profile.sql): on a framework-only
# system every menu removal fails (framework defect reported with T15.2). The same tables are
# created here, as tlania-system does, so the test exercises the trigger, not that defect.
if [ -z "$(sqlite3 /var/www/db/acl.db "select name from sqlite_master where name='acl_user_profile'")" ]; then
    echo "NOTE: creating acl_user_profile/acl_profile_properties as tlania-system does"
    sqlite3 /var/www/db/acl.db "CREATE TABLE IF NOT EXISTS acl_profile_properties (id_profile INTEGER NOT NULL,
        property VARCHAR(32) NOT NULL, value VARCHAR(256), PRIMARY KEY (id_profile, property));
        CREATE TABLE IF NOT EXISTS acl_user_profile (id_profile INTEGER NOT NULL, id_user INTEGER NOT NULL,
        id_resource INTEGER NOT NULL, profile VARCHAR(32) NOT NULL, PRIMARY KEY (id_profile));"
fi
menu() { sqlite3 /var/www/db/menu.db "select count(*) from menu where id='zztrig'"; }
rows() { sqlite3 "$DB" "select count(*) from t" 2>/dev/null; }
passes() { grep -c " $P " "$LOG" 2>/dev/null; }

n0=$(passes)
dpkg -i "$T/${P}_1.0.1.deb" > "$T/out" 2>&1; rc=$?
check "install: dpkg -i succeeds" '[ "$rc" = 0 ]'
check "install: the trigger ran one pass for the module" '[ "$(passes)" = $((n0 + 1)) ] && tail -1 "$LOG" | grep -q "$P install ok"'
check "install: menu row present" '[ "$(menu)" = 1 ]'
check "install: module database created, owned by asterisk" '[ "$(rows)" = 1 ] && [ "$(stat -c %U "$DB")" = asterisk ]'
check "install: record 1.0.1" '[ "$(cat $STATE/$P.version)" = 1.0.1 ]'
check "install: nothing left in the installer directory by dbprocess" '[ -z "$(find /usr/share/tlania/module_installer/$P -name 1_sqlFile.sql)" ]'
sqlite3 "$DB" "insert into t values (100, 'user data')"

n0=$(passes)
dpkg -i "$T/${P}_1.0.2.deb" > "$T/out" 2>&1; rc=$?; [ "$rc" = 0 ] || { echo "dpkg rc=$rc"; cat "$T/out"; }
check "upgrade: one pass, action update" '[ "$(passes)" = $((n0 + 1)) ] && tail -1 "$LOG" | grep -q "$P update ok"'
check "upgrade: update script applied, user row kept" '[ "$(rows)" = 3 ] && [ "$(sqlite3 "$DB" "select v from t where id=100")" = "user data" ]'
check "upgrade: record 1.0.2" '[ "$(cat $STATE/$P.version)" = 1.0.2 ]'

n0=$(passes)
dpkg -r "$P" > "$T/out" 2>&1; rc=$?; [ "$rc" = 0 ] || { echo "dpkg rc=$rc"; cat "$T/out"; }
check "remove: the trigger fired with the files gone (one pass)" '[ "$(passes)" = $((n0 + 1)) ] && tail -1 "$LOG" | grep -q "$P removed ok"'
check "remove: menu row gone" '[ "$(menu)" = 0 ]'
check "remove: database and user data kept (D40)" '[ "$(rows)" = 3 ]'
check "remove: record kept with state removed" '[ "$(cat $STATE/$P.version)" = 1.0.2 ] && [ -e $STATE/$P.removed ]'

n0=$(passes)
dpkg -i "$T/${P}_1.0.2.deb" > "$T/out" 2>&1; rc=$?; [ "$rc" = 0 ] || { echo "dpkg rc=$rc"; cat "$T/out"; }
check "reinstall after remove: update, never install" 'tail -1 "$LOG" | grep -q "$P update ok" && [ "$(rows)" = 3 ]'
check "reinstall after remove: menu row back" '[ "$(menu)" = 1 ] && [ ! -e $STATE/$P.removed ]'

dpkg --purge "$P" > "$T/out" 2>&1; rc=$?
check "purge (remove + purge in one dpkg run): dpkg succeeds" '[ "$rc" = 0 ]'
check "purge: database deleted" '[ ! -e "$DB" ]'
check "purge: record, snapshot and request gone" '[ -z "$(ls $STATE | grep "^$P")" ]'
check "purge: menu row gone" '[ "$(menu)" = 0 ]'
check "purge: the log names the purge" 'grep -q "$P purged ok" "$LOG"'
check "tlania-module-sync --check exits 0 at the end" 'tlania-module-sync --check >/dev/null'
finish
