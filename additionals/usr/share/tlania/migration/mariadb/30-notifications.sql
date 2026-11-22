-- D18: module id of the notifications the PBX framework raises about itself (NEWUPDATES,
-- NOEMAIL, modules_broken...): 'issabelpbx' -> 'tlaniapbx' (tlaniaPBX module.functions.php,
-- utility.functions.php, view.functions.php). The primary key is (module, id): a row that
-- already exists under the new id makes the conflict query refuse.

-- @id M6
UPDATE `notifications` SET `module` = 'tlaniapbx' WHERE `module` = BINARY 'issabelpbx';
