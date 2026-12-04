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
 * MIE-002: Mi extensión > Ajustes abre index.php?menu=userlist&action=edit_userExtension&rawmode=yes en una
 * ventana aparte. Su plantilla (modules/userlist/themes/default/edit_userExtension.tpl) solo cargaba styles.css
 * y help.css, así que la ventana salía sin el tema de Tlania (fondo blanco, controles antiguos). La plantilla debe
 * cargar las mismas hojas de estilo del tema que la página principal (themes/tania3/_common/index.tpl), en el
 * mismo orden, aplicar el modo claro u oscuro guardado y usar la clase page-body a la que se dirige tania.css.
 * Uso: php tests/userlist_userextension_theme_test.php   (termina con 1 ante cualquier FAIL)
 */
$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL'), ": $name", ($ok || $detail === '' ? '' : " ($detail)"), "\n";
    if (!$ok) $failures++;
}

$html = dirname(__DIR__).'/framework/html';
$main = file_get_contents("$html/themes/tania3/_common/index.tpl");
$popup = file_get_contents("$html/modules/userlist/themes/default/edit_userExtension.tpl");
check('both templates are readable', $main !== false && $popup !== false);

preg_match_all('#href="\{\$WEBPATH\}themes/\{\$THEMENAME\}/([^"]+\.css)"#', $main, $m);
$sheets = $m[1];
check('the main page loads the theme stylesheets', in_array('css/tania.css', $sheets) && in_array('css/tania-tokens.css', $sheets));

$last = -1; $missing = array(); $order = TRUE;
foreach ($sheets as $s) {
    $pos = strpos($popup, 'themes/{$THEMENAME}/'.$s.'"');
    if ($pos === FALSE) { $missing[] = $s; continue; }
    if ($pos < $last) $order = FALSE;
    $last = $pos;
}
check('the popup loads every theme stylesheet of the main page', !$missing, implode(', ', $missing));
check('the popup loads them in the same order', $order);
check('the popup applies the saved light/dark mode',
    strpos($popup, 'data-tlania-theme=') !== FALSE && strpos($popup, "localStorage.getItem('tlania-theme')") !== FALSE);
check('the popup body has the page-body class used by tania.css',
    (bool)preg_match('/<body[^>]*class="[^"]*\bpage-body\b/', $popup));
check('the popup still prints the form content', substr_count($popup, '{$CONTENT}') === 2);


// En modo oscuro las tablas salían blancas, los títulos de sección casi no se leían y «Guardar» se encimaba
// al título: las reglas de tania.css que pasan tabForm, legend y los botones a los tokens --tl-* se dirigen a
// .main-content, el contenedor de la página principal, y la ventana no lo tenía.
$menu = file_get_contents("$html/themes/tania3/_common/_menu.tpl");
$css = file_get_contents("$html/themes/tania3/css/tania.css");
check('the main page wraps modules in main-content > neo-contentbox',
    strpos($menu, '<div class="main-content">') !== FALSE && strpos($menu, '<div id="neo-contentbox">') !== FALSE);
check('tania.css themes tabForm tables and legends inside main-content',
    strpos($css, 'body.page-body .main-content table.tabForm') !== FALSE
    && strpos($css, 'body.page-body .main-content legend') !== FALSE);
$tail = substr($popup, strrpos($popup, '{else}'));
$open = strpos($tail, '<div class="main-content">');
$box = strpos($tail, '<div id="neo-contentbox">');
$title = strpos($tail, 'class="moduleTitle"');
$content = strpos($tail, '{$CONTENT}');
check('the popup wraps the title and the form in main-content > neo-contentbox',
    $open !== FALSE && $box !== FALSE && $title !== FALSE && $content !== FALSE
    && $open < $box && $box < $title && $title < $content);
check('the tania3 branch of the popup closes every div it opens', substr_count($tail, '<div') === substr_count($tail, '</div>'));

echo $failures === 0 ? "RESULT: all passed\n" : "RESULT: $failures failed\n";
exit($failures === 0 ? 0 : 1);
