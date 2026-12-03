// Resultados de una búsqueda en Google (mismo formato que Serper: organic[] con title, link, snippet).
(function () {
  var r = { blocked: false, consent: false, ready: false, organic: [], kg_website: '' };
  try {
    if (location.href.indexOf('/sorry/') >= 0 || document.querySelector('form#captcha-form, iframe[src*="recaptcha"]')) {
      r.blocked = true;
      return JSON.stringify(r);
    }
    if (location.hostname.indexOf('consent.') === 0) {
      r.consent = true;
      return JSON.stringify(r);
    }
    var box = document.getElementById('search') || document.getElementById('rso');
    var body = (document.body && document.body.innerText) || '';
    if (/no se han encontrado resultados|no ha obtenido ning[uú]n resultado|did not match any documents/i.test(body.slice(0, 5000))) {
      r.ready = true;
    }
    if (!box) {
      return JSON.stringify(r);
    }
    var seen = {};
    var hs = box.querySelectorAll('a h3');
    for (var i = 0; i < hs.length && r.organic.length < 10; i++) {
      var a = hs[i].closest('a');
      var href = a ? a.href : '';
      if (!/^https?:\/\//.test(href) || /^https?:\/\/(www\.)?google\./.test(href) || seen[href]) {
        continue;
      }
      seen[href] = 1;
      var c = hs[i].closest('div.g, div.MjjYud, div[data-hveid]') || a.parentNode;
      var sn = c ? c.querySelector('.VwiC3b, [data-sncf], .IsZvec, .lEBKkf') : null;
      var title = (hs[i].innerText || '').trim();
      var snippet = sn ? sn.innerText : (c ? c.innerText : '');
      snippet = (snippet || '').replace(title, '').replace(/\s+/g, ' ').trim().slice(0, 600);
      r.organic.push({ title: title.slice(0, 300), link: href, snippet: snippet });
    }
    var kg = document.querySelector('a[data-attrid="visit_official_site"], #rhs a[data-attrid*="website"]');
    if (!kg) {
      var rl = document.querySelectorAll('#rhs a[href^="http"]');
      for (var k = 0; k < rl.length; k++) {
        if (/^(sitio web|website)$/i.test((rl[k].innerText || '').trim())) {
          kg = rl[k];
          break;
        }
      }
    }
    if (kg && /^https?:\/\//.test(kg.href) && !/^https?:\/\/(www\.)?google\./.test(kg.href)) {
      r.kg_website = kg.href;
    }
    r.ready = r.ready || r.organic.length > 0;
  } catch (e) {
    r.error = String(e);
  }
  return JSON.stringify(r);
})();
