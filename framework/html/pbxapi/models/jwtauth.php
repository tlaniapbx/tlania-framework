<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modifications Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * Modified for Tlania: first modification 2026-11-14, last modification 2026-12-06.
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
  $Id: jwtauth.php, Wed 18 May 2022 08:17:16 AM EDT, nicolas@issabel.com
*/

use Firebase\JWT\JWT;
use Firebase\JWT\Key;

class jwtauth {

    //protected $data;

    //protected $db;

    protected $pwd;

    // acl.db de la GUI, el mismo DSN que tlania_dsn['acl'] de configs/default.conf.php
    protected $aclDsn = 'sqlite3:////var/www/db/acl.db';

    function __construct($f3) {

        // $this->db  = new DB\SQL( 'sqlite:/var/www/db/acl.db' );

        // Usar siempre la cabecera CORS, sin importar el resultado
        $f3->set('CORS.origin','*');

        /*
        try {
            $this->data = new DB\SQL\Mapper($this->db,'acl-user');
        } catch(Exception $e) {
            header($_SERVER['SERVER_PROTOCOL'] . ' 500 Internal Server Error', true, 500);
            die();
        }
        */

        if(is_file("/etc/tlania.conf")) {
            $data      = parse_conf("/etc/tlania.conf");
            $this->pwd = $data['amiadminpwd'];
        }

    }

    function parse_conf($file) {
        $result = array();
        $lines = file($file);
        foreach($lines as $line) {
            $partes = preg_split("/=/",$line);
            $result[trim($partes[0])]=trim($partes[1]);
        }
        return $result;
    }

    function get($f3) {
        //
        // Obtener los tokens de acceso y de refresco de la sesión PHP, o refrescarlos si se llama a authenticate/refresh
        //
        session_name("tlaniaSession");
        session_start();

        if($f3->get('PARAMS.id')=='') {
            // devuelve los tokens de la sesión php
            header('Content-Type: application/json');
            if(isset($_SESSION['access_token']) && $_SESSION['access_token']<>'') {
                $jwt        = $_SESSION['access_token'];
                $jwtrefresh = $_SESSION['refresh_token'];
                echo "{\"access_token\":\"$jwt\",\"refresh_token\":\"$jwtrefresh\",\"token_type\":\"Bearer\",\"status\":\"authorized\"}";
            } else {
                echo "{\"status\":\"unauthorized\"}";
            }
            die();

        } else {
            //
            // intentar refrescar los tokens
            //
            $key = $f3->get('JWT_KEY');

            try {

                $rnt  = $f3->get('GET.refresh_token');
                $jwt  = $f3->get('GET.access_token');
                $data = JWT::decode((string)$rnt, new Key($key, 'HS256'));

            }catch(Exception $e) {

                if($e->getMessage()=="Expired token") {

                    echo "{\"status\": \"expired\", \"type\": \"refresh\"}";
                    die();
                }
            }

            // el token de refresco es válido: extraer el payload del token expirado para generar uno nuevo con nueva expiración
            //
            try {
                JWT::$leeway = 720000;
                $data = JWT::decode((string)$jwt, new Key($key, 'HS256'));

                $time = time();
                $exp  = $f3->get('JWT_EXPIRES');

                $token = array(
                    'iat'  => $time,
                    'exp'  => $time + $exp,
                    'data' => $data->data
                );

                $tokenrefresh = array(
                    'iat' => $time,
                    'exp' => $time + ( $exp * 24 ),
                    'data' => [ ]
                );

                $jwt        = JWT::encode($token, $key, 'HS256');
                $jwtrefresh = JWT::encode($tokenrefresh, $key, 'HS256');

                echo "{\"access_token\":\"$jwt\",\"expires_in\":$exp,\"refresh_token\":\"$jwtrefresh\",\"token_type\":\"Bearer\",\"status\":\"authorized\"}";
                die();

            } catch(Exception $e) {
                echo "{\"status\": \"unauthorized\"}";
            }

        }
    }

    function put($f3) {
        header($_SERVER['SERVER_PROTOCOL'] . ' 403 Forbidden', true, 403);
        die();
    }

    // clase del doble factor del módulo sec_2fa, la misma que incluye index.php
    protected $tfaClassFile = '';

    // audit.log de la GUI: el filtro tlania-gui de Fail2Ban banea con las líneas de inicio de sesión fallido
    protected $auditLog = '/var/log/tlania/audit.log';

    // paloACL sobre acl.db, o NULL si acl.db no existe o no abre; nunca crea acl.db
    private function acl() {
        try {
            if (strpos($this->aclDsn, 'sqlite3:///') !== 0 || !is_file(substr($this->aclDsn, strlen('sqlite3:///')))) return NULL;
            $libs = dirname(__DIR__, 2).'/libs';
            require_once $libs.'/paloSantoDB.class.php';
            require_once $libs.'/paloSantoACL.class.php';
            $db = new paloDB($this->aclDsn);
            if ($db->connStatus) return NULL;
            return new paloACL($db);
        } catch (Throwable $e) {
            return NULL;
        }
    }

    // TRUE si la contraseña web del usuario es correcta (paloACL::checkPassword, el mismo PBKDF2 del inicio de sesión
    // web); cualquier error es FALSE, sin mensaje que lleve la contraseña o el hash
    private function webPasswordOk($user, $password) {
        try {
            $acl = $this->acl();
            return $acl !== NULL && $acl->checkPassword($user, $password) === TRUE;
        } catch (Throwable $e) {
            return FALSE;
        }
    }

