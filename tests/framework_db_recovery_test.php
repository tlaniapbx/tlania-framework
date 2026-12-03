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
 * checkFrameworkDatabases() (framework/html/libs/misc.lib.php): cuando una base de datos del
 * framework (acl.db, menu.db, samples.db, settings.db) falta o está vacía y existe una copia que dejó
 * el gestor de paquetes, la copia se renombra a su lugar. La rama .rpmsave se conserva (un
 * sistema restaurado desde un respaldo de EL puede traer una); dpkg deja .dpkg-old y .dpkg-dist.
 * Una base de datos existente y no vacía nunca se sobrescribe. Cada caso usa un $dbdir falso.
 * Uso: php tests/framework_db_recovery_test.php
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL'), ": $name", ($ok || $detail === '' ? '' : " ($detail)"), "\n";
    if (!$ok) $failures++;
}
$phpErrors = array();
set_error_handler(function ($no, $str, $file, $line) use (&$phpErrors) {
    $phpErrors[] = "$str at $file:$line";
    return TRUE;
});
require_once dirname(__DIR__).'/framework/html/libs/misc.lib.php';

$root = sys_get_temp_dir().'/framework_db_recovery_test.'.getmypid();
$n = 0;
function fresh_dir()
{
    global $root, $n;
    $d = "$root/".(++$n);
    mkdir($d, 0700, TRUE);
    return $d;
}
function listing($d)
{
    $r = array();
    foreach (scandir($d) as $e) if ($e[0] != '.') $r[$e] = file_get_contents("$d/$e");
    ksort($r);
    return $r;
}

foreach (array('rpmsave', 'dpkg-old', 'dpkg-dist') as $suffix) {
    // base de datos ausente
    $d = fresh_dir();
    file_put_contents("$d/acl.db.$suffix", "saved acl");
    file_put_contents("$d/menu.db", "live menu");
    checkFrameworkDatabases($d);
    check(".$suffix: a missing database is recovered", listing($d) === array('acl.db' => 'saved acl', 'menu.db' => 'live menu'),
        json_encode(listing($d)));
    // base de datos vacía
    $d = fresh_dir();
    file_put_contents("$d/settings.db", '');
    file_put_contents("$d/settings.db.$suffix", "saved settings");
    checkFrameworkDatabases($d);
    check(".$suffix: an empty database is replaced", listing($d) === array('settings.db' => 'saved settings'),
        json_encode(listing($d)));
    // base de datos existente y no vacía
    $d = fresh_dir();
    file_put_contents("$d/samples.db", "live samples");
    file_put_contents("$d/samples.db.$suffix", "old samples");
    checkFrameworkDatabases($d);
    check(".$suffix: an existing non-empty database is never overwritten",
        listing($d) === array('samples.db' => 'live samples', "samples.db.$suffix" => 'old samples'), json_encode(listing($d)));
}

// varias copias: primero .rpmsave (rama antigua), luego .dpkg-old (la copia del administrador), luego .dpkg-dist
$d = fresh_dir();
foreach (array('rpmsave', 'dpkg-old', 'dpkg-dist') as $suffix) file_put_contents("$d/menu.db.$suffix", $suffix);
file_put_contents("$d/acl.db.dpkg-old", 'dpkg-old');
file_put_contents("$d/acl.db.dpkg-dist", 'dpkg-dist');
checkFrameworkDatabases($d);
$l = listing($d);
check('several copies: .rpmsave wins, the others stay', ($l['menu.db'] ?? NULL) === 'rpmsave'
    && isset($l['menu.db.dpkg-old']) && isset($l['menu.db.dpkg-dist']) && !isset($l['menu.db.rpmsave']), json_encode($l));
check('several copies: .dpkg-old before .dpkg-dist', ($l['acl.db'] ?? NULL) === 'dpkg-old' && isset($l['acl.db.dpkg-dist']),
    json_encode($l));

// nada que recuperar: sin cambios y sin avisos
$d = fresh_dir();
checkFrameworkDatabases($d);
check('no database and no copy: nothing created', listing($d) === array());
check('no PHP warning', count($phpErrors) == 0, implode('; ', $phpErrors));

foreach (glob("$root/*/*") as $f) unlink($f);
foreach (glob("$root/*") as $f) rmdir($f);
rmdir($root);

echo $failures ? "$failures FAILED\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
