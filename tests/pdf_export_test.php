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
 * Exportación a PDF de la grilla en EL10 / PHP 8.
 * - 2026-11-18: los repositorios de EL10 no incluyen php-tcpdf y el paquete de Issabel EL8
 *   falla la verificación GPG (clave SHA1 rechazada por la política criptográfica de EL10),
 *   por lo que toda exportación "PDF" terminaba con HTTP 500. Sin TCPDF la grilla responde
 *   503 con un mensaje y los temas ocultan el enlace.
 * - TCPDF 6.11.4 ahora se incluye en framework/html/libs/tcpdf: la exportación
 *   debe producir un PDF real (texto UTF-8, varias páginas) sin avisos de PHP.
 * Uso: php tests/pdf_export_test.php   (requiere pdfinfo/pdftotext de
 * poppler-utils para la verificación completa; sin ellos solo se verifica
 * la estructura del PDF)
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) { $failures++; }
}
$html = dirname(__DIR__).'/framework/html';
$mode = $argv[1] ?? '';

/* Proceso hijo: exporta una grilla desde el directorio libs $argv[2] y escribe
 * los bytes del PDF en $argv[3]; $argv[4] = 'empty' exporta una grilla sin filas. */
if ($mode === 'export') {
	$errors = array();
	set_error_handler(function ($no, $str, $file, $line) use (&$errors) {
		$errors[] = "$no: $str at $file:$line";
		return true;
	});
	function _tr($s) { return $s; }
	$libs = $argv[2];
	$arrConf = array('basePath' => dirname($libs));
	require $libs.'/paloSantoGrid.class.php';
	$rc = new ReflectionClass('paloSantoGrid');
	$g = $rc->newInstanceWithoutConstructor();
	$g->setTitle('Llamadas perdidas – Núñez');
	$g->setNameFile_Export('Report');
	$g->setColumns(array('Fecha', 'Origen', 'Destino', 'Duración', 'Comentario'));
	$rows = array();
	if (($argv[4] ?? '') !== 'empty') {
		$long = str_repeat('Texto largo de una celda con acentos áéíóú y eñes ', 8).'FINLARGO';
		for ($i = 0; $i < 60; $i++) {
			$rows[] = array('2026-11-17 10:'.sprintf('%02d', $i), 'José Núñez', 'Ñandú Müller',
				12345 + $i, ($i == 7) ? $long : 'Привет Ελλάδα '.(3.75 * $i));
		}
	}
	$g->setData($rows);
	ob_start();
	$ret = $g->fetchGridPDF();
	$pdf = ob_get_clean();
	file_put_contents($argv[3], $pdf);
	echo 'AVAILABLE='.var_export(paloSantoGrid::pdfExportAvailable(), true)."\n";
	echo 'RETURNED='.$ret."\n";
	echo 'ERRORS='.implode("\n", $errors)."\n";
	exit(0);
}

function runExport($libs, $out, $extra = '') {
	return (string)shell_exec(escapeshellarg(PHP_BINARY).' -d error_reporting=-1 -d display_errors=1 '
		.escapeshellarg(__FILE__).' export '.escapeshellarg($libs).' '.escapeshellarg($out)
		.($extra !== '' ? ' '.escapeshellarg($extra) : '').' 2>&1');
}
function hasTool($t) { return trim((string)shell_exec('command -v '.escapeshellarg($t).' 2>/dev/null')) !== ''; }
function pdfPages($file) {
	return preg_match('/^Pages:\s+(\d+)/m', (string)shell_exec('pdfinfo '.escapeshellarg($file).' 2>&1'), $m) ? (int)$m[1] : 0;
}

$tmp = sys_get_temp_dir().'/pdf_export_test.'.getmypid();
@mkdir($tmp, 0700);

