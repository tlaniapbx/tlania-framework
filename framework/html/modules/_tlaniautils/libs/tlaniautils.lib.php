<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modifications Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * Modified for Tlania: first modification 2026-11-14, last modification 2026-11-21.
 *
 * SPDX-FileCopyrightText: Copyright (c) 2006 Palosanto Solutions S. A.
 * SPDX-FileCopyrightText: The Initial Developer of the Original Code is PaloSanto Solutions
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-only
 */
/* vim: set expandtab tabstop=4 softtabstop=4 shiftwidth=4:
  Codificación: UTF-8
  +----------------------------------------------------------------------+
  | Issabel version 4.0                                                  |
  | http://www.issabel.org                                               |
  +----------------------------------------------------------------------+
  | Copyright (c) 2006 Palosanto Solutions S. A.                         |
  +----------------------------------------------------------------------+
  | The contents of this file are subject to the General Public License  |
  | (GPL) Version 2 (the "License"); you may not use this file except in |
  | compliance with the License. You may obtain a copy of the License at |
  | http://www.opensource.org/licenses/gpl-license.php                   |
  |                                                                      |
  | Software distributed under the License is distributed on an "AS IS"  |
  | basis, WITHOUT WARRANTY OF ANY KIND, either express or implied. See  |
  | the License for the specific language governing rights and           |
  | limitations under the License.                                       |
  +----------------------------------------------------------------------+
  | The Initial Developer of the Original Code is PaloSanto Solutions    |
  +----------------------------------------------------------------------+
*/

/**
 * Divide una línea de versión ("AlmaLinux release 10.2 (Lavender Lion)", el PRETTY_NAME de
 * os-release, el contenido de /etc/tlania-release) en array(name, major, minor). El nombre
 * es la línea sin su token de versión, p. ej. "AlmaLinux release 10.2 (Lavender Lion)" da
 * array("AlmaLinux release (Lavender Lion)", "10", "2").
 */
function tlaniautils_parse_release($sRelease)
{
    $name = array();
    $major = $minor = '';
    $bFound = FALSE;
    foreach (preg_split('/\s+/', trim((string)$sRelease), -1, PREG_SPLIT_NO_EMPTY) as $token) {
        if (!$bFound && preg_match('/^\d+(\.\d+)*$/', $token)) {
            $partes = explode('.', $token);
            $major = $partes[0];
            $minor = isset($partes[1]) ? $partes[1] : '';
            $bFound = TRUE;
        } else {
            $name[] = $token;
        }
    }
    return array(implode(' ', $name), $major, $minor);
}

/**
 * Fila (nombre, versión, '') de una línea de release: el nombre sin su token de versión (ver
 * tlaniautils_parse_release()) y el token de versión completo, o $sVersion cuando se da.
 */
function tlaniautils_release_row($sRelease, $sVersion = NULL)
{
    list($name) = tlaniautils_parse_release($sRelease);
    if (is_null($sVersion)) {
        $sVersion = preg_match('/(?:^|\s)(\d+(?:\.\d+)*)(?=\s|$)/', trim((string)$sRelease), $m) ? $m[1] : '';
    }
    return array($name, (string)$sVersion, '');
}

/**
 * Logotipo del diálogo Acerca de: la ruta web, relativa a la raíz $sBasePath, del primer logotipo que
 * instala el tema $sTheme (tlania-wordmark.svg; el tema tlania del paquete tlania-theme trae
 * logo/logo-horizontal.svg), o '' si no instala ninguno o el nombre del tema no es válido.
 */
function tlaniautils_about_logo($sBasePath, $sTheme)
{
    if (!preg_match('/^\w+$/', (string)$sTheme)) return '';
    foreach (array('images/tlania/tlania-wordmark.svg', 'images/tlania/logo/logo-horizontal.svg') as $sRel) {
        if (is_file("$sBasePath/themes/$sTheme/$sRel")) return "themes/$sTheme/$sRel";
    }
    return '';
}

/**
 * Campos de un archivo os-release(5): líneas CLAVE=valor, con el valor opcionalmente entre comillas
 * simples o dobles. Devuelve un arreglo vacío cuando el archivo falta o no se puede leer.
 */
