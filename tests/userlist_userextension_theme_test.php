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
 * ventana aparte. Su plantilla (modules/userlist/themes/default/edit_userExtension.tpl) debe cargar las mismas
 * hojas de estilo que la página principal de los temas tlania y tlania3 (paquete tlania-theme,
 * themes/<tema>/_common/index.tpl), en el mismo orden, entrar en modo oscuro (data-tl-mode="dark") solo con
 * tlania3 y envolver el formulario en main-content > neo-contentbox > neo-module-content, donde
 * tlania-legacy.css da estilo a tabForm, leyendas y botones.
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
$popup = file_get_contents("$html/modules/userlist/themes/default/edit_userExtension.tpl");
check('the popup template is readable', $popup !== false);

// hojas de estilo del tema en themes/tlania/_common/index.tpl (tlania-theme), en su orden
$sheets = array('css/bootstrap.css', 'css/tlania-fonts.css', 'css/tlania-shell.css', 'css/font-awesome-animation.min.css',
    'css/tlania-tokens.css', 'css/tlania-layout.css', 'css/tlania-components.css', 'css/tlania-legacy.css',
    'css/tlania-modules.css', 'css/tlania-dark.css');
preg_match_all('#href="\{\$path\}themes/\{\$THEMENAME\}/([^"]+)"#', $popup, $m);
check('the popup loads exactly the theme stylesheets of the main page, in the same order',
    $m[1] === $sheets, implode(', ', $m[1]));
check('the popup links no stylesheet of the retired tania themes', strpos($popup, 'tania') === FALSE);
check('the popup turns on the dark mode only for tlania3',
    strpos($popup, '<html{if $THEMENAME eq \'tlania3\'} data-tl-mode="dark"{/if}>') !== FALSE);
check('the popup no longer reads the light/dark choice of the retired themes',
    strpos($popup, 'data-tlania-theme') === FALSE && strpos($popup, "localStorage.getItem('tlania-theme')") === FALSE);
check('the popup body has the page-body class of the main page',
    (bool)preg_match('/<body[^>]*class="[^"]*\bpage-body\b/', $popup));
check('the popup still prints the form content', substr_count($popup, '{$CONTENT}') === 2);

$tail = substr($popup, strrpos($popup, '{else}'));
$open = strpos($tail, '<div class="main-content">');
$box = strpos($tail, '<div id="neo-contentbox">');
$mod = strpos($tail, '<div class="neo-module-content">');
$title = strpos($tail, 'class="moduleTitle"');
$content = strpos($tail, '{$CONTENT}');
check('the popup wraps the title and the form in main-content > neo-contentbox > neo-module-content',
    $open !== FALSE && $box !== FALSE && $mod !== FALSE && $title !== FALSE && $content !== FALSE
    && $open < $box && $box < $mod && $mod < $title && $title < $content);
check('the theme branch of the popup closes every div it opens', substr_count($tail, '<div') === substr_count($tail, '</div>'));

echo $failures === 0 ? "RESULT: all passed\n" : "RESULT: $failures failed\n";
exit($failures === 0 ? 0 : 1);
