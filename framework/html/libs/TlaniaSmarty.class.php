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
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-only
 */
/* vim: set expandtab tabstop=4 softtabstop=4 shiftwidth=4:
  +----------------------------------------------------------------------+
  | Issabel                                                              |
  +----------------------------------------------------------------------+
  | The contents of this file are subject to the General Public License  |
  | (GPL) Version 2 (the "License"); you may not use this file except in |
  | compliance with the License. You may obtain a copy of the License at |
  | http://www.opensource.org/licenses/gpl-license.php                   |
  +----------------------------------------------------------------------+
*/

/*
 * Objeto Smarty entregado a cada módulo de Tlania mediante getSmarty().
 *
 * El framework incluye Smarty 5 (libs/smarty/). Los módulos de otros
 * repositorios fueron escritos para Smarty 2/3 (+SmartyBC), por lo que esta
 * subclase mantiene operativa la interfaz heredada que utilizan:
 *
 *  - get_template_vars([$name]): nombre en Smarty 2 / SmartyBC de
 *    getTemplateVars().
 *  - $smarty->template_dir, config_dir, compile_dir y cache_dir se pueden
 *    leer y escribir como propiedades. Smarty 5 los volvió protegidos y solo
 *    expone setters/getters.
 *  - {php}echo _tr('literal');{/php}: la única forma de bloque {php} encontrada en las
 *    plantillas de Tlania. Smarty 5 eliminó {php}; este bloque muestra la
 *    traducción sin evaluar código PHP. Cualquier otro contenido {php} se
 *    descarta con una advertencia.
 *
 * Todos los modificadores usados por las plantillas de Tlania (escape, date_format, truncate,
 * strip_tags) y las construcciones empty()/isset() vienen integrados en Smarty 5,
 * por lo que no se registra ninguna función PHP como modificador. Smarty 5 se niega a
 * compilar una plantilla que use un modificador no registrado.
 */

require_once __DIR__ . '/smarty/libs/Smarty.class.php';

class TlaniaSmarty extends \Smarty\Smarty
{
    private static $legacyDirs = array('template_dir', 'config_dir', 'compile_dir', 'cache_dir');

    public function __construct()
    {
        parent::__construct();
        $this->registerPlugin(\Smarty\Smarty::PLUGIN_BLOCK, 'php', array(self::class, 'legacyPhpBlock'));
    }

    /**
     * Alias de Smarty 2 / SmartyBC para getTemplateVars().
     *
     * @param string|null $name nombre de la variable, o NULL para todas las variables
     *
     * @return mixed
     */
    public function get_template_vars($name = null)
    {
        return $this->getTemplateVars($name);
    }

    /**
     * Escrituras de propiedades heredadas, como $smarty->template_dir = '...'.
     */
    public function __set($name, $value)
    {
        switch ($name) {
        case 'template_dir':
            $this->setTemplateDir($value);
            return;
        case 'config_dir':
            $this->setConfigDir($value);
            return;
        case 'compile_dir':
            $this->setCompileDir($value);
            return;
        case 'cache_dir':
            $this->setCacheDir($value);
            return;
        }
        trigger_error('Undefined property: ' . get_class($this) . '::$' . $name, E_USER_WARNING);
    }

    /**
     * Lecturas de propiedades heredadas, como $smarty->template_dir.
     */
    public function __get($name)
    {
        switch ($name) {
        case 'template_dir':
            return $this->getTemplateDir();
        case 'config_dir':
            return $this->getConfigDir();
        case 'compile_dir':
            return $this->getCompileDir();
        case 'cache_dir':
            return $this->getCacheDir();
        }
        trigger_error('Undefined property: ' . get_class($this) . '::$' . $name, E_USER_WARNING);
        return null;
    }

    public function __isset($name)
    {
        return in_array($name, self::$legacyDirs, true);
    }

    /**
     * Manejador de bloque para los bloques heredados {php}echo _tr('text');{/php}.
     */
    public static function legacyPhpBlock($params, $content, $template, &$repeat)
    {
        if ($repeat || is_null($content)) return '';
        $regs = NULL;
        if (preg_match('/^\s*echo\s+_tr\(\s*(["\'])(.*?)\1\s*\)\s*;?\s*$/s', $content, $regs)) {
            $sText = stripslashes($regs[2]);
            return function_exists('_tr') ? _tr($sText) : $sText;
        }
        trigger_error('Unsupported {php} block dropped in template '.
            $template->template_resource, E_USER_WARNING);
        return '';
    }
}