function tlaniautils_read_os_release($sPath)
{
    $fields = array();
    if (!is_file($sPath) || !is_readable($sPath)) return $fields;
    $text = file_get_contents($sPath);
    if ($text === FALSE) return $fields;
    foreach (preg_split('/\r?\n/', $text) as $line) {
        if (!preg_match('/^\s*([A-Z0-9_]+)=(.*)$/', $line, $m)) continue;
        $v = trim($m[2]);
        if (strlen($v) >= 2 && ($v[0] == '"' || $v[0] == "'") && substr($v, -1) == $v[0])
            $v = stripcslashes(substr($v, 1, -1));
        $fields[$m[1]] = $v;
    }
    return $fields;
}

/**
 * Filas de distribución del panel de versiones: el producto (file.product_release) y el
 * sistema operativo (file.os_release: PRETTY_NAME, VERSION_ID). Los archivos ausentes no dan fila.
 */
function tlaniautils_distro_rows()
{
    $rows = array();
    $product = TlaniaPlatform::get('file.product_release');
    if (is_file($product) && is_readable($product)) {
        $line = trim((string)strtok((string)file_get_contents($product), "\n"));
        if ($line !== '') $rows[] = tlaniautils_release_row($line);
    }
    $os = tlaniautils_read_os_release(TlaniaPlatform::get('file.os_release'));
    $pretty = isset($os['PRETTY_NAME']) ? $os['PRETTY_NAME'] : (isset($os['NAME']) ? $os['NAME'] : '');
    if ($pretty !== '')
        $rows[] = tlaniautils_release_row($pretty, isset($os['VERSION_ID']) ? $os['VERSION_ID'] : NULL);
    return $rows;
}

/**
 * Paquetes instalados según bin.pkg_query (dpkg-query -W) para los patrones de nombre
 * dados: array(nombre => array(nombre, versión, release)), release vacío para una
 * versión nativa. Los paquetes que no están en estado "installed" se omiten. La consulta se ejecuta como
 * un vector de argumentos, sin shell; su stderr ("no packages found matching ...") y
 * su estado de salida (1 cuando un patrón no coincide con nada) se ignoran.
 */
function tlaniautils_installed_packages(array $patterns)
{
    $argv = array_merge(array(TlaniaPlatform::get('bin.pkg_query'), '-W', '-f',
        '${Package} ${Version} ${db:Status-Status}'."\n"), $patterns);
    $pipes = array();
    $proc = proc_open($argv, array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w'),
        2 => array('file', '/dev/null', 'w')), $pipes);
    if (!is_resource($proc)) return array();
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    proc_close($proc);

    $lines = preg_split('/\n/', (string)$output, -1, PREG_SPLIT_NO_EMPTY);
    $packages = array();
    foreach ($lines as $line) {
        $fields = explode(' ', trim($line));
        if (count($fields) != 3 || $fields[2] != 'installed' || $fields[1] === '') continue;
        $p = strrpos($fields[1], '-');
        $packages[$fields[0]] = ($p === FALSE)
            ? array($fields[0], $fields[1], '')
            : array($fields[0], substr($fields[1], 0, $p), substr($fields[1], $p + 1));
    }
    ksort($packages, SORT_STRING);
    return $packages;
}

/**
 * Detalle de los paquetes instalados para el panel de versiones: array(clase => lista de
 * array(nombre, versión, release)). Los nombres lógicos de cada clase pasan por pkg.* de la
 * capa de plataforma; un paquete no instalado no da fila.
 */
