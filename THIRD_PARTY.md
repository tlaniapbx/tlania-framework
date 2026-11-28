# Third-party components

Code written by others and bundled (vendored) in this repository. Each component keeps its own
license; the license file or header named here is the authority. Versions and licenses are read
from the files themselves; "not stated" means the bundled file does not say it.

Paths are relative to `framework/html/` unless they start with `additionals/`.

## PHP libraries

| Component | Version | License | Path |
|---|---|---|---|
| Smarty | 5.8.5 | LGPL-3.0-or-later (`libs/smarty/LICENSE`) | `libs/smarty/` |
| TCPDF | 6.11.4 | LGPL-3.0-or-later (`libs/tcpdf/LICENSE.TXT`) | `libs/tcpdf/` |
| DejaVu fonts (TCPDF) | 2.34 | Bitstream Vera license, DejaVu changes public domain (`LICENSE` in the directory) | `libs/tcpdf/fonts/dejavu-fonts-ttf-2.34/` |
| Fat-Free Framework (F3) | 3.9.3 | GPL-3.0-or-later (`pbxapi/lib/COPYING`, `base.php` header) | `pbxapi/lib/` |
| Firebase PHP-JWT | not stated | BSD-3-Clause (header) | `pbxapi/models/Firebase/JWT/` |
| Parsedown | 1.8.0 | NOASSERTION in the bundled file: the header only refers to a `LICENSE` file that is not bundled; upstream is understood to be MIT (not verified offline) | `pbxapi/Parsedown.php` |
| Services_JSON (PEAR) | not stated | BSD-2-Clause (header text has two conditions; the header says only "BSD") | `libs/JSON.php` |

## JavaScript and CSS

| Component | Version | License | Path |
|---|---|---|---|
| jQuery | 3.7.1 | MIT (`libs/js/jquery/licenses/LICENSE-jquery.txt`) | `libs/js/jquery/jquery-3.7.1.min.js` |
| jQuery UI and its 24 themes | 1.14.2 | MIT (`licenses/LICENSE-jquery-ui.txt`) | `libs/js/jquery/jquery-ui-1.14.2.min.js`, `libs/js/jquery/css/` |
| jQuery Timepicker Addon | 1.6.3 (Issabel patch) | MIT (`licenses/LICENSE-timepicker-addon.txt`) | `libs/js/jquery/jquery-ui-timepicker-addon.js`, `libs/js/jquery/widgetcss/` |
| jQuery BlockUI | 2.70.0 (Issabel patch) | MIT or GPL v2 (dual; `licenses/LICENSE-blockUI.txt` records that Issabel uses the MIT option) | `libs/js/jquery/jquery-upl-blockUI.js` |
| colResizable | 1.6 (Issabel patch) | MIT (`licenses/LICENSE-colResizable.txt`) | `libs/js/jquery/jquery-upl-colResizable-1.6.min.js` |
| jQuery Easing | 1.4.1 | BSD-3-Clause (`licenses/LICENSE-jquery-easing.txt`) | `libs/js/jquery/jquery-upl-easing-1.4.1.min.js` |
| eyecon ColorPicker (Stefan Petre) | not stated | MIT or GPL (`libs/js/jquery/VERSION`) | `libs/js/jquery/jquery-upl-colorpicker.js`, `libs/js/jquery/widgetcss/cpicker/` |
| Chart.js (includes @kurkle/color 0.3.2, Jukka Kurkela, MIT, embedded in the minified bundle) | 4.6.1 | MIT (`libs/js/chart.js/LICENSE.md`; bundle header) | `libs/js/chart.js/` |
| jquery-upl-edwidgets.js | not stated | NOASSERTION: origin and license are not stated in the file; provenance review pending | `libs/js/jquery/jquery-upl-edwidgets.js` |
| DHTML Calendar (Mihai Bazon) | 1.0 | LGPL, version not stated (`libs/js/jscalendar/README`: "GNU Lesser General Public License" without a version); `debian/copyright` reads it as 2.1 or later, which the files do not confirm | `libs/js/jscalendar/` |
| Font Awesome | 4.4.0 | Font: OFL-1.1, CSS: MIT (header) | `libs/font-icons/font-awesome/` |
| Entypo icon font (Daniel Bruce) | not stated | icons CC-BY-SA-3.0, font OFL-1.1 (upstream entypo.com; attribution: "Entypo pictograms by Daniel Bruce — www.entypo.com") | `libs/font-icons/entypo/` |
| Bootstrap | 3.4.1 (Issabel patch in `bootstrap.js`; `css/bootstrap.css` unmodified from the official dist) | MIT (`themes/*/js/licenses/LICENSE-bootstrap.txt`) | `themes/{tania,tania2,tania3,farsi_rtl}/js/bootstrap*.js`, `themes/*/css/bootstrap.css` |
| Bootstrap Glyphicons Halflings | 3.4.1 dist | MIT as part of Bootstrap; the font files carry no notice of their own | `themes/*/fonts/glyphicons-halflings-regular.*` |
| jQuery Validation | 1.22.1 | MIT (`themes/*/js/licenses/LICENSE-jquery-validation.txt`) | `themes/*/js/jquery.validate.min.js` |
| jQuery LoadingOverlay | 2.1.7 | MIT (header) | `themes/{tania,tania2,tania3}/js/loadingoverlay.js` |
| font-awesome-animation | 0.0.10 | MIT (header) | `themes/*/css/font-awesome-animation.min.css` |
| Inter, Space Grotesk, IBM Plex Mono | not stated | OFL-1.1 (`themes/*/fonts/tania/LICENSE.md`; the OFL text and the Reserved Font Names are not shipped) | `themes/{tania,tania2,tania3}/fonts/tania/` |
| Font Awesome Free icon silhouettes (65 derived icons) | not stated | CC-BY-4.0 (Fonticons, Inc.; `themes/{tania2,tania3}/images/tania/icons/ATTRIBUTION.md`; the `tania` theme has no such file) | `themes/{tania,tania2,tania3}/images/tania/icons/` |
| Vazirmatn (Farsi digits build) | 33.003 | OFL-1.1 (`themes/farsi_rtl/fonts/vazirmatn/OFL.txt`) | `themes/farsi_rtl/fonts/vazirmatn/` |

