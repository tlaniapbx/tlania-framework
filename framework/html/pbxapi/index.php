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
 * SPDX-FileCopyrightText: Copyright (c) 2018 Issabel Foundation
 * SPDX-FileCopyrightText: The Initial Developer of the Original Code is Issabel LLC
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/* vim: set expandtab tabstop=4 softtabstop=4 shiftwidth=4:
  Codificación: UTF-8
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
  $Id: index.php, Mon 23 Aug 2021 05:11:41 PM EDT, nicolas@issabel.com
*/

$f3=require('lib/base.php');
$f3->set('AUTOLOAD','models/; controllers/');

if(!is_file("/etc/tlania.conf")) {
    throw new RuntimeException('/etc/tlania.conf not found');
}

$data    = parse_conf("/etc/tlania.conf");
// DEBUG > 0 hace que Fat-Free envíe trazas de pila (rutas, código) al cliente: desactivado a menos que
// /etc/tlania.conf fije pbxapidebug=1..3 para diagnóstico.
$f3->set('DEBUG', isset($data['pbxapidebug']) ? max(0, min(3, (int)$data['pbxapidebug'])) : 0);
$dbpass  = $data['mysqlrootpwd'];
$mgrpass = $data['amiadminpwd'];

if(empty($data['pbxapijwtsecret'])) {
    throw new RuntimeException('Missing pbxapijwtsecret in /etc/tlania.conf');
}

$jwtKey = base64_decode($data['pbxapijwtsecret'], true);
if($jwtKey === false || strlen($jwtKey) < 32) {
    throw new RuntimeException('pbxapijwtsecret must contain at least 32 random bytes encoded as Base64');
}

// Las constantes PDO::MYSQL_ATTR_* están obsoletas desde PHP 8.5; Pdo\Mysql existe desde PHP 8.4
$mysqlAttrCompress = class_exists('Pdo\Mysql') ? \Pdo\Mysql::ATTR_COMPRESS : \PDO::MYSQL_ATTR_COMPRESS;

$options = array(
    \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, // atributo genérico
    \PDO::ATTR_PERSISTENT => TRUE,  // se quieren usar conexiones persistentes
    $mysqlAttrCompress => TRUE, // atributo específico de MySQL
);

$f3->set('MGRPASS',$mgrpass);
$f3->set('DB', new DB\SQL( 'mysql:host=localhost;port=3306;dbname=asterisk', 'root', $dbpass, $options));

$f3->set('JWT_KEY', $jwtKey);
$f3->set('JWT_EXPIRES', 60 * 60);

$f3->route('GET /','help->display');

$f3->map('/@controller','@controller');
$f3->map('/@controller/@id','@controller');

$f3->route('GET /@controller/search/@term','@controller->search');

$f3->run();

function parse_conf($file) {
    $result = array();
    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

    if($lines === false) {
        throw new RuntimeException("Unable to read $file");
    }

    foreach($lines as $line) {
        $line = trim($line);

        if($line === '' || $line[0] === '#' || $line[0] === ';') {
            continue;
        }

        $partes = explode('=', $line, 2);
        if(count($partes) !== 2) {
            continue;
        }

        $result[trim($partes[0])] = trim($partes[1]);
    }

    return $result;
}
