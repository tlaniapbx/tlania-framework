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
 * TLANIA "tania2": shell TLANIA OS. Construye el Dock, las carpetas (submenús) y el Launchpad a partir del
 * menú del framework (#main-menu, generado por _menu.tpl). El menú original permanece oculto en el DOM.
 * Teclado: Ctrl/Cmd+K abre la búsqueda del Launchpad, Escape cierra y las flechas se mueven por el Dock.
 */
(function () {
  'use strict';

  var M = window.TaniaMenu;
  if (!M) { return; }                               /* tania-menu.js debe cargarse primero */
  var BASE = M.base, iconFor = M.iconFor;
  function readMenu() { return M.read(); }

  function el(tag, cls, attrs) {
    var e = document.createElement(tag);
    if (cls) { e.className = cls; }
    if (attrs) { Object.keys(attrs).forEach(function (k) { e.setAttribute(k, attrs[k]); }); }
    return e;
  }
  function img(slug, cls) { return el('img', cls || '', { src: M.icon(slug), alt: '', width: '64', height: '64', loading: 'lazy', decoding: 'async' }); }

  /* ---------------------------------------------------------------- mosaicos */
  function appTile(node, parentIcon) {
    var li = el('li');
    var a = el('a', 'tl-app' + (node.active ? ' is-active' : ''), { href: node.href || '#' });
    if (node.target) { a.setAttribute('target', node.target); }
    if (node.active) { a.setAttribute('aria-current', 'page'); }
    var box = el('span', 'tl-app__icon', { 'aria-hidden': 'true' });
    box.appendChild(img(iconFor(node.id, node.name, parentIcon)));
    var name = el('span', 'tl-app__name'); name.textContent = node.name;
    a.appendChild(box); a.appendChild(name);
    li.appendChild(a);
    li.dataset.search = (node.name + ' ' + node.id).toLowerCase();
    return li;
  }
  function fillGrid(container, item) {
    var flat = el('ul', 'tl-grid');
    container.appendChild(flat);
    item.children.forEach(function (c) {
      if (c.children.length) {
        var h = el('p', 'tl-folder__group'); h.textContent = c.name; container.appendChild(h);
        var g = el('ul', 'tl-grid');
        g.appendChild(appTile(c, item.icon));
        c.children.forEach(function (t) { g.appendChild(appTile(t, iconFor(c.id, c.name, item.icon))); });
        container.appendChild(g);
      } else {
        flat.appendChild(appTile(c, item.icon));
      }
    });
    if (!flat.children.length) { container.removeChild(flat); }
  }

  /* ---------------------------------------------------------------- construcción */
  function build() {
    var menu = readMenu();
    if (!menu.length || document.querySelector('.tl-dock')) { return; }

    /* barra de menús: marca, nombre de la aplicación actual, spotlight, reloj y búsqueda de Tlania */
    var bar = document.querySelector('.tl-topbar');
    var current = menu.filter(function (m) { return m.active; })[0];
    if (bar) {
      var brand = el('div', 'tl-menubar__brand');
      var home = el('a', '', { href: 'index.php?menu=dashboard', 'aria-label': 'TLANIA - Inicio' });
      home.appendChild(el('img', 'tl-menubar__mark', { src: BASE + 'images/tania/tania-mark.webp', alt: '', width: '24', height: '24' }));
      home.appendChild(el('img', 'tl-menubar__word', { src: BASE + 'images/tania/tania-wordmark.webp', alt: 'TLANIA', width: '88', height: '22' }));
      brand.appendChild(home);
      if (current) {
        brand.appendChild(el('span', 'tl-menubar__sep', { 'aria-hidden': 'true' }));
        var app = el('span', 'tl-menubar__app'); app.textContent = current.name; brand.appendChild(app);
      }
      bar.insertBefore(brand, bar.firstChild);
      var search = document.getElementById('search');
      if (search) { bar.insertBefore(search, brand.nextSibling); }
      var spot = el('button', 'tl-spotlight', { type: 'button', 'aria-haspopup': 'dialog', title: 'Launchpad (Ctrl+K)' });
      spot.innerHTML = '<i class="fa fa-th" aria-hidden="true"></i><span>Launchpad</span><kbd>Ctrl K</kbd>';
      spot.addEventListener('click', function () { openLaunchpad(); });
      bar.insertBefore(spot, (search || brand).nextSibling);
      var clock = el('time', 'tl-menubar__clock'); bar.appendChild(clock);
      var tick = function () {
        var d = new Date();
        clock.textContent = d.toLocaleDateString('es-MX', { weekday: 'short', day: 'numeric', month: 'short' }) + '  ' +
          d.toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' });
        clock.setAttribute('datetime', d.toISOString());
      };
      tick(); setInterval(tick, 15000);
    }

    /* dock */
    var dock = el('nav', 'tl-dock', { 'aria-label': 'Módulos' });
    var folder = el('div', 'tl-folder', { role: 'dialog', 'aria-modal': 'false', hidden: '' });
    var homeBtn = dockItem({ id: 'home', name: 'Inicio', href: 'index.php?menu=dashboard', icon: 'inicio', children: [] });
    dock.appendChild(homeBtn);
    dock.appendChild(el('span', 'tl-dock__sep', { 'aria-hidden': 'true' }));
    menu.forEach(function (m) { dock.appendChild(dockItem(m)); });
    dock.appendChild(el('span', 'tl-dock__sep', { 'aria-hidden': 'true' }));
    var lpBtn = dockItem({ id: 'launchpad', name: 'Launchpad', icon: 'modulos', children: [] });
    lpBtn.addEventListener('click', function (e) { e.preventDefault(); openLaunchpad(); });
    dock.appendChild(lpBtn);
    document.body.appendChild(folder);
    document.body.appendChild(dock);

    function dockItem(m) {
      var hasKids = m.children && m.children.length;
      var b = el(hasKids || !m.href ? 'button' : 'a', 'tl-dock__item' + (m.active ? ' is-active' : ''));
      if (b.tagName === 'A') { b.href = m.href; } else { b.type = 'button'; }
      if (hasKids) { b.setAttribute('aria-expanded', 'false'); b.setAttribute('aria-haspopup', 'dialog'); }
      b.setAttribute('aria-label', m.name);
      var tile = el('span', 'tl-dock__tile', { 'aria-hidden': 'true' });
      tile.appendChild(img(m.icon));
      var label = el('span', 'tl-dock__label', { 'aria-hidden': 'true' }); label.textContent = m.name;
      b.appendChild(tile); b.appendChild(label);
      if (hasKids) {
        b.addEventListener('click', function (e) {
          e.preventDefault();
          if (b.getAttribute('aria-expanded') === 'true') { closeFolder(); } else { openFolder(m, b); }
        });
      }
      return b;
    }

    function openFolder(m, btn) {
      closeFolder();
      folder.innerHTML = '';
      var head = el('div', 'tl-folder__head');
      head.appendChild(img(m.icon));
      var h = el('h2', 'tl-folder__title', { id: 'tl-folder-title' }); h.textContent = m.name;
      head.appendChild(h);
      folder.appendChild(head);
      folder.setAttribute('aria-labelledby', 'tl-folder-title');
      fillGrid(folder, m);
      folder.hidden = false;
      btn.setAttribute('aria-expanded', 'true');
      var first = folder.querySelector('.tl-app'); if (first) { first.focus({ preventScroll: true }); }
    }
    function closeFolder(restore) {
      var open = dock.querySelector('[aria-expanded="true"]');
      folder.hidden = true;
      if (open) { open.setAttribute('aria-expanded', 'false'); if (restore) { open.focus(); } }
    }

    /* launchpad */
    var lp = el('div', 'tl-launchpad', { role: 'dialog', 'aria-modal': 'true', 'aria-label': 'Launchpad', hidden: '' });
    lp.appendChild(el('div', 'tl-launchpad__frieze', { 'aria-hidden': 'true' }));
    var close = el('button', 'tl-launchpad__close', { type: 'button', 'aria-label': 'Cerrar' }); close.innerHTML = '&times;';
    var input = el('input', 'tl-launchpad__search', { type: 'search', placeholder: 'Buscar módulo…', 'aria-label': 'Buscar módulo', autocomplete: 'off' });
    lp.appendChild(close); lp.appendChild(input);
    menu.forEach(function (m) {
      var sec = el('section', 'tl-launchpad__section');
      var h = el('h2'); h.appendChild(img(m.icon)); h.appendChild(document.createTextNode(m.name));
      sec.appendChild(h);
      if (m.children.length) { fillGrid(sec, m); } else { var g = el('ul', 'tl-grid'); g.appendChild(appTile(m)); sec.appendChild(g); }
      lp.appendChild(sec);
    });
    var empty = el('p', 'tl-launchpad__empty', { hidden: '' }); empty.textContent = 'Sin resultados'; lp.appendChild(empty);
    document.body.appendChild(lp);
    var lastFocus = null;

    function openLaunchpad() {
      closeFolder();
      lastFocus = document.activeElement;
      lp.hidden = false; document.body.classList.add('tl-os-lock');
      input.value = ''; filter(''); input.focus();
    }
    function closeLaunchpad() {
      if (lp.hidden) { return; }
      lp.hidden = true; document.body.classList.remove('tl-os-lock');
      if (lastFocus && lastFocus.focus) { lastFocus.focus(); }
    }
    function filter(q) {
      q = q.trim().toLowerCase();
      var any = false;
      Array.prototype.forEach.call(lp.querySelectorAll('.tl-launchpad__section'), function (sec) {
        var title = sec.querySelector('h2').textContent.toLowerCase();
        var secHit = !q || title.indexOf(q) !== -1, shown = 0;
        Array.prototype.forEach.call(sec.querySelectorAll('li'), function (li) {
          var hit = secHit || li.dataset.search.indexOf(q) !== -1;
          li.hidden = !hit; if (hit) { shown++; }
        });
        Array.prototype.forEach.call(sec.querySelectorAll('.tl-folder__group'), function (p) {
          var next = p.nextElementSibling; p.hidden = next && !next.querySelector('li:not([hidden])');
        });
        sec.hidden = !shown; if (shown) { any = true; }
      });
      empty.hidden = any;
    }
    input.addEventListener('input', function () { filter(input.value); });
    input.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') { var hit = lp.querySelector('li:not([hidden]) .tl-app'); if (hit) { e.preventDefault(); hit.click(); } }
    });
    close.addEventListener('click', closeLaunchpad);
    lp.addEventListener('click', function (e) { if (e.target === lp) { closeLaunchpad(); } });

    /* teclas globales y clic fuera */
    window.addEventListener('keydown', function (e) {
      if ((e.ctrlKey || e.metaKey) && (e.key === 'k' || e.key === 'K')) {
        e.preventDefault(); e.stopPropagation();
        if (lp.hidden) { openLaunchpad(); } else { closeLaunchpad(); }
      } else if (e.key === 'Escape') {
        if (!lp.hidden) { closeLaunchpad(); } else if (!folder.hidden) { closeFolder(true); }
      }
    }, true);
    document.addEventListener('click', function (e) {
      if (!folder.hidden && !folder.contains(e.target) && !dock.contains(e.target)) { closeFolder(); }
    });
    dock.addEventListener('keydown', function (e) {
      if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') { return; }
      var items = Array.prototype.slice.call(dock.querySelectorAll('.tl-dock__item'));
      var i = items.indexOf(document.activeElement); if (i < 0) { return; }
      e.preventDefault();
      items[(i + (e.key === 'ArrowRight' ? 1 : -1) + items.length) % items.length].focus();
    });
  }

  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', build); } else { build(); }
})();
