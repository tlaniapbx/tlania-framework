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
 * El usuario asterisk (GUI web) puede ejecutar comandos de root solo mediante ayudantes que validan sus
 * argumentos. Un "/sbin/service" o "/sbin/chkconfig" sin restricciones le permitía ejecutar cualquier archivo como root:
 * "service ../../../var/tmp/x --full-restart" ejecuta /etc/init.d/../../../var/tmp/x (uid 0,
 * verificado en el laboratorio). Los servicios pasan por /usr/sbin/tlania-service, permitido por una
 * sola regla de expresión regular anclada (sudo >= 1.9.10) sobre un nombre de unidad simple y una lista corta de verbos.
 * Uso: php tests/sudoers_test.php
 */
$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL'), ": $name", ($ok || $detail === '' ? '' : " ($detail)"), "\n";
    if (!$ok) $failures++;
}

$top = dirname(__DIR__);
$file = "$top/additionals/etc/sudoers";
$prefix = 'asterisk ALL = NOPASSWD: ';
$rules = array();
$lines = array();
foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
    $line = trim($line);
    if ($line === '' || $line[0] === '#') continue;
    $lines[] = $line;
    $rules[] = preg_replace('/\s+/', ' ', $line);
}

$commands = array();
foreach ($rules as $r) {
    check("rule is NOPASSWD for asterisk only: $r", strpos($r, $prefix) === 0);
    $cmd = substr($r, strlen($prefix));
    check("no bare service/chkconfig: $cmd", !preg_match('#^/sbin/(service|chkconfig)$#', $cmd));
    check("no chkconfig at all: $cmd", strpos($cmd, 'chkconfig') === FALSE);
    check("no /sbin/service rule any more: $cmd", strpos($cmd, '/sbin/service') !== 0);
    check("no generic-cloexec word: $cmd", strpos($cmd, 'generic-cloexec') === FALSE);
    check("no wildcard argument list: $cmd", strpos($cmd, '*') === FALSE || preg_match('#^\S+ \^.*\$$#', $cmd));
    foreach (array_map('trim', explode(',', $cmd)) as $c) $commands[] = $c;
}
foreach ($lines as $l) {
    check("no SETENV tag: $l", stripos($l, 'SETENV') === FALSE);
    check("no Defaults line (env_keep etc.): $l", stripos($l, 'Defaults') !== 0);
    check("TLANIA_PLATFORM_FILE never kept: $l", strpos($l, 'TLANIA_PLATFORM') === FALSE);
}

/* La lista ordenada de comandos antes y después de esa regla difiere solo en las líneas del servicio. */
$wrapperRule = '/usr/sbin/tlania-service ^[A-Za-z0-9_.@][A-Za-z0-9_.@-]* (start|stop|restart|reload|status|enable|disable|is-active|is-enabled)$';
$before = array(
    '/sbin/shutdown',
    '/sbin/service ^generic-cloexec [A-Za-z0-9_.@][A-Za-z0-9_.@-]* (start|stop|restart|reload|status|enable|disable|is-active|is-enabled)$',
    '/sbin/service tlaniadialer start', '/sbin/service tlaniadialer stop',
    '/sbin/service tlaniadialer restart', '/sbin/service tlaniadialer status',
    '/usr/sbin/tlania-helper',
);
$removed = array_values(array_filter($before, function ($c) { return strpos($c, '/sbin/service ') === 0; }));
$want = array_values(array_diff($before, $removed));
$want[] = $wrapperRule;
sort($want);
$got = $commands;
sort($got);
check('sorted command list = before minus the /sbin/service lines plus the tlania-service rule',
    $got === $want, implode(' | ', $got));
check('/sbin/shutdown and /usr/sbin/tlania-helper unchanged',
    in_array('/sbin/shutdown', $commands, TRUE) && in_array('/usr/sbin/tlania-helper', $commands, TRUE));

/* coincidencia de sudo para "<comando> <args>": una lista de argumentos que empieza con ^ y termina con $ es
   una expresión regular extendida sobre los argumentos unidos por espacios; cualquier otra coincide literalmente */
