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
 * C-08 (recorrido alpha.6): en Reportes › Reporte CDR los campos «Fecha Inicio» y «Fecha Fin»
 * llevaban estilos en línea del tema viejo (texto marrón #840, fondo #fafafa, borde gris #999999)
 * que el tema actual no debe heredar; el tema ya da color, fondo y borde a los campos de texto.
 * Se conserva lo anterior: el ancho (10em, o 13em con hora, REP-018) y el botón de calendario
 * que abre el selector. Se comprueba el campo visible con y sin meses traducidos (es y en).
 *
 * Uso: php tests/form_date_theme_style_test.php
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

class DateStyleProbe extends paloForm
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
    $f = new DateStyleProbe($smarty, array());
    return $f->render($name, $value, $extra);
}

/* Atributo style y estado del único <input> visible del HTML. */
function visible_style($html)
{
    $doc = new DOMDocument();
    @$doc->loadHTML('<?xml encoding="UTF-8"?><body>'.$html.'</body>');
    $styles = array();
    foreach ($doc->getElementsByTagName('input') as $el) {
        if ($el->getAttribute('type') === 'hidden') continue;
        $styles[] = $el->getAttribute('style');
    }
    return count($styles) === 1 ? $styles[0] : NULL;
}

$cases = array(
    'date-only' => array('06 Dec 2026', '', '10em'),
    'date and time' => array('06 Dec 2026 00:00', array('TIME' => true, 'FORMAT' => '%d %b %Y %H:%M'), '13em'),
);
foreach (array('es', 'en') as $lang) {
    foreach ($cases as $label => $c) {
        $html = render_with($lang, 'date_start', $c[0], $c[1]);
        $style = visible_style($html);
        check("$lang $label: no legacy inline color, background or border (the theme styles the field)",
            !is_null($style) && !preg_match('/(^|;)\s*(color|background-color|border)\s*:/i', $style), var_export($style, TRUE));
        check("$lang $label: keeps its {$c[2]} width",
            !is_null($style) && preg_match('/(^|;)\s*width:\s*'.preg_quote($c[2], '/').'\s*(;|$)/', $style), var_export($style, TRUE));
        check("$lang $label: keeps the calendar button that opens the picker",
            strpos($html, '"showOn":"button"') !== FALSE && strpos($html, '"buttonImage":"images\/calendar.gif"') !== FALSE);
    }
}

echo $failures === 0 ? "RESULT: all passed\n" : "RESULT: $failures failed\n";
exit($failures === 0 ? 0 : 1);
