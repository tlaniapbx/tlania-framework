#!/bin/sh
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-2.0-or-later
# shellcheck disable=SC2015  # pass/fail never fail
# Static check on framework/html/libs/js/base.js: the height of the change-password dialog.
fails=0
pass() { echo "PASS: $1"; }
fail() { echo "FAIL: $1"; fails=$((fails + 1)); }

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
