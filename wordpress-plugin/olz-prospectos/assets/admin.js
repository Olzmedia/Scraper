/* OLZ Prospectos — panel */
(function () {
	'use strict';

	var SAMPLE = {
		nombre: 'Veterinaria Patitas',
		ciudad: 'Bogotá',
		rubro: 'Veterinaria',
		web: 'patitas.com',
		resenas: '42',
		problemas: '• El certificado de seguridad (SSL) venció\n• No está adaptada a celulares\n• Tarda 9 segundos en cargar',
		num_problemas: '3',
		resumen_wa: 'Revisé su web y encontré que el certificado de seguridad venció.',
		firma: 'Claudio Useche\nOLZ Media · olzmedia.com',
		remitente: 'Claudio Useche',
		rubro_lc: 'restaurantes',
		con_resenas: ' (con 42 reseñas)',
		asunto: 'Veterinaria Patitas: encontré 3 detalles que le restan clientes en su web'
	};

	function render(tpl) {
		return String(tpl || '').replace(/\{([a-z_]+)\}/g, function (m, k) {
			return Object.prototype.hasOwnProperty.call(SAMPLE, k) ? SAMPLE[k] : m;
		});
	}

	function updatePreview(fs) {
		var inputs = fs.querySelectorAll('input, textarea');
		var out = fs.querySelector('[data-olzp-preview-out]');
		if (!out || inputs.length < 2) { return; }
		out.textContent = '';
		var subj = document.createElement('strong');
		subj.textContent = render(inputs[0].value);
		var body = document.createElement('div');
		body.textContent = render(inputs[1].value);
		out.appendChild(subj);
		out.appendChild(body);
	}

	var previewTimer = null;
	var previewLoaded = false;

	function requestPreview(delay) {
		var btn = document.querySelector('[data-olzp-preview-btn]');
		if (!btn) { return; }
		clearTimeout(previewTimer);
		previewTimer = setTimeout(function () {
			var form = btn.form;
			previewLoaded = true;
			if (form && typeof form.requestSubmit === 'function') {
				try { form.requestSubmit(btn); return; } catch (err) { /* jsdom u otros */ }
			}
			btn.click();
		}, typeof delay === 'number' ? delay : 700);
	}

	function showTab(nav, id) {
		var links = nav.querySelectorAll('[data-olzp-tab]');
		for (var i = 0; i < links.length; i++) {
			var target = document.getElementById(links[i].getAttribute('data-olzp-tab'));
			var on = links[i].getAttribute('data-olzp-tab') === id;
			links[i].classList.toggle('is-active', on);
			if (target) { target.hidden = !on; }
		}
		var boxes = document.querySelectorAll('[data-olzp-preview-for]');
		for (var j = 0; j < boxes.length; j++) {
			var show = (' ' + boxes[j].getAttribute('data-olzp-preview-for') + ' ').indexOf(' ' + id + ' ') !== -1;
			boxes[j].hidden = !show;
			if (show && !previewLoaded) { requestPreview(0); }
		}
	}

	function locRefresh(root, el) {
		var pick = root.querySelector('[data-olzp-locpick]');
		if (!pick) { return; }
		var sel = pick.querySelector('[data-olzp-country]');
		if (el && el === sel) {
			pick.querySelectorAll('.olzp-loc-country').forEach(function (c) { c.hidden = c.getAttribute('data-country') !== sel.value; });
		}
		var more = pick.querySelector('[data-olzp-loc-more]');
		pick.classList.toggle('show-more', !!(more && more.checked));
		var checked = pick.querySelectorAll('input[name="locs[]"]:checked');
		var n = checked.length;
		var out = pick.querySelector('[data-olzp-loc-count]');
		if (out) {
			if (!n) {
				out.textContent = 'Ninguna ciudad marcada.';
			} else {
				var names = Array.prototype.slice.call(checked, 0, 6).map(function (c) { return c.value.split(',')[0]; });
				out.textContent = n + (n === 1 ? ' ciudad marcada' : ' ciudades marcadas') + ' → se ' + (n === 1 ? 'creará 1 campaña' : 'crearán ' + n + ' campañas') + ': ' + names.join(', ') + (n > 6 ? '…' : '') + (n > 15 ? ' (son muchas: avanzarán de a poco según tu límite diario de consultas)' : '');
			}
			out.classList.toggle('is-on', n > 0);
		}
	}

	function variantsOf(text) {
		return (text || '').split(',').map(function (x) { return x.trim(); }).filter(function (x) { return x; });
	}

	// Misma cuenta que olzp_grid_points(): celdas dentro del radio, máximo 80.
	function gridCells(radius, step, grid) {
		if (!grid) { return 1; }
		var r = Math.max(0.5, radius || 0), st = Math.max(0.5, step || 3), n = Math.floor(r / st), c = 1;
		for (var y = -n; y <= n; y++) {
			for (var x = -n; x <= n; x++) {
				if (!x && !y) { continue; }
				if (Math.sqrt(x * st * x * st + y * st * y * st) <= r + st / 2) { c++; }
			}
		}
		return Math.min(80, c);
	}

	function nicheRefresh(root, el) {
		var pick = root.querySelector('[data-olzp-nichepick]');
		if (!pick) { return; }
		var otro = pick.querySelector('[data-olzp-niche-otro]');
		var other = pick.querySelector('[data-olzp-niche-other]');
		if (other && otro) {
			other.hidden = !otro.checked;
			var inp = other.querySelector('input');
			if (inp) { inp.required = otro.checked; if (el === otro && otro.checked) { inp.focus(); } }
		}
		pick.querySelectorAll('[data-olzp-niche-group]').forEach(function (g) {
			var fs = g.closest('fieldset');
			var all = fs ? fs.querySelectorAll('input[name="niches[]"]') : [];
			var on = fs ? fs.querySelectorAll('input[name="niches[]"]:checked').length : 0;
			g.checked = all.length > 0 && on === all.length;
			g.indeterminate = on > 0 && on < all.length;
		});
		var checked = pick.querySelectorAll('input[name="niches[]"]:checked');
		var info = pick.querySelector('[data-olzp-niche-info]');
		if (info) {
			var names = Array.prototype.map.call(checked, function (c) { return c.parentNode.textContent.trim(); });
			info.textContent = checked.length ? checked.length + (checked.length === 1 ? ' nicho: ' : ' nichos: ') + names.slice(0, 6).join(', ') + (names.length > 6 ? '…' : '') : 'Ningún nicho marcado. Cada nicho ya trae varias formas de buscar.';
			info.classList.toggle('is-on', checked.length > 0);
		}
		estimate(root);
	}

	function estimate(root) {
		var out = root.querySelector('[data-olzp-estimate]');
		var pick = root.querySelector('[data-olzp-nichepick]');
		if (!out || !pick) { return; }
		var form = out.closest('form') || root;
		var niches = pick.querySelectorAll('input[name="niches[]"]:checked');
		var cities = form.querySelectorAll('input[name="locs[]"]:checked').length;
		var manual = form.querySelector('textarea[name="locations"]');
		if (manual) { cities += manual.value.split(/\n/).filter(function (x) { return x.trim(); }).length; }
		var variants = 0;
		Array.prototype.forEach.call(niches, function (c) {
			if (c.value === 'otro') {
				var k = form.querySelector('input[name="keyword"]');
				variants += variantsOf(k ? k.value : '').length || 1;
			} else {
				variants += variantsOf(c.getAttribute('data-searches')).length;
			}
		});
		if (!niches.length || !cities) { out.hidden = true; return; }
		var num = function (n) { var f = form.querySelector('[name="' + n + '"]'); return f ? parseFloat(f.value) : 0; };
		var gridEl = form.querySelector('input[name="grid"]');
		var cells = gridCells(num('radius_km'), num('step_km'), gridEl && gridEl.checked);
		var camps = niches.length * cities;
		var total = variants * cities * cells;
		var txt = niches.length + ' nicho(s) × ' + cities + ' ciudad(es) = ' + camps + ' campaña(s) · ≈ ' + total.toLocaleString('es') + ' búsquedas (' + cells + ' punto(s) por ciudad)';
		var mov = form.querySelector('input[name="src_movil"]');
		if (mov && mov.checked) {
			var hours = Math.round(total * 2.5 / 60);
			txt += ' · en el teléfono ≈ ' + (hours < 48 ? hours + ' h' : Math.round(hours / 24) + ' días') + ' sin parar';
		}
		txt += ' · hasta ≈ ' + (total * 60).toLocaleString('es') + ' negocios';
		if (camps > 5000) { txt += ' · se crean como máximo 5.000 campañas por vez'; }
		out.textContent = txt;
		out.hidden = false;
	}

	function inPreviewScope(el) {
		return !!(el.closest && (el.closest('#t-diseno') || el.closest('#t-plantillas') || el.hasAttribute('data-olzp-preview-type')));
	}

	function init(root) {
		root = root || document;

		root.addEventListener('change', function (e) {
			if (e.target.hasAttribute && e.target.hasAttribute('data-olzp-niche-group')) {
				var fs = e.target.closest('fieldset');
				if (fs) { fs.querySelectorAll('input[name="niches[]"]').forEach(function (cb) { cb.checked = e.target.checked; }); }
				nicheRefresh(root, null);
				estimate(root);
				return;
			}
			var el = e.target;
			if (el.hasAttribute && (el.hasAttribute('data-olzp-country') || el.hasAttribute('data-olzp-loc-more') || (el.name === 'locs[]'))) {
				locRefresh(root, el);
				estimate(root);
				return;
			}
			if (el.name === 'niches[]' || (el.hasAttribute && el.hasAttribute('data-olzp-est')) || (el.name === 'keyword' && el.closest && el.closest('[data-olzp-nichepick]')) || el.name === 'src_movil') {
				nicheRefresh(root, el);
				return;
			}
			if (el.hasAttribute && el.hasAttribute('data-olzp-preview-mobile')) {
				var wrap = root.querySelector('.olzp-frame-wrap');
				if (wrap) { wrap.classList.toggle('is-mobile', el.checked); }
				return;
			}
			if (el.hasAttribute && (inPreviewScope(el) || el.hasAttribute('data-olzp-color'))) { requestPreview(); }
			if (el.hasAttribute && el.hasAttribute('data-olzp-check-all')) {
				var name = el.getAttribute('data-olzp-check-all');
				var form = el.closest('form') || root;
				var boxes = form.querySelectorAll('input[type="checkbox"][name="' + name + '"]');
				for (var i = 0; i < boxes.length; i++) { boxes[i].checked = el.checked; }
			}
		});

		root.addEventListener('input', function (e) {
			var fs = e.target.closest && e.target.closest('[data-olzp-preview]');
			if (fs) { updatePreview(fs); }
			var t = e.target;
			if (t.hasAttribute && (t.hasAttribute('data-olzp-est') || t.name === 'locations' || (t.name === 'keyword' && t.closest && t.closest('[data-olzp-nichepick]')))) { estimate(root); }
			if (t.hasAttribute && t.hasAttribute('data-olzp-color')) {
				var txt = root.querySelector('input[name="' + t.getAttribute('data-olzp-color') + '"]');
				if (txt) { txt.value = t.value.toUpperCase(); }
			} else if (t.name && /^s\[(brand_color|accent_color)\]$/.test(t.name) && /^#[0-9a-f]{6}$/i.test(t.value)) {
				var pick = root.querySelector('[data-olzp-color="' + t.name + '"]');
				if (pick) { pick.value = t.value; }
			}
			if (inPreviewScope(t)) { requestPreview(); }
			if (t.hasAttribute && t.hasAttribute('data-olzp-confirm-word')) {
				var go = t.form ? t.form.querySelector('[data-olzp-confirm-btn]') : null;
				if (go) { go.disabled = t.value.trim() !== t.getAttribute('data-olzp-confirm-word'); }
			}
		});

		root.addEventListener('click', function (e) {
			var locBtn = e.target.closest ? e.target.closest('[data-olzp-loc]') : null;
			if (locBtn) {
				var pick = locBtn.closest('[data-olzp-locpick]');
				var shown = pick ? pick.querySelector('.olzp-loc-country:not([hidden])') : null;
				if (!shown) { return; }
				var mode = locBtn.getAttribute('data-olzp-loc');
				shown.querySelectorAll('input[name="locs[]"]').forEach(function (cb) {
					cb.checked = mode === 'capitales' ? (cb.getAttribute('data-capital') === '1' || cb.checked) : false;
				});
				locRefresh(root, null);
				estimate(root);
				return;
			}
			var nBtn = e.target.closest ? e.target.closest('[data-olzp-niche-all],[data-olzp-niche-none]') : null;
			if (nBtn) {
				var np = nBtn.closest('[data-olzp-nichepick]');
				if (!np) { return; }
				var all = nBtn.hasAttribute('data-olzp-niche-all');
				np.querySelectorAll('input[name="niches[]"]').forEach(function (cb) { cb.checked = all && cb.value !== 'otro'; });
				nicheRefresh(root, null);
				return;
			}
			var dlgBtn = e.target.closest ? e.target.closest('[data-olzp-open],[data-olzp-close]') : null;
			if (dlgBtn) {
				if (dlgBtn.hasAttribute('data-olzp-open')) {
					var dlg = document.getElementById(dlgBtn.getAttribute('data-olzp-open'));
					if (dlg) { if (typeof dlg.showModal === 'function') { dlg.showModal(); } else { dlg.setAttribute('open', ''); } }
				} else {
					var d = dlgBtn.closest('dialog');
					if (d) { if (typeof d.close === 'function') { d.close(); } else { d.removeAttribute('open'); } }
				}
				return;
			}
			var el = e.target.closest ? e.target.closest('[data-olzp-confirm],[data-olzp-toggle],[data-olzp-tab]') : null;
			if (!el) { return; }
			if (el.hasAttribute('data-olzp-confirm')) {
				if (!window.confirm(el.getAttribute('data-olzp-confirm'))) { e.preventDefault(); }
				return;
			}
			if (el.hasAttribute('data-olzp-toggle')) {
				var box = document.getElementById(el.getAttribute('data-olzp-toggle'));
				if (box) { box.hidden = !box.hidden; }
				return;
			}
			if (el.hasAttribute('data-olzp-tab')) {
				e.preventDefault();
				var nav = el.closest('[data-olzp-tabs]');
				var id = el.getAttribute('data-olzp-tab');
				showTab(nav, id);
				try { window.history.replaceState(null, '', '#' + id); } catch (err) { /* ignore */ }
			}
		});

		var nav = root.querySelector('[data-olzp-tabs]');
		if (nav && window.location.hash) {
			var wanted = window.location.hash.slice(1);
			if (nav.querySelector('[data-olzp-tab="' + wanted + '"]')) { showTab(nav, wanted); }
		}

		var fss = root.querySelectorAll('[data-olzp-preview]');
		for (var j = 0; j < fss.length; j++) { updatePreview(fss[j]); }

		var scores = root.querySelectorAll('.olzp-score[data-score]');
		for (var k = 0; k < scores.length; k++) {
			var s = parseInt(scores[k].getAttribute('data-score'), 10) || 0;
			scores[k].classList.add(s >= 60 ? 'is-high' : (s >= 30 ? 'is-mid' : 'is-low'));
		}
	}


	/* ───── Panel en vivo ───── */
	var liveTimer = null;
	var liveBusy = false;

	function liveUrl(action, extra) {
		var cfg = window.olzpLive || {};
		var u = (cfg.ajax || '') + '?action=' + action + '&nonce=' + encodeURIComponent(cfg.nonce || '');
		return u + (extra || '');
	}

	function liveApply(d) {
		var pill = document.querySelector('[data-olzp-live-pill]');
		if (pill) {
			pill.className = 'olzp-live-pill is-' + d.state;
			var span = pill.querySelector('span');
			if (span) { span.textContent = d.state === 'trabajando' ? d.label + '…' : d.label; }
			pill.title = d.text || d.label;
		}
		var box = document.querySelector('[data-olzp-live]');
		if (!box) { return; }
		var st = box.querySelector('[data-live-state]');
		if (st) { st.className = 'olzp-live-state is-' + d.state; }
		var set = function (sel, val) { var el = box.querySelector(sel); if (el) { el.textContent = val; } };
		set('[data-live-label]', d.label);
		set('[data-live-text]', d.text || '');
		set('[data-live-meta]', d.meta || '');
		['found_today', 'scanned_today', 'sent_today', 'queue_ready'].forEach(function (k) { set('[data-live-k="' + k + '"]', String(d[k])); });
		var now = new Date();
		set('[data-live-updated]', 'actualizado ' + ('0' + now.getHours()).slice(-2) + ':' + ('0' + now.getMinutes()).slice(-2) + ':' + ('0' + now.getSeconds()).slice(-2));
		var feed = box.querySelector('[data-live-feed]');
		if (feed && d.logs && d.logs.length) {
			var last = parseInt(feed.getAttribute('data-last-id'), 10) || 0;
			var empty = feed.querySelector('.olzp-log-empty');
			if (empty) { empty.parentNode.removeChild(empty); }
			d.logs.slice().reverse().forEach(function (l) {
				if (l.id <= last) { return; }
				var li = document.createElement('li');
				li.className = 'olzp-log-' + l.level + ' is-new';
				var t = document.createElement('time');
				t.textContent = l.time;
				li.appendChild(t);
				li.appendChild(document.createTextNode(' ' + l.message));
				feed.insertBefore(li, feed.firstChild);
				last = Math.max(last, l.id);
			});
			feed.setAttribute('data-last-id', String(last));
			while (feed.children.length > 60) { feed.removeChild(feed.lastChild); }
		}
	}

	function livePoll() {
		if (liveBusy || !window.olzpLive || typeof window.fetch !== 'function') { return Promise.resolve(); }
		var feed = document.querySelector('[data-live-feed]');
		var after = feed ? (parseInt(feed.getAttribute('data-last-id'), 10) || 0) : 0;
		liveBusy = true;
		return window.fetch(liveUrl('olzp_live', '&after=' + after), { credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (j) { if (j && j.success) { liveApply(j.data); } })
			.catch(function () { /* sin conexión: se reintenta */ })
			.then(function () { liveBusy = false; });
	}

	function liveStart() {
		if (!window.olzpLive || !document.querySelector('[data-olzp-live-pill],[data-olzp-live]')) { return; }
		livePoll();
		clearInterval(liveTimer);
		liveTimer = setInterval(function () {
			if (!document.hidden) { livePoll(); }
		}, 4000);
		var btn = document.querySelector('[data-olzp-run]');
		if (btn) {
			btn.addEventListener('click', function () {
				btn.disabled = true;
				var old = btn.textContent;
				btn.textContent = 'Trabajando…';
				var body = new window.URLSearchParams();
				body.append('action', 'olzp_run_tick');
				body.append('nonce', (window.olzpLive || {}).nonce || '');
				var fast = setInterval(livePoll, 1500);
				window.fetch((window.olzpLive || {}).ajax, { method: 'POST', credentials: 'same-origin', body: body })
					.catch(function () {})
					.then(function () {
						clearInterval(fast);
						btn.disabled = false;
						btn.textContent = old;
						livePoll();
					});
			});
		}
	}

	// «Contactar hoy»: tocar WhatsApp/Llamar/Correo resalta «¿Cómo te fue?»; el resultado se guarda y la tarjeta sale.
	function todayInit(root) {
		var box = root.querySelector('[data-olzp-today]');
		if (!box || box.getAttribute('data-ready')) { return; }
		box.setAttribute('data-ready', '1');
		var left = box.querySelector('[data-olzp-today-left]');

		function showError(c, text) {
			var er = c.querySelector('.tc-err') || c.appendChild(document.createElement('p'));
			er.className = 'tc-err';
			er.textContent = text;
		}
		function finish(c, n) {
			c.classList.add('is-done');
			setTimeout(function () { if (c.parentNode) { c.parentNode.removeChild(c); } }, 250);
			var count = box.querySelectorAll('.olzp-tcard:not(.is-done)').length;
			if (left) { left.textContent = String(count); }
			if (!count && !box.querySelector('.olzp-today-empty')) {
				var empty = document.createElement('div');
				empty.className = 'olzp-box olzp-today-empty';
				empty.innerHTML = '<h2>¡Todo al día! 🎉</h2><p>Lo nuevo aparece aquí solo.</p>';
				box.appendChild(empty);
			}
		}
		function post(c, fields, done) {
			if (c.classList.contains('is-saving')) { return; }
			c.classList.add('is-saving');
			var old = c.querySelector('.tc-err');
			if (old) { old.parentNode.removeChild(old); }
			var body = new window.URLSearchParams();
			body.append('nonce', box.getAttribute('data-nonce'));
			body.append('id', c.getAttribute('data-id'));
			Object.keys(fields).forEach(function (k) { body.append(k, fields[k]); });
			window.fetch(box.getAttribute('data-ajax'), { method: 'POST', credentials: 'same-origin', body: body })
				.then(function (r) { return r.json(); })
				.then(function (j) {
					c.classList.remove('is-saving');
					if (j && j.success) { done(j.data || {}); } else { showError(c, (j && j.data) || 'No se pudo guardar. Intenta de nuevo.'); }
				})
				.catch(function () {
					c.classList.remove('is-saving');
					showError(c, 'Sin conexión. Intenta de nuevo.');
				});
		}

		box.addEventListener('change', function (e) {
			if (e.target.name === 'package') {
				var o = e.target.options[e.target.selectedIndex];
				var price = e.target.closest('.tc-panel').querySelector('[name=price]');
				if (o && price) { price.value = o.getAttribute('data-price') || ''; }
			}
		});

		box.addEventListener('click', function (e) {
			var t = e.target;
			var c = t.closest ? t.closest('.olzp-tcard') : null;
			if (!c) { return; }

			var go = t.closest('[data-olzp-contact]');
			if (go) {
				c.classList.add('is-contacted');
				if (go.classList.contains('tc-wa')) {
					// WhatsApp: queda en «WhatsApp enviados». Si es el primer mensaje, la tarjeta sale sola.
					var first = c.getAttribute('data-kind') === 'whatsapp';
					var b = new window.URLSearchParams();
					b.append('nonce', box.getAttribute('data-nonce'));
					b.append('id', c.getAttribute('data-id'));
					if (first) { b.append('action', 'olzp_today'); b.append('act', 'wa_enviado'); } else { b.append('action', 'olzp_contact'); b.append('op', 'wa_log'); }
					window.fetch(box.getAttribute('data-ajax'), { method: 'POST', credentials: 'same-origin', body: b }).catch(function () {});
					if (first) { setTimeout(function () { finish(c); }, 600); return; }
				}
				if (go.hasAttribute('data-done')) { setTimeout(function () { finish(c); }, 600); }
				return;
			}

			var open = t.closest('[data-olzp-open]');
			if (open) {
				var name = open.getAttribute('data-olzp-open');
				Array.prototype.forEach.call(c.querySelectorAll('[data-panel]'), function (p) {
					p.hidden = p.getAttribute('data-panel') !== name ? true : !p.hidden;
				});
				Array.prototype.forEach.call(c.querySelectorAll('[data-olzp-open]'), function (b) {
					var pn = c.querySelector('[data-panel="' + b.getAttribute('data-olzp-open') + '"]');
					b.classList.toggle('is-on', !!pn && !pn.hidden);
				});
				return;
			}

			var op = t.closest('[data-op]');
			if (op) {
				var kind = op.getAttribute('data-op');
				var fields = { action: 'olzp_contact', op: kind };
				if (kind === 'reply') {
					fields.reply = op.getAttribute('data-reply');
					post(c, fields, function () { finish(c); });
				} else if (kind === 'proposal') {
					var f = op.closest('.tc-panel');
					fields.package = f.querySelector('[name=package]').value;
					fields.price = f.querySelector('[name=price]').value;
					fields.note = f.querySelector('[name=note]').value;
					post(c, fields, function (d) {
						var dn = f.querySelector('.tc-pdone');
						f.querySelector('.tc-fields').hidden = true;
						f.querySelector('.tc-note').hidden = true;
						op.parentNode.hidden = true;
						dn.hidden = false;
						dn.querySelector('.tc-purl').href = d.url;
						var wa = dn.querySelector('.tc-pwa');
						if (d.wa) { wa.href = d.wa; } else { wa.parentNode.removeChild(wa); }
						var pm = dn.querySelector('.tc-pmail');
						if (!d.email && pm) { pm.parentNode.removeChild(pm); }
						if (!d.wa && !d.email) { dn.querySelector('p').appendChild(document.createTextNode(' Cópiala y envíasela: ' + d.url)); }
						c.classList.add('is-contacted');
					});
				} else if (kind === 'proposal_mail') {
					post(c, fields, function () { finish(c); });
				}
				return;
			}

			var b = t.closest('.tc-r');
			if (!b) { return; }
			post(c, { action: 'olzp_today', act: b.getAttribute('data-act') }, function () { finish(c); });
		});
	}

	window.OLZP = { init: init, render: render, requestPreview: requestPreview, liveApply: liveApply, livePoll: livePoll, todayInit: todayInit };
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', function () { init(document); todayInit(document); liveStart(); });
	} else {
		init(document);
		todayInit(document);
		liveStart();
	}
})();
