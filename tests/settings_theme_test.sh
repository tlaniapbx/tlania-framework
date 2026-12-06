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
# shellcheck disable=SC2015  # pass/fail nunca fallan
# El ajuste "theme" de la base settings (framework/setup/db) apunta al tema tlania:
#   instalación: el esquema y todos los scripts de update/settings/version_sql en el orden de
#     tlania-dbprocess install (por número) dejan theme = 'tlania';
#   actualización desde 5.0.0.57 (registro "5.0.0-57"): los scripts cuya versión final es mayor
#     (los que aplica tlania-dbprocess update) pasan 'tania', 'tania2', 'tania3', 'al' y 'elastixneo'
#     a 'tlania' y dejan cualquier otro valor; aplicarlos dos veces da el mismo resultado.
# Requiere sqlite3 y dpkg (dpkg --compare-versions); sin ellos hace SKIP.
# Uso: bash tests/settings_theme_test.sh
cd "$(dirname "$0")/.." || exit 1
DB_DIR=framework/setup/db
fails=0
pass() { echo "PASS: $1"; }
fail() { echo "FAIL: $1"; fails=$((fails+1)); }
for c in sqlite3 dpkg; do
    command -v "$c" >/dev/null || { echo "SKIP: $c is not installed"; exit 0; }
done
T=$(mktemp -d) || exit 1
trap 'rm -rf "$T"' EXIT

# scripts de actualización en el orden de tlania-dbprocess (número antes del primer "_")
updates() { find "$DB_DIR/update/settings/version_sql" -maxdepth 1 -name '*.sql' | awk -F/ '{n=$NF; sub(/_.*/, "", n); print n "\t" $0}' | sort -n | cut -f2; }
# los que aplica una actualización desde la versión $1 (V-R): versión final mayor que $1
updates_after() {
    for f in $(updates); do
        cur=$(basename "$f" .sql); cur=${cur##*_}
        dpkg --compare-versions "$cur" gt "$1" && echo "$f"
    done
}
theme() { sqlite3 "$1" "SELECT group_concat(value) FROM settings WHERE key = 'theme';"; }

# instalación nueva
grep -qF "INSERT INTO \"settings\" VALUES('theme','tlania');" "$DB_DIR/install/settings/1_schema.sql" \
    && pass "the install schema sets theme = tlania" || fail "the install schema sets theme = tlania"
db="$T/install.db"
cat "$DB_DIR"/install/settings/*.sql | sqlite3 "$db"
for f in $(updates); do sqlite3 "$db" < "$f"; done
got=$(theme "$db")
[ "$got" = tlania ] && pass "a new install stores theme = tlania" || fail "a new install stores theme = tlania (got '$got')"

# actualización desde 5.0.0.57
after=$(updates_after 5.0.0-57)
[ -n "$after" ] && pass "an update from 5.0.0.57 applies a settings script" || fail "an update from 5.0.0.57 applies a settings script"
for old in tania tania2 tania3 al elastixneo tlania tlania3 farsi_rtl; do
    case $old in tlania3|farsi_rtl) want=$old ;; *) want=tlania ;; esac
    db="$T/$old.db"
    sqlite3 "$db" "CREATE TABLE settings (key varchar(32), value varchar(32));
                   INSERT INTO settings VALUES ('theme', '$old'), ('language', 'es');"
    for f in $after; do sqlite3 "$db" < "$f"; done
    got=$(theme "$db")
    [ "$got" = "$want" ] && pass "update: theme '$old' becomes '$want'" || fail "update: theme '$old' becomes '$want' (got '$got')"
    for f in $after; do sqlite3 "$db" < "$f"; done
    got2=$(theme "$db")
    [ "$got2" = "$want" ] && pass "update: applying it again keeps '$want'" || fail "update: applying it again keeps '$want' (got '$got2')"
    lang=$(sqlite3 "$db" "SELECT value FROM settings WHERE key = 'language';")
    [ "$lang" = es ] && pass "update ($old): other settings are untouched" || fail "update ($old): other settings are untouched (language '$lang')"
done

[ "$fails" = 0 ] && echo "all checks passed" || echo "$fails check(s) failed"
[ "$fails" = 0 ]
