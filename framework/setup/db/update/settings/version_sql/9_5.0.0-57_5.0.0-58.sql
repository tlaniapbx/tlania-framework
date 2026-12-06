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
-- Los temas tania, tania2 y tania3 ya no se instalan: el paquete tlania-theme trae tlania (claro,
-- predeterminado) y tlania3 (contraste en negro). Un tema guardado retirado, o el valor inicial
-- heredado ('al', 'elastixneo'), pasa a tlania; cualquier otro valor se conserva. Idempotente.
BEGIN TRANSACTION;
UPDATE settings SET value='tlania' WHERE key='theme' AND value IN ('tania','tania2','tania3','al','elastixneo');
COMMIT;
