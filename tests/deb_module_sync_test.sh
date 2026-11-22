#!/bin/bash
# shellcheck disable=SC2016,SC2317,SC2034  # check() evaluates its condition text later, in eval (variables are read there)
# tlania-module-sync: the one idempotent pass that the tlania-framework dpkg file trigger runs
# for every module installer directory (D25, D40, T15.2a/T15.2b). Runs against a fake root:
# TLANIA_SYNC_ROOT prefixes every path of the pass, the menu/DB tools and the installer runner
# are stubs that log their argv, dpkg-query is a stub that reads a version table.
# Cases: fresh install order, idempotent second run, upgrade -> update with V-R, record lost
# but database present -> never install, malformed module.conf, failing dbprocess, killed pass,
# remove (menus only, data kept), reinstall after remove, purge request, menu_obsolete,
# installer=install|always|none, lock held, framework first, no file left in the installer dir,
# a symbolic link planted as a database name (T15.2 F2), a lock file planted in /run/lock (F3),
# SQL queued while MariaDB is down = pending until applied (F5).
# Usage: bash tests/deb_module_sync_test.sh   (needs dpkg for dpkg --compare-versions, flock)
set -u
top=$(cd "$(dirname "$0")/.." && pwd)
SYNC=$top/additionals/usr/sbin/tlania-module-sync
pass=0; fail=0
ok()  { pass=$((pass + 1)); echo "PASS: $*"; }
bad() { fail=$((fail + 1)); echo "FAIL: $*"; }
check() { if eval "$2"; then ok "$1"; else bad "$1"; fi; }
finish() { echo "tests: pass=$pass fail=$fail"; [ "$fail" -eq 0 ]; exit $?; }

if [ ! -f "$SYNC" ]; then bad "the pass exists at additionals/usr/sbin/tlania-module-sync"; finish; fi
for t in dpkg flock; do
    command -v "$t" >/dev/null || { bad "$t available (Debian tool the pass needs)"; finish; }
done

T=$(mktemp -d); trap 'rm -rf "$T"' EXIT
R=$T/root; B=$T/bin; CALLS=$T/calls
INST=$R/usr/share/tlania/module_installer; STATE=$R/var/lib/tlania/modules
SPOOL=$R/var/spool/tlania-mysqldbscripts
mkdir -p "$B" "$INST" "$R/var/www/db" "$R/var/lib/mysql" "$R/run/lock" "$SPOOL"
: > "$CALLS"; : > "$T/versions"

# stubs: argv logged as one line; dbprocess writes 1_sqlFile.sql into its folder as the real one
# does and creates the sqlite files of db.info on install; STUB_FAIL=<tool> makes a tool fail;
# STUB_KILL=<tool> kills the pass (its parent) from inside the tool; STUB_QUEUE=<db> makes
# dbprocess queue that mysql database for the first boot as the real one does when MariaDB is
# down (spool file <db>_<action>.sql, exit 3); dbprocess logs the sections of the db.info it got
cat > "$B/stub" <<'EOF'
#!/bin/bash
name=$(basename "$0")
if [ "$name" = tlania-dbprocess ]; then
    echo "$name $* [$(sed -n 's/^\[\(.*\)\]$/\1/p' "$2/db.info" | xargs)]" >> "$CALLS"
else
    echo "$name $*" >> "$CALLS"
fi
[ "${STUB_KILL:-}" = "$name" ] && kill -KILL "$PPID"
[ "${STUB_FAIL:-}" = "$name" ] && exit 1
if [ "$name" = tlania-dbprocess ]; then
    echo "-- sql" > "$2/1_sqlFile.sql"
    if [ "$1" = install ]; then
        for db in $(sed -n 's/^\[\(.*\)\]$/\1/p' "$2/db.info"); do : > "$FAKEROOT/var/www/db/$db.db"; done
    fi
    # like the real one, delete only runs delete/<db>/*.sql: no sqlite file is removed here
    if [ -n "${STUB_QUEUE:-}" ] && grep -qx "\[$STUB_QUEUE\]" "$2/db.info"; then
        echo "-- queued" > "$FAKEROOT/var/spool/tlania-mysqldbscripts/${STUB_QUEUE}_$1.sql"; exit 3
    fi
