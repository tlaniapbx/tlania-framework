# Empaquetado Debian de tlania-framework (piloto T15.2)

Nota de patrón para los empaquetadores de los demás componentes (T15.3, T15.4). Describe lo
que el piloto hace y lo que cada componente debe copiar. Las decisiones citadas (D24-D48, R1-R10)
están en `tlania-distro/odd/tasks/tlania-debian13.md` y en
`tlania-distro/odd/tasks/tlania-debian13/phase-15-deb-packaging.md`.

## 1. Estructura del paquete

```
debian/
  changelog                     5.0.0.31 trixie (ver "Distribución" en la sección 7)
  control                       fuente + dos binarios, Architecture: all
  copyright                     DEP-5 a partir de LICENSE, NOTICE y THIRD_PARTY.md (R10)
  rules                         dh $@, sin compilación ni pruebas durante la construcción
  source/format                 3.0 (native)  (D24)
  tlania-framework.install      origen -> destino de cada archivo
  tlania-framework.tlania-module-sync.service  unidad estática: pasada al arrancar MariaDB
  systemd/tlania-module-sync.conf              drop-in de mariadb.service (Wants= la unidad)
  tlania-framework.dirs         directorios vacíos que el paquete posee
  tlania-framework.sysusers     usuario asterisk (dh_installsysusers)
  tlania-framework.triggers     los dos activadores de archivo
  tlania-framework.postinst / .prerm / .postrm
  tlania-framework.lintian-overrides, tlania-framework-themes-extra.lintian-overrides
  tlania-framework-themes-extra.install
```

- `debian/control`: `debhelper-compat (= 13)`, `Rules-Requires-Root: no`,
  `Build-Depends: dh-sequence-installsysusers` (en compat 13 `dh_installsysusers` no está en la
  secuencia por defecto) y `sudo` (la construcción valida el sudoers con `visudo -cf`).
- Dependencias de PHP versionadas (`php8.4-fpm`, `php8.4-cli`, `php8.4-sqlite3`, …) porque los
  drop-ins viven en `/etc/php/8.4/`; además `php-cli` sin versión, porque lintian exige esa
  relación a todo paquete con scripts PHP (`php-script-but-no-php-cli-dep`, error). Nombres
  comprobados con `apt-cache policy` en `debian:13` (R1): todos existen en trixie;
  `fonts-liberation` se eliminó porque ningún archivo del framework la usa (TCPDF trae DejaVu);
  `php8.4-curl` se añadió (`TlaniaAuth.class.php` usa `curl_init`).
- `tlania-config-helpers (>= 5.0.0.9)` en `Depends` (D42: capa de plataforma con
  `file.apache_ssl_vhost`). `tlania-firstboot` queda en `Recommends` mientras no exista su `.deb`
  (W2): con `Depends` la instalación es imposible hoy; el framework funciona sin él (sin él no hay
  secreto JWT de pbxapi ni par TLS).
- Sin `Provides/Replaces/Breaks/Conflicts` (R3).
- La pasada y el manifiesto viven en el árbol fuente: `additionals/usr/sbin/tlania-module-sync`
  y `framework/module.conf` (junto a `framework/menu.xml`).
- Modos en git: los archivos de datos (confs de Apache, `menu.xml`, `db.info`, `*.sql`,
  fuentes, README) son 0644; solo los programas son ejecutables (lintian
  `executable-not-elf-or-script`; `tests/deb_package_test.sh` lo comprueba sobre el `.deb`).
- Los renombres que `.install` no puede hacer (compat 13 sin dh-exec) van en
  `execute_after_dh_install` de `debian/rules`; los permisos que `dh_fixperms` cambiaría se
  restauran en `execute_after_dh_fixperms`.
- El archivo no registra dueños distintos de root (`Rules-Requires-Root: no`, R7, confirmado:
  todo el `dpkg-deb -c` es `root/root`). Los dueños se fijan en `postinst` con
  `dpkg-statoverride`, que dpkg vuelve a aplicar en cada desempaquetado posterior: una
  actualización nunca los restablece. `postrm purge` quita solo los overrides que añadió el
  paquete (mismo dueño).

## 2. Reglas de los scripts del mantenedor

Plantilla: `debian/tlania-framework.{postinst,prerm,postrm}` del piloto.

- `#!/bin/sh`, `set -e`, `#DEBHELPER#` antes del `exit 0`, un `case "$1"` con todos los casos de
  R4 y `*) echo "<script> called with unknown argument '$1'" >&2; exit 1`.
