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
