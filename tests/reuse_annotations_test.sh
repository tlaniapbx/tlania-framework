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
group("D-B: Tlania note on the TCPDF bundle", [TCPDF + "README.tlania"], "GPL-2.0-or-later")
check("TCPDF code keeps LGPL-3.0-or-later", resolved(TCPDF + "tcpdf.php") == "LGPL-3.0-or-later")
used = set()
for _, l in rules:
    used.update(t for t in re.split(r"\s+|[()]", l or "") if t and t not in ("AND", "OR", "WITH"))
missing = sorted(i for i in used if not os.path.isfile(f"LICENSES/{i}.txt"))
check("every license id used in REUSE.toml has its text in LICENSES/", not missing)
for i in missing: print(f"  missing LICENSES/{i}.txt")

if fails:
    print(f"FAIL: {fails} check(s)"); sys.exit(1)
print("PASS: REUSE.toml records the license that the evidence states")
EOF
rc=$?

# UL-058: decisiones del propietario del 2026-12-04 (registro: tlania-distro docs/legal/LICENSE-POLICY.md,
# sección 6). Se resuelve la anotación que REUSE.toml aplica a cada archivo sin etiqueta SPDX propia con la
# semántica de REUSE (`*` no cruza `/`, `**` sí; la última anotación que coincide gana) y se comprueba:
#   1. solo los archivos de REMAINING siguen bajo el marcador LicenseRef-Tlania-Unresolved (cada uno con su motivo);
#   2. D-D: el arte de marca de docs/images es CC-BY-SA-4.0 con el titular de Tlania;
#   3. D-A/D-C (repositorios con la concesión del README del origen): toda anotación con el titular del origen
#      («... Foundation and contributors») es GPL-2.0-or-later;
#   4. D-B: los archivos del empaquetado Debian llevan la licencia del repositorio y el titular de Tlania (solo donde
#      D-B se aplicó a debian/);
#   5. cada identificador de REUSE.toml tiene su texto en LICENSES/;
#   6. D-G (iconos derivados de Font Awesome Free -> CC-BY-4.0) y D-H (tlania_logo_pattern.png -> CC-BY-SA-4.0),
#      también en debian/copyright.
python3 -I - <<'PY'
import os, re, subprocess, sys
try:
    import tomllib
except ImportError:
    print("SKIP: python3 without tomllib"); sys.exit(0)

