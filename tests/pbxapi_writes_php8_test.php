<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-or-later
 */
/*
 * Escrituras de pbxapi en PHP 8 (falla F-004): PUT/POST /extensions, POST /trunks y POST /inboundroutes
 * deben crear el objeto completo con una carga mínima válida. En PHP 8 el manejador de errores de
 * Fat-Free (lib/base.php) convierte cada aviso "Undefined array key" en un 500 y la escritura queda a medias.
 * Ejecuta los métodos reales de los controladores en un proceso hijo con una BD, un AMI y un mapper SQL
 * falsos; el manejador de errores del hijo termina ante cualquier aviso, igual que base.php.
 * Solo se sustituyen las operaciones con efectos fuera de la BD (voicemail.conf, apply changes) y la
 * búsqueda de extensiones duplicadas.
 * Ejecutar: php tests/pbxapi_writes_php8_test.php
 */
$api = dirname(__DIR__).'/framework/html/pbxapi';
$fail = 0;
function check($ok, $label) { global $fail; print ($ok ? 'PASS' : 'FAIL').": $label\n"; if (!$ok) $fail++; }

if (($argv[1] ?? '') === '--child') {
    $scenario = json_decode($argv[2], true);
    $LOG = array('db' => array(), 'ami' => array(), 'saved' => array(), 'updated' => array(), 'erased' => array(), 'error' => '');

    // cualquier aviso, como en lib/base.php (set_error_handler -> error 500), termina la petición
    set_error_handler(function ($level, $text, $file, $line) {
        $GLOBALS['LOG']['error'] = "$text [".basename($file).":$line]";
        exit(70);
    });
    register_shutdown_function(function () { echo "\nLOG:".json_encode($GLOBALS['LOG'])."\n"; });

    class authorize { function authorized($f3) { return true; } }
    spl_autoload_register(function ($c) use ($api) {
        foreach (array('models', 'controllers') as $d) {
            $f = $api.'/'.$d.'/'.str_replace('\\', '/', $c).'.php';
            if (is_file($f)) { require $f; return; }
        }
    });

    class FakeF3 {
        public $v = array();
        function get($k) { return $this->v[$k] ?? null; }
        function set($k, $x) { $this->v[$k] = $x; }
        function exists($k) { return isset($this->v[$k]); }
    }
    class FakeDB {
        // respuestas: lista de [regex, filas]; la primera que coincide gana; por defecto, sin filas
        public $answers = array();
        function exec($query, $args = null) {
            $GLOBALS['LOG']['db'][] = array('q' => $query, 'a' => is_array($args) ? array_values($args) : array());
            foreach ($this->answers as $a) {
                if (preg_match($a[0], $query)) { return $a[1]; }
            }
            return array();
        }
    }
    class FakeAMI {
        function __call($m, $a) { $GLOBALS['LOG']['ami'][] = array($m, $a); return array(); }
    }
    // MariaDB en modo estricto: trunks.trunkid no tiene valor por defecto
    class FakeMapper implements ArrayAccess {
        public $table; public $fields = array(); public $isdry = true;
        function __construct($db, $table) { $this->table = $table; }
        function load($filter) {
            $row = $GLOBALS['ROWS'][$this->table] ?? null;
            $this->isdry = ($row === null);
            $this->fields = $row ?? array();
            return $this;
        }
        function dry() { return $this->isdry; }
        function find($f = null) { return array(); }
        function cast() { return $this->fields; }
        function copyFrom($key) { foreach ($GLOBALS['F3']->get($key) as $k => $v) { $this->fields[$k] = $v; } }
        function copyTo($key) { $GLOBALS['F3']->set($key, $this->fields); }
        function save() {
            if ($this->table == 'trunks' && !isset($this->fields['trunkid'])) {
                throw new PDOException("SQLSTATE[HY000]: General error: 1364 Field 'trunkid' doesn't have a default value");
            }
            $GLOBALS['LOG']['saved'][$this->table] = $this->fields;
        }
        function update() { $GLOBALS['LOG']['updated'][$this->table] = $this->fields; }
        function erase($f = null) { $GLOBALS['LOG']['erased'][] = $this->table; $GLOBALS['LOG']['db'][] = array('q' => 'ERASE '.$this->table, 'a' => array()); }
        function __get($k) { return $this->fields[$k] ?? null; }
        function __isset($k) { return isset($this->fields[$k]); }
        function offsetExists($k): bool { return isset($this->fields[$k]); }
        function offsetGet($k): mixed { return $this->fields[$k] ?? null; }
        function offsetSet($k, $v): void { $this->fields[$k] = $v; }
        function offsetUnset($k): void { unset($this->fields[$k]); }
    }
    eval('namespace DB\SQL; class Mapper extends \FakeMapper {}');

    $_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
    $db = new FakeDB();
    $db->answers = $scenario['answers'];
    $ROWS = $scenario['rows'];
    $F3 = new FakeF3();
    $F3->v = array('DB' => $db, 'AMI' => new FakeAMI(), 'BODY' => $scenario['body'], 'PARAMS.id' => $scenario['id'],
                   'SERVER.CONTENT_TYPE' => 'application/json', 'REALM' => 'http://localhost/pbxapi/'.$scenario['controller']);

    // solo se sustituyen los efectos fuera de la BD; la lógica de escritura es la del controlador real
    $stubs = '
        public function applyChanges($input) { $GLOBALS["LOG"]["applied"] = 1; }
        protected function dieExtensionDuplicate($f3, $extension) { return true; }';
    eval('class t_extensions extends extensions {'.$stubs.'
        protected function getVoicemail() { return array(); }
        protected function saveVoicemail($vmconf) { $GLOBALS["LOG"]["vmconf"] = $vmconf; } }');
    eval('class t_trunks extends trunks {'.$stubs.' }');
    eval('class t_inboundroutes extends inboundroutes {'.$stubs.' }');

    $class = 't_'.$scenario['controller'];
    $c = new $class($F3);
    $method = $scenario['method'];
    $c->$method($F3, array());
    exit(0);
}

