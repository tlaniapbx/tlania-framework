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
 * Las contraseñas web de Tlania (acl.db acl_user) se almacenan como un hash lento con sal
 * en lugar de MD5 sin sal, y el MD5 nunca se acepta como credencial.
 * - password_hash = "pbkdf2_sha256$<iterations>$<salt>$<derived>": iterations
 *   600000, salt de 32 caracteres hexadecimales en minúscula (la cadena hexadecimal es la sal de PBKDF2),
 *   derived = hexadecimal en minúscula de la salida PBKDF2-HMAC-SHA256 de 32 bytes.
 *   Los verificadores aceptan de 10000 a 10000000 iteraciones, con comparación en tiempo constante.
 * - checkPassword(): password_hash cuando está definido; de lo contrario el md5_password heredado,
 *   y una coincidencia heredada actualiza la fila.
 * - md5_password se conserva (a partir del texto plano) solo para usuarios con una fila en
 *   iptables.db portknock_user_auth; '' para todos los demás.
 * - La sesión conserva sessionToken() = sha256("tlania-session:" . credential),
 *   que se verifica de nuevo con checkSessionToken(); un cambio de contraseña lo invalida.
 * - Un acl.db antiguo sin la columna password_hash la obtiene en tiempo de ejecución, y
 *   la actualización version_sql la agrega en la instalación y al actualizar desde 5.0.0-13.
 * Uso: php tests/web_password_hash_test.php
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL'), ": $name", ($ok || $detail === '' ? '' : "\n  $detail"), "\n";
    if (!$ok) $failures++;
}
function finish()
{
    global $failures, $scratch;
    if ($failures == 0) {
        exec('rm -rf '.escapeshellarg($scratch));
    } else {
        echo "scratch kept: $scratch\n";
    }
    echo ($failures ? "FAILED: $failures" : 'ALL PASS'), "\n";
    exit($failures ? 1 : 0);
}

$repo = dirname(__DIR__);
$html = "$repo/framework/html";
$scratch = sys_get_temp_dir().'/web_password_hash_test.'.bin2hex(random_bytes(6));
mkdir($scratch, 0700);

require_once "$html/libs/paloSantoDB.class.php";
require_once "$html/libs/paloSantoACL.class.php";

$api = array('hashPassword', 'verifyPasswordHash', 'checkPassword', 'sessionToken', 'checkSessionToken');
foreach ($api as $m) check("paloACL::$m exists", method_exists('paloACL', $m));
check('paloACL::authenticateUser (pass-the-hash) is gone', !method_exists('paloACL', 'authenticateUser'));
foreach ($api as $m) if (!method_exists('paloACL', $m)) finish();

/* ---- S2 formato y verificación ---- */
$h = paloACL::hashPassword('palosanto');
check('default hash format pbkdf2_sha256$600000$<32 hex>$<64 hex>',
    preg_match('/^pbkdf2_sha256\$600000\$[0-9a-f]{32}\$[0-9a-f]{64}$/', $h) === 1, $h);
list(, $it, $salt, $dk) = explode('$', $h);
check('derived = hash_pbkdf2(sha256, pw, hex salt string, 600000, 64 hex)',
    hash_equals(hash_pbkdf2('sha256', 'palosanto', $salt, 600000, 64, false), $dk));
check('good password verifies', paloACL::verifyPasswordHash('palosanto', $h));
check('wrong password rejected', !paloACL::verifyPasswordHash('palosantO', $h));
check('salt is random', paloACL::hashPassword('x', 10000) !== paloACL::hashPassword('x', 10000));

$salt = '00112233445566778899aabbccddeeff';
$vector1000 = 'cc06731b408271c0b42e62e7e3e377e07aea6da8a5a966123e3d99a3b6a0f46a';
$vector10000 = '5763dc53a1146472f0f51bd445a0e69c8daa5fc7776cf670508a1dde8a065ed2';
check('cross-check vector: secret / 0011..eeff / 1000',
    hash_pbkdf2('sha256', 'secret', $salt, 1000, 64, false) === $vector1000);
check('cross-check vector verifies at 10000 iterations',
    paloACL::verifyPasswordHash('secret', "pbkdf2_sha256\$10000\$$salt\$$vector10000"));
