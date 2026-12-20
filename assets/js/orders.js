/* Orders module: list (search, filters, pagination), detail, status update. Registers ABM.views.orders. */
(function () {
	'use strict';
	var A = window.ABM;
	if (!A) { return; }
	var h = A.h, T = A.T, cfg = A.cfg;
	var PER_PAGE = 20;

	function statusLabel(slug) { return cfg.order_statuses[slug] || slug; }
	function badge(slug) {
		var cls = /^[a-z0-9-]+$/.test(slug) ? ' s-' + slug : '';
		return h('span', { class: 'abm-badge' + cls, text: statusLabel(slug) });
	}
	function listUrl(state) {
		var p = new URLSearchParams();
		if (state.s) { p.set('s', state.s); }
		if (state.status && state.status !== 'all') { p.set('status', state.status); }
		if (state.from) { p.set('from', state.from); }
		if (state.to) { p.set('to', state.to); }
		if (state.pay) { p.set('pay', state.pay); }
		if (state.page > 1) { p.set('page', String(state.page)); }
		var qs = p.toString();
		return cfg.base + 'orders/' + (qs ? '?' + qs : '');
	}
	function rememberList() { try { sessionStorage.setItem('abm_orders_list', location.pathname + location.search); } catch (e) { /* ignore */ } }
	function savedList() {
		try { var v = sessionStorage.getItem('abm_orders_list'); if (v && v.indexOf(cfg.base + 'orders/') === 0) { return v; } } catch (e) { /* ignore */ }
		return cfg.base + 'orders/';
	}
	function field(label, control, id) {
		return h('div', { class: 'abm-field' }, [h('label', { for: id, text: label }), control]);
	}

	A.views.orders = function (ctx) {
		var id = ctx.parts[0];
		if (id === undefined) { return list(ctx); }
		if (/^[0-9]+$/.test(id) && ctx.parts.length === 1) { return detail(ctx, id); }
		ctx.mount.appendChild(A.message(T.not_found));
	};

	/* ---------------- list ---------------- */
	function list(ctx) {
		var q = ctx.query;
		var state = {
			s: q.get('s') || '', status: q.get('status') || 'all', from: q.get('from') || '', to: q.get('to') || '',
			pay: q.get('pay') || '', page: Math.max(1, parseInt(q.get('page') || '1', 10) || 1)
		};
		var root = ctx.mount;
		rememberList();
		root.appendChild(h('div', { class: 'abm-head' }, [h('div', null, [h('h2', { text: cfg.modules.orders })])]));
		root.appendChild(A.skeleton(3));

		var p = new URLSearchParams();
		p.set('per_page', String(PER_PAGE)); p.set('page', String(state.page));
		if (state.s) { p.set('search', state.s); }
		if (state.status !== 'all') { p.set('status', state.status); }
		if (state.from) { p.set('date_from', state.from); }
		if (state.to) { p.set('date_to', state.to); }
		if (state.pay) { p.set('payment_method', state.pay); }

		A.api('orders?' + p.toString()).then(function (d) {
			if (!ctx.alive()) { return; }
			if (!d.items.length && d.total > 0 && state.page > d.total_pages) {
				A.navigate(listUrl(Object.assign({}, state, { page: Math.max(1, d.total_pages) })), true); // stale page number: jump to the last page
				return;
			}
			A.clear(root);
			root.appendChild(h('div', { class: 'abm-head' }, [h('div', null, [h('h2', { text: cfg.modules.orders }), h('p', { text: A.tpl(T.n_orders, { n: A.num(d.total) }) })])]));
			root.appendChild(tabs(state, d.meta.counts));
			root.appendChild(filters(state, d.meta.payment_methods));
			root.appendChild(results(state, d));
			root.focus({ preventScroll: true });
		}).catch(function (err) {
			if (!ctx.alive() || A.authFailure(err)) { return; }
			A.clear(root);
			root.appendChild(h('div', { class: 'abm-head' }, [h('div', null, [h('h2', { text: cfg.modules.orders })])]));
			root.appendChild(A.errorBox(err, function () { A.navigate(location.pathname + location.search, true); }));
		});
	}

	function tabs(state, counts) {
		var nav = h('nav', { class: 'abm-tabs', 'aria-label': T.col_status });
		function tab(slug, label, n) {
			var cur = state.status === slug;
			var a = A.link(listUrl(Object.assign({}, state, { status: slug, page: 1 })), '', 'abm-tab');
			a.appendChild(document.createTextNode(label + ' '));
			a.appendChild(h('span', { class: 'abm-tab-n', text: A.num(n) }));
			if (cur) { a.setAttribute('aria-current', 'true'); }
			return a;
		}
		nav.appendChild(tab('all', T.all, counts.all || 0));
		Object.keys(cfg.order_statuses).forEach(function (slug) {
			if ((counts[slug] || 0) > 0 || state.status === slug) { nav.appendChild(tab(slug, statusLabel(slug), counts[slug] || 0)); }
		});
		return nav;
	}

	function filters(state, gateways) {
		var form = h('form', { class: 'abm-filters', role: 'search' });
		var s = h('input', { type: 'search', id: 'abm-f-s', name: 's', value: state.s, placeholder: T.search_ph, maxlength: '100', class: 'abm-input abm-grow' });
		var from = h('input', { type: 'date', id: 'abm-f-from', value: state.from, class: 'abm-input' });
		var to = h('input', { type: 'date', id: 'abm-f-to', value: state.to, class: 'abm-input' });
		var pay = h('select', { id: 'abm-f-pay', class: 'abm-input' }, [h('option', { value: '', text: T.all_payments })]);
		gateways.forEach(function (g) { var o = h('option', { value: g.id, text: g.title }); if (g.id === state.pay) { o.selected = true; } pay.appendChild(o); });
		var go = h('button', { type: 'submit', class: 'abm-btn', text: T.search });
		var reset = A.link(cfg.base + 'orders/', T.reset, 'abm-btn ghost');
		form.appendChild(h('div', { class: 'abm-filter-row' }, [s, go]));
		form.appendChild(h('div', { class: 'abm-filter-row' }, [
			field(T.date_from, from, 'abm-f-from'), field(T.date_to, to, 'abm-f-to'), field(T.payment, pay, 'abm-f-pay'), reset
		]));
		form.addEventListener('submit', function (e) {
			e.preventDefault();
			A.navigate(listUrl({ s: s.value.trim(), status: state.status, from: from.value, to: to.value, pay: pay.value, page: 1 }));
		});
		[from, to, pay].forEach(function (el) { el.addEventListener('change', function () { form.requestSubmit ? form.requestSubmit() : form.dispatchEvent(new Event('submit', { cancelable: true })); }); });
		return form;
	}

	function results(state, d) {
		var box = h('section', { class: 'abm-card' });
		if (!d.items.length) { box.appendChild(h('p', { class: 'abm-empty', text: d.total ? T.no_results : (state.status === 'all' && !state.s ? T.no_orders : T.no_results) })); return box; }
		var thead = h('thead', null, [h('tr', null, [
			h('th', { text: T.col_order }), h('th', { text: T.col_customer }), h('th', { text: T.col_date }), h('th', { text: T.col_status }),
			h('th', { text: T.col_payment }), h('th', { class: 'num', text: T.items }), h('th', { class: 'num', text: T.col_total })
		])]);
		var tbody = h('tbody');
		d.items.forEach(function (r) {
			var cust = h('td', { 'data-label': T.col_customer }, [h('div', { text: r.customer || T.guest })]);
			if (r.phone) { cust.appendChild(h('div', { class: 'abm-sub', text: r.phone })); }
			tbody.appendChild(h('tr', null, [
				h('td', { 'data-label': T.col_order }, [A.link(cfg.base + 'orders/' + r.id + '/', '#' + r.number, 'abm-ordlink')]),
				cust,
				h('td', { 'data-label': T.col_date, text: A.fmtDate(r.created) }),
				h('td', { 'data-label': T.col_status }, [badge(r.status)]),
				h('td', { 'data-label': T.col_payment, text: r.payment_title }),
				h('td', { class: 'num', 'data-label': T.items, text: A.num(r.items) }),
				h('td', { class: 'num', 'data-label': T.col_total, text: A.money(r.total) })
			]));
		});
		box.appendChild(h('div', { class: 'abm-tablewrap' }, [h('table', { class: 'abm-table' }, [thead, tbody])]));

		var pager = h('div', { class: 'abm-pager' });
		var prev = h('button', { type: 'button', class: 'abm-btn ghost', text: T.prev });
		var next = h('button', { type: 'button', class: 'abm-btn ghost', text: T.next });
		if (d.page <= 1) { prev.disabled = true; } else { prev.addEventListener('click', function () { A.navigate(listUrl(Object.assign({}, state, { page: d.page - 1 }))); }); }
		if (d.page >= d.total_pages) { next.disabled = true; } else { next.addEventListener('click', function () { A.navigate(listUrl(Object.assign({}, state, { page: d.page + 1 }))); }); }
		pager.appendChild(prev);
		pager.appendChild(h('span', { class: 'abm-pageinfo', text: A.tpl(T.page_of, { page: A.num(d.page), pages: A.num(d.total_pages) }) }));
		pager.appendChild(next);
		box.appendChild(pager);
		return box;
	}

	/* ---------------- detail ---------------- */
	function kv(label, value) {
		if (value === '' || value === null || value === undefined) { return null; }
		return h('div', { class: 'abm-kv' }, [h('span', { class: 'abm-k', text: label }), h('span', { class: 'abm-v', text: value })]);
	}
	function addressCard(title, a, withContact) {
		var card = h('section', { class: 'abm-card' }, [h('h3', { text: title })]);
		if (a.name) { card.appendChild(h('div', { class: 'abm-strong', text: a.name })); }
		if (a.company) { card.appendChild(h('div', { text: a.company })); }
		a.lines.forEach(function (l) { card.appendChild(h('div', { text: l })); });
		if (withContact) {
			if (a.phone) {
				var tel = a.phone.replace(/[^0-9+]/g, '');
				card.appendChild(h('div', null, [tel ? h('a', { href: 'tel:' + tel, text: a.phone }) : a.phone]));
			}
			if (a.email && /^[^@\s<>]+@[^@\s<>]+$/.test(a.email)) { card.appendChild(h('div', null, [h('a', { href: 'mailto:' + a.email, text: a.email })])); }
		}
		if (!a.name && !a.lines.length && !(withContact && (a.phone || a.email))) { card.appendChild(h('p', { class: 'abm-empty', text: '—' })); }
		return card;
	}

	function detail(ctx, id) {
		var root = ctx.mount;
		var back = A.link(savedList(), '← ' + T.back_orders, 'abm-back');
		root.appendChild(back);
		root.appendChild(A.skeleton(3));

		A.api('orders/' + id).then(function (o) {
			if (!ctx.alive()) { return; }
			draw(ctx, o, back);
		}).catch(function (err) {
			if (!ctx.alive() || A.authFailure(err)) { return; }
			A.clear(root);
			root.appendChild(back);
			root.appendChild(A.errorBox(err, function () { A.navigate(location.pathname, true); }));
		});
	}

	function draw(ctx, o, back) {
		var root = ctx.mount;
		A.clear(root);
		A.setTitle(A.tpl(T.order_no, { n: o.number }));
		root.appendChild(back);

		var invoice = h('a', { class: 'abm-btn', href: cfg.base + 'invoice/' + o.id + '/', target: '_blank', rel: 'noopener', text: T.print_invoice });
		root.appendChild(h('div', { class: 'abm-head' }, [
			h('div', null, [h('h2', { text: A.tpl(T.order_no, { n: o.number }) }), h('p', null, [badge(o.status), ' ', A.fmtDate(o.created)])]),
			invoice
		]));

		var sym = o.currency;
		var m = function (n) { return A.money(n, sym); };

		if (cfg.can_manage_orders) { root.appendChild(statusCard(ctx, o, back)); }

		var grid = h('div', { class: 'abm-grid2' });
		var cust = h('section', { class: 'abm-card' }, [h('h3', { text: T.customer })]);
		cust.appendChild(h('div', { class: 'abm-strong', text: o.billing.name || T.guest }));
		if (o.billing.phone) { var tel = o.billing.phone.replace(/[^0-9+]/g, ''); cust.appendChild(h('div', null, [tel ? h('a', { href: 'tel:' + tel, text: o.billing.phone }) : o.billing.phone])); }
		if (o.billing.email && /^[^@\s<>]+@[^@\s<>]+$/.test(o.billing.email)) { cust.appendChild(h('div', null, [h('a', { href: 'mailto:' + o.billing.email, text: o.billing.email })])); }
		if (o.customer_note) { cust.appendChild(h('div', { class: 'abm-quote' }, [h('div', { class: 'abm-sub', text: T.customer_note }), h('div', { text: o.customer_note })])); }
		grid.appendChild(cust);

		var pay = h('section', { class: 'abm-card' }, [h('h3', { text: T.payment_info })]);
		[kv(T.payment, o.payment_title), kv(T.placed_on, A.fmtDate(o.created)), kv(T.paid_on, o.paid ? A.fmtDate(o.paid) : ''), kv(T.transaction, o.transaction), kv(T.coupons, o.coupons.join(', '))].forEach(function (x) { if (x) { pay.appendChild(x); } });
		grid.appendChild(pay);
		grid.appendChild(addressCard(T.billing, o.billing, false));
		var ship = addressCard(T.shipping, o.shipping, false);
		if (o.shipping_via.length) { ship.appendChild(h('div', { class: 'abm-sub', text: o.shipping_via.join(', ') })); }
		grid.appendChild(ship);
		root.appendChild(grid);

		/* items + totals as stored by WooCommerce */
		var items = h('section', { class: 'abm-card' }, [h('h3', { text: T.items })]);
		var thead = h('thead', null, [h('tr', null, [h('th', { text: T.col_product }), h('th', { class: 'num', text: T.col_qty }), h('th', { class: 'num', text: T.col_price }), h('th', { class: 'num', text: T.col_total })])]);
		var tbody = h('tbody');
		o.items.forEach(function (it) {
			var name = h('td', { 'data-label': T.col_product }, [h('div', { text: it.name })]);
			if (it.sku) { name.appendChild(h('div', { class: 'abm-sub', text: 'SKU: ' + it.sku })); }
			it.meta.forEach(function (line) { name.appendChild(h('div', { class: 'abm-sub', text: line })); });
			tbody.appendChild(h('tr', null, [name, h('td', { class: 'num', 'data-label': T.col_qty, text: A.num(it.qty) }), h('td', { class: 'num', 'data-label': T.col_price, text: m(it.price) }), h('td', { class: 'num', 'data-label': T.col_total, text: m(it.subtotal) })]));
		});
		items.appendChild(h('div', { class: 'abm-tablewrap' }, [h('table', { class: 'abm-table' }, [thead, tbody])]));
		var t = o.totals, tot = h('div', { class: 'abm-totals' });
		function row(label, val, cls) { tot.appendChild(h('div', { class: 'abm-trow' + (cls ? ' ' + cls : '') }, [h('span', { text: label }), h('span', { text: val })])); }
		row(T.subtotal, m(t.subtotal));
		if (t.discount > 0) { row(T.discount, '-' + m(t.discount)); }
		if (t.shipping > 0) { row(T.shipping_cost, m(t.shipping)); }
		if (t.fees > 0) { row(T.fees, m(t.fees)); }
		if (t.tax > 0) { row(T.tax, m(t.tax)); }
		row(T.total, m(t.total), 'grand');
		if (t.refunded > 0) { row(T.refunded, '-' + m(t.refunded)); }
		items.appendChild(tot);
		root.appendChild(items);

		/* notes + activity */
		var lower = h('div', { class: 'abm-grid2' });
		var notes = h('section', { class: 'abm-card' }, [h('h3', { text: T.notes })]);
		if (!o.notes.length) { notes.appendChild(h('p', { class: 'abm-empty', text: T.no_notes })); }
		o.notes.forEach(function (n) {
			notes.appendChild(h('div', { class: 'abm-note-item' }, [
				h('div', { class: 'abm-sub', text: (n.customer ? T.note_customer : T.note_private) + ' · ' + A.fmtDate(n.created) + (n.by && n.by !== 'system' ? ' · ' + A.tpl(T.by_user, { user: n.by }) : '') }),
				h('div', { text: n.content })
			]));
		});
		lower.appendChild(notes);
		var act = h('section', { class: 'abm-card' }, [h('h3', { text: T.activity })]);
		if (!o.activity.length) { act.appendChild(h('p', { class: 'abm-empty', text: T.no_activity })); }
		o.activity.forEach(function (a) {
			var text = a.action === 'status_changed' ? A.tpl(T.status_changed, { from: statusLabel(a.details.from), to: statusLabel(a.details.to) }) : a.action;
			act.appendChild(h('div', { class: 'abm-note-item' }, [
				h('div', { class: 'abm-sub', text: A.fmtDate(a.created) + (a.user ? ' · ' + A.tpl(T.by_user, { user: a.user }) : '') }),
				h('div', { text: text })
			]));
		});
		lower.appendChild(act);
		root.appendChild(lower);
		root.focus({ preventScroll: true });
	}

	function statusCard(ctx, o, back) {
		var card = h('section', { class: 'abm-card abm-statuscard' }, [h('h3', { text: T.update_status })]);
		var sel = h('select', { id: 'abm-new-status', class: 'abm-input' });
		if (cfg.settable.indexOf(o.status) === -1) { sel.appendChild(h('option', { value: '', text: '—', selected: 'selected', disabled: 'disabled' })); }
		cfg.settable.forEach(function (slug) { var op = h('option', { value: slug, text: statusLabel(slug) }); if (slug === o.status) { op.selected = true; } sel.appendChild(op); });
		var note = h('textarea', { id: 'abm-status-note', class: 'abm-input', rows: '2', maxlength: '500', placeholder: T.note_optional });
		var btn = h('button', { type: 'button', class: 'abm-btn', text: T.update });
		var msg = h('p', { class: 'abm-msg', role: 'status', 'aria-live': 'polite' });
		card.appendChild(h('div', { class: 'abm-filter-row' }, [field(T.new_status, sel, 'abm-new-status'), btn]));
		card.appendChild(field(T.note_optional, note, 'abm-status-note'));
		card.appendChild(msg);
		if (o.status === 'refunded' || (o.totals.refunded > 0)) { card.appendChild(h('p', { class: 'abm-sub', text: T.refund_hint })); }

		function say(text, ok) { msg.className = 'abm-msg ' + (ok ? 'ok' : 'err'); msg.textContent = text; }
		btn.addEventListener('click', function () {
			if (!sel.value) { return; }
			btn.disabled = true; msg.textContent = '';
			A.api('orders/' + o.id + '/status', { method: 'POST', body: { status: sel.value, from: o.status, note: note.value } }).then(function (res) {
				if (!ctx.alive()) { return; }
				draw(ctx, res.order, back);
				var m2 = ctx.mount.querySelector('.abm-statuscard .abm-msg');
				if (m2) { m2.className = 'abm-msg ' + (res.warning ? 'warn' : 'ok'); m2.textContent = res.warning ? T.status_warn : (res.changed ? T.status_updated : T.status_same); }
			}).catch(function (err) {
				btn.disabled = false;
				if (!ctx.alive() || A.authFailure(err)) { return; }
				if (err.status === 409) {
					A.api('orders/' + o.id).then(function (fresh) {
						if (!ctx.alive()) { return; }
						draw(ctx, fresh, back);
						var m3 = ctx.mount.querySelector('.abm-statuscard .abm-msg');
						if (m3) { m3.className = 'abm-msg err'; m3.textContent = T.status_conflict; }
					});
					return;
				}
				say(err.status === 404 ? T.order_missing : (err.status === 403 ? T.no_access : T.status_failed), false);
			});
		});
		return card;
	}
}());
