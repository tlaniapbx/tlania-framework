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
 * Recorrido alpha.6, falla T6-03: un usuario sin permiso que abría index.php?menu=userlist&action=new
 * recibía el HTML del Panel de control con «Content-Type: application/json» (el navegador lo
 * mostraba como texto). index.php sustituía el menú no autorizado por el primero del usuario y le
 * pasaba los parámetros de la otra página; el Panel de control trata action= como petición JSON.
 * Ahora, un menú pedido que el usuario no tiene:
 *  - en una página normal, redirige (302) al primer módulo del usuario, que se muestra en HTML;
 *  - con rawmode=yes (peticiones de JavaScript), responde 403 con un cuerpo JSON.
 * Se conserva lo anterior: la cookie de sesión sigue autenticando, una página autorizada se muestra
 * en text/html, y una petición autorizada con action= conserva el tipo que fija su módulo.
 *
 *   php tests/transversales_forbidden_action_test.php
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

// T6-03: página no autorizada con action=, sin rawmode
list($code, $h, $body) = tx_get($srv, '?menu=userlist&action=new');
$ctype = tx_header($h, 'content-type');
check(stripos($ctype, 'application/json') === FALSE, 'T6-03: a forbidden page with action= is not sent as application/json', $ctype);
check($code === 302 && tx_header($h, 'location') === 'index.php?menu=home',
    'T6-03: a forbidden page redirects to the first module of the user', "$code ".tx_header($h, 'location'));
check(strpos($body, 'USERLIST-CONTENT') === FALSE && strpos($body, 'Unimplemented method') === FALSE,
    'T6-03: no module content runs with the parameters of the forbidden page', substr($body, 0, 120));

// T6-03: la misma petición con rawmode=yes (JavaScript) recibe JSON coherente
list($code, $h, $body) = tx_get($srv, '?menu=userlist&action=new&rawmode=yes');
$json = json_decode($body, TRUE);
check($code === 403 && stripos(tx_header($h, 'content-type'), 'application/json') === 0 && is_array($json)
    && isset($json['error']) && $json['error'] !== '',
    'T6-03: a forbidden rawmode request answers 403 with a JSON body', "$code ".tx_header($h, 'content-type').' '.substr($body, 0, 120));

// Lo anterior se conserva
list($code, $h, $body) = tx_get($srv, '?menu=home');
check($code === 200 && strpos($body, 'HOME-CONTENT') !== FALSE && strpos($body, 'data-template="_common/index.tpl"') !== FALSE,
    'the session cookie still authenticates: an allowed page shows its content in the shell', "$code ".substr($body, 0, 160));
check(stripos(tx_header($h, 'content-type'), 'text/html') === 0, 'an allowed page keeps Content-Type text/html', tx_header($h, 'content-type'));

list($code, $h, $body) = tx_get($srv, '?menu=home&action=refresh&rawmode=yes');
check($code === 200 && stripos(tx_header($h, 'content-type'), 'application/json') === 0 && strpos($body, 'Unimplemented method') !== FALSE,
    'an allowed rawmode request keeps the JSON its module sends', "$code ".tx_header($h, 'content-type'));

// Los módulos globales del framework no son filas del menú y siguen respondiendo
list($code, $h, $body) = tx_get($srv, '?menu=_tlaniautils&action=search&rawmode=yes');
check($code === 200 && strpos($body, 'GLOBAL-UTILS-CONTENT') !== FALSE,
    'a rawmode request to a framework global module still reaches the module', "$code ".substr($body, 0, 120));
list($code, $h, $body) = tx_get($srv, '?menu=_tlaniautils&action=search');
check($code === 200 && strpos($body, 'GLOBAL-UTILS-CONTENT') !== FALSE,
    'a request to a framework global module is not redirected', "$code ".tx_header($h, 'location'));
// Un módulo global declarado sin archivo instalado no se trata como página prohibida
list($code, $h, $body) = tx_get($srv, '?menu=_tlaniapanel&rawmode=yes');
check($code !== 403, 'a declared global module without its file is not answered as forbidden', "$code ".substr($body, 0, 120));

list($code, $h, $body) = tx_get($srv, '', array(), FALSE);
check($code === 200 && strpos($body, 'data-template="_common/login.tpl"') !== FALSE,
    'without a session the login page is still shown', "$code ".substr($body, 0, 120));

list($code, $h, $body) = tx_get($srv, '?menu=userlist&rawmode=yes', array(), FALSE);
$json = json_decode($body, TRUE);
check(is_array($json) && isset($json['statusResponse']) && $json['statusResponse'] === 'ERROR_SESSION', 'without a session a rawmode request still gets ERROR_SESSION', substr($body, 0, 120));

$log = (string)@file_get_contents($srv['tmp'].'/server.log');
check(!preg_match('/(Warning|Notice|Deprecated|Fatal error)/', $log), 'no PHP warnings', substr($log, 0, 300));
tx_stop($srv);

echo "RESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
