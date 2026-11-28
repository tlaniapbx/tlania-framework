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
 * About/versions panel (framework/html/modules/_tlaniautils/libs/tlaniautils.lib.php,
 * obtenerDetallesRPMS(), T14.2) and its distribution rows (T14.1, no OS sniffing):
 * - packages come from bin.pkg_query of the platform layer (dpkg-query -W), run as an argv
 *   array (no shell), with the logical class names mapped through pkg.*;
 * - every row keeps the shape (name, version, release); release is empty for a native
 *   version; a package that is not installed (or only has its config files) gives no row;
 * - the distribution row comes from file.os_release (PRETTY_NAME, VERSION_ID) and the product
 *   row from file.product_release; with both files absent there is no row and no warning;
 * - an unreadable platform layer leaves the classes empty instead of a fatal error.
 * The class is loaded from the sibling checkout ../tlania-config_helpers (required); values
 * are injected with $GLOBALS['TLANIA_PLATFORM'] and a stub dpkg-query in a scratch directory.
 * Usage: php tests/package_versions_test.php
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
$layer = dirname($top).'/tlania-config_helpers/platform';
if (!is_file("$layer/TlaniaPlatform.class.php") || !is_file("$layer/platform.d/debian13.conf")) {
    check('platform layer found in the sibling checkout ../tlania-config_helpers', FALSE,
        "missing $layer: clone tlania-config_helpers next to tlania-framework (branch debian13)");
    echo "1 FAILED\n";
    exit(1);
}
require_once "$layer/TlaniaPlatform.class.php";

$phpErrors = array();
set_error_handler(function ($no, $str, $file, $line) use (&$phpErrors) {
    $phpErrors[] = "$str at $file:$line";
    return TRUE;
});

$lib = "$top/framework/html/modules/_tlaniautils/libs/tlaniautils.lib.php";
require_once $lib;
$src = file_get_contents($lib);
check('no rpm query left in the panel', !preg_match('/\brpm\s+-q/', $src));
check('no release file read by a fixed path (no OS sniffing)',
    strpos($src, "'/etc/redhat-release'") === FALSE && strpos($src, "'/etc/os-release'") === FALSE
    && strpos($src, "'/etc/tlania-release'") === FALSE);

// scratch: a directory with a space, so a shell command line would break the stub path
$scratch = sys_get_temp_dir().'/package_versions_test.'.getmypid();
$bin = "$scratch/bin dir";
mkdir($bin, 0700, TRUE);
// a copy owned by whoever runs the test: as root the layer refuses a file root does not own
$data = "$scratch/debian13.conf";
copy("$layer/platform.d/debian13.conf", $data);
chmod($data, 0644);
$GLOBALS['TLANIA_PLATFORM_FILE'] = $data;
$log = "$scratch/argv.log";
$fixture = "$scratch/dpkg.out";
file_put_contents($fixture, implode("\n", array(
    'tlania-framework 5.0.0.6 installed',
    'tlania 5.0.0.3 installed',
    'tlania-asterisk 24.0.0-1 installed',
    'tlania-asterisk-dahdi 24.0.0-1 installed',
    'tlania-dahdi-dkms 1:3.1.0-2+tlania1 installed',
    'tlania-config-helpers 5.0.0.6 installed',
    'tlaniapbx 5.0.0.4 installed',
    'postfix 3.10.4-1~deb13u1 installed',
    'cyrus-imapd 3.10.1-1 config-files',
    'prosody  not-installed',
    'tlania-old 1.0 config-files',
))."\n");
$stub = "$bin/dpkg-query";
file_put_contents($stub, "#!/bin/sh\nfor a in \"\$@\"; do printf '%s\\n' \"\$a\"; done > '$log'\n"
    ."cat '$fixture'\necho 'dpkg-query: no packages found matching hylafax' >&2\nexit 1\n");
chmod($stub, 0755);

$osr = "$scratch/os-release";
$prod = "$scratch/tlania-release";
file_put_contents($osr, "PRETTY_NAME=\"Debian GNU/Linux 13 (trixie)\"\nNAME=\"Debian GNU/Linux\"\n"
    ."VERSION_ID=\"13\"\nVERSION=\"13 (trixie)\"\nID=debian\n# comment\ngarbage line\n");
file_put_contents($prod, "Tlania 0.1.0 alpha\n");

$GLOBALS['TLANIA_PLATFORM'] = array(
    'bin.pkg_query'        => $stub,
    'file.os_release'      => $osr,
    'file.product_release' => $prod,
);

$phpErrors = array();
$r = obtenerDetallesRPMS();
$argv = is_file($log) ? explode("\n", rtrim(file_get_contents($log), "\n")) : array();

check('bin.pkg_query is run (path with a space: argv, no shell)', count($argv) > 0);
check('query arguments: -W -f with package, version and status',
    array_slice($argv, 0, 3) === array('-W', '-f', '${Package} ${Version} ${db:Status-Status}'),
    json_encode(array_slice($argv, 0, 3)));
