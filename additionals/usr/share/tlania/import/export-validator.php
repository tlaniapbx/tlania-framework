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
 * Validador de un directorio de tlania-export (formato 1, docs/migration/manifest-v1.md de tlania-distro).
 *
 * Compartido por tlania-import (las reglas de coherencia 1-5 de manifest-v1 sección 3, comprobadas antes de cualquier
 * paso) y por tests/tlania_export_test.sh --validate. Una exportación es entrada no confiable: nada aquí
 * extrae ni ejecuta nada; los archivos solo se resumen con hash y los encabezados de tar solo se listan.
 *
 *   tlania_path_map_read($tsv)                 -> item_id => fila (todas las columnas de path-map.tsv)
 *   tlania_export_validate($dir, $map, $tarList) -> array('errors' => [...], 'manifest' => array|NULL,
 *                                                         'files' => elemento => array(entradas, content_bytes))
 * $tarList es callable($path, &$error) que devuelve una lista de array('raw', 'type' f|d|l|h, 'mode',
 * 'size') o FALSE (be_tar_list de backupengine, el analizador de be_safe_extract).
 *
 * PHP 7.4 a 8.5, sin más extensiones que json y hash.
 */

define('TLANIA_EXPORT_FORMAT', 1);
define('TLANIA_EXPORT_FAMILIES', 'el7 el8 el10-issabel el10-tlania');
define('TLANIA_EXPORT_LIVE_TABLES', 'asteriskcdrdb.cdr asteriskcdrdb.cel asterisk.queue_log');

// path-map.tsv -> item_id => array(item_id, src (el7, el8, el10-issabel, el10-tlania), debian_path,
// layer_key, owner_group, mode, handler); FALSE cuando el archivo es ilegible o está mal formado
function tlania_path_map_read($sTsv)
{
    $lines = @file($sTsv, FILE_IGNORE_NEW_LINES);
    if ($lines === FALSE || count($lines) < 2) return FALSE;
    $head = explode("\t", $lines[0]);
    $want = array('item_id', 'src_el7', 'src_el8', 'src_el10_issabel', 'src_el10_tlania', 'debian_path',
        'layer_key', 'owner_group', 'mode', 'handler', 'evidence');
    if ($head !== $want) return FALSE;
    $map = array();
    foreach (array_slice($lines, 1) as $l) {
        if ($l === '') continue;
        $c = explode("\t", $l);
        if (count($c) != 11 || isset($map[$c[0]])) return FALSE;
        if (!in_array($c[9], array('copiar', 'regenerar', 'informar'), TRUE)) return FALSE;
        $map[$c[0]] = array(
            'item' => $c[0],
            'src' => array('el7' => $c[1], 'el8' => $c[2], 'el10-issabel' => $c[3], 'el10-tlania' => $c[4]),
            'debian_path' => $c[5], 'layer_key' => $c[6], 'owner_group' => $c[7], 'mode' => $c[8],
            'handler' => $c[9],
        );
    }
    return $map;
}

// TRUE para una ruta relativa formada por componentes simples (sin '', '.', '..', NUL, sin '/' inicial)
function tlania_export_relpath_ok($s)
{
    if (!is_string($s) || $s === '' || strlen($s) > 4096 || $s[0] == '/' || strpos($s, "\0") !== FALSE) return FALSE;
    foreach (explode('/', $s) as $p) if ($p === '' || $p === '.' || $p === '..') return FALSE;
    return TRUE;
}

/* Primer comando del cliente mysql de un volcado, como "line N starts with the client command X",
 * o NULL. El cliente ejecuta sus comandos (\! system, \. source, tee, pager, connect, edit) desde
 * el volcado que lee; mysqldump nunca escribe uno: un comando con barra invertida al inicio de una línea, o uno
 * con nombre al inicio de una sentencia, rechaza la exportación. tlania-import también carga con
 * --sandbox, que se interrumpe ante un comando en cualquier parte de una línea. Se lee en trozos de 64 KiB (una línea de volcado
 * puede tener cualquier longitud). */
