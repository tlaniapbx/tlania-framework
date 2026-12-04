<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modifications Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * Modified by Tlania: help viewer functions taken from help/frameLeft.php and help/frameRight.php;
 * menu names in the help index are translated.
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
  */

/*
 * Funciones del visor de ayuda (help/frameLeft.php y help/frameRight.php).
 */

/**
 * Ruta del archivo de ayuda de un menú, o NULL si no hay ninguno. Orden de búsqueda:
 * modules/<id>/help/<idioma>.hlp, modules/<id>/help/en.hlp, modules/<id>/help/<id>.hlp,
 * help/content/<idioma>_<id>.hlp, help/content/en_<id>.hlp y help/content/<id>.hlp.
 *
 * @param string $serverDir raíz web (/var/www/html)
 * @param string $lang      idioma de la interfaz (clave «language» de la base settings)
 * @param string $idMenu    identificador del menú
 */
function help_file_path($serverDir, $lang, $idMenu)
{
    $listaRutas = array();

    $listaRutas[] = "$serverDir/modules/$idMenu/help/$lang.hlp";
    if ($lang != 'en') $listaRutas[] = "$serverDir/modules/$idMenu/help/en.hlp";
    $listaRutas[] = "$serverDir/modules/$idMenu/help/$idMenu.hlp";
    $listaRutas[] = "$serverDir/help/content/{$lang}_{$idMenu}.hlp";
    if ($lang != 'en') $listaRutas[] = "$serverDir/help/content/en_{$idMenu}.hlp";
    $listaRutas[] = "$serverDir/help/content/$idMenu.hlp";

    foreach ($listaRutas as $sRuta) {
        if (file_exists($sRuta)) return $sRuta;
    }
    return NULL;
}

/**
 * Nodos del árbol del índice de la ayuda a partir de los menús autorizados. El nombre
 * de cada menú se traduce con _tr(), igual que en el menú principal (index.php).
 */
function help_tree_nodes(array $arrMenu)
{
    $arrNodos = array();
    foreach ($arrMenu as $id => $menu) {
        $arrTmp = array();
        $arrTmp['id_nodo']   = $id;

        if ($menu['HasChild']) {
            if (empty($menu['IdParent']))
                $arrTmp['id_parent'] = "root";
            else
                $arrTmp['id_parent'] = $menu['IdParent'];
            $arrTmp['tipo']      = "C";
        } else {
            $arrTmp['tipo']      = "A";
            $arrTmp['id_parent'] = $menu['IdParent'];
        }
        $arrTmp['orden']     = 1;
        $arrTmp['nombre']    = _tr($menu['Name']);
        $arrTmp['url']       = $id . "." . $menu['IdParent'] . "hlp.htm";
        $arrTmp['keywords']  = "";

        $arrNodos[] = $arrTmp;
    }
    return $arrNodos;
}
?>
