# Capa de plataforma de Tlania (contrato T14.1 / T14.3a)

Esta nota es el contrato que consumen los helpers y módulos de Tlania que dependen de la plataforma (nombres de servicio, rutas, usuarios, nombres de paquete). La capa es de solo lectura para los demás repositorios: una clave que falta se reporta al dueño de la capa (tlania-framework); no se agrega localmente ni se reemplaza por un literal.

## Archivos

| Archivo instalado | Origen en el repositorio | Dueño y modo |
|---|---|---|
| `/usr/share/tlania/platform.d/debian13.conf` | `additionals/usr/share/tlania/platform.d/debian13.conf` | root:root 0644 |
| `/usr/share/tlania/libs/TlaniaPlatform.class.php` | `additionals/usr/share/tlania/libs/TlaniaPlatform.class.php` | root:root 0644 |
| `/usr/share/tlania/platform.sh` | `additionals/usr/share/tlania/platform.sh` | root:root 0644 |
| `/var/www/html/libs/TlaniaPlatform.class.php` | `framework/html/libs/TlaniaPlatform.class.php` | stub de una línea para el código web |
| `/usr/sbin/tlania-service` | `additionals/usr/sbin/tlania-service` | root:root 0755 |

No hay detección del sistema operativo: el archivo de datos instalado *es* la plataforma. `debian13.conf` es el único archivo que se distribuye; `tests/fixtures/platform.d/test-el10.conf` (mismas claves, valores de EL10) existe solo para las pruebas (T14.8).

## Formato del archivo de datos

- Líneas `clave=valor`; comentarios con `#` al inicio de la línea (se admiten espacios antes); líneas en blanco.
- Clave y valor se recortan de espacios y tabuladores; el valor puede contener `=` y `#`.
- Sin comillas ni expansión. El archivo se *lee como texto*: nunca se hace `include`, `require`, `source` ni `eval` de él.
- Son errores: una línea sin `=`, una clave fuera de `[A-Za-z0-9_.-]`, una clave repetida.
- Cuando el proceso corre con uid efectivo 0, el cargador rechaza un archivo que no sea de root o que tenga escritura para grupo u otros.

## API

PHP (`TlaniaPlatform`):

| Llamada | Resultado |
|---|---|
| `TlaniaPlatform::get($key)` | valor (string); `RuntimeException` que nombra la clave si es desconocida o vacía, o si el archivo no se puede leer |
| `TlaniaPlatform::unit($name)` | `get("unit.$name")` + `.service` |
| `TlaniaPlatform::pkg($name)` | `get("pkg.$name")` si existe; si no, `$name` (identidad) |
| `TlaniaPlatform::has($key)` | `TRUE` si la clave existe y no está vacía |
| `TlaniaPlatform::all()` | todas las claves con las sobrescrituras aplicadas |
| `TlaniaPlatform::parseFile($path, $euid = NULL)` | uso de pruebas: analiza un archivo aplicando la regla de root al `$euid` indicado |

Shell (`. /usr/share/tlania/platform.sh`, POSIX/dash):

| Función | Resultado |
|---|---|
| `platform_get KEY` | imprime el valor; clave desconocida o vacía, archivo ilegible, inseguro o mal formado: mensaje en stderr que nombra la clave y estado de salida 2 |
| `platform_unit NAME` | `platform_get unit.NAME` + `.service` |
| `platform_pkg_installed NAME` | estado 0 si el paquete (`pkg.NAME`, o `NAME`) está instalado según `bin.pkg_query` (`dpkg-query -W -f='${db:Status-Status}'`); 1 si no; 2 si el nombre es inválido |
| `platform_pkg_version NAME` | imprime la versión instalada; estado 1 si no está instalado |
| `platform_file_ok FILE EUID` | uso interno y de pruebas: aplica la regla de root con un uid dado |

Ambos analizadores aceptan exactamente los mismos archivos (lo comprueban `tests/platform_layer_test.php` y `tests/platform_sh_test.sh` con `tests/fixtures/platform.d/parser.conf`).

## Regla de sobrescritura (solo pruebas)

