-- Added to tests/fixtures/export/source.sql by tests/tlania_import_test.sh: the tables the
-- import touches after the load (admin, ampusers, trunks) and a synthetic extension secret
-- that must never reach the log or the report.
USE asterisk;
-- trunks: two enabled (PJSIP with its registration, IAX2 with peer, user and registration rows) and one
-- the source already had disabled; the import leaves every one disabled as PBX > Trunks does
CREATE TABLE trunks (trunkid INT NOT NULL PRIMARY KEY, tech VARCHAR(10), disabled VARCHAR(4) DEFAULT 'off') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO trunks VALUES (1, 'pjsip', 'off'), (2, 'iax2', NULL), (3, 'pjsip', 'on');
CREATE TABLE iax (id VARCHAR(20) NOT NULL, keyword VARCHAR(30) NOT NULL, data VARCHAR(255), flags INT NOT NULL DEFAULT 0, PRIMARY KEY (id, keyword)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO iax VALUES ('tr-peer-2', 'host', 'iax.example.test', 2), ('tr-user-2', 'context', 'from-trunk', 2), ('tr-reg-2', 'register', 'user:pw@iax.example.test', 0), ('300', 'context', 'from-internal', 2);
CREATE TABLE admin (variable VARCHAR(20) NOT NULL PRIMARY KEY, value VARCHAR(80)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO admin VALUES ('need_reload', 'true');
CREATE TABLE ampusers (username VARCHAR(20) NOT NULL PRIMARY KEY, password_sha1 VARCHAR(40)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO ampusers VALUES ('admin', SHA1('source-ami-secret-1'));
CREATE TABLE sip (id VARCHAR(20) NOT NULL, keyword VARCHAR(30) NOT NULL, data VARCHAR(255), flags INT NOT NULL DEFAULT 0, PRIMARY KEY (id, keyword)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO sip VALUES ('100', 'secret', 'ext-secret-S3cr3t-100', 2);
INSERT INTO sip VALUES ('pjsip-1', 'server', 'sip.example.test', 2), ('pjsip-1', 'registration', 'send', 3), ('tr-reg-1', 'register', 'x', 0), ('pjsip-3', 'server', 'old.example.test', 1);
INSERT INTO issabelpbx_settings VALUES ('AMPMGRPASS', 'source-ami-secret-1');
ALTER TABLE issabelpbx_settings ADD name varchar(80), ADD level tinyint(1), ADD description text, ADD type varchar(25), ADD options text, ADD defaultval varchar(255), ADD readonly tinyint(1), ADD hidden tinyint(1), ADD category varchar(50), ADD module varchar(25), ADD emptyok tinyint(1), ADD sortorder int(11);
INSERT INTO issabelpbx_settings (keyword, value, defaultval) VALUES ('VIEW_ISSABELPBX', 'views/issabelpbx.php', 'views/issabelpbx.php');
-- La tabla de ajustes con una intercalación distinta de la de su base: después del cambio de nombre
-- (tlaniapbx_settings) la importación la conserva (F-030)
ALTER TABLE issabelpbx_settings CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
CREATE TABLE notifications (module varchar(24) NOT NULL, id varchar(24) NOT NULL, level int NOT NULL, display_text varchar(255) NOT NULL, extended_text text NOT NULL, link varchar(255) NOT NULL, reset tinyint(1) NOT NULL, candelete tinyint(1) NOT NULL, timestamp int NOT NULL, PRIMARY KEY (module, id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO notifications VALUES ('issabelpbx', 'NEWUPDATES', 300, 'There is 1 module available', '', '', 0, 0, 1700000000);
-- Roundcube's database: expired sessions that Roundcube's garbage collection deletes
-- on the new system after the load, and one user row that must keep its count
CREATE DATABASE roundcubedb DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE TABLE roundcubedb.session (sess_id varchar(128) NOT NULL PRIMARY KEY, changed datetime NOT NULL, ip varchar(40) NOT NULL, vars mediumtext NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO roundcubedb.session VALUES ('expired-1', '2026-01-01 00:00:00', '192.0.2.1', ''), ('expired-2', '2026-01-02 00:00:00', '192.0.2.1', ''), ('recent-1', '2026-11-20 00:00:00', '192.0.2.2', '');
CREATE TABLE roundcubedb.users (user_id int NOT NULL PRIMARY KEY, username varchar(128) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO roundcubedb.users VALUES (1, 'alice@example.test');
-- Una vista propia de asteriskcdrdb (reportes), creada por root con su DEFINER: la importación la
-- conserva (SIS-037)
CREATE VIEW asteriskcdrdb.v_answered AS SELECT uniqueid, calldate FROM asteriskcdrdb.cdr;
-- Una vista de asterisk que lee otra base (asteriskcdrdb): la cuenta temporal de la carga no tiene permiso
-- sobre asteriskcdrdb, así que no se puede crear; la importación sigue y el informe la avisa como WARN
CREATE VIEW asterisk.v_cross AS SELECT calldate FROM asteriskcdrdb.cdr;
-- Tablas que cambian los módulos al instalarse (F-031): el módulo fax pasa FAX_RX* de globals a
-- fax_details; cidlookup y superfecta borran las filas de cidlookup_incoming sin fuente de búsqueda
-- (cidlookup_id 0, «Ninguna») o sin ruta entrante; la fila con fuente (2) y ruta se conserva
CREATE TABLE asterisk.globals (variable char(20) NOT NULL PRIMARY KEY, value char(50)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO asterisk.globals VALUES ('FAX_RX', 'disabled'), ('FAX_RX_EMAIL', ''), ('FAX_RX_FROM', ''), ('RINGTIMER', '15');
CREATE TABLE asterisk.modules (id int NOT NULL PRIMARY KEY, modulename varchar(50)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- tts: a module of Issabel 5 that this Tlania does not ship (no directory under admin/modules): reported by
-- the analysis and its record removed, so the module admin never reports it broken
INSERT INTO asterisk.modules VALUES (1, 'core'), (3, 'tts');
CREATE TABLE asterisk.incoming (extension varchar(50), cidnum varchar(50), destination varchar(50)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO asterisk.incoming VALUES ('5550001000', '', 'from-did-direct,100,1'), ('5550002000', '', 'from-did-direct,100,1');
CREATE TABLE asterisk.cidlookup (cidlookup_id int NOT NULL PRIMARY KEY, description varchar(50)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO asterisk.cidlookup VALUES (2, 'Agenda');
CREATE TABLE asterisk.cidlookup_incoming (cidlookup_id int NOT NULL, extension varchar(50), cidnum varchar(50)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO asterisk.cidlookup_incoming VALUES (0, '5550001000', ''), (0, '5559999000', ''), (2, '5550002000', '');
-- Lista de inclusiones de Custom Contexts: el módulo la regenera con las inclusiones del plan de marcado generado en
-- el sistema nuevo (agrega las de los módulos instalados aquí, como app-pbdirectory)
CREATE TABLE asterisk.customcontexts_includes_list (context varchar(100) NOT NULL DEFAULT '', include varchar(100) NOT NULL DEFAULT '', description varchar(100) NOT NULL DEFAULT '', missing tinyint(1) NOT NULL DEFAULT 0, sort int NOT NULL DEFAULT 0, PRIMARY KEY (context, include)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
INSERT INTO asterisk.customcontexts_includes_list VALUES ('from-internal-additional', 'app-blacklist', 'app blacklist', 0, 6);
