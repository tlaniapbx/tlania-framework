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
 * Exportaciones hostiles contra tlania-import (los casos del tests/restore_safety_test.php de tlania-system
 * aplicados a una exportación, que es entrada no confiable procesada como root).
 *
 * Cada caso construye una exportación pequeña válida salvo por un defecto plantado, y luego comprueba que
 * (1) el validador compartido (additionals/usr/share/tlania/import/export-validator.php con
 * be_tar_list de backupengine) nombra el defecto, y (2) tlania-import, en una raíz falsa, la rechaza
 * con salida 1 tanto con --dry-run como en una ejecución real, no escribe estado, y no crea nada
 * fuera de los registros propios de la raíz falsa. Una exportación de control sin defecto valida.
 *
 * Ejecutar: php tests/restore_safety_test.php
 * Requiere los clones hermanos ../tlania-system (backupengine) y ../tlania-config_helpers
 * (capa de plataforma), o TLANIA_BACKUPENGINE / TLANIA_PLATFORM_CLASS / TLANIA_PLATFORM_FILE.
 * Sin root, sin red, sin MariaDB (todo rechazo ocurre antes de abrir la base de datos).
 * Imprime PASS/FAIL por comprobación y termina con 1 cuando una falla. Temporal: un directorio privado bajo el
 * directorio temporal del sistema, que se elimina al final.
 */
error_reporting(E_ALL);
ini_set('display_errors', 'stderr');

$REPO = dirname(__DIR__);
$WS = dirname($REPO);
$ENGINE = getenv('TLANIA_BACKUPENGINE') ?: "$WS/tlania-system/setup/usr/share/tlania/privileged/backupengine";
$PCLASS = getenv('TLANIA_PLATFORM_CLASS') ?: "$WS/tlania-config_helpers/platform/TlaniaPlatform.class.php";
$PFILE = getenv('TLANIA_PLATFORM_FILE') ?: "$WS/tlania-config_helpers/platform/platform.d/debian13.conf";
$TOOL = "$REPO/additionals/usr/bin/tlania-import";
$IMPDIR = "$REPO/additionals/usr/share/tlania/import";
$failures = 0;

function check($ok, $label)
{
    global $failures;
    print ($ok ? 'PASS' : 'FAIL').": $label\n";
    if (!$ok) $failures++;
}

if (posix_geteuid() == 0) { print "SKIP: run as a plain user (the fake root is ignored as root)\n"; exit(0); }
foreach (array($ENGINE, $PCLASS, $PFILE) as $f) {
    if (!is_file($f)) { print "FAIL: $f not found (sibling checkout)\n"; exit(1); }
}
if (!is_file($TOOL) || !is_file("$IMPDIR/export-validator.php")) { print "FAIL: tlania-import is not in this repository\n"; exit(1); }

if (!function_exists('error_exit')) { function error_exit($s, $c = 1) { throw new Exception($s); } }
define('TLANIA_HELPER_NO_MAIN', TRUE);
ob_start();
require_once $ENGINE;
ob_end_clean();
require_once "$IMPDIR/export-validator.php";
$MAP = tlania_path_map_read("$IMPDIR/path-map.tsv");
check(is_array($MAP) && isset($MAP['asterisk-voicemail']), 'the installed path map is readable');

/* ---- escritor de tar mínimo que puede producir archivos hostiles (como la prueba de tlania-system) ---- */
function tar_header($sName, $sType, $iSize, $iMode, $sLink = '')
{
    $h = str_pad($sName, 100, "\0").sprintf("%07o\0", $iMode).sprintf("%07o\0", 0).sprintf("%07o\0", 0)
        .sprintf("%011o\0", $iSize).sprintf("%011o\0", 1700000000).'        '.$sType.str_pad($sLink, 100, "\0")
        ."ustar\0".'00'.str_repeat("\0", 64).sprintf("%07o\0", 0).sprintf("%07o\0", 0).str_repeat("\0", 155);
    $h = str_pad($h, 512, "\0");
    $iSum = 0;
    for ($i = 0; $i < 512; $i++) $iSum += ord($h[$i]);
    return substr_replace($h, sprintf("%06o\0 ", $iSum), 148, 8);
}
function tar_pad($s) { return $s.str_repeat("\0", (512 - strlen($s) % 512) % 512); }
// entradas: array(nombre, tipo f|d|l|h|c|p|x(pax GNU.sparse), datos, enlace)
function tar_build(array $entries)
{
    $map = array('f' => '0', 'd' => '5', 'l' => '2', 'h' => '1', 'c' => '3', 'p' => '6');
    $s = '';
    foreach ($entries as $e) {
        $sName = $e[0]; $sType = $e[1];
        $sData = isset($e[2]) ? $e[2] : '';
        $sLink = isset($e[3]) ? $e[3] : '';
        if ($sType === 'x') {
            $rec = "GNU.sparse.major=1\n";
            $rec = (strlen($rec) + 3).' '.$rec;
            $s .= tar_header('pax', 'x', strlen($rec), 0644).tar_pad($rec);
            $sType = 'f';
        }
        $iSize = ($sType == 'f') ? strlen($sData) : 0;
        $s .= tar_header($sName, $map[$sType], $iSize, ($sType == 'd') ? 0755 : 0644, $sLink);
        if ($iSize > 0) $s .= tar_pad($sData);
    }
    return str_pad($s.str_repeat("\0", 1024), (int)ceil((strlen($s) + 1024) / 10240) * 10240, "\0");
}

