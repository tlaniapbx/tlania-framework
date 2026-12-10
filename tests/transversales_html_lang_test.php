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
 * Recorrido alpha.6, falla T6-13: con el idioma English el documento seguía con lang="es-MX".
 * La etiqueta <html> está en las plantillas del tema (paquete del tema); index.php entrega ahora a
 * la plantilla la variable HTML_LANG con el código del idioma elegido (es -> es-MX, br -> pt-BR,
 * los demás tal cual), en la consola y en la página de inicio de sesión.
 *
 *   php tests/transversales_html_lang_test.php
 */
error_reporting(E_ALL);
require __DIR__.'/transversales_harness.php';
$pass = 0; $fail = 0;
function check($ok, $msg, $detail = '')
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "PASS: $msg\n"; } else { $fail++; echo "FAIL: $msg".($detail === '' ? '' : " ($detail)")."\n"; }
}

$srv = tx_start();
foreach (array('en' => 'en', 'es' => 'es-MX', 'br' => 'pt-BR', 'fr' => 'fr') as $lang => $expected) {
    list($code, $h, $body) = tx_get($srv, '?menu=home', array("X-Test-Lang: $lang"));
    check(strpos($body, "<html lang=\"$expected\">") !== FALSE && strpos($body, 'HOME-CONTENT') !== FALSE,
        "T6-13: the console gets HTML_LANG=$expected with language $lang", substr($body, 0, 80));
}
list($code, $h, $body) = tx_get($srv, '', array('X-Test-Lang: en'), FALSE);
check(strpos($body, '<html lang="en">') !== FALSE && strpos($body, '_common/login.tpl') !== FALSE,
    'T6-13: the login page gets HTML_LANG=en with language en', substr($body, 0, 80));

$log = (string)@file_get_contents($srv['tmp'].'/server.log');
check(!preg_match('/(Warning|Notice|Deprecated|Fatal error)/', $log), 'no PHP warnings', substr($log, 0, 300));
tx_stop($srv);

echo "RESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