- Nombres de unidades, rutas, usuario y grupo desde la capa (`. /usr/share/tlania/platform.sh`,
  `platform_get`, `platform_unit`) en `postinst`. En `postrm` no: en `purge` no se puede suponer
  ninguna dependencia instalada (R4), así que allí van rutas literales.
- Apache: `apache2_invoke enmod|enconf|ensite` de `/usr/share/apache2/apache2-maintscript-helper`
  (respeta lo que el administrador deshabilitó y recarga solo si `configtest` pasa). Ojo:
  `apache2_invoke dissite|disconf|dismod` solo actúa en `prerm`/`postrm` con `remove`/`purge`;
  por eso `postinst` no deshabilita el sitio `default-ssl` de Debian (ver §7: `tlania-ssl` se
  incluye antes que `sites-enabled/` y es el host por defecto en 443).
- PHP: `php_invoke enmod 8.4 ALL <mod>` de `/usr/lib/php/php-maintscript-helper` (en `prerm
  remove` `dismod`; en `postrm purge` `dismod` borra también el estado).
- Servicios: `deb-systemd-invoke` (respeta `policy-rc.d`), nunca `systemctl enable|start|restart`
  a mano (R8). `deb-systemd-invoke try-reload-or-restart` funciona: el envoltorio pasa toda acción
  distinta de start/restart/stop a `systemctl`.
- Ningún `sed -i` sobre archivos de otro paquete (R6). Acciones del `%post` EL eliminadas: `sed`
  sobre `httpd.conf`, `php.conf`, `www.conf`, `tlania.ini`; `elastix.repo`/`CentOS-Base.repo` y
  `tlania-add-yum-exclude`; SELinux; reubicación de sesiones de `/tmp`; `chown -R asterisk
  /var/www/html` (el web root queda de root; solo `var/`, `cache/` y `templates_c/` son de
  asterisk); el `sed` de la clave de pbxapi (el marcador ya no existe: el secreto JWT vive en
  `/etc/tlania.conf`, lo genera `tlania-admin-passwords --ensure-jwt-secret`); el `amportal
  restart` tras `search_ami_admin_pwd` (D46: un paquete nunca reinicia Asterisk).
- `#!/bin/sh` y ShellCheck limpio (`shellcheck -s sh`); cada `. archivo` lleva
  `# shellcheck source=/dev/null`.
- Datos: `remove` y `upgrade` no borran nada; `purge` borra solo lo que el paquete creó (D40).
- Ningún override de lintian sobre etiquetas de scripts del mantenedor (T15.6): si una
  etiqueta salta, se cambia el script. Ojo: lintian lee también comentarios y mensajes (un
  `echo "...a2dissite..."` basta para `apache2-reverse-dependency-calls-wrapper-script`).

### Reglas de seguridad (verificador de T15.2)

1. **root nunca sigue una ruta que asterisk puede cambiar.** En un directorio de asterisk
   (`/var/www/db`, `/var/www/html/var`, `/etc/asterisk`) root no expande comodines
   (`rm -rf dir/*`), no escribe, no crea y no hace `chown` siguiendo enlaces. Lo que vive allí
   se lee, escribe y borra **como asterisk** (`runuser -u asterisk -- find … -mindepth 1
   -delete`, `runuser -u asterisk -- sqlite3 …`, identidad efectiva de asterisk en PHP), y un
   nombre que es un enlace simbólico cuenta como existente o se rechaza. `rm`/`find -delete`
   sobre una ruta concreta son seguros (no siguen enlaces); el comodín no.
   Ningún cambio de dueño o modo recursivo (`chown -R`/`chmod -R`) ni guiado por `find -exec`
   en los scripts del mantenedor (lintian `recursive-privilege-change`, ataque con enlaces
   duros): lo que el paquete instala lleva `dpkg-statoverride`, y los archivos de una lista fija
   (las bases SQLite con secretos: `acl.db`, `email.db`, `FTP.db`, modo 0640) se cambian uno a
   uno, saltando los enlaces simbólicos y como asterisk (`secret_db_modes` del `postinst`;
   `tests/deb_root_safety_test.sh`, caso SDB).
2. **Ningún secreto en argv** (`ps` lo muestra a todos): la contraseña de root de MariaDB va en
   un archivo de opciones 0600 (`--defaults-extra-file`, borrado al terminar) o root entra por
   `unix_socket` sin contraseña. Nunca `mysql -p<contraseña>`.
3. **Ningún candado en `/run/lock`** (1777: cualquier usuario puede crearlo antes y bloquear la
   pasada): el de la pasada es `/var/lib/tlania/modules/.lock` (directorio 0755 de root), abierto
   en modo anexar (tomarlo no cambia el archivo).
