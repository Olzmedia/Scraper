// Resultados de una búsqueda en Bing, en el mismo formato que Google/Serper (organic[] con title, link, snippet).
(function () {
  var r = { blocked: false, consent: false, ready: false, organic: [], kg_website: '' };
  function realUrl(href) {
    // Bing a veces envuelve los enlaces: bing.com/ck/a?...&u=a1<base64url de la dirección>
    try {
      if (href.indexOf('bing.com/ck/a') >= 0) {
        var m = href.match(/[?&]u=a1([^&]+)/);
        if (m) {
          var b = m[1].replace(/-/g, '+').replace(/_/g, '/');
          while (b.length % 4) { b += '='; }
          return decodeURIComponent(escape(atob(b)));
        }
      }
    } catch (e) {}
    return href;
  }
  try {
    var body = (document.body && document.body.innerText) || '';
    if (/\/challenge|turing\/captcha/.test(location.href) || document.querySelector('#b_captcha, iframe[src*="challenges.cloudflare"], #turingCaptcha') || /verifica que eres un humano|verify you are a human|un último paso/i.test(body.slice(0, 2000))) {
      r.blocked = true;
      return JSON.stringify(r);
    }
    if (/no hay resultados para|there are no results for|no se encontraron resultados/i.test(body.slice(0, 4000))) {
      r.ready = true;
    }
    var items = document.querySelectorAll('#b_results > li.b_algo');
    if (!items.length) { items = document.querySelectorAll('li.b_algo, #b_results .b_algo, #b_results > li'); }
    for (var i = 0; i < items.length && r.organic.length < 10; i++) {
      var a = items[i].querySelector('h2 a, .b_title a, a.tilk');
      if (!a) { continue; }
      var link = realUrl(a.href || a.getAttribute('href') || '');
      if (!/^https?:\/\//.test(link) || /^https?:\/\/(www\.)?bing\.com/.test(link)) { continue; }
      var sn = items[i].querySelector('.b_caption p, p.b_lineclamp1, p.b_lineclamp2, p.b_lineclamp3, p.b_lineclamp4, .b_snippet, .b_algoSlug, .b_paractl, p');
      r.organic.push({
        title: (a.innerText || '').trim().slice(0, 300),
        link: link,
        snippet: ((sn && sn.innerText) || '').replace(/\s+/g, ' ').trim().slice(0, 600)
      });
    }
    var kg = document.querySelector('#b_context a.cbtn[href^="http"], #b_context a[aria-label*="Sitio web"], #b_context a[aria-label*="Website"]');
    if (kg) {
      var k = realUrl(kg.href);
      if (/^https?:\/\//.test(k) && !/bing\.com|microsoft\.com/.test(k)) { r.kg_website = k; }
    }
    r.ready = r.ready || r.organic.length > 0;
  } catch (e) {
    r.error = String(e);
  }
  return JSON.stringify(r);
})();
