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
 * A-07 (recorrido de la alpha.6): al elegir inglés, los textos fijos del armazón del tema («Saltar al
 * contenido», «Contraer menú», «Inicio», «Ayuda», «Notas») seguían en español. index.php los entrega al tema
 * como variables SHELL_* ya traducidas, y los catálogos es/en tienen sus claves.
 *
 * Uso: php tests/shell_strings_language_test.php   (termina con 1 ante cualquier FAIL)
 */
error_reporting(E_ALL);

$top = dirname(__DIR__);
$fails = 0;
function check($what, $ok) { global $fails; echo ($ok ? 'PASS' : 'FAIL') . ": $what\n"; if (!$ok) $fails++; }
function catalog($file) { $arrLang = NULL; include $file; return $arrLang; }

$keys = array(
    'SHELL_SKIP'     => array('Skip to content', 'Saltar al contenido'),
    'SHELL_COLLAPSE' => array('Collapse menu', 'Contraer menú'),
    'SHELL_HOME'     => array('Home', 'Inicio'),
    'SHELL_HELP'     => array('Help', 'Ayuda'),
    'SHELL_NOTES'    => array('Notes', 'Notas'),
);
$index = file_get_contents("$top/framework/html/index.php");
$es = catalog("$top/framework/html/lang/es.lang");
$en = catalog("$top/framework/html/lang/en.lang");
foreach ($keys as $var => $pair) {
    list($key, $spanish) = $pair;
    check("index.php assigns $var through _tr('$key')",
        preg_match('/assign\(\s*["\']' . $var . '["\']\s*,\s*_tr\(\s*["\']' . preg_quote($key, '/') . '["\']\s*\)/', $index) === 1);
    check("es.lang translates '$key' as '$spanish'", isset($es[$key]) && $es[$key] === $spanish);
    check("en.lang keeps '$key' in English", isset($en[$key]) && $en[$key] === $key);
}
exit($fails ? 1 : 0);
