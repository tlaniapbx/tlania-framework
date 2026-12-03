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
 * La autenticación de pbxapi (POST /pbxapi/authenticate) debe emitir tokens solo para el usuario
 * "admin" con la contraseña exacta del administrador de AMI. Un cuerpo JSON con booleanos, números,
 * arreglos o null nunca debe autenticar: el == flexible de PHP hacía que {"user":true,"password":true}
 * fuera igual a cualquier cadena no vacía y devolvía un token de administrador.
 * Ejecuta jwtauth::post() del modelo real en un proceso hijo (termina con die()).
 * Ejecutar: php tests/pbxapi_auth_test.php
 */
$api = dirname(__DIR__).'/framework/html/pbxapi';
$fail = 0;
function check($ok, $label) { global $fail; print ($ok ? 'PASS' : 'FAIL').": $label\n"; if (!$ok) $fail++; }

if (($argv[1] ?? '') === '--child') {
    // hijo: objeto Fat-Free falso, modelo real; la contraseña del administrador de AMI es "Secret.Pw-1"
    spl_autoload_register(function ($c) use ($api) {
        $f = $api.'/models/'.str_replace('\\', '/', $c).'.php';
        if (is_file($f)) require $f;
    });
    if (!function_exists('parse_conf')) { function parse_conf($f) { return array(); } }
    class FakeF3 {
        public $v = array();
        function __construct($body) { $this->v = array('BODY' => $body, 'JWT_KEY' => str_repeat('k', 32), 'JWT_EXPIRES' => 60); }
        function get($k) { return $this->v[$k] ?? null; }
        function set($k, $x) { $this->v[$k] = $x; }
    }
    $_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
    $f3 = new FakeF3($argv[2]);
    $m = new jwtauth($f3);
    $p = new ReflectionProperty('jwtauth', 'pwd'); $p->setValue($m, 'Secret.Pw-1');
    $m->post($f3);
    exit(0);
}

function attempt($json) {
    $out = shell_exec('php -d error_reporting=-1 -d display_errors=1 '.escapeshellarg(__FILE__).' --child '.escapeshellarg($json).' 2>&1');
    return (string)$out;
}
$authorized = function ($out) { return strpos($out, '"access_token"') !== FALSE; };

$o = attempt('{"user":"admin","password":"Secret.Pw-1"}');
check($authorized($o), 'admin with the right password gets a token (previous behaviour)');
check(!$authorized(attempt('{"user":"admin","password":"wrong"}')), 'wrong password: no token');
check(!$authorized(attempt('{"user":"other","password":"Secret.Pw-1"}')), 'other user: no token');
foreach (array('{"user":true,"password":true}', '{"user":"admin","password":true}', '{"user":true,"password":"Secret.Pw-1"}',
               '{"user":"admin","password":0}', '{"user":"admin","password":["x"]}', '{"user":"admin","password":null}',
               '{"user":"admin"}', '{}', 'not json') as $b) {
    $o = attempt($b);
    check(!$authorized($o), "no token for $b");
    check(stripos($o, 'Deprecated') === FALSE && stripos($o, 'Fatal') === FALSE && stripos($o, 'Warning') === FALSE,
        "no PHP error text for $b");
}
exit($fail ? 1 : 0);
