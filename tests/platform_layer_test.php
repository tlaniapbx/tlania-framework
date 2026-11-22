<?php
/*
 * Platform layer (T14.1): TlaniaPlatform reads /usr/share/tlania/platform.d/debian13.conf,
 * a key=value file that is parsed, never included or sourced. Checks:
 * - every key of the contract resolves to its Debian 13 value, in PHP and in the shell twin
 *   (platform.sh) alike;
 * - both parsers read the same fixture (comments, blank lines, '=' inside a value, trailing
 *   space) to the same key/value pairs;
 * - unknown and empty keys are errors that name the key;
 * - as root (faked euid 0) a data file that is not root-owned or is group/world-writable is
 *   refused;
 * - $GLOBALS['TLANIA_PLATFORM'] wins per key; the environment alone changes nothing in PHP;
 * - debian13.conf and the EL10 fixture have the same key set; debian13.conf carries no EL word;
 * - the web stub only loads the root-owned copy.
 * Usage: php tests/platform_layer_test.php
 */
error_reporting(E_ALL);
set_error_handler(function ($no, $str, $file, $line) {
    throw new ErrorException($str, 0, $no, $file, $line);
});
$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL'), ": $name", ($ok || $detail === '' ? '' : " ($detail)"), "\n";
    if (!$ok) $failures++;
}
function throws($fn, $needle = NULL)
{
    try {
        $fn();
    } catch (RuntimeException $e) {
        return is_null($needle) || strpos($e->getMessage(), $needle) !== FALSE;
    }
    return FALSE;
}

$top = dirname(__DIR__);
$class = "$top/additionals/usr/share/tlania/libs/TlaniaPlatform.class.php";
$data = "$top/additionals/usr/share/tlania/platform.d/debian13.conf";
$el10 = "$top/tests/fixtures/platform.d/test-el10.conf";
$parserFixture = "$top/tests/fixtures/platform.d/parser.conf";
$sh = "$top/additionals/usr/share/tlania/platform.sh";
foreach (array($class, $data, $el10, $parserFixture, $sh) as $f) {
    check('file exists: '.substr($f, strlen($top) + 1), is_file($f));
}
if ($failures) {
    echo "$failures FAILED\n";
    exit(1);
}
require_once $class;

$scratch = sys_get_temp_dir().'/platform_layer_test.'.getmypid();
@mkdir($scratch, 0700);

