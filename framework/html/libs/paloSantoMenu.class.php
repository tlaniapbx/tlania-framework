<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modifications Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * Modified for Tlania: first modification 2026-11-19, last modification 2026-11-22.
 *
 * SPDX-FileCopyrightText: Copyright (c) 2021 Issabel Foundation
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
  | Copyright (c) 2021 Issabel Foundation                                |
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
  $Id: paloSantoMenu.class.php, Thu 20 May 2021 08:03:02 AM EDT, nicolas@issabel.com
*/

if (isset($arrConf['basePath'])) {
    include_once($arrConf['basePath'] . "/libs/paloSantoDB.class.php");
} else {
    include_once("libs/paloSantoDB.class.php");
}

class paloMenu {

    var $_DB; // instancia de la clase paloDB
    var $errMsg;

    function __construct(&$pDB)
    {
        // Se recibe como parámetro una referencia a una conexión paloDB
        if (is_object($pDB)) {
            $this->_DB =& $pDB;
            $this->errMsg = $this->_DB->errMsg;
        } else {
            $dsn = (string)$pDB;
            $this->_DB = new paloDB($dsn);

            if (!$this->_DB->connStatus) {
                $this->errMsg = $this->_DB->errMsg;
                // debo llenar alguna variable de error
            } else {
                // debo llenar alguna variable de error
            }
        }
    }

    function cargar_menu()
    {
       //leer el contenido de la tabla menu y devolver un arreglo con la estructura
        $menu = array ();
        $query="Select m1.*, (Select count(*) from menu m2 where m2.IdParent=m1.id) as HasChild from menu m1 order by order_no asc;";
        $oRecordset = $this->_DB->fetchTable($query, true);
        if ($oRecordset){
            foreach($oRecordset as $key => $value)
            {
                if($value['HasChild']>0)
                    $value['HasChild'] = true;
                else $value['HasChild'] = false;
                $menu[$value['id']]= $value;
            }
        }
        return $menu;
    }

