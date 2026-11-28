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
 * A prefix test written as substr($s, 0, N) == 'literal' only works while N is the length of
 * the literal. The Phase 6 rename shortened literals (one letter less), which left
 * _tlaniautils comparing 8 characters with the 7-character 'tlania-' prefix: the About
 * dialog's package list lost every tlania-* package. Every such comparison in the shipped
 * PHP must use the literal's own length (or str_starts_with).
 * Usage: php tests/prefix_length_test.php
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '') { global $failures; echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " ($detail)")."\n"; if (!$ok) $failures++; }
$repo = dirname(__DIR__);

$files = array();
foreach (array("$repo/framework/html", "$repo/additionals") as $dir) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        $p = $f->getPathname();
        if (preg_match('#/libs/(smarty|tcpdf)/|/pbxapi/lib/#', $p)) continue;   // vendored
        $src = @file_get_contents($p);
        if ($src !== FALSE && strpos($src, '<?php') !== FALSE) $files[$p] = $src;
    }
}
check('PHP sources found', count($files) > 50, count($files).' files');

$re = '/substr\(\s*[^,()]+,\s*0\s*,\s*(\d+)\s*\)\s*[!=]==?\s*([\'"])([^\'"]*)\2/';
$bad = array();
$seen = 0;
foreach ($files as $p => $src) {
    if (!preg_match_all($re, $src, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) continue;
    foreach ($m as $hit) {
        $seen++;
        if ((int)$hit[1][0] !== strlen($hit[3][0])) {
            $line = substr_count(substr($src, 0, $hit[0][1]), "\n") + 1;
            $bad[] = substr($p, strlen($repo) + 1).":$line ".$hit[0][0];
        }
    }
}
check('substr(..., 0, N) == literal comparisons found to check', $seen > 0, "$seen");
check('every substr(..., 0, N) == literal uses N = strlen(literal)', count($bad) == 0, implode('; ', $bad));

$lib = $files["$repo/framework/html/modules/_tlaniautils/libs/tlaniautils.lib.php"] ?? '';
check("_tlaniautils lists the tlania-* packages by their prefix", strpos($lib, "str_starts_with(\$packageName, 'tlania-')") !== FALSE);

exit($failures ? 1 : 0);