REPO_LICENSE = "GPL-2.0-or-later"  # vacío: D-B no se aplicó a debian/ en este repositorio
UPSTREAM_GRANT = True  # el README del origen concede «GPLv2 or Later» (D-A/D-C)
MARKER = "LicenseRef-Tlania-Unresolved"
TAG = "SPDX-" + "License-Identifier:"
UPSTREAM = "Is" + "sabel Foundation and contributors"  # el nombre se arma para no escribirlo literalmente
TLANIA = "Evert Daniel Romero Garrido <tlaniapbx@gmail.com>"
# archivos que siguen sin licencia decidible y el motivo
REMAINING = {
    "framework/html/images/application_link.png": "tercero: icono idéntico (píxel a píxel) al Silk Icon Set de Mark James (CC-BY-2.5, MED-08)",
    "framework/html/images/b.png": "tercero: imagen idéntica a la de facebox (github.com/defunkt/facebox, 60a34d7, MIT, Chris Wanstrath)",
    "framework/html/images/bl.png": "tercero: imagen idéntica a la de facebox (github.com/defunkt/facebox, 60a34d7, MIT, Chris Wanstrath)",
    "framework/html/images/br.png": "tercero: imagen idéntica a la de facebox (github.com/defunkt/facebox, 60a34d7, MIT, Chris Wanstrath)",
    "framework/html/images/clock_link.png": "tercero: icono idéntico (píxel a píxel) al Silk Icon Set de Mark James (CC-BY-2.5, MED-08)",
    "framework/html/images/closelabel.gif": "tercero: imagen idéntica a la de facebox (github.com/defunkt/facebox, 60a34d7, MIT, Chris Wanstrath)",
    "framework/html/images/core_add.png": "tercero: icono idéntico (píxel a píxel) al Silk Icon Set de Mark James (CC-BY-2.5, MED-08)",
    "framework/html/images/core_delete.png": "tercero: icono idéntico (píxel a píxel) al Silk Icon Set de Mark James (CC-BY-2.5, MED-08)",
    "framework/html/images/email_edit.png": "tercero: icono idéntico (píxel a píxel) al Silk Icon Set de Mark James (CC-BY-2.5, MED-08)",
    "framework/html/images/link.png": "tercero: icono idéntico (píxel a píxel) al Silk Icon Set de Mark James (CC-BY-2.5, MED-08)",
    "framework/html/images/loading.gif": "tercero: imagen idéntica a la de facebox (github.com/defunkt/facebox, 60a34d7, MIT, Chris Wanstrath)",
    "framework/html/images/queue_link.png": "tercero: icono idéntico (píxel a píxel) al Silk Icon Set de Mark James (CC-BY-2.5, MED-08)",
    "framework/html/images/sound_delete.png": "tercero: icono idéntico (píxel a píxel) al Silk Icon Set de Mark James (CC-BY-2.5, MED-08)",
    "framework/html/images/telephone_delete.png": "tercero: icono idéntico (píxel a píxel) al Silk Icon Set de Mark James (CC-BY-2.5, MED-08)",
    "framework/html/images/telephone_edit.png": "tercero: icono idéntico (píxel a píxel) al Silk Icon Set de Mark James (CC-BY-2.5, MED-08)",
    "framework/html/images/telephone_key.png": "tercero: icono idéntico (píxel a píxel) al Silk Icon Set de Mark James (CC-BY-2.5, MED-08)",
    "framework/html/images/time_edit.png": "tercero: icono idéntico (píxel a píxel) al Silk Icon Set de Mark James (CC-BY-2.5, MED-08)",
    "framework/html/images/time_link.png": "tercero: icono idéntico (píxel a píxel) al Silk Icon Set de Mark James (CC-BY-2.5, MED-08)",
    "framework/html/images/tl.png": "tercero: imagen idéntica a la de facebox (github.com/defunkt/facebox, 60a34d7, MIT, Chris Wanstrath)",
    "framework/html/images/tr.png": "tercero: imagen idéntica a la de facebox (github.com/defunkt/facebox, 60a34d7, MIT, Chris Wanstrath)",
    "framework/html/images/user_add.png": "tercero: icono idéntico (píxel a píxel) al Silk Icon Set de Mark James (CC-BY-2.5, MED-08)",
    "framework/html/images/user_delete.png": "tercero: icono idéntico (píxel a píxel) al Silk Icon Set de Mark James (CC-BY-2.5, MED-08)",
    "framework/html/images/user_edit.png": "tercero: icono idéntico (píxel a píxel) al Silk Icon Set de Mark James (CC-BY-2.5, MED-08)",
    "framework/html/images/user_go.png": "tercero: icono idéntico (píxel a píxel) al Silk Icon Set de Mark James (CC-BY-2.5, MED-08)",
    "framework/html/pbxapi/Parsedown.php": "tercero: Parsedown (Emanuil Rusev)",
    "framework/html/themes/farsi_rtl/images/closelabel.gif": "tercero: imagen idéntica a la de facebox (github.com/defunkt/facebox, 60a34d7, MIT, Chris Wanstrath)",
    "framework/html/themes/*/images/flags/*": "tercero: banderas de países de un conjunto de iconos de terceros",
    "framework/html/themes/tania/images/tania/icons/*.png": "ilustraciones 3D cuyas formas no coinciden con ningún icono de Font Awesome Free 5.15.4 ni 6.7.2 (fuera de D-G; AUDIT-REPORT 13.9 de tlania-distro)",
    "framework/html/themes/tania/images/closelabel.gif": "tercero: imagen idéntica a la de facebox (github.com/defunkt/facebox, 60a34d7, MIT, Chris Wanstrath)",
    "framework/html/themes/tania2/images/closelabel.gif": "tercero: imagen idéntica a la de facebox (github.com/defunkt/facebox, 60a34d7, MIT, Chris Wanstrath)",
    "framework/html/themes/tania3/images/closelabel.gif": "tercero: imagen idéntica a la de facebox (github.com/defunkt/facebox, 60a34d7, MIT, Chris Wanstrath)",
}

files = subprocess.run(["git", "ls-files", "-z"], capture_output=True, check=True).stdout.decode().split("\0")
files = [f for f in files if f and os.path.isfile(f) and not os.path.islink(f)]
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
    cr = a.get("SPDX-FileCopyrightText", [])
    rules.append(([glob_re(p) for p in paths], a.get("SPDX-License-Identifier"), cr if isinstance(cr, list) else [cr]))

def resolved(f):
    lic, cr = None, []
    for rxs, l, c in rules:
        if any(rx.match(f) for rx in rxs): lic, cr = l, c
    return lic, cr

def own_tag(f):
    if os.path.exists(f + ".license"): return True
    with open(f, "rb") as fh:
        return TAG.encode() in fh.read(8000)

IGNORED = re.compile(r"(^|/)(LICEN[CS]E|COPYING)([-.][^/]*)?$|^LICENSES/|\.license$|^REUSE\.toml$")
fails = 0
def check(name, ok, detail=()):
    global fails
    print(("PASS: " if ok else "FAIL: ") + name)
    for d in list(detail)[:15]: print("  " + d)
    if not ok: fails += 1

untagged = [f for f in files if not IGNORED.search(f) and os.path.getsize(f) and not own_tag(f)]
marker = sorted(f for f in untagged if resolved(f)[0] == MARKER)
# las claves con `*` son patrones (un `*` no cruza `/`)
pats = {k: glob_re(k) for k in REMAINING if "*" in k}
def listed(f):
    return f in REMAINING or any(rx.match(f) for rx in pats.values())
