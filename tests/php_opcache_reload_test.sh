#!/usr/bin/env bash
# rpmbuild on EL10 clamps file mtimes to the changelog date (SOURCE_DATE_EPOCH),
# so an updated PHP file can keep the mtime of the previous build and PHP-FPM's
# opcache (validate_timestamps) keeps running the old code until php-fpm is
# restarted (found on a real server: a fixed agenda library was not used after
# the upgrade). The framework package reloads php-fpm once per transaction
# whenever any package installs files under /var/www/html.
root=${1:-$(cd "$(dirname "$0")/.." && pwd)}
spec="$root/issabel-framework.spec"
fail=0
check() { if eval "$2"; then echo "PASS: $1"; else echo "FAIL: $1"; fail=1; fi; }
trig=$(sed -n '/^%transfiletriggerin -- \/var\/www\/html/,/^%/p' "$spec")
check "transaction file trigger on /var/www/html" '[ -n "$trig" ]'
check "the trigger reloads php-fpm (opcache reset)" 'grep -q "systemctl try-reload-or-restart php-fpm" <<< "$trig"'
check "the trigger never fails the transaction" 'grep -q "|| :" <<< "$trig"'
exit $fail
