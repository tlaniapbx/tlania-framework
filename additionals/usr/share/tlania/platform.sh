# Tlania platform layer, shell twin of /usr/share/tlania/libs/TlaniaPlatform.class.php (T14.1).
# Sourced by root helpers:  . /usr/share/tlania/platform.sh
#
#   platform_get KEY               prints the value; unknown or empty key, unreadable, unsafe or
#                                  malformed data file: message on stderr, exit status 2
#   platform_unit NAME             platform_get unit.NAME, plus ".service"
#   platform_pkg_installed NAME    exit 0 when the package (pkg.NAME, else NAME) is installed
#   platform_pkg_version NAME      prints its version; exit 1 when it is not installed
#   platform_file_ok FILE EUID     exit 0 when FILE may be read by a process with that euid
#                                  (as root: owned by root, not group/world-writable)
#
# Data file: /usr/share/tlania/platform.d/debian13.conf, or TLANIA_PLATFORM_FILE (tests).
# Format: "key=value" lines, "#" comments, blank lines; key and value trimmed of blanks and
# tabs; a value may contain "="; no quoting, no expansion. The file is read with awk as text,
# never sourced or evaluated. POSIX sh (dash) only.

PLATFORM_DEFAULT_FILE=/usr/share/tlania/platform.d/debian13.conf

platform_file_ok() {
    # $1 file, $2 effective uid the rule applies to
    if [ ! -f "$1" ] || [ ! -r "$1" ]; then
        echo "platform: cannot read data file $1" >&2
        return 2
    fi
    [ "$2" = 0 ] || return 0
    _pf_st=$(stat -L -c '%u %a' -- "$1" 2>/dev/null) || {
        echo "platform: cannot stat data file $1" >&2
        return 2
    }
    _pf_uid=${_pf_st%% *}
    _pf_mode=${_pf_st#* }
    # group- or world-writable: write bit in the group or the other digit of the octal mode
    case "$_pf_mode" in
        *[2367]?|*[2367]) echo "platform: data file $1 is group- or world-writable" >&2; return 2 ;;
    esac
    if [ "$_pf_uid" != 0 ]; then
        echo "platform: data file $1 is not owned by root" >&2
        return 2
    fi
    return 0
}

platform_get() {
    if [ $# -ne 1 ] || [ -z "$1" ]; then
        echo "platform: usage: platform_get KEY" >&2
        return 2
    fi
    _pf_file=${TLANIA_PLATFORM_FILE:-$PLATFORM_DEFAULT_FILE}
    platform_file_ok "$_pf_file" "$(id -u)" || {
        echo "platform: key '$1' cannot be read" >&2
        return 2
    }
    awk -v want="$1" -v src="$_pf_file" '
        { sub(/\r$/, "") }
        /^[ \t]*(#|$)/ { next }
        {
            i = index($0, "=")
            if (i == 0) { err = src ":" NR ": malformed line (no =)"; exit }
            k = substr($0, 1, i - 1); v = substr($0, i + 1)
            gsub(/^[ \t]+|[ \t]+$/, "", k); gsub(/^[ \t]+|[ \t]+$/, "", v)
            if (k !~ /^[A-Za-z0-9_.-]+$/) { err = src ":" NR ": invalid key " k; exit }
            if (k in seen) { err = src ":" NR ": duplicate key " k; exit }
            seen[k] = 1
            if (k == want) { val = v; found = 1 }
        }
        END {
            if (err != "") { print "platform: " err > "/dev/stderr"; exit 2 }
            if (!found) { print "platform: key \047" want "\047 is unknown (" src ")" > "/dev/stderr"; exit 2 }
            if (val == "") { print "platform: key \047" want "\047 is empty (" src ")" > "/dev/stderr"; exit 2 }
            print val
        }' "$_pf_file"
}

platform_unit() {
    _pf_u=$(platform_get "unit.$1") || return 2
    printf '%s.service\n' "$_pf_u"
}

# package name of a logical name: pkg.NAME when the data file has it, else NAME itself
_platform_pkg_name() {
    case "$1" in
        ''|-*|*[!A-Za-z0-9_.+-]*) echo "platform: invalid package name '$1'" >&2; return 2 ;;
    esac
    platform_get "pkg.$1" 2>/dev/null || printf '%s\n' "$1"
}

platform_pkg_installed() {
    _pf_p=$(_platform_pkg_name "$1") || return 2
    _pf_q=$(platform_get bin.pkg_query) || return 2
    # shellcheck disable=SC2016  # ${...} is a dpkg-query format, not a shell expansion
    [ "$("$_pf_q" -W -f='${db:Status-Status}' -- "$_pf_p" 2>/dev/null)" = installed ]
}

platform_pkg_version() {
    platform_pkg_installed "$1" || return $?
    _pf_p=$(_platform_pkg_name "$1") || return 2
    _pf_q=$(platform_get bin.pkg_query) || return 2
    # shellcheck disable=SC2016  # dpkg-query format
    "$_pf_q" -W -f='${Version}' -- "$_pf_p"
}