check('1000 iterations is below the accepted range',
    !paloACL::verifyPasswordHash('secret', "pbkdf2_sha256\$1000\$$salt\$$vector1000"));
check('9999 iterations rejected',
    !paloACL::verifyPasswordHash('secret', "pbkdf2_sha256\$9999\$$salt\$"
        .hash_pbkdf2('sha256', 'secret', $salt, 9999, 64, false)));
check('10000001 iterations rejected without hashing',
    !paloACL::verifyPasswordHash('secret', "pbkdf2_sha256\$10000001\$$salt\$$vector10000"));
$tampered = array(
    'derived changed'   => "pbkdf2_sha256\$10000\$$salt\$".strrev($vector10000),
    'salt changed'      => "pbkdf2_sha256\$10000\$ffeeddccbbaa99887766554433221100\$$vector10000",
    'iterations changed'=> "pbkdf2_sha256\$10001\$$salt\$$vector10000",
    'other algorithm'   => "pbkdf2_sha1\$10000\$$salt\$$vector10000",
    'uppercase hex'     => "pbkdf2_sha256\$10000\$$salt\$".strtoupper($vector10000),
    'truncated derived' => "pbkdf2_sha256\$10000\$$salt\$".substr($vector10000, 0, 63),
    'extra field'       => "pbkdf2_sha256\$10000\$$salt\$$vector10000\$x",
    'empty'             => '',
    'md5 of password'   => md5('secret'),
);
foreach ($tampered as $k => $v) check("tampered value rejected: $k", !paloACL::verifyPasswordHash('secret', $v));
check('non-string password rejected', !paloACL::verifyPasswordHash(array('secret'), "pbkdf2_sha256\$10000\$$salt\$$vector10000"));

/* ---- Comportamiento de la BD: un acl.db antiguo (sin la columna password_hash) ---- */
function old_acl_db($path, $users)
{
    $db = new PDO("sqlite:$path");
    $db->exec('CREATE TABLE acl_user (id INTEGER PRIMARY KEY, name varchar(50), description varchar(180), md5_password varchar(50), extension varchar(20))');
    foreach ($users as $id => $u) {
        $st = $db->prepare('INSERT INTO acl_user (id, name, md5_password) VALUES (?, ?, ?)');
        $st->execute(array($id, $u[0], $u[1]));
    }
}
function columns($path)
{
    $db = new PDO("sqlite:$path");
    return array_column($db->query("PRAGMA table_info('acl_user')")->fetchAll(PDO::FETCH_ASSOC), 'name');
}
function row($path, $name)
{
    $db = new PDO("sqlite:$path");
    $st = $db->prepare('SELECT * FROM acl_user WHERE name = ?');
    $st->execute(array($name));
    return $st->fetch(PDO::FETCH_ASSOC);
}
function make_acl($path, $pk = NULL)
{
    $pDB = new paloDB("sqlite3:///$path");
    $acl = new paloACL($pDB);
    $acl->portknockDbPath = is_null($pk) ? dirname($path).'/no-iptables.db' : $pk;
    $acl->passwordIterations = 10000;
    return $acl;
}

$users = array(1 => array('admin', md5('palosanto')), 2 => array('pkuser', md5('knock')),
               3 => array('carol', md5('carolpw')));
$pk = "$scratch/iptables.db";
$pdb = new PDO("sqlite:$pk");
$pdb->exec('CREATE TABLE portknock_user_auth (id integer PRIMARY KEY, id_user integer NOT NULL, id_port integer NOT NULL)');
$pdb->exec('INSERT INTO portknock_user_auth VALUES (10, 2, 1)');
$pdb = NULL;
file_put_contents("$scratch/notable.db", '');

/* S6: adición diferida de la columna en un acl.db antiguo restaurado */
old_acl_db("$scratch/lazy.db", $users);
$acl = make_acl("$scratch/lazy.db");
$t = $acl->sessionToken('admin');
check('sessionToken on old acl.db adds password_hash', in_array('password_hash', columns("$scratch/lazy.db")));
check('legacy session token = sha256("tlania-session:" . md5_password)',
    $t === hash('sha256', 'tlania-session:'.md5('palosanto')), var_export($t, true));

