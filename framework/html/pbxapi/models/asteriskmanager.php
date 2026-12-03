<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modifications Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * Modified for Tlania: first modification 2026-11-14, last modification 2026-11-14.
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
  $Id: asteriskmanager.php, Wed 22 Apr 2020 02:01:21 PM EDT, nicolas@issabel.com
*/

class asteriskmanager
{
    var $config;
    var $socket = NULL;
    var $server;
    var $port;
    var $event_handlers;
    var $waits_for_response = 1;
    var $debug = 0;

    function __construct($config=NULL, $optconfig=array())
    {
        // agrega valores predeterminados a la configuración para los valores no inicializados
        if(!isset($this->config['asmanager']['server'])) $this->config['asmanager']['server'] = 'localhost';
        if(!isset($this->config['asmanager']['port'])) $this->config['asmanager']['port'] = 5038;
        if(!isset($this->config['asmanager']['username'])) $this->config['asmanager']['username'] = 'admin';
        if(!isset($this->config['asmanager']['secret'])) $this->config['asmanager']['secret'] = 'amp111';
    }

    function send_request($action, $parameters=array(), $wait_response=1) {
        $req = "Action: $action\r\n";
        foreach($parameters as $var=>$val) {
            $req .= "$var: $val\r\n";
        }
        $req .= "\r\n";
        fwrite($this->socket, $req);

        if($wait_response==1) {

            $response = $this->wait_response();
            if($action == 'Command' && empty($response['data']) && !empty($response['Output'])) {
                $response['data'] = $response['Output'];
                unset($response['Output']);
            }
            return $response;

        } else {
            return true;
        }
    }


    function wait_response($allow_timeout = false, $return_on_event = false) {
        $timeout = false;
        do {
            $type = NULL;
            $parameters = array();

            if(!is_resource($this->socket)) {
                $this->log("AMI Socket closed, returning false");
                return false;
            }

            if (feof($this->socket) || !$this->socket) {
                $this->log("Got EOF in wait_response() from socket waiting for response, returning false",10);
                return false;
            }
            $buffer = trim(fgets($this->socket, 4096));
            while($buffer != '') {
                $a = strpos($buffer, ':');
                if($a) {
                    if(!count($parameters)) {// ¿primera línea de una respuesta?
                        $type = strtolower(substr($buffer, 0, $a));
                        if(substr($buffer, $a + 2) == 'Follows') {
                            // Una respuesta 'follows' significa que sigue un campo de varias líneas.
                            $parameters['data'] = '';
                            $buff = fgets($this->socket, 4096);
                            while(substr($buff, 0, 6) != '--END ') {
                                $parameters['data'] .= $buff;
                                $buff = fgets($this->socket, 4096);
                            }
                        }
                    } elseif(count($parameters) == 2) {
                        if($parameters['Response'] == "Success" && isset($parameters['Message']) && $parameters['Message'] == 'Command output follows') {
                            // Una respuesta 'Command output follows' significa que sigue un campo de varias líneas.
                            $parameters['data'] = "Privilege: Command\n"; // se agrega para que Asterisk 16 se vea y funcione como las versiones anteriores a la 13
                            $parameters['data'] .= preg_replace("/^Output:\s*/","",$buffer)."\n";
                            $buff = fgets($this->socket, 4096);
                            while($buff !== "\r\n") {
                                $buff = preg_replace("/^Output:\s*/","",$buff);
                                $parameters['data'] .= trim($buff)."\n";
                                $buff = fgets($this->socket, 4096);
                            }
                            break;
                        }
                    }

                    // guarda el parámetro en $parameters
                    $parameters[substr($buffer, 0, $a)] = substr($buffer, $a + 2);
                }
                $buffer = trim(fgets($this->socket, 4096));
            }

            // procesa la respuesta
            switch($type) {
                case '': // se agotó el tiempo de espera
                $timeout = $allow_timeout;
                    break;
                case 'event':
                    $this->process_event($parameters);
                    break;
                case 'response':
                case 'message':
                    break;
                default:
                    $this->log('Unhandled response packet ('.$type.') from Manager: ' . print_r($parameters, true));
                    break;
            }
        //} while($type != 'response' && $type != 'message' && !$timeout);
        } while(($return_on_event && ($type != 'event' && $type != 'response' && $type != 'message' && !$timeout)) || (!$return_on_event && ($type != 'response' && $type != 'message' && !$timeout)));
        $this->log("returning from wait_response with with type: $type",10);
        $this->log('$parmaters: '.print_r($parameters,true),10);
        $this->log('$buffer: '.print_r($buffer,true),10);
        if (isset($buff)) {
            $this->log('$buff: '.print_r($buff,true),10);
        }
        return $parameters;
    }

