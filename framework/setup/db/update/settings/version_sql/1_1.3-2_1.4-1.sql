BEGIN TRANSACTION;
UPDATE settings SET value='1.4-1' WHERE key='tlania_version_release';
COMMIT;
