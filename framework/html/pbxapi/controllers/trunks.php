<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modifications Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * Modified for Tlania: first modification 2026-11-14, last modification 2026-12-04.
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
  $Id: trunks.php, Tue 04 Sep 2018 09:54:59 AM EDT, nicolas@issabel.com
*/

class trunks extends rest {
    protected $table      = "trunks";
    protected $id_field   = 'trunkid';
    protected $name_field = 'name';
    protected $list_fields = array('tech','channelid');
    protected $extension_field = '';

    protected $provides_destinations = true;
    protected $context               = 'ext-trunk';
    protected $category              = 'Trunks';

    protected $field_map = array(
        'tech'               => 'technology',
        'channelid'          => 'channel_name',
        'usercontext'        => 'user_context',
        'maxchans'           => 'maximum_channels',
        'outcid'             => 'outbound_callerid',
        'keepcid'            => 'callerid_options',
        'dialoutprefix'      => 'dialout_prefix',
        'continue'           => 'continue_if_busy'
    );

    protected $defaults = array(
        'technology' => 'sip',
        'callerid_options' => 'off',
        'user_context' => 'notneeded'
    );

    protected $transforms = array(
        'continue_if_busy'    => 'yesno',
        'disabled'            => 'yesno',
    );

    protected $presentationTransforms = array(
        'continue_if_busy'    => 'presentation_yesno',
        'disabled'            => 'presentation_yesno',
    );

    function __construct($f3, $ami_connect=0, $sql_mapper=1) {
        parent::__construct($f3,1,1);
    }

    public function get($f3, $from_child=0) {

        $db = $f3->get('DB');
        $ami = $f3->get('AMI');

        $original_results = parent::get($f3,1);

        // obtener las opciones de marcado del trunk desde ASTDB
        $res = $ami->DatabaseShow('TRUNK');
        $astdb = array();
        foreach($res as $key=>$val) {
            $partes = preg_split("/\//",$key);
            $astdb[$partes[3]][$partes[2]]=$val;
        }

        foreach($original_results as $idx=>$data) {
            // obtener los detalles del trunk sip
            $trunkid = $data['id'];
            if(isset($astdb['dialopts'][$trunkid])) {
                $original_results[$idx]['dial_options']=$astdb['dialopts'][$trunkid];
            }

            //obtener los patrones de marcado
            $query = "SELECT match_pattern_prefix,match_pattern_pass,prepend_digits,seq FROM trunk_dialpatterns WHERE trunkid=?";
            $rows = $db->exec($query,array($trunkid));
            foreach($rows as $idx2=>$datapattern) {
                foreach($datapattern as $key=>$val) {
                    $finalkey = isset($this->field_map[$key])?$this->field_map[$key]:$key;
                    unset($rows[$idx2][$key]);
                    $rows[$idx2][$finalkey]=$val;
                }
                unset($rows[$idx2]['trunkid']);
            }
            $original_results[$idx]['patterns']=count($rows)>0?$rows:array();

            if($data['technology']=='sip' || $data['technology']=='iax') {
                $peer = array();
                $user = array();
                $register = '';
                $query = "SELECT * FROM ".$data['technology']." WHERE id LIKE 'tr%-$trunkid'";
                $detrows = $this->db->exec($query);
                foreach($detrows as $row) {
                    if(preg_match("/^tr-peer/",$row['id'])) {
                        $peer[$row['keyword']]=$row['data'];
                    } else if (preg_match("/^tr-user/",$row['id'])) {
                        $user[$row['keyword']]=$row['data'];
                    } else if (preg_match("/^tr-reg/",$row['id'])) {
                        $register = $row['data'];
                    }
                }
                unset($peer['account']);
                unset($user['account']);
                $original_results[$idx]['peer']=$peer;
                $original_results[$idx]['user']=$user;
                if($register<>'') { $original_results[$idx]['register']=$register; } else { $original_results[$idx]['register']=""; }
            }

        }

        if(is_array($from_child)) {
            $this->outputSuccess($original_results);
        } else {
            return $original_results;
        }

    }

    public function post($f3, $from_child=0) {

        $db = $f3->get('DB');
        $ami = $f3->get('AMI');

        $input = $this->parseInputData($f3);

        $this->check_required_fields($f3,$input);

        // la tabla trunks carece de clave primaria auto incremental y trunkid no tiene valor por defecto
        // (MariaDB en modo estricto rechaza el INSERT): se asigna antes de insertar, como hace la GUI
        $this->defaults['trunkid'] = $this->next_trunkid();

        // el id puede ser el de una troncal borrada: se quitan sus filas sip/iax que hayan quedado, para
        // que la troncal nueva no herede un registro o usuario del proveedor anterior
        foreach(array('sip','iax') as $tech) {
            foreach(array('tr-user-','tr-peer-','tr-reg-') as $prefix) {
                $db->exec("DELETE FROM ".$tech." WHERE id = ?",array($prefix.$this->defaults['trunkid']));
            }
        }

        $trunkid = parent::post($f3,1);

        if(isset($input['patterns']) && is_array($input['patterns'])) {
            if(count($input['patterns'])>0) {
                $this->insert_patterns($f3,$input,$trunkid);
            }
        }

        $this->insert_user_peer($f3,$input,$trunkid);

        $amidb = array();

        if(isset($input['dial_options'])) {
            $amidb[] = "TRUNK/$trunkid:dialopts:{$input['dial_options']}";
        }

        foreach($amidb as &$valor) {
            list ($family,$key,$value) = preg_split("/:/",$valor,3);
            $ami->DatabaseDel($family,$key);
            $ami->DatabasePut($family,$key,$value);
        }

        $this->applyChanges($input);

        $loc = $f3->get('REALM');
        header("Location: $loc/".$trunkid, true, 201);
        die();
    }

