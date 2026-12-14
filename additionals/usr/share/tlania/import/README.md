# `tlania-import`

Importa en un Tlania nuevo (Debian 13) una exportación escrita por `tlania-export` en el sistema
de origen (Issabel 5, basado en RPM). Contratos: `docs/migration/manifest-v1.md`, `path-map.tsv` y `state-inventory.md` de
tlania-distro; `path-map.tsv` de este directorio es una copia del contrato (la prueba
`tests/tlania_import_test.sh` la compara con el original).

| Archivo | Contenido |
|---|---|
| `/usr/bin/tlania-import` | la orden: opciones, registro en `/var/log/tlania/import.log` |
| `TlaniaImport.class.php` | los pasos, el estado, el punto de restauración y la reversión |
| `export-validator.php` | comprobación de una exportación (reglas 1-5 de manifest-v1 §3); la misma lógica que `tests/tlania_export_test.sh --validate` |
| `IssabelBackup.class.php` | adaptador del respaldo de la GUI de Issabel 5 (`issabelbackup-*.tar`): lo convierte en una exportación (ver «Respaldo de Issabel 5») |
| `sasldb-records` | lector del sasldb de origen (Berkeley DB, el de Issabel 5, o GNU dbm) para recrear las cuentas con `saslpasswd2 -p` |
| `path-map.tsv` | mapa de rutas instalado |

## Reutilización de backupengine

`tlania-import` carga `backupengine` de tlania-system **como biblioteca PHP**
(`TLANIA_HELPER_NO_MAIN`, el mismo gancho que usan sus pruebas) y llama a sus funciones; no hay
una segunda implementación de la extracción, de la carga de bases de datos ni de la restauración
del correo. Se usan `be_tar_list`/`be_safe_extract`, `be_restore_writer`/`be_install_items`,
`be_mysql_load_untrusted`/`be_mysql_strip_definer_views`, `be_admin_credentials_read/write`,
`postrestore_em_db`, `prerestore_em_mailbox`, `postrestore_em_mailbox`, `be_email_fix_sasldb`,
`be_name_migration_etc`, `be_legacy_dialplan_findings`, `be_legacy_sip_counts`, `load_keys` y
`change_ami_password`. Descartado: un subcomando nuevo de backupengine (exigía cambiar
tlania-system y pasarle un directorio preparado con un formato propio). Consecuencia: el paquete
tlania-framework necesita tlania-system instalado para importar; sin él, la orden se niega con un
mensaje que lo nombra.

## Análisis por elemento

Antes de cambiar nada, `tlania-import` analiza la exportación elemento por elemento y cada uno queda
**importado** (tal cual), **adaptado** (se dice cómo: nombres de Issabel a Tlania, ruta del origen a la de
Debian, cuentas del sasldb recreadas con `saslpasswd2`, buzones reconstruidos, listas `ignoreip` de cada
jail) o **rechazado** (se dice por qué: sin fila en `path-map.tsv`, solo informe, lo regenera este sistema,
astdb en otro formato, sasldb que no es GNU dbm ni Berkeley DB). Un elemento rechazado no se importa y
este sistema conserva el suyo; lo demás se importa. `--dry-run` y la salida de la importación imprimen una
línea `ANALYSIS<TAB>elemento<TAB>imported|adapted|rejected<TAB>detalle` por elemento, y el informe las repite.

Elementos esenciales (`ESSENTIAL_ITEMS`): `mariadb-asterisk`, la configuración de la central (extensiones,
troncales, rutas, colas, buzones) a la que se refieren los demás datos. Si viene en la exportación y no se
puede adaptar, la importación se detiene en las precondiciones, antes de cambiar nada («essential item
mariadb-asterisk cannot be adapted: …»). Es el caso de una exportación de Issabel 4 (familia `el7`): su base
de issabelPBX 2.11 nunca se probó con las actualizaciones de módulos de este tlaniaPBX; esta versión importa
desde Issabel 5 (EL8). Las familias `el10-issabel` y `el10-tlania` que todavía reconocen `tlania-export`
y `export-validator.php` son fuente heredada, sin soporte.

## Orden de los pasos

