// Ficha de un negocio en Google Maps. Lógica tomada de scraper_google_maps.py (extraer_negocio).
(function () {
  function txt(sels) {
    for (var i = 0; i < sels.length; i++) {
      var el = document.querySelector(sels[i]);
      if (el && (el.innerText || '').trim()) {
        return el.innerText.trim();
      }
    }
    return '';
  }
  function attr(sels, name) {
    for (var i = 0; i < sels.length; i++) {
      var el = document.querySelector(sels[i]);
      var v = el ? (name === 'href' ? el.href || el.getAttribute('href') : el.getAttribute(name)) : '';
      if (v && v.trim()) {
        return v.trim();
      }
    }
    return '';
  }
  function clean(v, prefixes) {
    v = (v || '').trim();
    for (var i = 0; i < prefixes.length; i++) {
      if (v.toLowerCase().indexOf(prefixes[i].toLowerCase()) === 0) {
        return v.slice(prefixes[i].length).replace(/^[\s:]+/, '').trim();
      }
    }
    return v;
  }
  var r = { blocked: false, nombre: '', url: location.href };
  try {
    if (location.href.indexOf('/sorry/') >= 0 || document.querySelector('form#captcha-form, iframe[src*="recaptcha"]')) {
      r.blocked = true;
      return JSON.stringify(r);
    }
    r.nombre = txt(['h1.DUwDvf', 'h1.fontHeadlineLarge', 'div[role="main"] h1']);
    if (!r.nombre) {
      return JSON.stringify(r);
    }
    var block = txt(['div.F7nice']);
    var m = block.match(/(\d+[.,]\d)/);
    r.calificacion = m ? m[1].replace(',', '.') : '';
    var m2 = block.match(/\(([\d.,\s]+)\)/);
    r.resenas = m2 ? m2[1].replace(/[^\d]/g, '') : '';
    r.categoria = txt(['button.DkEaL', 'button[jsaction*="category"]']);
    r.direccion = clean(attr(['button[data-item-id="address"]'], 'aria-label'), ['Dirección', 'Address']);
    r.telefono = clean(attr(['button[data-item-id^="phone"]'], 'aria-label'), ['Teléfono', 'Phone']);
    r.sitio_web = attr(['a[data-item-id="authority"]'], 'href');
    r.horario = clean(attr(['div[aria-label*="Horario"]', 'div[aria-label*="Hours"]', 'button[data-item-id="oh"]'], 'aria-label'), ['Horario', 'Hours']).slice(0, 300);
    var c = location.href.match(/!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/) || location.href.match(/@(-?\d+\.\d+),(-?\d+\.\d+)/);
    r.coordenadas = c ? c[1] + ',' + c[2] : '';
    var main = (document.querySelector('div[role="main"]') || document.body).innerText.slice(0, 4000);
    r.cerrado = /Cerrado permanentemente|Permanently closed/i.test(main);
    if (/inaugurado recientemente|reci[eé]n inaugurado|recently opened|nueva apertura|pr[oó]xima apertura|opening soon|abre pronto/i.test(main)) {
      r.senales = 'recién inaugurado (Maps)';
    }
    var low = r.sitio_web.toLowerCase();
    if (low.indexOf('instagram.com/') >= 0) {
      r.instagram = r.sitio_web;
      r.sitio_web = '';
    } else if (low.indexOf('facebook.com/') >= 0) {
      r.facebook = r.sitio_web;
      r.sitio_web = '';
    } else if (low.indexOf('wa.me/') >= 0 || low.indexOf('whatsapp.com') >= 0) {
      var w = r.sitio_web.match(/(?:wa\.me\/|phone=)(\+?\d{7,16})/);
      r.whatsapp = w ? w[1] : '';
      r.sitio_web = '';
    }
    if (r.sitio_web.indexOf('google.com/url?') >= 0) {
      var q = r.sitio_web.match(/[?&]q=([^&]+)/);
      r.sitio_web = q ? decodeURIComponent(q[1]) : '';
    }
  } catch (e) {
    r.error = String(e);
  }
  return JSON.stringify(r);
})();
