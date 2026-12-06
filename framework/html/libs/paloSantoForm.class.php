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
 * SPDX-FileCopyrightText: Copyright (c) 2006 Palosanto Solutions S. A.
 * SPDX-FileCopyrightText: The Initial Developer of the Original Code is PaloSanto Solutions
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-only
 */
/* vim: set expandtab tabstop=4 softtabstop=4 shiftwidth=4:
  Codificación: UTF-8
  +----------------------------------------------------------------------+
  | Issabel version 0.5                                                  |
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
  $Id: paloSantoForm.class.php, Thu 20 May 2021 08:00:08 AM EDT, nicolas@issabel.com
  */

/* A continuacion se ilustra como luce un tipico elemento del arreglo $this->arrFormElements
"subject"  => array(
                "LABEL"                  => _tr("Fax Suject"),
                "DESCRIPTION"            => _tr("Subject sent in the mail"),
                "REQUIRED"               => "yes",
                "INPUT_TYPE"             => "TEXT",
                "INPUT_EXTRA_PARAM"      => array("style" => "width:240px"),
                "VALIDATION_TYPE"        => "text",
                "EDITABLE"               => "yes",
                "VALIDATION_EXTRA_PARAM" => "")

"content" => array(
                "LABEL"                  => _tr("Fax Content"),
                "DESCRIPTION"            => _tr("Subject sent in the mail"),
                "REQUIRED"               => "no",
                "INPUT_TYPE"             => "TEXTAREA",
                "INPUT_EXTRA_PARAM"      => "",
                "VALIDATION_TYPE"        => "text",
                "EDITABLE"               => "yes",
                "COLS"                   => "50",
                "ROWS"                   => "4",
                "VALIDATION_EXTRA_PARAM" => "")

"today"  => array(
                "LABEL"                  => "Today",
                "DESCRIPTION"            => "",
                "REQUIRED"               => "yes",
                "INPUT_TYPE"             => "DATE",
                "INPUT_EXTRA_PARAM"      => array("TIME" => true, "FORMAT" => "'%d %b %Y' %H:%M","TIMEFORMAT" => "12", "FIRSTDAY" => 1),
                "VALIDATION_TYPE"        => '',
                "EDITABLE"               => "yes",
                "VALIDATION_EXTRA_PARAM" => '')

'formulario'       => array(
                "LABEL"                  => _tr("Form"),
                "DESCRIPTION"            => "",
                "REQUIRED"               => "yes",
                "INPUT_TYPE"             => "SELECT",
                "INPUT_EXTRA_PARAM"      => $arrSelectForm,
                "VALIDATION_TYPE"        => "text",
                "VALIDATION_EXTRA_PARAM" => "",
                "EDITABLE"               => "yes",
                "MULTIPLE"               => true,
                "SIZE"                   => "5")


"checkbox"  => array(
                "LABEL"                  => "Habiltar",
                "DESCRIPTION"            => "",
                "REQUIRED"               => "no",
                "INPUT_TYPE"             => "CHECKBOX",
                "INPUT_EXTRA_PARAM"      => "",
                "VALIDATION_TYPE"        => "",
                "EDITABLE"               => "yes",
                "VALIDATION_EXTRA_PARAM" => "")

"rate"      => array(      
                "LABEL"                  => _tr("Rate"),
                "REQUIRED"               => "yes",
                "INPUT_TYPE"             => "RANGE",
                "INPUT_EXTRA_PARAM"      => array("class" => "form-control", "onchange" => "showRate()"),
                "EDITABLE"               => "si",
                "MIN"                    => "100",
                "MAX"                    => "250",
                "STEP"                   => "10",
                "VALIDATION_TYPE"        => "numeric",
                "VALIDATION_EXTRA_PARAM" => "",
                "DEBUG"                  => TRUE)

"voice"   => array(      
                "LABEL"                  => _tr("Voice"),
                "REQUIRED"               => "yes",
                "INPUT_TYPE"             => "CUSTOM_INPUT",
                "HTML_TAGS"              => "select",  //ejemplo1: select //ejemplo2: input type='text'
                "SUPPORT_VALUE"          => "no",   // yes/no  ejemplo de valor soportado <input type="submit" value="Submit"> // ejemplo <select id="test" name="test"></select> sin valor soportado.
                "INPUT_EXTRA_PARAM"      => array("class" => "js-example-data-array form-control"),
                "VALIDATION_TYPE"        => "text",
                "VALIDATION_EXTRA_PARAM" => "",
                "EDITABLE"               => "si",
                "DEBUG"                  => FALSE)
                
*/

require_once("misc.lib.php");
global $arrConf;

class paloForm
{
    var $smarty;
    var $arrFormElements;
    var $arrErroresValidacion;
    var $modo;

    function __construct(&$smarty, $arrFormElements)
    {
        $this->smarty = &$smarty;
        $this->arrFormElements = $arrFormElements;
        $this->arrErroresValidacion = "";
        $this->modo = 'input'; // Modo puede ser 0 (Modo normal de formulario) o 1 (modo de vista o preview
                               // de datos donde no se puede modificar.
    }

