<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-or-later
 */
/*
 * import_cyrus_shadow_test.php: el paso de correo de tlania-import en un destino Cyrus 3 que guarda
 * los buzones por id (estructura uuid/). postrestore_em_db crea un INBOX vacío por cada cuenta del
 * email.db importado con un id único nuevo; el spool importado trae el mismo buzón bajo el
 * id del origen. reconstruct -P registra cada cyrus.header en orden, de modo que el vacío
 * podía ganar e IMAP listaba 0 mensajes ("imap ok:3 -> ok:0").
 * TlaniaImport::dropShadowedMailboxes elimina solo los buzones vacíos creados por la importación
 * cuyo nombre también lleva un encabezado importado; todo lo demás se conserva.
 */
require_once dirname(__DIR__).'/additionals/usr/share/tlania/import/TlaniaImport.class.php';

$fail = 0;
function check($name, $ok, $detail = '')
{
    global $fail;
    echo ($ok ? 'PASS' : 'FAIL').": $name".($ok || $detail === '' ? '' : " ($detail)")."\n";
    if (!$ok) $fail = 1;
}

$magic = "\xa1\x02\x8b\x0dCyrus mailbox header\n\"The best thing about this system was that it had lots of goals.\"\n\t--Jim Morris on Andrew\n";
function header3($name, $id)
{
    global $magic;
    return $magic."%(T e N $name I $id Q $name A %(cyrus lrswipkxtecda))\n";
}
function mkbox($spool, $rel, $header, array $msgs = array())
{
    @mkdir("$spool/$rel", 0700, TRUE);
    file_put_contents("$spool/$rel/cyrus.header", $header);
    file_put_contents("$spool/$rel/cyrus.index", 'idx');
    foreach ($msgs as $m) file_put_contents("$spool/$rel/$m", "Subject: m\n\nbody\n");
}
function rrm($d)
{
    if (!file_exists($d) && !is_link($d)) return;
    if (is_dir($d) && !is_link($d)) { foreach (scandir($d) as $f) if ($f !== '.' && $f !== '..') rrm("$d/$f"); rmdir($d); }
    else unlink($d);
}

$w = sys_get_temp_dir().'/cyrus-shadow-'.getmypid();
$spool = "$w/mail";
@mkdir($spool, 0700, TRUE);

// nombres de encabezado: Cyrus 3 (campo N) y rutas heredadas de los spools de Cyrus 2.4/3.0
check('name from a Cyrus 3 header (N field)',
    TlaniaImport::cyrusHeaderName($spool, 'uuid/x/y/xyz', header3('example.test!user.alice', 'xyz')) === 'example.test!user.alice');
$legacy = $magic."user.bob\t4f2c\n\n";
check('name of a legacy header from its path (virtual domain, hashed)',
    TlaniaImport::cyrusHeaderName($spool, 'domain/e/example.test/b/user/bob', $legacy) === 'example.test!user.bob');
check('name of a legacy header from its path (no domain, hashed, subfolder)',
    TlaniaImport::cyrusHeaderName($spool, 'b/user/bob/Sent', $legacy) === 'user.bob.Sent');
check('unknown layout: no name (never matched, never removed)',
    TlaniaImport::cyrusHeaderName($spool, 'stage./odd', $legacy) === NULL);

// un buzón del sistema que existía antes de la importación, intacto
mkbox($spool, 'uuid/k/e/keep0', header3('example.test!user.root', 'keep0'));
$before = TlaniaImport::cyrusHeaders($spool);
// postrestore_em_db: un INBOX vacío por cuenta importada, con ids nuevos
mkbox($spool, 'uuid/v/u/vnew1', header3('migtest.invalid!user.mig1', 'vnew1'));
mkbox($spool, 'uuid/n/o/nosrc', header3('migtest.invalid!user.nospool', 'nosrc'));   // cuenta sin spool en la exportación
mkbox($spool, 'uuid/m/s/msgs1', header3('migtest.invalid!user.carol', 'msgs1'), array('1.'));   // no vacío: se conserva
$created = array_diff_key(TlaniaImport::cyrusHeaders($spool), $before);
check('the empty mailboxes created by the import are recorded', count($created) == 3, implode(',', array_keys($created)));
// el spool importado: los mismos buzones bajo los ids del origen (y uno heredado para carol)
mkbox($spool, 'uuid/c/7/c79a91b0-a608-42e8-aae0-153105660c99', header3('migtest.invalid!user.mig1', 'c79a91b0-a608-42e8-aae0-153105660c99'), array('1.', '2.', '3.'));
mkbox($spool, 'domain/m/migtest.invalid/c/user/carol', $magic."user.carol\tabc\n\n", array('1.'));

$removed = TlaniaImport::dropShadowedMailboxes($spool, $created);
check('the empty new mailbox shadowed by an imported one is removed', !file_exists("$spool/uuid/v/u/vnew1"));
check('removal reported by name', $removed === array('migtest.invalid!user.mig1'), json_encode($removed));
check('the imported mailbox and its messages stay', is_file("$spool/uuid/c/7/c79a91b0-a608-42e8-aae0-153105660c99/3."));
check('an account without an imported mailbox keeps its new empty INBOX', is_file("$spool/uuid/n/o/nosrc/cyrus.header"));
check('a created mailbox that holds messages is never removed', is_file("$spool/uuid/m/s/msgs1/1."));
check('a mailbox that existed before the import is never removed', is_file("$spool/uuid/k/e/keep0/cyrus.header"));
check('after it, one header per mailbox name for mig1',
    count(array_keys(TlaniaImport::cyrusHeaders($spool), 'migtest.invalid!user.mig1', TRUE)) == 1);

// un directorio de buzón que es un enlace simbólico nunca se sigue
$out = "$w/outside"; @mkdir($out, 0700);
file_put_contents("$out/cyrus.header", header3('migtest.invalid!user.dave', 'lnk'));
@mkdir("$spool/uuid/l/n", 0700, TRUE); symlink($out, "$spool/uuid/l/n/lnk");
$created2 = array('uuid/l/n/lnk' => 'migtest.invalid!user.dave');
mkbox($spool, 'uuid/d/a/dave0', header3('migtest.invalid!user.dave', 'dave0'), array('1.'));
TlaniaImport::dropShadowedMailboxes($spool, $created2);
check('a symlinked mailbox directory is not followed or emptied', is_file("$out/cyrus.header"));

rrm($w);
exit($fail);
