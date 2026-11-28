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
 * pbxapi must not send Fat-Free stack traces (file paths, code) to clients: DEBUG
 * is 0 unless /etc/tlania.conf sets pbxapidebug=1..3 (T4.14 of the Tlania plan).
 * Run: php tests/pbxapi_debug_test.php
 */
$src = file_get_contents(dirname(__DIR__).'/framework/html/pbxapi/index.php');
$fail = 0;
function check($ok, $label) { global $fail; print ($ok ? 'PASS' : 'FAIL').": $label\n"; if (!$ok) $fail++; }
check(!preg_match("/set\\(\\s*'DEBUG'\\s*,\\s*[1-9]/", $src), 'no hard-coded non-zero DEBUG level');
check(preg_match("/set\\(\\s*'DEBUG'\\s*,[^;]*pbxapidebug/", $src) === 1, 'DEBUG comes from pbxapidebug in /etc/tlania.conf');
$posConf = strpos($src, 'parse_conf("/etc/tlania.conf")');
$posDebug = strpos($src, "set('DEBUG'");
check($posConf !== FALSE && $posDebug !== FALSE && $posConf < $posDebug, 'the configuration is read before DEBUG is set');
check(strpos($src, "throw new RuntimeException('Missing pbxapijwtsecret") !== FALSE, 'JWT secret check kept (previous behaviour)');
exit($fail ? 1 : 0);
