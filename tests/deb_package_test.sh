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
# shellcheck disable=SC2016,SC2317,SC2034  # check() evalúa más tarde el texto de su condición, en eval (allí se leen las variables)
# Paquetes .deb construidos de tlania-framework: campos de control,
# disparadores, contenido, modos, conffiles y scripts del mantenedor, leídos con dpkg-deb desde los
# propios paquetes (sin analizar el spec).
# Paquetes: $TLANIA_DEB_DIR, el directorio de los paquetes .deb construidos (exportado por
# .github/ci/deb13.sh). La prueba falla, nunca omite, cuando no está definido o no contiene ningún paquete.
# Uso: bash tests/deb_package_test.sh
set -u
top=$(cd "$(dirname "$0")/.." && pwd)
pass=0; fail=0
ok()  { pass=$((pass + 1)); echo "PASS: $*"; }
bad() { fail=$((fail + 1)); echo "FAIL: $*"; }
check() { if eval "$2"; then ok "$1"; else bad "$1"; fi; }
finish() { echo "tests: pass=$pass fail=$fail"; [ "$fail" -eq 0 ]; exit $?; }

[ -n "${TLANIA_DEB_DIR:-}" ] || { bad "TLANIA_DEB_DIR names the directory of the built packages"; finish; }
dir=$TLANIA_DEB_DIR
command -v dpkg-deb >/dev/null || { bad "dpkg-deb available"; finish; }
[ -f "$top/debian/changelog" ] || { bad "debian/changelog exists"; finish; }
ver=$(dpkg-parsechangelog -l "$top/debian/changelog" -S Version 2>/dev/null)
main=$dir/tlania-framework_${ver}_all.deb
extra=$dir/tlania-framework-themes-extra_${ver}_all.deb
for f in "$main" "$extra"; do
    [ -f "$f" ] || { bad "built package $(basename "$f") in $dir (set TLANIA_DEB_DIR)"; finish; }
done
T=$(mktemp -d); trap 'rm -rf "$T"' EXIT
dpkg-deb -c "$main" | awk '{ print $1, $2, $6 }' | sed 's| \./| /|' > "$T/list"
dpkg-deb -c "$extra" | awk '{ print $6 }' | sed 's|^\./|/|' > "$T/xlist"
dpkg-deb -e "$main" "$T/ctl"
dpkg-deb -x "$main" "$T/x"
has()  { awk '{ print $3 }' "$T/list" | grep -qx "$1"; }
mode() { awk -v p="$1" '$3 == p { print $1, $2 }' "$T/list"; }
field() { dpkg-deb -f "$1" "$2"; }

# --- campos de control ---------------------------------------------------------------------
check "version continues the RPM line (5.0.0-29 -> 5.0.0.30 or later)" 'dpkg --compare-versions "$ver" ge 5.0.0.30'
check "Depends tlania-config-helpers (>= 5.0.0.10) (platform layer of the pilot)" 'field "$main" Depends | grep -q "tlania-config-helpers (>= 5.0.0.10)"'
check "Recommends tlania-system (installed by default; not Depends: tlania-system depends on the framework)" \
    'tr "," "\n" <<< "$(field "$main" Recommends)" | grep -qE "^ *tlania-system\$" && ! tr ",|" "\n\n" <<< "$(field "$main" Depends; field "$main" Suggests)" | grep -qE "^ *tlania-system\b"'
