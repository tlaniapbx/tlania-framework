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
# shellcheck disable=SC2016  # check() evalúa más tarde el texto de su condición, en eval
# Reinicio de opcache de PHP-FPM después de que cambian los archivos web. dpkg conserva las mtimes registradas en el paquete .deb, así que un
# archivo PHP actualizado puede tener una mtime anterior a la de la caché y opcache
# (validate_timestamps) sigue ejecutando el código antiguo hasta que php-fpm se recarga (encontrado en un
# servidor real con una construcción de EL: una biblioteca corregida de agenda no se usó tras la actualización). El framework
# declara un disparador de archivo en /var/www/html y, cuando se dispara, recarga una vez por ejecución de dpkg la unidad de php-fpm que nombra
# la capa de plataforma, sin hacer fallar nunca la ejecución.
# Se comprueba sobre el paquete construido: el archivo de control triggers y el postinst extraído ejecutado con
# "triggered /var/www/html" contra una capa de plataforma simulada y un deb-systemd-invoke simulado.
# Paquetes: $TLANIA_DEB_DIR, el directorio de los paquetes .deb construidos (exportado por
# .github/ci/deb13.sh). La prueba falla, nunca omite, cuando no está definido o no contiene ningún paquete.
# Uso: bash tests/php_opcache_reload_test.sh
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

check "file trigger declared on /var/www/html (interest-noawait: the run never waits on it)" \
    'grep -qx "interest-noawait /var/www/html" "$T/ctl/triggers"'

# el postinst extraído, apuntado a una capa de plataforma simulada; deb-systemd-invoke registra sus llamadas
mkdir -p "$T/bin"
cat > "$T/platform.sh" <<'EOF'
platform_unit() { printf 'stub-%s.service\n' "$1"; }
platform_get() { echo stub; }
EOF
cat > "$T/bin/deb-systemd-invoke" <<EOF
#!/bin/sh
echo "\$*" >> "$T/calls"
exit \${STUB_RC:-0}
EOF
chmod 0755 "$T/bin/deb-systemd-invoke"
sed "s|^PLATFORM=.*|PLATFORM=$T/platform.sh|" "$T/ctl/postinst" > "$T/postinst"
check "postinst reads the platform layer from PLATFORM= (stubbed here)" '! cmp -s "$T/ctl/postinst" "$T/postinst"'

run() { rm -f "$T/calls"; PATH="$T/bin:$PATH" STUB_RC=$1 sh "$T/postinst" triggered /var/www/html >"$T/out" 2>&1; }
run 0; rc=$?
check "triggered /var/www/html exits 0" '[ $rc -eq 0 ]'
check "it reloads the php-fpm unit of the platform layer exactly once" \
    '[ "$(cat "$T/calls" 2>/dev/null)" = "try-reload-or-restart stub-php_fpm.service" ]'
run 1; rc=$?
check "a failing reload never fails the dpkg run" '[ $rc -eq 0 ] && [ -s "$T/calls" ]'
finish