function obtenerDetallesRPMS()
{
    if (!class_exists('TlaniaPlatform', FALSE))
        require_once dirname(__FILE__, 4).'/libs/TlaniaPlatform.class.php';

    $packageClass = array(
        'Kernel'    =>  NULL,
        'Tlania'   =>  array('tlania*'),
        'RoundCubeMail' =>  array('RoundCubeMail'),
        'Mail'          =>  array('postfix', 'cyrus-imapd'),
        'IM'            =>  array('prosody'),
        'TlaniaPBX'     =>  array('tlaniaPBX'),
        'Asterisk'      =>  array('asterisk*'),
        'FAX'           =>  array('hylafax', 'iaxmodem'),
        'DRIVERS'       =>  array('dahdi', 'rhino', 'wanpipe-util'),

    );
    $result = array();
    $packageVersions = array();
    try {
        // nombre lógico -> nombre de paquete de esta plataforma; "asterisk*" conserva su comodín
        $asterisk = TlaniaPlatform::pkg('asterisk');
        $patterns = array();
        foreach ($packageClass as $sTag => $packageLists) {
            if (!is_array($packageLists)) continue;
            foreach ($packageLists as $i => $name) {
                $packageClass[$sTag][$i] = ($name == 'asterisk*') ? "$asterisk*" : TlaniaPlatform::pkg($name);
                $patterns[] = $packageClass[$sTag][$i];
            }
        }
        $packageVersions = tlaniautils_installed_packages($patterns);
        $distro = tlaniautils_distro_rows();
        if (count($distro) > 0) $result['Distro'] = $distro;
    } catch (RuntimeException $e) {
        // capa de plataforma ilegible: el panel muestra el kernel y clases vacías
        $asterisk = NULL;
    }

    // los paquetes que pertenecen a otra clase no se listan de nuevo bajo Tlania
    $claimed = array();
    foreach ($packageVersions as $packageName => $fields) {
        if (!is_null($asterisk) && str_starts_with($packageName, $asterisk)) $claimed[$packageName] = TRUE;
    }
    foreach ($packageClass as $sTag => $packageLists) {
        if (is_array($packageLists) && !in_array($sTag, array('Tlania', 'Asterisk')))
            foreach ($packageLists as $packageName) $claimed[$packageName] = TRUE;
    }

    foreach ($packageClass as $sTag => $packageLists) {
    	if (!isset($result[$sTag])) $result[$sTag] = array();
        if ($sTag == 'Kernel') {
    		// Caso especial: uname -i no está definido en Debian ("unknown")
            $result[$sTag][] = array(php_uname('s'), php_uname('r'), php_uname('m'));
    	} elseif ($sTag == 'Tlania') {
    		// El paquete Tlania debe ir primero
            if (isset($packageVersions['tlania']))
                $result[$sTag][] = $packageVersions['tlania'];
            foreach ($packageVersions as $packageName => $fields) {
            	if (str_starts_with($packageName, 'tlania-') && !isset($claimed[$packageName]))
                    $result[$sTag][] = $fields;
            }
        } elseif ($sTag == 'Asterisk') {
            foreach ($packageVersions as $packageName => $fields) {
                if (!is_null($asterisk) && str_starts_with($packageName, $asterisk))
                    $result[$sTag][] = $fields;
            }
    	} else {
    		foreach ($packageLists as $packageName)
                if (isset($packageVersions[$packageName]))
                    $result[$sTag][] = $packageVersions[$packageName];
    	}
    }
    return $result;
}

function setUserPassword()
{
    global $arrConf;
    require_once "libs/paloSantoACL.class.php";

    $old_pass   = getParameter("oldPassword");
    $new_pass   = getParameter("newPassword");
    $new_repass = getParameter("newRePassword");
    $arrResult  = array();
    $arrResult['status'] = FALSE;
    if ($old_pass == "") {
        $arrResult['msg'] = _tr("Please write your current password.");
        return $arrResult;
    }
    if ($new_pass == "" || $new_repass == "") {
        $arrResult['msg'] = _tr("Please write the new password and confirm the new password.");
        return $arrResult;
    }
    if ($new_pass != $new_repass) {
        $arrResult['msg'] = _tr("The new password doesn't match with retype new password.");
        return $arrResult;
    }

    $user = isset($_SESSION['tlania_user'])?$_SESSION['tlania_user']:"";
    $pdbACL = new paloDB($arrConf['tlania_dsn']['acl']);
    $pACL = new paloACL($pdbACL);
    $uid = $pACL->getIdUser($user);
    if($uid===FALSE)
        $arrResult['msg'] = _tr("Please your session id does not exist. Refresh the browser and try again.");
    else{
        // verificando la clave vieja
        $val = $pACL->checkPassword($user, $old_pass);
        if($val === TRUE){
            $status = $pACL->changePassword($uid, $new_pass);
            if($status){
                $arrResult['status'] = TRUE;
                $arrResult['msg'] = _tr("Tlania password has been changed.");
                $_SESSION['tlania_pass'] = $pACL->sessionToken($user);
            }else{
                $arrResult['msg'] = _tr("Impossible to change your Tlania password.");
            }
        }else{
            $arrResult['msg'] = _tr("Impossible to change your Tlania password. User does not exist or password is wrong");
        }
    }
    return $arrResult;
}

