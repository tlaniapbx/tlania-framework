# Copyright - tlania-framework

Este documento no constituye asesoría legal ni una certificación de cumplimiento legal. Los datos
provienen de las cabeceras de los archivos, de `NOTICE`, de `THIRD_PARTY.md` y del historial de git;
la cabecera de cada archivo prevalece si difiere de este documento; los valores desconocidos se
escriben `NOASSERTION`.

Tlania PBX es un proyecto independiente de código abierto basado en Issabel 5. Los avisos de
copyright originales se conservan sin cambios en cada archivo (el origen de este repositorio está
descrito en `docs/legal/PROVENANCE.md`). El titular del crédito de Tlania es Evert Daniel Romero
Garrido <tlaniapbx@gmail.com>; se registra solo para modificaciones propias verificadas o para
archivos originales, nunca para código de origen externo (*upstream*).

## Titulares por componente

| Componente | Titulares (según los archivos) | Origen |
|---|---|---|
| Código del framework (`framework/`, `additionals/`, `tests/`, empaquetado en `debian/`) | Issabel Foundation and contributors; PaloSanto Solutions S.A. (linaje de Elastix); otros titulares nombrados en las cabeceras | Heredado de Issabel 5 (`IssabelFoundation/framework`), modificado por Tlania |
| Modificaciones de Tlania y archivos originales de Tlania | Evert Daniel Romero Garrido <tlaniapbx@gmail.com> | Trabajo original, solo donde el historial de git muestra un commit de Tlania (por ejemplo `themes/*/css/tlania-shell.css` y `themes/*/js/tlania-shell.js`) |
| Imágenes y arte | Mixto o sin determinar | Véase `THIRD_PARTY.md` |

## Original y trabajo de Tlania

- Los archivos heredados conservan sus líneas de copyright y su texto de licencia originales. El aviso de modificación de Tlania se añade solo donde el historial de git muestra un cambio sustancial de Tlania.
- Los archivos cuyo aviso es el encabezado de Elastix «(GPL) Version 2» son `GPL-2.0-only`; los archivos `pbxapi` de Issabel de 2018 dicen «version 3 ... any later version» y son `GPL-3.0-or-later`.
- No se relicenció ningún archivo. Los archivos sin aviso y sin otra evidencia se registran como `LicenseRef-Tlania-Unresolved` en `REUSE.toml`; ese marcador no concede ninguna licencia.
- Los componentes incluidos conservan su propia licencia; `NOASSERTION` significa que no se pudo determinar a partir de los archivos.
- Archivos relacionados: `LICENSE`, `NOTICE`, `THIRD_PARTY.md`, `REUSE.toml`, `LICENSES/`, `docs/legal/PROVENANCE.md`, `debian/copyright`.
- Los avisos de copyright, los autores, los titulares y los avisos de licencia originales se conservan sin cambios; no se quitó ni se reemplazó ninguno.
- El crédito de Tlania se añade solo para modificaciones verificadas o archivos originales, nunca para código heredado.
- El texto de la cabecera de cada archivo determina su licencia; las etiquetas de `LICENSE`, `NOTICE`, `README.md` y `debian/copyright` no la sustituyen.
- Los componentes de terceros conservan sus propios titulares y licencias (ver `THIRD_PARTY.md`).

## Componentes de terceros incluidos

| Componente | Titulares | Origen |
|---|---|---|
| `pbxapi/lib` (Fat-Free Framework) | 2009-2026 F3::Factory/Bong Cosca | De terceros, sin modificar |
| `libs/smarty`, `libs/tcpdf` | Smarty contributors; 2002-2025 Nicola Asuni - Tecnick.com LTD | De terceros, sin modificar salvo cambios de nombre |
| JavaScript, CSS, fuentes y otros archivos incluidos | Véase `THIRD_PARTY.md` y los avisos por archivo | De terceros |

## Archivos sin licencia determinada

Los archivos sin cabecera de licencia se asignan en `REUSE.toml` a `LicenseRef-Tlania-Unresolved`:
la licencia no está determinada y ese marcador no concede ninguna licencia. El registro de casos
pendientes está en `reports/license-audit/unresolved-licenses.csv`, en el repositorio
[tlania-distro](https://github.com/tlaniapbx/tlania-distro).

El logotipo y el arte de `docs/images/` no tienen licencia ni autor documentados: el titular
declarado es Evert Daniel Romero Garrido y la licencia no está determinada.

La distribución Tlania deriva de Issabel (Issabel Foundation and contributors), que a su vez deriva
de Elastix (PaloSanto Solutions S.A.); issabelPBX deriva de FreePBX 2.x. El linaje se conserva en
`NOTICE`. El nombre y el logotipo de Tlania, como marca, no están licenciados por la concesión de
derechos de autor.

## Archivos heredados sin aviso propio

Cuarenta y nueve archivos (los archivos de los temas `tania`, `tania2` y `tania3` copiados de los temas originales `farsi_rtl` y `tenant`, y `additionals/etc/cron.d/tlania.cron`) y cuatro archivos adaptados por Tlania (`tlania.ini` y las tres copias de `login.tpl`) no tienen ningún aviso de copyright ni de licencia en su interior. Se atribuyen a «Issabel Foundation and contributors» bajo `GPL-2.0-or-later`, que es la concesión indicada en el README de IssabelFoundation/framework (master 57989dd, sección License: «GPLv2 or Later», que cita «either version 2 of the License, or (at your option) any later version»). El archivo `LICENSE` original es el texto de la GPL v3, lo cual esa concesión permite. En los cuatro archivos adaptados, Tlania también tiene el copyright de sus propias modificaciones. La asignación está en `REUSE.toml`; un aviso dentro de un archivo prevalecería sobre ella. Esta atribución es una conclusión técnica a partir del README original, no asesoría legal, y está señalada para revisión legal.
