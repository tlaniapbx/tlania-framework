#!/bin/sh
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
# shellcheck disable=SC2015  # pass/fail nunca fallan
# Intercalación de utf8mb4 en el MariaDB de Tlania (F-030): MariaDB 11.8 da utf8mb4_uca1400_ai_ci a
# toda tabla o base creada con utf8mb4 sin COLLATE, y las tablas importadas de Issabel usan
# utf8mb4_general_ci; un JOIN entre las dos falla con «Illegal mix of collations». tlania-framework
# entrega /etc/mysql/mariadb.conf.d/90-tlania.cnf para que utf8mb4 sea utf8mb4_general_ci:
# - character-set-server = utf8mb4 y collation-server = utf8mb4_general_ci en la sección [mariadbd];
# - loose-character_set_collations = utf8mb4=utf8mb4_general_ci (MariaDB 11.2 y posteriores; con loose-
#   un servidor anterior ignora la opción en vez de no arrancar);
# - debian/tlania-framework.install lo coloca en ese directorio, y postinst lo aplica también al
#   servidor en marcha (SET GLOBAL), antes de la pasada de módulos, sin reiniciar MariaDB.
# Si mariadbd y mariadb-install-db existen (el CI instala mariadb-server), arranca un servidor
# temporal con el archivo y comprueba la intercalación de una base y una tabla nuevas.
# Uso: sh tests/mariadb_collation_test.sh
top=$(cd "$(dirname "$0")/.." && pwd)
cnf=$top/additionals/etc/mysql/mariadb.conf.d/90-tlania.cnf
fails=0
pass() { echo "PASS: $1"; }
fail() { echo "FAIL: $1${2:+ ($2)}"; fails=$((fails + 1)); }
finish() {
    echo
    [ $fails -eq 0 ] && echo "all checks passed" || { echo "$fails check(s) failed"; exit 1; }
    exit 0
}

