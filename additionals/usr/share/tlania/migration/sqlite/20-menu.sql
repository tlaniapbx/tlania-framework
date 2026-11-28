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
-- D18: /var/www/db/menu.db (table menu: id, IdParent, Link, Name, Type, order_no).
-- Menu ids of the framework's global modules and the shipped description of the Meet menu.

-- @id Q2a
UPDATE "menu" SET "id" = CASE "id" WHEN '_issabelutils' THEN '_tlaniautils' ELSE '_tlaniapanel' END WHERE "id" IN ('_issabelutils', '_issabelpanel');

-- @id Q2b
UPDATE "menu" SET "IdParent" = CASE "IdParent" WHEN '_issabelutils' THEN '_tlaniautils' ELSE '_tlaniapanel' END WHERE "IdParent" IN ('_issabelutils', '_issabelpanel');

-- the shipped description only (tlania-extras menu.xml:6); any other text is the administrator's
-- @id Q2c
UPDATE "menu" SET "Name" = 'Tlania Meet' WHERE "Name" = 'Issabel Meet';
