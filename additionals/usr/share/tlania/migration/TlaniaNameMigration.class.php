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
 * Runner of the name migration statements of an imported or restored Issabel system (T18.4,
 * decisions D7 and D18 of the Tlania plan): MariaDB table renames issabelpbx_* -> tlaniapbx_* and
 * the data rows that still carry the old name.
 *
 * The statements live next to this file and are the only copy (phase 18 invariant 2):
 *   statements.tsv            one row per statement: id, engine, database, table, file, source,
 *                             guard, conflict, verify, touches (see README.md)
 *   mariadb/NN-<table>.sql    statement bodies, one block per id ("-- @id <ID>")
 *   sqlite/NN-<file>.sql
 *   keep.tsv                  matches of the old name that stay, each with its reason (M7)
 * Both tlania-import (through the tlania-name-migration command) and backupengine (require_once)
 * use this class; neither keeps a second list.
 *
 * Per statement: guard > 0 means there is work; conflict > 0 refuses (nothing is changed); the
 * row count of the target table and an order-independent checksum of the columns the statement
 * does not name (column touches) must be equal before and after; verify must be 0 afterwards.
 * MariaDB row statements on a transactional table run in a transaction that is rolled back when a
 * check fails; RENAME TABLE is atomic by itself; on a non-transactional table (MyISAM) the
 * statement runs without one and its WHERE clause keeps it idempotent, so a re-run completes an
 * interrupted statement. SQLite statements run in one transaction per database file.
 *
 * PHP 7.4 to 8.5, PDO (pdo_mysql, pdo_sqlite) only.
 */
class TlaniaNameMigration
{
    const TSV_COLUMNS = 'id engine database table file source guard conflict verify touches';
    const KEEP_COLUMNS = 'engine database table column where reason source';
    const NEEDLE = 'issabel';

    public $dir;
    public $dryRun = FALSE;
    /* Test hook: stop after this statement id as if the process had been killed there */
    public $stopAfter = NULL;
    /* Callable receiving each output line (no newline); NULL: print to STDOUT */
    public $out = NULL;

    private $statements = array();
    private $keep = array();
    private $stopped = FALSE;

    public function __construct($dir = NULL)
    {
        $this->dir = rtrim(is_null($dir) ? __DIR__ : $dir, '/');
        $this->statements = $this->loadStatements();
        $this->keep = $this->loadKeep();
    }

    /* ---- definition files ---------------------------------------------------------------- */

    private static function readTsv($path, $sColumns)
    {
        $columns = explode(' ', $sColumns);
        $lines = @file($path, FILE_IGNORE_NEW_LINES);
        if ($lines === FALSE) throw new RuntimeException("cannot read $path");
        $rows = array();
        $header = NULL;
        foreach ($lines as $i => $line) {
            $line = rtrim($line, "\r");
            if ($line === '' || $line[0] === '#') continue;
            $fields = explode("\t", $line);
            if (is_null($header)) {
                if ($fields !== $columns)
                    throw new RuntimeException("$path: header must be: ".implode(' ', $columns));
                $header = $fields;
                continue;
            }
            if (count($fields) != count($columns))
                throw new RuntimeException("$path:".($i + 1).': expected '.count($columns).' fields, got '.count($fields));
            $row = array_combine($columns, $fields);
            $row['line'] = $i + 1;
            $rows[] = $row;
        }
        if (is_null($header)) throw new RuntimeException("$path: no header");
        return $rows;
    }

    /* Statement bodies of a SQL file: "-- @id <ID>" starts a block; other comment lines and
     * the final semicolon are dropped. One statement per block. */
    private static function readBlocks($path)
    {
        $lines = @file($path, FILE_IGNORE_NEW_LINES);
        if ($lines === FALSE) throw new RuntimeException("cannot read $path");
        $blocks = array();
        $id = NULL;
        foreach ($lines as $line) {
            $regs = NULL;
            if (preg_match('/^--\s*@id\s+(\S+)\s*$/', $line, $regs)) {
                $id = $regs[1];
                if (isset($blocks[$id])) throw new RuntimeException("$path: duplicate block $id");
                $blocks[$id] = '';
                continue;
            }
            if (is_null($id) || preg_match('/^\s*--/', $line)) continue;
            $blocks[$id] .= $line."\n";
        }
        foreach ($blocks as $id => $sql) {
            $sql = rtrim(trim($sql), ';');
            // a semicolon that ends a line inside the block starts a second statement
            if ($sql === '' || preg_match('/;\s*$/m', $sql))
                throw new RuntimeException("$path: block $id must hold exactly one statement");
            $blocks[$id] = $sql;
        }
        return $blocks;
    }

