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
# shellcheck disable=SC2016,SC2317,SC2034  # check() evalúa más tarde el texto de su condición, en eval (allí se leen las variables)
# El disparador de archivo de dpkg de tlania-framework con paquetes de módulo reales: .deb de módulo
# desechables (construidos con dpkg-deb con la forma que tiene todo paquete de componente: directorio
# instalador + module.conf, un postrm purge que archiva la petición de purga; tests/deb_lib.sh) se
# instalan, actualizan, quitan, reinstalan y purgan con dpkg en un sistema donde
# tlania-framework está instalado:
#   - el ciclo de vida dos veces: una base de datos sqlite con ignore_backup = yes y con = no (la
#     forma de los módulos reales); cada paso ejecuta exactamente una pasada para el módulo
#   - "needs attention": existe una base de datos del módulo antes de su primera instalación
#   - F5: un módulo mysql instalado mientras MariaDB está detenido queda pendiente (--check 1) hasta que una pasada
#     con MariaDB activo crea su base de datos (con systemd: tlania-module-sync.service, arrancado
#     por MariaDB)
#   - F4: purgar tlania-framework conserva los registros de los módulos quitados (su purga posterior la
#     atiende la siguiente instalación del framework), y una purga conjunta (módulos + framework en una
#     sola ejecución de dpkg) borra las bases de datos de los módulos
#   - D1: el orden de un apt-get purge de todo el conjunto (todos los paquetes quitados, todos
#     seleccionados para purga, con la purga del framework primero) aún borra los datos de los módulos
#   - D3: remove y purge del framework deshabilitan los módulos de Apache que habilitó (y el
#     estado de PHP de sus archivos ini), nunca uno que otro paquete habilita o que necesita un módulo habilitado
#   - T15.2c: sin tlania-system (sin acl_user_profile) la eliminación de menús funciona; una ejecución de dpkg que
#     desempaqueta el framework y los módulos juntos difiere los módulos en el
#     configure del framework y los aplica en la pasada "triggered", con un módulo de menú padre antes que el
#     módulo hijo nombrado antes que él; un módulo mysql cuyo GRANT necesita una cuenta creada después
#     se revierte (sin base de datos a medio crear, nunca "needs attention") y se instala en
#     la primera pasada después de que existe la cuenta
#   - FX-80: con MariaDB activo, un script de borrado que falla nombra la base de datos que "could not be
#     deleted" (nunca "MariaDB not reachable"), una base de datos ya borrada cuenta como purgada,
#     y una comilla en el nombre de una base de datos no aborta el postrm del framework
#   - FX-22: SQL en cola mientras MariaDB estaba detenido, cuyo GRANT necesita una cuenta creada después (el
#     primer arranque de una instalación desde la ISO), queda pendiente durante las pasadas fallidas y se aplica, GRANT
#     incluido, en la primera pasada después de que existe la cuenta
#   - asteriskuser: con MariaDB activo, un SQL de instalación que otorga GRANT a asteriskuser (la cuenta que install_amp
#     crea, diferido al primer arranque) antes de que exista esa cuenta se pone en cola y queda pendiente
#     (módulo registrado, menús fusionados), nunca falla ni se revierte; la primera pasada después de que
#     existe la cuenta lo aplica, GRANT incluido
# Se ejecuta como root (.github/ci/asroot) con los paquetes construidos en $TLANIA_DEB_DIR (la parte de purga del framework
# purga y reinstala tlania-framework); deja los módulos purgados y el framework instalado.
# Uso: bash tests/deb_trigger_lifecycle_test.sh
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
au_created=0   # esta prueba creó asteriskuser (se elimina de nuevo en la limpieza)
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
# T15.2c: las eliminaciones de menús de esta prueba se ejecutan sin las tablas que solo crea tlania-system
# (el ayudante de deb_lib.sh pudo haberlas creado para una prueba anterior; se restauran al final)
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

# --- el ciclo de vida, con ignore_backup = yes y = no ----------------------------------------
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

# --- needs attention: existe una base de datos del módulo antes de su primera instalación ----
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

# --- F5: un módulo mysql instalado mientras MariaDB está detenido ----------------------------------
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

# --- FX-22: SQL en cola cuyo GRANT necesita una cuenta que el primer arranque crea después -----------
# (una instalación desde la ISO: MariaDB está detenido en d-i y el SQL del módulo se pone en cola; en el primer arranque MariaDB
# arranca antes de que tlania-firstboot cree asteriskuser). El reintento fallido sigue pendiente, aunque
# tlania-dbprocess ya haya eliminado el script de cola, y no deja ninguna base de datos a medio crear.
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

