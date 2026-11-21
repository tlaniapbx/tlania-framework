#!/usr/bin/env bash
# Files in /etc that issabel-framework creates must have an owner package (rpm -qf), so
# that rpm -V checks them and a clean install reproduces them (baseline handmade.md, T2.4):
#  - /etc/sudoers.d/issabel: shipped as a file, root:root 0440, %config (an upgrade replaces
#    a hand edit, keeping it as .rpmsave, as the old %post overwrite did); valid for visudo.
#  - /etc/php.d/timezone.ini: still written by %post from the system timezone and later by
#    the date/time module, so %ghost %config(noreplace) (rpm owns it, never writes it).
set -uo pipefail
here=$(cd "$(dirname "$0")" && pwd)
spec=$here/../issabel-framework.spec
src=$here/../additionals/etc/sudoers
pass=0; fail=0
ok()  { pass=$((pass+1)); echo "PASS $*"; }
bad() { fail=$((fail+1)); echo "FAIL $*"; }
body=$(sed '/^%changelog/,$d' "$spec")
files=$(sed -n '/^%files$/,/^%files /p' "$spec")
install=$(sed -n '/^%install$/,/^%pre$/p' "$spec")
post=$(sed -n '/^%post$/,/^%preun$/p' "$spec")

grep -qxF '%config %attr(0440, root, root) /etc/sudoers.d/issabel' <<< "$files" \
    && ok "sudoers.d/issabel packaged root:root 0440 %config" || bad "sudoers.d/issabel not packaged 0440"
grep -qE 'install -D? ?-m 0440 .*additionals/etc/sudoers .*/etc/sudoers.d/issabel' <<< "$install" \
    && ok "%install puts additionals/etc/sudoers at /etc/sudoers.d/issabel" || bad "%install does not install the sudoers file"
grep -q 'sudoers.d' <<< "$post" && bad "%post still writes /etc/sudoers.d" || ok "%post does not write /etc/sudoers.d"
grep -q 'usr/share/issabel/sudoers' <<< "$body" && bad "spec still uses /usr/share/issabel/sudoers" \
    || ok "no copy in /usr/share/issabel/sudoers"
if command -v visudo >/dev/null 2>&1; then
    out=$(visudo -cf "$src" 2>&1) && ok "visudo -cf: $out" || bad "visudo -cf: $out"
else
    echo "SKIP visudo not installed"
fi

grep -qxF '%ghost %config(noreplace) %attr(0644, root, root) /etc/php.d/timezone.ini' <<< "$files" \
    && ok "php.d/timezone.ini owned as %ghost %config(noreplace) 0644" || bad "php.d/timezone.ini not owned"
grep -q 'printf "date.timezone=' <<< "$post" && ok "%post still writes timezone.ini" \
    || bad "%post no longer writes timezone.ini"
echo "pass=$pass fail=$fail"
[ "$fail" = 0 ]