check "Depends ucf (the HTTPS site is ucf-managed)" 'tr "," "\n" <<< "$(field "$main" Depends)" | grep -qE "^ *ucf\$"'
# La distribución se llama tlania-13-testing, pero lintian rechaza una distribución desconocida en .changes con un
# error que ningún override alcanza (bad-distribution-in-changes-file); la suite de aptly se elige al
# publicar, no por este campo (igual que tlania-asterisk, tlania-config-helpers y tlania-release)
check "changelog distribution trixie (lintian-clean; the suite is set by aptly)" '[ "$(dpkg-parsechangelog -l "$top/debian/changelog" -S Distribution)" = trixie ]'
check "source format 3.0 (native)" '[ "$(cat "$top/debian/source/format")" = "3.0 (native)" ]'
check "Rules-Requires-Root: no" 'grep -qx "Rules-Requires-Root: no" "$top/debian/control"'
check "debhelper-compat (= 13)" 'grep -q "debhelper-compat (= 13)" "$top/debian/control"'
check "both binary packages are Architecture: all" '[ "$(field "$main" Architecture)" = all ] && [ "$(field "$extra" Architecture)" = all ]'
check "themes-extra depends on the same tlania-framework version" 'field "$extra" Depends | grep -q "tlania-framework (= $ver)"'
dep=$(field "$main" Depends)
for p in apache2 ssl-cert php8.4-fpm php8.4-cli php8.4-sqlite3 php8.4-mysql php8.4-xml php8.4-mbstring \
         php8.4-gd php8.4-soap php-pear mariadb-server mariadb-client sqlite3 sudo perl procps \
         cron logrotate tlania-config-helpers; do
    check "Depends names $p" 'tr "," "\n" <<< "$dep" | grep -qE "^ *$p( |\$)"'
done
rel=$(for f in Depends Pre-Depends Recommends Suggests Provides Replaces Breaks Conflicts; do
    field "$main" "$f"; field "$extra" "$f"; done)
check "R3: no relation names issabel, elastix or EL kernel modules" '! grep -qiE "issabel|elastix|kernel-module" <<< "$rel"'
check "R3: no Provides/Replaces/Breaks/Conflicts at all" '[ -z "$(for f in Provides Replaces Breaks Conflicts; do field "$main" $f; field "$extra" $f; done)" ]'
check "no EL-only dependency (chkconfig, initscripts, policycoreutils, rpm, mod_ssl, httpd)" '! tr "," "\n" <<< "$dep" | grep -qE "^ *(chkconfig|initscripts|policycoreutils|rpm|mod_ssl|httpd)\b"'

# --- disparadores ----------------------------------------------------------------------------
check "triggers: interest-noawait on the module installer directory and the web root, nothing else" \
    '[ "$(grep -v "^#" "$T/ctl/triggers" | grep . | sort)" = "$(printf "interest-noawait /usr/share/tlania/module_installer\ninterest-noawait /var/www/html")" ]'

# --- contenido: rutas, drop-ins, renombres ----------------------------------------------------
check "R9: nothing under /usr/local" '! awk "{print \$3}" "$T/list" | grep -q "^/usr/local"'
check "R9: nothing under /etc/init.d or /tftpboot" '! awk "{print \$3}" "$T/list" | grep -qE "^/(etc/init\.d|tftpboot)"'
check "no lib64 path" '! grep -q lib64 "$T/list"'
for p in /etc/apache2/conf-available/tlania.conf /etc/apache2/conf-available/tlania-htaccess.conf \
         /usr/share/tlania-framework/tlania-ssl.conf \
         /usr/lib/systemd/system/tlania-module-sync.service \
         /usr/lib/systemd/system/mariadb.service.d/tlania-module-sync.conf \
         /etc/mysql/mariadb.conf.d/90-tlania.cnf \
         /etc/php/8.4/mods-available/tlania.ini /etc/php/8.4/fpm/pool.d/tlania.conf \
         /etc/php/8.4/fpm/pool.d/zz-tlania-www-off.conf /etc/cron.d/tlania /etc/sudoers.d/tlania \
         /etc/logrotate.d/tlaniaAudit /etc/logrotate.d/tlaniaEmailStats /etc/profile.d/login-info.sh \
         /usr/share/tlania/sampler.php /usr/lib/tlania-framework/motd.sh /usr/sbin/tlania-module-sync \
         /usr/sbin/tlania-service /usr/sbin/tlania-helper /usr/bin/tlania-helper /usr/bin/tlania-dbprocess \
         /usr/bin/tlania-menumerge /usr/bin/tlania-menuremove /usr/bin/compareVersion \
         /usr/lib/sysusers.d/tlania-framework.conf \
         /usr/share/tlania/module_installer/tlania-framework/menu.xml \
         /usr/share/tlania/module_installer/tlania-framework/module.conf \
         /usr/share/tlania/module_installer/tlania-framework/setup/db/db.info \
         /usr/share/tlania/module_installer/tlania-framework/setup/db/update/settings/version_sql/9_5.0.0-57_5.0.0-58.sql \
         /var/www/html/index.php /var/www/db/ /var/www/backup/ \
         /var/lib/php/session-asterisk/ /var/log/tlania/ /var/log/tlania-php/ \
         /var/www/html/var/ /var/www/html/cache/ /var/www/html/templates_c/; do
    check "ships $p" 'has "$p"'
