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
# shellcheck disable=SC2015,SC2016  # pass/fail nunca fallan; el código PHP es texto literal
# Drop-ins de la pila web de tlania-framework en Debian 13, con la disposición medida: Apache sigue
# siendo www-data, PHP se ejecuta en el pool php-fpm "tlania" como asterisk.
# Reemplaza las aserciones de EL de httpd_module_libs_test.php (sus casos se portaron aquí) y de
# php_timezone_test.sh (el ini de zona horaria vive junto a tlania.ini, en mods-available).
# - cada archivo está en el directorio que nombra la capa de plataforma (dir.apache_conf,
#   dir.php_fpm_pool, el directorio de file.php_timezone_ini); los archivos de EL ya no existen;
# - ningún drop-in lleva una ruta de EL, y Apache no recibe directivas User/Group;
# - tlania.conf entrega *.php al socket del pool, conserva la transmisión SSE (flushpackets=auto), la
#   redirección a https y la denegación de modules/<módulo>/libs|configs/;
# - el pool se ejecuta como user.php y su socket pertenece a group.web (valores de la capa);
# - el pool www predeterminado se neutraliza con una sección [www] posterior, sin editar www.conf;
# - tlania.ini fija session.save_path en dir.php_sessions y los límites de carga y memoria, y
#   deja date.timezone a file.php_timezone_ini (lo escribe el módulo de fecha y hora);
# - ningún archivo de ejecución del framework edita en el lugar un archivo de otro paquete con sed.
# Los datos de plataforma vienen del clon hermano ../tlania-config_helpers (obligatorio).
# Uso: sh tests/web_dropins_test.sh [URL_BASE]   (URL_BASE, p. ej. https://127.0.0.1:18443,
#      también comprueba un servidor en vivo con curl)
top=$(cd "$(dirname "$0")/.." && pwd)
layer=$(dirname "$top")/tlania-config_helpers/platform
fails=0
pass() { echo "PASS: $1"; }
fail() { echo "FAIL: $1${2:+ ($2)}"; fails=$((fails + 1)); }
finish() {
    echo
    [ $fails -eq 0 ] && echo "all checks passed" || { echo "$fails check(s) failed"; exit 1; }
    exit 0
}

if [ ! -f "$layer/platform.sh" ] || [ ! -f "$layer/platform.d/debian13.conf" ]; then
    fail "platform layer found in the sibling checkout ../tlania-config_helpers" \
        "missing $layer: clone tlania-config_helpers next to tlania-framework (branch debian13)"
    finish
fi
# una copia propiedad de quien ejecuta la prueba: como root la capa rechaza un archivo que root no posee
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
cp "$layer/platform.d/debian13.conf" "$tmp/debian13.conf"
chmod 644 "$tmp/debian13.conf"
TLANIA_PLATFORM_FILE=$tmp/debian13.conf
export TLANIA_PLATFORM_FILE
# shellcheck source=/dev/null
. "$layer/platform.sh"
get() { platform_get "$1" || { fail "platform key $1"; echo "__missing_$1__"; }; }

A=$top/additionals$(get dir.apache_conf)
POOLD=$top/additionals$(get dir.php_fpm_pool)
MODS=$top/additionals$(dirname "$(get file.php_timezone_ini)")
CONF=$A/tlania.conf
HTA=$A/tlania-htaccess.conf
POOL=$POOLD/tlania.conf
WWW=$POOLD/zz-tlania-www-off.conf
INI=$MODS/tlania.ini
user_php=$(get user.php)
group_web=$(get group.web)
sessions=$(get dir.php_sessions)

for f in "$CONF" "$HTA" "$POOL" "$WWW" "$INI"; do
    [ -f "$f" ] && pass "drop-in exists: ${f#"$top"/}" || fail "drop-in exists: ${f#"$top"/}"
done
for d in additionals/etc/httpd additionals/etc/php.d; do
    [ ! -e "$top/$d" ] && pass "EL location removed: $d" || fail "EL location removed: $d"
done

el='/etc/httpd|/etc/php\.d|/etc/php-fpm|php-fpm\.d|/var/log/httpd|/run/php-fpm|/var/lib/php/session([^-]|$)|/etc/pki|mod_php'
for f in "$CONF" "$HTA" "$POOL" "$WWW" "$INI"; do
    [ -f "$f" ] || continue
    hit=$(grep -nE "$el" "$f" | head -1)
    [ -z "$hit" ] && pass "no EL path in ${f##*/}" || fail "no EL path in ${f##*/}" "$hit"
done
for f in "$CONF" "$HTA"; do
    [ -f "$f" ] || continue
    hit=$(grep -niE '^[[:space:]]*(User|Group)[[:space:]]' "$f" | head -1)
    [ -z "$hit" ] && pass "${f##*/}: no User/Group directive (Apache stays www-data, D28)" \
        || fail "${f##*/}: no User/Group directive (Apache stays www-data, D28)" "$hit"
done

