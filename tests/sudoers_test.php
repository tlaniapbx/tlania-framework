<?php
/*
 * The asterisk user (web GUI) may only run root commands through helpers that
 * validate their arguments. A bare "/sbin/service" or "/sbin/chkconfig" lets it
 * run any file as root: "service ../../../var/tmp/x --full-restart" executes
 * /etc/init.d/../../../var/tmp/x (verified uid 0 in the lab).
 */
$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL'), ": $name", ($ok || $detail === '' ? '' : " ($detail)"), "\n";
    if (!$ok) $failures++;
}

$file = dirname(__DIR__).'/additionals/etc/sudoers';
$rules = array();
foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
    $line = trim($line);
    if ($line === '' || $line[0] === '#') continue;
    $rules[] = preg_replace('/\s+/', ' ', $line);
}

foreach ($rules as $r) {
    check("rule is NOPASSWD for asterisk only: $r", strpos($r, 'asterisk ALL = NOPASSWD: ') === 0);
    $cmd = substr($r, strlen('asterisk ALL = NOPASSWD: '));
    check("no bare service/chkconfig: $cmd", !preg_match('#^/sbin/(service|chkconfig)$#', $cmd));
    check("no chkconfig at all: $cmd", strpos($cmd, 'chkconfig') === FALSE);
    if (strpos($cmd, '/sbin/service') === 0) {
        check("service limited to a fixed first argument: $cmd",
            (bool)preg_match('#^/sbin/service (generic-cloexec|issabeldialer) \*$#', $cmd));
    }
}
check('generic-cloexec is allowed (dashboard, port knock, services)',
    in_array('asterisk ALL = NOPASSWD: /sbin/service generic-cloexec *', $rules));

/* generic-cloexec must keep refusing paths and unknown verbs */
$gc = dirname(__DIR__).'/additionals/etc/init.d/generic-cloexec';
foreach (array(array('../../../var/tmp/x', 'start'), array('asterisk', '--full-restart'),
               array('a/b', 'start'), array('-x', 'start'), array('asterisk', 'link')) as $a) {
    $p = proc_open(array('bash', $gc, $a[0], $a[1]), array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
    stream_get_contents($pipes[1]); stream_get_contents($pipes[2]);
    $rc = proc_close($p);
    check("generic-cloexec refuses '{$a[0]} {$a[1]}'", $rc == 2, "rc=$rc");
}

echo $failures ? "$failures FAILED\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