    function connect($server=NULL, $username=NULL, $secret=NULL, $events='off', &$errors=NULL)
    {
        // usa la configuración si no se especifica
        if(is_null($server))   $server = $this->config['asmanager']['server'];
        if(is_null($username)) $username = $this->config['asmanager']['username'];
        if(is_null($secret))   $secret = $this->config['asmanager']['secret'];

        // obtiene el puerto del servidor si se especifica
        if(strpos($server, ':') !== false) {
            $c = explode(':', $server);
            $this->server = $c[0];
            $this->port = $c[1];
        } else {
            $this->server = $server;
            $this->port = $this->config['asmanager']['port'];
        }

        $errno = $errstr = NULL;
        $this->socket = @fsockopen($this->server, $this->port, $errno, $errstr);
        if(!$this->socket)
        {
            $this->log("Unable to connect to manager {$this->server}:{$this->port} ($errno): $errstr");
            $errors[]=array('status'=>'500','source'=>'Asterisk Manager','detail'=>"Unable to connect to manager {$this->server}:{$this->port} ($errno): $errstr");
            return false;
        }

        // lee el encabezado
        $str = fgets($this->socket);
        if($str == false) {
            // un problema.
            $this->log("Asterisk Manager header not received.");
            $errors[]=array('status'=>'500','source'=>'Asterisk Manager','detail'=>'Connection header not received');
            return false;
        }

        // Si es un Asterisk antiguo, no se recibe respuesta de UserEvents, así que hay que señalarlo de algún modo
        if(preg_match("/Asterisk Call Manager\/1.0/",$str)) {
            $this->waits_for_response = 0;
        }

        // inicio de sesión
        $res = $this->send_request('login', array('Username'=>$username, 'Secret'=>$secret, 'Events'=>$events));
        if($res['Response']=='Error') {
            $errors[]=array('status'=>'500','source'=>'Asterisk Manager','detail'=>$res['Message'],'verbose'=>"$server,$username,$secret");
            return false;
        }

        return true;
    }

    function disconnect() {
        $this->logoff();
        fclose($this->socket);
    }

    function Command($command) {
        return $this->send_request('Command', array('Command'=>$command));
    }

    function Events($eventmask) {
        return $this->send_request('Events', array('EventMask'=>$eventmask));
    }

    function ExtensionState($exten, $context, $actionid) {
        return $this->send_request('ExtensionState', array('Exten'=>$exten, 'Context'=>$context, 'ActionID'=>$actionid));
    }

    function GetVar($channel, $variable) {
        return $this->send_request('GetVar', array('Channel'=>$channel, 'Variable'=>$variable));
    }

    function Ping() {
        return $this->send_request('Ping');
    }

    function WaitEvent($timeout) {
        return $this->send_request('WaitEvent',array('Timeout'=>$timeout));
    }

    function Hangup($channel,$cause='') {
        return $this->send_request('Hangup', array('Channel'=>$channel,'Cause'=>$cause));
    }

    function IAXPeers() {
        return $this->send_request('IAXPeers');
    }

