#!/bin/sh
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-2.0-or-later
# shellcheck disable=SC2015  # pass/fail never fail
# Theme tania3: the light buttons of the PBX pages (.button.is-link.is-light: "Añadir línea troncal ..." in Trunks,
# "Refrescar Página" in Advanced Settings) used --tl-lilac-light, a token only the dark theme defines; in the light
# theme they inherited the pale turquoise of the dark one, 1.3:1 on the light background (QA-004, QA-019).
# Resolves the text and background of that rule in both themes: the light theme needs at least 4.5:1 and the dark
# theme keeps its previous text color.
PBX="${PBX:-framework/html/themes/tania3/css/tania-pbx.css}"
TOKENS="${TOKENS:-framework/html/themes/tania3/css/tania-tokens.css}"
DARK_TEXT_BEFORE="#78e7dd"
fails=0
pass() { echo "PASS: $1"; }
fail() { echo "FAIL: $1"; fails=$((fails + 1)); }

[ -r "$PBX" ] && [ -r "$TOKENS" ] || { echo "FAIL: $PBX or $TOKENS not readable"; exit 1; }

# declaration value of the light button rule ($1 = property)
btn_decl() {
    grep -F 'html[data-tlania-theme] :is(.button.is-light, .button.is-link.is-light, .button.is-info.is-light) {' "$PBX" \
        | head -n 1 | tr ';{' '\n\n' | sed -n "s/^ *$1: *\\([^!]*\\).*/\\1/p" | sed 's/ *$//' | head -n 1
}

# hex value of a token in a theme ($1 = dark|light, $2 = value such as "var(--tl-text)" or "#13262a").
# The light theme inherits every token it does not redefine from ":root, [data-tlania-theme=dark]".
resolve() {
    awk -v theme="$1" -v want="$2" '
        /^:root,/ { blk = "dark" } /^\[data-tlania-theme="light"\]/ { blk = "light" } /^\}/ { blk = "" }
        blk && match($0, /^ *--tl-[a-z0-9-]+:/) { name = $0; sub(/^ */, "", name); sub(/:.*/, "", name)
            v = $0; sub(/^[^:]*: */, "", v); sub(/;.*/, "", v); tok[blk, name] = v }
        function look(t) { return ((theme, t) in tok) ? tok[theme, t] : tok["dark", t] }
        END { v = want
            for (k = 0; k < 5 && v ~ /^var\(/; k++) { t = v; sub(/^var\(/, "", t); sub(/\).*/, "", t); v = look(t) }
            print v }' "$TOKENS"
}

# WCAG contrast ratio of two #rrggbb colors
contrast() {
    awk -v a="$1" -v b="$2" '
        function hex(h,  i, c, n) { n = 0; h = tolower(h); for (i = 1; i <= 2; i++) { c = index("0123456789abcdef", substr(h, i, 1)) - 1; n = n * 16 + c } return n }
        function lin(c) { c /= 255; return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ^ 2.4 }
        function lum(x) { return 0.2126 * lin(hex(substr(x, 2, 2))) + 0.7152 * lin(hex(substr(x, 4, 2))) + 0.0722 * lin(hex(substr(x, 6, 2))) }
        BEGIN { la = lum(a); lb = lum(b); if (la < lb) { t = la; la = lb; lb = t }; printf "%.2f\n", (la + 0.05) / (lb + 0.05) }'
}

bg_decl=$(btn_decl background)
fg_decl=$(btn_decl color)
[ -n "$bg_decl" ] && [ -n "$fg_decl" ] \
    && pass "tania-pbx.css: the light button rule sets a background ($bg_decl) and a text color ($fg_decl)" \
    || fail "tania-pbx.css: the light button rule sets a background and a text color"

for theme in dark light; do
    bg=$(resolve "$theme" "$bg_decl"); fg=$(resolve "$theme" "$fg_decl")
    if echo "$bg$fg" | grep -qE '^#[0-9a-fA-F]{6}#[0-9a-fA-F]{6}$'; then
        ratio=$(contrast "$bg" "$fg")
        awk -v r="$ratio" 'BEGIN { exit !(r >= 4.5) }' \
            && pass "$theme theme: light button text $fg on $bg has contrast $ratio:1 (>= 4.5:1)" \
            || fail "$theme theme: light button text $fg on $bg has contrast $ratio:1 (>= 4.5:1)"
    else
        fail "$theme theme: light button colors resolve to hex values (got '$bg' and '$fg')"
    fi
done

fg=$(resolve dark "$fg_decl")
[ "$fg" = "$DARK_TEXT_BEFORE" ] \
    && pass "dark theme: the light button text keeps its color $DARK_TEXT_BEFORE" \
    || fail "dark theme: the light button text keeps its color $DARK_TEXT_BEFORE (got '$fg')"

[ "$fails" = 0 ] && echo "all checks passed" || echo "$fails check(s) failed"
[ "$fails" = 0 ]
