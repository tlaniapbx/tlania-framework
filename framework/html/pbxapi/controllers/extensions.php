<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modifications Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * Modified for Tlania: first modification 2026-11-19, last modification 2026-12-04.
 *
 * SPDX-FileCopyrightText: Copyright (c) 2019 Issabel Foundation
 * SPDX-FileCopyrightText: The Initial Developer of the Original Code is Issabel LLC
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/* vim: set expandtab tabstop=4 softtabstop=4 shiftwidth=4:
  +----------------------------------------------------------------------+
  | Issabel version 4.0                                                  |
  | http://www.issabel.org                                               |
  +----------------------------------------------------------------------+
  | Copyright (c) 2019 Issabel Foundation                                |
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
  $Id: extensions.php, Wed 01 Jun 2022 06:27:47 PM EDT, nicolas@issabel.com
*/

class extensions extends rest {
    protected $table           = "users";
    protected $id_field        = 'extension';
    protected $name_field      = 'name';
    protected $extension_field = 'extension';
    protected $list_fields     = array('extension','name','tech','dial','secret','context');
    protected $extension_limit = 500;
    protected $vmconf          = array();
    protected $context         = 'from-did-direct';
    protected $category        = 'Extensions';
    protected $provides_destinations = true;

    protected $used_extensions = array();
    protected $get_all         = 0;

    protected $field_map = array(
        'tech'                                  => 'tech',
        'sipname'                               => 'sip_alias',
        'astdb.ampusers.language'               => 'language',
        'emergency_cid'                         => 'callerid_override.emergency',
        'outboundcid'                           => 'callerid_override.outbound',
        'astdb.ampusers.cidnum'                 => 'callerid_override.internal',
        'voicemail'                             => 'voicemail.enabled',
        'voicemail.pin'                         => 'voicemail.pin',
        'voicemail.email'                       => 'voicemail.email',
        'voicemail.pager'                       => 'voicemail.pager_email',
        'voicemail.options.review'              => 'voicemail.options.review',
        'voicemail.options.attach'              => 'voicemail.options.email_attachment',
        'voicemail.options.saycid'              => 'voicemail.options.play_callerid',
        'voicemail.options.envelope'            => 'voicemail.options.play_envelope',
        'voicemail.options.delete'              => 'voicemail.options.delete',
        'noanswer_cid'                          => 'destination.callerid_prefix_no_answer',
        'busy_cid'                              => 'destination.callerid_prefix_busy',
        'chanunavail_cid'                       => 'destination.callerid_prefix_unavailable',
        'noanswer_dest'                         => 'destination.no_answer',
        'busy_dest'                             => 'destination.busy',
        'chanunavail_dest'                      => 'destination.unavailable',
        'astdb.ampusers.answermode'             => 'extension_options.internal_auto_answer',
        'parameters.callgroup'                  => 'device_options.call_group',
        'parameters.dtmfmode'                   => 'device_options.dtmf_mode',
        'astdb.cw'                              => 'extension_options.call_waiting',
        'parameters.qualifyfreq'                => 'device_options.qualify_frequency',
        'parameters.icesupport'                 => 'device_options.ice_support',
        'parameters.dtlsenable'                 => 'device_options.dtls_enable',
        'parameters.dtlssetup'                  => 'device_options.dtls_setup',
        'parameters.dtlsverify'                 => 'device_options.dtls_verify',
        'parameters.dtlscertfile'               => 'device_options.dtls_certificate_file',
        'parameters.dtlsprivatekey'             => 'device_options.dtls_private_key',
        'parameters.allow'                      => 'device_options.allow_codecs',
        'parameters.disallow'                   => 'device_options.disallow_codecs',
        'parameters.deny'                       => 'device_options.deny_acl',
        'parameters.permit'                     => 'device_options.permit_acl',
        'astdb.ampusers.queues/qnostate'        => 'extension_options.queue_state_detection',
        'parameters.sendrpid'                   => 'device_options.send_rpid',
        'parameters.trustrpid'                  => 'device_options.trust_rpid',
        'parameters.pickupgroup'                => 'device_options.pickup_group',
        'astdb.ampusers.dialopts'               => 'extension_options.dial_options',
        'astdb.ampusers.cfringtimer'            => 'extension_options.call_forward_ring_time',
        'ringtimer'                             => 'extension_options.ring_time',
        'astdb.ampusers.concurrency_limit'      => 'extension_options.outbound_concurrency_limit',
        'astdb.ampusers.screen'                 => 'extension_options.call_screening',
        'astdb.ampusers.pinless'                => 'extension_options.pinless_dialing',
        'astdb.ampusers.recording/in/external'  => 'recording.inbound_external',
        'astdb.ampusers.recording/in/internal'  => 'recording.inbound_internal',
        'astdb.ampusers.recording/out/external' => 'recording.outbound_external',
        'astdb.ampusers.recording/out/internal' => 'recording.outbound_internal',
        'astdb.ampusers.recording/ondemand'     => 'recording.ondemand',
        'astdb.ampusers.recording/priority'     => 'recording.priority',
        'parameters.accountcode'                => 'device_options.account_code',
        'parameters.parkinglot'                 => 'device_options.parking_lot',
        'parameters.max_contacts'               => 'device_options.max_contacts',
        'parameters.subscribe_context'          => 'device_options.subscribe_context',
        'parameters.allow_subscribe'            => 'device_options.allow_subscribe',
        'parameters.message_context'            => 'device_options.message_context',
        'parameters.allow_subscribe'            => 'device_options.allow_subscribe',
        'parameters.canreinvite'                => 'device_options.can_reinvite',
        'parameters.host'                       => 'device_options.host',
        'parameters.type'                       => 'device_options.type',
        'parameters.nat'                        => 'device_options.nat',
        'parameters.port'                       => 'device_options.port',
        'parameters.qualify'                    => 'device_options.qualify',
        'parameters.transport'                  => 'device_options.transport',
        'parameters.avpf'                       => 'device_options.avpf',
        'parameters.force_avp'                  => 'device_options.force_avp',
        'parameters.rtcp_mux'                   => 'device_options.rtcp_mux',
        'parameters.encryption'                 => 'device_options.encryption',
        'parameters.immediate'                  => 'device_options.immediate',
        'parameters.signalling'                 => 'device_options.signalling',
        'parameters.echocancel'                 => 'device_options.echo_cancel',
        'parameters.echocancelwhenbirdged'      => 'device_options.echo_cancel_when_bridged',
        'parameters.echotraining'               => 'device_options.echo_training',
        'parameters.busydetect'                 => 'device_options.busy_detect',
        'parameters.busycount'                  => 'device_options.busy_count',
        'parameters.callprogress'               => 'device_options.call_progress',
        'parameters.requirecalltoken'           => 'device_options.require_call_token',
        'parameters.transfer'                   => 'device_options.transfer',
        'astdb.ampusers.dictate/enabled'        => 'dictation.enabled',
        'astdb.ampusers.dictate/email'          => 'dictation.email',
        'astdb.ampusers.dictate/format'         => 'dictation.format',
        'parameters.strategy'                   => 'followme.strategy',
        'parameters.grptime'                    => 'followme.ring_time',
        'parameters.grppre'                     => 'followme.callerid_name_prefix',
        'parameters.grplist'                    => 'followme.extension_list',
        'parameters.annmsg_id'                  => 'followme.announcement_id',
        'parameters.postdest'                   => 'followme.destination_if_no_answer',
        'parameters.dring'                      => 'followme.alert_info',
        'parameters.remotealert_id'             => 'followme.remote_announce_id',
        'parameters.needsconf'                  => 'followme.confirm_calls',
        'parameters.toolate_id'                 => 'followme.toolate_announce_id',
        'parameters.pre_ring'                   => 'followme.initial_ring_time',
        'parameters.ringing'                    => 'followme.music_on_hold',
        'astdb.ampusers.followme/changecid'     => 'followme.change_external_callerid',
        'astdb.ampusers.followme/ddial'         => 'followme.enabled',
        'astdb.ampusers.followme/fixedcid'      => 'followme.fixed_callerid',
    );

    protected $validations = array(
        'tech'                                         => array('sip','pjsip','iax2','virtual','dahdi','custom'),
        'recording.inbound_internal'                   => array('dontcare','always','never'),
        'recording.inbound_external'                   => array('dontcare','always','never'),
        'recording.outbound_internal'                  => array('dontcare','always','never'),
        'recording.outbound_external'                  => array('dontcare','always','never'),
        'device_options.nat'                           => array('yes','no','never','route'),
        'device_options.transfer'                      => array('yes','no'),
        'device_options.avpf'                          => array('yes','no'),
        'device_options.force_avp'                     => array('yes','no'),
        'device_options.ice_support'                   => array('yes','no'),
        'device_options.dtls_enable'                   => array('yes','no'),
        'device_options.dtls_verify'                   => array('yes','no','fingerprint'),
        'device_options.dtls_setup'                    => array('actpass','active','passive'),
        'device_options.rtcp_mux'                      => array('yes','no'),
        'device_options.encryption'                    => array('yes','no'),
        'device_options.call_progress'                 => array('yes','no'),
        'device_options.busy_detect'                   => array('yes','no'),
        'device_options.busy_count'                    => 'checkDigit',
        'device_options.can_reinvite'                  => array('yes','no','nonat','update'),
        'device_options.require_call_token'            => array('yes','no','auto'),
        'device_options.dtmf_mode'                     => array('rfc2833','inband','auto','info','shortinfo'),
        'extension_options.pinless_dialing'            => array('','NOPASSWD'),
        'extension_options.call_waiting'               => array('','ENABLED'),
        'extension_options.outbound_concurrency_limit' => 'checkDigit',
        'device_options.send_rpid'                     => array('yes','no','pai'),
        'device_options.trust_rpid'                    => array('yes','no'),
        'callerid_override.emergency'                  => 'checkDigit',
        'callerid_override.outbound'                   => 'checkDigit',
        'callerid_override.internal'                   => 'checkDigit',
        'recording.priority'                           => 'checkDigit',
        'device_options.transport'                     => 'checkTransport',
        'device_options.max_contacts'                  => 'checkDigit',
        'device_options.allow_subscribe'               => array('yes','no'),
        'device_options.permit_acl'                    => 'checkAcl',
        'device_options.deny_acl'                      => 'checkAcl',
        'dictation.enabled'                            => array('enabled',''),
        'dictation.format'                             => array('ogg','gsm','wav'),
    );

