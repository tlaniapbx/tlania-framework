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
 * Recorrido alpha.6, falla T6-04: las cookies issaUser y lang que fija index.php no llevaban
 * HttpOnly, Secure ni SameSite (tlaniaSession sí). Ahora las dos llevan SameSite=Lax y, si la
 * página se sirve por HTTPS, Secure. issaUser lleva además HttpOnly: ningún JavaScript la lee.
 * lang no es HttpOnly porque el JavaScript de la administración de la PBX la lee
 * (tlaniaPBX cdr/assets/js/cdr.js usa $.cookie('lang')).
 * Se conserva lo anterior: la cookie de sesión sigue autenticando y conserva sus atributos, y los
 * valores de issaUser y lang no cambian.
 *
 *   php tests/transversales_cookie_flags_test.php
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

// Por HTTPS
list($code, $h, $body) = tx_get($srv, '?menu=home', array('X-Test-Https: 1'));
$user = tx_cookie($h, 'issaUser');
$lang = tx_cookie($h, 'lang');
check(is_array($user) && $user[0] === 'issauser=admin', 'issaUser is still set to the user name', json_encode($user));
check(is_array($user) && in_array('httponly', $user, TRUE), 'T6-04: issaUser is HttpOnly', json_encode($user));
check(is_array($user) && in_array('secure', $user, TRUE), 'T6-04: issaUser is Secure over HTTPS', json_encode($user));
check(is_array($user) && in_array('samesite=lax', $user, TRUE), 'T6-04: issaUser is SameSite=Lax', json_encode($user));
check(is_array($lang) && $lang[0] === 'lang=es', 'lang is still set to the language code', json_encode($lang));
check(is_array($lang) && in_array('secure', $lang, TRUE) && in_array('samesite=lax', $lang, TRUE),
    'T6-04: lang is Secure and SameSite=Lax over HTTPS', json_encode($lang));
check(is_array($lang) && !in_array('httponly', $lang, TRUE), 'lang stays readable by JavaScript (no HttpOnly)', json_encode($lang));

// Por HTTP: sin Secure (el navegador la descartaría), con HttpOnly y SameSite
list($code, $h, $body) = tx_get($srv, '?menu=home');
$user = tx_cookie($h, 'issaUser');
$lang = tx_cookie($h, 'lang');
check(is_array($user) && !in_array('secure', $user, TRUE) && in_array('httponly', $user, TRUE) && in_array('samesite=lax', $user, TRUE),
    'T6-04: over HTTP issaUser is HttpOnly and SameSite=Lax without Secure', json_encode($user));
check(is_array($lang) && !in_array('secure', $lang, TRUE) && in_array('samesite=lax', $lang, TRUE),
    'T6-04: over HTTP lang is SameSite=Lax without Secure', json_encode($lang));

// La sesión sigue igual: autentica y su cookie conserva sus atributos
check($code === 200 && strpos($body, 'HOME-CONTENT') !== FALSE, 'the session cookie still authenticates', "$code ".substr($body, 0, 120));
list($code, $h, $body) = tx_get($srv, '', array('X-Test-Https: 1'), FALSE);
$sess = tx_cookie($h, 'tlaniaSession');
check(is_array($sess) && in_array('httponly', $sess, TRUE) && in_array('secure', $sess, TRUE) && in_array('samesite=lax', $sess, TRUE),
    'tlaniaSession keeps HttpOnly, Secure and SameSite=Lax', json_encode($sess));

// Ningún JavaScript del framework lee issaUser
$readers = array();
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__).'/framework/html', FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    if (preg_match('/\.(js|tpl)$/', $f->getFilename()) && strpos(file_get_contents($f->getPathname()), 'issaUser') !== FALSE) {
        $readers[] = $f->getPathname();
    }
}
check($readers === array(), 'no JavaScript or template of the framework reads issaUser', implode(', ', $readers));

$log = (string)@file_get_contents($srv['tmp'].'/server.log');
check(!preg_match('/(Warning|Notice|Deprecated|Fatal error)/', $log), 'no PHP warnings', substr($log, 0, 300));
tx_stop($srv);

echo "RESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
