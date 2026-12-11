#!/bin/bash
# Tlania PBX
# Open Source IP Telephony and Unified Communications
# https://github.com/tlaniapbx
# Based on Issabel 5
#
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# This program is free software; you can redistribute it and/or modify
# it under the terms of the GNU General Public License as published by
# the Free Software Foundation; either version 2 of the License, or
# (at your option) any later version.
#
# This program is distributed in the hope that it will be useful,
# but WITHOUT ANY WARRANTY; without even the implied warranty of
# MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
# GNU General Public License for more details.
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-2.0-or-later
# shellcheck disable=SC2015,SC2016,SC2034,SC2317  # las cadenas de check se evalúan después con eval; el código PHP es texto literal
# tlania-export sobre una raíz falsa (formato: docs/migration/manifest-v1.md de
# tlania-distro).
#
#   tests/tlania_export_test.sh [repo]
#       Casos unitarios sobre una raíz falsa construida a partir de tests/fixtures/export/ (solo datos sintéticos).
#       rpm, mariadb, mariadb-dump, df, systemctl, nft, asterisk, php, ip y hostname son stubs;
#       sqlite3, tar, gpg y las coreutils son los reales. Cada caso parte de una raíz falsa nueva.
#       Cuando existen mariadbd y mariadb-install-db, una sección viva arranca un MariaDB privado
#       (usuario normal, socket en el directorio temporal, sin red), carga
#       tests/fixtures/export/source.sql y lo exporta con el cliente y el volcador reales.
#       Cuando el clon de tlania-distro está junto a este repositorio (o TLANIA_PATH_MAP nombra
#       path-map.tsv), el mapa de rutas integrado en la herramienta se compara con él.
#   tests/tlania_export_test.sh --validate DIR [path-map.tsv]
#       Valida un directorio de exportación contra manifest-v1.md (estructura, campos y tipos del
#       manifiesto, SHA256SUMS, miembros de tar, cobertura del mapa de rutas). Imprime una línea por hallazgo.
#
# Requiere bash, coreutils, tar, sqlite3 (SKIP sin él) y php o python3 para las comprobaciones de JSON.
# Se ejecuta como usuario normal; el estado temporal vive en mktemp -d y se elimina al salir.
set -u
LC_ALL=C; export LC_ALL
here=$(cd "$(dirname "$0")/.." && pwd)

# ---------------------------------------------------------------- validator ------------
# PHP (php-cli está en toda imagen de CI de Tlania); no se usa python3 para que la comprobación necesite un solo entorno de ejecución.
validator_php() {
    cat << 'EOF'
<?php
// usage: php validator.php DIR MAP_TSV  -> prints "ERR: ..." lines, then "FILES\t<item>\t<entries>\t<content_bytes>" lines
$dir = $argv[1]; $mapf = $argv[2];
$err = array();
function e($m) { global $err; $err[] = $m; }
$map = array();
foreach (file($mapf, FILE_IGNORE_NEW_LINES) as $i => $l) {
    if ($i == 0 || $l === '') continue;
    $c = explode("\t", $l);
    $map[$c[0]] = array('handler' => $c[count($c) - 1], 'src' => array_slice($c, 1, 4));
}
$raw = @file_get_contents("$dir/manifest.json");
if ($raw === false) { echo "ERR: no manifest.json\n"; exit(1); }
if (substr($raw, 0, 3) === "\xEF\xBB\xBF") e('manifest.json starts with a BOM');
$m = json_decode($raw, true);
if (!is_array($m)) { echo "ERR: manifest.json is not valid JSON: ".json_last_error_msg()."\n"; exit(1); }
$isint = function ($v) { return is_int($v) && $v >= 0; };
$sha = function ($v) { return is_string($v) && preg_match('/^[0-9a-f]{64}$/', $v); };
$strnull = function ($v) { return is_null($v) || is_string($v); };
$sorted = function ($list, $key, $what) {
    $names = array(); foreach ($list as $x) $names[] = isset($x[$key]) ? $x[$key] : '';
    $s = $names; sort($s, SORT_STRING); if ($s !== $names) e("$what not sorted by $key");
};
$top = array('format','tool_version','created_utc','source','versions','mariadb','sqlite','files','astdb','packages','warnings','skipped','reports','encrypted');
foreach ($top as $k) if (!array_key_exists($k, $m)) e("missing field $k");
if (count($err)) { foreach ($err as $x) echo "ERR: $x\n"; exit(1); }
if ($m['format'] !== 1) e('format is not the integer 1');
if (!is_string($m['tool_version']) || $m['tool_version'] === '') e('tool_version');
if (!is_string($m['created_utc']) || !preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $m['created_utc'])) e('created_utc');
$s = $m['source'];
foreach (array('family','os_id','os_version','arch','names') as $k) if (!isset($s[$k]) || !is_string($s[$k])) e("source.$k");
if (!in_array($s['family'], array('el7','el8','el10-issabel','el10-tlania'), true)) e('source.family');
if (!in_array($s['names'], array('issabel','tlania'), true)) e('source.names');
$famcol = array('el7' => 0, 'el8' => 1, 'el10-issabel' => 2, 'el10-tlania' => 3);
$col = isset($famcol[$s['family']]) ? $famcol[$s['family']] : 2;
$v = $m['versions'];
if (!isset($v['gui_package']) || !is_string($v['gui_package'])) e('versions.gui_package');
foreach (array('gui','asterisk','mariadb','php','cyrus') as $k) if (!array_key_exists($k, $v) || !$strnull($v[$k])) e("versions.$k");
$db = $m['mariadb'];
foreach (array('character_set_server','collation_server','sql_mode') as $k) if (!isset($db[$k]) || !is_string($db[$k])) e("mariadb.$k");
$refs = array();   // file -> sha256 from the manifest
$items = array();  // item -> true (exported)
if (!isset($db['databases']) || !is_array($db['databases'])) e('mariadb.databases'); else {
    $sorted($db['databases'], 'name', 'mariadb.databases');
    foreach ($db['databases'] as $d) {
        $n = $d['name'];
        if (!is_null($d['item']) && $d['item'] !== "mariadb-$n") e("database $n: item ".$d['item']);
        if (!is_null($d['item']) && !isset($map[$d['item']])) e("database $n: item not in path map");
        if ($d['file'] !== "mariadb/$n.sql") e("database $n: file");
        if (!$sha($d['sha256']) || !$isint($d['bytes'])) e("database $n: sha256/bytes");
        if (!is_string($d['character_set']) || !is_string($d['collation'])) e("database $n: charset");
        if (!is_array($d['tables'])) { e("database $n: tables"); continue; }
        $sorted($d['tables'], 'name', "tables of $n");
        foreach ($d['tables'] as $t) {
            if (!is_string($t['name']) || !is_string($t['engine']) || !is_string($t['collation']) || !$isint($t['rows']) || !is_bool($t['live'])) e("database $n table: types");
            $live = in_array("$n.".$t['name'], array('asteriskcdrdb.cdr','asteriskcdrdb.cel','asterisk.queue_log'), true);
            if ($t['live'] !== $live) e("database $n table ".$t['name'].": live flag");
        }
        $refs[$d['file']] = $d['sha256']; if ($d['item']) $items[$d['item']] = 1;
    }
}
$sorted($m['sqlite'], 'name', 'sqlite');
foreach ($m['sqlite'] as $q) {
    $n = $q['name'];
    if (!is_string($n) || !preg_match('/\.db$/', $n)) e('sqlite name');
    if (!is_null($q['item']) && (!isset($map[$q['item']]) || $q['item'] !== 'sqlite-'.substr($n, 0, -3))) e("sqlite $n: item");
    if ($q['file'] !== "sqlite/$n") e("sqlite $n: file");
    if (!$sha($q['sha256']) || !$isint($q['bytes'])) e("sqlite $n: sha256/bytes");
    if ($q['integrity'] !== 'ok') e("sqlite $n: integrity");
    if (!is_array($q['tables'])) e("sqlite $n: tables"); else {
        $sorted($q['tables'], 'name', "tables of $n");
        foreach ($q['tables'] as $t) if (!is_string($t['name']) || !$isint($t['rows'])) e("sqlite $n table: types");
    }
    $refs[$q['file']] = $q['sha256']; if ($q['item']) $items[$q['item']] = 1;
}
$sorted($m['files'], 'item', 'files');
foreach ($m['files'] as $f) {
    $i = $f['item'];
    if (!isset($map[$i])) { e("files: item $i not in path map"); continue; }
    if (!in_array($map[$i]['handler'], array('copiar','informar'), true)) e("files: item $i has handler ".$map[$i]['handler']);
    if ($f['source_path'] !== $map[$i]['src'][$col]) e("files $i: source_path ".$f['source_path']);
    if ($f['file'] !== "files/$i.tar") e("files $i: file");
    if (!$sha($f['sha256']) || !$isint($f['bytes']) || !$isint($f['entries']) || !$isint($f['content_bytes'])) e("files $i: types");
    $refs[$f['file']] = $f['sha256']; $items[$i] = 1;
    echo "FILES\t$i\t".$f['entries']."\t".$f['content_bytes']."\n";
}
if (!is_null($m['astdb'])) {
    $a = $m['astdb'];
    $want = array('sqlite' => 'astdb/astdb.sqlite3', 'cli-text' => 'astdb.txt', 'berkeley-raw' => 'astdb/astdb');
    if ($a['item'] !== 'astdb') e('astdb.item');
    if (!isset($want[$a['format']]) || $want[$a['format']] !== $a['file']) e('astdb.format/file');
    if (!$sha($a['sha256']) || !$isint($a['bytes'])) e('astdb sha256/bytes');
    if (!(is_null($a['keys']) || $isint($a['keys']))) e('astdb.keys');
    if ($a['format'] === 'berkeley-raw' && !is_null($a['keys'])) e('astdb.keys must be null for berkeley-raw');
    $refs[$a['file']] = $a['sha256']; $items['astdb'] = 1;
}
$sorted($m['packages'], 'name', 'packages');
foreach ($m['packages'] as $p) if (!is_string($p['name']) || !is_string($p['version'])) e('packages: types');
$codes = array('inconsistent_snapshot','non_utf8mb4','unknown_database','unknown_sqlite','live_spool','astdb_cli_text','astdb_berkeley','item_absent','special_file_skipped','config_leftovers','legacy_dialplan','queued_db_scripts','untested_source','secrets_in_clear');
foreach ($m['warnings'] as $w) {
    if (!in_array($w['code'], $codes, true)) e('warning code '.$w['code']);
    if (!is_null($w['item']) && !isset($map[$w['item']])) e('warning item '.$w['item']);
    if (!is_string($w['text'])) e('warning text');
}
$skipped = array();
foreach ($m['skipped'] as $k) {
    if (!isset($map[$k['item']])) e('skipped item '.$k['item']);
    if (!in_array($k['reason'], array('option','absent','not-applicable'), true)) e('skipped reason '.$k['reason']);
    if (isset($items[$k['item']])) e('item both exported and skipped: '.$k['item']);
    $skipped[$k['item']] = 1;
}
$reportnames = array('packages','units-enabled','firewall','network','crontabs','custom-dialplan','etc-asterisk','config-leftovers');
foreach ($m['reports'] as $r) {
    if (!preg_match('#^report/([a-z-]+)\.txt$#', $r['file'], $mm) || !in_array($mm[1], $reportnames, true)) e('report file '.$r['file']);
    if (!$sha($r['sha256'])) e('report sha256');
    $refs[$r['file']] = $r['sha256'];
}
if (!is_bool($m['encrypted'])) e('encrypted');
// regenerar items never bring a file
foreach ($items as $i => $one) if ($map[$i]['handler'] === 'regenerar') e("item $i has handler regenerar but brings a file");
// SHA256SUMS
$sums = array(); $order = array();
foreach (file("$dir/SHA256SUMS", FILE_IGNORE_NEW_LINES) as $l) {
    if (!preg_match('/^([0-9a-f]{64})  (\S.*)$/', $l, $mm)) { e("SHA256SUMS line: $l"); continue; }
    if (isset($sums[$mm[2]])) e('SHA256SUMS lists twice: '.$mm[2]);
    $sums[$mm[2]] = $mm[1]; $order[] = $mm[2];
}
$s2 = $order; sort($s2, SORT_STRING); if ($s2 !== $order) e('SHA256SUMS not sorted by path');
$all = array();
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) { $rel = substr($f->getPathname(), strlen($dir) + 1); if ($rel !== 'SHA256SUMS') $all[$rel] = 1; }
foreach ($all as $rel => $one) {
    if (!isset($sums[$rel])) e("file not in SHA256SUMS: $rel");
    elseif (hash_file('sha256', "$dir/$rel") !== $sums[$rel]) e("sha256 mismatch: $rel");
    if ($rel !== 'manifest.json' && !isset($refs[$rel])) e("file without a manifest entry: $rel");
    if (!preg_match('#^(manifest\.json|astdb\.txt|mariadb/[^/]+\.sql|sqlite/[^/]+\.db|astdb/(astdb\.sqlite3|astdb)|files/[^/]+\.tar|report/[a-z-]+\.txt)$#', $rel)) e("file outside the layout: $rel");
}
foreach ($sums as $rel => $h) if (!isset($all[$rel])) e("SHA256SUMS names a missing file: $rel");
foreach ($refs as $rel => $h) { if (!isset($sums[$rel])) e("manifest file missing: $rel"); elseif ($sums[$rel] !== $h) e("manifest sha256 differs from SHA256SUMS: $rel"); }
// cobertura: cada elemento «copiar» o «informar» se exporta o se omite
$cov = 0;
foreach ($map as $i => $r) {
    if ($r['handler'] === 'regenerar' || isset($items[$i]) || isset($skipped[$i])) { $cov++; continue; }
    e("path-map item neither exported nor skipped: $i");
}
echo "COVERAGE\t$cov\t".count($map)."\n";
foreach ($err as $x) echo "ERR: $x\n";
exit(count($err) ? 1 : 0);
EOF
}

