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
 * Bibliotecas JavaScript incluidas en el proyecto para la GUI de Tlania (migración a jQuery 3).
 * - libs/js/jquery contiene jQuery 3.7.1, jQuery UI 1.14.2
 *   y los plugins, cada uno con su licencia y un archivo VERSION cuyas líneas sha256
 *   coinciden con los archivos incluidos; no queda ninguna copia de jQuery 1.x / UI 1.11.
 * - paloSantoNavigation carga ese directorio en el orden
 *   jQuery core < jQuery UI < plugins; jQuery Migrate ya no se distribuye
 *   (el rastreo con navegador en docker lo inyecta para reportar llamadas obsoletas).
 * - Todo tema de jQuery UI que la GUI puede seleccionar incluye el CSS y las imágenes 1.14.2.
 * - Los temas tania3 y farsi_rtl incluyen el JS de Bootstrap 3.4.1 y jQuery
 *   Validation 1.22.1; el módulo de registro ya no lleva su propio
 *   blockUI 2.33.
 * - El JavaScript propio del framework (libs, temas, módulos y plantillas)
 *   no usa ninguna API que jQuery 3
 *   haya eliminado o que jQuery Migrate 3 reporte como obsoleta.
 * Uso: php tests/js_libs_test.php
 *        JS_HTML=<directorio html del framework> php tests/js_libs_test.php
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) { $failures++; }
}
$html = getenv('JS_HTML') ? rtrim(getenv('JS_HTML'), '/') : dirname(__DIR__).'/framework/html';
$jq = "$html/libs/js/jquery";

/* -------------------------------------------------- archivos jQuery incluidos */
$expected = array(
	'jquery-3.7.1.min.js'             => '/jQuery v3\.7\.1 /',
	'jquery-ui-1.14.2.min.js'         => '/jQuery UI - v1\.14\.2 /',
	'jquery-ui-timepicker-addon.js'   => '/version: "1\.6\.3"/',
	'jquery-upl-blockUI.js'           => '/Version 2\.70\.0/',
	'jquery-upl-colResizable-1.6.min.js' => '/colResizable 1\.6 /',
	'jquery-upl-easing-1.4.1.min.js'  => '/easeOutBounce/',
);
foreach ($expected as $file => $re) {
	$src = @file_get_contents("$jq/$file");
	check("libs/js/jquery/$file has the expected version", is_string($src) && preg_match($re, $src) === 1);
}
check('first-party jquery-upl-edwidgets.js loads after jQuery UI (renamed from jquery-edwidgets.js)',
	is_file("$jq/jquery-upl-edwidgets.js") && !is_file("$jq/jquery-edwidgets.js"));
$old = array_merge(glob("$jq/jquery-1.*") ?: array(), glob("$jq/jquery-migrate-*") ?: array(), glob("$jq/licenses/LICENSE-jquery-migrate*") ?: array(),
	glob("$jq/jquery-ui-1.1[0-3]*") ?: array(), glob("$html/modules/*/themes/*/js/jquery.blockUI.js") ?: array(),
	glob("$html/modules/*/themes/*/js/sexyalertbox*") ?: array());
check('no jQuery 1.x, jQuery Migrate, jQuery UI < 1.14 or module blockUI copy remains', count($old) == 0,
	implode(', ', array_map(function ($f) use ($html) { return substr($f, strlen($html) + 1); }, $old)));
$ver = @file_get_contents("$jq/VERSION");
check('libs/js/jquery/VERSION exists', is_string($ver));
$hashed = 0;
if (is_string($ver) && preg_match_all('/^sha256 (\S+): ([0-9a-f]{64})$/m', $ver, $mm, PREG_SET_ORDER)) {
	foreach ($mm as $m) {
		$path = "$jq/{$m[1]}";
		check("VERSION sha256 of {$m[1]} matches", is_file($path) && hash_file('sha256', $path) === $m[2]);
		$hashed++;
	}
}
foreach (array_keys($expected) as $file) {
	check("VERSION records the sha256 of $file", is_string($ver) && strpos($ver, "sha256 $file: ") !== FALSE);
}
foreach (array('LICENSE-jquery.txt', 'LICENSE-jquery-ui.txt',
		'LICENSE-timepicker-addon.txt', 'LICENSE-blockUI.txt', 'LICENSE-colResizable.txt',
		'LICENSE-jquery-easing.txt') as $lic) {
	check("libs/js/jquery/licenses/$lic present", is_file("$jq/licenses/$lic") && filesize("$jq/licenses/$lic") > 200);
}

