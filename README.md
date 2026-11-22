```
  ___               _          _ 
 |_ _|___ ___  __ _| |__   ___| |
  | |/ __/ __|/ _` | '_ \ / _ \ |
  | |\__ \__ \ (_| | |_) |  __/ |
 |___|___/___/\__,_|_.__/ \___|_|
```

Tlania es una distribución y una interfaz gráfica de código abierto para sistemas de comunicaciones unificadas, basada en [Issabel](https://www.issabel.org/ "Sitio de Issabel").

Usa como núcleo el software de PBX de código abierto [Asterisk©](http://www.asterisk.org/ "Página de Asterisk").

Framework
----

Framework principal de la interfaz gráfica de Tlania.

Modernización (este fork)
----

Este repositorio ([tlaniapbx/tlania-framework](https://github.com/tlaniapbx/tlania-framework)) lleva el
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
  - `getSmarty()` devuelve `TlaniaSmarty` (`libs/TlaniaSmarty.class.php`), que mantiene
    funcionando los módulos de los otros repositorios:
    - `get_template_vars()`;
    - las propiedades heredadas `template_dir`, `config_dir`, `compile_dir` y `cache_dir`;
    - los bloques `{php}` de la forma `{php}echo _tr('texto');{/php}`, que se muestran sin
      evaluar código PHP. No se admite ninguna otra forma.
  - Las plantillas solo pueden usar modificadores propios de Smarty. Cualquier función de PHP
    que se quiera usar como modificador hay que registrarla en `TlaniaSmarty`.
- **API REST (`pbxapi`):**
  - Fat-Free Framework pasa de 3.6.1 a 3.9.3; la 3.6.1 fallaba en todas las peticiones con
    PHP 8.1 o superior;
  - firebase/php-jwt pasa a 7.2.1 y Parsedown a 1.8.0;
  - los tokens mantienen el mismo formato HS256 y los mismos datos.
- **`tlania-dbprocess`:** detecta MariaDB 10.5 o superior, cuyo proceso se llama `mariadbd`.
- **Contraseñas web:** `acl_user.password_hash` guarda
  `pbkdf2_sha256$600000$<sal>$<derivada>` (PBKDF2-HMAC-SHA256 con sal) en lugar del MD5 sin
  sal. Las filas con solo MD5 siguen entrando y se convierten en el primer inicio de sesión;
  `md5_password` queda vacío salvo para usuarios de portknock (sus clientes derivan la clave
  de `md5(contraseña)`). El MD5 ya no sirve como contraseña: la sesión guarda un token
  derivado de la credencial guardada, que deja de valer al cambiar la contraseña. Se quitó
  `paloACL::authenticateUser()`; `createUser()` y `changePassword()` reciben la contraseña en
  claro. Prueba: `php tests/web_password_hash_test.php`.
- **Spec RPM para EL10** (retirado de la rama `debian13`; queda en la etiqueta `el10-final`):
  - **Agrega:** `php >= 8.0`, `php-fpm`, `php-mysqlnd`, `php-mbstring`, `mariadb-server-any`
    (versiones 11.x de MariaDB), `chkconfig` e `initscripts-service`.
  - **Quita:** `php-imap`, `php-PHPMailer`, `ntp` y `php-Smarty`.
  - **Ya no pide** `php-jpgraph` ni `php-tcpdf`: TCPDF y Chart.js vienen incluidos
    (ver "Exportación PDF y gráficos en EL10").
  - **`%post`:** usa `systemctl` y configura el pool `www` de PHP-FPM para que corra como
    `asterisk`, con las sesiones en `/var/lib/php/session-asterisk`.

**Compilar los paquetes Debian 13** (desde la raíz del repositorio; formato `3.0 (native)`):

```bash
sudo apt-get build-dep ./
dpkg-buildpackage -us -uc -b
```

Deja `tlania-framework_<versión>_all.deb` y `tlania-framework-themes-extra_<versión>_all.deb` en
el directorio padre. Se instalan con `apt` junto con `tlania-config-helpers` (capa de plataforma),
de [tlaniapbx/tlania-config_helpers](https://github.com/tlaniapbx/tlania-config_helpers):

```bash
sudo apt-get install ./tlania-config-helpers_*_all.deb ./tlania-framework_*_all.deb
```

La CI (`.github/workflows/deb13.yml`, `.github/ci/deb13.sh`) compila los paquetes en `debian:13`,
los revisa con lintian, los instala y corre las pruebas de `tests/`. El spec RPM y la CI de EL10
se retiraron de la rama `debian13`; el estado EL10 queda en la etiqueta `el10-final`.

**Comandos que instala:**

- `tlania-helper` (`/usr/bin`, envoltorio de sudo para `/usr/sbin/tlania-helper`): ejecuta como root
  los programas de `/usr/share/tlania/privileged`.
- `tlania-dbprocess {install|update|delete} carpeta [versión-previa]`: aplica los esquemas SQL de un módulo.
- `tlania-menumerge menu.xml` y `tlania-menuremove menú`: agregan o quitan menús de la interfaz.
  `search_ami_admin_pwd` (usados por los scriptlets de los paquetes).
- La configuración del sistema está en `/etc/tlania.conf`; el log de auditoría en `/var/log/tlania/`.

**Verificación:**

- `php -l` con `error_reporting=E_ALL` no informa nada con PHP 8.5 ni con PHP 8.3.
- En AlmaLinux 10 con PHP 8.5, sin ningún mensaje de PHP:
  - el inicio y el cierre de sesión;
  - todos los menús del framework;
  - los formularios de usuarios y grupos.
- Los cambios pasaron una verificación independiente y revisiones de Gentle AI.

**Limitaciones conocidas:**

- `pbxapi` necesita la base de datos `asterisk`, que crea tlaniaPBX (todavía no portado).
- Problemas de `pbxapi` que ya existían y no cambiaron con este trabajo:
  - si falla el inicio de sesión en el Asterisk Manager, devuelve la contraseña de AMI en el
    campo `verbose` del JSON;
  - `JWT::$leeway` vale 720000 segundos (200 horas);
  - la salida de depuración de Fat-Free muestra trazas de error al cliente.
- Sin tlaniaPBX instalado, `tlania-admin-passwords --cli init` no fija la contraseña del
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
a 2,2 MB); el detalle está en `libs/tcpdf/README.tlania`. Si falta la
biblioteca, la grilla oculta el enlace "PDF" y una exportación PDF directa
responde HTTP 503 con un mensaje. Prueba: `php tests/pdf_export_test.php`.

**Gráficos:** JpGraph se reemplazó por Chart.js 4.6.1 (MIT), incluido en
`framework/html/libs/js/chart.js/` (con `LICENSE.md` y `VERSION`, que guarda el
origen y el sha256). Los módulos lo cargan con una etiqueta `<script>` propia,
reciben los datos como JSON y dibujan en el navegador. `paloSantoGraphImage`
queda como compatibilidad para módulos externos (por ejemplo `callcenter`):
nunca carga JpGraph, responde una imagen de 1×1 y `paloGraphAvailable()`
devuelve FALSE. Prueba: `php tests/chart_support_test.php`.

### Bibliotecas JavaScript incluidas

La interfaz web trae sus bibliotecas JavaScript dentro del paquete; no se
descarga nada de Internet durante la instalación ni al abrir la interfaz. Cada
directorio guarda un archivo `VERSION` con el origen y el sha256 de cada
archivo, y las licencias en `licenses/`.

| Biblioteca | Versión | Licencia | Ruta (bajo `framework/html/`) |
|---|---|---|---|
| jQuery | 3.7.1 | MIT | `libs/js/jquery/jquery-3.7.1.min.js` |
| jQuery UI y sus 24 temas | 1.14.2 | MIT | `libs/js/jquery/jquery-ui-1.14.2.min.js`, `libs/js/jquery/css/<tema>/` |
| jQuery Timepicker Addon | 1.6.3 | MIT | `libs/js/jquery/jquery-ui-timepicker-addon.js`, `libs/js/jquery/widgetcss/` |
| jQuery BlockUI | 2.70.0 | MIT/GPL | `libs/js/jquery/jquery-upl-blockUI.js` |
| colResizable | 1.6 | MIT | `libs/js/jquery/jquery-upl-colResizable-1.6.min.js` |
| jQuery Easing | 1.4.1 | BSD-3-Clause | `libs/js/jquery/jquery-upl-easing-1.4.1.min.js` |
| eyecon ColorPicker | 2009 | MIT/GPL | `libs/js/jquery/jquery-upl-colorpicker.js` |
| Bootstrap (JS) | 3.4.1 | MIT | `themes/{tania,tania2,tania3,farsi_rtl}/js/bootstrap.js`, `bootstrap.min.js` |
| jQuery Validation | 1.22.1 | MIT | `themes/{tania,tania2,tania3,farsi_rtl}/js/jquery.validate.min.js` |
| Chart.js | 4.6.1 | MIT | `libs/js/chart.js/chart.umd.min.js` |

**Temas.** El paquete principal trae `tania`, `tania2` y `tania3` (`tania3` es el tema por defecto y
el de respaldo). Tienen sus propias plantillas, CSS, JS e imágenes, y fuentes locales (Inter, Space
Grotesk e IBM Plex Mono, SIL Open Font License 1.1, ver `themes/tania*/fonts/tania/LICENSE.md`),
así que no necesitan URLs externas. El tema original `tenant` se eliminó. Los temas de
Issabel 2.4 van en `tlania-framework-themes-extra`.

El framework incluye en cada página todos los `*.js` de `libs/js/jquery/` en
orden alfabético, así que el núcleo carga primero, después jQuery UI y al
final los complementos (`jquery-upl-*`). Un archivo nuevo en ese
directorio debe respetar ese orden por su nombre.

**Migración a jQuery 3.** La interfaz pasó de jQuery 1.11.2, jQuery UI 1.11.4
y Bootstrap 3.0.2 a las versiones de la tabla. El código JavaScript propio del
framework (`libs/js`, los temas, los módulos del framework y el asistente de
primer arranque) ya no usa funciones que jQuery 3 quitó o marcó como obsoletas:
`.bind()`/`.unbind()` pasaron a `.on()`/`.off()`, los atajos de eventos
(`.click(fn)`, `.change(fn)`, `.hover()`...) a `.on()`/`.trigger()`,
`$.isFunction()`/`$.trim()` a JavaScript nativo, los selectores `:first`/`:last`
a `.first()`/`.last()`, `.attr('checked')` a `.prop()`, `.load(fn)` a
`.on('load', fn)` y `.buttonset()`, que jQuery UI 1.12 eliminó, a
`.checkboxradio({icon: false})` + `.controlgroup()`.

- **jQuery Migrate ya no se incluye** (desde 5.0.0-13): el recorrido de todas
  las páginas con Chromium no registró ningún aviso `JQMIGRATE`. Las funciones
  que jQuery 3 marcó como obsoletas siguen funcionando; las que quitó fallan
  con un error en la consola. Para buscar código viejo, el recorrido
  automático del entorno Docker (`docker/tests/browser/`) inyecta Migrate 3.6.0
  antes de jQuery UI y reporta cada aviso con su archivo y línea; a mano se
  puede copiar `jquery-migrate-3.6.0.js` a `libs/js/jquery/` (carga después del
  núcleo por orden alfabético) y quitarlo al terminar.
- **Bootstrap 3.4.1 y jQuery UI** definen los dos `$.fn.button`. Las plantillas
  llaman a `$.fn.button.noConflict()` justo después de `bootstrap.js` para que
  `$.fn.button` siga siendo el de jQuery UI; los botones de Bootstrap con
  `data-toggle` siguen funcionando.
- **Parches en bibliotecas sin mantenimiento:** Bootstrap 3 (`bootstrap.js`),
  BlockUI 2.70, colResizable 1.6 y Timepicker Addon 1.6.3 ya no publican versiones nuevas. Se les
  cambiaron solo las llamadas obsoletas de jQuery (`$.proxy`, `$.isFunction`,
  `.bind()`...) por sus equivalentes actuales; cada `VERSION` guarda el sha256
  original y el parcheado. `bootstrap.min.js` queda sin cambios (solo lo usa el
  asistente de primer arranque).
- **Temas sin código de terceros no redistribuible:** los cuatro temas usan la
  hoja estándar de Bootstrap 3.4.1 (`themes/*/css/bootstrap.css`, sin cambios) y
  un armazón propio de Tlania: `css/tlania-shell.css` (menú lateral, menú
  plegado, menú móvil, barra superior, panel lateral derecho, página de login) y
  `js/tlania-shell.js` (submenús con transiciones CSS, `toggle_sidebar_menu()`,
  `readNoti()`). Se quitaron el tema comercial Neon, GSAP, lottie y la fuente
  IRANSans; `farsi_rtl` usa Vazirmatn (OFL-1.1). El logotipo es el de Tlania
  (`themes/*/images/tlania/`, paquete `tlania-branding`). Prueba:
  `php tests/theme_licensing_test.php`.
- **Tooltips:** Bootstrap 3.4 limpia el HTML de tooltips y popovers que usan
  `html: true`; los del framework muestran texto, así que no cambian.
- **Módulos externos:** un módulo que traiga su propia copia de jQuery o use
  funciones quitadas en jQuery 3 (`.live()`, `.size()`, `$.browser`,
  `.load(fn)`...) debe actualizarse; el recorrido del navegador del entorno
  Docker, que inyecta Migrate, dice qué archivo y línea corregir.

Prueba: `php tests/js_libs_test.php` (versiones, sha256, licencias, orden de
carga, temas de jQuery UI, referencias del asistente de primer arranque y
ausencia de funciones obsoletas en el JavaScript propio). El recorrido
automático de todas las páginas con Chromium del entorno de pruebas Docker
inyecta Migrate y agrupa cada aviso `JQMIGRATE` con el archivo y la línea que
lo causa.
- El paquete ya no instala los repositorios yum de Issabel EL8 (`Issabel.repo`, `Issabel5.repo`):
  sus paquetes son de EL8 y su clave GPG (SHA1) la rechaza EL10; `dnf` intentaba bajar
  `portknock` 4.0 de ahí.
- SELinux en `enforcing`: PHP-FPM y Asterisk corren como servicios no confinados (binarios `bin_t`)
  y el módulo CIL `tlania` deja que Apache (confinado en `httpd_t`) llegue al socket de PHP-FPM.
  Verificado en AlmaLinux 10 con todas las páginas del menú.
- Doble factor: el código se compara en tiempo constante y tras 5 códigos erróneos hay que volver
  a ingresar la contraseña.
- Zona horaria de PHP: al instalar se crea `/etc/php.d/timezone.ini` con la zona del sistema; antes, todo lo que corre fuera de la web (install_amp, crons, AGI, log de tlaniaPBX) usaba UTC.
- SELinux: el módulo `tlania` deja que prosody lea la base de usuarios web (solo lectura); con enforcing el login XMPP fallaba siempre.
- Tras actualizar cualquier paquete que instala archivos web se recarga PHP-FPM: el paquete compilado conserva fechas de archivo que pueden ser anteriores a las del código en caché, y el opcache seguía ejecutando el código anterior (en Debian, disparador de archivos sobre `/var/www/html`; prueba `tests/php_opcache_reload_test.sh`).
- Login con doble factor: el token JWT de pbxapi se pide con la contraseña, queda pendiente y se entrega al validar el código (antes los usuarios con doble factor no tenían token).
- `/usr/sbin/tlania-service` (reemplaza a `generic-cloexec`): es la única vía por la que la interfaz web administra servicios como root, con `sudo -n -u root /usr/sbin/tlania-service <unidad> <verbo>`. Cualquier unidad admite `status`, `is-active` e `is-enabled`; `start`, `stop`, `restart`, `reload`, `enable` y `disable` solo se permiten para los servicios que administra Tlania (antes el usuario de la web podía detener el firewall, nftables o fail2ban). Los nombres lógicos de la web (`httpd`, `mysqld`) se traducen a la unidad de la plataforma con la capa de plataforma (`/usr/share/tlania/platform.sh`), que instala el paquete `tlania-config-helpers`; la regla de sudoers fija el nombre y el verbo con una expresión regular anclada y no existe ninguna regla para `/sbin/service`.

Créditos y licencia
----

Tlania está basada en [Issabel](https://www.issabel.org/) y es software de código abierto. Este repositorio conserva las licencias y los avisos de copyright del software original (ver el archivo `LICENSE`, la etiqueta `License` del paquete y las cabeceras de cada archivo).

La modernización de esta versión (AlmaLinux 10, PHP 8.5, Asterisk 24 y MariaDB 11.8) fue realizada por **Evert Daniel Romero Garrido** ([taniapbx@gmail.com](mailto:taniapbx@gmail.com)).
