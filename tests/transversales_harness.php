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
 * Ayudante de las pruebas transversales_*_test.php (no es una prueba): sirve el index.php real del
 * framework con el servidor integrado de PHP (la CLI no envía cabeceras) y sustituye solo lo que
 * necesita bases de datos: misc.lib.php, configs/default.conf.php, paloDB, paloMenu, paloACL,
 * paloNotification y Smarty. paloSantoNavigation y PaloSantoJSON son los reales.
 *
 * Menú autorizado del usuario de prueba: «home» (módulo de prueba que, como el Panel de control,
 * responde JSON cuando recibe action=). El módulo «userlist» no está autorizado.
 * Sesión válida: cookie tlaniaSession=TX_SID (usuario admin). Cabeceras de prueba: X-Test-Https
 * (petición por HTTPS) y X-Test-Lang (idioma que devuelve get_language()).
 */

function tx_start()
{
    $html = dirname(__DIR__).'/framework/html';
    $tmp = trim(shell_exec('mktemp -d '.escapeshellarg(sys_get_temp_dir().'/transversales.XXXXXX')));
    $stub = "$tmp/stub";
    foreach (array("$stub/libs", "$stub/configs", "$stub/modules/home", "$stub/modules/userlist", "$stub/modules/_tlaniautils", "$stub/modules/_tlaniapanel", "$stub/panels", "$tmp/sess") as $d) {
        mkdir($d, 0700, TRUE);
    }

    file_put_contents("$stub/configs/default.conf.php", '<?php
global $arrConf;
$arrConf["basePath"] = '.var_export($html, TRUE).';
$arrConf["mainTheme"] = "tlania";
$arrConf["tlania_version"] = "test";
$arrConf["tlania_dsn"] = array("acl" => "stub", "menu" => "stub", "settings" => "stub");
$arrConf["elx_framework_globalmodules"] = array("_tlaniautils", "_tlaniapanel");
defined("PRODUCT_NAME") || define("PRODUCT_NAME", "Tlania");
defined("PRODUCT_URL") || define("PRODUCT_URL", "https://example.invalid/");
defined("PRODUCT_DOCS_URL") || define("PRODUCT_DOCS_URL", "https://example.invalid/docs");
');
    file_put_contents("$stub/libs/misc.lib.php", <<<'PHP'
<?php
function load_default_timezone() { date_default_timezone_set('UTC'); }
function get_language($b = '') { return isset($_SERVER['HTTP_X_TEST_LANG']) ? $_SERVER['HTTP_X_TEST_LANG'] : 'es'; }
function load_language($b = '') { global $arrLang; $arrLang = array(); }
function load_language_menu($lang, $b = '') {}
function load_language_module($m, $b = '') {}
function _tr($s) { return $s; }
function getParameter($p) { return isset($_POST[$p]) ? $_POST[$p] : (isset($_GET[$p]) ? $_GET[$p] : NULL); }
function writeLOG($f, $m) {}
function verifyTemplate_vm_email() {}
function putMenuAsHistory($a, $b, $c, $d) {}
function getStickyNote($a, $b, $c) { return array('status' => FALSE, 'data' => ''); }
class TxSmarty
{
    public $v = array();
    function assign($a, $b = NULL) { if (is_array($a)) $this->v = array_merge($this->v, $a); else $this->v[$a] = $b; }
    function getTemplateVars($k = NULL) { return is_null($k) ? $this->v : (isset($this->v[$k]) ? $this->v[$k] : NULL); }
    function fetch($t) { return "[fetch $t]"; }
    function display($t)
    {
        $lang = isset($this->v['HTML_LANG']) ? $this->v['HTML_LANG'] : '';
        echo "<!DOCTYPE html>\n<html lang=\"$lang\"><body data-template=\"$t\">",
            isset($this->v['CONTENT']) ? $this->v['CONTENT'] : '', "</body></html>\n";
    }
}
function getSmarty($theme, $base = '') { return new TxSmarty(); }
PHP
    );
    file_put_contents("$stub/libs/paloSantoDB.class.php", "<?php class paloDB { public \$errMsg = ''; function __construct(\$d = NULL) {} }\n");
    file_put_contents("$stub/libs/paloSantoNotification.class.php", "<?php class paloNotification { function __construct(\$d) {} function listPublicNotifications() { return array(); } }\n");
    file_put_contents("$stub/libs/paloSantoMenu.class.php", <<<'PHP'
<?php class paloMenu {
    public $errMsg = '';
    function __construct($d) {}
    function filterAuthorizedMenus($idUser)
    {
        return array('home' => array('id' => 'home', 'IdParent' => '', 'Link' => '', 'Name' => 'Home', 'Type' => 'module', 'order_no' => 1));
    }
}
PHP
    );
    file_put_contents("$stub/libs/paloSantoACL.class.php", <<<'PHP'
<?php class paloACL {
    public $errMsg = '';
    function __construct($d) {}
    function checkSessionToken($user, $token) { return $user === 'admin' && $token === 'tok-admin'; }
    function getIdUser($user) { return $user === 'admin' ? 1 : FALSE; }
    function getMembership($id) { return array('administrator' => 1); }
    function isUserAuthorizedById($id, $action, $menu) { return $menu === 'home'; }
    function checkPassword($u, $p) { return FALSE; }
}
PHP
    );
    // Módulo autorizado: HTML normal; con action= responde JSON (como el Panel de control)
    file_put_contents("$stub/modules/home/index.php", <<<'PHP'
<?php function _moduleContent(&$smarty, $module_name)
{
    if (isset($_REQUEST['action'])) {
        header('Content-Type: application/json');
        return json_encode(array('status' => 'error', 'message' => 'Unimplemented method'));
    }
    return 'HOME-CONTENT';
}
PHP
    );
    file_put_contents("$stub/modules/_tlaniautils/index.php", "<?php function _moduleContent(&\$smarty, \$m) { return 'GLOBAL-UTILS-CONTENT'; }\n");
    file_put_contents("$stub/modules/userlist/index.php", "<?php function _moduleContent(&\$smarty, \$m) { return 'USERLIST-CONTENT'; }\n");

    file_put_contents("$tmp/router.php", '<?php
$html = '.var_export($html, TRUE).';
if (isset($_SERVER["HTTP_X_TEST_HTTPS"])) $_SERVER["HTTPS"] = "on";
$_SERVER["SCRIPT_FILENAME"] = "$html/index.php";
chdir('.var_export($stub, TRUE).');
require "$html/index.php";
');
    // Sesión iniciada de admin
    file_put_contents("$tmp/sess/sess_".TX_SID, 'tlania_user|s:5:"admin";tlania_pass|s:9:"tok-admin";');

    $sock = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int)substr(strrchr(stream_socket_get_name($sock, FALSE), ':'), 1);
    fclose($sock);
    $proc = proc_open(array(PHP_BINARY, '-d', "include_path=$stub", '-d', "session.save_path=$tmp/sess",
            '-d', 'display_errors=1', '-d', 'error_reporting=-1', '-S', "127.0.0.1:$port", "$tmp/router.php"),
        array(1 => array('file', "$tmp/server.log", 'w'), 2 => array('file', "$tmp/server.log", 'a')), $pipes);
    $srv = array('port' => $port, 'proc' => $proc, 'tmp' => $tmp);
    for ($i = 0; $i < 50; $i++) {
        if (@fsockopen('127.0.0.1', $port)) break;
        usleep(100000);
    }
    return $srv;
}
define('TX_SID', 'transversales0123456789abcdef');

function tx_stop($srv)
{
    proc_terminate($srv['proc']);
    proc_close($srv['proc']);
    exec('rm -rf '.escapeshellarg($srv['tmp']));
}

/* Devuelve array(código, cabeceras en minúsculas => lista de valores, cuerpo) */
function tx_get($srv, $query, $headers = array(), $session = TRUE)
{
    if ($session) $headers[] = 'Cookie: tlaniaSession='.TX_SID;
    $ctx = stream_context_create(array('http' => array('ignore_errors' => TRUE, 'follow_location' => 0,
        'timeout' => 10, 'header' => implode("\r\n", $headers))));
    $body = @file_get_contents("http://127.0.0.1:{$srv['port']}/index.php$query", FALSE, $ctx);
    $hdrs = array();
    $code = 0;
    foreach (isset($http_response_header) ? $http_response_header : array() as $i => $h) {
        if ($i === 0) { $code = (int)substr($h, 9, 3); continue; }
        $p = strpos($h, ':');
        if ($p !== FALSE) $hdrs[strtolower(trim(substr($h, 0, $p)))][] = trim(substr($h, $p + 1));
    }
    return array($code, $hdrs, (string)$body);
}

/* Atributos de la cookie $name en Set-Cookie (en minúsculas), o NULL si no se envió */
function tx_cookie($hdrs, $name)
{
    foreach (isset($hdrs['set-cookie']) ? $hdrs['set-cookie'] : array() as $c) {
        if (strpos($c, "$name=") === 0) return array_map('trim', explode(';', strtolower($c)));
    }
    return NULL;
}

function tx_header($hdrs, $name)
{
    return isset($hdrs[$name]) ? end($hdrs[$name]) : '';
}
