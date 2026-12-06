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
 * El listado (themes/<tema>/_common/_list.tpl) muestra un botón «Mostrar Filtro» y una flecha pequeña
 * junto a él. Solo la flecha tenía manejador de clic, así que pulsar el botón visible no hacía nada en
 * todos los reportes, libretas de direcciones y listados que usan esta plantilla. Ambos controles deben
 * abrir y cerrar la fila de filtros, y el botón de exportar, que comparte la clase CSS del botón de
 * filtro, no debe quedar enlazado a ese manejador.
 * Uso: php tests/grid_filter_button_test.php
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

    // el botón de filtro (el que se imprime cuando hay un filtro) tiene su propio id
    $hasId = (bool)preg_match('/<button[^>]*class=["\']neo-table-button-filter-left["\'][^>]*id=["\']neo-table-filter-button["\']/s', $src)
          || (bool)preg_match('/<button[^>]*id=["\']neo-table-filter-button["\'][^>]*class=["\']neo-table-button-filter-left["\']/s', $src);
    check("$theme: the filter button has the id neo-table-filter-button", $hasId);

    // el manejador de clic está enlazado a la flecha y al botón de filtro
    $bound = (bool)preg_match('/\$\(\s*["\']#neo-table-filter-button-arrow\s*,\s*#neo-table-filter-button["\']\s*\)\s*\.on\(\s*[\'"]click[\'"]/', $src)
          || (bool)preg_match('/\$\(\s*["\']#neo-table-filter-button\s*,\s*#neo-table-filter-button-arrow["\']\s*\)\s*\.on\(\s*[\'"]click[\'"]/', $src);
    check("$theme: one click handler serves the arrow and the filter button", $bound);

    // el botón de exportar conserva su propio id y no forma parte del manejador del filtro
    check("$theme: the export button is not bound to the filter handler",
        strpos($src, 'id="export_button"') !== false
        && !preg_match('/\$\([^)]*#export_button[^)]*\)\s*\.on\(\s*[\'"]click[\'"][^;]*neo-table-header-filterrow/s', $src));
}

// La fila de filtros era un recuadro blanco flotante del tema claro (table.css, position absolute, fondo #fff):
// en el tema oscuro de Tlania sus etiquetas claras quedaban sobre blanco y el recuadro cubría la tabla.
// tania.css debe dibujarla dentro del flujo de la página con los tokens del tema.
$css = file_get_contents(dirname(__DIR__).'/framework/html/themes/tania3/css/tania.css');
$hasRule = (bool)preg_match('/#neo-table-header-filterrow\s*\{[^}]*position:\s*static[^}]*\}/s', $css);
check('tania3: the filter row is drawn in the page flow (position: static)', $hasRule);
check('tania3: the filter row uses the theme surface and text tokens',
    (bool)preg_match('/#neo-table-header-filterrow\s*\{[^}]*var\(--tl-surface-overlay\)[^}]*var\(--tl-text\)[^}]*\}/s', $css));
check('tania3: the filter row is opaque', (bool)preg_match('/#neo-table-header-filterrow\s*\{[^}]*opacity:\s*1\b[^}]*\}/s', $css));

echo $failures === 0 ? "RESULT: all passed\n" : "RESULT: $failures failed\n";
exit($failures === 0 ? 0 : 1);
