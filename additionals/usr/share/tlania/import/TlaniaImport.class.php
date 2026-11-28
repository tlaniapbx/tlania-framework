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
 * tlania-import: load an export written by tlania-export (format 1) into a new Tlania on Debian 13
 * (phase 18, T18.3 of the Tlania plan). Contracts: tlania-distro docs/migration/manifest-v1.md,
 * path-map.tsv (a copy is installed next to this file) and state-inventory.md.
 *
 * Reuse (first box of T18.3, decided 2026-11-22): the backupengine of tlania-system is loaded
 * as a PHP library (TLANIA_HELPER_NO_MAIN, the hook its own tests use), never copied:
 * be_tar_list/be_safe_extract (untrusted archives), be_restore_writer/be_install_items (files
 * written as the target user), be_mysql_load_untrusted/be_mysql_strip_definer_views (dumps
 * loaded by an unprivileged client with an account limited to one database),
 * be_admin_credentials_read/write, postrestore_em_db/prerestore_em_mailbox/
 * postrestore_em_mailbox (mail accounts, spool, reconstruct, quota), be_email_fix_sasldb,
 * be_name_migration_etc, be_legacy_dialplan_findings/be_legacy_sip_counts, load_keys,
 * change_ami_password. The name statements run through tlania-name-migration (T18.4).
 *
 * Steps, in order (D45: rename before the schema step; D46: Asterisk is stopped and started
 * only by the steps that need it, never restarted otherwise):
 *   restore-point (Asterisk stopped first) mariadb names schema sqlite files mail dialplan
 *   firewall services verify (names fixed by the T18.5 harness, tlania-distro tests/migration)
 * State: /var/lib/tlania/import/state (JSON, 0600); log /var/log/tlania/import.log (0600);
 * restore point /var/lib/tlania/import/restore-point/ (0700, own SHA256SUMS); report
 * /var/lib/tlania/import/report/; staging only under /var/tmp/tlania-import (never /tmp).
 *
 * Test hooks (ignored when the effective uid is 0): TLANIA_IMPORT_ROOT prefixes every target
 * path (a fake root), TLANIA_IMPORT_BACKUPENGINE, TLANIA_IMPORT_PLATFORM_CLASS,
 * TLANIA_IMPORT_PLATFORM_FILE, TLANIA_IMPORT_DB_SOCKET, TLANIA_IMPORT_FREE_BYTES; external
 * commands are then looked up in PATH (stubs). TLANIA_IMPORT_FAIL_AT=<step> injects a failure
 * at the start of a step (honoured as root too: the rollback rehearsal of T18.5 uses it).
 */

class TlaniaImportRefused extends Exception {}
class TlaniaImportFailed extends Exception {}

class TlaniaImport
{
    const STEPS = 'restore-point mariadb names schema sqlite files mail dialplan firewall services verify';
    const STATE_DIR = '/var/lib/tlania/import';
    const LOG_FILE = '/var/log/tlania/import.log';
    const WORK_DIR = '/var/tmp/tlania-import';
    // the checked root-only copy of the export a failed import keeps for its resume (T15.2b)
    const COPY_DIR = '/var/lib/tlania/import/export-copy';
    // call files Asterisk dials when it starts: tlaniaPBX (timeconditions schedtc.php) queues them
    // from the imported state, so --rollback puts the spool back as it was (FX-101)
    const OUTGOING = '/var/spool/asterisk/outgoing';
    // the nftables tables the import changes (fwconfig --load, the fail2ban sets): the restore
    // point records and the rollback reloads these only; tables of other owners (iptables-nft
    // rules with xt expressions, docker's) are never saved nor touched (FX-106)
    const NFT_TABLES = array('inet tlania');
    const BACKUPENGINE = '/usr/share/tlania/privileged/backupengine';
    const PLATFORM_CLASS = '/usr/share/tlania/libs/TlaniaPlatform.class.php';
    const MODULE_INSTALLER = '/usr/share/tlania/module_installer';
    const MODULE_STATE = '/var/lib/tlania/modules';
    const FIRSTBOOT_MARKERS = '/var/lib/tlania-firstboot/pending /var/lib/tlania-firstboot/firewall-pending';
    const SYSTEM_DBS = 'information_schema performance_schema mysql sys';
    // generated /etc/asterisk files without the marker, and module configs named *_custom.conf
    // (state-inventory.md section 4; the same rule as tlania-export etc_class)
    const ETC_GENERATED = 'res_fax.conf res_fax_digium.conf musiconhold_additional.conf chan_dahdi_groups.conf manager.conf tlaniapbx.conf issabelpbx.conf';
    const ETC_MODULE_CUSTOM = 'cdr_custom.conf cel_custom.conf cdr_sqlite3_custom.conf cel_sqlite3_custom.conf';
    const NAME_SQLITE = 'settings.db menu.db acl.db meet.db';
    // SQLite files whose row counts the menu merge changes (tlania-menumerge, tlania-menuremove)
    const MENU_SQLITE = 'menu.db acl.db';
    // session and cache tables of the webmail: Roundcube deletes expired rows itself (its garbage
    // collection, roundcube-gc, the next login), so after the load their row count may differ
    // from the manifest; verify only requires the table (T18.5 D2)
    const VOLATILE_TABLES = 'roundcubedb.session roundcubedb.cache roundcubedb.cache_shared roundcubedb.cache_index roundcubedb.cache_thread roundcubedb.cache_messages';
    // SQLite files holding secrets (state-inventory.md section 3: GUI password hashes, mailbox and
    // mailing list passwords, FTP backup password): installed 0640, never readable by others (T18.6 F6)
    const SECRET_SQLITE = 'acl.db email.db FTP.db';
    // export layout (manifest-v1 section 2): every member of the root-only copy matches it
    const LAYOUT = '#^(manifest\.json|SHA256SUMS|astdb\.txt|mariadb|sqlite|astdb|files|report|mariadb/[^/]+\.sql|sqlite/[^/]+\.db|astdb/(astdb\.sqlite3|astdb)|files/[^/]+\.tar|report/[a-z-]+\.txt)$#D';

    public $root = '';          // fake root of the tests; '' on a real system
    public $test = FALSE;
    public $dir;                // directory of this file (path map, sasldb reader, ../migration)
    public $opt = array();
    public $out;                // callable(string) for every user-facing line

    private $map;
    private $pdo = NULL;
    private $dbPass = NULL;
    private $dbSocket = NULL;
    private $state = NULL;
    private $export = NULL;     // root-only copy of the export (the only one read after the check)
    private $exportPath = NULL; // the export as given on the command line
    private $manifest = NULL;
    private $exportSha = NULL;
    private $plan = array();
    private $notes = array();   // report lines of the current run
    private $work = NULL;
    private $me = NULL;

    public function __construct($sDir, array $opt, $out)
    {
        $this->dir = $sDir;
        $this->opt = $opt;
        $this->out = $out;
        $this->test = (posix_geteuid() != 0);
        if ($this->test) {
            $this->root = rtrim((string)getenv('TLANIA_IMPORT_ROOT'), '/');
            $pw = posix_getpwuid(posix_geteuid());
            $this->me = $pw['name'];
        }
    }

    /* ---------------------------------------------------------------- basics ------------ */

    public function say($s) { call_user_func($this->out, self::clean($s)); }
    /* text of the export (manifest, report files, member names) without control characters: no
     * terminal escape sequence reaches the screen, the log or the report (T18.6 F5). Tabs and
     * newlines stay; C0, DEL and the UTF-8 C1 controls go. */
    public static function clean($s)
    {
        return preg_replace('/[\x00-\x08\x0b-\x1f\x7f]|\xc2[\x80-\x9f]/', '', (string)$s);
    }
    private function note($s) { $this->notes[] = $s; $this->say("  $s"); }
    private function refuse($s) { throw new TlaniaImportRefused($s); }
    private function fail($s) { throw new TlaniaImportFailed($s); }
    // path on the target system (with the fake root of the tests)
    public function p($s) { return $this->root.$s; }
    private function utc() { return gmdate('Y-m-d\TH:i:s\Z'); }
    // one machine-readable report line (T18.5 harness): fields joined by tabs, no tab or newline inside
    private function line()
    {
        $f = array();
        foreach (func_get_args() as $a) $f[] = str_replace(array("\t", "\n", "\r"), ' ', (string)$a);
        $this->say(implode("\t", $f));
    }
    // final outcome of an item (ITEM line): load, rename, copy, regenerate, report or skipped
    private function outcome($sItem, $sCat, $sDetail)
    {
        if (!is_null($this->state)) { $this->state['items'][$sItem] = array($sCat, $sDetail); $this->writeState(); }
    }

    private function env($sName)
    {
        if (!$this->test) return NULL;
        $v = getenv($sName);
        return ($v === FALSE || $v === '') ? NULL : $v;
    }

    // command: an absolute path on the real system, the basename (PATH stubs) in the tests
    private function cmd($sPath)
    {
        return $this->test ? basename($sPath) : $sPath;
    }

    private function have($sPath)
    {
        if (!$this->test) return is_file($sPath) && is_executable($sPath);
        foreach (explode(':', (string)getenv('PATH')) as $d) {
            if ($d !== '' && is_file("$d/".basename($sPath)) && is_executable("$d/".basename($sPath))) return TRUE;
        }
        return FALSE;
    }

    private function run(array $argv, &$output = NULL, array $options = array())
    {
        return be_run($argv, $output, $options);
    }

    // argv run as $sUser (runuser/setsid of backupengine; the tests stub both)
    private function asUser($sUser, array $argv)
    {
        return be_user_argv($this->test ? $this->me : $sUser, $argv);
    }

    public function platform($sKey)
    {
        try {
            return TlaniaPlatform::get($sKey);
        } catch (RuntimeException $e) {
            $this->fail('platform layer: '.$e->getMessage());
        }
    }

    /* ---------------------------------------------------------------- libraries --------- */

    public function load()
    {
        if (!function_exists('error_exit')) {
            // backupengine's fatal paths become exceptions of the running step
            function error_exit($sMsg, $errorcode = 1) { throw new TlaniaImportFailed(trim($sMsg)); }
        }
        $sEngine = $this->env('TLANIA_IMPORT_BACKUPENGINE') ?: self::BACKUPENGINE;
        $sClass = $this->env('TLANIA_IMPORT_PLATFORM_CLASS') ?: self::PLATFORM_CLASS;
        foreach (array($sEngine => 'tlania-system', $sClass => 'tlania-config-helpers') as $f => $pkg) {
            if (!is_file($f)) $this->refuse("$f is not installed (package $pkg): tlania-import needs it");
            $st = stat($f);
            if (!$this->test && ($st['uid'] != 0 || ($st['mode'] & 0022))) $this->refuse("$f is not root-owned or is writable by others");
        }
        if (!defined('TLANIA_HELPER_NO_MAIN')) define('TLANIA_HELPER_NO_MAIN', TRUE);
        require_once $sClass;
        if ($this->env('TLANIA_IMPORT_PLATFORM_FILE')) $GLOBALS['TLANIA_PLATFORM_FILE'] = $this->env('TLANIA_IMPORT_PLATFORM_FILE');
        ob_start();
        require_once $sEngine;
        ob_end_clean();
        $GLOBALS['BE_WORK_BASE'] = $this->p(self::WORK_DIR);
        $GLOBALS['BE_PASSWD_PATH'] = $this->p('/etc/tlania.conf');
        $GLOBALS['BE_MIGRATION_DIR'] = $this->migrationDir();
        if ($this->test) {
            $GLOBALS['BE_RESTORE_USERS'] = array($this->me);
            $GLOBALS['BE_SQL_USER'] = $this->me;
            $GLOBALS['BE_SECRET_BASE'] = $this->p(self::WORK_DIR);
            $GLOBALS['BE_RESTORE_MIN_FREE'] = 0;
            $GLOBALS['BE_EMAIL_DB'] = $this->p('/var/www/db/email.db');
        } else {
            putenv('PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin');
        }
        $sMap = $this->dir.'/path-map.tsv';
        $this->map = tlania_path_map_read($sMap);
        if ($this->map === FALSE) $this->refuse("cannot read the path map $sMap");
    }

    private function migrationDir()
    {
        return realpath($this->dir.'/../migration') ?: $this->dir.'/../migration';
    }

    /* ---------------------------------------------------------------- MariaDB ----------- */

    private function dbSetup()
    {
        if (!is_null($this->pdo)) return $this->pdo;
        $keys = $this->confKeys();
        $this->dbPass = isset($keys['mysqlrootpwd']) ? $keys['mysqlrootpwd'] : '';
        $this->dbSocket = $this->env('TLANIA_IMPORT_DB_SOCKET') ?: $this->platform('file.mariadb_socket');
        putenv('MYSQL_UNIX_PORT='.$this->dbSocket);
        try {
            $this->pdo = new PDO('mysql:unix_socket='.$this->dbSocket.';charset=utf8mb4', 'root', $this->dbPass);
            $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        } catch (PDOException $e) {
            $this->refuse('MariaDB does not answer as root on '.$this->dbSocket.': '.$e->getMessage());
        }
        // backupengine's root connection and password (be_mysql_root_pdo, be_mysql_run)
        $GLOBALS['rootconn'] = $this->pdo;
        $GLOBALS['sMysqlRootPass'] = $this->dbPass;
        return $this->pdo;
    }

    private function confKeys()
    {
        $keys = array();
        $f = $this->p('/etc/tlania.conf');
        if (is_file($f)) foreach (file($f) as $s) {
            if (preg_match('/^(\w+)=(.*)$/D', rtrim($s, "\r\n"), $m)) $keys[$m[1]] = $m[2];
        }
        return $keys;
    }

    private function cnfText()
    {
        $p = (string)$this->dbPass;
        $s = "[client]\nuser=root\nsocket=".$this->dbSocket."\n";
        if ($p !== '') $s .= 'password="'.strtr($p, array('\\' => '\\\\', '"' => '\\"', "\n" => '\\n')).'"'."\n";
        return $s;
    }

