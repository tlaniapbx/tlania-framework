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
/* Ayudantes del tema "tania" de TLANIA: JS puro, sin dependencias. */
(function () {
  'use strict';

  var KEY = 'tlania-theme';
  var root = document.documentElement;

  function store(value) {
    try { localStorage.setItem(KEY, value); } catch (e) { /* almacenamiento bloqueado: se conserva solo en memoria */ }
  }

  function toggleTheme() {
    var next = root.getAttribute('data-tlania-theme') === 'light' ? 'dark' : 'light';
    root.setAttribute('data-tlania-theme', next);
    store(next);
    forEachPbxFrame(function (doc) { doc.documentElement.setAttribute('data-tlania-theme', next); });
  }

  /* ---------- apariencia del iframe de TlaniaPBX (/admin/): inyecta el CSS de tania, nunca modifica archivos de TlaniaPBX ---------- */
  function themeBase() {
    var input = document.getElementById('tlania_theme_name');
    var name = input && /^\w+$/.test(input.value) ? input.value : 'tania';
    return new URL('themes/' + name + '/css/', window.location.href).href;
  }

  function pbxDoc(frame) {
    try {
      var doc = frame.contentDocument;                       // lanza una excepción o devuelve null si es de otro origen
      if (!doc || !doc.documentElement) { return null; }
      return /(^|\/)admin(\/|$)/.test(frame.contentWindow.location.pathname) ? doc : null;   // funciona con cualquier ruta de instalación
    } catch (e) { return null; }
  }

  function forEachPbxFrame(fn) {
    Array.prototype.forEach.call(document.querySelectorAll('iframe'), function (f) {
      var doc = pbxDoc(f); if (doc) { fn(doc, f); }
    });
  }

  function skinFrame(frame) {
    var doc = pbxDoc(frame);
    if (!doc) { frame.style.opacity = ''; return; }
    doc.documentElement.setAttribute('data-tlania-theme', root.getAttribute('data-tlania-theme') || 'dark');
    if (!doc.getElementById('tania-pbx-css')) {
      var base = themeBase(), head = doc.head || doc.documentElement;
      ['tania-fonts.css', 'tania-tokens.css', 'tania-pbx.css'].forEach(function (file, i) {
        var link = doc.createElement('link');
        link.rel = 'stylesheet'; link.href = base + file;
        if (i === 2) { link.id = 'tania-pbx-css'; }
        head.appendChild(link);
      });
    }
    frame.style.opacity = '1';
    // oculta el marco mientras navega a otra página, para evitar un destello blanco antes de la siguiente inyección
    try {
      frame.contentWindow.addEventListener('pagehide', function () {
        frame.style.opacity = '0';
        // red de seguridad: las descargas y las navegaciones abortadas no disparan el evento load
        setTimeout(function () { frame.style.opacity = '1'; }, 4000);
      });
    } catch (e) { /* otro origen: se ignora */ }
  }

  function watchFrames() {
    Array.prototype.forEach.call(document.querySelectorAll('iframe'), function (frame) {
      if (frame.getAttribute('data-tl-skin')) { return; }
      frame.setAttribute('data-tl-skin', '1');
      frame.style.transition = 'opacity 160ms ease';
      frame.style.background = 'var(--tl-canvas)';
      frame.addEventListener('load', function () { skinFrame(frame); });
      skinFrame(frame);                                       // caso de carga previa (en caché)
    });
  }

  function onReady(fn) {
    if (document.readyState !== 'loading') { fn(); } else { document.addEventListener('DOMContentLoaded', fn); }
  }

  onReady(function () {
    watchFrames();

    // Conmutador claro/oscuro (cualquier elemento con .tl-theme-toggle)
    Array.prototype.forEach.call(document.querySelectorAll('.tl-theme-toggle'), function (btn) {
      btn.addEventListener('click', function (e) { e.preventDefault(); toggleTheme(); });
    });

    // Mostrar la contraseña en el inicio de sesión
    Array.prototype.forEach.call(document.querySelectorAll('.tl-reveal'), function (btn) {
      btn.addEventListener('click', function () {
        var input = btn.parentNode.querySelector('input');
        if (!input) { return; }
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.setAttribute('aria-pressed', show ? 'true' : 'false');
        input.focus();
      });
    });

    // Ctrl/Cmd+K enfoca la búsqueda real de módulos de Tlania (si existe)
    document.addEventListener('keydown', function (e) {
      if ((e.ctrlKey || e.metaKey) && (e.key === 'k' || e.key === 'K')) {
        var search = document.getElementById('search_module_tlania');
        if (search) {
          e.preventDefault();
          if (document.querySelector('.page-container.sidebar-collapsed')) {
            var collapse = document.querySelector('.sidebar-collapse-icon');
            if (collapse) { collapse.click(); }
          }
          search.focus();
          search.select();
        }
      }
    });
  });
})();
