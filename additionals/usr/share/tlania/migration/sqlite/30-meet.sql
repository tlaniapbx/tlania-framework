-- D18: /var/www/db/meet.db (table emailconfig: id, subject, content), the invitation template of
-- the Meet module. Changed only when equal to the text shipped by the old module
-- (tlania-extras e1c212e modules/meet/index.php:252); a subject the administrator wrote is kept.
-- The shipped content is the same text in Issabel and Tlania (it names the external service host
-- issabel.video): it has no statement and is listed in keep.tsv.

-- @id Q3
UPDATE "emailconfig" SET "subject" = 'Tlania Meet Invitation' WHERE "subject" = 'Issabel Meet Invitation';
