#!/bin/sh
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-2.0-or-later
# shellcheck disable=SC2015  # pass/fail nunca fallan
# Permisos de grupo (menu=group_permission): las filas de grupo muestran un botón para expandir y contraer. El módulo
# lo construía con las opciones "icons"/"text" de jQuery UI anterior a 1.12, que jQuery UI 1.14 solo lee cuando
# $.uiBackCompat está activo: el botón salía sin su icono +/-, con la etiqueta "&nbsp;" y con el fondo blanco de
# .ui-button de ui-lightness (el tema solo recolorea .ui-state-default), un cuadro blanco grande distinto del resto
# del tema. Sin el icono tampoco podía indicar su estado, así que solo expandía. Verificaciones estáticas sobre los
# archivos del módulo.
MOD="${MOD:-framework/html/modules/group_permission}"
JS="$MOD/themes/default/js/javascript.js"
CSSDIR="$MOD/themes/default/css"
JQUI="${JQUI:-framework/html/libs/js/jquery/jquery-ui-1.14.2.min.js}"
fails=0
pass() { echo "PASS: $1"; }
fail() { echo "FAIL: $1"; fails=$((fails + 1)); }

[ -r "$JS" ] || { echo "FAIL: $JS not readable"; exit 1; }

# premisa: el jQuery UI incluido conserva las opciones antiguas del botón detrás de $.uiBackCompat
grep -q 'uiBackCompat&&(t.widget("ui.button",t.ui.button,{options:{text:!0,icons:' "$JQUI" \
    && pass "jQuery UI 1.14: the icons/text button options need \$.uiBackCompat" \
    || fail "jQuery UI 1.14: the icons/text button options need \$.uiBackCompat"

# el módulo usa la API actual (icon y showLabel), no icons/text
grep -qE '(^|[^a-z])icons[[:space:]]*:' "$JS" \
    && fail "javascript.js: no button uses the old 'icons' option" || pass "javascript.js: no button uses the old 'icons' option"
grep -qE 'text[[:space:]]*:[[:space:]]*false' "$JS" \
    && fail "javascript.js: no button uses the old 'text: false' option" || pass "javascript.js: no button uses the old 'text: false' option"
grep -qE "icon[[:space:]]*:[[:space:]]*'ui-icon-minusthick'" "$JS" && grep -qE 'showLabel[[:space:]]*:[[:space:]]*false' "$JS" \
    && pass "javascript.js: expand/collapse button gets its icon with icon/showLabel" \
    || fail "javascript.js: expand/collapse button gets its icon with icon/showLabel"

# las casillas de acceso y de privilegios siguen siendo nativas (sin .button()), como las demás casillas del tema
grep -qE 'checkbox\]\[name="(resource_access|privileges)\[\]"\][^;]*\)\.button\(|\$\(this\)\.button\(' "$JS" \
    && fail "javascript.js: the checkboxes are not turned into jQuery UI buttons" \
    || pass "javascript.js: the checkboxes are not turned into jQuery UI buttons"
# se conserva el manejador de clic que recuenta los módulos habilitados
grep -q 'updateEnabledCount(curmodule_id)' "$JS" \
    && pass "javascript.js: checking a module still updates the enabled count" \
    || fail "javascript.js: checking a module still updates the enabled count"

# la hoja de estilos del módulo (cargada desde themes/default/css) pinta el botón con los tokens del tema
CSS=""
for f in "$CSSDIR"/*.css; do [ -r "$f" ] && { CSS="$f"; break; }; done
[ -n "$CSS" ] && pass "module stylesheet present in $CSSDIR" || fail "module stylesheet present in $CSSDIR"
rule_has() { # $1 = selector fragment, $2 = declaration fragment
    [ -n "$CSS" ] || return 1
    awk -v sel="$1" -v decl="$2" 'index($0, sel) { inrule = 1 } inrule && index($0, decl) { ok = 1 } inrule && /\}/ { if (ok) found = 1; inrule = 0; ok = 0 }
        END { exit !found }' "$CSS"
}
rule_has 'button.resource-branch-manip' 'background: var(--tl-' \
    && pass "css: the button uses a theme surface background" || fail "css: the button uses a theme surface background"
rule_has 'button.resource-branch-manip' 'border: 1px solid var(--tl-border)' \
    && pass "css: the button uses the theme border" || fail "css: the button uses the theme border"
rule_has 'button.resource-branch-manip' 'width: 16px' \
    && pass "css: the button has the size of a checkbox" || fail "css: the button has the size of a checkbox"
rule_has 'button.resource-branch-manip .ui-icon' 'background-image: none' \
    && pass "css: the icon does not use the dark ui-lightness sprite" || fail "css: the icon does not use the dark ui-lightness sprite"
rule_has 'button.resource-branch-manip .ui-icon' 'color: var(--tl-text)' \
    && pass "css: the +/- sign uses the theme text color" || fail "css: the +/- sign uses the theme text color"

[ "$fails" = 0 ] && echo "all checks passed" || echo "$fails check(s) failed"
[ "$fails" = 0 ]
