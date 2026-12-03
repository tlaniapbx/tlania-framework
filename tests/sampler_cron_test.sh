#!/usr/bin/env bash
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
# shellcheck disable=SC2016  # check() evalúa más tarde el texto de su condición, en eval
# El muestreador del tablero (/etc/cron.d/tlania -> /usr/share/tlania/sampler.php, cada cinco
# minutos) se ejecuta como asterisk, el dueño de /var/www/db, y solo después de que la pasada de módulos registró
# el framework (/var/lib/tlania/modules/tlania-framework.version). El propio sampler.php abre
# solo settings.db y samples.db existentes y no vacíos: abrir una base de datos sqlite inexistente
# crea un archivo vacío, y el muestreador (entonces como root) lo hacía antes de la primera pasada de módulos de una
# primera instalación.
# Los casos del muestreador ejecutan una copia de sampler.php y del default.conf.php del framework con
# /var/www/db y /var/www/html reemplazados por un árbol temporal (libs y themes sin cambios).
set -uo pipefail
here=$(cd "$(dirname "$0")" && pwd)
top=$here/..
pass=0; fail=0
ok()  { pass=$((pass+1)); echo "PASS $*"; }
bad() { fail=$((fail+1)); echo "FAIL $*"; }
check() { if eval "$2"; then ok "$1"; else bad "$1"; fi; }
finish() { echo "pass=$pass fail=$fail"; [ "$fail" = 0 ]; exit $?; }

cron=$top/additionals/etc/cron.d/tlania.cron
src=$top/additionals/usr/share/tlania/sampler.php
command -v php >/dev/null || { bad "php available"; finish; }
T=$(mktemp -d); trap 'rm -rf "$T"' EXIT

# --- la entrada de cron ---------------------------------------------------------------------
line=$(grep -v '^[[:space:]]*#' "$cron" | grep -v '^[[:space:]]*$')
check "the cron file holds one entry" '[ "$(printf "%s\n" "$line" | wc -l)" = 1 ]'
read -r _m _h _dom _mon _dow user cmd <<< "$line"
check "the sampler runs every five minutes" '[ "$_m $_h $_dom $_mon $_dow" = "*/5 * * * *" ]'
check "the sampler runs as asterisk (user field), never as root" '[ "$user" = asterisk ]'
check "guard: only once the module pass recorded the framework" \
    '[[ "$cmd" == "test -f /var/lib/tlania/modules/tlania-framework.version && "* ]]'
check "guard: only while sampler.php is installed, then php runs it" \
    '[[ "$cmd" == *"&& test -f /usr/share/tlania/sampler.php && /usr/bin/php -q /usr/share/tlania/sampler.php" ]]'

# --- el comando de cron tal como lo ejecuta un shell ----------------------------------------------
# la guarda se evalúa con las rutas reales reescritas hacia el árbol temporal
mkdir -p "$T/g/bin"
printf '#!/bin/sh\necho ran > "%s/g/ran"\n' "$T" > "$T/g/bin/php"; chmod +x "$T/g/bin/php"
gcmd=$(printf '%s' "$cmd" | sed -e "s|/var/lib/tlania|$T/g/state|g" -e "s|/usr/share/tlania|$T/g/share|g" \
    -e "s|/usr/bin/php|$T/g/bin/php|g")
mkdir -p "$T/g/share"; : > "$T/g/share/sampler.php"
sh -c "$gcmd" 2>/dev/null
check "no framework record: the cron command does not start php" '[ ! -e "$T/g/ran" ]'
mkdir -p "$T/g/state/modules"; echo 5.0.0.52 > "$T/g/state/modules/tlania-framework.version"
sh -c "$gcmd" 2>/dev/null
check "framework recorded: the cron command starts php" '[ -e "$T/g/ran" ]'

# --- sampler.php abre solo bases de datos existentes ---------------------------------------------
# Una copia del árbol web del framework cuyo configs/default.conf.php apunta a la carpeta de bases de datos
# de cada caso (libs y themes son los del propio repositorio, sin cambios).
check "sampler.php names /var/www/db and /var/www/html (the copy below rewrites them)" \
    'grep -q "/var/www/db" "$src" && grep -q "/var/www/html/" "$src"'
