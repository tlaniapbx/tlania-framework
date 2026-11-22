#!/bin/bash
# shellcheck disable=SC2016,SC2317,SC2034  # check() evaluates its condition text later, in eval (variables are read there)
# Root never trusts a path asterisk can change, never shows a secret in argv, and an edited
# HTTPS site never stops an upgrade: the probes of the T15.2 independent verifier, run against
# the installed tlania-framework (D26, D40, R4):
#   F1  templates_c replaced by asterisk with a link to a root-owned directory: an upgrade
#       (postinst) and tlania-menumerge leave the target intact
#   F2  a dangling link planted as a module database name: installing the module creates and
#       chowns nothing through it (module "needs attention"); tlania-dbprocess refuses it
#   F3  a lock file pre-created by asterisk in /run/lock does not stop the module pass
#   F6  tlania-ssl.conf edited like the certificate helpers (ServerName) survives a
#       non-interactive upgrade to a package whose template changed (ucf, no prompt)
#   F7  no MariaDB root password in any argv while a mysql module installs (ps scan)
#   search_ami_admin_pwd: a link planted as /etc/asterisk/manager.conf is never written
# Runs as root on a system where the package is installed (.github/ci/asroot) and needs the
# built packages in $TLANIA_DEB_DIR (exported by .github/ci/deb13.sh). Restores what it
# changes; fails, never skips, when a requirement is missing.
# Usage: bash tests/deb_root_safety_test.sh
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
main=${TLANIA_DEB_DIR:-}/tlania-framework_${ver}_all.deb
[ -f "$main" ] || { bad "the installed version's package $main (TLANIA_DEB_DIR)"; finish; }

STATE=/var/lib/tlania/modules; LOG=/var/log/tlania/module-sync.log
TC=/var/www/html/var/templates_c
V1=/opt/tlania-test-victim1; V2=/opt/tlania-test-victim2
PROFILE=/etc/profile.d/zz-tlania-test-owned.sh
T=$(mktemp -d)
db_was_up=0; db_up && db_was_up=1
cp -a /etc/tlania.conf "$T/tlania.conf.orig" 2>/dev/null
cleanup() {
    for p in tlania-zz-rslink tlania-zz-rslock tlania-zz-rsmysql; do dpkg --purge "$p" >/dev/null 2>&1; done
    rm -f /var/www/db/zzrslink.db "$PROFILE"
    [ -L "$TC" ] && rm -f "$TC" && runuser -u asterisk -- mkdir -p "$TC"
    rm -rf "$V1" "$V2" /etc/zz-tlania-test-victim
    rm -f /run/lock/tlania-module-sync.lock
    if [ -f "$T/manager.orig" ]; then cp -a "$T/manager.orig" /etc/asterisk/manager.conf
    else rm -f /etc/asterisk/manager.conf; fi
    [ -f "$T/asterisk-created" ] && rmdir /etc/asterisk 2>/dev/null
    if [ -f "$T/tlania.conf.orig" ]; then cp -a "$T/tlania.conf.orig" /etc/tlania.conf; else rm -f /etc/tlania.conf; fi
    if db_up; then mariadb -e "ALTER USER root@localhost IDENTIFIED VIA unix_socket" >/dev/null 2>&1; fi
    [ "$db_was_up" = 1 ] || db_stop
    rm -rf "$T"
}
trap cleanup EXIT
acl_profile_tables

# --- F1: the Smarty cache replaced by a link to a root-owned directory -----------------------
mkdir -p "$V1" "$V2"; echo keep > "$V1/sentinel"; echo '<?php // keep' > "$V2/keep.php"
runuser -u asterisk -- sh -c "rm -rf $TC && ln -s $V1 $TC"
dpkg -i "$main" > "$T/out" 2>&1; rc=$?
check "F1: reinstall (postinst configure with the old version) succeeds" '[ "$rc" = 0 ]'
check "F1: postinst never empties the target of a planted templates_c link" '[ "$(cat "$V1/sentinel" 2>/dev/null)" = keep ]'
runuser -u asterisk -- sh -c "rm -f $TC && ln -s $V2 $TC"
tlania-menumerge /usr/share/tlania/module_installer/tlania-framework/menu.xml > "$T/out" 2>&1
check "F1: tlania-menumerge (as root) never deletes *.php through a planted link" '[ -f "$V2/keep.php" ]'
rm -f "$TC"; runuser -u asterisk -- mkdir -p "$TC"
runuser -u asterisk -- sh -c "echo x > $TC/compiled.php && mkdir -p $TC/sub && echo y > $TC/sub/f.php"
dpkg -i "$main" > "$T/out" 2>&1
check "F1: an upgrade still empties a real templates_c (as asterisk)" '[ -d "$TC" ] && [ -z "$(ls -A "$TC")" ] && [ "$(stat -c %U "$TC")" = asterisk ]'

