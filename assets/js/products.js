/* Products module: paginated catalogue, simple product create/edit, image upload and trash. */
(function () {
	'use strict';
	var A = window.ABM;
	if (!A) { return; }
	var h = A.h, T = A.T, cfg = A.cfg, PER_PAGE = 20;
	function tr(bn, en) { return cfg.lang === 'bn' ? bn : en; }
	function field(label, control, id) { return h('div', { class: 'abm-field' }, [h('label', { for: id, text: label }), control]); }
	function input(id, type, value, placeholder) { return h('input', { id: id, type: type || 'text', class: 'abm-input', value: value == null ? '' : String(value), placeholder: placeholder || '' }); }
	function select(id, options, value) {
		var el = h('select', { id: id, class: 'abm-input' });
		options.forEach(function (o) { var opt = h('option', { value: o.value, text: o.label }); if (String(o.value) === String(value)) { opt.selected = true; } el.appendChild(opt); });
		return el;
	}
	function setOptions(el, options, value) {
		el.textContent = '';
		options.forEach(function (o) { var opt = h('option', { value: o.value, text: o.label }); if (String(o.value) === String(value)) { opt.selected = true; } el.appendChild(opt); });
	}
	function linkedPicker(label, initial, currentId) {
		var ids = (initial || []).map(function (p) { return Number(p.id); }).filter(Boolean);
		var names = {}; (initial || []).forEach(function (p) { names[Number(p.id)] = p.name || ('#' + p.id); });
		var wrap = h('div', { class: 'abm-linked-picker' });
		var selected = h('div', { class: 'abm-linked-selected' });
		var search = input('abm-linked-search-' + Math.random().toString(36).slice(2), 'search', '', T.linked_search_placeholder);
		var searchBtn = btn(T.search_products, 'ghost', runSearch);
		var results = h('div', { class: 'abm-linked-results' });
		function renderSelected() {
			selected.textContent = '';
			ids.forEach(function (id) {
				var chip = h('span', { class: 'abm-linked-chip' }, [document.createTextNode(names[id] || ('#' + id))]);
				chip.appendChild(btn('×', 'ghost', function () { ids = ids.filter(function (v) { return v !== id; }); var cb = results.querySelector('input[value=\"' + id + '\"]'); if (cb) { cb.checked = false; } renderSelected(); }));
				selected.appendChild(chip);
			});
			if (!ids.length) { selected.appendChild(h('small', { class: 'abm-sub', text: T.no_linked_products })); }
		}
		function runSearch() {
			var q = search.value.trim(); if (q.length < 2) { results.textContent = T.search_min_chars; return; }
			searchBtn.disabled = true; results.textContent = T.loading;
			A.api('products?search=' + encodeURIComponent(q) + '&per_page=50&page=1').then(function (result) {
				results.textContent = '';
				var matches = (result.items || []).filter(function (p) { return Number(p.id) !== Number(currentId); });
				if (!matches.length) { results.textContent = T.no_linked_matches; return; }
				matches.forEach(function (p) {
					names[Number(p.id)] = p.name;
					var cb = h('input', { type: 'checkbox', value: p.id }); cb.checked = ids.indexOf(Number(p.id)) !== -1;
					cb.addEventListener('change', function () {
						var id = Number(p.id);
						if (cb.checked && ids.indexOf(id) === -1) { if (ids.length >= 50) { cb.checked = false; alert(T.linked_limit); return; } ids.push(id); }
						else if (!cb.checked) { ids = ids.filter(function (v) { return v !== id; }); }
						renderSelected();
					});
					results.appendChild(h('label', { class: 'abm-check abm-linked-result' }, [cb, document.createTextNode(p.name + (p.sku ? ' · ' + p.sku : ''))]));
				});
			}).catch(function (err) { results.textContent = err.data && err.data.message ? err.data.message : T.linked_search_failed; }).finally(function () { searchBtn.disabled = false; });
		}
		search.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); runSearch(); } });
		renderSelected(); wrap.appendChild(h('strong', { text: label })); wrap.appendChild(selected); wrap.appendChild(h('div', { class: 'abm-linked-search' }, [search, searchBtn])); wrap.appendChild(results);
		return { element: wrap, ids: function () { return ids.slice(); } };
	}
	function btn(label, cls, fn) { var b = h('button', { type: 'button', class: 'abm-btn' + (cls ? ' ' + cls : ''), text: label }); b.addEventListener('click', fn); return b; }
	function statusLabel(s) { return ({ publish: T.published, draft: T.draft, pending: T.pending, private: T.private })[s] || s; }
	function listUrl(s) { var p = new URLSearchParams(); if (s.search) p.set('search', s.search); if (s.status !== 'any') p.set('status', s.status); if (s.category) p.set('category', s.category); if (s.stock !== 'any') p.set('stock', s.stock); if (s.page > 1) p.set('page', String(s.page)); return cfg.base + 'products/' + (p.toString() ? '?' + p.toString() : ''); }

	A.views.products = function (ctx) {
		if (ctx.parts[0] === 'new') { form(ctx, null); }
		else if (ctx.parts.length && /^\d+$/.test(ctx.parts[0])) { edit(ctx, Number(ctx.parts[0])); }
		else { listing(ctx); }
	};

	function listing(ctx) {
		var q = ctx.query;
		var state = { search: q.get('search') || '', status: q.get('status') || 'any', category: q.get('category') || '', stock: q.get('stock') || 'any', page: Math.max(1, parseInt(q.get('page') || '1', 10) || 1) };
		var root = ctx.mount;
		root.appendChild(h('div', { class: 'abm-head' }, [h('div', null, [h('h2', { text: cfg.modules.products }), h('p', { text: T.products_help })]), btn(T.add_product, '', function () { A.navigate(cfg.base + 'products/new/'); })]));
		root.appendChild(A.skeleton(3));
		var p = new URLSearchParams({ page: String(state.page), per_page: String(PER_PAGE), status: state.status, stock: state.stock });
		if (state.search) p.set('search', state.search); if (state.category) p.set('category', state.category);
		A.api('products?' + p.toString()).then(function (d) {
			if (!ctx.alive()) return;
			if (!d.items.length && d.total && state.page > d.total_pages) { A.navigate(listUrl(Object.assign({}, state, { page: Math.max(1, d.total_pages) })), true); return; }
			A.clear(root);
			root.appendChild(h('div', { class: 'abm-head' }, [h('div', null, [h('h2', { text: cfg.modules.products }), h('p', { text: A.tpl(T.n_products, { n: A.num(d.total) }) })]), btn(T.add_product, '', function () { A.navigate(cfg.base + 'products/new/'); })]));
			root.appendChild(filters(state, d.categories));
			root.appendChild(bulkBar(d.items));
			root.appendChild(table(d.items));
			root.appendChild(pagination(state, d));
		}).catch(function (err) { if (!ctx.alive() || A.authFailure(err)) return; A.clear(root); root.appendChild(A.errorBox(err, function () { A.navigate(location.pathname + location.search, true); })); });
	}

	function filters(state, categories) {
		var form = h('form', { class: 'abm-filters' });
		var search = input('abm-product-search', 'search', state.search, T.product_search);
		var status = select('abm-product-status', [{ value: 'any', label: T.all_statuses }, { value: 'publish', label: T.published }, { value: 'draft', label: T.draft }, { value: 'pending', label: T.pending }, { value: 'private', label: T.private }], state.status);
		var catOpts = [{ value: '', label: T.all_categories }].concat(categories.map(function (c) { return { value: c.id, label: c.name }; }));
		var cat = select('abm-product-category', catOpts, state.category);
		var stock = select('abm-product-stock', [{ value: 'any', label: T.all_stock }, { value: 'instock', label: T.in_stock }, { value: 'outofstock', label: T.out_stock }, { value: 'onbackorder', label: T.backorder }], state.stock);
		var go = h('button', { type: 'submit', class: 'abm-btn', text: T.search });
		form.appendChild(h('div', { class: 'abm-filter-row' }, [search, go]));
		form.appendChild(h('div', { class: 'abm-filter-row' }, [field(T.status, status, status.id), field(T.category, cat, cat.id), field(T.stock, stock, stock.id), A.link(cfg.base + 'products/', T.reset, 'abm-btn ghost')]));
		form.addEventListener('submit', function (e) { e.preventDefault(); A.navigate(listUrl({ search: search.value.trim(), status: status.value, category: cat.value, stock: stock.value, page: 1 })); });
		[status, cat, stock].forEach(function (el) { el.addEventListener('change', function () { form.requestSubmit(); }); });
		return form;
	}

	function table(items) {
		var box = h('section', { class: 'abm-card' });
		if (!items.length) { box.appendChild(h('p', { class: 'abm-empty', text: T.no_products })); return box; }
		var table = h('table', { class: 'abm-table' });
		table.appendChild(h('thead', null, [h('tr', null, [h('th', null, [h('input', { type: 'checkbox', class: 'abm-select-all', 'aria-label': T.select_all })]), h('th', { text: T.product }), h('th', { text: T.sku }), h('th', { text: T.price }), h('th', { text: T.stock }), h('th', { text: T.status }), h('th', { text: T.actions })])]));
		var body = h('tbody');
		items.forEach(function (p) {
			var name = h('a', { href: cfg.base + 'products/' + p.id + '/', text: p.name || ('#' + p.id) });
			name.addEventListener('click', function (e) { if (!e.metaKey && !e.ctrlKey) { e.preventDefault(); A.navigate(name.href); } });
			var titleCell = h('td', { 'data-label': T.product }, [h('div', { class: 'abm-product-cell' }, [p.image ? h('img', { src: p.image, alt: '', class: 'abm-product-thumb' }) : h('span', { class: 'abm-product-thumb empty', text: '—' }), name])]);
			var stockText = p.manage_stock ? (p.stock_quantity == null ? '—' : A.num(p.stock_quantity)) : statusStock(p.stock_status);
			var rowCheck = h('input', { type: 'checkbox', class: 'abm-product-select', value: p.id, 'aria-label': T.select_product });
			body.appendChild(h('tr', null, [h('td', null, [rowCheck]), titleCell, h('td', { 'data-label': T.sku, text: p.sku || '—' }), h('td', { 'data-label': T.price, class: 'num', text: A.money(p.price) }), h('td', { 'data-label': T.stock, text: stockText }), h('td', { 'data-label': T.status }, [h('span', { class: 'abm-badge', text: statusLabel(p.status) })]), h('td', { 'data-label': T.actions }, [A.link(cfg.base + 'products/' + p.id + '/', T.edit, 'abm-btn ghost')])]));
		});
		table.appendChild(body); var wrap = h('div', { class: 'abm-tablewrap' }, [table]); var selectAll = table.querySelector('.abm-select-all'); selectAll.addEventListener('change', function () { table.querySelectorAll('.abm-product-select').forEach(function (cb) { cb.checked = selectAll.checked; }); }); box.appendChild(wrap); return box;
	}
	function bulkBar(items) {
		var bar = h('div', { class: 'abm-bulk-bar' });
		var action = select('abm-product-bulk-action', [{ value: '', label: T.bulk_action }, { value: 'publish', label: T.publish_selected }, { value: 'draft', label: T.draft_selected }, { value: 'trash', label: T.trash_selected }], '');
		var run = btn(T.apply, 'ghost', function () {
			var ids = Array.prototype.slice.call(document.querySelectorAll('.abm-product-select:checked')).map(function (cb) { return Number(cb.value); });
			if (!ids.length || !action.value) { alert(T.select_products_action); return; }
			if ('trash' === action.value && !window.confirm(T.confirm_bulk_trash)) return;
			run.disabled = true;
			A.api('products/bulk', { method: 'POST', body: { ids: ids, action: action.value } }).then(function (result) {
				if (result.failed && result.failed.length) alert(A.tpl(T.bulk_partial, { done: result.count, failed: result.failed.length }));
				A.navigate(location.pathname + location.search, true);
			}).catch(function (err) { if (!A.authFailure(err)) alert(err.data && err.data.message ? err.data.message : T.bulk_failed); run.disabled = false; });
		});
		bar.appendChild(action); bar.appendChild(run); return bar;
	}
	function statusStock(s) { return ({ instock: T.in_stock, outofstock: T.out_stock, onbackorder: T.backorder })[s] || s; }
	function pagination(state, d) {
		var wrap = h('div', { class: 'abm-pagination' });
		wrap.appendChild(h('span', { text: A.tpl(T.page_of, { page: A.num(d.page), pages: A.num(Math.max(1, d.total_pages)) }) }));
		if (d.page > 1) wrap.appendChild(btn(T.prev, 'ghost', function () { A.navigate(listUrl(Object.assign({}, state, { page: state.page - 1 }))); }));
		if (d.page < d.total_pages) wrap.appendChild(btn(T.next, 'ghost', function () { A.navigate(listUrl(Object.assign({}, state, { page: state.page + 1 }))); }));
		return wrap;
	}

	function edit(ctx, id) {
		var root = ctx.mount;
		if (id === 0) { form(ctx, null); return; }
		root.appendChild(h('div', { class: 'abm-head' }, [h('h2', { text: T.loading })]));
		A.api('products/' + id).then(function (p) { if (ctx.alive()) { A.clear(root); if (['simple', 'variable'].indexOf(p.type) === -1) { root.appendChild(h('div', { class: 'abm-head' }, [h('h2', { text: T.view_product })])); root.appendChild(h('div', { class: 'abm-card' }, [h('p', { text: T.readonly_product_type }), A.link(cfg.base + 'products/', T.back_products, 'abm-btn ghost')])); } else { form(ctx, p); } } }).catch(function (err) { if (!ctx.alive() || A.authFailure(err)) return; A.clear(root); root.appendChild(A.errorBox(err, function () { A.navigate(location.pathname, true); })); });
	}

	function form(ctx, product) {
		var root = ctx.mount, isNew = !product;
		var data = product || { name: '', sku: '', regular_price: '', sale_price: '', stock_quantity: '', stock_status: 'instock', manage_stock: false, status: 'draft', description: '', short_description: '', image_id: 0, image: '', category_ids: [] };
		root.appendChild(h('div', { class: 'abm-head' }, [h('div', null, [h('h2', { text: isNew ? T.add_product : T.edit_product }), h('p', { text: T.simple_product_note })]), A.link(cfg.base + 'products/', T.back_products, 'abm-btn ghost')]));
		var box = h('form', { class: 'abm-card abm-product-form' });
		var name = input('abm-p-name', 'text', data.name); name.required = true;
		var productType = select('abm-p-type', [{ value: 'simple', label: tr('সাধারণ পণ্য (Simple)', 'Simple product') }, { value: 'variable', label: tr('ভ্যারিয়েশনসহ পণ্য (Variable)', 'Variable product') }], data.product_type || data.type || 'simple');
		var sku = input('abm-p-sku', 'text', data.sku);
		var slug = input('abm-p-slug', 'text', data.slug || '');
		var regular = input('abm-p-regular', 'number', data.regular_price); regular.min = '0'; regular.step = '0.01';
		var sale = input('abm-p-sale', 'number', data.sale_price); sale.min = '0'; sale.step = '0.01';
		var saleFrom = input('abm-p-sale-from', 'datetime-local', data.sale_from || '');
		var saleTo = input('abm-p-sale-to', 'datetime-local', data.sale_to || '');
		var taxStatus = select('abm-p-tax-status', [{ value: 'taxable', label: 'Taxable' }, { value: 'shipping', label: 'Shipping only' }, { value: 'none', label: 'None' }], data.tax_status || 'taxable');
		var taxClassOptions = [{ value: '', label: 'Standard' }];
		(data.tax_classes || []).forEach(function (c) { if (c !== '') taxClassOptions.push({ value: c, label: c.replace(/-/g, ' ').replace(/\\b\\w/g, function (x) { return x.toUpperCase(); }) }); });
		var taxClass = select('abm-p-tax-class', taxClassOptions, data.tax_class || '');
		var weight = input('abm-p-weight', 'number', data.weight || ''); weight.min = '0'; weight.step = 'any';
		var length = input('abm-p-length', 'number', data.length || ''); length.min = '0'; length.step = 'any';
		var width = input('abm-p-width', 'number', data.width || ''); width.min = '0'; width.step = 'any';
		var height = input('abm-p-height', 'number', data.height || ''); height.min = '0'; height.step = 'any';
		var shippingClass = select('abm-p-shipping-class', [{ value: 0, label: T.no_shipping_class }], data.shipping_class_id || 0);
		var purchaseNote = h('textarea', { id: 'abm-p-purchase-note', class: 'abm-input', rows: '3' }); purchaseNote.value = data.purchase_note || '';
		var menuOrder = input('abm-p-menu-order', 'number', data.menu_order || 0); menuOrder.step = '1';
		var reviewsAllowed = h('input', { id: 'abm-p-reviews', type: 'checkbox' }); reviewsAllowed.checked = data.reviews_allowed !== false;
		var upsellPicker = linkedPicker(T.upsells, data.upsell_products || [], data.id || 0);
		var crossSellPicker = linkedPicker(T.cross_sells, data.cross_sell_products || [], data.id || 0);
		var manage = h('input', { id: 'abm-p-manage', type: 'checkbox' }); manage.checked = !!data.manage_stock;
		var quantity = input('abm-p-qty', 'number', data.stock_quantity == null ? '' : data.stock_quantity); quantity.min = '0'; quantity.step = '1';
		var stockStatus = select('abm-p-stock-status', [{ value: 'instock', label: T.in_stock }, { value: 'outofstock', label: T.out_stock }, { value: 'onbackorder', label: T.backorder }], data.stock_status);
		var visibility = select('abm-p-visibility', [{ value: 'visible', label: T.visibility_visible }, { value: 'catalog', label: T.visibility_catalog }, { value: 'search', label: T.visibility_search }, { value: 'hidden', label: T.visibility_hidden }], data.catalog_visibility || 'visible');
		var featured = h('input', { id: 'abm-p-featured', type: 'checkbox' }); featured.checked = !!data.featured;
		var status = select('abm-p-status', [{ value: 'draft', label: T.draft }, { value: 'publish', label: T.published }, { value: 'pending', label: T.pending }, { value: 'private', label: T.private }], data.status);
		var short = h('textarea', { id: 'abm-p-short', class: 'abm-input', rows: '3' }); short.value = data.short_description || '';
		var desc = h('textarea', { id: 'abm-p-desc', class: 'abm-input', rows: '6' }); desc.value = data.description || '';
		var categories = h('div', { class: 'abm-taxonomy-list abm-category-checks' });
		var categoryName = input('abm-p-category-new', 'text', '', T.category_name_placeholder);
		var categoryParent = select('abm-p-category-parent', [{ value: 0, label: T.no_parent_category }], 0);
		var categoryAdd = btn(T.add_category, 'ghost', function () {
			var label = categoryName.value.trim(); if (!label) { categoryName.focus(); return; }
			categoryAdd.disabled = true;
			A.api('products/terms', { method: 'POST', body: { taxonomy: 'product_cat', name: label, parent: Number(categoryParent.value || 0) } }).then(function (term) {
				loadTaxonomies(); categoryName.value = ''; categoryName.placeholder = T.category_added;
			}).catch(function (err) { alert(err.data && err.data.message ? err.data.message : (err.message || T.category_failed)); }).finally(function () { categoryAdd.disabled = false; });
		});
		var categoryCreate = h('div', { class: 'abm-term-create' }, [categoryName, categoryParent, categoryAdd]);
		var tags = h('div', { class: 'abm-taxonomy-list' });
		var tagName = input('abm-p-tag-new', 'text', '', T.new_tag_placeholder);
		var tagAdd = btn(T.add_tag, 'ghost', function () { createTerm('product_tag', tagName, tags, tagAdd); });
		var tagCreate = h('div', { class: 'abm-term-create' }, [tagName, tagAdd]);
		var brands = h('div', { class: 'abm-taxonomy-list' });
		var brandName = input('abm-p-brand-new', 'text', '', T.new_brand_placeholder);
		var brandAdd = btn(T.add_brand, 'ghost', function () { if (!taxData.brand_taxonomy) return; createTerm(taxData.brand_taxonomy, brandName, brands, brandAdd); });
		var brandCreate = h('div', { class: 'abm-term-create' }, [brandName, brandAdd]);
		var taxData = { categories: [], tags: [], brands: [], brand_taxonomy: '' };
		function renderTerms(container, terms, selected, kind) {
			container.textContent = '';
			terms.forEach(function (term) {
				var cb = h('input', { type: 'checkbox', value: term.id }); cb.checked = (selected || []).indexOf(Number(term.id)) !== -1;
				var label = h('label', { class: 'abm-check abm-term-row' }, [cb, document.createTextNode(term.name)]);
				if (kind === 'category') { label.style.paddingLeft = (8 + Number(term.depth || 0) * 18) + 'px'; }
				container.appendChild(label);
			});
		}
		function loadTaxonomies() {
			A.api('products/taxonomies').then(function (result) {
				if (!ctx.alive()) return; taxData = result; setOptions(globalAttrSelect, [{ value: '', label: tr('Global attribute বেছে নিন', 'Choose a global attribute') }].concat((result.global_attributes || []).map(function (a) { return { value: a.taxonomy, label: a.name }; })), globalAttrSelect.value); data.weight_unit = result.weight_unit || data.weight_unit; data.dimension_unit = result.dimension_unit || data.dimension_unit;
				renderTerms(categories, result.categories || [], data.category_ids || [], 'category');
				renderTerms(tags, result.tags || [], data.tag_ids || [], 'tag');
				renderTerms(brands, result.brands || [], data.brand_ids || [], 'brand');
				categoryParent.textContent = ''; categoryParent.appendChild(h('option', { value: '0', text: T.no_parent_category }));
				(result.categories || []).forEach(function (term) { categoryParent.appendChild(h('option', { value: term.id, text: new Array(Number(term.depth || 0) + 1).join('— ') + term.name })); });
				var shippingOptions = [{ value: 0, label: T.no_shipping_class }]; (result.shipping_classes || []).forEach(function (term) { shippingOptions.push({ value: term.id, label: term.name }); }); setOptions(shippingClass, shippingOptions, data.shipping_class_id || 0);
				if (!result.brand_taxonomy) { brandName.disabled = true; brandAdd.disabled = true; brandCreate.appendChild(h('small', { class: 'abm-sub', text: T.no_brand_taxonomy })); }
			}).catch(function () { categories.appendChild(h('p', { class: 'abm-sub', text: T.taxonomy_load_failed })); });
		}
		function createTerm(taxonomy, nameInput, container, button) {
			var label = nameInput.value.trim(); if (!label) { nameInput.focus(); return; }
			button.disabled = true;
			A.api('products/terms', { method: 'POST', body: { taxonomy: taxonomy, name: label } }).then(function () { nameInput.value = ''; loadTaxonomies(); }).catch(function (err) { alert(err.data && err.data.message ? err.data.message : (err.message || T.category_failed)); }).finally(function () { button.disabled = false; });
		}
		var variableWrap = h('section', { class: 'abm-variable-builder' });
		var globalAttrSelect = select('abm-p-global-attribute', [{ value: '', label: tr('Global attribute বেছে নিন', 'Choose a global attribute') }], '');
		var customAttrName = input('abm-p-custom-attribute', 'text', '', tr('যেমন: Size', 'Example: Size'));
		var attrValues = input('abm-p-attribute-values', 'text', '', tr('কমা দিয়ে মান লিখুন: S, M, L', 'Comma-separated values: S, M, L'));
		loadTaxonomies();
		var attrRows = (data.variable_attributes || []).map(function (a) { return { name: a.taxonomy ? (a.label || a.name) : a.name, label: a.label || a.name, taxonomy: a.taxonomy || '', options: a.options || [], visible: a.visible !== false }; });
		var variationRows = (data.variations || []).map(function (v) { return Object.assign({}, v); });
		var attrList = h('div', { class: 'abm-variable-attributes' });
		var variationList = h('div', { class: 'abm-variation-list' });
		function attrKey(a) { return String(a.taxonomy || a.name || '').toLowerCase().replace(/[^a-z0-9_]+/g, '-').replace(/^-|-$/g, ''); }
		function renderAttributes() {
			attrList.textContent = '';
			attrRows.forEach(function (a, i) { var line = h('div', { class: 'abm-variable-attribute-row' }, [h('span', { text: (a.label || a.name || a.taxonomy) + ': ' + a.options.join(', ') }), btn('×', 'danger', function () { attrRows.splice(i, 1); variationRows = []; renderAttributes(); renderVariations(); })]); attrList.appendChild(line); });
		}
		function buildVariations() {
			if (!attrRows.length) { alert(tr('আগে অন্তত একটি Attribute যোগ করুন।', 'Add at least one attribute first.')); return; }
			var combinations = [{}];
			attrRows.forEach(function (a) { var key = attrKey(a); var next = []; combinations.forEach(function (combo) { a.options.forEach(function (value) { var copy = Object.assign({}, combo); copy[key] = String(value); next.push(copy); }); }); combinations = next; });
			if (combinations.length > 100) { alert(tr('সর্বোচ্চ ১০০টি Variation তৈরি করা যাবে। Attribute-এর মান কমান।', 'A maximum of 100 variations can be generated. Reduce the attribute values.')); return; }
			var old = {}; variationRows.forEach(function (v) { old[JSON.stringify(v.attributes || {})] = v; });
			variationRows = combinations.map(function (attrs) { var prior = old[JSON.stringify(attrs)] || {}; return Object.assign({ id: 0, attributes: attrs, regular_price: '', sale_price: '', sku: '', manage_stock: false, stock_quantity: '', stock_status: 'instock', enabled: true, image_id: 0 }, prior, { attributes: attrs }); });
			renderVariations();
		}
		function renderVariations() {
			variationList.textContent = '';
			if (!variationRows.length) { variationList.appendChild(h('p', { class: 'abm-sub', text: tr('Attribute যোগ করে “Generate variations” চাপুন।', 'Add attributes, then click “Generate variations”.') })); return; }
			variationRows.forEach(function (v, i) {
				var card = h('div', { class: 'abm-variation-card' });
				var label = Object.keys(v.attributes || {}).map(function (k) { return k + ': ' + v.attributes[k]; }).join(' / ');
				var price = input('abm-v-price-' + i, 'number', v.regular_price || ''); price.min = '0'; price.step = '0.01';
				var salePrice = input('abm-v-sale-' + i, 'number', v.sale_price || ''); salePrice.min = '0'; salePrice.step = '0.01';
				var vSku = input('abm-v-sku-' + i, 'text', v.sku || '', tr('SKU (ঐচ্ছিক)', 'SKU (optional)'));
				var qty = input('abm-v-qty-' + i, 'number', v.stock_quantity == null ? '' : v.stock_quantity); qty.min = '0'; qty.step = '1';
				var enabled = h('input', { type: 'checkbox' }); enabled.checked = v.enabled !== false;
				var manageStock = h('input', { type: 'checkbox' }); manageStock.checked = !!v.manage_stock;
				var status = select('abm-v-status-' + i, [{ value: 'instock', label: tr('স্টকে আছে', 'In stock') }, { value: 'outofstock', label: tr('স্টক শেষ', 'Out of stock') }, { value: 'onbackorder', label: tr('Backorder', 'On backorder') }], v.stock_status || 'instock');
				var vWeight = input('abm-v-weight-' + i, 'number', v.weight || ''); vWeight.min = '0'; vWeight.step = 'any';
				var vLength = input('abm-v-length-' + i, 'number', v.length || ''); vLength.min = '0'; vLength.step = 'any';
				var vWidth = input('abm-v-width-' + i, 'number', v.width || ''); vWidth.min = '0'; vWidth.step = 'any';
				var vHeight = input('abm-v-height-' + i, 'number', v.height || ''); vHeight.min = '0'; vHeight.step = 'any';
				var imageId = input('abm-v-image-' + i, 'hidden', v.image_id || 0);
				var imageFile = h('input', { type: 'file', accept: 'image/jpeg,image/png,image/gif,image/webp', class: 'abm-input' });
				var imageNote = h('small', { class: 'abm-sub', text: v.image ? tr('বর্তমান variation image আছে', 'A variation image is already set') : tr('আলাদা ছবি (ঐচ্ছিক)', 'Separate image (optional)') });
				imageFile.addEventListener('change', function () { var f = imageFile.files && imageFile.files[0]; if (!f) return; if (f.size > 8 * 1024 * 1024) { imageNote.textContent = T.image_too_large; return; } var fd = new FormData(); fd.append('file', f, f.name); imageFile.disabled = true; fetch(cfg.rest + 'products/image', { method: 'POST', credentials: 'same-origin', headers: { 'X-WP-Nonce': cfg.nonce, 'Accept': 'application/json' }, body: fd }).then(function (r) { return r.json().then(function (j) { if (!r.ok) throw new Error(j.message || T.upload_failed); return j; }); }).then(function (j) { imageId.value = j.id; imageNote.textContent = T.uploaded; }).catch(function (e) { imageNote.textContent = e.message; }).finally(function () { imageFile.disabled = false; }); });
				card.appendChild(h('strong', { text: label }));
				card.appendChild(h('div', { class: 'abm-product-grid two' }, [field('Regular Price', price, price.id), field('Sale Price', salePrice, salePrice.id), field('SKU', vSku, vSku.id), field('Stock Quantity', qty, qty.id), field('Stock status', status, status.id), h('div', { class: 'abm-variation-flags' }, [h('label', { class: 'abm-check' }, [manageStock, document.createTextNode(tr('স্টক পরিমাণ নিয়ন্ত্রণ', 'Manage stock quantity'))]), h('label', { class: 'abm-check' }, [enabled, document.createTextNode(tr('Variation চালু', 'Variation enabled'))])]) ]));
				card.appendChild(h('div', { class: 'abm-product-grid two' }, [field(tr('ওজন', 'Weight') + ' (' + (data.weight_unit || 'kg') + ')', vWeight, vWeight.id), field(tr('দৈর্ঘ্য', 'Length') + ' (' + (data.dimension_unit || 'cm') + ')', vLength, vLength.id), field(tr('প্রস্থ', 'Width') + ' (' + (data.dimension_unit || 'cm') + ')', vWidth, vWidth.id), field(tr('উচ্চতা', 'Height') + ' (' + (data.dimension_unit || 'cm') + ')', vHeight, vHeight.id)]));
				card.appendChild(field(tr('Variation Image', 'Variation image'), h('div', { class: 'abm-image-upload' }, [imageFile, imageNote, imageId]), ''));
				variationList.appendChild(card);
				v._controls = { price: price, sale: salePrice, sku: vSku, qty: qty, enabled: enabled, manage: manageStock, status: status, image: imageId, weight: vWeight, length: vLength, width: vWidth, height: vHeight };
			});
		}
		var addAttr = btn(tr('Attribute যোগ করুন', 'Add attribute'), 'ghost', function () { var selected = globalAttrSelect.value; var global = (taxData.global_attributes || []).filter(function (a) { return a.taxonomy === selected; })[0]; var label = global ? global.name : customAttrName.value.trim(); var values = attrValues.value.split(',').map(function (v) { return v.trim(); }).filter(Boolean); if (!label || !values.length) { alert(tr('Attribute-এর নাম এবং অন্তত একটি মান দিন।', 'Enter an attribute name and at least one value.')); return; } if (attrRows.some(function (a) { return attrKey(a) === attrKey({ name: label, taxonomy: selected }); })) { alert(tr('এই Attribute আগে যোগ করা হয়েছে।', 'This attribute has already been added.')); return; } if (global) { values = values.map(function (v) { var term = (global.options || []).filter(function (o) { return o.name.toLowerCase() === v.toLowerCase() || o.slug.toLowerCase() === v.toLowerCase(); })[0]; return term ? term.slug : v.toLowerCase().trim().replace(/\s+/g, '-'); }); } attrRows.push({ name: label, taxonomy: selected, options: values, visible: true }); customAttrName.value = ''; attrValues.value = ''; globalAttrSelect.value = ''; variationRows = []; renderAttributes(); renderVariations(); });
		var generateBtn = btn(tr('Generate variations', 'Generate variations'), '', buildVariations);
		variableWrap.appendChild(h('h3', { class: 'abm-product-section-title', text: tr('ভ্যারিয়েশন সেটআপ', 'Variation setup') }));
		variableWrap.appendChild(h('p', { class: 'abm-sub', text: tr('যেমন Size: S, M, L অথবা Color: Black, White। একাধিক Attribute দিলে সব সম্ভাব্য combination তৈরি হবে। সর্বোচ্চ ১০০টি।', 'Example: Size: S, M, L or Color: Black, White. Multiple attributes generate every possible combination. Maximum 100 variations.') }));
		variableWrap.appendChild(field(tr('Global Attribute (ঐচ্ছিক)', 'Global attribute (optional)'), globalAttrSelect, globalAttrSelect.id));
		variableWrap.appendChild(field(tr('Custom Attribute Name', 'Custom attribute name'), customAttrName, customAttrName.id));
		variableWrap.appendChild(field(tr('Attribute Values', 'Attribute values'), attrValues, attrValues.id));
		variableWrap.appendChild(h('small', { class: 'abm-sub', text: tr('Global Attribute ব্যবহার করলে তার মানগুলো আগে WooCommerce → Products → Attributes থেকে তৈরি থাকতে হবে।', 'For global attributes, values must already exist under WooCommerce → Products → Attributes.') }));
		variableWrap.appendChild(h('div', { class: 'abm-form-actions' }, [addAttr])); variableWrap.appendChild(attrList); variableWrap.appendChild(generateBtn); variableWrap.appendChild(variationList);
		function updateProductTypeUI() { variableWrap.hidden = productType.value !== 'variable'; if (productType.value === 'variable') { regular.closest('.abm-field').hidden = true; sale.closest('.abm-field').hidden = true; saleFrom.closest('.abm-field').hidden = true; saleTo.closest('.abm-field').hidden = true; manageLabel.hidden = true; quantity.closest('.abm-field').hidden = true; stockStatus.closest('.abm-field').hidden = true; } else { regular.closest('.abm-field').hidden = false; sale.closest('.abm-field').hidden = false; saleFrom.closest('.abm-field').hidden = false; saleTo.closest('.abm-field').hidden = false; manageLabel.hidden = false; quantity.closest('.abm-field').hidden = false; stockStatus.closest('.abm-field').hidden = false; } }
		productType.addEventListener('change', updateProductTypeUI); renderAttributes(); renderVariations();
		var imageId = input('abm-p-image-id', 'hidden', data.image_id || 0);
		var preview = data.image ? h('img', { src: data.image, alt: '', class: 'abm-product-preview' }) : h('div', { class: 'abm-product-preview empty', text: T.no_image });
		var file = h('input', { id: 'abm-p-image', type: 'file', accept: 'image/jpeg,image/png,image/gif,image/webp', class: 'abm-input' });
		var uploadMsg = h('p', { class: 'abm-sub' });
		file.addEventListener('change', function () {
			if (!file.files || !file.files[0]) return;
			var selected = file.files[0];
			if (selected.size > 8 * 1024 * 1024) { uploadMsg.textContent = T.image_too_large; file.value = ''; return; }
			var fd = new FormData(); fd.append('file', selected, selected.name); uploadMsg.textContent = T.uploading; file.disabled = true;
			fetch(cfg.rest + 'products/image', { method: 'POST', credentials: 'same-origin', headers: { 'X-WP-Nonce': cfg.nonce, 'Accept': 'application/json' }, body: fd }).then(function (r) { return r.json().then(function (j) { if (!r.ok) { var e = new Error(j.message || T.upload_failed); e.status = r.status; throw e; } return j; }); }).then(function (j) {
				if (!j.id || !j.url) throw new Error(T.upload_failed);
				imageId.value = j.id; if (preview.tagName !== 'IMG') { var img = h('img', { class: 'abm-product-preview', alt: '' }); preview.replaceWith(img); preview = img; }
				preview.src = j.url; uploadMsg.textContent = T.uploaded;
			}).catch(function (e) { uploadMsg.textContent = e.message || T.upload_failed; }).finally(function () { file.disabled = false; });
		});

		var galleryIds = (data.gallery_image_ids || []).map(Number);
		var galleryWrap = h('div', { class: 'abm-gallery-wrap' });
		var galleryInput = h('input', { type: 'file', accept: 'image/jpeg,image/png,image/gif,image/webp', multiple: true, class: 'abm-input' });
		var galleryMsg = h('p', { class: 'abm-sub' });
		function renderGallery() {
			galleryWrap.textContent = '';
			(galleryIds || []).forEach(function (id) {
				var existing = (data.gallery_images || []).filter(function (im) { return Number(im.id) === Number(id); })[0];
				var tile = h('div', { class: 'abm-gallery-item' });
				if (existing && existing.url) tile.appendChild(h('img', { src: existing.url, alt: '' }));
				else tile.appendChild(h('span', { text: '#' + id }));
				tile.appendChild(btn('×', 'danger', function () { galleryIds = galleryIds.filter(function (v) { return Number(v) !== Number(id); }); renderGallery(); }));
				galleryWrap.appendChild(tile);
			});
		}
		galleryInput.addEventListener('change', function () {
			var files = Array.prototype.slice.call(galleryInput.files || []);
			if (!files.length) return;
			galleryInput.disabled = true;
			var chain = Promise.resolve();
			files.forEach(function (selected) {
				chain = chain.then(function () {
					if (selected.size > 8 * 1024 * 1024) { galleryMsg.textContent = selected.name + ': ' + T.image_too_large; return; }
					if (galleryIds.length >= 20) { galleryMsg.textContent = 'Gallery limit: 20 images.'; return; }
					var fd = new FormData(); fd.append('file', selected, selected.name);
					return fetch(cfg.rest + 'products/image', { method: 'POST', credentials: 'same-origin', headers: { 'X-WP-Nonce': cfg.nonce, 'Accept': 'application/json' }, body: fd }).then(function (r) { return r.json().then(function (j) { if (!r.ok) throw new Error(j.message || T.upload_failed); return j; }); }).then(function (j) {
						if (!j.id) throw new Error(T.upload_failed);
						galleryIds.push(Number(j.id)); (data.gallery_images || (data.gallery_images = [])).push({ id: Number(j.id), url: j.url }); renderGallery(); galleryMsg.textContent = T.uploaded;
					});
				});
			});
			chain.catch(function (err) { galleryMsg.textContent = err.message || T.upload_failed; }).finally(function () { galleryInput.disabled = false; galleryInput.value = ''; });
		});
		renderGallery();
		var basicSection = h('section', { class: 'abm-product-step' });
		basicSection.appendChild(h('h3', { class: 'abm-product-step-title', text: tr('ধাপ ১: পণ্যের মৌলিক তথ্য', 'Step 1: Product basics') }));
		basicSection.appendChild(field(T.product_name, name, name.id));
		basicSection.appendChild(field(tr('পণ্যের ধরন', 'Product type'), productType, productType.id));
		basicSection.appendChild(variableWrap);
		basicSection.appendChild(h('div', { class: 'abm-product-grid two' }, [field(T.sku, sku, sku.id), field(T.product_slug, slug, slug.id)]));
		basicSection.appendChild(h('div', { class: 'abm-product-grid two' }, [field(T.regular_price, regular, regular.id), field(T.sale_price, sale, sale.id)]));
		basicSection.appendChild(field(T.description_short, short, short.id));
		basicSection.appendChild(field(T.description, desc, desc.id));
		basicSection.appendChild(field(T.product_image, h('div', { class: 'abm-image-upload' }, [preview, file, uploadMsg, imageId]), file.id));
		basicSection.appendChild(field(T.categories, h('div', { class: 'abm-category-manager' }, [categories, categoryCreate]), ''));
		basicSection.appendChild(h('div', { class: 'abm-product-grid two' }, [field(T.product_status, status, status.id), h('label', { class: 'abm-check' }, [featured, document.createTextNode(T.featured_product)])]));
		box.appendChild(basicSection);
		var inventorySection = h('details', { class: 'abm-product-disclosure' });
		var manageLabel = h('label', { class: 'abm-check' }, [manage, document.createTextNode(T.manage_stock)]);
		inventorySection.appendChild(h('summary', { text: tr('ধাপ ২: স্টক ও ডেলিভারি সেটিংস', 'Step 2: Stock and shipping') }));
		inventorySection.appendChild(field(T.stock_status, stockStatus, stockStatus.id));
		inventorySection.appendChild(manageLabel);
		inventorySection.appendChild(field(T.stock_quantity, quantity, quantity.id));
		inventorySection.appendChild(h('div', { class: 'abm-product-grid two' }, [field(T.weight + (data.weight_unit ? ' (' + data.weight_unit + ')' : ''), weight, weight.id), field(T.shipping_class, shippingClass, shippingClass.id)]));
		inventorySection.appendChild(h('div', { class: 'abm-product-grid three' }, [field(T.length + (data.dimension_unit ? ' (' + data.dimension_unit + ')' : ''), length, length.id), field(T.width + (data.dimension_unit ? ' (' + data.dimension_unit + ')' : ''), width, width.id), field(T.height + (data.dimension_unit ? ' (' + data.dimension_unit + ')' : ''), height, height.id)]));
		box.appendChild(inventorySection);
		var advancedSection = h('details', { class: 'abm-product-disclosure' });
		advancedSection.appendChild(h('summary', { text: tr('ধাপ ৩: অতিরিক্ত সেটিংস (ঐচ্ছিক)', 'Step 3: Additional settings (optional)') }));
		advancedSection.appendChild(h('div', { class: 'abm-product-grid two' }, [field('Sale starts', saleFrom, saleFrom.id), field('Sale ends', saleTo, saleTo.id)]));
		advancedSection.appendChild(h('div', { class: 'abm-product-grid two' }, [field('Tax status', taxStatus, taxStatus.id), field('Tax class', taxClass, taxClass.id)]));
		advancedSection.appendChild(field(T.product_tags, h('div', { class: 'abm-category-manager' }, [tags, tagCreate]), ''));
		advancedSection.appendChild(field(T.product_brands, h('div', { class: 'abm-category-manager' }, [brands, brandCreate]), ''));
		advancedSection.appendChild(field(tr('পণ্যের গ্যালারি', 'Product gallery'), h('div', { class: 'abm-gallery-manager' }, [galleryWrap, galleryInput, galleryMsg]), ''));
		advancedSection.appendChild(field(T.upsells, upsellPicker.element, ''));
		advancedSection.appendChild(field(T.cross_sells, crossSellPicker.element, ''));
		advancedSection.appendChild(field(T.purchase_note, purchaseNote, purchaseNote.id));
		advancedSection.appendChild(h('div', { class: 'abm-product-grid two' }, [field(T.menu_order, menuOrder, menuOrder.id), h('label', { class: 'abm-check abm-reviews-check' }, [reviewsAllowed, document.createTextNode(T.reviews_allowed)])]));
		advancedSection.appendChild(field(T.catalog_visibility, visibility, visibility.id));
		box.appendChild(advancedSection);
		updateProductTypeUI();
		var save = h('button', { type: 'submit', class: 'abm-btn', text: T.save_product });
		var cancel = A.link(cfg.base + 'products/', T.cancel, 'abm-btn ghost');
		box.appendChild(h('div', { class: 'abm-form-actions' }, [save, cancel]));
		box.addEventListener('submit', function (e) {
			e.preventDefault(); save.disabled = true; save.textContent = T.saving;
			var cats = Array.prototype.slice.call(categories.querySelectorAll('input:checked')).map(function (el) { return Number(el.value); });
			var currentVariations = variationRows.map(function (v) { var c = v._controls || {}; return { id: Number(v.id || 0), attributes: v.attributes || {}, regular_price: c.price ? c.price.value : v.regular_price, sale_price: c.sale ? c.sale.value : v.sale_price, sku: c.sku ? c.sku.value : v.sku, stock_quantity: c.qty ? c.qty.value : v.stock_quantity, enabled: c.enabled ? c.enabled.checked : v.enabled, manage_stock: c.manage ? c.manage.checked : v.manage_stock, stock_status: c.status ? c.status.value : v.stock_status, image_id: c.image ? Number(c.image.value || 0) : Number(v.image_id || 0), weight: c.weight ? c.weight.value : v.weight, length: c.length ? c.length.value : v.length, width: c.width ? c.width.value : v.width, height: c.height ? c.height.value : v.height }; }); var payload = { product_type: productType.value, variable_attributes: attrRows, variations: currentVariations, name: name.value.trim(), slug: slug.value.trim(), featured: featured.checked, catalog_visibility: visibility.value, tag_ids: Array.prototype.slice.call(tags.querySelectorAll('input:checked')).map(function (el) { return Number(el.value); }), brand_ids: Array.prototype.slice.call(brands.querySelectorAll('input:checked')).map(function (el) { return Number(el.value); }), sku: sku.value.trim(), regular_price: regular.value, sale_price: sale.value, sale_from: saleFrom.value, sale_to: saleTo.value, tax_status: taxStatus.value, tax_class: taxClass.value, weight: weight.value, length: length.value, width: width.value, height: height.value, shipping_class_id: Number(shippingClass.value || 0), upsell_ids: upsellPicker.ids(), cross_sell_ids: crossSellPicker.ids(), purchase_note: purchaseNote.value, menu_order: Number(menuOrder.value || 0), reviews_allowed: reviewsAllowed.checked, gallery_image_ids: galleryIds, manage_stock: manage.checked, stock_quantity: quantity.value === '' ? null : Number(quantity.value), stock_status: stockStatus.value, status: status.value, short_description: short.value, description: desc.value, category_ids: cats, image_id: Number(imageId.value || 0) };
			A.api(isNew ? 'products' : 'products/' + product.id, { method: isNew ? 'POST' : 'PUT', body: payload }).then(function () { A.navigate(cfg.base + 'products/'); }).catch(function (err) { if (A.authFailure(err)) return; save.disabled = false; save.textContent = T.save_product; alert(err.data && err.data.message ? err.data.message : (err.message || T.save_failed)); });
		});
		if (!isNew) { box.appendChild(btn(T.move_to_trash, 'danger', function () { if (!window.confirm(T.confirm_trash)) return; A.api('products/' + product.id, { method: 'DELETE' }).then(function () { A.navigate(cfg.base + 'products/'); }).catch(function (err) { if (!A.authFailure(err)) alert(T.delete_failed); }); })); }
		root.appendChild(box);
	}
})();
