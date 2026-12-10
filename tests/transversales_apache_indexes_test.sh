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
#
# Recorrido alpha.6, falla T6-02: sin sesión, Apache listaba el contenido de /libs/, /themes/,
# /images/, /lang/, /admin/modules/... («Index of /admin/modules» con los módulos instalados).
# El apache2.conf de Debian declara «Options Indexes FollowSymLinks» para /var/www/ y tlania.conf
# no lo anulaba. Ahora tlania.conf quita Indexes en /var/www/html; los archivos estáticos (hojas de
# estilo, imágenes) se siguen sirviendo sin sesión.
#
# Comprobación estática siempre; si apache2 está instalado, además se levanta un Apache real (sin
# root, en un puerto libre) con la configuración de /var/www/ de Debian y la tlania.conf del
# paquete, y se piden los directorios. Sin apache2, esa parte se omite (SKIP).
#
#   sh tests/transversales_apache_indexes_test.sh

top=$(cd "$(dirname "$0")/.." && pwd)
CONF=$top/additionals/etc/apache2/conf-available/tlania.conf
HTACCESS=$top/additionals/etc/apache2/conf-available/tlania-htaccess.conf
failures=0
pass() { echo "PASS: $1"; }
fail() { echo "FAIL: $1${2:+ ($2)}"; failures=$((failures + 1)); }

# --- estática: el bloque <Directory "/var/www/html"> quita Indexes
block=$(sed -n '/^<Directory "\/var\/www\/html">/,/^<\/Directory>/p' "$CONF")
printf '%s\n' "$block" | grep -qE '^[[:space:]]*Options[[:space:]]+(.*[[:space:]])?-Indexes([[:space:]]|$)' \
    && pass 'T6-02: tlania.conf sets "Options -Indexes" for /var/www/html' \
    || fail 'T6-02: tlania.conf sets "Options -Indexes" for /var/www/html'
if grep -nE '^[[:space:]]*Options[[:space:]].*\+?Indexes' "$CONF" "$HTACCESS" | grep -v -- '-Indexes' >/dev/null; then
    fail 'T6-02: no shipped Apache configuration enables Indexes'
else
    pass 'T6-02: no shipped Apache configuration enables Indexes'
fi

# --- Apache real
APACHE=$(command -v apache2 2>/dev/null || true)
[ -z "$APACHE" ] && [ -x /usr/sbin/apache2 ] && APACHE=/usr/sbin/apache2
MODDIR=/usr/lib/apache2/modules
if [ -z "$APACHE" ] || [ ! -f "$MODDIR/mod_autoindex.so" ] || ! command -v php >/dev/null 2>&1; then
    echo "SKIP: apache2 (with mod_autoindex) or php not installed; live Apache checks not run"
    [ "$failures" -eq 0 ] && echo "RESULT: all passed" || echo "RESULT: $failures failed"
    [ "$failures" -eq 0 ]; exit
fi

tmp=$(mktemp -d "${TMPDIR:-/tmp}/transversales_apache.XXXXXX")
cleanup() {
    [ -f "$tmp/httpd.pid" ] && kill "$(cat "$tmp/httpd.pid")" 2>/dev/null
    rm -rf "$tmp"
}
trap cleanup EXIT INT TERM

www=$tmp/www
html=$www/html
for d in libs themes/tlania/css images lang modules/userlist/configs var configs help admin/modules admin/assets; do
    mkdir -p "$html/$d"
    echo x > "$html/$d/file.txt"
done
echo 'body{}' > "$html/themes/tlania/css/site.css"
echo 'PNG' > "$html/images/logo.png"

port=$(php -r '$s = stream_socket_server("tcp://127.0.0.1:0"); echo substr(strrchr(stream_socket_get_name($s, FALSE), ":"), 1);')

# tlania.conf del paquete con la ruta de prueba; sin la redirección a https (no hay TLS aquí)
sed -e "s#/var/www/html#$html#g" -e '/Rewrite/d' "$CONF" > "$tmp/tlania.conf"
sed -e "s#/var/www/html#$html#g" "$HTACCESS" > "$tmp/tlania-htaccess.conf"

cat > "$tmp/httpd.conf" <<EOF
ServerRoot "$tmp"
PidFile "$tmp/httpd.pid"
ErrorLog "$tmp/error.log"
Listen 127.0.0.1:$port
ServerName 127.0.0.1
LoadModule mpm_prefork_module $MODDIR/mod_mpm_prefork.so
LoadModule authz_core_module $MODDIR/mod_authz_core.so
LoadModule mime_module $MODDIR/mod_mime.so
LoadModule dir_module $MODDIR/mod_dir.so
LoadModule autoindex_module $MODDIR/mod_autoindex.so
TypesConfig /dev/null
DocumentRoot "$html"
# Como en el apache2.conf de Debian 13
<Directory />
    Options FollowSymLinks
    AllowOverride None
    Require all denied
</Directory>
<Directory "$www/">
    Options Indexes FollowSymLinks
    AllowOverride None
    Require all granted
</Directory>
DirectoryIndex index.html
Include "$tmp/tlania.conf"
Include "$tmp/tlania-htaccess.conf"
EOF

if ! "$APACHE" -t -f "$tmp/httpd.conf" >"$tmp/syntax.log" 2>&1; then
    fail 'T6-02: Apache accepts tlania.conf' "$(tail -3 "$tmp/syntax.log" | tr '\n' ' ')"
    echo "RESULT: $failures failed"; exit 1
fi
pass 'T6-02: Apache accepts tlania.conf'
"$APACHE" -f "$tmp/httpd.conf" -k start >"$tmp/start.log" 2>&1

# Código HTTP y cuerpo de una petición sin sesión
get() {
    php -r '
        $ctx = stream_context_create(array("http" => array("ignore_errors" => TRUE, "follow_location" => 0, "timeout" => 5)));
        for ($i = 0; $i < 50; $i++) {
            $body = @file_get_contents($argv[1], FALSE, $ctx);
            if ($body !== FALSE) break;
            usleep(100000);
        }
        $code = isset($http_response_header[0]) ? (int)substr($http_response_header[0], 9, 3) : 0;
        echo $code, " ", (strpos((string)$body, "Index of") !== FALSE ? "listing" : "nolisting"), "\n";
    ' "http://127.0.0.1:$port$1"
}

for d in /libs/ /themes/ /images/ /lang/ /modules/ /var/ /configs/ /help/ /admin/modules/ /admin/assets/; do
    r=$(get "$d")
    case "$r" in
        "403 nolisting") pass "T6-02: $d is not listed without a session (403)" ;;
        *) fail "T6-02: $d is not listed without a session (403)" "got: $r" ;;
    esac
done

# Los archivos estáticos siguen accesibles sin sesión
for f in /themes/tlania/css/site.css /images/logo.png /lang/file.txt; do
    r=$(get "$f")
    [ "${r%% *}" = "200" ] && pass "T6-02: static file $f still served (200)" \
        || fail "T6-02: static file $f still served (200)" "got: $r"
done
# Lo que ya se negaba sigue negado
r=$(get /modules/userlist/configs/file.txt)
[ "${r%% *}" = "403" ] && pass "module configs/ still denied (403)" || fail "module configs/ still denied (403)" "got: $r"

[ "$failures" -eq 0 ] && echo "RESULT: all passed" || echo "RESULT: $failures failed"
[ "$failures" -eq 0 ]
