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
 * Sistema > Usuarios (recorrido alpha.6, fallas A-01, A-03 y A-04):
 *   A-01  Cancelar en el formulario de nuevo usuario o de edición vuelve a la lista sin guardar.
 *   A-03  Un usuario nuevo con espacios o signos en el nombre se rechaza, y una contraseña nueva
 *         (alta o cambio) necesita al menos paloACL::PASSWORD_MIN_LENGTH caracteres; editar un
 *         usuario sin cambiar su contraseña sigue funcionando.
 *   A-04  El error de usuario repetido de paloACL se muestra traducido («El usuario ya existe»).
 *
 * El módulo se carga con la clase paloACL real (sus reglas estáticas) y una subclase que no toca la
 * base de datos; paloForm y Smarty son simulados. Los textos pasan por los catálogos es.lang reales
 * del framework y del módulo.
 *
 *   php tests/userlist_form_rules_test.php
 */
error_reporting(E_ALL);
$repo = dirname(__DIR__);
$html = "$repo/framework/html";
$tmp = sys_get_temp_dir().'/userlist_rules_test_'.getmypid();
@mkdir("$tmp/libs", 0700, true);
file_put_contents("$tmp/libs/paloSantoDB.class.php", "<?php class paloDB { public \$errMsg = ''; }\n");
file_put_contents("$tmp/libs/paloSantoACL.class.php", "<?php require_once '$html/libs/paloSantoACL.class.php';\n");
file_put_contents("$tmp/libs/paloSantoForm.class.php", <<<'PHP'
<?php class paloForm {
    public $arrErroresValidacion = array();
    function __construct($s, $a) {}
    function setEditMode() {}
    function validateForm($p) { return true; }
    function fetchForm($tpl, $title, $values) { return 'FORM'; }
}
PHP
);
set_include_path("$tmp".PATH_SEPARATOR.get_include_path());

/* Catálogos: framework y módulo en español, como load_language_module() con idioma es */
require "$html/lang/es.lang";
require "$html/modules/userlist/lang/es.lang";
function _tr($s)
{
    if (isset($GLOBALS['arrLangModule'][$s])) return $GLOBALS['arrLangModule'][$s];
    return isset($GLOBALS['arrLang'][$s]) ? $GLOBALS['arrLang'][$s] : $s;
}
function load_language_module($m) {}
$GLOBALS['arrConf'] = array('tlania_dsn' => array('acl' => 'stub'));

class StubSmarty
{
    public $vars = array();
    function assign($a, $b = null) { if (is_array($a)) $this->vars = array_merge($this->vars, $a); else $this->vars[$a] = $b; }
    function display($t) { return ''; }
}

set_error_handler(function ($no, $str) { return strpos($str, 'headers already sent') !== false; });
require "$html/modules/userlist/index.php";

class FakeACL extends paloACL
{
    public $calls = array();
    public $createResult = true;
    function __construct() { $this->errMsg = ''; }
    function getGroups($id = NULL) { return array(array(1, 'administrator', 'total access')); }
    function getMembership($id) { return array('administrator' => 1); }
    function getUsers($id = NULL) { return array(array($id, 'olduser', 'Old User')); }
    function getIdUser($name) { return ($name === 'admin') ? 1 : 5; }
    function createUser($u, $d, $p, $e = NULL)
    {
        $this->calls[] = array('createUser', $u, $p);
        if (!$this->createResult) $this->errMsg = 'Username already exists';
        return $this->createResult;
    }
    function updateUser($id, $u, $d, $e = NULL) { $this->calls[] = array('updateUser', $id, $u, $d); return true; }
    function changePassword($id, $p) { $this->calls[] = array('changePassword', $id, $p); return true; }
    function addToGroup($u, $g) { return true; }
    function delFromGroup($u, $g) { return true; }
    function sessionToken($u) { return 'tok'; }
}

$pass = 0; $fail = 0;
function check($ok, $msg) { global $pass, $fail; if ($ok) { $pass++; echo "PASS: $msg\n"; } else { $fail++; echo "FAIL: $msg\n"; } }
function called($acl, $method) { foreach ($acl->calls as $c) if ($c[0] === $method) return $c; return NULL; }

/* Ejecuta createEditUser() con un POST dado; $id_user NULL = alta */
function run_form($post, $id_user = NULL, $acl = NULL)
{
    $acl = $acl ?: new FakeACL();
    $smarty = new StubSmarty();
    $_SESSION['tlania_user'] = 'admin';
    $_POST = $post;
    $_REQUEST = $post + array('action' => is_null($id_user) ? 'new' : 'edit');
    ob_start();
    $out = createEditUser($acl, $smarty, 'userlist', '/nonexistent', $id_user, TRUE, array());
    ob_end_clean();
    return array($out, $acl, $smarty);
}
function msg($smarty) { return isset($smarty->vars['mb_message']) ? $smarty->vars['mb_message'] : ''; }