- PHP: `$GLOBALS['TLANIA_PLATFORM']` (array `clave => valor`) gana por clave; `$GLOBALS['TLANIA_PLATFORM_FILE']` cambia el archivo de datos. La clase no lee ninguna variable de entorno.
- Shell: `TLANIA_PLATFORM_FILE` cambia el archivo de datos. `tlania-service` la descarta cuando corre como root, y ninguna regla de sudoers la conserva (`env_reset` de sudo la elimina).
- Las sobrescrituras propias de cada helper (`$GLOBALS['TLANIA_PRIV_PATHS']`, funciones `*_path()`, variables de entorno de los scripts de correo) mantienen la primera prioridad; la capa solo reemplaza el valor por defecto que hoy está escrito en el código.

## Claves

Valores de Debian 13; entre paréntesis, el valor del fixture EL10. El comentario junto a cada valor en `debian13.conf` indica de qué spike (`docs/debian/spikes/<nombre>.md` de tlania-distro) o de qué comprobación en `tlania/base:deb13` proviene.

| Grupo | Claves |
|---|---|
| `unit.*` (sin sufijo) | `apache`=apache2 (httpd) · `php_fpm`=php8.4-fpm (php-fpm) · `mariadb`=mariadb · `cron`=cron (crond) · `ssh`=ssh (sshd) · `dhcp4`=kea-dhcp4-server (kea-dhcp4) · `tftp`=tftpd-hpa (tftp) · `imap`=cyrus-imapd · `postfix` · `fail2ban` · `ntp`=chrony (chronyd) · `prosody` · `ftp`=vsftpd · `network`=NetworkManager · `asterisk` · `dahdi` · `spamd`=spamd (spamassassin) |
| `dir.*` | `apache_conf`=/etc/apache2/conf-available · `php_fpm_confd`=/etc/php/8.4/fpm/conf.d · `php_cli_confd`=/etc/php/8.4/cli/conf.d · `php_fpm_pool`=/etc/php/8.4/fpm/pool.d · `mariadb_confd`=/etc/mysql/mariadb.conf.d · `php_sessions`=/var/lib/php/session-asterisk · `tls`=/etc/ssl/tlania · `cyrus_spool`=/var/spool/cyrus · `cyrus_lib`=/var/lib/cyrus · `tftp_root`=/srv/tftp · `asterisk_modules`=/usr/lib/asterisk/modules · `roundcube_share`=/usr/share/roundcube · `roundcube_etc`=/etc/roundcube · `roundcube_log`=/var/log/roundcube |
| `file.*` | `tls_cert`=/etc/ssl/tlania/tlania.crt · `tls_key`=/etc/ssl/tlania/tlania.key · `prosody_cert`=/etc/ssl/tlania/prosody.crt · `prosody_key`=/etc/ssl/tlania/prosody.key · `ca_bundle`=/etc/ssl/certs/ca-certificates.crt · `openssl_cnf`=/etc/ssl/openssl.cnf · `apache_ssl_vhost`=/etc/apache2/sites-available/default-ssl.conf · `apache_error_log`=/var/log/apache2/error.log · `mail_log`=/var/log/mail.log · `php_timezone_ini`=/etc/php/8.4/mods-available/tlania-timezone.ini · `sasldb`=/etc/sasldb2 · `sasl_smtpd_conf`=/etc/postfix/sasl/smtpd.conf · `imapd_conf`=/etc/imapd.conf · `cyrus_conf`=/etc/cyrus.conf · `tftp_defaults`=/etc/default/tftpd-hpa · `vsftpd_conf`=/etc/vsftpd.conf · `odbc_mariadb_driver`=/usr/lib/x86_64-linux-gnu/odbc/libmaodbc.so · `mariadb_socket`=/run/mysqld/mysqld.sock · `os_release`=/etc/os-release · `product_release`=/etc/tlania-release · `apt_sources`=/etc/apt/sources.list.d/tlania.sources |
| `user.*`, `group.*` | `user.php`=asterisk · `group.web`=www-data (apache) · `user.cyrus`=cyrus · `group.sasldb`=sasl (mail) |
| `bin.*` | `service_wrapper`=/usr/sbin/tlania-service · `reconstruct`=/usr/lib/cyrus/bin/reconstruct (/usr/sbin/reconstruct) · `spamd`=/usr/sbin/spamd (/usr/bin/spamd) · `pkg_query`=/usr/bin/dpkg-query (rpm) · `pkg_manager`=/usr/bin/apt-get (/usr/bin/dnf) |
| `pkg.*` (nombre lógico → paquete, D24) | `pkg.tlaniaPBX`=tlaniapbx · `pkg.tlania-email_admin`=tlania-email-admin · `pkg.tlania-my_extension`=tlania-my-extension · `pkg.tlania-config_helpers`=tlania-config-helpers · `pkg.asterisk`=tlania-asterisk · `pkg.dahdi`=tlania-dahdi-dkms · identidad para el resto (`pkg()` / `platform_pkg_*`) |
| `log.*`, `apt.*` | `log.mail_source`=journal (file) · `apt.testing_suite`=tlania-13-testing (tlania-testing) |

