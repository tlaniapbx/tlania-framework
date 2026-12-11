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
 * Doble de prueba de modules/sec_2fa/libs/TwoFactorAuth.class.php (módulo que no viene en este repositorio): los
 * mismos métodos que usa index.php. El código vigente del secreto "TESTSECRET234567" es "246810"; cualquier otro
 * secreto da "000000". TLANIA_TEST_2FA_UNLICENSED=1 simula el módulo sin licencia.
 */
class TwoFactorAuth
{
    function __construct($sIssuer) { }
    function is_licensed() { return getenv('TLANIA_TEST_2FA_UNLICENSED') !== '1'; }
    function getCode($sSecret) { return $sSecret === 'TESTSECRET234567' ? '246810' : '000000'; }
}