$patterns = array_slice($argv, 3);
// the format ends with a newline, so the logged argument list has an empty line after it
if (isset($patterns[0]) && $patterns[0] === '') array_shift($patterns);
foreach (array('tlania*', 'tlaniapbx', 'tlania-asterisk*', 'postfix', 'cyrus-imapd', 'prosody',
               'tlania-dahdi-dkms', 'iaxmodem') as $p)
    check("pattern queried: $p", in_array($p, $patterns, TRUE), json_encode($patterns));
foreach (array('tlaniaPBX', 'asterisk*', 'dahdi') as $p)
    check("logical name not queried as is: $p", !in_array($p, $patterns, TRUE));

$shapeOk = TRUE;
foreach ($r as $class => $rows) {
    if (!is_array($rows)) { $shapeOk = FALSE; continue; }
    foreach ($rows as $row) if (!is_array($row) || count($row) != 3) $shapeOk = FALSE;
}
check('every row is (name, version, release)', $shapeOk, json_encode($r));
check('class keys kept', array_keys($r) === array('Distro', 'Kernel', 'Tlania', 'RoundCubeMail', 'Mail',
    'IM', 'TlaniaPBX', 'Asterisk', 'FAX', 'DRIVERS'), json_encode(array_keys($r)));

$want = array(
    'Tlania' => array(
        array('tlania', '5.0.0.3', ''),
        array('tlania-config-helpers', '5.0.0.6', ''),
        array('tlania-framework', '5.0.0.6', ''),
    ),
    'TlaniaPBX' => array(array('tlaniapbx', '5.0.0.4', '')),
    'Asterisk'  => array(array('tlania-asterisk', '24.0.0', '1'), array('tlania-asterisk-dahdi', '24.0.0', '1')),
    'Mail'      => array(array('postfix', '3.10.4', '1~deb13u1')),
    'DRIVERS'   => array(array('tlania-dahdi-dkms', '1:3.1.0', '2+tlania1')),
    'IM'        => array(),
    'FAX'       => array(),
    'RoundCubeMail' => array(),
);
foreach ($want as $class => $rows)
    check("class $class", isset($r[$class]) && $r[$class] === $rows, json_encode($r[$class] ?? NULL));
check('no "(not installed)" or dpkg-query error line in any row',
    strpos(json_encode($r), 'not installed') === FALSE && strpos(json_encode($r), 'dpkg-query') === FALSE);

$k = $r['Kernel'][0] ?? array();
check('kernel row: system, release, machine (uname -i is "unknown" on Debian)',
    $k === array(php_uname('s'), php_uname('r'), php_uname('m')), json_encode($k));

check('distribution rows: product, then OS from PRETTY_NAME/VERSION_ID',
    ($r['Distro'] ?? NULL) === array(array('Tlania alpha', '0.1.0', ''), array('Debian GNU/Linux (trixie)', '13', '')),
    json_encode($r['Distro'] ?? NULL));
check('no PHP warning with the files present', count($phpErrors) == 0, implode('; ', $phpErrors));

// os-release without VERSION_ID (testing/sid): version token of PRETTY_NAME; unquoted values
file_put_contents($osr, "NAME='Debian GNU/Linux'\nPRETTY_NAME=Debian GNU/Linux forky/sid\n");
unlink($prod);
$phpErrors = array();
$r = obtenerDetallesRPMS();
check('os-release without VERSION_ID, no product file: one OS row',
    ($r['Distro'] ?? NULL) === array(array('Debian GNU/Linux forky/sid', '', '')), json_encode($r['Distro'] ?? NULL));
check('no PHP warning without the product file', count($phpErrors) == 0, implode('; ', $phpErrors));

unlink($osr);
$phpErrors = array();
$r = obtenerDetallesRPMS();
check('both release files absent: no distribution row', !isset($r['Distro']), json_encode($r['Distro'] ?? NULL));
check('both release files absent: no PHP warning', count($phpErrors) == 0, implode('; ', $phpErrors));

// platform layer unreadable: empty classes, no fatal error, no warning
$GLOBALS['TLANIA_PLATFORM'] = array();
$GLOBALS['TLANIA_PLATFORM_FILE'] = "$scratch/missing.conf";
@unlink($log);
$phpErrors = array();
$fatal = '';
try {
    $r = obtenerDetallesRPMS();
} catch (Throwable $e) {
    $fatal = get_class($e).': '.$e->getMessage();
    $r = array();
}
check('platform layer unreadable: no exception', $fatal === '', $fatal);
check('platform layer unreadable: nothing run', !is_file($log));
check('platform layer unreadable: package classes empty, kernel row kept',
    isset($r['Tlania']) && $r['Tlania'] === array() && count($r['Kernel'] ?? array()) == 1, json_encode($r));
check('platform layer unreadable: no PHP warning', count($phpErrors) == 0, implode('; ', $phpErrors));

foreach (array($stub, $log, $fixture, $osr, $prod, $data) as $f) if (is_file($f)) unlink($f);
@rmdir($bin);
@rmdir($scratch);

echo $failures ? "$failures FAILED\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
