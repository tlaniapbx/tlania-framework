#!/bin/sh
# shellcheck disable=SC2015,SC2016  # pass/fail never fail; literal $( ) is the test input
# Shell twin of the platform layer (T14.1): additionals/usr/share/tlania/platform.sh, sourced
# by root helpers. Checks platform_get / platform_unit / platform_pkg_installed /
# platform_pkg_version and platform_file_ok (the root ownership rule, called with a faked
# euid so no root is needed). POSIX sh only: runs under dash and bash.
# Usage: sh tests/platform_sh_test.sh
top=$(cd "$(dirname "$0")/.." && pwd)
PSH=$top/additionals/usr/share/tlania/platform.sh
DATA=$top/additionals/usr/share/tlania/platform.d/debian13.conf
EL10=$top/tests/fixtures/platform.d/test-el10.conf
fails=0
pass() { echo "PASS: $1"; }
fail() { echo "FAIL: $1${2:+ ($2)}"; fails=$((fails + 1)); }
eq() { if [ "$2" = "$3" ]; then pass "$1"; else fail "$1" "got '$2', want '$3'"; fi; }

if [ ! -f "$PSH" ]; then
    fail "platform.sh exists"
    echo "$fails check(s) failed"; exit 1
fi
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
# run a command line with platform.sh sourced, data file $1
run() { f=$1; shift; TLANIA_PLATFORM_FILE=$f sh -c '. "$0"; "$@"' "$PSH" "$@"; }

eq "platform_get unit.apache" "$(run "$DATA" platform_get unit.apache)" apache2
eq "platform_get dir.php_sessions" "$(run "$DATA" platform_get dir.php_sessions)" /var/lib/php/session-asterisk
eq "platform_unit apache" "$(run "$DATA" platform_unit apache)" apache2.service
eq "platform_unit mariadb" "$(run "$DATA" platform_unit mariadb)" mariadb.service
eq "EL10 fixture: platform_unit apache" "$(run "$EL10" platform_unit apache)" httpd.service

# unknown key: exit 2, the key named on stderr, nothing on stdout
out=$(run "$DATA" platform_get unit.nosuchthing 2>"$tmp/err"); rc=$?
eq "unknown key exits 2" "$rc" 2
eq "unknown key prints nothing on stdout" "$out" ""
grep -q 'unit.nosuchthing' "$tmp/err" && pass "unknown key is named on stderr" || fail "unknown key is named on stderr" "$(cat "$tmp/err")"
run "$DATA" platform_unit nosuchthing >/dev/null 2>"$tmp/err"; rc=$?
eq "platform_unit of an unknown name exits 2" "$rc" 2
grep -q 'unit.nosuchthing' "$tmp/err" && pass "platform_unit names the key" || fail "platform_unit names the key"

# empty value, malformed line, invalid key, duplicate key, missing file: errors (exit 2)
printf 'unit.empty=\nunit.full=x\n' > "$tmp/empty.conf"
run "$tmp/empty.conf" platform_get unit.empty >/dev/null 2>"$tmp/err"; rc=$?
eq "empty value exits 2" "$rc" 2
grep -q 'unit.empty' "$tmp/err" && pass "empty value names the key" || fail "empty value names the key"
eq "a full key next to an empty one still resolves" "$(run "$tmp/empty.conf" platform_get unit.full)" x
printf 'no equals sign\nunit.a=1\n' > "$tmp/malformed.conf"
printf 'bad key=1\n' > "$tmp/badkey.conf"
printf 'a.b=1\na.b=2\n' > "$tmp/dup.conf"
for n in malformed badkey dup; do
    run "$tmp/$n.conf" platform_get unit.a >/dev/null 2>&1; rc=$?
    eq "a $n file is refused (exit 2)" "$rc" 2
done
run "$tmp/nosuchfile.conf" platform_get unit.apache >/dev/null 2>&1; rc=$?
eq "a missing data file exits 2" "$rc" 2