    // mariadb / mariadb-dump as root; credentials through a pipe on fd 3, never argv or disk
    private function dbcli($sTool, array $args, $sStdin = NULL, $sStdout = NULL, &$output = NULL)
    {
        $this->dbSetup();
        $pipes = NULL;
        $d = array(
            0 => is_null($sStdin) ? array('file', '/dev/null', 'r') : array('file', $sStdin, 'r'),
            1 => is_null($sStdout) ? array('pipe', 'w') : array('file', $sStdout, 'w'),
            2 => array('pipe', 'w'),
            3 => array('pipe', 'r'),
        );
        $argv = array_merge(array($this->cmd($sTool), '--defaults-extra-file=/dev/fd/3'), $args);
        $proc = @proc_open($argv, $d, $pipes);
        if (!is_resource($proc)) return -1;
        fwrite($pipes[3], $this->cnfText());
        fclose($pipes[3]);
        $output = is_null($sStdout) ? stream_get_contents($pipes[1]) : '';
        if (is_null($sStdout)) fclose($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $rc = proc_close($proc);
        if ($rc != 0 && trim($err) !== '') $this->say('  '.basename($sTool).': '.strtok(trim($err), "\n"));
        return $rc;
    }

    private function databases()
    {
        $dbs = array();
        foreach ($this->dbSetup()->query('SELECT schema_name FROM information_schema.schemata ORDER BY schema_name')
            ->fetchAll(PDO::FETCH_COLUMN) as $d) {
            if (!in_array($d, explode(' ', self::SYSTEM_DBS), TRUE)) $dbs[] = $d;
        }
        return $dbs;
    }

    private function qi($s) { return '`'.str_replace('`', '``', $s).'`'; }

    private function tableCounts($sDb)
    {
        $pdo = $this->dbSetup();
        $sth = $pdo->prepare("SELECT table_name, engine FROM information_schema.tables WHERE table_schema = ?"
            ." AND table_type IN ('BASE TABLE','SYSTEM VERSIONED') ORDER BY table_name");
        $sth->execute(array($sDb));
        $counts = array();
        foreach ($sth->fetchAll(PDO::FETCH_NUM) as $r) {
            $counts[$r[0]] = (int)$pdo->query('SELECT COUNT(*) FROM '.$this->qi($sDb).'.'.$this->qi($r[0]))->fetchColumn();
        }
        return $counts;
    }

    private function count($sql)
    {
        try {
            return (int)$this->dbSetup()->query($sql)->fetchColumn();
        } catch (PDOException $e) {
            return NULL;   // table or database absent
        }
    }

    /* ---------------------------------------------------------------- export ------------ */

    /* Validated export (T18.6 F2): the export is first copied into a new root-only directory
     * under /var/tmp/tlania-import (a .tar.gpg decrypted, a directory archived), every member
     * through the be_safe_extract rules, and only that copy is checked and read afterwards: a
     * member changed or swapped for a link in the original after the check changes nothing. */
    public function openExport($sPath)
    {
        $sPath = rtrim($sPath, '/');
        $this->exportPath = $sPath;
        $saved = $this->savedCopy($sPath);
        if (!is_null($saved)) {
            // resuming (or a dry run of) a failed import of this export: its copy is checked again
            // below, but never made twice
            $this->say('note: using the checked copy of the recorded import ('.self::COPY_DIR.')');
            $this->export = $saved;
        } elseif (is_dir($sPath) && !is_link($sPath)) {
            if (!empty($this->opt['passphrase-file'])) $this->say('note: --passphrase-file is ignored, the export is a directory');
            $tar = $this->packDir($sPath);
        } elseif (is_file($sPath) && !is_link($sPath) && preg_match('/\.tar\.gpg$/', $sPath)) {
            if (empty($this->opt['passphrase-file'])) $this->refuse("$sPath is encrypted: give --passphrase-file FILE");
            $tar = $this->decrypt($sPath, $this->opt['passphrase-file']);
        } else {
            $this->refuse("$sPath is neither an export directory nor a tlania-export-*.tar.gpg file");
        }
        if (is_null($saved)) $this->export = $this->unpack($tar);
        $v = tlania_export_validate($this->export, $this->map, 'be_tar_list');
        if (count($v['errors']) > 0) {
            $lines = array_slice($v['errors'], 0, 20);
            if (count($v['errors']) > 20) $lines[] = '... '.(count($v['errors']) - 20).' more';
            $this->refuse("the export is not valid (manifest-v1):\n    ".implode("\n    ", $lines));
        }
        $this->manifest = $v['manifest'];
        $this->exportSha = hash_file('sha256', $this->export.'/SHA256SUMS');
        $this->buildPlan();
    }

    /* The copy kept by a failed import of the same export (same path as the state records, the
     * sha256 of its SHA256SUMS equal to the recorded one), in a root-only directory: nobody else
     * can have changed it since it was checked. NULL when there is none to use. */
    private function savedCopy($sPath)
    {
        $c = $this->p(self::COPY_DIR);
        $st = @lstat($c);
        if ($st === FALSE) return NULL;
        $state = file_exists($this->statePath()) ? $this->readState() : NULL;
        if (is_null($state) || rtrim((string)$state['export_path'], '/') !== $sPath
            || ($st['mode'] & 0170000) != 0040000 || !$this->privileged($st) || ($st['mode'] & 0077)
            || !is_file("$c/SHA256SUMS") || hash_file('sha256', "$c/SHA256SUMS") !== $state['export_sha256']) {
            return NULL;
        }
        return $c;
    }

    // after a failed step: keep the checked copy for the resume (moved, never copied again)
    private function keepCopy()
    {
        $c = $this->p(self::COPY_DIR);
        if (is_null($this->export) || $this->export === $c) return;
        if (file_exists($c) || is_link($c)) $this->rmTree($c);
        if (!@rename($this->export, $c)) {
            // another file system: the resume copies the export again
            $this->say('note: the checked copy of the export could not be kept in '.self::COPY_DIR);
            return;
        }
        @chmod($c, 0700);
        $this->export = $c;
    }

    private function dropCopy()
    {
        $c = $this->p(self::COPY_DIR);
        if (file_exists($c) || is_link($c)) $this->rmTree($c);
    }

    private function workDir()
    {
        if (!is_null($this->work)) return $this->work;
        $sBase = $this->p(self::WORK_DIR);
        $bNew = !file_exists($sBase) && !is_link($sBase);
        $base = be_work_base();   // /var/tmp/tlania-import, root-only (checks every ancestor)
        $this->work = be_private_dir($base, 'run');
        be_remove_on_exit($this->work);
        // a base created by this run goes too when it is empty (a dry run leaves nothing behind)
        if ($bNew) register_shutdown_function(function () use ($base) { @rmdir($base); });
        return $this->work;
    }

    // bytes a copy of the export may take under the work directory: the copy and its archive
    // both live there for a moment, and a tenth of the free space is never used (T18.6 F3)
    private function copyLimit()
    {
        return (int)floor($this->freeBytes($this->p(self::WORK_DIR)) * 0.45);
    }

    /* Runs $argv with its standard output written to the new file $sOut (0600) and stops it as
     * soon as more than $iLimit bytes came: a decompression bomb never fills the disk. Returns the
     * exit code, or -2 when the limit was reached. */
    private function runCapped(array $argv, $sOut, $iLimit, &$sErr)
    {
        $old = umask(0077);
        $h = @fopen($sOut, 'x');
        umask($old);
        if ($h === FALSE) $this->fail("cannot create $sOut");
        $pipes = NULL;
        $proc = @proc_open($argv, array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
        if (!is_resource($proc)) { fclose($h); return -1; }
        $n = 0;
        $sErr = '';
        $bOver = FALSE;
        $open = array(1 => $pipes[1], 2 => $pipes[2]);
        // both pipes through select: a command writing much to stderr never blocks
        while (count($open) && !$bOver) {
            $r = array_values($open); $wr = NULL; $ex = NULL;
            if (stream_select($r, $wr, $ex, NULL) === FALSE) break;
            foreach ($r as $p) {
                $k = array_search($p, $open, TRUE);
                $chunk = fread($p, 1048576);
                if ($chunk === '' || $chunk === FALSE) { fclose($p); unset($open[$k]); continue; }
                if ($k == 2) { if (strlen($sErr) < 65536) $sErr .= $chunk; continue; }
                $n += strlen($chunk);
                if ($n > $iLimit || fwrite($h, $chunk) !== strlen($chunk)) { $bOver = TRUE; break; }
            }
        }
        fclose($h);
        if ($bOver) proc_terminate($proc, 9);
        foreach ($open as $p) fclose($p);
        $rc = proc_close($proc);
        if ($bOver) { @unlink($sOut); return -2; }
        return $rc;
    }

    // a directory only root (the running user in the tests) can change: owner and not writable by
    // group or others; a sticky ancestor (/tmp) is fine, its entries cannot be renamed by others
    private function privileged($st)
    {
        return $st['uid'] == 0 || ($this->test && $st['uid'] == posix_geteuid());
    }

    /* The export directory as one archive in the work directory. A directory of another user is
     * archived as that user (a link or a swap then reaches only what that user may read); a
     * directory of root is archived by root only when nobody else can change the tree. */
    private function packDir($sGiven)
    {
        // the real path: its ancestors are directories (a link among them is resolved once here)
        $sDir = realpath($sGiven);
        $st = ($sDir === FALSE) ? FALSE : lstat($sDir);
        if ($st === FALSE || ($st['mode'] & 0170000) != 0040000) $this->refuse("$sGiven is not a readable directory");
        if ($this->privileged($st)) {
            $sPath = '';
            $parts = explode('/', trim($sDir, '/'));
            foreach ($parts as $k => $sPart) {
                $sPath .= '/'.$sPart;
                $a = @lstat($sPath);
                $bLast = ($k == count($parts) - 1);
                if ($a === FALSE || !$this->privileged($a) || (($a['mode'] & 0022) && ($bLast || !($a['mode'] & 01000)))) {
                    $this->refuse("$sDir is not safe to read as root: $sPath is not owned by root or is writable by group or others"
                        .' (copy the export into a directory only root can change)');
                }
            }
            $bad = array();
            try {
                $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sDir, FilesystemIterator::SKIP_DOTS),
                    RecursiveIteratorIterator::SELF_FIRST);
                foreach ($it as $f) {
                    if ($f->isLink() || !$f->isDir()) continue;
                    $a = lstat($f->getPathname());
                    if (!$this->privileged($a) || ($a['mode'] & 0022)) $bad[] = substr($f->getPathname(), strlen($sDir) + 1);
                }
            } catch (UnexpectedValueException $e) {
                $this->refuse("cannot read $sGiven: ".$e->getMessage());
            }
            if (count($bad)) $this->refuse("$sDir is not safe to read as root: not owned by root or writable by group or others: "
                .implode(', ', array_slice($bad, 0, 5)).' (copy the export into a directory only root can change)');
        } else {
            $pw = posix_getpwuid($st['uid']);
            if ($pw === FALSE) $this->refuse("$sDir belongs to uid {$st['uid']}, which has no user name: copy it into a directory of root");
        }
        $names = array();
        foreach ((array)@scandir($sDir) as $n) if ($n !== '.' && $n !== '..') $names[] = $n;
        if (count($names) == 0) $this->refuse("$sGiven is empty or unreadable: not an export");
        // GNU tar never follows a link while it archives (no -h): a link is archived as a link
        $argv = array_merge(array('tar', '--format=posix', '-C', $sDir, '-cf', '-', '--'), $names);
        if (!$this->privileged($st)) $argv = $this->asUser($pw['name'], $argv);
        $w = $this->workDir();
        $tar = "$w/export.tar";
        $err = '';
        $rc = $this->runCapped($argv, $tar, $this->copyLimit(), $err);
        if ($rc == -2) $this->refuse('not enough free space under '.self::WORK_DIR.": $sDir is larger than the free space allows"
            .' (the import checks and reads a copy of it)');
        if ($rc != 0) $this->refuse("cannot copy $sDir".($this->privileged($st) ? '' : ' as its owner '.$pw['name']).': '.self::clean(strtok(trim($err), "\n")));
        return $tar;
    }

    // the archive of the export unpacked in the work directory (be_safe_extract, layout only)
    private function unpack($tar)
    {
        $stage = $this->workDir().'/export';
        mkdir($stage, 0700);
        $layout = self::LAYOUT;
        $members = be_safe_extract('export', $tar, $stage, function ($n, $t) use ($layout) {
            return preg_match($layout, $n) === 1;
        });
        @unlink($tar);
        if ($members === FALSE) $this->refuse('the export is not a valid archive or holds a member outside the export layout (see the message above)');
        return $stage;
    }

    private function decrypt($sFile, $sPass)
    {
        if (!is_file($sPass) || !is_readable($sPass) || filesize($sPass) == 0) $this->refuse("passphrase file $sPass is missing, unreadable or empty");
        $gpg = $this->have('/usr/bin/gpg') ? '/usr/bin/gpg' : NULL;
        if (is_null($gpg)) $this->refuse('gpg is not installed (package gnupg): needed for an encrypted export');
        $w = $this->workDir();
        $home = "$w/gnupg";
        mkdir($home, 0700);
        $tar = "$w/export.tar";
        $out = NULL;
        $err = '';
        $limit = $this->copyLimit();
        $rc = $this->runCapped(array($this->cmd($gpg), '--homedir', $home, '--batch', '--no-tty', '--quiet', '--pinentry-mode',
            'loopback', '--passphrase-file', $sPass, '--decrypt', '--output', '-', '--', $sFile), $tar, $limit, $err);
        $this->run(array($this->cmd('/usr/bin/gpgconf'), '--homedir', $home, '--kill', 'all'), $out);
        if ($rc == -2) $this->refuse('not enough free space under '.self::WORK_DIR
            .": the decrypted export is larger than the free space allows (stopped after $limit bytes)");
        if ($rc != 0 || !is_file($tar)) { @unlink($tar); $this->refuse('cannot decrypt '.basename($sFile).': wrong passphrase, or not a tlania-export file'); }
        return $tar;
    }

    /* ---------------------------------------------------------------- plan -------------- */

    // Debian path of a path-map row (the layer key wins), or NULL
    private function target($sItem)
    {
        $r = $this->map[$sItem];
        if ($r['layer_key'] !== '-') return $this->platform($r['layer_key']);
        return ($r['debian_path'] === '-') ? NULL : $r['debian_path'];
    }

    // owner:group by name -> array(user, group) (the running user in the tests)
    private function owner($sItem)
    {
        $og = $this->map[$sItem]['owner_group'];
        if ($og === '-' || strpos($og, ':') === FALSE) return array('root', 'root');
        list($u, $g) = explode(':', $og, 2);
        if ($g === 'sasl' && $sItem === 'mail-sasldb') $g = $this->platform('group.sasldb');
        if ($g === 'ssl-cert' && $sItem === 'tls-key') $g = $this->platform('group.tls_key');
        return array($u, $g);
    }

    // array(dir mask, file mask) of a path-map mode "0NNN" or "0DDD/0FFF"
    private function modes($sItem)
    {
        $m = $this->map[$sItem]['mode'];
        if (preg_match('#^(0[0-7]{3})/(0[0-7]{3})$#D', $m, $mm)) return array(octdec($mm[1]), octdec($mm[2]));
        if (preg_match('#^0[0-7]{3}$#D', $m)) return array(0755, octdec($m));
        return array(0755, 0644);
    }

