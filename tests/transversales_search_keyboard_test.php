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
 * Recorrido alpha.6, falla T6-05: el buscador de módulos (Ctrl K) no se podía usar solo con el
 * teclado: al escribir «calend» aparecía «Calendario» ya resaltada (autoFocus), pero la flecha
 * abajo quitaba el resaltado (jQuery UI sale de la lista al pasar la última sugerencia) y Enter
 * enviaba el formulario (?search_module_tlania=calend) en lugar de abrir el módulo.
 * searchModuleKeys() de libs/js/base.js, enlazado después del autocompletado, da la vuelta a la
 * lista con las flechas y, con Enter sin sugerencia resaltada, abre la primera.
 * Se conserva lo anterior: si jQuery UI ya resaltó o eligió una sugerencia, o la lista está cerrada,
 * no hace nada (Enter sigue enviando el formulario mientras no hay sugerencias).
 * La parte que ejecuta la función necesita node; sin node se omite (SKIP).
 *
 *   php tests/transversales_search_keyboard_test.php
 */
error_reporting(E_ALL);
$pass = 0; $fail = 0;
function check($ok, $msg, $detail = '')
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "PASS: $msg\n"; } else { $fail++; echo "FAIL: $msg".($detail === '' ? '' : " ($detail)")."\n"; }
}

$src = file_get_contents(dirname(__DIR__).'/framework/html/libs/js/base.js');
$hasFn = (bool)preg_match('/^function searchModuleKeys\(event\)\s*\{.*?^\}/ms', $src, $m);
check($hasFn, 'T6-05: base.js defines searchModuleKeys(event)');
check((bool)preg_match("/\\\$\\('#search_module_tlania'\\)\\.autocomplete\\(\\{.*?\\}\\)\\s*\\.on\\('keydown', searchModuleKeys\\)/s", $src),
    'T6-05: searchModuleKeys is bound to the search field after the autocomplete (runs after jQuery UI)');
check(strpos($src, 'autoFocus:	true') !== FALSE, 'the first suggestion is still highlighted when the list opens (autoFocus)');

if (!$hasFn) {
    echo "RESULT: $pass passed, $fail failed\n";
    exit(1);
}
if (trim((string)shell_exec('command -v node 2>/dev/null')) === '') {
    echo "SKIP: node is not installed; JavaScript checks not run\n";
    echo "RESULT: $pass passed, $fail failed\n";
    exit($fail ? 1 : 0);
}

/* Menú de jQuery UI simulado: lista de sugerencias, visible o no, y la resaltada (active) */
$js = <<<'JS'
var fs = require('fs');
var fn = fs.readFileSync(process.argv[2], 'utf8');
function run(items, visible, activeIdx, keyCode) {
    var log = [];
    var menu = {
        active: activeIdx === null ? null : { idx: activeIdx },
        element: {
            is: function () { return visible; },
            children: function () {
                return { length: items.length,
                         first: function () { return { idx: 0 }; },
                         last: function () { return { idx: items.length - 1 }; } };
            }
        },
        focus: function (ev, item) { this.active = item; log.push('focus:' + items[item.idx]); },
        select: function () { log.push('select:' + items[this.active.idx]); }
    };
    var $ = function () { return { autocomplete: function (m) { return m === 'instance' ? { menu: menu } : null; } }; };
    var prevented = false;
    var ev = { keyCode: keyCode, preventDefault: function () { prevented = true; } };
    new Function('$', fn + '\nreturn searchModuleKeys;')($).call({}, ev);
    return { log: log, prevented: prevented, active: menu.active ? items[menu.active.idx] : null };
}
var one = ['Calendario'], two = ['Calendario', 'Calendario 2'];
console.log(JSON.stringify({
    downOne:     run(one, true, null, 40),
    enterNone:   run(one, true, null, 13),
    upTwo:       run(two, true, null, 38),
    downActive:  run(two, true, 1, 40),
    enterActive: run(two, true, 0, 13),
    closed:      run(one, false, null, 13),
    empty:       run([], true, null, 13),
    otherKey:    run(one, true, null, 65)
}));
JS;
$dir = trim(shell_exec('mktemp -d '.escapeshellarg(sys_get_temp_dir().'/transversales_keys.XXXXXX')));
file_put_contents("$dir/run.js", $js);
file_put_contents("$dir/fn.js", $m[0]);
$raw = trim((string)shell_exec('node '.escapeshellarg("$dir/run.js").' '.escapeshellarg("$dir/fn.js").' 2>&1'));
exec('rm -rf '.escapeshellarg($dir));
$r = json_decode($raw, TRUE);
if (!is_array($r)) {
    check(FALSE, 'node runs searchModuleKeys()', $raw);
    echo "RESULT: $pass passed, $fail failed\n";
    exit(1);
}
$j = function ($x) { return json_encode($x, JSON_UNESCAPED_UNICODE); };
check($r['downOne']['active'] === 'Calendario' && !$r['downOne']['prevented'],
    'T6-05: ArrowDown keeps «Calendario» highlighted when it is the only suggestion', $j($r['downOne']));
check($r['enterNone']['log'] === array('focus:Calendario', 'select:Calendario') && $r['enterNone']['prevented'],
    'T6-05: Enter without a highlighted suggestion opens the first one and does not submit the form', $j($r['enterNone']));
check($r['upTwo']['active'] === 'Calendario 2', 'T6-05: ArrowUp past the first suggestion wraps to the last one', $j($r['upTwo']));
check($r['downActive']['log'] === array() && $r['enterActive']['log'] === array() && !$r['enterActive']['prevented'],
    'a suggestion jQuery UI already highlighted is left to jQuery UI', $j(array($r['downActive'], $r['enterActive'])));
check($r['closed']['log'] === array() && !$r['closed']['prevented'] && $r['empty']['log'] === array() && !$r['empty']['prevented'],
    'with the list closed or empty, Enter still submits the search form', $j(array($r['closed'], $r['empty'])));
check($r['otherKey']['log'] === array() && !$r['otherKey']['prevented'], 'other keys are untouched', $j($r['otherKey']));

echo "RESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
