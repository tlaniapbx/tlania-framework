#!/bin/sh
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-2.0-or-later
# shellcheck disable=SC2015  # pass/fail never fail
# Group permissions (menu=group_permission): the group rows show an expand/collapse button. The module built it with
# the jQuery UI < 1.12 options "icons"/"text", which jQuery UI 1.14 only reads when $.uiBackCompat is set: the button
# came out without its +/- icon, with the label "&nbsp;" and the white background of the ui-lightness .ui-button
# (the theme only recolors .ui-state-default), a large white square unlike the rest of the theme (SIS-010). Without
# the icon the button could not tell its state either, so it only expanded. Static checks on the module files.
MOD="${MOD:-framework/html/modules/group_permission}"
JS="$MOD/themes/default/js/javascript.js"
CSSDIR="$MOD/themes/default/css"
JQUI="${JQUI:-framework/html/libs/js/jquery/jquery-ui-1.14.2.min.js}"
fails=0
pass() { echo "PASS: $1"; }
fail() { echo "FAIL: $1"; fails=$((fails + 1)); }

[ -r "$JS" ] || { echo "FAIL: $JS not readable"; exit 1; }

# premise: the bundled jQuery UI keeps the old button options behind $.uiBackCompat
grep -q 'uiBackCompat&&(t.widget("ui.button",t.ui.button,{options:{text:!0,icons:' "$JQUI" \
    && pass "jQuery UI 1.14: the icons/text button options need \$.uiBackCompat" \
    || fail "jQuery UI 1.14: the icons/text button options need \$.uiBackCompat"

# the module uses the current API: icon + showLabel, not icons/text
grep -qE '(^|[^a-z])icons[[:space:]]*:' "$JS" \
    && fail "javascript.js: no button uses the old 'icons' option" || pass "javascript.js: no button uses the old 'icons' option"
grep -qE 'text[[:space:]]*:[[:space:]]*false' "$JS" \
    && fail "javascript.js: no button uses the old 'text: false' option" || pass "javascript.js: no button uses the old 'text: false' option"
grep -qE "icon[[:space:]]*:[[:space:]]*'ui-icon-minusthick'" "$JS" && grep -qE 'showLabel[[:space:]]*:[[:space:]]*false' "$JS" \
    && pass "javascript.js: expand/collapse button gets its icon with icon/showLabel" \
    || fail "javascript.js: expand/collapse button gets its icon with icon/showLabel"

# the access and privilege checkboxes stay native (no .button() on them), like every other checkbox of the theme
grep -qE 'checkbox\]\[name="(resource_access|privileges)\[\]"\][^;]*\)\.button\(|\$\(this\)\.button\(' "$JS" \
    && fail "javascript.js: the checkboxes are not turned into jQuery UI buttons" \
    || pass "javascript.js: the checkboxes are not turned into jQuery UI buttons"
# the click handler that recounts the enabled modules is kept
grep -q 'updateEnabledCount(curmodule_id)' "$JS" \
    && pass "javascript.js: checking a module still updates the enabled count" \
    || fail "javascript.js: checking a module still updates the enabled count"

# the module stylesheet (loaded from themes/default/css) paints the button with the theme tokens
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
