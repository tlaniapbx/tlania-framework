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
 * Ayuda web en español (falla SIS-009):
 *  - cada módulo del framework con menú tiene help/es.hlp, y el visor elige es.hlp
 *    cuando el idioma de la interfaz es «es» (en.hlp sigue siendo la opción en inglés);
 *  - el índice de la ayuda (frameLeft.php) muestra los nombres de menú traducidos;
 *  - la ayuda en español no contiene frases en inglés ni marcas ajenas.
 *
 * Ejecutar: php tests/help_es_test.php
 * Imprime PASS/FAIL por cada verificación y termina con 1 si alguna falla.
 */

error_reporting(E_ALL);

$HTML = dirname(__DIR__).'/framework/html';
$failures = 0;

function check($bCondition, $sLabel)
{
    global $failures;
    print ($bCondition ? 'PASS' : 'FAIL').": $sLabel\n";
    if (!$bCondition) $failures++;
}

/* Módulos con menú propio (los que empiezan con «_» son bibliotecas sin pantalla). */
$modules = array();
foreach (glob("$HTML/modules/*", GLOB_ONLYDIR) as $dir) {
    if (basename($dir)[0] != '_') $modules[] = basename($dir);
}
check(count($modules) >= 5, 'framework modules found ('.implode(',', $modules).')');

/* Ayudas generales en help/content que corresponden a menús vigentes de Tlania
   (webmail lo define tlania-email_admin). a2b, ari, crm, fop y openfire no existen en Tlania. */
$contentIds = array('webmail');

$spanishFiles = array();
foreach ($modules as $m) {
    $f = "$HTML/modules/$m/help/es.hlp";
    check(is_file($f), "$m: help/es.hlp exists");
    if (is_file($f)) $spanishFiles[] = $f;
}
foreach ($contentIds as $id) {
    $f = "$HTML/help/content/es_$id.hlp";
    check(is_file($f), "help/content/es_$id.hlp exists");
    if (is_file($f)) $spanishFiles[] = $f;
}

/* Frases que delatan texto sin traducir, anglicismos de la ayuda heredada o marcas ajenas. */
$english = '/\b(the|and|click|clic(?:k)? on|Figure|allows|button|Operator|Voicemails|Flash Operator Panel|SugarCRM)\b/i';
$brands = '/' . 'is' . 'sabel|ela' . 'stix/i';  // se arma por partes para no nombrar la marca en el código
foreach ($spanishFiles as $f) {
    $rel = substr($f, strlen($HTML) + 1);
    $text = strip_tags(file_get_contents($f));
    check(!preg_match($english, $text, $mm), "$rel: no English phrases".(isset($mm[0]) ? " (found \"$mm[0]\")" : ''));
    $mm = array();
    check(!preg_match($brands, file_get_contents($f), $mm), "$rel: no foreign brand".(isset($mm[0]) ? " (found \"$mm[0]\")" : ''));
    $mm = array();
    $src = file_get_contents($f);
    check(strpos($src, '{$node_name}') !== FALSE, "$rel: keeps the {\$node_name} placeholder");
    check(substr_count($src, '{') == substr_count($src, '}'), "$rel: balanced Smarty braces");
}

/* Visor: selección del archivo de ayuda según el idioma */
$lib = "$HTML/help/help.lib.php";
check(is_file($lib), 'help/help.lib.php exists');
if (is_file($lib)) {
    require_once $lib;

    foreach ($modules as $m) {
        check(help_file_path($HTML, 'es', $m) === "$HTML/modules/$m/help/es.hlp", "$m: language es shows help/es.hlp");
        if (is_file("$HTML/modules/$m/help/en.hlp"))
            check(help_file_path($HTML, 'en', $m) === "$HTML/modules/$m/help/en.hlp", "$m: language en still shows help/en.hlp");
    }
    check(help_file_path($HTML, 'es', 'webmail') === "$HTML/help/content/es_webmail.hlp", 'webmail: language es shows es_webmail.hlp');
    check(help_file_path($HTML, 'en', 'webmail') === "$HTML/help/content/en_webmail.hlp", 'webmail: language en still shows en_webmail.hlp');
    check(help_file_path($HTML, 'fr', 'grouplist') === "$HTML/modules/grouplist/help/en.hlp", 'grouplist: language without help falls back to en.hlp');
    check(help_file_path($HTML, 'es', 'no_such_menu') === NULL, 'unknown menu: no help file');

    /* Índice: nombres de menú traducidos con el catálogo cargado */
    global $arrLang;
    include "$HTML/lang/en.lang";
    $arrLangEN = $arrLang;
    include "$HTML/lang/es.lang";
    $arrLang = array_merge($arrLangEN, $arrLang);
    require_once "$HTML/libs/misc.lib.php";
    $menus = array(
        'system'           => array('Name' => 'System', 'IdParent' => '', 'HasChild' => TRUE),
        'group_permission' => array('Name' => 'Group Permission', 'IdParent' => 'system', 'HasChild' => FALSE),
    );
    $nodes = help_tree_nodes($menus);
    $names = array();
    foreach ($nodes as $n) $names[$n['id_nodo']] = $n['nombre'];
    check(($names['system'] ?? NULL) === 'Sistema', 'index: "System" is shown as "Sistema"');
    check(($names['group_permission'] ?? NULL) === 'Permisos de Grupo', 'index: "Group Permission" is shown as "Permisos de Grupo"');
    check(($nodes[0]['id_parent'] ?? NULL) === 'root' && ($nodes[0]['tipo'] ?? NULL) === 'C', 'index: top menu is a root folder node');
    check(($nodes[1]['id_parent'] ?? NULL) === 'system' && ($nodes[1]['tipo'] ?? NULL) === 'A', 'index: leaf menu keeps its parent');

    $left = file_get_contents("$HTML/help/frameLeft.php");
    check(strpos($left, 'help_tree_nodes(') !== FALSE && strpos($left, 'load_language(') !== FALSE,
        'frameLeft.php loads the language catalog and builds the index with help_tree_nodes()');
    $right = file_get_contents("$HTML/help/frameRight.php");
    check(strpos($right, 'help_file_path(') !== FALSE, 'frameRight.php chooses the file with help_file_path()');
}

