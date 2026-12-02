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
# shellcheck disable=SC2015,SC2016  # pass/fail nunca fallan; el script stub es texto literal
# Scripts de shell del framework que deben ejecutarse en Debian 13, donde /bin/sh es dash y
# /sbin es un enlace simbólico a /usr/sbin (usrmerge):
# - additionals/usr/bin/tlania-helper es un script #!/bin/sh: sin "==" exclusivo de bash dentro de [ ],
#   y con TERM=dumb pasa TERM=xterm (se comprueba con dash cuando está instalado,
#   y con sh, con un stub en lugar de /usr/sbin/close-on-exec.pl);
# - additionals/usr/bin/tlania-dbprocess encuentra pidof mediante PATH, no como /sbin/pidof.
# Uso: sh tests/debian_shell_compat_test.sh
top=$(cd "$(dirname "$0")/.." && pwd)
HELPER=$top/additionals/usr/bin/tlania-helper
DBP=$top/additionals/usr/bin/tlania-dbprocess
fails=0
pass() { echo "PASS: $1"; }
fail() { echo "FAIL: $1${2:+ ($2)}"; fails=$((fails + 1)); }

[ -f "$HELPER" ] && pass "tlania-helper exists" || fail "tlania-helper exists"
[ -f "$DBP" ] && pass "tlania-dbprocess exists" || fail "tlania-dbprocess exists"

if grep -nE '\[[^]]*[^=!<>]==[^=]' "$HELPER" >/dev/null; then
    fail "tlania-helper has no bash-only '==' test" "$(grep -nE '\[[^]]*[^=!<>]==[^=]' "$HELPER" | head -1)"
else
    pass "tlania-helper has no bash-only '==' test"
fi

tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
printf '#!/bin/sh\necho "TERM=$TERM ARGS=$*"\n' > "$tmp/close-on-exec.pl"
chmod 755 "$tmp/close-on-exec.pl"
sed "s#/usr/sbin/close-on-exec.pl#$tmp/close-on-exec.pl#g" "$HELPER" > "$tmp/tlania-helper"
want="TERM=xterm ARGS=sudo -u root /usr/sbin/tlania-helper a b"
for shell in dash sh; do
    if ! command -v "$shell" >/dev/null 2>&1; then
        echo "SKIP: tlania-helper under $shell ($shell is not installed here)"
        continue
    fi
    got=$(TERM=dumb "$shell" "$tmp/tlania-helper" a b 2>"$tmp/err")
    if [ "$got" = "$want" ] && [ ! -s "$tmp/err" ]; then
        pass "tlania-helper under $shell: TERM=dumb becomes xterm, no error"
    else
        fail "tlania-helper under $shell: TERM=dumb becomes xterm, no error" "got '$got', stderr '$(cat "$tmp/err")'"
    fi
    got=$(TERM=vt100 "$shell" "$tmp/tlania-helper" x 2>"$tmp/err")
    if [ "$got" = "TERM=vt100 ARGS=sudo -u root /usr/sbin/tlania-helper x" ] && [ ! -s "$tmp/err" ]; then
        pass "tlania-helper under $shell: another TERM is kept"
    else
        fail "tlania-helper under $shell: another TERM is kept" "got '$got', stderr '$(cat "$tmp/err")'"
    fi
done

if grep -n '/sbin/pidof' "$DBP" >/dev/null; then
    fail "tlania-dbprocess calls pidof through PATH" "$(grep -n '/sbin/pidof' "$DBP" | head -1)"
else
    pass "tlania-dbprocess calls pidof through PATH"
fi
grep -q "shell_exec('pidof mariadbd mysqld')" "$DBP" && pass "tlania-dbprocess still checks mariadbd and mysqld" \
    || fail "tlania-dbprocess still checks mariadbd and mysqld"

echo
[ $fails -eq 0 ] && echo "all checks passed" || { echo "$fails check(s) failed"; exit 1; }
