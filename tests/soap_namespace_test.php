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
 * El WSDL de los servicios web SOAP (SOAPhandler + WSDLcreator) ya no
 * nombra el host cloud.issabel.org del proyecto original: el espacio de nombres de destino es el URN
 * urn:tlania:webservices. Cambio incompatible para los clientes SOAP que verifican el espacio de nombres.
 * El recorrido completo (WSDL generado localmente, SoapServer::handle() de una solicitud en ese
 * espacio de nombres) sigue funcionando como antes.
 * Uso: php tests/soap_namespace_test.php
 */
$failures = 0;
function check($name, $ok) { global $failures; echo ($ok ? 'PASS' : 'FAIL').": $name\n"; if (!$ok) $failures++; }

$html = dirname(__DIR__).'/framework/html';
$src = file_get_contents("$html/libs/SOAPhandler.class.php");
check('SOAPhandler targetNamespace is urn:tlania:webservices',
    preg_match('/\$this->targetNamespace\s*=\s*"urn:tlania:webservices";/', $src) === 1);
check('SOAPhandler no longer names the upstream cloud host', strpos($src, 'cloud.issabel'.'.org') === FALSE);

if (!extension_loaded('soap') || !extension_loaded('dom')) {
    echo "SKIP: round trip needs the soap and dom extensions\n";
    exit($failures ? 1 : 0);
}

// WSDLcreator solo necesita misc.lib.php mediante DOCUMENT_ROOT
$_SERVER['DOCUMENT_ROOT'] = $html;
require_once "$html/libs/WSDLcreator.class.php";

class SOAP_Echo
{
    public static function getFP()
    {
        $a['echoText']['params_IN']  = array('text'   => array('type' => 'string', 'required' => true));
        $a['echoText']['params_OUT'] = array('return' => array('type' => 'string', 'required' => true));
        return $a;
    }
    public function echoText($request) { return array('return' => 'echo:'.$request->text); }
}

$ns = 'urn:tlania:webservices';
$w = new WSDLcreator('Echo', $ns, 'https://pbx.example/modules/echo/scenarios/soap.php');
$w->generate(SOAP_Echo::getFP());
$file = tempnam(sys_get_temp_dir(), 'wsdl-test-');
check('WSDL generated without error', $w->export('file', $file) !== FALSE && !$w->getError());
$wsdl = file_get_contents($file);
$doc = new DOMDocument();
check('WSDL is well-formed XML', @$doc->loadXML($wsdl) === TRUE);
check('wsdl:definitions targetNamespace is the URN', $doc->documentElement->getAttribute('targetNamespace') === $ns);
check('soapAction is in the URN namespace', strpos($wsdl, 'soapAction="urn:tlania:webservices/echoText"') !== FALSE);

ini_set('soap.wsdl_cache_enabled', '0');
$server = new SoapServer($file);
$server->setClass('SOAP_Echo');
$request = '<?xml version="1.0" encoding="UTF-8"?>'
    .'<SOAP-ENV:Envelope xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/" xmlns:ns1="'.$ns.'">'
    .'<SOAP-ENV:Body><ns1:echoText><text>hola</text></ns1:echoText></SOAP-ENV:Body></SOAP-ENV:Envelope>';
ob_start();
@$server->handle($request);   // CLI: solo avisos "headers already sent"
$response = ob_get_clean();
unlink($file);
check('SoapServer answers a request in the new namespace', strpos($response, 'echo:hola') !== FALSE
    && strpos($response, $ns) !== FALSE && strpos($response, 'Fault') === FALSE);

print $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
