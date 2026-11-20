<?php
/*
 * Los directorios libs/ y configs/ de los módulos solo los incluye con include() el index.php del módulo
 * mediante index.php?menu=...; nada en el front end los solicita por
 * HTTP. 2026-11-18: una petición directa sin autenticar los ejecutaba fuera de contexto
 * (errores fatales/advertencias de PHP en el log, panel-el10 [Pl]). issabel.conf ahora deniega
 * /var/www/html/modules/<module>/libs/ y /configs/ a nivel de Apache.
 * Uso: php tests/httpd_module_libs_test.php [BASE_URL]
 *   BASE_URL (p. ej. https://127.0.0.1:28543) también verifica un servidor en vivo.
 */
$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL'), ": $name", ($ok || $detail === '' ? '' : " ($detail)"), "\n";
    if (!$ok) $failures++;
}

$conf = file_get_contents(dirname(__DIR__).'/additionals/etc/httpd/conf.d/issabel.conf');
$ok = preg_match('#<DirectoryMatch\s+"([^"]+)">(.*?)</DirectoryMatch>#s', $conf, $m)
    && preg_match('#^\s*Require all denied\s*$#m', $m[2]);
check('issabel.conf denies a DirectoryMatch block', (bool)$ok);
if ($ok) {
    $re = '#'.str_replace('#', '\#', $m[1]).'#';
    foreach (array('/var/www/html/modules/vacations/libs/', '/var/www/html/modules/qr_batch/libs/phpqrcode/',
        '/var/www/html/modules/email_accounts/configs/') as $d)
        check("denied: $d", preg_match($re, $d) === 1);
    foreach (array('/var/www/html/modules/vacations/', '/var/www/html/modules/vacations/themes/default/js/',
        '/var/www/html/modules/vacations/images/', '/var/www/html/libs/', '/var/www/html/configs/',
        '/var/www/html/modules/libs/') as $d)
        check("still served: $d", preg_match($re, $d) === 0);
}

$base = $argv[1] ?? '';
if ($base !== '') {
    $code = function ($path) use ($base) {
        $h = @get_headers($base.$path, false, stream_context_create(array(
            'ssl' => array('verify_peer' => false, 'verify_peer_name' => false),
            'http' => array('follow_location' => 0, 'ignore_errors' => true))));
        return $h ? (int)substr($h[0], 9, 3) : 0;
    };
    foreach (array('/modules/vacations/libs/paloSantoVacations.class.php', '/modules/qr_batch/libs/phpqrcode/README') as $p)
        check("live 403: $p", $code($p) == 403, (string)$code($p));
    check('live index.php still answers 200', $code('/index.php') == 200, (string)$code('/index.php'));
}

echo ($failures ? "FAILED: $failures" : 'ALL PASS'), "\n";
exit($failures ? 1 : 0);