// Los textos fijos del visor salen del catálogo, y los archivos de menús que Tlania ya no tiene se quitaron.
$es = array(); $arrLangModule = array();
$arrLang = array(); include "$HTML/lang/es.lang"; $es = $arrLang;
foreach (array('HELP' => 'Ayuda', 'Help Window' => 'Ventana de ayuda',
               'The help file for selected menu does not exist.' => 'No hay ayuda para el menú seleccionado.',
               'The selected menu is not valid.' => 'El menú seleccionado no es válido.') as $k => $v)
    check(($es[$k] ?? NULL) === $v, "es.lang: \"$k\" => \"$v\"");
$right = file_get_contents("$HTML/help/frameRight.php");
check(strpos($right, "_tr('The help file for selected menu does not exist.')") !== FALSE
    && strpos($right, "_tr('The selected menu is not valid.')") !== FALSE, 'frameRight.php translates its messages');
check(strpos(file_get_contents("$HTML/help/index.php"), "_tr('Help Window')") !== FALSE, 'help/index.php translates the window title');
foreach (array('a2b', 'ari', 'crm', 'en_a2b_admin', 'es_a2b_admin', 'en_a2b_agent', 'es_a2b_agent', 'en_a2b_customer',
               'es_a2b_customer', 'en_fop', 'es_fop', 'en_openfire', 'es_openfire') as $f)
    check(!file_exists("$HTML/help/content/$f.hlp"), "help/content/$f.hlp (menu not in Tlania) is removed");

/* Imágenes de la ayuda en español: existen y son capturas de Tlania (tomadas del manual),
   no las capturas heredadas. REUSE.toml anota cada una con el titular de Tlania. */
$reuse = file_get_contents(dirname(__DIR__).'/REUSE.toml');
$tlaniaHolder = 'SPDX-FileCopyrightText = "2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>"';
$tlaniaImages = array();
foreach (preg_split('/^\[\[annotations\]\]$/m', $reuse) as $block) {
    if (strpos($block, $tlaniaHolder."\n") === FALSE) continue;
    preg_match_all('/"(framework\/html\/[^"*]+\.png)"/', $block, $mm);
    foreach ($mm[1] as $p) $tlaniaImages[$p] = TRUE;
}
$nImages = 0;
foreach ($spanishFiles as $f) {
    $rel = substr($f, strlen($HTML) + 1);
    $base = (strpos($rel, 'help/content/') === 0) ? '' : dirname(dirname($rel));
    preg_match_all('/<img\s[^>]*src="([^"]+)"/', file_get_contents($f), $mm);
    foreach ($mm[1] as $src) {
        $nImages++;
        // Las rutas son relativas a help/ (el visor está en /help/frameRight.php).
        $path = 'framework/html/'.str_replace(array('../', '{$node_id}'), array('', basename($base)), $src);
        check(is_file(dirname(__DIR__)."/$path"), "$rel: image $path exists");
        check(isset($tlaniaImages[$path]), "$rel: image $path is a Tlania screenshot (REUSE.toml)");
        $size = @getimagesize(dirname(__DIR__)."/$path");
        check($size && $size[0] <= 900, "$rel: image $path is at most 900 px wide");
    }
}
check($nImages >= 8, "Spanish help shows the Tlania screenshots ($nImages images)");
check(preg_match('/<img\s[^>]*es_hlp_userlist\.png/', file_get_contents("$HTML/modules/userlist/help/es.hlp")) === 1,
    'userlist: es.hlp shows the user list screenshot');

print $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
