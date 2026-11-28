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
 * obtenerClaveCyrusAdmin() (libs/misc.lib.php) lee la contraseña de administrador de Cyrus
 * (cyrususerpwd) de /etc/tlania.conf para los módulos de correo.
 * - 2026-11-18: cuando faltaba la clave devolvía el valor por defecto conocido
 *   "palosanto", y sin el archivo devolvía una variable indefinida.
 *   Ahora devuelve NULL en ambos casos (y cuando el archivo no es legible), y
 *   los llamadores (configs/email.conf.php, email_admin cyradm y vacations)
 *   informan "not configured" en lugar de iniciar sesión con una contraseña adivinable.
 * Uso: php tests/cyrus_admin_password_test.php
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) { $failures++; }
}
$html = dirname(__DIR__).'/framework/html/';
$errors = array();
set_error_handler(function ($no, $str, $file, $line) use (&$errors) {
	$errors[] = "$no: $str at $file:$line";
	return true;
});
require $html.'libs/misc.lib.php';

$src = file_get_contents($html.'libs/misc.lib.php');
check('no built-in default password', stripos($src, "'palosanto'") === false);
$cfg = file_get_contents($html.'configs/email.conf.php');
check('email.conf.php has no default password', stripos($cfg, "'palosanto'") === false);

$rf = new ReflectionFunction('obtenerClaveCyrusAdmin');
$hasFileParam = $rf->getNumberOfParameters() >= 2;
check('config file path can be given (testable)', $hasFileParam);
if (!$hasFileParam) {
	echo "FAILED: $failures\n";
	exit(1);
}

$d = sys_get_temp_dir().'/cyrus_pw_test_'.getmypid();
mkdir($d, 0700);
file_put_contents("$d/with.conf", "mysqlrootpwd=x\ncyrususerpwd = s3cr3t\n");
file_put_contents("$d/without.conf", "mysqlrootpwd=x\n");

check('reads cyrususerpwd', obtenerClaveCyrusAdmin($html, "$d/with.conf") === 's3cr3t',
	var_export(obtenerClaveCyrusAdmin($html, "$d/with.conf"), true));
check('NULL without cyrususerpwd', obtenerClaveCyrusAdmin($html, "$d/without.conf") === NULL,
	var_export(obtenerClaveCyrusAdmin($html, "$d/without.conf"), true));
check('NULL without the file', obtenerClaveCyrusAdmin($html, "$d/missing.conf") === NULL);
if (function_exists('posix_geteuid') && posix_geteuid() != 0) {
	chmod("$d/with.conf", 0);
	check('NULL when the file is unreadable', obtenerClaveCyrusAdmin($html, "$d/with.conf") === NULL);
}
check('no PHP notice or warning', count($errors) == 0, implode("\n  ", $errors));

exec('rm -rf '.escapeshellarg($d));
echo ($failures ? "FAILED: $failures" : 'ALL PASS')."\n";
exit($failures ? 1 : 0);
