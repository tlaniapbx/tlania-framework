#!/usr/bin/env bash
# Bridge release (T7.2 of the Tlania plan): %preun skips its uninstall actions while
# /var/lib/tlania/migrating exists (same guard line in every bridge issabel-* spec), the
# httpd.conf/php.conf reverts only run on erase, and %posttrans re-applies both patches.
# The behaviour itself is tested in containers by tlania-distro tests/upgrade/.
# Usage: tests/bridge_scriptlets_test.sh [repo] [built-rpm]
root=${1:-$(cd "$(dirname "$0")/.." && pwd)}
rpm=${2:-$(ls "$root"/ci-out/issabel-framework-[0-9]*.noarch.rpm 2>/dev/null | head -1)}
spec=$root/issabel-framework.spec
fail=0
check() { if eval "$2"; then echo "PASS: $1"; else echo "FAIL: $1"; fail=1; fi; }
GUARD='[ -e /var/lib/tlania/migrating ] && exit 0'
# body of a scriptlet section of the spec, comments and blank lines dropped
section() { awk -v s="$1" '/^%[a-z]/{p=($1==s)} p && !/^%/' "$spec" | grep -v '^[[:space:]]*\(#\|$\)'; }
preun=$(section %preun)
check "%preun starts with the bridge guard" "[ \"\$(echo \"\$preun\" | head -1)\" = '$GUARD' ]"
check "php.conf revert only inside 'if [ \$1 -eq 0 ]'" "echo \"\$preun\" | grep -B1 'php_value session.save_path,php_value' | head -1 | grep -q 'if \[ \$1 -eq 0 \]'"
check "httpd.conf revert only inside 'if [ \$1 -eq 0 ]'" "echo \"\$preun\" | grep -B1 '#User.sapache,User apache' | head -1 | grep -q 'if \[ \$1 -eq 0 \]'"
check "no revert runs outside an erase branch" "! echo \"\$preun\" | grep -E '^sed ' "
posttrans=$(section %posttrans)
check "%posttrans re-applies #User/#Group apache and #php_value (anchored)" "[ \"\$(echo \"\$posttrans\" | grep -c '^sed --in-place \"s,^')\" = 3 ]"
check "%preun still deletes on a plain erase (previous behaviour)" "echo \"\$preun\" | grep -q 'semodule -r issabel' && echo \"\$preun\" | grep -q 'issabel-dbprocess \"delete\"'"
check "tool installed 0755 root" "grep -q '^%attr(0755, root, root) /usr/bin/tlania-migrate-from-issabel\$' \"$spec\""
if [ -n "$rpm" ] && command -v rpm > /dev/null; then
    s=$(rpm -qp --scripts "$rpm" 2> /dev/null)
    check "built RPM: preun has the guard" "echo \"\$s\" | grep -qxF '$GUARD'"
    check "built RPM: has a posttrans scriptlet" "echo \"\$s\" | grep -q '^posttrans scriptlet'"
    check "built RPM ships /usr/bin/tlania-migrate-from-issabel" "rpm -qpl '$rpm' | grep -qx /usr/bin/tlania-migrate-from-issabel"
else
    echo "SKIP: no built RPM to inspect"
fi
exit $fail
