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
 * Ejecutor de las sentencias de migración de nombres de un sistema Issabel importado o restaurado:
 * renombrados de tablas MariaDB issabelpbx_* -> tlaniapbx_* y
 * las filas de datos que aún llevan el nombre antiguo.
 *
 * Las sentencias viven junto a este archivo y son la única copia:
 *   statements.tsv            una fila por sentencia: id, motor, base de datos, tabla, archivo, origen,
 *                             guarda, conflicto, verificación, toca (ver README.md)
 *   mariadb/NN-<tabla>.sql    cuerpos de las sentencias, un bloque por id ("-- @id <ID>")
 *   sqlite/NN-<archivo>.sql
 *   keep.tsv                  coincidencias del nombre antiguo que se conservan, cada una con su motivo
 * Tanto tlania-import (mediante el comando tlania-name-migration) como backupengine (require_once)
 * usan esta clase; ninguno guarda una segunda lista.
 *
 * Por sentencia: guarda > 0 significa que hay trabajo; conflicto > 0 rechaza (no se cambia nada); el
 * recuento de filas de la tabla de destino y una suma de verificación independiente del orden de las columnas que la sentencia
 * no nombra (columna touches) deben ser iguales antes y después; verify debe ser 0 al final.
 * Las sentencias de filas de MariaDB sobre una tabla transaccional se ejecutan en una transacción que se revierte cuando una
 * comprobación falla; RENAME TABLE es atómica por sí misma; en una tabla no transaccional (MyISAM) la
 * sentencia se ejecuta sin transacción y su cláusula WHERE la mantiene idempotente, de modo que una nueva ejecución completa una
 * sentencia interrumpida. Las sentencias de SQLite se ejecutan en una transacción por archivo de base de datos.
 *
 * PHP 7.4 a 8.5, solo PDO (pdo_mysql, pdo_sqlite).
 */
class TlaniaNameMigration
{
    const TSV_COLUMNS = 'id engine database table file source guard conflict verify touches';
    const KEEP_COLUMNS = 'engine database table column where reason source';
    const NEEDLE = 'issabel';

    public $dir;
    public $dryRun = FALSE;
    /* Gancho de prueba: se detiene tras este id de sentencia como si el proceso hubiera sido terminado allí */
    public $stopAfter = NULL;
    /* Callable que recibe cada línea de salida (sin salto de línea); NULL: imprime en STDOUT */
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

    /* ---- archivos de definición ---------------------------------------------------------- */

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

    /* Cuerpos de las sentencias de un archivo SQL: "-- @id <ID>" inicia un bloque; las demás líneas de comentario y
     * el punto y coma final se descartan. Una sentencia por bloque. */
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
            // un punto y coma que termina una línea dentro del bloque inicia una segunda sentencia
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

    /* Sentencias de un motor (y base de datos: un nombre de esquema de MariaDB o de archivo SQLite) */
    public function statements($engine, $database = NULL)
    {
        $list = array();
        foreach ($this->statements as $s)
            if ($s['engine'] === $engine && (is_null($database) || $s['database'] === $database)) $list[] = $s;
        return $list;
    }

    /* Nombres de base de datos que tienen sentencias para $engine */
    public function databases($engine)
    {
        $names = array();
        foreach ($this->statements($engine) as $s) $names[$s['database']] = TRUE;
        return array_keys($names);
    }

    public function keepRules() { return $this->keep; }

    /* ---- salida -------------------------------------------------------------------------- */

    private function say($s)
    {
        if (is_null($this->out)) {
            fwrite(STDOUT, $s."\n");
        } else {
            call_user_func($this->out, $s);
        }
    }

    /* ---- ayudantes de motor -------------------------------------------------------------- */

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

    /* Recuento de filas y suma de verificación independiente del orden de $columns de $table: cada fila se serializa
     * con NULL y longitudes explícitos, los hashes de fila se ordenan y se resumen juntos. */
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

    /* ---- ejecución de sentencias --------------------------------------------------------- */

    /* Aplica las sentencias de MariaDB de $database sobre $conn (cambia a ese esquema). Devuelve un
     * arreglo resumen (applied, skipped, failed, ok). */
    public function runMariaDb(PDO $conn, $database)
    {
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        if (!preg_match('/^[A-Za-z0-9_]+$/D', $database)) throw new RuntimeException("invalid database name $database");
        $conn->exec('USE '.self::q('mariadb', $database));
        return $this->runList($conn, 'mariadb', $database, $this->statements('mariadb', $database), FALSE);
    }

    /* Aplica las sentencias de SQLite cuya base de datos es basename($path) a la conexión abierta $conn, en una
     * transacción para el archivo */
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
        $pending = array();     // ensayo: nombre de tabla nuevo => nombre antiguo de un renombrado que se aplicaría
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
                // un proceso terminado aquí nunca confirma la transacción del archivo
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
        // ensayo: una sentencia de filas sobre una tabla que crearía un renombrado pendiente lee la antigua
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
            // un esquema inesperado (falta una columna que la sentencia necesita): se rechaza y no se cambia nada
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
            // CHECK TABLE confirma implícitamente: se ejecuta después de la confirmación de la propia sentencia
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

    /* ---- escaneo de sobrantes (la clasificación de lo que se conserva) ------------------- */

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

    /* SQL de la consulta de sobrantes de una columna (la imprime el comando para el informe) */
    public static function leftoverSql($engine, $table, $column, $sWhereKeep = NULL)
    {
        $col = self::q($engine, $column);
        $expr = ($engine === 'mariadb') ? "LOWER(CONVERT($col USING utf8mb4))" : "LOWER(CAST($col AS TEXT))";
        $sql = 'SELECT COUNT(*) FROM '.self::q($engine, $table)." WHERE $expr LIKE '%".self::NEEDLE."%'";
        if (!is_null($sWhereKeep)) $sql .= " AND NOT ($sWhereKeep)";
        return $sql;
    }

    /* Cada nombre de tabla y de columna y cada valor de texto que contiene el nombre antiguo (en cualquier combinación de mayúsculas) en
     * la base de datos dada, clasificado por keep.tsv. Devuelve una lista de hallazgos:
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
