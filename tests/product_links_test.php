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
 * Tlania T3.9: the header links and the About dialog point at the project and its
 * documentation through one place (PRODUCT_URL / PRODUCT_DOCS_URL in
 * configs/default.conf.php, set for the release in T11), not at www.issabel.org,
 * help.issabel.org or the upstream manual PDF. The unused enlacer.js and
 * <product>_warning_authentication.php pages and the Patreon line of the console MOTD are gone.
 * The rest of the header menu (version details, About dialog) is unchanged.
 * Usage: php tests/product_links_test.php
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok) { global $failures; echo ($ok ? 'PASS' : 'FAIL').": $name\n"; if (!$ok) $failures++; }
$repo = dirname(__DIR__);
$html = "$repo/framework/html";

// default.conf.php touches /var/www/db at load time: evaluate only its define() lines
preg_match_all('/^defined\(\'PRODUCT_\w+\'\) \|\| define\(.*\);$/m', file_get_contents("$html/configs/default.conf.php"), $m);
foreach ($m[0] as $line) eval($line);
check('PRODUCT_URL is the project URL', defined('PRODUCT_URL') && PRODUCT_URL === 'https://github.com/tlaniapbx/tlania-distro');
check('PRODUCT_DOCS_URL derives from PRODUCT_URL', defined('PRODUCT_DOCS_URL') && PRODUCT_DOCS_URL === PRODUCT_URL.'/tree/main/docs');

$index = file_get_contents("$html/index.php");
check('index.php assigns PRODUCT_URL and PRODUCT_DOCS_URL',
    strpos($index, '$smarty->assign("PRODUCT_URL", PRODUCT_URL);') !== FALSE
    && strpos($index, '$smarty->assign("PRODUCT_DOCS_URL", PRODUCT_DOCS_URL);') !== FALSE);

require_once "$html/libs/misc.lib.php";
$scratch = sys_get_temp_dir().'/product_links_test_'.getmypid();
@mkdir("$scratch/c", 0700, true);
@mkdir("$scratch/k", 0700, true);

foreach (array('tania', 'tania2', 'tania3', 'farsi_rtl') as $theme) {
    $smarty = getSmarty($theme, $html);
    $smarty->setCompileDir("$scratch/c");
    $smarty->setCacheDir("$scratch/k");
    $smarty->assign('PRODUCT_URL', PRODUCT_URL);
    $smarty->assign('PRODUCT_DOCS_URL', PRODUCT_DOCS_URL);
    $smarty->assign('TlaniaWebsite', 'Website');
    $smarty->assign('DOCUMENTATION', 'Documentation');
    $smarty->assign('VersionDetails', 'Version details');
    $out = @$smarty->fetch("$html/themes/$theme/_common/_menu.tpl");
    check("$theme: website link is PRODUCT_URL", strpos($out, 'href="'.PRODUCT_URL.'" target="_blank" rel="noopener"><i class="fa fa-external-link"></i>Website</a>') !== FALSE);
    check("$theme: documentation link is PRODUCT_DOCS_URL", strpos($out, 'href="'.PRODUCT_DOCS_URL.'" target="_blank" rel="noopener"><i class="fa fa-book"></i>Documentation</a>') !== FALSE);
    check("$theme: no Tlania site link left in the header", stripos($out, 'issabel'.'.org') === FALSE);
    check("$theme: version details and About entries kept",
        strpos($out, 'id="viewDetailsRPMs"') !== FALSE && strpos($out, 'id="dialogabouttlania"') !== FALSE);
    check("$theme: enlacer.js removed", !file_exists("$html/themes/$theme/script/enlacer.js"));
}

$smarty = getSmarty('tania', $html);
$smarty->setCompileDir("$scratch/c");
$smarty->setCacheDir("$scratch/k");
$smarty->assign('PRODUCT_URL', PRODUCT_URL);
$smarty->assign('ABOUT_TLANIA_CONTENT', 'ABOUT-TEXT');
$smarty->assign('WEBPATH', '');
$smarty->assign('THEMENAME', 'tania');
$out = @$smarty->fetch("$html/modules/_tlaniautils/themes/default/_aboutus.tpl");
check('About dialog keeps its text', strpos($out, 'ABOUT-TEXT') !== FALSE);
check('About dialog links the project', strpos($out, "href='".PRODUCT_URL."'") !== FALSE);
check('About dialog carries the credits sentence', strpos($out, 'basado en <a href="https://www.issabel.org"') !== FALSE);
check('About handler assigns PRODUCT_URL',
    strpos(file_get_contents("$html/modules/_tlaniautils/index.php"), "\$smarty->assign('PRODUCT_URL', PRODUCT_URL);") !== FALSE);

check('unused *_warning_authentication.php page removed', glob("$html/*_warning_authentication.php") === array());
check('console MOTD has no Patreon line', stripos(file_get_contents("$repo/additionals/usr/lib/tlania-framework/motd.sh"), 'patreon') === FALSE);

array_map('unlink', glob("$scratch/[ck]/*") ?: array());
@rmdir("$scratch/c"); @rmdir("$scratch/k"); @rmdir($scratch);
print $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