4. **ucf para archivos que edita un ayudante**: `tlania-ssl.conf` ya no es conffile (sección 3b).

## 3. El mecanismo de activadores (D25)

### Archivos

- `debian/tlania-framework.triggers`:
  ```
  interest-noawait /usr/share/tlania/module_installer
  interest-noawait /var/www/html
  ```
- `postinst configure` (`tlania-module-sync --rearm`) y `postinst triggered` (nombre
  `/usr/share/tlania/module_installer`, `tlania-module-sync` sin opciones) ejecutan la pasada; el nombre `/var/www/html` recarga php-fpm una vez por ejecución
  de dpkg (sustituye al `%transfiletriggerin` de opcache).
- `tlania-module-sync` (`additionals/usr/sbin/tlania-module-sync`): una pasada idempotente con
  `flock` en `/var/lib/tlania/modules/.lock`, registro por módulo en `/var/lib/tlania/modules/`
  y bitácora en `/var/log/tlania/module-sync.log`.

### Tabla de decisión

| Estado | Acción |
|---|---|
| sin registro, ninguna base de `db.info` existe | `tlania-dbprocess install` |
| sin registro, existe una base (o un enlace simbólico con su nombre) | nada; "needs attention"; `--check` sale con 1 (install la renombraría). Si los datos son del módulo: escribir la versión Debian de la que vienen en `<pkg>.dbinstalled` y ejecutar la pasada (hace `update` y fusiona los menús; escribir `<pkg>.version` dejaría el módulo sin menús) |
| paquete del módulo solo desempaquetado (estado dpkg distinto de `installed`, `triggers-pending`, `triggers-awaited`) y algo que hacer | nada: `deferred(package not configured yet)`, pendiente; con `--rearm` activa el disparador (ver "Orden y paquetes sin configurar") |
| `<pkg>.installing` (install anterior fallida o cortada) | `tlania-dbprocess rollback` con la copia del `db.info` de esa install, luego `install` |
| `<pkg>.queued` (SQL en cola) | primero se reintenta el SQL en cola, solo de las bases en cola; pendiente hasta que se aplica |
| registro menor que `dpkg-query -W` | `tlania-dbprocess update <registro como V-R>` |
| registro igual | nada (ninguna herramienta se ejecuta) |
| estado `removed` y el paquete vuelve | `update` + menús de nuevo |
| registro presente, directorio ausente | `tlania-menuremove` de `menu_remove`, estado `removed`, datos intactos |
| petición `<pkg>.purge` | además `tlania-dbprocess delete` sobre la copia guardada, borra el registro |

SQL en cola (MariaDB parado): `tlania-dbprocess` sale con **3** cuando nada falló pero dejó un
script en `/var/spool/tlania-mysqldbscripts` (0 = aplicado, 1 = error; si una base falló y otra
quedó en cola sale con 1: el error manda). La pasada nunca trata el 3 como error ni como
instalado (probado con la herramienta real en `tests/deb_root_safety_test.sh`, R3-004, y con el
ciclo de vida F5). La pasada lo trata como
**pendiente**, nunca como instalado: registra el módulo (menús, instalador) junto con
`<pkg>.queued` (`install` o `update <V-R>`) y una copia de su carpeta `db` (`<pkg>.queued.d`),
sale con 1, y `--check` dice `pending: <pkg> (queued SQL)`. Cada pasada siguiente reintenta solo
las bases en cola; si el primer arranque ya aplicó el script (el archivo de la cola ya no está),
la espera termina sin volver a ejecutarlo. Una purga con MariaDB parado deja la petición y el
registro: la siguiente pasada la completa. Quién vuelve a pasar: cualquier ejecución de dpkg que
active el disparador y `tlania-module-sync.service`, unidad estática que el drop-in
`mariadb.service.d/tlania-module-sync.conf` (`Wants=`) arranca con MariaDB
(`After=mariadb.service`, `ConditionPathExistsGlob=/var/lib/tlania/modules/*.queued`: sin cola
no hace nada). `postinst configure` ejecuta `systemctl daemon-reload` (con systemd) para que el
drop-in cuente ya: `dh_installsystemd --no-start` no lo añade para una unidad estática y systemd
no tiene disparador dpkg para unidades. Si tlania-firstboot aplica la cola en el primer arranque a la vez, `dbprocess`
borra el archivo de la cola antes de ejecutarlo (ventana mínima, aceptada).

Después de la base: `menu_obsolete` (al aplicar el módulo), `tlania-menumerge menu.xml` e
`installer.php` como asterisk (`setsid -w runuser -u asterisk -- /usr/bin/php …`;
`installer=always` en cada aplicación, `install` solo en la primera). Un fallo de
`installer.php` es un aviso: el registro se escribe igual (como el `%post` EL).