fi
exit 0
EOF
chmod +x "$B/stub"
for n in tlania-menumerge tlania-menuremove tlania-dbprocess installer; do ln -s stub "$B/$n"; done
cat > "$B/dpkg-query" <<'EOF'
#!/bin/sh
# dpkg-query -W -f='${Version}' PKG
for last; do :; done
v=$(awk -v p="$last" '$1 == p { print $2 }' "$VERSIONS")
[ -n "$v" ] || { echo "dpkg-query: no packages found matching $last" >&2; exit 1; }
printf '%s' "$v"
EOF
chmod +x "$B/dpkg-query"
export CALLS FAKEROOT=$R VERSIONS=$T/versions
export TLANIA_SYNC_ROOT=$R TLANIA_SYNC_BINDIR=$B TLANIA_SYNC_DPKG_QUERY=$B/dpkg-query \
    TLANIA_SYNC_RUNAS=$B/installer TLANIA_SYNC_LOCK_WAIT=2

setver() { # pkg version
    grep -v "^$1 " "$T/versions" > "$T/v.new"; echo "$1 $2" >> "$T/v.new"; mv "$T/v.new" "$T/versions"
}
mkmod() { # pkg version db(yes|no) installer conf-extra...
    local pkg=$1 ver=$2 db=$3 inst=$4 d=$INST/$1; shift 4
    mkdir -p "$d"
    printf '<?xml version="1.0"?>\n<module><menulist/></module>\n' > "$d/menu.xml"
    { echo "# module manifest of $pkg"; echo "installer=$inst"
      if [ "$db" = yes ]; then echo "db=setup/db"; else echo "db="; fi
      for l in "$@"; do echo "$l"; done; } > "$d/module.conf"
    if [ "$db" = yes ]; then
        mkdir -p "$d/setup/db/install/${pkg//-/_}"
        printf '[%s]\nignore_backup = no\nengine = sqlite3\npath = /var/www/db\ndeletable = %s\n' "${pkg//-/_}" "${DELETABLE:-yes}" > "$d/setup/db/db.info"
    fi
    [ "$inst" = none ] || { mkdir -p "$d/setup"; echo '<?php' > "$d/setup/installer.php"; }
    setver "$pkg" "$ver"
}
run() { : > "$CALLS"; sh "$SYNC" "$@" > "$T/out" 2>&1; echo $? > "$T/rc"; }
rc() { cat "$T/rc"; }
calls() { cat "$CALLS"; }
rec() { cat "$STATE/$1.version" 2>/dev/null; }

# --- fresh install: framework first, then modules by name ---------------------------------
mkmod tlania-framework 5.0.0.30 yes none
mkmod aaa-mod 5.0.0.7 yes always "menu_remove=aaa_menu other_menu" "menu_obsolete=aaa_old"
mkmod tlania-zz 1.0.9 no install "menu_remove=zz"
mkmod tlania-none 2.0.0.1 no none
run
check "fresh pass exits 0" '[ "$(rc)" = 0 ]'
check "framework is applied first" '[ "$(head -1 "$CALLS" | cut -d" " -f1-2)" = "tlania-dbprocess install" ] && head -1 "$CALLS" | grep -q "/tlania-framework\."'
first_mod=$(grep -n 'aaa-mod' "$CALLS" | head -1 | cut -d: -f1); fw_last=$(grep -n 'tlania-framework' "$CALLS" | tail -1 | cut -d: -f1)
check "modules after the framework (framework calls end at $fw_last, aaa-mod starts at $first_mod)" '[ "$fw_last" -lt "$first_mod" ]'
check "fresh module: dbprocess install" 'grep -q "^tlania-dbprocess install .*aaa-mod" "$CALLS"'
check "menu_obsolete ids removed when the module is applied" 'grep -qx "tlania-menuremove aaa_old" "$CALLS"'
check "menu.xml merged" 'grep -q "^tlania-menumerge $INST/aaa-mod/menu.xml$" "$CALLS"'
check "installer=always runs installer.php on install" 'grep -q "^installer $INST/aaa-mod/setup/installer.php$" "$CALLS"'
check "installer=install runs installer.php on install" 'grep -q "^installer $INST/tlania-zz/setup/installer.php$" "$CALLS"'
check "installer=none never runs it" '! grep -q "tlania-none/setup/installer.php" "$CALLS"'
check "module without db runs no dbprocess" '! grep -q "tlania-dbprocess.*tlania-zz" "$CALLS"'
check "records hold the Debian versions" '[ "$(rec tlania-framework)" = 5.0.0.30 ] && [ "$(rec aaa-mod)" = 5.0.0.7 ] && [ "$(rec tlania-zz)" = 1.0.9 ] && [ "$(rec tlania-none)" = 2.0.0.1 ]'
check "snapshot <pkg>.d keeps module.conf and the db folder" '[ -f "$STATE/aaa-mod.d/module.conf" ] && [ -f "$STATE/aaa-mod.d/setup/db/db.info" ]'
check "dbprocess works on the snapshot, never in the installer directory" '! find "$INST" -name 1_sqlFile.sql | grep -q .'
check "state directory is 0755" '[ "$(stat -c %a "$STATE")" = 755 ]'
check "log has one line per module and action" 'grep -q "aaa-mod install ok" "$R/var/log/tlania/module-sync.log" && grep -q "tlania-none install ok" "$R/var/log/tlania/module-sync.log"'
run --check
check "--check exits 0 when nothing is pending" '[ "$(rc)" = 0 ]'