    function filterAuthorizedMenus($idUser)
    {
    	global $arrConf;

        $utlania = FALSE;
        if (isset($_SESSION)) {
            $pDB = new paloDB($arrConf['tlania_dsn']['settings']);
            if (empty($pDB->errMsg)) {
                $utlania = get_key_settings($pDB, 'utlania');
                $utlania = ((int)$utlania != 0);
            }
            unset($pDB);
        }

        if ($utlania && isset($_SESSION['tlania_user_permission']))
            return $_SESSION['tlania_user_permission'];

        if (strpos($arrConf['tlania_dsn']['acl'], 'sqlite3:////') === 0) {
            // Adjuntar base de datos de ACL para acelerar búsqueda
            $bExito = $this->_DB->genQuery('ATTACH DATABASE ? AS acl',
                array(str_replace('sqlite3:////', '/', $arrConf['tlania_dsn']['acl'])));
            if (!$bExito) {
                $this->errMsg = $this->_DB->errMsg;
                return NULL;
            }
        }

        // Obtener todos los módulos autorizados
        $sPeticionSQL = <<<INFO_AUTH_MODULO
SELECT id, IdParent, Link, Name, Type, order_no
FROM menu, (
    SELECT acl_resource.name AS acl_resource_name, acl_group.name AS acl_name
    FROM acl_membership, acl_group, acl_group_permission, acl_resource
    WHERE acl_membership.id_user = ?
        AND acl_membership.id_group = acl_group.id
        AND acl_group.id = acl_group_permission.id_group
        AND acl_group_permission.id_resource = acl_resource.id
    UNION
    SELECT acl_resource.name AS acl_resource_name, acl_user.name AS acl_name
    FROM acl_user, acl_user_permission, acl_resource
    WHERE acl_user_permission.id_user = ?
        AND acl_user_permission.id_resource = acl_resource.id
) AS aclu
WHERE acl_resource_name = id ORDER BY order_no;
INFO_AUTH_MODULO;
        $arrMenuFiltered = array();
        $r = $this->_DB->fetchTable($sPeticionSQL, TRUE, array($idUser, $idUser));
        if (!is_array($r)) {
            $this->errMsg = $this->_DB->errMsg;
        	return NULL;
        }
        if (strpos($arrConf['tlania_dsn']['acl'], 'sqlite3:////') === 0) {
            $this->_DB->genQuery('DETACH DATABASE acl');
        }
        foreach ($r as $tupla) {
        	$tupla['HasChild'] = FALSE;
            $arrMenuFiltered[$tupla['id']] = $tupla;
        }

        // Leer los menús de primer nivel
        $r = $this->_DB->fetchTable(
            'SELECT id, IdParent, Link, Name, Type, order_no, 1 AS HasChild '.
            'FROM menu WHERE IdParent = "" ORDER BY order_no', TRUE);
        if (!is_array($r)) {
            $this->errMsg = $this->_DB->errMsg;
            return NULL;
        }
        $menuPrimerNivel = array();
        foreach ($r as $tupla) {
            $tupla['HasChild'] = (bool)$tupla['HasChild'];
            $menuPrimerNivel[$tupla['id']] = $tupla;
        }

        // Resolver internamente las referencias de menú superior
        $menuSuperior = array();
        foreach (array_keys($arrMenuFiltered) as $k) {
        	$kp = $arrMenuFiltered[$k]['IdParent'];
            if (isset($arrMenuFiltered[$kp])) {
            	$arrMenuFiltered[$kp]['HasChild'] = TRUE;
            } elseif (isset($menuPrimerNivel[$kp])) {
                $menuSuperior[$kp] = $kp;
            } else {
                // Menú es de segundo nivel y no estaba autorizado
                unset($arrMenuFiltered[$k]);
            }
        }

        // Copiar al arreglo filtrado los menús de primer nivel EN EL ORDEN LEÍDO
        $arrMenuFiltered = array_merge(
            $arrMenuFiltered,
            array_intersect_key($menuPrimerNivel, $menuSuperior));

        if ($utlania) $_SESSION['tlania_user_permission'] = $arrMenuFiltered;
        return $arrMenuFiltered;
    }

    /**
     * Procedimiento para obtener el listado de los menus.
     * MÉTODO DEPRECADO: sólo existe por compatibilidad con elastix-developer viejo.
     *
     * @return array    Listado de menus
     */
    function getRootMenus()
    {
        $this->errMsg = "";
        $listaMenus = array();
        $sQuery = "SELECT Id, Name FROM menu WHERE IdParent=''";
        $arrMenus = $this->_DB->fetchTable($sQuery);
        if (is_array($arrMenus)) {
           foreach ($arrMenus as $menu)
            {
                $listaMenus[$menu[0]]=$menu[1];
            }
        }else
        {
            $this->errMsg = $this->_DB->errMsg;
        }
        return $listaMenus;
    }

    private function _validateMenuParams($id, $name, $id_parent, $type, &$link)
    {
        if ($id == '' || $name == '') {
            $this->errMsg = "ID and module name cannot be empty";
            return FALSE;
        }
        if (!in_array($type, array('', 'module', 'framed', 'popup'))) {
            $this->errMsg = "Invalid menuitem type";
            return FALSE;
        }
        if (($id_parent == '' && $type != '') || ($id_parent != '' && $type == '')) {
            $this->errMsg = "Conflict between menuitem type and first-level";
            return FALSE;
        }
        if ($type == 'framed' || $type=='popup') {
            if ($link == '') {
                $this->errMsg = "Link for framed or popup menuitem cannot be empty";
                return FALSE;
            }
        } else {
            $link = '';
        }
        return TRUE;
    }

