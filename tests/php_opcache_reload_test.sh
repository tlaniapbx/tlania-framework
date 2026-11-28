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
# shellcheck disable=SC2016  # check() evaluates its condition text later, in eval
# PHP-FPM opcache reset after web files change (T15.2c). dpkg keeps the archive mtimes, so an
# updated PHP file can carry an mtime older than the cached one and the opcache
# (validate_timestamps) keeps running the old code until php-fpm reloads (found on a real
# server with an EL build: a fixed agenda library was not used after the update). The framework
# declares a file trigger on /var/www/html and, when it fires, reloads the php-fpm unit named
# by the platform layer once per dpkg run, never failing the run.
# Checked on the built package: the triggers control file, and the extracted postinst run with
# "triggered /var/www/html" against a stub platform layer and a stub deb-systemd-invoke.
# Packages: $TLANIA_DEB_DIR, the directory of the built .deb packages (exported by
# .github/ci/deb13.sh). The test fails, never skips, when it is unset or holds no package.
# Usage: bash tests/php_opcache_reload_test.sh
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

# the extracted postinst, pointed at a stub platform layer; deb-systemd-invoke logs its calls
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
