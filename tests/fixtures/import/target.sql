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
-- Synthetic "new Tlania" databases for tests/tlania_import_test.sh (T18.3): what a fresh
-- install holds before an import. Tiny schemas written for the test; no data of a real system.
CREATE DATABASE asterisk DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE asterisk;
CREATE TABLE users (extension VARCHAR(20) NOT NULL PRIMARY KEY, name VARCHAR(50)) ENGINE=InnoDB;
CREATE TABLE devices (id VARCHAR(20) NOT NULL PRIMARY KEY, tech VARCHAR(10)) ENGINE=InnoDB;
CREATE TABLE trunks (trunkid INT NOT NULL PRIMARY KEY, tech VARCHAR(10)) ENGINE=InnoDB;
CREATE TABLE tlaniapbx_settings (keyword VARCHAR(50) NOT NULL PRIMARY KEY, value VARCHAR(255)) ENGINE=InnoDB;
INSERT INTO tlaniapbx_settings VALUES ('AMPDBENGINE', 'mysql'), ('AMPMGRPASS', 'target-ami-secret-1');
CREATE TABLE admin (variable VARCHAR(20) NOT NULL PRIMARY KEY, value VARCHAR(80)) ENGINE=InnoDB;
INSERT INTO admin VALUES ('need_reload', 'true');
CREATE TABLE ampusers (username VARCHAR(20) NOT NULL PRIMARY KEY, password_sha1 VARCHAR(40)) ENGINE=InnoDB;
INSERT INTO ampusers VALUES ('admin', SHA1('target-ami-secret-1'));

CREATE DATABASE asteriskcdrdb DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE asteriskcdrdb;
CREATE TABLE cdr (uniqueid VARCHAR(32) NOT NULL PRIMARY KEY, calldate DATETIME) ENGINE=InnoDB;
