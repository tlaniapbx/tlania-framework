<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-or-later
 */
/*
 * Adaptador del respaldo de la GUI de Issabel 5 (issabelbackup-<fecha>-xx.tar, escrito por Sistema › Respaldar/Restaurar
 * de Issabel) para tlania-import: convierte el tar en un directorio con la forma de una exportación de tlania-export
 * (formato 1: manifest.json, SHA256SUMS, mariadb/<base>.sql, sqlite/<nombre>.db, astdb/astdb.sqlite3,
 * files/<elemento>.tar) dentro del directorio de trabajo accesible solo para root. Después la importación sigue igual
 * que con una exportación: validación del manifiesto, análisis por elemento, ensayo, pasos, estado y reversión.
 *
 * El respaldo es entrada no confiable: el tar se copia por su descriptor ya comprobado (boundedCopy: solo los bytes que se comprobaron) y cada
 * archivo, también los .tgz internos, se lista y se extrae con be_tar_list/be_safe_extract (sin rutas que salgan del
 * directorio, sin dispositivos; los enlaces se omiten y se avisan). Ningún volcado se ejecuta aquí: solo se leen sus
 * sentencias CREATE TABLE e INSERT para escribir en el manifiesto las tablas y sus filas, que el paso mariadb compara
 * después de la carga. Lo que el respaldo trae y esta versión no importa se avisa (WARNING) o queda como elemento
 * rechazado del análisis; lo que no trae se registra como omitido (absent).
 */

class TlaniaIssabelBackup
{
    const TOOL = 'tlania-import (Issabel 5 backup adapter 1)';
    // miembro .tgz de un árbol => array(directorio superior dentro del .tgz, elemento de path-map)
    const TREES = array(
        'var.spool.asterisk.voicemail.tgz' => array('voicemail', 'asterisk-voicemail'),
        'var.spool.asterisk.monitor.tgz' => array('monitor', 'asterisk-monitor'),
        'var.lib.asterisk.sounds.custom.tgz' => array('custom', 'asterisk-sounds-custom'),
        'var.lib.asterisk.moh.tgz' => array('moh', 'asterisk-moh'),
        'var.lib.asterisk.mohmp3.tgz' => array('mohmp3', 'asterisk-mohmp3'),
        'var.lib.asterisk.agi-bin.tgz' => array('agi-bin', 'asterisk-agi-bin'),
        'etc.asterisk.tgz' => array('asterisk', 'asterisk-etc-custom'),
        'etc.dahdi.tgz' => array('dahdi', 'dahdi-etc'),
        'tftpboot.tgz' => array('tftpboot', 'tftp-root'),
        'var.www.faxes.tgz' => array('faxes', 'fax-pdf'),
        'var.spool.imap.tgz' => array('imap', 'mail-spool'),
        'var.lib.imap.tgz' => array('domain', 'mail-cyrus-domain'),
    );
    // miembros que el respaldo puede traer y esta versión nunca importa (motivo del aviso)
    const NOT_IMPORTED = array(
        'var.www.html.admin.tgz' => 'the web interface code of the source (/var/www/html/admin): this system installs its own',
        'var.www.html.panel.tgz' => 'the operator panel of the source: this system installs its own',
        'fw_fop.tgz' => 'the operator panel of the source: this system installs its own',
        'a_options.xml' => 'the list of components chosen for the backup (informational)',
    );
    const SYSTEM_DBS = 'information_schema performance_schema mysql sys';

    private $map;
    private $work;
    private $say;
    private $warnings = array();
    private $exported = array();    // elemento => TRUE

    /* $map: path-map leído (tlania_path_map_read); $sWork: directorio de trabajo privado de esta ejecución;
     * $say: callable(string) para las líneas que ve el usuario */
    public function __construct(array $map, $sWork, $say)
    {
        $this->map = $map;
        $this->work = $sWork;
        $this->say = $say;
    }

    private function refuse($s) { throw new TlaniaImportRefused($s); }
    private function say($s) { call_user_func($this->say, $s); }
    private function warn($sCode, $sItem, $sText) { $this->warnings[] = array('code' => $sCode, 'item' => $sItem, 'text' => $sText); }

