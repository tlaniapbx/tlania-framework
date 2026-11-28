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
# shellcheck disable=SC2016,SC2034,SC2317  # check() evaluates its condition text later, in eval (variables are read there; cleanup runs from the trap)
# tlania-import as root: an export directory owned by another user is archived as that user
# (T18.6 F2; the branch the plain-user test cannot reach, T15.2b): a file of root inside it
# that the owner cannot read stops the copy ("cannot copy ... as its owner"), a readable one is
# copied (the copy then goes to the export check), and nothing is left under /var/tmp.
# Runs as root (.github/ci/asroot) on a system where tlania-framework is installed. Needs the
# backupengine of tlania-system: when it is not installed, the sibling checkout
# ../tlania-system provides it for the duration of the test (removed afterwards).
# Usage: bash tests/tlania_import_root_test.sh
set -u
top=$(cd "$(dirname "$0")/.." && pwd)
pass=0; fail=0
ok()  { pass=$((pass + 1)); echo "PASS: $*"; }
bad() { fail=$((fail + 1)); echo "FAIL: $*"; }
check() { if eval "$2"; then ok "$1"; else bad "$1"; fi; }
finish() { echo "tests: pass=$pass fail=$fail"; [ "$fail" -eq 0 ]; exit $?; }

[ "$(id -u)" = 0 ] || { bad "runs as root (.github/ci/asroot)"; finish; }
command -v tlania-import >/dev/null || { bad "tlania-import is installed"; finish; }
id asterisk >/dev/null 2>&1 || { bad "user asterisk exists"; finish; }
ENGINE=/usr/share/tlania/privileged/backupengine
T=$(mktemp -d); chmod 0755 "$T"
cleanup() {
    [ -f "$T/engine-placed" ] && rm -f "$ENGINE"
    [ -f "$T/engine-dir-placed" ] && rmdir /usr/share/tlania/privileged 2>/dev/null
    rm -rf "$T"
}
trap cleanup EXIT
if [ ! -f "$ENGINE" ]; then
    src=${TLANIA_BACKUPENGINE:-$(dirname "$top")/tlania-system/setup/usr/share/tlania/privileged/backupengine}
    [ -f "$src" ] || { bad "backupengine installed or in the sibling checkout ($src)"; finish; }
    [ -d /usr/share/tlania/privileged ] || { install -d -m 0755 /usr/share/tlania/privileged; : > "$T/engine-dir-placed"; }
    install -o root -g root -m 0755 "$src" "$ENGINE"; : > "$T/engine-placed"
fi
work_before=$(ls -A /var/tmp/tlania-import 2>/dev/null)

E=$T/export
install -d -o asterisk -g asterisk -m 0755 "$E" "$E/report"
runuser -u asterisk -- sh -c "echo '{}' > '$E/manifest.json'; : > '$E/SHA256SUMS'; echo x > '$E/report/network.txt'"
echo root-only > "$E/report/secret.txt"; chmod 0600 "$E/report/secret.txt"
out=$(tlania-import --dry-run "$E" 2>&1); rc=$?
check "a file the owner (asterisk) cannot read stops the copy: read as the owner, never as root (rc=$rc)" \
    '[ "$rc" = 1 ] && echo "$out" | grep -q "cannot copy .* as its owner asterisk"'
rm -f "$E/report/secret.txt"
out=$(tlania-import --dry-run "$E" 2>&1); rc=$?
check "a readable export of asterisk is copied as asterisk and reaches the export check (rc=$rc)" \
    '[ "$rc" = 1 ] && ! echo "$out" | grep -q "cannot copy" && echo "$out" | grep -q "not valid (manifest-v1)"'
check "nothing is left under /var/tmp/tlania-import" '[ "$(ls -A /var/tmp/tlania-import 2>/dev/null)" = "$work_before" ]'
finish
