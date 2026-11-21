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
| Entypo icon font | not stated | not stated | `libs/font-icons/entypo/` |
| Bootstrap | 3.4.1 (Issabel patch in `bootstrap.js`) | MIT (`themes/*/js/licenses/LICENSE-bootstrap.txt`) | `themes/{tania,tania2,tania3,farsi_rtl}/js/bootstrap*.js` |
| Bootstrap Glyphicons Halflings | not stated | MIT (Bootstrap) | `themes/*/fonts/glyphicons-halflings-regular.*` |
| jQuery Validation | 1.22.1 | MIT (`themes/*/js/licenses/LICENSE-jquery-validation.txt`) | `themes/*/js/jquery.validate.min.js` |
| Neon admin theme (CSS and `neon-*.js`, `joinable.js`, `resizeable.js`) | not stated | not stated | `themes/*/css/neon-*.css`, `themes/*/css/bootstrap.css`, `themes/*/js/` |
| GSAP (GreenSock) | 1.9.3 | GreenSock license (header) | `themes/*/js/gsap/main-gsap.js` |
| lottie-web | 5.7.3 | not stated | `themes/*/js/lottie.min.js` |
| jQuery LoadingOverlay | 2.1.7 | MIT (header) | `themes/{tania,tania2,tania3}/js/loadingoverlay.js` |
| font-awesome-animation | 0.0.10 | MIT (header) | `themes/*/css/font-awesome-animation.min.css` |
| Inter, Space Grotesk, IBM Plex Mono | not stated | OFL-1.1 (`themes/*/fonts/tania/LICENSE.md`) | `themes/{tania,tania2,tania3}/fonts/tania/` |
| IRANSans web font | not stated | not stated | `themes/farsi_rtl/fonts/` |

## Notes for review

- **Not stated:** the Entypo font, the Neon theme files, lottie-web and IRANSans carry no license
  in the bundled files. Their upstream license must be confirmed before a release: Neon is a
  commercial admin template and IRANSans is a commercial font family in their upstream
  distribution; Entypo upstream is OFL-1.1 and lottie-web upstream is MIT.
- **GSAP 1.9.3** is under the GreenSock "standard no charge" license, which is not an OSI license.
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