extra = [f for f in marker if not listed(f)]
gone = [k for k in REMAINING if ("*" not in k and k not in marker) or ("*" in k and not any(pats[k].match(f) for f in marker))]
check(f"only the listed files ({len(REMAINING)} entries) keep the {MARKER} placeholder ({len(marker)} found)",
      not extra and not gone, [f"unexpected: {f}" for f in extra] + [f"no longer a placeholder: {f}" for f in gone])

art = [f for f in untagged if re.fullmatch(r"docs/images/[^/]+\.webp", f)]
bad = [f for f in art if resolved(f)[0] != "CC-BY-SA-4.0" or not any(TLANIA in c for c in resolved(f)[1])]
check(f"D-D: {len(art)} brand art files in docs/images resolve to CC-BY-SA-4.0 held by Tlania", not bad,
      [f"{f}: {resolved(f)}" for f in bad])

# D-G: iconos de los temas tania2 y tania3 derivados de Font Awesome Free (formas comparadas con Font Awesome Free
# 6.7.2 y 5.15.4); D-H: cenefa tlania_logo_pattern.png de la marca de Tlania (MED-10), alineada con D-D.
fa = [f for f in untagged if re.fullmatch(r"framework/html/themes/tania[23]/images/tania/icons/[^/]+\.png", f)]
bad = [f for f in fa if resolved(f)[0] != "CC-BY-4.0" or not any("Fonticons, Inc." in c for c in resolved(f)[1])
       or not any(TLANIA in c for c in resolved(f)[1])]
check(f"D-G: {len(fa)} Font Awesome-derived icons resolve to CC-BY-4.0 held by Fonticons, Inc. and Tlania",
      len(fa) == 130 and not bad, [f"{f}: {resolved(f)}" for f in bad])
logo = [f for f in untagged if re.fullmatch(r"framework/html/themes/[^/]+/images/tlania_logo_pattern\.png", f)]
bad = [f for f in logo if resolved(f)[0] != "CC-BY-SA-4.0" or not any(TLANIA in c for c in resolved(f)[1])]
check(f"D-H: {len(logo)} tlania_logo_pattern.png files resolve to CC-BY-SA-4.0 held by Tlania",
      len(logo) == 4 and not bad, [f"{f}: {resolved(f)}" for f in bad])
dc = open("debian/copyright", encoding="utf-8").read()
def stanza(glob):
    m = re.search(r"^Files: " + re.escape(glob) + r"\n(?:[ A-Z].*\n)*?License: (\S+)", dc, re.M)
    return m.group(1) if m else None
check("D-G: debian/copyright gives the tania2 and tania3 icons CC-BY-4.0 and no longer claims the tania icons",
      stanza("framework/html/themes/tania2/images/tania/icons/*") == "CC-BY-4.0"
      and "framework/html/themes/*/images/tania/icons/*" not in dc)
check("D-H: debian/copyright gives tlania_logo_pattern.png CC-BY-SA-4.0",
      stanza("framework/html/themes/*/images/tlania_logo_pattern.png") == "CC-BY-SA-4.0")
for lic in ("CC-BY-4.0", "CC-BY-SA-4.0"):
    check(f"debian/copyright has the {lic} text paragraph", re.search(r"^License: " + re.escape(lic) + r"\n ", dc, re.M) is not None)

if UPSTREAM_GRANT:
    bad = [str(l) for rxs, l, c in rules if any(UPSTREAM in x for x in c) and l != "GPL-2.0-or-later"]
    check("D-A/D-C: every annotation held by the upstream foundation is GPL-2.0-or-later", not bad, bad)

if REPO_LICENSE:
    deb = [f for f in untagged if f.startswith("debian/") and f not in REMAINING]
    bad = [f for f in deb if resolved(f)[0] != REPO_LICENSE or not any(TLANIA in c for c in resolved(f)[1])]
    check(f"D-B: {len(deb)} Debian packaging files resolve to {REPO_LICENSE} held by Tlania", deb and not bad,
          [f"{f}: {resolved(f)}" for f in bad])

ids = set()
for rxs, l, c in rules:
    if l: ids |= set(re.findall(r"[A-Za-z0-9.+-]+(?:-[A-Za-z0-9.+-]+)*", l)) - {"AND", "OR", "WITH"}
texts = {f[:-len(".txt")] for f in os.listdir("LICENSES") if f.endswith(".txt")} if os.path.isdir("LICENSES") else set()
check("every identifier in REUSE.toml has its text in LICENSES/", not (ids - texts), sorted(ids - texts))

if fails:
    print(f"FAIL: {fails} check(s)"); sys.exit(1)
print("PASS: REUSE.toml applies the UL-058 owner decisions")
PY
exit $(( rc || $? ))
