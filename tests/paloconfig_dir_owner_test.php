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
 * paloConfig::escribir_configuracion() cambia el dueño del directorio y de los archivos
 * para poder escribirlos, y al terminar los restaura. El constructor guardaba solo el
 * dueño del ARCHIVO y la restauración se lo aplicaba también al DIRECTORIO: al reescribir
 * /etc/amportal.conf (de asterisk) el directorio /etc quedaba de asterisk:asterisk, con lo
 * que el usuario asterisk podía reemplazar cualquier archivo de /etc (passwd, sudoers...).
 * Lo disparaba el %post del framework (search_ami_admin_pwd) en cada instalación.
 *
 * La prueba carga la clase real en un espacio de nombres donde chown/chgrp/fileowner/
 * filegroup/posix_* son simulados, para fijar los dueños sin ser root, y comprueba los dueños
 * finales del directorio y del archivo. Uso: php tests/paloconfig_dir_owner_test.php
 */
namespace {
    error_reporting(E_ALL);
    $fails = 0;
    function check($name, $ok, $detail = '')
    {
        global $fails;
        echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " -- $detail")."\n";
        if (!$ok) $fails++;
    }
}

namespace PCT {
    // dueños simulados: ruta => array(uid, gid); 0 = root, 990 = asterisk
    $GLOBALS['pct_owner'] = array();
    function fileowner($p) { return isset($GLOBALS['pct_owner'][$p]) ? $GLOBALS['pct_owner'][$p][0] : 1000; }
    function filegroup($p) { return isset($GLOBALS['pct_owner'][$p]) ? $GLOBALS['pct_owner'][$p][1] : 1000; }
    function posix_getuid() { return 0; }   // el %post corre como root
    function posix_getpwuid($u) { $m = array(0 => 'root', 990 => 'asterisk'); return isset($m[$u]) ? array('name' => $m[$u]) : false; }
    function posix_getgrgid($g) { $m = array(0 => 'root', 990 => 'asterisk'); return isset($m[$g]) ? array('name' => $m[$g]) : false; }
    function chown($p, $u) { $GLOBALS['pct_owner'][$p][0] = ($u === 'asterisk') ? 990 : 0; return true; }
    function chgrp($p, $g) { $GLOBALS['pct_owner'][$p][1] = ($g === 'asterisk') ? 990 : 0; return true; }
}

namespace {
    $src = file_get_contents(__DIR__.'/../framework/html/libs/paloSantoConfig.class.php');
    $src = preg_replace('/^<\?php/', '', $src, 1);
    eval('namespace PCT; '.$src);

    function pct_run($dir_owner, $file_owner)
    {
        $tmp = sys_get_temp_dir().'/pct_'.getmypid().'_'.mt_rand();
        mkdir($tmp, 0700);
        $file = "$tmp/amportal.conf";
        file_put_contents($file, "AMPMGRUSER = admin\nOTHER = keep\n");
        $GLOBALS['pct_owner'] = array($tmp => $dir_owner, $file => $file_owner);
        $c = new \PCT\paloConfig($tmp, 'amportal.conf', ' = ', '[[:space:]]*=[[:space:]]*');
        $ok = $c->escribir_configuracion(array('AMPMGRUSER' => 'changed'));
        $content = file_get_contents($file);
        $final = $GLOBALS['pct_owner'];
        @unlink($file); @unlink("$file.old"); @unlink("$file.new"); @rmdir($tmp);
        return array($ok, $content, $final[$tmp], $final[$file], $c->errMsg);
    }

    // el caso real: /etc de root con un archivo de asterisk
    list($ok, $content, $dir, $file, $err) = pct_run(array(0, 0), array(990, 990));
    check('write succeeds', $ok !== false && strpos($content, 'AMPMGRUSER = changed') !== false && strpos($content, 'OTHER = keep') !== false, $err.' '.$content);
    check('directory owned by root stays root:root', $dir === array(0, 0), json_encode($dir));
    check('file owned by asterisk stays asterisk:asterisk', $file === array(990, 990), json_encode($file));

    // el inverso: un directorio de asterisk con un archivo de root
    list($ok, $content, $dir, $file, $err) = pct_run(array(990, 990), array(0, 0));
    check('directory owned by asterisk stays asterisk:asterisk', $dir === array(990, 990), json_encode($dir));
    check('file owned by root stays root:root', $file === array(0, 0), json_encode($file));

    // grupo distinto del usuario en el directorio
    list($ok, $content, $dir, $file, $err) = pct_run(array(0, 990), array(990, 0));
    check('mixed owner and group of the directory are kept', $dir === array(0, 990), json_encode($dir));
    check('mixed owner and group of the file are kept', $file === array(990, 0), json_encode($file));

    echo $fails ? "$fails FAILED\n" : "ALL PASS\n";
    exit($fails ? 1 : 0);
}
