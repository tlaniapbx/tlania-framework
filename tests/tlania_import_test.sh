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
# shellcheck disable=SC2015,SC2016,SC2034,SC2317,SC2012,SC2030,SC2031,SC2094  # check strings are eval'd later; PHP code is literal text; the subshell PATH is meant to be local; SHA256SUMS is excluded from its own input
# tlania-import on a fake root (phase 18 T18.3 of the Tlania plan).
#
#   tests/tlania_import_test.sh [repo]
#
# Every case starts from a fresh fake target root (TLANIA_IMPORT_ROOT) and a fresh set of
# synthetic "new Tlania" databases (tests/fixtures/import/target.sql) in a private MariaDB
# started by this script as a plain user (socket in the scratch directory, no network). The
# exports are written by the real tlania-export of this repository from its own synthetic
# fixtures (tests/fixtures/export/, plus tests/fixtures/import/source-extra.sql and a jail file),
# with the real MariaDB client and dumper. systemctl, runuser, setsid, dpkg-query, saslpasswd2,
# fwconfig, fb_client, tlania-module-sync, install_amp, retrieve_conf, asterisk, rpm, df, nft
# are stubs that log their argv; sqlite3, tar, gpg, python3 and PHP are real.
# Needs: php (pdo_mysql, pdo_sqlite), sqlite3, tar, mariadbd + mariadb-install-db (SKIP without
# them), the sibling checkouts ../tlania-system (backupengine) and ../tlania-config_helpers
# (platform layer), or TLANIA_BACKUPENGINE / TLANIA_PLATFORM_CLASS / TLANIA_PLATFORM_FILE.
# Optional: gpg (encrypted export case), python3 with dbm.gnu (sasldb conversion case),
# ../tlania-distro/docs/migration/path-map.tsv (seam with the contract).
# Runs as a plain user; scratch state lives in mktemp -d and is removed on exit.
set -u
LC_ALL=C; export LC_ALL
# the fake root is created as a real system has it (root's umask): the work directory under
# /var/tmp needs ancestors nobody else can write (be_work_base), whatever the caller's umask
umask 022
here=$(cd "$(dirname "$0")/.." && pwd)
repo=${1:-$here}
tool=$repo/additionals/usr/bin/tlania-import
exporter=$here/additionals/usr/bin/tlania-export
fx=$here/tests/fixtures
ws=$(dirname "$here")
ENGINE=${TLANIA_BACKUPENGINE:-$ws/tlania-system/setup/usr/share/tlania/privileged/backupengine}
PCLASS=${TLANIA_PLATFORM_CLASS:-$ws/tlania-config_helpers/platform/TlaniaPlatform.class.php}
PFILE=${TLANIA_PLATFORM_FILE:-$ws/tlania-config_helpers/platform/platform.d/debian13.conf}

fail=0
check() { # label command
    if eval "$2"; then echo "PASS: $1"; else echo "FAIL: $1"; fail=1; fi
}
if [ "$(id -u)" = 0 ]; then echo "SKIP: run as a plain user (the fake root is ignored as root)"; exit 0; fi
for c in php sqlite3 tar; do command -v "$c" > /dev/null || { echo "SKIP: $c not installed"; exit 0; }; done
php -r 'exit(extension_loaded("pdo_mysql") && extension_loaded("pdo_sqlite") ? 0 : 1);' || { echo "SKIP: php without pdo_mysql/pdo_sqlite"; exit 0; }
BASEPATH=$PATH
MDB=$(PATH=$BASEPATH:/usr/sbin:/usr/libexec command -v mariadbd || true)
MDI=$(PATH=$BASEPATH:/usr/sbin:/usr/bin command -v mariadb-install-db || true)
CLI=$(command -v mariadb || command -v mysql || true)
DUMP=$(command -v mariadb-dump || command -v mysqldump || true)
if [ -z "$MDB" ] || [ -z "$MDI" ] || [ -z "$CLI" ] || [ -z "$DUMP" ]; then echo "SKIP: mariadbd/mariadb-install-db/client not installed"; exit 0; fi
for f in "$ENGINE" "$PCLASS" "$PFILE"; do
    [ -f "$f" ] || { echo "FAIL: $f not found (sibling checkout of tlania-system / tlania-config_helpers)"; exit 1; }
done
if [ ! -x "$tool" ]; then
    echo "FAIL: $tool does not exist"; exit 1
fi
PYGDBM=0; command -v python3 > /dev/null && python3 -I -c 'import dbm.gnu' 2> /dev/null && PYGDBM=1
GPG=$(command -v gpg || true)

scratch=$(mktemp -d)
cleanup() {
    [ -z "${LIVE_PID:-}" ] || { kill "$LIVE_PID" 2> /dev/null; wait "$LIVE_PID" 2> /dev/null; }
    chmod -R u+rwx "$scratch" 2> /dev/null; rm -rf "$scratch"
}
trap cleanup EXIT
PW='te"st\pw#1'            # synthetic MariaDB root password (quote, backslash, '#')
SRCADMIN='source-admin-pass-1'
MAILPW='mail-S3cret-pw-1'
PASS_LINE='synthetic passphrase 1'
SECRETS=("$PW" 'source-ami-secret-1' 'target-ami-secret-1' 'ext-secret-S3cr3t-100' "$MAILPW" "$PASS_LINE")

# ---------------------------------------------------------------- private MariaDB ------
L=$scratch/mdb; mkdir -p "$L"; SOCK=$L/sock
"$MDI" --no-defaults --auth-root-authentication-method=normal --datadir="$L/data" > "$L/install.log" 2>&1
"$MDB" --no-defaults --datadir="$L/data" --socket="$SOCK" --skip-networking --innodb-flush-log-at-trx-commit=0 --innodb-doublewrite=0 --skip-log-bin --pid-file="$L/pid" --log-error="$L/err.log" & LIVE_PID=$!
for _ in $(seq 150); do [ -S "$SOCK" ] && break; sleep 0.2; done
[ -S "$SOCK" ] || { echo "FAIL: the private MariaDB did not start"; cat "$L/err.log"; exit 1; }
"$CLI" --no-defaults -S "$SOCK" -uroot -e "DROP DATABASE IF EXISTS test; ALTER USER root@localhost IDENTIFIED BY '$(printf '%s' "$PW" | sed "s/[\\\\']/\\\\&/g")';"
printf '[client]\nuser=root\npassword="%s"\nsocket=%s\n' "$(printf '%s' "$PW" | sed 's/[\\"]/\\&/g')" "$SOCK" > "$L/my.cnf"
db() { "$CLI" --defaults-file="$L/my.cnf" -N -B "$@"; }
dbsnap() { # checksum of every non-system database (structure and rows)
    local d
    for d in $(db -e "SELECT schema_name FROM information_schema.schemata WHERE schema_name NOT IN ('mysql','sys','information_schema','performance_schema') ORDER BY 1"); do
        echo "== $d"; "$DUMP" --defaults-file="$L/my.cnf" --skip-dump-date --skip-comments --order-by-primary --databases "$d" | sed 's/ AUTO_INCREMENT=[0-9]*//'
    done | sha256sum | cut -c1-64
}
dropall() {
    local d
    for d in $(db -e "SELECT schema_name FROM information_schema.schemata WHERE schema_name NOT IN ('mysql','sys','information_schema','performance_schema')"); do
        db -e "DROP DATABASE \`$d\`"
    done
}