    protected $transforms = array(
        'extension_options.pinless_dialing'       => 'transformPinless',
        'extension_options.call_waiting'          => 'transformCallWaiting',
        'extension_options.internal_auto_answer'  => 'transformAutoAnswer',
        'extension_options.queue_state_detection' => 'transformQueueState',
        'recording.ondemand'                      => 'transformOndemand',
        'voicemail.enabled'                       => 'transformVoicemail',
        'dictation.enabled'                       => 'transformDictation',
        'followme.confirm_calls'                  => 'checked',
        'parameters.grplist'                      => 'implode_array',
        'followme.enabled'                        => 'fenabled',
    );

    protected $presentationTransforms = array(
        'extension_options.pinless_dialing'       => 'presentationTransformPinless',
        'extension_options.call_waiting'          => 'presentationTransformCallWaiting',
        'extension_options.internal_auto_answer'  => 'presentationTransformAutoAnswer',
        'extension_options.queue_state_detection' => 'presentationTransformQueueState',
        'recording.ondemand'                      => 'presentationTransformOndemand',
        'voicemail.enabled'                       => 'presentationTransformVoicemail',
        'dictation.enabled'                       => 'presentationTransformDictation',
        'followme.extension_list'                 => 'explode_array',
        'followme.confirm_calls'                  => 'presentation_checked',
        'followme.enabled'                        => 'presentation_fenabled'
    );

    function __construct($f3, $ami_connect=0, $sql_mapper=1) {

        parent::__construct($f3,1,1); 

        if(is_readable('/var/www/db/extlimit')) {
            $this->extension_limit = intval(file_get_contents("/var/www/db/extlimit"));
        }

        // obtener la configuración de voicemail
        $this->vmconf = $this->getVoicemail();
    }

    public function get($f3, $from_child=0) {

        $db  = $f3->get('DB');
        $ami = $f3->get('AMI');

        $rows = array();

        // GET de un registro o de una colección

        // sip
        $query=  "SELECT a.extension,b.description AS name,b.tech,b.dial,c.data AS secret,d.data AS context,IFNULL(emergency_cid,'') AS emergency_cid,outboundcid,sipname,voicemail,";
        $query.= "noanswer_cid,busy_cid,chanunavail_cid,noanswer_dest,busy_dest,chanunavail_dest,ringtimer ";
        $query.= "FROM users a ";
        $query.= "LEFT JOIN devices b ON a.extension = b.id LEFT JOIN sip c ON a.extension=c.id LEFT JOIN sip d ON a.extension=d.id WHERE c.keyword='secret' AND d.keyword='context' {INDIVIDUAL} ";
        $query.= "UNION ";
        // iax
        $query.=  "SELECT a.extension,b.description AS name,b.tech,b.dial,c.data AS secret,d.data AS context,IFNULL(emergency_cid,'') AS emergency_cid,outboundcid,sipname,voicemail,";
        $query.= "noanswer_cid,busy_cid,chanunavail_cid,noanswer_dest,busy_dest,chanunavail_dest,ringtimer ";
        $query.= "FROM users a ";
        $query.= "LEFT JOIN devices b ON a.extension = b.id LEFT JOIN iax c ON a.extension=c.id LEFT JOIN iax d ON a.extension=d.id WHERE c.keyword='secret' AND d.keyword='context' {INDIVIDUAL}";
        $query.= "UNION ";
        // dahdi 
        $query.=  "SELECT a.extension,b.description AS name,b.tech,b.dial,'' AS secret,c.data AS context,IFNULL(emergency_cid,'') AS emergency_cid,outboundcid,sipname,voicemail,";
        $query.= "noanswer_cid,busy_cid,chanunavail_cid,noanswer_dest,busy_dest,chanunavail_dest,ringtimer ";
        $query.= "FROM users a ";
        $query.= "LEFT JOIN devices b ON a.extension = b.id LEFT JOIN dahdi c ON a.extension=c.id WHERE c.keyword='context' {INDIVIDUAL} ";
        $query.= "UNION ";
        // custom
        $query.=  "SELECT a.extension,b.description AS name,b.tech,b.dial,'' AS secret,'' AS context,IFNULL(emergency_cid,'') AS emergency_cid,outboundcid,sipname,voicemail,";
        $query.= "noanswer_cid,busy_cid,chanunavail_cid,noanswer_dest,busy_dest,chanunavail_dest,ringtimer ";
        $query.= "FROM users a ";
        $query.= "LEFT JOIN devices b ON a.extension = b.id WHERE tech='custom' {INDIVIDUAL} ";
        $query.= "UNION ";
        // virtual
        $query.=  "SELECT a.extension,b.description AS name,'virtual' AS tech,'' AS  dial,'' AS secret,'' AS context,IFNULL(emergency_cid,'') AS emergency_cid,outboundcid,sipname,voicemail,";
        $query.= "noanswer_cid,busy_cid,chanunavail_cid,noanswer_dest,busy_dest,chanunavail_dest,ringtimer ";
        $query.= "FROM users a ";
        $query.= "LEFT JOIN devices b ON a.extension = b.id WHERE tech is NULL {INDIVIDUAL} ";

        $query.= "ORDER BY 1";

        // comprobar si se especificaron campos
        parse_str($f3->QUERY, $qparams);
        if(isset($qparams['fields'])) { $extrafields = $qparams['fields']; } else { $extrafields=''; }

        $paramid = $f3->get('PARAMS.id');

        // GET de un registro o de una colección
        if($paramid=='' || $this->get_all==1) {
            // colección
            $query = preg_replace("/{INDIVIDUAL}/","",$query);
            $rows = $db->exec($query);
        } else {
            // registro individual
            $id    = $f3->get('PARAMS.id');
            $query = preg_replace("/{INDIVIDUAL}/","AND a.extension='$id'",$query);
            $rows = $db->exec($query);
            $extrafields='*'; // al seleccionar un registro se muestran siempre todos los campos disponibles
        }

        $result=array();
        foreach($rows as $idx=>$data) {

            $allextrafields = explode(',',$extrafields);

            $techtable = strtolower($data['tech']);
            if($techtable=='iax2') { $techtable='iax'; }
            if($techtable=='pjsip') { $techtable='sip'; }

            $final = array();

            // Follow Me
            $query = "SELECT * FROM findmefollow WHERE grpnum=?";
            $riws = $db->exec($query,array($data['extension']));
 
            foreach($riws as $ii=>$dd) { 
                foreach($dd as $k=>$v) {
                    if(array_key_exists('parameters.'.$k,$this->field_map)) {
                        $index = $this->field_map['parameters.'.$k];
                    } else {
                        $index = 'followme.'.$k;
                    }
                    $final[$index]=$v;
                }
            }
            ksort($final);
            if(count($riws)>0) {
                unset($final['followme.grpnum']);
            } else {
                $final['followme.enabled']='no';
                $final['followme.ring_time']='30';
                $final['followme.initial_ring_time']='0';
                $final['followme.extension_list']=$data['extension'];
            }

            if($techtable<>'custom' && $techtable<>'virtual') {  // las extensiones custom no tienen una tabla de la que obtener datos adicionales
                $query = "SELECT keyword,data FROM ".$techtable." WHERE id=:id AND keyword NOT IN ('secret','context','dial') ORDER BY flags";
                $rews = $db->exec($query,array(':id'=>$data['extension']));

                foreach($rews as $ii=>$dd) { 
                    if(array_key_exists('parameters.'.$dd['keyword'],$this->field_map)) {
                        $index = $this->field_map['parameters.'.$dd['keyword']];
                    } else {
                        $index = 'device_options.'.$dd['keyword'];
                    }
                    $final[$index]=$dd['data']; 
                }
            }

            $final['extension_options.pinless_dialing']='';  // si está deshabilitado no tiene entrada, así que se asume vacío
            $final['extension_options.call_waiting']='';  // si está deshabilitado no tiene entrada, así que se asume vacío
            $final['dictation.enabled']='no';

            $res = $ami->DatabaseShow('AMPUSER/'.$data['extension']);
            foreach($res as $key=>$val) {
                $partes = preg_split("/\//",$key);
                array_shift($partes);
                array_shift($partes);
                array_shift($partes);
                $astdbkey = implode("/",$partes);

                if($astdbkey=='outboundcid') { continue; } // esto ya está en la tabla users
                if($astdbkey=='device')      { continue; } // no se usa el modo user and device en la API
                if($astdbkey=='noanswer')    { continue; } // ¿ya no se usa? 

                if(array_key_exists('astdb.ampusers.'.$astdbkey, $this->field_map)) {
                    $reskey = $this->field_map['astdb.ampusers.'.$astdbkey];
                    $final[$reskey]=$val;
                } 
            }

            $res = $ami->DatabaseShow('CW/'.$data['extension']);
            foreach($res as $key=>$val) { 
                $final[$this->field_map['astdb.cw']]=$val; 
            }

            // configuración de voicemail

            // mapa de campos de la tabla users
            foreach($rows[$idx] as $key=>$val) {
                if(array_key_exists($key,$this->field_map)) {
                    unset($rows[$idx][$key]);
                    $rows[$idx][$this->field_map[$key]]=$val;
                }
            }

            // tiene voicemail habilitado: llenar los datos de voicemail
            if($rows[$idx]['voicemail.enabled']<>'novm') {
                $ext = $rows[$idx]['extension'];
                if(is_array($this->vmconf['default'][$ext])) {
                    $vmdata = $this->flatten($this->vmconf['default'][$ext]);
                    foreach($vmdata as $key=>$val) {
                        unset($vmdata[$key]);
                        if($key=='mailbox' || $key=='name') { continue; }
                        $vmkey = 'voicemail.'.$key;
                        $vmdata[$vmkey]=$val;
                        if(array_key_exists($vmkey,$this->field_map)) {
                            unset($vmdata[$vmkey]);
                            $vmdata[$this->field_map[$vmkey]]=$val;
                        }
                    }
                    $final = array_merge($final,$vmdata);
                }
            }

            $complete_array = array_merge($rows[$idx],$final); 

            $complete_array = $this->presentationTransformValues($f3,$complete_array);

            // aplicar el diccionario/mapa a los nombres de campo (unflatten)
            $complete_array = $this->unflatten($complete_array);
            /* 
            foreach($complete_array as $key=>$val) {
                $partes = explode(".",$key);
                if(count($partes)>1) {
                    unset($complete_array[$key]);
                    if(!isset($complete_array[$partes[0]])) { $complete_array[$partes[0]]=array(); }
                    $complete_array[$partes[0]][$partes[1]]=$val;
                }
            }*/

            $print_fields = array_merge($this->list_fields,$allextrafields);

            // quitar de los resultados de la colección los campos no solicitados
            if($f3->get('PARAMS.id')=='') {
               if($extrafields<>'*') {
                   // final contiene la tabla tech y las entradas de astdb; en una colección se filtran salvo que el campo se haya pedido
                   foreach($complete_array as $key=>$val) {
                       if(is_array($val)) {
                           foreach($val as $subkey=>$subval) {
                               if(!in_array($key.".".$subkey,$print_fields)) {
                                   unset($complete_array[$key][$subkey]);
                               } 
                           } 

                       } else {
                           if(!in_array($key,$print_fields)) {
                               unset($complete_array[$key]);
                           } 
                       }
                   }

                   if(!isset($complete_array['device_options'])) { $complete_array['device_options']=array(); }
                   if(count($complete_array['device_options'])==0) {
                       unset($complete_array['device_options']);
                   }
                   if(!isset($complete_array['extension_options'])) { $complete_array['extension_options']=array(); }
                   if (count($complete_array['extension_options'])==0) {
                       unset($complete_array['extension_options']);
                   }
                   if(!isset($complete_array['recording'])) { $complete_array['recording']=array(); }
                   if (count($complete_array['recording'])==0) {
                       unset($complete_array['recording']);
                   }
                   if(!isset($complete_array['callerid_override'])) { $complete_array['callerid_override']=array(); }
                   if (count($complete_array['callerid_override']) == 0) {
                       unset($complete_array['callerid_override']);
                   }
                   if(!isset($complete_array['destination'])) { $complete_array['destination']=array(); }
                   if (count($complete_array['destination']) == 0) {
                       unset($complete_array['destination']);
                   }
               }
            }

            $result[]=$complete_array;
        }

        if(is_array($from_child)) {
            $this->outputSuccess($result);
        } else {
            return $result;
        }

    }