# --- idempotent second run ---------------------------------------------------------------
touch "$T/stamp"; sleep 1
run
check "second pass exits 0" '[ "$(rc)" = 0 ]'
check "second pass calls no tool" '[ ! -s "$CALLS" ]'
check "second pass changes no file under the fake root (the lock included)" '[ -z "$(find "$R/var/lib/tlania" "$R/var/www/db" "$INST" -newer "$T/stamp")" ]'

# --- upgrade: update with the record translated to V-R; installer=install not rerun -------
setver aaa-mod 5.0.0.8; setver tlania-zz 1.0.10
run
check "upgrade: dbprocess update from 5.0.0-7" 'grep -q "^tlania-dbprocess update .*aaa-mod.* 5.0.0-7 \[" "$CALLS"'
check "upgrade never runs install" '! grep -q "^tlania-dbprocess install" "$CALLS"'
check "upgrade: installer=always reruns" 'grep -q "aaa-mod/setup/installer.php" "$CALLS"'
check "upgrade: installer=install does not rerun" '! grep -q "tlania-zz/setup/installer.php" "$CALLS"'
check "upgrade: records advance" '[ "$(rec aaa-mod)" = 5.0.0.8 ] && [ "$(rec tlania-zz)" = 1.0.10 ]'
check "unchanged modules are not touched by the upgrade pass" '! grep -q "tlania-none\|tlania-framework" "$CALLS"'

# --- record lost but the database exists: no install (it would rename the database) -------
mkmod tlania-lost 5.0.0.2 yes none "menu_remove=lost"
: > "$R/var/www/db/tlania_lost.db"; echo keep > "$R/var/www/db/tlania_lost.db"
run
check "database present without record: never install" '! grep -q "tlania-dbprocess install .*tlania-lost" "$CALLS"'
check "database present without record: no record written" '[ ! -e "$STATE/tlania-lost.version" ]'
check "database present without record: reported as needs attention" 'grep -qi "tlania-lost.*needs attention" "$T/out"'
check "the database file is untouched" '[ "$(cat "$R/var/www/db/tlania_lost.db")" = keep ]'
run --check
check "--check exits 1 while a module needs attention" '[ "$(rc)" = 1 ]'
rm -rf "$INST/tlania-lost" "$R/var/www/db/tlania_lost.db"; grep -v '^tlania-lost ' "$T/versions" > "$T/v.new"; mv "$T/v.new" "$T/versions"

# --- a section with ignore_backup = yes (shared database, e.g. tlania-system's [acl]) ------
mkmod tlania-shared 5.0.0.4 yes none "menu_remove=shared"
printf '[acl]\nignore_backup = yes\nengine = sqlite3\npath = /var/www/db\ndeletable = no\n' >> "$INST/tlania-shared/setup/db/db.info"
: > "$R/var/www/db/acl.db"
run
check "an existing database marked ignore_backup = yes does not block install" 'grep -q "^tlania-dbprocess install .*tlania-shared" "$CALLS" && [ "$(rec tlania-shared)" = 5.0.0.4 ]'

