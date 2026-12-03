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
 * obtenerClaveConocidaMySQL('root') (libs/misc.lib.php) lee la contraseña de root de MariaDB
 * (mysqlrootpwd) de /etc/tlania.conf.
 * - Sin el archivo devolvía una variable no definida (aviso "Undefined variable $ret" en
 *   PHP 8). Ahora devuelve NULL sin aviso (el valor que daba la variable no definida);
 *   con el archivo y sin mysqlrootpwd sigue devolviendo '' y con la clave, su valor.
 * - El archivo se puede dar como tercer argumento (pruebas); el predeterminado sigue siendo /etc/tlania.conf.
 * Uso: php tests/mysql_root_password_test.php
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

$rf = new ReflectionFunction('obtenerClaveConocidaMySQL');
$hasFileParam = $rf->getNumberOfParameters() >= 3;
check('config file path can be given (testable)', $hasFileParam);
if ($hasFileParam) {
	$params = $rf->getParameters();
	check('default config file is /etc/tlania.conf',
		$params[2]->isDefaultValueAvailable() && $params[2]->getDefaultValue() === '/etc/tlania.conf');
}
if (!$hasFileParam) {
	echo "FAILED: $failures\n";
	exit(1);
}

$d = sys_get_temp_dir().'/mysql_root_pw_test_'.getmypid();
mkdir($d, 0700);
file_put_contents("$d/with.conf", "mysqlrootpwd = s3cr3t\ncyrususerpwd=x\n");
file_put_contents("$d/without.conf", "cyrususerpwd=x\n");

check('reads mysqlrootpwd', obtenerClaveConocidaMySQL('root', $html, "$d/with.conf") === 's3cr3t',
	var_export(obtenerClaveConocidaMySQL('root', $html, "$d/with.conf"), true));
check("'' without mysqlrootpwd (unchanged)", obtenerClaveConocidaMySQL('root', $html, "$d/without.conf") === '');
$errors = array();
$r = obtenerClaveConocidaMySQL('root', $html, "$d/missing.conf");
check('NULL without the file', $r === NULL, var_export($r, true));
check('no PHP notice or warning without the file', count($errors) == 0, implode("\n  ", $errors));

exec('rm -rf '.escapeshellarg($d));
echo ($failures ? "FAILED: $failures" : 'ALL PASS')."\n";
exit($failures ? 1 : 0);
