-- D7: tables of the PBX engine renamed issabelpbx_* -> tlaniapbx_* (schema asterisk).
-- RENAME TABLE is atomic and keeps every row, index and the table options; it never drops.
-- When both names exist the conflict query of statements.tsv refuses before this runs.

-- @id M1
RENAME TABLE `issabelpbx_settings` TO `tlaniapbx_settings`;

-- @id M2
RENAME TABLE `issabelpbx_log` TO `tlaniapbx_log`;

-- userman tables: present only when the optional userman module was installed
-- @id M3
RENAME TABLE `issabelpbx_users` TO `tlaniapbx_users`;

-- @id M4
RENAME TABLE `issabelpbx_users_settings` TO `tlaniapbx_users_settings`;
