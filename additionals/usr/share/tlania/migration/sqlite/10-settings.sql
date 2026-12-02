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
-- Claves de /var/www/db/settings.db (tabla settings: key, value). Se renombra la clave y se
-- conserva el valor. El '=' de SQLite compara bytes.

-- versión del framework registrada por el esquema del framework (settings/1_schema.sql:7)
-- @id Q1a
UPDATE "settings" SET "key" = 'tlania_version_release' WHERE "key" = 'issabel_version_release';

-- se escribe en tiempo de ejecución en misc.lib.php (get_key_settings/set_key_settings 'uissabel')
-- @id Q1b
UPDATE "settings" SET "key" = 'utlania' WHERE "key" = 'uissabel';

-- interruptor de la GUI para el acceso directo a las páginas del motor de la PBX (sec_advanced_settings de tlania-security,
-- lo lee tlania_tlaniapbx_auth.php:151 de tlania-pbx); se encontró en el código fuente (a), sin fila en map.tsv
-- @id Q1c
UPDATE "settings" SET "key" = 'activatedTlaniaPBX' WHERE "key" = 'activatedIssabelPBX';
