#!/usr/bin/env bash
# tlania-migrate-from-issabel --prepare/--status on a fake root (T7.2 of the Tlania plan).
# rpm, mariadb, mariadb-dump, df, systemctl, nft and semodule are stubs; sqlite3 and tar
# are real. Each case starts from a fresh fake root.
# Usage: tests/tlania_migrate_from_issabel_test.sh [repo]
repo=${1:-$(cd "$(dirname "$0")/.." && pwd)}
tool=$repo/additionals/usr/bin/tlania-migrate-from-issabel
command -v sqlite3 > /dev/null || { echo "SKIP: sqlite3 not installed"; exit 0; }
scratch=$(mktemp -d); trap 'rm -rf "$scratch"' EXIT
fail=0
check() { if eval "$2"; then echo "PASS: $1"; else echo "FAIL: $1"; fail=1; fi; }
GUARD='[ -e /var/lib/tlania/migrating ] && exit 0'

stubs() { # write the command stubs into $bin
    bin=$scratch/bin; rm -rf "$bin"; mkdir -p "$bin"
    cat > "$bin/rpm" << 'EOF'
#!/bin/bash
# packages: $STUB/pkgs/<name>/{preun,postun}
case "$1 $2" in
    "-qa --qf") ls "$STUB/pkgs" ;;
    "-q --qf") f=$STUB/pkgs/$4/$(echo "$3" | tr -d '%{}' | tr A-Z a-z); [ -f "$f" ] && cat "$f" || echo -n "(none)" ;;
    *) ls "$STUB/pkgs" | sed 's/$/-1-1.noarch/' ;;
esac
EOF
    cat > "$bin/mariadb" << 'EOF'
#!/bin/bash
[ -e "$STUB/mariadb-down" ] && { echo "ERROR 2002: Can't connect" >&2; exit 1; }
grep -q 'password="secret"' "${1#--defaults-extra-file=}" || exit 1
printf 'asterisk\t65536\nasteriskcdrdb\t16384\nmeetme\t0\nmysql\t999\ninformation_schema\t0\n'
EOF
    cat > "$bin/mariadb-dump" << 'EOF'
#!/bin/bash
for a; do db=$a; done
echo "-- dump of $db"; echo "CREATE DATABASE \`$db\`;"
EOF
    cat > "$bin/df" << 'EOF'
#!/bin/bash
echo "Filesystem 1024-blocks Used Available Capacity Mounted on"
echo "fake 100000000 1 ${STUB_FREE_KB:-50000000} 1% /"
EOF
    for c in systemctl nft semodule; do printf '#!/bin/bash\necho "%s output"\n' "$c" > "$bin/$c"; done
    chmod +x "$bin"/*
}

fresh() { # fake root with an installed, fully bridged Issabel
    R=$scratch/root; STUB=$scratch/stub; rm -rf "$R" "$STUB"
    mkdir -p "$R/etc/asterisk" "$R/etc/httpd/conf" "$R/var/www/db" "$R/var/spool/issabel-mysqldbscripts" "$STUB/pkgs"
    printf 'mysqlrootpwd=secret\n' > "$R/etc/issabel.conf"
    echo '[general]' > "$R/etc/asterisk/sip_custom.conf"
    echo '#User apache' > "$R/etc/httpd/conf/httpd.conf"
    sqlite3 "$R/var/www/db/menu.db" "create table menu(id text); insert into menu values ('pbxconfig'),('agenda'),('system');"
    sqlite3 "$R/var/www/db/acl.db" "create table acl_resource(id int); insert into acl_resource values (1),(2);"
    local p
    for p in issabel-framework issabel-agenda issabel-endpointconfig2; do
        mkdir -p "$STUB/pkgs/$p"; printf '%s\nif [ $1 -eq 0 ]; then issabel-menuremove x; fi\n' "$GUARD" > "$STUB/pkgs/$p/preun"
    done
    printf '%s\nsemanage fcontext -d /tftpboot\n' "$GUARD" > "$STUB/pkgs/issabel-endpointconfig2/postun"
    mkdir -p "$STUB/pkgs/issabelPBX" "$STUB/pkgs/issabel-prosody-auth"   # no %preun: nothing to guard
    echo 'systemctl try-restart prosody' > "$STUB/pkgs/issabel-prosody-auth/postun"
    export STUB TLANIA_MIGRATE_ROOT=$R PATH=$bin:$PATH
    unset STUB_FREE_KB
}
run() { out=$("$tool" "$@" 2>&1); rc=$?; }
nbackups() { ls -d "$R"/var/lib/tlania/migration-backup/*/ 2> /dev/null | wc -l; }
stubs