    private function buildPlan()
    {
        $m = $this->manifest;
        $plan = array();
        $add = function ($kind, $item, $label, $action, $step, $bytes, $extra = array()) use (&$plan) {
            $cats = array('mariadb' => 'load', 'none' => 'report', 'report' => 'report', 'skipped' => 'skipped');
            $cat = isset($cats[$kind]) ? $cats[$kind] : 'copy';
            if ($kind === 'skipped' && strpos($action, 'regenerate') === 0) $cat = 'regenerate';
            if ($item === 'network-identity' || $item === 'crontabs') $cat = 'report';
            $plan[] = array_merge(array('kind' => $kind, 'item' => $item, 'label' => $label, 'action' => $action,
                'step' => $step, 'bytes' => $bytes, 'cat' => $cat), $extra);
        };
        foreach ($m['mariadb']['databases'] as $d) {
            $i = $d['item'];
            if (is_null($i)) { $add('none', NULL, 'mariadb:'.$d['name'], 'not imported: no path-map row (reported)', NULL, $d['bytes']); continue; }
            $h = $this->map[$i]['handler'];
            if ($h === 'copiar') $add('mariadb', $i, 'mariadb:'.$d['name'], 'load (drop and load the dump)', 'mariadb', $d['bytes'], array('db' => $d));
            else $add('report', $i, 'mariadb:'.$d['name'], 'report only ('.$h.')', NULL, $d['bytes']);
        }
        foreach ($m['sqlite'] as $q) {
            $i = $q['item'];
            if (is_null($i)) { $add('none', NULL, 'sqlite/'.$q['name'], 'not imported: no path-map row (reported)', NULL, $q['bytes']); continue; }
            if ($this->map[$i]['handler'] !== 'copiar') { $add('report', $i, 'sqlite/'.$q['name'], 'report only', NULL, $q['bytes']); continue; }
            list($u, $g) = $this->owner($i);
            $add('sqlite', $i, 'sqlite/'.$q['name'], 'copy to '.$this->target($i)." as $u:$g ".$this->map[$i]['mode'],
                'sqlite', $q['bytes'], array('sqlite' => $q));
        }
        if (!is_null($m['astdb'])) {
            $a = $m['astdb'];
            if ($a['format'] === 'sqlite') {
                list($u, $g) = $this->owner('astdb');
                $add('astdb', 'astdb', $a['file'], 'copy to '.$this->target('astdb')." as $u:$g ".$this->map['astdb']['mode'], 'files', $a['bytes']);
            } else {
                $add('report', 'astdb', $a['file'], 'not imported: format '.$a['format'].' (convert by hand, known limit)', NULL, $a['bytes']);
            }
        }
        foreach ($m['files'] as $f) {
            $i = $f['item'];
            $h = $this->map[$i]['handler'];
            if ($h !== 'copiar') { $add('report', $i, $f['file'], 'report only (informar)', NULL, $f['content_bytes'], array('fileinfo' => $f)); continue; }
            $t = $this->target($i);
            list($u, $g) = $this->owner($i);
            $own = "$u:$g ".$this->map[$i]['mode'];
            switch ($i) {
            case 'mail-sasldb':
                $add('sasldb', $i, $f['file'], "convert the accounts into $t (saslpasswd2) as $own", 'mail', $f['content_bytes'], array('fileinfo' => $f));
                break;
            case 'mail-spool': case 'mail-cyrus-domain':
                $add('mailtree', $i, $f['file'], "copy to $t as $own, then reconstruct", 'mail', $f['content_bytes'], array('fileinfo' => $f));
                break;
            case 'fail2ban-ignoreip':
                $add('ignoreip', $i, $f['file'], "ignoreip of each jail into $t (fb_client setjail)", 'firewall', $f['content_bytes'], array('fileinfo' => $f));
                break;
            case 'asterisk-etc-custom':
                $add('file', $i, $f['file'], "copy the administrator files to $t as $own", 'files', $f['content_bytes'], array('fileinfo' => $f));
                break;
            default:
                $add('file', $i, $f['file'], "copy to $t as $own", 'files', $f['content_bytes'], array('fileinfo' => $f));
            }
        }
        foreach ($m['skipped'] as $k) {
            $why = ($k['reason'] === 'not-applicable') ? 'regenerate (the new system writes it)'
                : 'not exported ('.$k['reason'].')';
            $add('skipped', $k['item'], $k['item'], $why, NULL, 0);
        }
        // items the export never names: regenerar rows absent from the source are not listed
        $this->plan = $plan;
    }

    private function planOf($sKind)
    {
        $r = array();
        foreach ($this->plan as $e) if ($e['kind'] === $sKind) $r[] = $e;
        return $r;
    }

    /* ---------------------------------------------------------------- preconditions ----- */

    // names of the conditions that make this system not "new" (T18.3: checked, not assumed)
    public function freshness()
    {
        $bad = array();
        foreach (array('users', 'devices', 'trunks') as $t) {
            $n = $this->count("SELECT COUNT(*) FROM asterisk.$t");
            if (!is_null($n) && $n > 0) $bad[] = "asterisk.$t has $n rows";
        }
        $acl = $this->p('/var/www/db/acl.db');
        $n = $this->sqliteCount($acl, "SELECT COUNT(*) FROM acl_user WHERE name <> 'admin'");
        if (!is_null($n) && $n > 0) $bad[] = "acl_user has $n users besides the built-in admin";
        $n = $this->sqliteCount($this->p('/var/www/db/email.db'), 'SELECT COUNT(*) FROM accountuser');
        if (!is_null($n) && $n > 0) $bad[] = "email.db has $n mailboxes";
        foreach (explode(' ', self::FIRSTBOOT_MARKERS) as $f) {
            if (file_exists($this->p($f))) $bad[] = "the first boot has not finished ($f exists)";
        }
        return $bad;
    }

    private function sqliteCount($sFile, $sql)
    {
        if (!is_file($sFile)) return NULL;
        try {
            $c = new PDO('sqlite:'.$sFile, NULL, NULL, array(PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY));
            $c->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            return (int)$c->query($sql)->fetchColumn();
        } catch (PDOException $e) {
            return NULL;
        }
    }

    // dpkg version comparison (verrevcmp of dpkg), -1/0/1
    public static function vercmp($a, $b)
    {
        $split = function ($v) {
            $e = 0;
            if (preg_match('/^(\d+):(.*)$/D', $v, $m)) { $e = (int)$m[1]; $v = $m[2]; }
            $r = '';
            if (($p = strrpos($v, '-')) !== FALSE) { $r = substr($v, $p + 1); $v = substr($v, 0, $p); }
            return array($e, $v, $r);
        };
        $order = function ($c) {
            if ($c === '~') return -1;
            if ($c === '' || ctype_digit($c)) return 0;
            if (ctype_alpha($c)) return ord($c);
            return ord($c) + 256;
        };
        $cmp = function ($x, $y) use ($order) {
            while ($x !== '' || $y !== '') {
                $fd = 0;
                while (($x !== '' && !ctype_digit($x[0])) || ($y !== '' && !ctype_digit($y[0]))) {
                    $ac = ($x !== '') ? $order($x[0]) : 0;
                    $bc = ($y !== '') ? $order($y[0]) : 0;
                    if ($ac != $bc) return ($ac < $bc) ? -1 : 1;
                    $x = substr($x, 1); $y = substr($y, 1);
                }
                preg_match('/^0*(\d*)/', $x, $mx); preg_match('/^0*(\d*)/', $y, $my);
                $x = substr($x, strspn($x, '0123456789')); $y = substr($y, strspn($y, '0123456789'));
                $nx = $mx[1]; $ny = $my[1];
                if (strlen($nx) != strlen($ny)) return (strlen($nx) < strlen($ny)) ? -1 : 1;
                $c = strcmp($nx, $ny);
                if ($c != 0) return ($c < 0) ? -1 : 1;
            }
            return 0;
        };
        list($ea, $va, $ra) = $split($a);
        list($eb, $vb, $rb) = $split($b);
        if ($ea != $eb) return ($ea < $eb) ? -1 : 1;
        $c = $cmp($va, $vb);
        return ($c != 0) ? $c : $cmp($ra, $rb);
    }

    // RPM version-release -> the Debian native version of the same build (5.0.0-19.el10 -> 5.0.0.19)
    public static function rpmToDeb($s)
    {
        if (!preg_match('/^(\d[0-9.]*)-(\d+)(\..*)?$/D', $s, $m)) return NULL;
        return $m[1].'.'.$m[2];
    }

    // installed Tlania package => array(source package, source version as Debian, installed version)
    public function packagePairs()
    {
        $installed = array();
        $out = NULL;
        $this->run(array($this->cmd($this->platform('bin.pkg_query')), '-W', '-f=${Package}\t${Version}\t${db:Status-Status}\n'), $out);
        foreach ((array)$out as $l) {
            $c = explode("\t", $l);
            if (count($c) == 3 && $c[2] === 'installed') $installed[$c[0]] = $c[1];
        }
        $pairs = array();
        foreach ($this->manifest['packages'] as $p) {
            $n = $p['name'];
            if (stripos($n, 'issabel') === 0) $n = 'tlania'.substr($n, 7);
            if (stripos($n, 'tlania') !== 0) continue;
            try { $deb = TlaniaPlatform::pkg($n); } catch (RuntimeException $e) { $deb = $n; }
            $deb = strtolower($deb);
            if (!isset($installed[$deb])) continue;
            $pairs[$deb] = array($p['name'], self::rpmToDeb($p['version']), $installed[$deb], $p['version']);
        }
        ksort($pairs);
        return $pairs;
    }

    public function versionProblems()
    {
        $bad = array();
        foreach ($this->packagePairs() as $deb => $x) {
            list($src, $srcDeb, $inst) = $x;
            if (!is_null($srcDeb) && self::vercmp($srcDeb, $inst) > 0) $bad[] = "$src {$x[3]} is newer than $deb $inst on this system";
        }
        return $bad;
    }

    private function freeBytes($sPath)
    {
        $o = $this->env('TLANIA_IMPORT_FREE_BYTES');
        if (!is_null($o)) return (float)$o;
        while (!file_exists($sPath) && $sPath !== '/' && $sPath !== '') $sPath = dirname($sPath);
        $f = @disk_free_space($sPath === '' ? '/' : $sPath);
        return ($f === FALSE) ? 0.0 : $f;
    }

