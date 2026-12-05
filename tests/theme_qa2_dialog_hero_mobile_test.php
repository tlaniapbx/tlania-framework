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
 * Temas tania, tania2 y tania3: fallas de la segunda ronda de QA (qa-dec04c).
 *  NUEVA-8       tema claro: «con identidad» del titular de inicio (.tl-hero__title em, tania-nav.css de tania3) era
 *                turquesa #12b8b0 sobre crema #f7f3e9 (2.2:1).
 *  REGRESIÓN-3   tema oscuro: las etiquetas de los diálogos (<tr class="letra12"> de «Nueva Regla» del cortafuegos y de
 *                «Nuevo Evento» de la Agenda) heredaban #666666 de styles.css sobre la superficie del diálogo (2.6:1); los
 *                campos del diálogo de jQuery UI quedaban blancos.
 *  REGRESIÓN-4   a 390 px el panel derecho de TlaniaPBX (.rnav, fijo) tapaba el formulario y el contenido de 19 páginas
 *                era más ancho que el marco; tania-pbx.css (que tania.js inyecta en el marco) necesita reglas angostas.
 * El contraste se calcula (WCAG 2.x) con los colores declarados y los tokens de tania-tokens.css de cada modo: >= 4.5:1.
 * Lo que ya funcionaba en escritorio no cambia: .letra12 de styles.css, el turquesa del titular en el tema oscuro y la
 * regla general de .rnav (fuera de la consulta de medios).
 *
 * Uso: php tests/theme_qa2_dialog_hero_mobile_test.php   (estado de salida 1 ante cualquier FAIL)
 */
$root = dirname(__DIR__).'/framework/html/themes';
$fails = 0;
function check($ok, $msg) { global $fails; echo ($ok ? 'PASS: ' : 'FAIL: ').$msg."\n"; if (!$ok) $fails++; }

/* Reglas de primer nivel de una hoja: lista de array(selector, declaraciones, media); media = '' fuera de @media */
function css_rules($file)
{
    $css = preg_replace('#/\*.*?\*/#s', '', (string)file_get_contents($file));
    $rules = array();
    $len = strlen($css); $i = 0; $media = ''; $depth = 0; $buf = '';
    while ($i < $len) {
        $c = $css[$i];
        if ($c === '{') {
            $head = trim(preg_replace('/\s+/', ' ', $buf)); $buf = '';
            if ($head !== '' && $head[0] === '@') {            // @media / @supports: sus reglas llevan la condición
                $close = $i; $lvl = 0;
                for ($j = $i; $j < $len; $j++) {
                    if ($css[$j] === '{') $lvl++;
                    if ($css[$j] === '}' && --$lvl === 0) { $close = $j; break; }
                }
                foreach (css_rules_string(substr($css, $i + 1, $close - $i - 1)) as $r) $rules[] = array($r[0], $r[1], $head);
                $i = $close + 1; continue;
            }
            $end = strpos($css, '}', $i);
            $rules[] = array($head, substr($css, $i + 1, $end - $i - 1), '');
            $i = $end + 1; continue;
        }
        $buf .= $c; $i++;
    }
    return $rules;
}
function css_rules_string($css)
{
    preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $m, PREG_SET_ORDER);
    $rules = array();
    foreach ($m as $r) $rules[] = array(trim(preg_replace('/\s+/', ' ', $r[1])), $r[2]);
    return $rules;
}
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
    $value = trim(str_replace('!important', '', (string)$value));
    for ($i = 0; $i < 5 && preg_match('/^var\((--tl-[\w-]+)\)$/', $value, $m); $i++)
        $value = isset($vars[$m[1]]) ? trim($vars[$m[1]]) : '';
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
/* Valor de $prop de la última regla (fuera de @media) cuyo selector, en alguno de sus elementos de lista, cumple $match */
function decl($rules, $match, $prop)
{
    $val = NULL;
    foreach ($rules as $r) {
        if ($r[2] !== '') continue;
        $hit = FALSE;
        foreach (array_map('trim', explode(',', $r[0])) as $s) if ($match($s)) $hit = TRUE;
        if ($hit && preg_match('/(?:^|;)\s*'.preg_quote($prop, '/').'\s*:\s*([^;]+)/', $r[1], $m)) $val = trim($m[1]);
    }
    return $val;
}
function modes($theme)
{
    global $root;
    $dark = tokens("$root/$theme/css/tania-tokens.css", ':root');
    return array('dark' => $dark, 'light' => array_merge($dark, tokens("$root/$theme/css/tania-tokens.css", '[data-tlania-theme="light"]')));
}

