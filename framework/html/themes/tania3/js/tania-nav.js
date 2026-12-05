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
 * TLANIA "tania3": diseño "TLANIA Broadcast" (distribución inspirada en eurovisionservices.com, paleta de TLANIA,
 * iconos e imágenes de tania2). Se construye a partir del menú del framework (window.TaniaMenu, js/tania-menu.js):
 *   - navegación superior fija: marca a la izquierda, módulos de primer nivel con menús desplegables, acciones en forma de píldora a la derecha;
 *     transparente al inicio de la página, de vidrio tras desplazarse; panel de acordeón a todo ancho por debajo de 1280px;
 *   - encabezado de sección (ruta como sobretítulo, línea fina policromática, título grande y acciones en píldora) que reemplaza la ruta de navegación;
 *   - portada del tablero (sobretítulo, título grande con una palabra de acento, divisor, botón en píldora, avatar de TLANIA);
 *   - superposición de búsqueda (Ctrl/Cmd+K) que lista todos los módulos;
 *   - banda de pie de página (marca y píldoras, rejilla de enlaces de módulos) sobre la barra de atribución.
 * La barra lateral, la barra superior y la ruta de navegación originales permanecen en el DOM (el JS del framework depende de ellas).
 */
(function () {
  'use strict';

  var M = window.TaniaMenu;
  if (!M) { return; }
  var DESKTOP = window.matchMedia('(min-width: 1280px)');
  var HOVER = window.matchMedia('(hover: hover) and (pointer: fine)');

  function el(tag, cls, attrs, text) {
    var e = document.createElement(tag);
    if (cls) { e.className = cls; }
    if (attrs) { Object.keys(attrs).forEach(function (k) { e.setAttribute(k, attrs[k]); }); }
    if (text != null) { e.textContent = text; }
    return e;
  }
  function icon(slug, size) { return el('img', 'tl-ico24', { src: M.icon(slug), alt: '', width: String(size || 24), height: String(size || 24), loading: 'lazy', decoding: 'async' }); }
  function chevron() {
    var s = el('span', 'tl-chev', { 'aria-hidden': 'true' });
    s.innerHTML = '<svg viewBox="0 0 12 12" width="12" height="12"><path d="M2.5 4.5 6 8l3.5-3.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    return s;
  }
  function arrow() {
    var s = el('span', 'tl-arrow', { 'aria-hidden': 'true' });
    s.innerHTML = '<svg viewBox="0 0 22 12" width="22" height="12"><path d="M1 6h19M15 1.5 20 6l-5 4.5" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    return s;
  }
  function link(node, parentIcon, cls) {
    var a = el('a', cls || 'tl-dd__link', { href: node.href || '#' });
    if (node.target) { a.setAttribute('target', node.target); }
    if (node.active) { a.setAttribute('aria-current', 'page'); a.classList.add('is-active'); }
    a.appendChild(icon(M.iconFor(node.id, node.name, parentIcon)));
    a.appendChild(el('span', '', null, node.name));
    return a;
  }

  function build() {
    var menu = M.read();
    if (!menu.length || document.querySelector('.tl-nav')) { return; }
    var current = menu.filter(function (m) { return m.active; })[0];
    var currentSub = current && current.children.filter(function (c) { return c.active; })[0];

    /* ------------------------------------------------------------ navegación superior */
    var nav = el('header', 'tl-nav', { 'data-state': 'top' });
    var inner = el('div', 'tl-nav__inner');
    var brand = el('a', 'tl-nav__brand', { href: 'index.php?menu=dashboard', 'aria-label': 'TLANIA - Inicio' });
    brand.appendChild(el('img', 'tl-nav__mark', { src: M.base + 'images/tania/tania-mark.webp', alt: '', width: '34', height: '34' }));
    brand.appendChild(el('img', 'tl-nav__word', { src: M.base + 'images/tania/tania-wordmark.webp', alt: 'TLANIA', width: '120', height: '30' }));
    var panel = el('div', 'tl-nav__panel', { id: 'tl-nav-panel' });
    var list = el('ul', 'tl-nav__menu', { 'aria-label': 'Módulos', role: 'list' });
    var navEl = el('nav', 'tl-nav__nav', { 'aria-label': 'Módulos' });
    navEl.appendChild(list);
    panel.appendChild(navEl);

    menu.forEach(function (m, i) {
      var li = el('li', 'tl-nav__item' + (m.active ? ' is-active' : ''));
      var ddId = 'tl-dd-' + i;
      var btn = el('button', 'tl-nav__link', { type: 'button', 'aria-expanded': 'false', 'aria-controls': ddId });
      btn.appendChild(el('span', '', null, m.name));
      btn.appendChild(chevron());
      var dd = el('div', 'tl-dd', { id: ddId, hidden: '' });
      var head = el('a', 'tl-dd__head', { href: (m.children[0] && m.children[0].href) || m.href });
      head.appendChild(icon(m.icon, 36));
      head.appendChild(el('span', 'tl-dd__title', null, m.name));
      head.appendChild(arrow());
      dd.appendChild(head);
      var cols = el('div', 'tl-dd__cols');
      var plain = el('ul', 'tl-dd__list', { role: 'list' });
      m.children.forEach(function (c) {
        if (c.children.length) {
          var col = el('div', 'tl-dd__group');
          col.appendChild(el('p', 'tl-dd__eyebrow', null, c.name));
          var ul = el('ul', 'tl-dd__list', { role: 'list' });
          var first = el('li'); first.appendChild(link(c, m.icon)); ul.appendChild(first);
          c.children.forEach(function (t) { var tli = el('li'); tli.appendChild(link(t, M.iconFor(c.id, c.name, m.icon))); ul.appendChild(tli); });
          col.appendChild(ul);
          cols.appendChild(col);
        } else {
          var pli = el('li'); pli.appendChild(link(c, m.icon)); plain.appendChild(pli);
        }
      });
      if (plain.children.length) { var g = el('div', 'tl-dd__group'); g.appendChild(plain); cols.insertBefore(g, cols.firstChild); }
      dd.appendChild(cols);
      dd.classList.toggle('is-wide', cols.children.length > 1);
      li.appendChild(btn); li.appendChild(dd);
      list.appendChild(li);
      wireDropdown(li, btn, dd);
    });

    var actions = el('div', 'tl-nav__actions');
    var searchBtn = el('button', 'tl-pill tl-pill--search', { type: 'button', 'aria-haspopup': 'dialog', title: 'Buscar módulo (Ctrl+K)' });
    searchBtn.innerHTML = '<i class="fa fa-search" aria-hidden="true"></i><span>Buscar</span><kbd>Ctrl K</kbd>';
    actions.appendChild(searchBtn);
    var topbar = document.querySelector('.tl-topbar');
    if (topbar) { actions.appendChild(topbar); }
    panel.appendChild(actions);

    var burger = el('button', 'tl-nav__burger', { type: 'button', 'aria-expanded': 'false', 'aria-controls': 'tl-nav-panel', 'aria-label': 'Abrir menú' });
    burger.innerHTML = '<span></span><span></span><span></span>';
    burger.addEventListener('click', function () {
      var open = burger.getAttribute('aria-expanded') !== 'true';
      burger.setAttribute('aria-expanded', String(open));
      burger.setAttribute('aria-label', open ? 'Cerrar menú' : 'Abrir menú');
      nav.classList.toggle('is-open', open);
      document.body.classList.toggle('tl-nav-lock', open);
    });

    inner.appendChild(brand); inner.appendChild(panel); inner.appendChild(burger);
    nav.appendChild(inner);
    document.body.insertBefore(nav, document.body.firstChild);

    var onScroll = function () { nav.setAttribute('data-state', window.scrollY > 8 ? 'scrolled' : 'top'); };
    window.addEventListener('scroll', onScroll, { passive: true }); onScroll();
    var onMedia = function () {
      if (DESKTOP.matches) { burger.setAttribute('aria-expanded', 'false'); nav.classList.remove('is-open'); document.body.classList.remove('tl-nav-lock'); }
      closeAll();
    };
    if (DESKTOP.addEventListener) { DESKTOP.addEventListener('change', onMedia); }

    /* ------------------------------------------------------------ comportamiento de los menús desplegables */
    function closeAll(except) {
      Array.prototype.forEach.call(list.querySelectorAll('.tl-nav__link[aria-expanded="true"]'), function (b) {
        if (b === except) { return; }
        b.setAttribute('aria-expanded', 'false');
        document.getElementById(b.getAttribute('aria-controls')).hidden = true;
      });
    }
    function wireDropdown(li, btn, dd) {
      var timer = null;
      function open(focusFirst) {
        closeAll(btn);
        btn.setAttribute('aria-expanded', 'true'); dd.hidden = false;
        if (focusFirst) { var f = dd.querySelector('a'); if (f) { f.focus(); } }
      }
      function close() { btn.setAttribute('aria-expanded', 'false'); dd.hidden = true; }
      btn.addEventListener('click', function () { if (btn.getAttribute('aria-expanded') === 'true') { close(); } else { open(false); } });
      btn.addEventListener('keydown', function (e) { if (e.key === 'ArrowDown') { e.preventDefault(); open(true); } });
      li.addEventListener('mouseenter', function () { if (DESKTOP.matches && HOVER.matches) { clearTimeout(timer); timer = setTimeout(function () { open(false); }, 90); } });
      li.addEventListener('mouseleave', function () { if (DESKTOP.matches && HOVER.matches) { clearTimeout(timer); timer = setTimeout(close, 180); } });
      dd.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { e.stopPropagation(); close(); btn.focus(); return; }
        if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') { return; }
        var links = Array.prototype.slice.call(dd.querySelectorAll('a'));
        var i = links.indexOf(document.activeElement); if (i < 0) { return; }
        e.preventDefault();
        links[(i + (e.key === 'ArrowDown' ? 1 : -1) + links.length) % links.length].focus();
      });
    }
    document.addEventListener('click', function (e) { if (!list.contains(e.target)) { closeAll(); } });

    /* ------------------------------------------------------------ encabezado de sección (reemplaza la ruta de navegación) */
    var crumbs = Array.prototype.map.call(document.querySelectorAll('ol.breadcrumb > li:not(#tenant-help):not(#tenant-sticky)'), function (li) {
      return li.textContent.replace(/\s+/g, ' ').trim();
    }).filter(Boolean);
    var contentbox = document.getElementById('neo-contentbox');
    if (contentbox && crumbs.length) {
      var title = crumbs[crumbs.length - 1];
      var sec = el('section', 'tl-head', { 'aria-labelledby': 'tl-head-title' });
      sec.appendChild(el('p', 'tl-head__eyebrow', null, crumbs.slice(0, -1).join('  ·  ') || 'TLANIA'));
      sec.appendChild(el('hr', 'tl-head__rule'));
      var row = el('div', 'tl-head__row');
      row.appendChild(el('h1', 'tl-head__title', { id: 'tl-head-title' }, title));
      var pills = el('div', 'tl-head__actions');
      [['#tenant-help a', 'Ayuda', 'fa-support'], ['#togglestickynote1', 'Notas', 'fa-sticky-note']].forEach(function (p) {
        var target = document.querySelector(p[0]); if (!target) { return; }
        var b = el('button', 'tl-pill', { type: 'button' });
        b.innerHTML = '<i class="fa ' + p[2] + '" aria-hidden="true"></i>';
        b.appendChild(el('span', '', null, p[1]));
        b.addEventListener('click', function () { target.click(); });
        pills.appendChild(b);
      });
      row.appendChild(pills);
      sec.appendChild(row);
      contentbox.parentNode.insertBefore(sec, contentbox);

      /* portada del tablero */
      var moduleId = (document.getElementById('tlania_framework_module_id') || {}).value || (currentSub && currentSub.id) || '';
      if (moduleId === 'dashboard') {
        var pbx = menu.filter(function (m) { return m.id === 'pbxconfig'; })[0];
        var hero = el('section', 'tl-hero', { 'aria-label': 'Bienvenida' });
        var txt = el('div', 'tl-hero__text');
        txt.appendChild(el('p', 'tl-hero__kicker', null, 'Plataforma de comunicaciones unificadas'));
        var h = el('p', 'tl-hero__title');
        h.appendChild(document.createTextNode('Conexiones '));
        h.appendChild(el('em', '', null, 'con identidad'));
        txt.appendChild(h);
        var side = el('div', 'tl-hero__side');
        side.appendChild(el('span', 'tl-hero__divider', { 'aria-hidden': 'true' }));
        var cta = el('a', 'tl-pill tl-pill--lg', { href: pbx && pbx.children[0] ? pbx.children[0].href : 'index.php?menu=pbxconfig' });
        cta.appendChild(el('span', '', null, 'Abrir TlaniaPBX')); cta.appendChild(arrow());
        side.appendChild(cta);
        var art = el('img', 'tl-hero__art', { src: M.base + 'images/tania/tania-hero.webp', alt: '', width: '699', height: '760', decoding: 'async' });
        hero.appendChild(txt); hero.appendChild(side); hero.appendChild(art);
        sec.parentNode.insertBefore(hero, sec);
        document.body.classList.add('tl-has-hero');
      }
    }

    /* ------------------------------------------------------------ superposición de búsqueda */
    var ov = el('div', 'tl-search', { role: 'dialog', 'aria-modal': 'true', 'aria-label': 'Buscar módulo', hidden: '' });
    var ovInner = el('div', 'tl-search__inner');
    var ovHead = el('div', 'tl-search__head');
    ovHead.appendChild(el('p', 'tl-head__eyebrow', null, 'Buscar módulo'));
    var closeBtn = el('button', 'tl-search__close tl-pill', { type: 'button', 'aria-label': 'Cerrar' }, 'Cerrar');
    ovHead.appendChild(closeBtn);
    ovInner.appendChild(ovHead);
    ovInner.appendChild(el('hr', 'tl-head__rule'));
    var input = el('input', 'tl-search__input', { type: 'search', placeholder: 'Extensiones, troncales, usuarios…', 'aria-label': 'Buscar módulo', autocomplete: 'off' });
    ovInner.appendChild(input);
    var results = el('ul', 'tl-search__results', { role: 'list' });
    menu.forEach(function (m) {
      var flat = [];
      m.children.forEach(function (c) { flat.push([c, m.name]); c.children.forEach(function (t) { flat.push([t, m.name + ' · ' + c.name]); }); });
      flat.forEach(function (pair) {
        var li = el('li');
        var a = link(pair[0], m.icon, 'tl-search__row');
        a.insertBefore(el('span', 'tl-search__path', null, pair[1]), a.lastChild);
        a.appendChild(arrow());
        li.appendChild(a);
        li.dataset.search = (pair[0].name + ' ' + pair[1] + ' ' + pair[0].id).toLowerCase();
        results.appendChild(li);
      });
    });
    ovInner.appendChild(results);
    var empty = el('p', 'tl-search__empty', { hidden: '' }, 'Sin resultados');
    ovInner.appendChild(empty);
    ov.appendChild(ovInner);
    document.body.appendChild(ov);
    var lastFocus = null;
    function openSearch() {
      closeAll(); lastFocus = document.activeElement;
      ov.hidden = false; document.body.classList.add('tl-nav-lock');
      input.value = ''; filter(''); input.focus();
    }
    function closeSearch() {
      if (ov.hidden) { return; }
      ov.hidden = true;
      if (!nav.classList.contains('is-open')) { document.body.classList.remove('tl-nav-lock'); }
      if (lastFocus && lastFocus.focus) { lastFocus.focus(); }
    }
    function filter(q) {
      q = q.trim().toLowerCase(); var shown = 0;
      Array.prototype.forEach.call(results.children, function (li) { var hit = !q || li.dataset.search.indexOf(q) !== -1; li.hidden = !hit; if (hit) { shown++; } });
      empty.hidden = shown > 0;
    }
    input.addEventListener('input', function () { filter(input.value); });
    input.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') { var hit = results.querySelector('li:not([hidden]) a'); if (hit) { e.preventDefault(); hit.click(); } }
    });
    searchBtn.addEventListener('click', openSearch);
    closeBtn.addEventListener('click', closeSearch);
    ov.addEventListener('click', function (e) { if (e.target === ov) { closeSearch(); } });
    window.addEventListener('keydown', function (e) {
      if ((e.ctrlKey || e.metaKey) && (e.key === 'k' || e.key === 'K')) {
        e.preventDefault(); e.stopPropagation();
        if (ov.hidden) { openSearch(); } else { closeSearch(); }
      } else if (e.key === 'Escape') {
        if (!ov.hidden) { closeSearch(); } else { closeAll(); if (nav.classList.contains('is-open')) { burger.click(); burger.focus(); } }
      }
    }, true);

    /* ------------------------------------------------------------ banda de pie de página */
    var footer = document.querySelector('footer.tl-footer');
    if (footer) {
      var band = el('section', 'tl-foot', { 'aria-label': 'Navegación de pie de página' });
      var left = el('div', 'tl-foot__brand');
      left.appendChild(el('img', 'tl-foot__word', { src: M.base + 'images/tania/tania-wordmark.webp', alt: 'TLANIA', width: '180', height: '45', loading: 'lazy' }));
      left.appendChild(el('p', 'tl-foot__tag', null, 'Comunicaciones unificadas con identidad mesoamericana.'));
      var lp = el('div', 'tl-foot__pills');
      var fs = el('button', 'tl-pill', { type: 'button' }, 'Buscar módulo'); fs.addEventListener('click', openSearch); lp.appendChild(fs);
      var help = document.querySelector('#tenant-help a');
      if (help) { var fh = el('button', 'tl-pill', { type: 'button' }, 'Ayuda'); fh.addEventListener('click', function () { help.click(); }); lp.appendChild(fh); }
      left.appendChild(lp);
      var grid = el('ul', 'tl-foot__links', { role: 'list' });
      menu.forEach(function (m) {
        var li = el('li');
        var a = el('a', '', { href: (m.children[0] && m.children[0].href) || m.href });
        a.appendChild(icon(m.icon, 20)); a.appendChild(el('span', '', null, m.name));
        li.appendChild(a); grid.appendChild(li);
      });
      band.appendChild(left); band.appendChild(grid);
      footer.parentNode.insertBefore(band, footer);
    }
  }

  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', build); } else { build(); }
})();
