#!/usr/bin/env bash
# SELinux enforcing support: PHP-FPM and Asterisk run as unconfined services
# (bin_t binaries) and the "issabel" CIL module lets Apache (httpd_t) reach the
# PHP-FPM socket. Verified on AlmaLinux 10 with SELinux enforcing: without it
# the web GUI answers 500 (Smarty cannot write templates_c) or 503 (connectto).
root=${1:-$(cd "$(dirname "$0")/.." && pwd)}
spec="$root/issabel-framework.spec"
cil="$root/additionals/usr/share/issabel/selinux/issabel.cil"
fail=0
check() { if eval "$2"; then echo "PASS: $1"; else echo "FAIL: $1"; fail=1; fi; }
check "CIL module present" '[ -f "$cil" ]'
check "CIL allows httpd_t to connect to the unconfined PHP-FPM socket" \
    'grep -qx "(allow httpd_t unconfined_service_t (unix_stream_socket (connectto)))" "$cil"'
check "CIL grants nothing else" '[ "$(grep -vc "^;;\|^$" "$cil")" = 1 ]'
check "spec installs the CIL module" 'grep -q "usr/share/issabel/selinux/issabel.cil" "$spec"'
check "%post loads the module when SELinux is enabled" 'grep -q "selinuxenabled" "$spec" && grep -q "semodule -i /usr/share/issabel/selinux/issabel.cil" "$spec"'
check "%post labels php-fpm and asterisk bin_t (usrmerge: /usr/bin paths)" \
    'grep -q "semanage fcontext -a -t bin_t \"\$b\"" "$spec" && grep -q "for b in /usr/bin/php-fpm /usr/bin/asterisk" "$spec"'
check "Requires(post) semanage and semodule" 'grep -q "^Requires(post):.*policycoreutils-python-utils" "$spec"'
check "erase removes the module and the file contexts" 'grep -q "semodule -r issabel" "$spec" && grep -q "semanage fcontext -d" "$spec"'
exit $fail
