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
 * Modelo de menú compartido de TLANIA (tania2, tania3): lee el menú del framework (#main-menu, generado por _menu.tpl)
 * y asigna los ids y nombres de menú de Tlania a los identificadores de iconos de TLANIA v3. Expone window.TaniaMenu.
 */
(function () {
  'use strict';

  var script = document.currentScript;
  var BASE = script ? script.src.replace(/js\/tania-menu\.js.*$/, '') : '';
  var ICONS = BASE + 'images/tania/icons/';

  /* ids de primer nivel (themesetup.php) y reglas por palabra clave para los submódulos -> identificadores de iconos v3 */
  var TOP = {
    manager: 'configuracion', system: 'sistema', email_admin: 'correo-electronico', security: 'seguridad',
    pbxconfig: 'pbx', fax: 'fax', reports: 'reportes', im: 'chat', agenda: 'agenda',
    my_extension: 'extensiones', addons: 'addons', extras: 'herramientas'
  };
  var RULES = [
    [/dashboard|sysinfo/, 'dashboard'], [/network|red|dhcp|ether/, 'red'], [/user|usuario|group/, 'usuarios'],
    [/acl|perm|role/, 'roles-y-permisos'], [/backup|restore|respaldo/, 'respaldo'], [/update|upgrade|repositor|package/, 'actualizacion'],
    [/date|time|hora|ntp/, 'horarios'], [/shutdown|server|hardware|hdd|disk/, 'servidor'], [/load_module|module|addon/, 'modulos'],
    [/firewall|port|rule/, 'firewall'], [/vpn/, 'vpn'], [/audit/, 'auditoria'], [/fail2ban|ban|block|black/, 'lista-negra'],
    [/password|passwd|weak|auth|keys|cert/, 'autenticacion'], [/access|acces/, 'accesos'], [/secur/, 'seguridad'],
    [/cdr|report|summary|graph|stat/, 'reportes'], [/log|registro|asterisk_log/, 'registros'], [/monitor|record|grab/, 'grabaciones'],
    [/voicemail|vm|buzon/, 'buzon-de-voz'], [/conference|meetme|conferenc/, 'conferencia'], [/queue|cola/, 'colas'],
    [/ivr/, 'ivr-menu'], [/trunk|troncal/, 'troncales'], [/inbound|did|entrant/, 'rutas-entrantes'], [/outbound|route|salient/, 'rutas-salientes'],
    [/ringgroup|ring_group|grupo/, 'grupos-de-llamada'], [/music|moh/, 'musica-en-espera'], [/announce|anunc/, 'anuncios'],
    [/extension|endpoint|device/, 'extensiones'], [/operator|panel|fop/, 'operador'], [/callcenter|agent|campaign/, 'call-center'],
    [/dialer|marcad/, 'marcador-automatico'], [/sms/, 'sms'], [/fax/, 'fax'], [/mail|email|smtp|postfix|relay|domain|webmail/, 'correo-electronico'],
    [/chat|im|xmpp|jabber/, 'chat'], [/video/, 'videollamada'], [/calendar|agenda|address|phonebook|contact/, 'agenda'],
    [/note|task|tarea/, 'tareas'], [/notif|alert/, 'notificaciones'], [/file|editor|text|template|plantilla/, 'plantillas'],
    [/api|webservice|rest/, 'api'], [/db|database|sql/, 'base-de-datos'], [/service|servic/, 'servicios'], [/cloud|nube/, 'nube'],
    [/sync|sincro/, 'sincronizacion'], [/help|support|soporte/, 'soporte'], [/doc|manual/, 'documentacion'],
    [/setting|config|param|preference|general|advanced|tool|cli|endpoint_conf/, 'parametros'], [/pbx|asterisk|dahdi/, 'pbx']
  ];

  function iconFor(id, name, fallback) {
    if (TOP[id]) { return TOP[id]; }
    var key = (id + ' ' + name).toLowerCase();
    for (var i = 0; i < RULES.length; i++) { if (RULES[i][0].test(key)) { return RULES[i][1]; } }
    return fallback || 'modulos';
  }
  function menuId(a) { var m = /[?&]menu=([^&#]+)/.exec(a.getAttribute('href') || ''); return m ? decodeURIComponent(m[1]) : ''; }
  function text(a) { var s = a.querySelector('span'); return ((s ? s.textContent : a.textContent) || '').trim(); }
  function readMenu() {
    var out = [];
    Array.prototype.forEach.call(document.querySelectorAll('#main-menu > li'), function (li) {
      var a = li.querySelector(':scope > a');
      if (!a || li.id === 'search') { return; }
      var id = menuId(a); if (!id) { return; }
      var ico = a.querySelector('i');
      var item = { id: id, name: text(a), href: a.getAttribute('href'), active: li.classList.contains('active'),
                   fa: ico ? ico.className.replace(/\btl-ico\b/, '').trim() : '', children: [] };
      item.icon = TOP[id] || null;
      Array.prototype.forEach.call(li.querySelectorAll(':scope > ul > li'), function (sli) {
        var sa = sli.querySelector(':scope > a'); if (!sa) { return; }
        var child = { id: menuId(sa), name: text(sa), href: sa.getAttribute('href'), target: sa.getAttribute('target'),
                      active: sli.classList.contains('active'), children: [] };
        Array.prototype.forEach.call(sli.querySelectorAll(':scope > ul > li > a'), function (ta) {
          child.children.push({ id: menuId(ta), name: text(ta), href: ta.getAttribute('href'), target: ta.getAttribute('target') });
        });
        item.children.push(child);
      });
      out.push(item);
    });
    return out;
  }

  window.TaniaMenu = {
    base: BASE,
    icon: function (slug) { return ICONS + slug + '.png'; },
    iconFor: iconFor,
    read: function () {
      var menu = readMenu();
      menu.forEach(function (m) { m.icon = m.icon || iconFor(m.id, m.name); });
      return menu;
    }
  };
})();
