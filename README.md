```
  ___               _          _ 
 |_ _|___ ___  __ _| |__   ___| |
  | |/ __/ __|/ _` | '_ \ / _ \ |
  | |\__ \__ \ (_| | |_) |  __/ |
 |___|___/___/\__,_|_.__/ \___|_|
```

Issabel es una distribución y una interfaz gráfica de código abierto para sistemas de comunicaciones unificadas, derivada de Elastix&copy;.

Usa como núcleo el software de PBX de código abierto [Asterisk©](http://www.asterisk.org/ "Página de Asterisk").

Framework
----

Framework principal de la interfaz gráfica de Issabel.

Modernización (este fork)
----

Este fork ([tlaniapbx/framework](https://github.com/tlaniapbx/framework)) lleva el
framework a una plataforma actual. La rama `main` contiene el trabajo; `master` es una copia
sin cambios del original (IssabelFoundation, commit `8f0a6f3`).

**Plataforma destino:** AlmaLinux 10 (x86_64), PHP 8.5 (Remi `php:remi-8.5`; el código también
se verifica con el PHP 8.3 de AppStream de AlmaLinux), MariaDB 11.8, Apache 2.4 + PHP-FPM y
Asterisk 24.

**Cambios respecto del original:**

- **Port a PHP 8:**
  - los constructores estilo PHP4 pasan a `__construct`, porque PHP 8 nunca los ejecuta;
  - se reemplazan funciones eliminadas u obsoletas: `each()`, el operador de comillas
    invertidas, `utf8_decode()`, `curl_close()` y el argumento `num_points` de
    `imagefilledpolygon()`;
  - se usan conversiones de tipo canónicas y se declaran las propiedades;
  - se agregan validaciones para lo que PHP 8 informa como error: archivos inexistentes,
    argumentos `null` y claves de array indefinidas.
- **Smarty 5:** Smarty 5.8.5 viene incluido en `framework/html/libs/smarty/`. El Smarty 3 del
  sistema no está empaquetado para EL10, y Smarty 4 eliminó SmartyBC.
  - `getSmarty()` devuelve `IssabelSmarty` (`libs/IssabelSmarty.class.php`), que mantiene
    funcionando los módulos de los otros repositorios:
    - `get_template_vars()`;
    - las propiedades heredadas `template_dir`, `config_dir`, `compile_dir` y `cache_dir`;
    - los bloques `{php}` de la forma `{php}echo _tr('texto');{/php}`, que se muestran sin
      evaluar código PHP. No se admite ninguna otra forma.
  - Las plantillas solo pueden usar modificadores propios de Smarty. Cualquier función de PHP
    que se quiera usar como modificador hay que registrarla en `IssabelSmarty`.
- **API REST (`pbxapi`):**
  - Fat-Free Framework pasa de 3.6.1 a 3.9.3; la 3.6.1 fallaba en todas las peticiones con
    PHP 8.1 o superior;
  - firebase/php-jwt pasa a 7.2.1 y Parsedown a 1.8.0;
  - los tokens mantienen el mismo formato HS256 y los mismos datos.
- **`issabel-dbprocess`:** detecta MariaDB 10.5 o superior, cuyo proceso se llama `mariadbd`.
- **Spec RPM para EL10:**
  - **Agrega:** `php >= 8.0`, `php-fpm`, `php-mysqlnd`, `php-mbstring`, `mariadb-server-any`
    (versiones 11.x de MariaDB), `chkconfig` e `initscripts-service`.
  - **Quita:** `php-imap`, `php-PHPMailer`, `ntp` y `php-Smarty`.
  - **Ya no pide** `php-jpgraph` ni `php-tcpdf`: TCPDF y Chart.js vienen incluidos
    (ver "Exportación PDF y gráficos en EL10").
  - **`%post`:** usa `systemctl` y configura el pool `www` de PHP-FPM para que corra como
    `asterisk`, con las sesiones en `/var/lib/php/session-asterisk`.

**Compilar el RPM** (desde el directorio que contiene el repositorio `framework`):

```bash
ver=$(rpmspec -q --srpm --qf '%{version}' framework/issabel-framework.spec)
tar --exclude=.git --exclude=framework/build --transform "s,^framework,issabel-framework-$ver," \
    -czf ~/rpmbuild/SOURCES/issabel-framework-$ver.tar.gz framework
rpmbuild -bb framework/issabel-framework.spec
```

Se instala con `dnf` junto con `issabel-firstboot` e `issabel-config_helpers`, de
[tlaniapbx/firstboot](https://github.com/tlaniapbx/firstboot) y
[tlaniapbx/config_helpers](https://github.com/tlaniapbx/config_helpers).

**Verificación:**

- `php -l` con `error_reporting=E_ALL` no informa nada con PHP 8.5 ni con PHP 8.3.
- En AlmaLinux 10 con PHP 8.5, sin ningún mensaje de PHP:
  - el inicio y el cierre de sesión;
  - todos los menús del framework;
  - los formularios de usuarios y grupos.
- Los cambios pasaron una verificación independiente y revisiones de Gentle AI.

**Limitaciones conocidas:**

- `pbxapi` necesita la base de datos `asterisk`, que crea issabelPBX (todavía no portado).
- Problemas de `pbxapi` que ya existían y no cambiaron con este trabajo:
  - si falla el inicio de sesión en el Asterisk Manager, devuelve la contraseña de AMI en el
    campo `verbose` del JSON;
  - `JWT::$leeway` vale 720000 segundos (200 horas);
  - la salida de depuración de Fat-Free muestra trazas de error al cliente.
- Sin issabelPBX instalado, `issabel-admin-passwords --cli init` no fija la contraseña del
  administrador web (ver el README de firstboot).

Licencia
----

GPLv2 o posterior. Texto oficial del aviso de licencia:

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

### Exportación PDF y gráficos en EL10

`php-tcpdf` y `php-jpgraph` no existen en los repositorios de AlmaLinux 10, y
los paquetes del repositorio Issabel EL8 (`issabel-cinco-noarch`) no se pueden
instalar: su clave GPG usa SHA1, que la política criptográfica de EL10 rechaza
(`GPG check FAILED`).

**PDF:** el framework incluye TCPDF 6.11.4 (tecnickcom/tcpdf, LGPL-3.0-or-later)
en `framework/html/libs/tcpdf/`, igual que Smarty, y `paloSantoPDF` lo carga por
ruta, sin `include_path`; el spec ya no recomienda `php-tcpdf`. Los reportes usan
la fuente DejaVu Sans, que cubre acentos, eñes, cirílico, griego y árabe (la
helvetica base solo cubre Latin-1). Del paquete original se quitaron los
ejemplos, `tools/`, los códigos de barras y las fuentes que no se usan (de 27 MB
a 2,2 MB); el detalle está en `libs/tcpdf/README.issabel`. Si falta la
biblioteca, la grilla oculta el enlace "PDF" y una exportación PDF directa
responde HTTP 503 con un mensaje. Prueba: `php tests/pdf_export_test.php`.

**Gráficos:** JpGraph se reemplazó por Chart.js 4.6.1 (MIT), incluido en
`framework/html/libs/js/chart.js/` (con `LICENSE.md` y `VERSION`, que guarda el
origen y el sha256). Los módulos lo cargan con una etiqueta `<script>` propia,
reciben los datos como JSON y dibujan en el navegador. `paloSantoGraphImage`
queda como compatibilidad para módulos externos (por ejemplo `callcenter`):
nunca carga JpGraph, responde una imagen de 1×1 y `paloGraphAvailable()`
devuelve FALSE. Prueba: `php tests/chart_support_test.php`.