    /**
     * Esta función genera una cadena que contiene un formulario HTML. Para hacer
     * esto, toma una plantilla de formulario e inserta en ella los elementos de
     * formulario.
     *
     * @param   string  $templateName   Ruta al archivo de plantilla Smarty a usar.
     * @param   string  $title          Texto a usar como título del formulario
     * @param   array   $arrPreFilledValues Arreglo para asignar variables a mostrar
     *                                  en el formulario. Este arreglo es idéntico
     *                                  en formato al arreglo $_POST que se genera
     *                                  al enviar el formulario lleno, de forma que
     *                                  se puede usar $_POST directamente para
     *                                  llenar con valores en caso de que la
     *                                  validación falle.
     *
     * @return  string  Texto HTML del formulario con valores asignados
     */
    function fetchForm($templateName, $title, $arrPreFilledValues = array())
    {
        /* Función interna para convertir un arreglo especificado en
           INPUT_EXTRA_PARAM en una cadena de atributos clave=valor adecuada
           para incluir al final de un widget HTML. Si no existe
           INPUT_EXTRA_PARAM, o no es un arreglo, se devuelve una cadena vacía
         */
        if (!function_exists('_inputExtraParam_a_atributos')) {
            function _inputExtraParam_a_atributos(&$arrVars)
            {
                if (!isset($arrVars['INPUT_EXTRA_PARAM']) ||
                    !is_array($arrVars['INPUT_EXTRA_PARAM']) ||
                    count($arrVars['INPUT_EXTRA_PARAM']) <= 0)
                    return '';
                $listaAttr = array();
		foreach($arrVars['INPUT_EXTRA_PARAM'] as $key => $value) {
		    if(is_array($value)) {
                        $value = implode(',',array_keys($value));
		    }
                    $listaAttr[] = sprintf(
                        '%s="%s"',
                        htmlentities($key, ENT_COMPAT, 'UTF-8'),
                        htmlentities($value, ENT_COMPAT, 'UTF-8'));
                }
                return implode(' ', $listaAttr);
            }
        }

        // Función para usar con array_map
        if (!function_exists('_map_htmlentities')) {
            function _map_htmlentities($s)
            {
                return htmlentities($s, ENT_COMPAT, 'UTF-8');
            }
        }

        if (!function_exists('_labelName')) {
            function _labelName($varName,&$arrVars)
            {
                $tooltip="";
                if(isset($arrVars['DESCRIPTION'])){
                    if($arrVars['DESCRIPTION']!=false && $arrVars['DESCRIPTION']!=""){
                        $tooltip='data-tooltip="'.htmlentities($arrVars['DESCRIPTION'], ENT_COMPAT, 'UTF-8').'"';
                    }
                }
                if($tooltip!=""){
                    return sprintf('<label for="%s" %s>%s</label>',
                            htmlentities($varName, ENT_COMPAT, 'UTF-8'),
                            $tooltip,
                            htmlentities($arrVars['LABEL'], ENT_COMPAT, 'UTF-8')
                        );
                }else{
                    return htmlentities($arrVars['LABEL'], ENT_COMPAT, 'UTF-8');
                }
            }
        }

        foreach($this->arrFormElements as $varName=>$arrVars) {
            if(!isset($arrPreFilledValues[$varName]))
                $arrPreFilledValues[$varName] = "";
            $arrMacro = array();
            $strInput = "";
            $arrVars['EDITABLE'] = isset($arrVars['EDITABLE'])?$arrVars['EDITABLE']:'';

            // Verificar si se debe mostrar un widget activo para ingreso de valor
            $bIngresoActivo = ($this->modo == 'input' || ($this->modo == 'edit' && $arrVars['EDITABLE']!='no'));

            /* El indicar ENT_COMPAT escapa las comillas dobles y deja intactas
               las comillas simples. Por lo tanto, se asume que todos los usos
               de $varXXX_escaped serán dentro de comillas dobles, o en texto
               libre. */
            $varValue = $arrPreFilledValues[$varName];
            $varName_escaped = htmlentities($varName, ENT_COMPAT, 'UTF-8');
            $varValue_escaped = is_array($varValue)
                ? NULL : htmlentities($varValue, ENT_COMPAT, 'UTF-8');

            $widget_method = '_form_widget_'.$arrVars['INPUT_TYPE'];
            $attrstring = _inputExtraParam_a_atributos($arrVars);
            if (method_exists($this, $widget_method)) {
                $strInput = call_user_func_array(array($this, $widget_method),
                    array(
                        $bIngresoActivo,
                        $varName,
                        $varValue,
                        $arrVars,
                        $varName_escaped,
                        $varValue_escaped,
                        $attrstring
                    )
                );
            }
            $arrMacro['LABEL'] = _labelName($varName, $arrVars);
            $arrMacro['INPUT'] = $strInput;
            $this->smarty->assign($varName, $arrMacro);
        }
        $this->smarty->assign("title", htmlentities($title, ENT_COMPAT, 'UTF-8'));
        $this->smarty->assign("mode", $this->modo);
        return $this->smarty->fetch("file:$templateName");
    }

