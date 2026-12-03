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
# tlania-module-sync: la pasada idempotente que el disparador de archivo de dpkg de tlania-framework ejecuta
# para cada directorio instalador de módulo. Se ejecuta contra una raíz falsa:
# TLANIA_SYNC_ROOT antepone un prefijo a cada ruta de la pasada, las herramientas de menús y bases de datos y el ejecutor de instaladores
# son stubs que registran su argv, y dpkg-query es un stub que lee una tabla de versiones.
# Casos: orden de la primera instalación, segunda ejecución idempotente, actualización -> update con V-R, registro perdido
# pero base de datos presente -> nunca install, module.conf mal formado, dbprocess que falla, pasada interrumpida,
# remove (solo menús, datos conservados), reinstalación tras remove, petición de purga, menu_obsolete,
# installer=install|always|none, candado retenido, framework primero, ningún archivo sobrante en el directorio instalador,
# un enlace simbólico plantado como nombre de base de datos (F2), un archivo de candado plantado en /run/lock (F3),
# SQL en cola mientras MariaDB está detenido = pendiente hasta que se aplica (F5), el motivo por el que está pendiente
# (MariaDB detenido o falta la cuenta asteriskuser) en el aviso y en el registro; T15.2c: un módulo cuyo paquete
# dpkg solo desempaquetó se difiere (--rearm activa el disparador), un módulo de menú hijo nombrado
# antes que su módulo padre espera a que este se aplique, y una primera instalación fallida o interrumpida se revierte
# y se instala de nuevo en una pasada posterior (nunca "needs attention").
# Uso: bash tests/deb_module_sync_test.sh   (requiere dpkg para dpkg --compare-versions, y flock)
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

# stubs: argv registrado en una sola línea; dbprocess escribe 1_sqlFile.sql en su carpeta como lo hace el real
# y crea los archivos sqlite de db.info en install; STUB_FAIL=<herramienta> hace fallar una herramienta;
# STUB_KILL=<herramienta> mata la pasada (su proceso padre) desde dentro de la herramienta; STUB_QUEUE=<db> hace que
# dbprocess ponga en cola esa base de datos mysql para el primer arranque como lo hace el real cuando MariaDB está
# detenido (archivo de cola <db>_<acción>.sql, salida 3) y escribe el motivo STUB_QUEUE_WHY (por omisión
# mariadb) en $TLANIA_DBPROCESS_REASONS; dbprocess registra las secciones del db.info que recibió.
# tlania-menumerge conserva los ids de menú fusionados en $MENUDB y falla como el real ("Requested
# parent does not exist") para un padre que no existe ni está antes en el mismo archivo.
# tlania-dbprocess rollback elimina los archivos sqlite de su db.info (salida STUB_ROLLBACK_RC);
# STUB_FAILDB=<db>: install de esa base de datos la crea y luego falla (un GRANT a una cuenta
# que aún no existe) mientras falta el archivo $ACCOUNT; STUB_FAILMY=<db>: lo mismo para una
# base de datos MariaDB (/var/lib/mysql/<db>). Como el real, dbprocess install/update primero
# elimina el script de cola de primer arranque de cada base de datos que ejecuta (deleteFileinFirstBoot).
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
if [ "$name" = tlania-menumerge ]; then
    touch "$MENUDB"
    while read -r id par; do
        [ -n "$id" ] || continue
        if [ -n "$par" ] && ! grep -qx "$par" "$MENUDB"; then
            echo "ERR: failed to create menuitem $id - Requested parent does not exist" >&2; exit 1
        fi
        grep -qx "$id" "$MENUDB" || echo "$id" >> "$MENUDB"
    done < <(tr '\n' ' ' < "$1" | grep -o '<menuitem[^>]*>' | sed 's/.*menuid="\([^"]*\)".*parent="\([^"]*\)".*/\1 \2/')
fi
if [ "$name" = tlania-dbprocess ] && [ "$1" = rollback ]; then
    for db in $(sed -n 's/^\[\(.*\)\]$/\1/p' "$2/db.info"); do
        rm -f "$FAKEROOT/var/www/db/$db.db"; rm -rf "$FAKEROOT/var/lib/mysql/$db"
    done
    exit "${STUB_ROLLBACK_RC:-0}"
fi
if [ "$name" = tlania-dbprocess ] && { [ "$1" = install ] || [ "$1" = update ]; } && [ -z "${STUB_QUEUE:-}" ]; then
    for db in $(sed -n 's/^\[\(.*\)\]$/\1/p' "$2/db.info"); do rm -f "$FAKEROOT/var/spool/tlania-mysqldbscripts/${db}_$1.sql"; done
