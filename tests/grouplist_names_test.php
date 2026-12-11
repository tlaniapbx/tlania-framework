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
 * Sistema > Grupos (recorrido alpha.6, falla A-06): un grupo nuevo o renombrado no puede repetir el
 * nombre de otro grupo (sin distinguir mayúsculas, también contra el nombre traducido de los grupos
 * integrados, p. ej. «Administrador» = administrator), ni usar un nombre reservado
 * (administrator, operator, extension), ni contener HTML. El nombre y la descripción se guardan tal
 * como se escribieron (sin htmlspecialchars) y se escapan una sola vez al mostrarse en la lista.
 * Editar un grupo conservando su propio nombre sigue funcionando.
 *
 * El módulo se carga con paloACL, paloForm y paloSantoGrid simulados y los catálogos es.lang reales.
 *
 *   php tests/grouplist_names_test.php
 */
error_reporting(E_ALL);
$repo = dirname(__DIR__);
$html = "$repo/framework/html";
$tmp = sys_get_temp_dir().'/grouplist_names_test_'.getmypid();
@mkdir("$tmp/libs", 0700, true);
file_put_contents("$tmp/libs/paloSantoDB.class.php", "<?php class paloDB { public \$errMsg = ''; function __construct(\$d = NULL) {} }\n");
file_put_contents("$tmp/libs/paloSantoForm.class.php", <<<'PHP'
<?php class paloForm {
    public $arrErroresValidacion = array();
    function __construct($s, $a) {}
    function setEditMode() {}
    function setViewMode() {}
    function validateForm($p) { return true; }
    function fetchForm($tpl, $title, $values) { return 'FORM'; }
}
PHP
);
file_put_contents("$tmp/libs/paloSantoGrid.class.php", <<<'PHP'
<?php class paloSantoGrid {
    function __construct($s) {}
    function setLimit($l) {} function setTotal($t) {} function pagingShow($b) {} function setURL($u) {}
    function calculateOffset() { return 0; } function getEnd() { return 0; } function addNew($a, $b) {}
    function fetchGrid($arrGrid, $arrData) { $GLOBALS['grid_data'] = $arrData; return 'GRID'; }
}
PHP
);
file_put_contents("$tmp/libs/paloSantoACL.class.php", <<<'PHP'
<?php class paloACL {
    public $errMsg = '';
    function __construct($db) {}
    function getGroups($id = NULL)
    {
        $r = array();
        foreach ($GLOBALS['groups'] as $gid => $g) if (is_null($id) || $id == $gid) $r[] = array($gid, $g[0], $g[1]);
        return $r;
    }
    function getGroupsPaging($l, $o) { return $this->getGroups(); }
    function getNumGroups() { return count($GLOBALS['groups']); }
    function getIdGroup($name)
    {
        foreach ($GLOBALS['groups'] as $gid => $g) if ($g[0] === $name) return $gid;
        return FALSE;
    }
    function createGroup($name, $desc)
    {
        $GLOBALS['acl_calls'][] = array('createGroup', $name, $desc);
        $GLOBALS['groups'][max(array_keys($GLOBALS['groups'])) + 1] = array($name, $desc);
        return TRUE;
    }
    function updateGroup($id, $name, $desc)
    {
        $GLOBALS['acl_calls'][] = array('updateGroup', $id, $name, $desc);
        $GLOBALS['groups'][$id] = array($name, $desc);
        return TRUE;
    }
}
PHP
);
set_include_path("$tmp".PATH_SEPARATOR.get_include_path());
chdir($html);

require "$html/lang/es.lang";
require "$html/modules/grouplist/lang/es.lang";
function _tr($s)
{
    if (isset($GLOBALS['arrLangModule'][$s])) return $GLOBALS['arrLangModule'][$s];
    return isset($GLOBALS['arrLang'][$s]) ? $GLOBALS['arrLang'][$s] : $s;
}
function load_language_module($m) {}
function getParameter($p) { return isset($_GET[$p]) ? $_GET[$p] : NULL; }
$GLOBALS['arrConf'] = array('tlania_dsn' => array('acl' => 'stub'), 'theme' => 'default');
$_SERVER['SCRIPT_FILENAME'] = "$html/index.php";

class StubSmarty
{
    public $vars = array();
    function assign($a, $b = null) { if (is_array($a)) $this->vars = array_merge($this->vars, $a); else $this->vars[$a] = $b; }
}

