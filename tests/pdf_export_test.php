<?php
/*
 * PDF export without TCPDF (2026-11-18, GUI functional run on EL10): the
 * EL10 repositories carry no php-tcpdf and the Issabel EL8 package fails
 * the GPG check (SHA1 key refused by the EL10 crypto policy), so every
 * "PDF" export died with HTTP 500 (require_once tcpdf/tcpdf.php). Without
 * TCPDF the grid now answers with a message and the themes hide the link.
 * Usage: php tests/pdf_export_test.php   (run where tcpdf is NOT installed)
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) { $failures++; }
}
$html = dirname(__DIR__).'/framework/html';
$mode = $argv[1] ?? '';
if ($mode === 'export') {
	function _tr($s) { return $s; }
	$arrConf = array('basePath' => $html);
	require $html.'/libs/paloSantoGrid.class.php';
	$rc = new ReflectionClass('paloSantoGrid');
	$g = $rc->newInstanceWithoutConstructor();
	echo 'AVAILABLE='.var_export(paloSantoGrid::pdfExportAvailable(), true)."\n";
	$out = $g->fetchGridPDF();
	echo 'RETURNED='.$out."\n";
	exit(0);
}
if (stream_resolve_include_path('tcpdf/tcpdf.php') !== false) {
	echo "SKIP: TCPDF is installed here; this test covers the missing-TCPDF path\nALL PASS\n";
	exit(0);
}
$out = shell_exec(escapeshellarg(PHP_BINARY).' -d error_reporting=-1 -d display_errors=1 '.escapeshellarg(__FILE__).' export 2>&1');
check('pdfExportAvailable() is false without TCPDF', strpos($out, 'AVAILABLE=false') !== false, trim($out));
check('fetchGridPDF() without TCPDF returns a message instead of a fatal error',
	strpos($out, 'RETURNED=') !== false && stripos($out, 'TCPDF') !== false
	&& strpos($out, 'Fatal error') === false && strpos($out, 'Failed opening required') === false, trim($out));
foreach (glob($html.'/themes/*/_common/_list.tpl') as $tpl) {
	$t = file_get_contents($tpl);
	if (strpos($t, 'exportpdf=yes') === false) { continue; }
	check(basename(dirname(dirname($tpl))).' theme: the PDF link is shown only when PDF export is available',
		preg_match('/\{if \$pdfExportAvailable\}\s*<a href="\{\$url\}&exportpdf=yes/', $t) === 1);
}
echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