`restore-point` (detiene Asterisk y guarda volcados y copias de todo lo que la importación
escribe) → `mariadb` → `names` (sentencias de migración de nombres, antes del esquema; ver `../migration/README.md`) →
`sqlite` (las bases SQLite del origen, antes del esquema) → `schema` (registros de versión de los módulos
desde el origen, `tlania-module-sync`, `install_amp`: los deltas de los módulos se aplican a las bases ya
importadas) → `files` → `mail` → `dialplan` → `firewall` → `services` → `verify`.
Asterisk se detiene solo en `restore-point`, se arranca para `install_amp` y `retrieve_conf` y
queda en marcha al final solo si lo estaba antes (nunca se reinicia por otra causa).

- `mariadb` carga cada volcado con la cuenta temporal de backupengine (`be_mysql_load_untrusted`): las vistas
  y rutinas del volcado se crean con `DEFINER=CURRENT_USER` y las vistas con `SQL SECURITY INVOKER`, nunca con
  el DEFINER del origen. Una vista que no se puede crear (por ejemplo, una que lee otra base) no detiene la
  importación: queda como línea `WARN:` del informe y el motivo está en `/var/log/tlania/import.log`.
- `services` ejecuta, si tlania-prosody-auth está instalado, su helper `prosodygroup`: da a
  `acl.db` (importado `asterisk:asterisk` 0640) el grupo `prosody`, para que Prosody pueda leer
  las contraseñas web, y reconstruye el roster compartido con los usuarios importados.
- `verify` compara el número de filas de cada tabla con el manifiesto. Excepciones: las tablas
  vivas del manifiesto (`cdr`, `cel`, `queue_log`), `tlaniapbx_settings` (`install_amp` agrega
  claves) y las tablas de sesión y caché de Roundcube (`roundcubedb.session`, `cache`,
  `cache_shared`, `cache_index`, `cache_thread`, `cache_messages`): Roundcube borra solo las filas
  caducadas, así que basta con que la tabla exista; el informe muestra los dos números.
  En astdb, si el número de claves difiere del manifiesto, se comparan las claves fuera de
  `/registrar/` con el archivo exportado: Asterisk borra al arrancar los contactos registrados
  que caducaron entre la exportación y la importación. En SQLite falla si falta una tabla del
  manifiesto o, salvo en `menu.db` y `acl.db` (la fusión de menús agrega y quita filas), si el
  número de filas difiere.
  Los cambios conocidos de los módulos (`MIGRATED_TABLES`, cada uno con su motivo) son líneas
  `WARN:` del informe y no un fallo: `asterisk.globals` (fax/install.php pasa `FAX_RX*` a
  `fax_details`; las demás variables deben seguir), `modules`, `admin`, `notifications`,
  `pjsipsettings`, `endpointconfig.model` y `model_properties`, `asterisk.cidlookup_incoming`
  (superfecta/install.php borra las filas sin fuente de búsqueda, `cidlookup_id` 0, y
  cidlookup/install.php las que no tienen ruta entrante; las filas con fuente y ruta deben seguir),
  `iptables.db` `filter` y `port` (solo pueden crecer: los deltas de tlania-security agregan reglas) y
  `email.db` `statistics` (postfix_stats.php borra las de más de 10 días). En las tablas con regla
  (todas salvo las que los módulos regeneran), la importación guarda después de la carga la clave de
  cada fila que debe seguir (`variable` en `globals`, `cidlookup_id:extension:cidnum` en
  `cidlookup_incoming`, `id` en `iptables.db`), y `verify` comprueba que cada una sigue ahí: se
  compara qué filas siguen, no cuántas hay, así que perder una fila y ganar otra no se compensa,
  aunque el número de filas sea el del manifiesto. La línea del informe dice las claves perdidas. Si el
  estado no tiene esas claves (importación empezada por una versión anterior), la tabla no se da por
  buena en silencio: con el número de filas del manifiesto es un `WARN:` que lo dice, y con otro número
  `verify` falla. Cualquier otra diferencia sigue haciendo fallar `verify`.
- `dialplan` deja `asterisk.admin.need_reload` en `false` después de `retrieve_conf` (que lo pone en
  `true`) y de recargar Asterisk: tras la importación no queda pendiente "Aplicar cambios".
