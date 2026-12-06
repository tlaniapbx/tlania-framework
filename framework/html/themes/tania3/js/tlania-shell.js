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
 * Comportamiento del shell de Tlania (código propio, parte de tlania-framework, con la misma licencia que el repositorio).
 * JavaScript simple más el jQuery que el framework ya carga (solo para $.get).
 *   - menú lateral: marca las entradas con submenú ("has-sub"), abre y cierra los submenús con una
 *     transición de max-height en CSS y mantiene abierta una sola entrada de primer nivel a la vez;
 *   - ícono para contraer el menú lateral (.sidebar-collapse-icon) y botón del menú móvil (.sidebar-mobile-menu a);
 *   - window.toggle_sidebar_menu() y window.readNoti(), que llaman las plantillas _menu.tpl;
 *   - tooltips y popovers de Bootstrap declarados con data-toggle en el marcado de la página.
 * Es el mismo archivo en todos los temas. Estilos: css/tlania-shell.css.
 */
(function () {
  'use strict';

  var SPEED = 180;  // ms, keep in sync with --ts-speed in tlania-shell.css
  var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  function container() { return document.querySelector('.page-container'); }
  function childList(li) {
    for (var i = 0; i < li.children.length; i++) { if (li.children[i].tagName === 'UL') { return li.children[i]; } }
    return null;
  }
  function isCollapsed() { var c = container(); return !!(c && c.classList.contains('sidebar-collapsed')); }

  function openSub(li) {
    var ul = childList(li);
    li.classList.add('opened');
    if (!ul || reduceMotion || isCollapsed()) { return; }
    ul.style.maxHeight = '0px';
    var h = ul.scrollHeight;                     // display:block now that the entry is opened
    requestAnimationFrame(function () { ul.style.maxHeight = h + 'px'; });
    setTimeout(function () { ul.style.maxHeight = ''; }, SPEED + 20);
  }

  function closeSub(li) {
    var ul = childList(li);
    if (!ul || reduceMotion || isCollapsed()) { li.classList.remove('opened'); return; }
    ul.style.maxHeight = ul.scrollHeight + 'px';
    requestAnimationFrame(function () { ul.style.maxHeight = '0px'; });
    setTimeout(function () { li.classList.remove('opened'); ul.style.maxHeight = ''; }, SPEED + 20);
  }

  function setupMenu(menu) {
    Array.prototype.forEach.call(menu.querySelectorAll('li'), function (li) {
      var ul = childList(li);
      if (ul && ul.children.length) { li.classList.add('has-sub'); }
    });
    // una entrada activa abre a todas las entradas de nivel superior que la contienen
    Array.prototype.forEach.call(menu.querySelectorAll('li.active'), function (li) {
      for (var p = li.parentNode; p && p !== menu; p = p.parentNode) {
        if (p.tagName === 'LI') { p.classList.add('active', 'opened'); }
      }
    });
    menu.addEventListener('click', function (e) {
      var a = e.target.closest('a');
      if (!a || !menu.contains(a)) { return; }
      var li = a.parentNode;
      if (!li.classList.contains('has-sub') || isCollapsed()) { return; }
      e.preventDefault();
      if (li.classList.contains('opened')) { closeSub(li); return; }
      // solo se mantiene abierta una entrada por nivel
      Array.prototype.forEach.call(li.parentNode.children, function (sib) {
        if (sib !== li && sib.classList.contains('opened')) { closeSub(sib); }
      });
      openSub(li);
    });
  }

  function toggleSidebar() {
    var c = container();
    if (c) { c.classList.toggle('sidebar-collapsed'); }
  }
  // Conserva su nombre histórico: las plantillas _menu.tpl la llaman cuando se abre el menú lateral de los paneles.
  window.toggle_sidebar_menu = function () { toggleSidebar(); };

  window.readNoti = function (id) {
    if (!window.jQuery) { return; }
    window.jQuery.get('index.php', { menu: '_tlaniautils', action: 'readNoti', rawmode: 'yes', id_noti: id }, function () {
      var bell = document.getElementById('notibell');
      if (bell) { bell.classList.remove('faa-shake', 'animated'); }
      var item = document.getElementById('notiitem' + id);
      if (item) { item.style.display = 'none'; }
    });
  };

  function onReady(fn) {
    if (document.readyState !== 'loading') { fn(); } else { document.addEventListener('DOMContentLoaded', fn); }
  }

  onReady(function () {
    var menu = document.getElementById('main-menu');
    if (menu) { setupMenu(menu); }

    Array.prototype.forEach.call(document.querySelectorAll('.sidebar-collapse-icon'), function (a) {
      a.addEventListener('click', function (e) { e.preventDefault(); toggleSidebar(); });
    });
    Array.prototype.forEach.call(document.querySelectorAll('.sidebar-mobile-menu a'), function (a) {
      a.addEventListener('click', function (e) {
        e.preventDefault();
        if (menu) { menu.classList.toggle('mobile-is-visible'); }
      });
    });

    // Tooltips y popovers de Bootstrap declarados en el marcado
    var $ = window.jQuery;
    if ($ && $.fn.tooltip) { $('[data-toggle="tooltip"]').tooltip(); }
    if ($ && $.fn.popover) { $('[data-toggle="popover"]').popover(); }

    // Diálogos de Bootstrap: .neo-module-content conserva una transformación y un contenedor de tamaño,
    // por lo que es el bloque contenedor de los descendientes con position:fixed y crea un contexto de
    // apilamiento. Un diálogo abierto dentro de él quedaba debajo del fondo que Bootstrap agrega a <body>
    // (se veía atenuado y todos los clics caían en ese fondo). Por eso el diálogo se mueve a <body>.
    if ($) {
      $(document).on('show.bs.modal', '.modal', function () {
        if (this.parentNode !== document.body) { $(this).appendTo(document.body); }
      });
    }
  });
})();
