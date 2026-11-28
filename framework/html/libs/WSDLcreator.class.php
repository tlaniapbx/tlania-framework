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
 * SPDX-FileCopyrightText: Copyright (c) 2021 Issabel Foundation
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
  | Copyright (c) 2021 Issabel Foundation                                |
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
  $Id: WSDLcreator.class.php, Thu 20 May 2021 08:05:48 AM EDT, nicolas@issabel.com
*/
$root = $_SERVER["DOCUMENT_ROOT"];
require_once("$root/libs/misc.lib.php");

class WSDLcreator
{
    /**
     * Mensaje de descripción del error
     *
     * @var string
     */
    private $errorMSG;

    /**
     * Atributo name de la entidad wsdl:definitions.
     *
     * @var string
     */
    private $nameWSDL;

    /**
     * URN del espacio de nombres destino del WSDL.
     *
     * @var string
     */
    private $targetNamespace;

    /**
     * Dirección donde se implementan las funciones del WSDL.
     *
     * @var string
     */
    private $soapAddress;

    /**
     * Objeto XML del WSDL
     *
     * @var object
     */
    private $objWSDL;

    /**
     * XMLNodeObject de tipo schema
     *
     * @var object
     */
    private $node_SchemaTypes;

    /**
     * XMLNodeObject de PortType
     *
     * @var object
     */
    private $node_PortType;

    /**
     * XMLNodeObject de Binding
     *
     * @var object
     */
    private $node_Binding;

    /**
     * XMLNodeObject de Service
     *
     * @var object
     */
    private $node_Service;

    /**
     * Prefijo del espacio de nombres para schema
     *
     * @var object
     */
    private $prefix_ns_schema;

    /**
     * Prefijo del espacio de nombres para soap
     *
     * @var object
     */
    private $prefix_ns_soap;

    /**
     * Prefijo del espacio de nombres para wsdl
     *
     * @var object
     */
    private $prefix_ns_wsdl;

    /**
     * URN del espacio de nombres para XMLschema
     *
     * @var string
     */
    private $ns_schema;

    /**
     * URN del espacio de nombres para el esquema soap 
     *
     * @var string
     */
    private $ns_soap;

    /**
     * URN del espacio de nombres para el esquema wsdl
     *
     * @var string
     */
    private $ns_wsdl;

    /**
     * Prefijo del espacio de nombres para tlania
     *
     * @var object
     */
    private $prefix_ns_elx;

    /**
     * Arreglo con los tipos de variable internos
     *
     * @var array
     */
    private $schema_DataTypes;

    /**
     * habilitar el proceso de caché
     *
     * @var object
     */
    private $enableCache;

    /**
     * ubicación del archivo de caché
     *
     * @var object
     */
    private $path_FileCache;

    /**
     * Constructor
     *
     * @param  string   $nameWSDL          Atributo name de la entidad wsdl:definitions.
     * @param  string   $targetNamespace   URN del espacio de nombres destino del WSDL.
     * @param  string   $soapAddress       Dirección donde se implementan las funciones del WSDL.
     */
    public function __construct($nameWSDL, $targetNamespace, $soapAddress)
    {
        /*
            PRIMITIVE DATA TYPES
            string            |gDay               |byte
            date              |gMonth             |short
            time              |hexBinary          |int
            float             |base64Binary       |long
            boolean           |anyURI             |ENTITY
            positiveInteger   |QName              |IDREF
            dateTime          |NOTATION           |ID
            integer           |negativeInteger    |NCName
            double            |nonPositiveInteger |NMTOKENS
            decimal           |unsignedByte       |ENTITIES
            duration          |unsignedShort      |pattern
            gYearMonth        |unsignedInt        |IDREFS
            gYear             |unsignedLong       |...
            gMonthDay         |nonNegativeInteger |
        */

        $this->nameWSDL         = $nameWSDL;
        $this->targetNamespace  = $targetNamespace;
        $this->soapAddress      = $soapAddress;
        $this->objWSDL          = null;
        $this->node_SchemaTypes = null;
        $this->node_PortType    = null;
        $this->node_Binding     = null;
        $this->node_Service     = null;
        $this->prefix_ns_schema = "xsd";
        $this->prefix_ns_soap   = "soap";
        $this->prefix_ns_wsdl   = "wsdl";
        $this->prefix_ns_elx    = "elx";
        $this->ns_schema        = "http://www.w3.org/2001/XMLSchema";
        $this->ns_soap          = "http://schemas.xmlsoap.org/wsdl/soap/";
        $this->ns_wsdl          = "http://schemas.xmlsoap.org/wsdl/";
        $this->enableCache      = false;
        $this->path_FileCache   = "";

        $this->schema_DataTypes = array(
            "string"=>"string",        "array"=>"Array",          "boolean"=>"boolean",    "gday"=>"gDay",
            "integer"=>"integer",      "double"=>"double",        "float"=>"float",        "number"=>"float",
            "datetime"=>"dateTime",    "gmonthday"=>"gMonthDay",  "gmonth"=>"gMonth",      "gyearmonth"=>"gYearMonth",
            "pattern"=>"pattern",      "anytype"=>"anyType",      "gyear" =>"gYear",       "date"=>"date",
            "time"=>"time",            "duration"=>"duration",    "short"=>"short",        "long"=>"long",
            "byte"=>"byte",            "hexbinary"=>"hexBinary",  "base64Binary"=>"base64Binary",
            "positiveinteger"=>"positiveInteger",       "negativeinteger"=>"negativeInteger",
            "nonpositiveinteger"=>"nonPositiveInteger", "nonnegativeinteger"=>"nonNegativeInteger",
            "decimal"=>"decimal");
    }