    protected function _form_widget_TEXTAREA($bIngresoActivo, $varName, $varValue,
        $arrVars, $varName_escaped, $varValue_escaped, $attrstring)
    {
                return $bIngresoActivo
                ? sprintf('<textarea id="%s" name="%s" rows="%s" cols="%s" %s>%s</textarea>',
                        $varName_escaped,
                        $varName_escaped,
                        isset($arrVars['ROWS']) ? (int)$arrVars['ROWS'] : 3,
                        isset($arrVars['COLS']) ? (int)$arrVars['COLS'] : 20,
                        $attrstring,
                        $varValue_escaped)
                : sprintf('<textarea id="%s" name="%s" rows="%s" cols="%s" %s disabled >%s</textarea>',
                        $varName_escaped,
                        $varName_escaped,
                        isset($arrVars['ROWS']) ? (int)$arrVars['ROWS'] : 3,
                        isset($arrVars['COLS']) ? (int)$arrVars['COLS'] : 20,
                        $attrstring,
                        $varValue_escaped);
    }

    protected function _form_widget_TEXT($bIngresoActivo, $varName, $varValue,
        $arrVars, $varName_escaped, $varValue_escaped, $attrstring)
    {
                return $bIngresoActivo
                 ? sprintf('<input type="text" id="%s" name="%s" value="%s" %s />',
                        $varName_escaped, $varName_escaped, $varValue_escaped, $attrstring)
                : sprintf('<input type="text" id="%s" name="%s" value="%s" %s disabled />',
                        $varName_escaped, $varName_escaped, $varValue_escaped, $attrstring);
    }


    protected function _form_widget_CHECKBOX($bIngresoActivo, $varName, $varValue,
        $arrVars, $varName_escaped, $varValue_escaped, $attrstring)
    {
        //Funcion definida en misc.lib.php
        return checkbox($varName, ($varValue=='on') ? 'on' : 'off', $bIngresoActivo ? 'off' : 'on');
    }

    protected function _form_widget_HIDDEN($bIngresoActivo, $varName, $varValue,
        $arrVars, $varName_escaped, $varValue_escaped, $attrstring)
    {
        return sprintf('<input type="hidden" name="%s" value="%s" %s />',
            $varName_escaped, $varValue_escaped, $attrstring);
    }

    protected function _form_widget_PASSWORD($bIngresoActivo, $varName, $varValue,
        $arrVars, $varName_escaped, $varValue_escaped, $attrstring)
    {
        return $bIngresoActivo
            ? sprintf('<input type="password" name="%s" value="%s" %s />',
                $varName_escaped,
                $varValue_escaped,
                $attrstring)
            : $varValue_escaped;
    }

    protected function _form_widget_FILE($bIngresoActivo, $varName, $varValue,
            $arrVars, $varName_escaped, $varValue_escaped, $attrstring)
    {
        return $bIngresoActivo
            ? sprintf('<input type="file" name="%s" %s />',
                $varName_escaped, $attrstring)
            : $varValue_escaped;
    }

    protected function _form_widget_RADIO($bIngresoActivo, $varName, $varValue,
            $arrVars, $varName_escaped, $varValue_escaped, $attrstring)
    {
        if (!$bIngresoActivo) return $varValue_escaped;
        if (!is_array($arrVars['INPUT_EXTRA_PARAM'])) return '';

        $listaRadio = array();
        $cntRadio = 1;
        foreach($arrVars['INPUT_EXTRA_PARAM'] as $radioValue => $radioLabel) {
            $listaRadio[] = sprintf(
                '<input type="radio" id="%s" name="%s" value="%s" %s /><label for="%s">%s</label>',
                $varName_escaped.$cntRadio,
                $varName_escaped,
                htmlentities($radioValue, ENT_COMPAT, 'UTF-8'),
                ($radioValue == $varValue) ? 'checked="checked"' : '',
                $varName_escaped.$cntRadio,
                htmlentities($radioLabel, ENT_COMPAT, 'UTF-8'));
            $cntRadio++;
        }
        return "<div class='radio_buttonset_elx'>".implode("\n", $listaRadio)."</div>";
    }

