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
 * Paridad de contraste de los temas tania y tania2 con tania3 (ronda 3 de QA, tema claro y oscuro).
 *  TEM-001  los botones .is-light/.is-info.is-light usaban --tl-lilac-light (casi blanco) sobre --tl-surface-raised
 *           en el tema claro; deben usar --tl-link.
 *  TEM-003  el fondo de <pre> era --tl-obsidian (oscuro en ambos temas); debe ser --tl-sidebar.
 *  TEM-004  el texto sobre --tl-warning en el tema claro (--tl-on-warning) debe medir al menos 4.5:1.
 *  PBX-001  las filas pares de .alt_table deben recibir el rayado del tema, como las de .table.is-striped.
 *
 * Uso: php tests/theme_parity_contrast_test.php   (estado de salida 1 ante cualquier FAIL)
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

function decl_of($rules, $selector_part, $prop)
{
    $v = NULL;
    foreach ($rules as $r) {
        if (strpos($r[0], $selector_part) === FALSE) continue;
        if (preg_match('/(?:^|;)\s*'.$prop.'\s*:\s*([^;!]+)/', $r[1], $m)) $v = trim($m[1]);
    }
    return $v;
}

foreach (array('tania', 'tania2', 'tania3') as $theme) {
    $pbx = css_rules("$root/$theme/css/tania-pbx.css");
    $main = css_rules("$root/$theme/css/tania.css");
    $dark = tokens("$root/$theme/css/tania-tokens.css", ':root');
    $light = array_merge($dark, tokens("$root/$theme/css/tania-tokens.css", '[data-tlania-theme="light"]'));

    // TEM-001
    $fg = decl_of($pbx, '.button.is-info.is-light', 'color');
    check($fg === 'var(--tl-link)', "$theme TEM-001: .is-light buttons use var(--tl-link) (got ".var_export($fg, TRUE).')');
    $bg = resolve(decl_of($pbx, '.button.is-info.is-light', 'background') ?? '', $light);
    $ratio = contrast(resolve($fg ?? '', $light), $bg);
    check($ratio >= 4.5, sprintf('%s light TEM-001: is-light button text on %s is %.1f:1 (>= 4.5)', $theme, $bg, $ratio));

    // TEM-003
    $bg = decl_of($main, 'body.page-body .main-content pre', 'background');
    check($bg === 'var(--tl-sidebar)', "$theme TEM-003: <pre> background is var(--tl-sidebar) (got ".var_export($bg, TRUE).')');
    foreach (array('dark' => $dark, 'light' => $light) as $mode => $vars) {
        $ratio = contrast(resolve(decl_of($main, 'body.page-body .main-content pre', 'color') ?? '', $vars), resolve($bg ?? '', $vars));
        check($ratio >= 4.5, sprintf('%s %s TEM-003: <pre> text is %.1f:1 (>= 4.5)', $theme, $mode, $ratio));
    }

    // TEM-004
    foreach (array('dark' => $dark, 'light' => $light) as $mode => $vars) {
        $ratio = contrast(resolve('var(--tl-on-warning)', $vars), resolve('var(--tl-warning)', $vars));
        check($ratio >= 4.5, sprintf('%s %s TEM-004: text on --tl-warning is %.1f:1 (>= 4.5)', $theme, $mode, $ratio));
    }

    // PBX-001
    $n = 0;
    foreach ($pbx as $r) if (strpos($r[0], '.alt_table') !== FALSE && strpos($r[0], 'nth-child(even)') !== FALSE) $n++;
    check($n >= 2, "$theme PBX-001: dark and light stripe rules include .alt_table ($n found, >= 2)");
}

echo $fails ? "\n$fails check(s) failed\n" : "\nall checks passed\n";
exit($fails ? 1 : 0);
