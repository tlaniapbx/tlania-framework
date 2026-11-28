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
 * Gráficos en EL10 / PHP 8: JpGraph (php-jpgraph) no está empaquetado para EL10
 * y su edición gratuita tiene licencia QPL y no recibe mantenimiento para PHP 8, por lo que los
 * módulos dibujan sus gráficos en el navegador con Chart.js.
 * - libs/js/chart.js contiene la compilación UMD compartida de Chart.js 4, su LICENSE MIT
 *   y un archivo VERSION cuyo sha256 coincide con el script incluido.
 * - libs/paloSantoGraphImage.lib.php es un stub de compatibilidad sin JpGraph:
 *   displayGraph()/displayGraphResult() responden un PNG de 1x1 y nunca cargan la
 *   clase de datos del módulo; sin avisos de PHP.
 * Uso: php tests/chart_support_test.php
 *        CHART_HTML=<directorio html del framework> php tests/chart_support_test.php
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) { $failures++; }
}
$html = getenv('CHART_HTML') ? rtrim(getenv('CHART_HTML'), '/') : dirname(__DIR__).'/framework/html';

// Proceso hijo (argv[1] = child, argv[2] = library): incluye el stub con
// un directorio jpgraph/ en el include path que no debe cargarse, y luego
// llama a los puntos de entrada heredados.
if (($argv[1] ?? '') === 'child') {
	$errors = array();
	set_error_handler(function ($no, $str, $file, $line) use (&$errors) {
		$errors[] = "$no: $str at ".basename($file).":$line";
		return true;
	});
	$inc = sys_get_temp_dir().'/chart_test_'.getmypid().'_'.bin2hex(random_bytes(4));
	mkdir("$inc/jpgraph", 0700, TRUE);
	file_put_contents("$inc/jpgraph/jpgraph.php", "<?php \$GLOBALS['jpgraph_loaded'] = TRUE;\n");
	register_shutdown_function(function () use ($inc) {
		@unlink("$inc/jpgraph/jpgraph.php"); @rmdir("$inc/jpgraph"); @rmdir($inc);
	});
	set_include_path($inc.PATH_SEPARATOR.get_include_path());
	require $argv[2];
	ob_start();
	displayGraph('nonexistent_module', 'NoSuchClass', 'noSuchMethod', array(1));
	$a = ob_get_clean();
	ob_start();
	displayGraphResult(array('ATTRIBUTES' => array('TYPE' => 'gauge', 'SIZE' => '140,140')));
	$b = ob_get_clean();
	echo json_encode(array(
		'available' => paloGraphAvailable(),
		'jpgraph' => !empty($GLOBALS['jpgraph_loaded']),
		'a' => base64_encode($a), 'b' => base64_encode($b),
		'errors' => $errors,
	));
	exit(0);
}

/* ------------------------------------------------------ Chart.js incluido */
$dir = "$html/libs/js/chart.js";
$js = @file_get_contents("$dir/chart.umd.min.js");
check('Chart.js UMD build vendored in libs/js/chart.js', is_string($js) && strlen($js) > 100000);
$ver = NULL;
if (is_string($js) && preg_match('/^\/\*!\s*\n \* Chart\.js v(\d+\.\d+\.\d+)/', $js, $m)) $ver = $m[1];
check('Chart.js is a 4.x release', !is_null($ver) && version_compare($ver, '4.0.0', '>=') && version_compare($ver, '5.0.0', '<'), (string)$ver);
check('Chart.js UMD build defines window.Chart', is_string($js) && strpos($js, 'window.Chart=') !== FALSE);
$lic = @file_get_contents("$dir/LICENSE.md");
check('Chart.js MIT license shipped', is_string($lic) && strpos($lic, 'The MIT License') !== FALSE
	&& strpos($lic, 'Chart.js Contributors') !== FALSE);
$info = @file_get_contents("$dir/VERSION");
check('VERSION names the release and the sha256 of the script', is_string($info) && is_string($js) && !is_null($ver)
	&& strpos($info, "Chart.js $ver") !== FALSE && strpos($info, hash('sha256', $js)) !== FALSE);

/* ---------------------------------------------- stub de paloSantoGraphImage */
$lib = "$html/libs/paloSantoGraphImage.lib.php";
$src = (string)@file_get_contents($lib);
check('paloSantoGraphImage does not load JpGraph', $src !== '' && !preg_match('/(require|include)(_once)?[^;]*jpgraph/i', $src)
	&& !preg_match('/new\s+(Graph|PieGraph|CanvasGraph|LinePlot|BarPlot)\b/', $src));

$out = shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' child '.escapeshellarg($lib).' 2>&1');
$r = json_decode((string)$out, TRUE);
check('stub loads and runs (no fatal for a missing module class)', is_array($r), (string)$out);
if (is_array($r)) {
	$png = "\x89PNG\r\n\x1a\n";
	check('paloGraphAvailable() is FALSE', $r['available'] === FALSE);
	check('JpGraph never included, even when on the include path', $r['jpgraph'] === FALSE);
	check('displayGraph() answers a PNG placeholder', strpos(base64_decode($r['a']), $png) === 0);
	check('displayGraphResult() answers a PNG placeholder', strpos(base64_decode($r['b']), $png) === 0);
	check('no PHP warnings, notices or deprecations', $r['errors'] === array(), implode("\n  ", $r['errors']));
}

echo ($failures == 0) ? "ALL PASS\n" : "$failures FAILURE(S)\n";
exit($failures == 0 ? 0 : 1);
