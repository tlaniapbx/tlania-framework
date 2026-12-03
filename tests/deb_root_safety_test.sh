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
# root nunca confía en una ruta que asterisk pueda cambiar, nunca muestra un secreto en argv, y un
# sitio HTTPS editado nunca detiene una actualización: sondas de ataque ejecutadas contra
# el tlania-framework instalado:
#   F1  templates_c reemplazado por asterisk con un enlace a un directorio de root: una actualización
#       (postinst) y tlania-menumerge dejan intacto el destino
#   F2  un enlace colgante plantado como nombre de base de datos de un módulo: instalar el módulo no crea ni
#       cambia el dueño de nada a través de él (el módulo queda en "needs attention"); tlania-dbprocess lo rechaza
#   F3  un archivo de candado creado de antemano por asterisk en /run/lock no detiene la pasada de módulos
#   F6  tlania-ssl.conf editado como lo hacen los ayudantes de certificados (ServerName) sobrevive a una
#       actualización no interactiva a un paquete cuya plantilla cambió (ucf, sin preguntas)
#   F7  ninguna contraseña de root de MariaDB en argv mientras se instala un módulo mysql (escaneo con ps)
#   SDB un enlace plantado por asterisk como nombre de una base de datos de secretos (email.db) que apunta al exterior:
#       postinst nunca cambia el modo ni el dueño del destino; los archivos reales quedan en 0640
#       (lintian recursive-privilege-change: sin find -exec chmod, sin chmod -R)
#   - search_ami_admin_pwd: un enlace plantado como /etc/asterisk/manager.conf nunca se escribe
# T15.2b (advertencias de la revisión de 5.0.0.31):
#   R1-001  con default-ssl de Debian también habilitado, tlania-ssl es el host *:443 predeterminado
#   R3-001  search_ami_admin_pwd: el manager.conf de asterisk recibe el usuario admin (salida 1); uno
#           de root nunca se escribe y falla con un mensaje claro (salida 2, nada registrado)
#   R3-002  search_ami_admin_pwd se niega (salida 2) sin la extensión posix o sin el usuario
#           asterisk en lugar de continuar como root
#   R3-003  tlania-dbprocess como root en un directorio solo de root: el nuevo .db es de asterisk
#   R3-004  tlania-dbprocess sale con 3 (en cola, pendiente) para una base de datos mysql con MariaDB detenido
#   R3-005  postinst configure tiene éxito sin /etc/apache2/sites-available
# Se ejecuta como root en un sistema donde el paquete está instalado (.github/ci/asroot) y necesita los
# paquetes construidos en $TLANIA_DEB_DIR (exportado por .github/ci/deb13.sh). Restaura lo que
# cambia; falla, nunca omite, cuando falta un requisito.
# Uso: bash tests/deb_root_safety_test.sh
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
    rm -f /var/www/db/zzrslink.db "$PROFILE" /etc/zz-tlania-test-sdbvictim
    [ -f "$T/sdb-email" ] && rm -f /var/www/db/email.db
    [ -f "$T/sdb-ftp" ] && rm -f /var/www/db/FTP.db
    [ -L "$TC" ] && rm -f "$TC" && runuser -u asterisk -- mkdir -p "$TC"
    rm -rf "$V1" "$V2" /etc/zz-tlania-test-victim /var/lib/zz-tlania-test-rootdb
    rm -f /var/spool/tlania-mysqldbscripts/zzrsq_install.sql
    [ -f "$T/passwd.orig" ] && cp -a "$T/passwd.orig" /etc/passwd
    [ -d "$T/sites-available.orig" ] && [ ! -d /etc/apache2/sites-available ] && mv "$T/sites-available.orig" /etc/apache2/sites-available
    [ -d "$T/ucf.orig" ] && rm -rf /var/lib/ucf && cp -a "$T/ucf.orig" /var/lib/ucf
    [ -f "$T/helper-moved" ] && mv "$T/apache2-maintscript-helper" /usr/share/apache2/apache2-maintscript-helper
    [ -f "$T/ssl-pair-created" ] && rm -f /etc/ssl/tlania/tlania.crt /etc/ssl/tlania/tlania.key
    [ -f "$T/default-ssl-enabled" ] && a2dissite -q default-ssl >/dev/null 2>&1
    [ -f "$T/tlania-ssl-enabled" ] && a2dissite -q tlania-ssl >/dev/null 2>&1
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

# --- F1: la caché de Smarty reemplazada por un enlace a un directorio de root -----------------------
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

