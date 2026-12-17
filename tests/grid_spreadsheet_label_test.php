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
 * The "Spreadsheet" item of the table Download menu: paloSantoGrid passes
 * the translated label to the theme as EXPORT_SPREADSHEET and both
 * catalogs carry the key (es.lang translates it). Run: php tests/grid_spreadsheet_label_test.php
 */
$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL'), ": $name", ($ok || $detail === '' ? '' : " ($detail)"), "\n";
    if (!$ok) $failures++;
}
$root = dirname(__DIR__).'/framework/html';
$grid = file_get_contents("$root/libs/paloSantoGrid.class.php");
check('paloSantoGrid assigns EXPORT_SPREADSHEET with _tr("Spreadsheet")',
    (bool)preg_match('/->assign\(\s*"EXPORT_SPREADSHEET"\s*,\s*_tr\("Spreadsheet"\)\s*\)/', $grid));
foreach (array('en', 'es') as $lang) {
    $arrLang = array();
    include "$root/lang/$lang.lang";
    check("$lang.lang has the Spreadsheet key", isset($arrLang['Spreadsheet']) && $arrLang['Spreadsheet'] !== '');
    if ($lang == 'es')
        check('es.lang translates Spreadsheet', isset($arrLang['Spreadsheet']) && $arrLang['Spreadsheet'] == 'Hoja de cálculo');
}
echo $failures === 0 ? "tests: pass\n" : "tests: fail=$failures\n";
exit($failures === 0 ? 0 : 1);
