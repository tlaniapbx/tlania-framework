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
 * REP-005 (decisión del responsable, 2026-12-04: «que todo muestre en español»): el campo de fecha
 * de los filtros (widget DATE de paloSantoForm) debe mostrar el mes en el idioma activo
 * («01 dic 2026»), pero el valor que se envía no cambia: un campo oculto con el nombre original
 * conserva «01 Dec 2026», porque unos 144 módulos leen el mes en inglés.
 * Con la interfaz en inglés, y con formatos sin nombre de mes, la salida es la misma de antes.
 * La parte de JavaScript se prueba con node si está instalado (si no, SKIP).
 * Uso: php tests/form_date_display_es_test.php   (termina con 1 ante cualquier FAIL)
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

class DateDisplayProbe extends paloForm
{
    function render($active, $name, $value, $extra)
    {
        $vars = array('INPUT_TYPE' => 'DATE', 'INPUT_EXTRA_PARAM' => $extra);
        $e = htmlentities($value, ENT_COMPAT, 'UTF-8');
        return $this->_form_widget_DATE($active, $name, $value, $vars, $name, $e, '');
    }
}

function render_with($lang, $active, $name, $value, $extra)
{
    global $arrLang;
    $arrLang = array();
    include "lang/$lang.lang";
    $smarty = NULL;
    $f = new DateDisplayProbe($smarty, array());
    return $f->render($active, $name, $value, $extra);
}

function options($html)
{
    if (!preg_match('/\.(?:date|datetime)picker\((\{.*?\})\);/s', $html, $m)) return NULL;
    return json_decode($m[1], TRUE);
}

/* Elementos <input> del HTML como listas de atributos. */
function inputs($html)
{
    $doc = new DOMDocument();
    @$doc->loadHTML('<?xml encoding="UTF-8"?><body>'.$html.'</body>');
    $r = array();
    foreach ($doc->getElementsByTagName('input') as $el) {
        $a = array();
        foreach ($el->attributes as $at) $a[$at->name] = $at->value;
        $r[] = $a;
    }
    return $r;
}

function named($inputs, $name)
{
    return array_values(array_filter($inputs, function ($a) use ($name) {
        return isset($a['name']) && $a['name'] === $name;
    }));
}

function visible($inputs)
{
    return array_values(array_filter($inputs, function ($a) {
        return !isset($a['type']) || $a['type'] !== 'hidden';
    }));
}

$posted = array('Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec');
$shown = array('ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic');

// 1. Español, formato por omisión: se ve «01 dic 2026» y se envía «01 Dec 2026» con el nombre original.
$html = render_with('es', TRUE, 'date_start', '01 Dec 2026', '');
$in = inputs($html);
$n = named($in, 'date_start');
check('es: exactly one input carries the original name', count($n) === 1, count($n));
check('es: the named input is hidden and keeps the English value «01 Dec 2026»',
    count($n) === 1 && isset($n[0]['type']) && $n[0]['type'] === 'hidden' && $n[0]['value'] === '01 Dec 2026',
    json_encode($n));
$v = visible($in);
check('es: the visible input shows «01 dic 2026»', count($v) === 1 && $v[0]['value'] === '01 dic 2026', json_encode($v));
check('es: the visible input has no name, so it is not submitted', count($v) === 1 && !isset($v[0]['name']));
$o = options($html);
check('es: the picker writes Spanish abbreviations (monthNamesShort ene…dic)',
    is_array($o) && isset($o['monthNamesShort']) && $o['monthNamesShort'] === $shown,
    is_array($o) && isset($o['monthNamesShort']) ? json_encode($o['monthNamesShort']) : 'missing');
check("es: dateFormat stays 'dd M yy'", is_array($o) && $o['dateFormat'] === 'dd M yy');
check('es: the picker is attached to the visible input (helper maps the hidden one to it)',
    strpos($html, 'tlaniaDateField(') !== false);

// 2. Los doce meses, al volver a mostrar la página con el valor enviado o con un valor por omisión del módulo.
$ok = TRUE; $bad = '';
foreach ($posted as $i => $m) {
    $in = inputs(render_with('es', TRUE, 'date_end', "15 $m 2026", ''));
    $n = named($in, 'date_end');
    $v = visible($in);
    if (count($n) !== 1 || $n[0]['value'] !== "15 $m 2026" || count($v) !== 1 || $v[0]['value'] !== "15 {$shown[$i]} 2026") {
        $ok = FALSE; $bad .= " $m";
    }
}
check('es: every month is shown in Spanish and posted in English', $ok, $bad);

