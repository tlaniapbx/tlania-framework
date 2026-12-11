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
 * REP-018 (registro de fallas de la interfaz, tlania-docs): en Reportes › Llamadas perdidas, los campos
 * Fecha Inicio y Fecha Fin llevan fecha y hora («06 dic 2026 00:00») y el ancho fijo de 10em del campo
 * cortaba la hora. Un campo de fecha con hora (INPUT_EXTRA_PARAM TIME) mide 13em; un campo solo de fecha
 * sigue midiendo 10em. Se comprueba el campo visible con y sin meses traducidos (es y en).
 *
 * Uso: php tests/form_datetime_width_test.php
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL'), ": $name", ($ok || $detail === '' ? '' : " ($detail)"), "\n";
    if (!$ok) $failures++;
}

$root = dirname(__DIR__).'/framework/html';
chdir($root);
require_once 'libs/misc.lib.php';
require_once 'libs/paloSantoForm.class.php';

class DateWidthProbe extends paloForm
{
    function render($name, $value, $extra)
    {
        $vars = array('INPUT_TYPE' => 'DATE', 'INPUT_EXTRA_PARAM' => $extra);
        $e = htmlentities($value, ENT_COMPAT, 'UTF-8');
        return $this->_form_widget_DATE(TRUE, $name, $value, $vars, $name, $e, '');
    }
}

function render_with($lang, $name, $value, $extra)
{
    global $arrLang;
    $arrLang = array();
    include "lang/$lang.lang";
    $smarty = NULL;
    $f = new DateWidthProbe($smarty, array());
    return $f->render($name, $value, $extra);
}

/* Ancho (style width) del único <input> visible del HTML, o NULL. */
function visible_width($html)
{
    $doc = new DOMDocument();
    @$doc->loadHTML('<?xml encoding="UTF-8"?><body>'.$html.'</body>');
    $widths = array();
    foreach ($doc->getElementsByTagName('input') as $el) {
        if ($el->getAttribute('type') === 'hidden') continue;
        $widths[] = preg_match('/(?:^|;)\s*width:\s*([^;]+)/', $el->getAttribute('style'), $m) ? trim($m[1]) : '';
    }
    return count($widths) === 1 ? $widths[0] : NULL;
}

$datetime = array('TIME' => true, 'FORMAT' => '%d %b %Y %H:%M');   // Llamadas perdidas (tlania-reports, missed_calls)
foreach (array('es', 'en') as $lang) {
    $w = visible_width(render_with($lang, 'date_start', '06 Dec 2026 00:00', $datetime));
    check("$lang: a date and time field is 13em wide, room for «06 dic 2026 00:00»", $w === '13em', var_export($w, TRUE));
    $w = visible_width(render_with($lang, 'date_start', '06 Dec 2026', ''));
    check("$lang: a date-only field keeps its 10em width", $w === '10em', var_export($w, TRUE));
    $w = visible_width(render_with($lang, 'date_start', '06 Dec 2026', array('FORMAT' => '%d %b %Y')));
    check("$lang: a date-only field with an explicit format keeps its 10em width", $w === '10em', var_export($w, TRUE));
}

echo $failures === 0 ? "RESULT: all passed\n" : "RESULT: $failures failed\n";
exit($failures === 0 ? 0 : 1);