/* S3/S5/S7: fila con MD5 heredado aceptada una vez y actualizada; el MD5 nunca es una contraseña */
old_acl_db("$scratch/acl.db", $users);
$acl = make_acl("$scratch/acl.db", $pk);
check('MD5 itself rejected as password (legacy row)', !$acl->checkPassword('admin', md5('palosanto')));
check('wrong password rejected (legacy row)', !$acl->checkPassword('admin', 'nope'));
check('legacy row untouched after failures', row("$scratch/acl.db", 'admin')['password_hash'] == '');
check('empty password rejected', !$acl->checkPassword('admin', ''));
check('non-string password rejected', !$acl->checkPassword('admin', array('palosanto')));
check('unknown user rejected', !$acl->checkPassword('nobody', 'palosanto'));
$oldToken = $acl->sessionToken('admin');
check('legacy password accepted', $acl->checkPassword('admin', 'palosanto'));
$r = row("$scratch/acl.db", 'admin');
check('legacy row upgraded to password_hash', paloACL::verifyPasswordHash('palosanto', $r['password_hash']), $r['password_hash']);
check('non-portknock user: md5_password cleared', $r['md5_password'] === '', var_export($r['md5_password'], true));
check('upgraded row: password still accepted', $acl->checkPassword('admin', 'palosanto'));
check('upgraded row: MD5 rejected', !$acl->checkPassword('admin', md5('palosanto')));
check('upgraded row: stored hash rejected as password', !$acl->checkPassword('admin', $r['password_hash']));
$newToken = $acl->sessionToken('admin');
check('session token derives from password_hash after upgrade',
    $newToken === hash('sha256', 'tlania-session:'.$r['password_hash']));
check('checkSessionToken accepts the current token', $acl->checkSessionToken('admin', $newToken));
check('checkSessionToken rejects the pre-upgrade token', !$acl->checkSessionToken('admin', $oldToken));
check('checkSessionToken rejects the MD5', !$acl->checkSessionToken('admin', md5('palosanto')));
check('checkSessionToken rejects the stored hash', !$acl->checkSessionToken('admin', $r['password_hash']));
check('checkSessionToken rejects another user', !$acl->checkSessionToken('carol', $newToken));
check('checkSessionToken rejects empty/non-string', !$acl->checkSessionToken('admin', '') && !$acl->checkSessionToken('admin', NULL));

/* S4: los usuarios de portknock conservan md5(password) */
check('portknock user: legacy password accepted', $acl->checkPassword('pkuser', 'knock'));
$r = row("$scratch/acl.db", 'pkuser');
check('portknock user: md5_password kept', $r['md5_password'] === md5('knock'), var_export($r['md5_password'], true));
check('portknock user: password_hash set', paloACL::verifyPasswordHash('knock', $r['password_hash']));
$db = new PDO("sqlite:$scratch/acl.db");
$db->exec("UPDATE acl_user SET md5_password = '' WHERE name = 'pkuser'");
check('portknock user: login refreshes an empty md5_password',
    $acl->checkPassword('pkuser', 'knock') && row("$scratch/acl.db", 'pkuser')['md5_password'] === md5('knock'));
$db->exec("UPDATE acl_user SET md5_password = '".md5('stale')."' WHERE name = 'carol'");
$db->exec("UPDATE acl_user SET password_hash = '".paloACL::hashPassword('carolpw', 10000)."' WHERE name = 'carol'");
check('hashed row: stale md5 ignored, login clears it for non-portknock user',
    !$acl->checkPassword('carol', 'stale') && $acl->checkPassword('carol', 'carolpw')
    && row("$scratch/acl.db", 'carol')['md5_password'] === '');

/* falta iptables.db / falta la tabla: nadie es usuario de portknock */
foreach (array('missing iptables.db' => "$scratch/none.db", 'iptables.db without table' => "$scratch/notable.db") as $k => $p) {
    $f = "$scratch/pk-".md5($k).'.db';
    old_acl_db($f, $users);
    $a = make_acl($f, $p);
    check("$k: login works", $a->checkPassword('pkuser', 'knock'));
    check("$k: md5_password cleared", row($f, 'pkuser')['md5_password'] === '');
}
check('missing iptables.db is not created', !file_exists("$scratch/none.db"));