// ---------------------------------------------------------------- NUEVA-8 (solo tania3 tiene el titular de inicio)
$nav = css_rules("$root/tania3/css/tania-nav.css");
$m = modes('tania3');
$isLight = function ($s) { return preg_match('/^(html)?\[data-tlania-theme="light"\]/', $s) && strpos($s, '.tl-hero__title em') !== FALSE; };
$c = decl($nav, $isLight, 'color');
foreach (array('--tl-canvas' => resolve('var(--tl-canvas)', $m['light']), 'wallpaper stop' => '#efe9da', 'wallpaper top' => '#fffbf3') as $what => $bg) {
    $fg = resolve($c, $m['light']);
    $ratio = contrast($fg, $bg);
    check($ratio >= 4.5, sprintf('tania3 light: hero «con identidad» %s on %s %s is %.1f:1 (>= 4.5)', $fg ?: '(none)', $what, $bg, $ratio));
}
$base = decl($nav, function ($s) { return $s === '.tl-hero__title em'; }, 'color');
check($base === 'var(--tl-turquoise)', 'tania3 dark: hero «con identidad» keeps var(--tl-turquoise) (desktop dark unchanged)');

// ---------------------------------------------------------------- REGRESIÓN-3
foreach (array('tania', 'tania2', 'tania3') as $theme) {
    $rules = css_rules("$root/$theme/css/tania.css");
    $m = modes($theme);
    // jQuery UI (Agenda «Nuevo Evento»): .ui-widget-content da la superficie; en tania3 también .modal-content (cortafuegos)
    $dialogs = array('.ui-dialog' => 'var(--tl-surface)');
    if ($theme === 'tania3') $dialogs['.modal-content'] = 'var(--tl-surface)';
    foreach ($dialogs as $dlg => $surface) {
        $c = decl($rules, function ($s) use ($dlg) { return strpos($s, $dlg) !== FALSE && strpos($s, '.letra12') !== FALSE; }, 'color');
        foreach ($m as $mode => $vars) {
            $fg = resolve($c, $vars); $bg = resolve($surface, $vars);
            $ratio = contrast($fg, $bg);
            check($ratio >= 4.5, sprintf('%s %s: %s .letra12 label %s on %s is %.1f:1 (>= 4.5)', $theme, $mode, $dlg, $fg ?: '(none)', $bg, $ratio));
        }
    }
    // campos de texto del diálogo de jQuery UI con los colores del tema
    $field = function ($s) { return strpos($s, '.ui-dialog') !== FALSE && strpos($s, 'input[type=text]') !== FALSE; };
    $bgv = decl($rules, $field, 'background'); $fgv = decl($rules, $field, 'color');
    foreach ($m as $mode => $vars) {
        $fg = resolve($fgv, $vars); $bg = resolve($bgv, $vars);
        $ratio = contrast($fg, $bg);
        check($ratio >= 4.5 && !($mode === 'dark' && strcasecmp($bg, '#ffffff') === 0),
            sprintf('%s %s: .ui-dialog text field %s on %s is %.1f:1 (>= 4.5, themed)', $theme, $mode, $fg ?: '(none)', $bg ?: '(none)', $ratio));
    }
    // escritorio sin cambios: .letra12 de styles.css sigue en #666666
    $st = css_rules("$root/$theme/styles.css");
    check(decl($st, function ($s) { return $s === '.letra12'; }, 'color') === '#666666', "$theme: styles.css keeps .letra12 { color: #666666 } (pages outside dialogs unchanged)");
}

