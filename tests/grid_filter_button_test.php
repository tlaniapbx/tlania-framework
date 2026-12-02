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
 * The list grid (themes/<theme>/_common/_list.tpl) shows a "Mostrar Filtro" button and a small arrow
 * next to it. Only the arrow had a click handler, so pressing the visible button did nothing on every
 * report, address book and grid that uses this template (found while writing the web manual). Both
 * controls must open and close the filter row, and the export button, which shares the CSS class of
 * the filter button, must not be bound to it.
 * Usage: php tests/grid_filter_button_test.php
 */
$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL'), ": $name", ($ok || $detail === '' ? '' : " ($detail)"), "\n";
    if (!$ok) $failures++;
}

$themes = array('tania3', 'tania2', 'tania', 'farsi_rtl');
foreach ($themes as $theme) {
    $file = dirname(__DIR__)."/framework/html/themes/$theme/_common/_list.tpl";
    $src = file_get_contents($file);
    check("$theme: _list.tpl readable", $src !== false && $src !== '');
    if ($src === false || $src === '') continue;

    // the filter button (the one printed when there is a filter) gets its own id
    $hasId = (bool)preg_match('/<button[^>]*class=["\']neo-table-button-filter-left["\'][^>]*id=["\']neo-table-filter-button["\']/s', $src)
          || (bool)preg_match('/<button[^>]*id=["\']neo-table-filter-button["\'][^>]*class=["\']neo-table-button-filter-left["\']/s', $src);
    check("$theme: the filter button has the id neo-table-filter-button", $hasId);

    // the click handler is bound to the arrow and to the filter button
    $bound = (bool)preg_match('/\$\(\s*["\']#neo-table-filter-button-arrow\s*,\s*#neo-table-filter-button["\']\s*\)\s*\.on\(\s*[\'"]click[\'"]/', $src)
          || (bool)preg_match('/\$\(\s*["\']#neo-table-filter-button\s*,\s*#neo-table-filter-button-arrow["\']\s*\)\s*\.on\(\s*[\'"]click[\'"]/', $src);
    check("$theme: one click handler serves the arrow and the filter button", $bound);

    // the export button keeps its own id and is not part of the filter handler
    check("$theme: the export button is not bound to the filter handler",
        strpos($src, 'id="export_button"') !== false
        && !preg_match('/\$\([^)]*#export_button[^)]*\)\s*\.on\(\s*[\'"]click[\'"][^;]*neo-table-header-filterrow/s', $src));
}

// The filter row was a floating white box of the light theme (table.css, position absolute, background #fff):
// on the dark Tlania theme its light labels sat on white and the box covered the table. tania.css must
// draw it in the flow of the page with the theme tokens.
$css = file_get_contents(dirname(__DIR__).'/framework/html/themes/tania3/css/tania.css');
$hasRule = (bool)preg_match('/#neo-table-header-filterrow\s*\{[^}]*position:\s*static[^}]*\}/s', $css);
check('tania3: the filter row is drawn in the page flow (position: static)', $hasRule);
check('tania3: the filter row uses the theme surface and text tokens',
    (bool)preg_match('/#neo-table-header-filterrow\s*\{[^}]*var\(--tl-surface-overlay\)[^}]*var\(--tl-text\)[^}]*\}/s', $css));
check('tania3: the filter row is opaque', (bool)preg_match('/#neo-table-header-filterrow\s*\{[^}]*opacity:\s*1\b[^}]*\}/s', $css));

echo $failures === 0 ? "RESULT: all passed\n" : "RESULT: $failures failed\n";
exit($failures === 0 ? 0 : 1);