### Orden y paquetes sin configurar (T15.2c)

Primero el directorio de tlania-framework. Después, solo los módulos cuyo paquete dpkg ya
configuró (`installed`, `triggers-pending` o `triggers-awaited`): un `apt-get install` de todo
el sistema desempaqueta el framework y los módulos juntos, y el `configure` del framework (que
absorbe el disparador de esos desempaquetados) corre antes de que se configuren los módulos y
los paquetes de los que dependen. Un módulo solo desempaquetado se **difiere** (bitácora
`deferred(package not configured yet)`; si ya tiene aplicada esa misma versión no se hace nada).
`postinst configure` llama a la pasada con `--rearm`: si difirió algún módulo, activa el
disparador del framework (`dpkg-trigger --no-await`) y dpkg ejecuta `postinst triggered` (una
pasada más) después de configurar los paquetes de la ejecución. `postinst triggered` nunca usa
`--rearm`: un disparador que se activa a sí mismo mientras dpkg lo procesa es un ciclo. Un
paquete `triggers-pending` cumple `Depends` (dpkg 1.22), así que los módulos se configuran antes
de esa pasada.

Entre los módulos listos: orden por nombre, salvo que un módulo cuyo `menu.xml` nombra como
`parent` un menú definido por el `menu.xml` de otro módulo de la pasada espera a ese módulo
(p. ej. tlania-endpointconfig2 cuelga de `pbxconfig`, de tlania-pbx; los `menuitem` dentro de un
comentario XML no cuentan). Si ese módulo no se puede
aplicar (diferido, fallido, "needs attention") y aún no tiene sus menús, el que espera queda
pendiente (`wait pending(menu parent from <pkg>)`) y lo reintenta la siguiente pasada. Un ciclo
de padres vuelve al orden por nombre.

Un módulo que falla queda con su registro anterior, se reintenta en la siguiente pasada y no
detiene a los demás; el `postinst` siempre termina con 0.

### Install fallida: rollback (T15.2c)

Antes de `tlania-dbprocess install` la pasada escribe `<pkg>.installing` (versión) y
`<pkg>.installing.d/db.info` (copia del `db.info` que instala). Si la install falla (p. ej. un
`GRANT` a `asteriskuser`, que tlaniaPBX crea después: MariaDB `ERROR 1133`), o si una pasada
posterior encuentra la marca de una install cortada, `tlania-dbprocess rollback` sobre esa
copia borra lo que esa install creó: install solo empieza cuando no existe ninguna base del
módulo, así que todo lo que existe ahora es suyo. Las secciones con `ignore_backup = yes` no se
tocan. rollback quita el script en cola `<db>_install.sql`, borra el `.db` sqlite (un enlace se
borra, no se sigue) y hace `DROP DATABASE IF EXISTS` de las bases MariaDB; sale con 3 si MariaDB
no está en ejecución (la marca se queda: la siguiente pasada hace el rollback y la install). El
módulo queda pendiente (`--check`: `pending: <pkg> (install)`), nunca "needs attention", y la
primera pasada en que el `GRANT` funciona lo instala. Si el paquete se quita antes, la pasada hace
el rollback y no deja estado.

**Pendiente fuera de este repositorio**: la cuenta `asteriskuser` aparece cuando tlaniaPBX
ejecuta `install_amp` (su disparador `tlaniapbx-install-amp`, o el primer arranque si MariaDB o
Asterisk no corrían). Ninguna pasada de dpkg queda garantizada después de ese momento, así que
tlania-framework debe instalar un gancho `/usr/share/tlania/post-install-amp.d/NN-tlania-module-sync`
(root, 0755) que ejecute `tlania-module-sync`: el ejecutor `post-install-amp` de tlaniaPBX lo
llama después de cada `install_amp` correcto, también en el primer arranque. Ver la sección 7.

Archivos de estado en `/var/lib/tlania/modules/` (0755 root:root):
`<pkg>.version` (versión Debian aplicada, escrita al final y de forma atómica), `<pkg>.d/`
(copia de `module.conf` y de la carpeta `db`, porque al quitar el paquete sus archivos ya no
están), `<pkg>.removed`, `<pkg>.purge`, `<pkg>.dbinstalled` (la base se instaló pero la pasada
se cortó antes del registro: la siguiente hace `update`, nunca `install`), `<pkg>.installing` y
`<pkg>.installing.d/` (install en curso, fallida o cortada: rollback y nueva install).

