-- Tlania PBX
-- Open Source IP Telephony and Unified Communications
-- https://github.com/tlaniapbx
-- Based on Issabel 5
--
-- Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
--
-- This program is free software; you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation; either version 2 of the License, or
-- (at your option) any later version.
--
-- This program is distributed in the hope that it will be useful,
-- but WITHOUT ANY WARRANTY; without even the implied warranty of
-- MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
-- GNU General Public License for more details.
--
-- SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
-- SPDX-License-Identifier: GPL-2.0-or-later
-- Filas de tlaniapbx_settings (renombrada por M1): palabras clave que llevan el nombre antiguo y valores
-- que son el valor predeterminado antiguo. Una palabra clave se renombra conservando el valor del administrador; un valor
-- (y defaultval) se reemplaza solo cuando es, byte por byte, uno de los antiguos valores predeterminados
-- (initial_settings.csv de IssabelPBX master y del Issabel modernizado), nunca cuando el
-- administrador lo cambió. BINARY: la collation de la tabla no distingue mayúsculas y minúsculas.
-- Valores antiguos: framework/initial_settings.csv de IssabelFoundation/issabelPBX master y el
-- Issabel modernizado (tlaniaPBX 3ae40813^); valores nuevos: framework/initial_settings.csv de tlaniaPBX.

-- @id M5a
UPDATE `tlaniapbx_settings` SET `keyword` = 'DIE_TLANIAPBX_VERBOSE' WHERE `keyword` = BINARY 'DIE_ISSABELPBX_VERBOSE';

-- @id M5b
UPDATE `tlaniapbx_settings` SET `keyword` = 'USE_TLANIAPBX_MENU_CONF' WHERE `keyword` = BINARY 'USE_ISSABELPBX_MENU_CONF';

-- @id M5c
UPDATE `tlaniapbx_settings` SET `keyword` = 'BRAND_IMAGE_TLANIAPBX_FOOT', `value` = IF(BINARY `value` IN ('images/issabelpbx_small.png'), 'images/tlaniapbx_small.png', `value`), `defaultval` = IF(BINARY `defaultval` IN ('images/issabelpbx_small.png'), 'images/tlaniapbx_small.png', `defaultval`) WHERE `keyword` = BINARY 'BRAND_IMAGE_ISSABELPBX_FOOT' OR (`keyword` = BINARY 'BRAND_IMAGE_TLANIAPBX_FOOT' AND (BINARY `value` IN ('images/issabelpbx_small.png') OR BINARY `defaultval` IN ('images/issabelpbx_small.png')));

-- @id M5d
UPDATE `tlaniapbx_settings` SET `keyword` = 'BRAND_IMAGE_TLANIAPBX_LINK_FOOT', `value` = IF(BINARY `value` IN ('https://www.issabel.org'), '', `value`), `defaultval` = IF(BINARY `defaultval` IN ('https://www.issabel.org'), '', `defaultval`) WHERE `keyword` = BINARY 'BRAND_IMAGE_ISSABELPBX_LINK_FOOT' OR (`keyword` = BINARY 'BRAND_IMAGE_TLANIAPBX_LINK_FOOT' AND (BINARY `value` IN ('https://www.issabel.org') OR BINARY `defaultval` IN ('https://www.issabel.org')));

-- @id M5e
UPDATE `tlaniapbx_settings` SET `keyword` = 'BRAND_IMAGE_TLANIAPBX_LINK_LEFT', `value` = IF(BINARY `value` IN ('https://www.issabel.org'), '', `value`), `defaultval` = IF(BINARY `defaultval` IN ('https://www.issabel.org'), '', `defaultval`) WHERE `keyword` = BINARY 'BRAND_IMAGE_ISSABELPBX_LINK_LEFT' OR (`keyword` = BINARY 'BRAND_IMAGE_TLANIAPBX_LINK_LEFT' AND (BINARY `value` IN ('https://www.issabel.org') OR BINARY `defaultval` IN ('https://www.issabel.org')));

