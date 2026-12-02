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
# La regla de servicio de additionals/etc/sudoers comprobada con el sudo real:
# tests/sudoers_test.php imita la coincidencia de sudo con PCRE; esta prueba instala el archivo
# sudoers incluido y ejecuta el real "sudo -n -u root /usr/sbin/tlania-service ..." como el usuario asterisk.
# Una sonda se acepta cuando sudo ejecuta el envoltorio y el envoltorio llama a systemctl (un stub que registra
# su argv); se rechaza cuando sudo o el envoltorio salen con un código distinto de cero y no se llama al stub.
#
# Requiere root (un contenedor o la CI como root; en otro caso hace SKIP) y sudo >= 1.9.10, visudo, runuser.
# Instala, y vuelve a quitar al salir:
#   /etc/sudoers.d/zz-tlania-sudoers-real-test   el additionals/etc/sudoers incluido (primero visudo -cf)
#   /usr/sbin/tlania-service                     el envoltorio del repositorio, con close-on-exec.pl y
#                                                systemctl reemplazados por el stub y platform.sh por una
#                                                copia privada (un archivo existente se restaura al salir)
#   usuario asterisk                             solo cuando falta (se elimina de nuevo al salir)
# La capa de plataforma viene del clon hermano ../tlania-config_helpers (su platform.sh y
# debian13.conf, como los archivos instalados propiedad de root), o del
# /usr/share/tlania/platform.sh instalado cuando falta el clon hermano.
# Uso: bash tests/sudoers_real_test.sh   (como root)
top=$(cd "$(dirname "$0")/.." && pwd)
SUDOERS=$top/additionals/etc/sudoers
WRAPPER=$top/additionals/usr/sbin/tlania-service
if [ "$(id -u)" -ne 0 ]; then
    echo "SKIP: sudoers_real_test.sh needs root: it installs a sudoers drop-in and /usr/sbin/tlania-service (run it as root in a container, or list it in .github/ci/asroot)"
    exit 0
fi
for t in sudo visudo runuser; do
    if ! command -v "$t" >/dev/null 2>&1; then
        echo "SKIP: sudoers_real_test.sh needs $t"
        exit 0
    fi
done
fails=0
pass() { echo "PASS: $1"; }
fail() { echo "FAIL: $1${2:+ ($2)}"; fails=$((fails + 1)); }

tmp=$(mktemp -d)
chmod 755 "$tmp"
dropin=/etc/sudoers.d/zz-tlania-sudoers-real-test
target=/usr/sbin/tlania-service
created_user=
had_wrapper=
cleanup() {
    rm -f "$dropin"
    if [ -n "$had_wrapper" ]; then cp -p "$tmp/tlania-service.orig" "$target"; else rm -f "$target"; fi
    [ -n "$created_user" ] && userdel asterisk 2>/dev/null
    rm -rf "$tmp"
}
trap cleanup EXIT

# la capa de plataforma que carga el envoltorio (solo apache2/mariadb/asterisk/postfix/prosody la necesitan)
cfg=$top/../tlania-config_helpers/platform
if [ -f "$cfg/platform.sh" ] && [ -f "$cfg/platform.d/debian13.conf" ]; then
    cp "$cfg/platform.d/debian13.conf" "$tmp/debian13.conf"
    sed "s#^PLATFORM_DEFAULT_FILE=.*#PLATFORM_DEFAULT_FILE=$tmp/debian13.conf#" "$cfg/platform.sh" > "$tmp/platform.sh"
elif [ -f /usr/share/tlania/platform.sh ]; then
    cp /usr/share/tlania/platform.sh "$tmp/platform.sh"
else
    echo "FAIL: no platform layer: clone tlania-config_helpers next to tlania-framework (branch debian13) or install tlania-config-helpers"
    exit 1
