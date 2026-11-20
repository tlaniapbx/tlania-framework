#!/usr/bin/env bash
# Soporte de SELinux en modo enforcing: PHP-FPM y Asterisk se ejecutan como servicios sin confinar
# (binarios bin_t) y el módulo CIL "issabel" permite que Apache (httpd_t) alcance el
# socket de PHP-FPM. Verificado en AlmaLinux 10 con SELinux enforcing: sin él
# la interfaz web responde 500 (Smarty no puede escribir templates_c) o 503 (connectto).
root=${1:-$(cd "$(dirname "$0")/.." && pwd)}
spec="$root/issabel-framework.spec"
cil="$root/additionals/usr/share/issabel/selinux/issabel.cil"
fail=0
check() { if eval "$2"; then echo "PASS: $1"; else echo "FAIL: $1"; fail=1; fi; }
check "CIL module present" '[ -f "$cil" ]'
check "CIL allows httpd_t to connect to the unconfined PHP-FPM socket" \
    'grep -qx "(allow httpd_t unconfined_service_t (unix_stream_socket (connectto)))" "$cil"'
check "CIL lets prosody (XMPP auth) read the web user database, read-only" \
    'grep -qx "(allow prosody_t httpd_sys_content_t (file (getattr open read lock)))" "$cil" && grep -qx "(allow prosody_t httpd_sys_content_t (dir (getattr search)))" "$cil"'
check "CIL: fail2ban runs the Issabel ban helper as an unconfined service" \
    'grep -qx "(typetransition fail2ban_t issabel_f2b_exec_t process unconfined_service_t)" "$cil" && grep -qx "(allow unconfined_service_t issabel_f2b_exec_t (file (entrypoint getattr open read execute map)))" "$cil"'
check "%post labels the ban helper issabel_f2b_exec_t" 'grep -q "semanage fcontext -a -t issabel_f2b_exec_t /usr/libexec/issabel-f2b-nft" "$spec"'
pre=$(sed -n '/^%preun/,/^%/p' "$spec")
check "%preun deletes the file contexts before removing the module (they name its type)" \
    '[ "$(grep -n "semanage fcontext -d" <<< "$pre" | head -1 | cut -d: -f1)" -lt "$(grep -n "semodule -r issabel" <<< "$pre" | cut -d: -f1)" ]'
check "CIL grants nothing else" '[ "$(grep -vc "^;;\|^$" "$cil")" = 11 ]'
check "spec installs the CIL module" 'grep -q "usr/share/issabel/selinux/issabel.cil" "$spec"'
check "%post loads the module when SELinux is enabled" 'grep -q "selinuxenabled" "$spec" && grep -q "semodule -i /usr/share/issabel/selinux/issabel.cil" "$spec"'
check "%post labels php-fpm and asterisk bin_t (usrmerge: /usr/bin paths)" \
    'grep -q "semanage fcontext -a -t bin_t \"\$b\"" "$spec" && grep -q "for b in /usr/bin/php-fpm /usr/bin/asterisk" "$spec"'
check "Requires(post) semanage and semodule" 'grep -q "^Requires(post):.*policycoreutils-python-utils" "$spec"'
check "erase removes the module and the file contexts" 'grep -q "semodule -r issabel" "$spec" && grep -q "semanage fcontext -d" "$spec"'
exit $fail