# embedded path map of the tool, as TSV: item_id el7 el8 el10-issabel el10-tlania handler
tool_map() {
    sed -n '/^# path-map-begin/,/^# path-map-end/p' "$1" | sed '1d;$d' | grep -v "^PATH_MAP=\|^'$" | tr '|' '\t'
}

# validate DIR [mapa] -> 0 cuando la exportación es válida; imprime los hallazgos
validate() {
    local dir=$1 map=${2:-} tmpv rc=0 line item entries cbytes n sum bad
    tmpv=$(mktemp -d) || return 2
    if [ -z "$map" ]; then
        { printf 'item_id\tsrc_el7\tsrc_el8\tsrc_el10_issabel\tsrc_el10_tlania\thandler\n'; tool_map "$here/additionals/usr/bin/tlania-export"; } > "$tmpv/map.tsv"
    else
        awk -F'\t' 'BEGIN { OFS = "\t" } { print $1, $2, $3, $4, $5, $10 }' "$map" > "$tmpv/map.tsv"
    fi
    validator_php > "$tmpv/v.php"
    "${PHPBIN:-php}" "$tmpv/v.php" "$dir" "$tmpv/map.tsv" > "$tmpv/out" 2>&1 || rc=1
    grep -v '^FILES' "$tmpv/out"
    # miembros de tar (reglas de be_safe_extract): relativos, sin '..', sin './', solo archivos y directorios
    while IFS=$'\t' read -r line item entries cbytes; do
        [ "$line" = FILES ] || continue
        bad=$(tar -tf "$dir/files/$item.tar" --quoting-style=escape | grep -E '^/|(^|/)\.\.(/|$)|^\./' | head -3)
        [ -z "$bad" ] || { echo "ERR: $item.tar has unsafe members: $bad"; rc=1; }
        n=$(tar -tvf "$dir/files/$item.tar" --numeric-owner --quoting-style=escape | grep -vc '^[-d]')
        [ "$n" = 0 ] || { echo "ERR: $item.tar has $n members that are not files or directories"; rc=1; }
        n=$(tar -tf "$dir/files/$item.tar" --quoting-style=escape | wc -l)
        [ "$n" = "$entries" ] || { echo "ERR: $item.tar has $n members, manifest says $entries"; rc=1; }
        sum=$(tar -tvf "$dir/files/$item.tar" --numeric-owner --quoting-style=escape | awk '/^-/ { s += $3 } END { print s + 0 }')
        [ "$sum" = "$cbytes" ] || { echo "ERR: $item.tar holds $sum bytes, manifest says $cbytes"; rc=1; }
    done < "$tmpv/out"
    (cd "$dir" && sha256sum -c --quiet SHA256SUMS) || { echo "ERR: sha256sum -c SHA256SUMS"; rc=1; }
    rm -rf "$tmpv"
    return $rc
}

