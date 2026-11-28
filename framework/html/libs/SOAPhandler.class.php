<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modifications Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * Modified for Tlania: first modification 2026-11-15, last modification 2026-11-21.
 *
 * SPDX-FileCopyrightText: Copyright (c) 2006 Palosanto Solutions S. A.
 * SPDX-FileCopyrightText: The Initial Developer of the Original Code is PaloSanto Solutions
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-only
 */
/* vim: set expandtab tabstop=4 softtabstop=4 shiftwidth=4:
  Codificación: UTF-8
  +----------------------------------------------------------------------+
  | Issabel version 4.0.4                                                |
  | http://www.issabel.org                                               |
  +----------------------------------------------------------------------+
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
  $Id: SOAPhandler.class.php, Thu 20 May 2021 08:04:38 AM EDT, nicolas@issabel.com
*/
$document_root = $_SERVER["DOCUMENT_ROOT"];
require_once("$document_root/libs/misc.lib.php");
require_once("$document_root/configs/default.conf.php");
require_once("$document_root/libs/paloSantoDB.class.php");
require_once("$document_root/libs/paloSantoACL.class.php");
require_once("$document_root/libs/WSDLcreator.class.php");

class SOAPhandler
{
    /**
     * Dirección SOAP
     *
     * @var string
     */
    private $soapAddress;

    /**
     * Nombre de la clase que contiene los puntos de función para SOAP
     *
     * @var string
     */
    private $className;

    /**
     * Mensaje de descripción del error
     *
     * @var array
     */
    private $errorMSG;

    /**
     * Objeto del servidor SOAP
     *
     * @var object
     */
    private $objSOAPServer;

    /**
     * Nombre del WSDL
     *
     * @var string
     */
    private $wsdlName;

    /**
     * URN del espacio de nombres destino del WSDL.
     *
     * @var string
     */
    private $targetNamespace;

    /**
     * Constructor
     *
     * @param  string   $className         Nombre de la clase que contiene los puntos de función para SOAP
     * @param  string   $soapAddress       Dirección SOAP
     */
    public function __construct($className, $soapAddress=null)
    {
        if(isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] == 'on')
            $urlSOAP = 'https://'.$_SERVER['SERVER_NAME'];
        else $urlSOAP = 'http://'.$_SERVER['SERVER_NAME'];
        if($_SERVER['SERVER_PORT'] != 80 && $_SERVER['SERVER_PORT'] != 443)
            $urlSOAP .= ':'.$_SERVER['SERVER_PORT'];
        if(isset($_SERVER['SCRIPT_NAME']))
            $urlSOAP .= $_SERVER['SCRIPT_NAME'];

        $soapAddress = isset($soapAddress)?$soapAddress:$urlSOAP;
        $this->soapAddress     = $soapAddress;