done
# la herramienta de exportación se instala junto a la de importación, idéntica byte a byte a la descarga independiente
for p in /usr/bin/tlania-export /usr/bin/tlania-import /usr/share/man/man8/tlania-export.8.gz /usr/share/man/man8/tlania-import.8.gz; do
    check "ships $p" 'has "$p"'
done
check "tlania-export is 0755" '[ "$(mode /usr/bin/tlania-export | cut -c1-10)" = "-rwxr-xr-x" ]'
check "the packaged tlania-export is the same file as additionals/usr/bin/tlania-export (the separate download)" 'cmp -s "$T/x/usr/bin/tlania-export" "$top/additionals/usr/bin/tlania-export"'
check "the tlania-export man page says how to verify the separate download (sha256 and detached signature)" \
    'zcat "$T/x/usr/share/man/man8/tlania-export.8.gz" | grep -q "sha256sum" && zcat "$T/x/usr/share/man/man8/tlania-export.8.gz" | grep -qE "gpgv|sqv"'
check "no versioned module_installer directory (stable /<binary package>/)" '! grep -qE "module_installer/tlania-framework-[0-9]" "$T/list"'
check "cron file renamed without a dot (cron ignores such names)" '! has /etc/cron.d/tlania.cron'
check "logrotate files without the .logrotate suffix" '! grep -q "logrotate.d/.*\.logrotate" "$T/list"'
check "no log file shipped (created by postinst)" '! grep -qE "/var/log/tlania/.+" "$T/list"'
check "no Debian index.html replacement shipped" '! has /var/www/html/index.html'
check "EL leftovers gone: SELinux CIL, yum tools, httpd and php.d paths" '! grep -qE "selinux|yum|/etc/httpd|/etc/php\.d" "$T/list"'
check "farsi_rtl only in themes-extra" '! grep -q "themes/farsi_rtl" "$T/list" && grep -q "themes/farsi_rtl/" "$T/xlist"'
# tlania y tlania3 vienen en el paquete tlania-theme; los temas tania, tania2 y tania3 ya no se distribuyen
check "no package ships the retired tania themes" '! grep -qE "themes/tania[23]?/" "$T/list" && ! grep -qE "themes/tania[23]?/" "$T/xlist"'
check "sudoers.d/tlania is 0440" '[ "$(mode /etc/sudoers.d/tlania | cut -c1-10)" = "-r--r-----" ]'
check "privileged helpers are 0755" '[ -z "$(grep " /usr/share/tlania/privileged/." "$T/list" | grep -v "^-rwxr-xr-x")" ] && grep -q " /usr/share/tlania/privileged/applychanges$" "$T/list"'
check "tlania-module-sync is 0755" '[ "$(mode /usr/sbin/tlania-module-sync | cut -c1-10)" = "-rwxr-xr-x" ]'
# los archivos de datos (confs, menu.xml, db.info, *.sql, fuentes, READMEs) no son ejecutables;
# solo los programas de bin/sbin, los ayudantes privilegiados, motd.sh y las herramientas CLI de PHP lo son
executable_data=$(awk '$1 ~ /^-..x/ { print $3 }' "$T/list" | grep -vE "^/usr/(s?bin|share/tlania/privileged)/|^/usr/lib/tlania-framework/motd\.sh$|^/usr/share/tlania/import/sasldb-records$|^/usr/share/tlania/migration/tlania-name-migration$|^/var/www/html/.*\.(php|sh|pl|py|cgi)$")
check "F9: no data file is executable${executable_data:+ (found: $(echo "$executable_data" | tr "\n" " " | head -c 300))}" '[ -z "$executable_data" ]'
check "every path is root:root in the archive (Rules-Requires-Root: no, R7)" '[ -z "$(awk "\$2 != \"root/root\"" "$T/list")" ]'
check "sudoers passes visudo" 'visudo -cf "$T/x/etc/sudoers.d/tlania" >/dev/null 2>&1'
check "cron runs the sampler from /usr/share/tlania, only while it is installed" 'grep -q "test -f /usr/share/tlania/sampler.php && /usr/bin/php -q /usr/share/tlania/sampler.php" "$T/x/etc/cron.d/tlania"'
check "login-info.sh calls motd.sh in /usr/lib/tlania-framework, only while it is installed" 'grep -qF "[ -x /usr/lib/tlania-framework/motd.sh ] && /usr/lib/tlania-framework/motd.sh" "$T/x/etc/profile.d/login-info.sh"'
check "no shipped file under /etc refers to /usr/local" '! grep -rq "/usr/local/" "$T/x/etc"'
check "module.conf of the framework: db=setup/db, installer=none, no menu_remove" \
    'm=$T/x/usr/share/tlania/module_installer/tlania-framework/module.conf; grep -qx "db=setup/db" "$m" && grep -qx "installer=none" "$m" && ! grep -qE "^menu_remove=." "$m"'
