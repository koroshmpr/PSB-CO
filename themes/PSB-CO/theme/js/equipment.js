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
			if (latin) { var b = document.createElement('bdi'); b.className = 'lat'; b.dir = 'ltr'; b.textContent = part; el.appendChild(b); }
			else {
				// «(0-I)», «I-0-II», «0-Y-Δ» inside Persian text: one LTR Latin run.
				part.split(/(\(?(?:\d+|I{1,3}|Y|Δ)(?:-(?:\d+|I{1,3}|Y|Δ))+\)?)/).forEach(function (s, k) {
					if (!s) return;
					if (k % 2) { var c = document.createElement('bdi'); c.className = 'lat'; c.dir = 'ltr'; c.textContent = s; el.appendChild(c); }
					else el.appendChild(document.createTextNode(s));
				});
			}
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
		var text = n ? 'لیست استعلام: ' + fa(n) + ' قلم' : (document.getElementById('models') ? 'مدل را انتخاب و به لیست اضافه کنید' : 'لیست استعلام خالی است');
		$$('[data-eq-bar-text]').forEach(function (e) { if (e.textContent !== text) { e.textContent = text; if (!quiet) bump(e); } });
		$$('[data-eq-bar]').forEach(function (b) { b.classList.toggle('has-items', n > 0); });
		$$('[data-eq-sidelist]').forEach(function (b) { b.hidden = !n; });
		$$('[data-eq-clear]').forEach(function (b) { b.hidden = !n; });
		// Single item page, empty list: the bar's button leads to the models table instead of an empty drawer.
		$$('[data-eq-bar] [data-eq-open]').forEach(function (b) { b.textContent = n || !document.getElementById('models') ? 'مشاهده و ارسال' : 'انتخاب مدل'; });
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

	/* ---------------------------------------------------------------- category filter panel (sheet on phones) */
	var fs = $('[data-eq-fsheet]'), fq = '';
	/** Search text: Arabic → Persian letters, no ZWNJ / diacritics, Latin digits, lower case, single spaces. */
	function norm(s) {
		return latin(String(s || '')).replace(/ي/g, 'ی').replace(/ك/g, 'ک').replace(/[\u200c\u064b-\u065f]/g, '').toLowerCase().replace(/[^\w\u0600-\u06ff./+-]+/g, ' ').trim();
	}
	// Filtering: the list dims for a moment, updates, the remaining items rise in (staggered); if the visitor was
	// below the top of the results, the page glides back to it (the list got shorter: no landing in the footer).
	var ftoken = 0;
	function listEl() { return $('[data-eq-cards]') || $('.eq-table tbody'); }
	function anchorOf(list) { return list && (list.closest('.eq-models-main') || list.closest('.min-w-0') || list); }
	function keepInView(list) {
		var anchor = anchorOf(list);
		if (!anchor) return;
		var head = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--header-h')) || 72;
		var top = anchor.getBoundingClientRect().top;
		if (top < head) window.scrollTo({ top: top + window.scrollY - head - 16, behavior: reduce ? 'auto' : 'smooth' });
	}
	function filterCards() {
		var groups = {}, ng = 0;
		$$('[data-eq-fgroup]:checked').forEach(function (i) { var g = i.getAttribute('data-eq-fgroup'); (groups[g] = groups[g] || []).push(i.value); ng++; });
		var stock = !!($('[data-eq-fstock]') && $('[data-eq-fstock]').checked);
		var q = norm(fq), words = q ? q.split(' ') : [];
		var unit = (fs && fs.getAttribute('data-unit')) || 'کالا';
		var items = $$('[data-eq-cards] > li, [data-eq-row]'), next = [], shown = 0;
		$$('[data-eq-fqx]').forEach(function (b) { b.hidden = !q; });
		items.forEach(function (li) {
			var hay = li._q || (li._q = norm(li.getAttribute('data-f-q') || li.textContent));
			var ok = Object.keys(groups).every(function (g) { return (li.getAttribute('data-f-' + g) || '').split('|').some(function (v) { return groups[g].indexOf(v) > -1; }); }) && (!stock || li.getAttribute('data-f-stock') === '1') && words.every(function (w) { return hay.indexOf(w) > -1; });
			next.push(ok); if (ok) shown++;
		});
		var n = ng + (stock ? 1 : 0) + (q ? 1 : 0);
		$$('[data-eq-fcount]').forEach(function (b) { b.hidden = !n; b.textContent = fa(n); });
		$$('[data-eq-freset]').forEach(function (b) { b.hidden = !n; });
		$$('[data-eq-fapply]').forEach(function (b) { b.textContent = 'نمایش ' + fa(shown) + ' ' + unit; });
		$$('[data-eq-shown]').forEach(function (c) { c.textContent = fa(shown) + ' ' + unit; });
		moreRows(n > 0);
		if (!items.some(function (li, i) { return li.hidden === next[i]; })) return;
		var list = listEl(), my = ++ftoken;
		var apply = function () {
			if (my !== ftoken) return;
			var k = 0;
			items.forEach(function (li, i) {
				li.hidden = !next[i];
				li.classList.toggle('eq-enter', false);
				if (next[i] && !reduce) { void li.offsetWidth; li.style.animationDelay = Math.min(k++ * 22, 220) + 'ms'; li.classList.toggle('eq-enter', true); }
			});
			var e = $('[data-eq-empty]'); if (e) e.hidden = shown > 0;
			if (list) list.classList.toggle('eq-dim', false);
			if (!(fs && fs.open && matchMedia('(width < 64rem)').matches)) keepInView(list); // phones: after the sheet closes
		};
		if (reduce || !list) { apply(); return; }
		list.classList.toggle('eq-dim', true);
		setTimeout(apply, 140);
	}
	/* Long model tables: only the first rows until «نمایش … مدل دیگر» is pressed or a search / filter is on. */
	var overRows = $$('[data-eq-row].eq-over'), moreOpen = false;
	function moreRows(active) {
		var b = $('[data-eq-more]'); if (!b) return;
		var all = moreOpen || active;
		overRows.forEach(function (r) { r.classList.toggle('eq-over', !all); });
		b.hidden = all;
	}
	document.addEventListener('click', function (e) {
		if (!e.target.closest('[data-eq-more]')) return;
		moreOpen = true; moreRows(false);
		var f = overRows[0] && overRows[0].querySelector('button, input'); if (f) f.focus({ preventScroll: true });
	});
	function fClose() {
		if (!fs || !fs.open) return;
		var done = function () { fs.classList.toggle('is-closing', false); if (fs.open) fs.close(); keepInView(listEl()); };
		if (reduce) { done(); return; }
		fs.classList.add('is-closing'); setTimeout(done, 230);
	}
	if (fs) {
		document.addEventListener('change', function (e) { if (e.target.closest('[data-eq-fsheet] input[type=checkbox]')) filterCards(); });
		var qt = 0, bt = 0;
		document.addEventListener('input', function (e) {
			var t = e.target;
			if (t.matches('[data-eq-fq]')) {
				fq = t.value;
				$$('[data-eq-fq]').forEach(function (o) { if (o !== t) o.value = t.value; }); // desktop side box ⇄ phone sheet
				clearTimeout(qt); qt = setTimeout(filterCards, 250); // debounce
			} else if (t.matches('[data-eq-fbq]')) { // search inside the brand box (debounced)
				clearTimeout(bt);
				bt = setTimeout(function () {
					var bq = norm(t.value);
					var box = t.closest('[data-eq-fopts]'), hit = 0, none = $('[data-eq-fnone]', box);
					$$('.eq-fcheck', box).forEach(function (l) { l.hidden = !!bq && norm(l.querySelector('input').value + ' ' + l.querySelector('.eq-fcheck-label').textContent).indexOf(bq) < 0; if (!l.hidden) hit++; });
					box.classList.toggle('is-search', !!bq); if (none) none.hidden = hit > 0;
				}, 150);
			}
		});
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && fs.open && e.target.closest('[data-eq-fsheet] [data-eq-fq]')) { e.preventDefault(); fClose(); return; }
			if (e.key !== 'Enter' || !e.target.closest('[data-eq-fq]')) return;
			e.preventDefault(); clearTimeout(qt); filterCards(); // Enter: apply now, no wait
			if (fs.open) fClose();
		});
		fs.addEventListener('cancel', function (e) { e.preventDefault(); fClose(); });
		fs.addEventListener('click', function (e) { if (e.target === fs) fClose(); });
		document.addEventListener('click', function (e) {
			if (e.target.closest('[data-eq-fopen]')) { fs.classList.remove('is-closing'); fs.showModal(); var h = $('#eq-filter-title', fs); if (h) h.focus({ preventScroll: true }); }
			else if (e.target.closest('[data-eq-fclose]')) fClose();
			else if (e.target.closest('[data-eq-fqx]')) { fq = ''; $$('[data-eq-fq]').forEach(function (o) { o.value = ''; }); filterCards(); var f = e.target.closest('label').querySelector('input'); if (f) f.focus(); }
			else if (e.target.closest('[data-eq-freset]')) { fq = ''; $$('[data-eq-fq],[data-eq-fbq]').forEach(function (o) { o.value = ''; }); $$('[data-eq-fopts]').forEach(function (b) { b.classList.remove('is-search'); $$('.eq-fcheck', b).forEach(function (l) { l.hidden = false; }); var z = $('[data-eq-fnone]', b); if (z) z.hidden = true; }); $$('[data-eq-fsheet] input[type=checkbox]').forEach(function (i) { i.checked = false; }); filterCards(); }
		});
	}

	/* «نمایش همه / کمتر» of a long filter group. */
	document.addEventListener('click', function (e) {
		var b = e.target.closest('[data-eq-fmore]'); if (!b) return;
		var box = b.closest('[data-eq-fopts]'), all = box.classList.toggle('is-all');
		b.setAttribute('aria-expanded', all ? 'true' : 'false');
		if (!all) b.scrollIntoView({ block: 'nearest' }); // the list got shorter: keep the button in view
	});
	/* Desktop side column: it always ends 1rem above the window's bottom edge, also before it sticks. */
	var side = $('.eq-side');
	if (side) {
		var sideT = 0, fit = function () {
			sideT = 0;
			if (!matchMedia('(width >= 64rem)').matches) { side.style.removeProperty('--eq-side-h'); return; }
			var top = Math.max(side.getBoundingClientRect().top, parseFloat(getComputedStyle(side).top) || 0);
			side.style.setProperty('--eq-side-h', Math.round(Math.max(window.innerHeight - top - 16, 240)) + 'px');
		}, ask = function () { if (!sideT) sideT = requestAnimationFrame(fit); };
		window.addEventListener('scroll', ask, { passive: true }); window.addEventListener('resize', ask); window.addEventListener('load', ask); fit();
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
		if ((t = e.target.closest('[data-eq-open]'))) {
			e.preventDefault();
			var models = document.getElementById('models');
			if (!list.length && models && !t.closest('[data-eq-drawer]')) { models.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' }); return; }
			open(); return;
		}
		if ((t = e.target.closest('[data-eq-close]'))) { close(); return; }
		if ((t = e.target.closest('[data-eq-picmore]'))) { var pic = t.closest('tr') && t.closest('tr').querySelector('.eq-pic'); if (pic) pic.click(); return; } // «n عکس» → the model's gallery
		if ((t = e.target.closest('[data-eq-clear]'))) { if (list.length && window.confirm('همه اقلام لیست استعلام حذف شود؟')) { list = []; persist(); render(); } return; }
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
