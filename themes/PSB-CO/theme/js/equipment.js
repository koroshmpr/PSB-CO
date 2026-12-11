/*! PSB equipment — «لیست استعلام» (localStorage), model table filters, drawer. No dependencies.
 *  window.psbEqList.items() → [{pid,key,qty}] is read by js/rfq.js (quick form with data-parts). */
(function () {
	'use strict';
	var KEY = 'psb_eq_list_v1', MAX = 30;
	var $ = function (s, c) { return (c || document).querySelector(s); };
	var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };
	var fa = function (n) { return String(n).replace(/\d/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'[d]; }); };
	var latin = function (v) { return String(v || '').replace(/[۰-۹]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d); }).replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); }); };
	var qtyOf = function (v) { var n = parseInt(latin(v).replace(/\D+/g, ''), 10); return isNaN(n) || n < 1 ? 1 : Math.min(n, 99999); };

	function load() {
		try { var j = JSON.parse(localStorage.getItem(KEY) || '[]'); return Array.isArray(j) ? j.filter(function (x) { return x && x.pid && x.key; }) : []; } catch (e) { return []; }
	}
	var list = load();
	function persist() { try { localStorage.setItem(KEY, JSON.stringify(list)); } catch (e) {} }
	function find(pid, key) { for (var i = 0; i < list.length; i++) if (String(list[i].pid) === String(pid) && list[i].key === key) return i; return -1; }
	function set(it) {
		var i = find(it.pid, it.key);
		if (i > -1) list[i].qty = it.qty; else if (list.length < MAX) list.push(it); else { alert('حداکثر ' + fa(MAX) + ' قلم در یک لیست استعلام قابل ارسال است.'); return; }
		persist(); render();
	}
	function remove(pid, key) { var i = find(pid, key); if (i > -1) { list.splice(i, 1); persist(); render(); } }

	window.psbEqList = {
		items: function () { return list.map(function (x) { return { pid: +x.pid, key: x.key, qty: x.qty }; }); },
		clear: function (sent) { list = []; persist(); render(sent); }
	};

	/* ---------------------------------------------------------------- render */
	var reduce = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches, quiet = true;
	function rowOf(el) { return el.closest('[data-eq-row]'); }
	function bump(el) { if (reduce || !el) return; el.classList.remove('is-bump'); void el.offsetWidth; el.classList.add('is-bump'); }
	/** Mixed Persian/Latin text: Latin-only tokens (codes, 6kA, S30) as LTR runs in the Latin face, like psb_eq_val(). */
	function mixed(el, text, sep) {
		String(text || '').split(sep).forEach(function (part, i, all) {
			if (!part) return;
			var latin = !/[\u0600-\u06FF]/.test(part) && /[A-Za-z0-9]/.test(part);
			var node = latin ? document.createElement('bdi') : document.createTextNode(part);
			if (latin) { node.className = 'lat'; node.dir = 'ltr'; node.textContent = part; }
			el.appendChild(node);
			if (i < all.length - 1) el.appendChild(document.createTextNode(sep === ' ' ? ' ' : '، '));
		});
	}
	function buildLi(x) {
		var li = document.createElement('li');
		li.className = 'eq-li';
		li.dataset.pid = x.pid; li.dataset.key = x.key; li.dataset.id = x.pid + ':' + x.key;
		var a = document.createElement('a'); a.className = 'eq-li-title'; a.href = x.u || '#'; mixed(a, x.t, ' ');
		var l = document.createElement('span'); l.className = 'eq-li-label';
		mixed(l, String(x.l || '').replace(/\s*[·،]\s*/g, '،'), '،');
		var info = document.createElement('div'); info.className = 'eq-li-info'; info.appendChild(a); info.appendChild(l);
		var qty = document.createElement('div'); qty.className = 'eq-qty'; qty.setAttribute('role', 'group'); qty.setAttribute('aria-label', 'تعداد');
		qty.innerHTML = '<button type="button" class="eq-qty-btn" data-eq-step="1" aria-label="افزایش">+</button><input class="eq-qty-in" type="text" inputmode="numeric" dir="ltr" maxlength="5" aria-label="تعداد"><button type="button" class="eq-qty-btn" data-eq-step="-1" aria-label="کاهش">−</button>';
		$('input', qty).value = fa(x.qty);
		var rm = document.createElement('button'); rm.type = 'button'; rm.className = 'eq-li-rm'; rm.setAttribute('data-eq-rm', ''); rm.setAttribute('aria-label', 'حذف از لیست'); rm.textContent = '×';
		li.appendChild(info); li.appendChild(qty); li.appendChild(rm);
		return li;
	}
	function render(sent) {
		var n = list.length, total = list.reduce(function (a, x) { return a + x.qty; }, 0);
		var text = n ? 'لیست استعلام: ' + fa(n) + ' قلم' + (total !== n ? ' (' + fa(total) + ' عدد)' : '') : 'لیست استعلام خالی است';
		$$('[data-eq-bar-text]').forEach(function (e) { if (e.textContent !== text) { e.textContent = text; if (!quiet) bump(e); } });
		$$('[data-eq-bar]').forEach(function (b) { b.classList.toggle('has-items', n > 0); });
		$$('[data-eq-aside-text]').forEach(function (e) { e.textContent = n ? fa(n) + ' قلم در لیست استعلام شماست.' : 'هنوز کالایی به لیست اضافه نشده است.'; });
		// Table rows: pressed state + qty from the list.
		$$('[data-eq-row]').forEach(function (r) {
			var i = find(r.dataset.pid, r.dataset.key), b = $('[data-eq-add]', r), q = $('.eq-qty-in', r);
			if (b) b.setAttribute('aria-pressed', i > -1 ? 'true' : 'false');
			r.classList.toggle('is-added', i > -1);
			if (q && i > -1 && document.activeElement !== q) q.value = fa(list[i].qty);
		});
		// Drawer list: keyed update — existing items stay (no replayed animation, focus kept), new ones animate in,
		// removed ones animate out.
		var ol = $('[data-eq-list]');
		if (ol) {
			var keep = {};
			list.forEach(function (x) {
				var id = x.pid + ':' + x.key, li = ol.querySelector('[data-id="' + id.replace(/"/g, '') + '"]');
				keep[id] = true;
				if (!li) {
					li = buildLi(x);
					if (!quiet) li.classList.add('is-new');
					ol.appendChild(li);
				}
				var q = $('.eq-qty-in', li);
				if (q && document.activeElement !== q && q.value !== fa(x.qty)) { q.value = fa(x.qty); bump(q); }
			});
			$$('.eq-li', ol).forEach(function (li) {
				if (keep[li.dataset.id] || li.classList.contains('is-leaving')) return;
				if (reduce || quiet) { li.remove(); return; }
				li.style.blockSize = li.offsetHeight + 'px';
				void li.offsetHeight;
				li.classList.add('is-leaving');
				setTimeout(function () { li.remove(); }, 260);
			});
		}
		var empty = $('[data-eq-list-empty]'), form = $('[data-eq-form] form'), succ = $('[data-eq-form] [data-success]');
		if (empty) empty.hidden = n > 0 || !!sent;
		if (form && !sent && (!succ || succ.hidden)) form.hidden = n === 0;
		quiet = false;
	}

	/* ---------------------------------------------------------------- filters */
	function applyFilters(scope) {
		var groups = {};
		$$('[data-eq-filter]').forEach(function (g) { var on = $('.eq-chip[aria-pressed="true"]', g); groups[g.dataset.eqFilter] = on ? on.dataset.value : ''; });
		var items = $$('[data-eq-row]').length ? $$('[data-eq-row]') : $$('[data-eq-cards] > li');
		var shown = 0;
		items.forEach(function (el) {
			var ok = Object.keys(groups).every(function (k) { return !groups[k] || el.getAttribute('data-f-' + k) === groups[k]; });
			el.hidden = !ok; if (ok) shown++;
		});
		var e = $('[data-eq-empty]'); if (e) e.hidden = shown > 0;
		var c = $('[data-eq-shown]'); if (c) c.textContent = fa(shown) + ($$('[data-eq-row]').length ? ' مدل' : ' کالا');
	}

	/* ---------------------------------------------------------------- drawer */
	var dlg = $('[data-eq-drawer]');
	function open() {
		if (!dlg) return;
		var succ = $('[data-eq-form] [data-success]'), form = $('[data-eq-form] form');
		if (succ && !succ.hidden && list.length) { succ.hidden = true; if (form) form.hidden = false; }
		render();
		dlg.classList.remove('is-closing');
		if (dlg.showModal) dlg.showModal(); else dlg.setAttribute('open', '');
		document.documentElement.classList.add('eq-lock');
		var h = $('#eq-drawer-title', dlg); if (h) h.focus({ preventScroll: true }); // focus the title, not the close button (no ring on open).
	}
	var closing = 0;
	function finish() { clearTimeout(closing); closing = 0; dlg.classList.remove('is-closing'); if (dlg.open) { if (dlg.close) dlg.close(); else dlg.removeAttribute('open'); } }
	function close() {
		if (!dlg || !dlg.open || closing) return;
		if (reduce) { finish(); return; }
		dlg.classList.add('is-closing');
		closing = setTimeout(finish, 280);
	}
	if (dlg) {
		dlg.addEventListener('close', function () { document.documentElement.classList.remove('eq-lock'); });
		dlg.addEventListener('cancel', function (e) { e.preventDefault(); close(); }); // Esc → animated close.
		dlg.addEventListener('click', function (e) { if (e.target === dlg) close(); });
	}

	/* ---------------------------------------------------------------- events */
	document.addEventListener('click', function (e) {
		var t;
		if ((t = e.target.closest('[data-eq-open]'))) { e.preventDefault(); open(); return; }
		if ((t = e.target.closest('[data-eq-close]'))) { close(); return; }
		if ((t = e.target.closest('[data-eq-step]'))) {
			var box = t.closest('.eq-qty'), inp = $('input', box), v = Math.max(1, Math.min(99999, qtyOf(inp.value) + parseInt(t.dataset.eqStep, 10)));
			inp.value = fa(v);
			var r = rowOf(t), li = t.closest('.eq-li');
			if (r && find(r.dataset.pid, r.dataset.key) > -1) set({ pid: r.dataset.pid, key: r.dataset.key, qty: v, t: r.dataset.title, l: r.dataset.label, u: r.dataset.url });
			if (li) { var i = find(li.dataset.pid, li.dataset.key); if (i > -1) { list[i].qty = v; persist(); render(); } }
			return;
		}
		if ((t = e.target.closest('[data-eq-add]'))) {
			var row = rowOf(t);
			if (find(row.dataset.pid, row.dataset.key) > -1) { remove(row.dataset.pid, row.dataset.key); return; }
			set({ pid: row.dataset.pid, key: row.dataset.key, qty: qtyOf($('.eq-qty-in', row).value), t: row.dataset.title, l: row.dataset.label, u: row.dataset.url });
			var bar = $('[data-eq-bar]'); if (bar && !reduce) { bar.classList.remove('is-pulse'); void bar.offsetWidth; bar.classList.add('is-pulse'); }
			bump(t);
			return;
		}
		if ((t = e.target.closest('[data-eq-rm]'))) { var l2 = t.closest('.eq-li'); remove(l2.dataset.pid, l2.dataset.key); return; }
		if ((t = e.target.closest('.eq-chip'))) {
			$$('.eq-chip', t.closest('[data-eq-filter]')).forEach(function (c) { c.setAttribute('aria-pressed', c === t ? 'true' : 'false'); });
			applyFilters();
		}
	});
	document.addEventListener('change', function (e) {
		var inp = e.target.closest('.eq-qty-in');
		if (!inp) return;
		var v = qtyOf(inp.value); inp.value = fa(v);
		var r = rowOf(inp), li = inp.closest('.eq-li');
		if (r && find(r.dataset.pid, r.dataset.key) > -1) set({ pid: r.dataset.pid, key: r.dataset.key, qty: v, t: r.dataset.title, l: r.dataset.label, u: r.dataset.url });
		if (li) { var i = find(li.dataset.pid, li.dataset.key); if (i > -1) { list[i].qty = v; persist(); render(); } }
	});
	window.addEventListener('storage', function (e) { if (e.key === KEY) { list = load(); render(); } });

	render();
	if (location.hash === '#eq-list') open();
})();