`tlania-menuremove` funciona sin tlania-system: las tablas ACL que solo crea tlania-system
(`acl_user_profile`, `acl_module_privileges`, `sticky_note`, …) se omiten al borrar el recurso
de un menú si no existen (antes de T15.2c toda eliminación de menú fallaba con
`no such table: acl_user_profile`).

`tlania-dbprocess` escribe `1_sqlFile.sql` en la carpeta que recibe: la pasada le da la copia
de `/var/lib/tlania/modules/<pkg>.d/`, nunca el directorio del paquete (dejaría un archivo sin
dueño en `/usr/share` y el purge no podría borrar el directorio).

### Hechos medidos en debian:13 (contenedor systemd propio, dpkg 1.22, 2026-11-22)

| Situación | Observado |
|---|---|
| Otro paquete instala archivos en `/var/www/html` | `Processing triggers for tlania-framework`: un `postinst triggered` |
| Módulo desempaquetado (install o upgrade) | una pasada por ejecución de dpkg (`install ok`, `update ok` en la bitácora) |
| `dpkg -r` del módulo (archivos borrados) | el activador de archivo se dispara: una pasada, `removed ok` |
| `dpkg --purge` de un módulo ya quitado (sin archivos) | el activador de archivo **no** se dispara; el `dpkg-trigger --no-await` del `postrm purge` sí: una pasada, `purged ok` |
| `dpkg --purge` de un módulo instalado (remove + purge en una ejecución) | una sola pasada hace `removed` y `purged` |
| tlania-framework se desempaqueta a sí mismo | queda `unpacked`, no `triggers-pending`; `configure` absorbe el activador (no hay `Processing triggers` posterior) y su pasada es la única |
| Módulo y tlania-framework purgados en la misma ejecución | `dpkg` sale con 0, no hay pasada, el `postrm` del módulo no falla; la base sqlite del módulo queda en `/var/www/db` (lo que queda está previsto en T15.5) |
| Reinstalación con la misma versión | ninguna herramienta se ejecuta (0 líneas nuevas en la bitácora) |

Hecho adicional: `tlania-dbprocess delete` solo ejecuta `delete/<db>/*.sql`, y ningún módulo
sqlite los trae; por eso la pasada borra, después de un `delete` correcto, los archivos de las
secciones sqlite marcadas `deletable = yes` en `db.info`. Las secciones con
`ignore_backup = yes` (bases compartidas, p. ej. `[acl]` de tlania-system) no cuentan como
"base existente" en la tabla de decisión: dbprocess instala en ellas sin renombrarlas.

### Purga de tlania-framework y registros de módulos (D40)

- `postrm purge` del framework borra **solo** sus registros (`tlania-framework.*`) y el candado;
  los de los módulos se quedan.
- **Purga conjunta** (módulos y framework en la misma ejecución de dpkg, p. ej. `apt purge`
  de todo): el `postrm purge` de cada módulo deja su petición y no hay pasada; el `postrm purge`
  del framework atiende las peticiones pendientes con la copia guardada (`<pkg>.d`): borra los
  `.db` sqlite con `deletable = yes` y ejecuta `delete/<db>/*.sql` de las bases mysql como root
  por `unix_socket`. Si MariaDB no responde, la petición y el registro se quedan.
- **Módulo purgado después del framework** (quitado, framework purgado, módulo purgado): sin
  framework no hay quien borre; la petición queda en `/var/lib/tlania/modules` y la atiende la
  primera pasada de una instalación posterior del framework. Sin reinstalación, los datos se
  quedan (como con dbconfig-common cuando su ayudante ya no está). Para borrar todo: purgar los
  módulos antes que el framework o en la misma orden.

### 3b. `tlania-ssl.conf` con ucf

El sitio HTTPS lo editan los ayudantes de certificados (`ServerName`): como conffile, la
siguiente actualización no interactiva que cambiara el archivo fallaba (rc 100, paquete `iU`).
Ahora el paquete trae la plantilla `/usr/share/tlania-framework/tlania-ssl.conf` (origen:
`additionals/etc/apache2/sites-available/tlania-ssl.conf`) y el `postinst` la coloca antes de
habilitar el sitio con `UCF_FORCE_CONFFOLD=1 ucf <plantilla> <destino>` + `ucfr`: un cambio
local se conserva sin preguntar (la plantilla nueva queda como `.ucf-dist`). Se llama a `ucf` a
mano (no `dh_ucf`) porque el sitio debe existir antes de `apache2_invoke ensite`, y el
fragmento de `dh_ucf` va en `#DEBHELPER#`, al final. `Depends: ucf`. Desde 5.0.0.30 (conffile):
si la copia está sin editar (md5 igual al que registró dpkg) se reemplaza por la plantilla; si
está editada se conserva. `postrm purge` hace lo que genera `dh_ucf` (borra el sitio y sus
`.ucf-*`, `ucf --purge`, `ucfr --purge`).