function searchModulesByName()
{
    include_once "libs/JSON.php";
    $json = new Services_JSON();

    $name = NULL;
    if (isset($_REQUEST['term'])) $name = $_REQUEST['term'];
    if (isset($_REQUEST['name_module_search'])) $name = $_REQUEST['name_module_search'];
    $result = array();
    //$arrIdMenues = array();
    $lang=get_language();
    global $arrLang;

    // obteniendo los id de los menus permitidos
    global $arrConf;
    $pACL = new paloACL($arrConf['tlania_dsn']['acl']);
    $pMenu = new paloMenu($arrConf['tlania_dsn']['menu']);
    $arrSessionPermissions = $pMenu->filterAuthorizedMenus($pACL->getIdUser($_SESSION['tlania_user']));
    $arrIdMenues = array();
    foreach($arrSessionPermissions as $key => $value){
        $arrIdMenues[] = $value['id']; // id, IdParent, Link, Name, Type, order_no, HasChild
    }

    $parameter_to_find = array(); // arreglo con los valores del name dada la busqueda
    // el metodo de busqueda de por nombre sera buscando en el arreglo de lenguajes y obteniendo su $key para luego buscarlo en la base de
    // datos menu.db
    if($lang != "en"){ // entonces se adjunta la busqueda con el arreglo de lenguajes en ingles
        foreach($arrLang as $key=>$value){
            $langValue    = strtolower(trim($value));
            $filter_value = strtolower(trim($name));
            if($filter_value!=""){
                if(preg_match("/^[[:alnum:]| ]*$/",$filter_value))
                    if (strpos($langValue, $filter_value) !== FALSE)
                        $parameter_to_find[] = $key;
            }
        }
    }
    $parameter_to_find[] = $name;

    // buscando en la base de datos acl.db tabla acl_resource con el campo description
    $arrResult = $pACL->getListResources(25, 0,
    	empty($parameter_to_find) ? $name : $parameter_to_find);

    foreach($arrResult as $key2 => $value2){
        // leyendo el resultado del query
        if(in_array($value2["name"], $arrIdMenues)){
            $arrMenu[/*'caption'*/'label'] = _tr($value2["description"]);
            $arrMenu['value']   = $value2["name"];
            $result[] = $arrMenu;
        }
    }

    header('Content-Type: application/json');
    return $json->encode($result);
}

function changeMenuColorByUser()
{
    global $arrConf;
    require_once "libs/paloSantoACL.class.php";

    $color = getParameter("menuColor");
    $arrResult  = array();
    $arrResult['status'] = FALSE;

    if($color == ""){
       $color = "#454545";
    }

    $user = isset($_SESSION['tlania_user'])?$_SESSION['tlania_user']:"";
    $pdbACL = new paloDB($arrConf['tlania_dsn']['acl']);
    $pACL = new paloACL($pdbACL);
    $uid = $pACL->getIdUser($user);

    if ($uid === FALSE)
        $arrResult['msg'] = _tr("Please your session id does not exist. Refresh the browser and try again.");
    else {
        /* Desde el commit SVN #3231 hecho por (quien ya sabemos) el valor de
         * menuColor se ha estado almacenando bajo el id_resource=19. Ahora se
         * implementa correctamente que el recurso que posee el color de menú
         * es themes_system. */
        $arrResult['status'] = $pACL->saveUserProfileProperty($uid, 'themes_system', 'menuColor', $color);
        $arrResult['msg'] = $arrResult['status'] ? _tr("OK") : _tr("ERROR DE DB: ").$pACL->errMsg;
    }
    return $arrResult;
}

