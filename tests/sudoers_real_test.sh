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
# shellcheck disable=SC2015  # pass/fail never fail
# The service rule of additionals/etc/sudoers checked with the real sudo (Phase 14 verifier F7):
# tests/sudoers_test.php imitates sudo's matching with PCRE; this test installs the shipped
# sudoers file and runs real "sudo -n -u root /usr/sbin/tlania-service ..." as the user asterisk.
# A probe is accepted when sudo runs the wrapper and the wrapper calls systemctl (a stub that logs
# its argv); it is refused when sudo or the wrapper exits non-zero and the stub is not called.
#
# Needs root (a container or CI as root; it SKIPs otherwise) and sudo >= 1.9.10, visudo, runuser.
# It installs, and removes again at exit:
#   /etc/sudoers.d/zz-tlania-sudoers-real-test   the shipped additionals/etc/sudoers (visudo -cf first)
#   /usr/sbin/tlania-service                     the checkout's wrapper, with close-on-exec.pl and
#                                                systemctl replaced by the stub and platform.sh by a
#                                                private copy (an existing file is put back at exit)
#   user asterisk                                only when missing (removed again at exit)
# The platform layer comes from the sibling checkout ../tlania-config_helpers (its platform.sh and
# debian13.conf, as the installed root-owned files), or from the installed
# /usr/share/tlania/platform.sh when the sibling is absent.
# Usage: bash tests/sudoers_real_test.sh   (as root)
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

# the platform layer the wrapper sources (only apache2/mariadb/asterisk/postfix/prosody need it)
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

# systemctl stub: logs its argv, one call per line
cat > "$tmp/systemctl" <<EOF
#!/bin/sh
printf '%s\n' "\$*" >> $tmp/calls
EOF
chmod 755 "$tmp/systemctl"
: > "$tmp/calls"

# 1. the shipped file is valid for visudo, then installed as a drop-in
if visudo -cf "$SUDOERS" >/dev/null 2>"$tmp/visudo.err"; then
    pass "visudo -cf accepts additionals/etc/sudoers"
else
    fail "visudo -cf accepts additionals/etc/sudoers" "$(cat "$tmp/visudo.err")"
    exit 1
fi
install -m 0440 -o root -g root "$SUDOERS" "$dropin"
visudo -c >/dev/null 2>&1 && pass "visudo -c accepts the whole configuration with the drop-in" || fail "visudo -c with the drop-in"

# 2. the user and the wrapper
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

# probe ARGS...: runs the real sudo line as asterisk; sets rc and called (the new stub lines)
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
