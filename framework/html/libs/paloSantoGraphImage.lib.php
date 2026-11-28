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
 * SPDX-FileCopyrightText: Copyright (c) 2006 Palosanto Solutions S. A.
 * SPDX-FileCopyrightText: The Initial Developer of the Original Code is PaloSanto Solutions
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-only
 */
/* vim: set expandtab tabstop=4 softtabstop=4 shiftwidth=4:
  Codificación: UTF-8
  +----------------------------------------------------------------------+
  | Issabel version 1.4-1                                                |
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
*/

/*
 * API heredada de gráficos del lado del servidor (JpGraph), conservada como stub de compatibilidad.
 *
 * JpGraph no está empaquetado para EL10 (php-jpgraph solo existe en los repositorios
 * de el8) y su edición gratuita tiene licencia QPL y no recibe mantenimiento para
 * PHP 8, por lo que los módulos de Tlania ahora dibujan sus gráficos en el navegador con
 * Chart.js, incluido por el framework en libs/js/chart.js/chart.umd.min.js.
 *
 * Los módulos de terceros que aún incluyen este archivo y llaman a displayGraph()
 * desde el origen de un <img> reciben un PNG transparente de 1x1 en lugar de un error fatal,
 * de modo que la página alrededor de la imagen sigue funcionando.
 */

/**
 * Indica si el renderizado de gráficos en el servidor está disponible. Siempre es FALSE.
 */
function paloGraphAvailable()
{
    return FALSE;
}

/**
 * Responde una petición de imagen con un PNG transparente de 1x1.
 */
function paloGraphUnavailable()
{
    if (!headers_sent()) header('Content-Type: image/png');
    echo base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
}

/**
 * Antiguo punto de entrada que cargaba una clase de datos de un módulo y dibujaba su resultado
 * con JpGraph. Ya no se invoca la clase de datos: en su lugar se envía la imagen
 * de relleno.
 */
function displayGraph($G_MODULE, $G_CLASS, $G_FUNCTION, $G_PARAMETERS, $G_FUNCTIONCB = "")
{
    paloGraphUnavailable();
}

/**
 * Antiguo renderizador JpGraph de un arreglo de descripción de gráfico. Envía la
 * imagen de relleno.
 */
function displayGraphResult($result)
{
    paloGraphUnavailable();
}
?>