# --- tlania.conf
sock=$(sed -n 's/^[[:space:]]*listen[[:space:]]*=[[:space:]]*\([^[:space:]]*\)[[:space:]]*$/\1/p' "$POOL" 2>/dev/null | head -1)
handler=$(sed -n 's/^[[:space:]]*SetHandler[[:space:]]*"proxy:unix:\([^|]*\)|fcgi:\/\/localhost"[[:space:]]*$/\1/p' "$CONF" 2>/dev/null | head -1)
[ -n "$sock" ] && [ "$handler" = "$sock" ] && pass "tlania.conf hands PHP to the pool socket $sock" \
    || fail "tlania.conf hands PHP to the pool socket" "SetHandler '$handler', pool listen '$sock'"
grep -qE '^[[:space:]]*<IfModule (proxy_fcgi_module|mod_proxy_fcgi\.c)>' "$CONF" 2>/dev/null \
    && pass "tlania.conf: handler inside <IfModule proxy_fcgi_module>" || fail "tlania.conf: handler inside <IfModule proxy_fcgi_module>"
grep -qE '^[[:space:]]*ProxySet flushpackets=auto[[:space:]]*$' "$CONF" 2>/dev/null \
    && pass "tlania.conf: SSE streaming kept (flushpackets=auto)" || fail "tlania.conf: SSE streaming kept (flushpackets=auto)"
grep -qE 'HTTP_AUTHORIZATION' "$CONF" 2>/dev/null \
    && pass "tlania.conf: Authorization header passed to PHP" || fail "tlania.conf: Authorization header passed to PHP"
grep -qE '^[[:space:]]*Timeout 300[[:space:]]*$' "$CONF" 2>/dev/null \
    && pass "tlania.conf: Timeout 300 kept" || fail "tlania.conf: Timeout 300 kept"
grep -qE '^[[:space:]]*RewriteRule \(\.\*\) https://%\{HTTP_HOST\}%\{REQUEST_URI\}' "$CONF" 2>/dev/null \
    && pass "tlania.conf: http redirected to https" || fail "tlania.conf: http redirected to https"
grep -qE '^[[:space:]]*DirectoryIndex index\.php' "$CONF" 2>/dev/null \
    && pass "tlania.conf: DirectoryIndex starts with index.php" || fail "tlania.conf: DirectoryIndex starts with index.php"
# Apache ADDS the DirectoryIndex directives of one context to each other: Debian's mods-enabled/dir.conf
# (index.html index.cgi index.pl index.php ...) would stay in front of ours. Every load of /admin/ then
# probes /admin/index.cgi and /admin/index.pl, both fall under the deny of admin/.htaccess, each probe logs
# AH01797 and the apache-auth jail of Fail2Ban bans the administrator (F-001). "DirectoryIndex disabled"
# right before our list clears the inherited one.
awk '/^[[:space:]]*DirectoryIndex[[:space:]]/ { if ($2 == "disabled") reset = NR; else if ($2 == "index.php") { idx = NR } }
     END { exit !(reset && idx && reset < idx) }' "$CONF" 2>/dev/null \
    && pass "tlania.conf: DirectoryIndex disabled clears Debian's list before ours (no index.cgi/index.pl probes)" \
    || fail "tlania.conf: DirectoryIndex disabled clears Debian's list before ours (no index.cgi/index.pl probes)"
n=$(grep -cE '^[[:space:]]*DirectoryIndex[[:space:]]+index\.(cgi|pl)' "$CONF" 2>/dev/null)
[ "${n:-0}" = 0 ] && pass "tlania.conf: no DirectoryIndex entry for index.cgi or index.pl" || fail "tlania.conf: no DirectoryIndex entry for index.cgi or index.pl"

# portado de httpd_module_libs_test.php: libs/ y configs/ de un módulo se deniegan
re=$(sed -n 's/^[[:space:]]*<DirectoryMatch[[:space:]]*"\([^"]*\)">.*/\1/p' "$CONF" 2>/dev/null | head -1)
denied=$(sed -n '/^[[:space:]]*<DirectoryMatch/,/<\/DirectoryMatch>/p' "$CONF" 2>/dev/null | grep -cE '^[[:space:]]*Require all denied[[:space:]]*$')
if [ -n "$re" ] && [ "$denied" -ge 1 ]; then
    pass "tlania.conf denies a DirectoryMatch block"
    for d in /var/www/html/modules/vacations/libs/ /var/www/html/modules/qr_batch/libs/phpqrcode/ \
             /var/www/html/modules/email_accounts/configs/; do
        echo "$d" | grep -qE "$re" && pass "denied: $d" || fail "denied: $d"
    done
    for d in /var/www/html/modules/vacations/ /var/www/html/modules/vacations/themes/default/js/ \
             /var/www/html/modules/vacations/images/ /var/www/html/libs/ /var/www/html/configs/ \
             /var/www/html/modules/libs/; do
        echo "$d" | grep -qE "$re" && fail "still served: $d" || pass "still served: $d"
    done
else
    fail "tlania.conf denies a DirectoryMatch block"
fi

