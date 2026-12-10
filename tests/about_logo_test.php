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
 * A7-05: el logotipo de «Acerca de Tlania» apuntaba siempre a
 * themes/<tema>/images/tlania/tlania-wordmark.svg, que el tema tlania (paquete tlania-theme) no
 * instala: 404 e icono de imagen rota. El diálogo usa el primer logotipo que el tema activo sí
 * instala (tlania-wordmark.svg, luego logo/logo-horizontal.svg) y, si no hay ninguno, el nombre
 * del producto en texto, sin etiqueta <img>. El título lleva $arrConf['tlania_version'].
 * Uso: php tests/about_logo_test.php
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL'), ": $name", ($ok || $detail === '' ? '' : " ($detail)"), "\n";
    if (!$ok) $failures++;
}

$top = dirname(__DIR__);
$html = "$top/framework/html";
chdir($html);
require_once "$html/libs/misc.lib.php";
require_once "$html/modules/_tlaniautils/index.php";
require_once "$html/modules/_tlaniautils/libs/tlaniautils.lib.php";
preg_match_all('/^defined\(\'PRODUCT_\w+\'\) \|\| define\(.*\);$/m', file_get_contents("$html/configs/default.conf.php"), $m);
foreach ($m[0] as $line) eval($line);

$scratch = sys_get_temp_dir().'/about_logo_test.'.getmypid();
$root = "$scratch/html";
@mkdir("$scratch/c", 0700, TRUE);
@mkdir("$scratch/k", 0700, TRUE);
@mkdir("$root/themes/tlania/images/tlania/logo", 0700, TRUE);

$GLOBALS['arrLang'] = array();
include "$html/lang/es.lang";

/* HTML y título del diálogo con el tema dado y la raíz web $root */
function about_dialog($theme, $root, $html, $scratch)
{
    global $arrConf;
    $arrConf = array('basePath' => $root, 'mainTheme' => $theme, 'tlania_version' => '0.1.0 alpha.7');
    $smarty = getSmarty('farsi_rtl', $html);
    $smarty->setCompileDir("$scratch/c");
    $smarty->setCacheDir("$scratch/k");
    $smarty->assign('WEBPATH', '');
    $smarty->assign('THEMENAME', $theme);
    $json = json_decode(@handleJSON_showAboutUs($smarty, "$html/modules/_tlaniautils/themes/default", '_tlaniautils'), TRUE);
    return array(isset($json['message']['html']) ? $json['message']['html'] : '',
                 isset($json['message']['title']) ? $json['message']['title'] : '');
}

// tema tlania tal como lo instala tlania-theme: solo logo/logo-horizontal.svg
touch("$root/themes/tlania/images/tlania/logo/logo-horizontal.svg");
list($out, $title) = about_dialog('tlania', $root, $html, $scratch);
check('theme without the wordmark: its installed horizontal logo is shown',
    strpos($out, 'src="themes/tlania/images/tlania/logo/logo-horizontal.svg"') !== FALSE, $out);
check('theme without the wordmark: no reference to the missing wordmark', strpos($out, 'tlania-wordmark.svg') === FALSE);
check('title carries the product version', $title === 'Acerca de Tlania 0.1.0 alpha.7', $title);

// tema que instala el wordmark (farsi_rtl de este repositorio)
touch("$root/themes/tlania/images/tlania/tlania-wordmark.svg");
list($out) = about_dialog('tlania', $root, $html, $scratch);
check('theme with the wordmark: the wordmark is shown',
    strpos($out, 'src="themes/tlania/images/tlania/tlania-wordmark.svg"') !== FALSE, $out);

// tema sin ningún logotipo: texto, sin imagen rota
list($out) = about_dialog('bare', $root, $html, $scratch);
check('theme without any logo: no <img> (no broken image)', stripos($out, '<img') === FALSE, $out);
check('theme without any logo: product name as text', strpos($out, 'Tlania PBX') !== FALSE, $out);

// nombre de tema inválido: sin ruta construida con él
list($out) = about_dialog('../x', $root, $html, $scratch);
check('invalid theme name: no <img>', stripos($out, '<img') === FALSE, $out);

check('the rest of the dialog is kept', strpos($out, 'Tlania es una Solución de Comunicaciones Unificadas') !== FALSE
    && strpos($out, "href='".PRODUCT_URL."'") !== FALSE
    && strpos($out, 'basado en <a href="https://www.issabel.org"') !== FALSE);

foreach (array("$root/themes/tlania/images/tlania/logo/logo-horizontal.svg", "$root/themes/tlania/images/tlania/tlania-wordmark.svg") as $f) @unlink($f);
foreach (array("$root/themes/tlania/images/tlania/logo", "$root/themes/tlania/images/tlania", "$root/themes/tlania/images",
               "$root/themes/tlania", "$root/themes", $root) as $d) @rmdir($d);
array_map('unlink', glob("$scratch/[ck]/*") ?: array());
@rmdir("$scratch/c"); @rmdir("$scratch/k"); @rmdir($scratch);
echo $failures ? "RESULT: FAIL ($failures)\n" : "RESULT: PASS\n";
exit($failures ? 1 : 0);
