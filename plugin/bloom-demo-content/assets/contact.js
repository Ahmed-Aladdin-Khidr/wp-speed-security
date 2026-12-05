/* Bloom & Root contact form: progressive enhancement of the server-rendered form (works without this file). */
(function () {
	'use strict';
	var cfg = window.bloomContact;
	var card = document.getElementById('enquiry');
	var form = card && card.querySelector('form.br-form');
	if (!cfg || !form) { return; }
	var T = cfg.text, M = cfg.messages;
	var $ = function (s, r) { return (r || form).querySelector(s); };
	var $$ = function (s, r) { return Array.prototype.slice.call((r || form).querySelectorAll(s)); };
	var summary = card.querySelector('.br-summary');
	var alerts = card.querySelector('.br-alerts');
	var live = $('.br-live');
	var btn = $('button[type=submit]');
	var label = $('.br-btn__label');
	var tokenInput = $('input[name=br_token]');
	var tokenAt = 0, busy = false, touched = {};

	$$('.br-nojs').forEach(function (el) { el.hidden = true; });

	function fmt(s, v) { return s.replace(/%[sd]/, v); }
	function price(n) { return n > 0 ? '€' + n : T.free; }
	function type() { var r = $('input[name=type]:checked'); return r ? r.value : 'booking'; }

	function refreshToken() {
		return fetch(cfg.rest + 'token', { credentials: 'same-origin', cache: 'no-store' })
			.then(function (r) { return r.json(); })
			.then(function (j) { if (j && j.token) { tokenInput.value = j.token; tokenAt = Date.now(); } })
			.catch(function () {});
	}

	function setType() {
		var t = type();
		$$('.br-group').forEach(function (g) {
			var on = g.getAttribute('data-group') === t;
			g.hidden = !on;
			$$('input,select,textarea', g).forEach(function (el) { el.disabled = !on; });
		});
		label.textContent = t === 'message' ? T.message : T.booking;
	}

	function setDates() {
		var ws = $('#br-workshop').value, sel = $('#br-date'), cur = sel.value;
		sel.innerHTML = '';
		(cfg.dates[ws] || []).forEach(function (d) {
			var o = document.createElement('option');
			o.value = d[0]; o.textContent = d[1];
			if (d[0] === cur) { o.selected = true; }
			sel.appendChild(o);
		});
		total();
	}

	function total() {
		var p = cfg.prices[$('#br-workshop').value] || 0, n = parseInt($('#br-seats').value, 10);
		var out = $('.br-total'), hint = $('#br-seats-hint');
		hint.textContent = hint.textContent.replace(/(€\d+|Free)/, price(p));
		if (n >= 1 && n <= 4) { out.hidden = false; out.textContent = fmt(T.total, price(p * n)); } else { out.hidden = true; }
	}

	function counter() {
		var m = $('#br-message'); $('.br-counter').textContent = m.value.length + ' / 2000';
	}

	/* Client rules mirror the server (server stays the source of truth). */
	function check(name) {
		var el = form.elements[name];
		if (!el || el.disabled) { return ''; }
		var v = (el.value || '').trim(), t = type();
		switch (name) {
			case 'name': return v.length < 2 || v.length > 80 ? M.name : '';
			case 'email': return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v) ? '' : M.email;
			case 'workshop': return cfg.dates[v] ? '' : M.workshop;
			case 'date': return v ? '' : M.date;
			case 'seats': return /^[1-4]$/.test(v) ? '' : M.seats;
			case 'phone': return v === '' || /^[0-9 +()\-]{7,20}$/.test(v) ? '' : M.phone;
			case 'notes': return v.length > 1000 ? M.notes : '';
			case 'subject': return t === 'message' && (v.length < 3 || v.length > 120) ? M.subject : '';
			case 'message': return t !== 'message' ? '' : v.length < 10 ? M.message : v.length > 2000 ? M.message2 : '';
			case 'consent': return el.checked ? '' : M.consent;
		}
		return '';
	}
	var FIELDS = ['workshop', 'date', 'seats', 'name', 'email', 'phone', 'notes', 'subject', 'message', 'consent'];

	function showError(name, msg) {
		var el = $('#br-' + name), err = $('#br-' + name + '-error');
		if (!el || !err) { return; }
		err.textContent = msg || ''; err.hidden = !msg;
		if (msg) { el.setAttribute('aria-invalid', 'true'); touched[name] = true; } else { el.removeAttribute('aria-invalid'); }
	}

	function showSummary(errors) {
		var keys = Object.keys(errors);
		if (!keys.length) { summary.hidden = true; summary.innerHTML = ''; return; }
		var h = document.createElement('h2'), ul = document.createElement('ul');
		h.textContent = keys.length === 1 ? T.one : fmt(T.many, keys.length);
		keys.forEach(function (k) {
			var li = document.createElement('li'), a = document.createElement('a');
			a.href = '#br-' + k; a.textContent = errors[k];
			a.addEventListener('click', function (e) { e.preventDefault(); var f = $('#br-' + k) || $('input', $('#br-' + k)); if (f) { f.focus(); } });
			li.appendChild(a); ul.appendChild(li);
		});
		summary.innerHTML = ''; summary.appendChild(h); summary.appendChild(ul);
		summary.hidden = false; summary.focus();
	}

	function alertBox(title, body, retry) {
		alerts.innerHTML = '';
		if (!body) { return; }
		var d = document.createElement('div'); d.className = 'br-alert'; d.setAttribute('role', 'alert');
		if (title) { var h = document.createElement('h3'); h.textContent = title; d.appendChild(h); }
		var p = document.createElement('p'); p.textContent = body; d.appendChild(p);
		if (retry) {
			var b = document.createElement('button'); b.type = 'button'; b.className = 'br-btn br-btn--outline'; b.textContent = T.retry;
			b.addEventListener('click', function () { submit(); });
			d.appendChild(b);
		}
		alerts.appendChild(d);
	}

	function setBusy(on) {
		busy = on;
		form.setAttribute('aria-busy', on ? 'true' : 'false');
		btn.disabled = on;
		$$('input:not([type=hidden]),textarea').forEach(function (el) { if (on) { el.setAttribute('readonly', ''); } else { el.removeAttribute('readonly'); } });
		if (on) {
			label.innerHTML = '<span class="br-spin" aria-hidden="true"></span> ';
			label.appendChild(document.createTextNode(T.sending));
			live.textContent = T.sendingSr;
		} else {
			label.textContent = type() === 'message' ? T.message : T.booking;
		}
	}

	function fallback() { form.submit(); } // Host blocked REST: normal POST to admin-post.php.

	function submit() {
		if (busy) { return; }
		var errors = {};
		FIELDS.forEach(function (n) { var m = check(n); showError(n, m); if (m) { errors[n] = m; } });
		alertBox();
		if (Object.keys(errors).length) { showSummary(errors); return; }
		showSummary({});
		var go = function () {
			setBusy(true);
			var ctrl = window.AbortController ? new AbortController() : null;
			var timer = setTimeout(function () { if (ctrl) { ctrl.abort(); } }, 15000);
			fetch(cfg.rest + 'enquiry', {
				method: 'POST', credentials: 'same-origin', body: new URLSearchParams(new FormData(form)),
				headers: { 'Accept': 'application/json' }, signal: ctrl ? ctrl.signal : undefined
			}).then(function (r) {
				var ct = r.headers.get('Content-Type') || '';
				if (ct.indexOf('json') < 0) {
					if (r.status >= 500) { throw new Error('server'); }
					return { fallback: true };
				}
				return r.json().then(function (j) { return { status: r.status, body: j }; });
			}).then(function (res) {
				clearTimeout(timer);
				if (res.fallback) { fallback(); return; }
				setBusy(false);
				var j = res.body || {};
				if (res.status === 200 && j.panel) {
					card.innerHTML = j.panel;
					var h = card.querySelector('h2'); if (h) { h.focus(); }
					return;
				}
				if (res.status === 422 && j.errors) {
					Object.keys(j.errors).forEach(function (k) { showError(k, j.errors[k]); });
					showSummary(j.errors); return;
				}
				if (res.status === 403) {
					if (j.token) { tokenInput.value = j.token; tokenAt = Date.now(); } else { refreshToken(); }
					alertBox('', j.message); return;
				}
				if (res.status === 429) { alertBox('', j.message); return; }
				throw new Error('server');
			}).catch(function () {
				clearTimeout(timer); setBusy(false);
				alertBox(T.netTitle, T.netBody, true);
			});
		};
		if (Date.now() - tokenAt > 3600000) { refreshToken().then(go); } else { go(); }
	}

	form.addEventListener('submit', function (e) { e.preventDefault(); submit(); });
	$$('input[name=type]').forEach(function (r) { r.addEventListener('change', function () { setType(); }); });
	$('#br-workshop').addEventListener('change', setDates);
	$('#br-seats').addEventListener('input', total);
	$('#br-message').addEventListener('input', counter);
	FIELDS.forEach(function (n) {
		var el = $('#br-' + n);
		if (!el) { return; }
		var re = function () { if (touched[n]) { showError(n, check(n)); if (!check(n)) { touched[n] = false; } } };
		el.addEventListener('blur', re);
		el.addEventListener('input', re);
		el.addEventListener('change', re);
	});

	setType(); setDates(); counter();
	if (!summary.hidden) { summary.focus(); }
	refreshToken();
}());
