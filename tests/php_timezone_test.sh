#!/usr/bin/env bash
# PHP outside the web interface (install_amp, crons, AGI, helpers, the
# issabelPBX log) used UTC: EL10 PHP has no date.timezone and only
# index.php/rest.php derive it from /etc/localtime. The framework %post writes
# /etc/php.d/timezone.ini (the file system/dateconfig maintains) from the
# system timezone when it does not exist yet. Runs the %post fragment
# against a fake root.
root=${1:-$(cd "$(dirname "$0")/.." && pwd)}
spec="$root/issabel-framework.spec"
frag=$(sed -n '/^# PHP timezone for every PHP process/,/^fi$/p' "$spec" | sed 's/%%/%/g')
fail=0
check() { if eval "$2"; then echo "PASS: $1"; else echo "FAIL: $1"; fail=1; fi; }
check "spec has the timezone fragment" '[ -n "$frag" ]'
t=$(mktemp -d); trap 'rm -rf "$t"' EXIT
mkdir -p "$t/etc/php.d" "$t/zoneinfo/America" "$t/bin"
touch "$t/zoneinfo/America/Mexico_City"
printf '#!/bin/sh\necho America/Mexico_City\n' > "$t/bin/timedatectl"
printf '#!/bin/sh\nexit 0\n' > "$t/bin/systemctl"
chmod +x "$t/bin/"*
run() { PATH="$t/bin:$PATH" PHP_TZ_INI="$t/etc/php.d/timezone.ini" ZONEINFO="$t/zoneinfo" bash -c "$frag"; }
run
check "timezone.ini created from the system timezone" 'grep -qx "date.timezone='"'"'America/Mexico_City'"'"'" "$t/etc/php.d/timezone.ini"'
printf "date.timezone='Europe/Madrid'\n" > "$t/etc/php.d/timezone.ini"
run
check "an existing timezone.ini (set from the GUI) is kept" 'grep -q Europe/Madrid "$t/etc/php.d/timezone.ini"'
rm -f "$t/etc/php.d/timezone.ini"
printf '#!/bin/sh\necho "../../x;rm -rf /"\n' > "$t/bin/timedatectl"
run
check "an invalid timezone name writes nothing" '[ ! -e "$t/etc/php.d/timezone.ini" ]'
exit $fail