    function Logoff() {
        return $this->send_request('Logoff');
    }

    function Monitor($channel, $file) {
        return $this->send_request('Monitor', array('Channel'=>$channel, 'File'=>$file));
    }

    function UserEvent($event, $headers) {
        $eventheader['UserEvent']=$event;
        $finalheaders = array_merge($eventheader,$headers);
        return $this->send_request('UserEvent', $finalheaders, $this->waits_for_response);
    }

    function Queues() {
        return $this->send_request('Queues');
    }

    function QueueStatus($queue='') {
        if($queue<>'') {
            return $this->send_request('QueueStatus',array('Queue'=>$queue),1);
        } else {
            return $this->send_request('QueueStatus',array(),1);
        }
    }

    function Reload() {
        return $this->send_request('Reload');
    }

    function Originate($channel, $exten, $context, $priority, $timeout, $callerid, $variable, $account, $application, $data)
    {
        $parameters = array();
        if($channel) $parameters['Channel'] = $channel;
        if($exten) $parameters['Exten'] = $exten;
        if($context) $parameters['Context'] = $context;
        if($priority) $parameters['Priority'] = $priority;
        if($timeout) $parameters['Timeout'] = $timeout;
        if($callerid) $parameters['CallerID'] = $callerid;
        if($variable) $parameters['Variable'] = $variable;
        if($account) $parameters['Account'] = $account;
        if($application) $parameters['Application'] = $application;
        if($data) $parameters['Data'] = $data;
        return $this->send_request('Originate', $parameters);
    }

    function Status($channel='') {
        if($channel<>'') {
            return $this->send_request('Status', array('Channel'=>$channel));
        } else {
            return $this->send_request('Status');
        }
    }

    function QueueAdd($queue, $interface, $penalty, $paused, $membername, $stateinterface)
    {
        $parameters = array();
        if($queue) $parameters['Queue']                   = $queue;
        if($interface) $parameters['Interface']           = $interface;
        if($penalty) $parameters['Penalty']               = $penalty;
        if($paused) $parameters['Paused']                 = $paused;
        if($membername) $parameters['MemberName']         = $membername;
        if($stateinterface) $parameters['StateInterface'] = $stateinterface;
        $ret = $this->send_request('QueueAdd', $parameters);
        return $ret;
    }

    function QueueLog($options) {
        return $this->send_request('QueueLog', $options );
    }

    function QueueUnpause($queue, $interface)
    {
        $parameters = array();
        if($queue) $parameters['Queue']         = $queue;
        if($interface) $parameters['Interface'] = $interface;
        $parameters['Paused']       = 0;
        $ret = $this->send_request('QueuePause', $parameters);
        return $ret;
    }

    function QueuePause($queue, $interface)
    {
        $parameters = array();
        if($queue) $parameters['Queue']         = $queue;
        if($interface) $parameters['Interface'] = $interface;
        $parameters['Paused']       = 1;
        $ret = $this->send_request('QueuePause', $parameters);
        return $ret;
    }

    function QueueRemove($queue, $interface)
    {
        $parameters = array();
        if($queue) $parameters['Queue']         = $queue;
        if($interface) $parameters['Interface'] = $interface;
        $ret = $this->send_request('QueueRemove', $parameters);
        return $ret;
//        if($ret['Response']=='Success') { return true;  } else { return false; }
    }

    function DatabaseShow($family='') {
        $r = $this->command("database show $family");

        $data = explode("\n",$r["data"]);
        $db   = array();

        // Elimina la entrada inicial Privilege => Command que viene del encabezado
        //
        array_shift($data);
        foreach ($data as $line) {
            $temp = explode(":",$line,2);
            if (trim($temp[0]) != '' && count($temp) == 2) {
                $temp[1] = isset($temp[1])?$temp[1]:null;
                $db[ trim($temp[0]) ] = trim($temp[1]);
            }
        }
        return $db;
    }

