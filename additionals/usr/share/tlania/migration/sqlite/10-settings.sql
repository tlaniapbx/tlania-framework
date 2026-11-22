-- D18: keys of /var/www/db/settings.db (table settings: key, value). The key is renamed, the
-- value is kept. SQLite '=' compares bytes.

-- framework release recorded by the framework schema (settings/1_schema.sql:7)
-- @id Q1a
UPDATE "settings" SET "key" = 'tlania_version_release' WHERE "key" = 'issabel_version_release';

-- written at runtime by misc.lib.php (get_key_settings/set_key_settings 'uissabel')
-- @id Q1b
UPDATE "settings" SET "key" = 'utlania' WHERE "key" = 'uissabel';

-- GUI switch of direct access to the PBX engine pages (tlania-security sec_advanced_settings,
-- read by tlania-pbx tlania_tlaniapbx_auth.php:151); found in source (a), no map.tsv row
-- @id Q1c
UPDATE "settings" SET "key" = 'activatedTlaniaPBX' WHERE "key" = 'activatedIssabelPBX';
