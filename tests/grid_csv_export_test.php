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
 * Exportación CSV de la grilla (paloSantoGrid::fetchGridCSV), usada por todo reporte que
 * ofrece "Export CSV" (missed_calls, billing, reportes basados en CDR...).
 * - 2026-11-18: las celdas se escribían como "value", sin duplicar las comillas
 *   dentro del valor, así que un caller ID como a"b,c rompía la fila; y el texto
 *   que llega a los reportes desde llamantes externos (caller ID, nombres) podía
 *   empezar con = + - @, que las hojas de cálculo ejecutan como fórmula
 *   (=HYPERLINK(...), inyección CSV/de fórmulas, OWASP "CSV Injection").
 * - Ahora cada celda va entre comillas con las comillas internas duplicadas (RFC 4180), y una celda
 *   que empieza con = + - @ TAB o CR recibe un ' inicial para que siga siendo texto.
 *   Los números simples (-12, +15551234567, 3.5e2) no son fórmulas y se conservan.
 * - El resto del formato no cambia: fines de línea LF, cada celda seguida
 *   de una coma, fila de encabezado primero.
 * Uso: php tests/grid_csv_export_test.php [path/to/html]
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) { $failures++; }
}
$html = $argv[1] ?? dirname(__DIR__).'/framework/html';

$errors = array();
set_error_handler(function ($no, $str, $file, $line) use (&$errors) {
	// header() después de las líneas PASS: un artefacto de la CLI, no un problema de la grilla
	if (strpos($str, 'Cannot modify header information') === 0) return true;
	$errors[] = "$no: $str at $file:$line";
	return true;
});
$arrConf = array('basePath' => $html);
require $html.'/libs/misc.lib.php';
require $html.'/libs/paloSantoGrid.class.php';

$scratch = sys_get_temp_dir().'/grid_csv_test_'.getmypid();
@mkdir("$scratch/c", 0700, true);
@mkdir("$scratch/k", 0700, true);

function export_csv($html, $scratch, $columns, $rows) {
	$smarty = getSmarty('farsi_rtl', $html);
	$smarty->setCompileDir("$scratch/c");
	$smarty->setCacheDir("$scratch/k");
	$g = new paloSantoGrid($smarty);
	$g->setNameFile_Export('Report');
	ob_start();     // fetchGridCSV descarta primero el búfer de la página
	ob_start();
	$out = $g->fetchGridCSV(array('columns' => $columns), $rows);
	ob_end_clean();
	return $out;
}
/* Lector mínimo de RFC 4180 para las verificaciones siguientes. */
function parse_csv($s) {
	$rows = array();
	$fh = fopen('php://memory', 'w+');
	fwrite($fh, $s);
	rewind($fh);
	while (($r = fgetcsv($fh, 0, ',', '"', '')) !== false) {
		if ($r === array(null)) continue;
		$rows[] = $r;
	}
	return $rows;
}

$cols = array(array('name' => 'Date'), array('name' => 'Source'), array('name' => 'Destination'));

/* 1. Datos benignos: idénticos byte a byte a la salida del antiguo listcsv.tpl. */
$out = export_csv($html, $scratch, $cols, array(
	array('18-Nov-2026 06:27:31', '2001', 'UNKNOWN'),
	array('18-Nov-2026 05:12:09', '600', 'José Núñez'),
));
$legacy = "\"Date\",\"Source\",\"Destination\",\n"
	."\"18-Nov-2026 06:27:31\",\"2001\",\"UNKNOWN\",\n"
	."\"18-Nov-2026 05:12:09\",\"600\",\"José Núñez\",\n";
check('benign rows keep the legacy layout byte for byte', $out === $legacy, var_export($out, true));

/* 2. Las comillas y comas dentro de un valor se escapan (RFC 4180). */
$out = export_csv($html, $scratch, $cols, array(array('d', 'a"b,c', "line1\nline2")));
$p = parse_csv($out);
check('cell with quote and comma stays one field', isset($p[1]) && $p[1][1] === 'a"b,c', var_export($p, true));
check('cell with a newline stays one field', isset($p[1]) && $p[1][2] === "line1\nline2", var_export($p, true));
check('row keeps its field count', isset($p[1]) && count($p[1]) === 4, var_export($p, true));
check('quote doubled in the raw output', strpos($out, '"a""b,c",') !== false, $out);

/* 3. Protección contra inyección de fórmulas. */
$evil = array('=HYPERLINK("http://evil.example","x")', '+1+cmd|\' /C calc\'!A0', '-2+3', '@SUM(1+1)', "\t=1+1", "\r=1+1");
$out = export_csv($html, $scratch, array(array('name' => 'v')), array_map(function ($v) { return array($v); }, $evil));
$p = parse_csv($out);
foreach ($evil as $i => $v) {
	$cell = $p[$i + 1][0] ?? null;
	check('formula neutralised: '.addcslashes($v, "\t\r"), $cell === "'".$v, var_export($cell, true));
}

/* 4. Los números y el texto ordinario no se alteran. */
$plain = array('-12', '+15551234567', '-3.75', '1e5', '0', 'UNKNOWN', 'a=b', '', 'Núñez');
$out = export_csv($html, $scratch, array(array('name' => 'v')), array_map(function ($v) { return array($v); }, $plain));
$p = parse_csv($out);
foreach ($plain as $i => $v) {
	$cell = $p[$i + 1][0] ?? null;
	check("value kept as is: '$v'", $cell === $v, var_export($cell, true));
}
/* Celdas que no son cadenas (int, float, NULL) y un encabezado con una fórmula. */
$out = export_csv($html, $scratch, array(array('name' => '=cmd'), array('name' => 'n')), array(array(-5, null)));
$p = parse_csv($out);
check('header cells are guarded too', isset($p[0]) && $p[0][0] === "'=cmd", var_export($p, true));
check('negative int kept, NULL is empty', isset($p[1]) && $p[1][0] === '-5' && $p[1][1] === '', var_export($p, true));

/* 5. Una fila más corta que el encabezado no genera avisos. */
export_csv($html, $scratch, $cols, array(array('only one')));
check('no PHP notice or warning', count($errors) == 0, implode("\n  ", $errors));

exec('rm -rf '.escapeshellarg($scratch));
echo ($failures ? "FAILED: $failures" : 'ALL PASS')."\n";
exit($failures ? 1 : 0);
