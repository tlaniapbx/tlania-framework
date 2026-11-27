#!/bin/bash
# shellcheck disable=SC2016  # check() evaluates its condition text later, in eval
# change_tlania_passwords (root helper, run through `sudo tlania-helper` by the web user asterisk
# with any argv) sets the root, MariaDB root and web admin passwords. It must act only while the
# first boot is pending, a state only root can create (/var/lib/tlania-firstboot/pending, in the
# root:root 0700 directory of tlania-firstboot), and must reject every password outside the
# charset of the first-boot form (^[a-zA-Z0-9@]+$, at most 128 characters), before any change.
# /etc/asterisk/firstboot (the marker the PHP form looks for) is no gate: asterisk owns
# /etc/asterisk (tlania-asterisk statoverride 0770 asterisk) and can create it.
#
# As a plain user: argument and gate refusals (nothing can be changed anyway).
# As root (.github/ci/asroot): the real gate and real changes. It changes the root password and
# replaces /usr/bin/tlania-admin-passwords with a stub (both restored on exit, with the first-boot
# state and /etc/asterisk), so it runs only on a throwaway system: the deb13 CI job container
# (GITHUB_ACTIONS=true inside a container), a builder marked /run/tlania-throwaway-builder
# (tlania-distro lab/run-from-zero-qemu.sh), or with CHANGE_PW_TEST_DESTRUCTIVE=1 set by hand.
# Anywhere else (a lab container, a workstation) the root checks are skipped, e.g.
#   sudo -n docker run --rm --privileged -e CHANGE_PW_TEST_DESTRUCTIVE=1 \
#       -v "$PWD:/src:ro" tlania/ci-deb13:local bash /src/tests/change_tlania_passwords_test.sh
# Usage: bash tests/change_tlania_passwords_test.sh
set -u
top=$(cd "$(dirname "$0")/.." && pwd)
H=$top/framework/setup/usr/share/tlania/privileged/change_tlania_passwords
pass=0; fail=0
ok()  { pass=$((pass + 1)); echo "PASS: $*"; }
bad() { fail=$((fail + 1)); echo "FAIL: $*"; }
check() { if eval "$2"; then ok "$1"; else bad "$1"; fi; }
finish() { echo "tests: pass=$pass fail=$fail"; [ "$fail" -eq 0 ]; exit $?; }
T=$(mktemp -d)
trap 'rm -rf "$T"' EXIT

run() { bash "$H" "$@" >"$T/out" 2>"$T/err"; rc=$?; }

# --- argument validation (before the gate: no state needed) -----------------------------------
good=Passw0rd@x
for bad_pw in 'a b' 'x;id' '$(id)' 'pw`id`' "a'b" 'p*' 'é1A' '-' ''; do
    run -a "$bad_pw" -m "$good" -r "$good"
    check "admin password '$bad_pw' is refused: non-zero exit, message on stderr (rc=$rc)" \
        '[ "$rc" -ne 0 ] && [ -s "$T/err" ]'
done
run -a "$good" -m 'x y' -r "$good"
check "MariaDB password outside the charset is refused (rc=$rc)" '[ "$rc" -ne 0 ] && grep -qi "mariadb" "$T/err"'
run -a "$good" -m "$good" -r 'x;reboot'
check "root password outside the charset is refused (rc=$rc)" '[ "$rc" -ne 0 ] && grep -qi "root" "$T/err"'
long=$(printf 'A%.0s' $(seq 1 129))
run -a "$long" -m "$good" -r "$good"
check "a password longer than 128 characters is refused (rc=$rc)" '[ "$rc" -ne 0 ] && [ -s "$T/err" ]'
run -r "$good"
check "all three passwords are required (only -r given, rc=$rc)" '[ "$rc" -ne 0 ] && [ -s "$T/err" ]'
run --bogus
check "an unknown option is refused (rc=$rc)" '[ "$rc" -ne 0 ]'

if [ "$(id -u)" != 0 ]; then
    # --- gate, as a plain user: no pending first boot on this machine -------------------------
    if [ -e /var/lib/tlania-firstboot/pending ]; then
        echo "SKIP: gate refusal as a plain user (/var/lib/tlania-firstboot/pending exists here)"
    else
        run -a "$good" -m "$good" -r "$good"
        check "valid passwords with no pending first boot are refused (rc=$rc)" \
            '[ "$rc" -ne 0 ] && grep -qi "first boot" "$T/err"'
    fi
    finish
fi

# --- as root: real gate and real changes, throwaway system only -------------------------------
throwaway() {
    [ "${CHANGE_PW_TEST_DESTRUCTIVE:-}" = 1 ] && return 0
    [ -f /run/tlania-throwaway-builder ] && return 0
    # the deb13 CI job runs as root in a fresh job container (.github/workflows/deb13.yml)
    [ "${GITHUB_ACTIONS:-}" = true ] && { [ -f /.dockerenv ] || [ -f /run/.containerenv ]; }
}
if ! throwaway; then
    echo "SKIP: root checks (they change the root password): only in the deb13 CI container, on a" \
        "builder marked /run/tlania-throwaway-builder or with CHANGE_PW_TEST_DESTRUCTIVE=1"
    finish
