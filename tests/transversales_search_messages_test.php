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
 * Recorrido alpha.6, falla T6-06: con el idioma español, el aviso para lectores de pantalla del
 * buscador de módulos decía «No search results.» (textos de jQuery UI autocomplete sin traducir).
 * paloSantoNavigation::putHEAD_JQUERY_HTML() agrega, después de jQuery UI, los avisos traducidos
 * (sin resultados, un resultado, varios resultados) para todo autocompletado de la página.
 * Se conserva lo anterior: las etiquetas de jQuery y jQuery UI siguen en HEADER_LIBS_JQUERY y, en
 * inglés, los avisos son los de jQuery UI.
 * La parte que ejecuta el script generado necesita node; sin node se omite (SKIP).
 *
 *   php tests/transversales_search_messages_test.php
 */
error_reporting(E_ALL);
$pass = 0; $fail = 0;
function check($ok, $msg, $detail = '')
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "PASS: $msg\n"; } else { $fail++; echo "FAIL: $msg".($detail === '' ? '' : " ($detail)")."\n"; }
}

$html = dirname(__DIR__).'/framework/html';

/* HEADER_LIBS_JQUERY con el catálogo del idioma indicado (proceso hijo: cada idioma por separado) */
function header_libs($lang)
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
        $GLOBALS["arrConf"] = array("mainTheme" => "tlania", "basePath" => $argv[1]);
        require "libs/paloSantoNavigation.class.php";
        class StubSmarty { public $v = array(); function assign($a, $b = null) { $this->v[$a] = $b; } }
        $smarty = new StubSmarty();
        $nav = new paloSantoNavigation(array(), $smarty);
        $nav->putHEAD_JQUERY_HTML();
        echo $smarty->v["HEADER_LIBS_JQUERY"];
    ';
    return (string)shell_exec(sprintf('%s -d display_errors=1 -r %s %s %s 2>&1', escapeshellarg(PHP_BINARY),
        escapeshellarg($code), escapeshellarg($html), escapeshellarg($lang)));
}

$es = header_libs('es');
$en = header_libs('en');
$posUi = strpos($es, 'jquery-ui-1.14.2.min.js');
$posMsg = strpos($es, 'No hay resultados de búsqueda.');
check($posMsg !== FALSE, 'T6-06: the Spanish header carries «No hay resultados de búsqueda.»', substr($es, 0, 200));
check($posUi !== FALSE && $posMsg !== FALSE && $posMsg > $posUi, 'T6-06: the messages come after jQuery UI is loaded');
check(strpos($es, 'No search results.') === FALSE, 'T6-06: no English «No search results.» in Spanish');
check(strpos($es, 'jquery-3.7.1.min.js') !== FALSE && $posUi !== FALSE, 'jQuery and jQuery UI tags are still in HEADER_LIBS_JQUERY');
check(strpos($en, 'No search results.') !== FALSE, 'in English the messages are the jQuery UI ones');
check(!preg_match('/(Warning|Notice|Deprecated|Fatal error)/', $es.$en), 'no PHP warnings');

if (trim((string)shell_exec('command -v node 2>/dev/null')) === '') {
    echo "SKIP: node is not installed; JavaScript checks not run\n";
} elseif (!preg_match_all('#<script>(.*?)</script>#s', $es, $m) || !count($m[1])) {
    check(FALSE, 'T6-06: an inline script sets the messages');
} else {
    $dir = trim(shell_exec('mktemp -d '.escapeshellarg(sys_get_temp_dir().'/transversales_msgs.XXXXXX')));
    file_put_contents("$dir/inline.js", implode("\n", $m[1]));
    file_put_contents("$dir/run.js", '
        var fs = require("fs");
        var jQuery = { ui: { autocomplete: function () {} } };
        jQuery.ui.autocomplete.prototype.options = { messages: { noResults: "No search results." } };
        new Function("window", "jQuery", "$", fs.readFileSync(process.argv[2], "utf8"))({ jQuery: jQuery }, jQuery, jQuery);
        var msg = jQuery.ui.autocomplete.prototype.options.messages;
        console.log(JSON.stringify({ none: msg.noResults, one: msg.results(1), three: msg.results(3) }));
    ');
    $out = json_decode(trim((string)shell_exec('node '.escapeshellarg("$dir/run.js").' '.escapeshellarg("$dir/inline.js").' 2>&1')), TRUE);
    exec('rm -rf '.escapeshellarg($dir));
    check(is_array($out) && $out['none'] === 'No hay resultados de búsqueda.', 'T6-06: noResults is Spanish', json_encode($out, JSON_UNESCAPED_UNICODE));
    check(is_array($out) && $out['one'] === 'Hay 1 resultado disponible; use las flechas arriba y abajo para navegar.',
        'T6-06: one result is announced in Spanish', json_encode($out, JSON_UNESCAPED_UNICODE));
    check(is_array($out) && $out['three'] === 'Hay 3 resultados disponibles; use las flechas arriba y abajo para navegar.',
        'T6-06: several results are announced in Spanish', json_encode($out, JSON_UNESCAPED_UNICODE));
}

echo "RESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