# --- F2: a symbolic link planted as a database name (asterisk owns /var/www/db) ------------
# a dangling link must count as an existing database: install would make root create (and
# chown) its target
mkmod tlania-link 5.0.0.1 yes none "menu_remove=link"
ln -s "$T/victim/zz-owned.sh" "$R/var/www/db/tlania_link.db"
run
check "F2: dangling link as database name: never install" '! grep -q "tlania-dbprocess.*tlania-link" "$CALLS"'
check "F2: dangling link as database name: needs attention, no record" 'grep -qi "tlania-link.*needs attention" "$T/out" && [ ! -e "$STATE/tlania-link.version" ]'
check "F2: the link target was not created" '[ ! -e "$T/victim/zz-owned.sh" ]'
rm -rf "$INST/tlania-link" "$R/var/www/db/tlania_link.db"; grep -v '^tlania-link ' "$T/versions" > "$T/v.new"; mv "$T/v.new" "$T/versions"

# --- malformed module.conf: that module fails loudly, others proceed ----------------------
mkmod tlania-bad 5.0.0.1 no none "colour=blue"
mkmod tlania-good 5.0.0.1 no none
run
check "unknown key: module reported" 'grep -q "tlania-bad.*unknown key" "$T/out"'
check "unknown key: no record" '[ ! -e "$STATE/tlania-bad.version" ]'
check "a failing module does not stop the others" '[ "$(rec tlania-good)" = 5.0.0.1 ]'
check "the pass exits non-zero when a module failed" '[ "$(rc)" != 0 ]'
printf 'installer=sometimes\ndb=\n' > "$INST/tlania-bad/module.conf"; run
check "invalid installer value is refused" 'grep -q "tlania-bad.*installer" "$T/out" && [ ! -e "$STATE/tlania-bad.version" ]'
printf 'no equals sign\n' > "$INST/tlania-bad/module.conf"; run
check "malformed line is refused" 'grep -q "tlania-bad.*malformed" "$T/out" && [ ! -e "$STATE/tlania-bad.version" ]'
printf 'db=../../etc\ninstaller=none\n' > "$INST/tlania-bad/module.conf"; run
check "db path outside the module directory is refused" '[ ! -e "$STATE/tlania-bad.version" ] && ! grep -q "tlania-dbprocess.*etc" "$CALLS"'
rm -f "$INST/tlania-bad/module.conf"; run
check "missing module.conf is refused" 'grep -q "tlania-bad.*module.conf" "$T/out" && [ ! -e "$STATE/tlania-bad.version" ]'
rm -rf "$INST/tlania-bad"

# --- failing dbprocess on update: old record kept, retried next pass ----------------------
setver aaa-mod 5.0.0.9
STUB_FAIL=tlania-dbprocess run
check "failed update keeps the old record" '[ "$(rec aaa-mod)" = 5.0.0.8 ]'
run --check
check "--check exits 1 while the update is pending" '[ "$(rc)" = 1 ]'
run
check "next pass retries the update from the old record" 'grep -q "^tlania-dbprocess update .*aaa-mod.* 5.0.0-8 \[" "$CALLS" && [ "$(rec aaa-mod)" = 5.0.0.9 ]'

# --- installer.php failure is a warning: the record is still written ----------------------
setver aaa-mod 5.0.0.10
STUB_FAIL=installer run
check "installer failure: warning printed, record written" 'grep -qi "warning.*installer" "$T/out" && [ "$(rec aaa-mod)" = 5.0.0.10 ]'

# --- pass killed after dbprocess install, before the record: next pass never installs -----
mkmod tlania-kill 5.0.0.3 yes none "menu_remove=kill"
STUB_KILL=tlania-menumerge run
check "killed pass left no record" '[ ! -e "$STATE/tlania-kill.version" ]'
check "killed pass: the database was created" '[ -e "$R/var/www/db/tlania_kill.db" ]'
run
check "after a killed install the next pass runs update, not install" 'grep -q "^tlania-dbprocess update .*tlania-kill.* 5.0.0-3 \[" "$CALLS" && ! grep -q "^tlania-dbprocess install .*tlania-kill" "$CALLS"'
check "after a killed install the record is written" '[ "$(rec tlania-kill)" = 5.0.0.3 ]'

