<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modifications Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * Modified for Tlania: first modification 2026-11-15, last modification 2026-11-27.
 *
 * SPDX-FileCopyrightText: Copyright (c) 2006 Palosanto Solutions S. A.
 * SPDX-FileCopyrightText: The Initial Developer of the Original Code is PaloSanto Solutions
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-only
 */
/* vim: set expandtab tabstop=4 softtabstop=4 shiftwidth=4:
  Codificación: UTF-8
  +----------------------------------------------------------------------+
  | Issabel version 0.5                                                  |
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
  $Id: index.php, Thu 14 Mar 2024 05:42:23 PM EDT, nicolas@issabel.com
*/

function spl_tlania_class_autoload($sNombreClase)
{
    if (!preg_match('/^\w+$/', $sNombreClase)) return;

    $sNombreBase = $sNombreClase.'.class.php';
    foreach (explode(':', ini_get('include_path')) as $sDirInclude) {
        if (file_exists($sDirInclude.'/'.$sNombreBase)) {
            require_once($sNombreBase);
            return;
        }
    }
}
spl_autoload_register('spl_tlania_class_autoload');

function get_post_login_redirect($pACL, $sUsername)
{
    if (isset($_SESSION['rd']) && $_SESSION['rd'] === 'phone') {
        unset($_SESSION['rd']);
        return '/phone';
    }
    $idUser = $pACL->getIdUser($sUsername);
    $groups = ($idUser !== FALSE) ? $pACL->getMembership($idUser) : NULL;
    if (is_array($groups) && isset($groups['Webphone'])) {
        return '/phone';
    }
    return 'index.php';
}

// Agregar directorio libs de script a la lista de rutas a buscar para require()
ini_set('include_path', dirname($_SERVER['SCRIPT_FILENAME'])."/libs:".ini_get('include_path'));

include_once("libs/misc.lib.php");
include_once "configs/default.conf.php";
include_once "libs/paloSantoDB.class.php";
include_once "libs/paloSantoMenu.class.php";
include_once "libs/paloSantoNotification.class.php";
include_once("libs/paloSantoACL.class.php");// No activar a menos que sepa lo que hace. ¡Demasiado riesgoso!

load_default_timezone();

session_name("tlaniaSession");
$cookieSecure = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off');
// cookie de sesión: no legible por scripts, no se envía entre sitios, solo HTTPS
// cuando la página se sirve por HTTPS (mismas opciones que el archivo SSO de pbx)
session_set_cookie_params(array(
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => $cookieSecure,
    'httponly' => TRUE,
    'samesite' => 'Lax',
));
session_start();

if (isset($_GET['rd']) && $_GET['rd'] === 'phone') {
    $_SESSION['rd'] = 'phone';
}

if(isset($_GET['logout']) && $_GET['logout']=='yes') {
    $user = isset($_SESSION['tlania_user'])?$_SESSION['tlania_user']:"unknown";
    writeLOG("audit.log", "LOGOUT $user: Web Interface logout successful. Accepted logout for $user from $_SERVER[REMOTE_ADDR].");
    session_destroy();
    session_name("tlaniaSession");
    session_start();
    header("Location: index.php");
    exit;
}

//cargar el archivo de idioma
load_language();
$lang = get_language();

// SameSite=Lax y, por HTTPS, Secure (T6-04); sin HttpOnly: el JavaScript de la PBX la lee
if (!isset($_COOKIE['lang'])) { setcookie("lang", $lang, array('secure' => $cookieSecure, 'samesite' => 'Lax')); }

// Traducciones de los nombres de menú que instalan los módulos
load_language_menu($lang);

$pdbACL = new paloDB($arrConf['tlania_dsn']['acl']);
$pACL = new paloACL($pdbACL);

if(!empty($pACL->errMsg)) {
    echo "ERROR DE DB: $pACL->errMsg <br>";
}

// Cargar smarty
$smarty = getSmarty($arrConf['mainTheme'], $arrConf['basePath']);
// Código de idioma para <html lang> de las plantillas del tema (T6-13)
$htmlLangs = array('es' => 'es-MX', 'br' => 'pt-BR');
$smarty->assign("HTML_LANG", isset($htmlLangs[$lang]) ? $htmlLangs[$lang] : $lang);
// Las páginas del código de dos factores usan el mismo tema que resolvió load_theme() para la consola
$twoFactorTheme = empty($arrConf['mainTheme']) ? 'tlania' : $arrConf['mainTheme'];

$smarty->assign("TLANIA_LICENSED", _tr("is licensed under"));
$smarty->assign("PRODUCT_URL", PRODUCT_URL);
$smarty->assign("PRODUCT_DOCS_URL", PRODUCT_DOCS_URL);
$smarty->assign("LOGIN_INCORRECT",  '');