## 4. Lo que cada componente debe declarar

1. El directorio `/usr/share/tlania/module_installer/<paquete binario>/` (sin versión) con
   `menu.xml`, `setup/` y `module.conf`:
   ```
   menu_remove=pbxconfig          # ids de menú que se borran al quitar el paquete
   menu_obsolete=endpoints_batch  # ids que se borran cada vez que el módulo se aplica
   installer=always               # always | install | none  (setup/installer.php)
   db=setup/db                    # carpeta con db.info, o vacío
   ```
   Claves desconocidas, líneas sin `=`, valores inválidos o un `db` fuera del directorio hacen
   fallar ese módulo con un mensaje y dejan su registro intacto.
2. Un `postrm` con `purge` que pida el borrado de datos (y nada más de la pasada):
   ```sh
   purge)
       if [ -d /var/lib/tlania/modules ]; then
           : > /var/lib/tlania/modules/<paquete>.purge
           if command -v dpkg-trigger >/dev/null; then
               dpkg-trigger --no-await /usr/share/tlania/module_installer || true
           fi
       fi
       ;;
   ```
3. `Depends: tlania-framework` (para que el activador exista). Nunca llamar a
   `tlania-menumerge`, `tlania-menuremove`, `tlania-dbprocess` ni `installer.php` desde los scripts
   del módulo (R5).
4. Prueba de referencia: `tests/deb_trigger_lifecycle_test.sh` construye un módulo de juguete con
   esta misma forma y recorre install, upgrade, remove, reinstall y purge.

## 5. Archivos de CI

- `.github/ci/deb13.sh` y `.github/workflows/deb13.yml`: copias idénticas byte a byte de
  `tlania-config_helpers` (las sincroniza el padre; no se editan).
- `.github/ci/deps`: `logrotate`, `shellcheck`.
- `.github/ci/asroot`: `tests/logrotate_test.sh`, `tests/deb_installed_test.sh`,
  `tests/deb_root_safety_test.sh`, `tests/deb_trigger_lifecycle_test.sh`.
- Pruebas del piloto (nombres `tests/deb_*`):
  - `deb_module_sync_test.sh`: la pasada contra una raíz falsa (`TLANIA_SYNC_ROOT`) con
    herramientas simuladas que registran sus argumentos; corre como usuario normal.
  - `deb_package_test.sh`: campos de control, activadores, contenido, modos, conffiles y scripts
    del `.deb` en `$TLANIA_DEB_DIR`; falla (no se salta) si la variable no está definida.
  - `deb_installed_test.sh`: estado tras la instalación (como root).
  - `deb_root_safety_test.sh`: las pruebas de ataque del verificador de T15.2 (enlace en
    `templates_c`, enlace colgante como nombre de base, candado en `/run/lock`, contraseña en
    argv, enlace en `/etc/asterisk/manager.conf`, sitio HTTPS editado + actualización no
    interactiva) sobre el paquete instalado (como root).
  - `deb_trigger_lifecycle_test.sh`: ciclo de vida de módulos reales con dpkg (como root):
    `ignore_backup = yes` y `= no`, "needs attention", módulo mysql con MariaDB parado
    (pendiente), una ejecución de dpkg con el framework y tres módulos (diferidos en el
    `configure`, padre de menú antes que el hijo, `GRANT` a una cuenta que aún no existe:
    rollback y luego install), menús quitados sin `acl_user_profile` y la purga del framework
    (separada y conjunta). Purga y reinstala el framework.
  - `deb_lib.sh`: funciones compartidas (módulos de juguete, MariaDB con o sin systemd); no es
    una prueba.

## 6. Rutas movidas (R9)

`/usr/local/tlania/sampler.php` → `/usr/share/tlania/sampler.php`;
`/usr/local/sbin/motd.sh` → `/usr/lib/tlania-framework/motd.sh`; `/etc/cron.d/tlania.cron` →
`/etc/cron.d/tlania` (cron ignora nombres con punto en `cron.d`);
`/etc/logrotate.d/tlania*.logrotate` → sin sufijo. El cron y `login-info.sh` solo llaman al
ayudante mientras está instalado (los conffiles sobreviven a `remove`).

## 7. Desviaciones y pendientes para el padre

