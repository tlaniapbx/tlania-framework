<?php
/*
 * Pruebas de regresión para los defectos encontrados en la ejecución funcional de la interfaz en
 * AlmaLinux 10 / PHP 8.5 (docker/tests/gui_functional_a.sh):
 *  - _issabelutils versionRPM: las líneas de /etc/redhat-release sin un número fijo
 *    de palabras ("AlmaLinux release 10.2 (Lavender Lion)") generaban
 *    advertencias "Undefined array key";
 *  - translateDate(): un nombre de mes desconocido generaba "Undefined variable
 *    $numMonth" (filtros de fecha de time_config, voicemail y reportes);
 *  - userlist: un usuario sin el privilegio create/editany obtenía un
 *    ArgumentCountError fatal de listUsers() en lugar del mensaje "not allowed";
 *  - group_permission: un filter_group desconocido generaba "Undefined array key";
 *  - registration: los campos de formulario omitidos llegaban a trim(NULL) (obsoleto).
 *
 * Ejecutar: php tests/gui_functional_test.php
 * Imprime PASS/FAIL por cada verificación y termina con 1 si alguna falla. No se escriben
 * archivos temporales.
 */

error_reporting(E_ALL);
ini_set('display_errors', 'stderr');

$HTML = dirname(__DIR__).'/framework/html';
$failures = 0;

// Se registra toda advertencia/obsolescencia de PHP generada por el código bajo prueba
$phpErrors = array();
set_error_handler(function ($no, $str, $file, $line) use (&$phpErrors) {
    $phpErrors[] = "$str at $file:$line";
    return TRUE;
});

function check($bCondition, $sLabel)
{
    global $failures;
    print ($bCondition ? 'PASS' : 'FAIL').": $sLabel\n";
    if (!$bCondition) $failures++;
}

/* Llamadas a $function en $file: lista de cantidades de argumentos (comas de nivel superior). */
function call_arities($file, $function)
{
    $tokens = token_get_all(file_get_contents($file));
    $result = array();
    $n = count($tokens);
    for ($i = 0; $i < $n; $i++) {
        if (!is_array($tokens[$i]) || $tokens[$i][0] != T_STRING || $tokens[$i][1] != $function)
            continue;
        // omitir la declaración "function name("
        $j = $i - 1;
        while ($j >= 0 && is_array($tokens[$j]) && $tokens[$j][0] == T_WHITESPACE) $j--;
        if ($j >= 0 && is_array($tokens[$j]) && $tokens[$j][0] == T_FUNCTION) continue;
        $k = $i + 1;
        while ($k < $n && is_array($tokens[$k]) && $tokens[$k][0] == T_WHITESPACE) $k++;
        if ($k >= $n || $tokens[$k] !== '(') continue;
        $depth = 0; $args = 0; $empty = TRUE;
        for ($k++; $k < $n; $k++) {
            $t = $tokens[$k];
            if ($t === '(' || $t === '[' || $t === '{') $depth++;
            elseif ($t === ')' || $t === ']' || $t === '}') {
                if ($depth == 0) break;
                $depth--;
            } elseif ($t === ',' && $depth == 0) $args++;
            if (!(is_array($t) && $t[0] == T_WHITESPACE)) $empty = FALSE;
        }
        $result[] = $empty ? 0 : $args + 1;
    }
    return $result;
}

/* 1. versionRPM: análisis de /etc/redhat-release */
require_once "$HTML/modules/_issabelutils/libs/issabelutils.lib.php";
$bParser = function_exists('issabelutils_parse_release');
check($bParser, 'issabelutils: release parser exists (no inline fixed-word parsing)');
if ($bParser) {
    $phpErrors = array();
    $cases = array(
        "AlmaLinux release 10.2 (Lavender Lion)\n" => array('AlmaLinux release (Lavender Lion)', '10', '2'),
        'Rocky Linux release 8.10 (Green Obsidian)' => array('Rocky Linux release (Green Obsidian)', '8', '10'),
        'CentOS Linux release 7.9.2009 (Core)'      => array('CentOS Linux release (Core)', '7', '9'),
        'Fedora release 42'                         => array('Fedora release', '42', ''),
        ''                                          => array('', '', ''),
    );
    foreach ($cases as $line => $expected) {
        check(issabelutils_parse_release($line) === $expected,
            'issabelutils: "'.trim($line).'" -> '.json_encode($expected));
    }
    check(count($phpErrors) == 0, 'issabelutils: no PHP warnings while parsing'.
        (count($phpErrors) ? ' ('.$phpErrors[0].')' : ''));
}

/* 2. translateDate() */
require_once "$HTML/libs/misc.lib.php";
$phpErrors = array();
check(translateDate('9 Dec 2006') === '2006-12-9', 'translateDate: "9 Dec 2006" -> 2006-12-9');
check(translateDate('18 Nov 2026') === '2026-11-18', 'translateDate: "18 Nov 2026" -> 2026-11-18');
check(translateDate('99 Foo 2026') === FALSE, 'translateDate: unknown month name -> FALSE');
check(translateDate('garbage') === FALSE, 'translateDate: no date -> FALSE (unchanged)');
check(count($phpErrors) == 0, 'translateDate: no PHP warnings'.
    (count($phpErrors) ? ' ('.$phpErrors[0].')' : ''));

/* 3. userlist: cada llamada a listUsers() pasa los 5 parámetros declarados */
$arities = call_arities("$HTML/modules/userlist/index.php", 'listUsers');
check(count($arities) >= 3, 'userlist: listUsers() calls found ('.count($arities).')');
check(count($arities) > 0 && count(array_diff($arities, array(5))) == 0,
    'userlist: every listUsers() call has 5 arguments ('.implode(',', $arities).')');

/* 4. group_permission: filter_group se verifica contra la lista de grupos */
$src = file_get_contents("$HTML/modules/group_permission/index.php");
$p1 = strpos($src, "getParameter('filter_group')");
$p2 = strpos($src, '$sNombreGrupo = ');
$between = ($p1 !== FALSE && $p2 !== FALSE && $p2 > $p1) ? substr($src, $p1, $p2 - $p1) : '';
check($between !== '' && preg_match('/isset\(\$\w+\[.filter_group.\]\[.INPUT_EXTRA_PARAM.\]\[\$id_group\]\)/', $between) === 1,
    'group_permission: unknown filter_group falls back before the group name lookup');

/* 5. registration: sin trim() de un getParameter() posiblemente NULL */
check(preg_match('/trim\(\s*getParameter\(/', file_get_contents("$HTML/modules/registration/index.php")) === 0,
    'registration: getParameter() values are cast to string before trim()');

print $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