echo "# --prepare on a bridged system"
fresh; run --prepare
check "--prepare exits 0 (rc=$rc: $out)" "[ $rc = 0 ]"
check "marker created with the backup path" "grep -q '^backup=/var/lib/tlania/migration-backup/[0-9]\{8\}T[0-9]\{6\}Z\$' '$R/var/lib/tlania/migrating'"
b=$(ls -d "$R"/var/lib/tlania/migration-backup/*/ 2> /dev/null | head -1)
check "one backup directory named by the UTC date" "[ $(nbackups) = 1 ]"
check "backup directory is 0700" "[ \"\$(stat -c %a '$b')\" = 700 ] && [ \"\$(stat -c %a '$R/var/lib/tlania/migration-backup')\" = 700 ]"
check "marker is readable 0644 and /var/lib/tlania 0755" "[ \"\$(stat -c %a '$R/var/lib/tlania/migrating')\" = 644 ] && [ \"\$(stat -c %a '$R/var/lib/tlania')\" = 755 ]"
check "configuration snapshot has /etc/issabel.conf, asterisk and httpd.conf" "tar -tf '$b/etc.tar' | grep -qx 'etc/issabel.conf' && tar -tf '$b/etc.tar' | grep -qx 'etc/asterisk/sip_custom.conf' && tar -tf '$b/etc.tar' | grep -qx 'etc/httpd/conf/httpd.conf'"
check "SQLite copies hold the same rows" "[ \"\$(sqlite3 '$b/sqlite/menu.db' 'select count(*) from menu')\" = 3 ] && [ \"\$(sqlite3 '$b/sqlite/acl.db' 'select count(*) from acl_resource')\" = 2 ]"
check "one MariaDB dump per module database, system schemas skipped" "[ \"\$(cd '$b/mariadb' && LC_ALL=C ls | paste -sd' ')\" = 'asterisk.sql asteriskcdrdb.sql meetme.sql' ] && grep -q 'CREATE DATABASE .meetme.' '$b/mariadb/meetme.sql'"
check "units, firewall, SELinux and package lists saved" "[ -s '$b/units-enabled.txt' ] && [ -s '$b/nftables.txt' ] && [ -s '$b/selinux-modules.txt' ] && [ -s '$b/packages.txt' ]"
check "SHA256SUMS verifies the backup" "(cd '$b' && sha256sum -c --quiet SHA256SUMS)"
check "no credentials file or partial backup left" "[ -z \"\$(ls -A '$R/var/lib/tlania/migration-backup' | grep -v '^[0-9]\{8\}T[0-9]\{6\}Z\$')\" ]"
check "the original databases are untouched" "[ \"\$(sqlite3 '$R/var/www/db/menu.db' 'select count(*) from menu')\" = 3 ]"

echo "# idempotent"
m1=$(cat "$R/var/lib/tlania/migrating"); run --prepare
check "second --prepare exits 0 and says already prepared" "[ $rc = 0 ] && echo \"\$out\" | grep -q 'already prepared'"
check "second --prepare makes no new backup and keeps the marker" "[ $(nbackups) = 1 ] && [ \"\$(cat '$R/var/lib/tlania/migrating')\" = '$m1' ]"

echo "# --status"
run --status
check "--status with the marker shows it and the backup" "[ $rc = 0 ] && echo \"\$out\" | grep -q 'marker: present' && echo \"\$out\" | grep -q 'backup: /var/lib/tlania/migration-backup/'"
fresh; run --status
check "--status without the marker says absent and changes nothing" "[ $rc = 0 ] && echo \"\$out\" | grep -q 'marker: absent' && [ ! -e '$R/var/lib/tlania' ]"

echo "# refusals: no marker, no backup, exact missing item"
fresh; printf 'if [ $1 -eq 0 ]; then issabel-menuremove agenda; fi\n' > "$STUB/pkgs/issabel-agenda/preun"
mkdir -p "$STUB/pkgs/issabel-callcenter"; echo 'issabel-menuremove callcenter' > "$STUB/pkgs/issabel-callcenter/preun"
run --prepare
check "refuses unguarded packages, naming each (rc=$rc)" "[ $rc = 1 ] && echo \"\$out\" | grep -q 'issabel-agenda (%preun)' && echo \"\$out\" | grep -q 'issabel-callcenter (%preun)' && ! echo \"\$out\" | grep -q 'issabel-framework'"
check "refused: no marker, no backup" "[ ! -e '$R/var/lib/tlania/migrating' ] && [ $(nbackups) = 0 ]"
run --status
check "--status lists the unguarded packages" "echo \"\$out\" | grep -q '  issabel-agenda (%preun)'"
fresh; printf 'semanage fcontext -d /tftpboot\n' > "$STUB/pkgs/issabel-endpointconfig2/postun"; run --prepare
check "refuses an unguarded endpointconfig2 %postun" "[ $rc = 1 ] && echo \"\$out\" | grep -q 'issabel-endpointconfig2 (%postun)'"
fresh; touch "$R/var/spool/issabel-mysqldbscripts/meetme_delete.sql"; run --prepare
check "refuses a queued meetme_delete.sql" "[ $rc = 1 ] && echo \"\$out\" | grep -q 'meetme_delete.sql' && [ ! -e '$R/var/lib/tlania/migrating' ]"
fresh; touch "$STUB/mariadb-down"; run --prepare
check "refuses when MariaDB does not answer" "[ $rc = 1 ] && echo \"\$out\" | grep -q 'MariaDB does not answer' && [ ! -e '$R/var/lib/tlania/migrating' ] && [ $(nbackups) = 0 ]"
fresh; export STUB_FREE_KB=10; run --prepare
check "refuses when free space < 2x the data" "[ $rc = 1 ] && echo \"\$out\" | grep -q 'not enough free space' && [ ! -e '$R/var/lib/tlania/migrating' ] && [ $(nbackups) = 0 ]"
fresh; sed -i 's/secret//' "$R/etc/issabel.conf"; run --prepare
check "refuses without mysqlrootpwd" "[ $rc = 1 ] && echo \"\$out\" | grep -q 'no mysqlrootpwd'"
fresh; mkdir -p "$R/var/lib/tlania/migration-backup/20260101T000000Z.partial"; run --prepare
check "a stale partial backup of an interrupted run is removed" "[ $rc = 0 ] && [ ! -e '$R/var/lib/tlania/migration-backup/20260101T000000Z.partial' ] && [ $(nbackups) = 1 ]"

echo "# usage and root"
run; check "no option: usage, exit 2" "[ $rc = 2 ] && echo \"\$out\" | grep -q usage"
run --finish; check "unknown option: usage, exit 2" "[ $rc = 2 ]"
if [ "$(id -u)" != 0 ]; then
    out=$(env -u TLANIA_MIGRATE_ROOT "$tool" --status 2>&1); rc=$?
    check "as a plain user without a fake root: refuses, exit 2" "[ $rc = 2 ] && echo \"\$out\" | grep -q 'must run as root'"
fi
exit $fail