    /*
      START
      Soporte para input type range
      https://developer.mozilla.org/en-US/docs/Web/HTML/Element/input/range
      Mod: Federico Pereira <fpereira@iperfex.com>
    */
    protected function _form_widget_RANGE($bIngresoActivo, $varName, $varValue,
        $arrVars, $varName_escaped, $varValue_escaped, $attrstring)
    {

        return $bIngresoActivo
            ? sprintf('<input type="range" id="%s" name="%s" min="%s" max="%s" step="%s" value="%s" %s %s />',
                        $varName_escaped,
                        $varName_escaped,
                        isset($arrVars['MIN']) ? (int)$arrVars['MIN'] : 1,
                        isset($arrVars['MAX']) ? (int)$arrVars['MAX'] : 10,
                        isset($arrVars['STEP']) ? (int)$arrVars['STEP'] : 1,
                        $varValue_escaped,
                        $attrstring,
                        $varValue_escaped)
            : sprintf('<input type="range" id="%s" name="%s" min="%s" max="%s" step="%s" value="%s" %s %s disabled />',
                        $varName_escaped,
                        $varName_escaped,
                        isset($arrVars['MIN']) ? (int)$arrVars['MIN'] : 1,
                        isset($arrVars['MAX']) ? (int)$arrVars['MAX'] : 10,
                        isset($arrVars['STEP']) ? (int)$arrVars['STEP'] : 1,
                        $varValue_escaped,
                        $attrstring,
                        $varValue_escaped);
    }
    /*
      END
    */

    /*
      START
      CUSTOM_INPUT
      https://www.w3schools.com/tags/
      Create: Federico Pereira <fpereira@iperfex.com>
    */
    protected function _form_widget_CUSTOM_INPUT($bIngresoActivo, $varName, $varValue,
        $arrVars, $varName_escaped, $varValue_escaped, $attrstring)
    {

        return $bIngresoActivo
        //1 - tipo de etiqueta  - HTML_TAGS
        //2 - id -
        //3 - name
        //4 - value (si es soportado. Para más información visite: https://www.w3schools.com/tags )
        //5 - atributos (qué tipo de atributo: class, style, etc ...)
        //6 - $varValue_escaped  (  select + '<option value="'.$varValue_escaped.'">'.$varValue_escaped.'</option>' )
        //7 - etiqueta de cierre.
            ? sprintf('<%s id="%s" name="%s" %s %s> %s %s',
                        $arrVars['HTML_TAGS'],
                        $varName_escaped,
                        $varName_escaped,
                        ($arrVars['SUPPORT_VALUE'] == 'yes') ? 'value="'.$varValue_escaped.'"' : '',
                        $attrstring,
                        ($arrVars['HTML_TAGS'] == 'select') ? '<option value="'.$varValue_escaped.'">'.$varValue_escaped.'</option>' : '',
                        ($arrVars['HTML_TAGS'] == 'select') ? '</'.$arrVars['HTML_TAGS'].'>' : '')
            : sprintf('<%s id="%s" name="%s" %s %s disabled > %s %s',
                        $arrVars['HTML_TAGS'],
                        $varName_escaped,
                        $varName_escaped,
                        ($arrVars['SUPPORT_VALUE'] == 'yes') ? 'value="'.$varValue_escaped.'"' : '',
                        $attrstring,
                        ($arrVars['HTML_TAGS'] == 'select') ? '<option value="'.$varValue_escaped.'">'.$varValue_escaped.'</option>' : '',
                        ($arrVars['HTML_TAGS'] == 'select') ? '</'.$arrVars['HTML_TAGS'].'>' : '');
    }
    /*
      END
    */

    protected function _form_widget_SELECT($bIngresoActivo, $varName, $varValue,
            $arrVars, $varName_escaped, $varValue_escaped, $attrstring)
    {
        if ($bIngresoActivo) {

            $listaOpts = array();
            $keyVals = is_array($varValue) ? $varValue : array($varValue);

            if (is_array($arrVars['INPUT_EXTRA_PARAM'])) {

                foreach($arrVars['INPUT_EXTRA_PARAM'] as $idSeleccion => $nombreSeleccion) {
                    if(is_array($nombreSeleccion)) {
                        $optgroup = $idSeleccion;
                        foreach($nombreSeleccion as $idSeleccion => $nombreSeleccion) {
                            $listaOpts[$optgroup][] = sprintf(
                                '<option value="%s" %s>%s</option>',
                                htmlentities($idSeleccion, ENT_COMPAT, 'UTF-8'),
                                in_array((string)$idSeleccion, $keyVals) ? 'selected="selected"' : '',
                                htmlentities($nombreSeleccion, ENT_COMPAT, 'UTF-8'));
                        }
                    } else {
                        $listaOpts[] = sprintf(
                            '<option value="%s" %s>%s</option>',
                            htmlentities($idSeleccion, ENT_COMPAT, 'UTF-8'),
                            in_array((string)$idSeleccion, $keyVals) ? 'selected="selected"' : '',
                            htmlentities($nombreSeleccion, ENT_COMPAT, 'UTF-8'));
                    }
                }
            }
            $sNombreSelect = $varName_escaped;
            $sAttrMultiple = '';
            if (isset($arrVars['MULTIPLE']) && $arrVars['MULTIPLE'] != '' && $arrVars['MULTIPLE']) {
                $sAttrMultiple = 'multiple="multiple"';
                $sNombreSelect .= '[]';
            }

            if (count($listaOpts) <> count($listaOpts, COUNT_RECURSIVE)) {
                $opciones="";
                foreach($listaOpts as $group=>$opt) {
                      $opciones.="<optgroup label='$group'>";
                      $opciones.= implode("\n",$opt);
                      $opciones.="</optgroup>";
                }
            } else {
                $opciones = implode("\n",$listaOpts);
            }

            $strInput = sprintf(
                '<select name="%s" id="%s" %s %s %s>%s</select>',
                $sNombreSelect,
                $sNombreSelect,
                $sAttrMultiple,
                (isset($arrVars['SIZE']) && $arrVars['SIZE'] != '')
                    ? sprintf('size="%s"', htmlentities($arrVars['SIZE'], ENT_COMPAT, 'UTF-8'))
                    : '',
                (isset($arrVars['ONCHANGE']) && $arrVars['ONCHANGE'] != '')
                    ? "onchange='{$arrVars['ONCHANGE']}'"
                    : '',
                $opciones);
        } else {
            $strInput = is_array($varValue)
                ? '| '.implode(' | ',
                    array_map('_map_htmlentities',
                        array_intersect_key(
                            $arrVars['INPUT_EXTRA_PARAM'],
                            array_flip($varValue)
                        )))
                : (isset($arrVars['INPUT_EXTRA_PARAM'][$varValue])
                    ? htmlentities($arrVars['INPUT_EXTRA_PARAM'][$varValue], ENT_COMPAT, 'UTF-8')
                    : '');
        }
        return $strInput;
    }

