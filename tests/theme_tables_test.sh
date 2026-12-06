#!/bin/sh
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-2.0-or-later
# shellcheck disable=SC2015  # pass/fail nunca fallan
# Tema tania3: la hoja de estilos base de la PBX pinta de lila claro las filas pares de .alt_table
# (mainstyle.css ".alt_table tr:nth-child(even) { background-color: #eee6ff }"). El tema solo rediseñaba las
# tablas rayadas de Bulma, así que en el tema oscuro la fila «Puertos FXS» de la página de hardware DAHDI tenía
# texto crema sobre lila y no se leía.
# Verificaciones estáticas sobre tania-pbx.css.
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
# la regla del tema claro debe ir después de la genérica: ambas tienen la misma especificidad
dark=$(grep -nE "^html\[data-tlania-theme\] $SEL" "$CSS" | cut -d: -f1)
light=$(grep -nE "^html\[data-tlania-theme=\"light\"\] $SEL" "$CSS" | cut -d: -f1)
[ -n "$dark" ] && [ -n "$light" ] && [ "$light" -gt "$dark" ] \
    && pass "tania-pbx.css: the light stripe rule comes after the dark one" \
    || fail "tania-pbx.css: the light stripe rule comes after the dark one"
# las filas seleccionadas conservan su resaltado
grep -qE '^html\[data-tlania-theme\] \.table tr\.is-selected \{ background: var\(--tl-royal\) !important; \}' "$CSS" \
    && pass "tania-pbx.css: selected rows keep the royal highlight" \
    || fail "tania-pbx.css: selected rows keep the royal highlight"

[ "$fails" = 0 ] && echo "all checks passed" || echo "$fails check(s) failed"
[ "$fails" = 0 ]
