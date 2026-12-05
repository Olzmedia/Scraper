// Resultados de DuckDuckGo (versión HTML, sin JavaScript) en el mismo formato que Google/Bing: organic[] con title, link, snippet.
(function () {
  var r = { blocked: false, consent: false, ready: false, organic: [], kg_website: '' };
  function realUrl(href) {
    // DuckDuckGo envuelve los enlaces: //duckduckgo.com/l/?uddg=<dirección codificada>&rut=…
    try {
      var m = String(href || '').match(/[?&]uddg=([^&]+)/);
      if (m) { return decodeURIComponent(m[1]); }
    } catch (e) {}
    href = String(href || '');
    return href.indexOf('//') === 0 ? 'https:' + href : href;
  }
  try {
    var body = (document.body && document.body.innerText) || '';
    if (document.querySelector('.anomaly-modal, #challenge-form, form[action*="anomaly"]') || /bots use duckduckgo too|complete the following challenge|seleccione todas las|select all squares/i.test(body.slice(0, 3000))) {
      r.blocked = true;
      return JSON.stringify(r);
    }
    if (document.querySelector('.no-results') || /no (se encontraron|results found|hay resultados)/i.test(body.slice(0, 3000))) {
      r.ready = true;
    }
    var items = document.querySelectorAll('.result:not(.result--ad), .web-result:not(.result--ad), tr .result-link');
    var seen = {};
    for (var i = 0; i < items.length && r.organic.length < 10; i++) {
      var box = items[i];
      var a = box.matches && box.matches('a') ? box : box.querySelector('a.result__a, h2 a, a.result-link');
      if (!a) { continue; }
      var link = realUrl(a.getAttribute('href') || a.href);
      if (!/^https?:\/\//.test(link) || /duckduckgo\.com/.test(link) || seen[link]) { continue; }
      seen[link] = 1;
      var sn = box.querySelector('.result__snippet, .result-snippet');
      if (!sn && box.closest) {
        var row = box.closest('tr');
        var next = row && row.nextElementSibling;
        sn = next && next.querySelector('.result-snippet');
      }
      r.organic.push({
        title: (a.innerText || a.textContent || '').trim().slice(0, 300),
        link: link,
        snippet: ((sn && (sn.innerText || sn.textContent)) || '').replace(/\s+/g, ' ').trim().slice(0, 600)
      });
    }
    // Último recurso: cualquier enlace envuelto por DuckDuckGo.
    if (!r.organic.length) {
      var links = document.querySelectorAll('a[href*="uddg="]');
      for (var j = 0; j < links.length && r.organic.length < 10; j++) {
        var l = realUrl(links[j].getAttribute('href'));
        if (/^https?:\/\//.test(l) && !/duckduckgo\.com/.test(l) && !seen[l]) {
          seen[l] = 1;
          r.organic.push({ title: (links[j].textContent || '').trim().slice(0, 300), link: l, snippet: '' });
        }
      }
    }
    r.ready = r.ready || r.organic.length > 0;
  } catch (e) {
    r.error = String(e);
  }
  return JSON.stringify(r);
})();
