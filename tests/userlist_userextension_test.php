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
 * Mi extensión > Ajustes: el enlace «aquí» abre index.php?menu=userlist&action=edit_userExtension&rawmode=yes,
 * que debe mostrar el formulario del usuario con sesión iniciada. editUser_userExtension() guardaba el
 * identificador del usuario en $_REQUEST como entero y editUser() lo validaba con ctype_digit(), que en
 * PHP 8 devuelve falso para un entero, de modo que la solicitud se redirigía a la lista de usuarios en
 * lugar de mostrar el formulario.
 *
 * El módulo se carga con bibliotecas simuladas; el paloForm simulado de libs/paloSantoForm.class.php lanza
 * una excepción cuando createEditUser() lo construye, y así la prueba sabe que se siguió la ruta del formulario.
 *
 *   php tests/userlist_userextension_test.php
 */
$tmp = sys_get_temp_dir().'/userext_test_'.getmypid();
@mkdir("$tmp/libs", 0700, true);
file_put_contents("$tmp/libs/paloSantoDB.class.php", "<?php class paloDB { public \$errMsg = ''; }\n");
file_put_contents("$tmp/libs/paloSantoACL.class.php", "<?php class paloACL { public \$errMsg = ''; function getIdUser(\$u) { return \$GLOBALS['stub_uid']; } function hasModulePrivilege(\$u, \$m, \$p) { return false; } function getGroups() { return array(); } function getMembership(\$i) { return array(1); } function getUsers(\$i) { return array(array(\$i, 'tester', 'Tester')); } }\n");
file_put_contents("$tmp/libs/paloSantoForm.class.php", "<?php class paloForm { function __construct(\$s, \$a) { throw new RuntimeException('reached createEditUser'); } }\n");
set_include_path("$tmp".PATH_SEPARATOR.get_include_path());
function _tr($s) { return $s; }
function load_language_module($m) {}
$GLOBALS['arrConf'] = array('tlania_dsn' => array('acl' => 'stub'));
class StubSmarty { function assign($a, $b = null) {} function display($t) { return ''; } }

set_error_handler(function ($no, $str) { return strpos($str, 'headers already sent') !== false || strpos($str, 'ctype_digit') !== false; });
require dirname(__DIR__).'/framework/html/modules/userlist/index.php';

$pass = 0; $fail = 0;
function check($ok, $msg) { global $pass, $fail; if ($ok) { $pass++; echo "ok   - $msg\n"; } else { $fail++; echo "FAIL - $msg\n"; } }
function reaches_form($uid, $request) {
    $GLOBALS['stub_uid'] = $uid;
    $_SESSION['tlania_user'] = 'tester';
    $_REQUEST = $request;
    $pACL = new paloACL();
    ob_start();
    try { editUser_userExtension($pACL, new StubSmarty(), 'userlist', '/nonexistent', array()); $reached = false; }
    catch (RuntimeException $e) { $reached = ($e->getMessage() === 'reached createEditUser'); }
    ob_end_clean();
    return $reached;
}

check(reaches_form(7, array('action' => 'edit_userExtension')),
    'the logged-in user (id as an integer) reaches the edit form');
check(reaches_form('7', array('action' => 'edit_userExtension', 'rawmode' => 'yes')),
    'the same with the id as a digit string and rawmode=yes');
check(!reaches_form(false, array('action' => 'edit_userExtension')),
    'an unknown user (no id) is still sent back to the list, not to a form');

echo "RESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