# --- SDB: un enlace plantado como nombre de una base de datos de secretos (secret_db_modes del postinst) ----
SV=/etc/zz-tlania-test-sdbvictim
printf 'root file\n' > "$SV"; chown root:root "$SV"; chmod 0644 "$SV"
if [ ! -e /var/www/db/email.db ] && [ ! -L /var/www/db/email.db ]; then
    runuser -u asterisk -- ln -s "$SV" /var/www/db/email.db && : > "$T/sdb-email"
fi
if [ ! -e /var/www/db/FTP.db ] && [ ! -L /var/www/db/FTP.db ]; then
    runuser -u asterisk -- sh -c 'umask 077; : > /var/www/db/FTP.db' && : > "$T/sdb-ftp"
fi
runuser -u asterisk -- chmod 0664 /var/www/db/acl.db
check "SDB: email.db is a link planted by asterisk, FTP.db 0600, acl.db 0664 (setup)" \
    '[ -L /var/www/db/email.db ] && [ -f "$T/sdb-ftp" ] && [ "$(stat -c %a /var/www/db/acl.db)" = 664 ]'
dpkg -i "$main" > "$T/out" 2>&1; rc=$?
check "SDB: reinstall (postinst configure) succeeds" '[ "$rc" = 0 ]'
check "SDB: the target of the planted email.db link keeps root:root 0644 and its content" \
    '[ "$(stat -c "%U:%G %a" "$SV")" = "root:root 644" ] && [ "$(cat "$SV")" = "root file" ]'
check "SDB: the link itself is left as asterisk planted it" '[ -L /var/www/db/email.db ] && [ "$(readlink /var/www/db/email.db)" = "$SV" ]'
check "SDB: acl.db 0664 -> asterisk:asterisk 0640" '[ "$(stat -c "%U:%G %a" /var/www/db/acl.db)" = "asterisk:asterisk 640" ]'
check "SDB: FTP.db stricter 0600 kept" '[ "$(stat -c "%U:%G %a" /var/www/db/FTP.db)" = "asterisk:asterisk 600" ]'
# lintian une las líneas continuadas antes de comparar; esta comprobación también
check "SDB: no recursive or find-driven mode/owner change in the maintainer scripts (lintian)" \
    '! cat /var/lib/dpkg/info/tlania-framework.postinst /var/lib/dpkg/info/tlania-framework.postrm /var/lib/dpkg/info/tlania-framework.prerm \
        | sed -e :a -e "/\\\\\$/N; s/\\\\\n//; ta" | grep -qE "(chmod|chown).*(-R|--recursive)|find.*exec.*(chmod|chown)"'
[ -f "$T/sdb-email" ] && rm -f /var/www/db/email.db "$T/sdb-email"
[ -f "$T/sdb-ftp" ] && rm -f /var/www/db/FTP.db "$T/sdb-ftp"
rm -f "$SV"

# --- F2: un enlace colgante plantado como nombre de base de datos de un módulo -----------------------------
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

# --- F3: un archivo de candado creado de antemano en /run/lock por otro usuario -------------------------------
mkdir -p /run/lock; rm -f /run/lock/tlania-module-sync.lock
runuser -u asterisk -- sh -c 'umask 077; : > /run/lock/tlania-module-sync.lock'
mkmoddeb "$T" tlania-zz-rslock 1.0.1 zzrslock sqlite3 no
dpkg -i "$T/tlania-zz-rslock_1.0.1.deb" > "$T/out" 2>&1
check "F3: the pass still applies a module" '[ "$(cat "$STATE/tlania-zz-rslock.version" 2>/dev/null)" = 1.0.1 ] && tail -1 "$LOG" | grep -q "tlania-zz-rslock install ok"'
check "F3: the lock lives in the root-only state directory" '[ -f "$STATE/.lock" ] && [ "$(stat -c %U:%a "$STATE")" = root:755 ]'
dpkg --purge tlania-zz-rslock >/dev/null 2>&1; rm -f /run/lock/tlania-module-sync.lock

# --- F7: ningún secreto en argv mientras se instala un módulo mysql ---------------------------------------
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