# --- F2: a dangling link planted as a module database name -----------------------------------
mkmoddeb "$T" tlania-zz-rslink 1.0.1 zzrslink sqlite3 no
runuser -u asterisk -- ln -s "$PROFILE" /var/www/db/zzrslink.db
dpkg -i "$T/tlania-zz-rslink_1.0.1.deb" > "$T/out" 2>&1; rc=$?
check "F2: module install with the planted link: dpkg succeeds" '[ "$rc" = 0 ]'
check "F2: the link target was never created" '[ ! -e "$PROFILE" ]'
check "F2: the module is reported as needing attention, no record" 'grep -q "tlania-zz-rslink attention needs-attention" "$LOG" && [ ! -e "$STATE/tlania-zz-rslink.version" ]'
check "F2: tlania-module-sync --check exits 1 while it needs attention" '! tlania-module-sync --check >/dev/null 2>&1'
mkdir -p "$T/db2/install/zzrslink"; cp /usr/share/tlania/module_installer/tlania-zz-rslink/setup/db/db.info "$T/db2/"
cp /usr/share/tlania/module_installer/tlania-zz-rslink/setup/db/install/zzrslink/1_schema.sql "$T/db2/install/zzrslink/"
tlania-dbprocess install "$T/db2" > "$T/out" 2>&1; rc=$?
check "F2: tlania-dbprocess (as root) refuses the link and fails" '[ "$rc" = 1 ] && [ ! -e "$PROFILE" ] && grep -q "symbolic link" "$T/out"'
dpkg --purge tlania-zz-rslink >/dev/null 2>&1; rm -f /var/www/db/zzrslink.db; tlania-module-sync >/dev/null 2>&1

# --- F3: a lock file pre-created in /run/lock by another user --------------------------------
mkdir -p /run/lock; rm -f /run/lock/tlania-module-sync.lock
runuser -u asterisk -- sh -c 'umask 077; : > /run/lock/tlania-module-sync.lock'
mkmoddeb "$T" tlania-zz-rslock 1.0.1 zzrslock sqlite3 no
dpkg -i "$T/tlania-zz-rslock_1.0.1.deb" > "$T/out" 2>&1
check "F3: the pass still applies a module" '[ "$(cat "$STATE/tlania-zz-rslock.version" 2>/dev/null)" = 1.0.1 ] && tail -1 "$LOG" | grep -q "tlania-zz-rslock install ok"'
check "F3: the lock lives in the root-only state directory" '[ -f "$STATE/.lock" ] && [ "$(stat -c %U:%a "$STATE")" = root:755 ]'
dpkg --purge tlania-zz-rslock >/dev/null 2>&1; rm -f /run/lock/tlania-module-sync.lock

# --- F7: no secret in argv while a mysql module installs --------------------------------------
if db_start; then
    secret=Sekr3t-T152-$$
    mariadb -e "ALTER USER root@localhost IDENTIFIED VIA unix_socket OR mysql_native_password USING PASSWORD('$secret')"
    { grep -v '^mysqlrootpwd' "$T/tlania.conf.orig" 2>/dev/null; echo "mysqlrootpwd=$secret"; } > /etc/tlania.conf
    chmod 600 /etc/tlania.conf
    mkmoddeb "$T" tlania-zz-rsmysql 1.0.1 zzrsmysql mysql no
    ( while :; do ps -eo args >> "$T/ps"; sleep 0.01; done ) & scan=$!
    dpkg -i "$T/tlania-zz-rsmysql_1.0.1.deb" > "$T/out" 2>&1; rc=$?
    kill "$scan"; wait "$scan" 2>/dev/null
    check "F7: mysql module installed (database created)" '[ "$rc" = 0 ] && db_exists zzrsmysql'
    check "F7: the argv scan saw the install ($(grep -c . "$T/ps") lines)" 'grep -q "tlania-module-sync\|tlania-dbprocess" "$T/ps"'
    check "F7: no argv carries the MariaDB root password" '! grep -v "^ps -eo" "$T/ps" | grep -q "$secret"'
    check "F7: no option file with the password left behind" '! grep -rlsq --exclude-dir="$(basename "$T")" "$secret" /tmp /var/tmp'
    dpkg --purge tlania-zz-rsmysql >/dev/null 2>&1
    check "F7: purge drops the mysql database (password through the option file)" '! db_exists zzrsmysql'
