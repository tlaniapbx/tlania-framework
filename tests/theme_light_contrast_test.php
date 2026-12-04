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
 * Tema claro de Tlania (tania, tania2, tania3): textos que el tema oscuro deja en blanco y que el claro
 * pinta sobre un fondo casi blanco.
 *  QA-003  los encabezados ordenables de Resumen por extensión (a.link_summary_off / a.link_summary_on,
 *          blancos y trigo en table.css) quedaban en 1.1:1 sobre la cabecera de tabla clara (--tl-surface-raised).
 *  QA-018  la etiqueta «On» de los interruptores (.onoff-switch-on, #fff) quedaba en 1.0:1 sobre la pista
 *          (--tl-sidebar, blanca o marfil en el tema claro).
 *  QA-023  los botones de jQuery UI 1.12+ (.ui-button: «Guardar», «Cancelar», casillas con aspecto de botón del
 *          diálogo «Crear Nuevo Evento» de la Agenda) ya no llevan .ui-state-default y conservaban el gris claro con
 *          texto azul de ui-lightness (#1c94c4 sobre #f6f6f6, 2.9:1) en los dos temas.
 * En el tema claro cada texto debe medir al menos 4.5:1 sobre su fondo; para QA-003 y QA-018 el tema oscuro no
 * cambia; los botones de jQuery UI usan los colores del tema en los dos.
 *
 * Uso: php tests/theme_light_contrast_test.php   (estado de salida 1 ante cualquier FAIL)
 */
$root = dirname(__DIR__).'/framework/html/themes';
$fails = 0;
function check($ok, $msg) { global $fails; echo ($ok ? 'PASS: ' : 'FAIL: ').$msg."\n"; if (!$ok) $fails++; }

/* Reglas de una hoja de estilo: lista de array(selector, declaraciones), sin comentarios */
function css_rules($file)
{
    $css = preg_replace('#/\*.*?\*/#s', '', (string)file_get_contents($file));
    preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $m, PREG_SET_ORDER);
    $rules = array();
    foreach ($m as $r) $rules[] = array(trim(preg_replace('/\s+/', ' ', $r[1])), $r[2]);
    return $rules;
}
/* Variables --tl-* del bloque cuyo selector es $sel en tania-tokens.css */
function tokens($file, $sel)
{
    $vars = array();
    foreach (css_rules($file) as $r) {
        if (!in_array($sel, array_map('trim', explode(',', $r[0])), TRUE)) continue;
        preg_match_all('/(--tl-[\w-]+)\s*:\s*([^;]+);/', $r[1], $m, PREG_SET_ORDER);
        foreach ($m as $v) $vars[$v[1]] = trim($v[2]);
    }
    return $vars;
}
function resolve($value, $vars)
{
    for ($i = 0; $i < 5 && preg_match('/^var\((--tl-[\w-]+)\)$/', $value, $m); $i++)
        $value = isset($vars[$m[1]]) ? $vars[$m[1]] : '';
    return $value;
}
function luminance($hex)
{
    $hex = ltrim($hex, '#');
    if (strlen($hex) == 3) $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
    $l = array();
    foreach (str_split($hex, 2) as $c) {
        $c = hexdec($c) / 255;
        $l[] = ($c <= 0.03928) ? $c / 12.92 : pow(($c + 0.055) / 1.055, 2.4);
    }
    return 0.2126 * $l[0] + 0.7152 * $l[1] + 0.0722 * $l[2];
}
function contrast($a, $b)
{
    if (!preg_match('/^#[0-9a-f]{3}([0-9a-f]{3})?$/i', $a) || !preg_match('/^#[0-9a-f]{3}([0-9a-f]{3})?$/i', $b)) return 0;
    $la = luminance($a); $lb = luminance($b);
    return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
}
/* Color del último selector del tema claro que nombra $needle (el que gana en la cascada) */
function light_color($rules, $needle)
{
    $color = NULL;
    foreach ($rules as $r) {
        if (strpos($r[0], 'html[data-tlania-theme="light"]') !== 0 || strpos($r[0], $needle) === FALSE) continue;
        if (preg_match('/(?:^|;)\s*color\s*:\s*([^;!]+)/', $r[1], $m)) $color = trim($m[1]);
    }
    return $color;
}

foreach (array('tania', 'tania2', 'tania3') as $theme) {
    $rules = css_rules("$root/$theme/css/tania.css");
    $root_vars = tokens("$root/$theme/css/tania-tokens.css", ':root');
    $light = array_merge($root_vars, tokens("$root/$theme/css/tania-tokens.css", '[data-tlania-theme="light"]'));
    $th_bg = resolve('var(--tl-surface-raised)', $light);
    $track_bg = resolve('var(--tl-sidebar)', $light);

    // QA-003
    foreach (array('a.link_summary_off', 'a.link_summary_on') as $sel) {
        $c = light_color($rules, $sel);
        $hex = is_null($c) ? '' : resolve($c, $light);
        $ratio = contrast($hex, $th_bg);
        check($ratio >= 4.5, sprintf('%s light: %s on the table header %s is %.1f:1 (>= 4.5)', $theme, $sel, $th_bg, $ratio));
    }
    // QA-018
    $c = light_color($rules, '.onoff-switch-on');
    $hex = is_null($c) ? '' : resolve($c, $light);
    $ratio = contrast($hex, $track_bg);
    check($ratio >= 4.5, sprintf('%s light: switch "On" label on the track %s is %.1f:1 (>= 4.5)', $theme, $track_bg, $ratio));

    // Tema oscuro sin cambios: las reglas generales siguen iguales y ninguna regla fuera del tema claro las toca
    $generic = array_filter($rules, function ($r) { return strpos($r[0], 'html[data-tlania-theme="light"]') !== 0; });
    $names = implode("\n", array_map(function ($r) { return $r[0]; }, $generic));
    check(strpos($names, 'link_summary') === FALSE, "$theme dark: tania.css does not restyle the summary links outside the light theme");
    $on = array_values(array_filter($generic, function ($r) { return $r[0] === 'body.page-body .main-content .onoff-switch-on'; }));
    check(count($on) == 1 && preg_match('/color:\s*#fff !important/', $on[0][1]), "$theme dark: the switch \"On\" label stays white");
    $table = (string)file_get_contents("$root/$theme/table.css");
    check(preg_match('/a\.link_summary_off\s*\{[^}]*color:#FFFFFF;/', $table) && preg_match('/a\.link_summary_on\s*\{[^}]*color:#F5DEB3;/', $table),
        "$theme dark: table.css keeps the summary link colors");
}

// QA-023: .ui-button con los colores del tema (reposo, encima/foco), legible en los dos temas
foreach (array('tania', 'tania2', 'tania3') as $theme) {
    $rules = css_rules("$root/$theme/css/tania.css");
    $dark = tokens("$root/$theme/css/tania-tokens.css", ':root');
    $light = array_merge($dark, tokens("$root/$theme/css/tania-tokens.css", '[data-tlania-theme="light"]'));
    foreach (array('body.page-body .ui-button' => 'rest', 'body.page-body .ui-button:hover' => 'hover') as $sel => $state) {
        $decl = NULL;
        foreach ($rules as $r) {
            if (in_array($sel, array_map('trim', explode(',', $r[0])), TRUE)) $decl = $r[1];
        }
        check(!is_null($decl), "$theme: a rule styles \"$sel\"");
        if (is_null($decl)) continue;
        preg_match('/(?:^|;)\s*background\s*:\s*([^;!]+)/', $decl, $bg);
        preg_match('/(?:^|;)\s*color\s*:\s*([^;!]+)/', $decl, $fg);
        foreach (array('dark' => $dark, 'light' => $light) as $mode => $vars) {
            $b = resolve(trim($bg[1] ?? ''), $vars); $f = resolve(trim($fg[1] ?? ''), $vars);
            $ratio = contrast($f, $b);
            check($ratio >= 4.5, sprintf('%s %s: jQuery UI button (%s) text %s on %s is %.1f:1 (>= 4.5)', $theme, $mode, $state, $f, $b, $ratio));
        }
    }
}

echo $fails ? "\n$fails check(s) failed\n" : "\nall checks passed\n";
exit($fails ? 1 : 0);