- T15.2c: un módulo cuyo SQL necesita `asteriskuser` (tlania-pbx, tlania-endpointconfig2) queda
  pendiente hasta la primera pasada posterior al `install_amp` de tlaniaPBX. Resuelto con el gancho
  `post-install-amp.d/90-tlania-module-sync`, que entrega tlaniaPBX 2.12.0.28 (dueño de
  `install_amp` y del directorio de ganchos): ejecuta `tlania-module-sync` después de cada
  `install_amp` correcto, también en el primer arranque.

- Distribución del changelog: `trixie`, no `tlania-13-testing` (R2). lintian da un error
  `bad-distribution-in-changes-file` sobre el `.changes` que ningún override alcanza; la suite de
  aptly se elige al publicar, no por este campo. Igual que tlania-asterisk, tlania-config-helpers y
  tlania-release.
- R9 completado (T15.2d): las fuentes están en su ruta instalada (`additionals/usr/share/tlania/
  sampler.php`, `additionals/usr/lib/tlania-framework/motd.sh`, `additionals/etc/logrotate.d/
  tlaniaAudit`, `tlaniaEmailStats`) y los llamadores contienen su texto final; `debian/rules` ya no
  reescribe rutas con `sed`. Quedan dos `install -D` porque `dh_install` conserva el nombre de
  origen: `tlania.cron` → `/etc/cron.d/tlania` y el sudoers → `/etc/sudoers.d/tlania` (0440).
- El CI no puede instalar `tlania-framework` sin el `.deb` de `tlania-config-helpers`: `deb13.sh`
  necesita instalar antes los `.deb` hermanos (orden tlania-asterisk → tlania-config-helpers →
  tlania-framework → el repositorio).
- El sitio `tlania-ssl` se habilita solo cuando existen `file.tls_cert` y `file.tls_key`; hasta
  entonces Apache sigue arrancando (sin HTTPS). tlania-firstboot (W2) debe ejecutar
  `a2ensite tlania-ssl` y recargar Apache después de generar el par.
- `default-ssl` de Debian (de apache2, deshabilitado en una instalación normal) ya no se
  deshabilita: `apache2_invoke dissite` solo actúa en `prerm`/`postrm` con `remove`/`purge`
  (código de `apache2-maintscript-helper`), y llamar a `a2dissite` exige un override de una
  etiqueta de script del mantenedor (prohibido, T15.6). Desviación de lo que decía D26/S-WEB
  ("packaging runs a2dissite"): decisión del padre. Con los dos sitios habilitados, Apache
  responde en 443 con el primer host virtual (también su certificado) a una IP, a un nombre que
  ningún sitio declara y a un cliente sin SNI, y `default-ssl` va antes que `tlania-ssl` en
  `sites-enabled/` (medido en 5.0.0.32: `curl -vk https://127.0.0.1/` devolvía el snakeoil).
  Decisión de T15.2b (R1-001): `conf-available/tlania.conf` (siempre habilitado; `conf-enabled/`
  se lee antes que `sites-enabled/`) incluye `sites-available/tlania-ssl.conf` mientras el sitio
  está habilitado (`<IfFile /etc/apache2/sites-enabled/tlania-ssl.conf>`), y el sitio lleva una
  guarda `<IfDefine !TLANIA_SSL_SITE>`/`Define TLANIA_SSL_SITE` que vacía la segunda inclusión.
  Resultado medido: `apache2ctl -S` da `default server ... tlania-ssl.conf` y `curl` recibe el
  certificado de Tlania por IP, `localhost` y el nombre del equipo; deshabilitar `tlania-ssl`
  devuelve el 443 a `default-ssl`. Un sitio editado sin la guarda (ucf conserva la copia local)
  se incluye dos veces: el duplicado es inofensivo (configtest OK, el primero manda).
  Descartados: renombrar el sitio (rompe `file.apache_ssl_vhost` de la capa y tlania-firstboot)
  y `ServerAlias *` (el certificado del saludo TLS sigue siendo el del primer host). La imagen
  `tlania/base:deb13` lo habilita (`a2ensite -q default-ssl`). Un sistema que venga de 5.0.0.30
  recupera `default-ssl` en `prerm remove` (marcador de .30).
- `postinst configure` sin `/etc/apache2/sites-available` (apache2 quitado con
  `--force-depends`): el sitio HTTPS espera (aviso) en vez de fallar la configuración (R3-005).
- `search_ami_admin_pwd` sale con 0 (nada cambió), 1 (cambió el usuario AMI admin o su clave:
  reiniciar Asterisk) o 2 (error, nada anotado en `/etc/tlania.conf`): sin la extensión posix o
  sin el usuario asterisk se niega en vez de seguir como root (R3-002), y un `manager.conf` que
  asterisk no puede escribir (de root, quizá conffile de otro paquete) nunca se escribe como root
  (R3-001). `postinst` distingue 1 de 2.