    // filesystems that receive data, each with the bytes it receives (x2 must be free)
    public function spaceProblems()
    {
        $need = array();
        $total = 0;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->export, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) $total += $f->getSize();
        $add = function ($sPath, $n) use (&$need) {
            $p = $sPath;
            while (!file_exists($p) && $p !== '/' && $p !== '') $p = dirname($p);
            $st = @stat($p === '' ? '/' : $p);
            $dev = $st ? $st['dev'] : 0;
            if (!isset($need[$dev])) $need[$dev] = array($sPath, 0);
            $need[$dev][1] += $n;
        };
        $add($this->p(self::WORK_DIR), $total);
        $add($this->p(self::STATE_DIR), $total);
        foreach ($this->plan as $e) {
            if (is_null($e['step']) || $e['bytes'] <= 0) continue;
            if ($e['kind'] === 'mariadb') $add($this->p('/var/lib/mysql'), $e['bytes']);
            elseif ($e['kind'] === 'sqlite') $add($this->p('/var/www/db'), $e['bytes']);
            elseif (!is_null($e['item']) && isset($this->map[$e['item']]) && !is_null($t = $this->target($e['item']))) $add($this->p($t), $e['bytes']);
        }
        $bad = array();
        foreach ($need as $x) {
            list($sPath, $n) = $x;
            $free = $this->freeBytes($sPath);
            if ($free < 2 * $n) $bad[] = sprintf('not enough free space for %s: %.0f bytes free, %.0f needed (2x %.0f)', $sPath, $free, 2 * $n, $n);
        }
        return $bad;
    }

    /* ---------------------------------------------------------------- state ------------- */

    private function statePath() { return $this->p(self::STATE_DIR.'/state'); }

    public function readState()
    {
        $f = $this->statePath();
        if (!file_exists($f)) return NULL;
        $s = json_decode((string)@file_get_contents($f), TRUE);
        if (!is_array($s) || !isset($s['export_sha256'], $s['steps'])) $this->refuse("$f is not a tlania-import state file: move it away or run --rollback");
        return $s;
    }

    private function writeState()
    {
        $d = $this->p(self::STATE_DIR);
        if (!is_dir($d)) { @mkdir(dirname($d), 0755, TRUE); @mkdir($d, 0700); }
        @chmod($d, 0700);
        $tmp = $d.'/.state.'.bin2hex(random_bytes(4));
        $old = umask(0077);
        $ok = file_put_contents($tmp, json_encode($this->state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n") !== FALSE && rename($tmp, $this->statePath());
        umask($old);
        if (!$ok) $this->fail('cannot write the state file '.$this->statePath());
    }

    private function setStep($sStep, $sStatus, $sNote = NULL)
    {
        $s =& $this->state['steps'][$sStep];
        $s['status'] = $sStatus;
        if ($sStatus === 'running') { $s['start'] = $this->utc(); $s['end'] = NULL; $s['notes'] = array(); }
        else $s['end'] = $this->utc();
        if (!is_null($sNote)) $s['notes'][] = $sNote;
        $this->writeState();
    }

    public function status()
    {
        $s = $this->readState();
        if (is_null($s)) { $this->say('no import recorded on this system (no '.self::STATE_DIR.'/state)'); return 0; }
        $this->say('export: '.$s['export_path'].' (sha256 of SHA256SUMS '.$s['export_sha256'].')');
        foreach (explode(' ', self::STEPS) as $st) {
            $x = isset($s['steps'][$st]) ? $s['steps'][$st] : array('status' => 'pending');
            $this->line('STEP', $st, $x['status'], (isset($x['start']) ? $x['start'] : '-').' '.(isset($x['end']) ? (string)$x['end'] : '-'));
        }
        return 0;
    }

    /* ---------------------------------------------------------------- dry run ----------- */

    // ITEM and WARNING lines of the T18.5 harness; network-identity and crontabs always "report" (R17)
    private function itemLines()
    {
        $seen = array();
        foreach ($this->plan as $e) {
            $id = is_null($e['item']) ? $e['label'] : $e['item'];
            $cat = $e['cat'];
            $detail = $e['action'];
            if (!is_null($e['item']) && isset($this->state['items'][$e['item']])) list($cat, $detail) = $this->state['items'][$e['item']];
            if ($e['kind'] === 'mariadb' && $e['db']['name'] === 'asterisk' && $this->manifest['source']['names'] === 'issabel' && $cat === 'load') {
                $cat = 'rename';
                $detail = 'loaded, then the D7/D18 name statements';
            }
            $this->line('ITEM', $id, $cat, $detail);
            $seen[$id] = TRUE;
        }
        foreach (array('network-identity' => 'report/network.txt', 'crontabs' => 'report/crontabs.txt') as $i => $f) {
            if (!isset($seen[$i])) $this->line('ITEM', $i, 'report', "$f of the source (reported, never applied)");
        }
        foreach ($this->manifest['warnings'] as $w) $this->line('WARNING', $w['code'], is_null($w['item']) ? '-' : $w['item'], $w['text']);
    }

    public function dryRun()
    {
        $m = $this->manifest;
        $this->say('dry run: nothing is changed');
        $this->say(sprintf('export: %s, format 1, written %s by tlania-export %s', $this->exportPath, $m['created_utc'], $m['tool_version']));
        $this->say(sprintf('source: %s (%s %s, %s, names %s), GUI %s %s', $m['source']['family'], $m['source']['os_id'],
            $m['source']['os_version'], $m['source']['arch'], $m['source']['names'], $m['versions']['gui_package'],
            (string)$m['versions']['gui']));
        $warn = array();
        foreach ($m['warnings'] as $w) $warn[(string)$w['item']][] = $w['code'];
        $this->say('');
        $this->say(sprintf('%-26s %-14s %12s  %-60s %s', 'ITEM', 'STEP', 'BYTES', 'ACTION', 'WARNINGS'));
        foreach ($this->plan as $e) {
            $i = is_null($e['item']) ? '(none)' : $e['item'];
            $w = isset($warn[(string)$e['item']]) ? implode(',', array_unique($warn[(string)$e['item']])) : '';
            if (is_null($e['item'])) $w = (strpos($e['label'], 'mariadb:') === 0) ? 'unknown_database' : 'unknown_sqlite';
            $label = ($e['kind'] === 'skipped') ? $i : "$i ".$e['label'];
            $this->say(sprintf('%-26s %-14s %12s  %-60s %s', $i, is_null($e['step']) ? '-' : $e['step'], $e['bytes'], $e['action'].
                (($e['kind'] === 'skipped' || $e['label'] === $i) ? '' : ' ['.$e['label'].']'), $w));
        }
        $this->say('');
        $this->say('warnings of the export:');
        foreach ($m['warnings'] as $w) $this->say('  '.$w['code'].' '.(is_null($w['item']) ? '-' : $w['item']).': '.$w['text']);
        if (count($m['warnings']) == 0) $this->say('  none');
        $this->say('');
        $this->say('name statements (D7/D18): '.($m['source']['names'] === 'issabel'
            ? 'applied after the MariaDB load and on settings/menu/acl/meet.db; each has a guard'
            : 'the source already uses the Tlania names, every guard is 0'));
        $out = NULL;
        $this->run(array(PHP_BINARY, $this->migrationDir().'/tlania-name-migration', '--list'), $out);
        foreach ((array)$out as $l) if ($l !== '') $this->say('  '.$l);
        $this->say('');
        $this->say(empty($this->opt['keep-admin-password'])
            ? 'GUI admin password: the source one is imported (legacy MD5 rows are upgraded at the next login); --keep-admin-password keeps the password of this system'
            : 'GUI admin password: the password of this system is kept (--keep-admin-password)');
        $this->say('Asterisk is stopped during the import (calls drop) and started again at the end if it was running');
        $this->reportFiles();
        $this->say('');
        foreach (explode(' ', self::STEPS) as $st) $this->line('STEP', $st, 'would-run');
        $this->itemLines();
        return $this->preconditions(TRUE);
    }

    // network identity, cron jobs and other reports of the source: printed, never applied
    private function reportFiles()
    {
        foreach (array('network' => 'network identity of the source (reported, not applied)',
            'crontabs' => 'cron jobs of the source (reported, not applied)',
            'custom-dialplan' => 'administrator dialplan lines using removed APIs or renamed names (port by hand)',
            'config-leftovers' => 'configuration leftovers of the source') as $n => $title) {
            $f = $this->export."/report/$n.txt";
            if (!is_file($f)) continue;
            $lines = array_slice(file($f, FILE_IGNORE_NEW_LINES), 0, 200);
            $this->say('');
            $this->say("$title:");
            if (count($lines) == 0) $this->say('  (empty)');
            foreach ($lines as $l) $this->say('  '.$l);
        }
    }

    // TRUE when every precondition holds; with $bPrint the failures are printed (dry run)
    public function preconditions($bDry = FALSE)
    {
        $state = $this->readState();
        $bad = array();
        if (!is_null($state)) {
            if ($state['export_sha256'] !== $this->exportSha) {
                $bad[] = 'an import of another export is recorded in '.self::STATE_DIR.'/state (sha256 '.$state['export_sha256']
                    .'): only that export can be resumed; run tlania-import --rollback first';
            }
        } else {
            foreach ($this->freshness() as $b) $bad[] = "this system is not a new Tlania: $b (v1 has no merge mode)";
        }
        foreach ($this->versionProblems() as $b) $bad[] = "the source is newer than this system: $b";
        foreach ($this->spaceProblems() as $b) $bad[] = $b;
        if (count($bad) == 0) {
            if ($bDry) $this->say("\npreconditions: all met".(is_null($state) ? '' : ' (resuming the recorded import)'));
            return 0;
        }
        if ($bDry) {
            $this->say('');
            foreach ($bad as $b) $this->say("refused: $b");
            return 1;
        }
        $this->refuse(implode("\n  ", $bad));
    }

    /* ---------------------------------------------------------------- run --------------- */

    // 0 done, 10 nothing to do (already imported), exceptions otherwise
    public function import($sPath)
    {
        $this->preconditions(FALSE);
        $this->state = $this->readState();
        if (is_null($this->state)) {
            $this->state = array('export_sha256' => $this->exportSha, 'export_path' => $sPath, 'created_utc' => $this->utc(),
                'keep_admin_password' => !empty($this->opt['keep-admin-password']), 'steps' => array(), 'flags' => array());
            foreach (explode(' ', self::STEPS) as $st) $this->state['steps'][$st] = array('status' => 'pending');
        }
        $todo = array();
        foreach (explode(' ', self::STEPS) as $st) {
            if (!isset($this->state['steps'][$st]) || $this->state['steps'][$st]['status'] !== 'done') $todo[] = $st;
        }
        if (count($todo) == 0) { $this->dropCopy(); return 10; }
        if (!empty($this->opt['keep-admin-password'])) $this->state['keep_admin_password'] = TRUE;
        $this->say('importing '.$sPath.' (sha256 of SHA256SUMS '.$this->exportSha.')');
        foreach ($todo as $st) {
            $this->notes = array();
            $this->say("step $st");
            $this->setStep($st, 'running');
            try {
                if (getenv('TLANIA_IMPORT_FAIL_AT') === $st) $this->fail('failure injected by TLANIA_IMPORT_FAIL_AT');
                $fn = 'step'.str_replace(' ', '', ucwords(str_replace('-', ' ', $st)));
                $this->$fn();
            } catch (Exception $e) {
                $this->state['steps'][$st]['notes'] = $this->notes;
                $this->setStep($st, 'failed', $e->getMessage());
                $this->line('STEP', $st, 'failed', strtok($e->getMessage(), "\n"));
                try { $this->keepCopy(); } catch (Exception $e2) { }
                throw new TlaniaImportFailed("step $st failed: ".$e->getMessage()
                    ."\n  run tlania-import again with the same export to continue, or tlania-import --rollback");
            }
            $this->state['steps'][$st]['notes'] = $this->notes;
            $this->setStep($st, 'done');
            $skip = count($this->notes) > 0;
            foreach ($this->notes as $n) if (stripos($n, 'skipped') !== 0 && stripos($n, 'nothing to import') !== 0) $skip = FALSE;
            $this->line('STEP', $st, $skip ? 'skipped' : 'done', $skip ? $this->notes[0] : '');
        }
        $this->itemLines();
        $this->dropCopy();
        return 0;
    }

    /* ---- stop-asterisk ---- */

    private function unitActive($sName)
    {
        $out = NULL;
        return $this->run(array($this->cmd('/usr/bin/systemctl'), 'is-active', '--quiet', $this->platform("unit.$sName").'.service'), $out) == 0;
    }

    private function unitDo($sVerb, $sName)
    {
        $out = NULL;
        $u = $this->platform("unit.$sName").'.service';
        if ($this->run(array($this->cmd('/usr/bin/systemctl'), $sVerb, $u), $out) != 0) $this->fail("systemctl $sVerb $u failed");
        $this->note("systemctl $sVerb $u");
    }

    private function stopAsterisk()
    {
        if (!isset($this->state['flags']['asterisk_was_active'])) {
            $this->state['flags']['asterisk_was_active'] = $this->unitActive('asterisk');
            // saved before the stop: a resumed run or --rollback starts Asterisk again (T18.6 F4)
            $this->writeState();
        }
        if ($this->unitActive('asterisk')) $this->unitDo('stop', 'asterisk');
        else $this->note('Asterisk is not running');
    }

    /* ---- restore-point ---- */

    private function rpDir() { return $this->p(self::STATE_DIR.'/restore-point'); }

    // every live path the import may write (deduplicated, outermost first)
    private function rpPaths()
    {
        $paths = array('/var/www/db', '/etc/asterisk', '/etc/tlania.conf', '/etc/tlaniapbx.conf',
            '/var/lib/asterisk/astdb.sqlite3', self::OUTGOING, self::MODULE_STATE, '/etc/fail2ban/jail.d/tlania.conf', '/etc/postfix/main.cf');
        foreach (array('file.sasldb', 'dir.cyrus_partition', 'dir.cyrus_lib') as $k) $paths[] = $this->platform($k);
        foreach ($this->plan as $e) {
            if (in_array($e['kind'], array('file', 'mailtree', 'sasldb', 'astdb'), TRUE) && !is_null($t = $this->target($e['item']))) {
                $paths[] = $t;
            }
        }
        $paths = array_values(array_unique(array_map(function ($s) { return rtrim($s, '/'); }, $paths)));
        sort($paths, SORT_STRING);
        $keep = array();
        foreach ($paths as $p) {
            $inside = FALSE;
            foreach ($keep as $k) if (strpos($p, "$k/") === 0) $inside = TRUE;
            if (!$inside) $keep[] = $p;
        }
        return $keep;
    }

    private function stepRestorePoint()
    {
        $this->stopAsterisk();
        $rp = $this->rpDir();
        if (file_exists($rp)) $this->rmTree($rp);
        $old = umask(0077);
        @mkdir(dirname($rp), 0700, TRUE);
        mkdir($rp, 0700);
        mkdir("$rp/mariadb", 0700);
        mkdir("$rp/paths", 0700);
        umask($old);
        // MariaDB: one dump per database of the new system
        $dbs = $this->databases();
        foreach ($dbs as $d) {
            if (!preg_match('/^[A-Za-z0-9_$][A-Za-z0-9_$.-]*$/D', $d)) $this->fail("database name not usable as a file name: $d");
            $rc = $this->dbcli('/usr/bin/mariadb-dump', array('--single-transaction', '--routines', '--triggers', '--events',
                '--databases', $d), NULL, "$rp/mariadb/$d.sql");
            if ($rc != 0) $this->fail("dump of the database $d failed");
        }
        file_put_contents("$rp/databases.txt", implode("\n", $dbs).(count($dbs) ? "\n" : ''));
        $this->note(count($dbs).' databases dumped');
        // files and trees
        $list = array();
        $n = 0;
        foreach ($this->rpPaths() as $p) {
            $abs = $this->p($p);
            $kind = !file_exists($abs) && !is_link($abs) ? 'absent' : (is_link($abs) ? 'link' : (is_dir($abs) ? 'dir' : 'file'));
            $tar = '-';
            if ($kind === 'file' || $kind === 'dir') {
                $tar = sprintf('paths/%03d.tar', $n++);
                $out = NULL;
                $args = array('tar', '--format=posix', '--numeric-owner', '-C', ($this->root === '') ? '/' : $this->root,
                    '-cf', "$rp/$tar");
                if (!$this->test) $args = array_merge($args, array('--acls', '--xattrs'));
                $args = array_merge($args, array('--', ltrim($p, '/')));
                if ($this->run($args, $out) > 1) $this->fail("cannot archive $p into the restore point");
            }
            $list[] = "$kind\t$tar\t$p";
        }
        file_put_contents("$rp/paths.tsv", implode("\n", $list)."\n");
        $this->note(count($list).' paths recorded ('.$n.' archived, '.(count($list) - $n).' absent or links)');
        // the nftables tables of Tlania and the state of the units the import touches
        $this->saveNftTables($rp);
        $units = array();
        foreach (array('asterisk', 'imap', 'postfix', 'fail2ban', 'apache') as $u) {
            $units[] = $u."\t".(($u === 'asterisk') ? ($this->state['flags']['asterisk_was_active'] ? 'active' : 'inactive')
                : ($this->unitActive($u) ? 'active' : 'inactive'));
        }
        file_put_contents("$rp/units.tsv", implode("\n", $units)."\n");
        // the admin row of the new system, for --keep-admin-password (also on a resumed run)
        $cred = be_admin_credentials_read($this->p('/var/www/db/acl.db'));
        file_put_contents("$rp/admin-credentials.json", json_encode($cred)."\n");
        $this->writeSums($rp);
        if (!$this->checkSums($rp)) $this->fail('the restore point does not verify against its SHA256SUMS');
        $this->note('restore point written and verified: '.self::STATE_DIR.'/restore-point');
    }

    /* nft-tables.tsv: "<family>\t<name>\t<file>" per table of NFT_TABLES, <file> the "nft list
     * table" output under nft/ or "-" when the table does not exist (FX-106). A restore point
     * of tlania-import 5.0.0.45/46 has nft-ruleset.txt (the full ruleset) instead. */
    private function saveNftTables($rp)
    {
        $out = NULL;
        if (!$this->have('/usr/sbin/nft') || $this->run(array($this->cmd('/usr/sbin/nft'), 'list', 'tables'), $out) != 0) {
            $this->note('nftables not recorded: nft is not available');
            return;
        }
        $live = array();
        foreach ((array)$out as $l) if (preg_match('/^table (\S+) (\S+)$/D', trim($l), $m)) $live[] = $m[1].' '.$m[2];
        if (!is_dir("$rp/nft") && !mkdir("$rp/nft", 0700)) $this->fail('cannot create the nft directory of the restore point');
        $rows = array();
        foreach (self::NFT_TABLES as $t) {
            list($fam, $name) = explode(' ', $t);
            if (!in_array($t, $live, TRUE)) { $rows[] = "$fam\t$name\t-"; continue; }
            $out = NULL;
            if ($this->run(array($this->cmd('/usr/sbin/nft'), 'list', 'table', $fam, $name), $out) != 0 || !count((array)$out)) {
                $this->fail("cannot record the nftables table $t in the restore point");
            }
            if (file_put_contents("$rp/nft/$fam-$name.nft", implode("\n", $out)."\n") === FALSE) {
                $this->fail("cannot write the nftables table $t into the restore point");
            }
            $rows[] = "$fam\t$name\tnft/$fam-$name.nft";
        }
        if (file_put_contents("$rp/nft-tables.tsv", implode("\n", $rows)."\n") === FALSE) {
            $this->fail('cannot write nft-tables.tsv into the restore point');
        }
        $this->note('nftables: '.implode(', ', self::NFT_TABLES).' recorded (the tables of other owners are never touched)');
    }

    // tables of "nft list ruleset" output by "<family> <name>", NULL when it cannot be read
    public static function nftTables($sRuleset)
    {
        $tables = array();
        $cur = NULL;
        foreach (explode("\n", $sRuleset) as $l) {
            if (is_null($cur)) {
                if (trim($l) === '') continue;
                if (!preg_match('/^table (\S+) (\S+) \{( \})?$/D', rtrim($l), $m)) return NULL;
                $cur = $m[1].' '.$m[2];
                if (isset($tables[$cur])) return NULL;
                $tables[$cur] = rtrim($l)."\n";
                if (isset($m[3]) && $m[3] !== '') $cur = NULL;
                continue;
            }
            $tables[$cur] .= rtrim($l, "\r")."\n";
            if (rtrim($l) === '}') $cur = NULL;
        }
        return is_null($cur) ? $tables : NULL;
    }

    /* the rollback of the nftables tables of Tlania: each table of $tables (content, or NULL when
     * it did not exist at the restore point) is replaced in one nft -f transaction; no other
     * table is flushed or loaded. $bStrict: a rejected load fails the rollback; otherwise
     * (an older restore point) it is reported and the tables are left as they are. */
    private function loadNftTables(array $tables, $bStrict)
    {
        $script = '';
        $done = array();
        foreach ($tables as $t => $content) {
            $script .= "add table $t\ndelete table $t\n".(is_null($content) ? '' : $content);
            $done[] = is_null($content) ? "table $t removed (it did not exist at the restore point)" : "table $t restored";
        }
        $tmp = $this->workDir().'/nft';
        file_put_contents($tmp, $script);
        $out = NULL;
        $rc = $this->run(array($this->cmd('/usr/sbin/nft'), '-f', $tmp), $out);
        @unlink($tmp);
        if ($rc != 0) {
            if ($bStrict) $this->fail('restoring the nftables tables '.implode(', ', array_keys($tables)).' failed');
            $this->note('nftables NOT restored: nft -f rejected '.implode(', ', array_keys($tables))
                .' of the restore point (the message is above); left as they are');
            return FALSE;
        }
        $this->note('nftables: '.implode('; ', $done).'; the other tables are left as they are');
        return TRUE;
    }

    private function restoreNft($rp)
    {
        $new = is_file("$rp/nft-tables.tsv");
        if (!$new && !is_file("$rp/nft-ruleset.txt")) return;
        if (!$this->have('/usr/sbin/nft')) { $this->note('nftables NOT restored: nft is not available'); return; }
        if ($new) {
            $tables = array();
            foreach (file("$rp/nft-tables.tsv", FILE_IGNORE_NEW_LINES) as $l) {
                if ($l === '') continue;
                $c = explode("\t", $l);
                if (count($c) != 3 || !in_array($c[0].' '.$c[1], self::NFT_TABLES, TRUE)
                    || ($c[2] !== '-' && $c[2] !== "nft/{$c[0]}-{$c[1]}.nft")) $this->fail("nft-tables.tsv of the restore point: unexpected line $l");
                if ($c[2] === '-') { $tables[$c[0].' '.$c[1]] = NULL; continue; }
                $body = is_file("$rp/{$c[2]}") ? (string)file_get_contents("$rp/{$c[2]}") : '';
                // a recorded table is never empty: loading nothing would delete it and report it restored
                if (trim($body) === '') $this->fail("the restore point lacks the nftables table {$c[0]} {$c[1]} ({$c[2]} missing or empty); nftables left as they are");
                $tables[$c[0].' '.$c[1]] = $body;
            }
            if (count($tables)) $this->loadNftTables($tables, TRUE);
            return;
        }
        // restore point of tlania-import 5.0.0.45/46: the full ruleset, Tlania's tables taken from it
        $all = self::nftTables((string)file_get_contents("$rp/nft-ruleset.txt"));
        if (is_null($all)) {
            $this->note('nftables NOT restored: the ruleset of this older restore point (nft-ruleset.txt) cannot be read; '
                .implode(', ', self::NFT_TABLES).' left as they are');
            return;
        }
        $tables = array();
        foreach (self::NFT_TABLES as $t) $tables[$t] = isset($all[$t]) ? $all[$t] : NULL;
        $other = array_diff(array_keys($all), self::NFT_TABLES);
        if ($this->loadNftTables($tables, FALSE) && count($other)) {
            $this->note('nftables: the other tables of the older restore point (nft-ruleset.txt) left as they are: '.implode(', ', $other));
        }
    }

    private function writeSums($sDir)
    {
        $lines = array();
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sDir, FilesystemIterator::SKIP_DOTS));
        $files = array();
        foreach ($it as $f) {
            $rel = substr($f->getPathname(), strlen($sDir) + 1);
            if ($rel !== 'SHA256SUMS') $files[] = $rel;
        }
        sort($files, SORT_STRING);
        foreach ($files as $rel) { chmod("$sDir/$rel", 0600); $lines[] = hash_file('sha256', "$sDir/$rel")."  $rel"; }
        file_put_contents("$sDir/SHA256SUMS", implode("\n", $lines)."\n");
        chmod("$sDir/SHA256SUMS", 0600);
    }

    private function checkSums($sDir)
    {
        $l = @file("$sDir/SHA256SUMS", FILE_IGNORE_NEW_LINES);
        if ($l === FALSE || count($l) == 0) return FALSE;
        foreach ($l as $s) {
            if (!preg_match('/^([0-9a-f]{64})  (.+)$/D', $s, $m) || !is_file("$sDir/{$m[2]}") || hash_file('sha256', "$sDir/{$m[2]}") !== $m[1]) return FALSE;
        }
        return TRUE;
    }

    private function rmTree($sPath)
    {
        $out = NULL;
        if ($this->run(array('rm', '-rf', '--one-file-system', '--', $sPath), $out) != 0) $this->fail("cannot remove $sPath");
    }

    /* ---- mariadb ---- */

    private function stepMariadb()
    {
        $pdo = $this->dbSetup();
        $w = $this->workDir();
        foreach ($this->planOf('mariadb') as $e) {
            $d = $e['db'];
            $db = $d['name'];
            $src = $this->export.'/'.$d['file'];
            $load = "$w/$db.sql";
            if (!be_mysql_strip_definer_views($src, $load)) $this->fail("cannot stage the dump of $db");
            $pdo->exec('DROP DATABASE IF EXISTS '.$this->qi($db));
            // created empty with the source defaults: the unprivileged client connects to it
            $cs = preg_match('/^[A-Za-z0-9_]+$/D', $d['character_set']) ? ' CHARACTER SET '.$d['character_set'] : '';
            $co = preg_match('/^[A-Za-z0-9_]+$/D', $d['collation']) ? ' COLLATE '.$d['collation'] : '';
            $pdo->exec('CREATE DATABASE '.$this->qi($db).$cs.$co);
            $out = NULL;
            $rc = be_mysql_load_untrusted("mariadb/$db", $db, $load, $out);
            @unlink($load);
            if ($rc != 0) $this->fail("loading the dump of $db failed (client exit $rc; the message is above)");
            $counts = $this->tableCounts($db);
            $diff = array();
            foreach ($d['tables'] as $t) {
                $n = isset($counts[$t['name']]) ? $counts[$t['name']] : NULL;
                if ($n === $t['rows']) continue;
                $bTx = in_array($t['engine'], array('InnoDB', 'XtraDB', 'TokuDB', 'RocksDB', ''), TRUE);
                $s = $t['name'].': '.(is_null($n) ? 'missing' : $n).' rows, manifest '.$t['rows'];
                if (is_null($n) || (!$t['live'] && $bTx)) $diff[] = $s;
                else $this->note("$db.$s (".($t['live'] ? 'live table' : 'non-transactional table, inconsistent_snapshot').')');
            }
            if (count($diff)) $this->fail("$db: row counts differ from the manifest: ".implode('; ', $diff));
            $this->note(sprintf('%s: loaded, %d tables, %d rows, counts equal to the manifest', $db, count($counts), array_sum($counts)));
        }
        foreach ($this->manifest['warnings'] as $wn) {
            if ($wn['code'] === 'non_utf8mb4' || $wn['code'] === 'inconsistent_snapshot') $this->note($wn['code'].' '.$wn['item'].': '.$wn['text'].' (v1: no conversion)');
        }
    }

    private function loaded($sDb)
    {
        foreach ($this->planOf('mariadb') as $e) if ($e['db']['name'] === $sDb) return TRUE;
        return FALSE;
    }

    /* ---- rename (D7/D18 before the schema step, D45) ---- */

    private function nameMigration(array $args, &$out, $sUser = NULL)
    {
        $argv = array_merge(array(PHP_BINARY, $this->migrationDir().'/tlania-name-migration'), $args);
        if (!is_null($sUser)) return $this->run($this->asUser($sUser, $argv), $out);
        $this->dbSetup();
        $pipes = NULL;
        $d = array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w'), 3 => array('pipe', 'r'));
        // the runner is PHP: its file_get_contents() cannot open /dev/fd/N, php://fd/3 is the same pipe
        if ((string)$this->dbPass !== '') $argv = array_merge($argv, array('--password-file', 'php://fd/3'));
        $argv = array_merge($argv, array('--socket', $this->dbSocket));
        $proc = proc_open($argv, $d, $pipes);
        fwrite($pipes[3], $this->dbPass."\n");
        fclose($pipes[3]);
        $s = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $out = array_values(array_filter(explode("\n", $s.$err), 'strlen'));
        return proc_close($proc);
    }

    private function stepNames()
    {
        if (!$this->loaded('asterisk')) { $this->note('skipped: the export has no asterisk database'); return; }
        $out = NULL;
        $rc = $this->nameMigration(array('--mariadb', 'asterisk'), $out);
        foreach ($out as $l) $this->note($l);
        if ($rc != 0) $this->fail("tlania-name-migration exited $rc");
    }

    /* ---- schema ---- */

    private function amportal()
    {
        $c = array('AMPBIN' => '/var/lib/asterisk/bin');
        $f = $this->p('/etc/amportal.conf');
        if (is_readable($f)) foreach (file($f) as $s) {
            if (preg_match('/^(\w+)\s*=\s*(.+)$/', trim($s), $m)) $c[$m[1]] = $m[2];
        }
        return $c;
    }

    private function installAmp()
    {
        foreach (array('/usr/share/tlaniapbx/framework/install_amp', '/usr/src/tlaniaPBX/framework/install_amp') as $f) {
            if ($this->test ? $this->have($f) : is_file($f)) return $f;
        }
        return NULL;
    }

    private function stepSchema()
    {
        // 1. module records from the source versions: each module applies its deltas from there
        if (empty($this->state['flags']['records_written'])) {
            $inst = $this->p(self::MODULE_INSTALLER);
            $n = 0;
            foreach ($this->packagePairs() as $deb => $x) {
                list($src, $srcDeb, $installed) = $x;
                if (!is_dir("$inst/$deb")) continue;
                if (is_null($srcDeb)) { $this->note("$deb: source version {$x[3]} not understood, record left as it is"); continue; }
                $d = $this->p(self::MODULE_STATE);
                if (!is_dir($d)) mkdir($d, 0755, TRUE);
                file_put_contents("$d/$deb.version", "$srcDeb\n");
                $this->note("$deb: record set to the source version $srcDeb ($src {$x[3]}), installed $installed");
                $n++;
            }
            if ($n == 0) $this->note('no installed module package matches a source package: no record changed');
            $this->state['flags']['records_written'] = TRUE;
            $this->writeState();
        }
        // 2. the trigger pass of the framework (tlania-dbprocess update per module)
        if ($this->have('/usr/sbin/tlania-module-sync')) {
            $out = NULL;
            $rc = $this->run(array($this->cmd('/usr/sbin/tlania-module-sync')), $out);
            foreach ((array)$out as $l) if ($l !== '') $this->note($l);
            if ($rc != 0) $this->fail("tlania-module-sync exited $rc");
        } else {
            $this->note('skipped tlania-module-sync: not installed');
        }
        // 3. the update path of install_amp for the asterisk database (needs Asterisk running)
        $amp = $this->installAmp();
        if (is_null($amp) || !$this->loaded('asterisk')) {
            $this->note(is_null($amp) ? 'skipped install_amp: tlaniaPBX is not installed' : 'skipped install_amp: no asterisk database imported');
        } else {
            $env = getenv();
            $this->dbSetup();
            if ((string)$this->dbPass !== '') $env['IPBX_INSTALL_DBPASS'] = $this->dbPass;
            if (!$this->unitActive('asterisk')) $this->unitDo('start', 'asterisk');
            $out = NULL;
            $rc = $this->run(array($this->cmd($amp), '--dbuser=root', '--scripted', '--language=en'), $out, array('env' => $env));
            $this->note('install_amp exited '.$rc);
            $this->unitDo('stop', 'asterisk');
            if ($rc != 0) $this->fail("install_amp exited $rc: ".implode(' / ', array_slice((array)$out, -3)));
        }
        // D45: the imported settings table is the only one
        if ($this->loaded('asterisk')) {
            $pdo = $this->dbSetup();
            $t = $pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema = 'asterisk'"
                ." AND table_name IN ('issabelpbx_settings','tlaniapbx_settings')")->fetchAll(PDO::FETCH_COLUMN);
            $want = 0;
            foreach ($this->planOf('mariadb') as $e) if ($e['db']['name'] === 'asterisk') foreach ($e['db']['tables'] as $tb) {
                if ($tb['name'] === 'issabelpbx_settings' || $tb['name'] === 'tlaniapbx_settings') $want = $tb['rows'];
            }
            if ($t !== array('tlaniapbx_settings')) $this->fail('asterisk has the settings tables ['.implode(',', $t).'], expected only tlaniapbx_settings (D45)');
            $n = $this->count('SELECT COUNT(*) FROM asterisk.tlaniapbx_settings');
            if ($n < $want || $n == 0) $this->fail("asterisk.tlaniapbx_settings has $n rows, the imported table had $want (D45)");
            $this->note("asterisk.tlaniapbx_settings: $n rows (imported $want), no second settings table");
        }
    }

    /* ---- sqlite ---- */

    // remove SQLite side files of a live database before it is replaced (as its owner)
    private function sqliteSideFiles($sUser, $sFile)
    {
        $side = array();
        foreach (array('-wal', '-shm', '-journal') as $x) if (file_exists($sFile.$x) || is_link($sFile.$x)) $side[] = $sFile.$x;
        if (count($side) == 0) return;
        $out = NULL;
        if ($this->run($this->asUser($sUser, array_merge(array('rm', '-f', '--'), $side)), $out) != 0) $this->fail('cannot remove '.implode(' ', $side));
    }

    // install one file (or the members of a staged tree) with be_install_items as the target user
    private function install($sTag, $sItem, $sTarget, array $items, $sMode, $bPrivate = FALSE)
    {
        list($u, $g) = $this->owner($sItem);
        $names = array();
        foreach ($items as $it) if ($it['type'] === 'f') $names[] = $it['rel'];
        $comp = array('rootfiles' => $names);
        if ($u !== 'root' && $u !== 'asterisk') $comp['restoreusers'] = array($u);
        if (!is_dir($sTarget)) {
            $parent = dirname($sTarget);
            if (!is_dir($parent)) return "skipped: $parent does not exist (module not installed)";
            if (!$this->mkTarget($sItem, $sTarget)) $this->fail("cannot create $sTarget");
        }
        $writer = be_restore_writer($sTag, $comp, $sTarget);
        if ($writer === FALSE) $this->fail("refusing to write into $sTarget (see the message above)");
        if (!be_install_items($sTag, $writer, $sTarget, $sMode, $items, $bPrivate)) $this->fail("installing into $sTarget failed");
        // root-written trees are root-only (be_restore_writer checked every ancestor): owner by name
        if (is_null($writer['user']) && !$this->test) {
            foreach ($items as $it) {
                $p = $sTarget.'/'.$it['rel'];
                @lchown($p, $u);
                @lchgrp($p, $g);
            }
        }
        return 'as '.(is_null($writer['user']) ? "root, owner $u:$g" : $writer['user']);
    }

    // the item's Debian directory, created by root with its owner and mode (parent must exist)
    private function mkTarget($sItem, $sDir)
    {
        list($u, $g) = $this->owner($sItem);
        list($dm) = $this->modes($sItem);
        if (!@mkdir($sDir, $dm & 0775)) return FALSE;
        @chmod($sDir, $dm & 0775);
        if (!$this->test) { @lchown($sDir, $u); @lchgrp($sDir, $g); }
        return TRUE;
    }

    private function stepSqlite()
    {
        $dir = $this->p('/var/www/db');
        $migrate = array();
        foreach ($this->planOf('sqlite') as $e) {
            $q = $e['sqlite'];
            $t = $this->p(dirname($this->target($e['item'])));
            $name = basename($this->target($e['item']));
            list($u) = $this->owner($e['item']);
            list(, $fm) = $this->modes($e['item']);
            if (in_array($name, explode(' ', self::SECRET_SQLITE), TRUE)) $fm &= 0640;
            if (is_dir($t)) $this->sqliteSideFiles($u, "$t/$name");
            $how = $this->install('sqlite/'.$q['name'], $e['item'], $t,
                array(array('rel' => $name, 'type' => 'f', 'mode' => $fm, 'src' => $this->export.'/'.$q['file'])), 'overwrite');
            $this->note(basename($q['name'])." -> $t/$name $how");
            if (in_array($name, explode(' ', self::NAME_SQLITE), TRUE)) $migrate[] = "$t/$name";
        }
        // D18 rows of settings/menu/acl/meet.db, as the owner of the files
        if (count($migrate)) {
            $args = array();
            foreach ($migrate as $f) { $args[] = '--sqlite'; $args[] = $f; }
            $out = NULL;
            $rc = $this->nameMigration($args, $out, 'asterisk');
            foreach ((array)$out as $l) if ($l !== '') $this->note($l);
            if ($rc != 0) $this->fail("tlania-name-migration on the SQLite files exited $rc");
        }
        // GUI admin: the source hash is imported unless --keep-admin-password
        if (!empty($this->state['keep_admin_password'])) {
            $cred = json_decode((string)@file_get_contents($this->rpDir().'/admin-credentials.json'), TRUE);
            if (!is_array($cred)) $this->fail('--keep-admin-password: the restore point has no admin credentials of this system');
            $out = NULL;
            $code = 'define("TLANIA_HELPER_NO_MAIN", TRUE); ob_start(); require $argv[1]; ob_end_clean();'
                .' $c = json_decode(stream_get_contents(STDIN), TRUE); exit(be_admin_credentials_write("sqlite/acl.db", $argv[2], $c) ? 0 : 1);';
            $rc = $this->run($this->asUser('asterisk', array(PHP_BINARY, '-d', 'display_errors=stderr', '-r', $code, '--',
                $this->env('TLANIA_IMPORT_BACKUPENGINE') ?: self::BACKUPENGINE, "$dir/acl.db")), $out, array('input' => json_encode($cred)));
            if ($rc != 0) $this->fail('cannot write the admin password of this system into acl.db');
            $this->note('GUI admin password: the one of this system is kept (--keep-admin-password)');
        } else {
            $this->note('GUI admin password: the source one is imported (MD5 rows are upgraded at the next login)');
        }
        // menus follow the modules installed here
        $this->menus();
        foreach ($this->planOf('sqlite') as $e) {
            $f = $this->p($this->target($e['item']));
            $c = $this->sqliteCount($f, "SELECT COUNT(*) FROM pragma_integrity_check WHERE integrity_check <> 'ok'");
            if ($c !== 0) $this->fail("integrity check of $f is not ok");
        }
    }

    private function menus()
    {
        $xmls = glob($this->p(self::MODULE_INSTALLER).'/*/menu.xml');
        if (!$xmls || !$this->have('/usr/bin/tlania-menumerge')) {
            $this->note('menu merge skipped: no installed module menu (menu.db and acl.db kept as imported)');
            return;
        }
        $known = array();
        foreach ($xmls as $x) {
            $out = NULL;
            if ($this->run(array($this->cmd('/usr/bin/tlania-menumerge'), $x), $out) != 0) $this->fail("tlania-menumerge $x failed");
            $xml = @simplexml_load_file($x);
            if ($xml) foreach ($xml->xpath('//menuitem') as $mi) $known[(string)$mi['menuid']] = TRUE;
        }
        $this->note(count($xmls).' module menus merged');
        $menu = $this->p('/var/www/db/menu.db');
        try {
            $c = new PDO('sqlite:'.$menu, NULL, NULL, array(PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY));
            $rows = $c->query('SELECT id, IdParent FROM menu')->fetchAll(PDO::FETCH_NUM);
            $c = NULL;
        } catch (PDOException $e) {
            $this->fail("cannot read $menu: ".$e->getMessage());
        }
        $orphan = array();
        foreach ($rows as $r) if (!isset($known[$r[0]])) $orphan[$r[0]] = $r[1];
        foreach ($orphan as $id => $parent) {
            if (isset($orphan[$parent])) continue;   // removed with its parent
            $out = NULL;
            if ($this->run(array($this->cmd('/usr/bin/tlania-menuremove'), $id), $out) != 0) $this->fail("tlania-menuremove $id failed");
        }
        foreach ($orphan as $id => $parent) $this->line('REMOVED', $id, 'not-installed');
        $this->note(count($orphan) ? 'menu entries of modules absent here removed: '.implode(', ', array_keys($orphan)) : 'no menu entry of an absent module');
    }

    /* ---- files ---- */

    // /etc/asterisk member that is administrator data (state-inventory.md section 4)
    private function etcData($sName, $sFile)
    {
        if (strpos($sName, '/') !== FALSE) return FALSE;
        if (in_array($sName, explode(' ', self::ETC_GENERATED), TRUE) || in_array($sName, explode(' ', self::ETC_MODULE_CUSTOM), TRUE)) return FALSE;
        if (!preg_match('/^(.+_custom\.conf|.+_custom_.+\.conf|extensions_override_(issabel|tlania)pbx\.conf|voicemail\.conf)$/D', $sName)) return FALSE;
        $s = @file_get_contents($sFile);
        return $s !== FALSE && stripos($s, 'auto-generated by IssabelPBX') === FALSE && stripos($s, 'auto-generated by TlaniaPBX') === FALSE;
    }

    private function stage($sTag, $sTar, $allow)
    {
        $w = $this->workDir();
        $stage = be_private_dir($w, 'stage');
        $members = be_safe_extract($sTag, $sTar, $stage, $allow);
        if ($members === FALSE) $this->fail("$sTag: the archive was refused (see the message above)");
        ksort($members, SORT_STRING);
        return array($stage, $members);
    }

    private function treeItems($sItem, $stage, array $members, $filter = NULL)
    {
        list($dm, $fm) = $this->modes($sItem);
        $items = array();
        foreach ($members as $n => $info) {
            if (!is_null($filter) && !$filter($n, "$stage/$n")) continue;
            $mode = ($info['type'] === 'd') ? (($info['mode'] & $dm & 0777) | 0700) : (($info['mode'] & $fm & 0777) | 0600);
            $items[] = array('rel' => $n, 'type' => $info['type'], 'mode' => $mode, 'src' => "$stage/$n");
        }
        return $items;
    }

    // one file item: a tree, or a single file renamed to the Debian name
    private function installFileItem($e, $sMode = 'overwrite', $filter = NULL)
    {
        $i = $e['item'];
        $t = $this->target($i);
        $tar = $this->export.'/'.$e['fileinfo']['file'];
        $src = $e['fileinfo']['source_path'];
        $single = ($e['fileinfo']['entries'] === 1 && $this->singleFile($i));
        if ($single) {
            $base = basename($src);
            list($stage, $members) = $this->stage("files/$i", $tar, function ($n, $ty) use ($base) { return $n === $base && $ty === 'f'; });
            if (!isset($members[$base])) $this->fail("files/$i.tar does not hold $base");
            list(, $fm) = $this->modes($i);
            $how = $this->install("files/$i", $i, $this->p(dirname($t)),
                array(array('rel' => basename($t), 'type' => 'f', 'mode' => $fm, 'src' => "$stage/$base")), 'overwrite');
            $this->note("$i: $base -> $t $how");
            if (strpos($how, 'skipped') === 0) $this->outcome($i, 'skipped', $how);
        } else {
            list($stage, $members) = $this->stage("files/$i", $tar, function ($n, $ty) { return TRUE; });
            $items = $this->treeItems($i, $stage, $members, $filter);
            $how = $this->install("files/$i", $i, $this->p($t), $items, $sMode, $i === 'mail-spool' || $i === 'mail-cyrus-domain');
            $nf = 0;
            foreach ($items as $it) if ($it['type'] === 'f') $nf++;
            $this->note("$i: $nf files -> $t $how");
            if (strpos($how, 'skipped') === 0) $this->outcome($i, 'skipped', $how);
        }
        be_remove_work_tree($stage);
    }

    // path-map rows whose source is one file (not a directory)
    private function singleFile($sItem)
    {
        return in_array($sItem, array('mail-sasldb', 'postfix-relay-networks', 'postfix-remote-smtp', 'tls-cert', 'tls-key',
            'geoip-key', 'fail2ban-ignoreip', 'astdb'), TRUE);
    }

    private function stepFiles()
    {
        // astdb (Asterisk is stopped)
        foreach ($this->planOf('astdb') as $e) {
            $t = $this->target('astdb');
            list($u) = $this->owner('astdb');
            list(, $fm) = $this->modes('astdb');
            if (is_dir($this->p(dirname($t)))) $this->sqliteSideFiles($u, $this->p($t));
            $how = $this->install('astdb', 'astdb', $this->p(dirname($t)),
                array(array('rel' => basename($t), 'type' => 'f', 'mode' => $fm, 'src' => $this->export.'/'.$this->manifest['astdb']['file'])), 'overwrite');
            $this->note("astdb -> $t $how (".(int)$this->manifest['astdb']['keys'].' keys)');
        }
        $tls = array();
        foreach ($this->planOf('file') as $e) {
            $i = $e['item'];
            if ($i === 'tls-cert' || $i === 'tls-key') { $tls[$i] = $e; continue; }
            if ($i === 'asterisk-etc-custom') {
                $self = $this;
                $this->installFileItem($e, 'overwrite', function ($n, $f) use ($self) { return $self->etcDataPublic($n, $f); });
                // the overrides of the old name go to extensions_override_tlaniapbx.conf (T18.4)
                if (!be_name_migration_etc('files/asterisk-etc-custom', $this->p('/etc/asterisk'))) $this->fail('the dialplan overrides could not be carried over');
                foreach (be_legacy_dialplan_findings($this->p('/etc/asterisk')) as $f) $this->note("custom dialplan, port by hand: $f");
                continue;
            }
            $this->installFileItem($e, ($i === 'asterisk-agi-bin') ? 'keep' : 'overwrite');
        }
        // the certificate and its key only as a matching pair
        if (count($tls)) {
            if (count($tls) == 2 && $this->tlsPair($tls)) {
                foreach ($tls as $e) $this->installFileItem($e);
                $this->state['flags']['tls_imported'] = TRUE;
            } else {
                $this->note('TLS certificate not imported: certificate and key missing or not a matching pair (the certificate of this system is kept)');
                foreach ($tls as $i => $e) $this->outcome($i, 'skipped', 'certificate and key missing or not a matching pair');
            }
        }
    }

    public function etcDataPublic($n, $f) { return $this->etcData($n, $f); }

    private function tlsPair(array $tls)
    {
        if (!function_exists('openssl_x509_check_private_key')) return TRUE;
        $pem = array();
        foreach ($tls as $i => $e) {
            $base = basename($e['fileinfo']['source_path']);
            list($stage, $members) = $this->stage("files/$i", $this->export.'/'.$e['fileinfo']['file'], function ($n, $t) use ($base) { return $n === $base; });
            $pem[$i] = @file_get_contents("$stage/$base");
            be_remove_work_tree($stage);
        }
        return @openssl_x509_check_private_key((string)$pem['tls-cert'], (string)$pem['tls-key']) === TRUE;
    }

    /* ---- mail ---- */

    private function stepMail()
    {
        $sasl = $this->planOf('sasldb');
        $trees = $this->planOf('mailtree');
        if (count($sasl) + count($trees) == 0 && is_null($this->sqliteEntry('email.db'))) { $this->note('nothing to import: no mail item in the export'); return; }
        if (count($sasl)) $this->sasldb($sasl[0]);
        $why = be_email_restore_unavailable();
        if (is_string($why)) {
            $this->note("skipped accounts and spool: $why (the mail items are in the restore point and the export)");
            foreach ($trees as $e) $this->outcome($e['item'], 'skipped', $why);
            return;
        }
        $dummy = array();
        $spool = rtrim($this->p($this->platform('dir.cyrus_partition')), '/');
        $before = self::cyrusHeaders($spool);
        if (!postrestore_em_db('mail/em_db', $dummy, '')) $this->fail('creating the mail domains and accounts failed (see the messages above)');
        if (count($trees)) {
            prerestore_em_mailbox('mail/em_mailbox', $dummy, '');
            // the empty INBOXes postrestore_em_db just created by id; an imported mailbox of the same
            // name must be the one reconstruct -P registers (T18.5 FX-35)
            $created = array_diff_key(self::cyrusHeaders($spool), $before);
            foreach ($trees as $e) $this->installFileItem($e, 'overwrite');
            $shadowed = self::dropShadowedMailboxes($spool, $created);
            if (count($shadowed)) $this->note(count($shadowed).' empty new mailbox(es) replaced by the imported one(s): '.implode(', ', $shadowed));
            if (!postrestore_em_mailbox('mail/em_mailbox', $dummy, '')) $this->fail('rebuilding the mailboxes failed (see the messages above)');
            $this->note('mail spool copied, reconstructed and quotas recounted');
        }
    }

    /**
     * Mailbox name of a cyrus.header: the N field of a Cyrus 3 header (any layout), else derived
     * from the legacy path of Cyrus 2.4/3.0 ([h/]user/LOCAL[/folder...] or
     * domain/h/DOMAIN/[h/]user/LOCAL[/folder...]); NULL when neither applies.
     */
    public static function cyrusHeaderName($sSpool, $sRelDir, $sHeader)
    {
        if (preg_match('/^%\(.*?\bN ([^\s()"{}]+)/m', $sHeader, $m)) return $m[1];
        $regs = NULL;
        if (preg_match('#^domain/[^/]/([^/]+)/(?:[^/]/)?(user/[^/]+(?:/[^/]+)*)$#D', $sRelDir, $regs))
            return $regs[1].'!'.str_replace('/', '.', $regs[2]);
        if (preg_match('#^(?:[^/]/)?(user/[^/]+(?:/[^/]+)*)$#D', $sRelDir, $regs))
            return str_replace('/', '.', $regs[1]);
        return NULL;
    }

    /** Every mailbox directory of the spool (relative path => name or NULL); links are not followed. */
    public static function cyrusHeaders($sSpool)
    {
        $list = array();
        if (!is_dir($sSpool) || is_link($sSpool)) return $list;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sSpool, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->getFilename() !== 'cyrus.header' || $f->isLink() || !$f->isFile()) continue;
            $sRel = substr($f->getPath(), strlen($sSpool) + 1);
            $list[$sRel] = self::cyrusHeaderName($sSpool, $sRel, (string)@file_get_contents($f->getPathname(), FALSE, NULL, 0, 4096));
        }
        ksort($list, SORT_STRING);
        return $list;
    }

    /**
     * Remove the mailboxes of $created (created by the import before the spool was copied) that hold
     * no message and whose name another header of the spool now carries: reconstruct -P registers
     * each header in path order, so the empty one would otherwise replace the imported mailbox.
     * Returns the names removed. A directory that is a link or holds anything but cyrus.* is kept.
     */
    public static function dropShadowedMailboxes($sSpool, array $created)
    {
        $removed = array();
        $all = self::cyrusHeaders($sSpool);
        foreach ($created as $sRel => $sName) {
            if (is_null($sName) || !isset($all[$sRel]) || $all[$sRel] !== $sName) continue;
            $other = FALSE;
            foreach ($all as $r => $n) if ($r !== $sRel && !isset($created[$r]) && $n === $sName) $other = TRUE;
            $d = "$sSpool/$sRel";
            if (!$other || is_link($d) || !is_dir($d)) continue;
            $files = array_diff(scandir($d), array('.', '..'));
            $bOnlyMeta = TRUE;
            foreach ($files as $f) if (strpos($f, 'cyrus.') !== 0 || is_link("$d/$f") || !is_file("$d/$f")) $bOnlyMeta = FALSE;
            if (!$bOnlyMeta) continue;
            foreach ($files as $f) unlink("$d/$f");
            if (@rmdir($d)) $removed[] = $sName;
        }
        return $removed;
    }

    private function sqliteEntry($sName)
    {
        foreach ($this->planOf('sqlite') as $e) if ($e['sqlite']['name'] === $sName) return $e;
        return NULL;
    }

    // sasldb format by its magic: gdbm (EL10) or bdb (EL7/EL8, Debian)
    public static function sasldbFormat($sFile)
    {
        $h = (string)@file_get_contents($sFile, FALSE, NULL, 0, 16);
        if (strlen($h) < 16) return NULL;
        $m0 = unpack('V', substr($h, 0, 4))[1];
        $m0b = unpack('N', substr($h, 0, 4))[1];
        foreach (array(0x13579ace, 0x13579acd, 0x13579acf) as $g) if ($m0 == $g || $m0b == $g) return 'gdbm';
        $m12 = unpack('V', substr($h, 12, 4))[1];
        $m12b = unpack('N', substr($h, 12, 4))[1];
        foreach (array(0x00061561, 0x00053162) as $b) if ($m12 == $b || $m12b == $b) return 'bdb';
        return NULL;
    }

    private function sasldb($e)
    {
        $target = $this->target('mail-sasldb');
        $saslpasswd2 = '/usr/sbin/saslpasswd2';
        if (!$this->have($saslpasswd2)) {
            $this->note('skipped mailbox passwords: saslpasswd2 is not installed (sasl2-bin)');
            $this->outcome('mail-sasldb', 'skipped', 'saslpasswd2 is not installed (sasl2-bin)');
            return;
        }
        $base = basename($e['fileinfo']['source_path']);
        list($stage, $members) = $this->stage('mail/sasldb', $this->export.'/'.$e['fileinfo']['file'],
            function ($n, $t) use ($base) { return $n === $base && $t === 'f'; });
        $src = "$stage/$base";
        $fmt = self::sasldbFormat($src);
        if (is_null($fmt)) $this->fail('the exported sasldb is neither GNU dbm nor Berkeley DB');
        // records user\0realm\0userPassword, read by a helper into a pipe (never a file, never argv)
        $out = NULL;
        $code = NULL;
        $pipes = NULL;
        $proc = proc_open(array($this->cmd('/usr/bin/python3'), '-I', $this->dir.'/sasldb-records', $fmt, $src),
            array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
        if (!is_resource($proc)) $this->fail('cannot run python3 (packages python3, python3-gdbm)');
        $data = stream_get_contents($pipes[1]);
        $err = trim(stream_get_contents($pipes[2]));
        fclose($pipes[1]); fclose($pipes[2]);
        $rc = proc_close($proc);
        be_remove_work_tree($stage);
        if ($rc != 0) $this->fail('reading the exported sasldb failed: '.strtok($err, "\n"));
        $recs = ($data === '') ? array() : explode("\0", rtrim($data, "\0"));
        if (count($recs) % 3 != 0) $this->fail('the sasldb reader returned malformed records');
        $tf = $this->p($target);
        $n = 0; $kept = 0;
        for ($k = 0; $k < count($recs); $k += 3) {
            list($user, $realm, $pw) = array($recs[$k], $recs[$k + 1], $recs[$k + 2]);
            if ($user === 'cyrus') { $kept++; continue; }   // the Cyrus admin keeps the new system's password
            if (!preg_match('/^[A-Za-z0-9._@+-]{1,255}$/D', $user) || !preg_match('/^[A-Za-z0-9._-]{0,255}$/D', $realm)
                || !be_email_valid_password($pw)) {
                $this->note('sasldb record refused (invalid user, realm or password): '.json_encode(substr($user, 0, 64)));
                continue;
            }
            $argv = array($this->cmd($saslpasswd2), '-p', '-c', '-f', $tf);
            if ($realm !== '') { $argv[] = '-u'; $argv[] = $realm; }
            $argv[] = '--';
            $argv[] = $user;
            if ($this->run($argv, $out, array('input' => $pw)) != 0) $this->fail('saslpasswd2 failed for '.$user);
            $n++;
        }
        if (!$this->test) {
            $GLOBALS['BE_EMAIL_SASLDB'] = $tf;
            be_email_fix_sasldb();
        }
        $this->state['flags']['sasldb_users'] = $n;
        $this->note("sasldb ($fmt): $n accounts recreated in $target with their source passwords".($kept ? ", the cyrus admin of this system kept" : ''));
    }

    /* ---- dialplan ---- */

    private function stepDialplan()
    {
        if (!$this->loaded('asterisk')) { $this->note('skipped: no asterisk database imported'); return; }
        $amp = $this->amportal();
        $bin = $amp['AMPBIN'];
        $pdo = $this->dbSetup();
        // AMI/ARI secret of this system (/etc/tlania.conf), as backupengine's postrestore_as_db
        $keys = load_keys();
        if (isset($keys['amiadminpwd'])) {
            $pdo->prepare('UPDATE asterisk.ampusers SET password_sha1 = SHA1(?) WHERE username = ?')->execute(array($keys['amiadminpwd'], 'admin'));
            $pdo->prepare("UPDATE asterisk.tlaniapbx_settings SET value = ? WHERE keyword IN ('ARI_ADMIN_PASSWORD','AMPMGRPASS')")->execute(array($keys['amiadminpwd']));
            $mf = $this->p('/etc/asterisk/manager.conf');
            $content = is_file($mf) ? file($mf) : FALSE;
            if ($content !== FALSE) {
                change_ami_password($content, $keys['amiadminpwd']);
                if (!be_asterisk_write($mf, $content)) $this->fail("cannot write $mf");
            }
            $this->note('AMI/ARI secret of this system applied (settings, ampusers, manager.conf)');
        } else {
            $this->note('amiadminpwd not found in /etc/tlania.conf: AMI/ARI secret not changed');
        }
        $c = be_legacy_sip_counts($pdo);
        if ($c['devices'] + $c['trunks'] > 0) $this->note("chan_sip: {$c['devices']} devices and {$c['trunks']} trunks use tech=sip and get no endpoint on Asterisk 24 (convert them: sip2pjsip)");
        $rc = $this->test ? ($this->have("$bin/retrieve_conf") ? 0 : -2) : (is_file($this->p("$bin/retrieve_conf")) ? 0 : -2);
        if ($rc == -2) { $this->note('skipped retrieve_conf: tlaniaPBX is not installed'); return; }
        if (!$this->unitActive('asterisk')) $this->unitDo('start', 'asterisk');
        $out = NULL;
        $rc = $this->run($this->asUser('asterisk', array($this->cmd("$bin/retrieve_conf"))), $out);
        if ($rc != 0) $this->fail("retrieve_conf exited $rc");
        $this->run($this->asUser('asterisk', array($this->cmd('/usr/sbin/asterisk'), '-rx', 'core reload')), $out);
        // retrieve_conf ends with needreload(): the configuration it wrote is now loaded, so no
        // "Apply Config" is pending (the GUI clears it the same way after its reload; T18.5 FX-34)
        $pdo->exec("UPDATE asterisk.admin SET value = 'false' WHERE variable = 'need_reload'");
        $this->note('dialplan regenerated (retrieve_conf as asterisk), Asterisk reloaded; generated files were never copied');
    }

    /* ---- firewall ---- */

    // TRUE when the imported rules admit the administrator's SSH connection (or there is none)
    private function sshAdmitted(&$why)
    {
        $c = getenv('SSH_CONNECTION');
        if ($c === FALSE || $c === '') { $why = 'not connected over SSH'; return TRUE; }
        $f = explode(' ', trim($c));
        if (count($f) < 4) { $why = 'SSH_CONNECTION unreadable'; return FALSE; }
        list($client, , , $port) = $f;
        $db = $this->p('/var/www/db/iptables.db');
        try {
            $pdo = new PDO('sqlite:'.$db, NULL, NULL, array(PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY));
            $first = $pdo->query('SELECT first_time FROM tmp_execute ORDER BY id LIMIT 1')->fetchColumn();
            if ((string)$first === '1') { $why = 'the imported firewall is disabled'; return TRUE; }
            foreach ($pdo->query('SELECT ip_address FROM whitelist')->fetchAll(PDO::FETCH_COLUMN) as $ip) {
                if ($this->inCidr($client, $ip)) { $why = "$client is whitelisted"; return TRUE; }
            }
            $ports = array();
            foreach ($pdo->query('SELECT id, protocol, details FROM port')->fetchAll(PDO::FETCH_NUM) as $r) $ports[$r[0]] = array(strtoupper($r[1]), $r[2]);
            $rules = $pdo->query("SELECT protocol, dport, ip_source, target FROM filter WHERE traffic = 'INPUT' AND activated = 1 ORDER BY rule_order")->fetchAll(PDO::FETCH_NUM);
        } catch (PDOException $e) {
            $why = 'iptables.db unreadable';
            return FALSE;
        }
        foreach ($rules as $r) {
            list($proto, $dport, $src, $target) = $r;
            $proto = strtoupper($proto);
            if (!in_array($proto, array('TCP', 'ALL'), TRUE) || ($src !== '' && !$this->inCidr($client, $src))) continue;
            $hit = ($proto === 'ALL' || $dport === '' || strtoupper($dport) === 'ANY');
            if (!$hit && isset($ports[$dport]) && in_array($ports[$dport][0], array('TCP', 'ALL'), TRUE)) {
                $rng = explode(':', $ports[$dport][1]);
                $hit = ((int)$port >= (int)$rng[0] && (int)$port <= (int)(isset($rng[1]) ? $rng[1] : $rng[0]));
            }
            if (!$hit) continue;
            if ($target === 'ACCEPT') { $why = "rule admits tcp/$port from $client"; return TRUE; }
            $why = "a $target rule matches tcp/$port before any ACCEPT"; return FALSE;
        }
        $why = "no rule admits tcp/$port from $client";
        return FALSE;
    }

    private function inCidr($ip, $cidr)
    {
        $p = explode('/', trim($cidr));
        $a = @inet_pton($ip); $b = @inet_pton($p[0]);
        if ($a === FALSE || $b === FALSE || strlen($a) != strlen($b)) return FALSE;
        $bits = isset($p[1]) ? (int)$p[1] : strlen($a) * 8;
        for ($i = 0; $i < strlen($a) && $bits > 0; $i++, $bits -= 8) {
            $mask = ($bits >= 8) ? 0xff : ((0xff << (8 - $bits)) & 0xff);
            if ((ord($a[$i]) & $mask) != (ord($b[$i]) & $mask)) return FALSE;
        }
        return TRUE;
    }

    private function stepFirewall()
    {
        $priv = '/usr/share/tlania/privileged';
        if (!is_null($this->sqliteEntry('iptables.db'))) {
            if (!$this->have("$priv/fwconfig")) {
                $this->note('skipped fwconfig --load: tlania-security is not installed (iptables.db is imported)');
            } else {
                $why = '';
                if (!$this->sshAdmitted($why)) {
                    $this->note("firewall NOT applied: $why; the imported rules would lock out this SSH connection."
                        .' Add a rule in the GUI (Security > Firewall) and apply it');
                } else {
                    $out = NULL;
                    if ($this->run(array($this->cmd("$priv/fwconfig"), '--load'), $out) != 0) $this->fail('fwconfig --load failed');
                    $this->note("firewall rules of iptables.db applied (fwconfig --load; $why)");
                }
            }
        }
        foreach ($this->planOf('ignoreip') as $e) {
            if (!$this->have("$priv/fb_client")) {
                $this->note('skipped fail2ban ignoreip: tlania-security is not installed');
                $this->outcome($e['item'], 'skipped', 'tlania-security is not installed');
                break;
            }
            $base = basename($e['fileinfo']['source_path']);
            list($stage, $members) = $this->stage('firewall/ignoreip', $this->export.'/'.$e['fileinfo']['file'],
                function ($n, $t) use ($base) { return $n === $base && $t === 'f'; });
            $ini = (string)@file_get_contents("$stage/$base");
            be_remove_work_tree($stage);
            $jail = NULL;
            foreach (preg_split('/\r\n|\n|\r/', $ini) as $l) {
                if (preg_match('/^\s*\[([^\]]+)\]\s*$/', $l, $m)) { $jail = trim($m[1]); continue; }
                if (is_null($jail) || !preg_match('/^\s*ignoreip\s*=\s*(.*)$/', $l, $m)) continue;
                $list = trim($m[1]);
                if ($jail === 'DEFAULT' || !preg_match('/^[A-Za-z0-9_.-]+$/D', $jail)) { $this->note("ignoreip of [$jail] not applied (set it in the GUI)"); continue; }
                $out = NULL;
                if ($this->run(array($this->cmd("$priv/fb_client"), 'setjail', $jail, '--ignoreip='.$list), $out) != 0) {
                    $this->note("ignoreip of jail $jail refused by fb_client: ".implode(' ', (array)$out));
                    continue;
                }
                $this->note("fail2ban jail $jail: ignoreip imported");
            }
        }
        $this->note('iptables/firewalld state of the source: reported only (report/firewall.txt), never converted');
    }

    /* ---- services and verify ---- */

    private function stepServices()
    {
        if (!empty($this->state['flags']['asterisk_was_active'])) {
            if (!$this->unitActive('asterisk')) $this->unitDo('start', 'asterisk');
            else $this->note('Asterisk is running');
        } else {
            $this->note('Asterisk was not running before the import: left stopped');
        }
        if (!empty($this->state['flags']['tls_imported']) && $this->unitActive('apache')) $this->unitDo('reload', 'apache');
        // XMPP (tlania-prosody-auth): the imported acl.db was installed asterisk:asterisk 0640, which
        // Prosody cannot read, and the shared roster still lists the users of the new system. Its
        // root helper gives acl.db the prosody group and rebuilds the roster (T18.5 D4).
        $priv = '/usr/share/tlania/privileged/prosodygroup';
        if (!$this->have($priv)) {
            $this->note('skipped prosodygroup: tlania-prosody-auth is not installed');
        } else {
            $out = NULL;
            if ($this->run(array($this->cmd($priv)), $out) == 0) {
                $this->note('XMPP: Prosody may read the imported acl.db, shared roster rebuilt (prosodygroup)');
            } else {
                $this->note('XMPP NOT ready: prosodygroup failed ('.implode(' ', (array)$out).'); run /usr/share/tlania/privileged/prosodygroup as root');
            }
        }
    }

    private function stepVerify()
    {
        $bad = array();
        $lines = array();
        foreach ($this->planOf('mariadb') as $e) {
            $d = $e['db'];
            $counts = $this->tableCounts($d['name']);
            $eq = 0;
            foreach ($d['tables'] as $t) {
                $name = $t['name'];
                if ($d['name'] === 'asterisk' && $name === 'issabelpbx_settings') $name = 'tlaniapbx_settings';
                if ($d['name'] === 'asterisk' && $name === 'issabelpbx_log') $name = 'tlaniapbx_log';
                $n = isset($counts[$name]) ? $counts[$name] : NULL;
                if ($n === $t['rows'] || ($t['live'] && !is_null($n))) { $eq++; continue; }
                if ($name === 'tlaniapbx_settings' && $n >= $t['rows']) { $eq++; continue; }
                if (!is_null($n) && in_array("{$d['name']}.$name", explode(' ', self::VOLATILE_TABLES), TRUE)) {
                    $eq++;
                    $lines[] = "mariadb {$d['name']}.$name: $n, manifest {$t['rows']} (session/cache table: Roundcube deletes expired rows)";
                    continue;
                }
                $lines[] = "mariadb {$d['name']}.$name: ".(is_null($n) ? 'missing' : $n).", manifest {$t['rows']}";
            }
            $lines[] = sprintf('mariadb %s: %d of %d tables with the manifest row count', $d['name'], $eq, count($d['tables']));
            if ($eq != count($d['tables'])) $bad[] = 'mariadb '.$d['name'];
        }
        foreach ($this->planOf('sqlite') as $e) {
            $f = $this->p($this->target($e['item']));
            $ok = $this->sqliteCount($f, "SELECT COUNT(*) FROM pragma_integrity_check WHERE integrity_check <> 'ok'") === 0;
            $diff = array();
            $missing = array();
            $emptied = array();
            foreach ($e['sqlite']['tables'] as $t) {
                $n = $this->sqliteCount($f, 'SELECT COUNT(*) FROM "'.str_replace('"', '""', $t['name']).'"');
                if (is_null($n)) $missing[] = $t['name'].' missing';
                elseif ($n !== $t['rows']) {
                    $diff[] = $t['name'].' '.$n.'/'.$t['rows'];
                    // the menu merge adds or removes some rows, it never empties a table (M1 recheck)
                    if ($n === 0 && $t['rows'] > 0) $emptied[] = $t['name'].' emptied';
                }
            }
            // only the menu merge adds or removes rows (menu.db, acl.db); the name rows are updates (M1)
            $merged = in_array($e['sqlite']['name'], explode(' ', self::MENU_SQLITE), TRUE);
            $lines[] = 'sqlite '.$e['sqlite']['name'].': integrity '.($ok ? 'ok' : 'NOT ok')
                .(count($missing) ? ', '.implode(', ', $missing) : '')
                .(count($diff) ? ', counts differ'.($merged ? ' (menu merge)' : '').': '.implode(', ', $diff) : ', counts equal');
            $why = array_merge($ok ? array() : array('integrity'), $missing, $merged ? $emptied : $diff);
            if (count($why)) $bad[] = 'sqlite '.$e['sqlite']['name'].' ('.implode(', ', $why).')';
        }
        foreach ($this->planOf('astdb') as $e) {
            $f = $this->p($this->target('astdb'));
            $n = $this->sqliteCount($f, 'SELECT COUNT(*) FROM astdb');
            if ($n === $this->manifest['astdb']['keys']) {
                $lines[] = "astdb: $n keys, manifest ".(int)$this->manifest['astdb']['keys'];
                continue;
            }
            // Asterisk drops the /registrar/ contacts whose expiration passed between the export and
            // the start after the copy: compare the other keys with the exported file
            $vol = "SELECT COUNT(*) FROM astdb WHERE key NOT LIKE '/registrar/%'";
            $nk = $this->sqliteCount($f, $vol);
            $sk = $this->sqliteCount($this->export.'/'.$this->manifest['astdb']['file'], $vol);
            $lines[] = "astdb: $n keys, manifest ".(int)$this->manifest['astdb']['keys']
                .(is_null($sk) ? '' : " ($nk without the /registrar/ contacts, export $sk)");
            if (is_null($sk) || is_null($nk) || $nk !== $sk) $bad[] = 'astdb';
        }
        foreach ($this->planOf('file') as $e) {
            $t = $this->p($this->target($e['item']));
            if (!file_exists($t)) { $lines[] = $e['item'].': '.$this->target($e['item']).' absent (skipped)'; continue; }
            $lines[] = $e['item'].': present at '.$this->target($e['item']);
        }
        if (isset($this->state['flags']['sasldb_users'])) $lines[] = 'sasldb: '.$this->state['flags']['sasldb_users'].' accounts recreated';
        // names: what remains of the old name (keep.tsv classifies it)
        $dbs = array();
        foreach ($this->planOf('mariadb') as $e) $dbs[] = $e['db']['name'];
        $args = array('--scan');
        if (count($dbs)) { $args[] = '--mariadb'; $args[] = implode(',', $dbs); }
        foreach (explode(' ', self::NAME_SQLITE) as $f) if (is_file($this->p("/var/www/db/$f"))) { $args[] = '--sqlite'; $args[] = $this->p("/var/www/db/$f"); }
        $out = NULL;
        $rc = $this->nameMigration($args, $out);
        $unc = 0;
        foreach ($out as $l) if (strpos($l, 'UNCLASSIFIED') === 0) { $unc++; $lines[] = 'names: '.$l; }
        $lines[] = "names: $unc unclassified matches of the old name (tlania-name-migration --scan exit $rc)";
        if ($rc != 0 && $rc != 3) $bad[] = 'name scan';
        foreach ($lines as $l) $this->note($l);
        $this->writeReport();
        if (count($bad)) $this->fail('verification found differences: '.implode(', ', $bad));
    }

    private function writeReport()
    {
        $d = $this->p(self::STATE_DIR.'/report');
        if (!is_dir($d)) mkdir($d, 0700, TRUE);
        $r = array('tlania-import report '.$this->utc(), 'export: '.$this->state['export_path'].' (sha256 of SHA256SUMS '.$this->exportSha.')', '');
        foreach (explode(' ', self::STEPS) as $st) {
            $x = $this->state['steps'][$st];
            $r[] = "[$st] ".$x['status'];
            foreach ((array)(isset($x['notes']) ? $x['notes'] : array()) as $n) $r[] = "  $n";
        }
        $r[] = '[verify]';
        foreach ($this->notes as $n) $r[] = "  $n";
        $r[] = '';
        $r[] = 'items:';
        foreach ($this->plan as $e) $r[] = '  '.(is_null($e['item']) ? '(none) '.$e['label'] : $e['item']).': '.$e['action'];
        $r[] = 'warnings of the export:';
        foreach ($this->manifest['warnings'] as $w) $r[] = '  '.$w['code'].' '.(is_null($w['item']) ? '-' : $w['item']).': '.$w['text'];
        foreach (array('network', 'crontabs', 'custom-dialplan', 'config-leftovers') as $n) {
            $f = $this->export."/report/$n.txt";
            if (!is_file($f)) continue;
            $r[] = "report/$n.txt (reported, never applied):";
            foreach (array_slice(file($f, FILE_IGNORE_NEW_LINES), 0, 500) as $l) $r[] = "  $l";
        }
        $f = "$d/import-".gmdate('Ymd\THis\Z').'.txt';
        $old = umask(0077);
        file_put_contents($f, self::clean(implode("\n", $r))."\n");
        umask($old);
        $this->note('report written: '.self::STATE_DIR.'/report/'.basename($f));
    }

    /* ---------------------------------------------------------------- rollback ---------- */

    public function rollback()
    {
        $state = $this->readState();
        $rp = $this->rpDir();
        if (!is_dir($rp)) $this->refuse('no restore point in '.self::STATE_DIR.'/restore-point: nothing to roll back');
        if (!$this->checkSums($rp)) $this->refuse('the restore point does not verify against its SHA256SUMS: refusing to roll back with it');
        $this->say('rolling back to the restore point of '.(is_null($state) ? 'an earlier import' : $state['created_utc']));
        $units = array();
        foreach (file("$rp/units.tsv", FILE_IGNORE_NEW_LINES) as $l) { $c = explode("\t", $l); if (count($c) == 2) $units[$c[0]] = $c[1]; }
        foreach (array('asterisk', 'imap') as $u) if ($this->unitActive($u)) { $this->unitDo('stop', $u); }
        // MariaDB: every database back to its dump; databases the import created are dropped
        $pdo = $this->dbSetup();
        $before = array_filter(explode("\n", (string)file_get_contents("$rp/databases.txt")), 'strlen');
        foreach ($this->databases() as $d) {
            if (!in_array($d, $before, TRUE)) { $pdo->exec('DROP DATABASE '.$this->qi($d)); $this->note("database $d dropped (created by the import)"); }
        }
        foreach ($before as $d) {
            $pdo->exec('DROP DATABASE IF EXISTS '.$this->qi($d));
            if ($this->dbcli('/usr/bin/mariadb', array(), "$rp/mariadb/$d.sql") != 0) $this->fail("reloading the database $d failed");
        }
        $this->note(count($before).' databases reloaded from the restore point');
        // call files queued after the restore point: moved aside before the paths are restored
        $this->quarantineOutgoing($rp);
        // paths
        foreach (file("$rp/paths.tsv", FILE_IGNORE_NEW_LINES) as $l) {
            $c = explode("\t", $l, 3);
            if (count($c) != 3) continue;
            list($kind, $tar, $p) = $c;
            $abs = $this->p($p);
            if ($kind === 'link') continue;
            if (file_exists($abs) || is_link($abs)) {
                if (is_dir($abs) && !is_link($abs)) {
                    $out = NULL;
                    $this->run(array('find', $abs, '-xdev', '-mindepth', '1', '-delete'), $out);
                    if ($kind === 'absent') @rmdir($abs);
                } else {
                    @unlink($abs);
                }
            }
            if ($kind === 'absent') continue;
            $args = array('tar', '-C', ($this->root === '') ? '/' : $this->root, '-xpf', "$rp/$tar", '--numeric-owner');
            if (!$this->test) $args = array_merge($args, array('--same-owner', '--acls', '--xattrs'));
            $out = NULL;
            if ($this->run($args, $out) != 0) $this->fail("restoring $p failed");
        }
        $this->note('files restored from the restore point');
        $this->restoreNft($rp);
        foreach ($units as $u => $st) {
            if ($st === 'active') $this->unitDo($this->unitActive($u) ? 'restart' : 'start', $u);
            elseif ($this->unitActive($u)) $this->unitDo('stop', $u);
        }
        @unlink($this->statePath());
        $this->dropCopy();
        $this->note('state removed; the restore point is kept in '.self::STATE_DIR.'/restore-point until the next import');
        return 0;
    }

    /**
     * Move the call files of the outgoing spool that Asterisk must not dial after the rollback into
     * report/rollback-outgoing-<UTC>/ (0700), never deleting them (FX-101). Asterisk is stopped. A
     * restore point that recorded the spool gets it back from its archive, so every entry is moved;
     * an older one (without the spool) keeps the entries whose ctime predates it. Links are moved
     * as links, never followed; a spool that is a link is left alone.
     */
    private function quarantineOutgoing($rp)
    {
        $spool = $this->p(self::OUTGOING);
        if (is_link($spool) || !is_dir($spool)) return;
        $recorded = FALSE;
        $kept = array();    // entries of the spool in its archive: restored right after the move
        foreach (file("$rp/paths.tsv", FILE_IGNORE_NEW_LINES) as $l) {
            $c = explode("\t", $l, 3);
            if (count($c) != 3 || $c[2] !== self::OUTGOING) continue;
            $recorded = TRUE;
            $out = NULL;
            if ($c[0] === 'dir' && $this->run(array('tar', '-tf', "$rp/{$c[1]}"), $out) == 0) {
                $pre = ltrim(self::OUTGOING, '/').'/';
                foreach ((array)$out as $m) {
                    if (strpos($m, $pre) === 0 && ($b = strtok(substr($m, strlen($pre)), '/')) !== FALSE) $kept[$b] = TRUE;
                }
            }
        }
        $since = filemtime("$rp/SHA256SUMS");
        $names = array();
        foreach ((array)@scandir($spool) as $n) {
            if ($n === '.' || $n === '..' || $n === FALSE) continue;
            $st = @lstat("$spool/$n");
            if ($st === FALSE) continue;
            if ($recorded || $st['ctime'] > $since) $names[] = $n;
        }
        if (count($names) == 0) return;
        $rel = self::STATE_DIR.'/report/rollback-outgoing-'.gmdate('Ymd\THis\Z');
        $q = $this->p($rel);
        $old = umask(0077);
        if (!is_dir(dirname($q))) @mkdir(dirname($q), 0700, TRUE);
        $ok = !file_exists($q) && !is_link($q) && @mkdir($q, 0700);
        umask($old);
        if (!$ok || is_link($q)) $this->fail("cannot create $rel for the call files of the outgoing spool");
        foreach ($names as $n) {
            // rename() moves a link itself; mv for another file system (it does not follow links either)
            if (@rename("$spool/$n", "$q/$n")) continue;
            $out = NULL;
            if ($this->run(array('mv', '-n', '--', "$spool/$n", "$q/"), $out) != 0 || file_exists("$spool/$n") || is_link("$spool/$n")) {
                $this->fail("cannot move ".self::OUTGOING."/$n to $rel");
            }
        }
        $same = count(array_intersect($names, array_keys($kept)));
        $this->note((count($names) - $same).' call file(s) queued in '.self::OUTGOING.' after the restore point moved to '.$rel
            .($same ? " ($same more moved there as well and restored from the restore point)" : ''));
    }
}
