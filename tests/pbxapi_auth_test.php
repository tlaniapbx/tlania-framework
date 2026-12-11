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
 * Cada intento fallido escribe en audit.log la misma línea que el inicio de sesión web fallido (index.php), para que
 * el filtro tlania-gui de Fail2Ban también cuente los intentos por la API; la línea nunca lleva la contraseña y la
 * dirección es REMOTE_ADDR, nunca X-Forwarded-For.
 * Doble factor: si admin tiene acl_user.twofactorsecret, la contraseña web solo emite tokens con el campo "code"
 * correcto, comprobado como en index.php (TwoFactorAuth::getCode del módulo sec_2fa, comparación exacta). Sin el
 * módulo, sin licencia, sin código o con un código errado: 403 y la línea «Failed two factore code» en audit.log.
 * La contraseña de AMI (amiadminpwd) no pide código, salvo que sea también la contraseña web de admin: entonces el
 * doble factor se exige igual (si no, la contraseña de AMI saltaría el doble factor).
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
        function __construct($body) {
            $this->v = array('BODY' => $body, 'JWT_KEY' => str_repeat('k', 32), 'JWT_EXPIRES' => 60);
            // "form:a=b&c=d": variables POST de un formulario en lugar de un cuerpo JSON
            if (strpos($body, 'form:') === 0) {
                parse_str(substr($body, 5), $form);
                $this->v['BODY'] = '';
                foreach ($form as $k => $x) $this->v["POST.$k"] = $x;
            }
        }
        function get($k) { return $this->v[$k] ?? null; }
        function set($k, $x) { $this->v[$k] = $x; }
    }
    $_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
    $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
    $_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.77';
    $f3 = new FakeF3($argv[2]);
    $m = new jwtauth($f3);
    $p = new ReflectionProperty('jwtauth', 'pwd'); $p->setValue($m, 'Secret.Pw-1');
    // acl.db de la prueba (contraseñas web: admin "Imported.Web-2", operator "Operator.Web-3")
    if (property_exists('jwtauth', 'aclDsn')) { $p = new ReflectionProperty('jwtauth', 'aclDsn'); $p->setValue($m, 'sqlite3:///'.$argv[3]); }
    if (property_exists('jwtauth', 'auditLog')) { $p = new ReflectionProperty('jwtauth', 'auditLog'); $p->setValue($m, $argv[4]); }
    if (property_exists('jwtauth', 'tfaClassFile')) {
        $p = new ReflectionProperty('jwtauth', 'tfaClassFile');
        $p->setValue($m, getenv('TEST_2FA_MODULE') === 'missing' ? dirname(__DIR__).'/tests/fixtures/sec_2fa/absent.php' : __DIR__.'/fixtures/sec_2fa/TwoFactorAuth.class.php');
    }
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
// acl.db con una fila heredada: solo md5_password, sin password_hash
$md5Db = "$scratch/md5.db";
$pdo = new PDO("sqlite:$md5Db");
$pdo->exec("CREATE TABLE acl_user (id INTEGER PRIMARY KEY, name varchar(50), description varchar(180), md5_password varchar(50), extension varchar(20), password_hash TEXT DEFAULT '')");
$pdo->exec("INSERT INTO acl_user (id, name, description, md5_password, extension, password_hash) VALUES (1, 'admin', 'admin', '".md5('Legacy.Web-4')."', '', '')");
$pdo = NULL;
$corruptDb = "$scratch/corrupt.db";
file_put_contents($corruptDb, str_repeat("not a sqlite database\n", 64));
$auditLog = "$scratch/audit.log";
register_shutdown_function(function () use ($scratch) { foreach (glob("$scratch/*") as $f) @unlink($f); @rmdir($scratch); });