function tlania_export_dump_client_command($sFile)
{
    $h = @fopen($sFile, 'rb');
    if ($h === FALSE) return 'unreadable';
    $iLine = 1;
    $bLineStart = TRUE;
    $bStatementStart = TRUE;     // la línea de código anterior terminó una sentencia (o esta es la línea 1)
    $sFound = NULL;
    while (is_null($sFound) && ($s = fgets($h, 65536)) !== FALSE) {
        $bEnd = (substr($s, -1) === "\n");
        if ($bLineStart) {
            $t = ltrim($s, " \t");
            if ($t !== '' && $t[0] === '\\') {
                $sFound = "line $iLine starts with the client command ".json_encode(substr($t, 0, 2));
            } elseif ($bStatementStart
                && preg_match('/^(system|source|tee|pager|edit|connect)(\s|;|$)/i', $t, $m)) {
                $sFound = "line $iLine starts with the client command ".json_encode($m[1]);
            }
            $code = rtrim($t);
            if ($code !== '' && strncmp($code, '--', 2) != 0 && $code[0] !== '#') $bStatementStart = FALSE;
        }
        $code = rtrim($s);
        if ($bEnd && $code !== '' && substr($code, -1) === ';') $bStatementStart = TRUE;
        $bLineStart = $bEnd;
        if ($bEnd) $iLine++;
    }
    fclose($h);
    return $sFound;
}

/* Primera palabra clave INFILE en el código de un volcado, como "line N: INFILE ...", o NULL. LOAD DATA
 * y LOAD XML leen un archivo que nombra el volcado: del equipo que importa con LOCAL (el cliente lo
 * envía), del servidor sin él; mysqldump nunca escribe ninguno. La palabra clave cuenta dondequiera que MariaDB
 * la ejecutaría: en cualquier combinación de mayúsculas, tras cualquier espacio en blanco, salto de línea o comentario (LOCAL / * x * /
 * INFILE) y dentro de un comentario ejecutable / *!NNNNN ... * /; no cuenta dentro de una cadena,
 * un nombre entre comillas invertidas o un comentario simple, que son datos. Los volcados sin las letras "infile" no
 * se analizan léxicamente. Se lee en trozos de 64 KiB. */
function tlania_export_dump_infile($sFile)
{
    $h = @fopen($sFile, 'rb');
    if ($h === FALSE) return 'unreadable';
    $tail = '';
    $seen = FALSE;
    while (!$seen && ($s = fread($h, 65536)) !== FALSE && $s !== '') {
        $seen = stripos($tail.$s, 'infile') !== FALSE;
        $tail = substr($s, -5);
    }
    if (!$seen) { fclose($h); return NULL; }
    rewind($h);
    $state = 'code';        // code, ', ", `, block (comentario simple), line (comentario hasta el fin de la línea)
    $word = '';
    $iLine = 1;
    $buf = '';
    $bEof = FALSE;
    $sFound = NULL;
    while (is_null($sFound)) {
        if (!$bEof) {
            $s = fread($h, 65536);
            if ($s === FALSE || $s === '') $bEof = TRUE; else $buf .= $s;
        }
        $n = strlen($buf);
        $stop = $bEof ? $n : $n - 4;   // se conservan 4 bytes para la previsión de "/*M!" y "-- "
        $i = 0;
        while ($i < $stop && is_null($sFound)) {
            $c = $buf[$i];
            if ($state === 'code') {
                if (ctype_alnum($c) || $c === '_' || $c === '$') { $word .= $c; $i++; continue; }
                if ($word !== '') {
                    if (strcasecmp($word, 'infile') == 0) { $sFound = "line $iLine: INFILE (LOAD DATA/XML reads a file of the importing host or the server)"; break; }
                    $word = '';
                }
                if ($c === "'" || $c === '"' || $c === '`') { $state = $c; $i++; continue; }
                if ($c === '/' && $i + 1 < $n && $buf[$i + 1] === '*') {
                    if ($i + 2 < $n && $buf[$i + 2] === '!') { $i += 3; while ($i < $n && ctype_digit($buf[$i])) $i++; continue; }
                    if ($i + 3 < $n && $buf[$i + 2] === 'M' && $buf[$i + 3] === '!') { $i += 4; while ($i < $n && ctype_digit($buf[$i])) $i++; continue; }
                    $state = 'block'; $i += 2; continue;
                }
                if ($c === '#' || ($c === '-' && $i + 2 < $n && $buf[$i + 1] === '-' && ctype_space($buf[$i + 2]))) { $state = 'line'; $i++; continue; }
                if ($c === "\n") $iLine++;
                $i++;
                continue;
            }
            if ($state === 'block') {
                $j = strpos($buf, '*/', $i);
                $k = ($j === FALSE || $j >= $stop) ? $stop : $j;
                $iLine += substr_count($buf, "\n", $i, $k - $i);
                if ($j === FALSE || $j >= $stop) { $i = $stop; break; }
                $state = 'code'; $i = $j + 2; continue;
            }
            if ($state === 'line') {
                $j = strpos($buf, "\n", $i);
                if ($j === FALSE || $j >= $stop) { $i = $stop; break; }
                $iLine++; $state = 'code'; $i = $j + 1; continue;
            }
            // dentro de una cadena o un nombre entre comillas invertidas: una barra invertida escapa el siguiente byte (no en `...`)
            $k = $i + strcspn($buf, ($state === '`') ? "`\n" : $state."\\\n", $i, $stop - $i);
            if ($k >= $stop) { $i = $stop; break; }
            if ($buf[$k] === "\n") { $iLine++; $i = $k + 1; continue; }
            if ($buf[$k] === '\\') { if ($k + 1 < $stop && $buf[$k + 1] === "\n") $iLine++; $i = $k + 2; continue; }
            $state = 'code'; $i = $k + 1;
        }
        if (!is_null($sFound)) break;
        $buf = (string)substr($buf, $i);
        if ($bEof) {
            if ($state === 'code' && strcasecmp($word, 'infile') == 0) $sFound = "line $iLine: INFILE (LOAD DATA/XML reads a file of the importing host or the server)";
            break;
        }
    }
    fclose($h);
    return $sFound;
}

