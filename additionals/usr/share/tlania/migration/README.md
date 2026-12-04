# Sentencias de migración de nombres

Este directorio contiene la única copia de las sentencias que renombran los nombres de Issabel en los datos persistidos de un sistema importado (`tlania-import`) o restaurado desde un respaldo de la GUI (`backupengine`, `issabelbackup-*.tar`). Ninguna de las dos herramientas guarda una segunda lista.

| Archivo | Contenido |
|---|---|
| `statements.tsv` | una fila por sentencia, en el orden de aplicación |
| `mariadb/NN-<tabla>.sql`, `sqlite/NN-<archivo>.sql` | el cuerpo de cada sentencia, un bloque `-- @id <ID>` por sentencia, agrupados por tabla |
| `keep.tsv` | las coincidencias con el nombre antiguo que se conservan, cada una con su motivo |
| `TlaniaNameMigration.class.php` | el ejecutor (PHP 7.4 a 8.5, solo PDO) |
| `tlania-name-migration` | la orden que usan `tlania-import` y `backupengine` |

## Sentencias

| Id | Destino | Qué cambia |
|---|---|---|
| M1-M4 | `asterisk` | `RENAME TABLE` de `issabelpbx_settings`, `issabelpbx_log` y, si existen (módulo opcional `userman`), `issabelpbx_users`, `issabelpbx_users_settings` a `tlaniapbx_*` |
| M5a-M5q | `asterisk.tlaniapbx_settings` | palabras clave con el nombre antiguo (se conserva el valor del administrador); valores y `defaultval` que son exactamente el valor por defecto antiguo (`initial_settings.csv` de IssabelPBX y del Issabel modernizado), sustituidos por el de Tlania; el valor de opción `issabelpbxlog` de `PHP_ERROR_HANDLER_OUTPUT` |
| M6 | `asterisk.notifications` | módulo `issabelpbx` → `tlaniapbx` |
| Q1a-Q1c | `settings.db` | claves `issabel_version_release`, `uissabel`, `activatedIssabelPBX` (el valor se conserva) |
| Q2a, Q2b, Q2d | `menu.db`, `acl.db` | ids `_issabelutils`/`_issabelpanel` (también como `IdParent` y como nombre de recurso de ACL) |

Meet se retiró de Tlania (EXT-001): no hay sentencias para `meet.db` ni para la entrada Extras → Meet de un origen antiguo. `tlania-import` (fusión de menús) y la restauración del `backupengine` quitan esa entrada con `tlania-menuremove`, y `meet.db` no se exporta.

Cada fila de `statements.tsv` lleva su origen (fila de `rename/map.tsv`, inventario del código o hallazgo en los respaldos de la VM de referencia), una **guarda** (`SELECT COUNT(*)` mayor que 0 cuando hay trabajo), una **consulta de conflicto** (mayor que 0 cuando existen a la vez el nombre antiguo y el nuevo) y una **consulta de verificación** (0 después de la sentencia), y la lista de columnas que la sentencia escribe.

## Garantías

- **Idempotencia**: con la guarda en 0 la sentencia no se ejecuta. Una segunda ejecución, o un origen que ya usa los nombres de Tlania (`el10-tlania`), aplica 0 sentencias.
- **Conflicto**: si existen los dos nombres (las dos tablas, las dos palabras clave, las dos claves), la sentencia se niega, nombra el conflicto y no cambia nada; nunca se elimina una tabla ni una fila.
- **Verificación por sentencia**: recuento de filas de la tabla igual antes y después, suma de verificación (SHA-256 independiente del orden) de todas las columnas que la sentencia no nombra igual, consulta de verificación en 0; en MariaDB, `CHECK TABLE` sin errores; en SQLite, `PRAGMA integrity_check` = `ok`.
- **Transacciones**: en MariaDB cada sentencia de filas sobre una tabla InnoDB va en su propia transacción y se revierte si una comprobación falla; `RENAME TABLE` es atómica por sí misma. Una tabla MyISAM (orígenes Issabel 4 sobre EL7, `meetme`, `asterisk.fax_details`) no admite transacciones: la sentencia se ejecuta sin ella, la salida lo indica y su `WHERE` solo encuentra las filas que faltan, de modo que volver a ejecutar completa una sentencia interrumpida. En SQLite todas las sentencias de un archivo van en una sola transacción.
- **Reanudación**: una ejecución interrumpida entre sentencias (en las pruebas, `TLANIA_MIGRATION_STOP_AFTER=<id>`) termina en el mismo estado final al volver a ejecutarla.
- **Esquema inesperado**: si falta una columna que la sentencia necesita, la guarda falla, la orden sale con 1 nombrando la sentencia y no cambia nada más.
- Nunca se imprime un valor de los datos: solo identificadores, recuentos y sumas de verificación.