// 3. Con hora (datetimepicker): «01 dic 2026 10:30» visible, «01 Dec 2026 10:30» enviado.
$html = render_with('es', TRUE, 'date_start', '01 Dec 2026 10:30', array('TIME' => TRUE, 'FORMAT' => '%d %b %Y %H:%M'));
$in = inputs($html);
$n = named($in, 'date_start');
$v = visible($in);
check('es TIME: posted value unchanged', count($n) === 1 && $n[0]['value'] === '01 Dec 2026 10:30', json_encode($n));
check('es TIME: visible value in Spanish', count($v) === 1 && $v[0]['value'] === '01 dic 2026 10:30', json_encode($v));
check('es TIME: still uses the datetimepicker', strpos($html, '.datetimepicker(') !== false);

// 4. Modo de solo lectura: el texto también en español.
check('es view mode: shows «01 dic 2026»', render_with('es', FALSE, 'date_start', '01 Dec 2026', '') === '01 dic 2026');

// 5. Valor vacío: sigue vacío en los dos campos.
$in = inputs(render_with('es', TRUE, 'date_start', '', ''));
$n = named($in, 'date_start');
$v = visible($in);
check('es: empty value stays empty', count($n) === 1 && $n[0]['value'] === '' && count($v) === 1 && $v[0]['value'] === '');

// 6. Salida idéntica a la de antes (huella SHA-256 tomada del código anterior a REP-005):
// interfaz en inglés, formato numérico sin nombre de mes y la variante bootstrap-datetimepicker.
// C-08: en los campos editables (en default, en time, es numeric format) se quitaron el color, el fondo y el borde en línea del tema viejo.
$golden = array(
    'en default' => array(array('en', TRUE, 'date_start', '01 Dec 2026', ''),
        'a0df301d99fa821104f9abaeb17bfd09dc39ffdde7cb1e2b4f256d972956f57d'),
    // REP-018: la única diferencia con la huella anterior es el ancho del campo con hora (10em → 13em).
    'en time' => array(array('en', TRUE, 'date_start', '01 Dec 2026 10:30', array('TIME' => TRUE, 'FORMAT' => '%d %b %Y %H:%M')),
        'e9346515ac60b7d525be9734e8b6167f20f8baefadeeb5630460cd75e37ef83d'),
    'en view' => array(array('en', FALSE, 'date_start', '01 Dec 2026', ''),
        '7ab6f322e1e5fb174eb1aa10994c9251ddaf8c523c068a24087f89dcad8addb0'),
    'es numeric format' => array(array('es', TRUE, 'd', '2026-12-04', array('FORMAT' => '%Y-%m-%d')),
        '7e7b8aab64d461231009312774f610df888c31342749038e10fcfa8b2a5a02b9'),
    'es bootstrap-datetimepicker' => array(array('es', TRUE, 'date', '01 Dec 2026 10:30', array('TIME' => TRUE, 'TIMELIB' => 'bootstrap-datetimepicker')),
        '453f64e10d7b8e33c10dd4ea01f792c0bfd53ae9e584156fa5d28481248ea3cd'),
);
foreach ($golden as $label => $g) {
    $html = call_user_func_array('render_with', $g[0]);
    check("$label: output identical to the previous version", hash('sha256', $html) === $g[1], $html);
}
$in = inputs(render_with('en', TRUE, 'date_start', '01 Dec 2026', ''));
check('en: a single named text input with «01 Dec 2026», no hidden field',
    count($in) === 1 && $in[0]['name'] === 'date_start' && $in[0]['value'] === '01 Dec 2026' && $in[0]['type'] === 'text');