## Notes for review

- **Removed before the first public release (T6.11, 2026-11-21):** the Neon admin theme (Envato
  Regular License: no redistribution with source files) that was the base of the four themes,
  GSAP 1.9.3 (GreenSock no-charge licence, not OSI), lottie-web with the Issabel logo animation,
  and the commercial IRANSans font. The themes now use the stock Bootstrap 3.4.1 CSS plus the
  shell written for Tlania (`themes/*/css/tlania-shell.css`, `themes/*/js/tlania-shell.js`,
  `themes/farsi_rtl/css/tlania-farsi.css`), which are not third-party code and are under the
  license of this repository. `tests/theme_licensing_test.php` keeps them out.
- **Entypo:** the bundled files carry no license; the upstream distribution licenses the
  pictograms under CC BY-SA 3.0 and the font under OFL-1.1, with the attribution above.
- **Tlania artwork:** the four SVG marks and `themes/*/images/tlania_logo_pattern.png` come from the
  `tlania-branding` package of `tlania-release`; each SVG says "Part of tlania-branding,
  GPL-3.0-or-later", while `NOTICE` says the artwork is under the license of this repository
  (open contradiction, audit MED-10). The `tania*` mascot images, `favicon.ico` and the greca
  borders are declared as the holder's own work, but their author, tool and date are not
  documented and no per-asset license is stated (NOASSERTION, audit MED-01).
- **Inherited images:** the Issabel/Elastix theme images, the country-flag PNGs and the images in
  `framework/html/images/` have no per-file license (NOASSERTION, audit MED-08 and MED-12; some
  file names match the famfamfam Silk set, CC-BY-2.5, which is not confirmed).
- **Grants of unspecified GPL version (flagged for legal review):** eyecon ColorPicker ("MIT or GPL" in `libs/js/jquery/VERSION`, no GPL version), jQuery BlockUI (dual MIT or GPL v2; the MIT option is the one in use) and DHTML Calendar (LGPL, version not stated). Nothing was relicensed.
- **No PHP-3.0 or Apache-2.0 component is bundled in this repository** (checked): the PEAR file `libs/JSON.php` is BSD, and the PHP-3.0 PEAR files are in `tlaniaPBX`. Licenses named above without a `LICENSES/` file (CC-BY-SA-3.0, CC-BY-4.0, Bitstream Vera) are not used by any tag or `REUSE.toml` entry, so they have no text there; adding unused texts would make `reuse lint` fail.
- Patched files keep their upstream header; the sha256 of each upstream file is in the `VERSION`
  file next to it (`libs/js/jquery/VERSION`, `themes/*/js/VERSION`, `libs/js/chart.js/VERSION`,
  `libs/tcpdf/VERSION` and `libs/tcpdf/README.issabel`).

## Cross-check

Every `LICENSE*` and `COPYING*` file of the repository, except the root `LICENSE`, maps to an
entry above:

| License file | Entry |
|---|---|
| `libs/smarty/LICENSE` | Smarty |
| `libs/tcpdf/LICENSE.TXT` | TCPDF |
| `libs/tcpdf/fonts/dejavu-fonts-ttf-2.34/LICENSE` | DejaVu fonts |
| `pbxapi/lib/COPYING` | Fat-Free Framework |
| `libs/js/chart.js/LICENSE.md` | Chart.js |
| `libs/js/jquery/licenses/LICENSE-*.txt` (6 files) | jQuery, jQuery UI, Timepicker Addon, BlockUI, colResizable, jQuery Easing |
| `themes/*/js/licenses/LICENSE-bootstrap.txt`, `LICENSE-jquery-validation.txt` (4 themes) | Bootstrap, jQuery Validation |
| `themes/{tania,tania2,tania3}/fonts/tania/LICENSE.md` | Inter, Space Grotesk, IBM Plex Mono |
| `themes/farsi_rtl/fonts/vazirmatn/OFL.txt` | Vazirmatn |