# --- tlania-htaccess.conf: .htaccess permitido donde lo estaba en EL
for d in modules admin recordings mail panel var pbxapi fop2 stats; do
    sed -n "/^<Directory \"\/var\/www\/html\/$d\">/,/<\/Directory>/p" "$HTA" 2>/dev/null | grep -qE '^[[:space:]]*AllowOverride All' \
        && pass "tlania-htaccess.conf: AllowOverride All for /var/www/html/$d" \
        || fail "tlania-htaccess.conf: AllowOverride All for /var/www/html/$d"
done

# --- pool y www-off: valores analizados por el propio PHP
ini_get() {
    # $1 archivo, $2 sección, $3 clave
    php -n -r '$a = @parse_ini_file($argv[1], TRUE, INI_SCANNER_RAW);
        if ($a === FALSE) { echo "__unparsable__"; exit; }
        echo isset($a[$argv[2]][$argv[3]]) ? $a[$argv[2]][$argv[3]] : "__unset__";' "$1" "$2" "$3"
}
if command -v php >/dev/null 2>&1; then
    for kv in "user=$user_php" "group=$user_php" "listen.owner=$group_web" "listen.group=$group_web" "listen.mode=0660"; do
        k=${kv%%=*}; v=${kv#*=}
        got=$(ini_get "$POOL" tlania "$k")
        [ "$got" = "$v" ] && pass "pool [tlania] $k = $v" || fail "pool [tlania] $k = $v" "got '$got'"
    done
    case $sock in
        /run/php/*.sock) pass "pool socket under /run/php" ;;
        *) fail "pool socket under /run/php" "$sock" ;;
    esac
    for kv in "pm=ondemand" "listen.owner=root" "listen.group=root" "listen.mode=0600"; do
        k=${kv%%=*}; v=${kv#*=}
        got=$(ini_get "$WWW" www "$k")
        [ "$got" = "$v" ] && pass "stock pool neutralised: [www] $k = $v" || fail "stock pool neutralised: [www] $k = $v" "got '$got'"
    done
    wl=$(ini_get "$WWW" www listen)
    [ "$wl" != "$sock" ] && [ "$wl" != /run/php/php8.4-fpm.sock ] && [ "$wl" != __unset__ ] \
        && pass "stock pool moved off its socket ($wl)" || fail "stock pool moved off its socket" "$wl"
    # FPM lee pool.d/*.conf en orden: la sección [www] que lo anula debe ir después del www.conf original
    first=$(printf '%s\n%s\n' www.conf "${WWW##*/}" | LC_ALL=C sort | head -1)
    [ "$first" = www.conf ] && pass "${WWW##*/} sorts after www.conf" || fail "${WWW##*/} sorts after www.conf"

    # --- tlania.ini (ajustes de PHP para cada SAPI; phpenmod lo enlaza como 90-tlania.ini)
    for kv in "session.save_path=$sessions" upload_max_filesize=1024M post_max_size=1024M memory_limit=1024M; do
        k=${kv%%=*}; v=${kv#*=}
        got=$(php -n -r '$a = @parse_ini_file($argv[1], FALSE, INI_SCANNER_RAW);
            echo ($a === FALSE) ? "__unparsable__" : (isset($a[$argv[2]]) ? $a[$argv[2]] : "__unset__");' "$INI" "$k")
        [ "$got" = "$v" ] && pass "tlania.ini $k = $v" || fail "tlania.ini $k = $v" "got '$got'"
    done
else
    fail "php is installed (needed to parse the pool and ini files)"
fi
grep -qE '^[[:space:]]*;[[:space:]]*priority=90[[:space:]]*$' "$INI" 2>/dev/null \
    && pass "tlania.ini declares priority=90 for phpenmod" || fail "tlania.ini declares priority=90 for phpenmod"
grep -qE '^[[:space:]]*date\.timezone' "$INI" 2>/dev/null \
    && fail "tlania.ini leaves date.timezone to file.php_timezone_ini" \
    || pass "tlania.ini leaves date.timezone to file.php_timezone_ini"
[ "$(dirname "$INI")" = "$top/additionals$(dirname "$(get file.php_timezone_ini)")" ] \
    && pass "tlania.ini and the timezone ini share one directory (mods-available)" \
    || fail "tlania.ini and the timezone ini share one directory (mods-available)"

# --- ninguna edición en el lugar de un archivo de otro paquete en el código de ejecución
hit=$(grep -rnE 'sed[[:space:]]+(-[a-zA-Z]*i|--in-place)' "$top/additionals" "$top/framework/html" \
    --include='*.php' --include='*.sh' --include='*.pl' 2>/dev/null | grep -v '/libs/smarty/' | head -1)
[ -z "$hit" ] && pass "no sed -i in runtime code" || fail "no sed -i in runtime code" "$hit"

# --- servidor en vivo (opcional)
if [ -n "$1" ]; then
    code() { curl -sk -o /dev/null -w '%{http_code}' "$1$2"; }
    for p in /modules/vacations/libs/paloSantoVacations.class.php /modules/qr_batch/libs/phpqrcode/README; do
        c=$(code "$1" "$p")
        [ "$c" = 403 ] && pass "live 403: $p" || fail "live 403: $p" "$c"
    done
    c=$(code "$1" /index.php)
    [ "$c" = 200 ] && pass "live index.php answers 200" || fail "live index.php answers 200" "$c"
fi
finish