    /**
     * 
     *
     *
     *
     * @param   array    $arrFP   Arreglo con las definiciones de los puntos de función (fp)
     * @return  bool     TRUE si se generó el WSDL, FALSE si no
     */
    public function generate($arrFP)
    {
        if(!($this->enableCache && file_exists($this->path_FileCache))){
            if($this->createWSDL_TPL()===false) return false;

            if(is_array($arrFP) && count($arrFP)>0){
                foreach($arrFP as $function => $params){
                    if($this->setMessage($function,$params)){
                        if($this->setPortType_Operation($function)){
                            if(!$this->setBinding_Operation($function)) return false;
                        }
                        else return false;
                    }
                    else return false;
                }
                return true;
            }
            else{
                $this->errorMSG = "Failed, function points isn't defined.";
                return false;
            }
        }
        else return true;
    }

    /**
     * 
     *
     *
     *
     * @return  bool     TRUE si se activó la caché con escritura de archivo exitosa, FALSE si no.
     */
    public function enableCache()
    {
        $path = ini_get("session.save_path");
        session_commit();
        session_start();
        $id = session_id();
        $this->path_FileCache = "$path/{$this->nameWSDL}_{$id}.wsdl";
        if(!file_exists($this->path_FileCache)){
            if($this->export("file",$this->path_FileCache)){
                $this->enableCache = true;
                return true;
            }
            else{
                $this->errorMSG = "Failed, write cache file.";
                $this->enableCache = false;
                return false;
            }
        }
        $this->enableCache = true;
        return true;
    }

    /**
     * 
     *
     *
     * @param   string    $mode         Los modos son: download, file y print; por defecto es print.
     * @param   string    $targetFile   Si el modo es file, el parámetro $targetFile es la ruta del directorio de escritura
     * @return  mixed     
     */
    public function export($mode="print", $targetFile=null)
    {
        switch($mode){
            case "download":
                if($this->enableCache && file_exists($this->path_FileCache))
                    $wsdl = file_get_contents($this->path_FileCache);
                else
                    $wsdl = $this->getWSDL();

                header("Content-Type: application/force-download");
                header("Content-Disposition: attachment; filename=".$this->nameWSDL.".wsdl");
                header("Accept-Ranges: bytes");
                header("Content-Length: " . strlen($wsdl));
                echo $wsdl;
                break;

            case "file":
                if($this->enableCache && file_exists($this->path_FileCache))
                    $wsdl = file_get_contents($this->path_FileCache);
                else
                    $wsdl = $this->getWSDL();

                if(is_null($targetFile)) $targetFile = "/tmp/{$this->nameWSDL}.wsdl";
                return file_put_contents($targetFile,$wsdl);
                break;

            default:  //print
                if($this->enableCache && file_exists($this->path_FileCache))
                    $wsdl = file_get_contents($this->path_FileCache);
                else
                    $wsdl = $this->getWSDL();

                header('Content-Type: text/xml; charset=utf-8');
                echo $wsdl;
                break;
        }
    }

    /**
     * 
     * Función que devuelve el mensaje de error
     *
     * @return  string   Mensaje de error si ocurrió un error.
     */
    public function getError()
    {
        return $this->errorMSG;
    }



    /* Funciones de uso interno private    */

    /**
     * 
     * Función que devuelve el objeto xml como cadena
     *
     * @return  string   El XML como texto WSDL si existe, o FALSE si no existe.
     */
    private function getWSDL()
    {
        if(is_object($this->objWSDL))
            return $this->objWSDL->asXML();
        else{
            $this->errorMSG = "WSDL has not been generated.";
            return false;
        }

    }