function run($scenario) {
    $scenario += array('id' => '', 'body' => '', 'rows' => array(), 'answers' => array());
    $out = (string)shell_exec('php -d error_reporting=-1 -d display_errors=1 '.escapeshellarg(__FILE__).' --child '.escapeshellarg(json_encode($scenario)).' 2>&1');
    $log = null;
    if (preg_match('/\nLOG:(.*)\n/', $out, $m)) { $log = json_decode($m[1], true); }
    return array($out, $log);
}
// devuelve los argumentos de la primera consulta que coincide con la regex
function query_args($log, $re) {
    foreach ($log['db'] ?? array() as $q) { if (preg_match($re, $q['q'])) return $q['a']; }
    return null;
}
function no_error($log) { return is_array($log) && $log['error'] === ''; }

// PUT /extensions/<n> con datos válidos mínimos (sin callerid_override ni voicemail)
list($out, $log) = run(array('controller' => 'extensions', 'method' => 'put', 'id' => '301',
    'body' => '{"name":"Lab 301","tech":"pjsip","secret":"S3cret-301"}'));
check(no_error($log), 'PUT /extensions/301 minimal: no PHP warning ('.($log['error'] ?? 'no log').')');
$dev = query_args($log, '/^INSERT INTO devices/');
check($dev !== null && $dev[0] === '301' && $dev[6] === '', 'PUT /extensions: device created with empty emergency_cid');
check(query_args($log, '/^INSERT INTO users/') !== null, 'PUT /extensions: user created');
check(!empty($log['applied']), 'PUT /extensions: changes applied');

