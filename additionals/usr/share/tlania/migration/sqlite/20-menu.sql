-- D18: /var/www/db/menu.db (table menu: id, IdParent, Link, Name, Type, order_no).
-- Menu ids of the framework's global modules and the shipped description of the Meet menu.

-- @id Q2a
UPDATE "menu" SET "id" = CASE "id" WHEN '_issabelutils' THEN '_tlaniautils' ELSE '_tlaniapanel' END WHERE "id" IN ('_issabelutils', '_issabelpanel');

-- @id Q2b
UPDATE "menu" SET "IdParent" = CASE "IdParent" WHEN '_issabelutils' THEN '_tlaniautils' ELSE '_tlaniapanel' END WHERE "IdParent" IN ('_issabelutils', '_issabelpanel');

-- the shipped description only (tlania-extras menu.xml:6); any other text is the administrator's
-- @id Q2c
UPDATE "menu" SET "Name" = 'Tlania Meet' WHERE "Name" = 'Issabel Meet';
