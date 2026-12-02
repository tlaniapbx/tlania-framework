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
# El módulo de registro (registro en la nube del proyecto original mediante
# cloud.issabel.org y my.issabel.com) se eliminó. Nada en la GUI debe seguir llamando a
# menu=registration, el framework deja de administrar register.db (se deja en su lugar como datos)
# y los ayudantes de root que escribían el archivo de la clave de registro ya no existen.
root=${1:-$(cd "$(dirname "$0")/.." && pwd)}
html="$root/framework/html"
fail=0
check() { if eval "$2"; then echo "PASS: $1"; else echo "FAIL: $1"; fail=1; fi; }

check "module directory removed" "[ ! -e '$html/modules/registration' ]"
check "global modules are _tlaniautils and _tlaniapanel only" \
    "[ \"\$(php -r 'function checkFrameworkDatabases(\$d) {} function load_theme(\$p) {} function load_version_tlania(\$p) {}
        include \"$html/configs/default.conf.php\"; echo implode(\",\", \$arrConf[\"elx_framework_globalmodules\"]);')\" = '_tlaniautils,_tlaniapanel' ]"
check "base.js no longer calls menu=registration" "! grep -q \"'registration'\" '$html/libs/js/base.js'"
check "base.js keeps the About dialog (_tlaniautils showAboutUs)" "grep -q \"action: *'showAboutUs'\" '$html/libs/js/base.js'"
check "no theme shows the register link" "! grep -rq 'register_link' '$html/themes'"
check "index.php assigns no registration labels" "! grep -q 'lblRegisterCm' '$html/index.php'"
check "db.info no longer manages register.db" "! grep -q '^\[register\]' '$root/framework/setup/db/db.info'"
check "no register.db update scripts" "[ ! -e '$root/framework/setup/db/update/register' ]"
# los ayudantes eliminados eran los programas <producto>key y renamekey: ningún ayudante privilegiado se llama *key
check "registration key helpers removed (no privileged *key helper)" \
    "[ -d '$root/framework/setup/usr/share/tlania/privileged' ] && [ -z \"\$(find '$root/framework/setup/usr/share/tlania/privileged' -name '*key')\" ]"
check "no privileged helper writes a key file in /etc" "! grep -rqE '/etc/[a-z]+\\.key' '$root/framework/setup/usr/share/tlania/privileged'"
check "other framework databases still managed (acl, menu, samples, settings)" \
    "[ \"\$(grep -c '^\[\(acl\|menu\|samples\|settings\)\]' '$root/framework/setup/db/db.info')\" = 4 ]"
exit $fail
