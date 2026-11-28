-- Tlania PBX
-- Open Source IP Telephony and Unified Communications
-- https://github.com/tlaniapbx
-- Based on Issabel 5
--
-- Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
--
-- This program is free software; you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation; either version 2 of the License, or
-- (at your option) any later version.
--
-- This program is distributed in the hope that it will be useful,
-- but WITHOUT ANY WARRANTY; without even the implied warranty of
-- MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
-- GNU General Public License for more details.
--
-- SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
-- SPDX-License-Identifier: GPL-2.0-or-later
-- D18: keys of /var/www/db/settings.db (table settings: key, value). The key is renamed, the
-- value is kept. SQLite '=' compares bytes.

-- framework release recorded by the framework schema (settings/1_schema.sql:7)
-- @id Q1a
UPDATE "settings" SET "key" = 'tlania_version_release' WHERE "key" = 'issabel_version_release';

-- written at runtime by misc.lib.php (get_key_settings/set_key_settings 'uissabel')
-- @id Q1b
UPDATE "settings" SET "key" = 'utlania' WHERE "key" = 'uissabel';

-- GUI switch of direct access to the PBX engine pages (tlania-security sec_advanced_settings,
-- read by tlania-pbx tlania_tlaniapbx_auth.php:151); found in source (a), no map.tsv row
-- @id Q1c
UPDATE "settings" SET "key" = 'activatedTlaniaPBX' WHERE "key" = 'activatedIssabelPBX';