    protected function _form_widget_DATE($bIngresoActivo, $varName, $varValue,
            $arrVars, $varName_escaped, $varValue_escaped, $attrstring)
    {
        // REP-005: meses del idioma activo para mostrar la fecha («01 dic 2026»);
        // NULL si el idioma no los traduce (inglés) y el campo queda como antes.
        $shownMonths = $this->_dateFieldShownMonths();
        if (!$bIngresoActivo) {
            return is_null($shownMonths) || is_array($varValue)
                ? $varValue_escaped
                : htmlentities(self::_dateFieldTranslate($varValue, self::$_dateFieldPostedMonths, $shownMonths), ENT_COMPAT, 'UTF-8');
        }

        require_once 'libs/JSON.php';

        // Mapa para traducir de formato jsCalendar a DateTimePicker
        $dateFormatMap = array(
                        '%Y'    =>  'yy',
                        '%m'    =>  'mm',
                        '%b'    =>  'M',
                        '%d'    =>  'dd',
        );
        $timeFormatMap = array(
                        '%H'    =>  'HH',
                        '%M'    =>  'mm',
        );
        $defaultValues = array(
                        'showOn'            =>  'button',
                        'firstDay'          =>  1,
                        'buttonImage'       =>  'images/calendar.gif',
                        'buttonImageOnly'   =>  TRUE,
                        'dateFormat'        =>  'dd M yy',
                        'timeFormat'        =>  'HH:mm',
                        'changeMonth'       =>  TRUE,
                        'changeYear'        =>  TRUE,
                        'showWeek'          =>  TRUE,
                        'constrainInput'    =>  TRUE,
        );

        // Evaluación de los valores para formulario
        $useTimePicker = FALSE;
        $datewidget = 'datepicker';
        $formValues = array();

        if (is_array($arrVars['INPUT_EXTRA_PARAM'])) {
            $useTimePicker = (isset($arrVars['INPUT_EXTRA_PARAM']['TIME'])
                    && $arrVars['INPUT_EXTRA_PARAM']['TIME']);
            $datewidget = $useTimePicker ? 'datetimepicker' : 'datepicker';
            if (isset($arrVars['INPUT_EXTRA_PARAM']['FIRSTDAY']))
                $formValues['firstDay'] = (int)$arrVars['INPUT_EXTRA_PARAM']['FIRSTDAY'];
            if (!isset($arrVars['INPUT_EXTRA_PARAM']['FORMAT']))
                $arrVars['INPUT_EXTRA_PARAM']['FORMAT'] = '%d %b %Y';
            if (!isset($arrVars['INPUT_EXTRA_PARAM']['TIMEFORMAT']))
                $arrVars['INPUT_EXTRA_PARAM']['TIMEFORMAT'] = '%H:%M';

            // El siguiente código asume que el formato de hora siempre
            // se especifica luego del formato de fecha
            $timepos = FALSE;
            foreach (array_keys($timeFormatMap) as $tf) {
                $tp = strpos($arrVars['INPUT_EXTRA_PARAM']['FORMAT'], $tf);
                if ($timepos === FALSE || ($tp !== FALSE && $timepos > $tp))
                    $timepos = $tp;
            }
            if ($timepos !== FALSE) {
                $arrVars['INPUT_EXTRA_PARAM']['TIMEFORMAT'] = trim(substr($arrVars['INPUT_EXTRA_PARAM']['FORMAT'], $timepos));
                $arrVars['INPUT_EXTRA_PARAM']['FORMAT'] = trim(substr($arrVars['INPUT_EXTRA_PARAM']['FORMAT'], 0, $timepos));
            }
            if ($arrVars['INPUT_EXTRA_PARAM']['FORMAT'] != '%d %b %Y') {
                $formValues['dateFormat'] = str_replace(
                        array_keys($dateFormatMap),
                        array_values($dateFormatMap),
                        $arrVars['INPUT_EXTRA_PARAM']['FORMAT']);
            }
            if ($arrVars['INPUT_EXTRA_PARAM']['TIMEFORMAT'] != '%H:%M') {
                $formValues['timeFormat'] = str_replace(
                        array_keys($timeFormatMap),
                        array_values($timeFormatMap),
                        $arrVars['INPUT_EXTRA_PARAM']['FORMAT']);
            }
        }

        // REP-018: con hora («06 dic 2026 00:00») el campo necesita más que los 10em de un campo solo de fecha
        $fieldWidth = $useTimePicker ? '13em' : '10em';

        $json = new Services_JSON();
        $bootstrapPicker = ($datewidget == 'datetimepicker' && isset($arrVars['INPUT_EXTRA_PARAM']['TIMELIB']) &&
            $arrVars['INPUT_EXTRA_PARAM']['TIMELIB'] == 'bootstrap-datetimepicker');
        $dateFormat = isset($formValues['dateFormat']) ? $formValues['dateFormat'] : $defaultValues['dateFormat'];
        if (!$bootstrapPicker && !is_null($shownMonths) && strpos($dateFormat, 'M') !== FALSE && !is_array($varValue)) {
            /* REP-005: el campo visible muestra el mes en el idioma activo y no
               tiene nombre; el campo oculto con el nombre original envía el
               valor de siempre («01 Dec 2026»), que los módulos leen en inglés. */
            $formValues['monthNamesShort'] = $shownMonths;
            $params = $json->encode(array_merge($defaultValues, $this->_datepickerTextOptions(), $formValues));
            $monthSelectPatch = $this->_datepickerMonthSelectPatch();
            $dateFieldHelper = $this->_dateFieldHelperScript();
            $postedJson = $json->encode(self::$_dateFieldPostedMonths);
            $shownJson = $json->encode($shownMonths);
            $shownValue_escaped = htmlentities(
                self::_dateFieldTranslate($varValue, self::$_dateFieldPostedMonths, $shownMonths),
                ENT_COMPAT, 'UTF-8');
            return <<<DATE_DISPLAY_FIELD
<input type="hidden" name="{$varName_escaped}" value="{$varValue_escaped}" data-tlania-date="1" /><input type="text" value="{$shownValue_escaped}"
    style="width: {$fieldWidth}; color: #840; background-color: #fafafa; border: 1px solid #999999; text-align: center" />
<script type="text/javascript">
$(function() {
    {$monthSelectPatch}
    {$dateFieldHelper}
    window.tlaniaDateField($("input[name={$varName}][data-tlania-date]"), {$postedJson}, {$shownJson}).{$datewidget}({$params});
});
</script>
DATE_DISPLAY_FIELD;
        }
        $params = $json->encode(array_merge($defaultValues, $this->_datepickerTextOptions(), $formValues));
        $monthSelectPatch = $this->_datepickerMonthSelectPatch();
        if ($bootstrapPicker) {
            $strInput = <<<DATETIME_PICKER_FIELD
<div class="input-append date form_datetime" nowrap>
    <input size="16" type="text" name="{$varName_escaped}" value="{$varValue_escaped}" class="datepicker-input" readonly>
    <span class="add-on datepicker-button"><i class="fa fa-calendar"></i></span>
</div>
<script type="text/javascript">
$(function() {
    {$monthSelectPatch}
    $("input[name={$varName}]").{$datewidget}({$params});
});
</script>
DATETIME_PICKER_FIELD;
        } else {
            $strInput = <<<DATETIME_PICKER_FIELD
<input type="text" name="{$varName_escaped}" value="{$varValue_escaped}"
    style="width: {$fieldWidth}; color: #840; background-color: #fafafa; border: 1px solid #999999; text-align: center" />
<script type="text/javascript">
$(function() {
    {$monthSelectPatch}
    $("input[name={$varName}]").{$datewidget}({$params});
});
</script>
DATETIME_PICKER_FIELD;
        }
        return $strInput;
    }

