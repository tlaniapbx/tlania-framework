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
# shellcheck disable=SC2015,SC2016,SC2034,SC2317,SC2012,SC2030,SC2031,SC2094  # las cadenas de check se evalúan más tarde; el código PHP es texto literal; el PATH del subshell es local a propósito; SHA256SUMS se excluye de su propia entrada
# tlania-import sobre una raíz falsa.
#
#   tests/tlania_import_test.sh [repo]
#
# Cada caso parte de una raíz de destino falsa nueva (TLANIA_IMPORT_ROOT) y de un conjunto nuevo de
# bases de datos sintéticas de un "Tlania nuevo" (tests/fixtures/import/target.sql) en un MariaDB
# privado que este script arranca como usuario normal (socket en el directorio temporal, sin red). Las
# exportaciones las escribe el tlania-export real de este repositorio a partir de sus propios
# fixtures sintéticos (tests/fixtures/export/, más tests/fixtures/import/source-extra.sql y un archivo de jail),
# con el cliente y el volcador reales de MariaDB. systemctl, runuser, setsid, dpkg-query, saslpasswd2,
# fwconfig, fb_client, tlania-module-sync, install_amp, retrieve_conf, asterisk, rpm, df y nft
# son stubs que registran su argv; sqlite3, tar, gpg, python3 y PHP son los reales.
# Requiere: php (pdo_mysql, pdo_sqlite), sqlite3, tar, mariadbd + mariadb-install-db (SKIP sin
# ellos), los clones hermanos ../tlania-system (backupengine) y ../tlania-config_helpers
# (capa de plataforma), o TLANIA_BACKUPENGINE / TLANIA_PLATFORM_CLASS / TLANIA_PLATFORM_FILE.
# Opcional: gpg (caso de exportación cifrada), python3 con dbm.gnu (caso de conversión de sasldb),
# ../tlania-distro/docs/migration/path-map.tsv (enlace con el contrato).
# Se ejecuta como usuario normal; el estado temporal vive en mktemp -d y se elimina al salir.
set -u
LC_ALL=C; export LC_ALL
# la raíz falsa se crea como la tiene un sistema real (umask de root): el directorio de trabajo bajo
# /var/tmp necesita ancestros que nadie más pueda escribir (be_work_base), sea cual sea la umask de quien llama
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
check() { # etiqueta comando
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
PYBDB=0; command -v python3 > /dev/null && python3 -I -c 'import dbm.ndbm, sys; sys.exit(dbm.ndbm.library != "Berkeley DB")' 2> /dev/null && PYBDB=1
GPG=$(command -v gpg || true)

scratch=$(mktemp -d)
cleanup() {
    [ -z "${LIVE_PID:-}" ] || { kill "$LIVE_PID" 2> /dev/null; wait "$LIVE_PID" 2> /dev/null; }
    chmod -R u+rwx "$scratch" 2> /dev/null; rm -rf "$scratch"
}
trap cleanup EXIT
PW='te"st\pw#1'            # contraseña sintética de root de MariaDB (comilla, barra invertida, '#')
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
dbsnap() { # suma de verificación de cada base de datos que no es del sistema (estructura y filas)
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
# swap.sh (se ejecuta una vez, en la primera llamada a systemctl: después de la comprobación de la exportación) y killonstop (kill -9 de
# la importación justo después de detener Asterisk) son sondas de verificación de la robustez de la importación
stub systemctl 'u=${!#}; [ -f "$STUB/swap.sh" ] && { bash "$STUB/swap.sh"; rm -f "$STUB/swap.sh"; }; case "$1" in is-active) [ -e "$STUB/up-$u" ] ;; start|restart) touch "$STUB/up-$u"; [ "$u" = asterisk.service ] && ls -A "$TLANIA_IMPORT_ROOT/var/spool/asterisk/outgoing" > "$STUB/outgoing-at-start" 2> /dev/null; if [ "$u" = asterisk.service ] && [ -f "$STUB/purge-registrar" ]; then q=$(printf "\x27"); sqlite3 "$(sed -n 1p "$STUB/purge-registrar")" "DELETE FROM astdb WHERE key LIKE ${q}/registrar/%${q} OR key = ${q}$(sed -n 2p "$STUB/purge-registrar")${q}"; fi ;; stop) rm -f "$STUB/up-$u"; if [ -f "$STUB/killonstop" ]; then rm -f "$STUB/killonstop"; kill -9 $PPID; fi ;; esac'
stub dpkg-query 'cat "$STUB/dpkg" 2> /dev/null'
stub saslpasswd2 'u=${!#}; pw=$(cat); printf "%s %s\n" "$u" "$(printf %s "$pw" | sha256sum | cut -c1-16)" >> "$STUB/sasl.log"'
stub fwconfig ':'
stub fb_client ':'
# $STUB/acl-delta: tlania-module-sync aplica como dbprocess un delta de acl.db que agrega una columna, y
# falla como el real («duplicate column name») si la base ya la tiene (F-028)
# $STUB/iptables.sql y $STUB/email.sql: lo que hacen los deltas de tlania-security (reglas nuevas) y el
# trabajo de estadísticas de correo (borra las filas viejas) sobre las bases SQLite importadas (F-031)
stub tlania-module-sync 'if [ -f "$STUB/acl-delta" ]; then sqlite3 "$TLANIA_IMPORT_ROOT/var/www/db/acl.db" "ALTER TABLE acl_user ADD COLUMN password_hash varchar(255)" || exit 1; fi; for f in iptables email; do [ -f "$STUB/$f.sql" ] && { sqlite3 "$TLANIA_IMPORT_ROOT/var/www/db/$f.db" < "$STUB/$f.sql" || exit 1; }; done; exit 0'
stub prosodygroup ':'
# install_amp también representa al webmail en ejecución: la recolección de basura de Roundcube borra las
# sesiones caducadas después de la carga; $STUB/rc-users hace que también pierda una fila de usuario
# $STUB/module-table: install_amp crea, como Superfecta, una tabla con DEFAULT CHARSET=utf8mb4 sin COLLATE
# (intercalación por omisión del juego de caracteres, no la de la base importada) y retrieve_conf la une
# con una tabla importada; con intercalaciones distintas falla con «Illegal mix of collations» (F-030)
stub install_amp 'printf "CREATE TABLE IF NOT EXISTS asterisk.tlaniapbx_settings (keyword VARCHAR(50) NOT NULL PRIMARY KEY, value VARCHAR(255));\n" | "$STUB_CLI" --defaults-file="$STUB_CNF"; printf "DELETE FROM roundcubedb.session WHERE changed < \x272026-06-01\x27;\n" | "$STUB_CLI" --defaults-file="$STUB_CNF" 2> /dev/null; [ -f "$STUB/rc-users" ] && printf "DELETE FROM roundcubedb.users;\n" | "$STUB_CLI" --defaults-file="$STUB_CNF"; [ -f "$STUB/schema.sql" ] && "$STUB_CLI" --defaults-file="$STUB_CNF" < "$STUB/schema.sql"; [ -f "$STUB/module-table" ] && printf "CREATE TABLE asterisk.superfecta_to_incoming (extension VARCHAR(20) NOT NULL PRIMARY KEY, superfecta_id INT) DEFAULT CHARSET=utf8mb4;\n" | "$STUB_CLI" --defaults-file="$STUB_CNF"; [ -n "${IPBX_INSTALL_DBPASS:-}" ] && echo "install_amp got a password" >> "$STUB/argv.log"; exit 0'
# retrieve_conf termina con needreload() (need_reload = true), como el real
stub retrieve_conf '[ -f "$STUB/module-table" ] && { printf "SELECT COUNT(*) FROM asterisk.superfecta_to_incoming s JOIN asterisk.users u ON s.extension = u.extension;\n" | "$STUB_CLI" --defaults-file="$STUB_CNF" > /dev/null || exit 1; }; printf "UPDATE asterisk.admin SET value = \x27true\x27 WHERE variable = \x27need_reload\x27;\n" | "$STUB_CLI" --defaults-file="$STUB_CNF"'
# backupengine ejecuta "mysql -h localhost DB" para la carga no confiable; la configuración del cliente de Debian
# nombra el socket del sistema, así que el socket del servidor privado se agrega en la línea de comandos
printf '#!/bin/bash\nexec %s --socket="$TLANIA_IMPORT_DB_SOCKET" "$@"\n' "$CLI" > "$bin/mysql"; chmod +x "$bin/mysql"
stub asterisk ':'
# nft: $STUB/nft es el ruleset vivo (salida de "nft list ruleset"); "list table" imprime una tabla de él.
# "-f" rechaza un archivo con expresiones de iptables-nft (xt), como hace el nft real con las reglas
# que agregan docker e iptables-nft (FX-106), y de lo contrario lo conserva en $STUB/nft.loaded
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
# tlania-export de un Issabel EL10 sintético (sus propios fixtures) con el cliente y el volcador reales
make_export() { # directorio-salida [opciones adicionales de tlania-export...]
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
    # meet.db del módulo Meet, retirado de Tlania (EXT-001): la exportación lo informa y no se importa
    sqlite3 "$S/var/www/db/meet.db" "CREATE TABLE emailconfig (id integer primary key, subject varchar(255), content text); INSERT INTO emailconfig VALUES (1, 'Invitation', 'x');"
    sqlite3 "$S/var/www/db/settings.db" "CREATE TABLE settings (key varchar(32), value varchar(32)); INSERT INTO settings VALUES ('issabel_version_release', '5.0.0-19'), ('language', 'es');"
    sqlite3 "$S/var/www/db/email.db" "CREATE TABLE domain (id INTEGER PRIMARY KEY, domain_name varchar(50)); CREATE TABLE accountuser (id INTEGER PRIMARY KEY, id_domain INTEGER, username varchar(50), password varchar(50), quota INTEGER);
        INSERT INTO domain VALUES (1, 'example.test'); INSERT INTO accountuser VALUES (1, 1, 'alice@example.test', '', 50000);
        CREATE TABLE statistics (id integer not null primary key, date datetime, unix_time integer, total integer, type integer);
        INSERT INTO statistics VALUES (1, '2026-11-01 00:00:00', 1793491200, 3, 1), (2, '2026-11-20 00:00:00', 1795132800, 4, 1);"
    sqlite3 "$S/var/www/db/iptables.db" "CREATE TABLE tmp_execute (id integer primary key, exec_in_sys integer, first_time integer); INSERT INTO tmp_execute VALUES (1, 1, 0);
        CREATE TABLE whitelist (ip_address TEXT, note TEXT); CREATE TABLE port (id integer primary key, name varchar(15), protocol varchar(7), details varchar(50), comment varchar(100));
        INSERT INTO port VALUES (5, 'SSH', 'TCP', '22', '22'), (9, 'ALT', 'TCP', '2222', '2222');
        CREATE TABLE filter (id integer primary key, traffic varchar(15), eth_in varchar(15), eth_out varchar(15), ip_source varchar(50), ip_destiny varchar(50), protocol varchar(10), sport varchar(20), dport varchar(20), icmp_type varchar(50), number_ip varchar(25), target varchar(15), rule_order integer, activated integer, state varchar(50));
        INSERT INTO filter VALUES (1, 'INPUT', 'ANY', '', '0.0.0.0/0', '0.0.0.0/0', 'TCP', 'ANY', '5', '', '', 'ACCEPT', 1, 1, ''), (2, 'INPUT', 'ANY', '', '0.0.0.0/0', '0.0.0.0/0', 'ALL', '', '', '', '', 'REJECT', 2, 1, '');"
    sqlite3 "$S/var/lib/asterisk/astdb.sqlite3" "CREATE TABLE astdb (key varchar(256), value varchar(256), PRIMARY KEY (key)); INSERT INTO astdb VALUES ('/AMPUSER/100/cidname', 'Test One'), ('/DND/100', 'YES'), ('/CF/100', '200'), ('/registrar/contact/100;@0a1b', '{\"expiration_time\":\"1795400000\"}');${ASTDB_EXTRA:-}"
    if [ "${SASLDB_JUNK:-0}" = 1 ]; then
        # un sasldb que no es GNU dbm ni Berkeley DB: no se puede adaptar (se rechaza ese elemento)
        printf 'not a sasl database, synthetic\n' > "$S/etc/sasl2/sasldb2"
    elif [ "${SASLDB_BDB:-0}" = 1 ]; then
        # sasldb2 de EL7/EL8: Berkeley DB (hash) sin la extensión .db que dbm.ndbm agrega al abrir (F-029)
        rm -f "$S/etc/sasl2/sasldb2"
        MAILPW=$MAILPW python3 -I -c 'import dbm.ndbm, os, sys
d = dbm.ndbm.open(sys.argv[1], "c")
d[b"alice@example.test\0example.test\0userPassword"] = os.environ["MAILPW"].encode()
d.close()' "$S/etc/sasl2/sasldb2"
        mv "$S/etc/sasl2/sasldb2.db" "$S/etc/sasl2/sasldb2"
    elif [ "$PYGDBM" = 1 ]; then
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
fresh() { # un Tlania nuevo: raíz falsa, bases de datos, estado de los stubs
    R=$scratch/root
    chmod -R u+rwx "$R" 2> /dev/null; rm -rf "$R" "$STUB" "$scratch/run"; mkdir -p "$STUB" "$scratch/run"
    mkdir -p "$R"/etc/asterisk "$R"/var/www/db "$R"/var/lib/asterisk/{sounds/custom,moh,agi-bin,bin} "$R"/var/spool/asterisk/{voicemail,monitor} \
        "$R"/srv/tftp "$R"/etc/ssl/tlania "$R"/etc/postfix "$R"/var/spool/cyrus/mail "$R"/var/lib/cyrus "$R"/var/tmp "$R"/var/lib/tlania \
        "$R"/var/log "$R"/etc/fail2ban/jail.d "$R"/usr/share/tlania/module_installer/tlania-framework "$R"/var/lib/tlania-firstboot \
        "$R"/var/www/html/admin/modules/{core,fax,callrecording}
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
        TLANIA_IMPORT_PLATFORM_FILE=$PFILE TLANIA_IMPORT_DB_SOCKET=$SOCK TLANIA_IMPORT_RUN_DIR=$scratch/run PATH=$bin:$BASEPATH
    unset TLANIA_IMPORT_FAIL_AT TLANIA_IMPORT_FREE_BYTES SSH_CONNECTION
}
run() { out=$("$tool" "$@" 2>&1); rc=$?; }
snapshot() { (cd "$R" && find . \( -type d -printf '%p %y %m %l\n' \) -o -printf '%p %y %m %s %l\n' | sort; find . -type f -print0 | sort -z | xargs -0 -r sha256sum) }
# la raíz falsa sin los registros propios de la importación (estado, punto de restauración, informe, registro)
snapshot_data() { snapshot | grep -v -e ' \./var/lib/tlania/import' -e '^\./var/lib/tlania/import' -e 'var/log/tlania' -e '\./var/tmp/tlania-import' -e '^\./var/log '; }
stepstatus() { php -r '$s = json_decode(file_get_contents($argv[1]), true); $o = array(); foreach ($s["steps"] as $k => $v) $o[] = "$k=".$v["status"]; echo implode(" ", $o);' "$R/var/lib/tlania/import/state"; }
q() { db -e "$1"; }
alldone='restore-point=done mariadb=done names=done sqlite=done schema=done files=done mail=done dialplan=done firewall=done services=done verify=done'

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
run --help; check "trunks disabled: --help says the imported trunks are left disabled" "[ $rc = 0 ] && echo \"\$out\" | grep -qF 'PBX › Troncales'"
run --help; check "--help exits 0 and documents the exit codes and steps" "[ $rc = 0 ] && echo \"\$out\" | grep -q '^ *2 ' && echo \"\$out\" | grep -q 'restore-point' && echo \"\$out\" | grep -q -- '--keep-admin-password'"
help_steps=$(echo "$out" | sed -n '/^Steps, in order:/,/^Asterisk is stopped/p' | tr '\n' ' ' | grep -oE '(restore-point|mariadb|names|schema|sqlite|files|mail|dialplan|firewall|services|verify)( \(|,)' | tr -d ' (,' | tr '\n' ' ' | sed 's/ $//')
check "--help lists the steps in the order they run" "[ \"$help_steps\" = 'restore-point mariadb names sqlite schema files mail dialplan firewall services verify' ]"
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
check "absent modules: --dry-run lists the source modules this Tlania does not ship (tts) as not importable, never the shipped ones (core)" "echo \"\$out\" | grep -qP '^MODULE\ttts\tnot-importable\t' && ! echo \"\$out\" | grep -qP '^MODULE\tcore\t' && echo \"\$out\" | grep -q '^  tts: not importable'"
check "trunks disabled: --dry-run says the imported trunks are left disabled" "echo \"\$out\" | grep -q 'trunks: every imported trunk is left disabled'"
check "--dry-run names the actions (load, copy to PATH as OWNER, convert, regenerate, report only)" "echo \"\$out\" | grep -E '^mariadb-asterisk +mariadb +[0-9]+ +load' > /dev/null && echo \"\$out\" | grep -E '^asterisk-voicemail +files .*copy to /var/spool/asterisk/voicemail as asterisk:asterisk 0775/0664' > /dev/null && echo \"\$out\" | grep -E '^tftp-root .*copy to /srv/tftp' > /dev/null && echo \"\$out\" | grep -E '^mail-sasldb +mail .*convert' > /dev/null && echo \"\$out\" | grep -E '^tlania-conf .*regenerate' > /dev/null && echo \"\$out\" | grep -E '^gui-modules-extra .*report only' > /dev/null"
check "--dry-run repeats the warnings of the export and lists the name statements" "echo \"\$out\" | grep -q 'inconsistent_snapshot mariadb-asterisk' && echo \"\$out\" | grep -q 'secrets_in_clear' && echo \"\$out\" | grep -qE '^ +M1[[:space:]]'"
check "--dry-run prints the network identity and cron jobs as reported, never applied" "echo \"\$out\" | grep -q 'network identity of the source (reported, not applied)' && echo \"\$out\" | grep -q '192.0.2.10'"
check "--dry-run: preconditions met" "echo \"\$out\" | grep -q 'preconditions: all met'"
analysis() { echo "$out" | awk -F'\t' -v i="$1" '$1 == "ANALYSIS" && $2 == i { print $3 "|" $4 }'; }
check "--dry-run analyses each item: imported as is, adapted (how) or rejected (why)" "analysis asterisk-voicemail | grep -q '^imported|' && analysis mariadb-asterisk | grep -q '^adapted|.*name statements' && analysis tftp-root | grep -q '^adapted|.*/tftpboot.*/srv/tftp' && analysis gui-modules-extra | grep -q '^rejected|' && [ \"\$(echo \"\$out\" | grep -cP '^ANALYSIS\t')\" = \"\$(echo \"\$out\" | grep -cP '^ITEM\t')\" ]"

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
check "SIS-037: the own DEFINER views of asterisk and asteriskcdrdb are kept and answer" "[ \"\$(q \"SELECT GROUP_CONCAT(CONCAT(table_schema, '.', table_name) ORDER BY 1) FROM information_schema.views WHERE table_schema IN ('asterisk', 'asteriskcdrdb')\")\" = 'asterisk.v_users,asteriskcdrdb.v_answered' ] && [ \"\$(q 'SELECT COUNT(*) FROM asteriskcdrdb.v_answered')\" = 4 ] && [ \"\$(q 'SELECT COUNT(*) FROM asterisk.v_users')\" = 2 ]"
srcdef=$(grep -ho 'DEFINER=`[^`]*`@`[^`]*`' "$EXP"/mariadb/asterisk*.sql | sed 's/^DEFINER=//; s/`//g' | sort -u)
vdef=$(q "SELECT DISTINCT definer FROM information_schema.views WHERE table_schema IN ('asterisk', 'asteriskcdrdb')")
check "SIS-037: the views load as SQL SECURITY INVOKER and never with the DEFINER of the source ($srcdef)" "[ -n '$srcdef' ] && [ \"\$(q \"SELECT GROUP_CONCAT(DISTINCT security_type) FROM information_schema.views WHERE table_schema IN ('asterisk', 'asteriskcdrdb')\")\" = INVOKER ] && [ -n '$vdef' ] && ! printf '%s\\n' '$vdef' | grep -qxF -f <(printf '%s\\n' '$srcdef')"
check "SIS-037: a view that cannot be created (asterisk.v_cross reads asteriskcdrdb) is a WARN of the report, not a failure" "cat \"$R\"/var/lib/tlania/import/report/import-*.txt | grep -q 'WARN: .*view asterisk.v_cross was not created' && [ \"\$(q \"SELECT COUNT(*) FROM information_schema.views WHERE table_schema = 'asterisk' AND table_name = 'v_cross'\")\" = 0 ]"
check "mariadb: tables and engines kept (MyISAM latin1 not converted)" "[ \"\$(q \"SELECT CONCAT(engine, ' ', table_collation) FROM information_schema.tables WHERE table_schema = 'asterisk' AND table_name = 'fax_details'\")\" = 'MyISAM latin1_swedish_ci' ]"
check "one settings table, tlaniapbx_settings with the 5 imported rows (install_amp ran after the rename)" "[ \"\$(q \"SELECT GROUP_CONCAT(table_name) FROM information_schema.tables WHERE table_schema = 'asterisk' AND table_name LIKE '%pbx_settings'\")\" = tlaniapbx_settings ] && [ \"\$(q 'SELECT COUNT(*) FROM asterisk.tlaniapbx_settings')\" = 5 ] && grep -q '^install_amp --dbuser=root --scripted' '$STUB/argv.log'"
check "rows renamed: notifications module, VIEW keyword" "[ \"\$(q \"SELECT COUNT(*) FROM asterisk.notifications WHERE module = 'tlaniapbx'\")\" = 1 ] && [ \"\$(q \"SELECT COUNT(*) FROM asterisk.tlaniapbx_settings WHERE keyword = 'VIEW_TLANIAPBX'\")\" = 1 ]"
check "the install_amp password reaches it through the environment only" "grep -q 'install_amp got a password' '$STUB/argv.log' && ! grep -F 'install_amp' '$STUB/argv.log' | grep -qF 'pw#1'"
check "schema: module record set from the source version (issabel-framework 5.0.0-19 -> 5.0.0.19), tlania-module-sync run" "[ \"\$(cat '$R/var/lib/tlania/modules/tlania-framework.version')\" = 5.0.0.19 ] && grep -q '^tlania-module-sync' '$STUB/argv.log'"
check "sqlite: copiar files replaced, keys renamed (settings, menu, acl)" "[ \"\$(sqlite3 '$R/var/www/db/settings.db' \"select group_concat(key) from settings order by key\")\" = 'tlania_version_release,language' ] && [ \"\$(sqlite3 '$R/var/www/db/acl.db' \"select count(*) from acl_resource where name = '_tlaniautils'\")\" = 1 ] && [ \"\$(sqlite3 '$R/var/www/db/menu.db' \"select count(*) from menu where id like '%issabel%' or IdParent like '%issabel%'\")\" = 0 ]"
check "EXT-001: meet.db of the retired Meet module is reported, never copied" "[ ! -e '$R/var/www/db/meet.db' ] && echo \"\$full\" | grep -qP '^ITEM\\tsqlite/meet.db\\treport\\t'"
check "sqlite: iptables.db and acl.db imported together, ids kept" "[ \"\$(sqlite3 '$R/var/www/db/acl.db' 'select group_concat(id) from acl_user')\" = '1,2' ] && [ \"\$(sqlite3 '$R/var/www/db/iptables.db' 'select count(*) from filter')\" = 2 ]"
check "sqlite: the source GUI admin hash is imported and still logs in (web_password_hash_test behaviour)" "php -r 'require \"$here/framework/html/libs/paloSantoDB.class.php\"; require \"$here/framework/html/libs/paloSantoACL.class.php\"; \$d = new paloDB(\"sqlite3:///$R/var/www/db/acl.db\"); \$a = new paloACL(\$d); exit(\$a->checkPassword(\"admin\", \"$SRCADMIN\") && !\$a->checkPassword(\"admin\", \"target-admin-pass\") ? 0 : 1);' > /dev/null 2>&1"
check "astdb: the source keys replace the new system's" "[ \"\$(sqlite3 '$R/var/lib/asterisk/astdb.sqlite3' 'select count(*) from astdb')\" = 4 ] && [ \"\$(sqlite3 '$R/var/lib/asterisk/astdb.sqlite3' \"select value from astdb where key = '/CF/100'\")\" = 200 ]"
check "/etc/asterisk: only administrator data files copied; generated ones never" "[ -f '$R/etc/asterisk/extensions_custom.conf' ] && [ -f '$R/etc/asterisk/voicemail.conf' ] && [ ! -e '$R/etc/asterisk/res_fax.conf' ] && [ ! -e '$R/etc/asterisk/cdr_custom.conf' ] && [ ! -e '$R/etc/asterisk/sip.conf' ] && grep -q 'generated by TlaniaPBX' '$R/etc/asterisk/extensions_additional.conf' && [ \"\$(grep -c 'secret' '$R/etc/asterisk/manager.conf')\" = 1 ]"
check "/etc/asterisk: extensions_override_issabelpbx.conf content carried to extensions_override_tlaniapbx.conf" "cmp -s '$R/etc/asterisk/extensions_override_issabelpbx.conf' '$R/etc/asterisk/extensions_override_tlaniapbx.conf'"
check "files: voicemail, monitor, sounds, MOH, AGI and TFTP (/tftpboot -> /srv/tftp) in their Debian paths" "[ -f '$R/var/spool/asterisk/voicemail/default/100/INBOX/msg0000.wav' ] && [ -f '$R/var/spool/asterisk/monitor/rec-20261120-100-101.wav' ] && [ -f '$R/var/lib/asterisk/sounds/custom/welcome.wav' ] && [ -f '$R/var/lib/asterisk/moh/default/tune.wav' ] && [ -f '$R/var/lib/asterisk/agi-bin/custom.agi' ] && [ -f '$R/srv/tftp/SEP000000000001.cnf.xml' ]"
check "files: modes masked by the path map (0664 files in the voicemail tree, no setuid)" "[ -z \"\$(find '$R/var/spool/asterisk/voicemail' -type f -perm /7113)\" ]"
check "files: the content equals the source" "cmp -s '$fx/export/root/var/lib/asterisk/moh/default/tune.wav' '$R/var/lib/asterisk/moh/default/tune.wav'"
check "sqlite: the files holding secrets (acl.db, email.db) are 0640, the others keep the path-map mode 0644" "[ \"\$(stat -c %a '$R/var/www/db/acl.db')\" = 640 ] && [ \"\$(stat -c %a '$R/var/www/db/email.db')\" = 640 ] && [ \"\$(stat -c %a '$R/var/www/db/settings.db')\" = 644 ]"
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
check "F-032: the report says which password the REST API (pbxapi) accepts after the admin password was imported" "grep -q 'pbxapi: /pbxapi/authenticate accepts the user admin with the imported GUI admin password or with the AMI password of this system (amiadminpwd in /etc/tlania.conf)' '$rep'"
check "services: prosodygroup run once as root after the import (Prosody reads acl.db, roster rebuilt)" "[ \"\$(grep -c '^prosodygroup' '$STUB/argv.log')\" = 1 ] && grep -q 'XMPP: Prosody may read the imported acl.db' '$rep'"
check "verify: roundcubedb.session purged by Roundcube (3 -> 1 rows) passes as a session/cache table and is reported" "[ \"\$(q 'SELECT COUNT(*) FROM roundcubedb.session')\" = 1 ] && grep -q 'roundcubedb.session: 1, manifest 3 (session/cache table: Roundcube deletes expired rows)' '$rep' && grep -q 'mariadb roundcubedb: 2 of 2 tables with the manifest row count' '$rep'"
leak=0; for s in "${SECRETS[@]}"; do grep -rqF -- "$s" "$R/var/log/tlania" "$R/var/lib/tlania/import/report" "$R/var/lib/tlania/import/state" && { echo "  secret found: ${s:0:4}..."; leak=1; }; done
check "no seeded secret in the log, the report or the state (passwords, AMI secret, extension secret, mailbox password)" "[ $leak = 0 ]"
leak=0; for s in "${SECRETS[@]}"; do grep -qF -- "$s" "$STUB/argv.log" && leak=1; done
check "no seeded secret in any command line of the stubs" "[ $leak = 0 ]"
check "trunks disabled: every imported trunk disabled as PBX > Trunks does: trunks.disabled on, flags 1 on its peer, user and register rows" "[ \"\$(q \"SELECT GROUP_CONCAT(CONCAT(trunkid, ':', disabled) ORDER BY trunkid) FROM asterisk.trunks\")\" = '1:on,2:on,3:on' ] && [ \"\$(q \"SELECT GROUP_CONCAT(CONCAT(id, ':', keyword, ':', flags) ORDER BY id, keyword) FROM asterisk.sip WHERE id <> '100'\")\" = 'pjsip-1:registration:1,pjsip-1:server:1,pjsip-3:server:1,tr-reg-1:register:1' ] && [ \"\$(q \"SELECT GROUP_CONCAT(CONCAT(id, ':', flags) ORDER BY id) FROM asterisk.iax\")\" = '300:2,tr-peer-2:1,tr-reg-2:1,tr-user-2:1' ]"
check "trunks disabled: the rows of extensions are not touched (sip 100 and iax 300 keep flags 2)" "[ \"\$(q \"SELECT flags FROM asterisk.sip WHERE id = '100'\")\" = 2 ]"
check "trunks disabled: the import summary counts the trunks it disabled" "echo \"\$full\" | grep -qF 'troncales importadas deshabilitadas: 2; habilítelas en PBX › Troncales tras revisarlas'"
check "trunks disabled: --status repeats it" "out=\$('$tool' --status 2>&1) && echo \"\$out\" | grep -qF 'troncales importadas deshabilitadas: 2; habilítelas en PBX › Troncales tras revisarlas'"
check "absent modules: the record of the module this Tlania does not ship (tts) removed, the shipped ones kept" "[ \"\$(q 'SELECT GROUP_CONCAT(modulename ORDER BY id) FROM asterisk.modules')\" = core ] && echo \"\$full\" | grep -qP '^MODULE\ttts\tremoved\t'"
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
# FX-106: el ruleset vivo también contiene las reglas de iptables-nft que agrega docker (expresiones xt que nft -f
# no puede cargar); el punto de restauración conserva solo la tabla inet tlania, y solo esa tabla se vuelve a cargar
nftrs() { # marca de la regla de tlania (vacía: sin tabla tlania)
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
# timeconditions de tlaniaPBX (schedtc.php) pone en cola un archivo de llamada tc-maint a partir del estado importado;
# después de la reversión Asterisk no debe encontrarlo en la cola de salida, y se mueve, no se borra
fresh; mkdir -p "$R/var/spool/asterisk/outgoing"; printf 'Channel: Local/pre@tc-maint\n' > "$R/var/spool/asterisk/outgoing/pre.call"
pre=$(snapshot_data); run "$EXP"
printf 'Channel: Local/1@tc-maint\n' > "$R/var/spool/asterisk/outgoing/tc-maint-imported.call"
touch -d '2001-01-01' "$R/var/spool/asterisk/outgoing/tc-maint-imported.call"   # mtime antigua: archivos de "llamar después" de Asterisk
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
nftold() { # punto de restauración como lo escribían la 5.0.0.45 y la 5.0.0.46: el ruleset completo en nft-ruleset.txt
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

echo "# absent modules: no broken-module notification after the import"
fresh; printf '%s\n' "INSERT INTO asterisk.notifications VALUES ('tlaniapbx', 'modules_broken', 100, 'You have a broken module', 'tts', '', 0, 0, 1700000000);" > "$STUB/schema.sql"; run "$EXP"
check "absent modules: the broken-module notification raised for the removed record is gone (rc=$rc)" "[ $rc = 0 ] && [ \"\$(q \"SELECT COUNT(*) FROM asterisk.notifications WHERE id = 'modules_broken'\")\" = 0 ] && [ \"\$(q \"SELECT COUNT(*) FROM asterisk.notifications WHERE module = 'tlaniapbx'\")\" = 1 ]"
echo "# F-028: the SQLite files of the source are in place before the schema step applies the module deltas"
# un Tlania nuevo ya tiene la columna que agrega el delta; el registro del módulo vuelve a la versión del
# origen y el delta se aplica otra vez: sobre la acl.db del origen, nunca sobre la de la instalación nueva
fresh; sqlite3 "$R/var/www/db/acl.db" "ALTER TABLE acl_user ADD COLUMN password_hash varchar(255)"; touch "$STUB/acl-delta"; run "$EXP"
check "F-028: the import of a source without the column finishes (rc=$rc: $(echo "$out" | grep -m1 -P '^STEP\t\S+\tfailed' | tr '\t' ' '))" "[ $rc = 0 ] && [ \"\$(stepstatus)\" = '$alldone' ]"
check "F-028: the source acl.db is imported and has the column added by the module delta" "[ \"\$(sqlite3 '$R/var/www/db/acl.db' 'select group_concat(id) from acl_user')\" = '1,2' ] && sqlite3 '$R/var/www/db/acl.db' 'select password_hash from acl_user' > /dev/null 2>&1"

echo "# an item that cannot be adapted is rejected and the rest is imported"
SASLDB_JUNK=1 make_export "$scratch/junkexp"
fresh; run --dry-run "$scratch/junkexp"
check "dry run: the unreadable sasldb is rejected with its reason, the preconditions are met" "[ $rc = 0 ] && echo \"\$out\" | grep -qP '^ANALYSIS\tmail-sasldb\trejected\t.*neither GNU dbm nor Berkeley DB' && echo \"\$out\" | grep -q 'preconditions: all met'"
fresh; run "$scratch/junkexp"
rep=$(ls "$R"/var/lib/tlania/import/report/import-*.txt 2> /dev/null | head -1)
check "the import finishes without the rejected sasldb (rc=$rc: $(echo "$out" | grep -m1 -P '^STEP\t\S+\tfailed' | tr '\t' ' '))" "[ $rc = 0 ] && [ \"\$(stepstatus)\" = '$alldone' ] && [ ! -s '$STUB/sasl.log' ] && [ \"\$(q 'SELECT COUNT(*) FROM asterisk.users')\" = 2 ]"
check "the report and the output list the rejected item with its reason" "grep -q 'mail-sasldb: rejected: .*neither GNU dbm nor Berkeley DB' '$rep' && echo \"\$out\" | grep -qP '^ANALYSIS\tmail-sasldb\trejected\t'"

echo "# an essential item that cannot be adapted stops the import before any change"
# la misma exportación declarada de Issabel 4 (el7): su base asterisk no se puede adaptar
rm -rf "$scratch/el7exp"; cp -a "$EXP" "$scratch/el7exp"; chmod -R u+w "$scratch/el7exp"
php -r 'require $argv[2]; $map = tlania_path_map_read($argv[3]); $f = $argv[1]."/manifest.json"; $m = json_decode(file_get_contents($f), true);
    $m["source"]["family"] = "el7"; foreach ($m["files"] as $k => $x) $m["files"][$k]["source_path"] = $map[$x["item"]]["src"]["el7"];
    file_put_contents($f, json_encode($m, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");' "$scratch/el7exp" "$repo/additionals/usr/share/tlania/import/export-validator.php" "$repo/additionals/usr/share/tlania/import/path-map.tsv"
(cd "$scratch/el7exp" && find . -type f ! -name SHA256SUMS -printf '%P\0' | sort -z | xargs -0 sha256sum > SHA256SUMS)
fresh; pre=$(snapshot_data); dbb=$(dbsnap); run --dry-run "$scratch/el7exp"
check "dry run of an Issabel 4 export: refused, naming the essential item and why (rc=$rc)" "[ $rc = 1 ] && echo \"\$out\" | grep -q 'refused: essential item mariadb-asterisk cannot be adapted: Issabel 4 (el7)' && echo \"\$out\" | grep -qP '^ANALYSIS\tmariadb-asterisk\trejected\t'"
run "$scratch/el7exp"
check "the import of an Issabel 4 export stops before any change: no state, databases and files unchanged (rc=$rc)" "[ $rc = 1 ] && echo \"\$out\" | grep -q 'essential item mariadb-asterisk cannot be adapted' && [ ! -e '$R/var/lib/tlania/import/state' ] && [ \"\$(dbsnap)\" = '$dbb' ] && [ \"\$(snapshot_data)\" = \"\$pre\" ]"

echo "# F-029: a Berkeley DB sasldb without the .db suffix (EL7/EL8) is read"
if [ "$PYBDB" = 1 ]; then
    SASLDB_BDB=1 make_export "$scratch/bdbexp"
    fresh; run "$scratch/bdbexp"
    check "F-029: the import of a Berkeley DB sasldb2 finishes (rc=$rc: $(echo "$out" | grep -m1 -P '^STEP\t\S+\tfailed' | tr '\t' ' '))" "[ $rc = 0 ] && [ \"\$(stepstatus)\" = '$alldone' ]"
    check "F-029: its account recreated with saslpasswd2" "[ \"\$(cut -d' ' -f1 '$STUB/sasl.log')\" = alice@example.test ] && [ \"\$(cut -d' ' -f2 '$STUB/sasl.log')\" = \"\$(printf %s '$MAILPW' | sha256sum | cut -c1-16)\" ]"
else
    echo "SKIP: python3 dbm.ndbm over Berkeley DB not available (Berkeley DB sasldb case)"
fi

echo "# F-030: a table created by a module during the import takes the collation of its database"
fresh; touch "$STUB/module-table"; run "$EXP"
dbcoll=$(q "SELECT default_collation_name FROM information_schema.schemata WHERE schema_name = 'asterisk'")
check "F-030: the import finishes and retrieve_conf joins the new table with an imported one (rc=$rc: $(echo "$out" | grep -m1 -P '^STEP\t\S+\tfailed' | tr '\t' ' '))" "[ $rc = 0 ] && [ \"\$(stepstatus)\" = '$alldone' ]"
check "F-030: the new table converted to the collation of asterisk ($dbcoll) and reported" "[ \"\$(q \"SELECT table_collation FROM information_schema.tables WHERE table_schema = 'asterisk' AND table_name = 'superfecta_to_incoming'\")\" = '$dbcoll' ] && grep -q 'asterisk.superfecta_to_incoming: created during the import with utf8mb4_.*, converted to $dbcoll' '$R/var/log/tlania/import.log'"
check "F-030: the imported tables keep their collation (users utf8mb4_unicode_ci, MyISAM fax_details latin1_swedish_ci)" "[ \"\$(q \"SELECT GROUP_CONCAT(table_collation ORDER BY table_name) FROM information_schema.tables WHERE table_schema = 'asterisk' AND table_name IN ('fax_details', 'users')\")\" = 'latin1_swedish_ci,utf8mb4_unicode_ci' ]"
check "F-030: the imported settings table keeps its collation after its rename (tlaniapbx_settings utf8mb4_general_ci)" "[ \"\$(q \"SELECT table_collation FROM information_schema.tables WHERE table_schema = 'asterisk' AND table_name = 'tlaniapbx_settings'\")\" = 'utf8mb4_general_ci' ]"

echo "# F-031: verify warns about the known changes of the modules and still fails on any other loss"
# $STUB/schema.sql: install_amp como los install.php de fax, cidlookup y superfecta y el registro de módulos
migrations() {
    printf '%s\n' "USE asterisk;" "DELETE FROM asterisk.globals WHERE variable IN ('FAX_RX', 'FAX_RX_EMAIL', 'FAX_RX_FROM');" \
        "INSERT INTO asterisk.modules VALUES (2, 'fax'), (4, 'callrecording');" \
        "INSERT INTO asterisk.customcontexts_includes_list VALUES ('from-internal-additional', 'app-pbdirectory', 'app pbdirectory', 0, 2);" \
        "DELETE FROM asterisk.cidlookup_incoming WHERE NOT EXISTS (SELECT 1 FROM asterisk.incoming i WHERE i.extension = cidlookup_incoming.extension AND i.cidnum = cidlookup_incoming.cidnum);" \
        "DELETE c1 FROM asterisk.cidlookup_incoming c1 LEFT JOIN asterisk.cidlookup c2 ON c1.cidlookup_id = c2.cidlookup_id WHERE c2.cidlookup_id IS NULL;" > "$STUB/schema.sql"
    printf '%s\n' "INSERT INTO filter VALUES (3, 'INPUT', 'ANY', '', '0.0.0.0/0', '0.0.0.0/0', 'TCP', 'ANY', '9', '', '', 'ACCEPT', 3, 1, '');" > "$STUB/iptables.sql"
    printf '%s\n' "DELETE FROM statistics WHERE id = 1;" > "$STUB/email.sql"
}
fresh; migrations; run "$EXP"
rep=$(ls "$R"/var/lib/tlania/import/report/import-*.txt 2> /dev/null | head -1)
check "F-031: module migrations are not a verify failure (rc=$rc: $(echo "$out" | grep -m1 -P '^STEP\t\S+\tfailed' | tr '\t' ' '))" "[ $rc = 0 ] && [ \"\$(stepstatus)\" = '$alldone' ]"
check "F-031: each known change is a WARN line of the report with its reason" "[ -n '$rep' ] && grep -q 'WARN: mariadb asterisk.globals: 1, manifest 4 (fax' '$rep' && grep -q 'asterisk.globals: 1, manifest 4 (.*the 1 rows present after the load (by variable) are all still there' '$rep' && grep -q 'WARN: mariadb asterisk.modules: 3, manifest 2 (' '$rep' && grep -q 'WARN: mariadb asterisk.cidlookup_incoming: 1, manifest 3 (' '$rep' && grep -q 'WARN: sqlite iptables.db filter: 3, manifest 2 (' '$rep' && grep -q 'WARN: sqlite email.db statistics: 1, manifest 2 (' '$rep' && grep -q 'WARN: mariadb asterisk.customcontexts_includes_list: 2, manifest 1 (customcontexts' '$rep'"
check "F-031: the cidlookup row with a lookup source and a route is kept" "[ \"\$(q 'SELECT CONCAT_WS(0x3a, cidlookup_id, extension) FROM asterisk.cidlookup_incoming')\" = '2:5550002000' ]"
fresh; migrations; echo "DELETE FROM asterisk.cidlookup_incoming WHERE cidlookup_id = 2;" >> "$STUB/schema.sql"; run "$EXP"
check "F-031: losing a cidlookup row with a lookup source and a route still fails verify (rc=$rc)" "[ $rc = 1 ] && echo \"\$out\" | grep -qP '^STEP\tverify\tfailed.*mariadb asterisk'"
fresh; migrations; echo "DELETE FROM asterisk.globals WHERE variable = 'RINGTIMER';" >> "$STUB/schema.sql"; run "$EXP"
check "F-031: losing a global that is not a fax setting still fails verify (rc=$rc)" "[ $rc = 1 ] && echo \"\$out\" | grep -qP '^STEP\tverify\tfailed.*mariadb asterisk'"
fresh; migrations; echo "DELETE FROM filter WHERE id = 1;" > "$STUB/iptables.sql"; run "$EXP"
check "F-031: iptables.db losing a rule still fails verify (rc=$rc)" "[ $rc = 1 ] && echo \"\$out\" | grep -qP '^STEP\tverify\tfailed.*iptables.db'"
# las reglas comparan qué filas siguen (por su clave), no cuántas: perder una y ganar otra no se compensa
fresh; migrations; echo "DELETE FROM asterisk.globals WHERE variable = 'RINGTIMER'; INSERT INTO asterisk.globals VALUES ('NEWVAR', 'x');" >> "$STUB/schema.sql"; run "$EXP"
check "F-031: a global lost and another added while the fax ones move still fails verify and names the lost one (rc=$rc)" "[ $rc = 1 ] && echo \"\$out\" | grep -qP '^STEP\tverify\tfailed.*mariadb asterisk' && cat \"$R\"/var/lib/tlania/import/report/import-*.txt | grep -q 'asterisk.globals: 1, manifest 4 (lost since the load: RINGTIMER)'"
fresh; migrations; printf '%s\n' "DELETE FROM filter WHERE id = 1;" "INSERT INTO filter VALUES (3, 'INPUT', 'ANY', '', '0.0.0.0/0', '0.0.0.0/0', 'TCP', 'ANY', '9', '', '', 'ACCEPT', 3, 1, '');" "INSERT INTO filter VALUES (4, 'INPUT', 'ANY', '', '0.0.0.0/0', '0.0.0.0/0', 'TCP', 'ANY', '10', '', '', 'ACCEPT', 4, 1, '');" > "$STUB/iptables.sql"; run "$EXP"
check "F-031: iptables.db losing a rule while gaining two (more rows) still fails verify (rc=$rc)" "[ $rc = 1 ] && echo \"\$out\" | grep -qP '^STEP\tverify\tfailed.*iptables.db'"
fresh; migrations; echo "DELETE FROM asterisk.cidlookup_incoming WHERE cidlookup_id = 2; INSERT INTO asterisk.cidlookup_incoming VALUES (2, '5550001000', '');" >> "$STUB/schema.sql"; run "$EXP"
check "F-031: a cidlookup row with source and route replaced by another still fails verify (rc=$rc)" "[ $rc = 1 ] && echo \"\$out\" | grep -qP '^STEP\tverify\tfailed.*mariadb asterisk'"
# con el mismo número de filas que el manifiesto también se comprueban las claves
fresh; echo "DELETE FROM asterisk.globals WHERE variable = 'RINGTIMER'; INSERT INTO asterisk.globals VALUES ('NEWVAR', 'x');" > "$STUB/schema.sql"; run "$EXP"
check "F-031: a global lost and an unknown one added, with the manifest row count, still fails verify naming the lost one (rc=$rc)" "[ $rc = 1 ] && echo \"\$out\" | grep -qP '^STEP\tverify\tfailed.*mariadb asterisk' && cat \"$R\"/var/lib/tlania/import/report/import-*.txt | grep -q 'asterisk.globals: 4, manifest 4 (lost since the load: RINGTIMER)'"
fresh; printf '%s\n' "DELETE FROM filter WHERE id = 1;" "INSERT INTO filter VALUES (3, 'INPUT', 'ANY', '', '0.0.0.0/0', '0.0.0.0/0', 'TCP', 'ANY', '9', '', '', 'ACCEPT', 3, 1, '');" > "$STUB/iptables.sql"; run "$EXP"
check "F-031: iptables.db losing a rule and gaining one (same count) still fails verify (rc=$rc)" "[ $rc = 1 ] && echo \"\$out\" | grep -qP '^STEP\tverify\tfailed.*iptables.db.*lost since the load: 1'"
# un estado sin las claves de la carga (escrito por una versión anterior): verify no pasa en silencio
dropkept() { php -r '$f = $argv[1]; $s = json_decode(file_get_contents($f), TRUE); unset($s["flags"]["verify_kept"]); file_put_contents($f, json_encode($s, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");' "$R/var/lib/tlania/import/state"; }
fresh; migrations; TLANIA_IMPORT_FAIL_AT=verify run "$EXP"; dropkept; run "$EXP"
check "F-031: a state without the load keys and a changed count fails verify, saying the rows were not checked (rc=$rc)" "[ $rc = 1 ] && echo \"\$out\" | grep -qP '^STEP\tverify\tfailed.*mariadb asterisk' && cat \"$R\"/var/lib/tlania/import/report/import-*.txt | grep -q 'asterisk.globals: 1, manifest 4 (rows not checked by key'"
fresh; TLANIA_IMPORT_FAIL_AT=verify run "$EXP"; dropkept; run "$EXP"
check "F-031: a state without the load keys and equal counts passes with an explicit WARN per table (rc=$rc)" "[ $rc = 0 ] && cat \"$R\"/var/lib/tlania/import/report/import-*.txt | grep -q 'WARN: mariadb asterisk.globals: 4, manifest 4 (rows not checked by key' && cat \"$R\"/var/lib/tlania/import/report/import-*.txt | grep -q 'WARN: sqlite iptables.db filter: 2, manifest 2 (rows not checked by key'"

echo "# verify: only session/cache tables may lose rows"
fresh; touch "$STUB/rc-users"; run "$EXP"
check "a data table that lost rows after the load (roundcubedb.users 1 -> 0) still fails verify (rc=$rc)" "[ $rc = 1 ] && echo \"\$out\" | grep -qP '^STEP\\tverify\\tfailed' && echo \"\$out\" | grep -q 'mariadb roundcubedb.users: 0, manifest 1'"

echo "# verify: registrations that expired between export and import"
# Asterisk descarta los contactos de /registrar/ cuya expiración pasó cuando arranca después de la copia
fresh; printf '%s\n' "$R/var/lib/asterisk/astdb.sqlite3" > "$STUB/purge-registrar"; run "$EXP"
check "expired /registrar/ contacts dropped by Asterisk are not a verify failure (rc=$rc)" "[ $rc = 0 ] && echo \"\$out\" | grep -q 'astdb: 3 keys, manifest 4 (3 without the /registrar/ contacts'"
check "every other astdb key is still verified" "[ \"\$(sqlite3 '$R/var/lib/asterisk/astdb.sqlite3' \"select count(*) from astdb where key not like '/registrar/%'\")\" = 3 ]"
fresh; printf '%s\n/CF/100\n' "$R/var/lib/asterisk/astdb.sqlite3" > "$STUB/purge-registrar"; run "$EXP"
check "a lost key outside /registrar/ still fails verify (rc=$rc)" "[ $rc = 1 ] && echo \"\$out\" | grep -qP '^STEP\\tverify\\tfailed.*astdb'"
# app_queue deletes at startup the persistent members of a queue that no longer exists or has none (seen on a lab VM:
# /Queue/PersistentMembers/300 of an Issabel 5 backup); that key is Asterisk's own, like the /registrar/ contacts
ASTDB_EXTRA=" INSERT INTO astdb VALUES ('/Queue/PersistentMembers/300', 'Local/100@from-queue/n;0;Ext 100;Local/100@from-queue/n;0');" make_export "$scratch/export-q"
fresh; printf '%s\n/Queue/PersistentMembers/300\n' "$R/var/lib/asterisk/astdb.sqlite3" > "$STUB/purge-registrar"; run "$scratch/export-q"
check "queue persistent members dropped by app_queue at startup are not a verify failure (rc=$rc)" "[ $rc = 0 ] && echo \"\$out\" | grep -q 'astdb: 3 keys, manifest 5 (3 without the /registrar/ contacts and /Queue/PersistentMembers/, export 3)'"

echo "# tlaniaPBX started between the load and the rename (its hourly cron, a web page) created tlaniapbx_settings"
# seen on a lab VM: the hourly tlaniaPBX cron ran while asteriskcdrdb was loading and created tlaniapbx_settings with its
# defaults next to the loaded issabelpbx_settings; the rename then failed with "both the old and the new name exist"
fresh; export TLANIA_IMPORT_FAIL_AT=names; run "$EXP"; unset TLANIA_IMPORT_FAIL_AT
q "CREATE TABLE asterisk.tlaniapbx_settings (keyword VARCHAR(50) NOT NULL PRIMARY KEY, value VARCHAR(255)); INSERT INTO asterisk.tlaniapbx_settings VALUES ('AMPDBENGINE', 'mysql'), ('DEFAULT_ONLY', 'x');"
run "$EXP"
check "settings recreated after the load: dropped, the source table renamed in its place, the import finishes (rc=$rc: $(echo "$out" | grep -m1 -P '^STEP\t\S+\tfailed' | tr '\t' ' '))" "[ $rc = 0 ] && [ \"\$(stepstatus)\" = '$alldone' ] && [ \"\$(q 'SELECT COUNT(*) FROM asterisk.tlaniapbx_settings')\" = 5 ] && [ \"\$(q \"SELECT COUNT(*) FROM asterisk.tlaniapbx_settings WHERE keyword = 'DEFAULT_ONLY'\")\" = 0 ] && grep -q 'tlaniapbx_settings created on this system after the load' '$R/var/log/tlania/import.log'"
echo "# injected failure at each step, then a new run finishes"
for st in restore-point mariadb names sqlite schema files mail dialplan firewall services verify; do
    fresh; TLANIA_IMPORT_FAIL_AT=$st run "$EXP"; rc1=$rc; out1=$out
    st1=$(stepstatus 2> /dev/null)
    run "$EXP"
    check "fail at $st: exit 1 with a STEP failed line, state '$st=failed', the next run finishes" "[ $rc1 = 1 ] && echo \"\$out1\" | grep -qP '^STEP\\t$st\\tfailed' && echo '$st1' | grep -qw '$st=failed' && [ $rc = 0 ] && [ \"\$(stepstatus)\" = '$alldone' ] && [ \"\$(q 'SELECT COUNT(*) FROM asterisk.tlaniapbx_settings')\" = 5 ]"
done
# un estado escrito con el orden anterior de los pasos (schema antes de sqlite): reanudarlo cargaría los SQLite
# del origen sobre los deltas que schema ya aplicó; se rechaza con la indicación de revertir
oldorder() { # estado del paso schema, records_written
    php -r '$f = $argv[1]; $s = json_decode(file_get_contents($f), TRUE); $s["steps"]["schema"]["status"] = $argv[2];
        if ($argv[3] === "1") $s["flags"]["records_written"] = TRUE; file_put_contents($f, json_encode($s, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");' \
        "$R/var/lib/tlania/import/state" "$1" "$2"
}
for v in "done 1" "failed 1" "pending 1"; do
    fresh; TLANIA_IMPORT_FAIL_AT=sqlite run "$EXP"; oldorder $v; st0=$(stepstatus); run "$EXP"
    check "old step order (schema ${v% *}, records written, sqlite failed): resuming is refused, nothing runs (rc=$rc)" "[ $rc = 1 ] && echo \"\$out\" | grep -q 'ran the schema step before the sqlite step' && echo \"\$out\" | grep -q 'tlania-import --rollback' && [ \"\$(stepstatus)\" = '$st0' ]"
done
fresh; TLANIA_IMPORT_FAIL_AT=sqlite run "$EXP"; oldorder pending 0; run "$EXP"
check "old step order, failed before schema started: resuming finishes (rc=$rc)" "[ $rc = 0 ] && [ \"\$(stepstatus)\" = '$alldone' ]"
fresh; TLANIA_IMPORT_FAIL_AT=sqlite run "$EXP"; run --rollback
check "fail at sqlite then --rollback: databases back to the new system" "[ $rc = 0 ] && [ \"\$(q 'SELECT COUNT(*) FROM asterisk.users')\" = 0 ] && [ \"\$(sqlite3 '$R/var/www/db/settings.db' 'select key from settings')\" = tlania_version_release ]"
check "fail at sqlite then --rollback: the kept copy of the export is removed" "[ ! -e '$R/var/lib/tlania/import/export-copy' ]"

echo "# a resumed import and a dry run reuse the checked copy of a failed import"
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

echo "# hostile exports"
fixsha() { # ruta-relativa: su sha256 y su tamaño en el manifiesto de la exportación defectuosa, y luego SHA256SUMS
    php -r '$f = $argv[1]; $d = dirname($f); $rel = $argv[2]; $m = json_decode(file_get_contents($f), TRUE);
        $h = hash_file("sha256", "$d/$rel"); $b = filesize("$d/$rel");
        foreach ($m["sqlite"] as $k => $x) if ($x["file"] === $rel) { $m["sqlite"][$k]["sha256"] = $h; $m["sqlite"][$k]["bytes"] = $b; }
        foreach ($m["mariadb"]["databases"] as $k => $x) if ($x["file"] === $rel) { $m["mariadb"]["databases"][$k]["sha256"] = $h; $m["mariadb"]["databases"][$k]["bytes"] = $b; }
        foreach ($m["reports"] as $k => $x) if ($x["file"] === $rel) $m["reports"][$k]["sha256"] = $h;
        file_put_contents($f, json_encode($m, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");' "$scratch/bad/manifest.json" "$1"
    resum
}
MARK=$scratch/pwned-by-dump
# F1: un comando del cliente mysql en un volcado (el escape de shell \!) nunca se ejecuta
fresh; dbb=$(dbsnap); rm -f "$MARK"; mkx
{ printf '\\! touch %s\n' "$MARK"; cat "$EXP/mariadb/asteriskcdrdb.sql"; } > "$scratch/bad/mariadb/asteriskcdrdb.sql"; fixsha mariadb/asteriskcdrdb.sql
run --dry-run "$scratch/bad"; rc1=$rc; out1=$out; run "$scratch/bad"
check "F1: a dump line starting with a client command (\\!) is refused by the export check, dry run and import, and never runs" "[ $rc1 = 1 ] && echo \"\$out1\" | grep -q 'client command' && refused 'mariadb/asteriskcdrdb.sql line 1 starts with the client command' && [ ! -e '$MARK' ]"
fresh; rm -f "$MARK"; mkx
# sin la línea "enable the sandbox mode" de un mariadb-dump reciente (un volcado de EL7/EL8 no la tiene)
{ grep -v 'enable the sandbox mode' "$EXP/mariadb/asteriskcdrdb.sql"; printf 'SELECT 1; \\! touch %s\n' "$MARK"; } > "$scratch/bad/mariadb/asteriskcdrdb.sql"; fixsha mariadb/asteriskcdrdb.sql
run "$scratch/bad"
check "F1: a client command inside a dump line: the client runs with --sandbox, the mariadb step fails and nothing runs" "[ $rc = 1 ] && echo \"\$out\" | grep -qP '^STEP\\tmariadb\\tfailed' && [ ! -e '$MARK' ]"
# F2: la importación lee solo su propia copia de la exportación, accesible solo para root
echo 'TOP-SECRET-line' > "$scratch/secret.txt"
fresh; mkx; printf "rm -f '%s'; ln -s '%s' '%s'\n" "$scratch/bad/sqlite/settings.db" "$scratch/secret.txt" "$scratch/bad/sqlite/settings.db" > "$STUB/swap.sh"
run "$scratch/bad"
check "F2: a member swapped for a symbolic link after the export check: the import uses its own copy (rc=$rc)" "[ $rc = 0 ] && [ ! -e '$STUB/swap.sh' ] && [ -L '$scratch/bad/sqlite/settings.db' ] && ! grep -q TOP-SECRET '$R/var/www/db/settings.db' && [ \"\$(sqlite3 '$R/var/www/db/settings.db' \"select value from settings where key = 'language'\")\" = es ]"
fresh; dbb=$(dbsnap); mkx; chmod go+w "$scratch/bad/sqlite"; run "$scratch/bad"
check "F2: an export directory with a subdirectory writable by others is refused" "refused 'writable by group or others: sqlite'"
# F3: el descifrado se detiene en el tamaño que permite el espacio libre
if [ -n "$GPG" ]; then
    mkdir -p "$scratch/bomb" "$scratch/gh"; chmod 700 "$scratch/gh"
    head -c 64M /dev/zero | gpg --homedir "$scratch/gh" --batch --quiet --pinentry-mode loopback --passphrase-file "$scratch/pass" -z 9 --symmetric -o "$scratch/bomb/tlania-export-bomb.tar.gpg" 2> /dev/null
    # el límite es 0.45 x el espacio libre (9000000 bytes de 20000000): el rechazo nombra dónde
    # se detuvo el descifrado, y no queda nada atrás (determinista, sin muestreo de du)
    fresh; export TLANIA_IMPORT_FREE_BYTES=20000000
    run --dry-run --passphrase-file "$scratch/pass" "$scratch/bomb/tlania-export-bomb.tar.gpg"
    unset TLANIA_IMPORT_FREE_BYTES
    check "F3: a decompression bomb (64 MiB) is stopped after 9000000 bytes (0.45 x the free space), refused, nothing left" "[ $rc = 1 ] && echo \"\$out\" | grep -q 'larger than the free space allows (stopped after 9000000 bytes)' && [ -z \"\$(ls -A '$R/var/tmp/tlania-import' 2> /dev/null)\" ]"
fi
# F4: el estado previo de Asterisk sobrevive a un kill justo después de detenerlo
fresh; touch "$STUB/killonstop"; run "$EXP"; rc1=$rc; run "$EXP"
check "F4: killed right after Asterisk is stopped, the resumed import starts it again (rc $rc1 then $rc)" "[ $rc1 != 0 ] && [ $rc = 0 ] && [ -e '$STUB/up-asterisk.service' ] && grep -qP '^asterisk\\tactive$' '$R/var/lib/tlania/import/restore-point/units.tsv'"
# F5: los caracteres de control de la exportación nunca llegan a la terminal ni al informe
fresh; mkx; printf 'eth9 PWNED-TITLE\033]0;x\007\033[2J\n' >> "$scratch/bad/report/network.txt"; fixsha report/network.txt
php -r '$f = $argv[1]; $m = json_decode(file_get_contents($f), TRUE); $m["warnings"][0]["text"] .= "\033[31m"; file_put_contents($f, json_encode($m, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");' "$scratch/bad/manifest.json"; resum
run --dry-run "$scratch/bad"; rc1=$rc; esc1=$(printf '%s' "$out" | grep -c $'\033'); run "$scratch/bad"; esc2=$(printf '%s' "$out" | grep -c $'\033')
rep=$(ls "$R"/var/lib/tlania/import/report/import-*.txt 2> /dev/null | head -1)
check "F5: no control character of the report files or the manifest printed, logged or written to the report" "[ $rc1 = 0 ] && [ $esc1 = 0 ] && [ $rc = 0 ] && [ $esc2 = 0 ] && grep -q 'PWNED-TITLE' '$rep' && ! grep -q \$'\\033' '$rep' '$R/var/log/tlania/import.log'"
# M1: un archivo SQLite que perdió una tabla o filas del manifiesto hace fallar verify
fresh; mkx; : > "$scratch/bad/sqlite/acl.db"; fixsha sqlite/acl.db; run "$scratch/bad"
check "M1: a 0-byte acl.db (sums fixed) fails verify, exit 1 (rc=$rc)" "[ $rc = 1 ] && echo \"\$out\" | grep -qP '^STEP\\tverify\\tfailed' && echo \"\$out\" | grep -q 'acl_user missing'"
fresh; mkx; sqlite3 "$scratch/bad/sqlite/acl.db" 'DROP TABLE acl_user'; fixsha sqlite/acl.db; run "$scratch/bad"
check "M1: an acl.db without acl_user (sums fixed) fails verify, exit 1 (rc=$rc)" "[ $rc = 1 ] && echo \"\$out\" | grep -qP '^STEP\\tverify\\tfailed' && echo \"\$out\" | grep -q 'acl_user missing'"
fresh; mkx; sqlite3 "$scratch/bad/sqlite/acl.db" 'DELETE FROM acl_user'; fixsha sqlite/acl.db; run "$scratch/bad"
check "M1: an acl.db whose acl_user is emptied (sums fixed) fails verify, exit 1 (rc=$rc)" "[ $rc = 1 ] && echo \"\$out\" | grep -qP '^STEP\\tverify\\tfailed' && echo \"\$out\" | grep -q 'acl_user emptied'"
fresh; mkx; sqlite3 "$scratch/bad/sqlite/settings.db" 'DELETE FROM settings'; fixsha sqlite/settings.db; run "$scratch/bad"
check "M1: a settings.db (not touched by the menu merge) with fewer rows than the manifest fails verify, exit 1 (rc=$rc)" "[ $rc = 1 ] && echo \"\$out\" | grep -qP '^STEP\\tverify\\tfailed' && echo \"\$out\" | grep -q 'sqlite settings.db'"

echo "# Issabel 5 web backup (issabelbackup-*.tar of System > Backup/Restore)"
# el respaldo con la forma del que escribe Respaldar/Restaurar de Issabel 5: cada base en un .tgz (esquema --no-data
# --routines con CREATE TABLE IF NOT EXISTS, luego los datos -t -c, como backupComponent_mysqldb), las SQLite y astdb
# sueltas, cada árbol en un .tgz con su directorio superior, versions.xml y a_options.xml; los datos son los mismos
# fixtures sintéticos de las exportaciones de arriba
issdump() { # base
    "$DUMP" --defaults-file="$L/my.cnf" --no-data --routines "$1" | sed 's/CREATE TABLE/CREATE TABLE IF NOT EXISTS/'
    "$DUMP" --defaults-file="$L/my.cnf" -t -c --skip-triggers "$1"
}
make_issabel() { # archivo-salida [ver de issabelpbx] [id del programa de la PBX]
    local out=$1 ver=${2:-2.12.0} pbx=${3:-issabelpbx} B=$scratch/ib S=$scratch/src d
    make_export "$scratch/ib-export" > /dev/null; rm -rf "$scratch/ib-export"
    rm -rf "$B"; mkdir -p "$B/backup" "$B/db/mysqldb_asterisk" "$B/t"
    for d in asterisk asteriskcdrdb; do issdump "$d" > "$B/db/mysqldb_asterisk/$d.sql"; done
    tar -C "$B/db" -czf "$B/backup/mysqldb_asterisk.tgz" mysqldb_asterisk
    for d in endpointconfig meetme roundcubedb; do issdump "$d" > "$B/t/$d.sql"; tar -C "$B/t" -czf "$B/backup/${d}_mysql.tgz" "$d.sql"; done
    printf -- '-- synthetic dump of the mysql system database\n' > "$B/t/mysql.sql"; tar -C "$B/t" -czf "$B/backup/mysql_mysql.tgz" mysql.sql
    for d in acl menu email; do cp "$S/var/www/db/$d.db" "$B/backup/"; done
    : > "$B/backup/fax.db"
    sqlite3 "$B/backup/fop2settings.db" "CREATE TABLE setup (keyword varchar(50), parameter varchar(255)); INSERT INTO setup VALUES ('language', 'es');"
    cp "$S/var/lib/asterisk/astdb.sqlite3" "$B/backup/"
    tar -C "$S/var/spool/asterisk" -czf "$B/backup/var.spool.asterisk.voicemail.tgz" voicemail
    tar -C "$S/var/lib/asterisk" -czf "$B/backup/var.lib.asterisk.moh.tgz" moh
    tar -C "$S/var/lib/asterisk/sounds" -czf "$B/backup/var.lib.asterisk.sounds.custom.tgz" custom
    tar -C "$S/var/lib/asterisk" -czf "$B/backup/var.lib.asterisk.agi-bin.tgz" agi-bin
    tar -C "$S" -czf "$B/backup/tftpboot.tgz" tftpboot
    # /etc/asterisk con un enlace a un archivo de módulo, como el respaldo real (func_odbc.conf, udptl.conf)
    cp -a "$S/etc/asterisk" "$B/t/asterisk"; ln -s /var/www/html/admin/modules/core/etc/udptl.conf "$B/t/asterisk/udptl.conf"
    tar -C "$B/t" -czf "$B/backup/etc.asterisk.tgz" asterisk
    mkdir "$B/t/imap"; tar -C "$B/t" -czf "$B/backup/var.spool.imap.tgz" imap
    tar -C "$S/var/www/html" -czf "$B/backup/var.www.html.admin.tgz" admin
    printf '<?xml version="1.0"?>\n<versions><program id="%s" ver="%s" rel="5"/><program id="issabel-pbx" ver="5.0.0" rel="4"/><program id="issabel" ver="Package not installed" rel="Package not installed"/></versions>\n' "$pbx" "$ver" > "$B/backup/versions.xml"
    printf '<?xml version="1.0"?>\n<raiz><options id="asterisk"><option>as_db</option></options></raiz>\n' > "$B/backup/a_options.xml"
    rm -f "$out"; tar -C "$B" -cf "$out" backup
}
IB=$scratch/issabelbackup-20261205215921-al.tar
make_issabel "$IB"
check "Issabel 5 test backup written" "[ -s '$IB' ] && tar -tf '$IB' | grep -qx backup/mysqldb_asterisk.tgz"

fresh; before=$(snapshot); dbb=$(dbsnap); run --dry-run "$IB"; ibdry=$out
check "Issabel 5 backup: --dry-run accepts the .tar of the web backup, exit 0 (rc=$rc: $(echo "$out" | grep -m1 refused))" "[ $rc = 0 ] && echo \"\$out\" | grep -q 'is an Issabel backup (issabelPBX 2.12.0, family el8): converted into an export'"
check "Issabel 5 backup: --dry-run changes nothing and leaves no work files" "[ \"\$(snapshot)\" = \"\$before\" ] && [ \"\$(dbsnap)\" = '$dbb' ] && [ ! -e '$R/var/lib/tlania/import' ] && [ -z \"\$(ls -A '$R/var/tmp/tlania-import' 2> /dev/null)\" ]"
check "Issabel 5 backup: analysis adapts the PBX database and the TFTP tree, imports the voicemail as is" "analysis mariadb-asterisk | grep -q '^adapted|.*name statements' && analysis tftp-root | grep -q '^adapted|.*/tftpboot.*/srv/tftp' && analysis asterisk-voicemail | grep -q '^imported|' && analysis mariadb-asteriskcdrdb | grep -q '^imported|'"
check "Issabel 5 backup: what is not imported is rejected or warned (fop2settings.db, web code, mysql database, symlink)" "analysis sqlite/fop2settings.db | grep -q '^rejected|' && echo \"\$out\" | grep -qP '^WARNING\\tbackup_member_not_imported\\t-\\tbackup/var.www.html.admin.tgz not imported' && echo \"\$out\" | grep -qP '^WARNING\\tbackup_member_not_imported\\t-\\tbackup/mysql_mysql.tgz not imported' && echo \"\$out\" | grep -qP '^WARNING\\tspecial_file_skipped\\tasterisk-etc-custom\\t1 member .*udptl.conf'"
check "Issabel 5 backup: items the backup does not hold are skipped (absent), not lost silently" "echo \"\$out\" | grep -qP '^ITEM\\tmail-sasldb\\tskipped\\tnot exported \\(absent\\)' && echo \"\$out\" | grep -qP '^ITEM\\tasterisk-monitor\\tskipped\\t'"
check "Issabel 5 backup: preconditions met" "echo \"\$out\" | grep -q 'preconditions: all met'"
check "absent modules: Issabel 5 backup (dump written with --complete-insert): --dry-run lists tts as not importable" "echo \"\$out\" | grep -qP '^MODULE\ttts\tnot-importable\t'"

fresh; run "$IB"; ibfull=$out
check "Issabel 5 backup: import exits 0 (rc=$rc: $(echo "$out" | grep -E 'failed|refused' | head -2 | tr '\n' '|'))" "[ $rc = 0 ] && [ \"\$(stepstatus)\" = '$alldone' ]"
check "Issabel 5 backup: MariaDB rows equal to the source (users 2, cdr 4, cel 5, endpoint 1, meetme loaded, the mysql database untouched)" "[ \"\$(q 'SELECT COUNT(*) FROM asterisk.users')\" = 2 ] && [ \"\$(q 'SELECT COUNT(*) FROM asteriskcdrdb.cdr')\" = 4 ] && [ \"\$(q 'SELECT COUNT(*) FROM asteriskcdrdb.cel')\" = 5 ] && [ \"\$(q 'SELECT COUNT(*) FROM endpointconfig.endpoint')\" = 1 ] && [ -n \"\$(q \"SELECT 1 FROM information_schema.tables WHERE table_schema = 'meetme' AND table_name = 'booking'\")\" ] && ! grep -rq 'synthetic dump of the mysql' '$R/var/log/tlania/import.log'"
check "Issabel 5 backup: names adapted (tlaniapbx_settings) and the views kept" "[ \"\$(q \"SELECT GROUP_CONCAT(table_name) FROM information_schema.tables WHERE table_schema = 'asterisk' AND table_name LIKE '%pbx_settings'\")\" = tlaniapbx_settings ] && [ \"\$(q 'SELECT COUNT(*) FROM asteriskcdrdb.v_answered')\" = 4 ]"
check "Issabel 5 backup: files in their Debian paths (voicemail, MOH, sounds, AGI, /tftpboot -> /srv/tftp, administrator /etc/asterisk files), never the symlink" "[ -f '$R/var/spool/asterisk/voicemail/default/100/INBOX/msg0000.wav' ] && [ -f '$R/var/lib/asterisk/moh/default/tune.wav' ] && [ -f '$R/var/lib/asterisk/sounds/custom/welcome.wav' ] && [ -f '$R/var/lib/asterisk/agi-bin/custom.agi' ] && [ -f '$R/srv/tftp/SEP000000000001.cnf.xml' ] && [ -f '$R/etc/asterisk/extensions_custom.conf' ] && [ ! -e '$R/etc/asterisk/udptl.conf' ] && [ ! -e '$R/etc/asterisk/sip.conf' ] && cmp -s '$scratch/src/var/lib/asterisk/moh/default/tune.wav' '$R/var/lib/asterisk/moh/default/tune.wav'"
check "Issabel 5 backup: SQLite and astdb imported, fop2settings.db reported and never installed" "[ \"\$(sqlite3 '$R/var/www/db/acl.db' 'select group_concat(id) from acl_user')\" = '1,2' ] && [ \"\$(sqlite3 '$R/var/lib/asterisk/astdb.sqlite3' 'select count(*) from astdb')\" = 4 ] && [ ! -e '$R/var/www/db/fop2settings.db' ] && echo \"\$out\" | grep -qP '^ITEM\\tsqlite/fop2settings.db\\treport\\t'"
check "trunks disabled, absent modules: Issabel 5 backup: trunks left disabled, the tts record removed" "[ \"\$(q \"SELECT COUNT(*) FROM asterisk.trunks WHERE disabled <> 'on'\")\" = 0 ] && [ \"\$(q 'SELECT GROUP_CONCAT(modulename) FROM asterisk.modules')\" = core ] && echo \"\$ibfull\" | grep -qF 'troncales importadas deshabilitadas: 2;'"
check "Issabel 5 backup: --status names the backup and every step done" "out=\$('$tool' --status 2>&1) && echo \"\$out\" | grep -q 'export: $IB' && echo \"\$out\" | grep -qP '^STEP\\tverify\\tdone'"
run "$IB"
check "Issabel 5 backup: a second run with the same backup has nothing to do (rc=$rc)" "[ $rc = 0 ] && echo \"\$out\" | grep -q 'already imported'"
run --rollback
check "Issabel 5 backup: --rollback puts the new system back (rc=$rc)" "[ $rc = 0 ] && [ ! -e '$R/var/lib/tlania/import/state' ] && [ \"\$(q 'SELECT COUNT(*) FROM asterisk.users')\" = 0 ]"

make_issabel "$scratch/tlaniabackup-20261205215921-al.tar" 2.12.0 tlaniapbx; fresh; dbb=$(dbsnap); run --dry-run "$scratch/tlaniabackup-20261205215921-al.tar"
check "a Tlania backup given to tlania-import is refused: restore it in System > Backup/Restore" "refused 'is a Tlania backup: restore it in System > Backup/Restore'"
make_issabel "$scratch/issabel4.tar" 2.11.0; fresh; dbb=$(dbsnap); run --dry-run "$scratch/issabel4.tar"
check "an Issabel 4 backup (issabelPBX 2.11, el7): the PBX database is rejected and the import stops before changing anything" "[ $rc = 1 ] && echo \"\$out\" | grep -qP '^ANALYSIS\\tmariadb-asterisk\\trejected\\tIssabel 4 \\(el7\\)' && [ ! -e '$R/var/lib/tlania/import/state' ] && [ \"\$(dbsnap)\" = '$dbb' ]"
rm -rf "$scratch/evil"; mkdir -p "$scratch/evil/backup" "$scratch/evil/x"; cp "$scratch/ib/backup/versions.xml" "$scratch/evil/backup/"; printf 'x\n' > "$scratch/evil/x/outside"
tar -C "$scratch/evil" -cf "$scratch/evil.tar" backup x
fresh; dbb=$(dbsnap); run --dry-run "$scratch/evil.tar"
check "an Issabel backup with a member outside backup/ is refused, nothing changed" "refused 'holds a member outside backup/' && [ -z \"\$(ls -A '$R/var/tmp/tlania-import' 2> /dev/null)\" ]"
rm -rf "$scratch/evil"; mkdir -p "$scratch/evil/backup/inner/mysqldb_asterisk"; cp "$scratch/ib/backup/versions.xml" "$scratch/evil/backup/"
printf 'x\n' > "$scratch/evil/backup/inner/mysqldb_asterisk/asterisk.sql"; tar -C "$scratch/evil/backup/inner" -czf "$scratch/evil/backup/mysqldb_asterisk.tgz" --transform 's,^mysqldb_asterisk/asterisk.sql,../../etc/x.sql,' mysqldb_asterisk/asterisk.sql
rm -rf "$scratch/evil/backup/inner"; tar -C "$scratch/evil" -cf "$scratch/evil.tar" backup
fresh; dbb=$(dbsnap); run --dry-run "$scratch/evil.tar"
check "an inner archive with a path that leaves its directory (../) is refused, nothing changed" "refused 'mysqldb_asterisk.tgz: the archive was refused' && echo \"\$out\" | grep -q 'unsafe member name'"
tar -C "$fx/export/root" -cf "$scratch/plain.tar" etc
fresh; dbb=$(dbsnap); run --dry-run "$scratch/plain.tar"
check "a tar that is not a backup is refused with the accepted inputs" "refused 'neither an export directory nor a tlania-export-\\*.tar.gpg file nor an Issabel 5 backup'"
# backup/versions.xml twice: tar -xO would write every copy into memory (the 64 KiB bound is per member), so the
# file is not read as a backup and versions.xml is never extracted (tar is wrapped to record its argv)
rm -rf "$scratch/dupv"; mkdir -p "$scratch/dupv"; tar -C "$scratch/dupv" -xf "$IB" backup/versions.xml; cp "$IB" "$scratch/dupv.tar"; tar -C "$scratch/dupv" -rf "$scratch/dupv.tar" backup/versions.xml
fresh; dbb=$(dbsnap); printf '#!/bin/bash\necho "tar $*" >> "$STUB/tar.log"\nexec /usr/bin/tar "$@"\n' > "$bin/tar"; chmod +x "$bin/tar"; run --dry-run "$scratch/dupv.tar"; rm -f "$bin/tar"
check "a backup holding backup/versions.xml twice is refused without extracting versions.xml (rc=$rc)" "refused 'neither an export directory' && ! grep -q -- '-xOf' '$STUB/tar.log' 2> /dev/null"
# check-then-open: the backup path is opened once (copied through the descriptor checked against lstat) and only
# the copy is classified and read, so a file or link swapped in at that path afterwards is never read; tar never
# gets the path given on the command line
fresh; printf '#!/bin/bash\necho "tar $*" >> "$STUB/tar.log"\nexec /usr/bin/tar "$@"\n' > "$bin/tar"; chmod +x "$bin/tar"; run --dry-run "$IB"; rm -f "$bin/tar"
check "Issabel 5 backup: only the checked copy is read, tar never opens the path given (rc=$rc)" "[ $rc = 0 ] && grep -q -- '-xOf' '$STUB/tar.log' && ! grep -qF -- '$IB' '$STUB/tar.log'"

echo "# one import at a time, never while a backup or a restore runs (R-29 locks of backupengine)"
# hold LOCKFILE MODE: otro proceso tiene el cerrojo (MODE -x o -s) hasta release
hold() { flock "$2" "$scratch/run/$1" -c "touch '$scratch/held'; sleep 60" & holder=$!; while [ ! -e "$scratch/held" ]; do sleep 0.1; done; }
release() { kill "$holder" 2> /dev/null; pkill -P "$holder" 2> /dev/null; wait "$holder" 2> /dev/null; rm -f "$scratch/held"; }
fresh; dbb=$(dbsnap); hold tlania-import.lock -x; run "$EXP"; release
check "an import is refused while another import runs (console or web), nothing changed (rc=$rc)" "refused 'an import is already running'"
fresh; dbb=$(dbsnap); hold tlania-import.lock -s; run "$EXP"; release
check "an import is refused while an analysis (--dry-run) runs, nothing changed, and the message names the analysis (rc=$rc)" "refused 'an import is already running, or an analysis (--dry-run)'"
fresh; hold tlania-import.lock -s; run --dry-run "$EXP"; release
check "two analyses (--dry-run) may run at once (rc=$rc)" "[ $rc = 0 ]"
fresh; dbb=$(dbsnap); hold tlania-backup.lock -x; run "$EXP"; release
check "an import is refused while a backup runs, nothing changed (rc=$rc)" "refused 'a backup is running'"
fresh; hold tlania-backup.lock -x; run --dry-run "$EXP"; release
check "an analysis (--dry-run) runs while a backup runs (rc=$rc)" "[ $rc = 0 ]"
fresh; dbb=$(dbsnap); touch "$STUB/up-tlania-restore.service"; run "$EXP"
check "an import is refused while a restore (tlania-restore.service) runs, nothing changed (rc=$rc)" "refused 'a restore is running'"
fresh; run "$EXP"; hold tlania-backup.lock -x; run --rollback; release
check "a rollback is refused while a backup runs (rc=$rc)" "[ $rc = 1 ] && echo \"\$out\" | grep -q 'a backup is running' && [ \"\$(stepstatus)\" = '$alldone' ]"
# los cerrojos viven en el directorio de /run de backupengine; sin ese directorio no se importa (nunca en la raíz)
fresh; dbb=$(dbsnap); TLANIA_IMPORT_RUN_DIR=$scratch/no-such-run run "$EXP"
check "an import is refused when the lock directory is missing, nothing changed (rc=$rc)" "refused 'lock directory' && [ ! -e '$scratch/no-such-run' ]"
# un respaldo que empieza durante la importación: el cerrojo de respaldo lo tiene la importación hasta que termina
fresh; printf 'flock -n -x %q -c true; echo "backup lock free: $?" >> %q\n' "$scratch/run/tlania-backup.lock" "$STUB/probe" > "$STUB/swap.sh"; run "$EXP"
check "the import holds the backup lock while it runs: a backup started meanwhile cannot take it (rc=$rc)" "[ $rc = 0 ] && grep -qx 'backup lock free: 1' '$STUB/probe'"

echo "# an interrupted run removes its work directory (the copy of the export under /var/tmp/tlania-import)"
fresh; printf '#!/bin/bash\ntouch "$STUB/in-dpkg"; exec sleep 30\n' > "$bin/dpkg-query"; chmod +x "$bin/dpkg-query"
"$tool" --dry-run "$EXP" > "$scratch/int.out" 2>&1 & ipid=$!
for i in $(seq 600); do [ -e "$STUB/in-dpkg" ] && break; sleep 0.1; done
inwork=$(ls -A "$R/var/tmp/tlania-import" 2> /dev/null | wc -l)
kill -TERM "$ipid"; pkill -TERM -P "$ipid"; wait "$ipid"; irc=$?
stub dpkg-query 'cat "$STUB/dpkg" 2> /dev/null'
check "SIGTERM during a --dry-run: it stops (rc=$irc) and its work directory is removed (it held $inwork entries)" "[ '$inwork' -gt 0 ] && [ '$irc' != 0 ] && [ -z \"\$(ls -A '$R/var/tmp/tlania-import' 2> /dev/null)\" ]"

echo "# path map seam"
pm=${TLANIA_PATH_MAP:-$ws/tlania-distro/docs/migration/path-map.tsv}
if [ -f "$pm" ]; then
    check "the installed path map equals the contract path-map.tsv" "cmp -s '$pm' '$repo/additionals/usr/share/tlania/import/path-map.tsv'"
else
    echo "SKIP: path-map.tsv not found ($pm)"
fi
# los miembros de /srv/tftp se escriben como asterisk (el postinst de endpointconfig2 copia
# los archivos de los teléfonos como user.php, el configurador de endpoints escribe como asterisk, y tlania-import actúa como
# escritor de ese directorio escribible por asterisk); el directorio en sí es root:asterisk 0775 (tmpfiles.d)
check "path map: tftp-root members owned asterisk:asterisk, as written on the target" "awk -F'\\t' '\$1 == \"tftp-root\" { print \$8 }' '$repo/additionals/usr/share/tlania/import/path-map.tsv' | grep -qx 'asterisk:asterisk'"
check "the export validator agrees with tests/tlania_export_test.sh --validate on the test export" "bash '$here/tests/tlania_export_test.sh' --validate '$EXP' '$repo/additionals/usr/share/tlania/import/path-map.tsv' > /dev/null"
exit $fail