# --- search_ami_admin_pwd: /etc/asterisk pertenece a asterisk -----------------------------------
if [ ! -d /etc/asterisk ]; then install -d -o asterisk -g asterisk -m 0775 /etc/asterisk; : > "$T/asterisk-created"; fi
[ -e /etc/asterisk/manager.conf ] && cp -a /etc/asterisk/manager.conf "$T/manager.orig"
rm -f /etc/asterisk/manager.conf
printf 'not a manager file\n' > /etc/zz-tlania-test-victim; chmod 0644 /etc/zz-tlania-test-victim
runuser -u asterisk -- ln -s /etc/zz-tlania-test-victim /etc/asterisk/manager.conf
grep -v '^amiadminpwd' "$T/tlania.conf.orig" > /etc/tlania.conf 2>/dev/null || : > /etc/tlania.conf
search_ami_admin_pwd > "$T/out" 2>&1; rc=$?
check "search_ami_admin_pwd never writes through a planted manager.conf link" '[ "$(cat /etc/zz-tlania-test-victim)" = "not a manager file" ]'
check "search_ami_admin_pwd never chowns the link target" '[ "$(stat -c %U /etc/zz-tlania-test-victim)" = root ]'
check "R3-001: the planted link fails loudly (exit 2), no key recorded" '[ "$rc" = 2 ] && grep -q "^ERR: cannot write /etc/asterisk/manager.conf" "$T/out" && ! grep -q "^amiadminpwd" /etc/tlania.conf'
rm -f /etc/asterisk/manager.conf
noadmin='[general]\nenabled = yes\n'
# R3-001: manager.conf de root (0644, p. ej. conffile de otro paquete): nunca se escribe como root
printf '%b' "$noadmin" > /etc/asterisk/manager.conf; chown root:root /etc/asterisk/manager.conf; chmod 0644 /etc/asterisk/manager.conf
cp -a /etc/asterisk/manager.conf "$T/mgr-root"
grep -v '^amiadminpwd' "$T/tlania.conf.orig" > /etc/tlania.conf 2>/dev/null || : > /etc/tlania.conf
search_ami_admin_pwd > "$T/out" 2>&1; rc=$?
check "R3-001: root-owned manager.conf: exit 2 with a message" '[ "$rc" = 2 ] && grep -q "^ERR: cannot write /etc/asterisk/manager.conf as asterisk" "$T/out"'
check "R3-001: root-owned manager.conf left unchanged, no key recorded" 'cmp -s /etc/asterisk/manager.conf "$T/mgr-root" && [ "$(stat -c %U /etc/asterisk/manager.conf)" = root ] && ! grep -q "^amiadminpwd" /etc/tlania.conf'
# R3-001: manager.conf de asterisk: se agrega el usuario admin (como asterisk)
rm -f /etc/asterisk/manager.conf
runuser -u asterisk -- sh -c "printf '$noadmin' > /etc/asterisk/manager.conf"
grep -v '^amiadminpwd' "$T/tlania.conf.orig" > /etc/tlania.conf 2>/dev/null || : > /etc/tlania.conf
search_ami_admin_pwd > "$T/out" 2>&1; rc=$?
check "R3-001: asterisk-owned manager.conf: admin user added, exit 1 (changed)" '[ "$rc" = 1 ] && grep -q "^\[admin\]" /etc/asterisk/manager.conf && [ "$(stat -c %U /etc/asterisk/manager.conf)" = asterisk ]'
check "R3-001: the key is recorded in /etc/tlania.conf" 'grep -q "^amiadminpwd=" /etc/tlania.conf'
# R3-002: sin la extensión posix (php -n no carga ningún ini de extensiones) o sin el usuario asterisk: se rechaza
rm -f /etc/asterisk/manager.conf
runuser -u asterisk -- sh -c "printf '$noadmin' > /etc/asterisk/manager.conf"
cp -a /etc/asterisk/manager.conf "$T/mgr-ast"
grep -v '^amiadminpwd' "$T/tlania.conf.orig" > /etc/tlania.conf 2>/dev/null || : > /etc/tlania.conf
php -n -r 'exit(function_exists("posix_geteuid") ? 1 : 0);'; noposix=$?
check "R3-002: php -n has no posix extension (precondition)" '[ "$noposix" = 0 ]'
php -n /usr/bin/search_ami_admin_pwd > "$T/out" 2>&1; rc=$?
check "R3-002: without posix as root: exit 2, message, nothing written" '[ "$rc" = 2 ] && grep -q "posix extension is missing" "$T/out" && cmp -s /etc/asterisk/manager.conf "$T/mgr-ast" && ! grep -q "^amiadminpwd" /etc/tlania.conf'
cp -a /etc/passwd "$T/passwd.orig"
sed -i 's/^asterisk:/zzasterisk-hidden:/' /etc/passwd
search_ami_admin_pwd > "$T/out" 2>&1; rc=$?
cp -a "$T/passwd.orig" /etc/passwd; rm -f "$T/passwd.orig"
check "R3-002: without the asterisk user as root: exit 2, message, nothing written" '[ "$rc" = 2 ] && grep -q "user asterisk does not exist" "$T/out" && cmp -s /etc/asterisk/manager.conf "$T/mgr-ast" && ! grep -q "^amiadminpwd" /etc/tlania.conf'

