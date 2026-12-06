/*! PSB careers «همکاری با ما» — job filters + application form. No dependencies. Config: window.psbJobs. */
(function () {
	'use strict';
	var C = window.psbJobs || {};
	var FA = '۰۱۲۳۴۵۶۷۸۹', AR = '٠١٢٣٤٥٦٧٨٩';
	function latin(s) {
		return String(s || '').replace(/[۰-۹]/g, function (d) { return FA.indexOf(d); }).replace(/[٠-٩]/g, function (d) { return AR.indexOf(d); });
	}
	function fa(s) { return String(s).replace(/\d/g, function (d) { return FA[d]; }); }
	function norm(s) { return latin(s).toLowerCase().replace(/[يى]/g, 'ی').replace(/ك/g, 'ک').replace(/‌/g, ' ').replace(/\s+/g, ' ').trim(); }
	function size(b) { return b >= 1048576 ? fa((b / 1048576).toFixed(1).replace('.', '٫')) + ' مگابایت' : fa(Math.max(1, Math.round(b / 1024))) + ' کیلوبایت'; }

	/* ---------------- Filters ---------------- */
	function initFilters(root) {
		var cards = [].slice.call(root.querySelectorAll('.job-card'));
		if (!cards.length) { return; }
		var q = root.querySelector('[data-jobs-q]'), type = root.querySelector('[data-jobs-type]');
		var chips = [].slice.call(root.querySelectorAll('.jobs-chips [data-dept]'));
		var count = root.querySelector('[data-jobs-count]'), none = root.querySelector('[data-jobs-none]');
		var dept = '';
		cards.forEach(function (c) { c._q = norm(c.getAttribute('data-q')); });
		function apply() {
			var words = norm(q ? q.value : '').split(' ').filter(Boolean), t = type ? type.value : '', n = 0;
			cards.forEach(function (c) {
				var ok = (!dept || c.getAttribute('data-dept') === dept) && (!t || c.getAttribute('data-type') === t) &&
					words.every(function (w) { return c._q.indexOf(w) > -1; });
				c.hidden = !ok;
				if (ok) { n++; }
			});
			if (count) { count.textContent = fa(n); }
			if (none) { none.hidden = n > 0; }
		}
		chips.forEach(function (b) {
			b.addEventListener('click', function () {
				dept = b.getAttribute('data-dept');
				chips.forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
				apply();
			});
		});
		if (q) { q.addEventListener('input', apply); }
		if (type) { type.addEventListener('change', apply); }
		var reset = root.querySelector('[data-jobs-reset]');
		if (reset) {
			reset.addEventListener('click', function () {
				dept = ''; if (q) { q.value = ''; } if (type) { type.value = ''; }
				chips.forEach(function (x, i) { x.setAttribute('aria-pressed', i === 0 ? 'true' : 'false'); });
				apply();
			});
		}
	}

	/* ---------------- Form ---------------- */
	function initForm(form) {
		var sess = null, sessAt = 0, loading = null, file = null, busy = false;
		var $ = function (s) { return form.querySelector(s); };
		var el = function (n) { return form.elements[n]; };
		var alertBox = $('[data-alert]'), btn = $('[data-submit]'), bar = $('[data-progress]');

		function getSession(force) {
			if (!force && sess && Date.now() - sessAt < 10 * 3600 * 1000) { return Promise.resolve(sess); }
			if (loading && !force) { return loading; }
			loading = fetch(C.session, { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (d) {
				sess = d; sessAt = Date.now(); loading = null;
				var ch = $('[data-challenge]');
				if (ch) {
					ch.hidden = !d.challenge;
					if (d.challenge) { ch.querySelector('[data-question]').textContent = d.question; el('answer').value = ''; }
				}
				return d;
			}).catch(function (e) { loading = null; throw e; });
			return loading;
		}
		// Fetch the token early (idle) so the time-trap is already satisfied when the visitor submits.
		var warm = function () { getSession().catch(function () {}); };
		form.addEventListener('focusin', warm, { once: true });
		if ('requestIdleCallback' in window) { requestIdleCallback(warm, { timeout: 4000 }); } else { setTimeout(warm, 2500); }

		function field(name) { return form.querySelector('[data-f="' + name + '"]'); }
		function setErr(name, msg) {
			var f = field(name);
			if (!f) { return false; }
			var p = f.querySelector('.ap-err');
			f.classList.toggle('is-invalid', !!msg);
			if (p) { p.textContent = msg || ''; p.hidden = !msg; }
			var inp = f.querySelector('.ap-input, input');
			if (inp) { if (msg) { inp.setAttribute('aria-invalid', 'true'); } else { inp.removeAttribute('aria-invalid'); } }
			return true;
		}
		function clearErrs() {
			[].forEach.call(form.querySelectorAll('[data-f]'), function (f) { setErr(f.getAttribute('data-f'), ''); });
			alertBox.hidden = true;
		}
		function focusField(name) {
			var f = field(name);
			if (!f) { return; }
			f.scrollIntoView({ behavior: 'smooth', block: 'center' });
			var inp = f.querySelector('.ap-input, input:not([type=hidden])');
			if (inp) { setTimeout(function () { inp.focus({ preventScroll: true }); }, 300); }
		}

		// Position «سایر».
		var pos = el('position');
		if (pos) {
			pos.addEventListener('change', function () {
				var other = field('position_other');
				other.hidden = pos.value !== 'other';
				if (!other.hidden) { other.querySelector('input').focus(); }
			});
		}
		// Persian digits → Latin for mobile / birth / answer.
		['mobile', 'birth', 'answer'].forEach(function (n) {
			var i = el(n);
			if (i) { i.addEventListener('input', function () { var v = latin(i.value); if (v !== i.value) { i.value = v; } }); }
		});
		// Clear a field error on edit.
		form.addEventListener('input', function (e) {
			var f = e.target.closest && e.target.closest('[data-f]');
			if (f && f.classList.contains('is-invalid')) { setErr(f.getAttribute('data-f'), ''); }
		});

		// File.
		var input = $('.ap-file-input'), drop = $('[data-drop]'), box = $('[data-file]');
		function showFile() {
			box.hidden = !file; drop.hidden = !!file;
			if (file) { $('[data-file-name]').textContent = file.name; $('[data-file-size]').textContent = size(file.size); }
			var hint = $('[data-about-hint]');
			if (hint) { hint.textContent = file ? '(اختیاری)' : '(اگر فایل رزومه ندارید، الزامی است)'; }
		}
		function pick(f) {
			setErr('resume', '');
			if (!f) { return; }
			var ext = (f.name.split('.').pop() || '').toLowerCase();
			if ((C.ext || []).indexOf(ext) < 0) { setErr('resume', 'فرمت فایل رزومه باید PDF، Word یا تصویر (JPG / PNG) باشد.'); return; }
			if (C.maxB && f.size > C.maxB) { setErr('resume', 'حداکثر حجم فایل رزومه ' + C.maxL + ' است.'); return; }
			file = f; showFile(); setErr('about', '');
		}
		input.addEventListener('change', function () { pick(input.files && input.files[0]); input.value = ''; });
		['dragenter', 'dragover'].forEach(function (t) { drop.addEventListener(t, function (e) { e.preventDefault(); drop.classList.add('is-over'); }); });
		['dragleave', 'drop'].forEach(function (t) { drop.addEventListener(t, function () { drop.classList.remove('is-over'); }); });
		drop.addEventListener('drop', function (e) { e.preventDefault(); pick(e.dataTransfer && e.dataTransfer.files[0]); });
		$('[data-file-remove]').addEventListener('click', function () { file = null; showFile(); input.focus(); });

		function validate() {
			var v = function (n) { var i = el(n); return i ? String(i.value || '').trim() : ''; };
			var errs = [];
			if (pos) {
				if (!v('position')) { errs.push(['position', 'موقعیت شغلی مورد نظر را انتخاب کنید.']); }
				else if (v('position') === 'other' && v('position_other').length < 2) { errs.push(['position_other', 'عنوان موقعیت شغلی مورد نظر را بنویسید.']); }
			}
			if (v('name').length < 3) { errs.push(['name', 'نام و نام خانوادگی را وارد کنید.']); }
			var m = latin(v('mobile')).replace(/[\s\-()]/g, '').replace(/^(\+98|0098|98)/, '0');
			if (!/^09\d{9}$/.test(m.length === 10 && m[0] === '9' ? '0' + m : m)) { errs.push(['mobile', 'شماره موبایل معتبر نیست (مثال: ۰۹۱۲۱۲۳۴۵۶۷).']); }
			if (v('city').length < 2) { errs.push(['city', 'شهر محل سکونت را وارد کنید.']); }
			if (v('email') && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v('email'))) { errs.push(['email', 'ایمیل معتبر نیست.']); }
			var b = latin(v('birth'));
			if (b && !/^(1[34]\d\d|19\d\d|20[0-2]\d)$/.test(b)) { errs.push(['birth', 'سال تولد را چهار رقمی وارد کنید (مثال: ۱۳۷۰).']); }
			if (!v('education')) { errs.push(['education', 'آخرین مدرک تحصیلی را انتخاب کنید.']); }
			if (!v('exp')) { errs.push(['exp', 'میزان سابقه کار مرتبط را انتخاب کنید.']); }
			if (!file && v('about').length < 15) { errs.push(['about', 'رزومه را پیوست کنید یا خلاصه سوابق و مهارت‌های خود را بنویسید.']); }
			if (sess && sess.challenge && !v('answer')) { errs.push(['answer', 'پاسخ سؤال امنیتی را وارد کنید.']); }
			if (!el('consent').checked) { errs.push(['consent', 'برای ثبت درخواست، تأیید این بند لازم است.']); }
			return errs;
		}

		function setBusy(on, label) {
			busy = on; btn.disabled = on;
			$('[data-submit-label]').textContent = label || 'ثبت درخواست';
			bar.hidden = !on;
			if (!on) { bar.firstElementChild.style.width = '0'; }
		}
		function fail(msg, name) {
			if (name && setErr(name, msg)) { focusField(name); } else { alertBox.textContent = msg; alertBox.hidden = false; }
		}

		function send(retried, fresh) {
			return getSession(!!fresh).then(function (s) {
				var fd = new FormData();
				[].forEach.call(form.elements, function (i) {
					if (!i.name || i.type === 'file' || i.disabled) { return; }
					if (i.type === 'checkbox') { if (i.checked) { fd.append(i.name, i.value); } return; }
					fd.append(i.name, i.name === 'mobile' || i.name === 'birth' || i.name === 'answer' ? latin(i.value) : i.value);
				});
				fd.append('token', s.token);
				fd.append('page', location.href.split('#')[0]);
				fd.append('referrer', document.referrer || '');
				if (file) { fd.append('resume', file, file.name); }
				return new Promise(function (resolve, reject) {
					var x = new XMLHttpRequest();
					x.open('POST', C.apply);
					x.timeout = 120000;
					if (x.upload && file) {
						x.upload.onprogress = function (e) { if (e.lengthComputable) { bar.firstElementChild.style.width = Math.round(e.loaded / e.total * 95) + '%'; } };
					}
					x.onload = function () {
						var d = null;
						try { d = JSON.parse(x.responseText); } catch (e) { d = null; }
						resolve({ status: x.status, data: d || {} });
					};
					x.onerror = x.ontimeout = function () { reject(new Error('net')); };
					x.send(fd);
				});
			}).then(function (r) {
				var d = r.data;
				if (r.status < 300 && d.ok) { return d; }
				if (d.code === 'too_fast' && !retried) {
					return new Promise(function (res) { setTimeout(res, (d.retry_after || 2) * 1000 + 300); }).then(function () { return send(true, false); });
				}
				if (d.field === 'token' && !retried) { sess = null; return send(true, true); }
				if (d.field === 'answer') { getSession(true).catch(function () {}); }
				var e = new Error(d.message || 'ثبت درخواست ناموفق بود. لطفاً دوباره تلاش کنید.');
				e.field = d.field; throw e;
			});
		}

		form.addEventListener('submit', function (e) {
			e.preventDefault();
			if (busy) { return; }
			clearErrs();
			var errs = validate();
			if (errs.length) {
				errs.forEach(function (x) { setErr(x[0], x[1]); });
				focusField(errs[0][0]);
				return;
			}
			setBusy(true, file ? 'در حال ارسال رزومه…' : 'در حال ثبت…');
			bar.firstElementChild.style.width = '15%';
			send(false, false).then(function (d) {
				bar.firstElementChild.style.width = '100%';
				var ok = $('[data-success]');
				ok.querySelector('[data-code]').textContent = d.code || '';
				ok.querySelector('[data-msg]').textContent = d.message || '';
				form.classList.add('is-done');
				ok.hidden = false;
				ok.scrollIntoView({ behavior: 'smooth', block: 'center' });
				ok.focus({ preventScroll: true });
			}).catch(function (err) {
				setBusy(false);
				fail(err.message === 'net' ? 'ارتباط با سرور برقرار نشد. اتصال اینترنت را بررسی و دوباره تلاش کنید.' : err.message, err.field);
			});
		});
	}

	/* ---------------- Copy link ---------------- */
	function initCopy(b) {
		b.addEventListener('click', function () {
			var url = b.getAttribute('data-copy-link'), lab = b.querySelector('[data-copy-label]');
			var done = function () { lab.textContent = 'لینک کپی شد'; setTimeout(function () { lab.textContent = 'کپی لینک آگهی'; }, 2000); };
			if (navigator.share && /Mobi/i.test(navigator.userAgent)) { navigator.share({ title: document.title, url: url }).catch(function () {}); return; }
			if (navigator.clipboard) { navigator.clipboard.writeText(url).then(done, function () {}); }
		});
	}

	function init() {
		[].forEach.call(document.querySelectorAll('[data-jobs]'), initFilters);
		[].forEach.call(document.querySelectorAll('form[data-apply]'), initForm);
		[].forEach.call(document.querySelectorAll('[data-copy-link]'), initCopy);
	}
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
