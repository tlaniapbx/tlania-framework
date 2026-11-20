/* TLANIA "tania" — UI rebranding: "IssabelPBX" -> "TlaniaPBX", "Issabel" -> "Tlania" on visible text only.
 * Runtime, theme-scoped, reversible: no Issabel/IssabelPBX language files are modified.
 * Lower-case "issabel" (URLs, domains, ids) is never touched; elements inside [data-tl-keep] are left as-is. */
(function (global) {
  'use strict';
  var RULES = [[/IssabelPBX/g, 'TlaniaPBX'], [/ISSABELPBX/g, 'TLANIAPBX'], [/Issabel/g, 'Tlania'], [/ISSABEL/g, 'TLANIA']];
  var TEST = /Issabel|ISSABEL/;
  var SKIP = { SCRIPT: 1, STYLE: 1, TEXTAREA: 1, CODE: 1, PRE: 1, NOSCRIPT: 1, TEMPLATE: 1 };
  var ATTRS = ['title', 'placeholder', 'alt', 'aria-label'];

  function swap(s) { for (var i = 0; i < RULES.length; i++) { s = s.replace(RULES[i][0], RULES[i][1]); } return s; }
  function skipped(el) {
    for (var e = el; e && e.nodeType === 1; e = e.parentNode) {
      if (SKIP[e.tagName] || e.isContentEditable || (e.hasAttribute && e.hasAttribute('data-tl-keep'))) { return true; }
    }
    return false;
  }
  function fixElement(el) {
    if (!el || el.nodeType !== 1 || skipped(el)) { return; }
    ATTRS.forEach(function (a) { var v = el.getAttribute(a); if (v && TEST.test(v)) { el.setAttribute(a, swap(v)); } });
    if (el.tagName === 'INPUT' && /^(button|submit|reset)$/i.test(el.type) && TEST.test(el.value)) { el.value = swap(el.value); }
  }
  function fixTree(root) {
    if (!root) { return; }
    if (root.nodeType === 3) { if (TEST.test(root.nodeValue) && !skipped(root.parentNode)) { root.nodeValue = swap(root.nodeValue); } return; }
    if (root.nodeType !== 1 && root.nodeType !== 9) { return; }
    var doc = root.ownerDocument || root;
    var walker = doc.createTreeWalker(root, 1 | 4, null);           // elements + text
    for (var n = walker.currentNode; n; n = walker.nextNode()) {
      if (n.nodeType === 3) { if (TEST.test(n.nodeValue) && !skipped(n.parentNode)) { n.nodeValue = swap(n.nodeValue); } }
      else { fixElement(n); }
    }
  }
  function rebrand(doc) {
    if (!doc || !doc.body || doc.__tlBrand) { return; }
    doc.__tlBrand = true;
    if (TEST.test(doc.title)) { doc.title = swap(doc.title); }
    fixTree(doc.body);
    var titleEl = doc.querySelector('title');
    var obs = new (doc.defaultView || global).MutationObserver(function (muts) {
      muts.forEach(function (m) {
        if (m.type === 'characterData') { fixTree(m.target); }
        else if (m.type === 'attributes') { fixElement(m.target); }
        else { Array.prototype.forEach.call(m.addedNodes, fixTree); }
      });
      if (TEST.test(doc.title)) { doc.title = swap(doc.title); }
    });
    obs.observe(doc.body, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ATTRS });
    if (titleEl) { obs.observe(titleEl, { childList: true, characterData: true, subtree: true }); }
  }
  global.TaniaBrand = { rebrand: rebrand, swap: swap };
  if (document.readyState !== 'loading') { rebrand(document); } else { document.addEventListener('DOMContentLoaded', function () { rebrand(document); }); }
})(window);
