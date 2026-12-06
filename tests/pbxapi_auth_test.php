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
 * F-032: después de tlania-import la contraseña web de admin es la importada y ya no coincide con la de AMI;
 * la contraseña web de "admin", comprobada con paloACL::checkPassword() contra acl.db como en el inicio de
 * sesión web, también emite tokens. Ningún otro usuario los obtiene, aunque su contraseña web sea correcta.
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
    // acl.db de la prueba (contraseñas web: admin "Imported.Web-2", operator "Operator.Web-3")
    if (property_exists('jwtauth', 'aclDsn')) { $p = new ReflectionProperty('jwtauth', 'aclDsn'); $p->setValue($m, 'sqlite3:///'.$argv[3]); }
    $m->post($f3);
    exit(0);
}

// acl.db con las contraseñas web hechas por paloACL (el mismo PBKDF2 que el inicio de sesión web)
require_once dirname(__DIR__).'/framework/html/libs/paloSantoDB.class.php';
require_once dirname(__DIR__).'/framework/html/libs/paloSantoACL.class.php';
$scratch = sys_get_temp_dir().'/pbxapi_auth_test.'.bin2hex(random_bytes(6));
mkdir($scratch, 0700);
$aclDb = "$scratch/acl.db";
$pdo = new PDO("sqlite:$aclDb");
$pdo->exec("CREATE TABLE acl_user (id INTEGER PRIMARY KEY, name varchar(50), description varchar(180), md5_password varchar(50), extension varchar(20), password_hash TEXT DEFAULT '')");
$st = $pdo->prepare("INSERT INTO acl_user (id, name, description, md5_password, extension, password_hash) VALUES (?, ?, ?, '', '', ?)");
$st->execute(array(1, 'admin', 'admin', paloACL::hashPassword('Imported.Web-2')));
$st->execute(array(2, 'operator', 'op', paloACL::hashPassword('Operator.Web-3')));
$pdo = NULL;
register_shutdown_function(function () use ($scratch) { @unlink("$scratch/acl.db"); @rmdir($scratch); });

function attempt($json) {
    global $aclDb;
    $out = shell_exec('php -d error_reporting=-1 -d display_errors=1 '.escapeshellarg(__FILE__).' --child '.escapeshellarg($json).' '.escapeshellarg($aclDb).' 2>&1');
    return (string)$out;
}
$authorized = function ($out) { return strpos($out, '"access_token"') !== FALSE; };

$o = attempt('{"user":"admin","password":"Secret.Pw-1"}');
check($authorized($o), 'admin with the right password gets a token (previous behaviour)');
check(!$authorized(attempt('{"user":"admin","password":"wrong"}')), 'wrong password: no token');
check(!$authorized(attempt('{"user":"other","password":"Secret.Pw-1"}')), 'other user: no token');
// F-032
$o = attempt('{"user":"admin","password":"Imported.Web-2"}');
check($authorized($o), 'F-032: admin with its web password (acl.db) gets a token');
check(stripos($o, 'Deprecated') === FALSE && stripos($o, 'Fatal') === FALSE && stripos($o, 'Warning') === FALSE, 'F-032: no PHP error text for the web password');
$wrong = attempt('{"user":"admin","password":"Imported.Web-x"}');
check(!$authorized($wrong), 'F-032: admin with a wrong web password: no token');
$op = attempt('{"user":"operator","password":"Operator.Web-3"}');
check(!$authorized($op), 'F-032: another GUI user with its right web password: no token (only admin, as before)');
check($wrong === $op && $wrong === attempt('{"user":"nobody","password":"x"}'), 'F-032: the same answer for a wrong password, another user and an unknown user');
check(strpos($wrong.$op, 'Imported.Web') === FALSE && strpos($wrong.$op, 'pbkdf2') === FALSE, 'F-032: no password or hash in the answer');
foreach (array('{"user":true,"password":true}', '{"user":"admin","password":true}', '{"user":true,"password":"Secret.Pw-1"}',
               '{"user":"admin","password":0}', '{"user":"admin","password":["x"]}', '{"user":"admin","password":null}',
               '{"user":"admin"}', '{}', 'not json') as $b) {
    $o = attempt($b);
    check(!$authorized($o), "no token for $b");
    check(stripos($o, 'Deprecated') === FALSE && stripos($o, 'Fatal') === FALSE && stripos($o, 'Warning') === FALSE,
        "no PHP error text for $b");
}
exit($fail ? 1 : 0);
