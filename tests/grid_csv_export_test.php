<?php
/*
 * Grid CSV export (paloSantoGrid::fetchGridCSV), used by every report that
 * offers "Export CSV" (missed_calls, billing, CDR-based reports...).
 * - 2026-11-18: cells were written as "value", without doubling the quotes
 *   inside the value, so a caller ID such as a"b,c broke the row; and text
 *   that reaches the reports from outside callers (caller ID, names) could
 *   start with = + - @, which spreadsheets run as a formula
 *   (=HYPERLINK(...), CSV/formula injection, OWASP "CSV Injection").
 * - Every cell is now quoted with inner quotes doubled (RFC 4180), and a cell
 *   that starts with = + - @ TAB or CR gets a leading ' so it stays text.
 *   Plain numbers (-12, +15551234567, 3.5e2) are not formulas and are kept.
 * - The rest of the layout is unchanged: LF line ends, every cell followed
 *   by a comma, header row first.
 * Usage: php tests/grid_csv_export_test.php [path/to/html]
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) { $failures++; }
}
$html = $argv[1] ?? dirname(__DIR__).'/framework/html';

$errors = array();
set_error_handler(function ($no, $str, $file, $line) use (&$errors) {
	// header() after the PASS lines: a CLI artifact, not a grid problem
	if (strpos($str, 'Cannot modify header information') === 0) return true;
	$errors[] = "$no: $str at $file:$line";
	return true;
});
$arrConf = array('basePath' => $html);
require $html.'/libs/misc.lib.php';
require $html.'/libs/paloSantoGrid.class.php';

$scratch = sys_get_temp_dir().'/grid_csv_test_'.getmypid();
@mkdir("$scratch/c", 0700, true);
@mkdir("$scratch/k", 0700, true);

function export_csv($html, $scratch, $columns, $rows) {
	$smarty = getSmarty('tania3', $html);
	$smarty->setCompileDir("$scratch/c");
	$smarty->setCacheDir("$scratch/k");
	$g = new paloSantoGrid($smarty);
	$g->setNameFile_Export('Report');
	ob_start();     // fetchGridCSV discards the page buffer first
	ob_start();
	$out = $g->fetchGridCSV(array('columns' => $columns), $rows);
	ob_end_clean();
	return $out;
}
/* Minimal RFC 4180 reader for the checks below. */
function parse_csv($s) {
	$rows = array();
	$fh = fopen('php://memory', 'w+');
	fwrite($fh, $s);
	rewind($fh);
	while (($r = fgetcsv($fh, 0, ',', '"', '')) !== false) {
		if ($r === array(null)) continue;
		$rows[] = $r;
	}
	return $rows;
}

$cols = array(array('name' => 'Date'), array('name' => 'Source'), array('name' => 'Destination'));

/* 1. Benign data: byte-identical to the legacy listcsv.tpl output. */
$out = export_csv($html, $scratch, $cols, array(
	array('18-Nov-2026 06:27:31', '2001', 'UNKNOWN'),
	array('18-Nov-2026 05:12:09', '600', 'José Núñez'),
));
$legacy = "\"Date\",\"Source\",\"Destination\",\n"
	."\"18-Nov-2026 06:27:31\",\"2001\",\"UNKNOWN\",\n"
	."\"18-Nov-2026 05:12:09\",\"600\",\"José Núñez\",\n";
check('benign rows keep the legacy layout byte for byte', $out === $legacy, var_export($out, true));

/* 2. Quotes and commas inside a value are escaped (RFC 4180). */
$out = export_csv($html, $scratch, $cols, array(array('d', 'a"b,c', "line1\nline2")));
$p = parse_csv($out);
check('cell with quote and comma stays one field', isset($p[1]) && $p[1][1] === 'a"b,c', var_export($p, true));
check('cell with a newline stays one field', isset($p[1]) && $p[1][2] === "line1\nline2", var_export($p, true));
check('row keeps its field count', isset($p[1]) && count($p[1]) === 4, var_export($p, true));
check('quote doubled in the raw output', strpos($out, '"a""b,c",') !== false, $out);

/* 3. Formula injection guard. */
$evil = array('=HYPERLINK("http://evil.example","x")', '+1+cmd|\' /C calc\'!A0', '-2+3', '@SUM(1+1)', "\t=1+1", "\r=1+1");
$out = export_csv($html, $scratch, array(array('name' => 'v')), array_map(function ($v) { return array($v); }, $evil));
$p = parse_csv($out);
foreach ($evil as $i => $v) {
	$cell = $p[$i + 1][0] ?? null;
	check('formula neutralised: '.addcslashes($v, "\t\r"), $cell === "'".$v, var_export($cell, true));
}

/* 4. Numbers and ordinary text are not altered. */
$plain = array('-12', '+15551234567', '-3.75', '1e5', '0', 'UNKNOWN', 'a=b', '', 'Núñez');
$out = export_csv($html, $scratch, array(array('name' => 'v')), array_map(function ($v) { return array($v); }, $plain));
$p = parse_csv($out);
foreach ($plain as $i => $v) {
	$cell = $p[$i + 1][0] ?? null;
	check("value kept as is: '$v'", $cell === $v, var_export($cell, true));
}
/* Non-string cells (int, float, NULL) and a header with a formula. */
$out = export_csv($html, $scratch, array(array('name' => '=cmd'), array('name' => 'n')), array(array(-5, null)));
$p = parse_csv($out);
check('header cells are guarded too', isset($p[0]) && $p[0][0] === "'=cmd", var_export($p, true));
check('negative int kept, NULL is empty', isset($p[1]) && $p[1][0] === '-5' && $p[1][1] === '', var_export($p, true));

/* 5. A row shorter than the header does not raise notices. */
export_csv($html, $scratch, $cols, array(array('only one')));
check('no PHP notice or warning', count($errors) == 0, implode("\n  ", $errors));

exec('rm -rf '.escapeshellarg($scratch));
echo ($failures ? "FAILED: $failures" : 'ALL PASS')."\n";
exit($failures ? 1 : 0);