    /* Clase de un archivo dado a tlania-import: 'issabel' (respaldo de la GUI de Issabel 5, o de Issabel 4 con
     * issabelPBX 2.11), 'tlania' (respaldo de Tlania), 'other' (otro respaldo de la GUI) o NULL (no es un tar con
     * backup/versions.xml). Solo se leen las cabeceras del tar y versions.xml (a lo sumo 64 KiB). */
    public static function kind($sTar, &$sVersions = NULL)
    {
        $sVersions = NULL;
        $sError = NULL;
        $entries = be_tar_list($sTar, $sError);
        if ($entries === FALSE) return NULL;
        // exactamente un miembro backup/versions.xml, regular y de a lo sumo 64 KiB: tar -xO escribe todas las copias
        // de un miembro repetido, y la cota es por miembro
        $found = array();
        foreach ($entries as $e) if (be_tar_normalize($e['raw']) === 'backup/versions.xml') $found[] = $e;
        if (count($found) != 1 || $found[0]['type'] !== 'f' || $found[0]['size'] > 65536) return NULL;
        $out = NULL;
        if (be_run(array('tar', '-xOf', $sTar, '--no-wildcards', '--', 'backup/versions.xml'), $out) != 0) return NULL;
        $sVersions = implode("\n", (array)$out);
        $programs = self::programs($sVersions);
        if (is_null($programs)) return NULL;
        if (isset($programs['tlaniapbx'])) return 'tlania';
        if (isset($programs['issabelpbx']) && !isset($programs['freepbx']) && !isset($programs['elastix'])) return 'issabel';
        return 'other';
    }

    // los $st['size'] primeros bytes del archivo regular $sSrc (el de $st, comprobado por dispositivo e inodo) en $sDest
    private static function boundedCopy($sSrc, array $st, $sDest)
    {
        $fp = @fopen($sSrc, 'rb');
        if (!$fp) return FALSE;
        $f = fstat($fp);
        $old = umask(0077);
        $out = ($f['dev'] == $st['dev'] && $f['ino'] == $st['ino'] && ($f['mode'] & 0170000) == 0100000) ? @fopen($sDest, 'xb') : FALSE;
        umask($old);
        $n = $out ? stream_copy_to_stream($fp, $out, $st['size']) : FALSE;
        if ($out) fclose($out);
        fclose($fp);
        if ($n !== $st['size']) { @unlink($sDest); return FALSE; }
        return TRUE;
    }

    // versions.xml -> id => array(ver, rel), o NULL cuando no es legible (sin entidades externas ni red)
    public static function programs($sVersions)
    {
        if (!is_string($sVersions) || trim($sVersions) === '' || stripos($sVersions, '<!DOCTYPE') !== FALSE) return NULL;
        $doc = new DOMDocument();
        if (!@$doc->loadXML($sVersions, LIBXML_NONET)) return NULL;
        $r = array();
        foreach ($doc->getElementsByTagName('program') as $p) {
            $r[$p->getAttribute('id')] = array($p->getAttribute('ver'), $p->getAttribute('rel'));
        }
        return $r;
    }

