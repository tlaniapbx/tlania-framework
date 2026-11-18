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
$serviceRules = array();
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
        /* "service <fixed> *" is not enough: "*" matches any number of
           arguments and service re-reads "X --full-restart" as the service
           name, so the arguments must be pinned exactly or by an anchored regex */
        check("service rule has no wildcard: $cmd", strpos($cmd, '*') === FALSE
            || preg_match('#^/sbin/service \^.*\$$#', $cmd));
        $serviceRules[] = substr($cmd, strlen('/sbin/service '));
    }
}

/* sudo matching for "/sbin/service <args>": an argument list starting with ^
   and ending with $ is an extended regex over the joined arguments, anything
   else must match literally */
function service_allowed($args)
{
    global $serviceRules;
    foreach ($serviceRules as $r) {
        foreach (array_map('trim', explode(',', $r)) as $alt) {
            $alt = preg_replace('#^/sbin/service #', '', $alt);
            if ($alt !== '' && $alt[0] === '^') {
                if (preg_match('#'.str_replace('#', '\#', $alt).'#', $args)) return TRUE;
            } elseif ($alt === $args) {
                return TRUE;
            }
        }
    }
    return FALSE;
}
foreach (array('generic-cloexec asterisk status', 'generic-cloexec issabeldialer start',
               'generic-cloexec fail2ban restart', 'generic-cloexec sshd is-active',
               'issabeldialer start', 'issabeldialer stop') as $a) {
    check("sudo allows: service $a", service_allowed($a));
}
foreach (array('generic-cloexec ../../../var/tmp/x --full-restart',
               'generic-cloexec x ../../../var/tmp/x --full-restart',
               'generic-cloexec asterisk status --full-restart', 'generic-cloexec asterisk ../x',
               'generic-cloexec -x status', 'generic-cloexec a/b status',
               'issabeldialer ../../x --full-restart', 'issabeldialer start --full-restart',
               '../../../var/tmp/x --full-restart') as $a) {
    check("sudo refuses: service $a", !service_allowed($a));
}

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