# --- remove: menus out, data and record kept ------------------------------------------------
rm -rf "$INST/aaa-mod"
run
check "remove: menu_remove ids removed" 'grep -qx "tlania-menuremove aaa_menu" "$CALLS" && grep -qx "tlania-menuremove other_menu" "$CALLS"'
check "remove: no dbprocess delete (D40)" '! grep -q "tlania-dbprocess delete" "$CALLS"'
check "remove: database kept" '[ -e "$R/var/www/db/aaa_mod.db" ]'
check "remove: record kept with state removed" '[ "$(rec aaa-mod)" = 5.0.0.10 ] && [ -e "$STATE/aaa-mod.removed" ]'
run
check "remove is applied once (second pass calls nothing)" '[ ! -s "$CALLS" ]'
run --check
check "--check exits 0 after a completed remove" '[ "$(rc)" = 0 ]'

# --- a failing menu removal is retried, never recorded as done -----------------------------
mkmod tlania-mr 5.0.0.1 no none "menu_remove=mr_menu"
run; rm -rf "$INST/tlania-mr"
STUB_FAIL=tlania-menuremove run
check "failed menu removal: state not marked removed, pass exits non-zero" '[ ! -e "$STATE/tlania-mr.removed" ] && [ "$(rc)" != 0 ]'
run --check
check "--check exits 1 while the removal is pending" '[ "$(rc)" = 1 ]'
run
check "next pass retries the menu removal" 'grep -qx "tlania-menuremove mr_menu" "$CALLS" && [ -e "$STATE/tlania-mr.removed" ]'

# --- reinstall after remove (same version): update, never install --------------------------
mkmod aaa-mod 5.0.0.10 yes always "menu_remove=aaa_menu other_menu"
run
check "reinstall after remove: update, not install" 'grep -q "^tlania-dbprocess update .*aaa-mod.* 5.0.0-10 \[" "$CALLS" && ! grep -q "^tlania-dbprocess install" "$CALLS"'
check "reinstall after remove: menus merged again" 'grep -q "^tlania-menumerge $INST/aaa-mod/menu.xml$" "$CALLS"'
check "reinstall after remove: state back to installed" '[ ! -e "$STATE/aaa-mod.removed" ] && [ "$(rec aaa-mod)" = 5.0.0.10 ]'

# --- purge: request file -> dbprocess delete on the snapshot, record dropped ---------------
rm -rf "$INST/aaa-mod"; : > "$STATE/aaa-mod.purge"
run
check "purge: menus removed in the same pass" 'grep -qx "tlania-menuremove aaa_menu" "$CALLS"'
check "purge: dbprocess delete on the saved snapshot" 'grep -q "^tlania-dbprocess delete $STATE/aaa-mod.d/setup/db" "$CALLS"'
check "purge: sqlite database with deletable = yes deleted (dbprocess delete leaves sqlite files)" '[ ! -e "$R/var/www/db/aaa_mod.db" ]'
check "purge: record, snapshot and request gone" '[ -z "$(ls "$STATE" | grep "^aaa-mod")" ]'
STUB_FAIL=tlania-dbprocess sh -c ': ' ; rm -rf "$INST/tlania-kill"; : > "$STATE/tlania-kill.purge"
STUB_FAIL=tlania-dbprocess run
check "failed purge keeps the request and the record for the next pass" '[ -e "$STATE/tlania-kill.purge" ] && [ -e "$STATE/tlania-kill.version" ]'
run
check "next pass completes the purge" '[ ! -e "$STATE/tlania-kill.purge" ] && [ ! -e "$STATE/tlania-kill.version" ]'
: > "$STATE/never-there.purge"; run
check "purge request of a module never applied is dropped" '[ ! -e "$STATE/never-there.purge" ] && [ ! -s "$CALLS" ]'

# --- purge keeps a sqlite database whose db.info says deletable = no ----------------------
DELETABLE=no mkmod tlania-keep 5.0.0.1 yes none "menu_remove=keep"
run; rm -rf "$INST/tlania-keep"; : > "$STATE/tlania-keep.purge"; run
check "purge: deletable = no keeps the sqlite database" '[ -e "$R/var/www/db/tlania_keep.db" ] && [ ! -e "$STATE/tlania-keep.version" ]'

