#!/bin/sh
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-2.0-or-later
# shellcheck disable=SC2015  # pass/fail never fail
# Theme tania3: the preformatted output of the module pages (Asterisk CLI, logs, ping) is a <pre> styled in
# tania.css. It used --tl-obsidian (dark in both themes) with --tl-text (dark in the light theme), so in the
# light theme the text was dark on dark (found while verifying SIS-004 of tlania-system).
# Resolves the background and text tokens of that rule in both themes and requires a contrast of at least 7:1.
MAIN="${MAIN:-framework/html/themes/tania3/css/tania.css}"
TOKENS="${TOKENS:-framework/html/themes/tania3/css/tania-tokens.css}"
fails=0
pass() { echo "PASS: $1"; }
fail() { echo "FAIL: $1"; fails=$((fails + 1)); }

[ -r "$MAIN" ] && [ -r "$TOKENS" ] || { echo "FAIL: $MAIN or $TOKENS not readable"; exit 1; }

# declaration value of the rule "body.page-body .main-content pre {" ($1 = property)
pre_decl() {
    awk -v prop="$1" '/^body\.page-body \.main-content pre \{/ { inrule = 1 }
        inrule { n = split($0, d, ";"); for (i = 1; i <= n; i++) { s = d[i]; sub(/^[ {]*/, "", s)
            if (index(s, prop ":") == 1) { sub(/^[^:]*: */, "", s); sub(/ *!important.*/, "", s); print s; exit } } }
        inrule && /\}/ { exit }' "$MAIN"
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

bg_decl=$(pre_decl background)
fg_decl=$(pre_decl color)
[ -n "$bg_decl" ] && [ -n "$fg_decl" ] \
    && pass "tania.css: the <pre> rule sets a background ($bg_decl) and a text color ($fg_decl)" \
    || fail "tania.css: the <pre> rule sets a background and a text color"

for theme in dark light; do
    bg=$(resolve "$theme" "$bg_decl"); fg=$(resolve "$theme" "$fg_decl")
    if echo "$bg$fg" | grep -qE '^#[0-9a-fA-F]{6}#[0-9a-fA-F]{6}$'; then
        ratio=$(contrast "$bg" "$fg")
        awk -v r="$ratio" 'BEGIN { exit !(r >= 7) }' \
            && pass "$theme theme: <pre> text $fg on $bg has contrast $ratio:1 (>= 7:1)" \
            || fail "$theme theme: <pre> text $fg on $bg has contrast $ratio:1 (>= 7:1)"
    else
        fail "$theme theme: <pre> colors resolve to hex values (got '$bg' and '$fg')"
    fi
done

[ "$fails" = 0 ] && echo "all checks passed" || echo "$fails check(s) failed"
[ "$fails" = 0 ]