/* The contract: Debian 13 value of every key (T14.1 key table, values from the spikes). */
$expected = array(
    'unit.apache' => 'apache2', 'unit.php_fpm' => 'php8.4-fpm', 'unit.mariadb' => 'mariadb',
    'unit.cron' => 'cron', 'unit.ssh' => 'ssh', 'unit.dhcp4' => 'kea-dhcp4-server',
    'unit.tftp' => 'tftpd-hpa', 'unit.imap' => 'cyrus-imapd', 'unit.postfix' => 'postfix',
    'unit.fail2ban' => 'fail2ban', 'unit.ntp' => 'chrony', 'unit.prosody' => 'prosody',
    'unit.ftp' => 'vsftpd', 'unit.network' => 'NetworkManager', 'unit.asterisk' => 'asterisk',
    'unit.dahdi' => 'dahdi', 'unit.spamd' => 'spamd',
    'dir.apache_conf' => '/etc/apache2/conf-available',
    'dir.php_fpm_confd' => '/etc/php/8.4/fpm/conf.d', 'dir.php_cli_confd' => '/etc/php/8.4/cli/conf.d',
    'dir.php_fpm_pool' => '/etc/php/8.4/fpm/pool.d', 'dir.mariadb_confd' => '/etc/mysql/mariadb.conf.d',
    'dir.php_sessions' => '/var/lib/php/session-asterisk', 'dir.tls' => '/etc/ssl/tlania',
    'dir.cyrus_spool' => '/var/spool/cyrus', 'dir.cyrus_lib' => '/var/lib/cyrus',
    'dir.tftp_root' => '/srv/tftp', 'dir.asterisk_modules' => '/usr/lib/asterisk/modules',
    'dir.roundcube_share' => '/usr/share/roundcube', 'dir.roundcube_etc' => '/etc/roundcube',
    'dir.roundcube_log' => '/var/log/roundcube',
    'file.tls_cert' => '/etc/ssl/tlania/tlania.crt', 'file.tls_key' => '/etc/ssl/tlania/tlania.key',
    'file.prosody_cert' => '/etc/ssl/tlania/prosody.crt', 'file.prosody_key' => '/etc/ssl/tlania/prosody.key',
    'file.ca_bundle' => '/etc/ssl/certs/ca-certificates.crt', 'file.openssl_cnf' => '/etc/ssl/openssl.cnf',
    'file.apache_ssl_vhost' => '/etc/apache2/sites-available/default-ssl.conf',
    'file.apache_error_log' => '/var/log/apache2/error.log', 'file.mail_log' => '/var/log/mail.log',
    'file.php_timezone_ini' => '/etc/php/8.4/mods-available/tlania-timezone.ini',
    'file.sasldb' => '/etc/sasldb2', 'file.sasl_smtpd_conf' => '/etc/postfix/sasl/smtpd.conf',
    'file.imapd_conf' => '/etc/imapd.conf', 'file.cyrus_conf' => '/etc/cyrus.conf',
    'file.tftp_defaults' => '/etc/default/tftpd-hpa', 'file.vsftpd_conf' => '/etc/vsftpd.conf',
    'file.odbc_mariadb_driver' => '/usr/lib/x86_64-linux-gnu/odbc/libmaodbc.so',
    'file.mariadb_socket' => '/run/mysqld/mysqld.sock', 'file.os_release' => '/etc/os-release',
    'file.product_release' => '/etc/tlania-release',
    'file.apt_sources' => '/etc/apt/sources.list.d/tlania.sources',
    'user.php' => 'asterisk', 'group.web' => 'www-data', 'user.cyrus' => 'cyrus', 'group.sasldb' => 'sasl',
    'bin.service_wrapper' => '/usr/sbin/tlania-service', 'bin.reconstruct' => '/usr/lib/cyrus/bin/reconstruct',
    'bin.spamd' => '/usr/sbin/spamd', 'bin.pkg_query' => '/usr/bin/dpkg-query',
    'bin.pkg_manager' => '/usr/bin/apt-get',
    'pkg.tlaniaPBX' => 'tlaniapbx', 'pkg.tlania-email_admin' => 'tlania-email-admin',
    'pkg.tlania-my_extension' => 'tlania-my-extension', 'pkg.tlania-config_helpers' => 'tlania-config-helpers',
    'pkg.asterisk' => 'tlania-asterisk', 'pkg.dahdi' => 'tlania-dahdi-dkms',
    'log.mail_source' => 'journal', 'apt.testing_suite' => 'tlania-13-testing',
);

/* ------------------------------------------------------------------ PHP resolves every key */
$GLOBALS['TLANIA_PLATFORM_FILE'] = $data;
$all = TlaniaPlatform::all();
check('debian13.conf has exactly the contract keys', array_keys($all) == array_keys($expected)
    || (count(array_diff_key($all, $expected)) == 0 && count(array_diff_key($expected, $all)) == 0),
    'extra: '.implode(',', array_keys(array_diff_key($all, $expected))).' missing: '.implode(',', array_keys(array_diff_key($expected, $all))));
foreach ($expected as $k => $v) {
    $got = throws(function () use ($k) { TlaniaPlatform::get($k); }) ? '(exception)' : TlaniaPlatform::get($k);
    check("PHP get('$k') = $v", $got === $v, "got $got");
}
check("unit('apache') = apache2.service", TlaniaPlatform::unit('apache') === 'apache2.service');
check("unit('mariadb') = mariadb.service", TlaniaPlatform::unit('mariadb') === 'mariadb.service');
check("has('unit.apache')", TlaniaPlatform::has('unit.apache') === TRUE);
check("has('unit.nosuch') is FALSE", TlaniaPlatform::has('unit.nosuch') === FALSE);
check("pkg('tlaniaPBX') = tlaniapbx", TlaniaPlatform::pkg('tlaniaPBX') === 'tlaniapbx');
check("pkg('tlania-security') = identity", TlaniaPlatform::pkg('tlania-security') === 'tlania-security');

/* ------------------------------------------------------------------ shell twin agrees */
function sh_dump($sh, $file, array $keys)
{
    $script = '. "$0"; for k in "$@"; do v=$(platform_get "$k") || { echo "$k=(error)"; continue; }; printf "%s=%s|\n" "$k" "$v"; done';
    $cmd = array_merge(array('sh', '-c', $script, $sh), $keys);
    $env = array('PATH' => getenv('PATH'), 'TLANIA_PLATFORM_FILE' => $file);
    $p = proc_open($cmd, array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes, NULL, $env);
    $out = stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    proc_close($p);
    $r = array();
    foreach (explode("|\n", $out) as $line) {
        if ($line === '') continue;
        list($k, $v) = explode('=', $line, 2);
        $r[$k] = $v;
    }
    return $r;
}
$shAll = sh_dump($sh, $data, array_keys($expected));
foreach ($expected as $k => $v) {
    check("shell platform_get $k = PHP value", isset($shAll[$k]) && $shAll[$k] === $all[$k],
        'shell '.(isset($shAll[$k]) ? $shAll[$k] : '(none)'));
}