function tlania_export_validate($sDir, array $map, $tarList)
{
    $err = array();
    $e = function ($m) use (&$err) { $err[] = $m; };
    $out = array('errors' => array(), 'manifest' => NULL, 'files' => array());
    $sDir = rtrim($sDir, '/');
    if (!is_dir($sDir) || is_link($sDir)) {
        $out['errors'][] = "$sDir is not a directory";
        return $out;
    }
    $raw = @file_get_contents("$sDir/manifest.json");
    if ($raw === FALSE || is_link("$sDir/manifest.json")) {
        $out['errors'][] = 'no manifest.json';
        return $out;
    }
    if (strpos($raw, "\xEF\xBB\xBF") === 0) $e('manifest.json starts with a BOM');
    $m = json_decode($raw, TRUE, 64);
    if (!is_array($m)) {
        $out['errors'][] = 'manifest.json is not valid JSON: '.json_last_error_msg();
        return $out;
    }
    $isint = function ($v) { return is_int($v) && $v >= 0; };
    $sha = function ($v) { return is_string($v) && preg_match('/^[0-9a-f]{64}$/D', $v) === 1; };
    $strnull = function ($v) { return is_null($v) || is_string($v); };
    $list = function ($v) { return is_array($v) && ($v === array() || array_keys($v) === range(0, count($v) - 1)); };
    $obj = function ($v) { return is_array($v); };
    $sorted = function ($l, $key, $what) use ($e) {
        $names = array();
        foreach ($l as $x) $names[] = (is_array($x) && isset($x[$key]) && is_string($x[$key])) ? $x[$key] : '';
        $s = $names;
        sort($s, SORT_STRING);
        if ($s !== $names) $e("$what not sorted by $key");
        // una entrada por nombre: una segunda se cargaría o instalaría sobre la primera
        foreach (array_count_values($names) as $k => $c) if ($c > 1 && $k !== "") $e("$what has a duplicate $key: ".json_encode($k, JSON_UNESCAPED_SLASHES));
    };
    // primero la regla 1: un formato desconocido se rechaza antes de leer cualquier otra cosa
    if (!array_key_exists('format', $m) || $m['format'] !== TLANIA_EXPORT_FORMAT) {
        $out['errors'][] = 'format is not 1 (this tlania-import reads format 1 only): '
            .json_encode(array_key_exists('format', $m) ? $m['format'] : NULL);
        return $out;
    }
    $top = array('format', 'tool_version', 'created_utc', 'source', 'versions', 'mariadb', 'sqlite', 'files', 'astdb',
        'packages', 'warnings', 'skipped', 'reports', 'encrypted');
    foreach ($top as $k) if (!array_key_exists($k, $m)) $e("missing field $k");
    if (count($err)) { $out['errors'] = $err; return $out; }
    foreach (array('source', 'versions', 'mariadb') as $k) if (!$obj($m[$k])) $e("$k is not an object");
    foreach (array('sqlite', 'files', 'packages', 'warnings', 'skipped', 'reports') as $k) if (!$list($m[$k])) $e("$k is not a list");
    if (!is_null($m['astdb']) && !$obj($m['astdb'])) $e('astdb is not an object');
    if (count($err)) { $out['errors'] = $err; return $out; }

    if (!is_string($m['tool_version']) || $m['tool_version'] === '') $e('tool_version');
    if (!is_string($m['created_utc']) || !preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/D', $m['created_utc'])) $e('created_utc');
    $s = $m['source'];
    foreach (array('family', 'os_id', 'os_version', 'arch', 'names') as $k) if (!isset($s[$k]) || !is_string($s[$k])) $e("source.$k");
    $family = (isset($s['family']) && in_array($s['family'], explode(' ', TLANIA_EXPORT_FAMILIES), TRUE)) ? $s['family'] : NULL;
    if (is_null($family)) $e('source.family');
    // esta versión solo importa desde Issabel 5 (el8); el formato sigue describiendo el7 porque tlania-export lo escribe
    if ($family === 'el7') $e('unsupported source: Issabel 4 (el7) exports are not supported; this version imports from Issabel 5 (el8)');
    if (!isset($s['names']) || !in_array($s['names'], array('issabel', 'tlania'), TRUE)) $e('source.names');
    $v = $m['versions'];
    if (!isset($v['gui_package']) || !is_string($v['gui_package'])) $e('versions.gui_package');
    foreach (array('gui', 'asterisk', 'mariadb', 'php', 'cyrus') as $k) if (!array_key_exists($k, $v) || !$strnull($v[$k])) $e("versions.$k");
    $db = $m['mariadb'];
    foreach (array('character_set_server', 'collation_server', 'sql_mode') as $k) if (!isset($db[$k]) || !is_string($db[$k])) $e("mariadb.$k");

    $refs = array();   // archivo -> sha256 del manifiesto
    $items = array();  // elemento -> TRUE (trae un archivo)
    $live = explode(' ', TLANIA_EXPORT_LIVE_TABLES);
    if (!isset($db['databases']) || !$list($db['databases'])) {
        $e('mariadb.databases');
    } else {
        $sorted($db['databases'], 'name', 'mariadb.databases');
        foreach ($db['databases'] as $d) {
            if (!is_array($d) || !isset($d['name']) || !is_string($d['name'])
                || !preg_match('/^[A-Za-z0-9_$][A-Za-z0-9_$.-]*$/D', $d['name'])) { $e('database name'); continue; }
            $n = $d['name'];
            if (!array_key_exists('item', $d) || !$strnull($d['item'])) { $e("database $n: item"); continue; }
            if (!is_null($d['item']) && $d['item'] !== "mariadb-$n") $e("database $n: item ".$d['item']);
            if (!is_null($d['item']) && !isset($map[$d['item']])) $e("database $n: item not in path map");
            if (!isset($d['file']) || $d['file'] !== "mariadb/$n.sql") $e("database $n: file");
            if (!isset($d['sha256'], $d['bytes']) || !$sha($d['sha256']) || !$isint($d['bytes'])) $e("database $n: sha256/bytes");
            if (!isset($d['character_set'], $d['collation']) || !is_string($d['character_set']) || !is_string($d['collation'])) $e("database $n: charset");
            if (!isset($d['tables']) || !$list($d['tables'])) { $e("database $n: tables"); continue; }
            $sorted($d['tables'], 'name', "tables of $n");
            foreach ($d['tables'] as $t) {
                if (!is_array($t) || !isset($t['name'], $t['engine'], $t['collation'], $t['rows'], $t['live'])
                    || !is_string($t['name']) || !is_string($t['engine']) || !is_string($t['collation'])
                    || !$isint($t['rows']) || !is_bool($t['live'])) { $e("database $n table: types"); continue; }
                if ($t['live'] !== in_array("$n.".$t['name'], $live, TRUE)) $e("database $n table ".$t['name'].': live flag');
            }
            if (isset($d['file']) && is_string($d['file']) && isset($d['sha256'])) $refs[$d['file']] = $d['sha256'];
            if (is_string($d['item'])) $items[$d['item']] = TRUE;
        }
    }
    $sorted($m['sqlite'], 'name', 'sqlite');
    foreach ($m['sqlite'] as $q) {
        if (!is_array($q) || !isset($q['name']) || !is_string($q['name'])
            || !preg_match('/^[A-Za-z0-9_][A-Za-z0-9_.@+-]*\.db$/D', $q['name'])) { $e('sqlite name'); continue; }
        $n = $q['name'];
        if (!array_key_exists('item', $q) || !$strnull($q['item'])) { $e("sqlite $n: item"); continue; }
        if (!is_null($q['item']) && (!isset($map[$q['item']]) || $q['item'] !== 'sqlite-'.substr($n, 0, -3))) $e("sqlite $n: item");
        if (!isset($q['file']) || $q['file'] !== "sqlite/$n") $e("sqlite $n: file");
        if (!isset($q['sha256'], $q['bytes']) || !$sha($q['sha256']) || !$isint($q['bytes'])) $e("sqlite $n: sha256/bytes");
        if (!isset($q['integrity']) || $q['integrity'] !== 'ok') $e("sqlite $n: integrity");
        if (!isset($q['tables']) || !$list($q['tables'])) {
            $e("sqlite $n: tables");
        } else {
            $sorted($q['tables'], 'name', "tables of $n");
            foreach ($q['tables'] as $t) {
                if (!is_array($t) || !isset($t['name'], $t['rows']) || !is_string($t['name']) || !$isint($t['rows'])) $e("sqlite $n table: types");
            }
        }
        if (isset($q['file']) && is_string($q['file']) && isset($q['sha256'])) $refs[$q['file']] = $q['sha256'];
        if (is_string($q['item'])) $items[$q['item']] = TRUE;
    }
    $sorted($m['files'], 'item', 'files');
    $fileItems = array();
    foreach ($m['files'] as $f) {
        if (!is_array($f) || !isset($f['item']) || !is_string($f['item'])) { $e('files: item'); continue; }
        $i = $f['item'];
        if (!isset($map[$i])) { $e("files: item $i not in path map"); continue; }
        if (!in_array($map[$i]['handler'], array('copiar', 'informar'), TRUE)) $e("files: item $i has handler ".$map[$i]['handler']);
        if (!is_null($family) && (!isset($f['source_path']) || $f['source_path'] !== $map[$i]['src'][$family])) $e("files $i: source_path");
        if (!isset($f['file']) || $f['file'] !== "files/$i.tar") { $e("files $i: file"); continue; }
        if (!isset($f['sha256'], $f['bytes'], $f['entries'], $f['content_bytes']) || !$sha($f['sha256'])
            || !$isint($f['bytes']) || !$isint($f['entries']) || !$isint($f['content_bytes'])) { $e("files $i: types"); continue; }
        if (isset($fileItems[$i])) $e("files: item $i listed twice");
        $refs[$f['file']] = $f['sha256'];
        $items[$i] = TRUE;
        $fileItems[$i] = array('entries' => $f['entries'], 'content_bytes' => $f['content_bytes']);
    }
    if (!is_null($m['astdb'])) {
        $a = $m['astdb'];
        $want = array('sqlite' => 'astdb/astdb.sqlite3', 'cli-text' => 'astdb.txt', 'berkeley-raw' => 'astdb/astdb');
        if (!isset($a['item']) || $a['item'] !== 'astdb') $e('astdb.item');
        if (!isset($a['format'], $a['file']) || !is_string($a['format']) || !isset($want[$a['format']]) || $want[$a['format']] !== $a['file']) {
            $e('astdb.format/file');
        } else {
            if (!isset($a['sha256'], $a['bytes']) || !$sha($a['sha256']) || !$isint($a['bytes'])) $e('astdb sha256/bytes');
            if (!array_key_exists('keys', $a) || !(is_null($a['keys']) || $isint($a['keys']))) $e('astdb.keys');
            if ($a['format'] === 'berkeley-raw' && isset($a['keys'])) $e('astdb.keys must be null for berkeley-raw');
            if (isset($a['sha256'])) $refs[$a['file']] = $a['sha256'];
            $items['astdb'] = TRUE;
        }
    }
    // packages solo informa: el mismo nombre puede repetirse con otra versión (en EL hay varios
    // kernel, kernel-core... instalados a la vez); se rechaza solo el mismo nombre con la misma versión
    $pkgNames = array(); $pkgPairs = array();
    foreach ($m['packages'] as $p) {
        if (!is_array($p) || !isset($p['name'], $p['version']) || !is_string($p['name']) || !is_string($p['version'])) { $e('packages: types'); continue; }
        $pkgNames[] = $p['name'];
        $pkgPairs[] = $p['name']."\t".$p['version'];
    }
    $pkgSorted = $pkgNames;
    sort($pkgSorted, SORT_STRING);
    if ($pkgSorted !== $pkgNames) $e('packages not sorted by name');
    foreach (array_count_values($pkgPairs) as $k => $c)
        if ($c > 1) $e('packages has a duplicate name and version: '.json_encode(strtr($k, "\t", ' '), JSON_UNESCAPED_SLASHES));
    // los códigos de aviso desconocidos se muestran tal cual y nunca son fatales (manifest-v1 sección 5)
    foreach ($m['warnings'] as $w) {
        if (!is_array($w) || !isset($w['code'], $w['text']) || !is_string($w['code']) || !is_string($w['text'])
            || !array_key_exists('item', $w) || !$strnull($w['item'])) { $e('warning: types'); continue; }
        if (!is_null($w['item']) && !isset($map[$w['item']])) $e('warning item '.$w['item']);
    }
    $skipped = array();
    foreach ($m['skipped'] as $k) {
        if (!is_array($k) || !isset($k['item'], $k['reason']) || !is_string($k['item'])) { $e('skipped: types'); continue; }
        if (!isset($map[$k['item']])) $e('skipped item '.$k['item']);
        if (!in_array($k['reason'], array('option', 'absent', 'not-applicable'), TRUE)) $e('skipped reason '.json_encode($k['reason']));
        if (isset($items[$k['item']])) $e('item both exported and skipped: '.$k['item']);
        $skipped[$k['item']] = TRUE;
    }
    $reportnames = array('packages', 'units-enabled', 'firewall', 'network', 'crontabs', 'custom-dialplan', 'etc-asterisk', 'config-leftovers');
    foreach ($m['reports'] as $r) {
        if (!is_array($r) || !isset($r['file'], $r['sha256']) || !is_string($r['file'])
            || !preg_match('#^report/([a-z-]+)\.txt$#D', $r['file'], $mm) || !in_array($mm[1], $reportnames, TRUE)) { $e('report file'); continue; }
        if (!$sha($r['sha256'])) $e('report sha256');
        $refs[$r['file']] = $r['sha256'];
    }
    if (!is_bool($m['encrypted'])) $e('encrypted');
    // regla 4: un elemento regenerar nunca trae un archivo
    foreach ($items as $i => $one) {
        if (isset($map[$i]) && $map[$i]['handler'] === 'regenerar') $e("item $i has handler regenerar but brings a file");
    }

    // regla 2: SHA256SUMS lista cada archivo salvo a sí mismo exactamente una vez y coincide con él
    $sums = array();
    $sumsRaw = is_link("$sDir/SHA256SUMS") ? FALSE : @file("$sDir/SHA256SUMS", FILE_IGNORE_NEW_LINES);
    if ($sumsRaw === FALSE) {
        $e('no SHA256SUMS');
    } else {
        foreach ($sumsRaw as $l) {
            if (!preg_match('/^([0-9a-f]{64})  (\S.*)$/D', $l, $mm) || !tlania_export_relpath_ok($mm[2])) { $e('SHA256SUMS line '.json_encode($l)); continue; }
            if (isset($sums[$mm[2]])) $e('SHA256SUMS lists twice: '.$mm[2]);
            $sums[$mm[2]] = $mm[1];
        }
    }
    $all = array();
    $walk = function ($sRel) use (&$walk, &$all, $sDir, $e) {
        $sPath = ($sRel === '') ? $sDir : "$sDir/$sRel";
        $names = @scandir($sPath);
        if ($names === FALSE) { $e('cannot read '.($sRel === '' ? '.' : $sRel)); return; }
        foreach ($names as $n) {
            if ($n === '.' || $n === '..') continue;
            $r = ($sRel === '') ? $n : "$sRel/$n";
            $st = @lstat("$sDir/$r");
            $t = $st ? ($st['mode'] & 0170000) : 0;
            if ($t == 0040000) $walk($r);
            elseif ($t == 0100000) $all[$r] = TRUE;
            else $e('not a regular file or directory: '.json_encode($r));
        }
    };
    $walk('');
    unset($all['SHA256SUMS']);
    foreach ($all as $rel => $one) {
        if (!preg_match('#^(manifest\.json|astdb\.txt|mariadb/[^/]+\.sql|sqlite/[^/]+\.db|astdb/(astdb\.sqlite3|astdb)|files/[^/]+\.tar|report/[a-z-]+\.txt)$#D', $rel)) {
            $e('file outside the layout: '.json_encode($rel));
        }
        if (!isset($sums[$rel])) $e("file not in SHA256SUMS: $rel");
        elseif (hash_file('sha256', "$sDir/$rel") !== $sums[$rel]) $e("sha256 mismatch: $rel");
        // regla 3: ningún archivo sin una entrada en el manifiesto
        if ($rel !== 'manifest.json' && !isset($refs[$rel])) $e("file without a manifest entry: $rel");
    }
    foreach ($sums as $rel => $h) if (!isset($all[$rel])) $e("SHA256SUMS names a missing file: $rel");
    // volcados: ningún comando del cliente mysql
    foreach ($all as $rel => $one) {
        if (!preg_match('#^mariadb/[^/]+\.sql$#D', $rel)) continue;
        $c = tlania_export_dump_client_command("$sDir/$rel");
        if (!is_null($c)) $e("$rel $c (the import never runs client commands)");
        $c = tlania_export_dump_infile("$sDir/$rel");
        if (!is_null($c)) $e("$rel $c: refused (B1)");
    }
    foreach ($refs as $rel => $h) {
        if (!isset($sums[$rel])) $e("manifest file missing: $rel");
        elseif ($sums[$rel] !== $h) $e("manifest sha256 differs from SHA256SUMS: $rel");
    }
    // cobertura: cada elemento copiar/informar se exporta o se omite
    foreach ($map as $i => $r) {
        if ($r['handler'] === 'regenerar' || isset($items[$i]) || isset($skipped[$i])) continue;
        $e("path-map item neither exported nor skipped: $i");
    }
    // regla 5: miembros de tar (reglas de be_safe_extract, más estrictas: los enlaces rechazan la exportación)
    foreach ($fileItems as $i => $info) {
        $sTar = "$sDir/files/$i.tar";
        if (!isset($all["files/$i.tar"])) continue;
        $sError = NULL;
        $entries = call_user_func_array($tarList, array($sTar, &$sError));
        if ($entries === FALSE) { $e("files/$i.tar: $sError"); continue; }
        $n = 0; $bytes = 0; $seen = array();
        foreach ($entries as $en) {
            $raw = $en['raw'];
            $name = (substr($raw, -1) === '/' && $en['type'] === 'd') ? substr($raw, 0, -1) : $raw;
            if (!tlania_export_relpath_ok($name)) { $e("files/$i.tar: unsafe member name ".json_encode($raw)); continue; }
            if ($en['type'] !== 'f' && $en['type'] !== 'd') {
                $e("files/$i.tar: member ".json_encode($raw).' is a '.($en['type'] === 'l' ? 'symbolic link' : 'hard link'));
                continue;
            }
            if (isset($seen[$name])) $e("files/$i.tar: duplicate member ".json_encode($raw));
            $seen[$name] = $en['type'];
            $n++;
            if ($en['type'] === 'f') $bytes += $en['size'];
        }
        if ($n !== $info['entries']) $e("files/$i.tar has $n members, manifest says ".$info['entries']);
        if ($bytes !== $info['content_bytes']) $e("files/$i.tar holds $bytes bytes, manifest says ".$info['content_bytes']);
    }
    $out['errors'] = $err;
    $out['manifest'] = $m;
    $out['files'] = $fileItems;
    return $out;
}
