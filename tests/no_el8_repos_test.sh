#!/usr/bin/env bash
# El paquete del framework no debe instalar los repositorios yum de Issabel para EL8:
# sus paquetes están compilados para EL8 y su clave GPG está firmada con SHA1 (EL10
# la rechaza), y dnf traería paquetes de EL8 como issabel-portknock 4.0.
root=${1:-$(cd "$(dirname "$0")/.." && pwd)}
spec="$root/issabel-framework.spec"
fail=0
check() { if eval "$2"; then echo "PASS: $1"; else echo "FAIL: $1"; fail=1; fi; }
check "spec installs no yum .repo file" "! grep -qE '^(mv|cp|install) .*yum\.repos\.d/|^%?(config[^ ]* )?/etc/yum\.repos\.d/' \"$spec\""
check "no Issabel .repo file shipped in additionals" "[ -z \"\$(find \"$root/additionals\" -name '*.repo')\" ]"
exit $fail
