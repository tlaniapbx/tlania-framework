<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modifications Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * Modified for Tlania: first modification 2026-11-21, last modification 2026-11-21.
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
  $Id: default.conf.php,v 1.1.1.1 2007/07/06 21:31:56 gcarrillo Exp $ */

global $arrConf;

$arrConf['basePath'] = realpath(dirname(__FILE__).'/..');
$arrConf['tlania_dbdir'] = '/var/www/db';
$arrConf['tlania_dsn'] = array(
                                "acl"       =>  "sqlite3:///$arrConf[tlania_dbdir]/acl.db",
                                "settings"  =>  "sqlite3:///$arrConf[tlania_dbdir]/settings.db",
                                "menu"      =>  "sqlite3:///$arrConf[tlania_dbdir]/menu.db",
                                "samples"   =>  "sqlite3:///$arrConf[tlania_dbdir]/samples.db",
                            );
// Nombre del producto (emisor TOTP del inicio de sesión de dos factores).
defined('PRODUCT_NAME') || define('PRODUCT_NAME', 'Tlania');
// Enlaces públicos del producto (encabezado, Acerca de): un solo lugar.
defined('PRODUCT_URL') || define('PRODUCT_URL', 'https://github.com/tlaniapbx/tlania-distro');
defined('PRODUCT_DOCS_URL') || define('PRODUCT_DOCS_URL', PRODUCT_URL.'/tree/main/docs');

$arrConf['theme'] = 'default'; //theme personal para los modulos esencialmente

// Verifico si las bases del framework están, debido a la migración de dichas bases como archivos .db a archivos .sql
checkFrameworkDatabases($arrConf['tlania_dbdir']);

$arrConf['mainTheme'] = load_theme($arrConf['basePath']."/"); //theme para la parte plantilla principal de Tlania (se usa para la inclusion de los css)
// versión del producto (/etc/tlania-release) para los textos visibles; la de settings, si no se puede leer
$arrConf['tlania_version'] = load_version_tlania($arrConf['basePath']."/");
if (function_exists('tlania_product_version')) {
    $arrConf['tlania_version'] = tlania_product_version($arrConf['tlania_version']);
}
$arrConf['defaultMenu'] = 'config';
$arrConf['language'] = 'en';

/* La siguiente lista define los módulos provistos por el framework que deben
 * estar siempre disponibles sin importar el estado del menú. Estos módulos deben
 * funcionar únicamente con requerimientos AJAX, y para consistencia, todo
 * requerimiento a un módulo listado aquí debe usar rawmode=yes.
 * El módulo _tlaniautils sirve para contener las utilidades json que
 * atienden requerimientos de varios widgets de la interfaz Tlania. Todo
 * requerimiento nuevo que no sea un módulo debe de agregarse en _tlaniautils.
 * El módulo _tlaniapanel redirige la petición al panel indicado por el parámetro panel.*/
$arrConf['elx_framework_globalmodules'] = array('_tlaniautils', '_tlaniapanel');

// cadena_dsn es sólo para compatibilidad con versiones de elastix-callcenter < 2.2.0-6 (Elastix bug #1795)
$arrConf['cadena_dsn'] = "mysql://asterisk:asterisk@localhost/call_center";
?>