if [ "${1:-}" = --validate ]; then
    [ $# -ge 2 ] || { echo "usage: $0 --validate DIR [path-map.tsv]" >&2; exit 2; }
    PHPBIN=$(command -v php) || { echo "php not found" >&2; exit 2; }
    if validate "$2" "${3:-}"; then echo "VALID: $2"; exit 0; else echo "INVALID: $2"; exit 1; fi
fi

# ---------------------------------------------------------------- unit cases -----------
repo=${1:-$here}
here=$repo
tool=$repo/additionals/usr/bin/tlania-export
fixtures=$repo/tests/fixtures/export
command -v sqlite3 > /dev/null || { echo "SKIP: sqlite3 not installed"; exit 0; }
PHPBIN=$(command -v php) || { echo "SKIP: php not installed (JSON checks)"; exit 0; }
SQLITE=$(command -v sqlite3)
GPG=$(command -v gpg || command -v gpg2 || true)
scratch=$(mktemp -d)
cleanup() {
    [ -z "${LIVE_PID:-}" ] || { kill "$LIVE_PID" 2> /dev/null; wait "$LIVE_PID" 2> /dev/null; }
    chmod -R u+rwx "$scratch" 2> /dev/null; rm -rf "$scratch"
}
trap cleanup EXIT
fail=0
check() { if eval "$2"; then echo "PASS: $1"; else echo "FAIL: $1"; fail=1; fi; }
PW='te"st\pw#1'   # contraseña sintética de root de MariaDB con una comilla, una barra invertida y un '#'
PASS_LINE='synthetic passphrase 1'

stubs() { # stubs de comandos en $bin; registran su argv en $STUB/argv.log
    bin=$scratch/bin; rm -rf "$bin"; mkdir -p "$bin"
    cat > "$bin/rpm" << 'EOF'
#!/bin/bash
echo "rpm $*" >> "$STUB/argv.log"
case "$1" in
    -qa) if [ "${2:-}" = --qf ]; then printf 'issabel-framework\t5.0.0-19\nasterisk\t24.0.0-1.el10\nissabelPBX\t2.11.0-60\ngpg-pubkey\tabc-def\n'
         else printf 'issabel-framework-5.0.0-19.noarch\nasterisk-24.0.0-1.el10.x86_64\nissabelPBX-2.11.0-60.noarch\n'; fi ;;
    -q) pkg=${!#}; case $pkg in issabel-framework|tlania-framework) echo -n 5.0.0-19 ;; cyrus-imapd) echo -n 3.8.6-1.el10 ;; *) echo "package $pkg is not installed"; exit 1 ;; esac ;;
    -qf) p=${!#}; case $p in /etc/cron.d/0hourly|/var/www/html/admin/modules/pbxconfig) echo owner-1-1; exit 0 ;; *) echo "file $p is not owned by any package"; exit 1 ;; esac ;;
esac
EOF
    cat > "$bin/mariadb" << 'EOF'
#!/bin/bash
echo "mariadb $*" >> "$STUB/argv.log"
[ -e "$STUB/mariadb-down" ] && { echo "ERROR 2002 (HY000): Can't connect" >&2; exit 1; }
cnf=${1#--defaults-extra-file=}
grep -qF "password=\"$STUB_PWESC\"" "$cnf" || { echo "ERROR 1045: access denied" >&2; exit 1; }
sql=$(cat)
case $sql in
    *information_schema.schemata*) cat "$STUB/meta" ;;
    *COUNT*) printf '%s\n' "$sql" | sed -n 's/^SELECT COUNT(\*) FROM `\([^`]*\)`\.`\([^`]*\)`;$/\1.\2/p' | while read -r t; do cat "$STUB/counts/$t" 2> /dev/null || echo 0; done ;;
    *) echo 1 ;;
esac
EOF
    cat > "$bin/mariadb-dump" << 'EOF'
#!/bin/bash
echo "mariadb-dump $*" >> "$STUB/argv.log"
cnf=${1#--defaults-extra-file=}
grep -qF "password=\"$STUB_PWESC\"" "$cnf" || exit 2
for a; do db=$a; done
[ -e "$STUB/dump-sleep" ] && sleep 3
[ -e "$STUB/dump-fail-$db" ] && { echo "mariadb-dump: Got error: 1044" >&2; exit 2; }
echo "-- synthetic dump of $db"; echo "CREATE DATABASE /*!32312 IF NOT EXISTS*/ \`$db\`;"; echo "USE \`$db\`;"
EOF
    cat > "$bin/df" << 'EOF'
#!/bin/bash
echo "Filesystem 1024-blocks Used Available Capacity Mounted on"
echo "fake 100000000 1 ${STUB_FREE_KB:-50000000} 1% /"
EOF
    cat > "$bin/asterisk" << 'EOF'
#!/bin/bash
echo "asterisk $*" >> "$STUB/argv.log"
case "$*" in
    -V) echo "Asterisk 24.0.0" ;;
    "-rx database show") [ -e "$STUB/asterisk-up" ] || exit 1; printf '/AMPUSER/100/cidname                              : Test One                 \n/DND/100                                          : YES                      \n2 results found.\n' ;;
    -rx*) [ -e "$STUB/asterisk-up" ] || exit 1; echo ok ;;
esac
EOF
    cat > "$bin/php" << 'EOF'
#!/bin/bash
echo -n 8.5.1
EOF
    cat > "$bin/systemctl" << 'EOF'