    public function put($f3,$from_child) {

        $db = $f3->get('DB');
        $ami = $f3->get('AMI');

        parent::put($f3,1);

        $input = $this->parseInputData($f3);

        $this->check_required_fields($f3,$input);

        $trunkid = $f3->get('PARAMS.id');

        if(isset($input['patterns']) && is_array($input['patterns'])) {
            if(count($input['patterns'])>0) {
                $this->insert_patterns($f3,$input,$trunkid);
            }
        }

        $this->insert_user_peer($f3,$input,$trunkid);

        $amidb = array();

        if(isset($input['dial_options'])) {
            $amidb[] = "TRUNK/$trunkid:dialopts:{$input['dial_options']}";
        }

        foreach($amidb as &$valor) {
            list ($family,$key,$value) = preg_split("/:/",$valor,3);
            $ami->DatabaseDel($family,$key);
            $ami->DatabasePut($family,$key,$value);
        }

        $this->applyChanges($input);
    }

    public function delete($f3,$from_child) {

        $errors = array();
        $db = $f3->get('DB');
        $ami = $f3->get('AMI');

        $allids = $f3->get('PARAMS.id');

        $arrids  = preg_split("/,/",$allids);

        // la tecnología se lee antes de borrar la troncal: después ya no existe y sus filas sip/iax quedaban
        $techs = array();
        foreach($arrids as $trunkid) {
            $rows = $this->db->exec("SELECT tech FROM trunks WHERE trunkid=?",array($trunkid));
            $techs[$trunkid] = isset($rows[0]['tech']) ? $rows[0]['tech'] : '';
        }

        parent::delete($f3,1);
        $cuantos = count($arrids);

        $repl    = str_repeat('?,',$cuantos);
        $repl    = substr($repl,0,-1);

        $query = "DELETE FROM trunk_dialpatterns WHERE trunkid IN ($repl)";

        try {
            $db->exec($query,$arrids);
        } catch(\PDOException $e) {
            $msg  = $e->getMessage();
            $code = $e->getCode();
            $errors[]=array('status'=>'500','detail'=>$msg, 'code'=>$code);
            $this->dieWithErrors($errors);
        }

        foreach($arrids as $trunkid) {

            $tech = $techs[$trunkid];
            if($tech=='sip' || $tech=='iax') {
                $db->exec("DELETE FROM ".$tech." WHERE id = ?",array("tr-user-$trunkid"));
                $db->exec("DELETE FROM ".$tech." WHERE id = ?",array("tr-peer-$trunkid"));
                $db->exec("DELETE FROM ".$tech." WHERE id = ?",array("tr-reg-$trunkid"));
            }
            $ami->DatabaseDel("TRUNK/$trunkid", 'dialopts');
        }

        $this->applyChanges(array());

    }

    public function getDestinations($f3) {
        $ret = array();
        if($this->provides_destinations == true) {
            $res = $this->get($f3,1);
            $entity = ($this->category<>'')?$this->category:get_class($this);
            foreach($res as $key=>$val) {
                $ext = ($this->extension_field<>'')?$val['extension']:$val['id'];
                $ret[$entity][]=array('name'=>$val['name'].' ('.$val['technology'].')', 'destination'=>$this->context.','.$ext.',1');
            }
        }
        return $ret;
    }


