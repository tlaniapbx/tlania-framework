<?php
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
 * Legacy server-side graph API (JpGraph), kept as a compatibility stub.
 *
 * JpGraph is not packaged for EL10 (php-jpgraph only exists in the el8
 * repositories) and its free edition is QPL licensed and unmaintained for
 * PHP 8, so the Issabel modules now draw their charts in the browser with
 * Chart.js, shipped by the framework in libs/js/chart.js/chart.umd.min.js.
 *
 * Third-party modules that still include this file and call displayGraph()
 * from an <img> source get a 1x1 transparent PNG instead of a fatal error,
 * so the page around the image keeps working.
 */

/**
 * Whether server-side graph rendering is available. Always FALSE.
 */
function paloGraphAvailable()
{
    return FALSE;
}

/**
 * Answer an image request with a 1x1 transparent PNG.
 */
function paloGraphUnavailable()
{
    if (!headers_sent()) header('Content-Type: image/png');
    echo base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
}

/**
 * Former entry point that loaded a module data class and drew its result
 * with JpGraph. The data class is no longer invoked: the placeholder image
 * is sent instead.
 */
function displayGraph($G_MODULE, $G_CLASS, $G_FUNCTION, $G_PARAMETERS, $G_FUNCTIONCB = "")
{
    paloGraphUnavailable();
}

/**
 * Former JpGraph renderer of a graph description array. Sends the
 * placeholder image.
 */
function displayGraphResult($result)
{
    paloGraphUnavailable();
}
?>