    private function create_vmail($f3,$post) {

        $db = $f3->get('DB');

        // los datos enviados ya están aplanados: 
        // voicemail.email
        // voicemail.pin
        // etc

        // voicemail.enabled es opcional: sin él, el buzón se ajusta solo con los demás campos voicemail.*
        $enabled   = isset($post['voicemail.enabled'])?$post['voicemail.enabled']:'';
        $extension = $post['extension'];

        if($enabled=='novm' && $extension<>'') {
            unset($this->vmconf['default'][$extension]);
        } else {

            $query          = "SELECT name FROM users WHERE extension=:id";
            $rews           = $db->exec($query,array(':id'=>$extension));
            $name           = isset($rews[0]['name'])?$rews[0]['name']:$extension;

            $final = array();
            $field_map_reverse = array_flip($this->field_map);
            foreach($post as $key=>$val) {
                if($key=='voicemail.enabled') { continue; }
                if(preg_match("/^voicemail/",$key)) {
                    if(array_key_exists($key,$field_map_reverse)) {
                        $key = $field_map_reverse[$key];
                    }
                    $final[$key]=$val;
                }
            }
            $unflatdata = $this->unflatten($final);
            $vmdata     = isset($unflatdata['voicemail'])?$unflatdata['voicemail']:'';
            if(is_array($vmdata)) { 
                 $finaldata = $vmdata; 
                 $finaldata['mailbox']=$extension;
                 $finaldata['name']=$name;
                 $this->vmconf['default'][$extension]=$finaldata;
            } else { 
                 if($vmdata=='novm') { unset($this->vmconf['default'][$extension]); }; 
            }
        }
        $this->saveVoicemail($this->vmconf);
    }

    private function create_user($f3,$post,$method='INSERT') {

        $db  = $f3->get('DB');
        $ami = $f3->get('AMI');

        $EXTEN = ($method=='INSERT')?$post['extension']:$f3->get('PARAMS.id');
        $NAME  = isset($post['name'])?$post['name']:$EXTEN;

        if(!isset($post['voicemail.enabled'])) {
            $VOICEMAIL='novm';
        } else {
            $VOICEMAIL=$post['voicemail.enabled'];
            if($VOICEMAIL<>'novm' && $VOICEMAIL<>'default') {
                $VOICEMAIL='novm';
            }
        }

        $RINGTIME    = isset($post['extension_options.ring_time'])?$post['extension_options.ring_time']:0;
        $LANG        = isset($post['language'])?$post['language']:'';
        $CFRINGTIME  = isset($post['extension_options.call_forward_ring_time'])?$post['extension_options.call_forward_ring_time']:0;
        $CONCURRENCY = isset($post['extension_options.outbound_concurrency_limit'])?$post['extension_options.outbound_concurrency_limit']:0;
        $ANSWERMODE  = isset($post['extension_options.internal_auto_answer'])?$post['extension_options.internal_auto_answer']:'disabled';
        $OUTBOUNDCID = isset($post['callerid_override.outbound'])?$post['callerid_override.outbound']:'';
        $QSTATE      = isset($post['extension_options.queue_state_detection'])?$post['extension_options.queue_state_detection']:'usestate';
        $RECPRIO     = isset($post['recording.priority'])?$post['recording.priority']:0;
        $RECINEXT    = isset($post['recording.inbound_external'])?$post['recording.inbound_external']:'dontcare';
        $RECININT    = isset($post['recording.inbound_internal'])?$post['recording.inbound_internal']:'dontcare';
        $RECOUTEXT   = isset($post['recording.outbound_external'])?$post['recording.outbound_external']:'dontcare';
        $RECOUTINT   = isset($post['recording.outbound_internal'])?$post['recording.outbound_internal']:'dontcare';
        $CALLWAIT    = isset($post['extension_options.call_waiting'])?$post['extension_options.call_waiting']:'ENABLED';
        $PINLESS     = isset($post['extension_options.pinless_dialing'])?$post['extension_options.pinless_dialing']:'';
        $DICTATION   = isset($post['dictation.enabled'])?$post['dictation.enabled']:'';
        $DICTFMT     = isset($post['dictation.format'])?$post['dictation.format']:'';
        $DICTEMAIL   = isset($post['dictation.email'])?$post['dictation.email']:'';
        $FOLLOWME    = isset($post['followme.enabled'])?$post['followme.enabled']:'';

        /*
        if($VOICEMAIL<>'novm') {
            exec("rm -f /var/spool/asterisk/voicemail/device/".$EXTEN);
            exec("/bin/ln -s /var/spool/asterisk/voicemail/".$vmcontext."/".$user."/ /var/spool/asterisk/voicemail/device/".$id);
        }
        */

        $astdb_defaults = array(
            "AMPUSER/$EXTEN:answermode:$ANSWERMODE",
            "AMPUSER/$EXTEN:cfringtimer:$CFRINGTIME",
            "AMPUSER/$EXTEN:cidname:$NAME",
            "AMPUSER/$EXTEN:cidnum:$EXTEN",
            "AMPUSER/$EXTEN:concurrency_limit:$CONCURRENCY",
            "AMPUSER/$EXTEN:device:$EXTEN",
            "AMPUSER/$EXTEN:language:$LANG",
            "AMPUSER/$EXTEN:noanswer:''",
            "AMPUSER/$EXTEN:outboundcid:$OUTBOUNDCID",
            "AMPUSER/$EXTEN:password:''",
            "AMPUSER/$EXTEN:queues/qnostate:$QSTATE",
            "AMPUSER/$EXTEN:recording:''",
            "AMPUSER/$EXTEN:pinless:$PINLESS",
            "AMPUSER/$EXTEN:recording/in/external:$RECINEXT",
            "AMPUSER/$EXTEN:recording/in/internal:$RECININT",
            "AMPUSER/$EXTEN:recording/ondemand:disabled",
            "AMPUSER/$EXTEN:recording/out/external:$RECOUTEXT",
            "AMPUSER/$EXTEN:recording/out/internal:$RECOUTINT",
            "AMPUSER/$EXTEN:recording/priority:$RECPRIO",
            "AMPUSER/$EXTEN:dictate/enabled:$DICTATION",
            "AMPUSER/$EXTEN:dictate/email:$DICTEMAIL",
            "AMPUSER/$EXTEN:dictate/format:$DICTFMT",
            "AMPUSER/$EXTEN:ringtimer:$RINGTIME",
            "AMPUSER/$EXTEN:voicemail:$VOICEMAIL",
            "AMPUSER/$EXTEN:followme/changecid:default",
            "AMPUSER/$EXTEN:followme/ddial:DIRECT",
            "AMPUSER/$EXTEN:followme/fixedcid:",
            "AMPUSER/$EXTEN:followme/grpconf:DISABLED",
            "AMPUSER/$EXTEN:followme/grplist:$EXTEN",
            "AMPUSER/$EXTEN:followme/grptime:20",
            "AMPUSER/$EXTEN:followme/prering:0",
            "CW:$EXTEN:$CALLWAIT",
        );

        // mapa de pares familia/clave de astdb a parámetros de entrada aplanados
        $astdb_input_map = array(
            "AMPUSER/$EXTEN/outboundcid"              => 'callerid_override.outbound',
            "AMPUSER/$EXTEN/recording/in/external"    => 'recording.inbound_external',
            "AMPUSER/$EXTEN/recording/in/internal"    => 'recording.inbound_internal',
            "AMPUSER/$EXTEN/recording/out/external"   => 'recording.outbound_external',
            "AMPUSER/$EXTEN/recording/out/internal"   => 'recording.outbound_internal',
            "AMPUSER/$EXTEN/recording/priority"       => 'recording.priority',
            "AMPUSER/$EXTEN/recording/ondemand"       => 'recording.ondemand',
            "AMPUSER/$EXTEN/ringtimer"                => 'extension_options.ring_time',
            "AMPUSER/$EXTEN/answermode"               => 'extension_options.internal_auto_answer',
            "AMPUSER/$EXTEN/cfringtimer"              => 'extension_options.call_forward_ring_time',
            "AMPUSER/$EXTEN/cidname"                  => 'name',
            "AMPUSER/$EXTEN/voicemail"                => 'voicemail.enabled',
            "AMPUSER/$EXTEN/concurrency_limit"        => 'extension_options.outbound_concurrency_limit', 
            "AMPUSER/$EXTEN/dialopts"                 => 'extension_options.dial_options', 
            "AMPUSER/$EXTEN/language"                 => 'astdb.ampusers.language',
            "AMPUSER/$EXTEN/queues/qnostate"          => 'extension_options.queue_state_detection',
            "AMPUSER/$EXTEN/pinless"                  => 'extension_options.pinless_dialing',
            "CW/$EXTEN"                               => 'extension_options.call_waiting',
            "AMPUSER/$EXTEN/dictate/enabled"          => 'dictation.enabled',
            "AMPUSER/$EXTEN/dictate/email"            => 'dictation.email',
            "AMPUSER/$EXTEN/dictate/format"           => 'dictation.format',
            "AMPUSER/$EXTEN/followme/changecid"       => 'followme.change_external_callerid',
            "AMPUSER/$EXTEN/followme/ddial"           => 'followme.enabled',
            "AMPUSER/$EXTEN/followme/fixedcid"        => 'followme.fixed_callerid',
            "AMPUSER/$EXTEN/followme/grpconf"         => 'followme.confirm_calls',
            "AMPUSER/$EXTEN/followme/grplist"         => 'followme.extension_list',
            "AMPUSER/$EXTEN/followme/grptime"         => 'followme.ring_time',
            "AMPUSER/$EXTEN/followme/prering"         => 'followme.initial_ring_time',
        );

        if($method=='INSERT') {

            $field_map_reverse = array_flip($this->field_map);
            foreach($post as $key=>$val) {
                if(array_key_exists($key,$field_map_reverse)) {
                     unset($post[$key]);
                     $post[$field_map_reverse[$key]]=$val;
                }
            }

            $defaults = array('ringtimer'=>'0', 'noanswer'=>'', 'recording'=>'', 'outboundcid'=>'', 'sipname'=>'', 'noanswer_cid'=>'', 'busy_cid'=>'', 'chanunavail_cid'=>'', 'noanswer_dest'=>'', 'busy_dest'=>'','chanunavail_dest'=>'');
            foreach($defaults as $key=>$val) {
                if(!isset($post[$key])) { $post[$key]=$val; }
            }

            $db->exec('INSERT INTO users(extension, name, voicemail, ringtimer, password, noanswer, recording, outboundcid, sipname, noanswer_cid, busy_cid, chanunavail_cid, noanswer_dest, busy_dest, chanunavail_dest) '.
                      'VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', 
                      array( $EXTEN, $NAME, $VOICEMAIL, $post['ringtimer'], '', '', '', $post['outboundcid'], $post['sipname'], $post['noanswer_cid'],
                             $post['busy_cid'], $post['chanunavail_cid'], $post['noanswer_dest'], $post['busy_dest'], $post['chanunavail_dest']));

            foreach($astdb_defaults as &$valor) {
                list ($family,$key,$value) = preg_split("/:/",$valor,3);
                if($value=="''") { $value=''; }
                $ami->DatabasePut($family,$key,$value);
            }

        } else {
            // UPDATE: si se recibieron valores, actualizar ASTDB
            foreach($astdb_defaults as &$valor) {
                list ($family,$key,$value) = preg_split("/:/",$valor,3);
                $modkey = preg_replace("/\//","_",$key);
                if($value=="''") { $value=''; }
               
                $fk = $family."/".$key;
                if(array_key_exists($fk,$astdb_input_map)) {
                    if(isset($post[$astdb_input_map[$fk]])) {
                        $value = $post[$astdb_input_map[$fk]];
                        $ami->DatabaseDel($family,$key);
                        $ami->DatabasePut($family,$key,$value);
                    } 
                }
            }
        }

        if($DICTATION=='') {
            $ami->DatabaseDelTree('AMPUSER/'.$EXTEN.'/dictate');
        }

        // followme
        if($FOLLOWME=='' || $FOLLOWME=='EXTENSION') {
            $ami->DatabaseDelTree('AMPUSER/'.$EXTEN.'/followme');
            $db->exec("DELETE FROM findmefollow WHERE grpnum=?",array($EXTEN));
        } else {
            $ov=array();
            $ov['strategy']='ringall';
            $ov['grptime']=20;
            $ov['grplist']=$EXTEN;
            $ov['pre_ring']=0;
            $ov['remotealert_id']=0;
            $ov['annmsg_id']=0;
            $ov['toolate_id']=0;
            $ov['postdest']='ext-local,'.$EXTEN.',dest';
            $ov['grppre']='';
            $ov['dring']='';
            $ov['needsconf']='';
            $ov['ringing']='Ring';

            $row = $db->exec("SELECT * FROM findmefollow WHERE grpnum=?",array($EXTEN));
            if(count($row)>0) {
                foreach($row[0] as $k=>$v) {
                    $ov[$k]=$v;
                }
                $db->exec("DELETE FROM findmefollow WHERE grpnum=?",array($EXTEN));
            }

            $finalfields=array();
            $finalqry=array();
            $finalvalues=array();
            $finalfields[]='grpnum';
            $finalqry[]='?';
            $finalvalues[] = $EXTEN;
      
            foreach($this->field_map as $key=>$val) {
                if(preg_match("/^followme/",$val) && preg_match("/^parameters/",$key)) {
                    $dbfield = substr($key,11);
                    $inputkey = $val;
                    $finalfields[] = $dbfield;
                    $finalqry[]='?';
                    if(isset($post[$inputkey])) {
                        $finalvalues[] = $post[$inputkey];
                    } else if(isset($post[$key])) {
                        $finalvalues[] = $post[$key];
                    } else {
                        $finalvalues[] = $ov[$dbfield];
                    }
                }
            }
            $query = "INSERT INTO findmefollow (".implode(",",$finalfields).") VALUES (".implode(",",$finalqry).")";
            $db->exec($query,$finalvalues);
        }

    }