// PUT con callerid_override pero sin voicemail (segundo error del registro: «voicemail.enabled»)
list($out, $log) = run(array('controller' => 'extensions', 'method' => 'put', 'id' => '302',
    'answers' => array(array('/^SELECT name FROM users/', array(array('name' => 'Lab 302')))),
    'body' => '{"name":"Lab 302","tech":"sip","callerid_override":{"emergency":"5550100"}}'));
check(no_error($log), 'PUT /extensions/302 without voicemail: no PHP warning ('.($log['error'] ?? 'no log').')');
$dev = query_args($log, '/^INSERT INTO devices/');
check($dev !== null && $dev[6] === '5550100', 'PUT /extensions: emergency_cid stored when sent');
check(query_args($log, '/^INSERT INTO users/') !== null && !empty($log['applied']), 'PUT /extensions/302: user created and changes applied');

// PUT con voicemail activado (comportamiento previo: el buzón se escribe)
list($out, $log) = run(array('controller' => 'extensions', 'method' => 'put', 'id' => '303',
    'answers' => array(array('/^SELECT name FROM users/', array(array('name' => 'Lab 303')))),
    'body' => '{"name":"Lab 303","voicemail":{"enabled":"yes","pin":"1234"}}'));
check(no_error($log), 'PUT /extensions/303 with voicemail: no PHP warning ('.($log['error'] ?? 'no log').')');
check(($log['vmconf']['default']['303']['pin'] ?? '') === '1234', 'PUT /extensions/303: voicemail box written with its pin');

// POST /extensions con la tabla users vacía: se asigna la extensión inicial
list($out, $log) = run(array('controller' => 'extensions', 'method' => 'post', 'body' => '{"name":"Primera"}'));
check(no_error($log), 'POST /extensions on empty users table: no PHP warning ('.($log['error'] ?? 'no log').')');
$dev = query_args($log, '/^INSERT INTO devices/');
$usr = query_args($log, '/^INSERT INTO users/');
check($dev !== null && $usr !== null && $dev[0] === '200' && $usr[0] === '200', 'POST /extensions: device and user 200 created');

// POST /extensions con followme activado y sin estrategia
list($out, $log) = run(array('controller' => 'extensions', 'method' => 'post',
    'body' => '{"extension":"310","name":"FM","followme":{"enabled":"yes"}}'));
check(no_error($log), 'POST /extensions with followme: no PHP warning ('.($log['error'] ?? 'no log').')');
$fm = null;
foreach ($log['db'] ?? array() as $q) { if (preg_match('/^INSERT INTO findmefollow \((.*)\) VALUES/', $q['q'], $m)) { $fm = array_combine(explode(',', $m[1]), $q['a']); } }
check(($fm['strategy'] ?? null) === 'ringall' && ($fm['grpnum'] ?? null) === '310', 'POST /extensions: followme stored with default strategy ringall');

// PUT sobre una extensión sin dispositivo (virtual, o la que dejó a medias la falla F-004)
list($out, $log) = run(array('controller' => 'extensions', 'method' => 'put', 'id' => '304',
    'rows' => array('users' => array('extension' => '304', 'name' => 'Old', 'voicemail' => 'novm', 'ringtimer' => '0')),
    'body' => '{"name":"Nuevo"}'));
check(no_error($log), 'PUT /extensions/304 existing user without device: no PHP warning ('.($log['error'] ?? 'no log').')');
check(($log['updated']['users']['name'] ?? '') === 'Nuevo', 'PUT /extensions/304: user updated');
check(query_args($log, '/^(INSERT INTO|UPDATE) devices/') === null, 'PUT /extensions/304: no device row invented');

// PUT sobre una extensión sip existente: conserva el emergency_cid guardado si no se envía
list($out, $log) = run(array('controller' => 'extensions', 'method' => 'put', 'id' => '305',
    'rows' => array('users' => array('extension' => '305', 'name' => 'Old', 'voicemail' => 'novm', 'ringtimer' => '0')),
    'answers' => array(array('/^SELECT tech,dial,emergency_cid FROM devices/', array(array('tech' => 'sip', 'dial' => 'SIP/305', 'emergency_cid' => '5550199')))),
    'body' => '{"name":"Nuevo"}'));
