<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/images/logo-horizontal-fondo-oscuro-640.png">
    <img src="docs/images/logo-horizontal-640.png" alt="Logotipo de Tlania PBX: emblema de la T con greca y el nombre TLANIA PBX" width="420">
  </picture>
</p>

<h1 align="center">Framework de Tlania</h1>

<p align="center">
  <strong>La base de la consola web de Tlania: acceso, menús, usuarios y apariencia.</strong><br>
  Parte de <strong>Tlania</strong> · Basado en <strong>Issabel 5</strong> · Software libre<br>
  <strong>Versión 0.1.0-beta.2 (beta)</strong>
</p>

> **Versión beta.** Tlania funciona de punta a punta y las funciones de la versión 0.1.0 ya están
> definidas, pero sigue en pruebas y corrección de errores: todavía puede cambiar y tener errores.
> Recomendamos probarla en equipos de prueba y no en una central que esté dando servicio. Los
> comentarios y reportes de errores son bienvenidos.

<p align="center">
  <img src="docs/images/greca_escalonada_piramide.png" alt="" width="820">
</p>

## ¿Qué es?

El **Framework** es la base sobre la que funciona la consola web de Tlania: la pantalla de
acceso, los menús, los usuarios y permisos, los temas visuales y las piezas comunes que usan
todos los módulos.

## ¿Qué permite hacer?

- **Acceso seguro:** contraseñas guardadas de forma protegida y doble factor opcional.
- **Usuarios y grupos** con permisos por menú.
- **Temas visuales:** selección del tema de la interfaz; los temas `tlania` (predeterminado, claro) y
  `tlania3` (contraste en negro) vienen en el paquete `tlania-theme`, y `farsi_rtl` es opcional.
- **Reportes en PDF y gráficas** en el navegador, con acentos y eñes.
- **API REST** para integrar la central con otros sistemas.
- **Notificaciones y registro de auditoría** de lo que se hace en la consola.
- **Exportar los datos** de un Issabel 5 para llevarlos a Tlania.

## Dentro de Tlania

Todos los módulos de Tlania (PBX, reportes, seguridad, correo, sistema y demás) se montan
sobre el Framework.

