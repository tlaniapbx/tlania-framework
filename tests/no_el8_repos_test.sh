#!/usr/bin/env bash
# The framework package must not install the Issabel EL8 yum repositories:
# their packages are built for EL8 and their GPG key is SHA1-signed (EL10
# rejects it), and dnf would pull EL8 packages such as issabel-portknock 4.0.
root=${1:-$(cd "$(dirname "$0")/.." && pwd)}
spec="$root/issabel-framework.spec"
fail=0
check() { if eval "$2"; then echo "PASS: $1"; else echo "FAIL: $1"; fail=1; fi; }
check "spec installs no yum .repo file" "! grep -qE '^(mv|cp|install) .*yum\.repos\.d/|^%?(config[^ ]* )?/etc/yum\.repos\.d/' \"$spec\""
check "no Issabel .repo file shipped in additionals" "[ -z \"\$(find \"$root/additionals\" -name '*.repo')\" ]"
exit $fail