// Verificación de autenticación de dos factores
if(isset($_POST['input_code'])) {
    $sec  = isset($_SESSION['2fa_user']) ? $pACL->getTwoFactorSecret($_SESSION['2fa_user']) : '';
    include('modules/sec_2fa/libs/TwoFactorAuth.class.php');
    $tfa  = new TwoFactorAuth(PRODUCT_NAME);
    $code = ($sec != '') ? (string)$tfa->getCode($sec) : '';
    // comparación en tiempo constante; 5 códigos errados descartan el inicio de sesión pendiente
    $tfaResult = two_factor_attempt($_SESSION, $_POST['input_code'], $code);
    if ($tfaResult === 'locked') {
        header("Location: index.php");
        exit;
    }
    if($tfaResult === 'ok') {
        /* JWT de pbxapi obtenido con la contraseña antes de pedir el código */
        list($_SESSION['access_token'], $_SESSION['refresh_token']) = two_factor_take_tokens($_SESSION);
        $_SESSION['tlania_user'] = $_SESSION['2fa_user'];
        $_SESSION['tlania_pass'] = $pACL->sessionToken($_SESSION['2fa_user']);
        header("Location: ".get_post_login_redirect($pACL, $_SESSION['2fa_user']));
        $user = urlencode(substr($_SESSION['2fa_user'],0,20));
        writeLOG("audit.log", "LOGIN $user: Web Interface login successful. Accepted password for $user from $_SERVER[REMOTE_ADDR] using two factor authentication.");
        exit;
    } else {
        list ($color1,$color2) = $tfa->get_theme_colors();
       
        $oPn = new paloSantoNavigation(array(), $smarty);
        $oPn->putHEAD_JQUERY_HTML();
        $sCurYear = date('Y');
        if ($sCurYear < '2013') $sCurYear = '2013';
        $smarty->assign("currentyear", $sCurYear);
        $smarty->assign("THEMENAME", $twoFactorTheme);
        $smarty->assign("WEBPATH", '');
        $smarty->assign("SUBMIT", _tr('Submit'));
        $smarty->assign("PAGE_NAME", _tr('Two Factor Authentication'));
        $smarty->assign("WELCOME", _tr('Welcome to Tlania'));
        $smarty->assign("CODE", _tr('Code'));
        $smarty->assign("TLANIA_LICENSED", _tr("is licensed under"));
        $smarty->assign("LOGIN_COLOR_1", $color1);
        $smarty->assign("LOGIN_COLOR_2", $color2);
        $smarty->display("modules/sec_2fa/templates/default/2fa.tpl");
        $user = urlencode(substr($_SESSION['2fa_user'],0,20));
        writeLOG("audit.log", "LOGIN $user: Authentication Failure to Web Interface login. Failed two factore code for $user from $_SERVER[REMOTE_ADDR].");
        die();
    }
}

//- 1) SUBMIT. Si se hizo submit en el formulario de ingreso
//-            autentico al usuario y lo ingreso a la sesion

