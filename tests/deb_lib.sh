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
# Helpers shared by the root tests of the installed packages (deb_root_safety_test.sh,
# deb_trigger_lifecycle_test.sh): throwaway module packages and a MariaDB they can stop and
# start with or without systemd (the GitHub job runs debian:13 without systemd). Sourced, not
# a test (its name does not end in _test.sh).
# shellcheck disable=SC2034  # variables are read by the sourcing test

# mkmoddeb <dir> <pkg> <version> <db> <engine sqlite3|mysql> <ignore_backup yes|no> [installer]
#          [deletable yes|no]
# -> <dir>/<pkg>_<version>.deb: the shape of a real module (installer directory, module.conf,
# menu.xml, setup/db with db.info, the postrm purge request of the packaging guide)
# Environment: MKMOD_PARENT the parent menu of its menu item (default system); MKMOD_SQL extra
# SQL appended to the install script (e.g. a GRANT to an account created later)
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
    # install applies every shipped update script: only the second version ships 1.0-1 -> 1.0-2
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

# MariaDB as root through the unix socket; systemd when it runs, mariadbd by hand otherwise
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

# tlania-menuremove (paloACL::deleteIdResource) deleted from acl_user_profile, a table only
# tlania-system creates: before T15.2c every menu removal failed on a framework-only system.
# tlania-menuremove now skips the ACL tables that do not exist (T15.2c, covered by
# deb_trigger_lifecycle_test.sh without these tables); tests that still call this create the
# tables as tlania-system does.
acl_profile_tables() {
    [ -n "$(sqlite3 /var/www/db/acl.db "select name from sqlite_master where name='acl_user_profile'")" ] && return 0
    runuser -u asterisk -- sqlite3 /var/www/db/acl.db "CREATE TABLE IF NOT EXISTS acl_profile_properties (id_profile INTEGER NOT NULL,
        property VARCHAR(32) NOT NULL, value VARCHAR(256), PRIMARY KEY (id_profile, property));
        CREATE TABLE IF NOT EXISTS acl_user_profile (id_profile INTEGER NOT NULL, id_user INTEGER NOT NULL,
        id_resource INTEGER NOT NULL, profile VARCHAR(32) NOT NULL, PRIMARY KEY (id_profile));"
}
