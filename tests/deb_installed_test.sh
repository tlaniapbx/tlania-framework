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
# shellcheck disable=SC2016,SC2317,SC2034  # check() evaluates its condition text later, in eval (variables are read there)
# State of a system after "apt-get install ./tlania-framework_*.deb" (T15.2c, R7, D26, D28):
# owners and modes, drop-ins enabled, the stock index.html gone, framework databases created
# by the first pass, the record written, the pass idempotent. Runs as root on a system where
# the package is installed (the deb13 CI installs the built packages before the tests:
# .github/ci/asroot). Fails, never skips, when the package is not installed.
# Usage: bash tests/deb_installed_test.sh
set -u
pass=0; fail=0
ok()  { pass=$((pass + 1)); echo "PASS: $*"; }
bad() { fail=$((fail + 1)); echo "FAIL: $*"; }
check() { if eval "$2"; then ok "$1"; else bad "$1"; fi; }
finish() { echo "tests: pass=$pass fail=$fail"; [ "$fail" -eq 0 ]; exit $?; }

[ "$(id -u)" = 0 ] || { bad "runs as root (.github/ci/asroot)"; finish; }
st=$(dpkg-query -W -f='${db:Status-Status}' tlania-framework 2>/dev/null)
[ "$st" = installed ] || { bad "tlania-framework is installed (status: ${st:-none})"; finish; }
ver=$(dpkg-query -W -f='${Version}' tlania-framework)
own() { stat -c '%U:%G %a' "$1" 2>/dev/null; }

# --- user and ownership (R7) ---------------------------------------------------------------
check "user asterisk exists with home /var/lib/asterisk and bash" '[ "$(getent passwd asterisk | cut -d: -f6,7)" = "/var/lib/asterisk:/bin/bash" ]'
check "asterisk is a system user (dynamic uid below 1000)" '[ "$(id -u asterisk)" -lt 1000 ]'
check "/var/www/db asterisk:asterisk 0755" '[ "$(own /var/www/db)" = "asterisk:asterisk 755" ]'
check "session directory root:asterisk 0770" '[ "$(own /var/lib/php/session-asterisk)" = "root:asterisk 770" ]'
check "/var/log/tlania root:root 0755" '[ "$(own /var/log/tlania)" = "root:root 755" ]'
check "audit.log owned by asterisk" '[ "$(stat -c %U /var/log/tlania/audit.log)" = asterisk ]'
check "/var/log/tlania-php asterisk:adm 0750" '[ "$(own /var/log/tlania-php)" = "asterisk:adm 750" ]'
for d in /var/www/html/var /var/www/html/cache /var/www/html/templates_c; do
    check "$d owned by asterisk" '[ "$(stat -c %U "$d")" = asterisk ]'
done
check "the rest of the web root stays root-owned" '[ "$(stat -c %U /var/www/html/index.php)" = root ] && [ "$(stat -c %U /var/www/html/libs)" = root ]'
check "ownership comes from dpkg-statoverride (kept across upgrades)" 'dpkg-statoverride --list /var/www/db | grep -qE "^asterisk asterisk 0?755 /var/www/db$"'
check "framework databases created by the first pass, owned by asterisk" \
    'for db in acl menu samples settings; do [ "$(stat -c %U /var/www/db/$db.db 2>/dev/null)" = asterisk ] || exit 1; done'
# no empty framework database, renamed aside or not: since 5.0.0.55 tlania-dbprocess,
# tlania-menumerge and tlania-menuremove never create one (the postinst only deletes renamed ones)
check "no empty renamed framework database left by the first install" '[ -z "$(find /var/www/db -maxdepth 1 -size 0 -name "*_*")" ]'
check "no empty framework database (acl/menu/samples/settings) after the first install" \
    '[ -z "$(find /var/www/db -maxdepth 1 -size 0 \( -name "acl*" -o -name "menu*" -o -name "samples*" -o -name "settings*" \))" ]'
check "secret database acl.db asterisk:asterisk 0640 (T18.6 F6)" '[ "$(own /var/www/db/acl.db)" = "asterisk:asterisk 640" ]'
check "no secret database readable by others or writable by the group" \
    '[ -z "$(find /var/www/db -maxdepth 1 -type f \( -name acl.db -o -name email.db -o -name FTP.db \) -perm /0027)" ]'
check "/var/www/db not world-writable" '[ -z "$(find /var/www/db -perm -o+w)" ]'
check "sudoers.d/tlania root:root 0440 and valid" '[ "$(own /etc/sudoers.d/tlania)" = "root:root 440" ] && visudo -cf /etc/sudoers.d/tlania >/dev/null'

# --- web stack drop-ins (D26, D28, S-WEB) ---------------------------------------------------------
check "conf tlania and tlania-htaccess enabled" '[ -e /etc/apache2/conf-enabled/tlania.conf ] && [ -e /etc/apache2/conf-enabled/tlania-htaccess.conf ]'
check "php8.4-fpm.conf of php8.4-fpm stays disabled" '[ ! -e /etc/apache2/conf-enabled/php8.4-fpm.conf ]'
for m in proxy_fcgi setenvif rewrite ssl headers; do
    check "apache module $m enabled" '[ -e /etc/apache2/mods-enabled/$m.load ]'