#!/bin/bash
printf 'asterisk.service enabled enabled\nissabel-firewall.service enabled enabled\n'
EOF
    printf '#!/bin/bash\necho "table inet issabel { }"\n' > "$bin/nft"
    printf '#!/bin/bash\necho "2: eth0 inet 192.0.2.10/24"\n' > "$bin/ip"
    printf '#!/bin/bash\necho pbx.example.test\n' > "$bin/hostname"
    chmod +x "$bin"/*
}

meta() { # respuesta sintética de information_schema del stub: filas V, D y T (nombres en hexadecimal)
    local us=$'\x1f'
    hex() { printf '%s' "$1" | od -An -tx1 | tr -d ' \n' | tr a-f A-F; }
    {
        printf 'V%s11.8.8-MariaDB%sutf8mb4%sutf8mb4_uca1400_ai_ci%sSTRICT_TRANS_TABLES\n' "$us" "$us" "$us" "$us"
        for d in asterisk asteriskcdrdb information_schema mysql third_party; do
            printf "D${us}%s${us}utf8mb4${us}utf8mb4_uca1400_ai_ci\n" "$(hex $d)"
        done
        printf "T${us}%s${us}%s${us}InnoDB${us}utf8mb4_uca1400_ai_ci${us}16384\n" "$(hex asterisk)" "$(hex users)"
        printf "T${us}%s${us}%s${us}InnoDB${us}utf8mb4_uca1400_ai_ci${us}16384\n" "$(hex asterisk)" "$(hex issabelpbx_settings)"
        printf "T${us}%s${us}%s${us}MyISAM${us}latin1_swedish_ci${us}2048\n" "$(hex asterisk)" "$(hex fax_details)"
        printf "T${us}%s${us}%s${us}InnoDB${us}utf8mb4_uca1400_ai_ci${us}65536\n" "$(hex asteriskcdrdb)" "$(hex cdr)"
        printf "T${us}%s${us}%s${us}InnoDB${us}utf8mb4_uca1400_ai_ci${us}1024\n" "$(hex third_party)" "$(hex notes)"
        printf "T${us}%s${us}%s${us}MyISAM${us}utf8mb4_general_ci${us}999999\n" "$(hex mysql)" "$(hex user)"
    } > "$STUB/meta"
    mkdir -p "$STUB/counts"
    echo 2 > "$STUB/counts/asterisk.users"; echo 240 > "$STUB/counts/asterisk.issabelpbx_settings"
    echo 5 > "$STUB/counts/asterisk.fax_details"; echo 886 > "$STUB/counts/asteriskcdrdb.cdr"
    echo 1 > "$STUB/counts/third_party.notes"
}

fresh() { # raíz falsa: un Issabel sobre AlmaLinux 10 construido a partir del fixture sintético
    R=$scratch/root; STUB=$scratch/stub; OUT=$scratch/out/export
    chmod -R u+rwx "$scratch/root" "$scratch/out" 2> /dev/null
    rm -rf "$R" "$STUB" "$scratch/out"; mkdir -p "$STUB" "$scratch/out"
    cp -a "$fixtures/root" "$R"
    mkdir -p "$R/var/www/db" "$R/var/lib/asterisk"
    printf 'NAME="AlmaLinux"\nVERSION="10.1 (Heliotrope Lion)"\nID="almalinux"\nID_LIKE="rhel centos fedora"\nVERSION_ID="10.1"\n' > "$R/etc/os-release"
    printf 'mysqlrootpwd=%s\ncyrususerpwd=synthetic\n' "$PW" > "$R/etc/issabel.conf"
    "$SQLITE" "$R/var/www/db/acl.db" "create table acl_user(id integer primary key, name text, md5_password text); insert into acl_user values (1,'admin','00000000000000000000000000000000'),(2,'op','11111111111111111111111111111111'); create table acl_resource(id integer, name text); insert into acl_resource values (1,'pbxconfig');"
    "$SQLITE" "$R/var/www/db/menu.db" "create table menu(id text); insert into menu values ('pbxconfig'),('agenda'),('system');"
    "$SQLITE" "$R/var/www/db/samples.db" "create table samples(t int); insert into samples values (1);"
    "$SQLITE" "$R/var/www/db/mystery.db" "create table x(a); insert into x values (1);"
    "$SQLITE" "$R/var/www/db/FTP.db" "create table serverFTP(id int, password text);"
    # meet.db de un origen con el módulo Meet, retirado de Tlania (EXT-001): no tiene fila de path-map
    "$SQLITE" "$R/var/www/db/meet.db" "create table emailconfig(id integer primary key, subject text, content text); insert into emailconfig values (1,'Invitation','x');"
    printf 'not a database\n' > "$R/var/www/db/notes.txt"
    cp "$R/var/www/db/menu.db" "$R/var/www/db/settings.db.bak-x"
    "$SQLITE" "$R/var/lib/asterisk/astdb.sqlite3" "create table astdb(key varchar(256), value varchar(256), primary key(key)); insert into astdb values ('/AMPUSER/100/cidname','Test One'),('/DND/100','YES'),('/CF/100','200');"
    # un enlace simbólico con una comilla, una barra invertida y un salto de línea en su nombre: nunca se archiva, se nombra en el aviso
    WEIRD=$'we"ird\\na\nme'
    ln -s msg0000.txt "$R/var/spool/asterisk/voicemail/default/100/INBOX/$WEIRD"
    STUB_PWESC=$(printf '%s' "$PW" | sed 's/[\\"]/\\&/g')
    export STUB STUB_PWESC TLANIA_EXPORT_ROOT=$R PATH=$bin:$BASEPATH
    unset STUB_FREE_KB TLANIA_EXPORT_DB_SOCKET
    meta
}
run() { out=$("$tool" "$@" 2>&1); rc=$?; }
snapshot() { (cd "$1" && find . -printf '%p %y %m %s %T@ %l\n' | sort; find . -type f -print0 | sort -z | xargs -0 -r sha256sum) }
mf() { "$PHPBIN" -r '$m = json_decode(file_get_contents($argv[1]), true); echo eval("return ".$argv[2].";");' "$1/manifest.json" "$2"; }
BASEPATH=$PATH
stubs

echo "# full export of an EL10 Issabel"
fresh; before=$(snapshot "$R"); run --output "$OUT"
check "exits 0 (rc=$rc: $out)" "[ $rc = 0 ]"
check "prints where the export is and that it holds secrets in clear text" "echo \"\$out\" | grep -qF '$OUT' && echo \"\$out\" | grep -qi 'secrets'"
check "the source tree is unchanged (paths, modes, sizes, mtimes, sha256)" "[ \"\$(snapshot '$R')\" = \"\$before\" ]"
check "no -journal, -wal or -shm file next to the SQLite sources" "[ -z \"\$(ls '$R/var/www/db' '$R/var/lib/asterisk' | grep -E -- '-(journal|wal|shm)\$')\" ]"
check "the export validates against manifest-v1 (layout, fields, SHA256SUMS, tar members, coverage)" "validate '$OUT' > '$scratch/v.out' || { cat '$scratch/v.out'; false; }"
check "directory 0700, every directory 0700 and every file 0600" "[ \"\$(stat -c %a '$OUT')\" = 700 ] && [ -z \"\$(find '$OUT' -type d ! -perm 0700; find '$OUT' -type f ! -perm 0600)\" ]"
check "only the contract entries exist at the top level" "[ \"\$(ls -A '$OUT' | paste -sd' ')\" = 'SHA256SUMS astdb files manifest.json mariadb report sqlite' ]"
check "SHA256SUMS lists manifest.json, not itself, sorted by path" "grep -q '  manifest.json\$' '$OUT/SHA256SUMS' && ! grep -q '  SHA256SUMS\$' '$OUT/SHA256SUMS' && [ \"\$(awk '{print \$2}' '$OUT/SHA256SUMS')\" = \"\$(awk '{print \$2}' '$OUT/SHA256SUMS' | LC_ALL=C sort)\" ]"
check "no partial directory and no credentials file left" "[ ! -e '$OUT.partial' ] && [ -z \"\$(grep -rlF -- '$PW' '$OUT' '$scratch/out' 2> /dev/null)\" ]"
check "the MariaDB password never appears in a command line" "! grep -qF -- 'pw#1' '$STUB/argv.log'"
check "the dumps use --single-transaction --routines --triggers --events --databases" "grep -q 'mariadb-dump .*--single-transaction.*--routines --triggers --events --databases asterisk\$' '$STUB/argv.log'"
check "source family, names, versions" "[ \"\$(mf '$OUT' '\$m[\"source\"][\"family\"].\" \".\$m[\"source\"][\"names\"].\" \".\$m[\"source\"][\"os_id\"].\" \".\$m[\"source\"][\"os_version\"].\" \".\$m[\"versions\"][\"gui_package\"].\" \".\$m[\"versions\"][\"gui\"].\" \".\$m[\"versions\"][\"asterisk\"].\" \".\$m[\"versions\"][\"mariadb\"].\" \".\$m[\"versions\"][\"php\"]')\" = 'el10-issabel issabel almalinux 10.1 issabel-framework 5.0.0-19 24.0.0 11.8.8-MariaDB 8.5.1' ]"
check "format 1, not encrypted, tool version set" "[ \"\$(mf '$OUT' 'var_export(\$m[\"format\"], true).\" \".var_export(\$m[\"encrypted\"], true)')\" = '1 false' ] && [ -n \"\$(mf '$OUT' '\$m[\"tool_version\"]')\" ]"
check "databases: system schemas left out, unknown database exported with item null" "[ \"\$(mf '$OUT' 'implode(\" \", array_map(function(\$d){return \$d[\"name\"].\"=\".var_export(\$d[\"item\"], true);}, \$m[\"mariadb\"][\"databases\"]))')\" = \"asterisk='mariadb-asterisk' asteriskcdrdb='mariadb-asteriskcdrdb' third_party=NULL\" ]"
check "row counts per table from COUNT(*), engine and collation kept, live flag on cdr" "[ \"\$(mf '$OUT' 'json_encode(\$m[\"mariadb\"][\"databases\"][0][\"tables\"]).json_encode(\$m[\"mariadb\"][\"databases\"][1][\"tables\"])')\" = '[{\"name\":\"fax_details\",\"engine\":\"MyISAM\",\"collation\":\"latin1_swedish_ci\",\"rows\":5,\"live\":false},{\"name\":\"issabelpbx_settings\",\"engine\":\"InnoDB\",\"collation\":\"utf8mb4_uca1400_ai_ci\",\"rows\":240,\"live\":false},{\"name\":\"users\",\"engine\":\"InnoDB\",\"collation\":\"utf8mb4_uca1400_ai_ci\",\"rows\":2,\"live\":false}][{\"name\":\"cdr\",\"engine\":\"InnoDB\",\"collation\":\"utf8mb4_uca1400_ai_ci\",\"rows\":886,\"live\":true}]' ]"
warns() { mf "$1" 'implode("\n", array_map(function($w){return $w["code"]."|".var_export($w["item"], true)."|".$w["text"];}, $m["warnings"]))'; }
check "MyISAM table: inconsistent_snapshot naming it, no lock" "warns '$OUT' | grep -qF \"inconsistent_snapshot|'mariadb-asterisk'|non-transactional tables dumped without a lock: fax_details (MyISAM)\""
check "latin1 table: non_utf8mb4 naming it" "warns '$OUT' | grep -qF \"non_utf8mb4|'mariadb-asterisk'|tables not in utf8mb4: fax_details (latin1_swedish_ci)\""
check "unknown_database and unknown_sqlite warnings with item null" "warns '$OUT' | grep -q '^unknown_database|NULL|.*third_party' && warns '$OUT' | grep -q '^unknown_sqlite|NULL|.*mystery.db'"
check "sqlite: every *.db with a copiar/informar row or none, regenerar left out" "[ \"\$(mf '$OUT' 'implode(\" \", array_map(function(\$d){return \$d[\"name\"].\"=\".var_export(\$d[\"item\"], true);}, \$m[\"sqlite\"]))')\" = \"FTP.db='sqlite-FTP' acl.db='sqlite-acl' meet.db=NULL menu.db='sqlite-menu' mystery.db=NULL\" ]"
check "EXT-001: meet.db of the retired Meet module is reported (unknown_sqlite, item null), never mapped" "warns '$OUT' | grep -q '^unknown_sqlite|NULL|.*meet.db' && ! grep -q 'sqlite-meet' '$tool'"
check "sqlite: integrity ok and row counts of the copy" "[ \"\$(mf '$OUT' 'json_encode(\$m[\"sqlite\"][1])' | sed 's/\"sha256\":\"[0-9a-f]*\",\"bytes\":[0-9]*,//')\" = '{\"name\":\"acl.db\",\"item\":\"sqlite-acl\",\"file\":\"sqlite\\/acl.db\",\"integrity\":\"ok\",\"tables\":[{\"name\":\"acl_resource\",\"rows\":1},{\"name\":\"acl_user\",\"rows\":2}]}' ]"
check "sqlite copies hold the same rows; settings.db.bak-x and notes.txt not exported" "[ \"\$(sqlite3 '$OUT/sqlite/menu.db' 'select count(*) from menu')\" = 3 ] && [ ! -e '$OUT/sqlite/settings.db.bak-x' ] && [ ! -e '$OUT/sqlite/notes.txt' ]"
skipped() { mf "$1" 'implode(" ", array_map(function($s){return $s["item"]."=".$s["reason"];}, $m["skipped"]))'; }
check "regenerar sqlite file present: skipped not-applicable, no file" "skipped '$OUT' | grep -qw 'sqlite-samples=not-applicable' && [ ! -e '$OUT/sqlite/samples.db' ]"
check "astdb: SQLite .backup, 3 keys" "[ \"\$(mf '$OUT' '\$m[\"astdb\"][\"format\"].\" \".\$m[\"astdb\"][\"file\"].\" \".\$m[\"astdb\"][\"keys\"]')\" = 'sqlite astdb/astdb.sqlite3 3' ] && [ \"\$(sqlite3 '$OUT/astdb/astdb.sqlite3' 'pragma integrity_check')\" = ok ]"
check "/etc/asterisk: only administrator data files in the tar" "[ \"\$(tar -tf '$OUT/files/asterisk-etc-custom.tar' | sort | paste -sd' ')\" = 'extensions_custom.conf extensions_override_issabelpbx.conf voicemail.conf' ]"
check "report/etc-asterisk.txt classifies every file (generado, datos, defecto)" "grep -qx 'generado	extensions_additional.conf' '$OUT/report/etc-asterisk.txt' && grep -qx 'generado	res_fax.conf' '$OUT/report/etc-asterisk.txt' && grep -qx 'generado	manager.conf' '$OUT/report/etc-asterisk.txt' && grep -qx 'datos	voicemail.conf' '$OUT/report/etc-asterisk.txt' && grep -qx 'defecto	cdr_custom.conf' '$OUT/report/etc-asterisk.txt' && grep -qx 'defecto	keys/README' '$OUT/report/etc-asterisk.txt' && [ \"\$(wc -l < '$OUT/report/etc-asterisk.txt')\" = \"\$(find '$R/etc/asterisk' -type f | wc -l)\" ]"
check "custom-dialplan.txt names the Macro() line; legacy_dialplan warning" "grep -q '^extensions_custom.conf:3: exten => 1234,1,Macro(user-callerid,)' '$OUT/report/custom-dialplan.txt' && ! grep -q 'PJSIP' '$OUT/report/custom-dialplan.txt' && warns '$OUT' | grep -q \"^legacy_dialplan|'asterisk-etc-custom'|\""
check "config-leftovers.txt lists the .rpmnew; config_leftovers warning" "grep -qx '/etc/asterisk/sip.conf.rpmnew' '$OUT/report/config-leftovers.txt' && warns '$OUT' | grep -q '^config_leftovers|NULL|'"
check "voicemail tar: relative members, the symlink left out" "tar -tf '$OUT/files/asterisk-voicemail.tar' | grep -qx 'default/100/INBOX/msg0000.wav' && ! tar -tf '$OUT/files/asterisk-voicemail.tar' | grep -q 'we'"
check "special_file_skipped keeps a name with a quote, a backslash and a newline intact through the JSON" "[ \"\$(mf '$OUT' 'array_values(array_filter(\$m[\"warnings\"], function(\$w){return \$w[\"code\"] == \"special_file_skipped\";}))[0][\"text\"]')\" = \"1 member that is not a regular file or a directory left out, the first: default/100/INBOX/\$WEIRD\" ]"
check "files entries and content_bytes of the voicemail tar" "[ \"\$(mf '$OUT' 'json_encode(array_values(array_filter(\$m[\"files\"], function(\$f){return \$f[\"item\"] == \"asterisk-voicemail\";}))[0][\"entries\"])')\" = 5 ]"
check "mail spool exported live with live_spool; sasldb from the EL10 path" "warns '$OUT' | grep -q \"^live_spool|'mail-spool'|\" && [ \"\$(mf '$OUT' 'array_values(array_filter(\$m[\"files\"], function(\$f){return \$f[\"item\"] == \"mail-sasldb\";}))[0][\"source_path\"]')\" = /etc/sasl2/sasldb2 ] && [ \"\$(tar -tf '$OUT/files/mail-sasldb.tar')\" = sasldb2 ]"
check "queued *_delete.sql: queued_db_scripts warning, informar tar" "warns '$OUT' | grep -q \"^queued_db_scripts|'queued-db-scripts'|.*meetme_delete.sql\" && tar -tf '$OUT/files/queued-db-scripts.tar' | grep -qx meetme_delete.sql"
check "absent optional item: skipped absent and item_absent" "skipped '$OUT' | grep -qw 'fax-pdf=absent' && warns '$OUT' | grep -qF \"item_absent|'fax-pdf'|/var/www/faxes does not exist\""
check "cron.d: only the files no package owns; GUI modules: only the unowned module" "[ \"\$(tar -tf '$OUT/files/cron-d-admin.tar')\" = vacations ] && [ \"\$(tar -tf '$OUT/files/gui-modules-extra.tar' | sort | paste -sd' ')\" = 'thirdparty/ thirdparty/index.php' ]"
check "reports: packages, units, firewall, network, crontabs present" "[ \"\$(ls '$OUT/report' | paste -sd' ')\" = 'config-leftovers.txt crontabs.txt custom-dialplan.txt etc-asterisk.txt firewall.txt network.txt packages.txt units-enabled.txt' ] && grep -q 'issabelPBX-2.11.0-60' '$OUT/report/packages.txt' && grep -qx 'asterisk.service' '$OUT/report/units-enabled.txt' && grep -q 'inet issabel' '$OUT/report/firewall.txt' && grep -q '192.0.2.10' '$OUT/report/network.txt' && grep -q '/usr/local/bin/check' '$OUT/report/crontabs.txt' && grep -q 'vacation-check' '$OUT/report/crontabs.txt' && ! grep -q 'run-parts' '$OUT/report/crontabs.txt'"
check "packages[] sorted by name, without gpg-pubkey" "[ \"\$(mf '$OUT' 'json_encode(\$m[\"packages\"])')\" = '[{\"name\":\"asterisk\",\"version\":\"24.0.0-1.el10\"},{\"name\":\"issabel-framework\",\"version\":\"5.0.0-19\"},{\"name\":\"issabelPBX\",\"version\":\"2.11.0-60\"}]' ]"
check "secrets_in_clear is the last warning" "warns '$OUT' | tail -1 | grep -q '^secrets_in_clear|NULL|'"
check "regenerar item with a source present is listed not-applicable" "skipped '$OUT' | grep -qw 'tlania-conf=not-applicable' && skipped '$OUT' | grep -qw 'asterisk-etc-generated=not-applicable'"

echo "# --skip"
fresh; run --output "$OUT" --skip mail-spool --skip monitor
check "--skip mail-spool and the alias monitor exit 0" "[ $rc = 0 ]"
check "skipped items have reason option and no tar; no live_spool warning" "skipped '$OUT' | grep -qw 'mail-spool=option' && skipped '$OUT' | grep -qw 'asterisk-monitor=option' && [ ! -e '$OUT/files/mail-spool.tar' ] && [ ! -e '$OUT/files/asterisk-monitor.tar' ] && ! warns '$OUT' | grep -q '^live_spool'"
check "the export with skipped items still validates" "validate '$OUT' > /dev/null"
fresh; run --output "$OUT" --skip no-such-item
check "--skip of an unknown item: usage, exit 2" "[ $rc = 2 ] && echo \"\$out\" | grep -q 'no-such-item'"

echo "# RPM leftovers under the exported config trees (*.rpmsave/*.rpmnew listed in the report)"
fresh
mkdir -p "$R/etc/asterisk/keys"
printf '[general]\n' > "$R/etc/asterisk/extensions_custom.conf.rpmsave"
printf 'key\n' > "$R/etc/asterisk/keys/old.pem.rpmsave"
printf 'main\n' > "$R/etc/postfix/main.cf.rpmnew"
printf 'relay\n' > "$R/etc/postfix/network_table.rpmsave"
printf 'MAILTO=root\n' > "$R/etc/cron.d/vacations.rpmsave"
run --output "$OUT"
check "exits 0 with *.rpmsave/*.rpmnew under /etc/asterisk, /etc/postfix and /etc/cron.d (rc=$rc)" "[ $rc = 0 ]"
check "config-leftovers.txt lists every *.rpmsave and *.rpmnew of those trees, absolute and sorted" "[ \"\$(cat '$OUT/report/config-leftovers.txt')\" = \"\$(printf '%s\n' /etc/asterisk/extensions_custom.conf.rpmsave /etc/asterisk/keys/old.pem.rpmsave /etc/asterisk/sip.conf.rpmnew /etc/cron.d/vacations.rpmsave /etc/postfix/main.cf.rpmnew /etc/postfix/network_table.rpmsave)\" ]"
check "config_leftovers warning counts the 6 files and names the report" "warns '$OUT' | grep -qxF 'config_leftovers|NULL|6 leftover files (*.rpmsave, *.rpmnew, *.issabel-orig) listed in report/config-leftovers.txt'"
check "the report is in SHA256SUMS and the export still validates" "grep -q '  report/config-leftovers.txt\$' '$OUT/SHA256SUMS' && validate '$OUT' > /dev/null"
check "/etc/asterisk leftovers are reported, never archived as administrator data to import" "! tar -tf '$OUT/files/asterisk-etc-custom.tar' | grep -qE '\\.rpm(save|new)\$'"

echo "# --dry-run"
fresh; mkdir -p "$OUT"; before=$(snapshot "$R"); run --output "$OUT" --dry-run
check "--dry-run exits 0" "[ $rc = 0 ]"
check "--dry-run lists item, source path, size and warning codes" "echo \"\$out\" | grep -E '^mariadb-asterisk +mariadb:asterisk +[0-9]+ +inconsistent_snapshot,non_utf8mb4' > /dev/null && echo \"\$out\" | grep -E '^asterisk-voicemail +/var/spool/asterisk/voicemail +[0-9]+ +special_file_skipped' > /dev/null && echo \"\$out\" | grep -E '^fax-pdf +/var/www/faxes +skipped \\(absent\\)' > /dev/null && echo \"\$out\" | grep -q 'secrets_in_clear' && echo \"\$out\" | grep -E '^\\(none\\) +mariadb:third_party +[0-9]+ +unknown_database\$' > /dev/null"
check "--dry-run writes nothing: empty output directory, no partial, fake root unchanged" "[ -z \"\$(ls -A '$OUT')\" ] && [ ! -e '$OUT.partial' ] && [ \"\$(snapshot '$R')\" = \"\$before\" ]"
rmdir "$OUT"; run --output "$OUT" --dry-run
check "--dry-run with an absent output directory creates nothing" "[ $rc = 0 ] && [ ! -e '$OUT' ] && [ ! -e '$OUT.partial' ]"

echo "# --passphrase-file"
if [ -n "$GPG" ]; then
    fresh; printf '%s\n' "$PASS_LINE" > "$scratch/pass"; run --output "$OUT" --passphrase-file "$scratch/pass"
    enc=$(ls "$OUT" 2> /dev/null)
    check "exits 0 and DIR holds only tlania-export-<UTC>.tar.gpg, 0600 (rc=$rc: $out)" "[ $rc = 0 ] && echo '$enc' | grep -qxE 'tlania-export-[0-9]{8}T[0-9]{6}Z\\.tar\\.gpg' && [ \"\$(stat -c %a '$OUT/$enc')\" = 600 ]"
    gh=$scratch/gnupg; mkdir -m 700 "$gh"
    pin=""; "$GPG" --version | head -1 | grep -qE ' 2\.0\.' || pin="--pinentry-mode loopback"
    mkdir -p "$scratch/dec"
    # shellcheck disable=SC2086
    "$GPG" --homedir "$gh" --batch --quiet $pin --passphrase-file "$scratch/pass" -d "$OUT/$enc" 2> /dev/null | tar -C "$scratch/dec" -xf -
    check "decrypts with the passphrase to a valid export with encrypted true" "validate '$scratch/dec' > /dev/null && [ \"\$(mf '$scratch/dec' 'var_export(\$m[\"encrypted\"], true)')\" = true ] && ! warns '$scratch/dec' | grep -q secrets_in_clear"
    printf 'wrong\n' > "$scratch/wrong"
    # shellcheck disable=SC2086
    check "a wrong passphrase does not decrypt" "! '$GPG' --homedir '$gh' --batch --quiet $pin --passphrase-file '$scratch/wrong' -d '$OUT/$enc' > /dev/null 2>&1"
    check "the passphrase never appears in a command line or in the output" "! grep -qF '$PASS_LINE' '$STUB/argv.log' && ! echo \"\$out\" | grep -qF '$PASS_LINE'"
    check "no plaintext copy and no GnuPG home left in the output" "[ \"\$(find '$scratch/out' | wc -l)\" = 3 ] && [ ! -e '$OUT.partial' ]"
    command -v gpgconf > /dev/null && gpgconf --homedir "$gh" --kill all > /dev/null 2>&1
    fresh; run --output "$OUT" --passphrase-file "$scratch/missing"
    check "a missing passphrase file is refused, exit 1" "[ $rc = 1 ] && echo \"\$out\" | grep -q 'passphrase file' && [ ! -e '$OUT' ] && [ ! -e '$OUT.partial' ]"
else
    echo "SKIP: gpg not installed (--passphrase-file cases)"
fi

echo "# refusals (exit 1, nothing written)"
refused() { # $1: patrón del mensaje de error esperado
    [ "$rc" = 1 ] && echo "$out" | grep -q -- "$1" && [ ! -e "$OUT.partial" ] && { [ ! -e "$OUT" ] || [ -z "$(ls -A "$OUT")" ]; }
}
fresh; printf 'ID=debian\nVERSION_ID="13"\n' > "$R/etc/os-release"; touch "$R/etc/debian_version"; run --output "$OUT"
check "refuses on a Debian (Tlania) target" "refused 'Debian'"
fresh; rm "$R/etc/os-release"; run --output "$OUT"
check "refuses without /etc/os-release" "refused 'os-release'"
fresh; printf 'ID=ubuntu\nID_LIKE=debian\nVERSION_ID="24.04"\n' > "$R/etc/os-release"; run --output "$OUT"
check "refuses an Ubuntu (Debian family) system" "refused 'Debian'"
fresh; rm "$R/etc/issabel.conf"; run --output "$OUT"
check "refuses without /etc/issabel.conf or /etc/tlania.conf" "refused 'not an Issabel or Tlania system'"
fresh; mkdir -p "$OUT"; touch "$OUT/x"; run --output "$OUT"
check "refuses a non-empty output directory, leaving it as it was" "[ $rc = 1 ] && echo \"\$out\" | grep -q 'not empty' && [ ! -e '$OUT.partial' ] && [ \"\$(ls -A '$OUT')\" = x ]"
fresh; run --output "$R/var/spool/asterisk/monitor/export"
check "refuses an output directory inside an exported tree" "[ $rc = 1 ] && echo \"\$out\" | grep -q 'inside the exported tree /var/spool/asterisk/monitor' && [ ! -e '$R/var/spool/asterisk/monitor/export' ] && [ ! -e '$R/var/spool/asterisk/monitor/export.partial' ]"
fresh; export STUB_FREE_KB=10; run --output "$OUT"
check "refuses when free space < 2x the data" "refused 'not enough free space'"
fresh; touch "$STUB/mariadb-down"; run --output "$OUT"
check "refuses when MariaDB does not answer (never starts it)" "refused 'MariaDB does not answer'"
fresh; printf 'cyrususerpwd=x\n' > "$R/etc/issabel.conf"; run --output "$OUT"
check "refuses without a database password in the configuration" "refused 'no mysqlrootpwd in /etc/issabel.conf'"
fresh; touch "$STUB/dump-fail-asteriskcdrdb"; run --output "$OUT"
check "a failed dump is refused and removes the partial export" "refused 'MariaDB dump of asteriskcdrdb failed'"
fresh; mkdir -p "$OUT.partial"; touch "$OUT.partial/foreign"; run --output "$OUT"
check "refuses a DIR.partial that tlania-export did not create" "[ $rc = 1 ] && echo \"\$out\" | grep -q 'not an interrupted tlania-export run' && [ -e '$OUT.partial/foreign' ]"
fresh; run --output "$scratch/no/such/parent/export"
check "refuses when the parent of DIR does not exist" "[ $rc = 1 ] && [ ! -e '$scratch/no' ]"

echo "# interrupted run"
fresh; touch "$STUB/dump-sleep"
"$tool" --output "$OUT" > "$scratch/int.out" 2>&1 & pid=$!
for _ in $(seq 50); do [ -e "$OUT.partial" ] && break; sleep 0.1; done
kill -TERM "$pid"; wait "$pid"; rc=$?
check "an interrupted run exits non-zero and leaves only DIR.partial (rc=$rc)" "[ $rc != 0 ] && [ -d '$OUT.partial' ] && [ ! -e '$OUT' ]"
check "no credentials file in the interrupted run" "[ -z \"\$(grep -rlF -- 'password=' '$OUT.partial' 2> /dev/null)\" ]"
rm -f "$STUB/dump-sleep"; run --output "$OUT"
check "a new run replaces the stale partial export and finishes" "[ $rc = 0 ] && [ ! -e '$OUT.partial' ] && validate '$OUT' > /dev/null"

echo "# source families"
fresh; printf 'NAME="CentOS Linux"\nID="centos"\nID_LIKE="rhel fedora"\nVERSION_ID="7"\n' > "$R/etc/os-release"
mkdir -p "$R/etc/sysconfig"; mv "$R/etc/sasl2/sasldb2" "$R/etc/sasldb2"; printf '*filter\n' > "$R/etc/sysconfig/iptables"; run --output "$OUT"
check "CentOS 7: family el7, el7 paths (sasldb, iptables), no untested_source" "[ $rc = 0 ] && [ \"\$(mf '$OUT' '\$m[\"source\"][\"family\"]')\" = el7 ] && [ \"\$(tar -tf '$OUT/files/mail-sasldb.tar')\" = sasldb2 ] && [ \"\$(tar -tf '$OUT/files/firewall-legacy.tar')\" = iptables ] && ! warns '$OUT' | grep -q untested_source && validate '$OUT' > /dev/null"
check "el7: unknown source path '?' gives skipped absent" "skipped '$OUT' | grep -qw 'fail2ban-ignoreip=absent'"
fresh; printf 'ID="rocky"\nID_LIKE="rhel centos fedora"\nVERSION_ID="8.10"\n' > "$R/etc/os-release"; run --output "$OUT"
check "Rocky 8: family el8" "[ $rc = 0 ] && [ \"\$(mf '$OUT' '\$m[\"source\"][\"family\"]')\" = el8 ] && ! warns '$OUT' | grep -q untested_source"
fresh; printf 'ID="almalinux"\nID_LIKE="rhel centos fedora"\nVERSION_ID="9.6"\n' > "$R/etc/os-release"; run --output "$OUT"
check "EL9: family el10-issabel with untested_source first" "[ $rc = 0 ] && [ \"\$(mf '$OUT' '\$m[\"source\"][\"family\"]')\" = el10-issabel ] && warns '$OUT' | head -1 | grep -q '^untested_source|NULL|'"
fresh; mv "$R/etc/issabel.conf" "$R/etc/tlania.conf"; run --output "$OUT"
check "/etc/tlania.conf: names tlania, family el10-tlania, gui_package tlania-framework" "[ $rc = 0 ] && [ \"\$(mf '$OUT' '\$m[\"source\"][\"names\"].\" \".\$m[\"source\"][\"family\"].\" \".\$m[\"versions\"][\"gui_package\"]')\" = 'tlania el10-tlania tlania-framework' ]"
fresh; cp "$R/etc/issabel.conf" "$R/etc/tlania.conf"; run --output "$OUT"
check "both configuration files: names tlania" "[ $rc = 0 ] && [ \"\$(mf '$OUT' '\$m[\"source\"][\"names\"]')\" = tlania ]"

echo "# astdb fallbacks"
fresh; rm "$R/var/lib/asterisk/astdb.sqlite3"; touch "$STUB/asterisk-up"; run --output "$OUT"
check "no astdb.sqlite3 and Asterisk running: cli-text with astdb_cli_text" "[ $rc = 0 ] && [ \"\$(mf '$OUT' '\$m[\"astdb\"][\"format\"].\" \".\$m[\"astdb\"][\"file\"].\" \".\$m[\"astdb\"][\"keys\"]')\" = 'cli-text astdb.txt 2' ] && warns '$OUT' | grep -q \"^astdb_cli_text|'astdb'|\" && validate '$OUT' > /dev/null"
fresh; rm "$R/var/lib/asterisk/astdb.sqlite3"; printf 'berkeley' > "$R/var/lib/asterisk/astdb"; run --output "$OUT"
check "Asterisk 1.8 Berkeley astdb: raw file with astdb_berkeley, keys null" "[ $rc = 0 ] && [ \"\$(mf '$OUT' '\$m[\"astdb\"][\"format\"].\" \".var_export(\$m[\"astdb\"][\"keys\"], true)')\" = 'berkeley-raw NULL' ] && warns '$OUT' | grep -q '^astdb_berkeley' && validate '$OUT' > /dev/null"
fresh; rm "$R/var/lib/asterisk/astdb.sqlite3"; run --output "$OUT"
check "no astdb at all: astdb null, skipped absent" "[ $rc = 0 ] && [ \"\$(mf '$OUT' 'var_export(\$m[\"astdb\"], true)')\" = NULL ] && skipped '$OUT' | grep -qw 'astdb=absent'"

echo "# usage and root"
fresh
run; check "no option: usage, exit 2" "[ $rc = 2 ] && echo \"\$out\" | grep -q usage"
run --output; check "--output without a value: exit 2" "[ $rc = 2 ]"
run --output "$OUT" --frobnicate; check "unknown option: exit 2" "[ $rc = 2 ]"
run --help; check "--help exits 0 and documents the exit codes" "[ $rc = 0 ] && echo \"\$out\" | grep -q '^ *0 ' && echo \"\$out\" | grep -q '^ *1 ' && echo \"\$out\" | grep -q '^ *2 ' && echo \"\$out\" | grep -q -- '--dry-run'"
if [ "$(id -u)" != 0 ]; then
    out=$(env -u TLANIA_EXPORT_ROOT "$tool" --output "$OUT" 2>&1); rc=$?
    check "as a plain user without a fake root: refuses, exit 2" "[ $rc = 2 ] && echo \"\$out\" | grep -q 'must run as root'"
elif [ -e /etc/debian_version ]; then
    out=$("$tool" --output "$OUT" --dry-run 2>&1); rc=$?
    check "as root the fake root is ignored (this Debian host is refused)" "[ $rc = 1 ] && echo \"\$out\" | grep -q Debian"
fi

echo "# standalone: empty directory, PATH reduced to the base tools and the stubs"
fresh; sa=$scratch/sa; rm -rf "$sa"; mkdir -p "$sa/bin" "$sa/cwd"; cp "$tool" "$sa/tlania-export"
for c in bash sh cat cp mv rm mkdir rmdir chmod ln ls stat date id uname head tail wc cut tr sort uniq sed awk grep find xargs readlink dirname basename sha256sum tar sqlite3 printf env sleep od; do
    p=$(PATH=$BASEPATH command -v "$c") && ln -s "$p" "$sa/bin/$c"
done
cp -a "$bin"/. "$sa/bin/"
out=$(cd "$sa/cwd" && PATH=$sa/bin "$sa/bin/bash" "$sa/tlania-export" --output "$OUT" 2>&1); rc=$?
check "runs from an empty directory with only base tools and stubs (rc=$rc: $(echo "$out" | tail -2))" "[ $rc = 0 ] && validate '$OUT' > /dev/null"

echo "# path map seam"
pm=${TLANIA_PATH_MAP:-$(dirname "$repo")/tlania-distro/docs/migration/path-map.tsv}
if [ -f "$pm" ]; then
    check "the embedded path map equals path-map.tsv (item, four source columns, handler)" "[ \"\$(tool_map '$tool')\" = \"\$(awk -F'\t' 'NR > 1 { OFS = \"\t\"; print \$1, \$2, \$3, \$4, \$5, \$10 }' '$pm')\" ]"
else
    echo "SKIP: path-map.tsv not found ($pm)"
fi

echo "# live MariaDB (private instance, synthetic source.sql)"
MDB=$(PATH=$BASEPATH:/usr/sbin:/usr/libexec command -v mariadbd || true)
MDI=$(PATH=$BASEPATH:/usr/sbin:/usr/bin command -v mariadb-install-db || true)
if [ -n "$MDB" ] && [ -n "$MDI" ]; then
    L=$scratch/mdb; mkdir -p "$L"; SOCK=$L/sock
    "$MDI" --no-defaults --auth-root-authentication-method=normal --datadir="$L/data" > "$L/install.log" 2>&1
    "$MDB" --no-defaults --datadir="$L/data" --socket="$SOCK" --skip-networking --pid-file="$L/pid" --log-error="$L/err.log" & LIVE_PID=$!
    for _ in $(seq 100); do [ -S "$SOCK" ] && break; sleep 0.2; done
    CLI=$(PATH=$BASEPATH command -v mariadb || PATH=$BASEPATH command -v mysql)
    "$CLI" --no-defaults -S "$SOCK" -uroot -e "DROP DATABASE IF EXISTS test; ALTER USER root@localhost IDENTIFIED BY '$(printf '%s' "$PW" | sed "s/[\\\\']/\\\\&/g")';" 2> "$L/alter.err"
    "$CLI" --no-defaults -S "$SOCK" -uroot -p"$PW" < "$fixtures/source.sql" 2> "$L/load.err"
    fresh
    # cliente y volcador reales: un directorio bin sin los stubs de bases de datos
    lbin=$scratch/lbin; rm -rf "$lbin"; mkdir -p "$lbin"; cp -a "$bin"/. "$lbin/"; rm -f "$lbin/mariadb" "$lbin/mariadb-dump"
    export PATH=$lbin:$BASEPATH TLANIA_EXPORT_DB_SOCKET=$SOCK
    run --output "$OUT"
    check "live: export exits 0 (rc=$rc: $(echo "$out" | tail -2))" "[ $rc = 0 ]"
    check "live: the export validates" "validate '$OUT' > '$scratch/v.out' || { cat '$scratch/v.out'; false; }"
    check "live: databases and items" "[ \"\$(mf '$OUT' 'implode(\" \", array_map(function(\$d){return \$d[\"name\"].\"=\".var_export(\$d[\"item\"], true);}, \$m[\"mariadb\"][\"databases\"]))')\" = \"asterisk='mariadb-asterisk' asteriskcdrdb='mariadb-asteriskcdrdb' endpointconfig='mariadb-endpointconfig' meetme='mariadb-meetme' third_party=NULL\" ]"
    check "live: row counts and live flags; the view is not listed" "[ \"\$(mf '$OUT' 'implode(\" \", array_map(function(\$t){return \$t[\"name\"].\"=\".\$t[\"rows\"].(\$t[\"live\"] ? \"L\" : \"\");}, \$m[\"mariadb\"][\"databases\"][0][\"tables\"]))')\" = 'devices=2 fax_details=1 issabelpbx_settings=3 queue_log=1L users=2' ] && [ \"\$(mf '$OUT' 'implode(\" \", array_map(function(\$t){return \$t[\"name\"].\"=\".\$t[\"rows\"].(\$t[\"live\"] ? \"L\" : \"\");}, \$m[\"mariadb\"][\"databases\"][1][\"tables\"]))')\" = 'cdr=4L cel=5L' ]"
    check "live: engines, collations and the database defaults" "[ \"\$(mf '$OUT' '\$m[\"mariadb\"][\"databases\"][0][\"tables\"][1][\"engine\"].\" \".\$m[\"mariadb\"][\"databases\"][0][\"tables\"][1][\"collation\"].\" \".\$m[\"mariadb\"][\"databases\"][3][\"character_set\"].\" \".\$m[\"mariadb\"][\"databases\"][2][\"character_set\"]')\" = 'MyISAM latin1_swedish_ci latin1 utf8mb3' ]"
    check "live: inconsistent_snapshot for asterisk and meetme, non_utf8mb4 for asterisk, endpointconfig, meetme" "[ \"\$(warns '$OUT' | grep -c '^inconsistent_snapshot')\" = 2 ] && warns '$OUT' | grep -qF \"inconsistent_snapshot|'mariadb-meetme'|non-transactional tables dumped without a lock: booking (MyISAM)\" && [ \"\$(warns '$OUT' | grep '^non_utf8mb4' | cut -d'|' -f2 | paste -sd' ')\" = \"'mariadb-asterisk' 'mariadb-endpointconfig' 'mariadb-meetme'\" ]"
    check "live: the dump creates the database and loads back with the same rows" "grep -q 'CREATE DATABASE .*\`asterisk\`' '$OUT/mariadb/asterisk.sql' && sed 's/\`asteriskcdrdb\`/\`reload_cdr\`/g' '$OUT/mariadb/asteriskcdrdb.sql' | '$CLI' --no-defaults -S '$SOCK' -uroot -p'$PW' && [ \"\$('$CLI' --no-defaults -S '$SOCK' -uroot -p'$PW' -N -e 'select count(*) from reload_cdr.cdr')\" = 4 ]"
    check "live: server values recorded" "[ -n \"\$(mf '$OUT' '\$m[\"mariadb\"][\"character_set_server\"]')\" ] && mf '$OUT' '\$m[\"versions\"][\"mariadb\"]' | grep -q MariaDB"
    check "live: no credentials file in the export" "! grep -rqF -- '$PW' '$OUT'"
    export PATH=$bin:$BASEPATH; unset TLANIA_EXPORT_DB_SOCKET
    kill "$LIVE_PID" 2> /dev/null; wait "$LIVE_PID" 2> /dev/null; LIVE_PID=""
else
    echo "SKIP: mariadbd/mariadb-install-db not installed (live MariaDB section)"
fi
exit $fail