    /**
     * Crear un nuevo item de menú.
     *
     * @param string    $id         Nombre interno del módulo o nodo
     * @param string    $name       Texto a mostrar en GUI para el nodo
     * @param string    $id_parent  Nombre interno del nodo padre, o '' para primer nivel.
     * @param string    $type       Uno de '' 'module' 'framed'. El módulo de primer nivel SIEMPRE es ''.
     * @param string    $link       Para 'framed', el enlace a mostrar en el GUI en un <iframe>
     * @param string    $order      Número de orden de presentación del item
     *
     * @return bool     VERDADERO si el menu se crea correctamente, FALSO en error
     */
    function createMenu($id, $name, $id_parent, $type = 'module', $link = '', $order = -1)
    {
        if (!$this->_validateMenuParams($id, $name, $id_parent, $type, $link))
            return FALSE;

        // Verificación de existencia del menú
        $e = $this->existeMenu($id); if (is_null($e)) return FALSE;
        if ($e) {
            $this->errMsg = "Menu already exists";
            return FALSE;
        }

        // Verificación de existencia del padre
        if ($id_parent != '') {
            $e = $this->existeMenu($id_parent); if (is_null($e)) return FALSE;
            if (!$e) {
                $this->errMsg = "Requested parent does not exist";
                return FALSE;
            }
        }

        $sqlfields = array(
            'id'        =>  $id,
            'Name'      =>  $name,
            'Type'      =>  $type,
            'Link'      =>  $link,
            'IdParent'  =>  $id_parent,
        );
        if ($order != -1) $sqlfields['order_no'] = $order;
        $sql = 'INSERT INTO menu ('.
            implode(', ', array_keys($sqlfields)).') VALUES ('.
            implode(', ', array_fill(0, count($sqlfields), '?')).')';
        $r = $this->_DB->genQuery($sql, array_values($sqlfields));
        if (!$r) {
            $this->errMsg = $this->_DB->errMsg;
            return FALSE;
        }
        return TRUE;
    }

    /**
     * Actualizar item de menú existente.
     *
     * @param string    $id         Nombre interno del módulo o nodo
     * @param string    $name       Texto a mostrar en GUI para el nodo
     * @param string    $id_parent  Nombre interno del nodo padre, o '' para primer nivel.
     * @param string    $type       Uno de '' 'module' 'framed'. El módulo de primer nivel SIEMPRE es ''.
     * @param string    $link       Para 'framed', el enlace a mostrar en el GUI en un <iframe>
     * @param string    $order      Número de orden de presentación del item
     *
     * @return bool     VERDADERO si el menu se crea correctamente, FALSO en error
     */
    function updateItemMenu($id, $name, $id_parent, $type = 'module', $link = '', $order = -1)
    {
        if (!$this->_validateMenuParams($id, $name, $id_parent, $type, $link))
        return FALSE;

        // Verificación de existencia del padre
        if ($id_parent != '') {
            $e = $this->existeMenu($id_parent); if (is_null($e)) return FALSE;
            if (!$e) {
                $this->errMsg = "Requested parent does not exist";
                return FALSE;
            }
        }

        $sql = 'UPDATE menu SET Name = ?, Type = ?, Link = ?, IdParent = ?';
        $params = array($name, $type, $link, $id_parent);
        if ($order != -1) {
            $sql .= ', order_no = ?';
            $params[] = $order;
        }
        $sql .= ' WHERE id = ?';
        $params[] = $id;
        $r = $this->_DB->genQuery($sql, array_values($params));
        if (!$r) {
            $this->errMsg = $this->_DB->errMsg;
            return FALSE;
        }
        return TRUE;
    }

    /**
     * Procedimiento para verificar si un item de menú existe por id.
     *
     * @param   string  $id_menu    El item a buscar.
     *
     * @return mixed    NULL en caso de error, o VERDADERO/FALSO.
     */
    function existeMenu($id_menu)
    {
        $sql = 'SELECT COUNT(*) AS N FROM menu WHERE id = ?';
        $tupla = $this->_DB->getFirstRowQuery($sql, TRUE, array($id_menu));
        if (!is_array($tupla)) {
            $this->errMsg = $this->_DB->errMsg;
            return NULL;
        }
        return ($tupla['N'] > 0);
    }

