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
# shellcheck disable=SC2016  # check() evaluates its condition text later, in eval
# PHP outside the web interface (install_amp, crons, AGI, helpers, the tlaniaPBX log) used UTC:
# only index.php/rest.php derived the timezone from /etc/localtime. postinst configure writes
# the timezone ini named by the platform layer (file.php_timezone_ini, the file the date/time
# module of tlania-system maintains) from the system timezone when it does not exist yet, and
# enables it for every SAPI.
# Checked on the built package: write_timezone_ini() of the extracted postinst runs against a
# fake root (/etc/timezone, /etc/localtime and /usr/share/zoneinfo rewritten into it).
# Packages: $TLANIA_DEB_DIR, the directory of the built .deb packages (exported by
# .github/ci/deb13.sh). The test fails, never skips, when it is unset or holds no package.
# Usage: bash tests/php_timezone_test.sh
set -u
top=$(cd "$(dirname "$0")/.." && pwd)
pass=0; fail=0
ok()  { pass=$((pass + 1)); echo "PASS: $*"; }
bad() { fail=$((fail + 1)); echo "FAIL: $*"; }
check() { if eval "$2"; then ok "$1"; else bad "$1"; fi; }
finish() { echo "tests: pass=$pass fail=$fail"; [ "$fail" -eq 0 ]; exit $?; }

[ -n "${TLANIA_DEB_DIR:-}" ] || { bad "TLANIA_DEB_DIR names the directory of the built packages"; finish; }
command -v dpkg-deb >/dev/null || { bad "dpkg-deb available"; finish; }
ver=$(dpkg-parsechangelog -l "$top/debian/changelog" -S Version 2>/dev/null)
[ -n "$ver" ] || { bad "version read from debian/changelog"; finish; }
main=$TLANIA_DEB_DIR/tlania-framework_${ver}_all.deb
[ -f "$main" ] || { bad "built package $(basename "$main") in $TLANIA_DEB_DIR"; finish; }
T=$(mktemp -d); trap 'rm -rf "$T"' EXIT
dpkg-deb -e "$main" "$T/ctl"
post=$T/ctl/postinst

check "postinst configure calls write_timezone_ini with the platform file" \
    'grep -q "tz_ini=\$(platform_get file.php_timezone_ini)" "$post" && grep -qx "        write_timezone_ini \"\$tz_ini\"" "$post"'
check "postinst enables the timezone ini for every SAPI with tlania.ini" \
    'grep -qF "for mod in tlania \"\$(basename \"\$tz_ini\" .ini)\"; do" "$post"'

# write_timezone_ini() of the postinst, its system paths moved into the fake root $T/r
sed -n '/^write_timezone_ini() {/,/^}/p' "$post" \
    | sed -e "s|/etc/timezone|$T/r/etc/timezone|g" -e "s|/etc/localtime|$T/r/etc/localtime|g" \
          -e "s|/usr/share/zoneinfo/|$T/r/zoneinfo/|g" > "$T/fn"
check "postinst defines write_timezone_ini() reading /etc/timezone, /etc/localtime and zoneinfo" \
    '[ "$(grep -c "$T/r/" "$T/fn")" -ge 3 ]'
mkdir -p "$T/r/etc" "$T/r/zoneinfo/America" "$T/r/zoneinfo/Europe" "$T/php"
touch "$T/r/zoneinfo/America/Mexico_City" "$T/r/zoneinfo/Europe/Madrid"
ini=$T/php/tlania-timezone.ini
run() { sh -c ". '$T/fn'; write_timezone_ini '$ini'"; }

echo America/Mexico_City > "$T/r/etc/timezone"
run; rc=$?
check "configure succeeds (rc=$rc)" '[ "$rc" -eq 0 ]'
check "ini created from /etc/timezone" 'grep -qx "date.timezone='"'"'America/Mexico_City'"'"'" "$ini"'
check "ini is 0644" '[ "$(stat -c %a "$ini")" = 644 ]'

printf "date.timezone='Europe/Madrid'\n" > "$ini"
run
check "an existing ini (set from the GUI) is kept" 'grep -qx "date.timezone='"'"'Europe/Madrid'"'"'" "$ini"'

rm -f "$ini" "$T/r/etc/timezone"
ln -s "$T/r/zoneinfo/Europe/Madrid" "$T/r/etc/localtime"
run
check "without /etc/timezone the zone comes from the /etc/localtime link" 'grep -qx "date.timezone='"'"'Europe/Madrid'"'"'" "$ini"'

rm -f "$ini" "$T/r/etc/localtime"
printf '../../x;rm -rf /\n' > "$T/r/etc/timezone"
run
check "an invalid timezone name writes nothing" '[ ! -e "$ini" ]'
echo Mars/Olympus > "$T/r/etc/timezone"
run
check "a zone without a zoneinfo file writes nothing" '[ ! -e "$ini" ]'
finish
