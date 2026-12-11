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
 * UI-6 (validación de la beta.1): la ventana «Cambiar clave de Tlania» (menú del usuario) se veía sin el estilo de
 * la interfaz: una tabla con campos y botón del navegador y las etiquetas en negritas pegadas a los campos. La
 * plantilla usa ahora las clases del tema que ya usan los demás formularios: form-group, etiqueta control-label
 * enlazada a su campo, form-control en los campos y tl-btn en el botón. Los identificadores y nombres de los campos
 * y del botón, el guion change_password.js y los avisos ocultos no cambian.
 * Uso: php tests/change_password_dialog_theme_test.php
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL'), ": $name", ($ok || $detail === '' ? '' : " ($detail)"), "\n";
    if (!$ok) $failures++;
}

$top = dirname(__DIR__);
$html = "$top/framework/html";
chdir($html);
require_once "$html/libs/misc.lib.php";
require_once "$html/modules/_tlaniautils/index.php";

$scratch = sys_get_temp_dir().'/change_password_dialog_theme_test.'.getmypid();
@mkdir("$scratch/c", 0700, TRUE);
@mkdir("$scratch/k", 0700, TRUE);
$GLOBALS['arrLang'] = array();
include "$html/lang/es.lang";

// HTML de la ventana tal como lo devuelve el módulo
$smarty = getSmarty('farsi_rtl', $html);
$smarty->setCompileDir("$scratch/c");
$smarty->setCacheDir("$scratch/k");
$smarty->assign('module_name', '_tlaniautils');   // la consola lo asigna a todas las plantillas del módulo
$json = json_decode(@handleJSON_dialogPasswordTlania($smarty, "$html/modules/_tlaniautils/themes/default", '_tlaniautils'), TRUE);
$out = isset($json['message']['html']) ? $json['message']['html'] : '';
check('the dialog renders', $out !== '' && isset($json['message']['title']), substr((string)$out, 0, 80));

$doc = new DOMDocument();
@$doc->loadHTML('<?xml encoding="UTF-8"><div id="root">'.$out.'</div>');
$xp = new DOMXPath($doc);
$cls = function ($n, $c) { return $n && in_array($c, preg_split('/\s+/', trim($n->getAttribute('class'))), TRUE); };

$fields = array('curr_pass' => _tr('Current Password'), 'curr_pass_new' => _tr('New Password'), 'curr_pass_renew' => _tr('Retype New Password'));
check('labels are translated', $fields['curr_pass'] !== 'Current Password', $fields['curr_pass']);
foreach ($fields as $id => $text) {
    $in = $xp->query("//input[@id='$id']")->item(0);
    check("$id: password field kept with the same id and name", $in && $in->getAttribute('type') === 'password' && $in->getAttribute('name') === $id);
    check("$id: field uses the theme class form-control", $cls($in, 'form-control'), $in ? $in->getAttribute('class') : 'missing');
    $label = $xp->query("//label[@for='$id']")->item(0);
    check("$id: has a <label for> with the translated text", $label && trim($label->textContent) === $text, $label ? trim($label->textContent) : 'missing');
    check("$id: label uses the theme class control-label", $cls($label, 'control-label'));
    $group = $in ? $in->parentNode : null;
    check("$id: label and field share a form-group", $cls($group, 'form-group') && $label && $label->parentNode === $group);
}
$btn = $xp->query("//input[@id='sendChanPass']")->item(0);
check('button kept with the same id, name and type', $btn && $btn->getAttribute('type') === 'button' && $btn->getAttribute('name') === 'sendChanPss');
check('button keeps its translated text', $btn && $btn->getAttribute('value') === _tr('Change') && _tr('Change') !== 'Change', $btn ? $btn->getAttribute('value') : '');
check('button uses the theme class tl-btn', $cls($btn, 'tl-btn'), $btn ? $btn->getAttribute('class') : 'missing');
check('the form is not a bare layout table any more', $xp->query('//table')->length === 0);
check('no bold labels glued to the fields', $xp->query('//b')->length === 0);

// comportamiento previo: el guion del envío y los avisos ocultos no cambian
check('the dialog still loads change_password.js', $xp->query("//script[@src='modules/_tlaniautils/themes/default/js/change_password.js']")->length === 1);
foreach (array('lblCurrentPassAlert', 'lblNewRetypePassAlert', 'lblPassNoTMatchAlert') as $id) {
    $h = $xp->query("//input[@id='$id']")->item(0);
    check("hidden alert $id kept", $h && $h->getAttribute('type') === 'hidden' && $h->getAttribute('value') !== '');
}
$js = file_get_contents("$html/modules/_tlaniautils/themes/default/js/change_password.js");
check('change_password.js still reads the same fields and button', strpos($js, "$('#curr_pass').val()") !== FALSE
    && strpos($js, "$('#curr_pass_new').val()") !== FALSE && strpos($js, "$('#curr_pass_renew').val()") !== FALSE
    && strpos($js, "$('#sendChanPass').on('click'") !== FALSE);

array_map('unlink', glob("$scratch/[ck]/*") ?: array());
@rmdir("$scratch/c"); @rmdir("$scratch/k"); @rmdir($scratch);
echo $failures ? "RESULT: FAIL ($failures)\n" : "RESULT: PASS\n";
exit($failures ? 1 : 0);