check "sysusers entry identical to tlania-asterisk (dynamic uid, home, bash)" \
    'grep -qx "u asterisk - \"Asterisk PBX\" /var/lib/asterisk /bin/bash" "$T/x/usr/lib/sysusers.d/tlania-framework.conf"'

# --- conffiles (administrados por dpkg) -------------------------------------------------------
check "the HTTPS site is not shipped in /etc (ucf places it from the template)" '! has /etc/apache2/sites-available/tlania-ssl.conf && ! grep -q tlania-ssl "$T/ctl/conffiles"'
for p in /etc/apache2/conf-available/tlania.conf /etc/apache2/conf-available/tlania-htaccess.conf \
         /etc/php/8.4/mods-available/tlania.ini /etc/mysql/mariadb.conf.d/90-tlania.cnf \
         /etc/php/8.4/fpm/pool.d/tlania.conf /etc/php/8.4/fpm/pool.d/zz-tlania-www-off.conf \
         /etc/cron.d/tlania /etc/sudoers.d/tlania /etc/logrotate.d/tlaniaAudit \
         /etc/logrotate.d/tlaniaEmailStats /etc/profile.d/login-info.sh; do
    check "conffile $p" 'grep -qx "$p" "$T/ctl/conffiles"'
done
check "the generated timezone ini is not a conffile" '! grep -q timezone "$T/ctl/conffiles"'

# --- scripts del mantenedor ---------------------------------------------------------------------
for s in postinst prerm postrm; do
    f=$T/ctl/$s
    check "$s exists" '[ -f "$f" ]' || continue
    check "$s is POSIX sh with set -e" 'head -1 "$f" | grep -qx "#!/bin/sh" && grep -qx "set -e" "$f" && sh -n "$f"'
    check "$s rejects an unknown action" 'grep -q "called with unknown argument" "$f"'
    check "$s edits no file in place (R6)" '! grep -qE "sed +(-i|--in-place)" "$f"'
    check "$s runs no hand-written systemctl enable/restart (R8)" '! grep -qE "systemctl +(enable|restart|start)" "$f"'