Diferencias respecto de la tabla del plan, tomadas de las mediciones: `dir.php_sessions` es `/var/lib/php/session-asterisk` (S-WEB, comprobación 4; el plan decía `sessions-tlania`); `group.sasldb` es `sasl` (S-MAIL: `/etc/sasldb2` es `root:sasl 0660`); `file.sasldb` es `/etc/sasldb2` (S-MAIL: trixie no tiene `/etc/sasl2`).

## Servicios: `tlania-service` y sudoers (T14.3a)

La única línea de sudo para servicios es:

```
sudo -n -u root /usr/sbin/tlania-service <unidad> <verbo>
```

- `<verbo>`: `status`, `is-active`, `is-enabled` para cualquier unidad; `start`, `stop`, `restart`, `reload`, `enable`, `disable` solo para `asterisk|httpd|apache2|postfix|mariadb|mysqld|prosody|openfire|hylafax|tlania-portknock`. Todo rechazo sale con estado 2 sin ejecutar nada.
- Los nombres lógicos que envía la web siguen aceptándose: `httpd`/`apache2` → `unit.apache`, `mysqld`/`mariadb` → `unit.mariadb`, `asterisk`, `postfix`, `prosody` → su clave `unit.*`; cualquier otro nombre se usa tal cual con `.service`.
- Ejecuta `close-on-exec.pl /usr/bin/systemctl <verbo> <unidad>.service`; ya no existe el respaldo SysV.
- `additionals/etc/sudoers` contiene solo `/sbin/shutdown`, la regla con expresión regular anclada sobre `/usr/sbin/tlania-service` y `/usr/sbin/tlania-helper`. Ninguna regla lleva `SETENV` ni `env_keep`.

## Cómo lo consume un helper

PHP (helper de root): cargar la clase solo desde `/usr/share/tlania/libs/`, nunca desde `/var/www/html`; conservar la función `*_path()` existente y su sobrescritura de pruebas en primer lugar:

```php
require_once '/usr/share/tlania/libs/TlaniaPlatform.class.php';

function sc_path($key)
{
    if (isset($GLOBALS['TLANIA_PRIV_PATHS'][$key])) return $GLOBALS['TLANIA_PRIV_PATHS'][$key];
    switch ($key) {
    case 'apache_unit': return TlaniaPlatform::unit('apache');   // antes: 'httpd.service'
    case 'tls_cert':    return TlaniaPlatform::get('file.tls_cert');
    }
    throw new RuntimeException("unknown path key $key");
}
```

Código web: `require_once 'libs/TlaniaPlatform.class.php';` (el stub carga la copia de root).

Shell (helper de root):

```sh
. /usr/share/tlania/platform.sh
unit=$(platform_unit apache) || exit 2
cert=$(platform_get file.tls_cert) || exit 2
if platform_pkg_installed dahdi; then ...; fi
```

Pruebas: las pruebas en proceso inyectan `$GLOBALS['TLANIA_PLATFORM']` (o `$GLOBALS['TLANIA_PLATFORM_FILE']`); las pruebas que lanzan subprocesos sustituyen las rutas de la clase y del archivo de datos por las del checkout hermano `../tlania-framework` (patrón Sandbox) o exportan `TLANIA_PLATFORM_FILE` para el shell. Sin root, sin red y sin herramientas exclusivas de Debian.

Prohibido en los consumidores: leer `/etc/os-release` para decidir rutas, sondear `is_dir('/etc/apache2')`, volver a un literal de EL cuando falta una clave (salvo los lectores de copias de seguridad antiguas que nombran T14.5/T14.7), y `eval`/`source` del archivo de datos.