function putMenuAsBookmark($menu)
{
    global $arrConf;
    require_once "libs/paloSantoACL.class.php";

    $arrResult = array(
        'status'    =>  FALSE,
        'data'      =>  array("action" => "none", "menu" => "$menu"),
        'msg'       =>  _tr("Please your session id does not exist. Refresh the browser and try again."),
    );
    if ($menu == '' || !isset($_SESSION['tlania_user'])) return $arrResult;

    $pdbACL = new paloDB($arrConf['tlania_dsn']['acl']);
    $pACL = new paloACL($pdbACL);
    $uid = $pACL->getIdUser($_SESSION['tlania_user']);
    if ($uid === FALSE) return $arrResult;

    $id_resource = $pACL->getResourceId($menu);
    $resource = $pACL->getResources($id_resource);
    $exist = false;
    $bookmarks = <<<SQL_LEER_BOOKMARKS_ACTUALES
SELECT aus.id AS id, ar.id AS id_menu, ar.name AS name, ar.description AS description
FROM acl_user_shortcut aus, acl_resource ar
WHERE id_user = ? AND type = 'bookmark' AND ar.id = aus.id_resource
ORDER BY aus.id DESC
SQL_LEER_BOOKMARKS_ACTUALES;
    $arr_result1 = $pdbACL->fetchTable($bookmarks, TRUE, array($uid));
    if ($arr_result1 === FALSE) return $arrResult;

    //$arrIDS = array();
    foreach ($arr_result1 as $key => $value) {
        if($value['id_menu'] == $id_resource)
            $exist = true;
    }
    if (!$exist && count($arr_result1) > 4) {
        $arrResult['msg'] = _tr('The bookmark maximum is 5. Please remove one in order to add this bookmark');
        return $arrResult;
    }

    $arrResult['data'] = array(
        'action'        =>  ($exist ? 'delete' : 'add'),
        'menu'          =>  _tr($resource[0][2]),
        'idmenu'        =>  $id_resource,
        'menu_session'  =>  $menu,
    );
    $query = $exist
        ? 'DELETE FROM acl_user_shortcut WHERE id_user = ? AND id_resource = ? AND type = ?'
        : 'INSERT INTO acl_user_shortcut(id_user, id_resource, type) VALUES(?, ?, ?)';
    $pdbACL->beginTransaction();
    $r = $pdbACL->genQuery($query, array($uid, $id_resource, "bookmark"));
    if (!$r) {
        $pdbACL->rollBack();
        $arrResult['msg'] = (
            $exist
                ? _tr('Bookmark cannot be removed. Please try again or contact with your Tlania administrator and notify the next error')
                : _tr('Bookmark cannot be added. Please try again or contact with your Tlania administrator and notify the next error')
            ).': '.$pdbACL->errMsg;
    } else {
        $pdbACL->commit();
        $arrResult['status'] = TRUE;
        $arrResult['msg'] = $exist ? _tr('Bookmark has been removed.') : _tr('Bookmark has been added.');
    }

    return $arrResult;
}

/**
 * Funcion que se encarga de guardar o editar una nota de tipo sticky note.
 *
 * @return array con la informacion como mensaje y estado de resultado
 * @param string $menu nombre del menu al cual se le va a agregar la nota
 * @param string $description contenido de la nota que se desea agregar o editar
 * @param string $popup nombre del popup
 *
 * @author Eduardo Cueva
 * @author ecueva@palosanto.com
 */
