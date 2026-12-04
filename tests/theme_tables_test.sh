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

grep -E '^html\[data-tlania-theme\] \.alt_table tr:nth-child\(even\) \{[^}]*background: var\(--tl-stripe\) !important' "$CSS" | grep -q . \
    && pass "tania-pbx.css: even .alt_table rows use the theme stripe on the dark theme" \
    || fail "tania-pbx.css: even .alt_table rows use the theme stripe on the dark theme"
grep -E '^html\[data-tlania-theme="light"\] \.alt_table tr:nth-child\(even\) \{' "$CSS" | grep -q . \
    && pass "tania-pbx.css: even .alt_table rows follow the light theme stripe" \
    || fail "tania-pbx.css: even .alt_table rows follow the light theme stripe"
# the Bulma striped tables keep their rule
grep -qE '^html\[data-tlania-theme\] \.table\.is-striped tbody tr:not\(\.is-selected\):nth-child\(even\)' "$CSS" \
    && pass "tania-pbx.css: the striped Bulma tables keep their rule" \
    || fail "tania-pbx.css: the striped Bulma tables keep their rule"

[ "$fails" = 0 ] && echo "all checks passed" || echo "$fails check(s) failed"
[ "$fails" = 0 ]
