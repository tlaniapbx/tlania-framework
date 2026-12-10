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
 * Decisión del titular: el diálogo «Acerca de Tlania» conserva la mención de que Tlania PBX está
 * basado en Issabel (crédito al origen), pero sin enlace al sitio de ese proyecto: la interfaz no
 * envía a los usuarios al sitio de otro producto. El resto del diálogo (texto, enlace al proyecto)
 * no cambia.
 * Uso: php tests/footer_issabel_mention_test.php
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok) { global $failures; echo ($ok ? 'PASS' : 'FAIL').": $name\n"; if (!$ok) $failures++; }
$repo = dirname(__DIR__);
$html = "$repo/framework/html";
$brand = 'is'.'sabel';
// enlace, apertura de ventana o redirección hacia cualquier sitio del proyecto original
$linkToUpstream = '~(href|src|action)\s*=\s*["\']?[^"\'>\s]*'.$brand.'\.(org|com|guru)|(window\.open|location)[^;\n]*'.$brand.'\.(org|com|guru)~i';

require_once "$html/libs/misc.lib.php";
$scratch = sys_get_temp_dir().'/footer_issabel_mention_test_'.getmypid();
@mkdir("$scratch/c", 0700, true);
@mkdir("$scratch/k", 0700, true);

$smarty = getSmarty('farsi_rtl', $html);
$smarty->setCompileDir("$scratch/c");
$smarty->setCacheDir("$scratch/k");
$smarty->assign('PRODUCT_URL', 'https://github.com/tlaniapbx/tlania-distro');
$smarty->assign('ABOUT_TLANIA_CONTENT', 'ABOUT-TEXT');
$smarty->assign('WEBPATH', '');
$smarty->assign('THEMENAME', 'farsi_rtl');
$out = (string)@$smarty->fetch("$html/modules/_tlaniautils/themes/default/_aboutus.tpl");

check('About dialog keeps the mention «basado en Issabel» as plain text', strpos($out, 'basado en Issabel') !== FALSE);
check('About dialog has no link to the upstream site', !preg_match($linkToUpstream, $out));
check('About dialog keeps its text and the project link',
    strpos($out, 'ABOUT-TEXT') !== FALSE && strpos($out, "href='https://github.com/tlaniapbx/tlania-distro'") !== FALSE);

array_map('unlink', glob("$scratch/[ck]/*") ?: array());
@rmdir("$scratch/c"); @rmdir("$scratch/k"); @rmdir($scratch);
print $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