    /**
     * 
     *
     *
     *
     * @return  bool   TRUE si se creó la plantilla XMLObject (con formato WSDL), FALSE si no.
     */
    private function createWSDL_TPL()
    {
        if(empty($this->nameWSDL)){
            $this->errorMSG = "WSDL name isn't defined.";
            return false;
        }

        if(empty($this->targetNamespace)){
            $this->errorMSG = "WSDL targetNamespace isn't defined.";
            return false;
        }

        if(empty($this->soapAddress)){
            $this->errorMSG = "WSDL soapAddress isn't defined.";
            return false;
        }


        // Crear el documento XML con espacio de nombres
        // xsd  para el espacio de nombres (schema),  http://www.w3.org/2001/XMLSchema
        // soap para el espacio de nombres (soap),    http://schemas.xmlsoap.org/wsdl/soap/
        // elx  para el espacio de nombres propio, ej. urn:tlania:webservices
        try{
            $doc  = new DOMDocument("1.0","UTF-8");
            $root = $doc->createElementNS($this->ns_wsdl,"{$this->prefix_ns_wsdl}:definitions");
            $doc->appendChild($root);
            $doc->createAttributeNS($this->ns_schema,      "{$this->prefix_ns_schema}:schema");
            $doc->createAttributeNS($this->ns_soap, "{$this->prefix_ns_soap}:soap");
            $doc->createAttributeNS($this->targetNamespace,                  "{$this->prefix_ns_elx}:tlania");

            $attrname = $doc->createAttribute('name'); //Atributo name del WSDL
            $root->appendChild($attrname);
            $valname  = $doc->createTextNode($this->nameWSDL);
            $attrname->appendChild($valname);

            $attrtns = $doc->createAttribute('targetNamespace');  //Atributo tns del WSDL
            $root->appendChild($attrtns);
            $valtns  = $doc->createTextNode($this->targetNamespace);
            $attrtns->appendChild($valtns);

            $tplWSDL = simplexml_import_dom($doc);

            if (!$tplWSDL){ echo "ERROR";
                $this->errorMSG = "Failed loading XML\n";
                foreach(libxml_get_errors() as $error)
                    $this->errorMSG .= "\t".$error->message;
                return false;
            }

            //Types
            $objTypes = $tplWSDL->addChild( "{$this->prefix_ns_wsdl}:types",   null, $this->ns_wsdl);
            $objSchem = $objTypes->addChild("{$this->prefix_ns_schema}:schema",null, $this->ns_schema);
            $objSchem->addAttribute("elementFormDefault","qualified");
            $objSchem->addAttribute("targetNamespace",$this->targetNamespace);
            $this->node_SchemaTypes = $objSchem;

            //Port Type
            $objPortType = $tplWSDL->addChild("{$this->prefix_ns_wsdl}:portType",null, $this->ns_wsdl);
            $objPortType->addAttribute("name","{$this->nameWSDL}_SOAPPort");
            $this->node_PortType = $objPortType;

            //Binding
            $objBinding = $tplWSDL->addChild("{$this->prefix_ns_wsdl}:binding",null, $this->ns_wsdl);
            $objBinding->addAttribute("name","{$this->nameWSDL}_SOAP");
            $objBinding->addAttribute("type","{$this->prefix_ns_elx}:{$this->nameWSDL}_SOAPPort");
            $objSOAPBin = $objBinding->addChild("{$this->prefix_ns_soap}:binding",null, $this->ns_soap);
            $objSOAPBin->addAttribute("style","document");
            $objSOAPBin->addAttribute("transport","http://schemas.xmlsoap.org/soap/http");
            $this->node_Binding = $objBinding;

            //Service
            $objService = $tplWSDL->addChild("{$this->prefix_ns_wsdl}:service",null, $this->ns_wsdl);
            $objService->addAttribute("name","{$this->nameWSDL}_Service");
            $objPort = $objService->addChild("{$this->prefix_ns_wsdl}:port",null, $this->ns_wsdl);
            $objPort->addAttribute("name","{$this->nameWSDL}_Port");
            $objPort->addAttribute("binding","{$this->prefix_ns_elx}:{$this->nameWSDL}_SOAP");
            $objAddress = $objPort->addChild("{$this->prefix_ns_soap}:address",null, $this->ns_soap);
            $objAddress->addAttribute("location",$this->soapAddress);
            $this->node_Service = $objService;

            $this->objWSDL = $tplWSDL;
        }
        catch(DOMException $ex){
            $this->errorMSG = "Failed generate WSDL - " . $ex->getMessage();
            return false;
        }
        return true;
    }