/* ------------------------------------------------------------ orden de carga */
require_once "$html/libs/paloSantoNavigation.class.php";
class FakeSmartyJs { public $vars = array(); function assign($k, $v = NULL) { $this->vars[$k] = $v; } }
$arrConf = array('basePath' => $html, 'mainTheme' => 'tania3');
$GLOBALS['arrConf'] = $arrConf;
$rc = new ReflectionClass('paloSantoNavigation');
$nav = $rc->newInstanceWithoutConstructor();
$smarty = new FakeSmartyJs();
$p = $rc->getProperty('_smarty');
$p->setValue($nav, $smarty);
$nav->putHEAD_JQUERY_HTML();
$head = $smarty->vars['HEADER_LIBS_JQUERY'] ?? '';
preg_match_all("/<script[^>]*src='libs\/js\/jquery\/([^']+)'/", $head, $m);
$scripts = $m[1];
$pos = function ($re) use ($scripts) {
	foreach ($scripts as $i => $s) if (preg_match($re, $s)) return $i;
	return -1;
};
$core = $pos('/^jquery-\d[\d.]*(\.min)?\.js$/');
$ui = $pos('/^jquery-ui-\d/');
check('HEADER_LIBS_JQUERY loads jQuery core and UI', $core >= 0 && $ui >= 0, implode(' ', $scripts));
check('load order is core < ui < plugins', $core == 0 && $ui == 1 && count($scripts) > 2, implode(' ', $scripts));
check('jQuery Migrate is not loaded (no deprecated API left in the GUI)', $pos('/^jquery-migrate-/') < 0, implode(' ', $scripts));
check('tania3 theme loads the ui-lightness jQuery UI CSS', strpos($head, "libs/js/jquery/css/ui-lightness/jquery-ui.min.css") !== FALSE);
check('VERSION records the timepicker-addon 1.6.3 CSS', is_string($ver) && strpos($ver, 'sha256 widgetcss/jquery-ui-timepicker-addon.css: ') !== FALSE);

/* ------------------------------------------------------ temas de jQuery UI */
$themes = array('black-tie', 'blitzer', 'cupertino', 'dark-hive', 'dot-luv', 'eggplant', 'excite-bike',
	'flick', 'hot-sneaks', 'humanity', 'le-frog', 'mint-choc', 'overcast', 'pepper-grinder', 'redmond',
	'smoothness', 'south-street', 'start', 'sunny', 'swanky-purse', 'trontastic', 'ui-darkness',
	'ui-lightness', 'vader');
$badThemes = array();
foreach ($themes as $t) {
	$css = @file_get_contents("$jq/css/$t/jquery-ui.min.css");
	$ok = is_string($css) && strpos($css, 'jQuery UI - v1.14.2') !== FALSE && is_file("$jq/css/$t/theme.css");
	if ($ok && preg_match_all('/url\("?(images\/[^")]+)"?\)/', $css, $u)) {
		foreach (array_unique($u[1]) as $img) if (!is_file("$jq/css/$t/$img")) { $ok = FALSE; break; }
	}
	if (!$ok) $badThemes[] = $t;
}
check('all 24 jQuery UI theme sets are 1.14.2 with their images', count($badThemes) == 0, implode(', ', $badThemes));

/* ------------------------------------------------- Bootstrap / validate */
foreach (array('tania', 'tania2', 'tania3', 'farsi_rtl') as $t) {
	foreach (array('bootstrap.js', 'bootstrap.min.js') as $f) {
		check("themes/$t/js/$f is Bootstrap 3.4.1",
			preg_match('/Bootstrap v3\.4\.1 /', (string)@file_get_contents("$html/themes/$t/js/$f")) === 1);
	}
	check("themes/$t/js/jquery.validate.min.js is 1.22.1",
		preg_match('/jQuery Validation Plugin - v1\.22\.1 /', (string)@file_get_contents("$html/themes/$t/js/jquery.validate.min.js")) === 1);
	$tv = (string)@file_get_contents("$html/themes/$t/js/VERSION");
	$n = preg_match_all('/^sha256 (\S+): ([0-9a-f]{64})$/m', $tv, $mm, PREG_SET_ORDER);
	$okv = ($n == 4);
	foreach ($mm as $m) $okv = $okv && is_file("$html/themes/$t/js/{$m[1]}") && hash_file('sha256', "$html/themes/$t/js/{$m[1]}") === $m[2];
	check("themes/$t/js/VERSION sha256 lines match css/bootstrap.css, bootstrap.js, bootstrap.min.js, jquery.validate.min.js", $okv);
	check("themes/$t/js/licenses has the Bootstrap and jQuery Validation licenses",
		is_file("$html/themes/$t/js/licenses/LICENSE-bootstrap.txt") && is_file("$html/themes/$t/js/licenses/LICENSE-jquery-validation.txt"));
	check("themes/$t/css/bootstrap.css is the stock Bootstrap 3.4.1 CSS",
		preg_match('/Bootstrap v3\.4\.1 /', (string)@file_get_contents("$html/themes/$t/css/bootstrap.css")) === 1);
	foreach (array('index.tpl', 'login.tpl') as $tpl) {
		$src = (string)@file_get_contents("$html/themes/$t/_common/$tpl");
		// una plantilla que no carga Bootstrap (la página de login de tania es
		// independiente) no tiene un botón de jQuery UI que proteger
		$loadsBootstrap = strpos($src, 'bootstrap.js') !== FALSE;
		check("themes/$t/_common/$tpl keeps the jQuery UI button after Bootstrap",
			!$loadsBootstrap || preg_match('/bootstrap\.js"><\/script>\s*<script[^>]*>[^<]*\$\.fn\.button\.noConflict\(\)/', $src) === 1);
	}
}

