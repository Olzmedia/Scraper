const { JSDOM } = require('jsdom');
const fs = require('fs');
const js = fs.readFileSync(require('path').join(__dirname, '..', 'app', 'src', 'main', 'assets', 'olz_ddg.js'), 'utf8');
let n = 0, f = 0; const ok = (c, m) => { n++; if (!c) { f++; console.log('FALLA: ' + m); } };
const run = (html) => { const d = new JSDOM(html, { runScripts: 'outside-only', url: 'https://html.duckduckgo.com/html/?q=x' }); return JSON.parse(d.window.eval(js)); };
const normal = `<html><body><div id="links">
<div class="result results_links results_links_deep result--ad"><div class="links_main"><h2 class="result__title"><a class="result__a" href="https://duckduckgo.com/y.js?ad_domain=ads.com">Anuncio</a></h2><a class="result__snippet">Compre ya</a></div></div>
<div class="result results_links results_links_deep web-result"><div class="links_main links_deep result__body"><h2 class="result__title"><a rel="nofollow" class="result__a" href="//duckduckgo.com/l/?uddg=https%3A%2F%2Fwww.elfogon.com.co%2Fcontacto&amp;rut=abc">Contacto - Restaurante El Fogón</a></h2><div class="result__extras"><a class="result__url" href="//duckduckgo.com/l/?uddg=https%3A%2F%2Fwww.elfogon.com.co%2Fcontacto">elfogon.com.co/contacto</a></div><a class="result__snippet" href="#">Escríbanos a <b>reservas@elfogon.com.co</b> o llame al 300 123 4567.</a></div></div>
<div class="result results_links web-result"><div class="links_main result__body"><h2 class="result__title"><a class="result__a" href="https://www.facebook.com/elfogon">El Fogón | Facebook</a></h2><a class="result__snippet">Restaurante típico en Ibagué.</a></div></div>
</div></body></html>`;
let r = run(normal);
ok(r.ready && !r.blocked && r.organic.length === 2, 'normal: 2 resultados sin el anuncio');
ok(r.organic[0].link === 'https://www.elfogon.com.co/contacto' && r.organic[0].title === 'Contacto - Restaurante El Fogón' && /reservas@elfogon\.com\.co/.test(r.organic[0].snippet), 'decodifica el enlace y trae el correo del texto');
ok(r.organic[1].link === 'https://www.facebook.com/elfogon', 'enlaces directos también');
const lite = `<html><body><table><tr><td><a rel="nofollow" href="//duckduckgo.com/l/?uddg=https%3A%2F%2Fspa.com%2F" class="result-link">Spa Aurora</a></td></tr><tr><td class="result-snippet">info@spa.com · Ibagué</td></tr></table></body></html>`;
r = run(lite);
ok(r.organic.length === 1 && r.organic[0].link === 'https://spa.com/' && /info@spa\.com/.test(r.organic[0].snippet), 'versión lite');
r = run('<html><body><div class="anomaly-modal"><p>Unfortunately, bots use DuckDuckGo too.</p></div></body></html>');
ok(r.blocked, 'detecta verificación');
r = run('<html><body><div class="no-results">No results found for x</div></body></html>');
ok(r.ready && !r.blocked && r.organic.length === 0, 'sin resultados: listo y vacío');
r = run('<html><body><p>cargando</p></body></html>');
ok(!r.ready, 'cargando: espera');
console.log(n + ' pruebas DDG, ' + f + ' fallas');
process.exitCode = f ? 1 : 0;