- `mail`: con Cyrus 3 por id (`uuid/`), `postrestore_em_db` crea un INBOX vacío por cuenta antes de
  copiar el spool; los buzones vacíos que creó la importación y que llevan el mismo nombre que un
  buzón importado se eliminan antes de `reconstruct -P`, que si no podía registrar el vacío en
  lugar del importado.

## Respaldo de Issabel 5

`tlania-import` también acepta el respaldo que escribe Sistema › Respaldar/Restaurar de Issabel 5
(`issabelbackup-<fecha>-<xx>.tar`, con `backup/versions.xml` que nombra `issabelpbx`); es lo que importa
Respaldar/Restaurar de Tlania (botón «Importar»). `TlaniaIssabelBackup` lo convierte en una exportación
de formato 1 dentro del directorio de trabajo y después sigue el camino de siempre (validación,
análisis, ensayo, pasos, estado, reversión):

- `issabelPBX` 2.12 o posterior es la familia `el8`; una versión anterior es `el7` (Issabel 4) y el
  análisis rechaza la base de la PBX, como con una exportación de EL7. Un respaldo de Tlania (programa
  `tlaniapbx`) se rechaza: se restaura en Respaldar/Restaurar.
- `mysqldb_asterisk.tgz` y `<base>_mysql.tgz` → `mariadb/<base>.sql`; las tablas y las filas del
  manifiesto salen de las sentencias `CREATE TABLE` e `INSERT` del volcado (sin ejecutarlo; una sentencia
  partida en varias líneas también cuenta), y el paso mariadb las compara después de la carga. La base
  `mysql` del sistema no se importa (aviso).
- `<nombre>.db` → `sqlite/`, `astdb.sqlite3` → `astdb/`, `sasldb2` → `mail-sasldb`; cada árbol `.tgz`
  (buzones, MOH, sonidos, AGI, `/etc/asterisk` solo con sus archivos del nivel superior, `/etc/dahdi`,
  `/tftpboot`, faxes, correo) se reempaqueta como `files/<elemento>.tar`.
- No se importan y se avisan (`WARNING backup_member_not_imported`): `var.www.html.admin.tgz` (el código
  web del origen), `mysql_mysql.tgz`, `a_options.xml`, el panel FOP; `fop2settings.db` no tiene fila en el
  mapa y queda como rechazado. Los enlaces simbólicos de un árbol se omiten (`special_file_skipped`).
- Los elementos que el respaldo no trae se omiten con motivo `absent`.

## Entrada no confiable

- La exportación se copia primero en un directorio nuevo solo de root bajo
  `/var/tmp/tlania-import` (un `.tar.gpg` descifrado, un directorio archivado con `tar`), con las
  reglas de `be_safe_extract`; solo esa copia se comprueba y se lee después. Un directorio de
  otro usuario se archiva como ese usuario; uno de root se rechaza si él, un subdirectorio o un
  ancestro (salvo uno con sticky bit, como `/tmp`) es de otro usuario o escribible por grupo u
  otros.
- Un respaldo de Issabel 5 se copia primero por su descriptor (`be_snapshot_file`); el tar exterior solo
  puede tener miembros planos bajo `backup/` y cada `.tgz` interior se extrae con `be_safe_extract` bajo
  su directorio superior: un nombre que sale de él (`../`) o un dispositivo rechaza el respaldo entero.
- La copia y el descifrado se detienen en el 45 % del espacio libre de `/var/tmp`.
- Los volcados se cargan con el cliente en modo `--sandbox` (`be_mysql_load_untrusted`, también la
  restauración de respaldos de la GUI) y el validador rechaza un volcado con un comando del
  cliente (`\!`, `\.`, `system`, `source`, `tee`, `pager`...) al principio de una línea
  y uno con la palabra `INFILE` fuera de cadenas, nombres entre comillas invertidas y comentarios
  normales (`LOAD DATA [LOCAL] INFILE`, `LOAD XML`, también partida por espacios, saltos de línea
  o comentarios, o dentro de un comentario ejecutable `/*!...*/`): leería un archivo del sistema
  que importa. El manifiesto no puede nombrar dos veces la misma base de datos o el mismo
  archivo SQLite.