[ -f "$cnf" ] && pass "ships additionals/etc/mysql/mariadb.conf.d/90-tlania.cnf" || { fail "90-tlania.cnf exists"; finish; }
# valor de una opción en la sección [mariadbd] (sin comentarios ni espacios)
opt() {
    awk -v k="$1" '
        /^[ \t]*\[/ { sec = $0; gsub(/[ \t\[\]]/, "", sec); next }
        sec == "mariadbd" && /=/ && !/^[ \t]*[#;]/ {
            n = $0; sub(/=.*/, "", n); gsub(/[ \t]/, "", n)
            v = $0; sub(/^[^=]*=/, "", v); sub(/[ \t]*[#;].*$/, "", v); gsub(/^[ \t]+|[ \t]+$/, "", v)
            if (n == k) print v
        }' "$cnf"
}
[ "$(opt character-set-server)" = utf8mb4 ] && pass "[mariadbd] character-set-server = utf8mb4" \
    || fail "[mariadbd] character-set-server = utf8mb4" "$(opt character-set-server)"
[ "$(opt collation-server)" = utf8mb4_general_ci ] && pass "[mariadbd] collation-server = utf8mb4_general_ci" \
    || fail "[mariadbd] collation-server = utf8mb4_general_ci" "$(opt collation-server)"
[ "$(opt loose-character_set_collations)" = utf8mb4=utf8mb4_general_ci ] \
    && pass "[mariadbd] loose-character_set_collations = utf8mb4=utf8mb4_general_ci" \
    || fail "[mariadbd] loose-character_set_collations = utf8mb4=utf8mb4_general_ci" "$(opt loose-character_set_collations)"
[ "$(grep -c '^[ \t]*\[' "$cnf")" -eq 1 ] && pass "only the [mariadbd] section (the client tools keep their defaults)" \
    || fail "only the [mariadbd] section"
grep -q 'SPDX-License-Identifier: GPL-2.0-or-later' "$cnf" && grep -q 'tlaniapbx@gmail.com' "$cnf" \
    && pass "Tlania header (GPL-2.0-or-later)" || fail "Tlania header (GPL-2.0-or-later)"

grep -qx 'additionals/etc/mysql/mariadb.conf.d/90-tlania.cnf etc/mysql/mariadb.conf.d' "$top/debian/tlania-framework.install" \
    && pass "debian/tlania-framework.install places it in /etc/mysql/mariadb.conf.d" \
    || fail "debian/tlania-framework.install places it in /etc/mysql/mariadb.conf.d"

post=$top/debian/tlania-framework.postinst
body=$(sed -n '/^apply_mariadb_collation()/,/^}/p' "$post")
printf '%s\n' "$body" | grep -q "SET GLOBAL collation_server = 'utf8mb4_general_ci'" \
    && printf '%s\n' "$body" | grep -q "SET GLOBAL character_set_collations = 'utf8mb4=utf8mb4_general_ci'" \
    && pass "postinst applies both values to the running server (SET GLOBAL)" \
    || fail "postinst applies both values to the running server (SET GLOBAL)"
printf '%s\n' "$body" | grep -q 'restart' && fail "postinst does not restart MariaDB" || pass "postinst does not restart MariaDB"
call=$(grep -n '^[ \t]*apply_mariadb_collation$' "$post" | head -1 | cut -d: -f1)
sync=$(grep -n 'if ! tlania-module-sync --rearm' "$post" | head -1 | cut -d: -f1)
[ -n "$call" ] && [ -n "$sync" ] && [ "$call" -lt "$sync" ] \
    && pass "postinst applies it before the module pass creates tables" \
    || fail "postinst applies it before the module pass creates tables" "call=$call sync=$sync"

# --- servidor temporal (opcional) --------------------------------------------------------------
if command -v mariadbd >/dev/null 2>&1 && command -v mariadb-install-db >/dev/null 2>&1 && command -v mariadb >/dev/null 2>&1; then
    tmp=$(mktemp -d)
    trap 'mariadb-admin --no-defaults -S "$tmp/sock" -uroot shutdown >/dev/null 2>&1; rm -rf "$tmp"' EXIT
    asroot=; [ "$(id -u)" -eq 0 ] && asroot=--user=root
    if mariadb-install-db --no-defaults $asroot --datadir="$tmp/data" --auth-root-authentication-method=normal >"$tmp/install.log" 2>&1; then
        # el archivo entregado es el único de opciones (--defaults-file), las rutas van en la línea de órdenes
        mariadbd --defaults-file="$cnf" $asroot --datadir="$tmp/data" --socket="$tmp/sock" --skip-networking \
            --pid-file="$tmp/pid" --log-error="$tmp/err.log" >/dev/null 2>&1 &
        i=0; while [ ! -S "$tmp/sock" ] && [ $i -lt 60 ]; do sleep 0.5; i=$((i + 1)); done
        q() { mariadb --no-defaults -S "$tmp/sock" -uroot -N -B -e "$1"; }
        if [ -S "$tmp/sock" ]; then
            [ "$(q 'SELECT @@collation_server')" = utf8mb4_general_ci ] && pass "live: server starts with the file, collation_server utf8mb4_general_ci" \
                || fail "live: collation_server utf8mb4_general_ci" "$(q 'SELECT @@collation_server')"
            q 'CREATE DATABASE t1' >/dev/null
            [ "$(q "SELECT DEFAULT_COLLATION_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = 't1'")" = utf8mb4_general_ci ] \
                && pass "live: CREATE DATABASE without charset gets utf8mb4_general_ci" || fail "live: new database utf8mb4_general_ci"
            if q "SELECT @@character_set_collations" >/dev/null 2>&1; then
                # lo que hacía Superfecta: DEFAULT CHARSET=utf8mb4 sin COLLATE, en una base de otra intercalación
                q 'CREATE DATABASE t2 DEFAULT CHARSET latin1; CREATE TABLE t2.x (a varchar(10)) DEFAULT CHARSET=utf8mb4' >/dev/null
                [ "$(q "SELECT TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = 't2' AND TABLE_NAME = 'x'")" = utf8mb4_general_ci ] \
                    && pass "live: CREATE TABLE … DEFAULT CHARSET=utf8mb4 gets utf8mb4_general_ci ($(q 'SELECT VERSION()'))" \
                    || fail "live: DEFAULT CHARSET=utf8mb4 table utf8mb4_general_ci" "$(q "SELECT TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = 't2'")"
            else
                echo "SKIP: live character_set_collations ($(q 'SELECT VERSION()') is older than 11.2; loose- let it start)"
            fi
        else
            fail "live: mariadbd starts with 90-tlania.cnf" "$(tail -5 "$tmp/err.log" 2>/dev/null)"
        fi
    else
        echo "SKIP: live server (mariadb-install-db failed: $(tail -1 "$tmp/install.log"))"
    fi
else
    echo "SKIP: live server (mariadbd not installed)"
fi
finish
