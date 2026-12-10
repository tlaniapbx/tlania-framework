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
 * Los temas incluyen solo código redistribuible y arte de Tlania:
 * - no queda ningún archivo del tema de administración Neon (licencia de Envato), GSAP (licencia gratuita de GreenSock),
 *   lottie ni la fuente IRANSans (comercial), y ningún archivo incluido los menciona;
 * - cada tema tiene el CSS estándar de Bootstrap 3.4.1, su propia estructura (css/tlania-shell.css,
 *   js/tlania-shell.js) y los archivos del logotipo de Tlania en images/tlania/;
 * - farsi_rtl usa Vazirmatn (OFL-1.1) e incluye su OFL.txt;
 * - no queda ningún archivo de logotipo de un producto anterior (Elastix, PaloSanto, los logotipos renombrados tlania_logo_mini*; los
 *   nombres de archivo con el nombre del producto anterior ya los rechaza tests/no_issabel_test.sh), y
 *   el script de cambio de marca en tiempo de ejecución (tania-brand.js) ya no existe;
 * - cada hoja de estilos, script e imagen que una plantilla de tema carga de su propio tema existe.
 * Uso: php tests/theme_licensing_test.php
 *      JS_HTML=<directorio html del framework> php tests/theme_licensing_test.php
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) { $failures++; }
}
$html = getenv('JS_HTML') ? rtrim(getenv('JS_HTML'), '/') : dirname(__DIR__).'/framework/html';
// temas de este repositorio (tlania y tlania3 vienen en el paquete tlania-theme, con sus propias pruebas)
$themes = array('farsi_rtl');

$files = array();
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($html, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) $files[] = substr($f->getPathname(), strlen($html) + 1);
sort($files);

/* --------------------------------------------- componentes no redistribuibles */
$badName = '/(^|\/)(neon-[\w-]+\.(css|js)|joinable\.js|resizeable\.js|gsap\/|[\w-]*gsap[\w-]*\.js|lottie[\w.-]*\.js|animTlania\.json|purple(-login)?\.css|[^\/]*IRANSans[^\/]*|irsns\.\w+)$/i';
$hits = array_values(array_filter($files, function ($f) use ($badName) { return preg_match($badName, $f) === 1; }));
check('no Neon, GSAP, lottie or IRANSans file is shipped', count($hits) == 0, implode(', ', array_slice($hits, 0, 10)));

$words = '/\b(neon-(core|theme|forms|custom|api|login|demo)|Laborator|TweenMax|TweenLite|TimelineMax|GreenSock|IRANSans|irsns|bodymovin)\b/i';
$hits = array();
foreach ($files as $f) {
	if (!preg_match('/\.(css|js|tpl|php|html|json)$/', $f)) continue;
	if (preg_match($words, (string)file_get_contents("$html/$f"), $m)) $hits[] = "$f ({$m[0]})";
}
check('no shipped file mentions Neon, GSAP, lottie or IRANSans', count($hits) == 0, implode(', ', array_slice($hits, 0, 10)));