    private function create_param($f3, $input, $method='INSERT') {

        $db  = $f3->get('DB');
        $ami = $f3->get('AMI');
        $id  = $f3->get('PARAMS.id');

        $EXTEN   = $input['extension'];
        $NAME    = $input['name'];
        $TECH    = strtolower($input['tech']);
        $DIAL    = isset($input['dial'])?$input['dial']:strtoupper($TECH)."/$EXTEN";
        $CONTEXT = isset($input['context'])?$input['context']:'from-internal';
        $SECRET  = isset($input['secret'])?$input['secret']:$this->generateRandomString(32);
        $EMERGENCY = isset($input['callerid_override.emergency'])?$input['callerid_override.emergency']:'';

        $defaults = array();

        if($TECH=='sip') {

            $defaults = array(
                array("secret",          "$SECRET",          2),
                array("dtmfmode",        "rfc2833",          3),
                array("canreinvite",     "no",               4),
                array("context",         "$CONTEXT",         5),
                array("host",            "dynamic",          6),
                array("trustrpid",       "yes",              7),
                array("sendrpid",        "no",               8),
                array("type",            "friend",           9),
                array("nat",             "yes",             10),
                array("port",            "5060",            11),
                array("qualify",         "yes",             12),
                array("qualifyfreq",     "60",              13),
                array("transport",       "udp",             14),
                array("avpf",            "no",              15),
                array("icesupport",      "no",              16),
                array("force_avp",       "no",              17),
                array("dtlsenable",      "no",              18),
                array("dtlsverify",      "no",              19),
                array("dtlssetup",       "actpass",         20),
                array("encryption",      "no",              21),
                array("callgroup",       "",                22),
                array("pickupgroup",     "",                23),
                array("disallow",        "",                24),
                array("allow",           "",                25),
                array("dial",            "SIP/$EXTEN",      26),
                array("accountcode",     "",                27),
                array("parkinglot",      "default",         28),
                array("mailbox",         "$EXTEN@device",   29),
                array("deny",            "0.0.0.0/0.0.0.0", 30),
                array("permit",          "0.0.0.0/0.0.0.0", 31),
                array("account",         "$EXTEN",          32),
                array("callerid",        "device <$EXTEN>", 33),
                array("dtlscertfile",    "",                34),
                array("dtlsprivatekey",  "",                35)
            );


        } else if($TECH=='pjsip') {
            $defaults = array(
                array("secret",          "$SECRET",          2),
                array("dtmfmode",        "rfc2833",          3),
                array("context",         "$CONTEXT",         5),
                array("trustrpid",       "yes",              7),
                array("sendrpid",        "no",               8),
                array("nat",             "yes",              9),
                array("qualify_timeout", "3.0",             10),
                array("qualifyfreq",     "60",              13),
                array("transport",       "transport-udp",   14),
                array("avpf",            "no",              15),
                array("icesupport",      "no",              16),
                array("dtlsenable",      "no",              18),
                array("dtlsverify",      "no",              19),
                array("dtlssetup",       "actpass",         20),
                array("encryption",      "no",              21),
                array("callgroup",       "",                22),
                array("pickupgroup",     "",                23),
                array("disallow",        "",                24),
                array("allow",           "",                25),
                array("dial",            "PJSIP/$EXTEN",    26),
                array("accountcode",     "",                27),
                array("parkinglot",      "default",         28),
                array("mailbox",         "$EXTEN@device",   29),
                array("deny",            "0.0.0.0/0.0.0.0", 30),
                array("permit",          "0.0.0.0/0.0.0.0", 31),
                array("account",         "$EXTEN",          32),
                array("callerid",        "device <$EXTEN>", 33),
                array("dtlscertfile",    "",                34),
                array("dtlsprivatekey",  "",                35),
                array("max_contacts",    "1",               36),
                array("subscribe_context","",               37),
                array("message_context",  "",               38),
                array("allow_subscribe", "no",              39),
            );
 
        } else if($TECH=='iax2') {

            $defaults = array(
                array("secret",           $SECRET,                            2),
                array("transfer",         "yes",                              3),
                array("context",          "$CONTEXT",                         4),
                array("host",             "dynamic",                          5),
                array("type",             "friend",                           6),
                array("port",             "4569",                             7),
                array("qualify",          "yes",                              8),
                array("disallow",         "all",                              9),
                array("allow",            "ulaw",                             10),
                array("dial",             "IAX2/$EXTEN",                      11),
                array("accountcode",      "",                                 12),
                array("mailbox",          "$EXTEN@device",                    13),
                array("deny",             "0.0.0.0/0.0.0.0",                  14),
                array("permit",           "0.0.0.0/0.0.0.0",                  15),
                array("requirecalltoken", "yes",                              16),
                array("account",          "208",                              17),
                array("callerid",         "device <$EXTEN>",                  18),
                array("setvar",           "REALCALLERIDNUM=$EXTEN",           19)
            );

        } else if($TECH=='dahdi') {

            $defaults = array(
                array("channel",               "1",                  0),
                array("context",               "$CONTEXT",           0),
                array("immediate",             "no",                 0),
                array("signalling",            "fxo_ks",             0),
                array("echocancel",            "yes",                0),
                array("echocancelwhenbridged", "no",                 0),
                array("echotraining",          "800",                0),
                array("busydetect",            "no",                 0),
                array("busycount",             "7",                  0),
                array("callprogress",          "no",                 0),
                array("dial",                  "DAHDI/1",            0),
                array("accountcode",           "",                   0),
                array("callgroup",             "",                   0),
                array("pickupgroup",           "",                   0),
                array("mailbox",               "$EXTEN@device",      0),
                array("account",               "$EXTEN",             0),
                array("callerid",              "device <$EXTEN>",    0)
            );

        }

        if($TECH<>'virtual') {
            if($method=='INSERT') {
                $db->exec('INSERT INTO devices (id,tech,dial,devicetype,user,description,emergency_cid) VALUES (?,?,?,?,?,?,?)',
                    array(1=>$EXTEN, 2=>$TECH, 3=>$DIAL, 4=>'fixed', 5=>$EXTEN, 6=>$NAME, 7=>$EMERGENCY));
            } else {
                $db->exec('UPDATE devices SET tech=?,dial=?,devicetype=?,user=?,description=?,emergency_cid=? WHERE id=?',
                    array(1=>$TECH, 2=>$DIAL, 3=>'fixed', 4=>$EXTEN, 5=>$NAME, 6=>$EMERGENCY, 7=>$EXTEN ));
            }
        }

        $techtable = $TECH;
        if($techtable=='iax2') { $techtable='iax'; }
        if($techtable=='pjsip') { $techtable='sip'; }

        $current=array();
        if($method=='UPDATE' && $TECH<>'virtual' && $TECH<>'custom') {
            // al actualizar, leer los datos almacenados en la BD y sobrescribir solo los recibidos en la petición
            $rows = $db->exec("SELECT keyword,data FROM $techtable WHERE id=?",array(1=>$EXTEN));
            foreach($rows as $row) {
                $current[$row['keyword']]=$row['data'];
            }
        }

        if($TECH<>'virtual' && $TECH<>'custom') {
            $db->exec("DELETE FROM $techtable WHERE id=?", array($EXTEN));
        }

        foreach($defaults as &$valor) {

            if(isset($current[$valor[0]])) {
                // sobrescribir los valores por defecto con los datos actuales en una actualización
                $valor[1]=$current[$valor[0]];
            }

            if(array_key_exists('parameters.'.$valor[0],$this->field_map)) {
                $newkey = $this->field_map['parameters.'.$valor[0]];
            } else {
                $newkey = 'device_options.'.$valor[0];
            }

            if(isset($input[$newkey])) {
                // hay una entrada con el mismo nombre de campo: usarla en lugar del valor por defecto para los parámetros de techtable
                $valor[1]=$input[$newkey];
            } else {
                // secret y context se establecen en la configuración general, no en las opciones del dispositivo
                if($valor[0]=='secret' && isset($input['secret'])) {
                    $valor[1] = $input['secret'];
                } elseif($valor[0]=='context' && isset($input['context'])) {
                    $valor[1] = $input['context'];
                }
            }

            if($TECH<>'virtual' && $TECH<>'custom') {
                $db->exec("INSERT INTO $techtable (id,keyword,data,flags) VALUES (?,?,?,?)", array($EXTEN,$valor[0],$valor[1],$valor[2]));
            }
        }

        if($TECH<>'virtual') {
            if($method=='INSERT') {
                $amidb =  array(
                    "DEVICE/$EXTEN:default_user:$EXTEN",
                    "DEVICE/$EXTEN:dial:".strtoupper($TECH)."/$EXTEN",
                    "DEVICE/$EXTEN:type:fixed",
                    "DEVICE/$EXTEN:user:$EXTEN"
                );
                foreach($amidb as &$valor) {
                    list ($family,$key,$value) = preg_split("/:/",$valor);
                    $ami->DatabasePut($family,$key,$value);
                }
            } else {
                if($TECH=='custom') {
                    $ami->DatabaseDel("DEVICE/$EXTEN","dial");
                    $ami->DatabasePut("DEVICE/$EXTEN","dial",$DIAL);
                }
            }
        }
    }

