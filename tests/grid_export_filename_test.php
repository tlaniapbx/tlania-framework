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
 * C-11 (recorrido alpha.6): el nombre de los archivos exportados por la grilla llevaba el mes
 * en inglés («Report-2026Dec09.120000.csv»), porque paloSantoGrid usaba date("YMd.His").
 * Ahora la fecha es numérica y no depende del idioma: «Report-20261209.120000.csv».
 * Se conserva lo anterior: el prefijo («Report-» por omisión o el que fija el módulo con
 * setNameFile_Export) y la extensión del archivo (.csv en la cabecera de descarga).
 *
 * Uso: php tests/grid_export_filename_test.php
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL'), ": $name", ($ok || $detail === '' ? '' : " ($detail)"), "\n";
    if (!$ok) $failures++;
}

$html = dirname(__DIR__).'/framework/html';
$arrConf = array('basePath' => $html);
require $html.'/libs/misc.lib.php';
require $html.'/libs/paloSantoGrid.class.php';

$smarty = NULL;
$prop = new ReflectionProperty('paloSantoGrid', 'nameFile_Export');
$prop->setAccessible(TRUE);

$g = new paloSantoGrid($smarty);
$name = $prop->getValue($g);
check('the default name has a numeric date', (bool)preg_match('/-\d{8}\.\d{6}$/', $name), $name);
check('the default name keeps the «Report-» prefix', strpos($name, 'Report-') === 0, $name);

$g->setNameFile_Export('missed_calls');
$name = $prop->getValue($g);
check('a module name has a numeric date', (bool)preg_match('/-\d{8}\.\d{6}$/', $name), $name);
check('a module name keeps its prefix', strpos($name, 'missed_calls-') === 0, $name);
check('the date is today in Ymd form', substr($name, strlen('missed_calls-'), 8) === date('Ymd'), $name);

/* La extensión sale en la cabecera Content-Disposition: se sirve fetchGridCSV con el servidor
   integrado de PHP, porque la CLI no envía cabeceras. */
$dir = trim(shell_exec('mktemp -d '.escapeshellarg(sys_get_temp_dir().'/grid_export_filename.XXXXXX')));
file_put_contents("$dir/index.php", '<?php
$arrConf = array("basePath" => '.var_export($html, TRUE).');
require $arrConf["basePath"]."/libs/misc.lib.php";
require $arrConf["basePath"]."/libs/paloSantoGrid.class.php";
$smarty = NULL;
$g = new paloSantoGrid($smarty);
$g->setNameFile_Export("cdrreport");
ob_start();
echo $g->fetchGridCSV(array("columns" => array(array("name" => "a"))), array(array("1")));
');
$sock = stream_socket_server('tcp://127.0.0.1:0');
$port = (int)substr(strrchr(stream_socket_get_name($sock, FALSE), ':'), 1);
fclose($sock);
$proc = proc_open(array(PHP_BINARY, '-S', "127.0.0.1:$port", '-t', $dir),
    array(1 => array('file', '/dev/null', 'w'), 2 => array('file', '/dev/null', 'w')), $pipes);
$disposition = NULL;
for ($i = 0; $i < 50 && is_null($disposition); $i++) {
    usleep(100000);
    $body = @file_get_contents("http://127.0.0.1:$port/index.php");
    if ($body === FALSE) continue;
    $disposition = '';
    foreach ($http_response_header as $hdr) {
        if (stripos($hdr, 'Content-Disposition:') === 0) $disposition = $hdr;
    }
}
proc_terminate($proc);
proc_close($proc);
exec('rm -rf '.escapeshellarg($dir));
check('the CSV download is named cdrreport-<Ymd.His>.csv',
    (bool)preg_match('/filename="cdrreport-\d{8}\.\d{6}\.csv"/', (string)$disposition), var_export($disposition, TRUE));

echo $failures === 0 ? "RESULT: all passed\n" : "RESULT: $failures failed\n";
exit($failures === 0 ? 0 : 1);