- `tlania-dbprocess` como root en un directorio de root (sin escritura de grupo ni otros): la
  base sqlite creada pasa a `asterisk:asterisk` con `lstat` + `lchown` (R3-003; la línea RPM
  hacía `chown` siempre).

## 8. Errores encontrados por el camino

- `tlania-dbprocess install` renombraba en la primera instalación un `settings.db` vacío que él
  mismo había creado: carga `configs/default.conf.php`, cuyo `load_theme()` abre `settings.db`
  antes de instalarlo. El `postinst` borra esos restos vacíos (`settings_<fecha>`, 0 bytes, sin
  datos); la corrección real va en el código (dbprocess no debe cargar `default.conf.php` antes de
  instalar). Defecto heredado de la línea EL.
- `tlania-menuremove` falla en un sistema con solo el framework: `paloACL::deleteIdResource`
  borra de `acl_user_profile`, tabla que crea tlania-system. La pasada ya no da por quitado un
  módulo cuya eliminación de menús falló (lo reintenta y `--check` sale con 1); la corrección va
  en `paloSantoACL.class.php`.
- `dbprocess` escribe `1_sqlFile.sql` en la carpeta que recibe: nunca darle el directorio del
  paquete.
- `install` aplica todos los scripts de actualización que trae el paquete (desde 0.0.0): un
  módulo no debe traer scripts de versiones posteriores a la suya.
- `apache2_invoke dissite` no hace nada en `postinst`; `a2dissite -m` sí (override de lintian con
  motivo).
- `dpkg-statoverride --list` muestra el modo sin el cero inicial (`755`).
- Tras `purge`, sin recargar php-fpm el pool `tlania` seguía corriendo como asterisk: `postrm
  purge` recarga `php8.4-fpm.service` (nombre literal).
- `remove` deja los conffiles (pool, cron, profile.d): el cron y `login-info.sh` comprueban que el
  ayudante exista; **el pool `tlania` sigue en marcha como asterisk hasta `purge`** (su drop-in
  es conffile; sin `index.php` no sirve nada). Es la semántica normal de conffiles.
- `index.html` de Debian: `postinst` lo borra solo si es idéntico al de apache2 y deja un
  marcador; `postrm remove` lo restaura (si `/` está libre y apache2 sigue instalado). Un sistema
  que venga de 5.0.0.30 no tiene marcador: allí no se restaura.
- Heredados de la línea RPM (en EL el usuario web era dueño del web root), corregidos en 5.0.0.31:
  `postinst` vaciaba `templates_c/*` como root y `tlania-menumerge` borraba `*.php` por un
  enlace plantado; `tlania-dbprocess` ejecutaba sqlite3 y `chown` como root a través de un
  enlace colgante en `/var/www/db` (creó un script en `/etc/profile.d` de asterisk);
  `mysql -p<contraseña>` en argv; `search_ami_admin_pwd` escribía y hacía `chown` como root a
  través de un enlace en `/etc/asterisk/manager.conf` (ahora trabaja allí con la identidad
  efectiva de asterisk).
- La pasada daba por instalado un módulo cuyo SQL `dbprocess` había dejado en cola con MariaDB
  parado (la cola solo la aplica el primer arranque): ahora es pendiente.
- `tlania-dbprocess` crea `/var/spool/tlania-mysqldbscripts` (0755) si falta: es de
  tlania-firstboot, que es `Recommends`.
- En el CI de GitHub (`debian:13` sin systemd) `deb-systemd-invoke` no hace nada y la
  configuración no falla; `/run/lock` puede no existir en un chroot: la pasada lo crea.
- piuparts: `sudo` se niega a desinstalarse cuando root no tiene contraseña, y piuparts quita
  las dependencias al final: ejecutar con `SUDO_FORCE_REMOVE=yes`. `mariadb-server` conserva sus
  bases al purgarse (valor por defecto de debconf): `--ignore=/etc/mysql/
  --ignore=/etc/mysql/debian.cnf --ignore-regex='^/var/lib/mysql(/.*)?$'`. Con eso:
  `PASS: Installation and purging test`. La prueba de actualización entre dos `.deb` locales no
  la hace piuparts (`--no-upgrade-test`): la cubre el seam (5.0.0.30 → 5.0.0.31).
- La red del espejo es lenta (una instalación de la pila web tardó 18 min): reutilizar el
  contenedor para iteraciones posteriores.
