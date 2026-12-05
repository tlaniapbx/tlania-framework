# Componentes de terceros

Código escrito por otros e incluido (vendorizado) en este repositorio. Cada componente conserva su
propia licencia; la autoridad es el archivo de licencia o la cabecera que se nombra aquí. Las
versiones y las licencias se leen de los propios archivos; «not stated» significa que el archivo
incluido no la declara.

Las rutas son relativas a `framework/html/`, salvo que empiecen por `additionals/`.

## Bibliotecas PHP

| Componente | Versión | Licencia | Ruta |
|---|---|---|---|
| Smarty | 5.8.5 | LGPL-3.0-or-later (`libs/smarty/LICENSE`) | `libs/smarty/` |
| TCPDF | 6.11.4 | LGPL-3.0-or-later (`libs/tcpdf/LICENSE.TXT`) | `libs/tcpdf/` |
| Perfil ICC sRGB (TCPDF) | icc-profiles-free 2.0.1 | Zlib (`debian/copyright` del paquete Debian icc-profiles-free, del que lo toma TCPDF) | `libs/tcpdf/include/sRGB.icc` |
| DejaVu fonts (TCPDF) | 2.34 | licencia Bitstream Vera; los cambios de DejaVu son de dominio público (`LICENSE` en el directorio); se registra como `LicenseRef-DejaVu-Fonts` (decisión D-F de UL-058), también para `fonts/dejavusans.z` y `dejavusans.ctg.z` | `libs/tcpdf/fonts/dejavu-fonts-ttf-2.34/` |
| Fat-Free Framework (F3) | 3.9.3 | GPL-3.0-or-later (`pbxapi/lib/COPYING`, cabecera de `base.php`) | `pbxapi/lib/` |
| Firebase PHP-JWT | not stated | BSD-3-Clause (cabecera) | `pbxapi/models/Firebase/JWT/` |
| Parsedown | 1.8.0 | MIT: la cabecera remite al `LICENSE` del paquete, que en la etiqueta 1.8.0 de github.com/erusev/parsedown es MIT («Copyright (c) 2013-2018 Emanuil Rusev»); el archivo incluido es idéntico byte a byte al de esa etiqueta | `pbxapi/Parsedown.php` |
| Services_JSON (PEAR) | not stated | BSD-2-Clause (el texto de la cabecera tiene dos condiciones; la cabecera dice solo «BSD») | `libs/JSON.php` |

## JavaScript y CSS

