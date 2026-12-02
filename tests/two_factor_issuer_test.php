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
 * El emisor TOTP del inicio de sesión de dos factores proviene de una sola constante,
 * PRODUCT_NAME (configs/default.conf.php; "Tlania" desde el cambio de nombre). El emisor
 * es solo la etiqueta del URI de inscripción otpauth://: la comprobación
 * del inicio de sesión compara únicamente el código calculado a partir del secreto guardado, así que un TOTP inscrito
 * antes del cambio sigue validando.
 * Uso: php tests/two_factor_issuer_test.php
 */
$failures = 0;
function check($name, $ok) { global $failures; echo ($ok ? 'PASS' : 'FAIL').": $name\n"; if (!$ok) $failures++; }
$html = dirname(__DIR__).'/framework/html';

preg_match_all('/^defined\(\'PRODUCT_\w+\'\) \|\| define\(.*\);$/m', file_get_contents("$html/configs/default.conf.php"), $m);
foreach ($m[0] as $line) eval($line);
check('PRODUCT_NAME is defined once in default.conf.php', defined('PRODUCT_NAME') && PRODUCT_NAME === 'Tlania');

$index = file_get_contents("$html/index.php");
preg_match_all('/new TwoFactorAuth\(([^)]*)\)/', $index, $calls);
check('index.php builds TwoFactorAuth twice (code check, login)', count($calls[1]) === 2);
check('every TwoFactorAuth gets PRODUCT_NAME as issuer', count(array_filter($calls[1], function ($a) { return trim($a) !== 'PRODUCT_NAME'; })) === 0);
check('no literal issuer string left', preg_match("/new TwoFactorAuth\\(\\s*['\"]/", $index) === 0);
// el código que se compara depende solo del secreto inscrito (emisor solo como etiqueta)
check('login compares getCode() of the stored secret',
    preg_match('/\$sec\s*=\s*isset\(\$_SESSION\[\'2fa_user\'\]\)\s*\?\s*\$pACL->getTwoFactorSecret\(\$_SESSION\[\'2fa_user\'\]\)/', $index) === 1
    && strpos($index, '$code = ($sec != \'\') ? (string)$tfa->getCode($sec) : \'\';') !== FALSE
    && strpos($index, 'two_factor_attempt($_SESSION, $_POST[\'input_code\'], $code)') !== FALSE);

print $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