else
    bad "F7: MariaDB starts (mariadbd)"
fi

# --- search_ami_admin_pwd: /etc/asterisk belongs to asterisk ----------------------------------
if [ ! -d /etc/asterisk ]; then install -d -o asterisk -g asterisk -m 0775 /etc/asterisk; : > "$T/asterisk-created"; fi
[ -e /etc/asterisk/manager.conf ] && cp -a /etc/asterisk/manager.conf "$T/manager.orig"
rm -f /etc/asterisk/manager.conf
printf 'not a manager file\n' > /etc/zz-tlania-test-victim; chmod 0644 /etc/zz-tlania-test-victim
runuser -u asterisk -- ln -s /etc/zz-tlania-test-victim /etc/asterisk/manager.conf
grep -v '^amiadminpwd' "$T/tlania.conf.orig" > /etc/tlania.conf 2>/dev/null || : > /etc/tlania.conf
search_ami_admin_pwd > "$T/out" 2>&1
check "search_ami_admin_pwd never writes through a planted manager.conf link" '[ "$(cat /etc/zz-tlania-test-victim)" = "not a manager file" ]'
check "search_ami_admin_pwd never chowns the link target" '[ "$(stat -c %U /etc/zz-tlania-test-victim)" = root ]'

# --- F6: tlania-ssl.conf edited by a certificate helper, then a non-interactive upgrade ------
SITE=/etc/apache2/sites-available/tlania-ssl.conf
check "F6: the HTTPS site is registered with ucf, not a dpkg conffile" \
    '[ "$(ucfq -w "$SITE" | cut -d: -f2)" = tlania-framework ] && ! dpkg-query -W -f="\${Conffiles}\n" tlania-framework | grep -v obsolete | grep -q " $SITE "'
cp -a "$SITE" "$T/site.orig"
sed -i '/^<VirtualHost _default_:443>/a\    ServerName pbx.example.test' "$SITE"
nv="${ver}+t1"
dpkg-deb -R "$main" "$T/up"
sed -i "s/^Version: .*/Version: $nv/" "$T/up/DEBIAN/control"
tpl=$T/up/usr/share/tlania-framework/tlania-ssl.conf
[ -f "$tpl" ] || tpl=$T/up$SITE   # 5.0.0.30 shipped the site as a dpkg conffile
echo '# changed by the next version' >> "$tpl"
dpkg-deb --root-owner-group -b "$T/up" "$T/up.deb" >/dev/null
dpkg -i "$T/up.deb" < /dev/null > "$T/out" 2>&1; rc=$?
check "F6: non-interactive upgrade with a changed template succeeds (no prompt)" '[ "$rc" = 0 ] && [ "$(dpkg-query -W -f="\${db:Status-Abbrev}" tlania-framework)" = "ii " ]'
check "F6: ServerName inserted by the helper kept" 'grep -q "ServerName pbx.example.test" "$SITE"'
check "F6: the new template is left next to it (.ucf-dist)" 'grep -q "changed by the next version" "$SITE.ucf-dist"'
dpkg -i "$main" < /dev/null > "$T/out" 2>&1; rc=$?
check "F6: back to the tested version, non-interactive" '[ "$rc" = 0 ] && [ "$(dpkg-query -W -f="\${Version}" tlania-framework)" = "$ver" ]'
# the downgrade leaves the newer record (the pass never downgrades): put the real one back
echo "$ver" > "$STATE/tlania-framework.version"
cp -a "$T/site.orig" "$SITE"; rm -f "$SITE.ucf-dist" "$SITE.ucf-old"
check "tlania-module-sync --check exits 0 at the end" 'tlania-module-sync --check >/dev/null'
finish
