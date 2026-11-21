<?php
/*
 * pbxapi must not send Fat-Free stack traces (file paths, code) to clients: DEBUG
 * is 0 unless /etc/issabel.conf sets pbxapidebug=1..3 (T4.14 of the Tlania plan).
 * Run: php tests/pbxapi_debug_test.php
 */
$src = file_get_contents(dirname(__DIR__).'/framework/html/pbxapi/index.php');
$fail = 0;
function check($ok, $label) { global $fail; print ($ok ? 'PASS' : 'FAIL').": $label\n"; if (!$ok) $fail++; }
check(!preg_match("/set\\(\\s*'DEBUG'\\s*,\\s*[1-9]/", $src), 'no hard-coded non-zero DEBUG level');
check(preg_match("/set\\(\\s*'DEBUG'\\s*,[^;]*pbxapidebug/", $src) === 1, 'DEBUG comes from pbxapidebug in /etc/issabel.conf');
$posConf = strpos($src, 'parse_conf("/etc/issabel.conf")');
$posDebug = strpos($src, "set('DEBUG'");
check($posConf !== FALSE && $posDebug !== FALSE && $posConf < $posDebug, 'the configuration is read before DEBUG is set');
check(strpos($src, "throw new RuntimeException('Missing pbxapijwtsecret") !== FALSE, 'JWT secret check kept (previous behaviour)');
exit($fail ? 1 : 0);
