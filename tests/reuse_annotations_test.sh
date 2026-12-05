#!/bin/bash
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-2.0-or-later
# UL-058: archivos sin etiqueta SPDX propia que REUSE.toml dejaba bajo el marcador LicenseRef-Tlania-Unresolved
# aunque hay evidencia clara de su licencia. Se resuelve la anotación que REUSE.toml aplica a cada archivo con la
# semántica de REUSE (`*` no cruza `/`, `**` sí; sin llaves; la última anotación que coincide gana) y se comprueba:
#   1. la cabecera propia heredada de la plataforma original «(GPL) Version 2» sin «later version» -> GPL-2.0-only (S19);
#   2. la cabecera propia heredada «either version 3 ... any later version» de pbxapi: se anota como GPL-3.0-or-later;
#   3. las tipografías WOFF2 de themes/*/fonts/tania -> OFL-1.1 (LICENSE.md de cada directorio);
#   4. decisiones del propietario D-E (jscalendar -> LGPL-2.0-or-later, también en debian/copyright) y D-F (datos de
#      la fuente DejaVu -> LicenseRef-DejaVu-Fonts).
# Comprobación previa: un archivo sin evidencia (por ejemplo, .gitignore) sigue bajo el marcador.
cd "$(dirname "$0")/.." || exit 1
command -v python3 >/dev/null || { echo "SKIP: python3 not found"; exit 0; }

python3 -I - <<'EOF'
import os, re, subprocess, sys
try:
    import tomllib
except ImportError:
    print("SKIP: python3 without tomllib"); sys.exit(0)

TAG = "SPDX-" + "License-Identifier:"
FOUNDATION = "Is" + "sabel Foundation"  # el nombre se arma para no escribirlo literalmente
files = subprocess.run(["git", "ls-files", "-z"], capture_output=True, check=True).stdout.decode().split("\0")
files = [f for f in files if f and os.path.isfile(f)]
anns = tomllib.load(open("REUSE.toml", "rb")).get("annotations", [])

def glob_re(g):
    out, i = "", 0
    while i < len(g):
        if g.startswith("**", i): out += ".*"; i += 2
        elif g[i] == "*": out += "[^/]*"; i += 1
        elif g[i] == "\\" and i + 1 < len(g): out += re.escape(g[i + 1]); i += 2
        else: out += re.escape(g[i]); i += 1
    return re.compile(out + r"\Z")

rules = []
for a in anns:
    paths = a["path"] if isinstance(a["path"], list) else [a["path"]]
    rules.append(([glob_re(p) for p in paths], a.get("SPDX-License-Identifier")))

def resolved(f):
    lic = None
    for rxs, l in rules:
        if any(rx.match(f) for rx in rxs): lic = l
    return lic

def head(f, n=4000):
    with open(f, "rb") as fh:
        return fh.read(n).decode("utf-8", "replace")

fails = 0
def check(name, ok):
    global fails
    print(("PASS: " if ok else "FAIL: ") + name)
    if not ok: fails += 1

v2, v3, fonts = [], [], []
for f in files:
    if f.endswith((".png", ".gif", ".jpg", ".webp", ".ico", ".woff", ".woff2", ".ttf", ".eot")):
        if re.fullmatch(r"framework/html/themes/[^/]+/fonts/tania/[^/]+\.woff2", f): fonts.append(f)
        continue
    t = head(f)
    if TAG in t: continue
    if "subject to the General Public License" in t and re.search(r"\(GPL\)\s*Version 2", t) \
            and not re.search(r"later version", t, re.I):
        v2.append(f)
    elif f.startswith("framework/html/pbxapi/") and not f.startswith("framework/html/pbxapi/lib/") \
            and FOUNDATION in t and re.search(r"either version 3 of the License, or", t):
        v3.append(f)

def group(name, fs, lic):
    bad = [f for f in fs if resolved(f) != lic]
    check(f"{name}: {len(fs)} files resolve to {lic}", fs and not bad)
    for f in bad[:10]: print(f"  {f}: {resolved(f)}")

group("inherited (GPL) Version 2 headers", v2, "GPL-2.0-only")
group("pbxapi inherited version 3 or later headers", v3, "GPL-3.0-or-later")
group("themes/*/fonts/tania WOFF2", fonts, "OFL-1.1")
# Segunda ronda: componentes incluidos cuya licencia fija el origen (AUDIT-REPORT 13.3 de tlania-distro).
ENTYPO = "framework/html/libs/font-icons/entypo/"
TCPDF = "framework/html/libs/tcpdf/"
entypo_css = [f for f in files if f.startswith(ENTYPO + "css/")]
entypo_font = [f for f in files if f.startswith(ENTYPO + "font/")]
group("Entypo CSS generated from the Fontello templates", entypo_css, "MIT")
group("Entypo font files", entypo_font, "OFL-1.1 AND CC-BY-SA-3.0")
check("Entypo bundle has 6 CSS and 4 font files", (len(entypo_css), len(entypo_font)) == (6, 4))
group("TCPDF VERSION and font metadata", [TCPDF + "VERSION", TCPDF + "fonts/dejavusans.php"], "LGPL-3.0-or-later")
group("TCPDF ICC profile from icc-profiles-free", [TCPDF + "include/sRGB.icc"], "Zlib")
# Decisiones del propietario del 2026-12-04 (tlania-distro docs/legal/LICENSE-POLICY.md, sección 6).
JSCAL = "framework/html/libs/js/jscalendar/"
jscal = [f for f in files if f.startswith(JSCAL)]
group("D-E: jscalendar (LGPL without a version)", jscal, "LGPL-2.0-or-later")
check("D-E: jscalendar bundle has 74 files", len(jscal) == 74)
group("D-F: DejaVu font data", [TCPDF + "fonts/dejavusans.z", TCPDF + "fonts/dejavusans.ctg.z"],
      "LicenseRef-DejaVu-Fonts")
dc = open("debian/copyright", encoding="utf-8").read()
m = re.search(r"^Files: framework/html/libs/js/jscalendar/\*\n(?:.+\n)*?License: (\S+)", dc, re.M)
check("D-E: debian/copyright gives jscalendar LGPL-2.0-or-later", bool(m) and m.group(1) == "LGPL-2.0-or-later")
check("D-E: debian/copyright has the LGPL-2.0-or-later text paragraph", re.search(r"^License: LGPL-2\.0-or-later\n ", dc, re.M) is not None)
group("still without evidence (Tlania note)", [TCPDF + "README.tlania"], "LicenseRef-Tlania-Unresolved")
check("TCPDF code keeps LGPL-3.0-or-later", resolved(TCPDF + "tcpdf.php") == "LGPL-3.0-or-later")
used = set()
for _, l in rules:
    used.update(t for t in re.split(r"\s+|[()]", l or "") if t and t not in ("AND", "OR", "WITH"))
missing = sorted(i for i in used if not os.path.isfile(f"LICENSES/{i}.txt"))
check("every license id used in REUSE.toml has its text in LICENSES/", not missing)
for i in missing: print(f"  missing LICENSES/{i}.txt")
check(".gitignore keeps the LicenseRef-Tlania-Unresolved placeholder",
      resolved(".gitignore") == "LicenseRef-Tlania-Unresolved")

if fails:
    print(f"FAIL: {fails} check(s)"); sys.exit(1)
print("PASS: REUSE.toml records the license that the evidence states")
EOF