// 7. JavaScript: al elegir o escribir una fecha, el campo oculto recibe el mes en inglés,
// y si un módulo cambia el campo oculto con .val(), el visible se actualiza en español.
$node = trim((string)shell_exec('command -v node 2>/dev/null'));
if ($node === '') {
    echo "SKIP: node is not installed; JavaScript checks not run\n";
} else {
    $html = render_with('es', TRUE, 'date_start', '01 Dec 2026', '');
    if (!preg_match('/<script type="text\/javascript">(.*?)<\/script>/s', $html, $m)) {
        check('es: the widget script is present', FALSE);
    } else {
        $js = <<<'JS'
var fs = require('fs');
var script = fs.readFileSync(process.argv[2], 'utf8');
// jQuery mínimo: lo justo para el ayudante y el valHook.
function Q(els) { var t = this; t.els = els; t.length = els.length; els.forEach(function (e, i) { t[i] = e; }); }
var handlers = [];
Q.prototype.each = function (f) { this.els.forEach(function (e, i) { f.call(e, i, e); }); return this; };
Q.prototype.map = function (f) { return new Q(this.els.map(function (e, i) { return f.call(e, i, e); })); };
Q.prototype.next = function () { return new Q(this.els.map(function (e) { return e.next; }).filter(Boolean)); };
Q.prototype.data = function (k, v) { var e = this.els[0]; e.data = e.data || {}; if (v === undefined) return e.data[k]; e.data[k] = v; return this; };
Q.prototype.on = function (ev, f) { var t = this; ev.split(' ').forEach(function (n) { t.els.forEach(function (e) { handlers.push([e, n, f]); }); }); return this; };
Q.prototype.trigger = function (n) { var t = this; handlers.forEach(function (h) { if (t.els.indexOf(h[0]) >= 0 && h[1] === n) h[2].call(h[0]); }); return this; };
Q.prototype.closest = function () { return new Q([form]); };
Q.prototype.val = function (v) {
    var e = this.els[0], hook = $.valHooks[e.type];
    if (!hook || !('set' in hook) || hook.set(e, v, 'value') === undefined) e.value = v;
    return this;
};
Q.prototype.datepicker = function () { picked = this.els; return this; };
Q.prototype.datetimepicker = Q.prototype.datepicker;
var form = {};
var visible = { type: 'text', value: '01 dic 2026' };
var hidden = { type: 'hidden', name: 'date_start', value: '01 Dec 2026', next: visible };
var picked = null, changes = 0;
var $ = function (x) {
    if (typeof x === 'function') { x(); return; }
    if (x === window) return new Q([window]);
    if (typeof x === 'string' && (x.indexOf('date_start') >= 0 || x.indexOf('data-tlania-date') >= 0)) return new Q([hidden]);
    return new Q(x && x.nodeType !== undefined ? [x] : (Array.isArray(x) ? x : (x ? [x] : [])));
};
$.valHooks = {};
$.datepicker = { _generateMonthYearHeader: function () {} };
var window = {};
new Function('$', 'window', script)($, window);
new Q([hidden]).on('change', function () { changes++; });
var out = {};
out.attachedToVisible = !!picked && picked[0] === visible;
visible.value = '15 ago 2026';
new Q([visible]).trigger('change');
out.afterPick = hidden.value;
out.changeOnHidden = changes;
visible.value = '03 DIC 2026';
new Q([form]).trigger('submit');
out.afterSubmit = hidden.value;
visible.value = '';
new Q([visible]).trigger('change');
out.afterClear = hidden.value;
new Q([hidden]).val('20 May 2026');
out.visibleAfterVal = visible.value;
out.hiddenAfterVal = hidden.value;
hidden.value = '07 Jan 2026';
new Q([window]).trigger('focus');
out.visibleAfterFocus = visible.value;
console.log(JSON.stringify(out));
JS;
        $dir = sys_get_temp_dir().'/form_date_display_'.getmypid();
        @mkdir($dir);
        file_put_contents("$dir/widget.js", $m[1]);
        file_put_contents("$dir/run.js", $js);
        $out = json_decode((string)shell_exec(escapeshellarg($node).' '.escapeshellarg("$dir/run.js").' '
            .escapeshellarg("$dir/widget.js").' 2>&1'), TRUE);
        @unlink("$dir/widget.js"); @unlink("$dir/run.js"); @rmdir($dir);
        check('js: the script runs', is_array($out));
        $g = function ($k) use ($out) { return is_array($out) && array_key_exists($k, $out) ? $out[$k] : NULL; };
        check('js: the picker is attached to the visible input', $g('attachedToVisible') === TRUE);
        check('js: choosing «15 ago 2026» posts «15 Aug 2026»', $g('afterPick') === '15 Aug 2026', var_export($g('afterPick'), TRUE));
        check('js: the hidden field fires change for module listeners', $g('changeOnHidden') === 1, var_export($g('changeOnHidden'), TRUE));
        check('js: typing «03 DIC 2026» then submitting posts «03 Dec 2026»', $g('afterSubmit') === '03 Dec 2026', var_export($g('afterSubmit'), TRUE));
        check('js: clearing the field posts an empty value', $g('afterClear') === '', var_export($g('afterClear'), TRUE));
        check('js: a module setting the hidden field with .val() updates the visible one',
            $g('visibleAfterVal') === '20 may 2026' && $g('hiddenAfterVal') === '20 May 2026',
            var_export(array($g('visibleAfterVal'), $g('hiddenAfterVal')), TRUE));
        check('js: on window focus the visible field follows the hidden one (value set from a popup)',
            $g('visibleAfterFocus') === '07 ene 2026', var_export($g('visibleAfterFocus'), TRUE));
    }
}

echo $failures === 0 ? "RESULT: all passed\n" : "RESULT: $failures failed\n";
exit($failures === 0 ? 0 : 1);