fi
if [ "$name" = tlania-dbprocess ] && [ "$1" = install ] && [ -n "${STUB_FAILMY:-}" ] && [ ! -e "$ACCOUNT" ] \
    && grep -qx "\[$STUB_FAILMY\]" "$2/db.info"; then
    mkdir -p "$FAKEROOT/var/lib/mysql/$STUB_FAILMY"
    echo "ERROR 1133 (28000): Can't find any matching row in the user table" >&2; exit 1
fi
if [ "$name" = tlania-dbprocess ] && [ "$1" = install ] && [ -n "${STUB_FAILDB:-}" ] && [ ! -e "$ACCOUNT" ] \
    && grep -qx "\[$STUB_FAILDB\]" "$2/db.info"; then
    : > "$FAKEROOT/var/www/db/$STUB_FAILDB.db"
    echo "ERROR 1133 (28000): Can't find any matching row in the user table" >&2; exit 1
fi
if [ "$name" = tlania-dbprocess ]; then
    echo "-- sql" > "$2/1_sqlFile.sql"
    if [ "$1" = install ]; then
        for db in $(sed -n 's/^\[\(.*\)\]$/\1/p' "$2/db.info"); do : > "$FAKEROOT/var/www/db/$db.db"; done
    fi
    # como el real, delete solo ejecuta delete/<db>/*.sql: aquí no se elimina ningún archivo sqlite
    if [ -n "${STUB_QUEUE:-}" ] && grep -qx "\[$STUB_QUEUE\]" "$2/db.info"; then
        echo "-- queued" > "$FAKEROOT/var/spool/tlania-mysqldbscripts/${STUB_QUEUE}_$1.sql"
        [ -z "${TLANIA_DBPROCESS_REASONS:-}" ] || echo "${STUB_QUEUE_WHY:-mariadb}" > "$TLANIA_DBPROCESS_REASONS"
        exit 3
    fi
