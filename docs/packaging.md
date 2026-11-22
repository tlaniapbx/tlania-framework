# Empaquetado Debian de tlania-framework (piloto T15.2)

Nota de patrón para los empaquetadores de los demás componentes (T15.3, T15.4). Describe lo
que el piloto hace y lo que cada componente debe copiar. Las decisiones citadas (D24-D48, R1-R10)
están en `tlania-distro/odd/tasks/tlania-debian13.md` y en
`tlania-distro/odd/tasks/tlania-debian13/phase-15-deb-packaging.md`.

## 1. Estructura del paquete

```
debian/
  changelog                     5.0.0.30 trixie (ver "Distribución" en la sección 7)
  control                       fuente + dos binarios, Architecture: all
  copyright                     DEP-5 a partir de LICENSE, NOTICE y THIRD_PARTY.md (R10)
  rules                         dh $@, sin compilación ni pruebas durante la construcción
  source/format                 3.0 (native)  (D24)
  module.conf                   manifiesto del framework para la pasada de módulos
  tlania-module-sync            la pasada (se instala en /usr/sbin)
  tlania-framework.install      origen -> destino de cada archivo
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
  para deshabilitar en `postinst` algo que no es nuestro (el sitio `default-ssl`) se llama a
  `a2dissite -m -q` y se deshace en `prerm remove` con `apache2_invoke ensite`.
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

## 3. El mecanismo de activadores (D25)

### Archivos

- `debian/tlania-framework.triggers`:
  ```
  interest-noawait /usr/share/tlania/module_installer
  interest-noawait /var/www/html
  ```
- `postinst configure` y `postinst triggered` (nombre `/usr/share/tlania/module_installer`)
  ejecutan `tlania-module-sync`; el nombre `/var/www/html` recarga php-fpm una vez por ejecución
  de dpkg (sustituye al `%transfiletriggerin` de opcache).
- `tlania-module-sync` (hoy en `debian/tlania-module-sync`, ver sección 7): una pasada
  idempotente con `flock` en `/run/lock/tlania-module-sync.lock`, registro por módulo en
  `/var/lib/tlania/modules/` y bitácora en `/var/log/tlania/module-sync.log`.

### Tabla de decisión

| Estado | Acción |
|---|---|
| sin registro, ninguna base de `db.info` existe | `tlania-dbprocess install` |
| sin registro, existe una base | nada; "needs attention"; `--check` sale con 1 (install la renombraría) |
| registro menor que `dpkg-query -W` | `tlania-dbprocess update <registro como V-R>` |
| registro igual | nada (ninguna herramienta se ejecuta) |
| estado `removed` y el paquete vuelve | `update` + menús de nuevo |
| registro presente, directorio ausente | `tlania-menuremove` de `menu_remove`, estado `removed`, datos intactos |
| petición `<pkg>.purge` | además `tlania-dbprocess delete` sobre la copia guardada, borra el registro |

Después de la base: `menu_obsolete` (al aplicar el módulo), `tlania-menumerge menu.xml` e
`installer.php` como asterisk (`setsid -w runuser -u asterisk -- /usr/bin/php …`;
`installer=always` en cada aplicación, `install` solo en la primera). Un fallo de
`installer.php` es un aviso: el registro se escribe igual (como el `%post` EL).

Orden: primero el directorio de tlania-framework, luego los módulos por nombre. Un módulo que
falla queda con su registro anterior, se reintenta en la siguiente pasada y no detiene a los
demás; el `postinst` siempre termina con 0.

Archivos de estado en `/var/lib/tlania/modules/` (0755 root:root):
`<pkg>.version` (versión Debian aplicada, escrita al final y de forma atómica), `<pkg>.d/`
(copia de `module.conf` y de la carpeta `db`, porque al quitar el paquete sus archivos ya no
están), `<pkg>.removed`, `<pkg>.purge`, `<pkg>.dbinstalled` (la base se instaló pero la pasada
se cortó antes del registro: la siguiente hace `update`, nunca `install`).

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
  `tests/deb_trigger_lifecycle_test.sh`.
- Pruebas del piloto (nombres `tests/deb_*`):
  - `deb_module_sync_test.sh`: la pasada contra una raíz falsa (`TLANIA_SYNC_ROOT`) con
    herramientas simuladas que registran sus argumentos; corre como usuario normal.
  - `deb_package_test.sh`: campos de control, activadores, contenido, modos, conffiles y scripts
    del `.deb` en `$TLANIA_DEB_DIR`; falla (no se salta) si la variable no está definida.
  - `deb_installed_test.sh`: estado tras la instalación (como root).
  - `deb_trigger_lifecycle_test.sh`: ciclo de vida de un módulo real con dpkg (como root).

## 6. Rutas movidas (R9)

`/usr/local/tlania/sampler.php` → `/usr/share/tlania/sampler.php`;
`/usr/local/sbin/motd.sh` → `/usr/lib/tlania-framework/motd.sh`; `/etc/cron.d/tlania.cron` →
`/etc/cron.d/tlania` (cron ignora nombres con punto en `cron.d`);
`/etc/logrotate.d/tlania*.logrotate` → sin sufijo. El cron y `login-info.sh` solo llaman al
ayudante mientras está instalado (los conffiles sobreviven a `remove`).

## 7. Desviaciones y pendientes para el padre

- Distribución del changelog: `trixie`, no `tlania-13-testing` (R2). lintian da un error
  `bad-distribution-in-changes-file` sobre el `.changes` que ningún override alcanza; la suite de
  aptly se elige al publicar, no por este campo. Igual que tlania-asterisk, tlania-config-helpers y
  tlania-release.
- Fuera de la superficie de este trabajo (se deja hecho de forma provisional en `debian/`):
  `tlania-module-sync` debería vivir en `additionals/usr/sbin/` y `module.conf` junto a
  `framework/menu.xml`; los renombres y la edición de los llamadores de `sampler.php`/`motd.sh`
  deberían hacerse en `additionals/` y borrar los `sed` de `debian/rules`.
- El CI no puede instalar `tlania-framework` sin el `.deb` de `tlania-config-helpers`: `deb13.sh`
  necesita instalar antes los `.deb` hermanos (orden tlania-asterisk → tlania-config-helpers →
  tlania-framework → el repositorio).
- El sitio `tlania-ssl` se habilita solo cuando existen `file.tls_cert` y `file.tls_key`; hasta
  entonces Apache sigue arrancando (sin HTTPS). tlania-firstboot (W2) debe ejecutar
  `a2ensite tlania-ssl` y recargar Apache después de generar el par.
- `tlania-ssl.conf` es un conffile y los ayudantes de certificados insertan `ServerName` en él:
  dpkg preguntará en la siguiente actualización que cambie el archivo. Conviene mover el
  `ServerName` a un archivo generado incluido por el sitio.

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
  ayudante exista; el pool sigue activo hasta `purge` (semántica normal de conffiles).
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