# --- F5: SQL queued while MariaDB is down is pending, never recorded as applied -------------
qmod() { # pkg version: one sqlite and one mysql database
    mkmod "$1" "$2" yes none "menu_remove=q"
    printf '[%s_m]\nignore_backup = no\nengine = mysql\npath = /var/lib/mysql\ndeletable = yes\n' "${1//-/_}" \
        >> "$INST/$1/setup/db/db.info"
}
qmod tlania-q 1.0.1
STUB_QUEUE=tlania_q_m run
check "F5: queued install: the pass exits 1 (pending)" '[ "$(rc)" = 1 ]'
check "F5: queued install: menus merged, record and queue marker written" 'grep -q "^tlania-menumerge $INST/tlania-q/menu.xml$" "$CALLS" && [ "$(rec tlania-q)" = 1.0.1 ] && [ "$(cat "$STATE/tlania-q.queued")" = install ]'
check "F5: queued install: logged as pending, never ok" 'grep -q "tlania-q install pending" "$R/var/log/tlania/module-sync.log" && ! grep -q "tlania-q install ok" "$R/var/log/tlania/module-sync.log"'
run --check
check "F5: --check exits 1 while SQL is queued" '[ "$(rc)" = 1 ] && grep -q "pending: tlania-q (queued SQL)" "$T/out"'
STUB_QUEUE=tlania_q_m run
check "F5: MariaDB still down: retried (only the queued database), still pending" 'grep -q "^tlania-dbprocess install $STATE/tlania-q.retry \[tlania_q_m\]$" "$CALLS" && [ "$(rc)" = 1 ] && [ -e "$STATE/tlania-q.queued" ]'
run
check "F5: MariaDB up: the next pass applies the queued database only" 'grep -q "^tlania-dbprocess install $STATE/tlania-q.retry \[tlania_q_m\]$" "$CALLS" && [ "$(grep -c "^tlania-dbprocess" "$CALLS")" = 1 ]'
check "F5: applied: marker gone, pass exits 0, logged" '[ ! -e "$STATE/tlania-q.queued" ] && [ ! -e "$STATE/tlania-q.queued.d" ] && [ "$(rc)" = 0 ] && grep -q "tlania-q install ok(queued SQL applied)" "$R/var/log/tlania/module-sync.log"'
run --check
check "F5: --check exits 0 once the queued SQL is applied" '[ "$(rc)" = 0 ]'
setver tlania-q 1.0.2
STUB_QUEUE=tlania_q_m run
check "F5: queued update keeps the version it updates from" '[ "$(cat "$STATE/tlania-q.queued")" = "update 1.0-1" ]'
rm -f "$SPOOL/tlania_q_m_update.sql"   # the first boot applied it (tlania-admin-passwords)
run
check "F5: queued script consumed by the first boot: wait ends, no dbprocess call" '! grep -q "^tlania-dbprocess" "$CALLS" && [ ! -e "$STATE/tlania-q.queued" ] && [ "$(rc)" = 0 ]'
rm -rf "$INST/tlania-q"; : > "$STATE/tlania-q.purge"
STUB_QUEUE=tlania_q_m run
check "F5: purge with MariaDB down: request, record and snapshot kept (pending)" '[ -e "$STATE/tlania-q.purge" ] && [ -e "$STATE/tlania-q.version" ] && [ -d "$STATE/tlania-q.d" ] && [ "$(rc)" = 1 ]'
run --check
check "F5: --check exits 1 while the purge is pending" '[ "$(rc)" = 1 ]'
run
check "F5: next pass completes the purge" '[ -z "$(ls "$STATE" | grep "^tlania-q\.")" ] && [ "$(rc)" = 0 ]'

# --- F3: a lock file planted in /run/lock (world-writable) never blocks the pass ------------
: > "$R/run/lock/tlania-module-sync.lock"; chmod 000 "$R/run/lock/tlania-module-sync.lock"
mkmod tlania-lock 5.0.0.1 no none
run
check "F3: a planted /run/lock file does not stop the pass" '[ "$(rc)" = 0 ] && [ "$(rec tlania-lock)" = 5.0.0.1 ]'
check "F3: the lock lives in the root-only state directory" '[ -f "$STATE/.lock" ]'
rm -f "$R/run/lock/tlania-module-sync.lock"

# --- lock: a second pass waits, then gives up with a clear message --------------------------
( flock 9; sleep 5 ) 9>> "$STATE/.lock" &
sleep 0.5
run
check "lock held: pass gives up with a clear message" '[ "$(rc)" != 0 ] && grep -qi "another tlania-module-sync" "$T/out"'
wait

# --- the program itself -----------------------------------------------------------------------
check "POSIX sh: dash parses it" 'sh -n "$SYNC"'
check "unknown option refused" 'sh "$SYNC" --bogus >/dev/null 2>&1; [ $? = 2 ]'
finish
