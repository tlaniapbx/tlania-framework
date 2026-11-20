<html lang="es-MX" data-tlania-theme="dark">
  <head>
    <meta charset="utf-8">
    <title>TLANIA - {$titulo}</title>
    <link rel="icon" href="../themes/{$THEMENAME}/images/tania/favicon.ico">
    <link rel="stylesheet" href="../themes/{$THEMENAME}/help.css" />
    <script src="../themes/{$THEMENAME}/js/tania-brand.js"></script>
    <script>{literal}
    /* help/*.php frames are framework pages without theme CSS: inject the tania help skin (same origin). */
    (function () {
      var base = '../themes/' + {/literal}'{$THEMENAME|escape:"javascript"}'{literal} + '/css/';
      var mode = 'dark';
      try { var t = localStorage.getItem('tlania-theme'); if (t === 'light' || t === 'dark') { mode = t; } } catch (e) {}
      document.documentElement.setAttribute('data-tlania-theme', mode);
      function skin(frame) {
        try {
          var doc = frame.contentDocument; if (!doc || !doc.documentElement) { return; }
          doc.documentElement.setAttribute('data-tlania-theme', mode);
          if (window.TaniaBrand) { window.TaniaBrand.rebrand(doc); }
          if (doc.getElementById('tania-help-css')) { return; }
          ['tania-fonts.css', 'tania-tokens.css', 'tania-help.css'].forEach(function (f, i) {
            var l = doc.createElement('link'); l.rel = 'stylesheet'; l.href = new URL(base + f, window.location.href).href;
            if (i === 2) { l.id = 'tania-help-css'; }
            (doc.head || doc.documentElement).appendChild(l);
          });
        } catch (e) { /* cross-origin: ignore */ }
      }
      window.addEventListener('DOMContentLoaded', function () {
        Array.prototype.forEach.call(document.querySelectorAll('frame'), function (fr) {
          fr.addEventListener('load', function () { skin(fr); }); skin(fr);
        });
      });
    })();
    {/literal}</script>
  </head>
  <frameset cols="24%,76%" border="0" framespacing="0">
    <frame src="frameLeft.php?id_nodo={$id_nodo}" name="navegacion" noresize>
    <frame src="frameRight.php?id_nodo={$id_nodo}&name_nodo={$name_nodo}" name="contenido" class="mainHelp" noresize>
  </frameset>
</html>