html=$top/framework/html
n=0
sampler() { # $1: directorio de bases de datos, $2: carpeta -> ejecuta copias reescritas, salida en $T/out.N, código de salida en $T/rc.N
    n=$((n+1)); local w=$T/html.$n
    mkdir -p "$w/configs"; ln -s "$html/libs" "$w/libs"; ln -s "$html/themes" "$w/themes"
    sed "s|/var/www/db|$1|g" "$html/configs/default.conf.php" > "$w/configs/default.conf.php"
    sed -e "s|/var/www/db|$1|g" -e "s|/var/www/html/|$w/|g" "$src" > "$T/sampler.$n.php"
    php -d display_errors=stderr -q "$T/sampler.$n.php" > "$T/out.$n" 2>&1; echo $? > "$T/rc.$n"
}
quiet() { [ "$(cat "$T/rc.$n")" = 0 ] && [ ! -s "$T/out.$n" ]; }
listing() { (cd "$1" && find . -mindepth 1 -printf '%p %s\n' | sort); }
mkdb() { # archivo carpeta-de-esquema
    php -r '$d = new PDO("sqlite:".$argv[1]); $d->exec(file_get_contents($argv[2]));' \
        "$1" "$top/framework/setup/db/install/$2/1_schema.sql"
}
out() { head -c 300 "$T/out.$n" 2>/dev/null; }

d=$T/db1; mkdir "$d"
sampler "$d"
check "empty /var/www/db: the sampler exits 0 quietly ($(out))" quiet
check "empty /var/www/db: the sampler creates no file ($(listing "$d" | xargs))" '[ -z "$(listing "$d")" ]'

d=$T/db2; mkdir "$d"; : > "$d/settings.db"; : > "$d/samples.db"
before=$(listing "$d")
sampler "$d"
check "empty (0-byte) settings.db and samples.db: the sampler exits 0 quietly ($(out))" quiet
check "empty settings.db and samples.db: left as they are, nothing created" '[ "$(listing "$d")" = "$before" ]'

d=$T/db3; mkdir "$d"; mkdb "$d/settings.db" settings
before=$(listing "$d")
sampler "$d"
check "settings.db present, samples.db missing: the sampler exits 0 quietly ($(out))" quiet
check "settings.db present, samples.db missing: samples.db is not created" '[ "$(listing "$d")" = "$before" ]'

d=$T/db4; mkdir "$d"; mkdb "$d/samples.db" samples
before=$(listing "$d")
sampler "$d"
check "samples.db present, settings.db missing: the sampler exits 0 quietly ($(out))" quiet
check "samples.db present, settings.db missing: settings.db is not created" '[ "$(listing "$d")" = "$before" ]'

sampler "$T/no-such-dir"
check "missing /var/www/db: the sampler exits 0 quietly, creates nothing ($(out))" 'quiet && [ ! -e "$T/no-such-dir" ]'

# ambas bases de datos presentes: una muestra por línea (1..9), como usuario sin privilegios (la CI ejecuta esta
# prueba como usuario normal, igual que el cron la ejecuta como asterisk)
d=$T/db5; mkdir "$d"; mkdb "$d/settings.db" settings; mkdb "$d/samples.db" samples
rows() { php -r '$d = new PDO("sqlite:".$argv[1]); echo $d->query("SELECT COUNT(DISTINCT id_line) FROM samples")->fetchColumn();' "$1"; }
sampler "$d"
check "both databases present: the sampler exits 0 ($(out))" '[ "$(cat "$T/rc.$n")" = 0 ]'
check "both databases present: one sample for each of the nine lines" '[ "$(rows "$d/samples.db")" = 9 ]'
check "both databases present: no other database file created" \
    '[ "$(listing "$d" | cut -d" " -f1 | xargs)" = "./samples.db ./settings.db" ]'
finish