    /**
     * Textos del calendario de jQuery UI en el idioma activo (REP-005).
     *
     * No se define monthNamesShort: jQuery UI la usa para escribir y leer el
     * valor del campo («dd M yy»), que los módulos interpretan con la
     * abreviatura del mes en inglés («04 Dec 2026»). La lista desplegable de
     * meses toma en su lugar monthNamesSelect (ver _datepickerMonthSelectPatch).
     */
    protected function _datepickerTextOptions()
    {
        $months = $this->_datepickerMonthNames();
        $days = array(_tr('Sunday'), _tr('Monday'), _tr('Tuesday'), _tr('Wednesday'),
            _tr('Thursday'), _tr('Friday'), _tr('Saturday'));
        $short = function ($list, $n) {
            $r = array();
            foreach ($list as $s) $r[] = self::_cutText($s, $n);
            return $r;
        };
        // Botones con texto propio en jQuery UI («Done», «Prev», «Next»): solo se
        // definen si el idioma activo los traduce; así el calendario en inglés no cambia.
        $buttons = array();
        foreach (array('closeText' => 'Close', 'prevText' => 'Previous', 'nextText' => 'Next') as $opt => $key) {
            if (_tr($key) !== $key) $buttons[$opt] = _tr($key);
        }
        return $buttons + array(
            'monthNames'        =>  $months,
            'monthNamesSelect'  =>  $short($months, 3),
            'dayNames'          =>  $days,
            'dayNamesShort'     =>  $short($days, 3),
            'dayNamesMin'       =>  $short($days, 2),
            'currentText'       =>  _tr('Today'),
            'weekHeader'        =>  _tr('Wk'),
            'selectMonthLabel'  =>  _tr('Select month'),
            'selectYearLabel'   =>  _tr('Select year'),
            'timeText'          =>  _tr('Time'),
            'hourText'          =>  _tr('Hour'),
            'minuteText'        =>  _tr('Minute'),
        );
    }