        $this->className       = $className;
        $this->errorMSG        = NULL;
        $this->objSOAPServer   = NULL;
        $this->wsdlName        = "genericName_WSDL";
        $this->targetNamespace = "urn:tlania:webservices";
        header('Content-Type: text/xml; charset=utf-8');
    }

    /**
     * Función que exporta el WSDL, si aún no se ha hecho 
     *
     * @param   string     $mode           Los modos son: 'download', 'file' y 'print'; por defecto es 'print'.
     * @param   string     $targetFile     Si $mode es 'file', el parámetro $targetFile es la ruta del directorio de escritura
     * @return  boolean   True si el WSDL se exportó correctamente, o false si ocurrió un error
     */
    public function exportWSDL($mode="print", $targetFile=null)
    {
        if(empty($this->wsdlName)){
            $this->errorMSG["fc"] = 'ERROR';
            $this->errorMSG["fm"] = 'Internal Error';
            $this->errorMSG["fd"] = "WSDL name isn't defined.";
            $this->errorMSG["cn"] = get_class($this);
            return false;
        }

        if(empty($this->soapAddress)){
            $this->errorMSG["fc"] = 'ERROR';
            $this->errorMSG["fm"] = 'Internal Error';
            $this->errorMSG["fd"] = "WSDL soapAddress isn't defined.";
            $this->errorMSG["cn"] = get_class($this);
            return false;
        }

        if(!class_exists($this->className)){
            $this->errorMSG["fc"] = 'ERROR';
            $this->errorMSG["fm"] = 'Internal Error';
            $this->errorMSG["fd"] = "The class ({$this->className}) isn't a class.";
            $this->errorMSG["cn"] = get_class($this);
            return false;
        }

        if(!preg_match("/^SOAP_[[:alnum:]]+$/",$this->className)){
            $this->errorMSG["fc"] = 'BADFORMAT ERROR';
            $this->errorMSG["fm"] = 'Internal Error';
            $this->errorMSG["fd"] = "The class name ({$this->className}) isn't a valid format. A valid format is \"SOAP_SomeName\".";
            $this->errorMSG["cn"] = get_class($this);
            return false;
        }
        else{
            $name = explode("_",$this->className);
            $this->wsdlName = $name[1];
        }

        if ($_SERVER['REQUEST_METHOD'] == 'GET' && array_search('wsdl', array_map('strtolower', array_keys($_GET))) !== FALSE) {
            $objWSDL = new WSDLcreator($this->wsdlName,$this->targetNamespace,$this->soapAddress);
            //$objWSDL->enableCache(); //mejorar tengo un error en el nombre de archivo cache

            $arrFP = call_user_func(array($this->className,'getFP'));
            $objWSDL->generate($arrFP);
            $objWSDL->export($mode, $targetFile);

            if($objWSDL->getError()){
                $this->errorMSG["fc"] = 'ERROR';
                $this->errorMSG["fm"] = 'Internal Error';
                $this->errorMSG["fd"] = "WSDL Error: ".$objWSDL->getError();
                $this->errorMSG["cn"] = get_class($this);
                return false;
            }
            exit;
        }
        return true;
    }

    /**
     * Función que verifica si el usuario de la variable $_SERVER['PHP_AUTH_USER'] está autenticado correctamente
     *
     * @return  boolean   True si la autenticación fue exitosa, o false si no
     */
    public function authentication()
    {
        global $arrConf;
        // Obligar a pedir un usuario y contraseña de ACL
        if (!isset($_SERVER['PHP_AUTH_USER']) || $_SERVER['PHP_AUTH_USER'] == '') {
            $this->errorMSG["fc"] = 'UNAUTHORIZED';
            $this->errorMSG["fm"] = 'Not authorized';
            $this->errorMSG["fd"] = 'This method requires username/password authentication.';
            $this->errorMSG["cn"] = get_class($this);
            return false;
        }

        $pDB = new paloDB($arrConf['tlania_dsn']['acl']);
        $pACL = new paloACL($pDB);
        if(!empty($pACL->errMsg)) {
            $this->errorMSG["fc"] = 'UNAUTHORIZED';
            $this->errorMSG["fm"] = 'Authentication failed';
            $this->errorMSG["fd"] = 'Unable to authenticate due to DB error: '.$pACL->errMsg;
            $this->errorMSG["cn"] = get_class($this);
            return false;
        }

        if (!isset($_SERVER['PHP_AUTH_PW']) ||
            !$pACL->checkPassword($_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'])) {
            $this->errorMSG["fc"] = 'UNAUTHORIZED';
            $this->errorMSG["fm"] = 'Authentication failed';
            $this->errorMSG["fd"] = 'Invalid username or password';
            $this->errorMSG["cn"] = get_class($this);
            return false;
        }

        return true;
    }

    /**
     * Procedimiento que inicia el servidor SOAP. Almacena el objeto SoapServer en el atributo objSOAPServer de la clase y establece los
     * parámetros necesarios.
     *
     * @param   boolean     $cache     si es TRUE se habilitará la caché, si es FALSE se deshabilitará
     */
    public function execute($cache=false)
    {
        $cache = ($cache)? "1":"0";
        ini_set("soap.wsdl_cache_enabled", $cache);
        // Construir el WSDL localmente en lugar de dejar que SoapServer obtenga
        // "<soapAddress>?WSDL" por HTTP(S): esa auto-petición falla contra
        // el certificado autofirmado por defecto (SoapServer ignora los contextos
        // de stream) y el puerto de la cabecera Host puede no ser accesible desde el
        // propio servidor.
        $name = explode("_", $this->className, 2);
        $sWsdlFile = tempnam(sys_get_temp_dir(), 'tlania-wsdl-');
        if ($sWsdlFile === FALSE) {
            $this->wsdlFault('cannot create WSDL file');
            return;
        }
        try {
            $objWSDL = new WSDLcreator(isset($name[1]) ? $name[1] : $this->wsdlName,
                $this->targetNamespace, $this->soapAddress);
            $objWSDL->generate(call_user_func(array($this->className, 'getFP')));
            if ($objWSDL->export('file', $sWsdlFile) === FALSE || $objWSDL->getError()) {
                $this->wsdlFault('WSDL generation failed');
                return;
            }
            // SoapServer analiza el WSDL en su constructor; eliminar el archivo
            // antes de handle(), que puede terminar la petición sin retornar
            $this->objSOAPServer = new SoapServer($sWsdlFile);
        } finally {
            @unlink($sWsdlFile);
        }
        $this->objSOAPServer->setClass($this->className, $this->objSOAPServer);
        $this->objSOAPServer->handle();
    }

    /**
     * Responder la petición con un SOAP fault cuando no se pudo construir el WSDL.
     */
    private function wsdlFault($sDetail)
    {
        $srv = new SoapServer(NULL, array('uri' => $this->targetNamespace));
        $srv->fault('Server', 'Internal Error', get_class($this), $sDetail);
    }

    /**
     * 
     * Función que devuelve el mensaje de error como un SOAP Fault
     *
     * @return  string   Mensaje de error si ocurrió alguno, o NULL si no
     */
    public function getError()
    {
        if(is_array($this->errorMSG) && count($this->errorMSG) > 0){
            $faultcode = isset($this->errorMSG["fc"])?$this->errorMSG["fc"]:"UNKNOWN ERROR";
            $faultmsg  = isset($this->errorMSG["fm"])?$this->errorMSG["fm"]:$faultcode;
            $faultdesc = isset($this->errorMSG["fd"])?$this->errorMSG["fd"]:$faultcode;
            $classname = isset($this->errorMSG["cn"])?$this->errorMSG["cn"]:get_class($this);
            return $this->createSOAPFault($faultcode,$faultmsg,$faultdesc,$classname);
        }
        else return NULL;
    }

    /**
     * Función que crea un SOAP fault
     *
     * @param   string     $faultcode    Código del SOAP fault
     * @param   string     $faultmsg     Mensaje corto del SOAP fault
     * @param   string     $faultdesc    Descripción larga del error del SOAP fault
     * @param   string     $classname    Nombre de la clase donde se originó el error
     * @return  string     Devuelve el xml del SOAP fault 
     */
    private function createSOAPFault($faultcode, $faultmsg, $faultdesc, $classname)
    {
        header('Content-Type: text/xml; charset=utf-8');
        header('HTTP/1.1 401 Unauthorized');
        header('WWW-Authenticate: Basic realm="TlaniaWebService"');

        return <<<SOAP_FAULT
<?xml version="1.0" encoding="UTF-8"?>
<SOAP-ENV:Envelope xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/">
<SOAP-ENV:Body>
<SOAP-ENV:Fault>
<faultcode>$faultcode</faultcode>
<faultstring>$faultmsg</faultstring>
<faultactor>$classname</faultactor>
<detail>$faultdesc</detail>
</SOAP-ENV:Fault>
</SOAP-ENV:Body>
</SOAP-ENV:Envelope>
SOAP_FAULT;
    }

    //private function autoLoadClass
}
?>
