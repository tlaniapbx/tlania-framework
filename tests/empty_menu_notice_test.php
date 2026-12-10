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
 * Recorrido alpha.6, falla A-05: un usuario cuyo grupo no tiene permisos veía la página en blanco
 * «FATAL: Unable to render with empty menu!» (die() en paloSantoNavigation::renderMenuTemplates()).
 * Ahora recibe un aviso traducido con el aspecto del tema (hojas de estilo del inicio de sesión del
 * tema activo) y un botón para cerrar sesión (index.php?logout=yes).
 *
 * renderMenuTemplates() termina la petición, así que cada caso se ejecuta en un proceso PHP hijo.
 *
 *   php tests/empty_menu_notice_test.php
 */
error_reporting(E_ALL);
$repo = dirname(__DIR__);
$html = "$repo/framework/html";
$pass = 0; $fail = 0;
function check($ok, $msg) { global $pass, $fail; if ($ok) { $pass++; echo "PASS: $msg\n"; } else { $fail++; echo "FAIL: $msg\n"; } }

/* Ejecuta renderMenuTemplates() con un menú vacío y el catálogo del idioma indicado */
function render_empty_menu($lang)
{
    global $html;
    $code = '
        error_reporting(E_ALL);
        chdir($argv[1]);
        global $arrLang;
        require "lang/en.lang";
        $en = $arrLang;
        if ($argv[2] !== "en") { require "lang/".$argv[2].".lang"; $arrLang = array_merge($en, $arrLang); }
        function _tr($s) { global $arrLang; return isset($arrLang[$s]) ? $arrLang[$s] : $s; }
        $GLOBALS["arrConf"] = array("mainTheme" => "tlania");
        require "libs/paloSantoNavigation.class.php";
        class StubSmarty { function assign($a, $b = null) {} }
        $smarty = new StubSmarty();
        $nav = new paloSantoNavigation(array(), $smarty);
        $nav->renderMenuTemplates();
        echo "\nNOT-TERMINATED";
    ';
    $out = array();
    exec(sprintf('%s -d display_errors=1 -r %s %s %s 2>&1', escapeshellarg(PHP_BINARY),
        escapeshellarg($code), escapeshellarg($html), escapeshellarg($lang)), $out, $rc);
    return implode("\n", $out);
}

$es = render_empty_menu('es');
check(strpos($es, 'FATAL') === false, 'A-05: no "FATAL: Unable to render with empty menu!" text');
check(strpos($es, 'Su grupo no tiene permisos') !== false, 'A-05: Spanish notice "Su grupo no tiene permisos..."');
check(strpos($es, 'href="index.php?logout=yes"') !== false && strpos($es, 'Cerrar Sesión') !== false,
    'A-05: the notice has a "Cerrar Sesión" button to index.php?logout=yes');
check(strpos($es, 'themes/tlania/css/tlania-login.css') !== false, 'A-05: the notice uses the active theme stylesheets');
check(stripos($es, '<!DOCTYPE html>') === 0 && strpos($es, '</html>') !== false, 'A-05: the notice is a complete HTML page');
check(strpos($es, 'NOT-TERMINATED') === false, 'A-05: the request still ends after the notice (no shell without a menu)');
check(!preg_match('/(Warning|Notice|Deprecated|Fatal error)/', $es), 'A-05: no PHP warnings in the notice');

$en = render_empty_menu('en');
check(strpos($en, 'Your group has no permissions') !== false && strpos($en, 'Logout') !== false,
    'A-05: English notice when the language is English');

echo "RESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