function saveStickyNote($menu, $description, $popup)
{
    global $arrConf;
    require_once "libs/paloSantoACL.class.php";
    $arrResult['status'] = FALSE;
    $arrResult['msg'] = _tr("Please your session id does not exist. Refresh the browser and try again.");
    if($menu != ""){
        $user = isset($_SESSION['tlania_user'])?$_SESSION['tlania_user']:"";
        //global $arrConf;
        $pdbACL = new paloDB($arrConf['tlania_dsn']['acl']);
        $pACL = new paloACL($pdbACL);
        $id_resource = $pACL->getResourceId($menu);
        $uid = $pACL->getIdUser($user);
        $date_edit = date("Y-m-d h:i:s");
        if($uid!==FALSE){
            $exist = false;
            $query = "SELECT * FROM sticky_note WHERE id_user = ? AND id_resource = ?";
            $arr_result1 = $pdbACL->getFirstRowQuery($query, TRUE, array($uid, $id_resource));
            if($arr_result1 !== FALSE && count($arr_result1) > 0)
                $exist = true;

            if($exist){
                $pdbACL->beginTransaction();
                $query = "UPDATE sticky_note SET description = ?, date_edit = ?, auto_popup = ? WHERE id_user = ? AND id_resource = ?";
                $r = $pdbACL->genQuery($query, array($description, $date_edit, $popup, $uid, $id_resource));
                if(!$r){
                    $pdbACL->rollBack();
                    $arrResult['status'] = FALSE;
                    $arrResult['msg'] = _tr("Request cannot be completed. Please try again or contact with your Tlania administrator and notify the next error: ").$pdbACL->errMsg;
                    return $arrResult;
                }else{
                    $pdbACL->commit();
                    $arrResult['status'] = TRUE;
                    $arrResult['msg'] = "";
                    return $arrResult;
                }
            }else{
                $pdbACL->beginTransaction();
                $query = "INSERT INTO sticky_note(id_user, id_resource, date_edit, description, auto_popup) VALUES(?, ?, ?, ?, ?)";
                $r = $pdbACL->genQuery($query, array($uid, $id_resource, $date_edit, $description, $popup));
                if(!$r){
                    $pdbACL->rollBack();
                    $arrResult['status'] = FALSE;
                    $arrResult['msg'] = _tr("Request cannot be completed. Please try again or contact with your Tlania administrator and notify the next error: ").$pdbACL->errMsg;
                    return $arrResult;
                }else{
                    $pdbACL->commit();
                    $arrResult['status'] = TRUE;
                    $arrResult['msg'] = "";
                    return $arrResult;
                }
            }
        }
    }
    return $arrResult;
}

function saveNeoToggleTabByUser($menu, $action_status)
{
    global $arrConf;

    include_once "libs/paloSantoACL.class.php";
    $arrResult['status'] = FALSE;
    $arrResult['msg'] = _tr("Please your session id does not exist. Refresh the browser and try again.");
    if($menu != ""){
        $user = isset($_SESSION['tlania_user'])?$_SESSION['tlania_user']:"";
        $pdbACL = new paloDB($arrConf['tlania_dsn']['acl']);
        $pACL = new paloACL($pdbACL);
        $uid = $pACL->getIdUser($user);
        if($uid!==FALSE){
            $exist = false;
            $togglesTabs = "SELECT * FROM acl_user_shortcut WHERE id_user = ? AND type = 'NeoToggleTab'";
            $arr_result1 = $pdbACL->getFirstRowQuery($togglesTabs, TRUE, array($uid));
            if($arr_result1 !== FALSE && count($arr_result1) > 0)
                $exist = true;

            if($exist){
                $pdbACL->beginTransaction();
                $query = "UPDATE acl_user_shortcut SET description = ? WHERE id_user = ? AND type = ?";
                $r = $pdbACL->genQuery($query, array($action_status, $uid, "NeoToggleTab"));
                if(!$r){
                    $pdbACL->rollBack();
                    $arrResult['status'] = FALSE;
                    $arrResult['msg'] = _tr("Request cannot be completed. Please try again or contact with your Tlania administrator and notify the next error: ").$pdbACL->errMsg;
                    return $arrResult;
                }else{
                    $pdbACL->commit();
                    $arrResult['status'] = TRUE;
                    $arrResult['msg'] = _tr("Request has been sent.");
                    return $arrResult;
                }
            }else{
                $pdbACL->beginTransaction();
                $query = "INSERT INTO acl_user_shortcut(id_user, id_resource, type, description) VALUES(?, ?, ?, ?)";
                $r = $pdbACL->genQuery($query, array($uid, $uid, "NeoToggleTab", $action_status));
                if(!$r){
                    $pdbACL->rollBack();
                    $arrResult['status'] = FALSE;
                    $arrResult['msg'] = _tr("Request cannot be completed. Please try again or contact with your Tlania administrator and notify the next error: ").$pdbACL->errMsg;
                    return $arrResult;
                }else{
                    $pdbACL->commit();
                    $arrResult['status'] = TRUE;
                    $arrResult['msg'] = _tr("Request has been sent.");
                    return $arrResult;
                }
            }
        }
    }
    return $arrResult;
}

