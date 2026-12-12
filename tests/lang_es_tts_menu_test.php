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
 * La entrada «Text to Speech» del menú de Tlania (tlania-pbx, sustituye a Festival y abre los Mensajes de voz
 * sintetizada) debe mostrarse en español como «Texto a voz».
 *
 * Uso: php tests/lang_es_tts_menu_test.php   (termina con 1 ante cualquier FAIL)
 */
$arrLang = array();
include __DIR__ . '/../framework/html/lang/es.lang';
$fail = 0;
$got = isset($arrLang['Text to Speech']) ? $arrLang['Text to Speech'] : null;
if ($got === 'Texto a voz') {
    echo "PASS: es.lang translates the Tlania menu entry \"Text to Speech\"\n";
} else {
    echo "FAIL: es.lang translates the Tlania menu entry \"Text to Speech\" -- got " . var_export($got, true) . "\n";
    $fail = 1;
}
exit($fail);
