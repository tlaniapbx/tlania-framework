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
 * Paso de inicio de sesión de dos factores (index.php): el código se compara como cadena en
 * tiempo constante, y tras 5 códigos incorrectos el inicio de sesión 2FA pendiente se descarta
 * de modo que hay que ingresar la contraseña de nuevo (sin intentos ilimitados de adivinar el código).
 * Uso: php tests/two_factor_attempts_test.php
 */
$failures = 0;
function check($name, $ok) { global $failures; echo ($ok ? 'PASS' : 'FAIL').": $name\n"; if (!$ok) $failures++; }

$lib = dirname(__DIR__).'/framework/html/libs/misc.lib.php';
$toks = token_get_all(file_get_contents($lib));
function extract_fn(array $toks, $name) {
    $src = ''; $depth = 0; $in = FALSE;
    for ($i = 0; $i < count($toks); $i++) {
        $t = $toks[$i];
        if (!$in && is_array($t) && $t[0] == T_FUNCTION && is_array($toks[$i + 2]) && $toks[$i + 2][1] === $name) $in = TRUE;
        if (!$in) continue;
        $src .= is_array($t) ? $t[1] : $t;
        if ($t === '{') $depth++;
        if ($t === '}' && --$depth == 0) break;
    }
    return $src;
}
$src = extract_fn($toks, 'two_factor_attempt');
check('two_factor_attempt() exists in misc.lib.php', $src !== '');
if ($src === '') { echo "1 FAILED\n"; exit(1); }
eval($src);
$src2 = extract_fn($toks, 'two_factor_take_tokens');
if ($src2 !== '') eval($src2);

$s = array('2fa_user' => 'admin');
check('right code: ok', two_factor_attempt($s, '123456', '123456') === 'ok');
check('right code clears the counter', !isset($s['2fa_tries']));

$s = array('2fa_user' => 'admin');
check('loose comparison not accepted ("123456.0")', two_factor_attempt($s, '123456.0', '123456') === 'retry');
check('non-string code rejected', two_factor_attempt($s, array('123456'), '123456') === 'retry');
check('empty expected code never matches', two_factor_attempt($s, '', '') === 'retry');

$s = array('2fa_user' => 'admin');
$r = array();
for ($i = 0; $i < 5; $i++) $r[] = two_factor_attempt($s, '000000', '123456');
check('first 4 wrong codes: retry, 5th: locked', $r === array('retry', 'retry', 'retry', 'retry', 'locked'));
check('locked drops the pending 2FA login', !isset($s['2fa_user']) && !isset($s['2fa_tries']));
check('no pending login: locked even with the right code', two_factor_attempt($s, '123456', '123456') === 'locked');

$idx = file_get_contents(dirname(__DIR__).'/framework/html/index.php');
// JWT de pbxapi de un inicio de sesión 2FA: se obtiene con la contraseña, queda pendiente y
// se entrega solo tras el código correcto (el texto plano ya no existe en ese momento)
$s = array('2fa_user' => 'admin', '2fa_tokens' => array('acc', 'ref'));
check('pending tokens are not session tokens before the code', !isset($s['access_token']));
check('right code: ok', two_factor_attempt($s, '123456', '123456') === 'ok');
check('two_factor_take_tokens() exists', function_exists('two_factor_take_tokens'));
if (function_exists('two_factor_take_tokens')) {
    check('right code hands over the pending tokens', two_factor_take_tokens($s) === array('acc', 'ref'));
    check('pending tokens removed once taken', !isset($s['2fa_tokens']));
    $s2 = array();
    check('no pending tokens: empty tokens', two_factor_take_tokens($s2) === array('', ''));
}
$s = array('2fa_user' => 'admin', '2fa_tokens' => array('acc', 'ref'));
for ($i = 0; $i < 5; $i++) two_factor_attempt($s, '000000', '123456');
check('locked drops the pending tokens too', !isset($s['2fa_tokens']));
check('index.php keeps the JWT pending during 2FA and hands it over',
    strpos($idx, "\$_SESSION['2fa_tokens'] = ") !== FALSE && strpos($idx, 'two_factor_take_tokens($_SESSION)') !== FALSE);
check('index.php uses two_factor_attempt()', strpos($idx, 'two_factor_attempt($_SESSION') !== FALSE);
check('index.php no longer compares the code with ==', strpos($idx, "\$_POST['input_code']==\$code") === FALSE);

echo $failures ? "$failures FAILED\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
