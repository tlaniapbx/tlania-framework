#!/usr/bin/env bash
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
# The first-boot web form (libs/TlaniaFirstBoot.class.php, shown by index.php while
# /etc/asterisk/firstboot exists) and its root helper change_tlania_passwords are retired: no
# Tlania package creates that marker on Debian, the first boot is done by tlania-firstboot
# (tty1 dialog or answers file) and later password changes by /usr/bin/change-passwords as root.
# The helper let the web user set the root password; it must not come back in the source tree,
# the packaging or the built package, and the login page must not load the class.
# Packages: when $TLANIA_DEB_DIR (exported by .github/ci/deb13.sh) holds the built
# tlania-framework .deb, its contents are checked too.
# Usage: bash tests/firstboot_web_retired_test.sh
set -u
top=$(cd "$(dirname "$0")/.." && pwd)
html=$top/framework/html
priv=$top/framework/setup/usr/share/tlania/privileged
pass=0; fail=0
ok()  { pass=$((pass + 1)); echo "PASS: $*"; }
bad() { fail=$((fail + 1)); echo "FAIL: $*"; }
check() { if eval "$2"; then ok "$1"; else bad "$1"; fi; }

check "root helper change_tlania_passwords removed from the source tree" "[ ! -e '$priv/change_tlania_passwords' ]"
check "other privileged helpers still shipped (applychanges)" "[ -x '$priv/applychanges' ]"
check "no debian/*.install names change_tlania_passwords" "! grep -q 'change_tlania_passwords' '$top'/debian/*.install"
check "first-boot web form class removed" "[ ! -e '$html/libs/TlaniaFirstBoot.class.php' ]"
check "index.php does not load TlaniaFirstBoot" "! grep -q 'TlaniaFirstBoot' '$html/index.php'"
check "index.php does not look for /etc/asterisk/firstboot" "! grep -q 'etc/asterisk/firstboot' '$html/index.php'"
check "nothing under framework/ or additionals/ references the form or the helper" \
    "! grep -rqE 'TlaniaFirstBoot|change_tlania_passwords' '$top/framework' '$top/additionals'"
check "the removed helper test is not listed in .github/ci/asroot" "! grep -q 'change_tlania_passwords' '$top/.github/ci/asroot'"

# every class index.php instantiates is a PHP class or one the libs directory defines: the login
# page cannot reach a class that is gone (index.php autoloads libs/<Class>.class.php; a
# missing class there is a fatal error on every page load)
missing=$(php -r '
    $html = $argv[1];
    $index = file_get_contents("$html/index.php");
    preg_match_all("/\\bnew\\s+([A-Za-z_]\\w*)/", $index, $m);
    $libs = "";
    foreach (glob("$html/libs/*.php") as $f) $libs .= file_get_contents($f);
    foreach (array_unique($m[1]) as $c) {
        if (class_exists($c, false)) continue;
        if (is_file("$html/libs/$c.class.php")) continue;
        // a module class index.php includes by path itself (sec_2fa ships in tlania-security)
        if (strpos($index, "/libs/$c.class.php") !== false) continue;
        if (preg_match("/\\bclass\\s+$c\\b/i", $libs)) continue;
        echo "$c\n";
    }' "$html" 2>&1)
check "every class index.php instantiates exists${missing:+ (missing: $(echo $missing))}" "[ -z \"\$missing\" ]"
check "index.php is valid PHP" "php -l '$html/index.php' >/dev/null 2>&1"

if [ -n "${TLANIA_DEB_DIR:-}" ]; then
    deb=$(ls "$TLANIA_DEB_DIR"/tlania-framework_*_all.deb 2>/dev/null | head -1)
    if [ -n "$deb" ] && command -v dpkg-deb >/dev/null; then
        list=$(dpkg-deb -c "$deb" | awk '{ print $6 }')
        check "built package does not ship /usr/share/tlania/privileged/change_tlania_passwords" \
            "! grep -q 'usr/share/tlania/privileged/change_tlania_passwords\$' <<<\"\$list\""
        check "built package does not ship TlaniaFirstBoot.class.php" "! grep -q 'TlaniaFirstBoot' <<<\"\$list\""
        check "built package still ships the privileged helpers (applychanges)" \
            "grep -q 'usr/share/tlania/privileged/applychanges\$' <<<\"\$list\""
    else
        bad "TLANIA_DEB_DIR holds a tlania-framework .deb and dpkg-deb is available"
    fi
fi

echo "tests: pass=$pass fail=$fail"
[ "$fail" -eq 0 ]