    public function put($f3,$from_child) {

        $errors = array();
        $db = $f3->get('DB');

        // Se espera JSON; si no es válido, fallar
        $dat = $f3->get('BODY');
        $input = json_decode($dat,true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $error = json_last_error();
            $errors[]=array('status'=>'400','detail'=>'Could not decode JSON','code'=>$error);
            $this->dieWithErrors($errors);
        }

        // convertir los nombres de campo mapeados a los nombres reales de campo
        $field_map_reverse = array_flip($this->field_map);
        foreach($input as $key=>$val) {
            if(array_key_exists($key,$field_map_reverse)) {
                unset($input[$key]);
                $input[$field_map_reverse[$key]]=$val;
            } 
        }

        // PUT *requiere* que se indique el id del recurso, ya que se usa para actualizar o insertar con el id especificado
        if($f3->get('PARAMS.id')=='') {
            $errors[]=array('status'=>'405','detail'=>'Unable to update. Missing record id');
            $this->dieWithErrors($errors);
        }

        // Se usa la tabla users para el seguimiento, mediante el Database Mapper
        $EXTEN = $f3->get('PARAMS.id');
        $this->data->load(array($this->id_field.'=?',$EXTEN));

        if ($this->data->dry()) {

            // No hay usuario con esa extensión/id: es un INSERT, el número de extensión es el de la URL

            if(!isset($input['tech'])) {
                $input['tech']='sip';
            }

            $TECH = strtolower($input['tech']);

            $this->dieExtensionDuplicate($f3,$f3->get('PARAMS.id'));

            // Nombre por defecto si no se envió en los datos
            if(!isset($input['name'])) {
                $input['name'] = 'Extension';
            }

            $input['extension'] = $f3->get('PARAMS.id');

            // validar
            $input = $this->transformValues($f3,$input);
            $input = $this->validateValues($f3,$input);

            // Eliminar cualquier entrada huérfana en las tablas devices y sip
            if($TECH<>'virtual') {
                $db->exec("DELETE FROM devices WHERE id = ?", array(1=>$EXTEN));
            }

            $techtable = $TECH;
            if($techtable=='iax2') { $techtable='iax'; }
            if($techtable=='pjsip') { $techtable='sip'; }

            if($techtable<>'virtual' && $techtable<>'custom') {
                $db->exec("DELETE FROM $techtable WHERE id = ?", array(1=>$EXTEN));
            }

            // aplanar
            /*
            foreach($input as $key=>$val) {
                if(is_array($val)) {
                    foreach($val as $kkey=>$vval) {
                        $input[$key.".".$kkey]=$vval;
                    }
                    unset($input[$key]);
                }
            }
            */
            $input = $this->flatten($input);

            // Crear las entradas correspondientes en la BD y en ASTDB
            $this->create_param ($f3, $input, 'INSERT');
            $this->create_user  ($f3, $input, 'INSERT');
            $this->create_vmail ($f3, $input);

            // volver a los nombres reales de campo
            $field_map_reverse = array_flip($this->field_map);
            foreach($input as $key=>$val) {
                if(array_key_exists($key,$field_map_reverse)) {
                    unset($input[$key]);
                    $input[$field_map_reverse[$key]]=$val;
                 }
            }

            $this->applyChanges($input);

            // Devolver la nueva entidad en la cabecera Location
            $loc    = $f3->get('REALM');
            header("Location: $loc", true, 201);
            die();

        } else {

            // Usuario existente con esa extensión/id: es un UPDATE

            // Llenar la variable con los valores existentes de la entrada de la tabla users
            // y sobrescribir los valores almacenados con los recibidos
            $this->data->copyTo('currentvalues');

            $posted_dial='';
            if(isset($input['dial'])) {
                $posted_dial=$input['dial'];
            }

            foreach($f3->get('currentvalues') as $key=>$val) {
                $input[$key] = isset($input[$key])?$input[$key]:$f3->get('currentvalues')[$key];
            }

            $input['extension'] = $f3->get('PARAMS.id');

            $query          = "SELECT tech,dial,emergency_cid FROM devices WHERE id=:id";
            $rews           = $db->exec($query,array(':id'=>$input['extension']));
            // sin fila en devices la extensión es virtual (o quedó sin dispositivo): no se crea uno
            $device         = isset($rews[0])?$rews[0]:array('tech'=>'virtual','dial'=>'','emergency_cid'=>'');
            $input['tech']  = $device['tech']; // no se puede modificar tech en una actualización
            $input['dial']  = $device['dial'];
            if($input['tech']=='custom') {
                $input['dial']=($posted_dial<>'')?$posted_dial:$device['dial'];
            }

            // aplanar
            $input = $this->flatten($input);

            // conservar el CID de emergencia guardado si no se envió
            if(!isset($input['callerid_override.emergency'])) {
                $input['callerid_override.emergency'] = (string)$device['emergency_cid'];
            }

            //validar
            $input = $this->transformValues($f3,$input);
            $input = $this->validateValues($f3,$input);

            $this->create_param ($f3, $input, 'UPDATE');
            $this->create_user  ($f3, $input, 'UPDATE');
            $this->create_vmail ($f3, $input);

            // volver a los nombres reales de campo
            $field_map_reverse = array_flip($this->field_map);
            foreach($input as $key=>$val) {
                if(array_key_exists($key,$field_map_reverse)) {
                    $input[$field_map_reverse[$key]]=$val;
                 }
            }

            $f3->set('INPUT',$input);
            try {
                $this->data->copyFrom('INPUT');
                $this->data->update();
                $this->applyChanges($input);
            } catch(\PDOException $e) {
                $msg  = $e->getMessage();
                $code = $e->getCode();
                $errors[]=array('status'=>'400','detail'=>$msg,'code'=>$code);
                $this->dieWithErrors($errors);
            }
        }
    }