/* ---------------------------------------------------- por tema: base y estructura */
$bootstrapCss = 'd170052c16caec3810f2dee6456539045d8e326f6d8ed7c7f78e59ed34de348a';
foreach ($themes as $t) {
	$d = "$html/themes/$t";
	check("themes/$t/css/bootstrap.css is the official Bootstrap 3.4.1 dist CSS",
		is_file("$d/css/bootstrap.css") && hash_file('sha256', "$d/css/bootstrap.css") === $bootstrapCss);
	foreach (array('eot', 'svg', 'ttf', 'woff', 'woff2') as $e)
		check("themes/$t/fonts/glyphicons-halflings-regular.$e exists", is_file("$d/fonts/glyphicons-halflings-regular.$e"));
	check("themes/$t ships the own shell", is_file("$d/css/tlania-shell.css") && is_file("$d/js/tlania-shell.js"));
	$idx = (string)@file_get_contents("$d/_common/index.tpl");
	check("themes/$t/_common/index.tpl loads the shell after Bootstrap",
		preg_match('/css\/bootstrap\.css">\s*<link[^>]*css\/tlania-shell\.css"/', $idx) === 1 && strpos($idx, 'js/tlania-shell.js') !== FALSE);
	check("themes/$t/_common/_menu.tpl still calls toggle_sidebar_menu/readNoti, defined by tlania-shell.js",
		strpos((string)@file_get_contents("$d/js/tlania-shell.js"), 'window.toggle_sidebar_menu') !== FALSE
		&& strpos((string)@file_get_contents("$d/js/tlania-shell.js"), 'window.readNoti') !== FALSE);
	foreach (array('tlania-wordmark.svg', 'tlania-wordmark-light.svg', 'tlania-mark.svg', 'tlania-spinner.svg') as $a)
		check("themes/$t/images/tlania/$a exists", is_file("$d/images/tlania/$a"));
	check("themes/$t has no tania-brand.js", !is_file("$d/js/tania-brand.js"));

	// todo recurso relativo al tema que cargan sus plantillas existe
	$missing = array();
	foreach (glob("$d/_common/*.tpl") as $tpl) {
		preg_match_all('/\{\$WEBPATH\}themes\/\{\$THEMENAME\}\/([^"\'?#]+)/', (string)file_get_contents($tpl), $m);
		foreach ($m[1] as $rel) if (!is_file("$d/$rel")) $missing[] = basename($tpl).": $rel";
	}
	check("themes/$t templates load only existing theme files", count($missing) == 0, implode(', ', $missing));
}

/* ------------------------------------------------------------- fuente de farsi_rtl */
$vz = "$html/themes/farsi_rtl/fonts/vazirmatn";
$pins = array(
	'Vazirmatn-FD-Light.woff2'   => '57316b1703070f49bc052cb698dd0a3c7663ddd21a998135523d6a1c4493367f',
	'Vazirmatn-FD-Regular.woff2' => '35740bc06643a9c5121011789916894177715148cf0f7524e3579bdd0c09f8a0',
	'Vazirmatn-FD-Medium.woff2'  => 'cfecf15186f4bdbdcb4e20fd1478fab4ae7231a7b52c8bf7693500ab2eb742e9',
	'Vazirmatn-FD-Bold.woff2'    => '59df46afd2ad48ffcd19ab590b20a16a5985db3e9dc252f646814fea6709888e',
);
foreach ($pins as $f => $sum)
	check("farsi_rtl ships $f of Vazirmatn 33.003 unmodified", is_file("$vz/$f") && hash_file('sha256', "$vz/$f") === $sum);
check('farsi_rtl ships the Vazirmatn OFL.txt',
	strpos((string)@file_get_contents("$vz/OFL.txt"), 'SIL Open Font License, Version 1.1') !== FALSE);
$rtl = (string)@file_get_contents("$html/themes/farsi_rtl/css/rtl.css");
check('farsi_rtl/css/rtl.css uses the Vazirmatn web fonts', preg_match_all('/url\(\'\.\.\/fonts\/vazirmatn\/Vazirmatn-FD-\w+\.woff2\'\)/', $rtl) == 4);

/* --------------------------------------------------------- logotipos de productos anteriores */
$hits = array_values(array_filter($files, function ($f) {
	return preg_match('/\.(png|gif|jpe?g|bmp|ico|svg|webp)$/i', $f)
		&& preg_match('/(elastix|elastux|palosanto|tlania_logo_mini)/i', basename($f));
}));
check('no old product logo file remains', count($hits) == 0, implode(', ', $hits));
check('favicon.ico is the Tlania mark (an ICO, not the old PNG)',
	substr((string)@file_get_contents("$html/favicon.ico"), 0, 4) === "\x00\x00\x01\x00");
// el diálogo elige el logotipo instalado por el tema (tests/about_logo_test.php)
check('the about dialog shows the Tlania wordmark',
	strpos((string)@file_get_contents("$html/modules/_tlaniautils/libs/tlaniautils.lib.php"), "'images/tlania/tlania-wordmark.svg'") !== FALSE
	&& strpos((string)@file_get_contents("$html/modules/_tlaniautils/themes/default/_aboutus.tpl"), '{$ABOUT_LOGO}') !== FALSE);

echo $failures ? "RESULT: FAIL ($failures)\n" : "RESULT: PASS\n";
exit($failures ? 1 : 0);
