# Procedencia - tlania-framework

Este documento no constituye asesoría legal. Registra de dónde proviene `tlania-framework` para poder
rastrear la cadena de licencias. Los valores desconocidos se escriben `NOASSERTION`; ninguno se
supone.

| Dato | Valor | Evidencia |
|---|---|---|
| Repositorio de Tlania | https://github.com/tlaniapbx/tlania-framework | `git remote -v`: `official` = `tlaniapbx/tlania-framework`, `origin` = `evertdaniel/tlania-framework` |
| Proyecto original (upstream) | `framework` de Issabel | `git remote -v`: `upstream` = `https://github.com/IssabelFoundation/framework.git` |
| Rama del upstream | NOASSERTION | No se puede obtener sin conexión; no se descarga ninguna referencia upstream |
| Commit del punto de bifurcación | NOASSERTION | El historial se reescribió una vez con filter-repo; no hay ningún ancestro común calculable sin conexión |
| Primer commit local | 2017-05-18 | `git log --reverse` (solo orientativo) |
| Licencia original (por evidencia) | Por archivo: 213 archivos con el encabezado de Elastix «(GPL) Version 2» se leen como `GPL-2.0-only`; los archivos `pbxapi` de Issabel son `GPL-3.0-or-later`; los componentes incluidos tienen sus propias licencias (LGPL-3.0-or-later, MIT, BSD, OFL-1.1 y otras de `THIRD_PARTY.md`) | Cabeceras de los archivos; `NOTICE`; `LICENSE` es el texto de la GPL versión 3 |
| Titulares originales | Issabel Foundation and contributors; PaloSanto Solutions S.A. (Elastix) | Cabeceras de los archivos |

## Cambios de Tlania

Tlania migró el framework a Debian 13 y PHP 8, incorporó bibliotecas actuales (Smarty 5, TCPDF, jQuery 3, jQuery UI, Bootstrap 3.4.1, Chart.js), reemplazó la base comercial del tema Neon y sus fuentes por una nueva capa de tema y fuentes abiertas, añadió los temas y la marca de Tlania, los ayudantes de plataforma y el empaquetado en `debian/`. Los archivos heredados conservan sus cabeceras originales.

## Notas

La cadena de origen es Elastix (PaloSanto Solutions S.A.), luego Issabel y luego Tlania PBX. Las
licencias sin determinar se registran en `reports/license-audit/unresolved-licenses.csv` del
repositorio [tlania-distro](https://github.com/tlaniapbx/tlania-distro); los archivos asignados a
`LicenseRef-Tlania-Unresolved` en `REUSE.toml` forman parte de ese registro. Evidencia y puntos
abiertos: `COPYRIGHT.md`, `REUSE.toml`, `NOTICE` y `THIRD_PARTY.md`.

Puntos abiertos: la procedencia del arte de la mascota Tania, de las imágenes heredadas de los temas y de los iconos de banderas, la versión de la LGPL del DHTML Calendar, `jquery-upl-edwidgets.js` y el texto de la licencia de Parsedown están sin determinar; véanse `THIRD_PARTY.md` y `tlania-distro/reports/license-audit/`.
