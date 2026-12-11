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
 * Las dos páginas del código de autenticación de dos factores (framework/html/index.php: código
 * errado y primer formulario después de la contraseña) usan el mismo tema que el resto de la
 * consola: el que resuelve load_theme() en $arrConf['mainTheme'], con tlania como respaldo. Antes
 * fijaban THEMENAME a 'tania3', un tema que ya no se instala.
 * Uso: php tests/two_factor_theme_test.php
 */
$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL'), ": $name", ($ok || $detail === '' ? '' : " ($detail)"), "\n";
    if (!$ok) $failures++;
}

$src = file_get_contents(dirname(__DIR__).'/framework/html/index.php');
check('index.php is readable', $src !== FALSE);

// Cada página 2FA termina en display("modules/sec_2fa/templates/default/2fa.tpl"); su THEMENAME
// es la última asignación antes de esa llamada.
$pages = preg_split('#\$smarty->display\("modules/sec_2fa/templates/default/2fa\.tpl"\);#', $src);
array_pop($pages);
check('index.php renders the two 2FA pages', count($pages) === 2, count($pages).' found');
foreach ($pages as $i => $before) {
    preg_match_all('/\$smarty->assign\("THEMENAME",\s*([^;]+)\);/', $before, $m);
    $expr = trim(end($m[1]));
    $n = $i + 1;
    check("2FA page $n: THEMENAME is not a fixed theme name", !preg_match('/^[\'"]/', $expr), $expr);
    check("2FA page $n: THEMENAME is the resolved theme", $expr === '$twoFactorTheme', $expr);
}

// $twoFactorTheme sale del tema resuelto por load_theme() y cae en tlania si está vacío
check('the 2FA theme comes from $arrConf[\'mainTheme\'] with tlania as fallback',
    (bool)preg_match('/\$twoFactorTheme\s*=\s*empty\(\$arrConf\[\'mainTheme\'\]\)\s*\?\s*\'tlania\'\s*:\s*\$arrConf\[\'mainTheme\'\];/', $src));
check('index.php names no retired theme', !preg_match('/[\'"]tania[23]?[\'"]/', $src));

echo $failures ? "$failures FAILED\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