set_error_handler(function ($no, $str) { return strpos($str, 'headers already sent') !== false; });
require "$html/modules/grouplist/index.php";

$pass = 0; $fail = 0;
function check($ok, $msg) { global $pass, $fail; if ($ok) { $pass++; echo "PASS: $msg\n"; } else { $fail++; echo "FAIL: $msg\n"; } }

function reset_groups()
{
    $GLOBALS['groups'] = array(
        1 => array('administrator', 'total access'),
        2 => array('operator', 'operator'),
        3 => array('extension', 'extension user'),
        4 => array('ventas', 'Equipo de ventas'),
    );
    $GLOBALS['acl_calls'] = array();
}
function run_module($post, $get = array())
{
    $_POST = $post;
    $_GET = $get;
    $smarty = new StubSmarty();
    ob_start();
    $out = _moduleContent($smarty, 'grouplist');
    ob_end_clean();
    return array($out, $smarty);
}
function create($name, $desc)
{
    reset_groups();
    return run_module(array('submit_save_group' => 1, 'group' => $name, 'description' => $desc));
}
function last_call() { $c = $GLOBALS['acl_calls']; return empty($c) ? NULL : end($c); }
function msg($sm) { return isset($sm->vars['mb_message']) ? $sm->vars['mb_message'] : ''; }

/* ---- nombres repetidos o reservados ---- */
foreach (array('Administrador', 'administrator', 'ADMINISTRATOR ', 'Operador', 'extension', 'Ventas') as $n) {
    list($out, $sm) = create($n, 'dup');
    check(is_null(last_call()) && $out === 'FORM' && msg($sm) !== '',
        'A-06: duplicate or reserved group name rejected: '.json_encode($n));
}

/* ---- HTML en el nombre ---- */
foreach (array('qa-a-<b>x', 'a&b', 'x"y') as $n) {
    list($out, $sm) = create($n, 'x');
    check(is_null(last_call()) && msg($sm) !== '', 'A-06: group name with HTML characters rejected: '.json_encode($n));
}

/* ---- se guarda sin escapar ---- */
list($out, $sm) = create('soporte', 'x<script>alert(1)</script> & "co"');
$c = last_call();
check($c === array('createGroup', 'soporte', 'x<script>alert(1)</script> & "co"'),
    'A-06: a new group is stored as typed, without HTML entities: '.json_encode($c));

/* ---- se escapa una vez en la lista ---- */
reset_groups();
$GLOBALS['groups'][5] = array('soporte', 'x<script>alert(1)</script> & co');
list($out) = run_module(array());
$row = end($GLOBALS['grid_data']);
check(strpos($row[1], 'x&lt;script&gt;alert(1)&lt;/script&gt; &amp; co') !== false && strpos($row[1], '<script>') === false,
    'A-06: the description is escaped once in the list: '.json_encode($row[1]));
check(strpos($row[0], '>soporte</a>') !== false, 'A-06: the group name is shown in the list link');
$first = reset($GLOBALS['grid_data']);
check(strpos($first[0], '>Administrador</a>') !== false && $first[1] === 'Acceso Total',
    'A-06: built-in groups still show their translated name and description');

/* ---- edición ---- */
reset_groups();
list($out, $sm) = run_module(array('submit_apply_changes' => 1, 'id_group' => '4', 'group' => 'ventas', 'description' => 'a<b>'));
check(last_call() === array('updateGroup', '4', 'ventas', 'a<b>'),
    'A-06: editing a group keeping its own name saves the raw description');
reset_groups();
list($out, $sm) = run_module(array('submit_apply_changes' => 1, 'id_group' => '4', 'group' => 'Operador', 'description' => 'x'));
check(is_null(last_call()) && msg($sm) !== '', 'A-06: renaming a group to a reserved name is rejected');
reset_groups();
list($out, $sm) = run_module(array('submit_apply_changes' => 1, 'id_group' => '4', 'group' => 'v<i>', 'description' => 'x'));
check(is_null(last_call()) && msg($sm) !== '', 'A-06: renaming a group to a name with HTML is rejected');
reset_groups();
list($out, $sm) = run_module(array('submit_apply_changes' => 1, 'id_group' => '1', 'group' => 'Administrador', 'description' => 'Acceso Total'));
check(!is_null(last_call()), 'A-06: the built-in administrator group can still be saved with its translated name shown in the form');

exec('rm -rf '.escapeshellarg($tmp));
echo "RESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