    /**
     * 
     *
     *
     * @param   string    $function    Nombre del punto de función para el atributo name de la entidad wsdl:message.
     * @param   array     $arrParams   Arreglo de parámetros (IN/OUT) para la entidad wsdl:message
     * @return  bool      TRUE si la entidad message se creó en el WSDL, FALSE si no.
     */
    private function setMessage($function, $arrParams)
    {
        if(empty($function)){
            $this->errorMSG = "Error - Message name function isn't defined";
            return false;
        }

        if(!is_array($arrParams) || count($arrParams)==0){
            $this->errorMSG = "Error - Message Params (IN/OUT) isn't defined";
            return false;
        }

        try{
            foreach($arrParams as $param => $arrParamType){
                $type = ($param == "params_IN")?"":"Response";
                $name1 = ($type!="")?"{$function}_{$type}":$function;

                if($this->setSchemaTypes($name1, $arrParamType)){
                    $objMsg = $this->objWSDL->addChild("{$this->prefix_ns_wsdl}:message",null, $this->ns_wsdl);
                    $type = ($param == "params_IN")?"Request":"Response";
                    $name2 = "{$function}_{$type}";
                    $objMsg->addAttribute("name",$name2);
                    $objPar = $objMsg->addChild("{$this->prefix_ns_wsdl}:part",null, $this->ns_wsdl);
                    $objPar->addAttribute("name",$param);
                    $objPar->addAttribute("element","{$this->prefix_ns_elx}:$name1");
                }
                else return false;
            }
        }
        catch(Exception $ex){
            $this->errorMSG = "Failed generate Message WSDL section ".$ex->getMessage();
            return false;
        }

        return true;
    }

    /**
     * 
     *
     *
     * @param   string    $nameElement    Nombre del elemento para la entidad de esquema xsd:element.
     * @param   array     $arrParamType   Arreglo de tipos del parámetro IN u OUT. 
     * @return  bool      TRUE si la entidad element se creó en el WSDL, FALSE si no.
     */
    private function setSchemaTypes($nameElement, $arrParamType)
    {
        if(!is_object($this->node_SchemaTypes)){
            $this->errorMSG = "Error - XMLNodeObject SchemaTypes is null";
            return false;
        }

        if(empty($nameElement)){
            $this->errorMSG = "Error - Name element/SchemaTypes isn't defined";
            return false;
        }

        try{
            $objElement = $this->node_SchemaTypes->addChild("{$this->prefix_ns_schema}:element",null, $this->ns_schema);
            $objElement->addAttribute("name",$nameElement);
            $isok = $this->addElements_SchemaTypes($objElement,$arrParamType);
            if($isok === false) return false;
        }
        catch(Exception $ex){
            $this->errorMSG = "Failed generate SchemaTypes WSDL section ".$ex->getMessage();
            return false;
        }

        return true;
    }

    /**
     * 
     *
     *
     * @param   object    $objElement     Nodo de tipo Element para crear recursivamente los elementos complexType.
     * @param   array     $arrParamType   Arreglo de tipos del parámetro IN u OUT. 
     * @return  bool      TRUE si la entidad element se creó en el WSDL, FALSE si no.
     */
    private function addElements_SchemaTypes($objElement, $arrParamType)
    {
        $objComplex = $objElement->addChild("{$this->prefix_ns_schema}:complexType",null, $this->ns_schema);

        if(is_array($arrParamType) && count($arrParamType)>0){ // si no hay tipo definido, crear un elemento vacío.
            $objSequenc = $objComplex->addChild("{$this->prefix_ns_schema}:sequence",   null, $this->ns_schema);

            foreach($arrParamType as $param => $data){
                $objElement = $objSequenc->addChild("{$this->prefix_ns_schema}:element",null, $this->ns_schema);

                if(isset($param) && $param!="")
                    $objElement->addAttribute("name",$param);
                else
                    $objElement->addAttribute("name","param");

                if(isset($data["required"]) && $data["required"]==false)
                    $objElement->addAttribute("nillable","true");

                if(isset($data["minOccurs"]))
                    $objElement->addAttribute("minOccurs","$data[minOccurs]");

                if(isset($data["maxOccurs"]))
                    $objElement->addAttribute("maxOccurs","$data[maxOccurs]");

                $datatype = $this->isValid_DataType($data["type"], $param);
                if($datatype === false)
                    return false;
                else{
                    if($datatype == "Array"){
                        if(isset($data['params']) && count($data['params'])>0){
                            $isok = $this->addElements_SchemaTypes($objElement,$data['params']);
                            if($isok === false) return false;
                        }
                        else
                            $objElement->addAttribute("type","{$this->prefix_ns_schema}:Array");
                    }
                    else
                        $objElement->addAttribute("type","{$this->prefix_ns_schema}:$datatype");
                }
            }
        }
        return true;
    }