    /** Primeros $n caracteres (UTF-8) de $s. */
    private static function _cutText($s, $n)
    {
        return preg_match('/^.{1,'.$n.'}/u', $s, $m) ? $m[0] : $s;
    }

    /** Nombres completos de los meses en el idioma activo. */
    protected function _datepickerMonthNames()
    {
        // «May» es a la vez el nombre completo y la abreviatura del mes en inglés, y
        // algunos módulos (cdrreport, monitoring) traducen la abreviatura como «may»
        // en su catálogo, que se mezcla encima del general. Por eso el nombre completo
        // se busca primero con una clave propia que ningún módulo usa.
        $mayKey = 'May (month name)';
        $may = (_tr($mayKey) !== $mayKey) ? _tr($mayKey) : _tr('May');
        $months = array(_tr('January'), _tr('February'), _tr('March'), _tr('April'),
            $may, _tr('June'), _tr('July'), _tr('August'), _tr('September'),
            _tr('October'), _tr('November'), _tr('December'));
        return $months;
    }

    /** Abreviaturas en inglés con las que el campo envía el mes («Dec»). */
    private static $_dateFieldPostedMonths = array('Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun',
        'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec');

    /**
     * Abreviaturas que el campo de fecha muestra en el idioma activo: las tres
     * primeras letras del nombre del mes, en minúsculas («ene» … «dic»).
     * Devuelve NULL, y el campo se comporta como antes, si coinciden con las
     * inglesas (interfaz en inglés) o si no se pueden traducir de vuelta sin
     * ambigüedad (repetidas, vacías, con separadores o iguales a la abreviatura
     * inglesa de otro mes).
     */
    protected function _dateFieldShownMonths()
    {
        $posted = array_map('strtolower', self::$_dateFieldPostedMonths);
        $shown = array();
        foreach ($this->_datepickerMonthNames() as $i => $name) {
            $abbr = mb_strtolower(self::_cutText($name, 3), 'UTF-8');
            if ($abbr === '' || preg_match('/[\s\-\/.,:]/u', $abbr) || in_array($abbr, $shown, TRUE)) return NULL;
            $j = array_search($abbr, $posted, TRUE);
            if ($j !== FALSE && $j !== $i) return NULL;
            $shown[] = $abbr;
        }
        return ($shown === $posted) ? NULL : $shown;
    }

    /**
     * Cambia en $value cada abreviatura de mes de $from por la de $to, sin
     * distinguir mayúsculas. Es la misma regla que tlaniaDateField.translate.
     */
    private static function _dateFieldTranslate($value, $from, $to)
    {
        $from = array_map(function ($s) { return mb_strtolower($s, 'UTF-8'); }, $from);
        $parts = preg_split('/([\s\-\/.,:]+)/u', (string)$value, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === FALSE) return (string)$value;
        foreach ($parts as $k => $part) {
            $i = array_search(mb_strtolower($part, 'UTF-8'), $from, TRUE);
            if ($i !== FALSE) $parts[$k] = $to[$i];
        }
        return implode('', $parts);
    }

