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
 * PBX-007 (validación de beta.1): «OK» se traducía como «OK» en unas páginas y como «Aceptar» en otras.
 * Decisión del responsable: en la interfaz en español «OK» se traduce como «Aceptar». Ningún es.lang del
 * repositorio puede traducir la clave «OK»/«Ok» como «OK»/«Ok»; otras traducciones elegidas a propósito se
 * conservan. Los valores de protocolo que el código compara (el estado JSON 'OK' de paloSantoJSON) no pasan
 * por _tr() y no están en los catálogos.
 *
 * Uso: php tests/lang_es_ok_aceptar_test.php   (termina con 1 ante cualquier FAIL)
 */
error_reporting(E_ALL);

$top = dirname(__DIR__);
$fails = 0; $files = 0;

/* clave => texto de un catálogo PHP ($arrLang, $arrLangModule o $arrLangMenu) */
function catalog($file)
{
    $arrLang = $arrLangModule = $arrLangMenu = NULL;
    unset($GLOBALS['arrLang'], $GLOBALS['arrLangModule'], $GLOBALS['arrLangMenu']);
    include $file;
    $out = array();
    foreach (array($arrLang, $arrLangModule, $arrLangMenu, $GLOBALS['arrLang'] ?? NULL,
                   $GLOBALS['arrLangModule'] ?? NULL, $GLOBALS['arrLangMenu'] ?? NULL) as $a) {
        if (is_array($a)) $out = $a + $out;
    }
    unset($GLOBALS['arrLang'], $GLOBALS['arrLangModule'], $GLOBALS['arrLangMenu']);
    return $out;
}

$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($top, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    $path = $f->getPathname();
    $rel = substr($path, strlen($top) + 1);
    if ($f->getFilename() !== 'es.lang' || preg_match('#^(\.git|\.claude|debian/tlania-[^/]+|tests|ci-out)/#', $rel)) continue;
    $files++;
    foreach (catalog($path) as $key => $text) {
        if (is_string($text) && strtolower((string)$key) === 'ok' && strtolower($text) === 'ok') {
            echo "FAIL: $rel: \"$key\" => \"$text\" (debe ser «Aceptar»)\n";
            $fails++;
        }
    }
}
if ($files == 0) { echo "FAIL: no es.lang found\n"; $fails++; }

$utils = catalog("$top/framework/html/modules/_tlaniautils/lang/es.lang");
if (($utils['OK'] ?? NULL) !== 'Aceptar') {
    echo "FAIL: _tlaniautils/lang/es.lang: \"OK\" => \"".($utils['OK'] ?? '')."\" (debe ser «Aceptar»)\n";
    $fails++;
}

echo $fails ? "lang_es_ok_aceptar_test: $fails failed\n" : "lang_es_ok_aceptar_test: all passed ($files catalogs)\n";
exit($fails ? 1 : 0);