## Orden de uso

`tlania-name-migration [--dry-run | --list | --scan | --inventory] [--mariadb BD[,BD...] [--socket RUTA | --host H --port N] [--user U] [--password-file ARCHIVO]] [--sqlite ARCHIVO]...`

| Modo | Uso |
|---|---|
| (ninguno) | aplica las sentencias de cada base de datos y de cada archivo SQLite dado (las de SQLite se eligen por nombre de archivo) |
| `--dry-run` | imprime `WOULD`/`SKIP` por sentencia con el número de coincidencias; no cambia nada |
| `--list` | lista id, motor, base de datos, tabla y origen (para el informe de la importación) |
| `--scan` | lista cada nombre de tabla o columna y cada valor de texto que contiene `issabel` (sin distinguir mayúsculas), clasificado por `keep.tsv` como `KEPT` o `UNCLASSIFIED`, e imprime la consulta que usa |
| `--inventory` | recuento de filas y suma de verificación de cada tabla, para comparar antes y después |

Códigos de salida: 0 correcto; 1 una sentencia falló o encontró un conflicto; 2 error de uso o de preparación; 3 `--scan` encontró coincidencias sin clasificar. La contraseña de MariaDB solo se lee de un archivo (`--password-file`), nunca de argv; sin ella, `root` entra por el socket con `unix_socket`.

### `tlania-import`

1. Después de cargar los volcados de MariaDB y **antes** del paso de esquema y de `install_amp`: `tlania-name-migration --mariadb asterisk --socket /run/mysqld/mysqld.sock`. Con `--dry-run` para el informe de `tlania-import --dry-run`.
2. Sobre las copias preparadas de `settings.db`, `menu.db` y `acl.db`, antes de `tlania-menumerge`: `tlania-name-migration --sqlite <copia>...`, como el usuario propietario de los archivos.
3. Verificación final: `tlania-name-migration --scan --mariadb asterisk,asteriskcdrdb,endpointconfig,meetme,roundcubedb --sqlite ...`; las líneas `UNCLASSIFIED` van al informe (la verificación de la importación exige 0).

Las sentencias se pueden ejecutar siempre: con un origen que ya usa los nombres de Tlania no hacen nada.

### `backupengine`

La restauración de un respaldo ejecuta las sentencias de MariaDB al empezar `postrestore_as_db` (antes de `retrieve_conf` y `module_admin`) y otra vez en `postrestore_as_config_files`, y las de SQLite como `asterisk` sobre `menu.db`/`acl.db` restaurados en `postrestore_menu_permissions`. Si después de cargar un respaldo con los nombres antiguos existen las dos tablas de configuración (la antigua y la nueva), la tabla viva `tlaniapbx_*` es la que el respaldo sustituye y se elimina solo cuando es estrictamente más antigua que la restaurada; si no se pueden distinguir, la restauración se niega y conserva las dos.

## Lo que se conserva (`keep.tsv`)

Medido sobre los respaldos de la VM de referencia después de las sentencias: las etiquetas y textos de ayuda de `tlaniapbx_settings` (metadatos que `install_amp` reescribe desde `initial_settings.csv` en el paso de esquema), la caché del repositorio de módulos (`module_xml.data`), el historial de llamadas (`asteriskcdrdb`), el registro del configurador de teléfonos (`endpointconfig.configlog.lastlog`) y los datos de usuario del webmail (`roundcubedb`). Cualquier otra coincidencia aparece como `UNCLASSIFIED` (por ejemplo, un texto escrito por el administrador) para que se revise.