check(no_error($log), 'PUT /extensions/305 existing sip: no PHP warning ('.($log['error'] ?? 'no log').')');
$dev = query_args($log, '/^UPDATE devices/');
check($dev !== null && $dev[5] === '5550199', 'PUT /extensions/305: stored emergency_cid kept');

// DELETE de una extensión sin dispositivo: permite limpiar lo que quedó a medias
list($out, $log) = run(array('controller' => 'extensions', 'method' => 'delete', 'id' => '304',
    'rows' => array('users' => array('extension' => '304', 'name' => 'Old'))));
check(no_error($log), 'DELETE /extensions/304 without device: no PHP warning ('.($log['error'] ?? 'no log').')');
check(in_array('users', $log['erased'] ?? array()) && !empty($log['applied']), 'DELETE /extensions/304: user erased and changes applied');

// POST /trunks: trunkid se asigna como en la GUI (primer hueco desde 1)
list($out, $log) = run(array('controller' => 'trunks', 'method' => 'post',
    'answers' => array(array('/^SELECT trunkid FROM trunks/', array(array('trunkid' => '1'), array('trunkid' => '2'), array('trunkid' => '4'))),
                       array('/^SELECT tech FROM trunks/', array(array('tech' => 'sip')))),
    'body' => '{"name":"Proveedor","technology":"sip","channel_name":"prov1","peer":{"host":"sip.example.invalid","type":"peer"},"patterns":[{"match_pattern_pass":"NXXXXXXX"}],"dial_options":"Tt"}'));
check(no_error($log), 'POST /trunks: no PHP warning ('.($log['error'] ?? 'no log').')');
check(strpos($out, "doesn't have a default value") === false, 'POST /trunks: no "trunkid has no default value" error');
check(($log['saved']['trunks']['trunkid'] ?? null) == 3, 'POST /trunks: trunkid 3 assigned (first free id)');
$peer = query_args($log, '/^INSERT INTO sip .*VALUES/');
check($peer !== null && $peer[0] === 'tr-peer-3', 'POST /trunks: peer stored for trunk 3');
$pat = query_args($log, '/^INSERT INTO trunk_dialpatterns/');
check($pat !== null && $pat[0] == 3, 'POST /trunks: dial pattern stored for trunk 3');
check(!empty($log['applied']), 'POST /trunks: changes applied');
// Un trunkid reutilizado no hereda filas sip/iax viejas (revisión R4-001)
$qs = array_map(function ($e) { return $e['q'].' '.json_encode($e['a']); }, $log['db'] ?? array());
foreach (array('sip', 'iax') as $tb) {
    foreach (array('tr-user-3', 'tr-peer-3', 'tr-reg-3') as $tid) {
        $iDel = null;
        foreach ($qs as $i => $q) { if (strpos($q, "DELETE FROM $tb WHERE id") === 0 && strpos($q, $tid) !== false) { $iDel = $i; break; } }
        $iIns = null;
        foreach ($qs as $i => $q) { if (strpos($q, "INSERT INTO $tb ") === 0 && strpos($q, $tid) !== false) { $iIns = $i; break; } }
        check($iDel !== null && ($iIns === null || $iDel < $iIns), "POST /trunks: stale $tb rows of $tid removed before the new trunk is stored");
    }
}
// MariaDB en modo estricto: sip.flags no tiene valor por defecto (laboratorio alpha.4, «Field 'flags'»)
$sipRows = array_values(array_filter($log['db'] ?? array(), function ($e) { return preg_match('/^INSERT INTO sip /', $e['q']); }));
check(count($sipRows) > 0 && count(array_filter($sipRows, function ($e) { return preg_match('/\(id,keyword,data,flags\)/', $e['q']) && count($e['a']) == 4; })) == count($sipRows),
    'POST /trunks: every sip row is inserted with its flags');