# the data file is data: a value with shell syntax comes back verbatim, nothing runs
printf 'x.cmd=$(touch %s/pwned) `touch %s/pwned2`; touch %s/pwned3\n' "$tmp" "$tmp" "$tmp" > "$tmp/inject.conf"
v=$(run "$tmp/inject.conf" platform_get x.cmd)
eq "shell syntax in a value is returned verbatim" "$v" "\$(touch $tmp/pwned) \`touch $tmp/pwned2\`; touch $tmp/pwned3"
[ ! -e "$tmp/pwned" ] && [ ! -e "$tmp/pwned2" ] && [ ! -e "$tmp/pwned3" ] && pass "no command in a value runs" || fail "no command in a value runs"

# root ownership rule, with a faked euid
cp "$DATA" "$tmp/mode.conf"
for m in 664 646 666; do
    chmod "$m" "$tmp/mode.conf"
    run "$DATA" platform_file_ok "$tmp/mode.conf" 0 2>"$tmp/err"; rc=$?
    [ "$rc" -ne 0 ] && grep -q writable "$tmp/err" && pass "mode $m refused when euid is 0" || fail "mode $m refused when euid is 0" "rc=$rc"
done
chmod 644 "$tmp/mode.conf"
me=$(id -u)
if [ "$me" -ne 0 ]; then
    run "$DATA" platform_file_ok "$tmp/mode.conf" 0 2>"$tmp/err"; rc=$?
    [ "$rc" -ne 0 ] && grep -q root "$tmp/err" && pass "file not owned by root refused when euid is 0" || fail "file not owned by root refused when euid is 0"
    run "$DATA" platform_file_ok "$tmp/mode.conf" "$me"; eq "the same file is accepted for its owner" "$?" 0
fi
if [ -f /etc/os-release ] && [ "$(stat -L -c %u /etc/os-release)" = 0 ]; then
    run "$DATA" platform_file_ok /etc/os-release 0; eq "a root-owned 0644 file is accepted when euid is 0" "$?" 0
fi

# package queries go through bin.pkg_query with dpkg-query's CLI and the pkg.* map
mkdir "$tmp/bin"
cat > "$tmp/bin/dpkg-query" <<'EOF'
#!/bin/sh
# stub: logs its argv; tlaniapbx installed 5.0.0.7, tlania-security not installed
echo "$*" >> "${0%/bin/dpkg-query}/calls"
pkg=$(eval echo "\${$#}")
case "$pkg" in
    tlaniapbx) case "$*" in *Status*) echo installed ;; *) echo 5.0.0.7 ;; esac ;;
    tlania-half) case "$*" in *Status*) echo config-files ;; *) echo 1.0 ;; esac ;;
    *) echo "dpkg-query: no packages found matching $pkg" >&2; exit 1 ;;
esac
EOF
chmod 755 "$tmp/bin/dpkg-query"
sed "s#^bin.pkg_query=.*#bin.pkg_query=$tmp/bin/dpkg-query#" "$DATA" > "$tmp/pkg.conf"
run "$tmp/pkg.conf" platform_pkg_installed tlaniaPBX; eq "platform_pkg_installed tlaniaPBX (mapped to tlaniapbx)" "$?" 0
grep -q -- '-W' "$tmp/calls" && grep -q ' tlaniapbx$' "$tmp/calls" && pass "the query used dpkg-query -W on the mapped name" || fail "the query used dpkg-query -W on the mapped name" "$(cat "$tmp/calls")"
run "$tmp/pkg.conf" platform_pkg_installed tlania-security 2>/dev/null; rc=$?
eq "a package that is not installed returns 1" "$rc" 1
run "$tmp/pkg.conf" platform_pkg_installed tlania-half 2>/dev/null; rc=$?
eq "a removed package with config files left is not installed" "$rc" 1
eq "platform_pkg_version tlaniaPBX" "$(run "$tmp/pkg.conf" platform_pkg_version tlaniaPBX)" 5.0.0.7
out=$(run "$tmp/pkg.conf" platform_pkg_version tlania-security 2>/dev/null); rc=$?
eq "platform_pkg_version of a missing package prints nothing" "$out" ""
eq "platform_pkg_version of a missing package returns 1" "$rc" 1
run "$tmp/pkg.conf" platform_pkg_installed '-x' >/dev/null 2>&1; rc=$?
eq "a package name starting with - is refused (exit 2)" "$rc" 2

echo
[ $fails -eq 0 ] && echo "all checks passed" || { echo "$fails check(s) failed"; exit 1; }
