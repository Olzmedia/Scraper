// Lista de resultados de Google Maps: devuelve los enlaces de las fichas y baja un poco la lista.
// Lógica tomada de scraper_google_maps.py (recolectar_en_zona).
(function () {
  var r = { blocked: false, consent: false, feed: false, none: false, single: null, links: [], end: false, url: location.href };
  try {
    if (location.href.indexOf('/sorry/') >= 0 || document.querySelector('form#captcha-form, iframe[src*="recaptcha"]')) {
      r.blocked = true;
      return JSON.stringify(r);
    }
    if (location.hostname.indexOf('consent.') === 0) {
      r.consent = true;
      return JSON.stringify(r);
    }
    var feed = document.querySelector('div[role="feed"]');
    if (!feed) {
      var h1 = document.querySelector('h1.DUwDvf, h1.fontHeadlineLarge');
      if (location.pathname.indexOf('/maps/place/') === 0 && h1 && h1.innerText.trim()) {
        r.single = location.href;
      }
      var main = document.querySelector('div[role="main"]');
      var body = (main || document.body || {}).innerText || '';
      if (/no encuentra|no se encontraron|can't find|no results/i.test(body.slice(0, 3000))) {
        r.none = true;
      }
      return JSON.stringify(r);
    }
    r.feed = true;
    var cards = feed.querySelectorAll('a.hfpxzc');
    if (!cards.length) {
      cards = feed.querySelectorAll('a[href*="/maps/place/"]');
    }
    var seen = {};
    for (var i = 0; i < cards.length; i++) {
      var href = cards[i].href || cards[i].getAttribute('href') || '';
      if (href && !seen[href]) {
        seen[href] = 1;
        r.links.push(href);
      }
    }
    var text = feed.innerText || '';
    r.end = /Llegaste al final de la lista|You've reached the end of the list/i.test(text) || !!feed.querySelector('span.HlvSq');
    if (!r.end) {
      feed.scrollTop = feed.scrollHeight;
      feed.dispatchEvent(new Event('scroll'));
      // Respaldo: a veces Maps solo carga más si la última ficha entra en pantalla.
      if (cards.length && cards[cards.length - 1].scrollIntoView) {
        cards[cards.length - 1].scrollIntoView(false);
      }
    }
  } catch (e) {
    r.error = String(e);
  }
  return JSON.stringify(r);
})();