// ---------------------------------------------------------------- REGRESIÓN-4 (tania-pbx.css, inyectada en el marco de TlaniaPBX)
foreach (array('tania', 'tania2', 'tania3') as $theme) {
    $rules = css_rules("$root/$theme/css/tania-pbx.css");
    $narrow = array_values(array_filter($rules, function ($r) {
        return preg_match('/^@media.*max-width:\s*768px/', $r[2]);
    }));
    $in = function ($needle, $declRe) use ($narrow) {
        foreach ($narrow as $r) {
            foreach (array_map('trim', explode(',', $r[0])) as $s)
                if (strpos($s, $needle) !== FALSE && preg_match($declRe, $r[1])) return TRUE;
        }
        return FALSE;
    };
    check($in('.rnav', '/position\s*:\s*static\s*!important/'), "$theme: at <= 768 px the right panel (.rnav) is in the page flow (position: static), not over the form");
    check($in('.rnav', '/width\s*:\s*auto\s*!important/'), "$theme: at <= 768 px the right panel takes the frame width");
    check($in('#collapsemenuicon', '/display\s*:\s*none\s*!important/'), "$theme: at <= 768 px the panel toggle (#collapsemenuicon) is hidden");
    check($in('.content', '/max-width\s*:\s*100%\s*!important/') && $in('.content', '/min-width\s*:\s*0\s*!important/'), "$theme: at <= 768 px .content fits the frame (max-width 100%, min-width 0)");
    check($in('input', '/max-width\s*:\s*100%\s*!important/') && $in('textarea', '/max-width\s*:\s*100%/'), "$theme: at <= 768 px fields do not exceed the frame");
    check($in('table', '/overflow-x\s*:\s*auto/') && $in('table', '/display\s*:\s*block/'), "$theme: at <= 768 px wide tables scroll inside themselves");
    // escritorio sin cambios: la regla general de .rnav no fija posición ni ancho
    $gen = decl($rules, function ($s) { return $s === 'html[data-tlania-theme] .rnav'; }, 'background');
    $pos = decl($rules, function ($s) { return $s === 'html[data-tlania-theme] .rnav'; }, 'position');
    check($gen === 'var(--tl-glass) !important' && $pos === NULL, "$theme: outside the media query .rnav keeps only its look (desktop layout unchanged)");
}

// NUEVA-6 / NUEVA-9 (QA2): el botón de confirmación (DAHDi «Habilitar») y el editor CodeMirror (ttsadmin) se leen en ambos modos
foreach (array('tania', 'tania2', 'tania3') as $theme) {
    $rules = css_rules("$root/$theme/css/tania-pbx.css");
    foreach (modes($theme) as $mode => $vars) {
        $sel = function ($want) { return function ($s) use ($want) { return $s === $want; }; };
        $fg = resolve(decl($rules, $sel('html[data-tlania-theme] .swal2-confirm'), 'color'), $vars);
        $bg = resolve(decl($rules, $sel('html[data-tlania-theme] .swal2-confirm'), 'background'), $vars);
        $ok = $fg !== '' && $bg !== '' && contrast($fg, $bg) >= 4.5;
        check($ok, "$theme/$mode: .swal2-confirm text vs background >= 4.5:1 (" . ($ok ? round(contrast($fg, $bg), 1) : "$fg on $bg") . ")");
        $fg = resolve(decl($rules, $sel('html[data-tlania-theme] .CodeMirror'), 'color'), $vars);
        $bg = resolve(decl($rules, $sel('html[data-tlania-theme] .CodeMirror'), 'background'), $vars);
        $ok = $fg !== '' && $bg !== '' && contrast($fg, $bg) >= 4.5;
        check($ok, "$theme/$mode: .CodeMirror text vs background >= 4.5:1 (" . ($ok ? round(contrast($fg, $bg), 1) : "$fg on $bg") . ")");
    }
}

echo $fails ? "\n$fails check(s) failed\n" : "\nall checks passed\n";
exit($fails ? 1 : 0);
