<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modifications Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * Modified for Tlania: first modification 2026-11-19, last modification 2026-11-21.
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
  $Id: frameRight.php,v 1.1.1.1 2007/07/06 21:31:56 gcarrillo Exp $ */
include_once("../libs/misc.lib.php");
include_once "../configs/default.conf.php";
include_once "help.lib.php";

load_default_timezone();

session_name("tlaniaSession");
session_start();

// Catálogo del idioma de la interfaz (nombre del menú hijo que se muestra por omisión)
load_language("../");

// Cargar smarty
$smarty = getSmarty($arrConf['mainTheme'], $arrConf['basePath']);
$smarty->assign("THEMENAME", $arrConf['mainTheme']);

// Nombres válidos de módulos son alfanuméricos y subguión
if (!preg_match('/^\w+$/', $_GET['id_nodo'])) {
    unset($_GET['id_nodo']);
}

if(!empty($_GET['id_nodo'])){
    $idMenuMostrar = $_GET['id_nodo'];
    if(!empty($_GET['name_nodo'])){
        $smarty->assign("node_name", htmlentities($_GET['name_nodo'], ENT_COMPAT, 'UTF-8'));
    }

    // Si no existe el archivo de ayuda y se trata de un menu "padre",
    // muestro el menu hijo que encuentre primero
    $sRuta = rutaArchivoAyuda($idMenuMostrar);
    if (is_null($sRuta)) {
    	$idMenuMostrar = menuHijoPorOmision($idMenuMostrar);
        $sRuta = rutaArchivoAyuda($idMenuMostrar);
    }
    if (is_null($sRuta)) {
    	echo '<html><body>'.htmlspecialchars(_tr('The help file for selected menu does not exist.'), ENT_COMPAT, 'UTF-8').'</body></html>';
    } else {
       $smarty->assign("node_id", $idMenuMostrar);
       $smarty->display($sRuta);
    }
} else {
    echo htmlspecialchars(_tr('The selected menu is not valid.'), ENT_COMPAT, 'UTF-8');
}

function menuHijoPorOmision($idMenu)
{
    $arrMenu = array();
    if(isset($_SESSION['tlania_user_permission']))
        $arrMenu = $_SESSION['tlania_user_permission'];
    if(is_array($arrMenu))
    {
        foreach($arrMenu as $k => $menu) {
            if($menu['IdParent']==$idMenu) {
                echo "<h1>".htmlentities(_tr($menu['Name']), ENT_COMPAT, 'UTF-8')."</h1>";
				return $k;
                break;
            }
        }
    }
    return false;
}

function obtenerMenuPadre($idMenu)
{
    $arrMenu = $_SESSION['tlania_user_permission'];
    return $arrMenu[$idMenu]['IdParent'];
}

function rutaArchivoAyuda($idMenu)
{
    $serverDir = dirname($_SERVER['SCRIPT_FILENAME']).'/..';
    return help_file_path($serverDir, get_language("$serverDir/"), $idMenu);
}

?>
