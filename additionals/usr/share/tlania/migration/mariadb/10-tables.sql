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
-- Tablas del motor de la PBX renombradas issabelpbx_* -> tlaniapbx_* (esquema asterisk).
-- RENAME TABLE es atómica y conserva cada fila, índice y las opciones de la tabla; nunca elimina.
-- Cuando existen ambos nombres, la consulta de conflicto de statements.tsv lo rechaza antes de ejecutar esto.

-- @id M1
RENAME TABLE `issabelpbx_settings` TO `tlaniapbx_settings`;

-- @id M2
RENAME TABLE `issabelpbx_log` TO `tlaniapbx_log`;

-- tablas de userman: presentes solo cuando se instaló el módulo opcional userman
-- @id M3
RENAME TABLE `issabelpbx_users` TO `tlaniapbx_users`;

-- @id M4
RENAME TABLE `issabelpbx_users_settings` TO `tlaniapbx_users_settings`;