if(isset($_POST['submit_login']) and !empty($_POST['input_user'])) {
    if($pACL->checkPassword($_POST['input_user'], $_POST['input_pass'])) {
        session_regenerate_id(TRUE);

        if(file_exists('modules/sec_2fa/libs/TwoFactorAuth.class.php')) {
            include('modules/sec_2fa/libs/TwoFactorAuth.class.php');
            $tfa  = new TwoFactorAuth(PRODUCT_NAME);
            $tfa_enabled = $tfa->is_licensed();
        } else {
            $tfa_enabled=false;
        }

        // formulario de autenticación de dos factores: si está habilitado para el usuario, se muestra en lugar del login
        if(method_exists($pACL,'getTwoFactorSecret') && $tfa_enabled==true) {
            $sec = $pACL->getTwoFactorSecret($_POST['input_user']);
            if($sec<>'') {
                /* El JWT de pbxapi necesita la contraseña en texto plano, que no se
                   conserva: se obtiene ahora y se entrega solo después del código. */
                $iauth = new TlaniaAuth();
                $_SESSION['2fa_tokens'] = $iauth->acquire_jwt_token($_POST['input_user'],$_POST['input_pass']);

                list ($color1,$color2) = $tfa->get_theme_colors();

                $oPn = new paloSantoNavigation(array(), $smarty);
                $oPn->putHEAD_JQUERY_HTML();
                $_SESSION['2fa_user'] = $_POST['input_user'];
                $sCurYear = date('Y');
                if ($sCurYear < '2013') $sCurYear = '2013';
                $smarty->assign("currentyear", $sCurYear);
                $smarty->assign("THEMENAME", $twoFactorTheme);
                $smarty->assign("WEBPATH", '');
                $smarty->assign("SUBMIT", _tr('Submit'));
                $smarty->assign("PAGE_NAME", _tr('Two Factor Authentication'));
                $smarty->assign("WELCOME", _tr('Welcome to Tlania'));
                $smarty->assign("CODE", _tr('Code'));
                $smarty->assign("TLANIA_LICENSED", _tr("is licensed under"));
                $smarty->assign("LOGIN_COLOR_1", $color1);
                $smarty->assign("LOGIN_COLOR_2", $color2);
                $smarty->display("modules/sec_2fa/templates/default/2fa.tpl");
                die();
            }
        }

        $iauth = new TlaniaAuth();
        list($access_token,$refresh_token) = $iauth->acquire_jwt_token($_POST['input_user'],$_POST['input_pass']);
        $_SESSION['access_token']  = $access_token;
        $_SESSION['refresh_token'] = $refresh_token;
    
        $_SESSION['tlania_user'] = $_POST['input_user'];
        $_SESSION['tlania_pass'] = $pACL->sessionToken($_POST['input_user']);
        header("Location: ".get_post_login_redirect($pACL, $_POST['input_user']));
        writeLOG("audit.log", "LOGIN $_POST[input_user]: Web Interface login successful. Accepted password for $_POST[input_user] from $_SERVER[REMOTE_ADDR].");
        exit;
    } else {
        $user = urlencode(substr($_POST['input_user'],0,20));
        if(!$pACL->getIdUser($_POST['input_user'])) {
            writeLOG("audit.log", "LOGIN $user: Authentication Failure to Web Interface login. Invalid user $user from $_SERVER[REMOTE_ADDR].");
        } else {
            writeLOG("audit.log", "LOGIN $user: Authentication Failure to Web Interface login. Failed password for $user from $_SERVER[REMOTE_ADDR].");
        }
        $smarty->assign("LOGIN_INCORRECT",_tr('Incorrect username or password. Please try again.'));
    }
}

