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
 * C-12 (recorrido alpha.6): en las grillas (Auditoría, Logs de Asterisk, CDR...) escribir un
 * número en el campo de página y pulsar Enter no navegaba. keyPressed() de libs/js/base.js
 * enviaba TODOS los formularios de la página ($("form").trigger('submit')); el último envío
 * ganaba y no era el de la grilla. Ahora se envía solo el formulario que contiene el campo.
 * Se conserva lo anterior: Enter envía el formulario de la grilla y devuelve false; otra tecla
 * no envía nada; un campo fuera de todo formulario sigue enviando los formularios de la página.
 * Se ejecuta keyPressed() real en node con un jQuery mínimo.
 *
 * Uso: php tests/grid_page_enter_test.php
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL'), ": $name", ($ok || $detail === '' ? '' : " ($detail)"), "\n";
    if (!$ok) $failures++;
}

$base = dirname(__DIR__).'/framework/html/libs/js/base.js';
$src = file_get_contents($base);
if (!preg_match('/^function keyPressed\(e\)\s*\{.*?^\}/ms', $src, $m)) {
    check('base.js defines keyPressed(e)', FALSE);
    exit(1);
}

// Comprobación estática: no depende de node, así que también corre donde no está instalado.
check('keyPressed() submits only the form that owns the field',
    strpos($m[0], "closest('form')") !== FALSE && !preg_match('/\$\(\s*["\']form["\']\s*\)\s*\.trigger/', $m[0]));

if (trim((string)shell_exec('command -v node 2>/dev/null')) === '') {
    echo "SKIP: node is not installed; JavaScript checks not run\n";
    exit($failures ? 1 : 0);
}

$js = <<<'JS'
var fs = require('fs');
var fn = fs.readFileSync(process.argv[2], 'utf8');
var submitted = [];
function Q(els) { this.els = els; this.length = els.length; }
Q.prototype.closest = function (sel) {
    var out = [];
    this.els.forEach(function (e) {
        for (var p = e; p; p = p.parent) if (p.tag === sel) { out.push(p); break; }
    });
    return new Q(out);
};
Q.prototype.trigger = function (ev) {
    var t = this;
    if (ev === 'submit') t.els.forEach(function (e) { submitted.push(e.id); });
    return t;
};
var sidebar = { tag: 'form', id: 'menu-search' };
var grid = { tag: 'form', id: 'idformgrid' };
var notes = { tag: 'form', id: 'sticky-notes' };
var forms = [sidebar, grid, notes];
var $ = function (x) { return x === 'form' ? new Q(forms) : new Q(Array.isArray(x) ? x : [x]); };
var keyPressed = new Function('$', 'window', fn + '\nreturn keyPressed;')($, {});
var pageup = { tag: 'input', id: 'pageup', parent: grid };
var loose = { tag: 'input', id: 'loose', parent: null };
var out = {};
submitted = []; out.enterRet = keyPressed.call(pageup, { which: 13 }); out.enter = submitted.slice();
submitted = []; out.otherRet = keyPressed.call(pageup, { which: 49 }); out.other = submitted.slice();
submitted = []; keyPressed.call(loose, { which: 13 }); out.loose = submitted.slice();
console.log(JSON.stringify(out));
JS;

$dir = trim(shell_exec('mktemp -d '.escapeshellarg(sys_get_temp_dir().'/grid_page_enter.XXXXXX')));
file_put_contents("$dir/run.js", $js);
file_put_contents("$dir/fn.js", $m[0]);
$res = json_decode(trim(shell_exec('node '.escapeshellarg("$dir/run.js").' '.escapeshellarg("$dir/fn.js").' 2>&1')), TRUE);
exec('rm -rf '.escapeshellarg($dir));
if (!is_array($res)) {
    check('node runs keyPressed()', FALSE);
    exit(1);
}

check('Enter in the page field submits only the grid form', $res['enter'] === array('idformgrid'), json_encode($res['enter']));
check('Enter still submits the grid form and returns false',
    in_array('idformgrid', $res['enter'], TRUE) && $res['enterRet'] === FALSE, json_encode($res));
check('another key submits nothing', $res['other'] === array() && ($res['otherRet'] ?? NULL) === NULL, json_encode($res));
check('a field outside any form still submits the page forms',
    $res['loose'] === array('menu-search', 'idformgrid', 'sticky-notes'), json_encode($res['loose']));

echo $failures === 0 ? "RESULT: all passed\n" : "RESULT: $failures failed\n";
exit($failures === 0 ? 0 : 1);
