#!/bin/bash
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-2.0-or-later
# Every file whose header carries an SPDX copyright tag also declares its license (reuse lint); a copyright tag alone
# leaves the file under the REUSE.toml placeholder LicenseRef-Tlania-Unresolved. UL-052 and UL-053 (owner decision
# 2026-12-04): the group_permission JavaScript and the userlist edit_userExtension.tpl template are GPL-2.0-only, the
# license of the PaloSanto index.php of the same modules. The tags are split so this script does not declare them.
cd "$(dirname "$0")/.." || exit 1

copyright_tag='SPDX-''FileCopyrightText:'
license_tag='SPDX-''License-Identifier:'
fails=0
pass() { echo "PASS: $1"; }
fail() { echo "FAIL: $1"; fails=$((fails + 1)); }

# UL-052, UL-053: the license line sits inside the Tlania block, right after its copyright tag
for f in framework/html/modules/group_permission/themes/default/js/javascript.js \
         framework/html/modules/userlist/themes/default/edit_userExtension.tpl; do
    if head -n 15 -- "$f" | grep -qx -- "[ *]*${license_tag} GPL-2.0-only"; then
        pass "$f: GPL-2.0-only"
    else
        fail "$f: missing ${license_tag} GPL-2.0-only in its header"
    fi
done

# the module unit: both PaloSanto index.php headers declare the same license
for f in framework/html/modules/group_permission/index.php framework/html/modules/userlist/index.php; do
    head -n 20 -- "$f" | grep -q -- "${license_tag} GPL-2.0-only" \
        && pass "$f: GPL-2.0-only" || fail "$f: expected GPL-2.0-only"
done

[ -f LICENSES/GPL-2.0-only.txt ] && pass "LICENSES/GPL-2.0-only.txt present" \
    || fail "LICENSES/GPL-2.0-only.txt missing"

# the CI runs the tests as another user, where git may refuse the checkout: fall back to find
list_files() {
    if git rev-parse --is-inside-work-tree >/dev/null 2>&1; then
        git ls-files -z
    else
        find . -path ./.git -prune -o -path ./ci-out -prune -o -type f -printf '%P\0'
    fi
}

# general gate: a copyright tag in the first 40 lines needs a license identifier in the first 60 lines
while IFS= read -r -d '' f; do
    case "$f" in
        *.md|*.csv|*.txt|LICENSES/*|REUSE.toml) continue ;;
    esac
    [ -f "$f" ] || continue
    head -n 40 -- "$f" | grep -q -- "$copyright_tag" || continue
    head -n 60 -- "$f" | grep -q -- "$license_tag" \
        || fail "$f: copyright tag without a license identifier"
done < <(list_files)

if [ "$fails" -ne 0 ]; then
    echo "FAIL: $fails check(s)"
    exit 1
fi
echo "PASS: every SPDX copyright tag comes with a license identifier"
