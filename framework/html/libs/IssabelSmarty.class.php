<?php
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
 * Smarty object handed to every Issabel module through getSmarty().
 *
 * The framework vendors Smarty 5 (libs/smarty/). Modules in other
 * repositories were written against Smarty 2/3 (+SmartyBC), so this
 * subclass keeps the legacy surface they use working:
 *
 *  - get_template_vars([$name]): Smarty 2 / SmartyBC name of
 *    getTemplateVars().
 *  - $smarty->template_dir, config_dir, compile_dir and cache_dir can be
 *    read and written as properties. Smarty 5 made them protected and only
 *    exposes setters/getters.
 *  - {php}echo _tr('literal');{/php}: the only form of {php} block found in
 *    Issabel templates. Smarty 5 removed {php}; this block renders the
 *    translation without evaluating PHP code. Any other {php} content is
 *    dropped with a warning.
 *
 * Every modifier used by Issabel templates (escape, date_format, truncate,
 * strip_tags) and the empty()/isset() constructs are built into Smarty 5,
 * so no PHP function is registered as a modifier. Smarty 5 refuses to
 * compile a template that uses an unregistered modifier.
 */

require_once __DIR__ . '/smarty/libs/Smarty.class.php';

class IssabelSmarty extends \Smarty\Smarty
{
    private static $legacyDirs = array('template_dir', 'config_dir', 'compile_dir', 'cache_dir');

    public function __construct()
    {
        parent::__construct();
        $this->registerPlugin(\Smarty\Smarty::PLUGIN_BLOCK, 'php', array(self::class, 'legacyPhpBlock'));
    }

    /**
     * Smarty 2 / SmartyBC alias of getTemplateVars().
     *
     * @param string|null $name variable name, or NULL for every variable
     *
     * @return mixed
     */
    public function get_template_vars($name = null)
    {
        return $this->getTemplateVars($name);
    }

    /**
     * Legacy property writes such as $smarty->template_dir = '...'.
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
     * Legacy property reads such as $smarty->template_dir.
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
     * Block handler for legacy {php}echo _tr('text');{/php} blocks.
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
