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
  $Id: asmanager.php, Tue 04 Sep 2018 09:50:03 AM EDT, nicolas@issabel.com
*/

class asmanager {
    protected $conn;
    protected $ami;

    function __construct($f3) {

        // Usar siempre la cabecera CORS, sin importar el resultado
        $f3->set('CORS.origin','*');
        //header("Access-Control-Allow-Origin: *");

        // Si no está autorizado, termina con 403 Forbidden
        $localauth = new authorize();
        $localauth->authorized($f3);

        $mgrpass    = $f3->get('MGRPASS');
        $this->ami  = new asteriskmanager();
        $this->conn = $this->ami->connect("localhost","admin",$mgrpass,'off',$errors);
        if(!$this->conn) {
           header('Content-Type: application/json');
           echo "{\"status\":\"error\",\"reason\":\"Could not connect to AMI\"}";
           die();
        }
    }

}