// 2) Autentico usuario
if (isset($_SESSION['tlania_user']) &&
    isset($_SESSION['tlania_pass']) &&
    $pACL->checkSessionToken($_SESSION['tlania_user'], $_SESSION['tlania_pass'])) {

    $postLogin = get_post_login_redirect($pACL, $_SESSION['tlania_user']);
    if ($postLogin !== 'index.php') {
        header("Location: ".$postLogin);
        exit;
    }

    // Ningún script la lee: HttpOnly, SameSite=Lax y, por HTTPS, Secure (T6-04)
    setcookie('issaUser', $_SESSION['tlania_user'],
        array('secure' => $cookieSecure, 'httponly' => TRUE, 'samesite' => 'Lax'));
    $idUser = $pACL->getIdUser($_SESSION['tlania_user']);
    $pMenu = new paloMenu($arrConf['tlania_dsn']['menu']);
    $arrMenuFiltered = $pMenu->filterAuthorizedMenus($idUser);
    if (!is_array($arrMenuFiltered)) {
        die("FATAL: unable to filter module list for user: ".$pMenu->errMsg);
    }

    verifyTemplate_vm_email(); // para cambiar el template del email ue se envia al recibir un voicemail

    //traducir el menu al idioma correspondiente
    foreach($arrMenuFiltered as $idMenu=>$arrMenuItem) {
        $arrMenuFiltered[$idMenu]['Name'] = _tr($arrMenuItem['Name']);
    }

    $smarty->assign("WEBPATH", '');
    $smarty->assign("WEBCOMMON", 'libs/');
    $smarty->assign("THEMENAME", $arrConf['mainTheme']);

    $smarty->assign("md_message_title", _tr('md_message_title'));
    $sCurYear = date('Y');
    if ($sCurYear < '2013') $sCurYear = '2013';
    $smarty->assign("currentyear", $sCurYear);
    $smarty->assign("LOGOUT", _tr('Logout'));
    /* Textos fijos del armazón del tema: se traducen aquí para que sigan el idioma elegido (A-07). */
    $smarty->assign("SHELL_SKIP", _tr('Skip to content'));
    $smarty->assign("SHELL_COLLAPSE", _tr('Collapse menu'));
    $smarty->assign("SHELL_HOME", _tr('Home'));
    $smarty->assign("SHELL_HELP", _tr('Help'));
    $smarty->assign("SHELL_NOTES", _tr('Notes'));
    $smarty->assign("VersionDetails", _tr('VersionDetails'));
    $smarty->assign("VersionPackage", _tr('VersionPackage'));
    $smarty->assign("TlaniaWebsite", _tr('Tlania Website'));
    $smarty->assign("DOCUMENTATION", _tr('Documentation'));
    $smarty->assign("AMOUNT_CHARACTERS", _tr("characters left"));
    $smarty->assign("SAVE_NOTE", _tr("Save Note"));
    $smarty->assign("MSG_SAVE_NOTE", _tr("Saving Note"));
    $smarty->assign("MSG_GET_NOTE", _tr("Loading Note"));
    $smarty->assign("LBL_NO_STICKY", _tr("Click here to leave a note."));
    $smarty->assign("ABOUT_TLANIA", _tr('About Tlania')." ".$arrConf['tlania_version']);

    // notificaciones
    $pNot = new paloNotification($pdbACL);
    $notis = $pNot->listPublicNotifications();

    if(count($notis)>0) {
        $smarty->assign("ANIMATE_NOTIFICATION", "faa-shake animated");
    } else {
        $smarty->assign("ANIMATE_NOTIFICATION", "");
    }

    $selectedMenu = getParameter('menu');

    // Ejecutar una petición a un módulo global del framework
    if (!is_null($selectedMenu) && isset($arrConf['elx_framework_globalmodules']) &&
        in_array($selectedMenu, $arrConf['elx_framework_globalmodules']) &&
        file_exists("modules/$selectedMenu/index.php")) {
        require_once "modules/$selectedMenu/index.php";
        echo _moduleContent($smarty, $selectedMenu);
        return;
    }

    /* El módulo pbxadmin que integra a TlaniaPBX no construye enlaces con
     * parámetros menu, ni con config.php en todos los casos. Por lo tanto, los
     * usos sucesivos de enlaces en TlaniaPBX embebido requiren recordar que se
     * sirven a través de pbxadmin. */
    if (empty($selectedMenu) && !empty($_SESSION['menu']))
        $selectedMenu = $_SESSION['menu'];

    $rawmode = getParameter("rawmode");

    /* Un menú pedido que el usuario no tiene no se sustituye por su primer módulo con los
     * parámetros de la otra página: el Panel de control trataba action= como petición JSON y el
     * armazón HTML salía como application/json (T6-03). Una petición de JavaScript (rawmode)
     * recibe 403 en JSON; una página normal se redirige al primer módulo del usuario. Los módulos
     * globales del framework (buscador, notas, marcadores) no son filas del menú y no pasan por
     * esta comprobación. */
    $requestedMenu = getParameter('menu');
    $isGlobalModule = isset($arrConf['elx_framework_globalmodules']) &&
        in_array($requestedMenu, $arrConf['elx_framework_globalmodules']);
    if (!empty($requestedMenu) && !$isGlobalModule && !isset($arrMenuFiltered[$requestedMenu])) {
        if (isset($rawmode) && $rawmode == 'yes') {
            include_once "libs/paloSantoJSON.class.php";
            $jsonObject = new PaloSantoJSON();
            $jsonObject->set_status("ERROR_PERMISSION");
            $jsonObject->set_error(_tr("You are not authorized to access this page."));
            $jsonObject->set_message(null);
            http_response_code(403);
            Header('Content-Type: application/json');
            echo $jsonObject->createJSON();
            return;
        }
        $oPnDefault = new paloSantoNavigation($arrMenuFiltered, $smarty);
        if (!is_null($oPnDefault->getSelectedModule())) {
            header("Location: index.php?menu=".urlencode($oPnDefault->getSelectedModule()));
            exit;
        }
    }

    $oPn = new paloSantoNavigation($arrMenuFiltered, $smarty, $selectedMenu);
    $selectedMenu = $oPn->getSelectedModule();

    if(!isset($rawmode)) {
       // Inicializa el objeto palosanto navigation
       $_SESSION['menu'] = $selectedMenu;

       // Guardar historial de la navegación
       putMenuAsHistory($pdbACL, $pACL, $idUser, $selectedMenu);
    }

    // Obtener contenido del módulo, si usuario está autorizado a él
    $bModuleAuthorized = $pACL->isUserAuthorizedById($idUser, "access", $selectedMenu);

    $sModuleContent = ($bModuleAuthorized) ? $oPn->showContent() : '';

    // intentar abrir el modal del asistente
    if($selectedMenu=='pbxadmin') {
        if(is_file("/var/www/html/wizard/index.php")) {
        $pDB = new paloDB(generarDSNSistema('asteriskuser', 'asterisk'));
            $query = "SELECT count(*) FROM `users`";
            $row = $pDB->getFirstRowQuery($query, false, array());
            if($row[0]<1) {
                $sModuleContent.="<script>";
                $sModuleContent.="\$(document).ready( function() { \n";
                $sModuleContent.="ShowModalPopUP('"._tr('Initial Configuration Wizard')."','900',800,'<iframe src=\"/wizard/index.php\" frameborder=\"0\" style=\"overflow:hidden;height:100%;width:100%\" height=\"100%\" width=\"100%\" ></iframe>');\n";
                $sModuleContent.="$('.neo-modal-tlania-popup-content').css('left','0');$('.neo-modal-tlania-popup-content').css('right','0');$('.neo-modal-tlania-popup-content').css('bottom','0');\n";
                $sModuleContent.="});</script>";
            }
        }
    }

    // rawmode es un modo de operacion que pasa directamente a la pantalla la salida
    // del modulo. Esto es util en ciertos casos.
    if(isset($rawmode) && $rawmode=='yes') {
        echo $sModuleContent;
    } else {
        $oPn->renderMenuTemplates();

        // Generar contenido principal de todos los paneles
        $panels = array();
        foreach (scandir("panels/") as $panelname) {
            if ($panelname != '.' && $panelname != '..' &&
                is_dir("panels/$panelname") &&
                file_exists("panels/$panelname/index.php")) {

                if (file_exists("panels/$panelname/lang/en.lang"))
                    load_language_module("../panels/$panelname");
                require_once "panels/$panelname/index.php";

                // No hay soporte de namespace en PHP 5.1, se simula con una clase
                $classname = 'Panel_'.ucfirst($panelname);
                if (class_exists($classname) && method_exists($classname, 'templateContent')) {
                    $tc = call_user_func(array($classname, 'templateContent'),
                        $smarty, $panelname);
                    if (is_array($tc) && isset($tc['content'])) {
                        $panels[$panelname] = $tc;
                    }
                }
            }
        }
        $smarty->assign(array(
            'LBL_TLANIA_PANELS_SIDEBAR'    =>  _tr('Panels'),
            'TLANIA_PANELS'                =>  $panels,
        ));

        if (file_exists('themes/'.$arrConf['mainTheme'].'/themesetup.php')) {
            require_once('themes/'.$arrConf['mainTheme'].'/themesetup.php');
            themeSetup($smarty, $selectedMenu, $pdbACL, $pACL, $idUser);
        }

        // La muestra de stickynote está ahora habilitada para todos los temas.
        // Se obtiene si ese menu tiene una nota agregada.
        $snvars = array('AUTO_POPUP' => 0, 'STATUS_STICKY_NOTE' => 'false');
        $statusStickyNote = getStickyNote($pdbACL, $idUser, $selectedMenu);
        if ($statusStickyNote['status'] && $statusStickyNote['data'] != "") {
            $snvars['STATUS_STICKY_NOTE'] = 'true';
            if ($statusStickyNote['popup'] == 1) $snvars['AUTO_POPUP'] = 1;
        }
        $smarty->assign($snvars);

        // Autorizacion
        if ($bModuleAuthorized) {
            $smarty->assign("CONTENT", $sModuleContent);
            $smarty->assign('MENU', (count($arrMenuFiltered) > 0)
                ? $smarty->fetch("_common/_menu.tpl")
                : _tr('No modules'));
        }
        $smarty->display("_common/index.tpl");
    }
} else {
    $rawmode = getParameter("rawmode");
    if(isset($rawmode) && $rawmode=='yes'){
        include_once "libs/paloSantoJSON.class.php";
        $jsonObject = new PaloSantoJSON();
        $jsonObject->set_status("ERROR_SESSION");
        $jsonObject->set_error(_tr("Your session has expired. If you want to do a login please press the button 'Accept'."));
        $jsonObject->set_message(null);
        Header('Content-Type: application/json');
        echo $jsonObject->createJSON();
    }
    else{
        $oPn = new paloSantoNavigation(array(), $smarty);
        $oPn->putHEAD_JQUERY_HTML();
        $smarty->assign("THEMENAME", $arrConf['mainTheme']);
        $smarty->assign("currentyear",date("Y"));
        $smarty->assign("PAGE_NAME", _tr('Login page'));
        $smarty->assign("WELCOME", _tr('Welcome to Tlania'));
        $smarty->assign("ENTER_USER_PASSWORD", _tr('Please enter your username and password'));
        $smarty->assign("USERNAME", _tr('Username'));
        $smarty->assign("PASSWORD", _tr('Password'));
        $smarty->assign("SUBMIT", _tr('Submit'));

        $smarty->display("_common/login.tpl");
    }
}
?>
