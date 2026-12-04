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
 * REP-005: el selector de fechas (widget DATE de paloSantoForm) mostraba el calendario en inglés.
 * El calendario debe usar los nombres de mes y de día del idioma activo, pero el valor que el campo
 * envía al servidor no cambia: sigue con el formato «dd M yy» y la abreviatura del mes en inglés
 * («04 Dec 2026»), porque los módulos lo leen con strtotime()/formato «d M Y».
 * Uso: php tests/form_date_widget_i18n_test.php   (termina con 1 ante cualquier FAIL)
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

class DateWidgetProbe extends paloForm
{
    function render($name, $value, $extra)
    {
        $vars = array('INPUT_TYPE' => 'DATE', 'INPUT_EXTRA_PARAM' => $extra);
        $e = htmlentities($value, ENT_COMPAT, 'UTF-8');
        return $this->_form_widget_DATE(TRUE, $name, $value, $vars, $name, $e, '');
    }
}

function options($html)
{
    if (!preg_match('/\.(?:date|datetime)picker\((\{.*?\})\);/s', $html, $m)) return NULL;
    return json_decode($m[1], TRUE);
}

function render_with($lang, $name, $value, $extra, $moduleLang = array())
{
    global $arrLang;
    $arrLang = array();
    if ($lang !== NULL) include "lang/$lang.lang";
    // Como en la central: el catálogo del módulo se mezcla encima del general.
    $arrLang = array_merge($arrLang, $moduleLang);
    $smarty = NULL;
    $f = new DateWidgetProbe($smarty, array());
    return $f->render($name, $value, $extra);
}

// 1. Valor enviado: mismo formato y mes en inglés, con cualquier idioma.
foreach (array('es', 'en') as $lang) {
    $html = render_with($lang, 'date_start', '04 Dec 2026', array());
    $o = options($html);
    check("$lang: the widget options are valid JSON", is_array($o));
    if (!is_array($o)) continue;
    check("$lang: dateFormat stays 'dd M yy'", isset($o['dateFormat']) && $o['dateFormat'] === 'dd M yy',
        isset($o['dateFormat']) ? $o['dateFormat'] : 'missing');
    // REP-005 (2026-12-04): en español el campo visible usa «ene»…«dic»; el valor enviado
    // va en un campo oculto con el mes en inglés (tests/form_date_display_es_test.php).
    if ($lang === 'en') {
        check("$lang: monthNamesShort (used to write the value) is not overridden", !array_key_exists('monthNamesShort', $o));
    }
    check("$lang: the input keeps its name and its English value",
        strpos($html, 'name="date_start" value="04 Dec 2026"') !== false);
}

// 2. Formatos propios de los módulos: sin cambio.
$o = options(render_with('es', 'd', '2026-12-04', array('FORMAT' => '%Y-%m-%d')));
check("es: FORMAT %Y-%m-%d still maps to 'yy-mm-dd'", is_array($o) && $o['dateFormat'] === 'yy-mm-dd');
$html = render_with('es', 'dt', '04 Dec 2026 10:30', array('TIME' => TRUE));
check("es: TIME still uses the datetimepicker", strpos($html, '.datetimepicker(') !== false);
$o = options($html);
check("es: TIME keeps dateFormat 'dd M yy' and timeFormat 'HH:mm'",
    is_array($o) && $o['dateFormat'] === 'dd M yy' && $o['timeFormat'] === 'HH:mm');

// 3. Calendario en español con el catálogo es.
$o = options(render_with('es', 'date_start', '04 Dec 2026', array()));
check('es: monthNames are Spanish', is_array($o) && isset($o['monthNames'][11]) && $o['monthNames'][11] === 'Diciembre',
    is_array($o) && isset($o['monthNames'][11]) ? $o['monthNames'][11] : 'missing');
check('es: the month list shows Spanish abbreviations',
    is_array($o) && isset($o['monthNamesSelect'][11]) && $o['monthNamesSelect'][11] === 'Dic');