    public function post($f3, $from_child=0) {

        // La tabla users es la que lleva el control de las extensiones; si hay una entrada de usuario se asume que la extensión ya existe
        // en las tablas relacionadas devices y sip

        $errors = array();
        $db = $f3->get('DB');

        // Se espera JSON; si no es válido, fallar
        $input = json_decode($f3->get('BODY'),true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $error = json_last_error();
            $errors[]=array('status'=>'400','detail'=>'Could not decode JSON','code'=>$error);
            $this->dieWithErrors($errors);
        }

        // Si el POST trae un ID, fallar: se creará un nuevo recurso con el siguiente id disponible
        if($f3->get('PARAMS.id')!='') {
            $errors[]=array('status'=>'400','detail'=>'We refuse to insert a record if a resource id is passed. For update use the PUT method instead.');
            $this->dieWithErrors($errors);
        }

        if(!isset($input['tech'])) {
            $input['tech']='sip';
        }

        $input['tech']=strtolower($input['tech']);

        if(!in_array($input['tech'],$this->validations['tech'])) { 
            // usar sip por defecto en lugar de devolver el error 422
            $input['tech']='sip'; 
        }

        $TECH = strtolower($input['tech']);

        if(isset($input['extension'])) {
            $EXTEN = $input['extension'];
        } else {
            // Obtener el siguiente número de extensión de la tabla users, incluyendo los huecos
            $query = "SELECT cast(extension AS unsigned)+1 AS extension FROM users mo WHERE NOT EXISTS ";
            $query.= "(SELECT NULL FROM users mi  WHERE  cast(mi.extension AS unsigned) = CAST(mo.extension AS unsigned)+ 1) ";
            $query.= "ORDER BY CAST(extension AS unsigned) LIMIT 1";
            $rows  = $db->exec($query);
            $EXTEN = isset($rows[0]['extension'])?$rows[0]['extension']:'';
            if($EXTEN=='') { $EXTEN=$this->initial_exten_n; }
            $input['extension'] = $EXTEN;
        }

        // Comprobar que el número de extensión sea válido y no tenga colisiones
        $this->dieExtensionDuplicate($f3,$EXTEN);

        // Nombre por defecto si no se envió en los datos
        if(!isset($input['name'])) {
            $input['name'] = 'Extension';
        }

        // Eliminar cualquier entrada huérfana en las tablas devices y sip
        if($TECH<>'virtual') {
            $db->exec("DELETE FROM devices WHERE id = ?", array(1=>$EXTEN));
        }

        $techtable = $TECH;
        if($techtable=='iax2') { $techtable='iax'; }
        if($techtable=='pjsip') { $techtable='sip'; }

        if($techtable<>'virtual' && $techtable<>'custom') {
            $db->exec("DELETE FROM $techtable WHERE id = ?", array(1=>$EXTEN));
        }

        // aplanar
        $input = $this->flatten($input);
        /*
        foreach($input as $key=>$val) {
            if(is_array($val)) {
                foreach($val as $kkey=>$vval) {
                    $input[$key.".".$kkey]=$vval;
                }
                unset($input[$key]);
            }
        }*/


        // validar
        $input = $this->transformValues($f3,$input);
        $input = $this->validateValues($f3,$input);

        // Crear las entradas correspondientes en la BD y en ASTDB
        $this->create_param ($f3, $input, 'INSERT');
        $this->create_user  ($f3, $input, 'INSERT');
        $this->create_vmail ($f3, $input);

        // volver a los nombres reales de campo
        $field_map_reverse = array_flip($this->field_map);
        foreach($input as $key=>$val) {
            if(array_key_exists($key,$field_map_reverse)) {
                unset($input[$key]);
                $input[$field_map_reverse[$key]]=$val;
             }
        }

        $this->applyChanges($input);

        // Devolver la nueva entidad en la cabecera Location
        $loc    = $f3->get('REALM');
        header("Location: $loc/".$EXTEN, true, 201);
        die();

    }

    public function delete($f3, $from_child) {

        $errors = array();
        $db = $f3->get('DB');;
        $ami = $f3->get('AMI');;

        // Como la tabla users de TlaniaPBX no tiene clave primaria, hay que sobrescribir
        // el método DELETE de la clase rest y pasar la condición como filtro

        if($f3->get('PARAMS.id')=='') {
            $errors[]=array('status'=>'405','detail'=>'Cannot delete if no ID is supplied');
            $this->dieWithErrors($errors);
        }

        /*
        $input = json_decode($f3->get('BODY'),true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $error = json_last_error();
            $errors[]=array('status'=>'400','detail'=>'Could not decode JSON','code'=>$error);
            $this->dieWithErrors($errors);
        }
        */

        $allids = explode(",",$f3->get('PARAMS.id'));

        $rewrite_voicemail=0;
        foreach($allids as $oneid) {

            $this->data->load(array($this->id_field.'=?',$oneid));

            $query = "SELECT tech FROM devices WHERE id=:id";
            $rews  = $db->exec($query,array(':id'=>$oneid));
            $tech  = isset($rews[0]['tech'])?$rews[0]['tech']:'';
            if($tech=="pjsip") { $tech="sip"; }

            if ($this->data->dry()) {
                $errors[]=array('status'=>'404','detail'=>'Could not find a record to delete');
                $this->dieWithErrors($errors);
            }

            // Eliminar de la tabla users mediante el SQL Mapper
            try {
                $this->data->erase($this->id_field."=".$oneid);
            } catch(\PDOException $e) {
                $msg  = $e->getMessage();
                $code = $e->getCode();
                $errors[]=array('status'=>'500','detail'=>$msg, 'code'=>$code);
                $this->dieWithErrors($errors);
            }

            // Eliminar de la tabla tech mediante SQL
            if($tech<>'custom' && $tech<>'') {   // las extensiones virtual no tienen entrada en devices, por lo que tech está vacío; las custom tampoco tienen tabla de dispositivos
                try {
                    $db->exec("DELETE FROM $tech WHERE id=?",array(1=>$oneid));
                } catch(\PDOException $e) {
                    $msg  = $e->getMessage();
                    $code = $e->getCode();
                    $errors[]=array('status'=>'500','detail'=>$msg, 'code'=>$code);
                    $this->dieWithErrors($errors);
                }
            }

            // Eliminar de la tabla devices mediante SQL
            if($tech<>'') {
                try {
                    $db->exec("DELETE FROM devices WHERE id=?",array(1=>$oneid));
                } catch(\PDOException $e) {
                    $msg  = $e->getMessage();
                    $code = $e->getCode();
                    $errors[]=array('status'=>'500','detail'=>$msg, 'code'=>$code);
                    $this->dieWithErrors($errors);
                }
            }

            // Eliminar todas las entradas relevantes de ASTDB
            $ami->DatabaseDelTree('AMPUSER/'.$oneid);
            $ami->DatabaseDelTree('CALLTRACE/'.$oneid);
            $ami->DatabaseDelTree('CW/'.$oneid);
            $ami->DatabaseDelTree('DEVICE/'.$oneid);

            // Eliminar voicemail
            if(isset($this->vmconf['default'][$oneid])) {
                unset($this->vmconf['default'][$oneid]);
                $rewrite_voicemail=1;
            }
        }

        if($rewrite_voicemail==1) {
            $this->saveVoicemail($this->vmconf);
        }

        $this->applyChanges(array());
    }

