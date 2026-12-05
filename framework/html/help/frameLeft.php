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
  $Id: frameLeft.php,v 1.2 2007/09/07 23:05:29 gcarrillo Exp $ */


include_once("../libs/paloSantoTree.class.php");
include_once("../libs/paloSantoDB.class.php");
include_once("../libs/paloSantoACL.class.php");
include_once("../libs/misc.lib.php");
include_once("../configs/default.conf.php");
include_once("../libs/paloSantoMenu.class.php");
include_once("help.lib.php");

load_default_timezone();

session_name("tlaniaSession");
session_start();

global $arrConf;

// Catálogo del idioma de la interfaz: el índice muestra los nombres de menú traducidos
load_language("../");
// Traducciones de menú de los módulos, las mismas que usa el menú principal (index.php)
load_language_menu(get_language("../"), "../");

$pDB = new paloDB($arrConf['tlania_dsn']['acl']);

$pDBMenu = new paloDB($arrConf['tlania_dsn']['menu']);
$pMenu = new paloMenu($pDBMenu);
$arrMenu = $pMenu->cargar_menu();

if(!empty($pDB->errMsg)) {
    echo "ERROR DE DB: $pDB->errMsg <br>";
}

$pACL = new paloACL($pDB);

$arrTmp = array();

if(!empty($_SESSION['tlania_user'])) {
    $idUser = $pACL->getIdUser($_SESSION['tlania_user']);
    //- TODO: Mejorar el siguiente bloque. Seguro debe de haber una forma mas
    //-       eficiente de hacerlo
    //- Primero me barro todos los submenus
    foreach($arrMenu as $idMenu=>$arrMenuItem) {
        if(!empty($arrMenuItem['IdParent'])) {
            if ($pACL->isUserAuthorizedById($idUser, "access", $idMenu)) {
                $arrSubmenu[$idMenu] = $arrMenuItem;
                $arrMenuFiltered[$idMenu] = $arrMenuItem;
            }
        }
    }
    //- Ahora me barro el menu principal
    foreach($arrMenu as $idMenu=>$arrMenuItem) {
        if(empty($arrMenuItem['IdParent'])) {
            foreach($arrSubmenu as $idSubMenu=>$arrSubMenuItem) {
                if($arrSubMenuItem['IdParent']==$idMenu) {
                    $arrMenuFiltered[$idMenu] = $arrMenuItem;
                }
            }
        }
    }
} else {
    $arrMenuFiltered = $arrMenu;
}


$arrNodos = help_tree_nodes($arrMenuFiltered);

$oPt = new paloTree($arrNodos);

$nodeserial = isset($_GET['nodeserial'])?$_GET['nodeserial']:'';

$oPt->actualizarNodosAbiertos($_GET['id_nodo'], explode(',',urldecode($nodeserial)));

// Solo para asegurarse de que el nodo padre esté abierto
$idParent=$oPt->obtenerParent($_GET['id_nodo']);
$oPt->tocarNodo($idParent, 1);

$nodeserial=urlencode(implode(',',$oPt->obtenerNodosAbiertos()));
$oPt->setURLBase("frameLeft.php?nodeserial=$nodeserial");
$oPt->setRutaImage("../images");

echo "<html><head>";
echo "<link rel='stylesheet' href='../themes/default/styles.css'>";
echo "</head><body style=\"background-image: url(../images/bgGrayHoriz.gif); background-color: #f6f6f6; background-repeat: repeat-y;\">";
echo $oPt->dibujaArbol("root");
echo "</body></html>";

?>