done
# Debian's default-ssl site belongs to apache2 and is left as the administrator set it (a
# reverse dependency never calls the apache2 wrappers itself; T15.2 F8). Only the postinst of
# 5.0.0.30 disabled it, leaving its own marker (prerm remove gives the site back).
check "Debian default-ssl site untouched: not disabled by maintainer script (except by 5.0.0.30)" \
    '[ ! -e /var/lib/apache2/site/disabled_by_maint/default-ssl ] || [ -e /var/lib/tlania-framework/default-ssl-was-enabled ]'
check "HTTPS site placed by ucf and registered to tlania-framework (T15.2 F6)" '[ -f /etc/apache2/sites-available/tlania-ssl.conf ] && [ "$(ucfq -w /etc/apache2/sites-available/tlania-ssl.conf | cut -d: -f2)" = tlania-framework ]'
check "the HTTPS site is the shipped template while unedited" 'cmp -s /etc/apache2/sites-available/tlania-ssl.conf /usr/share/tlania-framework/tlania-ssl.conf'
if [ -f /etc/ssl/tlania/tlania.crt ] && [ -f /etc/ssl/tlania/tlania.key ]; then
    check "tlania-ssl site enabled (TLS pair present)" '[ -e /etc/apache2/sites-enabled/tlania-ssl.conf ]'
else
    check "tlania-ssl site left disabled while the TLS pair is missing (Apache must start)" '[ ! -e /etc/apache2/sites-enabled/tlania-ssl.conf ]'
fi
check "tlania.ini enabled for fpm and cli" '[ -e /etc/php/8.4/fpm/conf.d/90-tlania.ini ] && [ -e /etc/php/8.4/cli/conf.d/90-tlania.ini ]'
check "PHP sees the session directory" '[ "$(php -r "echo ini_get(\"session.save_path\");")" = /var/lib/php/session-asterisk ]'
check "PHP timezone ini generated and enabled" '[ -f /etc/php/8.4/mods-available/tlania-timezone.ini ] && [ -e /etc/php/8.4/cli/conf.d/90-tlania-timezone.ini ] && [ -n "$(php -r "echo ini_get(\"date.timezone\");")" ]'
check "apache2ctl configtest" 'apache2ctl -t >/dev/null 2>&1'
check "php-fpm8.4 configtest" 'php-fpm8.4 -t >/dev/null 2>&1'
check "Debian index.html removed (/ serves the application)" '[ ! -e /var/www/html/index.html ]'

# --- the first pass (D25) --------------------------------------------------------------------------
check "record of the framework = installed version" '[ "$(cat /var/lib/tlania/modules/tlania-framework.version)" = "$ver" ]'
check "state directory 0755 root:root" '[ "$(own /var/lib/tlania/modules)" = "root:root 755" ]'
check "the pass lock lives in the state directory, not in /run/lock (T15.2 F3)" '[ -f /var/lib/tlania/modules/.lock ] && [ ! -e /run/lock/tlania-module-sync.lock ]'
check "MariaDB wants tlania-module-sync.service (queued SQL, T15.2 F5)" 'grep -qx "Wants=tlania-module-sync.service" /usr/lib/systemd/system/mariadb.service.d/tlania-module-sync.conf && grep -q "^ConditionPathExistsGlob=/var/lib/tlania/modules/\*.queued" /usr/lib/systemd/system/tlania-module-sync.service'
if [ -d /run/systemd/system ]; then
    check "F5: systemd loaded the drop-in after install (MariaDB wants the pass unit)" 'systemctl show mariadb -p Wants | grep -q tlania-module-sync.service'
fi
check "menu rows merged" '[ "$(sqlite3 /var/www/db/menu.db "select count(*) from menu")" -gt 0 ]'
check "settings row tlania_version_release = package version" '[ "$(sqlite3 /var/www/db/settings.db "select value from settings where key=\"tlania_version_release\"")" = "$ver" ]'
check "tlania-module-sync --check exits 0" 'tlania-module-sync --check >/dev/null'
check "the log names the framework install" 'grep -q "tlania-framework install ok" /var/log/tlania/module-sync.log'
T=$(mktemp -d); trap 'rm -rf "$T"' EXIT
sqlite3 /var/www/db/menu.db .dump > "$T/menu1"; sqlite3 /var/www/db/acl.db .dump > "$T/acl1"
touch "$T/stamp"; sleep 1
tlania-module-sync > "$T/out" 2>&1; rc=$?
check "second pass exits 0" '[ "$rc" = 0 ]'
# samples.db is written every 5 minutes by the cron sampler (/etc/cron.d/tlania), not by the
# pass; its journal also touches the directory /var/www/db
newer=$(find /var/lib/tlania /var/www/db -newer "$T/stamp" ! -name 'samples.db*')
if [ -n "$(find /var/www/db -maxdepth 1 -name 'samples.db*' -newer "$T/stamp")" ]; then
    newer=$(printf '%s\n' "$newer" | grep -vx /var/www/db)
fi
check "second pass changes no file (find -newer empty)" '[ -z "$newer" ]'
check "menu.db and acl.db dumps identical" 'sqlite3 /var/www/db/menu.db .dump | cmp -s - "$T/menu1" && sqlite3 /var/www/db/acl.db .dump | cmp -s - "$T/acl1"'
finish