check(count($sipRows) > 0 && array_map(function ($e) { return (int)$e['a'][3]; }, $sipRows) === range(1, count($sipRows)),
    'POST /trunks: flags numbered 1, 2, 3... like the GUI');

// DELETE /trunks: sin «Undefined variable $input» y borra también las filas sip de la troncal
list($out, $log) = run(array('controller' => 'trunks', 'method' => 'delete', 'id' => '5',
    'rows' => array('trunks' => array('trunkid' => '5', 'tech' => 'sip')),
    'answers' => array(array('/^SELECT tech FROM trunks/', array(array('tech' => 'sip'))))));
check(no_error($log), 'DELETE /trunks/5: no PHP warning ('.($log['error'] ?? 'no log').')');
check(query_args($log, '/^DELETE FROM sip WHERE id/') !== null && !empty($log['applied']), 'DELETE /trunks/5: sip rows removed and changes applied');
$order = array_map(function ($e) { return $e['q']; }, $log['db'] ?? array());
$iTech = key(preg_grep('/^SELECT tech FROM trunks/', $order)) ?? false;
$iErase = array_search('ERASE trunks', $order, true);
check($iTech !== false && $iErase !== false && $iTech < $iErase, 'DELETE /trunks/5: technology read before the trunk is erased');

// POST /trunks en una tabla vacía: trunkid 1
list($out, $log) = run(array('controller' => 'trunks', 'method' => 'post',
    'body' => '{"name":"Uno","technology":"custom","channel_name":"Local/x"}'));
check(no_error($log) && ($log['saved']['trunks']['trunkid'] ?? null) == 1, 'POST /trunks on empty table: trunkid 1 ('.($log['error'] ?? 'no log').')');

// POST /trunks sin channel_name sigue devolviendo 422 sin escribir
list($out, $log) = run(array('controller' => 'trunks', 'method' => 'post', 'body' => '{"name":"Sin canal"}'));
check(strpos($out, '"source":"channel_name"') !== false && empty($log['saved']), 'POST /trunks without channel_name: 422 and nothing written');

// POST /inboundroutes sin DID con la tabla incoming vacía («Undefined array key 0»)
list($out, $log) = run(array('controller' => 'inboundroutes', 'method' => 'post',
    'body' => '{"name":"Ruta lab","destination":"from-did-direct,200,1","language":"es"}'));
check(no_error($log), 'POST /inboundroutes on empty table: no PHP warning ('.($log['error'] ?? 'no log').')');
check(isset($log['saved']['incoming']) && !empty($log['applied']), 'POST /inboundroutes: route saved and changes applied');
// MariaDB en modo estricto: incoming.mohclass no tiene valor por defecto (laboratorio alpha.4)
check(($log['saved']['incoming']['mohclass'] ?? '') === 'default', 'POST /inboundroutes: mohclass defaults to "default" like the GUI');

// POST /inboundroutes con DID e idioma: el id de la ruta es extension^cidnum
list($out, $log) = run(array('controller' => 'inboundroutes', 'method' => 'post',
    'body' => '{"name":"DID","extension":"5551234","destination":"from-did-direct,200,1","language":"es","call_recording":"force"}'));
check(no_error($log), 'POST /inboundroutes with DID: no PHP warning ('.($log['error'] ?? 'no log').')');
check(($log['saved']['incoming']['cidnum'] ?? null) === '', 'POST /inboundroutes: empty callerid_number stored as ""');
check(query_args($log, '/^INSERT INTO language_incoming/') === array('5551234', '', 'es'), 'POST /inboundroutes: language stored for 5551234^');
check(query_args($log, '/^INSERT INTO callrecording_module/') === array('5551234', '', 'force'), 'POST /inboundroutes: call recording stored for 5551234^');

exit($fail ? 1 : 0);