# --- asteriskuser: MariaDB activo, el SQL de instalación otorga GRANT a asteriskuser antes de que install_amp lo creara -------
# (un apt-get install en un sistema en ejecución, p. ej. la instalación por red o un equipo de construcción con systemd: MariaDB
# está en ejecución durante la pasada de módulos, pero install_amp se difiere al primer arranque). El SQL se pone en cola
# exactamente como con MariaDB detenido: el módulo se registra y sus menús se fusionan (un módulo cuyo menú
# cuelga de él no espera para siempre), y la pasada lo informa como pendiente, nunca como fallido ni revertido.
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

# --- T15.2c: una ejecución de dpkg desempaqueta el framework y los módulos juntos ---------------------
# (un apt-get install de todo el sistema: el configure del framework se ejecuta con los módulos solo
# desempaquetados). El menú de tlania-zz-triga cuelga del de tlania-zz-trigp (el orden por nombre es el
# incorrecto); el script de instalación de tlania-zz-triggr otorga GRANT a una cuenta que aún no existe.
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

# --- F4: registros y datos de módulos a lo largo de una purga del framework ------------------------
reinstall_fw() { dpkg -i "${FW[@]}" > "$T/fw.out" 2>&1; }
P2=tlania-zz-trigf4; DB2=tlaniazztrigf4
mkmoddeb "$T" "$P2" 1.0.1 "$DB2" sqlite3 no
dpkg -i "$T/${P2}_1.0.1.deb" > "$T/out" 2>&1
# A: módulos quitados, framework purgado, módulos purgados después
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
# B: purga conjunta, módulos y framework en una sola ejecución de dpkg; la base de datos de P3 es deletable = no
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

# --- D3: lo que el framework habilitó en Apache y PHP se va con su purga ----------------------------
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
# --- primera instalación en competencia con el cron del muestreador ------------------------------
# configure coloca /etc/cron.d/tlania antes de que se ejecute el postinst; cuando cron se dispara en esa
# ventana, sampler.php (como root) abre settings.db y samples.db antes de la pasada de módulos y
# los deja vacíos (0 bytes, de root). La primera instalación aún crea las bases de datos del framework,
# con dueño asterisk, se registra a sí misma y la versión llega a settings.db.
rm -f /var/www/db/acl.db /var/www/db/menu.db /var/www/db/samples.db /var/www/db/settings.db
dpkg --unpack "${FW[@]}" > "$T/fw.out" 2>&1
php -q /usr/share/tlania/sampler.php > /dev/null 2>&1
check "sampler race: the sampler creates no database before the module pass" \
    '[ ! -e /var/www/db/settings.db ] && [ ! -e /var/www/db/samples.db ]'
: > /var/www/db/settings.db; : > /var/www/db/samples.db   # resto de un muestreador anterior (5.0.0.51 y anteriores)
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

# --- C (D1, D3): el orden de apt-get purge de todo el conjunto -------------------------------------------
# apt quita todos los paquetes, fija la selección de todos ellos en purge y luego los purga en
# un orden propio: aquí la purga del framework se ejecuta antes que la de los módulos (con ese orden los datos
# de agenda, control-panel, my-extension, reports y security se quedaban). Un paquete de otro
# proveedor habilita rewrite y proxy_http (que depende de proxy): esos se quedan habilitados.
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

# --- FX-75: el orden de C con MariaDB ya desaparecido ---------------------------------------------------
# La purga de todo el conjunto quitó mariadb-server en la misma ejecución de apt, antes de la
# purga del framework: el borrado mysql de un módulo no pudo ejecutarse. El framework se va y
# ninguna pasada volverá a atender esa petición, así que su registro se va con el framework y la
# salida nombra la base de datos que NO se borró; los módulos cuyo postrm se ejecuta después de la
# purga del framework ya no archivan ninguna petición ($STATE ya no existe): no queda nada, sea cual sea el orden.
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
# --- FX-80: la purga conjunta con MariaDB activo y scripts de borrado que fallan -----------------------
# La base de datos de P se eliminó a mano y su script de borrado es un simple DROP DATABASE (falla con
# "Can't drop database"): ya estaba purgada, nunca "MariaDB not reachable". La instantánea de P5 nombra una
# segunda base de datos con una comilla en su nombre cuyo script falla: "could not be deleted" con el
# error, y el postrm (set -e) aun así termina.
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
