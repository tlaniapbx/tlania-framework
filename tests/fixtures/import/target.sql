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