    /**
     * Elimina el nodo de menú de la base de datos de menús, junto con todos sus hijos.
     * Si el nodo recién eliminado era el último hijo de su padre, el padre
     * también se elimina.
     *
     * @param string    $menu_name   El nombre del nodo de menú
     * @param object    $acl   		 El objeto de la clase ACL
     *
     * @return $menu_name   El menú que será eliminado
     */

    function deleteMenu($menu_name, &$acl)
    {
        /* Asciende por el árbol de menús mientras el nodo examinado sea el único hijo de su padre. El
         * ascenso se detiene en un nodo de nivel superior (padre vacío o NULL) y en un nodo cuya
         * fila padre falta: ese nodo es la raíz del subárbol que se elimina. */
        $tuple = $this->_DB->getFirstRowQuery('SELECT IdParent FROM menu WHERE id = ?',
            TRUE, array($menu_name));
        if (!is_array($tuple)) {
            $this->errMsg = $this->_DB->errMsg;
            return FALSE;
        }
        if (count($tuple) <= 0) {
            // Un nodo de menú ausente se trata como éxito
            return TRUE;
        }
        $sql_parent = <<<SQL_PARENT
SELECT (SELECT COUNT(*) FROM menu WHERE IdParent = ?) AS N,
       (SELECT IdParent FROM menu WHERE id = ?) AS IdParent,
       (SELECT COUNT(*) FROM menu WHERE id = ?) AS P
SQL_PARENT;
        $sParent = $tuple['IdParent'];
        $visited = array($menu_name => TRUE);
        // un ciclo de padres en un menu.db dañado detiene el ascenso en lugar de colgarse
        while (!is_null($sParent) && $sParent !== '' && !isset($visited[$sParent])) {
            $tuple = $this->_DB->getFirstRowQuery($sql_parent, TRUE,
                array($sParent, $sParent, $sParent));
            if (!is_array($tuple) || count($tuple) <= 0) {
                $this->errMsg = $this->_DB->errMsg;
                return FALSE;
            }
            // hermanos, o una fila padre que no existe: el nodo actual es la raíz
            if ($tuple['N'] > 1 || $tuple['P'] < 1) break;
            $menu_name = $sParent;
            $visited[$menu_name] = TRUE;
            $sParent = $tuple['IdParent'];
        }

        $nodesToRemove = array(
            array($menu_name, TRUE),
        );
        $queued = array($menu_name => TRUE);

        while (count($nodesToRemove) > 0) {
            $n = array_pop($nodesToRemove);
            if ($n[1]) {
                // Los nodos hijos deben cargarse en la lista de eliminación
                $rs = $this->_DB->fetchTable('SELECT id FROM menu where IdParent = ?', TRUE, array($n[0]));
                if (!is_array($rs)) {
                    $this->errMsg = $this->_DB->errMsg;
                    return FALSE;
                }
                array_push($nodesToRemove, array($n[0], FALSE));
                foreach ($rs as $tuple) if (!isset($queued[$tuple['id']])) {
                    $queued[$tuple['id']] = TRUE;
                    array_push($nodesToRemove, array($tuple['id'], TRUE));
                }
            } else {
                // Nodos hijos ya eliminados
                $id_resource = $acl->getIdResource($n[0]);
                if (!$acl->deleteIdResource($id_resource)) {
                    $this->errMsg = $acl->errMsg;
                    return FALSE;
                }
                if (!$this->_DB->genQuery('DELETE FROM menu where id = ?', array($n[0]))) {
                    $this->errMsg = $this->_DB->errMsg;
                    return FALSE;
                }
            }
        }

        return TRUE;
    }
}
