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
# T3-14: el resumen de additionals/etc/profile.d/login-info.sh dejaba vacío «Swap usage:» con el
# sistema en español, porque `free` imprime «Inter:» en lugar de «Swap:». Con un `free` simulado que
# responde en español (salvo con LC_ALL=C), el uso de swap y el de memoria deben salir con su valor.
# Uso: sh tests/login_info_test.sh
top=$(cd "$(dirname "$0")/.." && pwd)
LOGIN=$top/additionals/etc/profile.d/login-info.sh
fails=0
pass() { echo "PASS: $1"; }
fail() { echo "FAIL: $1${2:+ ($2)}"; fails=$((fails + 1)); }

tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
cat > "$tmp/free" <<'STUB'
#!/bin/sh
if [ "${LC_ALL:-}" = C ]; then
    printf '               total        used        free      shared  buff/cache   available\n'
    printf 'Mem:            7757         814        5000          10        2000        6900\n'
    printf 'Swap:           8191         925        7266\n'
else
    printf '               total       usado       libre  compartido   búf/caché  disponible\n'
    printf 'Mem:            7757         814        5000          10        2000        6900\n'
    printf 'Inter:          8191         925        7266\n'
fi
STUB
printf '#!/bin/sh\nexit 1\n' > "$tmp/asterisk"
chmod 755 "$tmp/free" "$tmp/asterisk"

PATH="$tmp:$PATH" LANG=es_MX.UTF-8 LC_ALL= bash "$LOGIN" > "$tmp/out" 2>&1
swap=$(sed 's/\x1b\[[0-9;]*m//g' "$tmp/out" | grep '^Swap usage:')
echo "$swap" | grep -q ' 11\.3%$' && pass "Spanish locale: swap usage is printed (925/8191)" \
    || fail "Spanish locale: swap usage is printed (925/8191)" "$swap"
mem=$(sed 's/\x1b\[[0-9;]*m//g' "$tmp/out" | grep '^Memory:')
echo "$mem" | grep -q ' 10% 814/7757M$' && pass "memory line still printed" || fail "memory line still printed" "$mem"

# sin swap (total 0): 0.0 % y sin división entre cero
sed -i 's/^\(    printf .Swap: *\)8191 *925 *7266/\1   0           0           0/' "$tmp/free"
PATH="$tmp:$PATH" LC_ALL= bash "$LOGIN" > "$tmp/out" 2>&1
swap=$(sed 's/\x1b\[[0-9;]*m//g' "$tmp/out" | grep '^Swap usage:')
echo "$swap" | grep -q ' 0\.0%$' && ! grep -qi 'division' "$tmp/out" \
    && pass "no swap: 0.0% without errors" || fail "no swap: 0.0% without errors" "$swap"

echo
[ $fails -eq 0 ] && echo "all checks passed" || { echo "$fails check(s) failed"; exit 1; }
