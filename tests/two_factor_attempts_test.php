<?php
/*
 * Two-factor login step (index.php): the code is compared as a string in
 * constant time, and after 5 wrong codes the pending 2FA login is dropped so
 * the password has to be entered again (no unlimited code guessing).
 * Usage: php tests/two_factor_attempts_test.php
 */
$failures = 0;
function check($name, $ok) { global $failures; echo ($ok ? 'PASS' : 'FAIL').": $name\n"; if (!$ok) $failures++; }

$lib = dirname(__DIR__).'/framework/html/libs/misc.lib.php';
$toks = token_get_all(file_get_contents($lib));
$src = ''; $depth = 0; $in = FALSE;
for ($i = 0; $i < count($toks); $i++) {
    $t = $toks[$i];
    if (!$in && is_array($t) && $t[0] == T_FUNCTION && is_array($toks[$i + 2]) && $toks[$i + 2][1] === 'two_factor_attempt') $in = TRUE;
    if (!$in) continue;
    $src .= is_array($t) ? $t[1] : $t;
    if ($t === '{') $depth++;
    if ($t === '}' && --$depth == 0) break;
}
check('two_factor_attempt() exists in misc.lib.php', $src !== '');
if ($src === '') { echo "1 FAILED\n"; exit(1); }
eval($src);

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
check('index.php uses two_factor_attempt()', strpos($idx, 'two_factor_attempt($_SESSION') !== FALSE);
check('index.php no longer compares the code with ==', strpos($idx, "\$_POST['input_code']==\$code") === FALSE);

echo $failures ? "$failures FAILED\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
