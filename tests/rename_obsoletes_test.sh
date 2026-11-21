#!/usr/bin/env bash
# Tlania D5: tlania-framework and tlania-framework-themes-extra replace the packages of the old
# name on upgrade. Each one obsoletes the old package below its own version-release and provides
# the old name at its exact version-release, so dnf upgrade swaps them and nothing that still
# requires the old name breaks. The bound follows Version/Release: a release bump that forgets
# the Obsoletes bound would leave the old package installable next to the new one.
root=${1:-$(cd "$(dirname "$0")/.." && pwd)}
spec="$root/tlania-framework.spec"
fail=0
ok() { echo "PASS: $1"; }
bad() { echo "FAIL: $1"; fail=1; }

ver=$(sed -n 's/^Version:[[:space:]]*//p' "$spec" | head -1)
rel=$(sed -n 's/^Release:[[:space:]]*//p' "$spec" | head -1)
[ -n "$ver" ] && [ -n "$rel" ] && ok "Version/Release read: $ver-$rel" || bad "Version/Release not found"
[ "$(sed -n 's/^Name:[[:space:]]*//p' "$spec")" = tlania-framework ] && ok "Name is tlania-framework" || bad "Name is not tlania-framework"

# preamble of the main package (up to %description) and of the subpackage
main=$(sed -n '1,/^%description/p' "$spec")
sub=$(sed -n '/^%package themes-extra/,/^%description themes-extra/p' "$spec")
[ -n "$sub" ] && ok "subpackage themes-extra found" || bad "subpackage themes-extra not found"

grep -qxF "Obsoletes: issabel-framework < $ver-$rel" <<< "$main" \
    && ok "main package obsoletes the old name below $ver-$rel" || bad "main package: Obsoletes bound missing or not $ver-$rel"
grep -qxF 'Provides: issabel-framework = %{version}-%{release}' <<< "$main" \
    && ok "main package provides the old name" || bad "main package: Provides of the old name missing"
grep -qxF "Obsoletes: issabel-framework-themes-extra < $ver-$rel" <<< "$sub" \
    && ok "themes-extra obsoletes the old name below $ver-$rel" || bad "themes-extra: Obsoletes bound missing or not $ver-$rel"
grep -qxF 'Provides: issabel-framework-themes-extra = %{version}-%{release}' <<< "$sub" \
    && ok "themes-extra provides the old name" || bad "themes-extra: Provides of the old name missing"
# the elastix-* upgrade lines stay as they were
grep -qxF 'Obsoletes: elastix-framework' <<< "$main" && grep -qxF 'Provides: elastix-framework' <<< "$main" \
    && ok "elastix-framework Obsoletes/Provides kept" || bad "elastix-framework Obsoletes/Provides changed"
exit $fail
