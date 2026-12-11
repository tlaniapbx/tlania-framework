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
 * A7-04: «Acerca de Tlania» (y todo texto visible que use $arrConf['tlania_version']) muestra la
 * versión del producto, la de /etc/tlania-release (file.product_release de la capa de plataforma),
 * en la forma «0.1.0 alpha.7», no la versión del paquete tlania-framework guardada en settings.
 * - archivo del producto presente: «Tlania PBX 0.1.0 alpha.7» da «0.1.0 alpha.7»;
 * - archivo ausente, ilegible, sin versión o capa de plataforma ilegible: el valor anterior, sin avisos;
 * - configs/default.conf.php pasa el valor de settings como respaldo; se lee un archivo, sin comandos.
 * La clase se carga del clon hermano ../tlania-config_helpers; los valores se inyectan con
 * $GLOBALS['TLANIA_PLATFORM'].
 * Uso: php tests/about_product_version_test.php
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
$layer = dirname($top).'/tlania-config_helpers/platform';
if (!is_file("$layer/TlaniaPlatform.class.php")) {
    check('platform layer found in the sibling checkout ../tlania-config_helpers', FALSE, "missing $layer");
    echo "RESULT: FAIL (1)\n";
    exit(1);
}
require_once "$layer/TlaniaPlatform.class.php";
require_once "$html/libs/misc.lib.php";

$warnings = array();
set_error_handler(function ($no, $str, $file, $line) use (&$warnings) {
    $warnings[] = "$str at $file:$line";
    return TRUE;
});

$scratch = sys_get_temp_dir().'/about_product_version_test.'.getmypid();
mkdir($scratch, 0700, TRUE);
$prod = "$scratch/tlania-release";

check('tlania_product_version() exists', function_exists('tlania_product_version'));
if (!function_exists('tlania_product_version')) {
    @rmdir($scratch);
    echo "RESULT: FAIL ($failures)\n";
    exit(1);
}

// archivo del producto presente
file_put_contents($prod, "Tlania PBX 0.1.0 alpha.7\n");
$GLOBALS['TLANIA_PLATFORM'] = array('file.product_release' => $prod);
$v = tlania_product_version('5.0.0.58');
check('product file present: product version shown', $v === '0.1.0 alpha.7', var_export($v, TRUE));

file_put_contents($prod, "Tlania PBX 0.1.0\n");
$v = tlania_product_version('5.0.0.58');
check('final release: plain version shown', $v === '0.1.0', var_export($v, TRUE));

file_put_contents($prod, "Tlania PBX 0.1.0 beta.1 rc2\n");
$v = tlania_product_version('5.0.0.58');
check('release candidate: every qualifier kept', $v === '0.1.0 beta.1 rc2', var_export($v, TRUE));

// archivo ausente
$GLOBALS['TLANIA_PLATFORM'] = array('file.product_release' => "$scratch/missing");
$v = tlania_product_version('5.0.0.58');
check('product file missing: previous value', $v === '5.0.0.58', var_export($v, TRUE));

// ruta que no es un archivo
$GLOBALS['TLANIA_PLATFORM'] = array('file.product_release' => $scratch);
$v = tlania_product_version('5.0.0.58');
check('product path is a directory: previous value', $v === '5.0.0.58', var_export($v, TRUE));

// archivo ilegible (como root todo es legible: se omite ese caso)
file_put_contents($prod, "Tlania PBX 0.1.0 alpha.7\n");
$GLOBALS['TLANIA_PLATFORM'] = array('file.product_release' => $prod);
if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
    echo "SKIP: product file unreadable (running as root)\n";
} else {
    chmod($prod, 0000);
    $v = tlania_product_version('5.0.0.58');
    check('product file unreadable: previous value', $v === '5.0.0.58', var_export($v, TRUE));
    chmod($prod, 0644);
}

// archivo sin versión
file_put_contents($prod, "\n");
$v = tlania_product_version('5.0.0.58');
check('product file without a version: previous value', $v === '5.0.0.58', var_export($v, TRUE));

// capa de plataforma ilegible
unset($GLOBALS['TLANIA_PLATFORM']);
$GLOBALS['TLANIA_PLATFORM_FILE'] = "$scratch/no-such-platform.conf";
$v = tlania_product_version('5.0.0.58');
check('platform layer unreadable: previous value', $v === '5.0.0.58', var_export($v, TRUE));
unset($GLOBALS['TLANIA_PLATFORM_FILE']);

check('no PHP warning or notice', count($warnings) == 0, implode('; ', $warnings));
restore_error_handler();

$src = (string)file_get_contents("$html/libs/misc.lib.php");
check('the product version is read from a file, not by running a command',
    preg_match('/function tlania_product_version.*?\n\}/s', $src, $m) === 1
    && !preg_match('/\b(exec|shell_exec|system|passthru|proc_open|popen)\s*\(|`/', $m[0]));
$conf = (string)file_get_contents("$html/configs/default.conf.php");
check('default.conf.php feeds tlania_version from the product version, settings as fallback',
    strpos($conf, "\$arrConf['tlania_version'] = load_version_tlania(") !== FALSE
    && strpos($conf, "\$arrConf['tlania_version'] = tlania_product_version(\$arrConf['tlania_version']);") !== FALSE);

@unlink($prod);
@rmdir($scratch);
echo $failures ? "RESULT: FAIL ($failures)\n" : "RESULT: PASS\n";
exit($failures ? 1 : 0);
