const { JSDOM } = require('jsdom');
const fs = require('fs');
const path = require('path');
const js = fs.readFileSync(require('path').join(__dirname, '..', 'olz-prospectos', 'assets', 'admin.js'), 'utf8');
let n = 0, fails = 0;
const ok = (c, m) => { n++; if (!c) { fails++; console.log('FALLA: ' + m); } };

function load(file, opts = {}) {
  const html = fs.readFileSync(path.join(__dirname, file), 'utf8');
  const dom = new JSDOM(html, { runScripts: 'outside-only', url: 'https://olzmedia.com/wp-admin/admin.php' + (opts.hash || '') });
  if (opts.confirm !== undefined) dom.window.confirm = () => opts.confirm;
  dom.window.eval(js);
  return new Promise(r => {
    if (dom.window.document.readyState === 'complete') r(dom.window);
    else dom.window.addEventListener('load', () => setTimeout(() => r(dom.window), 0));
  });
}
const click = (w, el) => { const ev = new w.MouseEvent('click', { bubbles: true, cancelable: true }); el.dispatchEvent(ev); return ev.defaultPrevented; };

(async () => {
// Ajustes: pestañas y vista previa
let w = await load('out-settings.html');
const d = w.document;
ok(!d.getElementById('t-fuentes').hidden && d.getElementById('t-envio').hidden, 'pestaña inicial visible');
click(w, d.querySelector('[data-olzp-tab="t-plantillas"]'));
ok(d.getElementById('t-plantillas').hidden === false && d.getElementById('t-fuentes').hidden === true, 'cambia de pestaña');
ok(w.location.hash === '#t-plantillas', 'recuerda la pestaña en la URL');
const fs1 = d.querySelector('[data-olzp-preview]');
const prev = fs1.querySelector('[data-olzp-preview-out]');
ok(prev.textContent.includes('Veterinaria Patitas') && !prev.textContent.includes('{nombre}'), 'vista previa inicial con datos de ejemplo');
const subj = fs1.querySelector('input');
subj.value = 'Hola {nombre} de {ciudad} <b>x</b> {desconocida}';
subj.dispatchEvent(new w.Event('input', { bubbles: true }));
ok(prev.querySelector('strong').textContent === 'Hola Veterinaria Patitas de Bogotá <b>x</b> {desconocida}', 'actualiza en vivo, deja variables desconocidas');
ok(prev.querySelector('b') === null, 'no inyecta HTML en la vista previa');

w = await load('out-settings.html', { hash: '#t-buzon' });
ok(!w.document.getElementById('t-buzon').hidden && w.document.getElementById('t-fuentes').hidden, 'abre la pestaña del hash al cargar');

// Prospectos: seleccionar todo, confirmación, puntajes
w = await load('out-prospects.html', { confirm: false });
let all = w.document.querySelector('[data-olzp-check-all]');
all.checked = true; all.dispatchEvent(new w.Event('change', { bubbles: true }));
const boxes = [...w.document.querySelectorAll('input[name="ids[]"]')];
ok(boxes.length > 3 && boxes.every(b => b.checked), 'selecciona todos (' + boxes.length + ')');
all.checked = false; all.dispatchEvent(new w.Event('change', { bubbles: true }));
ok(boxes.every(b => !b.checked), 'deselecciona todos');
ok(click(w, w.document.querySelector('button[data-olzp-confirm]')) === true, 'cancelar confirmación bloquea la acción');
const scores = [...w.document.querySelectorAll('.olzp-score')];
ok(scores.every(s => /is-(high|mid|low)/.test(s.className)), 'colorea puntajes');
const hi = scores.find(s => +s.dataset.score >= 60);
ok(hi && hi.classList.contains('is-high'), 'puntaje alto en verde');

w = await load('out-prospects.html', { confirm: true });
ok(click(w, w.document.querySelector('button[data-olzp-confirm]')) === false, 'aceptar confirmación deja pasar');

// Cola: desplegar mensaje
w = await load('out-queue.html');
const btn = w.document.querySelector('[data-olzp-toggle]');
const box = w.document.getElementById(btn.getAttribute('data-olzp-toggle'));
ok(box.hidden, 'mensaje oculto al inicio');
click(w, btn);
ok(!box.hidden && box.textContent.includes('Hola'), 'despliega el mensaje');
click(w, btn);
ok(box.hidden, 'lo vuelve a ocultar');


// v1.1: pestañas nuevas, etiquetas legibles y auditoría
w = await load('out-settings.html');
click(w, w.document.querySelector('[data-olzp-tab="t-avisos"]'));
ok(!w.document.getElementById('t-avisos').hidden && w.document.getElementById('t-envio').hidden, 'pestaña Avisos');
click(w, w.document.querySelector('[data-olzp-tab="t-auditoria"]'));
ok(!w.document.getElementById('t-auditoria').hidden && w.document.getElementById('t-avisos').hidden, 'pestaña Auditoría');
ok(w.document.querySelectorAll('[data-olzp-tab]').length === 8, 'ocho pestañas (con Diseño y Contacto)');
w = await load('out-prospects.html');
const chips = [...w.document.querySelectorAll('.olzp-chip')].map(c => c.textContent);
ok(chips.includes('No apta para celular') && chips.includes('SSL vencido') && !chips.some(c => c.includes('_')), 'etiquetas legibles: ' + chips.slice(0,4).join(', '));
// Página de auditoría: el contador se dispara por JS a los 2,5 s
const ahtml = fs.readFileSync(path.join(__dirname, 'out-audit.html'), 'utf8');
const sent = [];
const adom = new JSDOM(ahtml, { runScripts: 'dangerously', url: 'https://olzmedia.com/auditoria/x/', beforeParse(win) { win.navigator.sendBeacon = (u) => { sent.push(u); return true; }; } });
ok(sent.length === 0, 'no cuenta la visita al instante');
await new Promise(r => setTimeout(r, 2700));
ok(sent.length === 1 && sent[0].includes('olzp_audit_view=web-lenta-nandu-') && /k=[a-f0-9]{20}/.test(sent[0]), 'registra la visita a los 2,5 s');
ok(adom.window.document.querySelector('.phone img').getAttribute('src').endsWith('.jpg'), 'muestra la captura');

// v1.4: diseño de correos con vista previa en vivo
w = await load('out-settings.html');
const form = w.document.querySelector('form.olzp-form');
const calls = [];
form.requestSubmit = (b) => calls.push(b && b.name);
const pbox = w.document.querySelector('[data-olzp-preview-for]');
ok(pbox.hidden, 'vista previa oculta fuera de Diseño');
click(w, w.document.querySelector('[data-olzp-tab="t-diseno"]'));
await new Promise(r => setTimeout(r, 30));
ok(!pbox.hidden && calls.length === 1 && calls[0] === 'olzp_preview', 'al abrir Diseño carga la vista previa');
const pick = w.document.querySelector('[data-olzp-color="s[brand_color]"]');
pick.value = '#2b59c3'; pick.dispatchEvent(new w.Event('input', { bubbles: true }));
ok(w.document.querySelector('input[name="s[brand_color]"]').value === '#2B59C3', 'el selector de color llena el campo');
const nameIn = w.document.querySelector('input[name="s[brand_name]"]');
nameIn.value = 'A'; nameIn.dispatchEvent(new w.Event('input', { bubbles: true }));
nameIn.value = 'AB'; nameIn.dispatchEvent(new w.Event('input', { bubbles: true }));
await new Promise(r => setTimeout(r, 900));
ok(calls.length === 2, 'agrupa los cambios seguidos en una sola actualización (' + calls.length + ')');
click(w, w.document.querySelector('[data-olzp-tab="t-plantillas"]'));
ok(!pbox.hidden, 'la vista previa también se ve en Plantillas');
click(w, w.document.querySelector('[data-olzp-tab="t-envio"]'));
ok(pbox.hidden, 'y se oculta en las demás pestañas');
const mob = w.document.querySelector('[data-olzp-preview-mobile]');
mob.checked = true; mob.dispatchEvent(new w.Event('change', { bubbles: true }));
ok(w.document.querySelector('.olzp-frame-wrap').classList.contains('is-mobile'), 'vista de celular');
ok(w.document.querySelector('.olzp-default-submit').compareDocumentPosition(w.document.querySelector('[data-olzp-preview-btn]')) & 4, 'Enter guarda (el botón por defecto va antes que el de vista previa)');

// v1.5: nichos y panel en vivo
w = await load('out-campaigns.html');
const D = w.document;
const nbox = D.querySelector('[data-olzp-nichepick]');
const nchk = nbox.querySelectorAll('input[name="niches[]"]');
ok(nchk.length >= 24 && nbox.querySelectorAll('fieldset').length >= 6, 'nichos con casillas agrupados por sector');
const chg = (el) => el.dispatchEvent(new w.Event('change', { bubbles: true }));
const vetc = nbox.querySelector('input[value="veterinarias"]'); vetc.checked = true; chg(vetc);
const odo = nbox.querySelector('input[value="odontologos"]'); odo.checked = true; chg(odo);
ok(/^2 nichos: Veterinarias y pet shops, Odontólogos/.test(D.querySelector('[data-olzp-niche-info]').textContent), 'cuenta los nichos marcados');
ok(D.querySelector('[data-olzp-niche-other]').hidden, 'oculta el campo libre');
ok(D.querySelector('[data-olzp-estimate]').hidden, 'sin ciudades no hay estimación');
const ctry = D.querySelector('[data-olzp-country]'); ctry.value = 'colombia'; chg(ctry);
['Ibagué, Tolima, Colombia', 'Bogotá, Bogotá D.C., Colombia'].forEach(v => { const c = D.querySelector('input[name="locs[]"][value="' + v + '"]'); if (c) { c.checked = true; chg(c); } });
const est = D.querySelector('[data-olzp-estimate]');
// 10 km con celdas de 3 km = 45 puntos (igual que PHP); vet 3 + odonto 3 formas = 6 × 2 ciudades × 37
ok(!est.hidden && est.textContent.startsWith('2 nicho(s) × 2 ciudad(es) = 4 campaña(s) · ≈ 540 búsquedas (45 punto(s) por ciudad)'), 'estima campañas y búsquedas: ' + est.textContent);
const mov = D.querySelector('input[name="src_movil"]'); mov.checked = true; chg(mov);
ok(/en el teléfono ≈ \d+ h/.test(est.textContent), 'estima horas en el teléfono: ' + est.textContent);
const rad = D.querySelector('input[name="radius_km"]'); rad.value = '3'; rad.dispatchEvent(new w.Event('input', { bubbles: true }));
ok(est.textContent.includes('≈ 108 búsquedas (9 punto(s)'), 'recalcula al cambiar el radio: ' + est.textContent);
click(w, D.querySelector('[data-olzp-niche-all]'));
ok(nbox.querySelectorAll('input[name="niches[]"]:checked').length === nchk.length - 1, 'marcar todos (menos «Otro»)');
click(w, D.querySelector('[data-olzp-niche-none]'));
ok(nbox.querySelectorAll('input[name="niches[]"]:checked').length === 0 && est.hidden, 'desmarcar todo');
const otroc = nbox.querySelector('[data-olzp-niche-otro]'); otroc.checked = true; chg(otroc);
const other = D.querySelector('[data-olzp-niche-other]');
ok(!other.hidden && other.querySelector('input').required, 'con "Otro" pide escribir el tipo de negocio');

const dash = fs.readFileSync(path.join(__dirname, 'out-dashboard.html'), 'utf8');
const reqs = [];
const payload = (n) => ({ success: true, data: { state: 'trabajando', stage: 'enviando', label: 'Enviando correos', text: 'Enviando correo inicial a Vet <a@b.com>', meta: 'Enviando en horario: 3 de 40 hoy.', found_today: 12, scanned_today: 9, sent_today: '3 / 40', queue_ready: 5, last_id: 9000 + n, logs: [{ id: 9000 + n, level: 'envio', message: 'Correo enviado a Vet ' + n, time: '10:0' + n }] } });
let call = 0;
const ddom = new JSDOM(dash, { runScripts: 'outside-only', url: 'https://olzmedia.com/wp-admin/admin.php?page=olzp' });
ddom.window.olzpLive = { ajax: 'https://olzmedia.com/wp-admin/admin-ajax.php', nonce: 'abc' };
ddom.window.fetch = (u, o) => { reqs.push([u, o]); call++; return Promise.resolve({ json: () => Promise.resolve(payload(call)) }); };
ddom.window.eval(js);
await new Promise(r => setTimeout(r, 60));
const dd = ddom.window.document;
ok(reqs[0][0].includes('action=olzp_live') && reqs[0][0].includes('nonce=abc') && /after=\d+/.test(reqs[0][0]), 'consulta el estado en vivo');
ok(dd.querySelector('[data-live-label]').textContent === 'Enviando correos' && dd.querySelector('[data-live-state]').classList.contains('is-trabajando'), 'muestra que está enviando');
ok(dd.querySelector('[data-live-text]').textContent.includes('a@b.com') && dd.querySelector('[data-live-k="sent_today"]').textContent === '3 / 40', 'detalle y contadores');
const pill = dd.querySelector('[data-olzp-live-pill]');
ok(pill.classList.contains('is-trabajando') && pill.textContent.includes('Enviando correos…'), 'indicador en el encabezado');
const first = dd.querySelector('[data-live-feed] li');
ok(first.textContent.includes('Correo enviado a Vet 1') && first.classList.contains('olzp-log-envio'), 'agrega la actividad nueva arriba');
await ddom.window.OLZP.livePoll();
const items = [...dd.querySelectorAll('[data-live-feed] li')].map(l => l.textContent);
ok(items[0].includes('Vet 2') && items[1].includes('Vet 1') && items.filter(t => t.includes('Vet 1')).length === 1, 'sin repetir, lo más nuevo primero');
const runBtn = dd.querySelector('[data-olzp-run]');
runBtn.click();
ok(runBtn.disabled && runBtn.textContent === 'Trabajando…', 'el botón muestra que está trabajando');
const post = reqs.find(r => r[1] && r[1].method === 'POST');
ok(post && String(post[1].body).includes('action=olzp_run_tick') && String(post[1].body).includes('nonce=abc'), 'lanza el ciclo sin recargar la página');
await new Promise(r => setTimeout(r, 60));
ok(!runBtn.disabled && runBtn.textContent === 'Ejecutar un ciclo ahora', 'y vuelve a quedar disponible al terminar');

// v1.6: seguimiento y ficha
w = await load('out-queue.html');
ok(w.document.querySelectorAll('.olzp-chipbtn').length === 8 && w.document.querySelector('.olzp-chipbtn.is-on').textContent === 'Todos', 'filtros rápidos por estado');
ok(w.document.querySelector('select[name="niche"] optgroup') && w.document.querySelector('input[name="desde"][type="date"]'), 'filtros por nicho y fechas');
const opened = [...w.document.querySelectorAll('.olzp-track tbody tr')].find(tr => tr.textContent.includes('Vet Seguimiento'));
ok(opened && opened.textContent.includes('Abierto 2 veces') && opened.textContent.includes('Última'), 'muestra veces y horas de apertura');
ok(opened.querySelector('a[href*="ver="]'), 'enlace a la ficha del negocio');
w = await load('out-detalle.html');
const tl = [...w.document.querySelectorAll('.olzp-timeline li')].map(l => l.textContent);
ok(tl.length >= 5 && tl[0].includes('diagnóstico') && tl.some(t => t.includes('Abrió el correo')) && tl.some(t => t.includes('Encontrado en')), 'ficha con historial completo');
ok(w.document.querySelector('textarea[name="notes"]') && w.document.querySelector('select[name="status"]'), 'notas y cambio de estado');

// v1.6.1: eliminar / resetear
w = await load('out-dashboard.html');
const dlg = w.document.getElementById('olzp-reset');
ok(dlg && !dlg.open, 'el diálogo empieza cerrado');
click(w, w.document.querySelector('[data-olzp-open="olzp-reset"]'));
ok(dlg.open, 'el botón Eliminar / resetear abre el diálogo');
const word = dlg.querySelector('[data-olzp-confirm-word]');
const go = dlg.querySelector('[data-olzp-confirm-btn]');
ok(go.disabled, 'no deja borrar sin confirmar');
word.value = 'borrar'; word.dispatchEvent(new w.Event('input', { bubbles: true }));
ok(go.disabled, 'tiene que ser BORRAR exacto');
word.value = 'BORRAR'; word.dispatchEvent(new w.Event('input', { bubbles: true }));
ok(!go.disabled, 'con BORRAR se habilita');
ok(dlg.querySelector('input[name="r_keep"]').checked && !dlg.querySelector('input[name="r_settings"]').checked, 'por defecto conserva la lista de no contactar y los ajustes');
click(w, dlg.querySelector('[data-olzp-close]'));
ok(!dlg.open, 'Cancelar cierra sin borrar');

// v1.7: selector de ubicaciones
w = await load('out-campaigns.html');
const lp = w.document.querySelector('[data-olzp-locpick]');
const cs = lp.querySelector('[data-olzp-country]');
ok([...cs.options].map(o => o.textContent).join('|') === 'Elige un país…|Venezuela|Colombia|Panamá|España', 'lista de países');
ok([...lp.querySelectorAll('.olzp-loc-country')].every(c => c.hidden), 'estados ocultos hasta elegir país');
cs.value = 'colombia'; cs.dispatchEvent(new w.Event('change', { bubbles: true }));
const co = lp.querySelector('[data-country="colombia"]');
ok(!co.hidden && lp.querySelector('[data-country="venezuela"]').hidden, 'muestra los departamentos de Colombia');
const tol = [...co.querySelectorAll('fieldset')].find(f => f.querySelector('legend').textContent === 'Tolima');
ok(tol && tol.querySelector('.is-capital').textContent.includes('Ibagué') && tol.querySelector('.is-capital small').textContent === 'capital', 'Tolima con su capital Ibagué');
const ib = tol.querySelector('input[value="Ibagué, Tolima, Colombia"]');
ib.checked = true; ib.dispatchEvent(new w.Event('change', { bubbles: true }));
ok(lp.querySelector('[data-olzp-loc-count]').textContent.startsWith('1 ciudad marcada → se creará 1 campaña: Ibagué'), 'cuenta las campañas que se crearán');
click(w, lp.querySelector('[data-olzp-loc="capitales"]'));
const nCap = co.querySelectorAll('input[data-capital="1"]').length;
ok(co.querySelectorAll('input[name="locs[]"]:checked').length === nCap && nCap === 33, 'marcar todas las capitales (' + nCap + ')');
ok(lp.querySelector('[data-olzp-loc-count]').textContent.includes('son muchas'), 'avisa cuando son muchas');
const more = lp.querySelector('[data-olzp-loc-more]');
ok(!lp.classList.contains('show-more'), 'otras ciudades ocultas por defecto');
more.checked = true; more.dispatchEvent(new w.Event('change', { bubbles: true }));
ok(lp.classList.contains('show-more'), 'muestra otras ciudades grandes');
click(w, lp.querySelector('[data-olzp-loc="ninguna"]'));
ok(co.querySelectorAll('input[name="locs[]"]:checked').length === 0 && lp.querySelector('[data-olzp-loc-count]').textContent === 'Ninguna ciudad marcada.', 'desmarcar todo');

console.log(`\n${n} pruebas JS, ${fails} fallas`);
process.exit(fails ? 1 : 0);
})();