/* ---- una exportación mínima de formato 1: un tar de buzón de voz, todos los demás elementos "absent" ---- */
function make_export($sDir, array $entries, $mutate = NULL)
{
    global $MAP;
    @mkdir("$sDir/files", 0700, TRUE);
    file_put_contents("$sDir/files/asterisk-voicemail.tar", tar_build($entries));
    $n = 0; $bytes = 0;
    foreach ($entries as $e) { if (in_array($e[1], array('f', 'd', 'x'), TRUE)) $n++; if ($e[1] === 'f' || $e[1] === 'x') $bytes += strlen(isset($e[2]) ? $e[2] : ''); }
    $m = array(
        'format' => 1, 'tool_version' => '5.0.0.30', 'created_utc' => '2026-11-22T10:00:00Z',
        'source' => array('family' => 'el10-issabel', 'os_id' => 'almalinux', 'os_version' => '10.1', 'arch' => 'x86_64', 'names' => 'issabel'),
        'versions' => array('gui_package' => 'issabel-framework', 'gui' => NULL, 'asterisk' => NULL, 'mariadb' => NULL, 'php' => NULL, 'cyrus' => NULL),
        'mariadb' => array('character_set_server' => 'utf8mb4', 'collation_server' => 'utf8mb4_uca1400_ai_ci', 'sql_mode' => '', 'databases' => array()),
        'sqlite' => array(),
        'files' => array(array('item' => 'asterisk-voicemail', 'source_path' => '/var/spool/asterisk/voicemail',
            'file' => 'files/asterisk-voicemail.tar', 'sha256' => hash_file('sha256', "$sDir/files/asterisk-voicemail.tar"),
            'bytes' => filesize("$sDir/files/asterisk-voicemail.tar"), 'entries' => $n, 'content_bytes' => $bytes)),
        'astdb' => NULL, 'packages' => array(), 'warnings' => array(), 'skipped' => array(), 'reports' => array(), 'encrypted' => FALSE,
    );
    foreach ($MAP as $i => $r) {
        if ($r['handler'] !== 'regenerar' && $i !== 'asterisk-voicemail') $m['skipped'][] = array('item' => $i, 'reason' => 'absent');
    }
    if (!is_null($mutate)) $mutate($m, $sDir);
    file_put_contents("$sDir/manifest.json", json_encode($m, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
    $files = array();
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sDir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) { if (!$f->isLink() && $f->isFile()) $files[] = substr($f->getPathname(), strlen($sDir) + 1); }
    sort($files, SORT_STRING);
    $sums = '';
    foreach ($files as $r) if ($r !== 'SHA256SUMS') $sums .= hash_file('sha256', "$sDir/$r")."  $r\n";
    file_put_contents("$sDir/SHA256SUMS", $sums);
}

function rm_tree($d)
{
    if (is_link($d) || is_file($d)) { unlink($d); return; }
    if (!is_dir($d)) return;
    @chmod($d, 0700);
    foreach (scandir($d) as $e) if ($e !== '.' && $e !== '..') rm_tree("$d/$e");
    rmdir($d);
}
function tree($d)
{
    $o = array();
    if (!is_dir($d)) return $o;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($it as $f) $o[] = substr($f->getPathname(), strlen($d));
    sort($o);
    return $o;
}

$SCRATCH = sys_get_temp_dir().'/tlania-import-safety.'.bin2hex(random_bytes(6));
mkdir($SCRATCH, 0700);
$ROOT = "$SCRATCH/root";
foreach (array('var/www/db', 'var/spool/asterisk/voicemail', 'var/tmp', 'var/lib/tlania', 'etc/asterisk') as $d) mkdir("$ROOT/$d", 0755, TRUE);
file_put_contents("$ROOT/etc/tlania.conf", "mysqlrootpwd=x\n");
$env = array_merge(getenv(), array('TLANIA_IMPORT_ROOT' => $ROOT, 'TLANIA_IMPORT_BACKUPENGINE' => $ENGINE,
    'TLANIA_IMPORT_PLATFORM_CLASS' => $PCLASS, 'TLANIA_IMPORT_PLATFORM_FILE' => $PFILE,
    'TLANIA_IMPORT_DB_SOCKET' => "$SCRATCH/no-such.sock"));

function import_run(array $args)
{
    global $TOOL, $env;
    $pipes = NULL;
    $p = proc_open(array_merge(array(PHP_BINARY, $TOOL), $args), array(0 => array('file', '/dev/null', 'r'),
        1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes, NULL, $env);
    $out = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    return array(proc_close($p), $out);
}

// una mutación que agrega un volcado de base de datos (sin elemento) con este texto SQL
function with_dump($sName, $sSql, $iCopies = 1)
{
    return function (&$m, $d) use ($sName, $sSql, $iCopies) {
        @mkdir("$d/mariadb", 0700);
        file_put_contents("$d/mariadb/$sName.sql", $sSql);
        for ($i = 0; $i < $iCopies; $i++) $m['mariadb']['databases'][] = array('name' => $sName, 'item' => NULL, 'file' => "mariadb/$sName.sql",
            'sha256' => hash_file('sha256', "$d/mariadb/$sName.sql"), 'bytes' => filesize("$d/mariadb/$sName.sql"),
            'character_set' => 'utf8mb4', 'collation' => 'utf8mb4_general_ci',
            'tables' => array(array('name' => 't', 'engine' => 'InnoDB', 'collation' => 'utf8mb4_general_ci', 'rows' => 0, 'live' => FALSE)));
    };
}
$cleanDump = "-- MariaDB dump\nCREATE TABLE `t` (`infile` text);\nINSERT INTO `t` VALUES ('LOAD DATA LOCAL INFILE \\'/etc/shadow\\'');\n/* load data local infile */\n";

// nombre => array(entradas de tar, mutación del manifiesto o directorio, o NULL, hallazgo esperado del validador)
$ok = array(array('default', 'd'), array('default/100', 'd'), array('default/100/msg0000.txt', 'f', "synthetic\n"));
// packages[] de la exportación: pares (nombre, versión) en el orden dado
function with_packages(array $pairs)
{
    return function (&$m, $d) use ($pairs) {
        foreach ($pairs as $p) $m['packages'][] = array('name' => $p[0], 'version' => $p[1]);
    };
}

// source.family de la exportación, con el source_path del buzón de voz de esa familia en path-map.tsv
function with_family($sFamily)
{
    return function (&$m, $d) use ($sFamily) {
        global $MAP;
        $m['source']['family'] = $sFamily;
        $m['files'][0]['source_path'] = $MAP['asterisk-voicemail']['src'][$sFamily];
    };
}

$cases = array(
    'absolute member' => array(array_merge($ok, array(array('/etc/cron.d/evil', 'f', "x\n"))), NULL, 'unsafe member name "\/etc\/cron.d\/evil"'),
    'member climbing with ..' => array(array_merge($ok, array(array('../../../etc/evil', 'f', "x\n"))), NULL, 'unsafe member name "..\/..\/..\/etc\/evil"'),
    'member with .. inside' => array(array_merge($ok, array(array('default/../../evil', 'f', "x\n"))), NULL, 'unsafe member name'),
    'symbolic link member' => array(array_merge($ok, array(array('default/100/link', 'l', '', '/etc/shadow'))), NULL, 'is a symbolic link'),
    'hard link member' => array(array_merge($ok, array(array('default/100/hard', 'h', '', '/etc/shadow'))), NULL, 'is a hard link'),
    'device member' => array(array_merge($ok, array(array('default/100/dev', 'c'))), NULL, 'device or fifo member'),
    'fifo member' => array(array_merge($ok, array(array('default/100/fifo', 'p'))), NULL, 'device or fifo member'),
    'GNU sparse pax header' => array(array_merge($ok, array(array('default/100/sparse', 'x', "abc"))), NULL, 'unsupported extended header'),
    'duplicate member' => array(array_merge($ok, array(array('default/100/msg0000.txt', 'f', "again\n"))), NULL, 'duplicate member'),
    'entries differ from the manifest' => array($ok, function (&$m, $d) { $m['files'][0]['entries'] = 7; }, 'has 3 members, manifest says 7'),
    'manifest file path outside files/' => array($ok, function (&$m, $d) { $m['files'][0]['file'] = 'files/../../etc/x.tar'; }, 'files asterisk-voicemail: file'),
    'regenerar item bringing a file' => array($ok, function (&$m, $d) {
        $m['files'][] = array('item' => 'tlania-conf', 'source_path' => '/etc/issabel.conf', 'file' => 'files/tlania-conf.tar',
            'sha256' => str_repeat('0', 64), 'bytes' => 0, 'entries' => 0, 'content_bytes' => 0); }, 'files: item tlania-conf has handler regenerar'),
    'unknown item' => array($ok, function (&$m, $d) { $m['skipped'][] = array('item' => 'etc-shadow', 'reason' => 'absent'); }, 'skipped item etc-shadow'),
    'source path not the path-map one' => array($ok, function (&$m, $d) { $m['files'][0]['source_path'] = '/etc'; }, 'source_path'),
    'symbolic link in the export' => array($ok, function (&$m, $d) { symlink('/etc/passwd', "$d/report-link.txt"); }, 'not a regular file or directory'),
    'format 2' => array($ok, function (&$m, $d) { $m['format'] = 2; }, 'format is not 1'),
    'manifest sha256 differs' => array($ok, function (&$m, $d) { $m['files'][0]['sha256'] = str_repeat('a', 64); }, 'manifest sha256 differs from SHA256SUMS'),
    // el cliente nunca debe leer un archivo del equipo que importa (LOAD DATA/XML ... INFILE)
    'LOAD DATA LOCAL INFILE in a dump' => array($ok, with_dump('evil', "CREATE TABLE t (a text);\nLOAD DATA LOCAL INFILE '/etc/shadow' INTO TABLE t;\n"), 'mariadb/evil.sql line 2: INFILE'),
    'load data local infile, lower case' => array($ok, with_dump('evil', "load data local infile '/etc/shadow' into table t;\n"), 'mariadb/evil.sql line 1: INFILE'),
    'LOCAL and INFILE split by a comment and lines' => array($ok, with_dump('evil', "SELECT 1;\nLOAD DATA LOCAL/* x */\n -- y\n\tINFILE '/etc/shadow' INTO TABLE t;\n"), 'mariadb/evil.sql line 4: INFILE'),
    'INFILE inside an executable comment' => array($ok, with_dump('evil', "/*!50000 LOAD DATA LOCAL INFILE '/etc/shadow' INTO TABLE t */;\n"), 'mariadb/evil.sql line 1: INFILE'),
    'LOAD XML LOCAL INFILE' => array($ok, with_dump('evil', "LOAD XML LOCAL INFILE '/etc/passwd' INTO TABLE t;\n"), 'INFILE'),
    // una entrada por nombre
    'duplicate database in the manifest' => array($ok, with_dump('dup', "SELECT 1;\n", 2), 'mariadb.databases has a duplicate name: "dup"'),
    'duplicate sqlite file in the manifest' => array($ok, function (&$m, $d) {
        @mkdir("$d/sqlite", 0700); file_put_contents("$d/sqlite/x.db", '');
        for ($i = 0; $i < 2; $i++) $m['sqlite'][] = array('name' => 'x.db', 'item' => NULL, 'file' => 'sqlite/x.db', 'sha256' => hash_file('sha256', "$d/sqlite/x.db"),
            'bytes' => 0, 'integrity' => 'ok', 'tables' => array(array('name' => 't', 'rows' => 0))); }, 'sqlite has a duplicate name: "x.db"'),
    // packages (F-027): el mismo nombre con la misma versión se rechaza; la lista sigue ordenada por nombre
    'duplicate package name and version' => array($ok, with_packages(array(array('kernel', '4.18.0-553.el8_10'), array('kernel', '4.18.0-553.el8_10'))),
        'packages has a duplicate name and version: "kernel 4.18.0-553.el8_10"'),
    // R-27: esta versión solo importa desde Issabel 5 (el8); una exportación de Issabel 4 (el7) se rechaza
    'Issabel 4 (el7) export' => array($ok, with_family('el7'),
        'unsupported source: Issabel 4 (el7) exports are not supported; this version imports from Issabel 5 (el8)'),
    'packages not sorted by name' => array($ok, with_packages(array(array('kernel', '4.18.0-553.el8_10'), array('asterisk', '18.19.0'))), 'packages not sorted by name'),
);

// control: la misma exportación sin defecto valida
$d = "$SCRATCH/control";
make_export($d, $ok);
$v = tlania_export_validate($d, $MAP, 'be_tar_list');
check(count($v['errors']) == 0, 'control export validates'.(count($v['errors']) ? ': '.implode('; ', $v['errors']) : ''));
list($rc, $out) = import_run(array('--dry-run', $d));
check(strpos($out, 'not valid') === FALSE, 'control export passes the export check of tlania-import');
// INFILE solo como dato (cadena, nombre entre comillas invertidas, comentario) no es motivo para rechazar un volcado
$d = "$SCRATCH/control-infile-data";
make_export($d, $ok, with_dump('data', $cleanDump));
$v = tlania_export_validate($d, $MAP, 'be_tar_list');
check(count($v['errors']) == 0, 'a dump with INFILE only in a string, a quoted name and a comment validates'.(count($v['errors']) ? ': '.implode('; ', $v['errors']) : ''));
// R-27: una exportación de Issabel 5 (el8) sigue siendo válida
$d = "$SCRATCH/control-el8";
make_export($d, $ok, with_family('el8'));
$v = tlania_export_validate($d, $MAP, 'be_tar_list');
check(count($v['errors']) == 0, 'an Issabel 5 (el8) export validates'.(count($v['errors']) ? ': '.implode('; ', $v['errors']) : ''));
$d = "$SCRATCH/el7";
make_export($d, $ok, with_family('el7'));
list($rc, $out) = import_run(array('--dry-run', $d));
check($rc == 1 && strpos($out, 'unsupported source: Issabel 4 (el7) exports are not supported') !== FALSE, "tlania-import names the unsupported Issabel 4 (el7) source (rc=$rc)");
// F-027: en EL hay varios kernel instalados a la vez; el mismo nombre con otra versión valida
$d = "$SCRATCH/control-installonly";
make_export($d, $ok, with_packages(array(array('asterisk', '18.19.0'), array('kernel', '4.18.0-513.el8_9'), array('kernel', '4.18.0-553.el8_10'),
    array('kernel-core', '4.18.0-513.el8_9'), array('kernel-core', '4.18.0-553.el8_10'))));
$v = tlania_export_validate($d, $MAP, 'be_tar_list');
check(count($v['errors']) == 0, 'F-027: two kernel packages with different versions validate'.(count($v['errors']) ? ': '.implode('; ', $v['errors']) : ''));
list($rc, $out) = import_run(array('--dry-run', $d));
check(strpos($out, 'not valid') === FALSE, 'F-027: an export with two kernel versions passes the export check of tlania-import');

$before = tree($ROOT);
$i = 0;
foreach ($cases as $name => $c) {
    $d = "$SCRATCH/case".($i++);
    make_export($d, $c[0], $c[1]);
    $v = tlania_export_validate($d, $MAP, 'be_tar_list');
    $hit = FALSE;
    foreach ($v['errors'] as $e) if (strpos($e, $c[2]) !== FALSE) $hit = TRUE;
    check($hit, "$name: the validator names it".($hit ? '' : ' (got: '.implode('; ', array_slice($v['errors'], 0, 3)).')'));
    list($rc, $out) = import_run(array('--dry-run', $d));
    check($rc == 1 && strpos($out, 'refused') !== FALSE, "$name: tlania-import --dry-run refuses it, exit 1 (rc=$rc)");
    list($rc, $out) = import_run(array($d));
    check($rc == 1 && !file_exists("$ROOT/var/lib/tlania/import/state"), "$name: a real run refuses it, exit 1, no state (rc=$rc)");
}
$after = array_values(array_filter(tree($ROOT), function ($p) { return strpos($p, '/var/tmp/tlania-import') !== 0 && strpos($p, '/var/log') !== 0; }));
check($after === $before, 'nothing was written in the fake root by any refused export (outside the import\'s own work and log directories)');
check(!file_exists('/etc/cron.d/evil') && !file_exists("$SCRATCH/etc/evil") && !file_exists(dirname($SCRATCH).'/etc/evil'), 'no planted file outside the target');
$leftover = is_dir("$ROOT/var/tmp/tlania-import") ? tree("$ROOT/var/tmp/tlania-import") : array();
check(count($leftover) == 0, 'no staging left under /var/tmp/tlania-import');

if ($failures == 0) rm_tree($SCRATCH); else print "scratch kept: $SCRATCH\n";
print $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