    /**
     * 
     *
     *
     * @param   string    $datatype     Tipo de dato a validar.
     * @param   string    $param        Nombre del parámetro del tipo de dato. 
     * @return  mixed     Cadena con el nombre correcto del tipo de dato, FALSE si $datatype no existe.
     */
    private function isValid_DataType($datatype, $param)
    {
        if(empty($datatype))
            return "anyType";

        $lower = strtolower($datatype);
        if(array_key_exists($lower,$this->schema_DataTypes)){
            return $this->schema_DataTypes[$lower];
        }
        else{
            $str = "";
            foreach($this->schema_DataTypes as $k => $v)
                $str = $str . "| $v ";

            $this->errorMSG = "Error - Data type isn't defined or not exits [$datatype] parameter $param. Valid data types are: $str";
            return false;
        }
    }

     /**
     * 
     *
     *
     * @param   string    $function     Nombre del punto de función para el atributo name de la entidad wsdl:operation en la sección portType.
     * @return  bool      TRUE si la entidad Operation/PortType se creó en el WSDL, FALSE si no.
     */
    private function setPortType_Operation($function)
    {
        if(!is_object($this->node_PortType)){
            $this->errorMSG = "Error - XMLNodeObject PortType is null";
            return false;
        }

        if(empty($function)){
            $this->errorMSG = "Error - Operation PortType name function isn't defined";
            return false;
        }

        try{
            $objOperation = $this->node_PortType->addChild("{$this->prefix_ns_wsdl}:operation",null, $this->ns_wsdl);
            $objOperation->addAttribute("name",$function);
            $objIN  = $objOperation->addChild("{$this->prefix_ns_wsdl}:input", null, $this->ns_wsdl);
            $objOUT = $objOperation->addChild("{$this->prefix_ns_wsdl}:output",null, $this->ns_wsdl);

            $objIN->addAttribute( "message","{$this->prefix_ns_elx}:{$function}_Request");
            $objOUT->addAttribute("message","{$this->prefix_ns_elx}:{$function}_Response");
        }
        catch(Exception $ex){
            $this->errorMSG = "Failed generate Operation PortType WSDL section ".$ex->getMessage();
            return false;
        }

        return true;
    }

     /**
     * 
     *
     *
     * @param   string    $function     Nombre del punto de función para el atributo name de la entidad wsdl:operation en la sección Binding.
     * @return  bool      TRUE si la entidad Operation/Binding se creó en el WSDL, FALSE si no.
     */
    private function setBinding_Operation($function)
    {
        if(!is_object($this->node_Binding)){
            $this->errorMSG = "Error - XMLNodeObject Binding is null";
            return false;
        }

        if(empty($function)){
            $this->errorMSG = "Error - Operation Binding name function isn't defined";
            return false;
        }

        try{
            $objOperation = $this->node_Binding->addChild("{$this->prefix_ns_wsdl}:operation",null, $this->ns_wsdl);
            $objOperation->addAttribute("name",$function);

            $objSOAP_Oper = $objOperation->addChild("{$this->prefix_ns_soap}:operation",null, $this->ns_soap);
            $objSOAP_Oper->addAttribute("soapAction","{$this->targetNamespace}/$function");
            $objSOAP_Oper->addAttribute("style","document");

            $objIN  = $objOperation->addChild("{$this->prefix_ns_wsdl}:input", null, $this->ns_wsdl);
            $objOUT = $objOperation->addChild("{$this->prefix_ns_wsdl}:output",null, $this->ns_wsdl);

            $objIN_Body  = $objIN->addChild("{$this->prefix_ns_soap}:body", null, $this->ns_soap);
            $objOUT_Body = $objOUT->addChild("{$this->prefix_ns_soap}:body",null, $this->ns_soap);

            $objIN_Body->addAttribute("use","literal");
            $objOUT_Body->addAttribute("use","literal");
            $objIN_Body->addAttribute("namespace", $this->targetNamespace);
            $objOUT_Body->addAttribute("namespace", $this->targetNamespace);
        }
        catch(Exception $ex){
            $this->errorMSG = "Failed generate Operation Binding WSDL section ".$ex->getMessage();
            return false;
        }

        return true;
    }
}
?>