/* ---------------------------------- APIs obsoletas en JS propio */
$vendor = '/(bootstrap\.min\.js|jquery\.validate\.min\.js|loadingoverlay\.js|sexyalertbox[^\/]*\.js|ie8-responsive-file-warning\.js)$|libs\/js\/(jquery\/(?!jquery-upl-(edwidgets|blockUI)\.js|jquery-ui-timepicker-addon\.js)|jscalendar\/|chart\.js\/)/';
$sources = array();
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($html, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
	$path = $f->getPathname();
	$rel = substr($path, strlen($html) + 1);
	if (!preg_match('/^(libs\/js|themes|modules)\//', $rel) || preg_match($vendor, $rel)) continue;
	if (preg_match('/\.(js|tpl)$/', $rel)) $sources[$rel] = file_get_contents($path);
}
ksort($sources);
$patterns = array(
	'.bind/.unbind/.delegate/.undelegate/.live/.die' => '/(\)|\$\w*|\bjQuery)\.(bind|unbind|delegate|undelegate|live|die)\(/',
	'.size()/.andSelf()'                              => '/\.(size|andSelf)\(\)/',
	'.buttonset() (removed in jQuery UI 1.12)'        => '/\.buttonset\(/',
	'$.trim/isArray/isFunction/proxy/camelCase/...'  => '/(\$|\bjQuery)\.(trim|isArray|isFunction|type|parseJSON|isNumeric|isWindow|now|camelCase|browser|unique|holdReady|proxy)\b/',
	':first/:last/:even/:odd/:eq()/:gt()/:lt()'       => '/["\'][^"\'\n]*:(first|last|even|odd)(?![\w-])|["\'][^"\'\n]*:(eq|gt|lt)\(/',
	'.attr() of a boolean property'                   => '/\.attr\(\s*["\'](checked|disabled|selected|readonly)["\']\s*[,)]/',
	'.load/.unload/.error(function) event'            => '/\.(load|unload|error)\(\s*function/',
	'event shorthand (.click(fn)/.click() ...)'       => '/(?<!getNiceScroll\()(\)|\$\w*|\bjQuery)\.(click|change|submit|focus|blur|keyup|keydown|keypress|mouseover|mouseout|mouseenter|mouseleave|mousedown|mouseup|mousemove|hover|resize|scroll|select|dblclick|focusin|focusout|contextmenu)\(/',
	'"ready" event / $(document).on("ready")'         => '/\.on\(\s*["\']ready["\']/',
);
foreach ($patterns as $label => $re) {
	$hits = array();
	foreach ($sources as $rel => $src) {
		foreach (preg_split('/\n/', $src) as $n => $line) {
			if (preg_match('/^\s*(\/\/|\*)/', $line)) continue;  // comentarios
			if (preg_match($re, $line)) $hits[] = "$rel:".($n + 1);
		}
	}
	check("first-party JS uses no $label", count($hits) == 0, implode(' ', array_slice($hits, 0, 12)).(count($hits) > 12 ? ' ... ('.count($hits).')' : ''));
}
check('scanned first-party JS sources', count($sources) > 20, count($sources).' files');

echo $failures ? "RESULT: FAIL ($failures)\n" : "RESULT: PASS\n";
exit($failures ? 1 : 0);