    /* Convierte $sTar (ruta tal como se dio) en una exportación bajo el directorio de trabajo y devuelve su ruta.
     * $iLimit: bytes que puede ocupar la copia del tar. Lanza TlaniaImportRefused cuando el respaldo no se puede leer
     * con seguridad o no es de Issabel 5. */
    public function convert($sTar, $iLimit)
    {
        $st = @lstat($sTar);
        if ($st === FALSE || ($st['mode'] & 0170000) != 0100000) $this->refuse("$sTar is not a regular file");
        if ($st['size'] > $iLimit) $this->refuse('not enough free space under '.TlaniaImport::WORK_DIR.": the backup ($st[size] bytes) is larger than the free space allows");
        $copy = $this->work.'/issabel-backup.tar';
        // copia por el descriptor comprobado (el mismo archivo que lstat), de exactamente los bytes comprobados: un
        // cambio del archivo original después ya no cuenta, y uno que crece no llena el directorio de trabajo
        if (!self::boundedCopy($sTar, $st, $copy)) $this->refuse("cannot copy $sTar into the work directory");
        $sVersions = NULL;
        $kind = self::kind($copy, $sVersions);
        if ($kind === 'tlania') $this->refuse(basename($sTar).' is a Tlania backup: restore it in System > Backup/Restore');
        if (is_null($kind)) $this->refuse("$sTar is neither an export directory nor a tlania-export-*.tar.gpg file nor an Issabel 5 backup (issabelbackup-*.tar)");
        if ($kind !== 'issabel') $this->refuse(basename($sTar).' is not an Issabel 5 backup (no backup/versions.xml naming issabelpbx)');
        $programs = self::programs($sVersions);
        $pbx = $programs['issabelpbx'][0];
        $family = (version_compare(implode('.', array_slice(explode('.', $pbx), 0, 2)), '2.12', '>=')) ? 'el8' : 'el7';

        $outer = be_private_dir($this->work, 'backup');
        $members = be_safe_extract('backup', $copy, $outer, function ($n, $t) {
            return $n === 'backup' || ($t === 'f' && preg_match('#^backup/[A-Za-z0-9][A-Za-z0-9._-]*$#D', $n) === 1);
        });
        @unlink($copy);
        if ($members === FALSE) $this->refuse('the backup is not a valid archive or holds a member outside backup/ (see the message above)');
        $this->say('note: '.basename($sTar).' is an Issabel backup (issabelPBX '.$pbx.', family '.$family.'): converted into an export'
            .' in the work directory; what it holds and this system does not import is listed as a warning');

        $exp = $this->work.'/export';
        if (!@mkdir($exp, 0700)) $this->refuse("cannot create $exp");
        foreach (array('mariadb', 'sqlite', 'astdb', 'files') as $d) mkdir("$exp/$d", 0700);
        $dbs = array(); $sqlite = array(); $files = array(); $astdb = NULL; $skipped = array();
        $names = array();
        foreach ($members as $n => $info) if ($info['type'] === 'f') $names[] = substr($n, strlen('backup/'));
        sort($names, SORT_STRING);
        foreach ($names as $m) {
            $src = "$outer/backup/$m";
            if ($m === 'versions.xml') continue;
            if (isset(self::NOT_IMPORTED[$m])) {
                $this->warn('backup_member_not_imported', NULL, "backup/$m not imported: ".self::NOT_IMPORTED[$m]);
            } elseif ($m === 'mysql_mysql.tgz') {
                $this->warn('backup_member_not_imported', NULL, "backup/$m not imported: the mysql system database (accounts and grants of the source)");
            } elseif (preg_match('/^(mysqldb_[A-Za-z0-9_]+|[A-Za-z0-9_]+_mysql)\.tgz$/D', $m)) {
                foreach ($this->dumps($m, $src, "$exp/mariadb") as $d) $dbs[$d['name']] = $d;
            } elseif (isset(self::TREES[$m])) {
                $f = $this->tree($m, $src, self::TREES[$m][0], self::TREES[$m][1], "$exp/files", $family);
                if (!is_null($f)) $files[$f['item']] = $f;
            } elseif ($m === 'astdb.sqlite3') {
                $astdb = $this->astdb($src, $exp);
            } elseif ($m === 'sasldb2' && isset($this->map['mail-sasldb'])) {
                $f = $this->single($m, $src, 'mail-sasldb', "$exp/files", $family);
                if (!is_null($f)) $files[$f['item']] = $f;
            } elseif (preg_match('/^[A-Za-z0-9_][A-Za-z0-9_.@+-]*\.db$/D', $m)) {
                $q = $this->sqlite($m, $src, "$exp/sqlite", $skipped);
                if (!is_null($q)) $sqlite[$q['name']] = $q;
            } else {
                $this->warn('backup_member_not_imported', NULL, "backup/$m not imported: this version does not know this member of the backup");
            }
            @unlink($src);
        }
        be_remove_work_tree($outer);
        ksort($dbs, SORT_STRING); ksort($sqlite, SORT_STRING); ksort($files, SORT_STRING);
        // cobertura (manifest-v1 regla de cobertura): cada elemento copiar/informar que el respaldo no trae se omite
        foreach ($this->map as $i => $r) {
            if ($r['handler'] === 'regenerar' || isset($this->exported[$i]) || isset($skipped[$i])) continue;
            $skipped[$i] = 'absent';
        }
        $skip = array();
        foreach ($skipped as $i => $why) $skip[] = array('item' => $i, 'reason' => $why);
        $this->warn('issabel_backup', NULL, 'converted from the Issabel web backup '.basename($sTar).' (not written by tlania-export): the'
            .' items it does not hold are listed as skipped (absent), the row counts come from its dumps');
        $packages = array();
        $pkgName = array('issabelpbx' => 'issabelPBX');
        foreach ($programs as $id => $v) {
            if ($v[0] === '' || stripos($v[0], 'not installed') !== FALSE || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._+-]*$/D', $id)) continue;
            $packages[] = array('name' => isset($pkgName[$id]) ? $pkgName[$id] : $id, 'version' => $v[0].($v[1] === '' ? '' : '-'.$v[1]));
        }
        usort($packages, function ($a, $b) { return strcmp($a['name'], $b['name']) ?: strcmp($a['version'], $b['version']); });
        $mdb = NULL;
        foreach ($dbs as $d) if (!is_null($d['server'])) $mdb = $d['server'];
        $manifest = array(
            'format' => 1,
            'tool_version' => self::TOOL,
            'created_utc' => gmdate('Y-m-d\TH:i:s\Z', $st['mtime']),
            'source' => array('family' => $family, 'os_id' => 'issabel-backup', 'os_version' => '', 'arch' => '', 'names' => 'issabel'),
            'versions' => array('gui_package' => 'issabel-framework', 'gui' => NULL,
                'asterisk' => (isset($programs['asterisk']) && stripos($programs['asterisk'][0], 'not installed') === FALSE) ? $programs['asterisk'][0] : NULL,
                'mariadb' => $mdb, 'php' => NULL, 'cyrus' => NULL),
            'mariadb' => array('character_set_server' => 'utf8mb4', 'collation_server' => 'utf8mb4_general_ci', 'sql_mode' => '',
                'databases' => array()),
            'sqlite' => array_values($sqlite),
            'files' => array(),
            'astdb' => $astdb,
            'packages' => $packages,
            'warnings' => $this->warnings,
            'skipped' => $skip,
            'reports' => array(),
            'encrypted' => FALSE,
        );
        foreach ($dbs as $d) { unset($d['server']); $manifest['mariadb']['databases'][] = $d; }
        foreach ($files as $f) $manifest['files'][] = $f;
        $json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json === FALSE || file_put_contents("$exp/manifest.json", $json."\n") === FALSE) $this->refuse('cannot write the manifest of the converted backup');
        $this->sums($exp);
        return $exp;
    }

    // SHA256SUMS de cada archivo del directorio de la exportación (orden de bytes, como sha256sum de tlania-export)
    private function sums($exp)
    {
        $all = array();
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($exp, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) if ($f->isFile()) $all[] = substr($f->getPathname(), strlen($exp) + 1);
        sort($all, SORT_STRING);
        $s = '';
        foreach ($all as $r) $s .= hash_file('sha256', "$exp/$r")."  $r\n";
        if (file_put_contents("$exp/SHA256SUMS", $s) === FALSE) $this->refuse('cannot write SHA256SUMS of the converted backup');
    }

    private function stage($sTag, $sTgz, $allow)
    {
        $stage = be_private_dir($this->work, 'stage');
        $members = be_safe_extract($sTag, $sTgz, $stage, $allow);
        if ($members === FALSE) $this->refuse("$sTag: the archive was refused (see the message above)");
        return array($stage, $members);
    }

    // enlaces y otros miembros que be_safe_extract omite, contados de la lista del archivo
    private static function links($sTgz)
    {
        $sError = NULL;
        $n = 0; $first = NULL;
        foreach ((array)be_tar_list($sTgz, $sError) as $e) {
            if (!is_array($e) || $e['type'] === 'f' || $e['type'] === 'd') continue;
            $n++;
            if (is_null($first)) $first = $e['raw'];
        }
        return array($n, $first);
    }

    /* volcados de MariaDB de un .tgz (mysqldb_asterisk.tgz trae un directorio, <base>_mysql.tgz un solo archivo):
     * cada <base>.sql pasa a mariadb/<base>.sql con sus tablas y filas */
    private function dumps($m, $src, $dir)
    {
        list($stage, $members) = $this->stage("backup/$m", $src, function ($n, $t) {
            return ($t === 'd' && preg_match('#^[A-Za-z0-9_]+$#D', $n)) || ($t === 'f' && preg_match('#^([A-Za-z0-9_]+/)?[^/]+\.sql$#D', $n));
        });
        $r = array();
        foreach ($members as $n => $info) {
            if ($info['type'] !== 'f') continue;
            $db = basename($n, '.sql');
            if (in_array($db, explode(' ', self::SYSTEM_DBS), TRUE)) {
                $this->warn('backup_member_not_imported', NULL, "database $db of backup/$m not imported: a system database");
                continue;
            }
            if (!preg_match('/^[A-Za-z0-9_$][A-Za-z0-9_$.-]*$/D', $db) || isset($r[$db])) {
                $this->warn('unknown_database', NULL, "dump $n of backup/$m not imported: unusable database name");
                continue;
            }
            $sql = "$dir/$db.sql";
            if (file_exists($sql) || !rename("$stage/$n", $sql)) $this->refuse("backup/$m: database $db is in the backup twice or cannot be moved");
            chmod($sql, 0600);
            $scan = self::scanDump($sql);
            $item = isset($this->map["mariadb-$db"]) ? "mariadb-$db" : NULL;
            if (is_null($item)) $this->warn('unknown_database', NULL, "database $db has no path-map row: never imported");
            else $this->exported[$item] = TRUE;
            $tables = array(); $nontx = array(); $nonmb4 = array();
            $live = explode(' ', TLANIA_EXPORT_LIVE_TABLES);
            foreach ($scan['tables'] as $t => $x) {
                $tables[] = array('name' => (string)$t, 'engine' => $x['engine'], 'collation' => $x['collation'],
                    'rows' => isset($scan['rows'][$t]) ? $scan['rows'][$t] : 0, 'live' => in_array("$db.$t", $live, TRUE));
                if (!in_array($x['engine'], array('InnoDB', 'XtraDB', 'TokuDB', 'RocksDB', ''), TRUE)) $nontx[] = "$t ({$x['engine']})";
                if ($x['collation'] !== '' && strpos($x['collation'], 'utf8mb4') !== 0) $nonmb4[] = "$t ({$x['collation']})";
            }
            usort($tables, function ($a, $b) { return strcmp($a['name'], $b['name']); });
            if (count($nontx)) $this->warn('inconsistent_snapshot', $item, 'non-transactional tables dumped without a lock: '.implode(', ', $nontx));
            if (count($nonmb4)) $this->warn('non_utf8mb4', $item, 'tables not in utf8mb4: '.implode(', ', $nonmb4));
            list($cs, $co) = $scan['default'];
            $r[$db] = array('name' => $db, 'item' => $item, 'file' => "mariadb/$db.sql", 'sha256' => hash_file('sha256', $sql),
                'bytes' => filesize($sql), 'character_set' => $cs, 'collation' => $co, 'tables' => $tables, 'server' => $scan['server']);
        }
        be_remove_work_tree($stage);
        return $r;
    }

    /* Tablas (motor, intercalación) y filas de un volcado de mysqldump, sin ejecutar nada: CREATE TABLE (las tablas
     * temporales de las vistas no cuentan) y, por cada INSERT INTO `t` [(columnas)] VALUES (...),(...);, el número de
     * tuplas (las cadenas se saltan respetando las barras invertidas y las comillas dobladas). mysqldump escribe cada
     * INSERT en una línea (los saltos de línea de los datos van como \n). */
    public static function scanDump($sFile)
    {
        $h = fopen($sFile, 'rb');
        $tables = array(); $views = array(); $rows = array(); $server = NULL;
        $cur = NULL;
        $ins = NULL;                // tabla del INSERT que sigue en la línea siguiente (mariadb-dump 11 parte las tuplas)
        $depth = 0;
        $ident = '`((?:[^`]|``)+)`';
        while (($l = fgets($h)) !== FALSE) {
            if (!is_null($ins)) {
                $end = FALSE;
                $rows[$ins] += self::tuples($l, 0, $depth, $end);
                if ($end) $ins = NULL;
                continue;
            }
            if (strncmp($l, 'INSERT ', 7) == 0 || strncmp($l, 'REPLACE ', 8) == 0) {
                if (!preg_match('/^(?:INSERT(?: IGNORE)?|REPLACE) INTO '.$ident.'\s*/', $l, $m)) continue;
                $t = str_replace('``', '`', $m[1]);
                $i = strlen($m[0]);
                if (isset($l[$i]) && $l[$i] === '(') {          // lista de columnas: nombres entre comillas invertidas
                    $i++;
                    while ($i < strlen($l) && $l[$i] !== ')') {
                        if ($l[$i] === '`') { $j = $i + 1; while (($j = strpos($l, '`', $j)) !== FALSE && isset($l[$j + 1]) && $l[$j + 1] === '`') $j += 2; if ($j === FALSE) break; $i = $j + 1; }
                        else $i++;
                    }
                    $i++;
                }
                if (!preg_match('/\G\s*VALUES\s*/A', $l, $vm, 0, $i)) continue;
                $depth = 0; $end = FALSE;
                $rows[$t] = (isset($rows[$t]) ? $rows[$t] : 0) + self::tuples($l, $i + strlen($vm[0]), $depth, $end);
                if (!$end) $ins = $t;
                continue;
            }
            if (is_null($server) && preg_match('/^-- Server version\s+(\S+)/', $l, $m)) $server = $m[1];
            if (preg_match('/^-- Temporary (?:table|view) structure for view '.$ident.'/', $l, $m)) { $views[str_replace('``', '`', $m[1])] = TRUE; continue; }
            if (preg_match('/\bVIEW '.$ident.' AS\b/', $l, $m)) { $views[str_replace('``', '`', $m[1])] = TRUE; continue; }
            if (preg_match('/^(?:\/\*!\d+ )?CREATE TABLE (?:IF NOT EXISTS )?'.$ident.' \(/', $l, $m)) {
                $cur = str_replace('``', '`', $m[1]);
                $tables[$cur] = array('engine' => '', 'collation' => '', 'charset' => '');
                continue;
            }
            if (!is_null($cur) && preg_match('/^\)\s*(.*)$/', $l, $m)) {
                if (preg_match('/ENGINE=(\w+)/', $m[1], $e)) $tables[$cur]['engine'] = $e[1];
                if (preg_match('/CHARSET=(\w+)/', $m[1], $e)) $tables[$cur]['charset'] = $e[1];
                if (preg_match('/COLLATE=(\w+)/', $m[1], $e)) $tables[$cur]['collation'] = $e[1];
                elseif ($tables[$cur]['charset'] !== '') $tables[$cur]['collation'] = self::defaultCollation($tables[$cur]['charset']);
                $cur = NULL;
            }
        }
        fclose($h);
        foreach ($views as $v => $one) unset($tables[$v]);
        ksort($tables, SORT_STRING);
        // juego de caracteres de la base: el de la mayoría de sus tablas (el volcado sin --databases no trae CREATE DATABASE)
        $n = array();
        foreach ($tables as $t) if ($t['collation'] !== '') { $k = $t['charset']."\t".$t['collation']; $n[$k] = (isset($n[$k]) ? $n[$k] : 0) + 1; }
        arsort($n);
        $default = count($n) ? explode("\t", key($n)) : array('utf8mb4', 'utf8mb4_general_ci');
        if ($default[0] === '') $default[0] = strtok($default[1], '_');
        return array('tables' => $tables, 'rows' => $rows, 'server' => $server, 'default' => $default);
    }

    private static function defaultCollation($cs)
    {
        $d = array('utf8' => 'utf8_general_ci', 'utf8mb3' => 'utf8mb3_general_ci', 'utf8mb4' => 'utf8mb4_general_ci',
            'latin1' => 'latin1_swedish_ci', 'ascii' => 'ascii_general_ci', 'binary' => 'binary');
        return isset($d[$cs]) ? $d[$cs] : '';
    }

    /* tuplas de nivel superior de la lista VALUES de la línea $l desde la posición $i; $depth lleva la profundidad de
     * paréntesis entre líneas y $end queda en TRUE al llegar al ';' que cierra la sentencia (fuera de cadenas) */
    public static function tuples($l, $i, &$depth, &$end)
    {
        $n = 0; $len = strlen($l); $end = FALSE;
        while ($i < $len) {
            $j = $i + strcspn($l, "()'\";", $i);
            if ($j >= $len) break;
            $c = $l[$j];
            if ($c === '(') { if ($depth == 0) $n++; $depth++; $i = $j + 1; continue; }
            if ($c === ')') { $depth--; $i = $j + 1; continue; }
            if ($c === ';') { if ($depth == 0) { $end = TRUE; return $n; } $i = $j + 1; continue; }
            $k = $j + 1;
            while (TRUE) {
                $k += strcspn($l, $c.'\\', $k);
                if ($k >= $len) return $n;
                if ($l[$k] === '\\') { $k += 2; continue; }
                if ($k + 1 < $len && $l[$k + 1] === $c) { $k += 2; continue; }
                break;
            }
            $i = $k + 1;
        }
        return $n;
    }

    /* Un árbol .tgz (directorio superior $top) reempaquetado como files/<elemento>.tar con los nombres relativos al
     * directorio de origen (como tlania-export). De /etc/asterisk solo van los archivos del nivel superior (el paso
     * files instala solo los archivos de datos del administrador). */
    private function tree($m, $src, $top, $item, $dir, $family)
    {
        if (!isset($this->map[$item])) { $this->warn('backup_member_not_imported', NULL, "backup/$m not imported: no path-map row $item"); return NULL; }
        list($nLinks, $first) = self::links($src);
        list($stage, $members) = $this->stage("backup/$m", $src, function ($n, $t) use ($top) {
            return $n === $top || strpos($n, "$top/") === 0;
        });
        $list = array(); $left = 0;
        foreach ($members as $n => $info) {
            if ($n === $top) continue;
            $rel = substr($n, strlen($top) + 1);
            if ($item === 'asterisk-etc-custom' && ($info['type'] !== 'f' || strpos($rel, '/') !== FALSE)) { $left++; continue; }
            $list[] = $rel;
        }
        sort($list, SORT_STRING);
        if ($nLinks > 0) $this->warn('special_file_skipped', $item, ($nLinks == 1 ? '1 member that is not a regular file or a directory left out'
            : "$nLinks members that are not regular files or directories left out").', the first: '.$first);
        if ($left > 0) $this->warn('special_file_skipped', $item, "$left entries below /etc/asterisk (subdirectories and their files) left out: only the top-level files are data files of the administrator");
        $f = $this->pack($item, is_dir("$stage/$top") ? "$stage/$top" : $stage, $list, $dir, $family);
        be_remove_work_tree($stage);
        return $f;
    }

    // un solo archivo del respaldo (sasldb2) como files/<elemento>.tar con el nombre base de su ruta de origen
    private function single($m, $src, $item, $dir, $family)
    {
        $base = basename($this->map[$item]['src'][$family]);
        $stage = be_private_dir($this->work, 'stage');
        if (!rename($src, "$stage/$base")) $this->refuse("cannot stage backup/$m");
        $f = $this->pack($item, $stage, array($base), $dir, $family);
        be_remove_work_tree($stage);
        return $f;
    }

    private function pack($item, $sFrom, array $list, $dir, $family)
    {
        $sList = $this->work.'/pack.list';
        file_put_contents($sList, count($list) ? implode("\0", $list)."\0" : '');
        $tar = "$dir/$item.tar";
        $out = NULL;
        $rc = be_run(array('tar', '--format=posix', '--pax-option=delete=atime,delete=ctime', '--owner=0', '--group=0', '--numeric-owner',
            '--no-recursion', '--null', '--verbatim-files-from', '-C', $sFrom, '-T', $sList, '-cf', $tar), $out);
        @unlink($sList);
        if ($rc != 0) $this->refuse("cannot archive the item $item of the backup");
        $sError = NULL;
        $entries = be_tar_list($tar, $sError);
        if ($entries === FALSE) $this->refuse("cannot read back the archive of $item: $sError");
        $bytes = 0;
        foreach ($entries as $e) if ($e['type'] === 'f') $bytes += $e['size'];
        chmod($tar, 0600);
        $this->exported[$item] = TRUE;
        return array('item' => $item, 'source_path' => $this->map[$item]['src'][$family], 'file' => "files/$item.tar",
            'sha256' => hash_file('sha256', $tar), 'bytes' => filesize($tar), 'entries' => count($entries), 'content_bytes' => $bytes);
    }

    // abre un archivo SQLite del respaldo solo para leer; NULL con $sErr cuando no es una base íntegra
    private static function sqliteInfo($sFile, &$sErr)
    {
        $sErr = NULL;
        try {
            $c = new PDO('sqlite:'.$sFile, NULL, NULL, array(PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY));
            $c->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $c->exec('PRAGMA trusted_schema = OFF');
            $ok = $c->query('PRAGMA integrity_check')->fetchColumn();
            if ($ok !== 'ok') { $sErr = 'integrity check: '.substr((string)$ok, 0, 200); return NULL; }
            $t = array();
            foreach ($c->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")
                ->fetchAll(PDO::FETCH_COLUMN) as $n) {
                $t[] = array('name' => $n, 'rows' => (int)$c->query('SELECT COUNT(*) FROM "'.str_replace('"', '""', $n).'"')->fetchColumn());
            }
            usort($t, function ($a, $b) { return strcmp($a['name'], $b['name']); });
            return $t;
        } catch (PDOException $e) {
            $sErr = $e->getMessage();
            return NULL;
        }
    }

    private function sqlite($m, $src, $dir, array &$skipped)
    {
        $item = isset($this->map['sqlite-'.substr($m, 0, -3)]) ? 'sqlite-'.substr($m, 0, -3) : NULL;
        if (!is_null($item) && $this->map[$item]['handler'] === 'regenerar') { $skipped[$item] = 'not-applicable'; return NULL; }
        $err = NULL;
        $tables = self::sqliteInfo($src, $err);
        if (is_null($tables)) {
            $this->warn('backup_member_not_imported', $item, "backup/$m not imported: not a readable SQLite database ($err)");
            if (!is_null($item)) $skipped[$item] = 'absent';
            return NULL;
        }
        if (!rename($src, "$dir/$m")) $this->refuse("cannot stage backup/$m");
        chmod("$dir/$m", 0600);
        if (is_null($item)) $this->warn('unknown_sqlite', NULL, "SQLite database $m has no path-map row: never installed");
        else $this->exported[$item] = TRUE;
        return array('name' => $m, 'item' => $item, 'file' => "sqlite/$m", 'sha256' => hash_file('sha256', "$dir/$m"),
            'bytes' => filesize("$dir/$m"), 'integrity' => 'ok', 'tables' => $tables);
    }

    private function astdb($src, $exp)
    {
        $err = NULL;
        $tables = self::sqliteInfo($src, $err);
        $keys = NULL;
        if (!is_null($tables)) foreach ($tables as $t) if ($t['name'] === 'astdb') $keys = $t['rows'];
        if (is_null($keys)) {
            $this->warn('backup_member_not_imported', 'astdb', 'backup/astdb.sqlite3 not imported: not a readable astdb ('.(is_null($err) ? 'no astdb table' : $err).')');
            return NULL;
        }
        $f = "$exp/astdb/astdb.sqlite3";
        if (!rename($src, $f)) $this->refuse('cannot stage backup/astdb.sqlite3');
        chmod($f, 0600);
        $this->exported['astdb'] = TRUE;
        return array('item' => 'astdb', 'format' => 'sqlite', 'file' => 'astdb/astdb.sqlite3', 'sha256' => hash_file('sha256', $f),
            'bytes' => filesize($f), 'keys' => $keys);
    }
}