    public function search($f3,$from_child) {

        $db  = $f3->get('DB');;
        $ami = $f3->get('AMI');;

        if($f3->get('PARAMS.term')=='') {
            $errors[]=array('status'=>'405','detail'=>'Search term not provided');
            $this->dieWithErrors($errors);
        }

        // sip
        $query=  "SELECT a.extension,b.description AS name,b.tech,b.dial,c.data AS secret,d.data AS context,IFNULL(emergency_cid,'') AS emergency_cid,outboundcid,sipname,";
        $query.= "noanswer_cid,busy_cid,chanunavail_cid,noanswer_dest,busy_dest,chanunavail_dest FROM users a ";
        $query.= "LEFT JOIN devices b ON a.extension = b.id LEFT JOIN sip c ON a.extension=c.id LEFT JOIN sip d ON a.extension=d.id WHERE c.keyword='secret' AND d.keyword='context' AND (b.description LIKE ? AND a.extension REGEXP ?) ";
        $query.= "UNION ";
        // iax
        $query.=  "SELECT a.extension,b.description AS name,b.tech,b.dial,c.data AS secret,d.data AS context,IFNULL(emergency_cid,'') AS emergency_cid,outboundcid,sipname,";
        $query.= "noanswer_cid,busy_cid,chanunavail_cid,noanswer_dest,busy_dest,chanunavail_dest FROM users a ";
        $query.= "LEFT JOIN devices b ON a.extension = b.id LEFT JOIN iax c ON a.extension=c.id LEFT JOIN iax d ON a.extension=d.id WHERE c.keyword='secret' AND d.keyword='context' AND (b.description LIKE ? AND a.extension REGEXP ?) ";
        $query.= "UNION ";
        // dahdi 
        $query.=  "SELECT a.extension,b.description AS name,b.tech,b.dial,'' AS secret,c.data AS context,IFNULL(emergency_cid,'') AS emergency_cid,outboundcid,sipname,";
        $query.= "noanswer_cid,busy_cid,chanunavail_cid,noanswer_dest,busy_dest,chanunavail_dest FROM users a ";
        $query.= "LEFT JOIN devices b ON a.extension = b.id LEFT JOIN dahdi c ON a.extension=c.id WHERE c.keyword='context' AND (b.description LIKE ? AND a.extension REGEXP ?) ";
        $query.= "UNION ";
        // custom
        $query.=  "SELECT a.extension,b.description AS name,b.tech,b.dial,'' AS secret,'' AS context,IFNULL(emergency_cid,'') AS emergency_cid,outboundcid,sipname,";
        $query.= "noanswer_cid,busy_cid,chanunavail_cid,noanswer_dest,busy_dest,chanunavail_dest FROM users a ";
        $query.= "LEFT JOIN devices b ON a.extension = b.id WHERE tech='custom' AND (b.description LIKE ? AND a.extension REGEXP ?) ";
        $query.= "UNION ";
        // virtual
        $query.=  "SELECT a.extension,b.description AS name,'virtual' AS tech,'' AS  dial,'' AS secret,'' AS context,IFNULL(emergency_cid,'') AS emergency_cid,outboundcid,sipname,";
        $query.= "noanswer_cid,busy_cid,chanunavail_cid,noanswer_dest,busy_dest,chanunavail_dest FROM users a ";
        $query.= "LEFT JOIN devices b ON a.extension = b.id WHERE tech is NULL AND (b.description LIKE ? AND a.extension REGEXP ?) ";

        $query.= "ORDER BY 1";

        $search = strtolower($f3->get('PARAMS.term'));
        
        if(preg_match('/^[0-9xzn\.\^]*$/',$search)) {
            $letters = str_split($search);
            $searchfinal='';
            foreach($letters as $char) {
                $add = $char;
                if($char == 'x') {
                    $add='[0-9]';
                } else if($char == 'z') {
                    $add='[1-9]';
                } else if($char == 'n') {
                    $add='[2-9]';
                } else if($char == '.') {
                    $add='.*';
                }
                $searchfinal.=$add;
            }     
            $rows  = $db->exec($query,array( "%%", $searchfinal, "%%", $searchfinal, "%%", $searchfinal,  "%%", $searchfinal,  "%%", $searchfinal));
        } else {
            $rows  = $db->exec($query,array( "%$search%", '.', "%$search%", '.', "%$search%", '.',  "%$search%", '.',  "%$search%", '.'));
        }


        // comprobar si se especificaron campos
        parse_str($f3->QUERY, $qparams);
        if(isset($qparams['fields'])) { $extrafields = $qparams['fields']; } else { $extrafields=''; }

        $result = array();

        foreach($rows as $idx=>$data) {

            $allextrafields = explode(',',$extrafields);

            $tech = $data['tech'];
            if($tech=='iax2') { $tech='iax'; }

            $final = array();

            if($tech<>'custom' && $tech<>'virtual') {  // las extensiones custom no tienen una tabla de la que obtener datos adicionales
                $query = "SELECT keyword,data FROM ".$tech." WHERE id=:id AND keyword NOT IN ('secret','context','dial') ORDER BY flags";
                $rews = $db->exec($query,array(':id'=>$data['extension']));

                foreach($rews as $ii=>$dd) { 
                    if(array_key_exists('parameters.'.$dd['keyword'],$this->field_map)) {
                        $index = $this->field_map['parameters.'.$dd['keyword']];
                    } else {
                        $index = 'device_options.'.$dd['keyword'];
                    }
                    $final[$index]=$dd['data']; 
                }
            }

            $final['extension_options.pinless_dialing']='';  // si está deshabilitado no tiene entrada, así que se asume vacío
            $final['extension_options.call_waiting']='';  // si está deshabilitado no tiene entrada, así que se asume vacío

            $res = $ami->DatabaseShow('AMPUSER/'.$data['extension']);
            foreach($res as $key=>$val) {
                $partes = preg_split("/\//",$key);
                array_shift($partes);
                array_shift($partes);
                array_shift($partes);
                $astdbkey = implode("/",$partes);
                if($astdbkey=='outboundcid') { continue; } // esto ya está en la tabla users
                if($astdbkey=='device')      { continue; } // no se usa el modo user and device en la API
                if($astdbkey=='noanswer')    { continue; } // ¿ya no se usa? 

                if(array_key_exists('astdb.ampusers.'.$astdbkey, $this->field_map)) {
                    $reskey = $this->field_map['astdb.ampusers.'.$astdbkey];
                    $final[$reskey]=$val;
                } 
            }

            $res = $ami->DatabaseShow('CW/'.$data['extension']);
            foreach($res as $key=>$val) { 
                $final[$this->field_map['astdb.cw']]=$val; 
            }

            // mapa de campos de la tabla users
            foreach($rows[$idx] as $key=>$val) {
                if(array_key_exists($key,$this->field_map)) {
                    unset($rows[$idx][$key]);
                    $rows[$idx][$this->field_map[$key]]=$val;
                }
            }

            $complete_array = array_merge($rows[$idx],$final); 

            $complete_array = $this->presentationTransformValues($f3,$complete_array);

            // aplicar el diccionario/mapa a los nombres de campo (unflatten)
            $complete_array = $this->unflatten($complete_array);
            /*
            foreach($complete_array as $key=>$val) {
                $partes = explode(".",$key);
                if(count($partes)>1) {
                    unset($complete_array[$key]);
                    if(!isset($complete_array[$partes[0]])) { $complete_array[$partes[0]]=array(); }
                    $complete_array[$partes[0]][$partes[1]]=$val;
                }
            }*/

            $print_fields = array_merge($this->list_fields,$allextrafields);

            // quitar de los resultados de la colección los campos no solicitados
            if($extrafields<>'*') {
                // final contiene la tabla tech y las entradas de astdb; en una colección se filtran salvo que el campo se haya pedido
                foreach($complete_array as $key=>$val) {
                    if(is_array($val)) {
                        foreach($val as $subkey=>$subval) {
                            if(!in_array($key.".".$subkey,$print_fields)) {
                                unset($complete_array[$key][$subkey]);
                            } 
                        } 

                    } else {
                        if(!in_array($key,$print_fields)) {
                            unset($complete_array[$key]);
                        } 
                    }
                }
                if(count($complete_array['device_options'])==0) {
                    unset($complete_array['device_options']);
                }
                if(count($complete_array['extension_options'])==0) {
                    unset($complete_array['extension_options']);
                }
                if(count($complete_array['recording'])==0) {
                    unset($complete_array['recording']);
                }
                if(count($complete_array['callerid_override'])==0) {
                    unset($complete_array['callerid_override']);
                }
                if(count($complete_array['destination'])==0) {
                    unset($complete_array['destination']);
                }
            }

            $result[]=$complete_array;
        }

        $this->outputSuccess($result);

    }

    private function generateRandomString($length = 10) {
        // Se usa para generar la contraseña si no se envía al insertar extensiones

        $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $charactersLength = strlen($characters);
        $randomString = '';
        for ($i = 0; $i < $length; $i++) {
            $randomString .= $characters[rand(0, $charactersLength - 1)];
        }
        return $randomString;
    }

    // funciones de transformación 
    protected function presentationTransformPinless($data) {
        if($data=='NOPASSWD') { return 'yes'; } else { return 'no'; }
    }
    protected function transformPinless($data) {
        if($data=='yes') { return 'NOPASSWD'; } else { return ''; }
    }

    protected function presentationTransformCallWaiting($data) {
        if($data=='ENABLED') { return 'yes'; } else { return 'no'; }
    }
    protected function transformCallWaiting($data) {
        if($data=='yes') { return 'ENABLED'; } else { return ''; }
    }

    protected function presentationTransformAutoAnswer($data) {
        if($data=='intercom') { return 'yes'; } else { return 'no'; }
    }
    protected function transformAutoAnswer($data) {
        if($data=='yes') { return 'intercom'; } else { return 'disabled'; }
    }

    protected function presentationTransformQueueState($data) {
        if($data=='usestate') { return 'yes'; } else { return 'no'; }
    }
    protected function transformQueueState($data) {
        if($data=='yes') { return 'usestate'; } else { return 'ignorestate'; }
    }

    protected function presentationTransformOndemand($data) {
        if($data=='enabled') { return 'yes'; } else { return 'no'; }
    }
    protected function transformOndemand($data) {
        if($data=='yes') { return 'enabled'; } else { return 'disabled'; }
    }

    protected function presentationTransformVoicemail($data) {
        if($data=='novm') { return 'no'; } else { return 'yes'; }
    }
    protected function transformVoicemail($data) {
        if($data=='yes') { return 'default'; } else { return 'novm'; }
    }

    protected function presentationTransformDictation($data) {
        if($data=='enabled') { return 'yes'; } else { return 'no'; }
    }
    protected function transformDictation($data) {
        if($data=='yes') { return 'enabled'; } else { return ''; }
    }

    // funciones de validación
    protected function checkDigit($data,$field,&$errors) {
        if(!preg_match("/^([0-9]*)$/",$data)) {
            $errors[]=array('status'=>'422','source'=>$field,'detail'=>'Only digits allowed');
        }
        return $data;
    }

    protected function checkTransport($data,$field,&$errors,$row) {
        $valid_transports = array('wss','ws','udp','tcp','tls');
        if(isset($row['tech'])) {
            if(strtolower($row['tech'])=='pjsip') {
                $valid_transports = array('transport-udp','transport-tcp','transport-tls','transport-ws','transport-wss');
            }
        }
        $input_transports = explode(',',$data);
        $result = array_filter($input_transports, function($v) use ($valid_transports) { if(in_array($v,$valid_transports)) { return false; } else { return true; }});
        if(count($result)>0) {
            $errors[]=array('status'=>'422','source'=>$field,'detail'=>'Allowed transports: '.implode(',',$valid_transports));
        }
        return $data;
    }

    protected function checkAcl($data,$field,&$errors) {
        $items = preg_split("/&/",$data);
        foreach($items as $dita) {
            $parts = preg_split("/\//",$dita,2);
            $ok=1;
            foreach($parts as $element) {
                if(!preg_match('/^((25[0-5]|2[0-4][0-9]|[01]?[0-9][0-9]?)\.){3}(25[0-5]|2[0-4][0-9]|[01]?[0-9][0-9]?)$/',$element,$matches)) {
                    $ok=0;
                }
            }
            if($ok==0) {
                $errors[]=array('status'=>'422','source'=>$field,'detail'=>'Not a valid IP address or Mask');
            }
        }
        return $data;
    }