| Componente | Versión | Licencia | Ruta |
|---|---|---|---|
| jQuery | 3.7.1 | MIT (`libs/js/jquery/licenses/LICENSE-jquery.txt`) | `libs/js/jquery/jquery-3.7.1.min.js` |
| jQuery UI y sus 24 temas | 1.14.2 | MIT (`licenses/LICENSE-jquery-ui.txt`) | `libs/js/jquery/jquery-ui-1.14.2.min.js`, `libs/js/jquery/css/` |
| jQuery Timepicker Addon | 1.6.3 (parche de Issabel) | MIT (`licenses/LICENSE-timepicker-addon.txt`) | `libs/js/jquery/jquery-ui-timepicker-addon.js`, `libs/js/jquery/widgetcss/` |
| jQuery BlockUI | 2.70.0 (parche de Issabel) | MIT o GPL v2 (doble licencia; `licenses/LICENSE-blockUI.txt` registra que Issabel usa la opción MIT) | `libs/js/jquery/jquery-upl-blockUI.js` |
| colResizable | 1.6 (parche de Issabel) | MIT (`licenses/LICENSE-colResizable.txt`) | `libs/js/jquery/jquery-upl-colResizable-1.6.min.js` |
| jQuery Easing | 1.4.1 | BSD-3-Clause (`licenses/LICENSE-jquery-easing.txt`) | `libs/js/jquery/jquery-upl-easing-1.4.1.min.js` |
| eyecon ColorPicker (Stefan Petre) | not stated | MIT o GPL (`libs/js/jquery/VERSION`) | `libs/js/jquery/jquery-upl-colorpicker.js`, `libs/js/jquery/widgetcss/cpicker/` |
| Chart.js (incluye @kurkle/color 0.3.2, Jukka Kurkela, MIT, incrustado en el bundle minificado) | 4.6.1 | MIT (`libs/js/chart.js/LICENSE.md`; cabecera del bundle) | `libs/js/chart.js/` |
| jquery-upl-edwidgets.js | not stated | NOASSERTION: el archivo no indica origen ni licencia; revisión de procedencia pendiente | `libs/js/jquery/jquery-upl-edwidgets.js` |
| DHTML Calendar (Mihai Bazon) | 1.0 | LGPL sin versión en los archivos (`libs/js/jscalendar/README`: «GNU Lesser General Public License»); se registra `LGPL-2.0-or-later` por la decisión D-E del propietario de UL-058 (2026-12-04), porque la LGPL permite elegir cualquier versión cuando el programa no indica una | `libs/js/jscalendar/` |
| Font Awesome | 4.4.0 | Fuente: OFL-1.1, CSS: MIT (cabecera) | `libs/font-icons/font-awesome/` |
| Fuente de iconos Entypo (Daniel Bruce) | not stated (exportación de Fontello de 2013) | iconos CC-BY-SA-3.0, fuente OFL-1.1 (`README.md` de github.com/danielbruce/entypo; atribución: «Entypo pictograms by Daniel Bruce — www.entypo.com»); los CSS, MIT (plantillas de Fontello) | `libs/font-icons/entypo/` |
| Bootstrap | 3.4.1 (parche de Issabel en `bootstrap.js`; `css/bootstrap.css` sin modificar respecto de la distribución oficial) | MIT (`themes/*/js/licenses/LICENSE-bootstrap.txt`) | `themes/{tania,tania2,tania3,farsi_rtl}/js/bootstrap*.js`, `themes/*/css/bootstrap.css` |
| Bootstrap Glyphicons Halflings | distribución 3.4.1 | MIT como parte de Bootstrap; los archivos de fuente no llevan aviso propio | `themes/*/fonts/glyphicons-halflings-regular.*` |
| jQuery Validation | 1.22.1 | MIT (`themes/*/js/licenses/LICENSE-jquery-validation.txt`) | `themes/*/js/jquery.validate.min.js` |
| jQuery LoadingOverlay | 2.1.7 | MIT (cabecera) | `themes/{tania,tania2,tania3}/js/loadingoverlay.js` |
| font-awesome-animation | 0.0.10 | MIT (cabecera) | `themes/*/css/font-awesome-animation.min.css` |
| Inter, Space Grotesk, IBM Plex Mono | not stated | OFL-1.1 (`themes/*/fonts/tania/LICENSE.md`; el texto de la OFL y los nombres de fuente reservados no se incluyen) | `themes/{tania,tania2,tania3}/fonts/tania/` |
| Siluetas de iconos de Font Awesome Free (65 iconos derivados por tema) | Font Awesome Free 6 (formas comparadas con la 6.7.2) | CC-BY-4.0 (Fonticons, Inc., con las modificaciones de Tlania; atribución en `themes/{tania2,tania3}/images/tania/icons/ATTRIBUTION.md`; decisión D-G del propietario) | `themes/{tania2,tania3}/images/tania/icons/` (los iconos del tema `tania` no reproducen formas de Font Awesome Free: licencia no determinada) |
| Vazirmatn (versión con dígitos farsi) | 33.003 | OFL-1.1 (`themes/farsi_rtl/fonts/vazirmatn/OFL.txt`) | `themes/farsi_rtl/fonts/vazirmatn/` |

## Imágenes

| Componente | Versión | Licencia | Ruta |
|---|---|---|---|
| Silk Icon Set (Mark James, famfamfam.com) | 1.3 | CC-BY-2.5 (`readme.txt` de `famfamfam_silk_icons_v013.zip`); los 17 PNG son idénticos byte a byte a los del paquete. Atribución: «Silk icon set 1.3 by Mark James, http://www.famfamfam.com/lab/icons/silk/» | `images/{application_link,clock_link,core_add,core_delete,email_edit,link,queue_link,sound_delete,telephone_delete,telephone_edit,telephone_key,time_edit,time_link,user_add,user_delete,user_edit,user_go}.png` |
| Imágenes de facebox (Chris Wanstrath, Kyle Neath) | 1.3 | MIT (`LICENSE` y cabecera de `facebox.js` de github.com/defunkt/facebox); idénticas byte a byte a las del origen | `images/{b,bl,br,tl,tr}.png`, `images/{closelabel,loading}.gif`, `themes/*/images/closelabel.gif` |
| Banderas de idioma del módulo languageicons de Drupal | 7.x-1.1 (los 62 archivos idénticos byte a byte; `br`, `cn` y `en2` son `pt-br`, `zh-hans` y `en` renombrados; `en.png` es también `en`, que reemplazó a una bandera de 16x16 sin contraparte, decisión E-8) | GPL-2.0-or-later (`LICENSE.txt` de la publicación y política de licencias de drupal.org: «GPL version 2 or later») | `themes/*/images/flags/` |

## Notas