Como todo Tlania, habla español de México de serie: los mensajes de voz que escuchan quienes
llaman los pone **Tania**, la mascota del proyecto (ver [tlania-sounds-es-mx](https://github.com/tlaniapbx/tlania-sounds-es-mx)).

## Cómo obtenerlo

Viene incluido en Tlania. Se instala con la **imagen de instalación (ISO)** o con la
**instalación por red** sobre un Debian 13 recién instalado; las instrucciones, descargas y el
manual del usuario están en [tlania-distro](https://github.com/tlaniapbx/tlania-distro). Una vez instalado se administra desde el
navegador y se mantiene al día con las actualizaciones del sistema.

## Sobre qué funciona

Tlania usa una base moderna y con soporte a largo plazo: **Debian 13**, **Asterisk 24 LTS**,
**PHP 8.4** y **MariaDB**.

Tlania sigue [Versionado Semántico](https://semver.org/lang/es/): la versión actual es una
versión beta y **1.0.0** será la primera versión estable. Los detalles están en el README de
[tlania-distro](https://github.com/tlaniapbx/tlania-distro#versiones).

## Basado en Issabel 5

Este componente continúa el trabajo de **Issabel 5**. Se conservan las licencias y los avisos
de autoría del software original; el proyecto se renovó para una plataforma actual y lleva
ahora el nombre de Tlania.

## El proyecto Tlania

Framework de Tlania es una de las piezas del proyecto, que vive en
[github.com/tlaniapbx](https://github.com/tlaniapbx): la consola web
([tlaniaPBX](https://github.com/tlaniapbx/tlaniaPBX)), los módulos (reportes, seguridad, correo,
sistema y más), el motor de telefonía, las voces de Tania y la distribución completa con su
instalador y su manual ([tlania-distro](https://github.com/tlaniapbx/tlania-distro)).

**Para desarrolladores:** la guía para contribuir está en [CONTRIBUTING.md](CONTRIBUTING.md) y la documentación técnica en [docs/](docs/).

## Sobre este repositorio

Contiene el código de la base web de Tlania: `framework/html/` (la raíz web: `index.php`, `libs/`, los módulos de usuarios, grupos y permisos, los temas `tania`, `tania2`, `tania3` y `farsi_rtl`, y la API REST `pbxapi/`), `framework/setup/` (las bases de datos iniciales), `additionals/` (configuración de Apache y PHP-FPM, ayudantes de root y las herramientas `tlania-export`, `tlania-import` y `tlania-module-sync`) y `debian/` (el empaquetado).

Produce dos paquetes Debian: `tlania-framework` y `tlania-framework-themes-extra` (el tema `farsi_rtl`). Las pruebas están en `tests/` (scripts `*_test.sh` y `*_test.php`; las que necesitan un `.deb` instalado o permisos de root se indican en `.github/ci/asroot`) y se ejecutan completas con `.github/ci/deb13.sh` dentro de un contenedor `debian:13`. Para reportar un problema, abra un caso en los [Issues](https://github.com/tlaniapbx/tlania-framework/issues) del repositorio.

## Licencia

Cada archivo conserva su propia licencia, la que dice su cabecera. Los archivos con la cabecera
de Elastix "(GPL) Version 2" son GPL-2.0-only (solo versión 2); los de `pbxapi` con "version 3 ...
any later version" son GPL-3.0-or-later. No se cambió ninguna licencia original. El detalle por
componente está en `NOTICE` y en `COPYRIGHT.md`.

Aviso citado por el README original de Issabel Foundation, conservado como referencia y que no aplica a los archivos cuya cabecera diga otra cosa:

>This program is free software; you can redistribute it and/or
>modify it under the terms of the GNU General Public License
>as published by the Free Software Foundation; either version 2
>of the License, or (at your option) any later version.

>This program is distributed in the hope that it will be useful,
>but WITHOUT ANY WARRANTY; without even the implied warranty of
>MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
>GNU General Public License for more details.

>You should have received a copy of the GNU General Public License
>along with this program; if not, write to the Free Software
>Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA  02110-1301, USA.

Ver también `LICENSE`, `NOTICE`, `COPYRIGHT.md` y las cabeceras de cada archivo.

Los componentes de terceros incluidos conservan su propia licencia; la lista completa, con
sus versiones y licencias, está en `THIRD_PARTY.md`.

Tlania se distribuye con paquetes de Debian 13; Tlania no es Debian ni está respaldada por el
proyecto Debian.

## Componentes y créditos

La consola web incluye, entre otros: **Smarty** 5.8.5 y **TCPDF** 6.11.4 (LGPL-3.0 o posterior),
**Chart.js** 4.6.1, **jQuery** 3.7.1, **jQuery UI** 1.14.2 con sus 24 temas, jQuery Timepicker
Addon 1.6.3, colResizable 1.6, **Bootstrap** 3.4.1 y jQuery Validation 1.22.1 (licencia MIT),
jQuery BlockUI 2.70.0 y eyecon ColorPicker (MIT/GPL), jQuery Easing 1.4.1 (BSD-3-Clause),
**Fat-Free Framework** 3.9.3 (GPL-3.0 o posterior), Firebase PHP-JWT (BSD-3-Clause) y Parsedown
1.8.0 (MIT). Las fuentes Inter, Space Grotesk, IBM Plex Mono y Vazirmatn se distribuyen bajo la
SIL Open Font License 1.1. Todo viene dentro del paquete: la consola no descarga nada de
Internet. La lista completa, con versiones y licencias, está en `THIRD_PARTY.md`.

## Aviso sobre terceros

Todos los nombres de productos y empresas son marcas comerciales™ o marcas registradas® de sus
respectivos titulares; su uso no implica afiliación ni respaldo. ASTERISK y DAHDI son marcas
registradas de Digium, Inc.

## Créditos

Tlania está basada en [Issabel 5](https://www.issabel.org/) y es software de código abierto.
Este repositorio conserva las licencias y los avisos de copyright del software original.

Tlania es desarrollada por **Evert Daniel Romero Garrido**
([tlaniapbx@gmail.com](mailto:tlaniapbx@gmail.com)).