/* createUser / changePassword reciben el texto plano */
check('createUser rejects an empty password', !$acl->createUser('dave', 'Dave', ''));
check('createUser rejects a non-string password', !$acl->createUser('dave', 'Dave', array('x')));
check('createUser stores nothing on rejection', row("$scratch/acl.db", 'dave') === FALSE);
check('createUser with plaintext', $acl->createUser('dave', 'Dave', 'davepw'));
$r = row("$scratch/acl.db", 'dave');
check('createUser stores password_hash of the plaintext', paloACL::verifyPasswordHash('davepw', $r['password_hash']));
check('createUser stores md5_password = \'\'', $r['md5_password'] === '', var_export($r['md5_password'], true));
check('created user logs in', $acl->checkPassword('dave', 'davepw'));

$id = $acl->getIdUser('admin');
$before = $acl->sessionToken('admin');
check('changePassword rejects an empty password', !$acl->changePassword($id, ''));
check('changePassword rejects a non-string password', !$acl->changePassword($id, NULL));
check('changePassword with plaintext', $acl->changePassword($id, 'n3wpass'));
$r = row("$scratch/acl.db", 'admin');
check('changePassword stores password_hash of the plaintext', paloACL::verifyPasswordHash('n3wpass', $r['password_hash']));
check('changePassword keeps md5_password empty (no portknock)', $r['md5_password'] === '');
check('new password accepted, old rejected', $acl->checkPassword('admin', 'n3wpass') && !$acl->checkPassword('admin', 'palosanto'));
check('password change invalidates the old session token', !$acl->checkSessionToken('admin', $before));
check('token after change accepted', $acl->checkSessionToken('admin', $acl->sessionToken('admin')));
check('changePassword on portknock user sets md5(new)',
    $acl->changePassword($acl->getIdUser('pkuser'), 'kn0ck2') && row("$scratch/acl.db", 'pkuser')['md5_password'] === md5('kn0ck2'));

/* changePassword en un acl.db antiguo agrega la columna */
old_acl_db("$scratch/old2.db", $users);
$a = make_acl("$scratch/old2.db");
check('changePassword on old acl.db adds the column and stores the hash',
    $a->changePassword(3, 'abc') && paloACL::verifyPasswordHash('abc', row("$scratch/old2.db", 'carol')['password_hash']));
old_acl_db("$scratch/old3.db", $users);
$a = make_acl("$scratch/old3.db");
check('createUser on old acl.db adds the column', $a->createUser('erin', '', 'erinpw')
    && paloACL::verifyPasswordHash('erinpw', row("$scratch/old3.db", 'erin')['password_hash']));

/* ---- S6: archivos de actualización del esquema, aplicados como lo hace tlania-dbprocess ---- */
$src = file_get_contents("$repo/additionals/usr/bin/tlania-dbprocess");
$tokens = token_get_all($src);
$want = array('sortArray', 'compareRpmVersion', 'imprimirArreglo', 'getSQLUpdateString');
$code = '';
for ($i = 0, $n = count($tokens); $i < $n; $i++) {
    if (is_array($tokens[$i]) && $tokens[$i][0] == T_FUNCTION) {
        $j = $i + 1;
        while (is_array($tokens[$j]) && $tokens[$j][0] == T_WHITESPACE) $j++;
        if (is_array($tokens[$j]) && in_array($tokens[$j][1], $want)) {
            $depth = 0; $started = FALSE; $buf = '';
            for ($k = $i; $k < $n; $k++) {
                $s = is_array($tokens[$k]) ? $tokens[$k][1] : $tokens[$k];
                $buf .= $s;
                if ($s === '{' || (is_array($tokens[$k]) && in_array($tokens[$k][0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES)))) { $depth++; $started = TRUE; }
                if ($s === '}') { $depth--; if ($started && $depth == 0) break; }
            }
            $code .= $buf."\n";
            $i = $k;
        }
    }
}
eval($code);
$dbdir = "$repo/framework/setup/db";
$install = '';
foreach (glob("$dbdir/install/acl/*.sql") as $f) $install .= file_get_contents($f)."\n";
$install .= getSQLUpdateString(array('0.0.0', '0'), $dbdir, 'update', 'acl');
try {
    $db = new PDO("sqlite:$scratch/install.db");
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->exec($install);
    check('fresh install: acl_user has password_hash', in_array('password_hash', columns("$scratch/install.db")));
} catch (PDOException $e) {
    check('fresh install SQL applies', FALSE, $e->getMessage());
}
$upd = getSQLUpdateString(array('5.0.0', '13'), $dbdir, 'update', 'acl');
check('upgrade from 5.0.0-13 has SQL to apply', trim((string)$upd) !== '');
old_acl_db("$scratch/upgrade.db", $users);
try {
    $db = new PDO("sqlite:$scratch/upgrade.db");
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (trim((string)$upd) !== '') $db->exec($upd);
    check('upgrade from 5.0.0-13 adds password_hash', in_array('password_hash', columns("$scratch/upgrade.db")));
    $a = make_acl("$scratch/upgrade.db");
    check('upgraded acl.db: legacy admin still logs in', $a->checkPassword('admin', 'palosanto'));
} catch (PDOException $e) {
    check('upgrade SQL applies', FALSE, $e->getMessage());
}
check('upgrade from 5.0.0-14 applies nothing new',
    trim((string)getSQLUpdateString(array('5.0.0', '14'), $dbdir, 'update', 'acl')) === '');

