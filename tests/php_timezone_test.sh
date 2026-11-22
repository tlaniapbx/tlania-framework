#!/usr/bin/env bash
# PHP fuera de la interfaz web (install_amp, crons, AGI, helpers, el
# log de tlaniaPBX) usaba UTC: el PHP de EL10 no tiene date.timezone y solo
# index.php/rest.php lo derivan de /etc/localtime. El %post del framework escribe
# /etc/php.d/timezone.ini (el archivo que mantiene system/dateconfig) a partir de la
# zona horaria del sistema cuando aún no existe. Ejecuta el fragmento de %post
# contra una raíz falsa.
# The fake root carries no EL path: on Debian the file is file.php_timezone_ini of the
# platform layer (checked in web_dropins_test.sh); the packaging that writes it is Phase 15.
root=${1:-$(cd "$(dirname "$0")/.." && pwd)}
spec="$root/tlania-framework.spec"
frag=$(sed -n '/^# Zona horaria de PHP para todo proceso PHP/,/^fi$/p' "$spec" | sed 's/%%/%/g')
fail=0
check() { if eval "$2"; then echo "PASS: $1"; else echo "FAIL: $1"; fail=1; fi; }
check "spec has the timezone fragment" '[ -n "$frag" ]'
t=$(mktemp -d); trap 'rm -rf "$t"' EXIT
mkdir -p "$t/php" "$t/zoneinfo/America" "$t/bin"
touch "$t/zoneinfo/America/Mexico_City"
printf '#!/bin/sh\necho America/Mexico_City\n' > "$t/bin/timedatectl"
printf '#!/bin/sh\nexit 0\n' > "$t/bin/systemctl"
chmod +x "$t/bin/"*
run() { PATH="$t/bin:$PATH" PHP_TZ_INI="$t/php/timezone.ini" ZONEINFO="$t/zoneinfo" bash -c "$frag"; }
run
check "timezone.ini created from the system timezone" 'grep -qx "date.timezone='"'"'America/Mexico_City'"'"'" "$t/php/timezone.ini"'
printf "date.timezone='Europe/Madrid'\n" > "$t/php/timezone.ini"
run
check "an existing timezone.ini (set from the GUI) is kept" 'grep -q Europe/Madrid "$t/php/timezone.ini"'
rm -f "$t/php/timezone.ini"
printf '#!/bin/sh\necho "../../x;rm -rf /"\n' > "$t/bin/timedatectl"
run
check "an invalid timezone name writes nothing" '[ ! -e "$t/php/timezone.ini" ]'
exit $fail