    private function insert_user_peer($f3,$input,$trunkid) {

        $db = $f3->get('DB');

        if(!isset($input['technology'])) {
             $rows = $this->db->exec("SELECT tech FROM trunks WHERE trunkid=?",array($trunkid));
             $input['technology']=isset($rows[0]['tech'])?$rows[0]['tech']:'';
        }

        if($input['technology']<>'sip' && $input['technology']<>'iax') { return; }

        if(isset($input['user'])) {
            $tid = "tr-user-".intval($trunkid);
            $pid = $input['channel_name'];
            $db->exec("DELETE FROM ".$input['technology']." WHERE id=?",array($tid)); 
            // flags no tiene valor por defecto (MariaDB en modo estricto): orden de la línea, como la GUI
            $seq = 1;
            $db->exec("INSERT INTO ".$input['technology']." (id,keyword,data,flags) VALUES (?,?,?,?)",array($tid,'account',$pid,$seq));
            foreach($input['user'] as $key=>$val) {
                if($key=='account') continue;
                $query = "INSERT INTO ".$input['technology']." (id,keyword,data,flags) VALUES (?,?,?,?)";
                $db->exec($query,array($tid,$key,$val,++$seq));
            }
        } 

        if(isset($input['peer'])) {
            $tid = "tr-peer-".intval($trunkid);
            $pid = $input['channel_name'];
            $db->exec("DELETE FROM ".$input['technology']." WHERE id=?",array($tid));
            // flags no tiene valor por defecto (MariaDB en modo estricto): orden de la línea, como la GUI
            $seq = 1;
            $db->exec("INSERT INTO ".$input['technology']." (id,keyword,data,flags) VALUES (?,?,?,?)",array($tid,'account',$pid,$seq));
            foreach($input['peer'] as $key=>$val) {
                if($key=='account') continue;
                $query = "INSERT INTO ".$input['technology']." (id,keyword,data,flags) VALUES (?,?,?,?)";
                $db->exec($query,array($tid,$key,$val,++$seq));
            }
        }

        if(isset($input['register'])) {
            $tid = "tr-reg-".intval($trunkid);
            $db->exec("DELETE FROM ".$input['technology']." WHERE id=?",array($tid));
            if($input['register']<>'') {
                $db->exec("INSERT INTO ".$input['technology']." (id,keyword,data,flags) VALUES (?,?,?,?)",array($tid,'register',$input['register'],0));
            }
        }
     
    }

    // siguiente trunkid libre: el primer hueco a partir de 1, igual que core_trunks_add() de la GUI
    private function next_trunkid() {
        $rows = $this->db->exec("SELECT trunkid FROM trunks ORDER BY trunkid");
        $used = array();
        foreach($rows as $row) {
            if(intval($row['trunkid'])>0) { $used[] = intval($row['trunkid']); }
        }
        sort($used);
        $trunkid = 1;
        foreach($used as $id) {
            if($id != $trunkid) {
                break;
            }
            $trunkid++;
        }
        return $trunkid;
    }

    private function insert_patterns($f3,$input,$trunkid) {

        $db = $f3->get('DB');

        $defaults = array ( 
           'match_pattern_prefix' => '',
           'match_pattern_pass' => '',
           'prepend_digits' => '',
           'seq' =>  -1
        );

        $query = "DELETE FROM trunk_dialpatterns WHERE trunkid=?";
        $db->exec($query,array($trunkid));

        $cnt=1;
        foreach($input['patterns'] as $idx=>$data) {

            $fields = array();
            $vals   = array();
            $marks  = array();

            $fields[] = 'trunkid';
            $vals[]   = $trunkid;
            $marks[]  = '?';
            foreach($defaults as $key=>$val) {
                $final_key = isset($this->field_map[$key])?$this->field_map[$key]:$key;
                $final_val = isset($data[$final_key])?$data[$final_key]:$val;

                if($key=='seq') { $final_val=$cnt; } 
                $fields[] = $key;
                $marks[]  = '?';
                $vals[]   = $final_val;

            }
            $query = "INSERT INTO trunk_dialpatterns (`".implode("`,`",$fields)."`) VALUES (".implode(",",$marks).")"; 
            $db->exec($query,$vals);
            $cnt++;
        }
    }

    private function check_required_fields($f3,$input) {

        $errors = array();
        $db = $f3->get('DB');

        if(!isset($input['channel_name'])) {
            $errors[]=array('status'=>'422','source'=>'channel_name','detail'=>'Required field missing');
        }

        if(isset($input['patterns']) && !is_array($input['patterns'])) {
            $errors[]=array('status'=>'422','source'=>'patterns','detail'=>'Must be a list of patterns');
        }

        // rechazar patrones que no sean numéricos
        if(isset($input['patterns']) && is_array($input['patterns'])) {
            if(count($input['patterns'])>0) {
                $fields = array('prepend_digits');
                foreach($input['patterns'] as $idx=>$element) {
                    foreach($fields as $field) {
                        if(isset($input['patterns'][$idx][$field])) {
                            $without_digits = preg_replace("/[^0-9]/", "", $input['patterns'][$idx][$field]);
                            if($input['patterns'][$idx][$field]<>$without_digits) {
                                $errors[]=array('status'=>'422','source'=>'patterns.pattern','detail'=>'Incorrect format. Only digits allowed');
                            }
                        }
                    }
                }
                $fields = array('match_pattern_pass', 'match_pattern_prefix');
                foreach($input['patterns'] as $idx=>$element) {
                    foreach($fields as $field) {
                        if(isset($input['patterns'][$idx][$field])) {
                            $without_digits = preg_replace("/[^0-9]XZN\]\[\./i", "", $input['patterns'][$idx][$field]);
                            if($input['patterns'][$idx][$field]<>$without_digits) {
                                $errors[]=array('status'=>'422','source'=>'patterns.'.$field,'detail'=>'Incorrect format.');
                            }
                        }
                    }
                }
            }
        }
        if(count($errors)>0) {
            $this->dieWithErrors($errors);
        }
    }

    protected function yesno($data) {
        if($data=='no') { return 'off'; } else { return 'on'; }
    }

    protected function presentation_yesno($data) {
        if($data=='off') { return 'no'; } else { return 'yes'; }
    }

}