# --- R3-003: tlania-dbprocess como root, ruta de db.info en un directorio solo de root ----------------
RD=/var/lib/zz-tlania-test-rootdb
install -d -o root -g root -m 0755 "$RD"
mkdir -p "$T/db3/install/zzrootdb"
printf '[zzrootdb]\nignore_backup = yes\nengine = sqlite3\npath = %s\n' "$RD" > "$T/db3/db.info"
echo 'CREATE TABLE t (a INTEGER);' > "$T/db3/install/zzrootdb/1_schema.sql"
tlania-dbprocess install "$T/db3" > "$T/out" 2>&1; rc=$?
check "R3-003: install in a root-only directory succeeds" '[ "$rc" = 0 ] && [ -f "$RD/zzrootdb.db" ]'
check "R3-003: the new database belongs to asterisk:asterisk" '[ "$(stat -c %U:%G "$RD/zzrootdb.db")" = asterisk:asterisk ]'
rm -f "$RD/zzrootdb.db"; ln -s /etc/zz-tlania-test-victim "$RD/zzrootdb.db"
tlania-dbprocess install "$T/db3" > "$T/out" 2>&1; rc=$?
check "R3-003: a link there is still refused, target untouched" '[ "$rc" = 1 ] && grep -q "symbolic link" "$T/out" && [ "$(stat -c %U /etc/zz-tlania-test-victim)" = root ]'
rm -rf "$RD"

# --- R3-004: tlania-dbprocess sale con 3 para una base de datos mysql mientras MariaDB está detenido ----
mkdir -p "$T/db4/install/zzrsq"
printf '[zzrsq]\nignore_backup = yes\nengine = mysql\n' > "$T/db4/db.info"
echo 'CREATE TABLE t (a INT);' > "$T/db4/install/zzrsq/1_schema.sql"
db_stop
tlania-dbprocess install "$T/db4" > "$T/out" 2>&1; rc=$?
check "R3-004: MariaDB down: exit 3 (queued), the script is in the spool" '[ "$rc" = 3 ] && [ -f /var/spool/tlania-mysqldbscripts/zzrsq_install.sql ]'
rm -f /var/spool/tlania-mysqldbscripts/zzrsq_install.sql
db_start >/dev/null 2>&1

# --- R3-005: postinst configure sin /etc/apache2/sites-available (apache2 desaparecido) ----------------
# como en una primera instalación (sin registro de ucf del sitio): de lo contrario ucf solo diría "not
# replacing deleted config file"; su estado se restaura después
cp -a /var/lib/ucf "$T/ucf.orig"
ucf --purge /etc/apache2/sites-available/tlania-ssl.conf; ucfr --purge tlania-framework /etc/apache2/sites-available/tlania-ssl.conf
mv /etc/apache2/sites-available "$T/sites-available.orig"
if [ -e /usr/share/apache2/apache2-maintscript-helper ]; then
    mv /usr/share/apache2/apache2-maintscript-helper "$T/"; : > "$T/helper-moved"
fi
# como lo ejecuta dpkg (la parte de debhelper llama a dpkg-trigger, que necesita el entorno del script del mantenedor)
DPKG_MAINTSCRIPT_PACKAGE=tlania-framework DPKG_MAINTSCRIPT_NAME=postinst DPKG_MAINTSCRIPT_ARCH=all \
    /var/lib/dpkg/info/tlania-framework.postinst configure "$ver" > "$T/out" 2>&1; rc=$?
check "R3-005: postinst configure succeeds without sites-available" '[ "$rc" = 0 ] && grep -q "sites-available is missing" "$T/out"'
check "R3-005: nothing created in its place" '[ ! -e /etc/apache2/sites-available ]'
mv "$T/sites-available.orig" /etc/apache2/sites-available
rm -rf /var/lib/ucf; cp -a "$T/ucf.orig" /var/lib/ucf; rm -rf "$T/ucf.orig"
[ -f "$T/helper-moved" ] && mv "$T/apache2-maintscript-helper" /usr/share/apache2/apache2-maintscript-helper && rm -f "$T/helper-moved"

# --- R1-001: default-ssl de Debian también habilitado: tlania-ssl sigue siendo el host *:443 predeterminado ----
if [ ! -f /etc/ssl/tlania/tlania.crt ] && [ ! -f /etc/ssl/tlania/tlania.key ]; then
    mkdir -p /etc/ssl/tlania
    openssl req -x509 -newkey rsa:2048 -nodes -subj /CN=tlania-r1-test -days 2 \
        -keyout /etc/ssl/tlania/tlania.key -out /etc/ssl/tlania/tlania.crt >/dev/null 2>&1
    : > "$T/ssl-pair-created"