check('es: dayNamesMin are Spanish', is_array($o) && isset($o['dayNamesMin'])
    && $o['dayNamesMin'] === array('Do', 'Lu', 'Ma', 'Mi', 'Ju', 'Vi', 'Sá'));
check('es: buttons and week header are Spanish', is_array($o) && isset($o['currentText'], $o['weekHeader'])
    && $o['currentText'] === 'Hoy' && $o['weekHeader'] === 'Sem');

// 4. En inglés el calendario queda como antes.
$o = options(render_with('en', 'date_start', '04 Dec 2026', array()));
check('en: monthNames stay English', is_array($o) && isset($o['monthNames'][0]) && $o['monthNames'][0] === 'January');
check('en: the month list shows Dec', is_array($o) && isset($o['monthNamesSelect'][11]) && $o['monthNamesSelect'][11] === 'Dec');
// Sin traducción propia se conservan los botones de jQuery UI («Done», «Prev», «Next»).
foreach (array('closeText', 'prevText', 'nextText') as $k) {
    check("en: $k keeps the jQuery UI default", is_array($o) && !array_key_exists($k, $o),
        is_array($o) && isset($o[$k]) ? $o[$k] : '');
}
$o = options(render_with('es', 'date_start', '04 Dec 2026', array()));
check('es: close, previous and next buttons are Spanish', is_array($o) && isset($o['closeText'], $o['prevText'], $o['nextText'])
    && $o['closeText'] === 'Cerrar' && $o['prevText'] === 'Anterior' && $o['nextText'] === 'Siguiente');

// 5. La lista de meses usa monthNamesSelect sin tocar monthNamesShort.
$o = options(render_with('es', 'date_start', '04 Dec 2026', array()));
$html = render_with('es', 'date_start', '04 Dec 2026', array());
check('the page script makes the month list read monthNamesSelect',
    strpos($html, '_generateMonthYearHeader') !== false && strpos($html, 'monthNamesSelect') !== false);

// 6. «Mayo» con mayúscula aunque un módulo traduzca la abreviatura «May» como «may»
// (cdrreport y monitoring lo hacen para la fecha del filtro; la clave coincide con el nombre completo).
$abbr = array('Jan' => 'ene', 'Feb' => 'feb', 'Mar' => 'mar', 'Apr' => 'abr', 'May' => 'may', 'Jun' => 'jun',
    'Jul' => 'jul', 'Aug' => 'ago', 'Sep' => 'sep', 'Oct' => 'oct', 'Nov' => 'nov', 'Dec' => 'dic');
$o = options(render_with('es', 'date_start', '04 May 2026', array(), $abbr));
$full = array('Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre',
    'Octubre', 'Noviembre', 'Diciembre');
check('es with a module month-abbreviation catalog: monthNames are the capitalised full names',
    is_array($o) && isset($o['monthNames']) && $o['monthNames'] === $full,
    is_array($o) && isset($o['monthNames'][4]) ? $o['monthNames'][4] : 'missing');
check('es with a module month-abbreviation catalog: the month list shows Ene…Dic with May capitalised',
    is_array($o) && isset($o['monthNamesSelect']) && $o['monthNamesSelect'] === array('Ene', 'Feb', 'Mar', 'Abr',
        'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'),
    is_array($o) && isset($o['monthNamesSelect'][4]) ? $o['monthNamesSelect'][4] : 'missing');
$o = options(render_with('es', 'date_start', '04 May 2026', array()));
check('es: May is Mayo', is_array($o) && isset($o['monthNames'][4]) && $o['monthNames'][4] === 'Mayo');
$o = options(render_with('en', 'date_start', '04 May 2026', array()));
check('en: May stays May', is_array($o) && isset($o['monthNames'][4], $o['monthNamesSelect'][4])
    && $o['monthNames'][4] === 'May' && $o['monthNamesSelect'][4] === 'May');

echo $failures === 0 ? "RESULT: all passed\n" : "RESULT: $failures failed\n";
exit($failures === 0 ? 0 : 1);
