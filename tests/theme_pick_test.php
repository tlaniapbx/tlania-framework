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
 * load_theme() (framework/html/libs/misc.lib.php) elige el primer tema válido de un orden
 * fijo. Antes leía /etc/centos-release o /etc/redhat-release para elegir un orden para EL5;
 * sin esos archivos (Debian) $output no estaba definido y PHP avisaba en cada página (sin
 * detección del sistema operativo en los sitios de llamada). Cada caso se ejecuta en un proceso hijo con configuraciones simuladas y un
 * paloDB simulado (sin base de datos de ajustes), con los avisos convertidos en fallos.
 * Sin tema guardado válido el orden es tlania, tlania3 y después los demás temas válidos.
 * Uso: php tests/theme_pick_test.php
 */
$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL'), ": $name", ($ok || $detail === '' ? '' : " ($detail)"), "\n";
    if (!$ok) $failures++;
}

$misc = dirname(__DIR__).'/framework/html/libs/misc.lib.php';
$src = file_get_contents($misc);
check('misc.lib.php does not read /etc/centos-release or /etc/redhat-release',
    strpos($src, 'centos-release') === FALSE && strpos($src, 'redhat-release') === FALSE);

function make_base($themes, $settingsTheme = NULL)
{
    $b = sys_get_temp_dir().'/theme_pick_test.'.getmypid().'.'.mt_rand();
    mkdir("$b/configs", 0700, TRUE);
    mkdir("$b/libs", 0700, TRUE);
    file_put_contents("$b/configs/default.conf.php",
        '<?php $arrConf["tlania_dsn"]["settings"] = "sqlite3:////nonexistent/settings.db";');
    $paloDB = '<?php class paloDB { public $errMsg; private $t;'
        .' function __construct($dsn) { $this->t = '.var_export($settingsTheme, TRUE).';'
        .' $this->errMsg = is_null($this->t) ? "no database" : ""; }'
        .' function getFirstRowQuery($q, $a = FALSE, $p = array()) { return strpos($q, "COUNT") ? array(1) : array($this->t); }'
        .' function genQuery($q, $p = array()) { file_put_contents(__DIR__."/saved", $p[0]); return TRUE; } }';
    file_put_contents("$b/libs/paloSantoDB.class.php", $paloDB);
    foreach ($themes as $t) {
        mkdir("$b/themes/$t/_common", 0700, TRUE);
        foreach (array('index.tpl', '_menu.tpl', 'login.tpl') as $f) touch("$b/themes/$t/_common/$f");
    }
    return $b;
}
function rm_tree($d)
{
    if (!is_dir($d)) { @unlink($d); return; }
    foreach (scandir($d) as $e) if ($e !== '.' && $e !== '..') rm_tree("$d/$e");
    rmdir($d);
}
function pick($base)
{
    // la GUI carga configs/default.conf.php en el ámbito del archivo antes de que se ejecute load_theme()
    $code = 'set_error_handler(function ($n, $s, $f, $l) { echo "WARNING: $s at $f:$l\n"; return TRUE; });'
        .' error_reporting(E_ALL); require_once '.var_export("$base/configs/default.conf.php", TRUE).';'
        .' require '.var_export($GLOBALS['misc'], TRUE).';'
        .' echo "THEME=", load_theme('.var_export("$base/", TRUE).'), "\n";';
    $p = proc_open(array(PHP_BINARY, '-r', $code), array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
    $out = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
    proc_close($p);
    return $out;
}

$cases = array(
    // temas presentes, tema de ajustes, esperado
    // sin tema guardado: primero tlania (claro, predeterminado), después tlania3 (contraste en negro)
    array(array('tlania', 'tlania3', 'farsi_rtl'), NULL, 'tlania'),
    array(array('tlania3', 'farsi_rtl'), NULL, 'tlania3'),
    array(array('farsi_rtl'), NULL, 'farsi_rtl'),
    // un directorio que dejó un tema retirado (tania, tania2, tania3) ya no tiene preferencia
    array(array('tania3', 'tlania'), NULL, 'tlania'),
    array(array('tania', 'tania2', 'tania3', 'tlania3'), NULL, 'tlania3'),
    // el tema guardado se respeta cuando es válido
    array(array('tlania', 'tlania3', 'farsi_rtl'), 'tlania3', 'tlania3'),
    array(array('tlania', 'tlania3', 'farsi_rtl'), 'farsi_rtl', 'farsi_rtl'),
    // un tema guardado que ya no existe pasa a tlania y se guarda la nueva elección
    array(array('tlania', 'tlania3'), 'tania3', 'tlania'),
    array(array('tlania', 'tlania3'), 'nosuchtheme', 'tlania'),
);
foreach ($cases as $c) {
    list($themes, $setting, $want) = $c;
    $base = make_base($themes, $setting);
    $out = pick($base);
    $label = 'themes '.implode(',', $themes).', setting '.var_export($setting, TRUE);
    check("$label: picks $want", strpos($out, "THEME=$want\n") !== FALSE, trim($out));
    check("$label: no PHP warning or notice", strpos($out, 'WARNING:') === FALSE && stripos($out, 'Warning') === FALSE, trim($out));
    if (!is_null($setting)) {
        $saved = @file_get_contents("$base/libs/saved");
        check("$label: a changed choice is saved", $setting === $want ? $saved === FALSE : $saved === $want, var_export($saved, TRUE));
    }
    rm_tree($base);
}

echo $failures ? "$failures FAILED\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
