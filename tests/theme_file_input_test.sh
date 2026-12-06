#!/bin/sh
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-2.0-or-later
# shellcheck disable=SC2015  # pass/fail nunca fallan
# Tema tania3: los selectores de archivo de Bulma de las páginas de la PBX (carga de música en espera, ...)
# conservan el fondo claro de Bulma en .file-cta (#f5f5f5) mientras el tema define el texto en color crema, así
# que la etiqueta «Choose a file...» quedaba en crema sobre casi blanco y no se leía.
# Verificaciones estáticas sobre tania-pbx.css.
CSS="${CSS:-framework/html/themes/tania3/css/tania-pbx.css}"
fails=0
pass() { echo "PASS: $1"; }
fail() { echo "FAIL: $1"; fails=$((fails + 1)); }

[ -r "$CSS" ] || { echo "FAIL: $CSS not readable"; exit 1; }

rule_has() { # $1 = selector fragment, $2 = declaration fragment: one rule holds both
    awk -v sel="$1" -v decl="$2" 'index($0, sel) { inrule = 1 } inrule && index($0, decl) { ok = 1 } inrule && /\}/ { if (ok) found = 1; inrule = 0; ok = 0 }
        END { exit !found }' "$CSS"
}
rule_has '.file-cta' 'background-color: var(--tl-surface-raised)' \
    && pass "tania-pbx.css: .file-cta uses the raised surface" || fail "tania-pbx.css: .file-cta uses the raised surface"
rule_has '.file-cta' 'color: var(--tl-text)' \
    && pass "tania-pbx.css: .file-cta uses the theme text color" || fail "tania-pbx.css: .file-cta uses the theme text color"
rule_has '.file-name' 'border-color: var(--tl-border)' \
    && pass "tania-pbx.css: .file-name uses the theme border" || fail "tania-pbx.css: .file-name uses the theme border"

[ "$fails" = 0 ] && echo "all checks passed" || echo "$fails check(s) failed"
[ "$fails" = 0 ]
