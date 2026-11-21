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
| Parsedown | 1.8.0 | MIT (header; its LICENSE file is not bundled) | `pbxapi/Parsedown.php` |
| Services_JSON (PEAR) | not stated | BSD (header) | `libs/JSON.php` |
| PEAR DB sqlite3 driver | not stated | PHP-3.0 (header) | `additionals/usr/share/pear/DB/sqlite3.php` |

## JavaScript and CSS

| Component | Version | License | Path |
|---|---|---|---|
| jQuery | 3.7.1 | MIT (`libs/js/jquery/licenses/LICENSE-jquery.txt`) | `libs/js/jquery/jquery-3.7.1.min.js` |
| jQuery UI and its 24 themes | 1.14.2 | MIT (`licenses/LICENSE-jquery-ui.txt`) | `libs/js/jquery/jquery-ui-1.14.2.min.js`, `libs/js/jquery/css/` |
| jQuery Timepicker Addon | 1.6.3 (Issabel patch) | MIT (`licenses/LICENSE-timepicker-addon.txt`) | `libs/js/jquery/jquery-ui-timepicker-addon.js`, `libs/js/jquery/widgetcss/` |
| jQuery BlockUI | 2.70.0 (Issabel patch) | MIT or GPL (`licenses/LICENSE-blockUI.txt`) | `libs/js/jquery/jquery-upl-blockUI.js` |
| colResizable | 1.6 (Issabel patch) | MIT (`licenses/LICENSE-colResizable.txt`) | `libs/js/jquery/jquery-upl-colResizable-1.6.min.js` |
| jQuery Easing | 1.4.1 | BSD-3-Clause (`licenses/LICENSE-jquery-easing.txt`) | `libs/js/jquery/jquery-upl-easing-1.4.1.min.js` |
| eyecon ColorPicker (Stefan Petre) | not stated | MIT or GPL (`libs/js/jquery/VERSION`) | `libs/js/jquery/jquery-upl-colorpicker.js`, `libs/js/jquery/widgetcss/cpicker/` |
| Chart.js | 4.6.1 | MIT (`libs/js/chart.js/LICENSE.md`) | `libs/js/chart.js/` |
| DHTML Calendar (Mihai Bazon) | 1.0 | LGPL (`libs/js/jscalendar/README`) | `libs/js/jscalendar/` |
| Font Awesome | 4.4.0 | Font: OFL-1.1, CSS: MIT (header) | `libs/font-icons/font-awesome/` |
| Entypo icon font (Daniel Bruce) | not stated | icons CC-BY-SA-3.0, font OFL-1.1 (upstream entypo.com; attribution: "Entypo pictograms by Daniel Bruce — www.entypo.com") | `libs/font-icons/entypo/` |
| Bootstrap | 3.4.1 (Issabel patch in `bootstrap.js`; `css/bootstrap.css` unmodified from the official dist) | MIT (`themes/*/js/licenses/LICENSE-bootstrap.txt`) | `themes/{tania,tania2,tania3,farsi_rtl}/js/bootstrap*.js`, `themes/*/css/bootstrap.css` |
| Bootstrap Glyphicons Halflings | 3.4.1 dist | MIT (Bootstrap) | `themes/*/fonts/glyphicons-halflings-regular.*` |
| jQuery Validation | 1.22.1 | MIT (`themes/*/js/licenses/LICENSE-jquery-validation.txt`) | `themes/*/js/jquery.validate.min.js` |
| jQuery LoadingOverlay | 2.1.7 | MIT (header) | `themes/{tania,tania2,tania3}/js/loadingoverlay.js` |
| font-awesome-animation | 0.0.10 | MIT (header) | `themes/*/css/font-awesome-animation.min.css` |
| Inter, Space Grotesk, IBM Plex Mono | not stated | OFL-1.1 (`themes/*/fonts/tania/LICENSE.md`) | `themes/{tania,tania2,tania3}/fonts/tania/` |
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
- **Tlania artwork** (`themes/*/images/tlania/`, `favicon.ico`, the mark in
  `themes/*/images/tlania_logo_pattern.png`) is original and comes from the `tlania-branding`
  package of `tlania-release` (GPL-3.0-or-later); the `tania*` mascot images are the theme's own.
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