done
check "postinst handles configure, triggered and abort-*" 'grep -q "configure)" "$T/ctl/postinst" && grep -q "triggered)" "$T/ctl/postinst" && grep -q "abort-upgrade" "$T/ctl/postinst"'
check "prerm handles remove, upgrade, deconfigure, failed-upgrade" 'for a in remove upgrade deconfigure failed-upgrade; do grep -q "$a" "$T/ctl/prerm" || exit 1; done'
check "postrm handles remove, purge, upgrade, disappear, abort-*" 'for a in remove purge upgrade disappear abort-install; do grep -q "$a" "$T/ctl/postrm" || exit 1; done'
check "postinst never creates users with useradd/groupadd" '! grep -qE "useradd|groupadd" "$T/ctl/postinst"'
check "R6: postinst touches no EL file (httpd.conf, php.conf, www.conf, yum)" '! grep -qE "httpd\.conf|php\.conf|www\.conf|yum" "$T/ctl/postinst"'
check "postinst runs the pass through tlania-module-sync" 'grep -q "tlania-module-sync" "$T/ctl/postinst"'
check "no maintainer script runs tlania-dbprocess delete" '! grep -q "dbprocess" "$T/ctl/prerm" "$T/ctl/postrm"'
check "postrm purge reloads php-fpm (the tlania pool drop-in is gone, its workers must stop)" \
    'sed -n "/^    purge)/,/;;/p" "$T/ctl/postrm" | grep -q "deb-systemd-invoke try-reload-or-restart php8.4-fpm.service"'
check "default-ssl is never enabled" '! grep -qE "(a2ensite|ensite) +default-ssl" "$T/ctl/postinst"'
check "F8: no maintainer script calls an apache2 wrapper script (a2en*/a2dis*)" '! grep -qE "^[^#]*\ba2(en|dis)(mod|conf|site)\b" "$T/ctl/postinst" "$T/ctl/prerm" "$T/ctl/postrm"'
check "F8: no lintian override of a maintainer-script tag" '! grep -qE "^[^#].*\[(postinst|prerm|postrm|preinst|config)(:|\])" "$top/debian/"*.lintian-overrides'
check "F1: postinst never globs into a directory asterisk owns (no rm -rf <dir>/*)" '! grep -qE "rm -rf? [^ ]*/\*" "$T/ctl/postinst" "$T/ctl/postrm"'
check "F6: postinst places the HTTPS site with ucf, local changes kept without a prompt" 'grep -q "UCF_FORCE_CONFFOLD=1 ucf " "$T/ctl/postinst" && grep -q "ucfr tlania-framework" "$T/ctl/postinst"'
check "piuparts: postrm purge removes /etc/apache2/sites-available left empty when apache2 was purged first" 'sed -n "/^    purge)/,/^    upgrade|/p" "$T/ctl/postrm" | grep -q "rmdir /etc/apache2/sites-available /etc/apache2"'
check "F4: postrm purge deletes only the records of tlania-framework" '! grep -qE "rm -rf? [^#]*/var/lib/tlania/modules( |\$)" "$T/ctl/postrm" && grep -q "\"\$MODULES\"/tlania-framework\.\*" "$T/ctl/postrm"'
check "F7: tlania-dbprocess never builds a -p<password> argument" '! grep -qE "\"-p\\\$password|-p\\\$password" "$T/x/usr/bin/tlania-dbprocess" && grep -q "defaults-extra-file" "$T/x/usr/bin/tlania-dbprocess"'
if command -v shellcheck >/dev/null; then
    check "shellcheck: maintainer scripts and tlania-module-sync" 'shellcheck -s sh "$T/ctl/postinst" "$T/ctl/prerm" "$T/ctl/postrm" "$T/x/usr/sbin/tlania-module-sync"'
else
    bad "shellcheck available (.github/ci/deps)"
fi
finish
