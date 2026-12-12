/*! PSB equipment — dashboard editor: prices, discounts and models (product box + «محصولات ← تجهیزات و قطعات»).
 *  orig = قیمت اصلی, off = percent, sale = قیمت فروش. Saved as { price: sale, was: orig when a discount exists }.
 *  Values are posted as ONE JSON field (max_input_vars); the hidden field is kept in step on every change. */
(function () {
	'use strict';
	var root = document.querySelector('[data-eqa]');
	if (!root) return;
	var isBox = root.getAttribute('data-eqa') === 'box', json = root.querySelector('[data-eqa-json]');
	var $ = function (s, c) { return (c || root).querySelector(s); };
	var $$ = function (s, c) { return Array.prototype.slice.call((c || root).querySelectorAll(s)); };
	var fa = function (n) { return String(n).replace(/\d/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'[d]; }); };
	var latin = function (v) { return String(v || '').replace(/[۰-۹]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d); }).replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); }); };
	var num = function (v) { return parseInt(latin(v).replace(/\D+/g, ''), 10) || 0; };
	var sep = function (n) { return n ? String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ',') : ''; };
	var faSep = function (n) { return fa(sep(n).replace(/,/g, '٬')); };
	/** Selling prices stay round: to 1,000 toman, small prices to 100. */
	var round = function (n) { var s = n >= 100000 ? 1000 : 100; return n < 1000 ? Math.round(n) : Math.round(n / s) * s; };
	var norm = function (s) { return latin(s).replace(/ي/g, 'ی').replace(/ك/g, 'ک').replace(/[‌‎‏]/g, '').toLowerCase().replace(/\s+/g, ' ').trim(); };
	var P = function (tr, k) { return tr.querySelector('[data-p="' + k + '"]'); };
	var rowsOf = function (g) { return $$('tbody tr', g); };
	var groups = $$('[data-eqa-group]');

	/* ---------------------------------------------------------------- one row */
	function read(tr) {
		var o = num(P(tr, 'orig').value), s = num(P(tr, 'sale').value);
		if (!s) s = o;
		return { price: s, was: o > s ? o : 0 };
	}
	function setPrices(tr, orig, sale) {
		P(tr, 'orig').value = sep(orig); P(tr, 'sale').value = sep(sale);
		P(tr, 'off').value = orig > sale && sale ? Math.round(100 - 100 * sale / orig) : '';
		mark(tr);
	}
	function mark(tr) { tr.classList.toggle('has-off', read(tr).was > 0); }
	function priceInput(el) {
		var tr = el.closest('tr'), k = el.getAttribute('data-p'), o = P(tr, 'orig'), f = P(tr, 'off'), s = P(tr, 'sale');
		var pct = Math.min(99, num(f.value));
		if (k === 'off') {
			if (el.value !== '' && num(el.value) > 99) el.value = '99';
			if (!num(o.value)) o.value = s.value;
			s.value = sep(pct ? round(num(o.value) * (100 - pct) / 100) : num(o.value));
		} else if (k === 'orig') {
			s.value = sep(pct ? round(num(o.value) * (100 - pct) / 100) : num(o.value));
		} else {
			if (num(s.value) > num(o.value)) o.value = s.value; // never above the original price; below it = a discount.
			f.value = num(o.value) > num(s.value) && num(s.value) ? Math.round(100 - 100 * num(s.value) / num(o.value)) : '';
		}
		mark(tr);
	}
	function fmt(el) { // thousands separators while typing, caret kept by digits from the end.
		var end = el.value.length - el.selectionEnd, tail = latin(el.value.slice(el.value.length - end)).replace(/\D/g, '').length, v = sep(num(el.value));
		el.value = v;
		var i = v.length, c = 0; while (i > 0 && c < tail) { i--; if (/\d/.test(v[i])) c++; }
		try { el.setSelectionRange(i, i); } catch (e) {}
	}
	function rowData(tr) {
		var d = { key: tr.getAttribute('data-key') || '' }, p = read(tr);
		$$('[data-f]', tr).forEach(function (i) { d[i.getAttribute('data-f')] = i.value; });
		d.price = p.price; d.was = p.was;
		return d;
	}
	var snap = function (tr) { return JSON.stringify(rowData(tr)); };

	/* ---------------------------------------------------------------- state: hidden JSON, dirty bar, summaries */
	var base = new Map(), removed = 0, kind = $('[data-eqa-kind]'), submitting = false, first = {};
	function baseline() { $$('[data-eqa-group] tbody tr').forEach(function (tr) { base.set(tr, snap(tr)); }); }
	function sync() {
		var out = isBox ? [] : {}, n = removed;
		groups.forEach(function (g) {
			rowsOf(g).forEach(function (tr) {
				var changed = base.get(tr) !== snap(tr);
				tr.classList.toggle('is-dirty', changed);
				if (changed) n++;
				var d = rowData(tr);
				if (isBox) out.push(d);
				else if (changed) (out[g.getAttribute('data-pid')] = out[g.getAttribute('data-pid')] || {})[d.key] = { status: d.status, price: d.price, was: d.was };
			});
			summary(g); scope(g);
		});
		if (isBox) $$('.eqa-settings input, .eqa-settings select, .eqa-settings textarea, [data-eqa-on]').forEach(function (i) { if ((i.type === 'checkbox' ? i.checked : i.value) !== first[i.name]) n++; });
		json.value = JSON.stringify(out);
		dirty(n);
	}
	var count = 0;
	function dirty(n) {
		count = n;
		$('[data-eqa-dirty]').textContent = n ? fa(n) + ' تغییر ذخیره نشده است.' : 'تغییری ثبت نشده است.';
		$('[data-eqa-submit]').disabled = !n;
		$('.eqa-save').classList.toggle('is-on', n > 0);
	}
	function summary(g) {
		var el = isBox ? $('[data-eqa-sum]') : $('[data-eqa-sum]', g); if (!el) return;
		var r = rowsOf(g).map(read), pr = r.filter(function (x) { return x.price; }).map(function (x) { return x.price; });
		var off = r.filter(function (x) { return x.was; }).map(function (x) { return Math.round(100 - 100 * x.price / x.was); });
		var t = ['<i>' + fa(r.length) + ' مدل</i>'];
		if (pr.length) { var a = Math.min.apply(0, pr), b = Math.max.apply(0, pr); t.push('<i>' + (a === b ? faSep(a) : faSep(a) + ' تا ' + faSep(b)) + ' تومان</i>'); }
		if (pr.length < r.length) t.push('<i class="is-warn">' + fa(r.length - pr.length) + ' مدل بدون قیمت</i>');
		if (off.length) { var m = Math.max.apply(0, off), k = Math.min.apply(0, off); t.push('<i class="is-off">' + (m === k ? fa(m) : fa(k) + ' تا ' + fa(m)) + '٪ تخفیف' + (off.length < r.length ? ' روی ' + fa(off.length) + ' مدل' : '') + '</i>'); }
		el.innerHTML = t.join('');
		g.dataset.off = off.length ? 1 : ''; g.dataset.noprice = pr.length < r.length ? 1 : '';
	}

	/* ---------------------------------------------------------------- group tool */
	function targets(g) {
		var rows = rowsOf(g), sel = rows.filter(function (tr) { return $('[data-eqa-sel]', tr).checked; });
		if (sel.length) return { rows: sel, text: fa(sel.length) + ' مدل انتخاب‌شده' };
		var vis = rows.filter(function (tr) { return !tr.hidden; });
		return { rows: vis, text: vis.length < rows.length ? fa(vis.length) + ' مدل نمایش‌داده‌شده' : (rows.length === 1 ? 'تنها مدل' : 'همه ' + fa(rows.length) + ' مدل') };
	}
	function scope(g) { var s = $('[data-eqa-tools] [data-eqa-scope]', g); if (s) s.textContent = targets(g).text; if (!isBox) globalScope(); }
	function shown() { return groups.filter(function (g) { return !g.hidden; }); }
	function globalScope() {
		var s = $('[data-eqa-global] [data-eqa-scope]'); if (!s) return;
		var n = 0; shown().forEach(function (g) { n += rowsOf(g).length; });
		s.textContent = fa(shown().length) + ' کالا، ' + fa(n) + ' مدل';
	}
	function say(bar, text, undo) {
		var m = $('[data-eqa-msg]', bar); m.hidden = !text; m.textContent = text || '';
		if (undo) { var b = document.createElement('button'); b.type = 'button'; b.className = 'button-link'; b.textContent = 'واگرد'; b.addEventListener('click', function () { undo(); sync(); say(bar, 'تغییر برگردانده شد.'); }); m.appendChild(document.createTextNode(' ')); m.appendChild(b); }
	}
	function bulk(bar, rows, pct) {
		var skip = 0, done = 0, before = rows.map(function (tr) { return [tr, P(tr, 'orig').value, num(P(tr, 'sale').value)]; });
		rows.forEach(function (tr) {
			var o = num(P(tr, 'orig').value) || num(P(tr, 'sale').value);
			if (!o) { skip++; return; }
			setPrices(tr, o, pct ? round(o * (100 - pct) / 100) : o); done++;
		});
		sync();
		say(bar, (pct ? 'تخفیف ' + fa(pct) + '٪ روی ' : 'تخفیف از ') + fa(done) + (pct ? ' مدل اعمال شد' : ' مدل برداشته شد') + (skip ? '؛ ' + fa(skip) + ' مدل قیمت ندارد و تغییر نکرد' : '') + '. برای ثبت، ذخیره کنید.', function () {
			before.forEach(function (b) { setPrices(b[0], num(b[1]), b[2]); });
		});
	}
	root.addEventListener('click', function (e) {
		var t = e.target, bar = t.closest('.eqa-bar'), g = t.closest('[data-eqa-group]');
		if (bar && t.closest('[data-eqa-apply],[data-eqa-nooff]')) {
			var off = !!t.closest('[data-eqa-nooff]'), inp = $('[data-eqa-pct]', bar), pct = off ? 0 : num(inp.value);
			if (!off && (pct < 1 || pct > 99)) { say(bar, 'درصد تخفیف را بین ۱ تا ۹۹ وارد کنید.'); inp.focus(); return; }
			var global = bar.hasAttribute('data-eqa-global'), rows = [];
			if (global) { shown().forEach(function (x) { rows = rows.concat(rowsOf(x)); }); if (!window.confirm((off ? 'تخفیف از ' : 'تخفیف ' + fa(pct) + '٪ روی ') + fa(rows.length) + (off ? ' مدل برداشته شود؟' : ' مدل اعمال شود؟'))) return; } else rows = targets(g).rows;
			bulk(bar, rows, pct);
		}
		if (t.closest('summary a')) e.stopPropagation();
	});
	root.addEventListener('change', function (e) {
		var t = e.target, g = t.closest('[data-eqa-group]');
		if (t.matches('[data-eqa-setstatus]') && t.value) {
			var rs = targets(g).rows, v = t.value, was = rs.map(function (tr) { return $('[data-f=status]', tr).value; }), name = t.options[t.selectedIndex].text;
			rs.forEach(function (tr) { $('[data-f=status]', tr).value = v; }); t.value = ''; sync();
			say(t.closest('.eqa-bar'), 'وضعیت ' + fa(rs.length) + ' مدل «' + name + '» شد. برای ثبت، ذخیره کنید.', function () { rs.forEach(function (tr, i) { $('[data-f=status]', tr).value = was[i]; }); });
			return;
		}
		if (t.matches('[data-eqa-all]')) { rowsOf(g).forEach(function (tr) { if (!tr.hidden) $('[data-eqa-sel]', tr).checked = t.checked; }); scope(g); return; }
		if (t.matches('[data-eqa-sel]')) { scope(g); return; }
		if (t.matches('[data-eqa-brand]')) { filterRows(g); return; }
		if (t.matches('[data-eqa-cat],[data-eqa-only]')) { filterItems(); return; }
		if (t.matches('[data-eqa-kind]')) cols();
		if (t.matches('[data-eqa-ill]')) { var b = $('[data-eqa-illimg]'); b.innerHTML = ''; if (t.value) { var im = new Image(); im.alt = ''; im.src = t.getAttribute('data-base') + t.value + '.webp'; b.appendChild(im); } }
		if (t.matches('[data-eqa-on]')) { root.toggleAttribute('data-off', !t.checked); document.body.classList.toggle('psb-eq-product', t.checked); }
		sync();
	});
	root.addEventListener('focusin', function (e) { if (e.target.matches('[data-p]')) e.target.select(); });
	root.addEventListener('input', function (e) {
		var t = e.target, g = t.closest('[data-eqa-group]');
		if (t.matches('[data-p]')) { if (t.getAttribute('data-p') !== 'off') fmt(t); priceInput(t); sync(); return; }
		if (t.matches('[data-eqa-q]')) { filterRows(g); return; }
		if (t.matches('[data-eqa-pq]')) { filterItems(); return; }
		if (t.matches('[data-f]')) { t.closest('tr')._relabel = true; sync(); }
		else if (t.closest('.eqa-settings')) sync();
	});
	root.addEventListener('keydown', function (e) {
		if (e.key !== 'Enter' || !e.target.matches('input')) return;
		e.preventDefault(); // Enter never submits half-typed prices: it moves down the column, or runs the group tool.
		if (e.target.matches('[data-eqa-pct]')) { $('[data-eqa-apply]', e.target.closest('.eqa-bar')).click(); return; }
		var k = e.target.getAttribute('data-p') ? '[data-p="' + e.target.getAttribute('data-p') + '"]' : (e.target.getAttribute('data-f') ? '[data-f="' + e.target.getAttribute('data-f') + '"]' : '');
		var tr = e.target.closest('tr'); if (!k || !tr) return;
		do { tr = tr.nextElementSibling; } while (tr && tr.hidden);
		if (tr) $(k, tr).focus();
	});

	/* ---------------------------------------------------------------- search */
	var text = function (tr) { return norm($('[data-eqa-label]', tr).textContent + ' ' + $('.eqa-c-name', tr).textContent + ' ' + $$('[data-f]:not([data-f=status]):not([data-f=images])', tr).map(function (i) { return i.value; }).join(' ')); };
	var hit = function (hay, q) { return q.split(' ').every(function (w) { return hay.indexOf(w) > -1; }); };
	function filterRows(g) {
		var q = norm(($('[data-eqa-q]', g) || {}).value || ''), b = ($('[data-eqa-brand]', g) || {}).value || '';
		rowsOf(g).forEach(function (tr) { tr.hidden = (b && (($('[data-f=brand]', tr) || {}).value || tr.getAttribute('data-brand')) !== b) || (q && !hit(text(tr), q)); if (tr.hidden) $('[data-eqa-sel]', tr).checked = false; });
		var all = $('[data-eqa-all]', g); if (all) all.checked = false;
		scope(g);
	}
	function filterItems() {
		var q = norm($('[data-eqa-pq]').value), c = $('[data-eqa-cat]').value, o = $('[data-eqa-only]').value, n = 0;
		groups.forEach(function (g) {
			var hay = g._t || (g._t = norm(g.getAttribute('data-title') + ' ' + rowsOf(g).map(text).join(' ')));
			var d = g.dataset, ok = (!c || (' ' + d.cats + ' ').indexOf(' ' + c + ' ') > -1) && (!q || hit(hay, q)) && (!o || (o === 'off' && d.off) || (o === 'nooff' && !d.off) || (o === 'noprice' && d.noprice) || (o === 'draft' && d.draft));
			g.hidden = !ok; if (ok) n++;
		});
		$('[data-eqa-found]').textContent = fa(n) + ' کالا'; $('[data-eqa-none]').hidden = n > 0;
		globalScope();
	}

	/* ---------------------------------------------------------------- product box: tabs, columns, models, photos */
	function cols() { if (!kind) return; $$('[data-k]').concat($$('[data-k]', $('[data-eqa-tpl]').content)).forEach(function (c) { c.classList.toggle('is-k', (' ' + c.getAttribute('data-k') + ' ').indexOf(' ' + kind.value + ' ') > -1); }); }
	var POLES = { 1: 'تک‌پل', 2: 'دوپل', 3: 'سه‌پل', 4: 'چهارپل (3+N)' };
	function relabel() {
		rowsOf(root).forEach(function (tr) {
			if (!tr._relabel) return;
			var p = $$('td.is-k [data-f]', tr).filter(function (i) { return i.value.trim() && i.getAttribute('data-f') !== 'brand'; }).map(function (i) { return i.getAttribute('data-f') === 'poles' && POLES[latin(i.value)] ? POLES[latin(i.value)] : i.value.trim(); });
			var b = $('[data-f=brand]', tr).value.trim(); if (b) p.push(b);
			var l = $('[data-eqa-label]', tr); l.textContent = p.length ? '' : 'مدل تازه';
			p.forEach(function (x, i) { if (i) l.appendChild(document.createTextNode('، ')); var d = document.createElement('bdi'); d.textContent = x; l.appendChild(d); });
			var s = $('.eqa-c-name small', tr), n = $('[data-f=note]', tr).value.trim();
			if (n && !s) { s = document.createElement('small'); $('.eqa-c-name', tr).appendChild(s); } if (s) s.textContent = n;
			tr._relabel = false;
		});
	}
	function tab(v) { root.setAttribute('data-view', v); $$('[data-eqa-tab]').forEach(function (b) { b.setAttribute('aria-selected', b.getAttribute('data-eqa-tab') === v ? 'true' : 'false'); }); if (v === 'price') relabel(); }
	if (isBox) {
		cols(); tab(root.getAttribute('data-view'));
		$$('.eqa-settings input, .eqa-settings select, .eqa-settings textarea, [data-eqa-on]').forEach(function (i) { first[i.name] = i.type === 'checkbox' ? i.checked : i.value; });
		var body = $('[data-eqa-group] tbody');
		root.addEventListener('click', function (e) {
			var t = e.target, x;
			if ((x = t.closest('[data-eqa-tab]'))) { tab(x.getAttribute('data-eqa-tab')); return; }
			if (t.closest('[data-eqa-addrow]')) { var tr = $('[data-eqa-tpl]').content.firstElementChild.cloneNode(true); body.appendChild(tr); sync(); var f = $('td.is-k input', tr); if (f) f.focus(); return; }
			if ((x = t.closest('[data-eqa-copy]'))) { // same specs, new key: change the size or the current and it is a new model.
				var src = x.closest('tr'), c = src.cloneNode(true); c.setAttribute('data-key', ''); $('[data-f=status]', c).value = $('[data-f=status]', src).value; src.after(c); sync(); $('td.is-k input', c).focus(); return;
			}
			if ((x = t.closest('[data-eqa-rm]'))) { if (window.confirm('این مدل حذف شود؟')) { var r = x.closest('tr'); if (base.has(r)) removed++; r.remove(); sync(); } return; }
			if ((x = t.closest('[data-eqa-pick]'))) pick(x);
		});
	}
	function pick(b) { // WordPress media library, several photos per model.
		if (!window.wp || !wp.media) return;
		var inp = $('input', b), f = wp.media({ title: 'عکس‌های این مدل', button: { text: 'ثبت عکس‌ها' }, library: { type: 'image' }, multiple: 'add' });
		f.on('open', function () { var sel = f.state().get('selection'); (inp.value ? inp.value.split(',') : []).forEach(function (id) { var a = wp.media.attachment(id); a.fetch(); sel.add(a); }); });
		f.on('select', function () {
			var it = f.state().get('selection').toJSON(), th = $('[data-eqa-thumb]', b), n = $('[data-eqa-nimg]', b);
			inp.value = it.map(function (a) { return a.id; }).join(',');
			th.textContent = it.length ? '' : '+';
			if (it.length) { var im = new Image(); im.alt = ''; im.src = it[0].sizes && it[0].sizes.thumbnail ? it[0].sizes.thumbnail.url : it[0].url; th.appendChild(im); }
			n.hidden = it.length < 2; n.textContent = fa(it.length); sync();
		});
		f.open();
	}

	/* ---------------------------------------------------------------- save */
	baseline(); sync();
	if (!isBox) { filterItems(); root.addEventListener('submit', function () { submitting = true; }); }
	else {
		$('[data-eqa-submit]').addEventListener('click', function () { var b = document.querySelector(this.getAttribute('data-eqa-submit')) || document.querySelector('#publish'); if (b) b.click(); });
		if (window.jQuery) jQuery('#post').on('submit', function () { submitting = true; });
	}
	window.addEventListener('beforeunload', function (e) { if (count && !submitting) { e.preventDefault(); e.returnValue = ''; } });
})();