fi
id asterisk >/dev/null 2>&1 || useradd -r -M -d /var/lib/asterisk asterisk
S=/var/lib/tlania-firstboot
P=$S/pending
A=/usr/bin/tlania-admin-passwords
# what this test changes comes back on exit: later root tests share the CI container
root_before=$(getent shadow root | cut -d: -f2)
mkdir "$T/saved"
[ -e "$S" ] && cp -a "$S" "$T/saved/state"
[ -e "$A" ] && cp -a "$A" "$T/saved/admin"
[ -d /etc/asterisk ] && stat -c '%u:%g %a' /etc/asterisk > "$T/saved/etc-asterisk"
[ -e /etc/asterisk/firstboot ] && cp -a /etc/asterisk/firstboot "$T/saved/firstboot"
restore() {
    usermod -p "$root_before" root
    rm -rf "$S"; [ -e "$T/saved/state" ] && cp -a "$T/saved/state" "$S"
    rm -f "$A"; [ -e "$T/saved/admin" ] && cp -a "$T/saved/admin" "$A"
    rm -f /etc/asterisk/firstboot
    [ -e "$T/saved/firstboot" ] && cp -a "$T/saved/firstboot" /etc/asterisk/firstboot
    if [ -s "$T/saved/etc-asterisk" ]; then
        read -r own mode < "$T/saved/etc-asterisk"; chown "$own" /etc/asterisk; chmod "$mode" /etc/asterisk
    else
        rmdir /etc/asterisk 2>/dev/null
    fi
}
trap 'restore; rm -rf "$T"' EXIT
rm -rf "$S"; install -d -o root -g root -m 0700 "$S"
install -d -o asterisk -g asterisk -m 0770 /etc/asterisk
rm -f /etc/asterisk/firstboot
CALLS=$T/admin-calls
cat > "$A" <<EOF
#!/bin/sh
printf '%s\n' "\$*" >> "$CALLS"
exit \${STUB_ADMIN_RC:-0}
EOF
chmod 0755 "$A"
rootline() { getent shadow root | cut -d: -f2; }
changed() { [ "$(rootline)" != "$before" ]; }
admin_called() { [ -s "$CALLS" ]; }
attempt() { before=$(rootline); : > "$CALLS"; run "$@"; }

# the audit PoC: asterisk creates /etc/asterisk/firstboot itself, no pending first boot
runuser -u asterisk -- touch /etc/asterisk/firstboot
attempt -a "$good" -m "$good" -r Pwn3dRoot99
check "PoC: /etc/asterisk/firstboot made by asterisk, no pending first boot: refused, nothing changed (rc=$rc)" \
    '[ "$rc" -ne 0 ] && grep -qi "first boot" "$T/err" && ! changed && ! admin_called'
rm -f /etc/asterisk/firstboot

# pending owned by asterisk (planted through a writable directory)
chmod 0777 "$S"; runuser -u asterisk -- touch "$P"
attempt -a "$good" -m "$good" -r Pwn3dRoot99
check "pending in a directory others can write: refused, nothing changed (rc=$rc)" \
    '[ "$rc" -ne 0 ] && ! changed && ! admin_called'
chmod 0700 "$S"
attempt -a "$good" -m "$good" -r Pwn3dRoot99
check "pending owned by asterisk: refused, nothing changed (rc=$rc)" '[ "$rc" -ne 0 ] && ! changed && ! admin_called'
rm -f "$P"

# directory owned by asterisk
chown asterisk "$S"; runuser -u asterisk -- touch "$P" 2>/dev/null || touch "$P"
attempt -a "$good" -m "$good" -r Pwn3dRoot99
check "state directory owned by asterisk: refused, nothing changed (rc=$rc)" '[ "$rc" -ne 0 ] && ! changed && ! admin_called'
rm -f "$P"; chown root "$S"

# pending is a symlink (to a root-owned regular file) or a directory
ln -s /etc/hostname "$P"
attempt -a "$good" -m "$good" -r Pwn3dRoot99
check "pending is a symlink: refused, nothing changed (rc=$rc)" '[ "$rc" -ne 0 ] && ! changed && ! admin_called'
rm -f "$P"; mkdir "$P"
attempt -a "$good" -m "$good" -r Pwn3dRoot99
check "pending is a directory: refused, nothing changed (rc=$rc)" '[ "$rc" -ne 0 ] && ! changed && ! admin_called'
rmdir "$P"

# state directory replaced by a symlink to a root-owned directory holding a pending file
mkdir -p "$T/fake"; touch "$T/fake/pending"; rm -rf "$S"; ln -s "$T/fake" "$S"
attempt -a "$good" -m "$good" -r Pwn3dRoot99
check "state directory is a symlink: refused, nothing changed (rc=$rc)" '[ "$rc" -ne 0 ] && ! changed && ! admin_called'
rm -f "$S"; install -d -o root -g root -m 0700 "$S"

# a real pending first boot: root-owned regular file in the root-only directory
touch "$P"; chmod 0644 "$P"
attempt -a "Adm1n@pw" -m "Db0pass" -r "R00tpass"
check "pending first boot: accepted (rc=$rc), root password changed" '[ "$rc" -eq 0 ] && changed'
check "pending first boot: tlania-admin-passwords --cli change <mariadb> <admin> called" \
    'grep -qx -- "--cli change Db0pass Adm1n@pw" "$CALLS"'
check "pending first boot: the helper leaves the pending marker to tlania-firstboot" '[ -f "$P" ]'

# a failing step is reported
STUB_ADMIN_RC=1 run -a "Adm1n@pw" -m "Db0pass" -r "R00tpass3"
check "tlania-admin-passwords failing makes the helper fail (rc=$rc)" '[ "$rc" -ne 0 ]'
rm -f "$P"
finish