    private function loadStatements()
    {
        $rows = self::readTsv($this->dir.'/statements.tsv', self::TSV_COLUMNS);
        $files = array();
        $seen = array();
        foreach ($rows as &$r) {
            $where = 'statements.tsv:'.$r['line'];
            if (isset($seen[$r['id']])) throw new RuntimeException("$where: duplicate id {$r['id']}");
            $seen[$r['id']] = TRUE;
            if (!in_array($r['engine'], array('mariadb', 'sqlite'), TRUE))
                throw new RuntimeException("$where: engine must be mariadb or sqlite");
            if (!preg_match('#^(mariadb|sqlite)/[0-9]{2}-[a-z0-9_.-]+\.sql$#D', $r['file'])
                || strncmp($r['file'], $r['engine'].'/', strlen($r['engine']) + 1) != 0)
                throw new RuntimeException("$where: file must be {$r['engine']}/NN-name.sql");
            $t = explode('>', $r['table']);
            foreach ($t as $name) if (!preg_match('/^[A-Za-z0-9_]+$/D', $name))
                throw new RuntimeException("$where: invalid table {$r['table']}");
            $r['from'] = $t[0];
            $r['to'] = isset($t[1]) ? $t[1] : $t[0];
            $r['rename'] = isset($t[1]);
            $r['touches'] = ($r['touches'] === '-') ? array() : explode(',', $r['touches']);
            if ($r['conflict'] === '-') $r['conflict'] = NULL;
            foreach (array('guard', 'verify') as $k) if ($r[$k] === '' || $r[$k] === '-')
                throw new RuntimeException("$where: $k is required");
            if (!isset($files[$r['file']])) $files[$r['file']] = self::readBlocks($this->dir.'/'.$r['file']);
            if (!isset($files[$r['file']][$r['id']]))
                throw new RuntimeException("$where: no block {$r['id']} in {$r['file']}");
            $r['sql'] = $files[$r['file']][$r['id']];
            unset($files[$r['file']][$r['id']]);
        }
        unset($r);
        foreach ($files as $file => $left) if (count($left) > 0)
            throw new RuntimeException("$file: block(s) without a statements.tsv row: ".implode(', ', array_keys($left)));
        return $rows;
    }

    private function loadKeep()
    {
        $rows = self::readTsv($this->dir.'/keep.tsv', self::KEEP_COLUMNS);
        foreach ($rows as $r) {
            if (!in_array($r['engine'], array('mariadb', 'sqlite'), TRUE))
                throw new RuntimeException('keep.tsv:'.$r['line'].': engine must be mariadb or sqlite');
            foreach (array('database', 'table', 'column') as $k)
                if (!preg_match('/^(\*|[A-Za-z0-9_.]+)$/D', $r[$k]))
                    throw new RuntimeException('keep.tsv:'.$r['line'].": invalid $k");
        }
        return $rows;
    }

    /* Statements of one engine (and database: a MariaDB schema name or a SQLite file name) */
    public function statements($engine, $database = NULL)
    {
        $list = array();
        foreach ($this->statements as $s)
            if ($s['engine'] === $engine && (is_null($database) || $s['database'] === $database)) $list[] = $s;
        return $list;
    }

    /* Database names that have statements for $engine */
    public function databases($engine)
    {
        $names = array();
        foreach ($this->statements($engine) as $s) $names[$s['database']] = TRUE;
        return array_keys($names);
    }

    public function keepRules() { return $this->keep; }

    /* ---- output -------------------------------------------------------------------------- */

    private function say($s)
    {
        if (is_null($this->out)) {
            fwrite(STDOUT, $s."\n");
        } else {
            call_user_func($this->out, $s);
        }
    }

    /* ---- engine helpers ------------------------------------------------------------------ */

    private static function q($engine, $name)
    {
        return ($engine === 'mariadb') ? '`'.str_replace('`', '``', $name).'`' : '"'.str_replace('"', '""', $name).'"';
    }

    private static function scalar(PDO $c, $sql)
    {
        $v = $c->query($sql)->fetchColumn();
        return ($v === FALSE || is_null($v)) ? 0 : (int)$v;
    }

