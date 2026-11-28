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
-- Synthetic source databases for tests/tlania_export_test.sh (live MariaDB section).
-- Tiny schemas and rows written for the test; no data of a real system.
-- Shapes follow docs/migration/state-inventory.md section 2: InnoDB utf8mb4 tables, one
-- MyISAM latin1 table in asterisk (fax_details), MyISAM latin1 meetme, utf8mb3 endpointconfig,
-- live tables cdr/cel/queue_log, a view (not listed in the manifest) and a database without a
-- path-map row (third_party).

CREATE DATABASE asterisk DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE asterisk;
CREATE TABLE users (extension VARCHAR(20) NOT NULL PRIMARY KEY, name VARCHAR(50)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO users VALUES ('100', 'Test One'), ('101', 'Test Two');
CREATE TABLE devices (id VARCHAR(20) NOT NULL PRIMARY KEY, tech VARCHAR(10)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO devices VALUES ('100', 'pjsip'), ('101', 'pjsip');
CREATE TABLE issabelpbx_settings (keyword VARCHAR(50) NOT NULL PRIMARY KEY, value VARCHAR(255)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO issabelpbx_settings VALUES ('AMPDBENGINE', 'mysql'), ('ASTETCDIR', '/etc/asterisk'), ('BRAND_TITLE', 'Test');
CREATE TABLE queue_log (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, event VARCHAR(20)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO queue_log (event) VALUES ('ENTERQUEUE');
CREATE TABLE fax_details (id INT NOT NULL PRIMARY KEY, name VARCHAR(20)) ENGINE=MyISAM DEFAULT CHARSET=latin1;
INSERT INTO fax_details VALUES (1, 'fax');
CREATE VIEW v_users AS SELECT extension FROM users;

CREATE DATABASE asteriskcdrdb DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE asteriskcdrdb;
CREATE TABLE cdr (uniqueid VARCHAR(32) NOT NULL PRIMARY KEY, calldate DATETIME) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO cdr VALUES ('1', '2026-01-01 10:00:00'), ('2', '2026-01-02 10:00:00'), ('3', '2026-01-03 10:00:00'), ('4', '2026-01-04 10:00:00');
CREATE TABLE cel (id INT NOT NULL PRIMARY KEY, eventtype VARCHAR(30)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO cel VALUES (1, 'CHAN_START'), (2, 'ANSWER'), (3, 'HANGUP'), (4, 'CHAN_END'), (5, 'LINKEDID_END');

CREATE DATABASE meetme DEFAULT CHARACTER SET latin1;
USE meetme;
CREATE TABLE booking (id INT NOT NULL PRIMARY KEY, room VARCHAR(20)) ENGINE=MyISAM DEFAULT CHARSET=latin1;

CREATE DATABASE endpointconfig DEFAULT CHARACTER SET utf8mb3;
USE endpointconfig;
CREATE TABLE endpoint (id INT NOT NULL PRIMARY KEY, mac VARCHAR(17)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3;
INSERT INTO endpoint VALUES (1, '00:00:5e:00:53:01');

CREATE DATABASE third_party DEFAULT CHARACTER SET utf8mb4;
USE third_party;
CREATE TABLE notes (id INT NOT NULL PRIMARY KEY, body TEXT) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO notes VALUES (1, 'synthetic');