/* ------------------------------------------------------------------ same parser both sides */
$GLOBALS['TLANIA_PLATFORM_FILE'] = $parserFixture;
$fx = TlaniaPlatform::all();
$fxWant = array('plain.key' => 'value', 'spaced.key' => 'value with spaces',
    'eq.key' => 'a=b=c', 'trail.key' => 'trailing', 'hash.key' => 'not#a comment',
    'indented.key' => 'indented');
check('PHP parses the parser fixture as specified', $fx === $fxWant, json_encode($fx));
$shFx = sh_dump($sh, $parserFixture, array_keys($fxWant));
check('shell parses the parser fixture to the same pairs', $shFx === $fx, json_encode($shFx));

/* ------------------------------------------------------------------ errors name the key */
$GLOBALS['TLANIA_PLATFORM_FILE'] = $data;
check('unknown key throws RuntimeException naming it',
    throws(function () { TlaniaPlatform::get('unit.nosuchthing'); }, 'unit.nosuchthing'));
check('unit() of an unknown name throws naming the key',
    throws(function () { TlaniaPlatform::unit('nosuchthing'); }, 'unit.nosuchthing'));
file_put_contents("$scratch/empty.conf", "unit.empty=\nunit.full=x\n");
$GLOBALS['TLANIA_PLATFORM_FILE'] = "$scratch/empty.conf";
check('empty value throws naming the key',
    throws(function () { TlaniaPlatform::get('unit.empty'); }, 'unit.empty'));
check('has() of an empty value is FALSE', TlaniaPlatform::has('unit.empty') === FALSE);
foreach (array('malformed' => "no equals sign here\n", 'badkey' => "bad key=x\n",
               'dup' => "a.b=1\na.b=2\n") as $n => $text) {
    file_put_contents("$scratch/$n.conf", $text);
    $GLOBALS['TLANIA_PLATFORM_FILE'] = "$scratch/$n.conf";
    check("a $n file is refused", throws(function () { TlaniaPlatform::all(); }));
}
$GLOBALS['TLANIA_PLATFORM_FILE'] = "$scratch/does-not-exist.conf";
check('a missing data file throws naming the key',
    throws(function () { TlaniaPlatform::get('unit.apache'); }, 'unit.apache'));

/* ------------------------------------------------------------------ root ownership rule */
$me = function_exists('posix_geteuid') ? posix_geteuid() : 1000;
copy($data, "$scratch/mode.conf");
foreach (array(0664 => 'group-writable', 0646 => 'world-writable', 0666 => 'group- and world-writable') as $mode => $what) {
    chmod("$scratch/mode.conf", $mode);
    check("$what file refused when euid is 0",
        throws(function () use ($scratch) { TlaniaPlatform::parseFile("$scratch/mode.conf", 0); }, 'writable'));
}
chmod("$scratch/mode.conf", 0644);
if ($me != 0) {
    check('file not owned by root refused when euid is 0',
        throws(function () use ($scratch) { TlaniaPlatform::parseFile("$scratch/mode.conf", 0); }, 'root'));
    check('the same file is accepted for its non-root owner',
        !throws(function () use ($scratch, $me) { TlaniaPlatform::parseFile("$scratch/mode.conf", $me); }));
}
$rootOwned = NULL;
foreach (array('/etc/os-release', '/usr/lib/os-release') as $f) {
    $st = is_file($f) ? stat($f) : FALSE;
    if ($st && $st['uid'] == 0 && !($st['mode'] & 022)) { $rootOwned = $f; break; }
}
if ($rootOwned) {
    check("a root-owned 0644 key=value file ($rootOwned) is accepted when euid is 0",
        !throws(function () use ($rootOwned) { TlaniaPlatform::parseFile($rootOwned, 0); }));
} else {
    echo "SKIP: no root-owned os-release file to prove the accepted case\n";
}