    function DatabaseGet($family, $key) {
        $r = $this->command("database get ".str_replace(" ","/",$family)." ".str_replace(" ","/",$key));
        $data = strpos($r["data"],"Value:");
        if ($data !== false) {
            return trim(substr($r["data"],6+$data));
        } else {
            return false;
        }
    }

    function DatabasePut($family, $key, $value) {
        $command = "database put ".str_replace(" ","/",$family)." ".str_replace(" ","/",$key)." \"".$value."\"";
        $r = $this->command($command);
        if(preg_match("/Updated database successfully/",$r['data'])) { return true; } else { return false;  }
    }

    function DatabaseDel($family, $key) {
        $command = "database del ".str_replace(" ","/",$family)." ".str_replace(" ","/",$key);
        $r = $this->command($command);
        if(preg_match("/Database entry removed/",$r['data'])) { return true; } else { return false;  }
        return true;
    }

    function DatabaseDelTree($family) {
        $command = "database deltree ".str_replace(" ","/",$family);
        $r = $this->command($command);
        if(preg_match("/database entries removed/",$r['data'])) { return true; } else { return false;  }
        return true;
    }

    function log($message, $level=1) {
        if($this->debug==1) {
            error_log(date('r') . ' - ' . $message);
        }
    }

    /**
     * Agrega un manejador de eventos
     *
     * Los eventos conocidos incluyen ( http://www.voip-info.org/wiki-asterisk+manager+events )
     *   Link - Se dispara cuando dos canales de voz se enlazan y comienza el intercambio de datos de voz.
     *   Unlink - Se dispara cuando se interrumpe un enlace entre dos canales de voz, por ejemplo justo antes de terminar la llamada.
     *   Newexten -
     *   Hangup -
     *   Newchannel -
     *   Newstate -
     *   Reload - Se dispara cuando se ejecuta el comando de consola "RELOAD".
     *   Shutdown -
     *   ExtensionStatus -
     *   Rename -
     *   Newcallerid -
     *   Alarm -
     *   AlarmClear -
     *   Agentcallbacklogoff -
     *   Agentcallbacklogin -
     *   Agentlogoff -
     *   MeetmeJoin -
     *   MessageWaiting -
     *   join -
     *   leave -
     *   AgentCalled -
     *   ParkedCall -
     *   Cdr -
     *   ParkedCallsComplete -
     *   QueueParams -
     *   QueueMember -
     *   QueueStatusEnd -
     *   Status -
     *   StatusComplete -
     *   ZapShowChannels -
     *   ZapShowChannelsComplete -
     *
     * @param string $event tipo o * para el manejador predeterminado
     * @param string $callback función
     * @return boolean éxito
     */
    function add_event_handler($event, $callback) {
        $event = strtolower($event);
        if(isset($this->event_handlers[$event]))
        {
            $this->log("$event handler is already defined, not over-writing.");
            return false;
        }
        $this->event_handlers[$event] = $callback;
        return true;
    }

    /**
     * Procesa un evento
     *
     * @access private
     * @param array $parameters
     * @return mixed resultado del manejador de eventos o false si no se encontró ninguno
     */
    function process_event($parameters)
    {
        $ret = false;
        $e = strtolower($parameters['Event']);
        //$this->log("Got event.. $e");

        $handler = '';
        if(isset($this->event_handlers[$e])) $handler = $this->event_handlers[$e];
        elseif(isset($this->event_handlers['*'])) $handler = $this->event_handlers['*'];

        if(is_array($handler)) {
            if(method_exists($handler[0],$handler[1])) {
               //$this->log("Execute handler ".$handler[1]);
               $ret = call_user_func($handler, $e, $parameters, $this->server, $this->port);
            }
        } else {
            if(function_exists($handler)) {
                $this->log("Execute handler $handler");
                $ret = $handler($e, $parameters, $this->server, $this->port);
            }
        }

        return $ret;
    }

}
?>