/* Sin oráculo de nombres de usuario: un usuario desconocido cuesta un PBKDF2 igual que uno conocido */
old_acl_db("$scratch/timing.db", array(1 => array('admin', md5('palosanto'))));
$acl = make_acl("$scratch/timing.db");
$acl->passwordIterations = 200000;
check('timing fixture: admin upgraded to a 200000-iteration hash', $acl->checkPassword('admin', 'palosanto'));
$t0 = microtime(TRUE); $acl->checkPassword('admin', 'wrong'); $tKnown = microtime(TRUE) - $t0;
$t0 = microtime(TRUE); $r = $acl->checkPassword('nobody', 'wrong'); $tUnknown = microtime(TRUE) - $t0;
check('unknown user refused after the same PBKDF2 work as a known one',
    $r === FALSE && $tUnknown >= 0.5 * $tKnown, sprintf('known %.3fs unknown %.3fs', $tKnown, $tUnknown));
check('stored value with a trailing newline rejected',
    !paloACL::verifyPasswordHash('secret', "pbkdf2_sha256\$10000\$$salt\$$vector10000\n"));

/* ---- llamadores: sin credencial MD5 y sin authenticateUser en ningún lugar ---- */
$callers = array('index.php', 'rest.php', 'libs/SOAPhandler.class.php', 'modules/userlist/index.php',
                 'modules/_tlaniautils/libs/tlaniautils.lib.php');
foreach ($callers as $c) {
    $s = file_get_contents("$html/$c");
    check("$c: no authenticateUser", strpos($s, 'authenticateUser') === FALSE);
    check("$c: no md5()", !preg_match('/\bmd5\s*\(/i', $s));
}
$out = array();
exec('grep -rln --include=*.php authenticateUser '.escapeshellarg($html), $out);
check('no authenticateUser caller left in framework/html', count($out) == 0, implode(' ', $out));
$s = file_get_contents("$html/index.php");
check('index.php: session stores sessionToken()', preg_match_all('/\$_SESSION\[\'tlania_pass\'\]\s*=\s*\$pACL->sessionToken\(/', $s) >= 2);
check('index.php: per-request check uses checkSessionToken', strpos($s, 'checkSessionToken($_SESSION[\'tlania_user\'], $_SESSION[\'tlania_pass\'])') !== FALSE);
check('index.php: 2FA pending login keeps no password in the session', strpos($s, "'2fa_pass'") === FALSE);
$s = file_get_contents("$html/rest.php");
check('rest.php: session via checkSessionToken, Basic via checkPassword',
    strpos($s, 'checkSessionToken(') !== FALSE && strpos($s, "checkPassword(\$auth_user, \$_SERVER['PHP_AUTH_PW'])") !== FALSE);
check('SOAPhandler: checkPassword', strpos(file_get_contents("$html/libs/SOAPhandler.class.php"), 'checkPassword(') !== FALSE);
foreach (array('modules/userlist/index.php', 'modules/_tlaniautils/libs/tlaniautils.lib.php') as $c) {
    check("$c: own password change refreshes the session token",
        strpos(file_get_contents("$html/$c"), "\$_SESSION['tlania_pass'] = \$pACL->sessionToken(") !== FALSE);
}

finish();