- El estado previo de Asterisk se guarda antes de detenerlo; los caracteres de control de la
  exportación nunca llegan a la pantalla, al registro ni al informe; `acl.db`, `email.db` y
  `FTP.db` (secretos) se instalan 0640.

## Estado y reversión

- Una sola importación a la vez (R-29, el mismo mecanismo que «un respaldo a la vez» de
  backupengine): `/run/tlania-import.lock` se toma exclusivo para una importación o `--rollback`
  y compartido para `--dry-run`; una importación o reversión tiene además `/run/tlania-backup.lock`
  mientras corre. Se rechaza una importación mientras corre otra (consola o interfaz web), un
  respaldo o una restauración (`tlania-restore.service`), y backupengine rechaza un respaldo o una
  restauración mientras corre una importación («an import is running»). Varios análisis pueden
  correr a la vez y junto a un respaldo.
- `/var/lib/tlania/import/state` (JSON, 0600): sha256 del `SHA256SUMS` de la exportación, estado
  y horas de cada paso. Una nueva ejecución con la misma exportación continúa en el primer paso no
  terminado; con todo terminado no hace nada; otra exportación se rechaza. Un estado de una versión
  anterior, que ejecutaba `schema` antes de `sqlite`, con `schema` ya empezado y `sqlite` sin terminar,
  tampoco se reanuda: hay que ejecutar `tlania-import --rollback` e importar de nuevo.
- `/var/lib/tlania/import/restore-point/` (0700, con su `SHA256SUMS`): volcados de cada base de
  datos del sistema nuevo, tar de cada ruta que la importación escribe (o la marca de que no
  existía), la tabla nftables de Tlania (`nft list table inet tlania` en `nft/`, o la marca de que
  no existía, en `nft-tables.tsv`) y el estado de las unidades. `--rollback` lo verifica, lo
  restaura, reinicia los servicios que estaban en marcha y borra el estado; el punto de
  restauración se conserva hasta la siguiente importación. `--rollback` solo recarga
  `table inet tlania` (en una transacción `nft -f`, sin `flush ruleset`): las tablas de otros
  dueños (las de iptables-nft con expresiones `xt`, las de docker) no se guardan ni se tocan.
  De un punto de restauración de la 5.0.0.45/46 (`nft-ruleset.txt`, el ruleset
  completo) toma solo `table inet tlania` y nombra las demás tablas que deja como están; si
  ese fichero no se puede leer o `nft -f` lo rechaza, avisa y deja nftables como está sin
  hacer fallar el rollback. La cola de llamadas salientes
  (`/var/spool/asterisk/outgoing`) forma parte del punto de restauración: antes de restaurarla,
  con Asterisk parado, `--rollback` mueve (nunca borra) los ficheros de llamada que contiene a
  `/var/lib/tlania/import/report/rollback-outgoing-<UTC>/` (0700), para que Asterisk no marque
  al arrancar las llamadas que tlaniaPBX (p. ej. `tc-maint` de timeconditions) encoló con el
  estado importado. Con un punto de restauración de una versión anterior, que no la
  guardaba, solo mueve los ficheros creados después de él (ctime).
- Informe: `/var/lib/tlania/import/report/import-<UTC>.txt` (0600). En la salida estándar, líneas
  separadas por tabuladores para las herramientas que automatizan la importación: `STEP`, `ITEM`, `REMOVED`, `WARNING`.

## Pruebas

`tests/tlania_import_test.sh` (raíz falsa, MariaDB privado) y `tests/restore_safety_test.php`
(exportaciones manipuladas). Ganchos solo de prueba, ignorados como root:
`TLANIA_IMPORT_ROOT`, `TLANIA_IMPORT_BACKUPENGINE`, `TLANIA_IMPORT_PLATFORM_CLASS`,
`TLANIA_IMPORT_PLATFORM_FILE`, `TLANIA_IMPORT_DB_SOCKET`, `TLANIA_IMPORT_FREE_BYTES`.
`TLANIA_IMPORT_FAIL_AT=<paso>` provoca un fallo al empezar ese paso y se respeta también como
root, porque el ensayo de reversión lo usa en el sistema de destino.