    /* Lee voicemail.conf (y los archivos incluidos) de forma recursiva. Esta función es llamada por getVoicemailConf() */
    protected function parseVoicemailconf($filename, &$vmconf, &$section) {
        if (is_null($vmconf)) {
            $vmconf = array();
        }
        if (is_null($section)) {
            $section = "general";
        }
    
        if (file_exists($filename)) {
            $fd = fopen($filename, "r");
            while ($line = fgets($fd, 1024)) {
                if (preg_match("/^\s*(\d+)\s*=>\s*([0-9A-D\*#]*),(.*),(.*),(.*),(.*)\s*([;#].*)?/i",$line,$matches)) {
                    // "mailbox=>password,name,email,pager,options"
                    // esta es una línea de voicemail    
                    $vmconf[$section][ $matches[1] ] = array("mailbox"=>$matches[1],
                            "pin"=>$matches[2],
                            "name"=>$matches[3],
                            "email"=>$matches[4],
                            "pager"=>$matches[5],
                            "options"=>array(),
                            );
    
                    // procesar las opciones
                    //output($matches);
                    foreach (explode("|",$matches[6]) as $opt) {
                        $temp = explode("=",$opt);
                        //output($temp);
                        if (isset($temp[1])) {
                            list($key,$value) = $temp;
                            $vmconf[$section][ $matches[1] ]["options"][$key] = $value;
                        }
                    }
                } else if (preg_match('/^(?:\s*)#include(?:\s+)["\']{0,1}([^"\']*)["\']{0,1}(\s*[;#].*)?$/',$line,$matches)) {
                    // incluir otro archivo
    
                    if ($matches[1][0] == "/") {
                        // ruta absoluta
                        $filename = trim($matches[1]);
                    } else {
                        // ruta relativa
                        $filename =  dirname($filename)."/".trim($matches[1]);
                    }
    
                $this->parseVoicemailconf($filename, $vmconf, $section);
    
            } else if (preg_match("/^\s*\[(.+)\]/",$line,$matches)) {
                // nombre de sección
                $section = strtolower($matches[1]);
            } else if (preg_match("/^\s*([a-zA-Z0-9-_]+)\s*=\s*(.*?)\s*([;#].*)?$/",$line,$matches)) {
                // name = value
                // línea de opción
                $vmconf[$section][ $matches[1] ] = $matches[2];
            }
            }
            fclose($fd);
        }
    }

    /** Escribe el archivo voicemail.conf
     * Es llamada por saveVoicemail()
     * Es importante hacer una copia de $vmconf antes de pasarla. Como esta función es recursiva, tiene que
     * pasarse por referencia. Al mismo tiempo, elimina las entradas a medida que las escribe en el archivo, así que si no hay
     * una copia, al terminar $vmconf estará vacía.
     */
    protected function writeVoicemailconf($filename, &$vmconf, &$section, $iteration = 0) {

        if ($iteration == 0) {
            $section = null;
        }
    
        $output = array();
    
        // si el archivo no existe, copiarlo desde la plantilla.
        if (!file_exists($filename)) {
            if (!copy( "/etc/asterisk/voicemail.conf.template", $filename )){
                return;
            }
        } 
    
        $fd = fopen($filename, "r");
        while ($line = fgets($fd, 1024)) {
            if (preg_match("/^(\s*)(\d+)(\s*)=>(\s*)(\d*),(.*),(.*),(.*),(.*)(\s*[;#].*)?$/",$line,$matches)) {
                // "mailbox=>password,name,email,pager,options"
                // esta es una línea de voicemail
    
                // asegurar que haya algo como comentario
                if (!isset($matches[10])) {
                    $matches[10] = "";
                }
    
                // $matches[1], [3] y [4] sirven para conservar la indentación/espacios; se vuelven a agregar
    
                if (isset($vmconf[$section][ $matches[2] ])) {    
                    // este está cargado
                    // volver a llenar desde nuestra versión
                    $temp = & $vmconf[$section][ $matches[2] ];
    
                    $options = array();
                    foreach ($temp["options"] as $key=>$value) {
                        $options[] = $key."=".$value;
                    }
    
                    $output[] = $matches[1].$temp["mailbox"].$matches[3]."=>".$matches[4].$temp["pin"].",".$temp["name"].",".$temp["email"].",".$temp["pager"].",". implode("|",$options).$matches[10];
    
                    // quitar este de $vmconf
                    unset($vmconf[$section][ $matches[2] ]);
                } else {
                    // no conocemos este buzón, por lo que debe eliminarse
                    // (y con suerte no recién agregado, ya que se ejecutó read_voiceamilconf)
    
                    // no hacer nada
                }
    
            } else if (preg_match('/^(\s*)#include(\s+)["\']{0,1}([^"\']*)["\']{0,1}(\s*[;#].*)?$/',$line,$matches)) {
                // incluir otro archivo
    
                // asegurar que haya algo como comentario
                if (!isset($matches[4])) {
                    $matches[4] = "";
                }
    
                if ($matches[3][0] == "/") {
                    // ruta absoluta
                    $include_filename = trim($matches[3]);
                } else {
                    // ruta relativa
                    $include_filename =  dirname($filename)."/".trim($matches[3]);
                }
    
                $output[] = trim($matches[0]);
                $this->writeVoicemailconf($include_filename, $vmconf, $section, $iteration+1);
    
    
            } else if (preg_match("/^(\s*)\[(.+)\](\s*[;#].*)?$/",$line,$matches)) {
                // nombre de sección
    
                // asegurar que haya algo como comentario
                if (!isset($matches[3])) {
                    $matches[3] = "";
                }
    
                // comprobar si es la primera ejecución (la sección es null)
                if ($section !== null) {
                    // hay que agregar aquí las entradas nuevas, antes de que cambie la sección
                    if (isset($vmconf[$section])){  //necesario; de lo contrario hay un error al quitar los últimos elementos de esta sección; probablemente habría que eliminar automáticamente la sección/contexto de voicemail.conf
                        foreach ($vmconf[$section] as $key=>$value) {
                            if (is_array($value)) {
                                // línea de buzón
        
                                $temp = & $vmconf[$section][ $key ];
        
                                $options = array();
                                foreach ($temp["options"] as $key1=>$value) {
                                    $options[] = $key1."=".$value;
                                }
        
                                $output[] = $temp["mailbox"]." => ".$temp["pin"].",".$temp["name"].",".$temp["email"].",".$temp["pager"].",". implode("|",$options);
        
                                // quitar este de $vmconf
                                unset($vmconf[$section][ $key ]);
        
                            } else {
                                // línea de opción
        
                                $output[] = $key."=".$vmconf[$section][ $key ];
        
                                // quitar este de $vmconf
                                unset($vmconf[$section][ $key ]);
                            }
                        }
                    } 
                }
    
                $section = strtolower($matches[2]);
                $output[] = $matches[1]."[".$section."]".$matches[3];
                $existing_sections[] = $section; //recordar que esta sección existe
    
            } else if (preg_match("/^(\s*)([a-zA-Z0-9-_]+)(\s*)=(\s*)(.*?)(\s*[;#].*)?$/",$line,$matches)) {
                // name = value
                // línea de opción
    
                // asegurar que haya algo como comentario
                if (!isset($matches[6])) {
                    $matches[6] = "";
                }
    
                if (isset($vmconf[$section][ $matches[2] ])) {
                    $output[] = $matches[1].$matches[2].$matches[3]."=".$matches[4].$vmconf[$section][ $matches[2] ].$matches[6];
    
                    // quitar este de $vmconf
                    unset($vmconf[$section][ $matches[2] ]);
                } 
                // de lo contrario fue eliminado, así que no se escribe
    
            } else {
                // otra línea desconocida: probablemente un comentario o espacios en blanco
    
                $output[] = str_replace(array("\n","\r"),"",$line); // str_replace para no duplicar los espacios
            }
        }
    
        if (($iteration == 0) && (is_array($vmconf))) {
            // hay que agregar aquí las entradas nuevas, ya que es el final del archivo
            foreach (array_keys($vmconf) as $section) {
                if (!in_array($section,$existing_sections))  // Si es una sección nueva, escribir la etiqueta del contexto
                    $output[] = "[".$section."]";
                foreach ($vmconf[$section] as $key=>$value) {
                    if (is_array($value)) {
                        // línea de buzón
    
                        $temp = & $vmconf[$section][ $key ];
    
                        $options = array();
                        foreach ($temp["options"] as $key=>$value) {
                            $options[] = $key."=".$value;
                        }
    
                        $output[] = $temp["mailbox"]." => ".$temp["pin"].",".$temp["name"].",".$temp["email"].",".$temp["pager"].",". implode("|",$options);
    
                        // quitar este de $vmconf
                        unset($vmconf[$section][ $key ]);
    
                    } else {
                        // línea de opción
    
                        $output[] = $key."=".$vmconf[$section][ $key ];
    
                        // quitar este de $vmconf
                        unset($vmconf[$section][$key ]);
                    }
                }
            }
        }
    
        fclose($fd);
    
        if ($fd = fopen($filename, "w")) {
            fwrite($fd, implode("\n",$output)."\n");
            fclose($fd);
        }
    }
    
    protected function checkCorrectVoicemailconf() {
        // La instalación de Asterisk puede escribir un voicemail.conf con datos de ejemplo; se quiere reemplazar por 
        // el archivo tlaniaPBX.template
    
        $vmtemplate = "/etc/asterisk/voicemail.conf.template";
        $vmfile     = "/etc/asterisk/voicemail.conf";
    
        if(is_file($vmfile) && is_file($vmtemplate)) {
            exec("grep vm_email $vmfile", $output, $return);
            if($return==1) {
                unlink($vmfile);
                copy($vmtemplate,$vmfile);
            }
        }
    }
    
    protected function getVoicemail() {
    
        $vmconf  = null;
        $section = null;
    
        $this->checkCorrectVoicemailconf();
    
        $this->parseVoicemailconf("/etc/asterisk//voicemail.conf", $vmconf, $section);
    
        return $vmconf;
    }

    protected function saveVoicemail($vmconf) {
        $this->writeVoicemailconf("/etc/asterisk/voicemail.conf", $vmconf, $section);
    }

    protected function implode_array($data) {
        $return = implode("-",$data);
        return $return;
    }

    protected function explode_array($data) {
        $return = explode("-",$data);
        return $return;
    }

    protected function checked($data) {
        if($data==1 || $data=="1" || $data==strtolower("on") || $data==strtolower("yes")) { return 'CHECKED'; } else { return 'off'; }
    }

    protected function presentation_checked($data) {
        if($data=='CHECKED') { return 'yes'; } else { return 'no'; }
    }

    protected function fenabled($data) {
        if($data==1 || $data=="1" || $data==strtolower("on") || $data==strtolower("yes")) { return 'DIRECT'; } else { return 'EXTENSION'; }
    }

    protected function presentation_fenabled($data) {
        if($data=='DIRECT') { return 'yes'; } else { return 'no'; }
    }



}
?>