fi
exit 0
EOF
chmod +x "$B/stub"
for n in tlania-menumerge tlania-menuremove tlania-dbprocess installer dpkg-trigger; do ln -s stub "$B/$n"; done
# dpkg-query -W -f=FORMATO PAQ: ${Version} de $VERSIONS, ${db:Status-Status} de $STATUSES
# (por omisión installed)
cat > "$B/dpkg-query" <<'EOF'
#!/bin/bash
for last; do :; done
fmt=${2#-f=}
v=$(awk -v p="$last" '$1 == p { print $2 }' "$VERSIONS")
[ -n "$v" ] || { echo "dpkg-query: no packages found matching $last" >&2; exit 1; }
st=$(awk -v p="$last" '$1 == p { print $2 }' "$STATUSES"); st=${st:-installed}
fmt=${fmt//'${Version}'/$v}; fmt=${fmt//'${db:Status-Status}'/$st}
printf '%s' "$fmt"
EOF
chmod +x "$B/dpkg-query"
export CALLS FAKEROOT=$R VERSIONS=$T/versions STATUSES=$T/statuses MENUDB=$T/menudb ACCOUNT=$T/account
: > "$T/statuses"
export TLANIA_SYNC_ROOT=$R TLANIA_SYNC_BINDIR=$B TLANIA_SYNC_DPKG_QUERY=$B/dpkg-query \
    TLANIA_SYNC_DPKG_TRIGGER=$B/dpkg-trigger TLANIA_SYNC_RUNAS=$B/installer TLANIA_SYNC_LOCK_WAIT=2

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
setstatus() { # pkg dpkg-status
    grep -v "^$1 " "$T/statuses" > "$T/s.new"; echo "$1 $2" >> "$T/s.new"; mv "$T/s.new" "$T/statuses"
}
setmenu() { # paquete "id:padre ..." -> menu.xml con esos elementos (el padre puede estar vacío)
    local it
    { echo '<?xml version="1.0"?>'; echo '<module><menulist>'
      for it in $2; do printf '  <menuitem menuid="%s" desc="x" parent="%s" order="1"/>\n' "${it%%:*}" "${it#*:}"; done
      echo '</menulist></module>'; } > "$INST/$1/menu.xml"
}
merged_before() { # primer-paquete segundo-paquete: el menu.xml del primero se fusionó antes
    local a b
    a=$(grep -n "^tlania-menumerge $INST/$1/menu.xml$" "$CALLS" | head -1 | cut -d: -f1)
    b=$(grep -n "^tlania-menumerge $INST/$2/menu.xml$" "$CALLS" | head -1 | cut -d: -f1)
    [ -n "$a" ] && [ -n "$b" ] && [ "$a" -lt "$b" ]
}
run() { : > "$CALLS"; sh "$SYNC" "$@" > "$T/out" 2>&1; echo $? > "$T/rc"; }
rc() { cat "$T/rc"; }
calls() { cat "$CALLS"; }
rec() { cat "$STATE/$1.version" 2>/dev/null; }

# --- primera instalación: primero el framework, luego los módulos por nombre ------------------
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

# --- segunda ejecución idempotente ------------------------------------------------------------
touch "$T/stamp"; sleep 1
run
check "second pass exits 0" '[ "$(rc)" = 0 ]'
check "second pass calls no tool" '[ ! -s "$CALLS" ]'
check "second pass changes no file under the fake root (the lock included)" '[ -z "$(find "$R/var/lib/tlania" "$R/var/www/db" "$INST" -newer "$T/stamp")" ]'

# --- actualización: update con el registro traducido a V-R; installer=install no se repite ---
setver aaa-mod 5.0.0.8; setver tlania-zz 1.0.10
run
check "upgrade: dbprocess update from 5.0.0-7" 'grep -q "^tlania-dbprocess update .*aaa-mod.* 5.0.0-7 \[" "$CALLS"'
check "upgrade never runs install" '! grep -q "^tlania-dbprocess install" "$CALLS"'
check "upgrade: installer=always reruns" 'grep -q "aaa-mod/setup/installer.php" "$CALLS"'
check "upgrade: installer=install does not rerun" '! grep -q "tlania-zz/setup/installer.php" "$CALLS"'
check "upgrade: records advance" '[ "$(rec aaa-mod)" = 5.0.0.8 ] && [ "$(rec tlania-zz)" = 1.0.10 ]'
check "unchanged modules are not touched by the upgrade pass" '! grep -q "tlania-none\|tlania-framework" "$CALLS"'

# --- registro perdido pero la base de datos existe: sin install (renombraría la base de datos) --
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

# --- un archivo de base de datos vacío (0 bytes) no contiene datos: una primera instalación aún instala ----
# (el cron de sampler.php se disparó, como root, entre la colocación del conffile de
# /etc/cron.d/tlania y la pasada de módulos del postinst del framework, y
# abrió settings.db y samples.db, dejándolos en 0 bytes; "needs attention" dejaba entonces al
# framework sin bases de datos)
mkmod tlania-empty 5.0.0.1 yes none "menu_remove=empty"
: > "$R/var/www/db/tlania_empty.db"
run
check "empty database file without record: installed, never needs attention" \
    'grep -q "^tlania-dbprocess install .*tlania-empty" "$CALLS" && ! grep -qi "tlania-empty.*needs attention" "$T/out" && [ "$(rec tlania-empty)" = 5.0.0.1 ]'
rm -rf "$INST/tlania-empty" "$R/var/www/db/tlania_empty.db"; grep -v '^tlania-empty ' "$T/versions" > "$T/v.new"; mv "$T/v.new" "$T/versions"
rm -f "$STATE/tlania-empty.version"

# --- una sección con ignore_backup = yes (base de datos compartida, p. ej. [acl] de tlania-system) ----
mkmod tlania-shared 5.0.0.4 yes none "menu_remove=shared"
printf '[acl]\nignore_backup = yes\nengine = sqlite3\npath = /var/www/db\ndeletable = no\n' >> "$INST/tlania-shared/setup/db/db.info"
: > "$R/var/www/db/acl.db"
run
check "an existing database marked ignore_backup = yes does not block install" 'grep -q "^tlania-dbprocess install .*tlania-shared" "$CALLS" && [ "$(rec tlania-shared)" = 5.0.0.4 ]'

# --- F2: un enlace simbólico plantado como nombre de base de datos (asterisk es dueño de /var/www/db) ----
# un enlace colgante debe contar como una base de datos existente: install haría que root creara (y
# cambiara el dueño de) su destino
mkmod tlania-link 5.0.0.1 yes none "menu_remove=link"
ln -s "$T/victim/zz-owned.sh" "$R/var/www/db/tlania_link.db"
run
check "F2: dangling link as database name: never install" '! grep -q "tlania-dbprocess.*tlania-link" "$CALLS"'
check "F2: dangling link as database name: needs attention, no record" 'grep -qi "tlania-link.*needs attention" "$T/out" && [ ! -e "$STATE/tlania-link.version" ]'
check "F2: the link target was not created" '[ ! -e "$T/victim/zz-owned.sh" ]'
rm -rf "$INST/tlania-link" "$R/var/www/db/tlania_link.db"; grep -v '^tlania-link ' "$T/versions" > "$T/v.new"; mv "$T/v.new" "$T/versions"

# --- module.conf mal formado: ese módulo falla con un mensaje y los demás continúan ---------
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

# --- dbprocess falla en update: se conserva el registro anterior y se reintenta en la siguiente pasada ---
setver aaa-mod 5.0.0.9
STUB_FAIL=tlania-dbprocess run
check "failed update keeps the old record" '[ "$(rec aaa-mod)" = 5.0.0.8 ]'
run --check
check "--check exits 1 while the update is pending" '[ "$(rc)" = 1 ]'
run
check "next pass retries the update from the old record" 'grep -q "^tlania-dbprocess update .*aaa-mod.* 5.0.0-8 \[" "$CALLS" && [ "$(rec aaa-mod)" = 5.0.0.9 ]'

# --- el fallo de installer.php es un aviso: el registro se escribe de todos modos ------------
setver aaa-mod 5.0.0.10
STUB_FAIL=installer run
check "installer failure: warning printed, record written" 'grep -qi "warning.*installer" "$T/out" && [ "$(rec aaa-mod)" = 5.0.0.10 ]'

# --- pasada interrumpida tras dbprocess install, antes del registro: la siguiente nunca instala ---
mkmod tlania-kill 5.0.0.3 yes none "menu_remove=kill"
STUB_KILL=tlania-menumerge run
check "killed pass left no record" '[ ! -e "$STATE/tlania-kill.version" ]'
check "killed pass: the database was created" '[ -e "$R/var/www/db/tlania_kill.db" ]'
run
check "after a killed install the next pass runs update, not install" 'grep -q "^tlania-dbprocess update .*tlania-kill.* 5.0.0-3 \[" "$CALLS" && ! grep -q "^tlania-dbprocess install .*tlania-kill" "$CALLS"'
check "after a killed install the record is written" '[ "$(rec tlania-kill)" = 5.0.0.3 ]'

# --- remove: se quitan los menús, se conservan los datos y el registro ------------------------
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

# --- una eliminación de menú que falla se reintenta, nunca se registra como hecha ------------
mkmod tlania-mr 5.0.0.1 no none "menu_remove=mr_menu"
run; rm -rf "$INST/tlania-mr"
STUB_FAIL=tlania-menuremove run
check "failed menu removal: state not marked removed, pass exits non-zero" '[ ! -e "$STATE/tlania-mr.removed" ] && [ "$(rc)" != 0 ]'
run --check
check "--check exits 1 while the removal is pending" '[ "$(rc)" = 1 ]'
run
check "next pass retries the menu removal" 'grep -qx "tlania-menuremove mr_menu" "$CALLS" && [ -e "$STATE/tlania-mr.removed" ]'

# --- reinstalación tras remove (misma versión): update, nunca install -------------------------
mkmod aaa-mod 5.0.0.10 yes always "menu_remove=aaa_menu other_menu"
run
check "reinstall after remove: update, not install" 'grep -q "^tlania-dbprocess update .*aaa-mod.* 5.0.0-10 \[" "$CALLS" && ! grep -q "^tlania-dbprocess install" "$CALLS"'
check "reinstall after remove: menus merged again" 'grep -q "^tlania-menumerge $INST/aaa-mod/menu.xml$" "$CALLS"'
check "reinstall after remove: state back to installed" '[ ! -e "$STATE/aaa-mod.removed" ] && [ "$(rec aaa-mod)" = 5.0.0.10 ]'

# --- purge: archivo de petición -> dbprocess delete sobre la instantánea, se descarta el registro ----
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

# --- purge conserva una base de datos sqlite cuyo db.info dice deletable = no -----------------
DELETABLE=no mkmod tlania-keep 5.0.0.1 yes none "menu_remove=keep"
run; rm -rf "$INST/tlania-keep"; : > "$STATE/tlania-keep.purge"; run
check "purge: deletable = no keeps the sqlite database" '[ -e "$R/var/www/db/tlania_keep.db" ] && [ ! -e "$STATE/tlania-keep.version" ]'

# --- F5: SQL en cola mientras MariaDB está detenido queda pendiente, nunca se registra como aplicado ----
qmod() { # paquete versión: una base de datos sqlite y una mysql
    mkmod "$1" "$2" yes none "menu_remove=q"
    printf '[%s_m]\nignore_backup = no\nengine = mysql\npath = /var/lib/mysql\ndeletable = yes\n' "${1//-/_}" \
        >> "$INST/$1/setup/db/db.info"
}
qmod tlania-q 1.0.1
STUB_QUEUE=tlania_q_m run
check "F5: queued install: the warning names MariaDB not running" 'grep -q "tlania-q: MariaDB is not running: SQL queued" "$T/out"'
check "F5: queued install: the pass exits 1 (pending)" '[ "$(rc)" = 1 ]'
check "F5: queued install: menus merged, record and queue marker written" 'grep -q "^tlania-menumerge $INST/tlania-q/menu.xml$" "$CALLS" && [ "$(rec tlania-q)" = 1.0.1 ] && [ "$(cat "$STATE/tlania-q.queued")" = install ]'
check "F5: queued install: logged as pending, never ok" 'grep -q "tlania-q install pending" "$R/var/log/tlania/module-sync.log" && ! grep -q "tlania-q install ok" "$R/var/log/tlania/module-sync.log"'
run --check
check "F5: --check exits 1 while SQL is queued" '[ "$(rc)" = 1 ] && grep -q "pending: tlania-q (queued SQL)" "$T/out"'
STUB_QUEUE=tlania_q_m run
check "F5: MariaDB still down: retried (only the queued database), still pending" 'grep -q "^tlania-dbprocess install $STATE/tlania-q.retry \[tlania_q_m\]$" "$CALLS" && [ "$(rc)" = 1 ] && [ -e "$STATE/tlania-q.queued" ]'
check "F5: MariaDB still down: logged pending(MariaDB not running)" 'grep -q "tlania-q install pending(MariaDB not running)" "$R/var/log/tlania/module-sync.log"'
run
check "F5: MariaDB up: the next pass applies the queued database only" 'grep -q "^tlania-dbprocess install $STATE/tlania-q.retry \[tlania_q_m\]$" "$CALLS" && [ "$(grep -c "^tlania-dbprocess" "$CALLS")" = 1 ]'
check "F5: applied: marker gone, pass exits 0, logged" '[ ! -e "$STATE/tlania-q.queued" ] && [ ! -e "$STATE/tlania-q.queued.d" ] && [ "$(rc)" = 0 ] && grep -q "tlania-q install ok(queued SQL applied)" "$R/var/log/tlania/module-sync.log"'
run --check
check "F5: --check exits 0 once the queued SQL is applied" '[ "$(rc)" = 0 ]'
setver tlania-q 1.0.2
STUB_QUEUE=tlania_q_m run
check "F5: queued update keeps the version it updates from" '[ "$(cat "$STATE/tlania-q.queued")" = "update 1.0-1" ]'
rm -f "$SPOOL/tlania_q_m_update.sql"   # el primer arranque lo aplicó (tlania-admin-passwords)
run
check "F5: queued script consumed by the first boot: wait ends, no dbprocess call" '! grep -q "^tlania-dbprocess" "$CALLS" && [ ! -e "$STATE/tlania-q.queued" ] && [ "$(rc)" = 0 ]'
# en cola porque falta la cuenta asteriskuser que necesita su GRANT (MariaDB activo): el aviso
# y el registro lo dicen, nunca "MariaDB is not running"
qmod tlania-qa 1.0.1
STUB_QUEUE=tlania_qa_m STUB_QUEUE_WHY=asteriskuser run
check "asteriskuser reason: queued install: pending, the warning names the missing account" \
    '[ "$(rc)" = 1 ] && [ -e "$STATE/tlania-qa.queued" ] && grep -q "tlania-qa: the MariaDB account asteriskuser does not exist yet" "$T/out" && ! grep -q "tlania-qa: MariaDB is not running" "$T/out"'
STUB_QUEUE=tlania_qa_m STUB_QUEUE_WHY=asteriskuser run
check "asteriskuser reason: retry still without the account: logged pending(asteriskuser missing)" \
    '[ "$(rc)" = 1 ] && grep -q "tlania-qa install pending(asteriskuser missing)" "$R/var/log/tlania/module-sync.log" && ! grep -q "tlania-qa install pending(MariaDB not running)" "$R/var/log/tlania/module-sync.log"'
check "asteriskuser reason: no reasons file left in the state directory" '[ -z "$(find "$STATE" -name "*.reasons")" ]'
run
check "asteriskuser reason: the account exists: applied" '[ "$(rc)" = 0 ] && [ ! -e "$STATE/tlania-qa.queued" ]'
rm -rf "$INST/tlania-qa" "$STATE/tlania-qa".*; grep -v "^tlania-qa " "$T/versions" > "$T/v.new"; mv "$T/v.new" "$T/versions"
rm -rf "$INST/tlania-q"; : > "$STATE/tlania-q.purge"
STUB_QUEUE=tlania_q_m run
check "F5: purge with MariaDB down: request, record and snapshot kept (pending)" '[ -e "$STATE/tlania-q.purge" ] && [ -e "$STATE/tlania-q.version" ] && [ -d "$STATE/tlania-q.d" ] && [ "$(rc)" = 1 ]'
run --check
check "F5: --check exits 1 while the purge is pending" '[ "$(rc)" = 1 ]'
run
check "F5: next pass completes the purge" '[ -z "$(ls "$STATE" | grep "^tlania-q\.")" ] && [ "$(rc)" = 0 ]'

# --- FX-22: el reintento de un install en cola falla (GRANT antes de que exista asteriskuser) ----------
# dbprocess elimina el script de cola antes de ejecutarlo: un reintento fallido debe seguir pendiente y
# reintentarse, nunca darse por "aplicado por el primer arranque", y su base de datos a medio crear se descarta
qmod tlania-g 1.0.1
STUB_QUEUE=tlania_g_m run
check "FX-22: install queued while MariaDB is down" '[ "$(cat "$STATE/tlania-g.queued")" = install ]'
STUB_FAILMY=tlania_g_m run
check "FX-22: failed retry: pending (exit 1), queue marker kept" '[ "$(rc)" = 1 ] && [ -e "$STATE/tlania-g.queued" ] && [ ! -e "$SPOOL/tlania_g_m_install.sql" ]'
check "FX-22: failed retry: the database it half-created is rolled back" '[ ! -e "$R/var/lib/mysql/tlania_g_m" ] && grep -q "^tlania-dbprocess rollback .*\[tlania_g_m\]$" "$CALLS"'
STUB_FAILMY=tlania_g_m run
check "FX-22: spool script gone: the next pass still retries the database, never logs it applied" 'grep -q "^tlania-dbprocess install $STATE/tlania-g.retry \[tlania_g_m\]$" "$CALLS" && [ "$(rc)" = 1 ] && ! grep -q "tlania-g install ok" "$R/var/log/tlania/module-sync.log"'
: > "$ACCOUNT"
STUB_FAILMY=tlania_g_m run
check "FX-22: once the account exists the queued database is installed" 'grep -q "^tlania-dbprocess install $STATE/tlania-g.retry \[tlania_g_m\]$" "$CALLS" && [ "$(rc)" = 0 ] && [ ! -e "$STATE/tlania-g.queued" ] && grep -q "tlania-g install ok(queued SQL applied)" "$R/var/log/tlania/module-sync.log"'
rm -f "$ACCOUNT"; rm -rf "$INST/tlania-g"; : > "$STATE/tlania-g.purge"; run
UNIT=$top/debian/tlania-framework.tlania-module-sync.service
check "FX-22: the unit runs after the first boot (tlania-firstboot creates asteriskuser)" 'grep -Eq "^After=.*\btlania-firstboot\.service\b" "$UNIT" && grep -Eq "^After=.*\bmariadb\.service\b" "$UNIT"'

# --- T15.2c (b): un módulo de menú hijo nombrado antes que su módulo padre espera a que este se aplique ------
mkmod tlania-a-child 1.0.1 no none "menu_remove=cmenu"
mkmod tlania-b-parent 1.0.1 no none "menu_remove=pmenu"
setmenu tlania-a-child "cmenu:pmenu"
setmenu tlania-b-parent "pmenu: pmenu2:pmenu"
run
check "T15.2c(b): child and parent applied in one pass, exit 0" '[ "$(rc)" = 0 ] && [ "$(rec tlania-a-child)" = 1.0.1 ] && [ "$(rec tlania-b-parent)" = 1.0.1 ]'
check "T15.2c(b): the parent module's menu.xml is merged before the child's" 'merged_before tlania-b-parent tlania-a-child'
check "T15.2c(b): no menumerge failure logged" '! grep -q "failed(menumerge)" "$T/out"'
# un módulo cuyo menú padre pertenece a un módulo que no se puede aplicar espera (pendiente)
mkmod tlania-a-orphan 1.0.1 no none "menu_remove=omenu"
mkmod tlania-b-broken 1.0.1 no none "colour=blue"
setmenu tlania-a-orphan "omenu:bmenu"; setmenu tlania-b-broken "bmenu:"
run
check "T15.2c(b): child of a failing module: pending, its menu.xml not merged, no record" '[ "$(rc)" = 1 ] && ! grep -q "tlania-a-orphan/menu.xml" "$CALLS" && [ ! -e "$STATE/tlania-a-orphan.version" ] && grep -q "tlania-a-orphan wait pending(menu parent from tlania-b-broken)" "$T/out"'
mkmod tlania-b-broken 1.0.1 no none; setmenu tlania-b-broken "bmenu:"
run
check "T15.2c(b): once the parent module applies, the same pass applies the child after it" '[ "$(rc)" = 0 ] && [ "$(rec tlania-a-orphan)" = 1.0.1 ] && merged_before tlania-b-broken tlania-a-orphan'
# un elemento de menú dentro de un comentario XML (deshabilitado) no define nada: ese módulo no espera
echo pcm >> "$MENUDB"   # un menú que ya existe (p. ej. uno del framework)
mkmod tlania-a-cmt 1.0.1 no none "menu_remove=cmt"
mkmod tlania-b-cmt 1.0.1 no none "colour=blue"
setmenu tlania-a-cmt "cmt:pcm"
printf '<module><menulist>\n<!--\n  <menuitem menuid="pcm" desc="x" parent="" order="1"/>\n-->\n<menuitem menuid="bcmt" desc="x" parent="" order="1"/>\n</menulist></module>\n' > "$INST/tlania-b-cmt/menu.xml"
run
check "T15.2c(b): a commented-out menu item is no parent: the module is applied" '[ "$(rec tlania-a-cmt)" = 1.0.1 ] && ! grep -q "tlania-a-cmt wait" "$T/out"'
rm -rf "$INST/tlania-b-cmt"; run
# un ciclo de menús padre nunca bloquea la pasada: orden por nombre, como antes
mkmod tlania-loop1 1.0.1 no none; mkmod tlania-loop2 1.0.1 no none
setmenu tlania-loop1 "l1:l2"; setmenu tlania-loop2 "l2:l1"
run
check "T15.2c(b): a loop of menu parents ends (both attempted, in name order)" 'merged_before tlania-loop1 tlania-loop2 && [ "$(rc)" = 1 ]'
rm -rf "$INST/tlania-loop1" "$INST/tlania-loop2"; run

# --- T15.2c (a): un módulo cuyo paquete solo está desempaquetado se difiere -------------------------------
mkmod tlania-a-unp 1.0.1 yes none "menu_remove=umenu"
mkmod tlania-a-uchild 1.0.1 no none "menu_remove=ucmenu"
setmenu tlania-a-unp "umenu:"; setmenu tlania-a-uchild "ucmenu:umenu"
setstatus tlania-a-unp unpacked
run --rearm
check "T15.2c(a): unpacked package: nothing applied (no dbprocess, no menu, no record)" '! grep -q "tlania-a-unp" "$CALLS" && [ ! -e "$STATE/tlania-a-unp.version" ] && [ ! -e "$R/var/www/db/tlania_a_unp.db" ]'
check "T15.2c(a): its child module waits (pending), not merged" '! grep -q "tlania-a-uchild/menu.xml" "$CALLS" && [ ! -e "$STATE/tlania-a-uchild.version" ]'
check "T15.2c(a): logged as deferred, the pass exits 1" 'grep -q "tlania-a-unp install deferred(package not configured yet)" "$R/var/log/tlania/module-sync.log" && [ "$(rc)" = 1 ]'
check "T15.2c(a): --rearm activates the tlania-framework trigger once" '[ "$(grep -c "^dpkg-trigger --no-await /usr/share/tlania/module_installer$" "$CALLS")" = 1 ]'
run --check
check "T15.2c(a): --check names the unconfigured package" 'grep -q "pending: tlania-a-unp (install, package not configured)" "$T/out" && [ "$(rc)" = 1 ]'
run
check "T15.2c(a): without --rearm (the triggered pass) no trigger is activated" '! grep -q "^dpkg-trigger" "$CALLS" && [ ! -e "$STATE/tlania-a-unp.version" ]'
setstatus tlania-a-unp installed
run
check "T15.2c(a): once configured, the next pass applies it and then its child" '[ "$(rc)" = 0 ] && [ "$(rec tlania-a-unp)" = 1.0.1 ] && [ "$(rec tlania-a-uchild)" = 1.0.1 ] && merged_before tlania-a-unp tlania-a-uchild && ! grep -q "^dpkg-trigger" "$CALLS"'
setstatus tlania-a-unp half-configured
run --rearm
check "T15.2c(a): unconfigured but nothing to do (same version applied): no deferral, no trigger" '[ "$(rc)" = 0 ] && [ ! -s "$CALLS" ]'
setstatus tlania-a-unp triggers-pending; setver tlania-a-unp 1.0.2
run
check "T15.2c(a): triggers-pending counts as configured" '[ "$(rec tlania-a-unp)" = 1.0.2 ] && [ "$(rc)" = 0 ]'

# --- T15.2c (a): una primera instalación que falla se revierte y se reintenta, nunca "attention" ----------
mkmod tlania-acct 1.0.1 yes none "menu_remove=acct"
STUB_FAILDB=tlania_acct run
check "T15.2c: failed install: no record, the pass exits 1" '[ "$(rc)" = 1 ] && [ ! -e "$STATE/tlania-acct.version" ]'
check "T15.2c: failed install: rolled back with the db.info it installed, no database left" 'grep -q "^tlania-dbprocess rollback $STATE/tlania-acct.installing.d \[tlania_acct\]$" "$CALLS" && [ ! -e "$R/var/www/db/tlania_acct.db" ] && [ ! -e "$STATE/tlania-acct.installing" ]'
check "T15.2c: failed install: no menu merged, logged as rolled back" '! grep -q "tlania-acct/menu.xml" "$CALLS" && grep -q "tlania-acct install rolled-back" "$R/var/log/tlania/module-sync.log"'
run --check
check "T15.2c: --check: pending install (not needs attention)" 'grep -q "pending: tlania-acct (install)" "$T/out"'
STUB_FAILDB=tlania_acct run
check "T15.2c: still failing: install tried again, never needs attention" 'grep -q "^tlania-dbprocess install .*tlania-acct" "$CALLS" && ! grep -qi "needs attention" "$T/out" && [ ! -e "$R/var/www/db/tlania_acct.db" ]'
: > "$ACCOUNT"
STUB_FAILDB=tlania_acct run
check "T15.2c: the account exists now: the next pass installs it" '[ "$(rc)" = 0 ] && [ "$(rec tlania-acct)" = 1.0.1 ] && [ -e "$R/var/www/db/tlania_acct.db" ] && grep -q "tlania-acct install ok" "$R/var/log/tlania/module-sync.log"'
rm -f "$ACCOUNT"
# rollback con MariaDB detenido: la marca se queda, la siguiente pasada revierte e instala
mkmod tlania-acct2 1.0.1 yes none "menu_remove=acct2"
STUB_FAILDB=tlania_acct2 STUB_ROLLBACK_RC=3 run
check "T15.2c: rollback pending (MariaDB down): marker kept, pending" '[ -e "$STATE/tlania-acct2.installing" ] && [ "$(rc)" = 1 ] && grep -q "tlania-acct2 install pending(rollback" "$T/out"'
run --check
check "T15.2c: --check: install after rollback" 'grep -q "pending: tlania-acct2 (install after rollback)" "$T/out"'
run
check "T15.2c: next pass: rollback, then install" 'grep -q "^tlania-dbprocess rollback $STATE/tlania-acct2.installing.d" "$CALLS" && grep -q "^tlania-dbprocess install .*tlania-acct2" "$CALLS" && [ "$(rec tlania-acct2)" = 1.0.1 ] && [ ! -e "$STATE/tlania-acct2.installing" ]'
# pasada interrumpida dentro de dbprocess install (base de datos a medio crear, sin registro): rollback + install
mkmod tlania-kill2 1.0.1 yes none "menu_remove=kill2"
STUB_KILL=tlania-dbprocess run
check "T15.2c: killed inside dbprocess install: marker left, no record" '[ -e "$STATE/tlania-kill2.installing" ] && [ ! -e "$STATE/tlania-kill2.version" ]'
run
check "T15.2c: after the killed install the next pass rolls back and installs (no attention)" '[ "$(rc)" = 0 ] && grep -q "^tlania-dbprocess rollback .*tlania-kill2" "$CALLS" && [ "$(rec tlania-kill2)" = 1.0.1 ] && ! grep -qi attention "$T/out"'
# una instalación fallida de un módulo quitado antes del reintento: se revierte y no queda nada
mkmod tlania-gone 1.0.1 yes none "menu_remove=gone"
STUB_FAILDB=tlania_gone STUB_ROLLBACK_RC=3 run
rm -rf "$INST/tlania-gone"
run
check "T15.2c: module removed with a pending rollback: rolled back, no state left" '[ "$(rc)" = 0 ] && [ -z "$(ls "$STATE" | grep "^tlania-gone\.")" ] && [ ! -e "$R/var/www/db/tlania_gone.db" ]'

# --- F3: un archivo de candado plantado en /run/lock (escribible por todos) nunca bloquea la pasada ----
: > "$R/run/lock/tlania-module-sync.lock"; chmod 000 "$R/run/lock/tlania-module-sync.lock"
mkmod tlania-lock 5.0.0.1 no none
run
check "F3: a planted /run/lock file does not stop the pass" '[ "$(rc)" = 0 ] && [ "$(rec tlania-lock)" = 5.0.0.1 ]'
check "F3: the lock lives in the root-only state directory" '[ -f "$STATE/.lock" ]'
rm -f "$R/run/lock/tlania-module-sync.lock"

# --- candado: una segunda pasada espera y luego se rinde con un mensaje claro ------------------
( flock 9; sleep 5 ) 9>> "$STATE/.lock" &
sleep 0.5
run
check "lock held: pass gives up with a clear message" '[ "$(rc)" != 0 ] && grep -qi "another tlania-module-sync" "$T/out"'
wait

# --- el programa en sí --------------------------------------------------------------------------
check "POSIX sh: dash parses it" 'sh -n "$SYNC"'
check "unknown option refused" 'sh "$SYNC" --bogus >/dev/null 2>&1; [ $? = 2 ]'
finish
