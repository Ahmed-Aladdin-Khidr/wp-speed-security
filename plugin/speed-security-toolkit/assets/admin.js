/* Home page check run from the admin's browser. Hosts that block server loopback still serve the page to a real browser. */
(function () {
	var btn = document.getElementById('sst-run-check');
	if (!btn || !window.SST) { return; }
	btn.addEventListener('click', function (e) {
		e.preventDefault();
		btn.disabled = true;
		btn.textContent = 'Checking…';
		var url = SST.home + (SST.home.indexOf('?') > -1 ? '&' : '?') + 'sst_check=' + Date.now();
		var load = function (creds) {
			var t0 = performance.now();
			return fetch(url, { credentials: creds, cache: 'no-store' }).then(function (res) {
				return res.text().then(function (html) { return { res: res, html: html, ms: Math.round(performance.now() - t0), creds: creds }; });
			});
		};
		var isWp = function (html) { return /wp-(content|includes)/.test(html); };
		// First as a visitor; if the host answers with a bot-check page, retry with this browser's cookies.
		load('omit')
			.then(function (r) { return isWp(r.html) ? r : load('same-origin'); })
			.then(function (r) {
				var doc = new DOMParser().parseFromString(r.html, 'text/html');
				var imgs = Array.prototype.slice.call(doc.querySelectorAll('img')).filter(function (i) { return !i.closest('#wpadminbar'); });
				var miss = ['x-content-type-options', 'x-frame-options', 'referrer-policy'].filter(function (h) { return !r.res.headers.get(h); });
				var data = new FormData();
				data.append('action', 'sst_save_scan');
				data.append('_wpnonce', SST.nonce);
				data.append('code', r.res.status);
				data.append('ms', r.ms);
				data.append('bytes', new Blob([r.html]).size);
				data.append('scripts', doc.querySelectorAll('script[src]').length);
				data.append('styles', doc.querySelectorAll('link[rel="stylesheet"]').length);
				data.append('images', imgs.length);
				data.append('no_dims', imgs.filter(function (i) { return !i.getAttribute('width') || !i.getAttribute('height'); }).length);
				data.append('first_lazy', imgs[0] && imgs[0].getAttribute('loading') === 'lazy' ? 1 : 0);
				data.append('emoji', r.html.indexOf('wp-emoji') > -1 ? 1 : 0);
				data.append('version', doc.querySelector('meta[name="generator"][content^="WordPress"]') ? 1 : 0);
				data.append('miss_hdrs', miss.join(','));
				data.append('mode', r.creds === 'omit' ? 'visitor' : 'cookies');
				return fetch(SST.ajax, { method: 'POST', body: data, credentials: 'same-origin' });
			})
			.then(function () { location.hash = 'sst-check'; location.reload(); })
			.catch(function (err) {
				btn.disabled = false;
				btn.textContent = 'Run check';
				window.alert('Check failed: ' + err.message);
			});
	});
})();