function attempt($json, $db = NULL, $env = '') {
    global $aclDb, $auditLog;
    @unlink($auditLog);
    $out = shell_exec($env.' php -d error_reporting=-1 -d display_errors=1 '.escapeshellarg(__FILE__).' --child '.escapeshellarg($json).' '
        .escapeshellarg($db ?? $aclDb).' '.escapeshellarg($auditLog).' 2>&1');
    return (string)$out;
}
function auditLines() {
    global $auditLog;
    return is_file($auditLog) ? file($auditLog, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : array();
}
// failregex del filtro tlania-gui de Fail2Ban: copia en tests/fixtures/fail2ban/tlania-gui.conf (de tlania-security,
// setup/etc/fail2ban/filter.d/tlania-gui.conf). La prueba no necesita git ni otros repositorios; si el archivo del filtro
// está en un clon hermano de tlania-security, solo se comprueba que la copia sigue igual
$readRegex = function ($conf) { return is_string($conf) && preg_match('/^failregex = (.+)$/m', $conf, $mm) ? trim($mm[1]) : NULL; };
$failregex = $readRegex(@file_get_contents(__DIR__.'/fixtures/fail2ban/tlania-gui.conf'));
check(is_string($failregex) && strpos($failregex, '<HOST>') !== FALSE, 'the failregex fixture is readable');
foreach (array(dirname(__DIR__, 2).'/tlania-security', dirname(__DIR__, 4).'/tlania-security') as $dir) {
    $live = $readRegex(@file_get_contents("$dir/setup/etc/fail2ban/filter.d/tlania-gui.conf"));
    if (is_string($live)) { check($live === $failregex, "the failregex fixture equals the filter in $dir"); break; }
}
// Fail2Ban quita la fecha (datepattern ^\[%b %d %H:%M:%S\]) antes de aplicar failregex
$f2bHost = function ($line) use ($failregex) {
    if (!preg_match('/^\[[A-Z][a-z]{2} \d{2} \d{2}:\d{2}:\d{2}\]/', $line, $d)) return NULL;
    $rx = str_replace(array('%(__prefix_line)s', '<HOST>'), array('\s*', '(?P<host>\S+)'), $failregex);
    return preg_match('/'.str_replace('/', '\/', $rx).'/', substr($line, strlen($d[0])), $m) ? $m['host'] : NULL;
};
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
// B1: cada fallo deja la línea de audit.log que cuenta Fail2Ban (tlania-gui), sin la contraseña
$o = attempt('{"user":"admin","password":"Imported.Web-x"}');
$l = auditLines();
check(count($l) === 1, 'B1: a failed admin password writes one audit.log line');
check(isset($l[0]) && $f2bHost($l[0]) === '203.0.113.9', 'B1: the line matches the tlania-gui failregex with REMOTE_ADDR as the host');
check(isset($l[0]) && strpos($l[0], 'Failed password for admin') !== FALSE, 'B1: the line says Failed password for admin');
check(strpos(implode("\n", $l), 'Imported.Web') === FALSE && strpos(implode("\n", $l), '198.51.100.77') === FALSE,
    'B1: the line has neither the password nor the X-Forwarded-For address');
check($o === '', 'B1: the failed answer has an empty body');
attempt('{"user":"nobody","password":"Imported.Web-x"}');
$l = auditLines();
check(count($l) === 1 && $f2bHost($l[0]) === '203.0.113.9' && strpos($l[0], 'Invalid user nobody') !== FALSE,
    'B1: an unknown user writes one Invalid user line that the failregex matches');
attempt('{"user":"x from 8.8.8.8","password":"y"}');
$l = auditLines();
check(count($l) === 1 && $f2bHost($l[0]) === '203.0.113.9', 'B1: a user name with spaces is URL-encoded and cannot change the host');
attempt('{"user":true,"password":true}');
$l = auditLines();
check(count($l) === 1 && $f2bHost($l[0]) === '203.0.113.9', 'B1: a non-string user also writes a line the failregex matches');
attempt('{"user":"admin","password":"Imported.Web-2"}');
check(auditLines() === array(), 'B1: a successful login writes no failure line');
// acl.db ausente o dañado: 403 sin cuerpo y sin texto de PHP
foreach (array('missing' => "$scratch/missing.db", 'corrupt' => $corruptDb) as $k => $db) {
    $o = attempt('{"user":"admin","password":"Imported.Web-2"}', $db);
    check($o === '', "acl.db $k: no token, empty body, no PHP text");
}
check(!is_file("$scratch/missing.db"), 'acl.db missing: the API does not create it');
foreach (array('Admin', 'admin ', ' admin', "admin' OR '1'='1", "admin'--") as $u) {
    $o = attempt(json_encode(array('user' => $u, 'password' => 'Imported.Web-2')));
    check(!$authorized($o), 'no token for user '.json_encode($u).' with the admin web password');
}
check($authorized(attempt('{"user":"admin","password":"Legacy.Web-4"}', $md5Db)), 'admin row with a legacy MD5 hash and the right password gets a token');
check(!$authorized(attempt('{"user":"admin","password":"Legacy.Web-5"}', $md5Db)), 'admin row with a legacy MD5 hash and a wrong password: no token');
// doble factor: el mismo acl.db con un secreto para admin
$tfaDb = "$scratch/tfa.db";
copy($aclDb, $tfaDb);
$pdo = new PDO("sqlite:$tfaDb");
// paloACL::getTwoFactorSecret() agrega la columna si falta (como en el inicio de sesión web)
$cols = array_column($pdo->query("PRAGMA table_info('acl_user')")->fetchAll(PDO::FETCH_ASSOC), 'name');
if (!in_array('twofactorsecret', $cols, TRUE)) $pdo->exec("ALTER TABLE acl_user ADD twofactorsecret varchar(200) DEFAULT ''");
$pdo->exec("UPDATE acl_user SET twofactorsecret = 'TESTSECRET234567' WHERE name = 'admin'");
$pdo = NULL;
$o = attempt('{"user":"admin","password":"Imported.Web-2"}', $tfaDb);
$l = auditLines();
check(!$authorized($o) && $o === '', '2FA: secret set and no code: 403 without a token');
check(count($l) === 1 && $f2bHost($l[0]) === '203.0.113.9' && strpos($l[0], 'Failed two factore code for admin') !== FALSE,
    '2FA: secret set and no code: one audit.log line the failregex matches');
$o = attempt('{"user":"admin","password":"Imported.Web-2","code":"123456"}', $tfaDb);
$l = auditLines();
check(!$authorized($o) && count($l) === 1 && strpos($l[0], 'Failed two factore code for admin') !== FALSE, '2FA: wrong code: 403 and an audit line');
check(!$authorized(attempt('{"user":"admin","password":"Imported.Web-2","code":246810}', $tfaDb)), '2FA: a numeric (non-string) code: no token');
$o = attempt('{"user":"admin","password":"Imported.Web-2","code":"246810"}', $tfaDb);
check($authorized($o) && auditLines() === array(), '2FA: the right code gets a token and no failure line');
check(!$authorized(attempt('{"user":"admin","password":"Imported.Web-x","code":"246810"}', $tfaDb)), '2FA: the right code with a wrong password: no token');
check(!$authorized(attempt('{"user":"admin","password":"Imported.Web-2","code":"246810"}', $tfaDb, 'TEST_2FA_MODULE=missing')),
    '2FA: secret set and the sec_2fa module missing: no token (fail closed)');
check(!$authorized(attempt('{"user":"admin","password":"Imported.Web-2","code":"246810"}', $tfaDb, 'TLANIA_TEST_2FA_UNLICENSED=1')),
    '2FA: secret set and the sec_2fa module without license: no token (fail closed)');
check($authorized(attempt('{"user":"admin","password":"Imported.Web-2"}', $aclDb, 'TEST_2FA_MODULE=missing')),
    '2FA: no secret: the web password gets a token as before, without the module');
check($authorized(attempt('{"user":"admin","password":"Secret.Pw-1"}', $tfaDb)), '2FA: the AMI password (amiadminpwd) is unchanged');
// la contraseña web de admin igual a amiadminpwd (estado inicial típico) no salta el doble factor
$sameDb = "$scratch/same.db";
copy($tfaDb, $sameDb);
$pdo = new PDO("sqlite:$sameDb");
$pdo->prepare("UPDATE acl_user SET password_hash = ? WHERE name = 'admin'")->execute(array(paloACL::hashPassword('Secret.Pw-1')));
$pdo = NULL;
$o = attempt('{"user":"admin","password":"Secret.Pw-1"}', $sameDb);
$l = auditLines();
check(!$authorized($o) && $o === '' && count($l) === 1 && strpos($l[0], 'Failed two factore code for admin') !== FALSE,
    '2FA: web password equal to amiadminpwd, secret set, no code: 403 and an audit line');
check($authorized(attempt('{"user":"admin","password":"Secret.Pw-1","code":"246810"}', $sameDb)),
    '2FA: web password equal to amiadminpwd with the right code gets a token');
foreach (array('[]', '""', '" 246810"', '"0246810"', '"246810 "', 'true', 'null', '{"a":1}') as $c) {
    check(!$authorized(attempt('{"user":"admin","password":"Imported.Web-2","code":'.$c.'}', $tfaDb)), "2FA: code $c: no token");
}
check($authorized(attempt('form:user=admin&password=Imported.Web-2&code=246810', $tfaDb)), '2FA: code as a form (POST) field works like JSON');
check(!$authorized(attempt('form:user=admin&password=Imported.Web-2&code=111111', $tfaDb)), '2FA: a wrong form (POST) code: no token');
// secreto NULL o de espacios: como index.php, que pide el código si el secreto es <> '' (NULL no, "  " sí)
foreach (array('NULL' => TRUE, "'  '" => FALSE) as $v => $tokenWithoutCode) {
    $db = "$scratch/sec".md5($v).'.db';
    copy($tfaDb, $db);
    $pdo = new PDO("sqlite:$db"); $pdo->exec("UPDATE acl_user SET twofactorsecret = $v WHERE name = 'admin'"); $pdo = NULL;
    check($authorized(attempt('{"user":"admin","password":"Imported.Web-2"}', $db)) === $tokenWithoutCode,
        "2FA: secret $v: ".($tokenWithoutCode ? 'no code needed, as on the web login' : 'a code is required, as on the web login'));
}
// sin la columna twofactorsecret y acl.db de solo lectura: getTwoFactorSecret() no puede agregarla y da FALSE
$roDb = "$scratch/ro.db";
$pdo = new PDO("sqlite:$roDb");
$pdo->exec("CREATE TABLE acl_user (id INTEGER PRIMARY KEY, name varchar(50), description varchar(180), md5_password varchar(50), extension varchar(20), password_hash TEXT DEFAULT '')");
$pdo->prepare("INSERT INTO acl_user VALUES (1, 'admin', 'admin', '', '', ?)")->execute(array(paloACL::hashPassword('Imported.Web-2')));
$pdo = NULL;
chmod($roDb, 0444);
if (posix_getuid() !== 0) {
    $o = attempt('{"user":"admin","password":"Imported.Web-2","code":"246810"}', $roDb);
    check(!$authorized($o) && $o === '', '2FA: the secret cannot be read (read-only acl.db without the column): 403, fail closed');
}
foreach (array('{"user":true,"password":true}', '{"user":"admin","password":true}', '{"user":true,"password":"Secret.Pw-1"}',
               '{"user":"admin","password":0}', '{"user":"admin","password":["x"]}', '{"user":"admin","password":null}',
               '{"user":"admin"}', '{}', 'not json') as $b) {
    $o = attempt($b);
    check(!$authorized($o), "no token for $b");
    check(stripos($o, 'Deprecated') === FALSE && stripos($o, 'Fatal') === FALSE && stripos($o, 'Warning') === FALSE,
        "no PHP error text for $b");
}
exit($fail ? 1 : 0);