// 1. TCPDF incluido: un PDF real y analizable con los datos UTF-8
$pdfFile = "$tmp/report.pdf";
$out = runExport($html.'/libs', $pdfFile);
check('pdfExportAvailable() is true with the vendored TCPDF', strpos($out, 'AVAILABLE=true') !== false, trim($out));
$pdf = (string)@file_get_contents($pdfFile);
check('fetchGridPDF() outputs a PDF document', strncmp($pdf, '%PDF-', 5) === 0,
	trim($out)."\n  first bytes: ".substr($pdf, 0, 80));
check('the PDF has a cross-reference table and trailer',
	strpos($pdf, 'startxref') !== false && strpos($pdf, 'trailer') !== false && rtrim(substr($pdf, -16)) !== '' && strpos(substr($pdf, -16), '%%EOF') !== false);
check('no PHP warning, notice or deprecation while exporting', preg_match('/ERRORS=\n?$/', $out) === 1
	&& stripos($out, 'Fatal error') === false && stripos($out, 'TCPDF ERROR') === false, trim($out));
if (hasTool('pdfinfo') && hasTool('pdftotext')) {
	check('pdfinfo parses the PDF and finds several pages (60 rows)', pdfPages($pdfFile) >= 2,
		(string)shell_exec('pdfinfo '.escapeshellarg($pdfFile).' 2>&1'));
	$text = (string)shell_exec('pdftotext -layout '.escapeshellarg($pdfFile).' - 2>&1');
	foreach (array('Llamadas perdidas – Núñez', 'Duración', 'José Núñez', 'Ñandú Müller', '12345', '12404',
		'Привет', 'Ελλάδα', 'FINLARGO', 'Page 1/') as $needle) {
		check("the PDF text contains \"$needle\"", strpos($text, $needle) !== false, substr($text, 0, 400));
	}
} else {
	echo "SKIP: pdfinfo/pdftotext (poppler-utils) not installed: PDF text not checked\n";
}

// 2. Una grilla sin filas aún produce un PDF válido de una página
$emptyFile = "$tmp/empty.pdf";
$out = runExport($html.'/libs', $emptyFile, 'empty');
$pdf = (string)@file_get_contents($emptyFile);
check('a grid without rows exports a PDF without PHP messages', strncmp($pdf, '%PDF-', 5) === 0
	&& preg_match('/ERRORS=\n?$/', $out) === 1, trim($out));
if (hasTool('pdfinfo')) {
	check('pdfinfo parses the PDF of an empty grid', pdfPages($emptyFile) === 1);
}

// 3. Sin la biblioteca (simulado: copia de libs sin tcpdf/) la grilla responde 503
$libsNoTcpdf = "$tmp/html/libs";
@mkdir($libsNoTcpdf, 0700, true);
copy($html.'/libs/paloSantoGrid.class.php', "$libsNoTcpdf/paloSantoGrid.class.php");
copy($html.'/libs/paloSantoPDF.class.php', "$libsNoTcpdf/paloSantoPDF.class.php");
$out = runExport($libsNoTcpdf, "$tmp/none.pdf");
check('pdfExportAvailable() is false without TCPDF', strpos($out, 'AVAILABLE=false') !== false, trim($out));
check('fetchGridPDF() without TCPDF returns a message instead of a fatal error',
	strpos($out, 'RETURNED=') !== false && stripos($out, 'TCPDF') !== false
	&& strpos($out, 'Fatal error') === false && strpos($out, 'Failed opening required') === false, trim($out));

// 4. Los temas muestran el enlace PDF solo cuando la exportación a PDF está disponible
foreach (glob($html.'/themes/*/_common/_list.tpl') as $tpl) {
	$t = file_get_contents($tpl);
	if (strpos($t, 'exportpdf=yes') === false) { continue; }
	check(basename(dirname(dirname($tpl))).' theme: the PDF link is shown only when PDF export is available',
		preg_match('/\{if \$pdfExportAvailable\}\s*<a href="\{\$url\}&exportpdf=yes/', $t) === 1);
}

foreach (array_merge(glob("$tmp/html/libs/*"), glob("$tmp/*.pdf")) as $f) { @unlink($f); }
@rmdir("$tmp/html/libs"); @rmdir("$tmp/html"); @rmdir($tmp);
echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