fi
[ -e /etc/apache2/sites-enabled/default-ssl.conf ] || { a2ensite -q default-ssl >/dev/null; : > "$T/default-ssl-enabled"; }
[ -e /etc/apache2/sites-enabled/tlania-ssl.conf ] || { a2ensite -q tlania-ssl >/dev/null; : > "$T/tlania-ssl-enabled"; }
apache2ctl -S > "$T/vhosts" 2>&1
check "R1-001: both sites enabled, configuration valid" 'apache2ctl configtest >/dev/null 2>&1'
check "R1-001: the default *:443 server is tlania-ssl, default-ssl comes after it" \
    'grep -qE "default server .*/tlania-ssl.conf:" "$T/vhosts" && [ "$(grep -c "tlania-ssl.conf" "$T/vhosts")" = 2 ] && grep -q "namevhost .*default-ssl.conf" "$T/vhosts"'
if command -v systemctl >/dev/null && systemctl is-active --quiet apache2 && command -v curl >/dev/null; then
    systemctl reload apache2; sleep 1
    want=$(openssl x509 -noout -subject -in /etc/ssl/tlania/tlania.crt | sed 's/^subject= *//')
    got=$(curl -vsk https://127.0.0.1/ -o /dev/null 2>&1 | sed -n 's/^\*  subject: //p')
    check "R1-001: https://127.0.0.1/ answers with the Tlania certificate ($got)" '[ -n "$got" ] && [ "$(echo "$got" | tr -d " ")" = "$(echo "$want" | tr -d " ")" ]'
fi
[ -f "$T/default-ssl-enabled" ] && a2dissite -q default-ssl >/dev/null && rm -f "$T/default-ssl-enabled"
[ -f "$T/tlania-ssl-enabled" ] && a2dissite -q tlania-ssl >/dev/null && rm -f "$T/tlania-ssl-enabled"
[ -f "$T/ssl-pair-created" ] && rm -f /etc/ssl/tlania/tlania.crt /etc/ssl/tlania/tlania.key "$T/ssl-pair-created"
if command -v systemctl >/dev/null && systemctl is-active --quiet apache2; then systemctl reload apache2; fi

# --- F6: tlania-ssl.conf editado por un ayudante de certificados, y luego una actualización no interactiva ------
SITE=/etc/apache2/sites-available/tlania-ssl.conf
check "F6: the HTTPS site is registered with ucf, not a dpkg conffile" \
    '[ "$(ucfq -w "$SITE" | cut -d: -f2)" = tlania-framework ] && ! dpkg-query -W -f="\${Conffiles}\n" tlania-framework | grep -v obsolete | grep -q " $SITE "'
cp -a "$SITE" "$T/site.orig"
sed -i '/^<VirtualHost _default_:443>/a\    ServerName pbx.example.test' "$SITE"
nv="${ver}+t1"
dpkg-deb -R "$main" "$T/up"
sed -i "s/^Version: .*/Version: $nv/" "$T/up/DEBIAN/control"
tpl=$T/up/usr/share/tlania-framework/tlania-ssl.conf
[ -f "$tpl" ] || tpl=$T/up$SITE   # 5.0.0.30 instalaba el sitio como un conffile de dpkg
echo '# changed by the next version' >> "$tpl"
dpkg-deb --root-owner-group -b "$T/up" "$T/up.deb" >/dev/null
dpkg -i "$T/up.deb" < /dev/null > "$T/out" 2>&1; rc=$?
check "F6: non-interactive upgrade with a changed template succeeds (no prompt)" '[ "$rc" = 0 ] && [ "$(dpkg-query -W -f="\${db:Status-Abbrev}" tlania-framework)" = "ii " ]'
check "F6: ServerName inserted by the helper kept" 'grep -q "ServerName pbx.example.test" "$SITE"'
check "F6: the new template is left next to it (.ucf-dist)" 'grep -q "changed by the next version" "$SITE.ucf-dist"'
dpkg -i "$main" < /dev/null > "$T/out" 2>&1; rc=$?
check "F6: back to the tested version, non-interactive" '[ "$rc" = 0 ] && [ "$(dpkg-query -W -f="\${Version}" tlania-framework)" = "$ver" ]'
# la degradación deja el registro más nuevo (la pasada nunca degrada): se restaura el real
echo "$ver" > "$STATE/tlania-framework.version"
cp -a "$T/site.orig" "$SITE"; rm -f "$SITE.ucf-dist" "$SITE.ucf-old"
check "tlania-module-sync --check exits 0 at the end" 'tlania-module-sync --check >/dev/null'
finish
