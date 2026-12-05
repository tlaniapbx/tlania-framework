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
/*
 * Logotipo de la cabecera (T3-41): la guía de capacitación dice que el logotipo «vuelve al
 * escritorio desde cualquier pantalla». El enlace era «index.php» sin menú, e index.php toma
 * entonces el último menú de la sesión ($_SESSION['menu']): desde Usuarios regresaba a Usuarios.
 * El logotipo de cada tema debe apuntar al menú del escritorio («dashboard», hijo de «sysdash»).
 * También se comprueba con paloSantoNavigationBase que ese menú lleva al escritorio y que, si el
 * usuario no tiene el escritorio en su menú, cae en el primer menú permitido (lo mismo que al entrar).
 * Uso: php tests/logo_home_dashboard_test.php
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL'), ": $name", ($ok || $detail === '' ? '' : " ($detail)"), "\n";
    if (!$ok) $failures++;
}

$root = dirname(__DIR__);
$themes = glob("$root/framework/html/themes/*/_common/_menu.tpl");
check('themes with a header menu template found', count($themes) >= 4, count($themes) . ' found');
foreach ($themes as $tpl) {
    $theme = basename(dirname(dirname($tpl)));
    $src = file_get_contents($tpl);
    $ok = preg_match('#<div class="logo">\s*<a href="([^"]*)"#', $src, $m);
    check("$theme: header logo link found", $ok === 1);
    if ($ok) {
        check("$theme: header logo links to the dashboard menu", $m[1] === 'index.php?menu=dashboard', "href=\"{$m[1]}\"");
    }
}

// El logotipo visible de tania3 y tania2 lo construye el JavaScript del tema, no _menu.tpl (lote 10).
$jsHomes = array(
    'tania3/js/tania-nav.js' => array("el('a', 'tl-nav__brand', { href: "),
    'tania2/js/tania-os.js' => array("var home = el('a', '', { href: ", "dockItem({ id: 'home', name: 'Inicio', href: "),
);
foreach ($jsHomes as $rel => $prefixes) {
    $src = (string)@file_get_contents("$root/framework/html/themes/$rel");
    foreach ($prefixes as $prefix) {
        $at = strpos($src, $prefix);
        $href = ($at === false) ? null : substr($src, $at + strlen($prefix), strlen("'index.php?menu=dashboard'"));
        check("$rel: home link «{$prefix}…» goes to the dashboard menu", $href === "'index.php?menu=dashboard'", var_export($href, true));
    }
}

// Resolución del menú del enlace en el árbol de menús (sin Smarty ni módulos).
require_once "$root/framework/html/libs/paloSantoNavigation.class.php";
function menuItem($id, $parent) { return array('id' => $id, 'IdParent' => $parent, 'Name' => $id, 'Type' => 'module', 'Link' => ''); }
$full = array(
    menuItem('system', ''), menuItem('sysdash', 'system'), menuItem('dashboard', 'sysdash'),
    menuItem('applet_admin', 'sysdash'), menuItem('preferences', 'system'), menuItem('userlist', 'preferences'),
    menuItem('pbxconfig', ''), menuItem('pbxadmin', 'pbxconfig'),
);
$nav = new paloSantoNavigationBase($full, 'dashboard');
check('menu=dashboard selects the dashboard', $nav->getSelectedModulePath() === array('system', 'sysdash', 'dashboard'),
    implode('/', (array)$nav->getSelectedModulePath()));
// Comportamiento previo que se conserva: sin menú se elige el primer menú (pantalla al entrar).
$nav = new paloSantoNavigationBase($full, NULL);
check('no menu selects the first menu (landing after login)', $nav->getSelectedModule() === 'dashboard', (string)$nav->getSelectedModule());
// Usuario sin permiso al escritorio: el menú filtrado no lo tiene y el enlace cae en su primer menú.
$limited = array(menuItem('pbxconfig', ''), menuItem('pbxadmin', 'pbxconfig'));
$nav = new paloSantoNavigationBase($limited, 'dashboard');
check('menu=dashboard without access falls back to the first allowed menu', $nav->getSelectedModule() === 'pbxadmin', (string)$nav->getSelectedModule());

exit($failures ? 1 : 0);
