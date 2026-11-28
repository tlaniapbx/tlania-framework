# Provenance

Not legal advice. Facts about where `tlania-framework` comes from; unknown values are
`NOASSERTION`.

| Item | Value | Evidence |
|---|---|---|
| Upstream project | Issabel `framework` | `git remote -v`: `upstream` = `https://github.com/IssabelFoundation/framework.git` |
| Upstream branch | NOASSERTION | Not derivable offline; no upstream refs are fetched |
| Upstream commit (fork point) | NOASSERTION | History was rewritten once with filter-repo; no common ancestor is computable offline |
| First local commit | 2017-05-18 | `git log --reverse` (indicative only) |
| Tlania remotes | `official` = `tlaniapbx/tlania-framework`, `origin` = `evertdaniel/tlania-framework` | `git remote -v` |
| Original license (by evidence) | Per file: 213 files with the Elastix header "(GPL) Version 2" read as `GPL-2.0-only`; Issabel `pbxapi` files `GPL-3.0-or-later`; vendored components under their own licenses (LGPL-3.0-or-later, MIT, BSD, OFL-1.1, others in `THIRD_PARTY.md`) | File headers; `NOTICE`; `LICENSE` is the GPL version 3 text |
| Original holders | Issabel Foundation and contributors; PaloSanto Solutions S.A. (Elastix) | File headers |

## Tlania changes

Tlania ported the framework to Debian 13 and PHP 8, vendored current libraries (Smarty 5,
TCPDF, jQuery 3, jQuery UI, Bootstrap 3.4.1, Chart.js), replaced the commercial Neon theme base
and fonts with a new theme shell and open fonts, added the Tlania themes and branding, the
platform helpers and the packaging in `debian/`. Inherited files keep their original headers.

## Open items

Provenance of the Tania mascot art, the inherited theme images and the flag icons, the
LGPL version of the DHTML Calendar, `jquery-upl-edwidgets.js`, and the Parsedown license text
are undetermined; see `THIRD_PARTY.md` and `tlania-distro/reports/license-audit/`.
