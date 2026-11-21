#!/usr/bin/env bash
# /var/www/db holds acl.db (web users), settings.db, email.db...: it must not be
# writable by every local account (T4.12/T4.13 of the Tlania plan). php-fpm and Asterisk
# run as asterisk (owner); prosody reads acl.db read-only, so the directory stays
# traversable (0755), never world-writable.
# Usage: tests/www_db_mode_test.sh [repo] [built-rpm]
root=${1:-$(cd "$(dirname "$0")/.." && pwd)}
rpm=${2:-$(ls "$root"/ci-out/issabel-framework-[0-9]*.noarch.rpm 2>/dev/null | head -1)}
spec="$root/issabel-framework.spec"
fail=0
check() { if eval "$2"; then echo "PASS: $1"; else echo "FAIL: $1"; fail=1; fi; }
check "spec never makes /var/www/db world-writable" "! grep -qE 'chmod +0?7[0-7]7 +[^ ]*/var/www/db' \"$spec\""
check "spec packages /var/www/db as a 0755 asterisk:asterisk directory" "grep -qE '^%dir %attr\\(0755, *asterisk, *asterisk\\) /var/www/db\$' \"$spec\""
check "/var/www/backup is still packaged (previous behaviour)" "grep -qE '^/var/www/backup\$' \"$spec\""
if [ -n "$rpm" ] && command -v rpm >/dev/null; then
    mode=$(rpm -qp --qf '[%{FILEMODES:perms} %{FILEUSERNAME}:%{FILEGROUPNAME} %{FILENAMES}\n]' "$rpm" 2>/dev/null | awk '$3=="/var/www/db"{print $1" "$2}')
    check "built RPM: /var/www/db is drwxr-xr-x asterisk:asterisk (got '$mode')" "[ \"$mode\" = 'drwxr-xr-x asterisk:asterisk' ]"
else
    echo "SKIP: no built RPM to inspect"
fi
exit $fail