-- @id M5f
UPDATE `tlaniapbx_settings` SET `keyword` = 'BRAND_TLANIAPBX_ALT_FOOT', `value` = IF(BINARY `value` IN ('IssabelPBX;'), 'TlaniaPBX;', `value`), `defaultval` = IF(BINARY `defaultval` IN ('IssabelPBX;'), 'TlaniaPBX;', `defaultval`) WHERE `keyword` = BINARY 'BRAND_ISSABELPBX_ALT_FOOT' OR (`keyword` = BINARY 'BRAND_TLANIAPBX_ALT_FOOT' AND (BINARY `value` IN ('IssabelPBX;') OR BINARY `defaultval` IN ('IssabelPBX;')));

-- @id M5g
UPDATE `tlaniapbx_settings` SET `keyword` = 'BRAND_TLANIAPBX_ALT_LEFT', `value` = IF(BINARY `value` IN ('IssabelPBX'), 'TlaniaPBX', `value`), `defaultval` = IF(BINARY `defaultval` IN ('IssabelPBX'), 'TlaniaPBX', `defaultval`) WHERE `keyword` = BINARY 'BRAND_ISSABELPBX_ALT_LEFT' OR (`keyword` = BINARY 'BRAND_TLANIAPBX_ALT_LEFT' AND (BINARY `value` IN ('IssabelPBX') OR BINARY `defaultval` IN ('IssabelPBX')));

-- @id M5h
UPDATE `tlaniapbx_settings` SET `keyword` = 'VIEW_TLANIAPBX', `value` = IF(BINARY `value` IN ('views/issabelpbx.php'), 'views/tlaniapbx.php', `value`), `defaultval` = IF(BINARY `defaultval` IN ('views/issabelpbx.php'), 'views/tlaniapbx.php', `defaultval`) WHERE `keyword` = BINARY 'VIEW_ISSABELPBX' OR (`keyword` = BINARY 'VIEW_TLANIAPBX' AND (BINARY `value` IN ('views/issabelpbx.php') OR BINARY `defaultval` IN ('views/issabelpbx.php')));

-- @id M5i
UPDATE `tlaniapbx_settings` SET `keyword` = 'VIEW_TLANIAPBX_ADMIN', `value` = IF(BINARY `value` IN ('views/issabelpbx_admin.php'), 'views/tlaniapbx_admin.php', `value`), `defaultval` = IF(BINARY `defaultval` IN ('views/issabelpbx_admin.php'), 'views/tlaniapbx_admin.php', `defaultval`) WHERE `keyword` = BINARY 'VIEW_ISSABELPBX_ADMIN' OR (`keyword` = BINARY 'VIEW_TLANIAPBX_ADMIN' AND (BINARY `value` IN ('views/issabelpbx_admin.php') OR BINARY `defaultval` IN ('views/issabelpbx_admin.php')));

-- @id M5j
UPDATE `tlaniapbx_settings` SET `keyword` = 'VIEW_TLANIAPBX_RELOAD', `value` = IF(BINARY `value` IN ('views/issabelpbx_reload.php'), 'views/tlaniapbx_reload.php', `value`), `defaultval` = IF(BINARY `defaultval` IN ('views/issabelpbx_reload.php'), 'views/tlaniapbx_reload.php', `defaultval`) WHERE `keyword` = BINARY 'VIEW_ISSABELPBX_RELOAD' OR (`keyword` = BINARY 'VIEW_TLANIAPBX_RELOAD' AND (BINARY `value` IN ('views/issabelpbx_reload.php') OR BINARY `defaultval` IN ('views/issabelpbx_reload.php')));

-- @id M5k
UPDATE `tlaniapbx_settings` SET `keyword` = 'VIEW_TLANIAPBX_RELOADBAR', `value` = IF(BINARY `value` IN ('views/issabelpbx_reloadbar.php'), 'views/tlaniapbx_reloadbar.php', `value`), `defaultval` = IF(BINARY `defaultval` IN ('views/issabelpbx_reloadbar.php'), 'views/tlaniapbx_reloadbar.php', `defaultval`) WHERE `keyword` = BINARY 'VIEW_ISSABELPBX_RELOADBAR' OR (`keyword` = BINARY 'VIEW_TLANIAPBX_RELOADBAR' AND (BINARY `value` IN ('views/issabelpbx_reloadbar.php') OR BINARY `defaultval` IN ('views/issabelpbx_reloadbar.php')));

