BEGIN TRANSACTION;
UPDATE settings SET value='1.1-4' WHERE key='tlania_version_release';
COMMIT;
