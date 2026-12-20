/* Business dashboard core. Vanilla JS, no dependencies. All data is inserted as text, never as HTML.
   Modules register views on window.ABM.views (see orders.js). */
(function () {
	'use strict';

	var cfgEl = document.getElementById('abm-config');
	var viewEl = document.getElementById('abm-view');
	if (!cfgEl || !viewEl) { return; }
	var cfg = JSON.parse(cfgEl.textContent);
	var T = cfg.strings;
	var titleEl = document.getElementById('abm-title');
	var menuBtn = document.getElementById('abm-menu');
	var overlay = document.getElementById('abm-overlay');
	var token = 0;

	/* ---------- helpers ---------- */
	function h(tag, props, kids) {
		var e = document.createElement(tag);
		if (props) {
			Object.keys(props).forEach(function (k) {
				if (k === 'class') { e.className = props[k]; }
				else if (k === 'text') { e.textContent = props[k]; }
				else { e.setAttribute(k, props[k]); }
			});
		}
		(kids || []).forEach(function (c) {
			if (c === null || c === undefined || c === false) { return; }
			e.appendChild(typeof c === 'string' ? document.createTextNode(c) : c);
		});
		return e;
	}
	function clear(node) { while (node.firstChild) { node.removeChild(node.firstChild); } }
	function fill(tpl, value) { return tpl.replace('%s', function () { return value; }); }
	function tpl(str, vars) { return str.replace(/\{(\w+)\}/g, function (m, k) { return Object.prototype.hasOwnProperty.call(vars, k) ? String(vars[k]) : m; }); }

	var nf, df;
	try { nf = new Intl.NumberFormat(cfg.locale); } catch (e) { nf = new Intl.NumberFormat('en'); }
	try {
		var opts = { dateStyle: 'medium', timeStyle: 'short' };
		if (/^[A-Za-z_]+\/[A-Za-z_\/]+$|^UTC$/.test(cfg.timezone)) { opts.timeZone = cfg.timezone; }
		df = new Intl.DateTimeFormat(cfg.locale, opts);
	} catch (e) { df = new Intl.DateTimeFormat('en', { dateStyle: 'medium', timeStyle: 'short' }); }
	function num(n) { return nf.format(Number(n) || 0); }
	function money(n, symbol) {
		return (symbol === undefined ? cfg.currency : symbol) + new Intl.NumberFormat(cfg.locale, { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(Number(n) || 0);
	}
	function fmtDate(ts) { return ts ? df.format(new Date(ts * 1000)) : ''; }

	/* ---------- routing (real URLs under the dashboard base path) ---------- */
	function parseLocation() {
		var rest = location.pathname.indexOf(cfg.base) === 0 ? location.pathname.slice(cfg.base.length) : '';
		var parts = rest.split('/').filter(Boolean);
		return { route: parts.length ? parts[0].toLowerCase() : 'overview', parts: parts.slice(1), query: new URLSearchParams(location.search) };
	}
	function urlFor(route) { return cfg.base + (route === 'overview' ? '' : route + '/'); }

	function closeNav() {
		document.body.classList.remove('abm-nav-open');
		overlay.hidden = true;
		menuBtn.setAttribute('aria-expanded', 'false');
		menuBtn.setAttribute('aria-label', menuBtn.getAttribute('data-open-label'));
	}
	function openNav() {
		document.body.classList.add('abm-nav-open');
		overlay.hidden = false;
		menuBtn.setAttribute('aria-expanded', 'true');
		menuBtn.setAttribute('aria-label', menuBtn.getAttribute('data-close-label'));
	}
	menuBtn.addEventListener('click', function () {
		if (document.body.classList.contains('abm-nav-open')) { closeNav(); } else { openNav(); }
	});
	overlay.addEventListener('click', closeNav);
	document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { closeNav(); } });

	function spaClick(a, getUrl) {
		a.addEventListener('click', function (e) {
			if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) { return; }
			if (a.getAttribute('target') === '_blank') { return; }
			e.preventDefault();
			navigate(getUrl());
		});
	}
	document.querySelectorAll('.abm-nav a[data-route]').forEach(function (a) {
		spaClick(a, function () { return urlFor(a.getAttribute('data-route')); });
	});
	window.addEventListener('popstate', function () { render(parseLocation()); });

	function navigate(url, replace) {
		if (replace) { history.replaceState({}, '', url); } else { history.pushState({}, '', url); }
		render(parseLocation());
	}
	/** Anchor that navigates inside the dashboard without a reload. */
	function link(href, text, cls) {
		var a = h('a', { href: href, class: cls || '', text: text });
		spaClick(a, function () { return href; });
		return a;
	}

	function setActive(route) {
		document.querySelectorAll('.abm-nav a[data-route]').forEach(function (a) {
			if (a.getAttribute('data-route') === route) { a.setAttribute('aria-current', 'page'); }
			else { a.removeAttribute('aria-current'); }
		});
	}
	function setTitle(text) {
		titleEl.textContent = text;
		document.title = text + ' — ' + T.brand;
	}

	/* ---------- REST ---------- */
	/* Guard against a redirect loop (login page sends a signed-in user straight back here). */
	function recentlyRedirected() {
		try {
			var last = Number(sessionStorage.getItem('abm_401') || 0);
			if (Date.now() - last < 15000) { return true; }
			sessionStorage.setItem('abm_401', String(Date.now()));
		} catch (e) { /* storage unavailable: allow one redirect */ }
		return false;
	}
	function api(path, opts) {
		opts = opts || {};
		var init = { method: opts.method || 'GET', credentials: 'same-origin', headers: { 'X-WP-Nonce': cfg.nonce, 'Accept': 'application/json' } };
		if (opts.body !== undefined) { init.headers['Content-Type'] = 'application/json'; init.body = JSON.stringify(opts.body); }
		return fetch(cfg.rest + path, init).then(function (res) {
			return res.json().catch(function () { return {}; }).then(function (body) {
				if (res.ok) { return body; }
				var err = new Error('http ' + res.status);
				err.status = res.status;
				err.code = body && body.code;
				err.data = body && body.data;
				throw err;
			});
		});
	}
	/** Common handling for failed requests. Returns true when the page is being redirected or reloaded. */
	function authFailure(err) {
		if (err.status === 401 && !recentlyRedirected()) { location.assign(cfg.login_url); return true; }
		if (err.code === 'rest_cookie_invalid_nonce') { location.reload(); return true; }
		return false;
	}

	/* ---------- language button ---------- */
	var langBtn = document.getElementById('abm-lang');
	if (langBtn) {
		langBtn.addEventListener('click', function () {
			langBtn.disabled = true;
			api('me/language', { method: 'POST', body: { language: langBtn.getAttribute('data-lang') } })
				.then(function () { location.reload(); })
				.catch(function (err) { langBtn.disabled = false; authFailure(err); });
		});
	}

	/* ---------- shared view helpers ---------- */
	function message(text) { return h('div', { class: 'abm-card abm-soon' }, [h('p', { text: text })]); }
	function skeleton(n) {
		var box = h('div', { class: 'abm-grid' });
		for (var i = 0; i < (n || 4); i++) { box.appendChild(h('div', { class: 'abm-skel' })); }
		return box;
	}
	function errorBox(err, retry) {
		var btn = h('button', { type: 'button', class: 'abm-btn', text: T.retry });
		btn.addEventListener('click', retry);
		return h('div', { class: 'abm-error', role: 'alert' }, [
			h('span', { text: err.status === 403 ? T.no_access : (err.status === 404 ? T.order_missing : T.load_error) }),
			err.status === 403 || err.status === 404 ? null : btn
		]);
	}

	var ABM = window.ABM = {
		cfg: cfg, T: T, views: {}, h: h, clear: clear, num: num, money: money, fmtDate: fmtDate, tpl: tpl, fill: fill,
		api: api, authFailure: authFailure, navigate: navigate, link: link, setTitle: setTitle, message: message,
		skeleton: skeleton, errorBox: errorBox, root: viewEl
	};

	/* ---------- render ---------- */
	function render(loc) {
		token += 1;
		var mine = token;
		closeNav();
		setActive(loc.route);
		clear(viewEl);

		var label = cfg.modules[loc.route];
		var known = cfg.known.indexOf(loc.route) !== -1;
		setTitle(label || T.brand);

		if (!known) { viewEl.appendChild(message(T.not_found)); return; }
		if (!label) { viewEl.appendChild(message(T.no_access)); return; }

		var view = ABM.views[loc.route];
		if (view) {
			view({ parts: loc.parts, query: loc.query, alive: function () { return mine === token; }, mount: viewEl });
			return;
		}
		viewEl.appendChild(h('div', { class: 'abm-card abm-soon' }, [h('h2', { text: label }), h('p', { text: T.soon })]));
		viewEl.focus({ preventScroll: true });
	}

	/* ---------- overview ---------- */
	function stat(label, value, hint) {
		return h('div', { class: 'abm-card abm-stat' }, [
			h('div', { class: 'abm-stat-label', text: label }),
			h('div', { class: 'abm-stat-value', text: num(value) }),
			h('div', { class: 'abm-stat-hint', text: hint })
		]);
	}

	ABM.views.overview = function (ctx) {
		viewEl.appendChild(overviewHead());
		viewEl.appendChild(skeleton(4));

		api('overview').then(function (d) {
			if (!ctx.alive()) { return; }
			clear(viewEl);
			viewEl.appendChild(overviewHead());
			if (d.timezone_warning) { viewEl.appendChild(h('p', { class: 'abm-note', text: T.tz_warning })); }

			var cards = h('div', { class: 'abm-grid' });
			var o = d.orders, p = d.products, c = d.customers;
			if (o) {
				cards.appendChild(stat(T.card_today, o.today, T.hint_today));
				cards.appendChild(stat(T.card_processing, o.status_counts.processing, T.hint_processing));
				cards.appendChild(stat(T.card_onhold, o.status_counts['on-hold'], T.hint_onhold));
			}
			if (p) {
				cards.appendChild(stat(T.card_oos, p.out_of_stock, T.hint_oos));
				cards.appendChild(stat(T.card_products, p.published, T.hint_products));
			}
			if (c) { cards.appendChild(stat(T.card_customers, c.registered, T.hint_customers)); }
			if (cards.children.length) { viewEl.appendChild(cards); }

			if (o) {
				var panels = h('div', { class: 'abm-panels' });
				panels.appendChild(statusPanel(o.status_counts));
				panels.appendChild(recentPanel(o.recent));
				viewEl.appendChild(panels);
			}
			viewEl.focus({ preventScroll: true });
		}).catch(function (err) {
			if (!ctx.alive() || authFailure(err)) { return; }
			clear(viewEl);
			viewEl.appendChild(overviewHead());
			viewEl.appendChild(errorBox(err, function () { render(parseLocation()); }));
		});
	};

	function overviewHead() {
		var refresh = h('button', { type: 'button', class: 'abm-btn ghost', text: T.refresh });
		refresh.addEventListener('click', function () { render(parseLocation()); });
		return h('div', { class: 'abm-head' }, [
			h('div', null, [h('h2', { text: fill(T.welcome, cfg.user_name) }), h('p', { text: T.snapshot })]),
			refresh
		]);
	}

	function statusPanel(counts) {
		var max = 0;
		Object.keys(cfg.status_labels).forEach(function (s) { max = Math.max(max, counts[s] || 0); });
		var list = h('ul', { class: 'abm-bars' });
		Object.keys(cfg.status_labels).forEach(function (s) {
			var n = counts[s] || 0;
			var pct = max ? Math.round((n / max) * 100) : 0;
			var bar = h('span');
			bar.style.width = pct + '%';
			list.appendChild(h('li', { class: 'abm-bar-row' }, [
				h('div', { class: 'abm-bar-top' }, [h('span', { text: cfg.status_labels[s] }), h('strong', { text: num(n) })]),
				h('div', { class: 'abm-bar' }, [bar])
			]));
		});
		return h('section', { class: 'abm-card' }, [h('h3', { text: T.by_status }), list]);
	}

	function recentPanel(rows) {
		var box = h('section', { class: 'abm-card' }, [h('h3', { text: T.recent_orders })]);
		if (!rows.length) { box.appendChild(h('p', { class: 'abm-empty', text: T.no_orders })); return box; }
		var thead = h('thead', null, [h('tr', null, [
			h('th', { text: T.col_order }), h('th', { text: T.col_customer }), h('th', { text: T.col_status }),
			h('th', { text: T.col_date }), h('th', { class: 'num', text: T.col_total })
		])]);
		var tbody = h('tbody');
		rows.forEach(function (r) {
			var cls = /^[a-z0-9-]+$/.test(r.status) ? ' s-' + r.status : '';
			tbody.appendChild(h('tr', null, [
				h('td', { 'data-label': T.col_order, text: '#' + r.number }),
				h('td', { 'data-label': T.col_customer, text: r.customer || T.guest }),
				h('td', { 'data-label': T.col_status }, [h('span', { class: 'abm-badge' + cls, text: cfg.status_labels[r.status] || cfg.order_statuses[r.status] || r.status })]),
				h('td', { 'data-label': T.col_date, text: fmtDate(r.created) }),
				h('td', { class: 'num', 'data-label': T.col_total, text: money(r.total) })
			]));
		});
		box.appendChild(h('div', { class: 'abm-tablewrap' }, [h('table', { class: 'abm-table' }, [thead, tbody])]));
		return box;
	}

	// Start after all deferred module scripts (orders.js ...) have registered their views.
	function start() { render(parseLocation()); }
	if (document.readyState === 'loading' || document.readyState === 'interactive') { document.addEventListener('DOMContentLoaded', start); } else { start(); }
}());