-- @id M5l
UPDATE `tlaniapbx_settings` SET `value` = IF(BINARY `value` IN ('IssabelPBX'), 'TlaniaPBX', `value`), `defaultval` = IF(BINARY `defaultval` IN ('IssabelPBX'), 'TlaniaPBX', `defaultval`) WHERE (`keyword` = BINARY 'BRAND_TITLE' AND (BINARY `value` IN ('IssabelPBX') OR BINARY `defaultval` IN ('IssabelPBX')));

-- @id M5m
UPDATE `tlaniapbx_settings` SET `value` = IF(BINARY `value` IN ('/var/log/asterisk/issabelpbx_dbug'), '/var/log/asterisk/tlaniapbx_dbug', `value`), `defaultval` = IF(BINARY `defaultval` IN ('/var/log/asterisk/issabelpbx_dbug'), '/var/log/asterisk/tlaniapbx_dbug', `defaultval`) WHERE (`keyword` = BINARY 'IPBXDBUGFILE' AND (BINARY `value` IN ('/var/log/asterisk/issabelpbx_dbug') OR BINARY `defaultval` IN ('/var/log/asterisk/issabelpbx_dbug')));

-- @id M5n
UPDATE `tlaniapbx_settings` SET `value` = IF(BINARY `value` IN ('/var/log/asterisk/issabelpbx.log'), '/var/log/asterisk/tlaniapbx.log', `value`), `defaultval` = IF(BINARY `defaultval` IN ('/var/log/asterisk/issabelpbx.log'), '/var/log/asterisk/tlaniapbx.log', `defaultval`) WHERE (`keyword` = BINARY 'IPBX_LOG_FILE' AND (BINARY `value` IN ('/var/log/asterisk/issabelpbx.log') OR BINARY `defaultval` IN ('/var/log/asterisk/issabelpbx.log')));

-- @id M5o
UPDATE `tlaniapbx_settings` SET `value` = IF(BINARY `value` IN ('www.issabel.org', 'IssabelPBX'), 'TlaniaPBX', `value`), `defaultval` = IF(BINARY `defaultval` IN ('www.issabel.org', 'IssabelPBX'), 'TlaniaPBX', `defaultval`) WHERE (`keyword` = BINARY 'PDFAUTHOR' AND (BINARY `value` IN ('www.issabel.org', 'IssabelPBX') OR BINARY `defaultval` IN ('www.issabel.org', 'IssabelPBX')));

-- MODULE_REPO puede estar vacío (emptyok=1 como en initial_settings.csv de tlaniaPBX): un valor vaciado
-- con el emptyok=0 del origen falla la validación de tlaniapbx_conf en install_amp
-- @id M5p
UPDATE `tlaniapbx_settings` SET `value` = IF(BINARY `value` IN ('http://cloud.issabel.org,http://cloud2.issabel.org'), '', `value`), `defaultval` = IF(BINARY `defaultval` IN ('http://cloud.issabel.org,http://cloud2.issabel.org'), '', `defaultval`), `emptyok` = 1 WHERE (`keyword` = BINARY 'MODULE_REPO' AND (BINARY `value` IN ('http://cloud.issabel.org,http://cloud2.issabel.org') OR BINARY `defaultval` IN ('http://cloud.issabel.org,http://cloud2.issabel.org')));

-- PHP_ERROR_HANDLER_OUTPUT es un select: 'issabelpbxlog' es uno de sus tokens de opción, no
-- texto del administrador, así que el token se renombra sea cual sea la opción elegida
-- @id M5q
UPDATE `tlaniapbx_settings` SET `value` = IF(BINARY `value` = 'issabelpbxlog', 'tlaniapbxlog', `value`), `defaultval` = IF(BINARY `defaultval` = 'issabelpbxlog', 'tlaniapbxlog', `defaultval`), `options` = IF(BINARY `options` = 'dbug,issabelpbxlog,off', 'dbug,tlaniapbxlog,off', `options`) WHERE `keyword` = BINARY 'PHP_ERROR_HANDLER_OUTPUT' AND (BINARY `value` = 'issabelpbxlog' OR BINARY `defaultval` = 'issabelpbxlog' OR BINARY `options` = 'dbug,issabelpbxlog,off');
