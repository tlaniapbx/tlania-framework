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
-- D18: /var/www/db/acl.db (table acl_resource: id, name, description). Permissions reference a
-- resource by its integer id, so renaming the name keeps every permission.

-- @id Q2d
UPDATE "acl_resource" SET "name" = CASE "name" WHEN '_issabelutils' THEN '_tlaniautils' ELSE '_tlaniapanel' END WHERE "name" IN ('_issabelutils', '_issabelpanel');

-- the description copied from the shipped Meet menu
-- @id Q2e
UPDATE "acl_resource" SET "description" = 'Tlania Meet' WHERE "description" = 'Issabel Meet';