fi
chown root:root "$tmp"/*; chmod 644 "$tmp"/*

# stub de systemctl: registra su argv, una llamada por línea
cat > "$tmp/systemctl" <<EOF
#!/bin/sh
printf '%s\n' "\$*" >> $tmp/calls
EOF
chmod 755 "$tmp/systemctl"
: > "$tmp/calls"

# 1. el archivo incluido es válido para visudo, y luego se instala como drop-in
if visudo -cf "$SUDOERS" >/dev/null 2>"$tmp/visudo.err"; then
    pass "visudo -cf accepts additionals/etc/sudoers"
else
    fail "visudo -cf accepts additionals/etc/sudoers" "$(cat "$tmp/visudo.err")"
    exit 1
fi
install -m 0440 -o root -g root "$SUDOERS" "$dropin"
visudo -c >/dev/null 2>&1 && pass "visudo -c accepts the whole configuration with the drop-in" || fail "visudo -c with the drop-in"

# 2. el usuario y el envoltorio
if ! id asterisk >/dev/null 2>&1; then
    useradd -r -M -d /nonexistent -s /usr/sbin/nologin asterisk && created_user=1
fi
if [ -e "$target" ]; then cp -p "$target" "$tmp/tlania-service.orig"; had_wrapper=1; fi
sed -e "s#exec /usr/sbin/close-on-exec.pl /usr/bin/systemctl #exec $tmp/systemctl #" \
    -e "s#\. /usr/share/tlania/platform.sh#. $tmp/platform.sh#" "$WRAPPER" > "$tmp/wrapper"
if ! grep -q "exec $tmp/systemctl " "$tmp/wrapper" || ! grep -q "\. $tmp/platform.sh" "$tmp/wrapper"; then
    echo "FAIL: the wrapper no longer has the lines this test stubs (close-on-exec.pl systemctl, platform.sh)"
    exit 1
fi
install -m 0755 -o root -g root "$tmp/wrapper" "$target"

# probe ARGS...: ejecuta la línea real de sudo como asterisk; fija rc y called (las líneas nuevas del stub)
probe() {
    before=$(wc -l < "$tmp/calls")
    runuser -u asterisk -- sudo -n -u root /usr/sbin/tlania-service "$@" >/dev/null 2>"$tmp/probe.err"
    rc=$?
    called=$(tail -n +"$((before + 1))" "$tmp/calls")
}
show() { local a s=""; for a in "$@"; do s="$s $(printf '%q' "$a")"; done; echo "${s# }"; }
accepted() {
    local want=$1; shift
    probe "$@"
    [ "$rc" = 0 ] && [ "$called" = "$want" ] && pass "accepted: $(show "$@") -> systemctl $want" \
        || fail "accepted: $(show "$@")" "rc=$rc called='$called' $(head -c 300 "$tmp/probe.err")"
}
refused() {
    probe "$@"
    [ "$rc" != 0 ] && [ -z "$called" ] && pass "refused: $(show "$@") (rc=$rc)" \
        || fail "refused: $(show "$@")" "rc=$rc called='$called'"
}

accepted "restart asterisk.service" asterisk restart
accepted "status apache2.service" apache2 status
accepted "status foo@bar.service" foo@bar status

nl='
'
refused "asterisk" "restart${nl}stop"
refused "aster${nl}isk" status
refused asterisk restart now
refused "" status
refused asterisk ""
refused "" ""
refused -- status
refused -- asterisk restart
refused -x status
refused asterisk -x
refused --global status
refused asterisk --global
refused --now restart
refused asterisk --now
refused "a*" status
refused "a b" status
refused "é" status
refused asterisk mask
refused asterisk link
refused asterisk edit
refused asterisk STOP
refused " asterisk" status
refused "asterisk " status
refused asterisk " status"
refused asterisk "status "
refused "asterisk stop"
refused "asterisk" "stop" ""
refused nftables stop
refused fail2ban stop
refused tlania-firewall stop
refused tlaniadialer start
refused
refused asterisk

echo
[ $fails -eq 0 ] && echo "all checks passed" || { echo "$fails check(s) failed"; exit 1; }
