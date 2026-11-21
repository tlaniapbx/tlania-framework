#!/usr/bin/env bash
# Tlania T3.1: the registration module (cloud registration of the upstream project through
# cloud.issabel.org and my.issabel.com) is removed. Nothing in the GUI may still call
# menu=registration, the framework stops managing register.db (left in place as data)
# and the root helpers that wrote the registration key file are gone.
root=${1:-$(cd "$(dirname "$0")/.." && pwd)}
html="$root/framework/html"
fail=0
check() { if eval "$2"; then echo "PASS: $1"; else echo "FAIL: $1"; fail=1; fi; }

check "module directory removed" "[ ! -e '$html/modules/registration' ]"
check "global modules are _tlaniautils and _tlaniapanel only" \
    "[ \"\$(php -r 'function checkFrameworkDatabases(\$d) {} function load_theme(\$p) {} function load_version_tlania(\$p) {}
        include \"$html/configs/default.conf.php\"; echo implode(\",\", \$arrConf[\"elx_framework_globalmodules\"]);')\" = '_tlaniautils,_tlaniapanel' ]"
check "base.js no longer calls menu=registration" "! grep -q \"'registration'\" '$html/libs/js/base.js'"
check "base.js keeps the About dialog (_tlaniautils showAboutUs)" "grep -q \"action: *'showAboutUs'\" '$html/libs/js/base.js'"
check "no theme shows the register link" "! grep -rq 'register_link' '$html/themes'"
check "index.php assigns no registration labels" "! grep -q 'lblRegisterCm' '$html/index.php'"
check "db.info no longer manages register.db" "! grep -q '^\[register\]' '$root/framework/setup/db/db.info'"
check "no register.db update scripts" "[ ! -e '$root/framework/setup/db/update/register' ]"
# the removed helpers were the <product>key and renamekey programs: no privileged helper named *key
check "registration key helpers removed (no privileged *key helper)" \
    "[ -d '$root/framework/setup/usr/share/tlania/privileged' ] && [ -z \"\$(find '$root/framework/setup/usr/share/tlania/privileged' -name '*key')\" ]"
check "no privileged helper writes a key file in /etc" "! grep -rqE '/etc/[a-z]+\\.key' '$root/framework/setup/usr/share/tlania/privileged'"
check "other framework databases still managed (acl, menu, samples, settings)" \
    "[ \"\$(grep -c '^\[\(acl\|menu\|samples\|settings\)\]' '$root/framework/setup/db/db.info')\" = 4 ]"
exit $fail
