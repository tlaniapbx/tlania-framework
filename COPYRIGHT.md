# Copyright

Not legal advice. This file records who holds copyright in `tlania-framework` and what Tlania
changed, following `tlania-distro/docs/legal/COPYRIGHT-POLICY.md`. Original notices in the files
are never removed or replaced; where this file and a file header differ, the header governs.

## Holders by component

| Component | Holders (as stated in the files) | Origin |
|---|---|---|
| Framework code (`framework/`, `additionals/`, `tests/`, packaging in `debian/`) | Issabel Foundation and contributors; PaloSanto Solutions S.A. (Elastix lineage); other holders named in file headers | Inherited from Issabel 5 (`IssabelFoundation/framework`), modified by Tlania |
| Tlania modifications and original Tlania files | Evert Daniel Romero Garrido <tlaniapbx@gmail.com> | Original work, only where git history shows a Tlania commit (for example `themes/*/css/tlania-shell.css` and `themes/*/js/tlania-shell.js`) |
| `pbxapi/lib` (Fat-Free Framework) | 2009-2026 F3::Factory/Bong Cosca | Third party, unmodified |
| `libs/smarty`, `libs/tcpdf` | Smarty contributors; 2002-2025 Nicola Asuni - Tecnick.com LTD | Third party, unmodified apart from renames |
| JavaScript, CSS, fonts and other vendored files | See `THIRD_PARTY.md` and the per-file notices | Third party |
| Images and art | Mixed or not determined | See `THIRD_PARTY.md` and audit incidents MED-01, MED-08, MED-10, MED-12 |

## Original versus Tlania

- Inherited files keep their original copyright lines and license text. A Tlania modification
  notice is added only where git history shows a substantive Tlania change.
- Files whose notice is the Elastix header "(GPL) Version 2" are `GPL-2.0-only`; the 2018
  Issabel `pbxapi` files say "version 3 ... any later version" and are `GPL-3.0-or-later`.
- Nothing was relicensed. Files with no notice and no other evidence are recorded as
  `LicenseRef-Tlania-Unresolved` in `REUSE.toml`; that placeholder grants no license.
- Vendored components keep their own license; `NOASSERTION` means it could not be determined
  from the files.

## Related files

`LICENSE`, `NOTICE`, `THIRD_PARTY.md`, `REUSE.toml`, `LICENSES/`, `docs/legal/PROVENANCE.md`,
`debian/copyright`.

## Files inherited without a notice of their own

Forty-nine files (the `tania`, `tania2` and `tania3` theme files copied from the upstream `farsi_rtl` and `tenant` themes, and `additionals/etc/cron.d/tlania.cron`) and four files adapted by Tlania (`tlania.ini` and the three `login.tpl` copies) have no copyright or license notice inside them. They are attributed to "Issabel Foundation and contributors" under `GPL-2.0-or-later`, which is the grant stated in the README of IssabelFoundation/framework (master 57989dd, section License: "GPLv2 or Later", quoting "either version 2 of the License, or (at your option) any later version"). The upstream `LICENSE` file is the GPL v3 text, which that grant allows. For the four adapted files Tlania also holds the copyright of its own modifications. The mapping lives in `REUSE.toml`; a notice inside a file would win over it. This attribution is an engineering conclusion from the upstream README, not legal advice, and it is listed for legal review.