    /**
     * Script del campo de fecha con el mes en el idioma activo (REP-005).
     * tlaniaDateField() une cada campo oculto (nombre original, mes en inglés)
     * con el campo visible que le sigue (mes en el idioma activo) y devuelve
     * los visibles para colgarles el calendario:
     * - al cambiar el visible o enviar el formulario, copia el valor al oculto
     *   con el mes en inglés y dispara «change» en el oculto, para los módulos
     *   que lo escuchan (p. ej. vacations);
     * - si un módulo cambia el oculto con .val(), o desde una ventana emergente
     *   (se revisa al volver el foco a la ventana), el visible se actualiza.
     * Se define una sola vez por página.
     */
    protected function _dateFieldHelperScript()
    {
        return <<<'DATE_FIELD_HELPER'
if (!window.tlaniaDateField) {
        window.tlaniaDateField = function ($hidden, posted, shown) {
            return $hidden.map(function () {
                var hidden = this, visible = $(hidden).next()[0];
                $(hidden).data('tlaniaDateField', { visible: visible, posted: posted, shown: shown });
                var sync = function () {
                    var value = window.tlaniaDateField.translate(visible.value, shown, posted);
                    if (hidden.value !== value) {
                        hidden.value = value;
                        $(hidden).trigger('change');
                    }
                };
                $(visible).on('change', sync);
                $(visible).closest('form').on('submit', sync);
                return visible;
            });
        };
        window.tlaniaDateField.translate = function (value, from, to) {
            var parts = String(value).split(/([\s\-\/.,:]+)/);
            for (var i = 0; i < parts.length; i++) {
                var low = parts[i].toLowerCase();
                for (var j = 0; j < from.length; j++) {
                    if (from[j].toLowerCase() === low) { parts[i] = to[j]; break; }
                }
            }
            return parts.join('');
        };
        var tlaniaHiddenHook = {}, tlaniaPreviousHook = $.valHooks.hidden;
        if (tlaniaPreviousHook) for (var k in tlaniaPreviousHook) tlaniaHiddenHook[k] = tlaniaPreviousHook[k];
        tlaniaHiddenHook.set = function (el, value) {
            var d = $(el).data('tlaniaDateField');
            if (d) d.visible.value = window.tlaniaDateField.translate(value, d.posted, d.shown);
            return (tlaniaPreviousHook && tlaniaPreviousHook.set) ? tlaniaPreviousHook.set(el, value) : undefined;
        };
        $.valHooks.hidden = tlaniaHiddenHook;
        $(window).on('focus', function () {
            $('input[data-tlania-date]').each(function () {
                var d = $(this).data('tlaniaDateField');
                if (d && window.tlaniaDateField.translate(d.visible.value, d.shown, d.posted) !== this.value)
                    d.visible.value = window.tlaniaDateField.translate(this.value, d.posted, d.shown);
            });
        });
    }
DATE_FIELD_HELPER;
    }

    /**
     * Script que hace que la lista desplegable de meses del calendario use
     * monthNamesSelect en lugar de monthNamesShort, de modo que muestre los
     * meses en el idioma activo sin cambiar el valor que envía el campo.
     * Se aplica una sola vez por página.
     */
    protected function _datepickerMonthSelectPatch()
    {
        return <<<'MONTH_SELECT_PATCH'
if ($.datepicker && !$.datepicker._tlaniaMonthSelect) {
        var tlaniaMonthHeader = $.datepicker._generateMonthYearHeader;
        $.datepicker._generateMonthYearHeader = function(inst, drawMonth, drawYear, minDate, maxDate, secondary, monthNames, monthNamesShort) {
            var names = this._get(inst, 'monthNamesSelect');
            return tlaniaMonthHeader.call(this, inst, drawMonth, drawYear, minDate, maxDate, secondary, monthNames, names || monthNamesShort);
        };
        $.datepicker._tlaniaMonthSelect = true;
    }
MONTH_SELECT_PATCH;
    }

    function setViewMode()
    {
        $this->modo = 'view';
    }

    function setEditMode()
    {
        $this->modo = 'edit';
    }

    // TODO: No se que hacer en caso de que el $arrCollectedVars sea un arreglo vacio
    //       puesto que en ese caso la funcion devolvera true. Es ese el comportamiento esperado?
    function validateForm($arrCollectedVars)
    {
        $arrCollectedVars = array_merge($arrCollectedVars,$_FILES);
        include_once("libs/paloSantoValidar.class.php");
        $oVal = new PaloValidar();
        foreach($arrCollectedVars as $varName=>$varValue) {
            // Valido si la variable colectada esta en $this->arrFormElements
            if(@array_key_exists($varName, $this->arrFormElements)) {
                if($this->arrFormElements[$varName]['INPUT_TYPE']=='FILE')
                    $varValue = $_FILES[$varName]['name'];

                if($this->arrFormElements[$varName]['REQUIRED']=='yes' or ($this->arrFormElements[$varName]['REQUIRED']!='yes' AND !empty($varValue))) {
                    $editable = isset($this->arrFormElements[$varName]['EDITABLE'])?$this->arrFormElements[$varName]['EDITABLE']:"yes";
                    if($this->modo=='input' || ($this->modo=='edit' AND $editable != 'no')) {
                        $oVal->validar($this->arrFormElements[$varName]['LABEL'], $varValue, $this->arrFormElements[$varName]['VALIDATION_TYPE'],
                                       $this->arrFormElements[$varName]['VALIDATION_EXTRA_PARAM']);
                    }
                }
            }
        }
        if($oVal->existenErroresPrevios()) {
            $this->arrErroresValidacion = $oVal->obtenerArregloErrores();
            return false;
        } else {
            return true;
        }
    }
}
?>
