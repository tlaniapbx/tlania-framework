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
# shellcheck disable=SC2015,SC2016  # pass/fail nunca fallan; los scripts stub son texto literal
# El MOTD de consola additionals/usr/lib/tlania-framework/motd.sh (lo ejecuta profile.d/login-info.sh al iniciar sesión):
# - ya no crea el enlace SysV /etc/init.d/wanrouter ni reinicia asterisk, dahdi y
#   wanrouter con "service" (resto del init de EL);
# - usa funciones de bash (arreglos, let, echo -e), así que su intérprete es bash: en Debian
#   /bin/sh es dash, que imprimía "let: not found" y un "-e" literal en cada inicio de sesión;
# - ejecutado con su propio intérprete y programas stub, sale con 0, no escribe nada en stderr, no ejecuta
#   ln ni service y aún imprime el aviso y la URL de acceso.
# Uso: sh tests/motd_test.sh
top=$(cd "$(dirname "$0")/.." && pwd)
MOTD=$top/additionals/usr/lib/tlania-framework/motd.sh
fails=0
pass() { echo "PASS: $1"; }
fail() { echo "FAIL: $1${2:+ ($2)}"; fails=$((fails + 1)); }

[ -f "$MOTD" ] && pass "motd.sh exists" || fail "motd.sh exists"
if grep -nE 'wanrouter|/etc/init\.d|(^|[^a-z_])service ' "$MOTD" >/dev/null; then
    fail "motd.sh has no wanrouter link nor service restarts" "$(grep -nE 'wanrouter|/etc/init\.d|(^|[^a-z_])service ' "$MOTD" | head -1)"
else
    pass "motd.sh has no wanrouter link nor service restarts"
fi
first=$(head -n 1 "$MOTD")
[ "$first" = "#!/bin/bash" ] && pass "motd.sh runs under bash (#!/bin/bash)" || fail "motd.sh runs under bash (#!/bin/bash)" "$first"

tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
for p in ln service; do
    printf '#!/bin/sh\necho "%s $*" >> "%s/calls"\n' "$p" "$tmp" > "$tmp/$p"
done
printf '#!/bin/sh\necho "    inet 192.0.2.7/24 brd 192.0.2.255 scope global $3"\n' > "$tmp/ip"
chmod 755 "$tmp/ln" "$tmp/service" "$tmp/ip"
interp=$(echo "$first" | sed 's/^#! *//')
if [ -x "$interp" ]; then
    PATH="$tmp:$PATH" "$interp" "$MOTD" > "$tmp/out" 2> "$tmp/err"
    rc=$?
    [ $rc -eq 0 ] && pass "motd.sh exits 0" || fail "motd.sh exits 0" "rc=$rc"
    [ ! -s "$tmp/err" ] && pass "motd.sh writes nothing to stderr" || fail "motd.sh writes nothing to stderr" "$(head -2 "$tmp/err")"
    [ ! -e "$tmp/calls" ] && pass "motd.sh runs no ln or service" || fail "motd.sh runs no ln or service" "$(cat "$tmp/calls")"
    grep -q 'Tlania is a product meant to be configured through a web browser' "$tmp/out" \
        && pass "banner printed" || fail "banner printed"
    has_if=no
    for i in /sys/class/net/eth* /sys/class/net/en* /sys/class/net/ww* /sys/class/net/wl* /sys/class/net/sl*; do
        [ -e "$i" ] && has_if=yes
    done
    if [ $has_if = yes ]; then
        grep -q 'https://192.0.2.7' "$tmp/out" && pass "access URL printed" || fail "access URL printed" "$(cat "$tmp/out")"
    else
        echo "SKIP: access URL (no eth/en/wl interface on this host)"
    fi
    grep -q '^-e' "$tmp/out" && fail "no literal -e in the output" || pass "no literal -e in the output"
    # sin dirección IPv4 en ninguna interfaz: se imprime la sugerencia (la prueba comparaba "$IPADDR[@]")
    printf '#!/bin/sh\nexit 0\n' > "$tmp/ip"
    PATH="$tmp:$PATH" "$interp" "$MOTD" > "$tmp/out" 2> "$tmp/err"
    grep -q 'https://<YOUR-IP(s)-HERE>' "$tmp/out" && [ ! -s "$tmp/err" ] \
        && pass "no address: the setup hint is printed" || fail "no address: the setup hint is printed" "$(cat "$tmp/out" "$tmp/err")"
else
    fail "interpreter $interp exists"
fi

echo
[ $fails -eq 0 ] && echo "all checks passed" || { echo "$fails check(s) failed"; exit 1; }
