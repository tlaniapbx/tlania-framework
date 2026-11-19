-- Salted slow hash for web passwords (pbkdf2_sha256$<iterations>$<salt>$<derived>).
-- Rows keep their legacy md5_password until the next login upgrades them.
ALTER TABLE acl_user ADD password_hash TEXT DEFAULT '';