$good = array('name' => 'qa-a-u1', 'description' => 'QA', 'group' => 1,
    'password1' => 'Qa-A-pass1!', 'password2' => 'Qa-A-pass1!');

/* ---- A-01 Cancelar ---- */
list($out, $acl) = run_form(array('cancel' => 'Cancelar') + $good);
check($out === '' && empty($acl->calls), 'A-01: Cancel on the new-user form returns to the list without saving');
list($out, $acl) = run_form(array('cancel' => 'Cancelar', 'description' => 'Changed', 'group' => 1,
    'password1' => '********', 'password2' => '********'), 5);
check($out === '' && empty($acl->calls), 'A-01: Cancel on the edit form returns to the list without saving');

/* ---- A-03 nombres de usuario ---- */
check(defined('paloACL::PASSWORD_MIN_LENGTH') && paloACL::PASSWORD_MIN_LENGTH >= 8,
    'A-03: paloACL::PASSWORD_MIN_LENGTH is at least 8');
check(method_exists('paloACL', 'isValidUserName'), 'A-03: paloACL::isValidUserName exists');
if (!method_exists('paloACL', 'isValidUserName')) { echo "RESULT: $pass passed, $fail failed\n"; exit(1); }
foreach (array('admin', 'qa-a-u1', 'john.doe', 'user_2', 'Ventas01') as $n)
    check(paloACL::isValidUserName($n), "A-03: user name accepted: $n");
foreach (array('qa a u!', '', ' admin', 'a<b>', 'juan@x', 'ñandú', '-x', str_repeat('a', 51)) as $n)
    check(!paloACL::isValidUserName($n), 'A-03: user name rejected: '.json_encode($n));

$db = new paloDB();
$real = new paloACL($db);
check(!$real->createUser('qa a u!', '', 'Qa-A-pass1!') && $real->errMsg === 'Invalid username',
    'A-03: paloACL::createUser itself refuses an invalid user name before touching the database');
list($out, $acl, $sm) = run_form(array('save' => 1, 'name' => 'qa a u!') + $good);
check(is_null(called($acl, 'createUser')) && $out === 'FORM' && msg($sm) !== '',
    'A-03: the form rejects a new user name with spaces and symbols');
list($out, $acl) = run_form(array('save' => 1) + $good);
check(!is_null(called($acl, 'createUser')) && $out === '', 'A-03: a valid new user is still created');

/* ---- A-03 contraseñas ---- */
list($out, $acl, $sm) = run_form(array('save' => 1, 'password1' => 'a', 'password2' => 'a') + $good);
check(is_null(called($acl, 'createUser')) && strpos(msg($sm), '8') !== false,
    'A-03: a one-character password is rejected on create, naming the minimum length');
list($out, $acl) = run_form(array('save' => 1, 'description' => 'Changed', 'group' => 1,
    'password1' => '********', 'password2' => '********'), 5);
check(!is_null(called($acl, 'updateUser')) && is_null(called($acl, 'changePassword')) && $out === '',
    'A-03: editing a user without changing the password still saves');
list($out, $acl) = run_form(array('save' => 1, 'description' => 'Changed', 'group' => 1,
    'password1' => '', 'password2' => ''), 5);
check(!is_null(called($acl, 'updateUser')) && $out === '',
    'A-03: editing a user with empty password fields still saves');
list($out, $acl, $sm) = run_form(array('save' => 1, 'description' => 'Changed', 'group' => 1,
    'password1' => 'abc', 'password2' => 'abc'), 5);
check(is_null(called($acl, 'updateUser')) && is_null(called($acl, 'changePassword')) && msg($sm) !== '',
    'A-03: changing an existing user to a short password is rejected');
list($out, $acl) = run_form(array('save' => 1, 'description' => 'Changed', 'group' => 1,
    'password1' => 'NewPass-123', 'password2' => 'NewPass-123'), 5);
check(!is_null(called($acl, 'changePassword')) && $out === '', 'A-03: a long enough new password is changed');
list($out, $acl, $sm) = run_form(array('save' => 1, 'password2' => 'Other-pass1!') + $good);
check(is_null(called($acl, 'createUser')) && msg($sm) === _tr("The passwords are empty or don't match"),
    'A-03: mismatched passwords keep their previous message');

/* ---- A-04 usuario repetido ---- */
$acl = new FakeACL();
$acl->createResult = false;
list($out, $acl, $sm) = run_form(array('save' => 1, 'name' => 'admin') + $good, NULL, $acl);
check(msg($sm) === 'El usuario ya existe', 'A-04: a duplicate user shows "El usuario ya existe", got '.json_encode(msg($sm)));

/* El catálogo en inglés también tiene la clave */
$en = (function ($f) { require $f; return $arrLangModule; })("$html/modules/userlist/lang/en.lang");
check(isset($en['Username already exists']), 'A-04: userlist en.lang has "Username already exists"');

exec('rm -rf '.escapeshellarg($tmp));
echo "RESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
