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
# shellcheck disable=SC2015,SC2016  # pass/fail never fail; PHP code is literal text
# EL-only files removed from tlania-framework on Debian 13 (T14.6, D32); they stay at tag
# el10-final:
# - the SELinux CIL module additionals/usr/share/tlania/selinux/ (AppArmor stays as Debian
#   ships it, no Tlania policy in the alpha) and its test selinux_policy_test.sh;
# - tlania-add-yum-exclude (edited /etc/yum.repos.d) and no_el8_repos_test.sh, whose useful
#   case is kept here: the package ships no yum .repo file.
# Usage: sh tests/el_leftovers_test.sh
top=$(cd "$(dirname "$0")/.." && pwd)
fails=0
pass() { echo "PASS: $1"; }
fail() { echo "FAIL: $1${2:+ ($2)}"; fails=$((fails + 1)); }

for p in additionals/usr/share/tlania/selinux additionals/usr/bin/tlania-add-yum-exclude \
         tests/selinux_policy_test.sh tests/no_el8_repos_test.sh; do
    [ ! -e "$top/$p" ] && pass "removed: $p" || fail "removed: $p"
done
repo=$(find "$top/additionals" -name '*.repo' | head -1)
[ -z "$repo" ] && pass "no yum .repo file shipped in additionals" || fail "no yum .repo file shipped in additionals" "$repo"
cil=$(find "$top/additionals" "$top/framework" -name '*.cil' -o -name '*.te' -o -name '*.fc' | head -1)
[ -z "$cil" ] && pass "no SELinux policy source shipped" || fail "no SELinux policy source shipped" "$cil"

echo
[ $fails -eq 0 ] && echo "all checks passed" || { echo "$fails check(s) failed"; exit 1; }
