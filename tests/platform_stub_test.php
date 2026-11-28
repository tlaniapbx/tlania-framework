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
 * Web stub of the platform layer: framework/html/libs/TlaniaPlatform.class.php is a one-line
 * require_once of the root-owned class /usr/share/tlania/libs/TlaniaPlatform.class.php, which
 * the tlania-config-helpers package ships (D42). Web code never gets its own copy of the class.
 * Checks:
 * - the stub's only statement is that require_once (no other path, no fallback);
 * - with the installed path replaced by the sibling checkout ../tlania-config_helpers in a
 *   scratch copy (Sandbox pattern), loading the stub defines TlaniaPlatform and reads the
 *   shipped Debian data;
 * - this repository carries no copy of the class, of platform.sh or of the data files.
 * The sibling checkout is required: the test fails with a message when it is missing.
 * Usage: php tests/platform_stub_test.php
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
$installed = '/usr/share/tlania/libs/TlaniaPlatform.class.php';
$stub = "$top/framework/html/libs/TlaniaPlatform.class.php";
$layer = dirname($top).'/tlania-config_helpers';
$class = "$layer/platform/TlaniaPlatform.class.php";
$data = "$layer/platform/platform.d/debian13.conf";

$stubText = is_file($stub) ? file_get_contents($stub) : '';
check('web stub exists', $stubText !== '');
$stubCode = preg_replace('/^<\?php\s*/', '', trim(preg_replace('#/\*.*?\*/|//[^\n]*#s', '', $stubText)));
check('web stub only requires the root-owned class', $stubCode === "require_once '$installed';", $stubCode);

foreach (array('additionals/usr/share/tlania/libs', 'additionals/usr/share/tlania/platform.d',
               'additionals/usr/share/tlania/platform.sh') as $p) {
    check("no copy of the platform layer in this repository: $p", !file_exists("$top/$p"));
}

if (!is_file($class) || !is_file($data)) {
    check('platform layer found in the sibling checkout ../tlania-config_helpers', FALSE,
        "missing $class or $data: clone tlania-config_helpers next to tlania-framework (branch debian13)");
} else {
    $scratch = sys_get_temp_dir().'/platform_stub_test.'.getmypid();
    mkdir($scratch, 0700);
    $copy = "$scratch/TlaniaPlatform.class.php";
    file_put_contents($copy, str_replace($installed, $class, $stubText));
    $GLOBALS['TLANIA_PLATFORM_FILE'] = $data;
    require $copy;
    check('loading the stub defines TlaniaPlatform', class_exists('TlaniaPlatform', FALSE));
    $unit = class_exists('TlaniaPlatform', FALSE) ? TlaniaPlatform::unit('apache') : '';
    check('TlaniaPlatform::unit(apache) through the stub = apache2.service', $unit === 'apache2.service', $unit);
    unlink($copy);
    rmdir($scratch);
}

echo $failures ? "$failures FAILED\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