- **Eliminados antes de la primera versión pública:** el tema de administración Neon (licencia
  Envato Regular License: no permite la redistribución con los archivos fuente) que era la base de los
  cuatro temas, GSAP 1.9.3 (licencia gratuita de GreenSock, no OSI), lottie-web con la animación del
  logotipo de Issabel y la fuente comercial IRANSans. Los temas usan ahora el CSS estándar de
  Bootstrap 3.4.1 más la capa visual escrita para Tlania (`themes/*/css/tlania-shell.css`,
  `themes/*/js/tlania-shell.js`, `themes/farsi_rtl/css/tlania-farsi.css`), que no es código de
  terceros y está bajo la licencia de este repositorio. `tests/theme_licensing_test.php` evita que
  vuelvan a incluirse.
- **Entypo:** los archivos incluidos no llevan licencia; la distribución original licencia los
  pictogramas bajo CC BY-SA 3.0 y la fuente bajo OFL-1.1, con la atribución indicada arriba.
  `REUSE.toml` asigna a los archivos de `font/` `OFL-1.1 AND CC-BY-SA-3.0`, y a los CSS, que salen de
  las plantillas de Fontello (`css/animation.css` es idéntico a la suya), `MIT`.
- **Arte de Tlania:** las cuatro marcas SVG y `themes/*/images/tlania_logo_pattern.png` provienen del
  paquete `tlania-branding` de `tlania-release`. `tlania_logo_pattern.png` es CC-BY-SA-4.0 (decisión D-H
  del propietario, igual que el arte de marca de D-D). Cada SVG conserva su propia etiqueta
  «GPL-3.0-or-later», mientras que `NOTICE` dice que el arte está bajo la licencia de este repositorio
  (contradicción abierta, MED-10). Las imágenes de la mascota `tania*`, `favicon.ico` y las
  cenefas de greca se declaran como obra propia del titular, pero su autor, herramienta y fecha no
  están documentados y no se indica ninguna licencia por recurso (NOASSERTION).
- **Imágenes heredadas:** las imágenes de los temas de Issabel/Elastix y de `framework/html/images/` no tienen
  licencia por archivo; las que son de terceros (Silk, facebox y las banderas de languageicons) están en la tabla
  «Imágenes», con la comparación byte a byte con su origen (UL-058, `AUDIT-REPORT.md` 13.8 de tlania-distro).
- **Concesiones con versión de GPL no especificada (señaladas para revisión legal):** eyecon ColorPicker («MIT or GPL» en `libs/js/jquery/VERSION`, sin versión de la GPL), jQuery BlockUI (doble licencia MIT o GPL v2; la opción MIT es la que se usa) y DHTML Calendar (LGPL, versión no indicada; registrada como `LGPL-2.0-or-later` por la decisión D-E). No se relicenció nada.
- **En este repositorio no se incluye ningún componente PHP-3.0 ni Apache-2.0** (verificado): el archivo PEAR `libs/JSON.php` es BSD, y los archivos PEAR PHP-3.0 están en `tlaniaPBX`. Las licencias nombradas arriba que no tienen archivo en `LICENSES/` (CC-BY-4.0, Bitstream Vera) no las usa ninguna etiqueta ni entrada de `REUSE.toml`, por lo que no tienen texto allí; añadir textos sin usar haría fallar `reuse lint`.
- Los archivos parchados conservan su cabecera original; el sha256 de cada archivo original está en el
  archivo `VERSION` que lo acompaña (`libs/js/jquery/VERSION`, `themes/*/js/VERSION`,
  `libs/js/chart.js/VERSION`, `libs/tcpdf/VERSION` y `libs/tcpdf/README.issabel`).

## Verificación cruzada

Cada archivo `LICENSE*` y `COPYING*` del repositorio, salvo el `LICENSE` de la raíz, corresponde a una
entrada de arriba:

| Archivo de licencia | Entrada |
|---|---|
| `libs/smarty/LICENSE` | Smarty |
| `libs/tcpdf/LICENSE.TXT` | TCPDF |
| `libs/tcpdf/fonts/dejavu-fonts-ttf-2.34/LICENSE` | DejaVu fonts |
| `pbxapi/lib/COPYING` | Fat-Free Framework |
| `libs/js/chart.js/LICENSE.md` | Chart.js |
| `libs/js/jquery/licenses/LICENSE-*.txt` (6 archivos) | jQuery, jQuery UI, Timepicker Addon, BlockUI, colResizable, jQuery Easing |
| `themes/*/js/licenses/LICENSE-bootstrap.txt`, `LICENSE-jquery-validation.txt` (4 temas) | Bootstrap, jQuery Validation |
| `themes/{tania,tania2,tania3}/fonts/tania/LICENSE.md` | Inter, Space Grotesk, IBM Plex Mono |
| `themes/farsi_rtl/fonts/vazirmatn/OFL.txt` | Vazirmatn |
