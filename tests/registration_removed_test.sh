#!/usr/bin/env bash
# Tlania T3.1: the registration module (Issabel cloud registration through
# cloud.issabel.org and my.issabel.com) is removed. Nothing in the GUI may still call
# menu=registration, the framework stops managing register.db (left in place as data)
# and the root helpers that wrote /etc/issabel.key are gone.
root=${1:-$(cd "$(dirname "$0")/.." && pwd)}
html="$root/framework/html"
fail=0
check() { if eval "$2"; then echo "PASS: $1"; else echo "FAIL: $1"; fail=1; fi; }

check "module directory removed" "[ ! -e '$html/modules/registration' ]"
check "global modules are _issabelutils and _issabelpanel only" \
    "[ \"\$(php -r 'function checkFrameworkDatabases(\$d) {} function load_theme(\$p) {} function load_version_issabel(\$p) {}
        include \"$html/configs/default.conf.php\"; echo implode(\",\", \$arrConf[\"elx_framework_globalmodules\"]);')\" = '_issabelutils,_issabelpanel' ]"
check "base.js no longer calls menu=registration" "! grep -q \"'registration'\" '$html/libs/js/base.js'"
check "base.js keeps the About dialog (_issabelutils showAboutUs)" "grep -q \"action: *'showAboutUs'\" '$html/libs/js/base.js'"
check "no theme shows the register link" "! grep -rq 'register_link' '$html/themes'"
check "index.php assigns no registration labels" "! grep -q 'lblRegisterCm' '$html/index.php'"
check "db.info no longer manages register.db" "! grep -q '^\[register\]' '$root/framework/setup/db/db.info'"
check "no register.db update scripts" "[ ! -e '$root/framework/setup/db/update/register' ]"
check "issabelkey and renamekey helpers removed" \
    "[ ! -e '$root/framework/setup/usr/share/issabel/privileged/issabelkey' ] && [ ! -e '$root/framework/setup/usr/share/issabel/privileged/renamekey' ]"
check "other framework databases still managed (acl, menu, samples, settings)" \
    "[ \"\$(grep -c '^\[\(acl\|menu\|samples\|settings\)\]' '$root/framework/setup/db/db.info')\" = 4 ]"
exit $fail
