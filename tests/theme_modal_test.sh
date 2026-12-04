#!/bin/sh
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-2.0-or-later
# shellcheck disable=SC2015  # pass/fail never fail
# Theme tania3: the Bootstrap dialogs of the PBX pages (firewall rules, ports, ...) use .modal-content, whose
# default background is white. The theme sets the body text to a cream color, so unless the theme overrides
# .modal-content the labels of every dialog are cream on white (found in the web interface test, SEG-001).
# Static checks on tania-pbx.css.
CSS="${CSS:-framework/html/themes/tania3/css/tania-pbx.css}"
fails=0
pass() { echo "PASS: $1"; }
fail() { echo "FAIL: $1"; fails=$((fails + 1)); }

[ -r "$CSS" ] || { echo "FAIL: $CSS not readable"; exit 1; }

# a rule of the dark surface family lists .modal-content and sets the surface background and the text color
awk '/\.modal-content/ { inrule = 1 } inrule && /background: var\(--tl-surface\)/ { bg = 1 } inrule && /color: var\(--tl-text\)/ { fg = 1 }
     inrule && /\}/ { if (bg && fg) ok = 1; inrule = 0; bg = 0; fg = 0 }
     END { exit !ok }' "$CSS" \
    && pass "tania-pbx.css: .modal-content gets the surface background and the theme text color" \
    || fail "tania-pbx.css: .modal-content gets the surface background and the theme text color"

# header and footer of a Bootstrap dialog use the raised surface, like the Bulma ones
grep -E '\.modal-header' "$CSS" | grep -q . \
    && pass "tania-pbx.css: .modal-header is themed" || fail "tania-pbx.css: .modal-header is themed"
grep -E '\.modal-footer' "$CSS" | grep -q . \
    && pass "tania-pbx.css: .modal-footer is themed" || fail "tania-pbx.css: .modal-footer is themed"

# the main shell loads tania.css (tania-pbx.css only loads inside the PBX frame): the dialogs of the security
# pages need the rule there as well
MAIN="${MAIN:-framework/html/themes/tania3/css/tania.css}"
awk '/^\.modal-content[ ,{]/ { inrule = 1 } inrule && /background: var\(--tl-surface\)/ { bg = 1 } inrule && /color: var\(--tl-text\)/ { fg = 1 }
     inrule && /\}/ { if (bg && fg) ok = 1; inrule = 0; bg = 0; fg = 0 }
     END { exit !ok }' "$MAIN" \
    && pass "tania.css: .modal-content gets the surface background and the theme text color (main shell)" \
    || fail "tania.css: .modal-content gets the surface background and the theme text color (main shell)"

# .neo-module-content keeps a transform (the tl-rise animation uses fill-mode "both") and a size container
# (container-type: inline-size): both make it the containing block of position:fixed descendants and a stacking
# context, so a Bootstrap dialog inside it opened 283 px low, under the backdrop that Bootstrap appends to <body>:
# the backdrop swallowed every click (the dialog could not be used). The shell moves each dialog to <body> when it opens.
JS="${JS:-framework/html/themes/tania3/js/tlania-shell.js}"
grep -qE "show\.bs\.modal" "$JS" && grep -qE "appendTo\((document\.)?body|appendTo\('body'\)" "$JS" \
    && pass "tlania-shell.js: dialogs are moved to <body> on show.bs.modal" \
    || fail "tlania-shell.js: dialogs are moved to <body> on show.bs.modal"

# The dialog lives in <body> (see below), outside .main-content, so the rules scoped to ".main-content" no longer reach
# its controls: without its own rules the fields were white, the section titles (legend, Bootstrap #333) unreadable on
# the dark surface and the buttons 16 px high (widgets.css ".button { height: 16px }").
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

# The change-password dialog (user menu) opened 160 px high: its content (three fields and the button, 209 px at
# 1366x900) only had 140 px, so the «Actualizar» button sat below the bottom edge and needed a scroll nobody saw.
# 240 px shows the whole form (checked on the alpha.4 lab system: button bottom 532, dialog bottom 592).
BASE="${BASE:-framework/html/libs/js/base.js}"
h=$(sed -n "/a.setadminpassword/,/ShowModalPopUP/p" "$BASE" | sed -n "s/.*ShowModalPopUP(arrData\['title'\], *[0-9]*, *\([0-9]*\),.*/\1/p" | tail -1)
[ -n "$h" ] && [ "$h" -ge 240 ] \
    && pass "base.js: the change-password dialog is at least 240 px high (the button fits)" \
    || fail "base.js: the change-password dialog is at least 240 px high (the button fits) — got '$h'"

[ "$fails" = 0 ] && echo "all checks passed" || echo "$fails check(s) failed"
[ "$fails" = 0 ]