# ---------------------------------------------------------------- stubs ----------------
STUB=$scratch/stub; bin=$scratch/bin; mkdir -p "$STUB" "$bin"
stub() { printf '#!/bin/bash\necho "%s $*" >> "$STUB/argv.log"\n%s\n' "$1" "$2" > "$bin/$1"; chmod +x "$bin/$1"; }
stub runuser 'while [ $# -gt 0 ] && [ "$1" != "--" ]; do shift; done; shift; exec "$@"'
stub setsid '[ "$1" = -w ] && shift; exec "$@"'
# swap.sh (run once, at the first systemctl call: after the export check) and killonstop (kill -9 of
# the import right after Asterisk is stopped) are the T18.6 verifier probes
stub systemctl 'u=${!#}; [ -f "$STUB/swap.sh" ] && { bash "$STUB/swap.sh"; rm -f "$STUB/swap.sh"; }; case "$1" in is-active) [ -e "$STUB/up-$u" ] ;; start|restart) touch "$STUB/up-$u"; [ "$u" = asterisk.service ] && ls -A "$TLANIA_IMPORT_ROOT/var/spool/asterisk/outgoing" > "$STUB/outgoing-at-start" 2> /dev/null; if [ "$u" = asterisk.service ] && [ -f "$STUB/purge-registrar" ]; then q=$(printf "\x27"); sqlite3 "$(sed -n 1p "$STUB/purge-registrar")" "DELETE FROM astdb WHERE key LIKE ${q}/registrar/%${q} OR key = ${q}$(sed -n 2p "$STUB/purge-registrar")${q}"; fi ;; stop) rm -f "$STUB/up-$u"; if [ -f "$STUB/killonstop" ]; then rm -f "$STUB/killonstop"; kill -9 $PPID; fi ;; esac'
stub dpkg-query 'cat "$STUB/dpkg" 2> /dev/null'
stub saslpasswd2 'u=${!#}; pw=$(cat); printf "%s %s\n" "$u" "$(printf %s "$pw" | sha256sum | cut -c1-16)" >> "$STUB/sasl.log"'
stub fwconfig ':'
stub fb_client ':'
stub tlania-module-sync ':'
stub prosodygroup ':'
# install_amp also stands for the running webmail: Roundcube's garbage collection deletes the
# expired sessions after the load (T18.5 D2); $STUB/rc-users makes it lose a user row as well
stub install_amp 'printf "CREATE TABLE IF NOT EXISTS asterisk.tlaniapbx_settings (keyword VARCHAR(50) NOT NULL PRIMARY KEY, value VARCHAR(255));\n" | "$STUB_CLI" --defaults-file="$STUB_CNF"; printf "DELETE FROM roundcubedb.session WHERE changed < \x272026-06-01\x27;\n" | "$STUB_CLI" --defaults-file="$STUB_CNF" 2> /dev/null; [ -f "$STUB/rc-users" ] && printf "DELETE FROM roundcubedb.users;\n" | "$STUB_CLI" --defaults-file="$STUB_CNF"; [ -n "${IPBX_INSTALL_DBPASS:-}" ] && echo "install_amp got a password" >> "$STUB/argv.log"; exit 0'
# retrieve_conf ends with needreload() (need_reload = true), as the real one (T18.5 FX-34)
stub retrieve_conf 'printf "UPDATE asterisk.admin SET value = \x27true\x27 WHERE variable = \x27need_reload\x27;\n" | "$STUB_CLI" --defaults-file="$STUB_CNF"'
# backupengine runs "mysql -h localhost DB" for the untrusted load; Debian's client configuration
# names the system socket, so the private server's socket is added on the command line
printf '#!/bin/bash\nexec %s --socket="$TLANIA_IMPORT_DB_SOCKET" "$@"\n' "$CLI" > "$bin/mysql"; chmod +x "$bin/mysql"
stub asterisk ':'
# nft: $STUB/nft is the live ruleset ("nft list ruleset" output); "list table" prints one table of it.
# "-f" rejects a file with iptables-nft (xt) expressions, as the real nft does for the rules
# docker and iptables-nft add (FX-106), and otherwise keeps it in $STUB/nft.loaded
stub nft 'case "$1" in list) case "$2" in
    ruleset) cat "$STUB/nft" 2> /dev/null ;;
    tables) sed -n "s/^\\(table [^ ]* [^ ]*\\) {\$/\\1/p" "$STUB/nft" 2> /dev/null ;;
    table) awk -v h="table $3 $4 {" "\$0 == h {p = 1} p {print} p && \$0 == \"}\" {exit}" "$STUB/nft" 2> /dev/null | grep . || { echo "Error: No such file or directory" >&2; exit 1; } ;;
    esac ;;
  -f) if grep -q "[[:space:]]xt " "$2"; then echo "Error: unsupported expression xt" >&2; exit 1; fi; cp "$2" "$STUB/nft.loaded" ;; esac'
stub gpgconf ':'
stub rpm 'case "$1" in -qa) if [ "${2:-}" = --qf ]; then printf "issabel-framework\t5.0.0-19\nasterisk\t24.0.0-1.el10\nissabelPBX\t2.11.0-60\n"; else echo issabel-framework-5.0.0-19.noarch; fi ;; -q) echo -n 5.0.0-19 ;; -qf) exit 1 ;; esac'
stub df 'echo "Filesystem 1024-blocks Used Available Capacity Mounted on"; echo "fake 100000000 1 50000000 1% /"'
stub php-version ':'
printf '#!/bin/bash\necho -n 8.5.1\n' > "$bin/php-stub"; chmod +x "$bin/php-stub"
stub ip 'echo "2: eth0 inet 192.0.2.10/24"'
stub hostname 'echo pbx.example.test'
export STUB STUB_CLI="$CLI" STUB_CNF="$L/my.cnf"

