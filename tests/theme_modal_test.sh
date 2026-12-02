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

[ "$fails" = 0 ] && echo "all checks passed" || echo "$fails check(s) failed"
[ "$fails" = 0 ]
