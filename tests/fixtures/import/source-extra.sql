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
-- Added to tests/fixtures/export/source.sql by tests/tlania_import_test.sh: the tables the
-- import touches after the load (admin, ampusers, trunks) and a synthetic extension secret
-- that must never reach the log or the report.
USE asterisk;
CREATE TABLE trunks (trunkid INT NOT NULL PRIMARY KEY, tech VARCHAR(10)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO trunks VALUES (1, 'pjsip');
CREATE TABLE admin (variable VARCHAR(20) NOT NULL PRIMARY KEY, value VARCHAR(80)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO admin VALUES ('need_reload', 'true');
CREATE TABLE ampusers (username VARCHAR(20) NOT NULL PRIMARY KEY, password_sha1 VARCHAR(40)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO ampusers VALUES ('admin', SHA1('source-ami-secret-1'));
CREATE TABLE sip (id VARCHAR(20) NOT NULL, keyword VARCHAR(30) NOT NULL, data VARCHAR(255), PRIMARY KEY (id, keyword)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO sip VALUES ('100', 'secret', 'ext-secret-S3cr3t-100');
INSERT INTO issabelpbx_settings VALUES ('AMPMGRPASS', 'source-ami-secret-1');
ALTER TABLE issabelpbx_settings ADD name varchar(80), ADD level tinyint(1), ADD description text, ADD type varchar(25), ADD options text, ADD defaultval varchar(255), ADD readonly tinyint(1), ADD hidden tinyint(1), ADD category varchar(50), ADD module varchar(25), ADD emptyok tinyint(1), ADD sortorder int(11);
INSERT INTO issabelpbx_settings (keyword, value, defaultval) VALUES ('VIEW_ISSABELPBX', 'views/issabelpbx.php', 'views/issabelpbx.php');
CREATE TABLE notifications (module varchar(24) NOT NULL, id varchar(24) NOT NULL, level int NOT NULL, display_text varchar(255) NOT NULL, extended_text text NOT NULL, link varchar(255) NOT NULL, reset tinyint(1) NOT NULL, candelete tinyint(1) NOT NULL, timestamp int NOT NULL, PRIMARY KEY (module, id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO notifications VALUES ('issabelpbx', 'NEWUPDATES', 300, 'There is 1 module available', '', '', 0, 0, 1700000000);
-- Roundcube's database (T18.5 D2): expired sessions that Roundcube's garbage collection deletes
-- on the new system after the load, and one user row that must keep its count
CREATE DATABASE roundcubedb DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE TABLE roundcubedb.session (sess_id varchar(128) NOT NULL PRIMARY KEY, changed datetime NOT NULL, ip varchar(40) NOT NULL, vars mediumtext NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO roundcubedb.session VALUES ('expired-1', '2026-01-01 00:00:00', '192.0.2.1', ''), ('expired-2', '2026-01-02 00:00:00', '192.0.2.1', ''), ('recent-1', '2026-11-20 00:00:00', '192.0.2.2', '');
CREATE TABLE roundcubedb.users (user_id int NOT NULL PRIMARY KEY, username varchar(128) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO roundcubedb.users VALUES (1, 'alice@example.test');