function command_allowed($command, $args)
{
    global $commands;
    foreach ($commands as $c) {
        $parts = explode(' ', $c, 2);
        if ($parts[0] !== $command) continue;
        $spec = isset($parts[1]) ? $parts[1] : '';
        if ($spec !== '' && $spec[0] === '^') {
            if (preg_match('#'.str_replace('#', '\#', $spec).'#', $args)) return TRUE;
        } elseif ($spec === '' || $spec === $args) {
            return TRUE;
        }
    }
    return FALSE;
}
function service_allowed($args)
{
    return command_allowed('/usr/sbin/tlania-service', $args);
}
foreach (array('asterisk status', 'asterisk restart', 'httpd restart', 'apache2 reload', 'mysqld restart',
               'fail2ban restart', 'sshd is-active', 'tlania-portknock enable') as $a) {
    check("sudo allows: tlania-service $a", service_allowed($a));
}
foreach (array('../../../var/tmp/x --full-restart', 'x ../../../var/tmp/x --full-restart',
               'asterisk status --full-restart', 'asterisk ../x', '-x status', 'a/b status',
               'asterisk link', 'asterisk edit', 'asterisk mask', 'asterisk unmask', 'asterisk daemon-reload',
               'asterisk status x', 'asterisk restart now', 'asterisk', '') as $a) {
    check("sudo refuses: tlania-service $a", !service_allowed($a));
}
foreach (array('generic-cloexec asterisk status', 'tlaniadialer start', '../../../var/tmp/x --full-restart') as $a) {
    check("sudo refuses: /sbin/service $a", !command_allowed('/sbin/service', $a));
}

/* el propio tlania-service rechaza rutas y verbos desconocidos (es la guarda real: sudo une los
   argumentos con espacios, así que un solo argumento "asterisk status" también coincide con la regla anterior) */
$ts = "$top/additionals/usr/sbin/tlania-service";
foreach (array(array('../../../var/tmp/x', 'start'), array('asterisk', '--full-restart'),
               array('a/b', 'start'), array('-x', 'start'), array('asterisk', 'link'),
               array('asterisk', 'edit'), array('asterisk', 'mask'), array('asterisk status', ''),
               array('fail2ban', 'stop'), array('nftables', 'disable'), array('tlania-firewall', 'stop')) as $a) {
    if (!is_file($ts)) { check("tlania-service refuses '{$a[0]} {$a[1]}'", FALSE, 'missing'); continue; }
    $p = proc_open(array('bash', $ts, $a[0], $a[1]), array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
    stream_get_contents($pipes[1]); stream_get_contents($pipes[2]);
    $rc = proc_close($p);
    check("tlania-service refuses '{$a[0]} {$a[1]}'", $rc == 2, "rc=$rc");
}

/* additionals/utilities/sudo-config.sh (ayudante de configuración manual) no agrega ninguna regla fuera del archivo
   sudoers: ni /sbin/service sin restricciones ni generic-cloexec */
$cfg = "$top/additionals/utilities/sudo-config.sh";
$cfgText = is_file($cfg) ? file_get_contents($cfg) : '';
check('sudo-config.sh exists', $cfgText !== '');
check('sudo-config.sh adds no /sbin/service rule', strpos($cfgText, '/sbin/service') === FALSE);
check('sudo-config.sh never mentions generic-cloexec', strpos($cfgText, 'generic-cloexec') === FALSE);
preg_match_all('#NOPASSWD:\s*([^\s"\x27]+)#', $cfgText, $m);
foreach (array_unique($m[1]) as $c) {
    check("sudo-config.sh only adds a command of the sudoers file: $c", in_array($c, $commands, TRUE));
}

/* comprobación de sintaxis con visudo */
$visudo = NULL;
foreach (array('/usr/sbin/visudo', '/usr/bin/visudo', '/sbin/visudo') as $v) {
    if (is_executable($v)) {
        $visudo = $v;
        break;
    }
}
if (is_null($visudo)) {
    echo "SKIP: visudo -cf additionals/etc/sudoers (visudo is not installed here)\n";
} else {
    $p = proc_open(array($visudo, '-cf', $file), array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
    $out = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
    $rc = proc_close($p);
    check('visudo -cf additionals/etc/sudoers', $rc == 0, trim($out));
}

echo $failures ? "$failures FAILED\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