/* ------------------------------------------------------------------ overrides */
$GLOBALS['TLANIA_PLATFORM_FILE'] = $data;
$GLOBALS['TLANIA_PLATFORM'] = array('unit.apache' => 'httpd-test');
check('$GLOBALS[TLANIA_PLATFORM] wins for its key', TlaniaPlatform::get('unit.apache') === 'httpd-test');
check('unit() honours the override', TlaniaPlatform::unit('apache') === 'httpd-test.service');
check('other keys still come from the file', TlaniaPlatform::get('unit.mariadb') === 'mariadb');
$a = TlaniaPlatform::all();
check('all() merges the override', $a['unit.apache'] === 'httpd-test' && $a['unit.cron'] === 'cron');
$GLOBALS['TLANIA_PLATFORM_FILE'] = "$scratch/does-not-exist.conf";
check('an overridden key needs no data file', TlaniaPlatform::get('unit.apache') === 'httpd-test');
$GLOBALS['TLANIA_PLATFORM'] = array('unit.apache' => '');
check('an empty override is an error naming the key',
    throws(function () { TlaniaPlatform::get('unit.apache'); }, 'unit.apache'));
unset($GLOBALS['TLANIA_PLATFORM'], $GLOBALS['TLANIA_PLATFORM_FILE']);

/* The environment alone does not change the PHP result: a child process with only
   TLANIA_PLATFORM_FILE set must not read that file. */
file_put_contents("$scratch/env.conf", "unit.apache=from-environment\n");
$code = 'require '.var_export($class, TRUE).'; try { echo TlaniaPlatform::get("unit.apache"); } catch (RuntimeException $e) { echo "exception"; }';
$p = proc_open(array(PHP_BINARY, '-r', $code), array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes,
    NULL, array('PATH' => getenv('PATH'), 'TLANIA_PLATFORM_FILE' => "$scratch/env.conf",
                'TLANIA_PLATFORM' => 'unit.apache=from-environment'));
$envOut = stream_get_contents($pipes[1]);
stream_get_contents($pipes[2]);
proc_close($p);
check('the environment alone does not change the PHP result', $envOut !== '' && $envOut !== 'from-environment', "got '$envOut'");
check('the class reads no environment variable', !preg_match('/\bgetenv\s*\(|\$_ENV|\$_SERVER/', file_get_contents($class)));
check('the default data file is the installed debian13.conf',
    TlaniaPlatform::DEFAULT_FILE === '/usr/share/tlania/platform.d/debian13.conf');

/* ------------------------------------------------------------------ data file rules */
$GLOBALS['TLANIA_PLATFORM_FILE'] = $el10;
$elAll = TlaniaPlatform::all();
check('debian13.conf and test-el10.conf have the same key set',
    count(array_diff_key($all, $elAll)) == 0 && count(array_diff_key($elAll, $all)) == 0,
    'only debian: '.implode(',', array_keys(array_diff_key($all, $elAll))).' only el10: '.implode(',', array_keys(array_diff_key($elAll, $all))));
check('EL10 fixture: unit.apache = httpd', $elAll['unit.apache'] === 'httpd');
$text = file_get_contents($data);
foreach (array('httpd', '/etc/pki', '/etc/sysconfig', 'lib64', '/etc/php.d', '/etc/php-fpm.d', 'crond',
               'sshd', 'chronyd', 'rpm', 'dnf', 'yum') as $w) {
    check("debian13.conf does not contain '$w'", stripos($text, $w) === FALSE);
}
check('debian13.conf is not executable PHP or shell (no <?php, $(, backtick)',
    strpos($text, '<?') === FALSE && strpos($text, '$(') === FALSE && strpos($text, '`') === FALSE);
unset($GLOBALS['TLANIA_PLATFORM_FILE']);

/* ------------------------------------------------------------------ loaders */
$stub = "$top/framework/html/libs/TlaniaPlatform.class.php";
$stubCode = is_file($stub) ? preg_replace('/^<\?php\s*/', '', trim(preg_replace('#/\*.*?\*/|//[^\n]*#s', '', file_get_contents($stub)))) : '';
check('web stub only requires the root-owned class',
    $stubCode === "require_once '/usr/share/tlania/libs/TlaniaPlatform.class.php';", $stubCode);
$src = file_get_contents($class);
check('the class never includes or evals its data file', !preg_match('/\b(include|require)(_once)?\b[^;]*\$|\beval\s*\(|parse_ini_file/', $src));
check('platform.sh never sources or evals the data file', !preg_match('/^\s*(\.|source|eval)\s/m', file_get_contents($sh)));

array_map('unlink', glob("$scratch/*"));
rmdir($scratch);
echo $failures ? "$failures FAILED\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