# ---------------------------------------------------------------- exports --------------
# tlania-export of a synthetic EL10 Issabel (its own fixtures) with the real client and dumper
make_export() { # out-dir [extra tlania-export options...]
    local out=$1 S=$scratch/src; shift
    rm -rf "$S"; cp -a "$fx/export/root" "$S"
    mkdir -p "$S/var/www/db" "$S/var/lib/asterisk" "$S/etc/fail2ban/jail.d"
    cp "$fx/import/jail/issabel.conf" "$S/etc/fail2ban/jail.d/issabel.conf"
    printf 'NAME="AlmaLinux"\nID="almalinux"\nID_LIKE="rhel centos fedora"\nVERSION_ID="10.1"\n' > "$S/etc/os-release"
    printf 'mysqlrootpwd=%s\n' "$PW" > "$S/etc/issabel.conf"
    sqlite3 "$S/var/www/db/acl.db" "CREATE TABLE acl_user (id INTEGER PRIMARY KEY, name varchar(50), description varchar(180), md5_password varchar(50), extension varchar(20));
        INSERT INTO acl_user VALUES (1, 'admin', 'admin', '$(printf %s "$SRCADMIN" | md5sum | cut -c1-32)', ''), (2, 'operator', 'op', '$(printf %s op-pass | md5sum | cut -c1-32)', '100');
        CREATE TABLE acl_resource (id INTEGER PRIMARY KEY, name varchar(50), description varchar(180));
        INSERT INTO acl_resource VALUES (1, 'pbxconfig', 'PBX'), (2, '_issabelutils', 'Utils'), (3, 'thirdparty_mod', 'Third');"
    sqlite3 "$S/var/www/db/menu.db" "CREATE TABLE menu (id varchar(40), IdParent varchar(40), Link varchar(250), Name varchar(250), Type varchar(20), order_no Integer);
        INSERT INTO menu VALUES ('pbxconfig', '', '', 'PBX', '', 1), ('_issabelutils', 'pbxconfig', '', 'Utils', 'module', 2), ('thirdparty_mod', '', '', 'Third', 'module', 3);"
    sqlite3 "$S/var/www/db/settings.db" "CREATE TABLE settings (key varchar(32), value varchar(32)); INSERT INTO settings VALUES ('issabel_version_release', '5.0.0-19'), ('language', 'es');"
    sqlite3 "$S/var/www/db/email.db" "CREATE TABLE domain (id INTEGER PRIMARY KEY, domain_name varchar(50)); CREATE TABLE accountuser (id INTEGER PRIMARY KEY, id_domain INTEGER, username varchar(50), password varchar(50), quota INTEGER);
        INSERT INTO domain VALUES (1, 'example.test'); INSERT INTO accountuser VALUES (1, 1, 'alice@example.test', '', 50000);"
    sqlite3 "$S/var/www/db/iptables.db" "CREATE TABLE tmp_execute (id integer primary key, exec_in_sys integer, first_time integer); INSERT INTO tmp_execute VALUES (1, 1, 0);
        CREATE TABLE whitelist (ip_address TEXT, note TEXT); CREATE TABLE port (id integer primary key, name varchar(15), protocol varchar(7), details varchar(50), comment varchar(100));
        INSERT INTO port VALUES (5, 'SSH', 'TCP', '22', '22'), (9, 'ALT', 'TCP', '2222', '2222');
        CREATE TABLE filter (id integer primary key, traffic varchar(15), eth_in varchar(15), eth_out varchar(15), ip_source varchar(50), ip_destiny varchar(50), protocol varchar(10), sport varchar(20), dport varchar(20), icmp_type varchar(50), number_ip varchar(25), target varchar(15), rule_order integer, activated integer, state varchar(50));
        INSERT INTO filter VALUES (1, 'INPUT', 'ANY', '', '0.0.0.0/0', '0.0.0.0/0', 'TCP', 'ANY', '5', '', '', 'ACCEPT', 1, 1, ''), (2, 'INPUT', 'ANY', '', '0.0.0.0/0', '0.0.0.0/0', 'ALL', '', '', '', '', 'REJECT', 2, 1, '');"
    sqlite3 "$S/var/lib/asterisk/astdb.sqlite3" "CREATE TABLE astdb (key varchar(256), value varchar(256), PRIMARY KEY (key)); INSERT INTO astdb VALUES ('/AMPUSER/100/cidname', 'Test One'), ('/DND/100', 'YES'), ('/CF/100', '200'), ('/registrar/contact/100;@0a1b', '{\"expiration_time\":\"1795400000\"}');"
    if [ "$PYGDBM" = 1 ]; then
        rm -f "$S/etc/sasl2/sasldb2"
        MAILPW=$MAILPW python3 -I -c 'import dbm.gnu, os, sys
d = dbm.gnu.open(sys.argv[1], "c")
d[b"alice@example.test\0example.test\0userPassword"] = os.environ["MAILPW"].encode()
d[b"cyrus\0example.test\0userPassword"] = b"source-cyrus-pw"
d[b"alice@example.test\0example.test\0cmusaslsecretOTP"] = b"ignored"
d.close()' "$S/etc/sasl2/sasldb2"
    fi
    dropall
    db < "$fx/export/source.sql"; db asterisk < "$fx/import/source-extra.sql"
    mkdir -p "$scratch/ebin"; rm -f "$scratch/ebin"/*; cp -a "$bin"/. "$scratch/ebin/"; mv "$scratch/ebin/php-stub" "$scratch/ebin/php"
    (export PATH=$scratch/ebin:$BASEPATH TLANIA_EXPORT_ROOT=$S TLANIA_EXPORT_DB_SOCKET=$SOCK; "$exporter" --output "$out" "$@") > "$scratch/export.out" 2>&1
}

# ---------------------------------------------------------------- target ---------------
fresh() { # a new Tlania: fake root, databases, stub state
    R=$scratch/root
    chmod -R u+rwx "$R" 2> /dev/null; rm -rf "$R" "$STUB"; mkdir -p "$STUB"
    mkdir -p "$R"/etc/asterisk "$R"/var/www/db "$R"/var/lib/asterisk/{sounds/custom,moh,agi-bin,bin} "$R"/var/spool/asterisk/{voicemail,monitor} \
        "$R"/srv/tftp "$R"/etc/ssl/tlania "$R"/etc/postfix "$R"/var/spool/cyrus/mail "$R"/var/lib/cyrus "$R"/var/tmp "$R"/var/lib/tlania \
        "$R"/var/log "$R"/etc/fail2ban/jail.d "$R"/usr/share/tlania/module_installer/tlania-framework "$R"/var/lib/tlania-firstboot
    chmod 0700 "$R"
    printf 'mysqlrootpwd=%s\namiadminpwd=target-ami-secret-1\ncyrususerpwd=synthetic\n' "$PW" > "$R/etc/tlania.conf"
    printf 'AMPBIN=/var/lib/asterisk/bin\n' > "$R/etc/amportal.conf"
    printf '[general]\n[admin]\nsecret = target-ami-secret-1\nread = all\n' > "$R/etc/asterisk/manager.conf"
    printf '; empty overrides of a new system\n' > "$R/etc/asterisk/extensions_override_tlaniapbx.conf"
    printf '; generated by TlaniaPBX\n' > "$R/etc/asterisk/extensions_additional.conf"
    printf 'mail_owner = postfix\n' > "$R/etc/postfix/main.cf"
    sqlite3 "$R/var/www/db/acl.db" "CREATE TABLE acl_user (id INTEGER PRIMARY KEY, name varchar(50), description varchar(180), md5_password varchar(50), extension varchar(20));
        INSERT INTO acl_user VALUES (1, 'admin', 'admin', '$(printf %s target-admin-pass | md5sum | cut -c1-32)', '');
        CREATE TABLE acl_resource (id INTEGER PRIMARY KEY, name varchar(50), description varchar(180)); INSERT INTO acl_resource VALUES (1, 'pbxconfig', 'PBX');"
    sqlite3 "$R/var/www/db/menu.db" "CREATE TABLE menu (id varchar(40), IdParent varchar(40), Link varchar(250), Name varchar(250), Type varchar(20), order_no Integer); INSERT INTO menu VALUES ('pbxconfig', '', '', 'PBX', '', 1);"
    sqlite3 "$R/var/www/db/settings.db" "CREATE TABLE settings (key varchar(32), value varchar(32)); INSERT INTO settings VALUES ('tlania_version_release', '5.0.0-30');"
    sqlite3 "$R/var/www/db/email.db" "CREATE TABLE domain (id INTEGER PRIMARY KEY, domain_name varchar(50)); CREATE TABLE accountuser (id INTEGER PRIMARY KEY, id_domain INTEGER, username varchar(50), password varchar(50), quota INTEGER);"
    sqlite3 "$R/var/lib/asterisk/astdb.sqlite3" "CREATE TABLE astdb (key varchar(256), value varchar(256), PRIMARY KEY (key)); INSERT INTO astdb VALUES ('/new/system', '1');"
    printf 'tlania-framework\t5.0.0.30\tinstalled\ntlaniapbx\t2.12.0.26\tinstalled\ntlania-asterisk\t24.0.0.1\tinstalled\n' > "$STUB/dpkg"
    printf 'table inet tlania { }\n' > "$STUB/nft"
    touch "$STUB/up-asterisk.service"
    dropall; db < "$fx/import/target.sql"
    export TLANIA_IMPORT_ROOT=$R TLANIA_IMPORT_BACKUPENGINE=$ENGINE TLANIA_IMPORT_PLATFORM_CLASS=$PCLASS \
        TLANIA_IMPORT_PLATFORM_FILE=$PFILE TLANIA_IMPORT_DB_SOCKET=$SOCK PATH=$bin:$BASEPATH
    unset TLANIA_IMPORT_FAIL_AT TLANIA_IMPORT_FREE_BYTES SSH_CONNECTION
}
run() { out=$("$tool" "$@" 2>&1); rc=$?; }
snapshot() { (cd "$R" && find . \( -type d -printf '%p %y %m %l\n' \) -o -printf '%p %y %m %s %l\n' | sort; find . -type f -print0 | sort -z | xargs -0 -r sha256sum) }
# the fake root without the import's own bookkeeping (state, restore point, report, log)
snapshot_data() { snapshot | grep -v -e ' \./var/lib/tlania/import' -e '^\./var/lib/tlania/import' -e 'var/log/tlania' -e '\./var/tmp/tlania-import' -e '^\./var/log '; }
stepstatus() { php -r '$s = json_decode(file_get_contents($argv[1]), true); $o = array(); foreach ($s["steps"] as $k => $v) $o[] = "$k=".$v["status"]; echo implode(" ", $o);' "$R/var/lib/tlania/import/state"; }
q() { db -e "$1"; }
alldone='restore-point=done mariadb=done names=done schema=done sqlite=done files=done mail=done dialplan=done firewall=done services=done verify=done'

EXP=$scratch/export
make_export "$EXP"
[ -f "$EXP/manifest.json" ] || { echo "FAIL: tlania-export did not write the test export"; cat "$scratch/export.out"; exit 1; }
if [ -n "$GPG" ]; then
    printf '%s\n' "$PASS_LINE" > "$scratch/pass"
    make_export "$scratch/enc" --passphrase-file "$scratch/pass"
    ENC=$(ls "$scratch"/enc/*.tar.gpg 2> /dev/null | head -1)
fi
check "test exports written by tlania-export" "[ -f '$EXP/SHA256SUMS' ]"

echo "# usage and root"
fresh
run; check "no EXPORT: usage, exit 2" "[ $rc = 2 ] && echo \"\$out\" | grep -q usage"
run --frobnicate "$EXP"; check "unknown option: exit 2" "[ $rc = 2 ]"
run --status --rollback; check "--status with --rollback: exit 2" "[ $rc = 2 ]"
run --help; check "--help exits 0 and documents the exit codes and steps" "[ $rc = 0 ] && echo \"\$out\" | grep -q '^ *2 ' && echo \"\$out\" | grep -q 'restore-point' && echo \"\$out\" | grep -q -- '--keep-admin-password'"
out=$(env -u TLANIA_IMPORT_ROOT "$tool" "$EXP" 2>&1); rc=$?
check "as a plain user without a fake root: refuses, exit 2" "[ $rc = 2 ] && echo \"\$out\" | grep -q 'must run as root'"
run --status; check "--status without an import" "[ $rc = 0 ] && echo \"\$out\" | grep -q 'no import recorded'"

echo "# dry run"
fresh; before=$(snapshot); dbb=$(dbsnap); run --dry-run "$EXP"
check "--dry-run exits 0 (rc=$rc: $(echo "$out" | tail -3))" "[ $rc = 0 ]"
check "--dry-run changes nothing: fake root and databases unchanged, no state, no log" "[ \"\$(snapshot)\" = \"\$before\" ] && [ \"\$(dbsnap)\" = '$dbb' ] && [ ! -e '$R/var/lib/tlania/import' ] && [ ! -e '$R/var/log/tlania' ]"
items() { php -r '$m = json_decode(file_get_contents($argv[1]), true); $i = array(); foreach ($m["mariadb"]["databases"] as $d) $i[] = $d["item"] ?: "mariadb:".$d["name"]; foreach ($m["sqlite"] as $d) $i[] = $d["item"] ?: "sqlite/".$d["name"]; foreach ($m["files"] as $d) $i[] = $d["item"]; if ($m["astdb"]) $i[] = "astdb"; foreach ($m["skipped"] as $d) $i[] = $d["item"]; sort($i); echo implode("\n", $i), "\n";' "$1"; }
listed() { echo "$out" | awk -F'\t' '$1 == "ITEM" { print $2 }' | sort; }
check "--dry-run lists every manifest item exactly once" "[ \"\$(listed)\" = \"\$(items '$EXP/manifest.json')\" ]"
check "--dry-run names the actions (load, copy to PATH as OWNER, convert, regenerate, report only)" "echo \"\$out\" | grep -E '^mariadb-asterisk +mariadb +[0-9]+ +load' > /dev/null && echo \"\$out\" | grep -E '^asterisk-voicemail +files .*copy to /var/spool/asterisk/voicemail as asterisk:asterisk 0775/0664' > /dev/null && echo \"\$out\" | grep -E '^tftp-root .*copy to /srv/tftp' > /dev/null && echo \"\$out\" | grep -E '^mail-sasldb +mail .*convert' > /dev/null && echo \"\$out\" | grep -E '^tlania-conf .*regenerate' > /dev/null && echo \"\$out\" | grep -E '^gui-modules-extra .*report only' > /dev/null"
check "--dry-run repeats the warnings of the export and lists the name statements" "echo \"\$out\" | grep -q 'inconsistent_snapshot mariadb-asterisk' && echo \"\$out\" | grep -q 'secrets_in_clear' && echo \"\$out\" | grep -qE '^ +M1[[:space:]]'"
check "--dry-run prints the network identity and cron jobs as reported, never applied" "echo \"\$out\" | grep -q 'network identity of the source (reported, not applied)' && echo \"\$out\" | grep -q '192.0.2.10'"
check "--dry-run: preconditions met" "echo \"\$out\" | grep -q 'preconditions: all met'"

echo "# refusals (exit 1, nothing changed)"
refused() { [ "$rc" = 1 ] && echo "$out" | grep -q -- "$1" && [ ! -e "$R/var/lib/tlania/import/state" ] && [ "$(dbsnap)" = "$dbb" ]; }
mkx() { rm -rf "$scratch/bad"; cp -a "$EXP" "$scratch/bad"; chmod -R u+w "$scratch/bad"; }
resum() { (cd "$scratch/bad" && find . -type f ! -name SHA256SUMS -printf '%P\0' | sort -z | xargs -0 sha256sum > SHA256SUMS); }
fresh; dbb=$(dbsnap); mkx; sed -i 's/"format": 1,/"format": 2,/' "$scratch/bad/manifest.json"; resum; run "$scratch/bad"
check "format 2 is refused" "refused 'format is not 1'"
fresh; mkx; echo x >> "$scratch/bad/report/network.txt"; run "$scratch/bad"
check "a file that does not match SHA256SUMS is refused" "refused 'sha256 mismatch: report/network.txt'"
fresh; mkx; echo x > "$scratch/bad/report/extra.txt"; run "$scratch/bad"
check "a file absent from SHA256SUMS and the manifest is refused" "refused 'file not in SHA256SUMS: report/extra.txt'"
fresh; mkx; rm "$scratch/bad/files/tftp-root.tar"; run "$scratch/bad"
check "a manifest file that is missing is refused" "refused 'files/tftp-root.tar'"
fresh; db -e "INSERT INTO asterisk.users VALUES ('200', 'x')"; dbb=$(dbsnap); run "$EXP"
check "not new: an extension exists" "refused 'asterisk.users has 1 rows'"
fresh; dbb=$(dbsnap); sqlite3 "$R/var/www/db/acl.db" "INSERT INTO acl_user VALUES (5, 'bob', '', '', '')"; run "$EXP"
check "not new: a GUI user besides admin" "refused 'acl_user has 1 users besides the built-in admin'"
fresh; dbb=$(dbsnap); sqlite3 "$R/var/www/db/email.db" "INSERT INTO accountuser VALUES (1, 1, 'x@y.test', '', 0)"; run "$EXP"
check "not new: a mailbox exists" "refused 'email.db has 1 mailboxes'"
fresh; dbb=$(dbsnap); touch "$R/var/lib/tlania-firstboot/pending"; run "$EXP"
check "not new: first boot not finished" "refused 'first boot has not finished'"
fresh; dbb=$(dbsnap); export TLANIA_IMPORT_FREE_BYTES=10; run "$EXP"; unset TLANIA_IMPORT_FREE_BYTES
check "free space < 2x the export is refused" "refused 'not enough free space'"
fresh; dbb=$(dbsnap); printf 'tlania-framework\t5.0.0.10\tinstalled\n' > "$STUB/dpkg"; run "$EXP"
check "a source newer than this system is refused (package versions)" "refused 'issabel-framework 5.0.0-19 is newer than tlania-framework 5.0.0.10'"
fresh; dbb=$(dbsnap); run --dry-run "$EXP.nope"
check "a missing export is refused" "[ $rc = 1 ] && echo \"\$out\" | grep -q 'neither an export directory'"
if [ -n "$GPG" ] && [ -n "${ENC:-}" ]; then
    fresh; dbb=$(dbsnap); printf 'wrong\n' > "$scratch/wrong"; run --dry-run --passphrase-file "$scratch/wrong" "$ENC"
    check "a wrong passphrase is refused" "refused 'wrong passphrase'"
    run --dry-run "$ENC"
    check "an encrypted export without --passphrase-file is refused" "refused 'give --passphrase-file'"
    before=$(snapshot); run --dry-run --passphrase-file "$scratch/pass" "$ENC"
    check "encrypted export: --dry-run decrypts under /var/tmp and leaves nothing behind (rc=$rc)" "[ $rc = 0 ] && [ -z \"\$(ls -A '$R/var/tmp/tlania-import' 2> /dev/null)\" ]"
    check "the passphrase never appears in a command line or the output" "! grep -qF '$PASS_LINE' '$STUB/argv.log' 2> /dev/null && ! echo \"\$out\" | grep -qF '$PASS_LINE'"
else
    echo "SKIP: gpg not installed (encrypted export cases)"
fi

echo "# full import"
fresh; pre=$(snapshot_data); predb=$(dbsnap); run "$EXP"; full=$out
check "import exits 0 (rc=$rc: $(echo "$out" | tail -4 | tr '\n' '|'))" "[ $rc = 0 ]"
check "state: every step done, the export sha256 recorded" "[ \"\$(stepstatus)\" = '$alldone' ] && grep -q \"\$(sha256sum '$EXP/SHA256SUMS' | cut -c1-64)\" '$R/var/lib/tlania/import/state'"
check "state file and log are 0600, the import directory and restore point 0700" "[ \"\$(stat -c %a '$R/var/lib/tlania/import/state')\" = 600 ] && [ \"\$(stat -c %a '$R/var/log/tlania/import.log')\" = 600 ] && [ \"\$(stat -c %a '$R/var/lib/tlania/import')\" = 700 ] && [ \"\$(stat -c %a '$R/var/lib/tlania/import/restore-point')\" = 700 ]"
check "the restore point verifies against its own SHA256SUMS" "(cd '$R/var/lib/tlania/import/restore-point' && sha256sum -c --quiet SHA256SUMS)"
check "the restore point holds the dumps of the new system and the copies of /var/www/db, /etc/asterisk, /etc/tlania.conf" "[ -s '$R/var/lib/tlania/import/restore-point/mariadb/asterisk.sql' ] && grep -qx 'dir	paths/[0-9]*.tar	/var/www/db' '$R/var/lib/tlania/import/restore-point/paths.tsv' && grep -qP '^dir\tpaths/\d+\.tar\t/etc/asterisk$' '$R/var/lib/tlania/import/restore-point/paths.tsv' && grep -qP '^file\tpaths/\d+\.tar\t/etc/tlania.conf$' '$R/var/lib/tlania/import/restore-point/paths.tsv'"
check "Asterisk stopped by the restore-point step, started for install_amp and retrieve_conf, never restarted" "[ \"\$(grep -c '^systemctl restart' '$STUB/argv.log')\" = 0 ] && grep -q '^systemctl stop asterisk.service' '$STUB/argv.log' && [ -e '$STUB/up-asterisk.service' ]"
check "mariadb: every table has the manifest row count" "[ \"\$(q 'SELECT COUNT(*) FROM asteriskcdrdb.cdr')\" = 4 ] && [ \"\$(q 'SELECT COUNT(*) FROM asterisk.users')\" = 2 ] && [ \"\$(q 'SELECT COUNT(*) FROM endpointconfig.endpoint')\" = 1 ] && [ \"\$(q 'SELECT COUNT(*) FROM asterisk.fax_details')\" = 1 ]"
check "mariadb: the database without a path-map row is not loaded" "[ -z \"\$(q \"SELECT schema_name FROM information_schema.schemata WHERE schema_name = 'third_party'\")\" ]"
check "mariadb: the DEFINER view is dropped, tables and engines kept (MyISAM latin1 not converted)" "[ -z \"\$(q \"SELECT table_name FROM information_schema.views WHERE table_schema = 'asterisk'\")\" ] && [ \"\$(q \"SELECT CONCAT(engine, ' ', table_collation) FROM information_schema.tables WHERE table_schema = 'asterisk' AND table_name = 'fax_details'\")\" = 'MyISAM latin1_swedish_ci' ]"
check "D45: one settings table, tlaniapbx_settings with the 5 imported rows (install_amp ran after the rename)" "[ \"\$(q \"SELECT GROUP_CONCAT(table_name) FROM information_schema.tables WHERE table_schema = 'asterisk' AND table_name LIKE '%pbx_settings'\")\" = tlaniapbx_settings ] && [ \"\$(q 'SELECT COUNT(*) FROM asterisk.tlaniapbx_settings')\" = 5 ] && grep -q '^install_amp --dbuser=root --scripted' '$STUB/argv.log'"
check "D18 rows renamed: notifications module, VIEW keyword" "[ \"\$(q \"SELECT COUNT(*) FROM asterisk.notifications WHERE module = 'tlaniapbx'\")\" = 1 ] && [ \"\$(q \"SELECT COUNT(*) FROM asterisk.tlaniapbx_settings WHERE keyword = 'VIEW_TLANIAPBX'\")\" = 1 ]"
check "the install_amp password reaches it through the environment only" "grep -q 'install_amp got a password' '$STUB/argv.log' && ! grep -F 'install_amp' '$STUB/argv.log' | grep -qF 'pw#1'"
check "schema: module record set from the source version (issabel-framework 5.0.0-19 -> 5.0.0.19), tlania-module-sync run" "[ \"\$(cat '$R/var/lib/tlania/modules/tlania-framework.version')\" = 5.0.0.19 ] && grep -q '^tlania-module-sync' '$STUB/argv.log'"
check "sqlite: copiar files replaced, D18 keys renamed (settings, menu, acl)" "[ \"\$(sqlite3 '$R/var/www/db/settings.db' \"select group_concat(key) from settings order by key\")\" = 'tlania_version_release,language' ] && [ \"\$(sqlite3 '$R/var/www/db/acl.db' \"select count(*) from acl_resource where name = '_tlaniautils'\")\" = 1 ] && [ \"\$(sqlite3 '$R/var/www/db/menu.db' \"select count(*) from menu where id like '%issabel%' or IdParent like '%issabel%'\")\" = 0 ]"
check "sqlite: iptables.db and acl.db imported together, ids kept" "[ \"\$(sqlite3 '$R/var/www/db/acl.db' 'select group_concat(id) from acl_user')\" = '1,2' ] && [ \"\$(sqlite3 '$R/var/www/db/iptables.db' 'select count(*) from filter')\" = 2 ]"
check "sqlite: the source GUI admin hash is imported and still logs in (web_password_hash_test behaviour)" "php -r 'require \"$here/framework/html/libs/paloSantoDB.class.php\"; require \"$here/framework/html/libs/paloSantoACL.class.php\"; \$d = new paloDB(\"sqlite3:///$R/var/www/db/acl.db\"); \$a = new paloACL(\$d); exit(\$a->checkPassword(\"admin\", \"$SRCADMIN\") && !\$a->checkPassword(\"admin\", \"target-admin-pass\") ? 0 : 1);' > /dev/null 2>&1"
check "astdb: the source keys replace the new system's" "[ \"\$(sqlite3 '$R/var/lib/asterisk/astdb.sqlite3' 'select count(*) from astdb')\" = 4 ] && [ \"\$(sqlite3 '$R/var/lib/asterisk/astdb.sqlite3' \"select value from astdb where key = '/CF/100'\")\" = 200 ]"
check "/etc/asterisk: only administrator data files copied; generated ones never" "[ -f '$R/etc/asterisk/extensions_custom.conf' ] && [ -f '$R/etc/asterisk/voicemail.conf' ] && [ ! -e '$R/etc/asterisk/res_fax.conf' ] && [ ! -e '$R/etc/asterisk/cdr_custom.conf' ] && [ ! -e '$R/etc/asterisk/sip.conf' ] && grep -q 'generated by TlaniaPBX' '$R/etc/asterisk/extensions_additional.conf' && [ \"\$(grep -c 'secret' '$R/etc/asterisk/manager.conf')\" = 1 ]"
check "/etc/asterisk: extensions_override_issabelpbx.conf content carried to extensions_override_tlaniapbx.conf" "cmp -s '$R/etc/asterisk/extensions_override_issabelpbx.conf' '$R/etc/asterisk/extensions_override_tlaniapbx.conf'"
check "files: voicemail, monitor, sounds, MOH, AGI and TFTP (/tftpboot -> /srv/tftp) in their Debian paths" "[ -f '$R/var/spool/asterisk/voicemail/default/100/INBOX/msg0000.wav' ] && [ -f '$R/var/spool/asterisk/monitor/rec-20261120-100-101.wav' ] && [ -f '$R/var/lib/asterisk/sounds/custom/welcome.wav' ] && [ -f '$R/var/lib/asterisk/moh/default/tune.wav' ] && [ -f '$R/var/lib/asterisk/agi-bin/custom.agi' ] && [ -f '$R/srv/tftp/SEP000000000001.cnf.xml' ]"
check "files: modes masked by the path map (0664 files in the voicemail tree, no setuid)" "[ -z \"\$(find '$R/var/spool/asterisk/voicemail' -type f -perm /7113)\" ]"
check "files: the content equals the source" "cmp -s '$fx/export/root/var/lib/asterisk/moh/default/tune.wav' '$R/var/lib/asterisk/moh/default/tune.wav'"
check "sqlite: the files holding secrets (acl.db, email.db) are 0640, the others keep the path-map mode 0644 (T18.6 F6)" "[ \"\$(stat -c %a '$R/var/www/db/acl.db')\" = 640 ] && [ \"\$(stat -c %a '$R/var/www/db/email.db')\" = 640 ] && [ \"\$(stat -c %a '$R/var/www/db/settings.db')\" = 644 ]"
check "files: report-only items are never installed (gui-modules-extra, cron-d-admin, queued scripts)" "[ ! -e '$R/var/www/html/admin/modules/thirdparty' ] && [ ! -e '$R/etc/cron.d/vacations' ] && [ ! -e '$R/var/spool/issabel-mysqldbscripts' ]"
if [ "$PYGDBM" = 1 ]; then
    check "mail: the GNU dbm sasldb accounts recreated with saslpasswd2, the cyrus admin of the new system kept" "[ \"\$(cut -d' ' -f1 '$STUB/sasl.log')\" = alice@example.test ] && [ \"\$(cut -d' ' -f2 '$STUB/sasl.log')\" = \"\$(printf %s '$MAILPW' | sha256sum | cut -c1-16)\" ] && grep -q '^saslpasswd2 -p -c -f $R/etc/sasldb2 -u example.test -- alice@example.test\$' '$STUB/argv.log'"
else
    echo "SKIP: python3 dbm.gnu not available (sasldb conversion case)"
fi
check "mail: accounts and spool skipped when email_admin is not installed, and reported" "grep -q 'skipped accounts and spool: tlania-email_admin is not installed' '$R/var/log/tlania/import.log'"
check "dialplan: need_reload cleared after retrieve_conf and the reload (no pending Apply Config), AMI secret of this system in settings, ampusers and manager.conf, retrieve_conf as asterisk" "[ \"\$(q \"SELECT value FROM asterisk.admin WHERE variable = 'need_reload'\")\" = false ] && [ \"\$(q \"SELECT value FROM asterisk.tlaniapbx_settings WHERE keyword = 'AMPMGRPASS'\")\" = target-ami-secret-1 ] && [ \"\$(q \"SELECT password_sha1 = SHA1('target-ami-secret-1') FROM asterisk.ampusers WHERE username = 'admin'\")\" = 1 ] && grep -q '^secret = target-ami-secret-1' '$R/etc/asterisk/manager.conf' && grep -q '^runuser -u .* -- retrieve_conf' '$STUB/argv.log'"
check "firewall: fwconfig --load and fb_client setjail per jail with the source ignoreip" "grep -qx 'fwconfig --load' '$STUB/argv.log' && grep -qx 'fb_client setjail sshd --ignoreip=127.0.0.1/8 198.51.100.7' '$STUB/argv.log' && grep -qx 'fb_client setjail asterisk --ignoreip=198.51.100.0/24' '$STUB/argv.log'"
rep=$(ls "$R"/var/lib/tlania/import/report/import-*.txt 2> /dev/null | head -1)
check "verify: the report lists every step, the counts, the name scan and the reported items" "[ -n '$rep' ] && grep -q 'mariadb asterisk: [0-9]* of [0-9]* tables with the manifest row count' '$rep' && grep -q 'names: 0 unclassified' '$rep' && grep -q 'report/network.txt (reported, never applied)' '$rep' && grep -q 'gui-modules-extra: report only' '$rep'"
check "services (T18.5 D4): prosodygroup run once as root after the import (Prosody reads acl.db, roster rebuilt)" "[ \"\$(grep -c '^prosodygroup' '$STUB/argv.log')\" = 1 ] && grep -q 'XMPP: Prosody may read the imported acl.db' '$rep'"
check "verify (T18.5 D2): roundcubedb.session purged by Roundcube (3 -> 1 rows) passes as a session/cache table and is reported" "[ \"\$(q 'SELECT COUNT(*) FROM roundcubedb.session')\" = 1 ] && grep -q 'roundcubedb.session: 1, manifest 3 (session/cache table: Roundcube deletes expired rows)' '$rep' && grep -q 'mariadb roundcubedb: 2 of 2 tables with the manifest row count' '$rep'"
leak=0; for s in "${SECRETS[@]}"; do grep -rqF -- "$s" "$R/var/log/tlania" "$R/var/lib/tlania/import/report" "$R/var/lib/tlania/import/state" && { echo "  secret found: ${s:0:4}..."; leak=1; }; done
check "no seeded secret in the log, the report or the state (passwords, AMI secret, extension secret, mailbox password)" "[ $leak = 0 ]"
leak=0; for s in "${SECRETS[@]}"; do grep -qF -- "$s" "$STUB/argv.log" && leak=1; done
check "no seeded secret in any command line of the stubs" "[ $leak = 0 ]"
check "status prints the step table" "out=\$('$tool' --status 2>&1) && echo \"\$out\" | grep -qP '^STEP\\tverify\\tdone'"

check "report lines: STEP per step, ITEM per item (network-identity and crontabs report), WARNING per warning, REMOVED parsable" "[ \"\$(echo \"\$full\" | grep -cP '^STEP\\t')\" = 11 ] && echo \"\$full\" | grep -qP '^ITEM\\tnetwork-identity\\treport\\t' && echo \"\$full\" | grep -qP '^ITEM\\tcrontabs\\treport\\t' && echo \"\$full\" | grep -qP '^ITEM\\tmariadb-asterisk\\trename\\t' && echo \"\$full\" | grep -qP '^ITEM\\ttftp-root\\tcopy\\t' && echo \"\$full\" | grep -qP '^ITEM\\ttlania-conf\\tregenerate\\t' && echo \"\$full\" | grep -qP '^WARNING\\tinconsistent_snapshot\\tmariadb-asterisk\\t' && [ \"\$(echo \"\$full\" | grep -cP '^WARNING\\t')\" = \"\$(php -r 'echo count(json_decode(file_get_contents(\"$EXP/manifest.json\"), true)[\"warnings\"]);')\" ]"
echo "# second run"
s1=$(snapshot_data); d1=$(dbsnap); l1=$(cat "$R/var/log/tlania/import.log"); run "$EXP"
check "a second run with the same export: nothing to do, exit 0 (rc=$rc)" "[ $rc = 0 ] && echo \"\$out\" | grep -q 'already imported'"
check "a second run changes nothing (fake root, databases, log)" "[ \"\$(snapshot_data)\" = \"\$s1\" ] && [ \"\$(dbsnap)\" = '$d1' ] && [ \"\$(cat '$R/var/log/tlania/import.log')\" = \"\$l1\" ]"
make_export "$scratch/export2" > /dev/null; fresh_db_keep=1
db -e "DROP DATABASE IF EXISTS third_party"
run "$scratch/export2"
check "another export while an import is recorded is refused" "[ $rc = 1 ] && echo \"\$out\" | grep -q 'an import of another export is recorded'"

echo "# rollback"
fresh; mkdir -p "$R/var/spool/asterisk/outgoing"; printf 'Channel: Local/pre@tc-maint\n' > "$R/var/spool/asterisk/outgoing/pre.call"; pre=$(snapshot_data); predb=$(dbsnap)
# FX-106: the live ruleset also holds the iptables-nft rules docker adds (xt expressions nft -f
# cannot load); the restore point keeps table inet tlania only, and only that table is reloaded
nftrs() { # marker of the tlania rule (empty: no tlania table)
    printf 'table ip nat {\n\tchain DOCKER_OUTPUT {\n\t\tip daddr 127.0.0.11 tcp dport 53 xt target "DNAT"\n\t}\n}\n'
    [ -z "$1" ] || printf 'table inet tlania {\n\tchain input {\n\t\ttype filter hook input priority filter; policy accept;\n\t\ttcp dport 22 accept comment "%s"\n\t}\n}\n' "$1"
}
nftrs rp-marker > "$STUB/nft"
run "$EXP"
check "import for the rollback case exits 0" "[ $rc = 0 ]"
nftrs imported-marker > "$STUB/nft"
run --rollback
check "--rollback exits 0 (rc=$rc: $(echo "$out" | tail -2 | tr '\n' '|'))" "[ $rc = 0 ]"
check "--rollback: every database equal to the restore point (imported ones dropped, new ones reloaded)" "[ \"\$(dbsnap)\" = '$predb' ]"
check "--rollback: the fake root equal to the restore point (paths, modes, sizes, content)" "diff <(echo \"\$pre\") <(snapshot_data) > '$scratch/rb.diff' || { head -20 '$scratch/rb.diff'; false; }"
check "--rollback: state removed, Asterisk running again" "[ ! -e '$R/var/lib/tlania/import/state' ] && [ -e '$STUB/up-asterisk.service' ]"
check "--rollback (FX-106): table inet tlania of the restore point reloaded alone (no flush ruleset, the iptables-nft table left as it is)" "grep -qx 'delete table inet tlania' '$STUB/nft.loaded' && grep -q 'comment \"rp-marker\"' '$STUB/nft.loaded' && ! grep -q -e 'flush ruleset' -e 'table ip nat' -e 'imported-marker' '$STUB/nft.loaded' && echo \"\$out\" | grep -q 'nftables: table inet tlania restored'"
check "--rollback (FX-101): the outgoing call file of the restore point is still queued" "[ -f '$R/var/spool/asterisk/outgoing/pre.call' ]"

echo "# rollback: call files queued while the imported state was live (FX-101)"
# tlaniaPBX timeconditions (schedtc.php) queues a tc-maint call file from the imported state;
# after the rollback Asterisk must not find it in the outgoing spool, and it is moved, not deleted
fresh; mkdir -p "$R/var/spool/asterisk/outgoing"; printf 'Channel: Local/pre@tc-maint\n' > "$R/var/spool/asterisk/outgoing/pre.call"
pre=$(snapshot_data); run "$EXP"
printf 'Channel: Local/1@tc-maint\n' > "$R/var/spool/asterisk/outgoing/tc-maint-imported.call"
touch -d '2001-01-01' "$R/var/spool/asterisk/outgoing/tc-maint-imported.call"   # old mtime: Asterisk's "call later" files
rm -f "$STUB/outgoing-at-start"; run --rollback
qdir=$(ls -d "$R"/var/lib/tlania/import/report/rollback-outgoing-* 2> /dev/null | head -1)
check "--rollback (FX-101): exit 0 (rc=$rc)" "[ $rc = 0 ]"
check "--rollback (FX-101): the call file queued after the restore point is gone from the spool when Asterisk starts" "[ ! -e '$R/var/spool/asterisk/outgoing/tc-maint-imported.call' ] && [ -f '$STUB/outgoing-at-start' ] && ! grep -q tc-maint-imported '$STUB/outgoing-at-start'"
check "--rollback (FX-101): the call file of the restore point is still queued when Asterisk starts" "[ -f '$R/var/spool/asterisk/outgoing/pre.call' ] && grep -qx pre.call '$STUB/outgoing-at-start'"
check "--rollback (FX-101): the queued call file is quarantined (moved, not deleted) in a 0700 report directory and reported" "[ -n '$qdir' ] && [ -f '$qdir/tc-maint-imported.call' ] && [ \"\$(stat -c %a '$qdir')\" = 700 ] && echo \"\$out\" | grep -q 'rollback-outgoing-'"
check "--rollback (FX-101): the fake root equal to the restore point" "diff <(echo \"\$pre\") <(snapshot_data) > '$scratch/rb2.diff' || { head -20 '$scratch/rb2.diff'; false; }"

echo "# rollback with a restore point that did not record the outgoing spool (older tlania-import)"
fresh; mkdir -p "$R/var/spool/asterisk/outgoing"; printf 'Channel: Local/pre@tc-maint\n' > "$R/var/spool/asterisk/outgoing/pre.call"
run "$EXP"
RPD=$R/var/lib/tlania/import/restore-point
sed -i '/\t\/var\/spool\/asterisk\/outgoing$/d' "$RPD/paths.tsv"
(cd "$RPD" && find . -type f ! -name SHA256SUMS -printf '%P\n' | LC_ALL=C sort | xargs sha256sum > SHA256SUMS)
sleep 1.1; printf 'Channel: Local/1@tc-maint\n' > "$R/var/spool/asterisk/outgoing/tc-maint-imported.call"
touch -d '2001-01-01' "$R/var/spool/asterisk/outgoing/tc-maint-imported.call"
run --rollback
qdir=$(ls -d "$R"/var/lib/tlania/import/report/rollback-outgoing-* 2> /dev/null | head -1)
check "--rollback of an older restore point: the call file queued after it is quarantined, the earlier one kept (rc=$rc)" "[ $rc = 0 ] && [ ! -e '$R/var/spool/asterisk/outgoing/tc-maint-imported.call' ] && [ -n '$qdir' ] && [ -f '$qdir/tc-maint-imported.call' ] && [ -f '$R/var/spool/asterisk/outgoing/pre.call' ]"

run "$EXP"
check "after a rollback the same export imports again" "[ $rc = 0 ] && [ \"\$(stepstatus)\" = '$alldone' ]"

echo "# rollback: nftables of a restore point (FX-106)"
nftold() { # restore point as 5.0.0.45/46 wrote it: the full ruleset in nft-ruleset.txt
    local RPD=$R/var/lib/tlania/import/restore-point
    rm -rf "$RPD/nft-tables.tsv" "$RPD/nft"; cat > "$RPD/nft-ruleset.txt"
    (cd "$RPD" && find . -type f ! -name SHA256SUMS -printf '%P\n' | LC_ALL=C sort | xargs sha256sum > SHA256SUMS)
}
fresh; nftrs '' > "$STUB/nft"; run "$EXP"; nftrs imported-marker > "$STUB/nft"; rm -f "$STUB/nft.loaded"; run --rollback
check "--rollback (FX-106): no table inet tlania at the restore point: the imported one is deleted, nothing else loaded (rc=$rc)" "[ $rc = 0 ] && [ \"\$(cat '$STUB/nft.loaded')\" = \"\$(printf 'add table inet tlania\ndelete table inet tlania')\" ]"
fresh; run "$EXP"; nftrs old-rp-marker | nftold; nftrs imported-marker > "$STUB/nft"; rm -f "$STUB/nft.loaded"; run --rollback
check "--rollback (FX-106) of a 5.0.0.46 restore point (full ruleset with iptables-nft rules): exit 0, only table inet tlania of the file reloaded, the other tables named as left alone (rc=$rc)" "[ $rc = 0 ] && grep -q 'comment \"old-rp-marker\"' '$STUB/nft.loaded' && ! grep -q -e 'flush ruleset' -e 'table ip nat' -e ' xt ' '$STUB/nft.loaded' && echo \"\$out\" | grep -q 'left as they are: ip nat'"
fresh; run "$EXP"; printf 'table inet tlania {\n\tchain input {\n' | nftold; rm -f "$STUB/nft.loaded"; run --rollback
check "--rollback (FX-106) of an older restore point whose ruleset cannot be read: exit 0, nftables skipped with a message, nothing loaded (rc=$rc)" "[ $rc = 0 ] && [ ! -e '$STUB/nft.loaded' ] && echo \"\$out\" | grep -q 'nftables NOT restored'"

fresh; nftrs rp-marker > "$STUB/nft"; run "$EXP"; RPD=$R/var/lib/tlania/import/restore-point
grep -qx 'inet	tlania	nft/inet-tlania.nft' "$RPD/nft-tables.tsv" || echo "WARN: the restore point did not record table inet tlania"
: > "$RPD/nft/inet-tlania.nft"
(cd "$RPD" && find . -type f ! -name SHA256SUMS -printf '%P\n' | LC_ALL=C sort | xargs sha256sum > SHA256SUMS)
nftrs imported-marker > "$STUB/nft"; rm -f "$STUB/nft.loaded"; run --rollback
check "--rollback (FX-106) with an empty recorded table file: refused, nothing loaded, never reported restored (rc=$rc)" "[ $rc = 1 ] && [ ! -e '$STUB/nft.loaded' ] && echo \"\$out\" | grep -q 'lacks the nftables table inet tlania' && ! echo \"\$out\" | grep -q 'inet tlania restored'"

rpsum() { (cd "$R/var/lib/tlania/import/restore-point" && find . -type f ! -name SHA256SUMS -printf '%P\n' | LC_ALL=C sort | xargs sha256sum > SHA256SUMS); }
for row in 'ip	nat	-' 'inet	tlania	nft/../inet-tlania.nft'; do
    fresh; nftrs rp-marker > "$STUB/nft"; run "$EXP"; printf '%s\n' "$row" > "$R/var/lib/tlania/import/restore-point/nft-tables.tsv"; rpsum
    rm -f "$STUB/nft.loaded"; run --rollback
    check "--rollback (FX-106) refuses the nft-tables.tsv row '$row': nothing loaded (rc=$rc)" "[ $rc = 1 ] && [ ! -e '$STUB/nft.loaded' ] && echo \"\$out\" | grep -q 'unexpected line'"
done

echo "# verify: only session/cache tables may lose rows (T18.5 D2)"
fresh; touch "$STUB/rc-users"; run "$EXP"
check "a data table that lost rows after the load (roundcubedb.users 1 -> 0) still fails verify (rc=$rc)" "[ $rc = 1 ] && echo \"\$out\" | grep -qP '^STEP\\tverify\\tfailed' && echo \"\$out\" | grep -q 'mariadb roundcubedb.users: 0, manifest 1'"

echo "# verify: registrations that expired between export and import (T18.5 rerun)"
# Asterisk drops the /registrar/ contacts whose expiration passed when it starts after the copy
fresh; printf '%s\n' "$R/var/lib/asterisk/astdb.sqlite3" > "$STUB/purge-registrar"; run "$EXP"
check "expired /registrar/ contacts dropped by Asterisk are not a verify failure (rc=$rc)" "[ $rc = 0 ] && echo \"\$out\" | grep -q 'astdb: 3 keys, manifest 4 (3 without the /registrar/ contacts'"
check "every other astdb key is still verified" "[ \"\$(sqlite3 '$R/var/lib/asterisk/astdb.sqlite3' \"select count(*) from astdb where key not like '/registrar/%'\")\" = 3 ]"
fresh; printf '%s\n/CF/100\n' "$R/var/lib/asterisk/astdb.sqlite3" > "$STUB/purge-registrar"; run "$EXP"
check "a lost key outside /registrar/ still fails verify (rc=$rc)" "[ $rc = 1 ] && echo \"\$out\" | grep -qP '^STEP\\tverify\\tfailed.*astdb'"

echo "# injected failure at each step, then a new run finishes"
for st in restore-point mariadb names schema sqlite files mail dialplan firewall services verify; do
    fresh; TLANIA_IMPORT_FAIL_AT=$st run "$EXP"; rc1=$rc; out1=$out
    st1=$(stepstatus 2> /dev/null)
    run "$EXP"
    check "fail at $st: exit 1 with a STEP failed line, state '$st=failed', the next run finishes" "[ $rc1 = 1 ] && echo \"\$out1\" | grep -qP '^STEP\\t$st\\tfailed' && echo '$st1' | grep -qw '$st=failed' && [ $rc = 0 ] && [ \"\$(stepstatus)\" = '$alldone' ] && [ \"\$(q 'SELECT COUNT(*) FROM asterisk.tlaniapbx_settings')\" = 5 ]"
done
fresh; TLANIA_IMPORT_FAIL_AT=sqlite run "$EXP"; run --rollback
check "fail at sqlite then --rollback: databases back to the new system" "[ $rc = 0 ] && [ \"\$(q 'SELECT COUNT(*) FROM asterisk.users')\" = 0 ] && [ \"\$(sqlite3 '$R/var/www/db/settings.db' 'select key from settings')\" = tlania_version_release ]"
check "fail at sqlite then --rollback: the kept copy of the export is removed" "[ ! -e '$R/var/lib/tlania/import/export-copy' ]"

echo "# a resumed import and a dry run reuse the checked copy of a failed import (T15.2b)"
COPY=$R/var/lib/tlania/import/export-copy
fresh; mkx; TLANIA_IMPORT_FAIL_AT=sqlite run "$scratch/bad"; rc1=$rc
check "a failed import keeps its checked copy, root-only (rc=$rc1)" "[ $rc1 = 1 ] && [ -f '$COPY/SHA256SUMS' ] && [ \"\$(stat -c %a '$COPY')\" = 700 ] && [ -z \"\$(ls -A '$R/var/tmp/tlania-import' 2> /dev/null)\" ]"
rm -rf "$scratch/bad"; mkdir "$scratch/bad"
run --dry-run "$scratch/bad"
check "--dry-run after the failure uses the kept copy (the export directory is now empty: never copied again)" "[ $rc = 0 ] && echo \"\$out\" | grep -q 'using the checked copy of the recorded import' && [ -d '$COPY' ]"
run "$scratch/bad"
check "the resumed import uses the kept copy, finishes and drops it" "[ $rc = 0 ] && echo \"\$out\" | grep -q 'using the checked copy' && [ \"\$(stepstatus)\" = '$alldone' ] && [ ! -e '$COPY' ]"
fresh; mkx; TLANIA_IMPORT_FAIL_AT=sqlite run "$scratch/bad"; echo tampered > "$COPY/SHA256SUMS"; run "$scratch/bad"
check "a kept copy whose SHA256SUMS changed is not used: the export is copied and checked again" "[ $rc = 0 ] && ! echo \"\$out\" | grep -q 'using the checked copy' && [ \"\$(stepstatus)\" = '$alldone' ]"
fresh; mkx; TLANIA_IMPORT_FAIL_AT=sqlite run "$scratch/bad"; cp -a "$scratch/bad" "$scratch/bad2"; run --dry-run "$scratch/bad2"
check "another export path does not use the kept copy" "! echo \"\$out\" | grep -q 'using the checked copy'"
rm -rf "$scratch/bad2"

echo "# options"
fresh; run --keep-admin-password "$EXP"
check "--keep-admin-password keeps the admin of this system" "[ $rc = 0 ] && [ \"\$(sqlite3 '$R/var/www/db/acl.db' \"select md5_password from acl_user where name = 'admin'\")\" = \"\$(printf %s target-admin-pass | md5sum | cut -c1-32)\" ] && [ \"\$(sqlite3 '$R/var/www/db/acl.db' \"select count(*) from acl_user where name = 'operator'\")\" = 1 ]"
fresh; export SSH_CONNECTION='203.0.113.5 50000 192.0.2.10 2222'; run "$EXP"; unset SSH_CONNECTION
check "an SSH connection the imported rules would cut: the firewall is not applied, the import finishes" "[ $rc = 0 ] && ! grep -qx 'fwconfig --load' '$STUB/argv.log' && grep -q 'firewall NOT applied: a REJECT rule matches tcp/2222 before any ACCEPT' '$R/var/log/tlania/import.log'"
fresh; export SSH_CONNECTION='203.0.113.5 50000 192.0.2.10 22'; run "$EXP"; unset SSH_CONNECTION
check "an SSH connection the imported rules admit: the firewall is applied" "[ $rc = 0 ] && grep -qx 'fwconfig --load' '$STUB/argv.log'"
if [ -n "$GPG" ] && [ -n "${ENC:-}" ]; then
    fresh; run --passphrase-file "$scratch/pass" "$ENC"
    check "an encrypted export imports; nothing decrypted is left under /var/tmp" "[ $rc = 0 ] && [ \"\$(stepstatus)\" = '$alldone' ] && [ -z \"\$(ls -A '$R/var/tmp/tlania-import' 2> /dev/null)\" ]"
fi

echo "# hostile exports (T18.6 verifier findings)"
fixsha() { # rel: its sha256/bytes in the manifest of the bad export, then SHA256SUMS
    php -r '$f = $argv[1]; $d = dirname($f); $rel = $argv[2]; $m = json_decode(file_get_contents($f), TRUE);
        $h = hash_file("sha256", "$d/$rel"); $b = filesize("$d/$rel");
        foreach ($m["sqlite"] as $k => $x) if ($x["file"] === $rel) { $m["sqlite"][$k]["sha256"] = $h; $m["sqlite"][$k]["bytes"] = $b; }
        foreach ($m["mariadb"]["databases"] as $k => $x) if ($x["file"] === $rel) { $m["mariadb"]["databases"][$k]["sha256"] = $h; $m["mariadb"]["databases"][$k]["bytes"] = $b; }
        foreach ($m["reports"] as $k => $x) if ($x["file"] === $rel) $m["reports"][$k]["sha256"] = $h;
        file_put_contents($f, json_encode($m, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");' "$scratch/bad/manifest.json" "$1"
    resum
}
MARK=$scratch/pwned-by-dump
# F1: a mysql client command in a dump (the shell escape \!) never runs
fresh; dbb=$(dbsnap); rm -f "$MARK"; mkx
{ printf '\\! touch %s\n' "$MARK"; cat "$EXP/mariadb/asteriskcdrdb.sql"; } > "$scratch/bad/mariadb/asteriskcdrdb.sql"; fixsha mariadb/asteriskcdrdb.sql
run --dry-run "$scratch/bad"; rc1=$rc; out1=$out; run "$scratch/bad"
check "F1: a dump line starting with a client command (\\!) is refused by the export check, dry run and import, and never runs" "[ $rc1 = 1 ] && echo \"\$out1\" | grep -q 'client command' && refused 'mariadb/asteriskcdrdb.sql line 1 starts with the client command' && [ ! -e '$MARK' ]"
fresh; rm -f "$MARK"; mkx
# without the "enable the sandbox mode" line of a recent mariadb-dump (an EL7/EL8 dump has none)
{ grep -v 'enable the sandbox mode' "$EXP/mariadb/asteriskcdrdb.sql"; printf 'SELECT 1; \\! touch %s\n' "$MARK"; } > "$scratch/bad/mariadb/asteriskcdrdb.sql"; fixsha mariadb/asteriskcdrdb.sql
run "$scratch/bad"
check "F1: a client command inside a dump line: the client runs with --sandbox, the mariadb step fails and nothing runs" "[ $rc = 1 ] && echo \"\$out\" | grep -qP '^STEP\\tmariadb\\tfailed' && [ ! -e '$MARK' ]"
# F2: the import reads only its own root-only copy of the export
echo 'TOP-SECRET-line' > "$scratch/secret.txt"
fresh; mkx; printf "rm -f '%s'; ln -s '%s' '%s'\n" "$scratch/bad/sqlite/settings.db" "$scratch/secret.txt" "$scratch/bad/sqlite/settings.db" > "$STUB/swap.sh"
run "$scratch/bad"
check "F2: a member swapped for a symbolic link after the export check: the import uses its own copy (rc=$rc)" "[ $rc = 0 ] && [ ! -e '$STUB/swap.sh' ] && [ -L '$scratch/bad/sqlite/settings.db' ] && ! grep -q TOP-SECRET '$R/var/www/db/settings.db' && [ \"\$(sqlite3 '$R/var/www/db/settings.db' \"select value from settings where key = 'language'\")\" = es ]"
fresh; dbb=$(dbsnap); mkx; chmod go+w "$scratch/bad/sqlite"; run "$scratch/bad"
check "F2: an export directory with a subdirectory writable by others is refused" "refused 'writable by group or others: sqlite'"
# F3: decryption stops at the size the free space allows
if [ -n "$GPG" ]; then
    mkdir -p "$scratch/bomb" "$scratch/gh"; chmod 700 "$scratch/gh"
    head -c 64M /dev/zero | gpg --homedir "$scratch/gh" --batch --quiet --pinentry-mode loopback --passphrase-file "$scratch/pass" -z 9 --symmetric -o "$scratch/bomb/tlania-export-bomb.tar.gpg" 2> /dev/null
    # the limit is 0.45 x the free space (9000000 bytes for 20000000): the refusal names where
    # the decryption stopped, and nothing is left behind (deterministic, no sampling of du)
    fresh; export TLANIA_IMPORT_FREE_BYTES=20000000
    run --dry-run --passphrase-file "$scratch/pass" "$scratch/bomb/tlania-export-bomb.tar.gpg"
    unset TLANIA_IMPORT_FREE_BYTES
    check "F3: a decompression bomb (64 MiB) is stopped after 9000000 bytes (0.45 x the free space), refused, nothing left" "[ $rc = 1 ] && echo \"\$out\" | grep -q 'larger than the free space allows (stopped after 9000000 bytes)' && [ -z \"\$(ls -A '$R/var/tmp/tlania-import' 2> /dev/null)\" ]"
fi
# F4: the previous state of Asterisk survives a kill right after it is stopped
fresh; touch "$STUB/killonstop"; run "$EXP"; rc1=$rc; run "$EXP"
check "F4: killed right after Asterisk is stopped, the resumed import starts it again (rc $rc1 then $rc)" "[ $rc1 != 0 ] && [ $rc = 0 ] && [ -e '$STUB/up-asterisk.service' ] && grep -qP '^asterisk\\tactive$' '$R/var/lib/tlania/import/restore-point/units.tsv'"
# F5: control characters of the export never reach the terminal or the report
fresh; mkx; printf 'eth9 PWNED-TITLE\033]0;x\007\033[2J\n' >> "$scratch/bad/report/network.txt"; fixsha report/network.txt
php -r '$f = $argv[1]; $m = json_decode(file_get_contents($f), TRUE); $m["warnings"][0]["text"] .= "\033[31m"; file_put_contents($f, json_encode($m, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");' "$scratch/bad/manifest.json"; resum
run --dry-run "$scratch/bad"; rc1=$rc; esc1=$(printf '%s' "$out" | grep -c $'\033'); run "$scratch/bad"; esc2=$(printf '%s' "$out" | grep -c $'\033')
rep=$(ls "$R"/var/lib/tlania/import/report/import-*.txt 2> /dev/null | head -1)
check "F5: no control character of the report files or the manifest printed, logged or written to the report" "[ $rc1 = 0 ] && [ $esc1 = 0 ] && [ $rc = 0 ] && [ $esc2 = 0 ] && grep -q 'PWNED-TITLE' '$rep' && ! grep -q \$'\\033' '$rep' '$R/var/log/tlania/import.log'"
# M1 (phase-18 verifier): an SQLite file that lost a table or rows of the manifest fails verify
fresh; mkx; : > "$scratch/bad/sqlite/acl.db"; fixsha sqlite/acl.db; run "$scratch/bad"
check "M1: a 0-byte acl.db (sums fixed) fails verify, exit 1 (rc=$rc)" "[ $rc = 1 ] && echo \"\$out\" | grep -qP '^STEP\\tverify\\tfailed' && echo \"\$out\" | grep -q 'acl_user missing'"
fresh; mkx; sqlite3 "$scratch/bad/sqlite/acl.db" 'DROP TABLE acl_user'; fixsha sqlite/acl.db; run "$scratch/bad"
check "M1: an acl.db without acl_user (sums fixed) fails verify, exit 1 (rc=$rc)" "[ $rc = 1 ] && echo \"\$out\" | grep -qP '^STEP\\tverify\\tfailed' && echo \"\$out\" | grep -q 'acl_user missing'"
fresh; mkx; sqlite3 "$scratch/bad/sqlite/acl.db" 'DELETE FROM acl_user'; fixsha sqlite/acl.db; run "$scratch/bad"
check "M1: an acl.db whose acl_user is emptied (sums fixed) fails verify, exit 1 (rc=$rc)" "[ $rc = 1 ] && echo \"\$out\" | grep -qP '^STEP\\tverify\\tfailed' && echo \"\$out\" | grep -q 'acl_user emptied'"
fresh; mkx; sqlite3 "$scratch/bad/sqlite/settings.db" 'DELETE FROM settings'; fixsha sqlite/settings.db; run "$scratch/bad"
check "M1: a settings.db (not touched by the menu merge) with fewer rows than the manifest fails verify, exit 1 (rc=$rc)" "[ $rc = 1 ] && echo \"\$out\" | grep -qP '^STEP\\tverify\\tfailed' && echo \"\$out\" | grep -q 'sqlite settings.db'"

echo "# path map seam"
pm=${TLANIA_PATH_MAP:-$ws/tlania-distro/docs/migration/path-map.tsv}
if [ -f "$pm" ]; then
    check "the installed path map equals the contract path-map.tsv" "cmp -s '$pm' '$repo/additionals/usr/share/tlania/import/path-map.tsv'"
else
    echo "SKIP: path-map.tsv not found ($pm)"
fi
# T18.5 D6: the members of /srv/tftp are written as asterisk (the endpointconfig2 postinst copies
# the phone files as user.php, the endpoint configurator writes as asterisk, tlania-import as the
# writer of that asterisk-writable directory); the directory itself is root:asterisk 0775 (tmpfiles.d)
check "path map: tftp-root members owned asterisk:asterisk, as written on the target" "awk -F'\\t' '\$1 == \"tftp-root\" { print \$8 }' '$repo/additionals/usr/share/tlania/import/path-map.tsv' | grep -qx 'asterisk:asterisk'"
check "the export validator agrees with tests/tlania_export_test.sh --validate on the test export" "bash '$here/tests/tlania_export_test.sh' --validate '$EXP' '$repo/additionals/usr/share/tlania/import/path-map.tsv' > /dev/null"
exit $fail
