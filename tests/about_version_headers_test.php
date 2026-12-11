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
 * A7-03: la tabla del diálogo «Versión» (menú ?) tenía las cabeceras fijas en inglés «Name» y
 * «Package Name» en dos columnas contiguas (la primera es la sangría de las filas), que se leían
 * «NamePackage Name». Las cabeceras salen traducidas: sangría vacía, «Paquete», «Versión», «Revisión»;
 * en inglés «Package», «Version», «Release». Las cuatro columnas y el resto del diálogo no cambian.
 * Uso: php tests/about_version_headers_test.php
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

$scratch = sys_get_temp_dir().'/about_version_headers_test.'.getmypid();
@mkdir("$scratch/c", 0700, TRUE);
@mkdir("$scratch/k", 0700, TRUE);

/* cabeceras <th> del diálogo para un idioma */
function version_headers($lang, $html, $scratch)
{
    global $arrLang;
    $arrLang = array();
    include "$html/lang/$lang.lang";
    $smarty = getSmarty('farsi_rtl', $html);
    $smarty->setCompileDir("$scratch/c");
    $smarty->setCacheDir("$scratch/k");
    $smarty->assign('module_name', '_tlaniautils');
    $json = json_decode(@handleJSON_dialogRPM($smarty, "$html/modules/_tlaniautils/themes/default", '_tlaniautils'), TRUE);
    $out = isset($json['message']['html']) ? $json['message']['html'] : '';
    preg_match('/<thead>(.*?)<\/thead>/s', $out, $m);
    preg_match_all('/<th[^>]*>(.*?)<\/th>/s', isset($m[1]) ? $m[1] : '', $th);
    return array(array_map('trim', $th[1]), $json, $out);
}

list($es, $json, $out) = version_headers('es', $html, $scratch);
check('es: headers are blank, Paquete, Versión, Revisión',
    $es === array('', 'Paquete', 'Versión', 'Revisión'), json_encode($es, JSON_UNESCAPED_UNICODE));
check('es: no untranslated «Name» or «Package Name» header', !preg_grep('/Name/', $es));
check('es: dialog title kept', isset($json['message']['title']) && $json['message']['title'] === 'Detalles de las versiones de los paquetes');
check('es: text/html mode switch kept', strpos($out, 'Modo Texto') !== FALSE && strpos($out, 'id="rpminfo_textmode"') !== FALSE);
check('es: four columns kept for the rows filled by rpms_version.js', substr_count($out, '<td>&nbsp;</td>') == 4
    && strpos($out, "colspan='4'") !== FALSE);

list($en) = version_headers('en', $html, $scratch);
check('en: headers are blank, Package, Version, Release',
    $en === array('', 'Package', 'Version', 'Release'), json_encode($en));

array_map('unlink', glob("$scratch/[ck]/*") ?: array());
@rmdir("$scratch/c"); @rmdir("$scratch/k"); @rmdir($scratch);
echo $failures ? "RESULT: FAIL ($failures)\n" : "RESULT: PASS\n";
exit($failures ? 1 : 0);
