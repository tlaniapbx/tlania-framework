-- D18: /var/www/db/acl.db (table acl_resource: id, name, description). Permissions reference a
-- resource by its integer id, so renaming the name keeps every permission.

-- @id Q2d
UPDATE "acl_resource" SET "name" = CASE "name" WHEN '_issabelutils' THEN '_tlaniautils' ELSE '_tlaniapanel' END WHERE "name" IN ('_issabelutils', '_issabelpanel');

-- the description copied from the shipped Meet menu
-- @id Q2e
UPDATE "acl_resource" SET "description" = 'Tlania Meet' WHERE "description" = 'Issabel Meet';
