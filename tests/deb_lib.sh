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
# Ayudantes compartidos por las pruebas de root de los paquetes instalados (deb_root_safety_test.sh,
# deb_trigger_lifecycle_test.sh): paquetes de módulo desechables y un MariaDB que se puede detener e
# iniciar con o sin systemd (el trabajo de GitHub ejecuta debian:13 sin systemd). Se carga con source, no es
# una prueba (su nombre no termina en _test.sh).
# shellcheck disable=SC2034  # la prueba que lo carga lee las variables

# mkmoddeb <dir> <pkg> <versión> <db> <motor sqlite3|mysql> <ignore_backup yes|no> [instalador]
#          [deletable yes|no]
# -> <dir>/<pkg>_<versión>.deb: la forma de un módulo real (directorio instalador, module.conf,
# menu.xml, setup/db con db.info, la petición de purga del postrm de la guía de empaquetado)
# Entorno: MKMOD_PARENT el menú padre de su elemento de menú (por omisión system); MKMOD_SQL SQL
# adicional que se agrega al script de instalación (p. ej. un GRANT a una cuenta creada después)
mkmoddeb() {
    local out=$1 p=$2 v=$3 db=$4 eng=$5 ign=$6 inst=${7:-none} del=${8:-yes} r d
    r=$(mktemp -d); d=$r/usr/share/tlania/module_installer/$p
    mkdir -p "$r/DEBIAN" "$d/setup/db/install/$db" "$d/setup/db/update/$db/version_sql"
    cat > "$r/DEBIAN/control" <<CTL
Package: $p
Version: $v
Architecture: all
Maintainer: Tlania CI <ci@invalid>
Depends: tlania-framework
Description: throwaway module for the tlania-framework root tests
 Not shipped.
CTL
    cat > "$r/DEBIAN/postrm" <<SCRIPT
#!/bin/sh
set -e
case "\$1" in
    purge)
        if [ -d /var/lib/tlania/modules ]; then
            : > /var/lib/tlania/modules/$p.purge
            if command -v dpkg-trigger >/dev/null; then
                dpkg-trigger --no-await /usr/share/tlania/module_installer || true
            fi
        fi
        ;;
    remove|upgrade|failed-upgrade|abort-install|abort-upgrade|disappear) ;;
    *) echo "postrm called with unknown argument '\$1'" >&2; exit 1 ;;
esac
exit 0
SCRIPT
    chmod 755 "$r/DEBIAN/postrm"
    printf 'menu_remove=m%s\nmenu_obsolete=\ninstaller=%s\ndb=setup/db\n' "$db" "$inst" > "$d/module.conf"
    cat > "$d/menu.xml" <<XML
<?xml version="1.0" encoding="UTF-8"?>
<module>
  <menulist>
    <menuitem menuid="m$db" desc="Test $db" parent="${MKMOD_PARENT:-system}" order="99">
      <permissions>
        <group id="1" name="administrator" desc="total access"/>
      </permissions>
    </menuitem>
  </menulist>
</module>
XML
    if [ "$eng" = mysql ]; then
        printf '[%s]\nignore_backup = %s\nengine = mysql\npath = /var/lib/mysql\ndeletable = yes\n' "$db" "$ign" > "$d/setup/db/db.info"
        printf 'CREATE DATABASE %s;\nUSE %s;\nCREATE TABLE t (id INTEGER PRIMARY KEY, v TEXT);\nINSERT INTO t VALUES (1, %s);\n' \
            "$db" "$db" "'seed'" > "$d/setup/db/install/$db/1_schema.sql"
        [ -z "${MKMOD_SQL:-}" ] || printf '%s\n' "$MKMOD_SQL" >> "$d/setup/db/install/$db/1_schema.sql"
        mkdir -p "$d/setup/db/delete/$db"
        printf 'DROP DATABASE IF EXISTS %s;\n' "$db" > "$d/setup/db/delete/$db/1_drop.sql"
    else
        printf '[%s]\nignore_backup = %s\nengine = sqlite3\npath = /var/www/db\ndeletable = %s\n' "$db" "$ign" "$del" > "$d/setup/db/db.info"
        printf 'CREATE TABLE t (id INTEGER PRIMARY KEY, v TEXT);\nINSERT INTO t VALUES (1, %s);\n' "'seed'" \
            > "$d/setup/db/install/$db/1_schema.sql"
    fi
    # install aplica todos los scripts de actualización incluidos: solo la segunda versión incluye 1.0-1 -> 1.0-2
    if [ "$v" = 1.0.2 ]; then
        printf "INSERT INTO t VALUES (2, 'from-1.0-1');\n" > "$d/setup/db/update/$db/version_sql/1_1.0-1_1.0-2.sql"
    fi
    if [ "$inst" != none ]; then
        printf '<?php\nfile_put_contents("/tmp/%s-installer", posix_getpwuid(posix_geteuid())["name"]);\n' "$p" \
            > "$d/setup/installer.php"
    fi
    dpkg-deb --root-owner-group -b "$r" "$out/${p}_$v.deb" >/dev/null
    rm -rf "$r"
}

# MariaDB como root por el socket unix; systemd cuando está en ejecución, mariadbd a mano en caso contrario
db_systemd() { [ -d /run/systemd/system ]; }
db_up() { mariadb-admin ping >/dev/null 2>&1; }
db_start() {
    local i
    db_up && return 0
    if db_systemd; then
        systemctl start mariadb
    else
        install -d -o mysql -g root -m 0755 /run/mysqld
        (setsid mariadbd --user=mysql > /tmp/tlania-test-mariadbd.log 2>&1 &)
    fi
    for i in $(seq 60); do db_up && return 0; sleep 0.5; done
    return 1
}
db_stop() {
    local i
    db_up || return 0
    if db_systemd; then systemctl stop mariadb; else mariadb-admin shutdown >/dev/null 2>&1; fi
    for i in $(seq 60); do pidof mariadbd >/dev/null || return 0; sleep 0.5; done
    return 1
}
db_exists() { [ -n "$(mariadb -N -e "SHOW DATABASES LIKE '$1'" 2>/dev/null)" ]; }

# tlania-menuremove (paloACL::deleteIdResource) borraba de acl_user_profile, una tabla que solo
# crea tlania-system: antes toda eliminación de menú fallaba en un sistema con solo el framework.
# tlania-menuremove ahora omite las tablas de ACL que no existen (cubierto por
# deb_trigger_lifecycle_test.sh sin esas tablas); las pruebas que aún lo llaman crean las
# tablas como lo hace tlania-system.
acl_profile_tables() {
    [ -n "$(sqlite3 /var/www/db/acl.db "select name from sqlite_master where name='acl_user_profile'")" ] && return 0
    runuser -u asterisk -- sqlite3 /var/www/db/acl.db "CREATE TABLE IF NOT EXISTS acl_profile_properties (id_profile INTEGER NOT NULL,
        property VARCHAR(32) NOT NULL, value VARCHAR(256), PRIMARY KEY (id_profile, property));
        CREATE TABLE IF NOT EXISTS acl_user_profile (id_profile INTEGER NOT NULL, id_user INTEGER NOT NULL,
        id_resource INTEGER NOT NULL, profile VARCHAR(32) NOT NULL, PRIMARY KEY (id_profile));"
}