    // Doble factor de la contraseña web, como en index.php: si el usuario tiene acl_user.twofactorsecret, $code debe
    // ser exactamente TwoFactorAuth::getCode() del módulo sec_2fa (comparación en tiempo constante). Sin secreto, TRUE.
    // Falla cerrado: un error al leer el secreto, el módulo ausente o sin licencia, o un código ausente o errado dan FALSE
    private function twoFactorOk($user, $code) {
        try {
            $acl = $this->acl();
            if ($acl === NULL) return FALSE;
            $sec = $acl->getTwoFactorSecret($user);
            if ($sec === '' || $sec === NULL) return TRUE;
            if (!is_string($sec)) return FALSE;
            $file = $this->tfaClassFile !== '' ? $this->tfaClassFile : dirname(__DIR__, 2).'/modules/sec_2fa/libs/TwoFactorAuth.class.php';
            if (!class_exists('TwoFactorAuth', FALSE)) {
                if (!is_file($file)) return FALSE;
                require_once $file;
                if (!class_exists('TwoFactorAuth', FALSE)) return FALSE;
            }
            $tfa = new TwoFactorAuth(defined('PRODUCT_NAME') ? PRODUCT_NAME : 'Tlania');
            if (!$tfa->is_licensed()) return FALSE;
            $expected = (string)$tfa->getCode($sec);
            return is_string($code) && $expected !== '' && hash_equals($expected, $code);
        } catch (Throwable $e) {
            return FALSE;
        }
    }

    // Registra un intento fallido con la misma línea que el inicio de sesión web fallido (index.php y writeLOG de
    // misc.lib.php), para que Fail2Ban (tlania-gui) también cuente los intentos por la API. El usuario va recortado y
    // codificado como URL, igual que en index.php; la dirección es solo REMOTE_ADDR. Nunca lleva la contraseña.
    // No se llama a writeLOG porque escribe un aviso en la respuesta si no puede abrir el archivo.
    private function logFailure($user, $bTwoFactor = FALSE) {
        try {
            $name = is_string($user) ? urlencode(substr($user, 0, 20)) : '';
            if ($name === '') $name = '-';
            $acl = is_string($user) && $user !== '' ? $this->acl() : NULL;
            $known = $acl !== NULL && $acl->getIdUser($user);
            $reason = $bTwoFactor ? "Failed two factore code for $name" : ($known ? "Failed password for $name" : "Invalid user $name");
            $ip = isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : '';
            $line = date("[M d H:i:s]")." LOGIN $name: Authentication Failure to Web Interface login. $reason from $ip.\n";
            $fp = @fopen($this->auditLog, 'a');
            if ($fp) {
                fwrite($fp, $line);
                fclose($fp);
            }
        } catch (Throwable $e) {
        }
    }

    function post($f3) {
        //
        // autenticar al usuario y devolver un par de tokens de acceso y de refresco
        //
        $input = json_decode((string)$f3->get('BODY'), true);
        if(!is_array($input)) {
            $input = array();
        }
        $user = isset($input['user'])?$input['user']:$f3->get('POST.user');
        if(!isset($user)) {
            $user = isset($input['username'])?$input['username']:$f3->get('POST.username');
        }
        $password = isset($input['password'])?$input['password']: $f3->get('POST.password');
        // solo cadenas y comparación exacta: con == de PHP, {"user":true,"password":true}
        // era igual a cualquier cadena no vacía y devolvía un token de admin
        $authorized = is_string($user) && is_string($password) && $password !== ''
            && is_string($this->pwd) && $this->pwd !== ''
            && $user === 'admin' && hash_equals($this->pwd, $password);
        // F-032: también la contraseña web de admin, comprobada como en el inicio de sesión web (paloACL); después de
        // tlania-import es la importada y ya no coincide con amiadminpwd. Solo admin, como antes. Si la contraseña es la
        // web, se exige su doble factor (campo "code") aunque también sea amiadminpwd (estado inicial típico): si no, la
        // contraseña de AMI saltaría el doble factor. La contraseña de AMI que no es la web no pide código.
        $tfaFailed = FALSE;
        if ($user === 'admin' && is_string($password) && $password !== '' && $this->webPasswordOk($user, $password)) {
            $code = isset($input['code']) ? $input['code'] : $f3->get('POST.code');
            $authorized = $this->twoFactorOk($user, $code);
            $tfaFailed = !$authorized;
        }

        //  $result = $this->db->exec('SELECT * FROM acl_user WHERE name = :name AND md5_password = :md5password',array(':name'=>$user,':md5password'=>$md5password));
        //  if($this->db->count() > 0) {

        if($authorized) {

            $time = time();
            $key  = $f3->get('JWT_KEY');
            $exp  = $f3->get('JWT_EXPIRES');

            $token = array(
                'iat' => $time,
                'exp' => $time + $exp,
                'data' => [
                    'name' => $user
                ]
            );

            $tokenrefresh = array(
                'iat' => $time,
                'exp' => $time + ( $exp * 2 ),
                'data' => [ ]
            );

            $jwt = JWT::encode($token, $key, 'HS256');
            $jwtrefresh = JWT::encode($tokenrefresh, $key, 'HS256');

            header('Content-Type: application/json');
            echo "{\"access_token\":\"$jwt\",\"expires_in\":$exp,\"refresh_token\":\"$jwtrefresh\",\"token_type\":\"Bearer\"}";

            die();

        } else {
            $this->logFailure($user, $tfaFailed);
            header($_SERVER['SERVER_PROTOCOL'] . ' 403 Forbidden', true, 403);
            die();
        }

    }
}
