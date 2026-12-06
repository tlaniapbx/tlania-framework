#!/bin/sh
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-2.0-or-later
# shellcheck disable=SC2015  # pass/fail nunca fallan
# Tema tania3: los diálogos de Bootstrap de las páginas de la PBX (reglas del cortafuegos, puertos, ...)
# usan .modal-content, cuyo fondo predeterminado es blanco. El tema define el texto del cuerpo en color
# crema, así que, si el tema no redefine .modal-content, las etiquetas de cada diálogo quedan en crema
# sobre blanco y no se leen. Verificaciones estáticas sobre tania-pbx.css.
CSS="${CSS:-framework/html/themes/tania3/css/tania-pbx.css}"
fails=0
pass() { echo "PASS: $1"; }
fail() { echo "FAIL: $1"; fails=$((fails + 1)); }

[ -r "$CSS" ] || { echo "FAIL: $CSS not readable"; exit 1; }

# una regla de la familia de superficies oscuras incluye .modal-content y define el fondo de superficie y el color del texto
awk '/\.modal-content/ { inrule = 1 } inrule && /background: var\(--tl-surface\)/ { bg = 1 } inrule && /color: var\(--tl-text\)/ { fg = 1 }
     inrule && /\}/ { if (bg && fg) ok = 1; inrule = 0; bg = 0; fg = 0 }
     END { exit !ok }' "$CSS" \
    && pass "tania-pbx.css: .modal-content gets the surface background and the theme text color" \
    || fail "tania-pbx.css: .modal-content gets the surface background and the theme text color"

# el encabezado y el pie de un diálogo de Bootstrap usan la superficie elevada, igual que los de Bulma
grep -E '\.modal-header' "$CSS" | grep -q . \
    && pass "tania-pbx.css: .modal-header is themed" || fail "tania-pbx.css: .modal-header is themed"
grep -E '\.modal-footer' "$CSS" | grep -q . \
    && pass "tania-pbx.css: .modal-footer is themed" || fail "tania-pbx.css: .modal-footer is themed"

# la estructura principal carga tania.css (tania-pbx.css solo se carga dentro del marco de la PBX): los
# diálogos de las páginas de seguridad necesitan la regla también ahí
MAIN="${MAIN:-framework/html/themes/tania3/css/tania.css}"
awk '/^\.modal-content[ ,{]/ { inrule = 1 } inrule && /background: var\(--tl-surface\)/ { bg = 1 } inrule && /color: var\(--tl-text\)/ { fg = 1 }
     inrule && /\}/ { if (bg && fg) ok = 1; inrule = 0; bg = 0; fg = 0 }
     END { exit !ok }' "$MAIN" \
    && pass "tania.css: .modal-content gets the surface background and the theme text color (main shell)" \
    || fail "tania.css: .modal-content gets the surface background and the theme text color (main shell)"

# .neo-module-content conserva una transformación (la animación tl-rise usa fill-mode "both") y un contenedor
# de tamaño (container-type: inline-size): ambos lo convierten en el bloque contenedor de los descendientes con
# position:fixed y en un contexto de apilamiento, de modo que un diálogo de Bootstrap dentro de él se abría 283 px
# más abajo, bajo el fondo que Bootstrap agrega a <body>: el fondo recibía todos los clics y el diálogo no se podía
# usar. La estructura de la consola mueve cada diálogo a <body> al abrirlo.
JS="${JS:-framework/html/themes/tania3/js/tlania-shell.js}"
grep -qE "show\.bs\.modal" "$JS" && grep -qE "appendTo\((document\.)?body|appendTo\('body'\)" "$JS" \
    && pass "tlania-shell.js: dialogs are moved to <body> on show.bs.modal" \
    || fail "tlania-shell.js: dialogs are moved to <body> on show.bs.modal"

# El diálogo vive en <body> (véase abajo), fuera de .main-content, por lo que las reglas limitadas a ".main-content"
# ya no alcanzan sus controles: sin reglas propias los campos quedaban blancos, los títulos de sección (legend,
# #333 de Bootstrap) ilegibles sobre la superficie oscura y los botones de 16 px de alto (widgets.css
# ".button { height: 16px }").
rule_has() { # $1 = selector fragment, $2 = declaration fragment
    awk -v sel="$1" -v decl="$2" 'index($0, sel) { inrule = 1 } inrule && index($0, decl) { ok = 1 } inrule && /\}/ { if (ok) found = 1; inrule = 0; ok = 0 }
        END { exit !found }' "$MAIN"
}
rule_has '.modal-content :is(input[type=text]' 'background: var(--tl-sidebar)' \
    && pass "tania.css: dialog text fields use the dark field background" || fail "tania.css: dialog text fields use the dark field background"
rule_has '.modal-content legend' 'color: var(--tl-text)' \
    && pass "tania.css: dialog section titles (legend) use the theme text color" || fail "tania.css: dialog section titles (legend) use the theme text color"
rule_has '.modal-content :is(input[type=submit]' 'height: auto' \
    && pass "tania.css: dialog buttons reset the 16 px height of widgets.css" || fail "tania.css: dialog buttons reset the 16 px height of widgets.css"
rule_has '.modal-content :is(input[type=submit]' 'background: var(--tl-royal)' \
    && pass "tania.css: dialog buttons use the primary button color" || fail "tania.css: dialog buttons use the primary button color"

# El diálogo de cambio de contraseña (menú del usuario) se abría con 160 px de alto: su contenido (tres campos y el
# botón, 209 px a 1366x900) disponía de solo 140 px, así que el botón «Actualizar» quedaba bajo el borde inferior y
# exigía un desplazamiento que nadie veía. Con 240 px se muestra el formulario completo (comprobado en el sistema
# de laboratorio de la versión alfa 4: borde inferior del botón en 532, del diálogo en 592).
BASE="${BASE:-framework/html/libs/js/base.js}"
h=$(sed -n "/a.setadminpassword/,/ShowModalPopUP/p" "$BASE" | sed -n "s/.*ShowModalPopUP(arrData\['title'\], *[0-9]*, *\([0-9]*\),.*/\1/p" | tail -1)
[ -n "$h" ] && [ "$h" -ge 240 ] \
    && pass "base.js: the change-password dialog is at least 240 px high (the button fits)" \
    || fail "base.js: the change-password dialog is at least 240 px high (the button fits) — got '$h'"

[ "$fails" = 0 ] && echo "all checks passed" || echo "$fails check(s) failed"
[ "$fails" = 0 ]
