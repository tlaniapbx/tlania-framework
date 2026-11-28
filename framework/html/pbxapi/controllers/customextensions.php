<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modifications Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * Modified for Tlania: first modification 2026-11-19, last modification 2026-11-19.
 *
 * SPDX-FileCopyrightText: Copyright (c) 2018 Issabel Foundation
 * SPDX-FileCopyrightText: The Initial Developer of the Original Code is Issabel LLC
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/* vim: set expandtab tabstop=4 softtabstop=4 shiftwidth=4:
  +----------------------------------------------------------------------+
  | Issabel version 4.0                                                  |
  | http://www.issabel.org                                               |
  +----------------------------------------------------------------------+
  | Copyright (c) 2018 Issabel Foundation                                |
  +----------------------------------------------------------------------+
  | This program is free software: you can redistribute it and/or modify |
  | it under the terms of the GNU General Public License as published by |
  | the Free Software Foundation, either version 3 of the License, or    |
  | (at your option) any later version.                                  |
  |                                                                      |
  | This program is distributed in the hope that it will be useful,      |
  | but WITHOUT ANY WARRANTY; without even the implied warranty of       |
  | MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the        |
  | GNU General Public License for more details.                         |
  |                                                                      |
  | You should have received a copy of the GNU General Public License    |
  | along with this program.  If not, see <http://www.gnu.org/licenses/> |
  +----------------------------------------------------------------------+
  | The Initial Developer of the Original Code is Issabel LLC            |
  +----------------------------------------------------------------------+
  $Id: customextensions.php, Tue 04 Sep 2018 09:53:01 AM EDT, nicolas@issabel.com
*/

class customextensions extends rest {
    protected $table      = "custom_extensions";
    protected $id_field   = 'custom_exten';
    protected $name_field = 'description';
    protected $extension_field ='custom_exten';

    protected $provides_destinations = false;
    protected $category              = 'Custom Extensions';
   
    public function getDestinations($f3) {
        $ret = array();
        if($this->provides_destinations == true) {
            $res = $this->get($f3,1);
            $entity = ($this->category<>'')?$this->category:get_class($this);
            foreach($res as $key=>$val) {
                $ext = ($this->extension_field<>'')?$val[$this->extension_field]:'s';
                $ret[$entity][]=array('name'=>$val['name'], 'destination'=>$val['id']);
            }
        }
        return $ret;
    }

    function post($f3,$from_child) {

        // Como el campo channel es clave primaria y no es auto incremental, no se puede usar el SQL Mapper 
        // heredado de la clase rest para la inserción

        $errors = array();

        $db  = $f3->get('DB');

        $loc = $f3->get('REALM');

        if($f3->get('PARAMS.id')<>'') {
            $errors[]=array('status'=>'400','detail'=>'We refuse to insert a record if a resource id is passed. For update use the PUT method instead.');
            $this->dieWithErrors($errors);
        }

        $input = $this->parseInputData($f3);
        $input = $this->flatten($input);
        $this->checkRequiredFields($input);

        // Transformar los valores recibidos si es necesario
        $input = $this->transformValues($f3,$input);
        $input = $this->validateValues($f3,$input);

        // Asignar valores por defecto si no llegaron en la petición; los valores por defecto usan el nombre de campo mapeado/legible
        $input = $this->setDefaults($f3,$input);

        // Establecer los nombres reales de los campos de la tabla
        $field_map_reverse = array_flip($this->field_map);
        foreach($input as $key=>$val) {
            if(array_key_exists($key,$field_map_reverse)) {
                unset($input[$key]);
                $input[$field_map_reverse[$key]]=$val;
            }
        }

        $query = "INSERT INTO ".$this->table." (custom_exten,description,notes) VALUES (?,?,?)";

        try {
            $db->exec($query,array($input['id'],$input['description'],$input['notes']));
            $this->applyChanges($input);
            // 201 CREATED
            header("Location: $loc/".$input['id'], true, 201);
            die();
        } catch(\PDOException $e) {
            $err = $e->errorInfo;
            $msg = $e->getMessage();

            if ($e->getCode() != 23000) {
                // al intentar insertar un duplicado
                $errors[]=array('status'=>'409','detail'=>$msg);
            } else {
                // en otros errores
                $errors[]=array('status'=>'400','detail'=>$msg);
            }
            $this->dieWithErrors($errors);
        }

    }



}


