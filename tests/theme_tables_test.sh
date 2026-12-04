#!/bin/sh
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-2.0-or-later
# shellcheck disable=SC2015  # pass/fail never fail
# Theme tania3: the PBX base stylesheet paints the even rows of .alt_table light lilac
# (mainstyle.css ".alt_table tr:nth-child(even) { background-color: #eee6ff }"). The theme only restyled the
# Bulma striped tables, so on the dark theme the "Puertos FXS" row of the DAHDI hardware page was cream text
# on lilac, unreadable (found while illustrating the training guide, PBA-011).
# Static checks on tania-pbx.css.
CSS="${CSS:-framework/html/themes/tania3/css/tania-pbx.css}"
fails=0
pass() { echo "PASS: $1"; }
fail() { echo "FAIL: $1"; fails=$((fails + 1)); }

[ -r "$CSS" ] || { echo "FAIL: $CSS not readable"; exit 1; }

SEL=':is\(\.table\.is-striped tbody, \.alt_table\) tr:not\(\.is-selected\):nth-child\(even\)'
grep -qE "^html\[data-tlania-theme\] $SEL \{ background: var\(--tl-stripe\) !important; \}" "$CSS" \
    && pass "tania-pbx.css: even .alt_table rows use the theme stripe on the dark theme" \
    || fail "tania-pbx.css: even .alt_table rows use the theme stripe on the dark theme"
grep -qE "^html\[data-tlania-theme=\"light\"\] $SEL \{ background: color-mix\(in srgb, var\(--tl-primary\) 5%, transparent\) !important; \}" "$CSS" \
    && pass "tania-pbx.css: even .alt_table rows use the light theme stripe" \
    || fail "tania-pbx.css: even .alt_table rows use the light theme stripe"
# the light rule must come after the generic one: both have the same specificity
dark=$(grep -nE "^html\[data-tlania-theme\] $SEL" "$CSS" | cut -d: -f1)
light=$(grep -nE "^html\[data-tlania-theme=\"light\"\] $SEL" "$CSS" | cut -d: -f1)
[ -n "$dark" ] && [ -n "$light" ] && [ "$light" -gt "$dark" ] \
    && pass "tania-pbx.css: the light stripe rule comes after the dark one" \
    || fail "tania-pbx.css: the light stripe rule comes after the dark one"
# selected rows keep their highlight
grep -qE '^html\[data-tlania-theme\] \.table tr\.is-selected \{ background: var\(--tl-royal\) !important; \}' "$CSS" \
    && pass "tania-pbx.css: selected rows keep the royal highlight" \
    || fail "tania-pbx.css: selected rows keep the royal highlight"

[ "$fails" = 0 ] && echo "all checks passed" || echo "$fails check(s) failed"
[ "$fails" = 0 ]