    private static function tableExists(PDO $c, $engine, $table)
    {
        if ($engine === 'mariadb') {
            $sth = $c->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()"
                ." AND table_name = ? AND table_type = 'BASE TABLE'");
        } else {
            $sth = $c->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = ?");
        }
        $sth->execute(array($table));
        return ((int)$sth->fetchColumn()) > 0;
    }

    private static function columns(PDO $c, $engine, $table)
    {
        $cols = array();
        if ($engine === 'mariadb') {
            $sth = $c->prepare('SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE()'
                .' AND table_name = ? ORDER BY ordinal_position');
            $sth->execute(array($table));
            foreach ($sth->fetchAll(PDO::FETCH_NUM) as $r) $cols[] = $r[0];
        } else {
            foreach ($c->query('PRAGMA table_info('.self::q('sqlite', $table).')')->fetchAll(PDO::FETCH_ASSOC) as $r)
                $cols[] = $r['name'];
        }
        return $cols;
    }

    private static function engineOf(PDO $c, $table)
    {
        $sth = $c->prepare('SELECT engine FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
        $sth->execute(array($table));
        return (string)$sth->fetchColumn();
    }

    /* Row count and order-independent checksum of $columns of $table: each row is serialised
     * with explicit NULLs and lengths, the row hashes are sorted and hashed together. */
    public static function tableDigest(PDO $c, $engine, $table, array $columns)
    {
        $hashes = array();
        $sel = count($columns) ? implode(', ', array_map(function ($n) use ($engine) {
            return TlaniaNameMigration::quoteIdent($engine, $n);
        }, $columns)) : '1';
        $sth = $c->query('SELECT '.$sel.' FROM '.self::q($engine, $table));
        while (($row = $sth->fetch(PDO::FETCH_NUM)) !== FALSE) {
            $s = '';
            if (count($columns)) foreach ($row as $v) $s .= is_null($v) ? "N;" : 'S'.strlen((string)$v).':'.$v.';';
            $hashes[] = sha1($s);
        }
        $sth->closeCursor();
        sort($hashes, SORT_STRING);
        return array('rows' => count($hashes), 'sha256' => hash('sha256', implode("\n", $hashes)));
    }

    public static function quoteIdent($engine, $name) { return self::q($engine, $name); }

    /* ---- running statements -------------------------------------------------------------- */

    /* Apply the MariaDB statements of $database on $conn (switches to that schema). Returns a
     * summary array(applied, skipped, failed, ok). */
    public function runMariaDb(PDO $conn, $database)
    {
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        if (!preg_match('/^[A-Za-z0-9_]+$/D', $database)) throw new RuntimeException("invalid database name $database");
        $conn->exec('USE '.self::q('mariadb', $database));
        return $this->runList($conn, 'mariadb', $database, $this->statements('mariadb', $database), FALSE);
    }

    /* Apply the SQLite statements whose database is basename($path) to the open $conn, in one
     * transaction for the file */
    public function runSqlite(PDO $conn, $name)
    {
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $conn->exec('PRAGMA busy_timeout = 10000');
        return $this->runList($conn, 'sqlite', $name, $this->statements('sqlite', $name), TRUE);
    }

    private function runList(PDO $c, $engine, $database, array $list, $bFileTxn)
    {
        $sum = array('applied' => 0, 'skipped' => 0, 'would' => 0, 'failed' => 0, 'ok' => TRUE);
        $this->stopped = FALSE;
        $pending = array();     // dry run: new table name => old name of a rename that would apply
        $inTxn = FALSE;
        if ($bFileTxn && !$this->dryRun && count($list)) {
            $c->exec('BEGIN IMMEDIATE');
            $inTxn = TRUE;
        }
        try {
            foreach ($list as $s) {
                $r = $this->runOne($c, $engine, $database, $s, $pending, $bFileTxn);
                $sum[$r]++;
                if ($r === 'failed') { $sum['ok'] = FALSE; break; }
                if (!is_null($this->stopAfter) && $s['id'] === $this->stopAfter) {
                    $this->stopped = TRUE;
                    break;
                }
            }
            if ($inTxn && $this->stopped) {
                // a process killed here never commits the file transaction
                $c->exec('ROLLBACK');
                $inTxn = FALSE;
                $sum['applied'] = 0;
            }
            if ($inTxn) {
                if ($sum['ok']) {
                    $ic = $c->query('PRAGMA integrity_check')->fetchAll(PDO::FETCH_COLUMN);
                    if ($ic !== array('ok')) {
                        $this->say("FAIL $engine $database: integrity_check: ".implode('; ', $ic).'; rolled back');
                        $sum['ok'] = FALSE;
                        $sum['failed']++;
                        $sum['applied'] = 0;
                    }
                }
                $c->exec($sum['ok'] ? 'COMMIT' : 'ROLLBACK');
                if (!$sum['ok'] && $sum['applied']) {
                    $this->say("ROLLBACK $engine $database: the {$sum['applied']} statement(s) applied before the failure were undone");
                    $sum['applied'] = 0;
                }
                $inTxn = FALSE;
            }
        } catch (Exception $e) {
            if ($inTxn) try { $c->exec('ROLLBACK'); } catch (Exception $e2) { }
            $this->say("FAIL $engine $database: ".$e->getMessage().($inTxn ? '; rolled back' : ''));
            $sum['ok'] = FALSE;
            $sum['failed']++;
            if ($inTxn) $sum['applied'] = 0;
        }
        $this->say(sprintf('SUMMARY %s %s: %s %d, skipped %d, failed %d%s', $engine, $database,
            $this->dryRun ? 'would apply' : 'applied', $this->dryRun ? $sum['would'] : $sum['applied'],
            $sum['skipped'], $sum['failed'], $this->stopped ? ' (stopped after '.$this->stopAfter.')' : ''));
        return $sum;
    }

    /* 'applied' | 'skipped' | 'would' | 'failed' */
    private function runOne(PDO $c, $engine, $database, array $s, array &$pending, $bFileTxn)
    {
        $tag = "{$s['id']} $engine $database.{$s['table']}";
        $from = $s['from'];
        $to = $s['to'];
        $guard = $s['guard'];
        $conflict = $s['conflict'];
        // dry run: a row statement on a table that a pending rename would create reads the old one
        if ($this->dryRun && !$s['rename'] && isset($pending[$from]) && !self::tableExists($c, $engine, $from)) {
            $old = $pending[$from];
            $map = array(self::q($engine, $from) => self::q($engine, $old));
            $guard = strtr($guard, $map);
            if (!is_null($conflict)) $conflict = strtr($conflict, $map);
            $from = $to = $old;
        }
        if (!$s['rename'] && !self::tableExists($c, $engine, $from)) {
            $this->say("SKIP $tag: table $from absent");
            return 'skipped';
        }
        try {
            $n = self::scalar($c, $guard);
            $nConflict = ($n > 0 && !is_null($conflict)) ? self::scalar($c, $conflict) : 0;
        } catch (PDOException $e) {
            // an unexpected schema (a column the statement needs is missing): refuse, change nothing
            throw new RuntimeException("$tag: guard: ".$e->getMessage().'; nothing changed');
        }
        if ($n == 0) {
            $this->say("SKIP $tag: nothing to change");
            return 'skipped';
        }
        if ($nConflict > 0) {
            $this->say("FAIL $tag: conflict: both the old and the new name exist ({$s['source']}); nothing changed");
            return 'failed';
        }
        if ($this->dryRun) {
            if ($s['rename']) $pending[$to] = $from;
            $this->say("WOULD $tag: $n match(es)");
            return 'would';
        }

        $cols = array_values(array_diff(self::columns($c, $engine, $from), $s['touches']));
        $before = self::tableDigest($c, $engine, $from, $cols);
        $isDdl = (bool)preg_match('/^\s*(RENAME|ALTER)\b/i', $s['sql']);
        $note = '';
        $txn = FALSE;
        if ($engine === 'mariadb' && !$isDdl) {
            $tableEngine = self::engineOf($c, $from);
            if (strcasecmp($tableEngine, 'InnoDB') == 0) {
                $c->beginTransaction();
                $txn = TRUE;
            } else {
                $note = " (non-transactional $tableEngine: idempotent WHERE, a re-run completes an interrupted statement)";
            }
        }
        try {
            $affected = $c->exec($s['sql']);
            $after = self::tableDigest($c, $engine, $to, $cols);
            $left = self::scalar($c, $s['verify']);
            $problem = NULL;
            if ($after['rows'] != $before['rows']) {
                $problem = "row count {$before['rows']} -> {$after['rows']}";
            } elseif ($after['sha256'] !== $before['sha256']) {
                $problem = 'checksum of the untouched columns changed';
            } elseif ($left != 0) {
                $problem = "verify query still finds $left row(s)";
            }
            if (!is_null($problem)) {
                if ($txn) {
                    $c->rollBack();
                    $this->say("FAIL $tag: $problem; rolled back");
                } elseif ($bFileTxn) {
                    $this->say("FAIL $tag: $problem");
                } else {
                    $this->say("FAIL $tag: $problem; not rolled back$note");
                }
                return 'failed';
            }
            if ($txn) $c->commit();
        } catch (Exception $e) {
            if ($txn && $c->inTransaction()) $c->rollBack();
            throw new RuntimeException("$tag: ".$e->getMessage());
        }
        if ($engine === 'mariadb') {
            // CHECK TABLE commits implicitly: it runs after the statement's own commit
            foreach ($c->query('CHECK TABLE '.self::q('mariadb', $to))->fetchAll(PDO::FETCH_ASSOC) as $row)
                if ($row['Msg_type'] === 'error' || ($row['Msg_type'] === 'status' && $row['Msg_text'] !== 'OK')) {
                    $this->say("FAIL $tag: applied, but CHECK TABLE reports: ".$row['Msg_text']);
                    return 'failed';
                }
        }
        $this->say(sprintf('APPLY %s: %d match(es), %d row(s) changed, rows %d = %d, untouched columns (%s) sha256 %s equal%s',
            $tag, $n, $s['rename'] ? 0 : (int)$affected, $before['rows'], $after['rows'],
            count($cols) ? implode(',', $cols) : 'none', substr($before['sha256'], 0, 16), $note));
        return 'applied';
    }

    /* ---- leftover scan (the M7 classification) ------------------------------------------- */

    private function keepFor($engine, $database, $table, $column)
    {
        $rules = array();
        foreach ($this->keep as $k) {
            if ($k['engine'] !== $engine) continue;
            if ($k['database'] !== '*' && $k['database'] !== $database) continue;
            if ($k['table'] !== '*' && $k['table'] !== $table) continue;
            if ($k['column'] !== '*' && $k['column'] !== $column) continue;
            $rules[] = $k;
        }
        return $rules;
    }

    /* SQL of the leftover query of one column (printed by the command for the report) */
    public static function leftoverSql($engine, $table, $column, $sWhereKeep = NULL)
    {
        $col = self::q($engine, $column);
        $expr = ($engine === 'mariadb') ? "LOWER(CONVERT($col USING utf8mb4))" : "LOWER(CAST($col AS TEXT))";
        $sql = 'SELECT COUNT(*) FROM '.self::q($engine, $table)." WHERE $expr LIKE '%".self::NEEDLE."%'";
        if (!is_null($sWhereKeep)) $sql .= " AND NOT ($sWhereKeep)";
        return $sql;
    }

    /* Every table and column name and every text value containing the old name (any case) in
     * the given database, classified by keep.tsv. Returns a list of findings:
     * array(kind: name|value, table, column, total, kept, unclassified, reasons). */
    public function scan(PDO $c, $engine, $database)
    {
        $c->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $found = array();
        if ($engine === 'mariadb') {
            $c->exec('USE '.self::q('mariadb', $database));
            $sth = $c->query("SELECT t.table_name, c.column_name, c.data_type FROM information_schema.tables t"
                ." JOIN information_schema.columns c ON c.table_schema = t.table_schema AND c.table_name = t.table_name"
                ." WHERE t.table_schema = DATABASE() AND t.table_type = 'BASE TABLE' ORDER BY t.table_name, c.ordinal_position");
            $cols = array();
            foreach ($sth->fetchAll(PDO::FETCH_NUM) as $r) $cols[] = array($r[0], $r[1],
                in_array(strtolower($r[2]), array('char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext',
                    'enum', 'set', 'binary', 'varbinary', 'tinyblob', 'blob', 'mediumblob', 'longblob', 'json'), TRUE));
        } else {
            $cols = array();
            foreach ($c->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")
                ->fetchAll(PDO::FETCH_COLUMN) as $t)
                foreach (self::columns($c, 'sqlite', $t) as $col) $cols[] = array($t, $col, TRUE);
        }
        $names = array();
        foreach ($cols as $tc) {
            list($table, $column, $text) = $tc;
            foreach (array('table' => $table, 'column' => $column) as $kind => $name) {
                $key = $kind === 'table' ? $table : "$table.$column";
                if (stripos($name, self::NEEDLE) !== FALSE && !isset($names[$key])) {
                    $names[$key] = TRUE;
                    $found[] = array('kind' => "$kind-name", 'table' => $table, 'column' => $kind === 'table' ? '' : $column,
                        'total' => 1, 'kept' => 0, 'unclassified' => 1, 'reasons' => array());
                }
            }
            if (!$text) continue;
            $total = self::scalar($c, self::leftoverSql($engine, $table, $column));
            if ($total == 0) continue;
            $rules = $this->keepFor($engine, $database, $table, $column);
            $reasons = array();
            $conds = array();
            foreach ($rules as $k) {
                $conds[] = ($k['where'] === '*') ? '1 = 1' : $k['where'];
                $reasons[] = $k['reason'];
            }
            $un = count($conds) ? self::scalar($c, self::leftoverSql($engine, $table, $column,
                '('.implode(') OR (', $conds).')')) : $total;
            $found[] = array('kind' => 'value', 'table' => $table, 'column' => $column, 'total' => $total,
                'kept' => $total - $un, 'unclassified' => $un, 'reasons' => array_unique($reasons));
        }
        return $found;
    }
}
