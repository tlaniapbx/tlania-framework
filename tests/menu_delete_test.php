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
 * paloMenu::deleteMenu (framework/html/libs/paloSantoMenu.class.php), que usa
 * tlania-menuremove cuando se quita un módulo: sube desde el menú del módulo hasta su padre
 * mientras el nodo sea el único hijo, y luego borra ese subárbol (filas de menú y recursos de ACL).
 * Regresión: cuando el nodo al que se sube es el único menú de nivel superior, antes subía más allá de la
 * raíz (IdParent '') y no borraba nada. Cada caso se ejecuta sobre una base de datos SQLite de menús nueva con un
 * ACL simulado que registra los recursos que se le pide borrar.
 * Uso: php tests/menu_delete_test.php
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
$arrConf = array('basePath' => dirname(__DIR__).'/framework/html');
require_once dirname(__DIR__).'/framework/html/libs/paloSantoMenu.class.php';

class StubACL
{
    var $errMsg = '';
    var $deleted = array();
    function getIdResource($name) { return "res:$name"; }
    function deleteIdResource($id) { $this->deleted[] = $id; return TRUE; }
}

$root = sys_get_temp_dir().'/menu_delete_test.'.getmypid();
mkdir($root, 0700, TRUE);
$n = 0;
// $rows: array(id => IdParent); devuelve array(paloMenu, ruta)
function menu_db(array $rows)
{
    global $root, $n;
    $f = "$root/menu".(++$n).'.db';
    $pdo = new PDO("sqlite:$f");
    $pdo->exec('CREATE TABLE menu (id varchar(40), IdParent varchar(40), Link varchar(250), Name varchar(250), Type varchar(20), order_no INTEGER)');
    $st = $pdo->prepare("INSERT INTO menu (id, IdParent, Link, Name, Type) VALUES (?, ?, '', ?, 'module')");
    foreach ($rows as $id => $parent) $st->execute(array($id, $parent, $id));
    $pdo = NULL;
    $db = new paloDB("sqlite3:///$f");
    return array(new paloMenu($db), $f);
}
function ids($f)
{
    $pdo = new PDO("sqlite:$f");
    $r = $pdo->query('SELECT id FROM menu ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    $pdo = NULL;
    return implode(',', $r);
}

// 1. el menú superior del módulo es el único menú de nivel superior: se va todo su subárbol
list($m, $f) = menu_db(array('system' => '', 'network' => 'system', 'dhcp' => 'network', 'backup' => 'system'));
$acl = new StubACL();
check('only top-level menu: deleteMenu succeeds', $m->deleteMenu('system', $acl) === TRUE, $m->errMsg);
check('only top-level menu: every row of the subtree deleted', ids($f) === '', ids($f));
check('only top-level menu: every ACL resource of the subtree deleted',
    count($acl->deleted) === 4 && !array_diff(array('res:system', 'res:network', 'res:dhcp', 'res:backup'), $acl->deleted),
    implode(',', $acl->deleted));

// 2. hijo único del único menú de nivel superior: sube hasta el menú de nivel superior y se detiene allí
list($m, $f) = menu_db(array('system' => '', 'network' => 'system', 'dhcp' => 'network'));
$acl = new StubACL();
check('only child chain under the only top-level menu: deleteMenu succeeds', $m->deleteMenu('dhcp', $acl) === TRUE, $m->errMsg);
check('only child chain under the only top-level menu: the whole chain deleted', ids($f) === '', ids($f));

// 3. caso normal: existen otros menús de nivel superior; se va el menú superior del módulo y el resto se queda
list($m, $f) = menu_db(array('system' => '', 'network' => 'system', 'dhcp' => 'network', 'pbxconfig' => '', 'extensions' => 'pbxconfig'));
$acl = new StubACL();
check('with other top-level menus: deleteMenu succeeds', $m->deleteMenu('system', $acl) === TRUE, $m->errMsg);
check('with other top-level menus: only the module subtree deleted', ids($f) === 'extensions,pbxconfig', ids($f));

// 4. caso normal: una hoja con hermanos se va sola
list($m, $f) = menu_db(array('system' => '', 'network' => 'system', 'backup' => 'system', 'dhcp' => 'network', 'pbxconfig' => ''));
$acl = new StubACL();
check('leaf with siblings: deleteMenu succeeds', $m->deleteMenu('network', $acl) === TRUE, $m->errMsg);
check('leaf with siblings: only that node and its children deleted', ids($f) === 'backup,pbxconfig,system', ids($f));
check('leaf with siblings: only their ACL resources deleted',
    count($acl->deleted) === 2 && in_array('res:network', $acl->deleted) && in_array('res:dhcp', $acl->deleted),
    implode(',', $acl->deleted));

// 5. un nodo cuya fila padre falta (huérfano): se va el propio nodo y nada más
list($m, $f) = menu_db(array('orphan' => 'gone', 'pbxconfig' => ''));
$acl = new StubACL();
check('orphan node: deleteMenu succeeds and deletes the node', $m->deleteMenu('orphan', $acl) === TRUE && ids($f) === 'pbxconfig', ids($f));

// 6. un menú de nivel superior guardado con padre NULL también es una raíz
list($m, $f) = menu_db(array('system' => NULL, 'network' => 'system'));
$acl = new StubACL();
check('NULL parent is a root: subtree deleted', $m->deleteMenu('network', $acl) === TRUE && ids($f) === '', ids($f));

// 7. un ciclo de padres (base de datos dañada) termina y borra el ciclo
list($m, $f) = menu_db(array('a' => 'b', 'b' => 'a', 'pbxconfig' => ''));
$acl = new StubACL();
check('parent loop: deleteMenu terminates', $m->deleteMenu('a', $acl) === TRUE && ids($f) === 'pbxconfig', ids($f));

// 8. un menú desconocido es éxito y no borra nada
list($m, $f) = menu_db(array('system' => '', 'network' => 'system'));
$acl = new StubACL();
check('unknown menu: success, nothing deleted', $m->deleteMenu('nosuch', $acl) === TRUE && ids($f) === 'network,system' && $acl->deleted === array(), ids($f));

array_map('unlink', glob("$root/*"));
rmdir($root);
check('no PHP warnings from code under test', $phpErrors === array(), implode(' | ', $phpErrors));
echo $failures ? "FAILED: $failures check(s)\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
