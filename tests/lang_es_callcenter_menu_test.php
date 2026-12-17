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
 * Los títulos del menú del Call Center que tlania-callcenter registra en inglés (menu.xml) deben mostrarse en
 * español; el menú los traduce con el catálogo general del framework. Las pausas del agente se llaman
 * «pausas», como en todas las pantallas del Call Center.
 *
 * Uso: php tests/lang_es_callcenter_menu_test.php   (termina con 1 ante cualquier FAIL)
 */
$arrLang = array();
include __DIR__ . '/../framework/html/lang/es.lang';
$expected = array(
    'Breaks'                   => 'Pausas',
    'Reports Break'            => 'Reporte de Pausas',
    'Agent Break Details'      => 'Detalle de Pausas por Agente',
    'Agent Journey'            => 'Recorrido del Agente',
    'Incoming Campaigns Panel' => 'Panel de Campañas Entrantes',
    'Outgoing Campaigns Panel' => 'Panel de Campañas Salientes',
);
$fail = 0;
foreach ($expected as $en => $es) {
    $got = isset($arrLang[$en]) ? $arrLang[$en] : null;
    if ($got === $es) {
        echo "PASS: es.lang translates the Call Center menu entry \"$en\"\n";
    } else {
        echo "FAIL: es.lang translates the Call Center menu entry \"$en\" -- got " . var_export($got, true) . "\n";
        $fail = 1;
    }
}
exit($fail);
