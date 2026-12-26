/* Zingira Canopy · My Canopy app */
(function () {
	'use strict';
	var C = window.ZCAN || {};
	var root = document.getElementById('zc-app');
	var me = null;
	var VIEWS = { '#review': 'review', '#mentees': 'mentees', '#manage': 'manage', '#people': 'people', '#report': 'report', '#settings': 'settings', '#events': 'events', '#partners': 'partners' };
	var view = ({ '#review': 'review', '#mentees': 'mentees', '#manage': 'manage', '#people': 'people', '#report': 'report', '#settings': 'settings', '#events': 'events', '#partners': 'partners' })[location.hash] || 'home';

	function esc(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}
	function nl(s) { return esc(s).replace(/\n/g, '<br>'); }
	function $(sel, el) { return (el || root).querySelector(sel); }
	function $$(sel, el) { return [].slice.call((el || root).querySelectorAll(sel)); }
	function store(k, v) {
		try {
			if (v === undefined) { return JSON.parse(localStorage.getItem('zcan_' + k) || 'null'); }
			if (v === null) { localStorage.removeItem('zcan_' + k); } else { localStorage.setItem('zcan_' + k, JSON.stringify(v)); }
		} catch (e) { return null; }
	}

	function api(path, opts) {
		opts = opts || {};
		var h = { 'X-WP-Nonce': C.nonce };
		var body = opts.body;
		if (body && !(body instanceof FormData)) { h['Content-Type'] = 'application/json'; body = JSON.stringify(body); }
		return fetch(C.rest + path, { method: opts.method || (body ? 'POST' : 'GET'), headers: h, body: body, credentials: 'same-origin' })
			.then(function (r) {
				return r.json().catch(function () { return {}; }).then(function (j) {
					if (!r.ok) { throw new Error(j && j.message ? j.message : 'Something went wrong. Please try again.'); }
					return j;
				});
			});
	}

	var waNum = String(C.wa || '').replace(/\D/g, '');
	function waLink(text) { return 'https://wa.me/' + waNum + '?text=' + encodeURIComponent(text || 'Hello, I need help with My Canopy.'); }
	function personWa(phone, text) { return 'https://wa.me/' + String(phone || '').replace(/\D/g, '') + (text ? '?text=' + encodeURIComponent(text) : ''); }
	/* Open WhatsApp after a server call without the popup blocker stopping it. */
	function waAfter(promise) {
		var w = null;
		try { w = window.open('', '_blank'); } catch (e) { w = null; }
		return promise.then(function (r) {
			if (r && r.wa) { if (w) { w.location.href = r.wa; } else { location.href = r.wa; } } else if (w) { w.close(); }
			return r;
		}, function (err) { if (w) { w.close(); } throw err; });
	}

	function when(ts, long) {
		if (!ts) { return ''; }
		return new Date(ts * 1000).toLocaleString('en-GB', long ? { weekday: 'long', day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit' } : { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
	}
	function daysAgo(ts) { return ts ? Math.floor((Date.now() / 1000 - ts) / 86400) : null; }
	function localInput(ts) {
		if (!ts) { return ''; }
		var d = new Date(ts * 1000), p = function (n) { return (n < 10 ? '0' : '') + n; };
		return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()) + 'T' + p(d.getHours()) + ':' + p(d.getMinutes());
	}

	/* Sections each person sees, in order. */
	function navItems() {
		if (!me) { return []; }
		var t = [];
		if (me.manager) {
			t = [['manage', 'Dashboard'], ['people', 'People'], ['review', 'Review' + (me.pending ? ' <i>' + me.pending + '</i>' : '')], ['events', 'Events'], ['partners', 'Partners'], ['report', 'Report'], ['settings', 'Settings']];
			if (me.mentee) { t.unshift(['home', 'My pathway']); }
			return t;
		}
		if (me.mentee) { t.push(['home', 'My pathway']); }
		if (me.reviewer) { t.push(['mentees', 'My mentees'], ['review', 'Review' + (me.pending ? ' <i>' + me.pending + '</i>' : '')]); }
		if (me.mentee || me.reviewer) { t.push(['events', 'Events']); }
		return t;
	}

	/* Partners and supporters, shown quietly at the foot of member pages. */
	var partnersCache = null;
	function partnerStrip() {
		var paint = function (list) {
			var el = $('#zc-pstrip');
			if (!el || !list || !list.length) { return; }
			el.innerHTML = '<section class="zc-pstrip" aria-label="Partners and supporters"><h3>Partners and supporters</h3><ul>' + list.map(function (p) {
				var mark = p.logo ? '<img src="' + esc(p.logo) + '" alt="' + esc(p.name) + '" loading="lazy">' : '<span class="zc-mono" aria-hidden="true">' + esc(initials(p.name)) + '</span><b>' + esc(p.name) + '</b>';
				var inner = '<span class="zc-pmark">' + mark + '</span><small>' + esc(p.typeName) + '</small>';
				return '<li>' + (p.link ? '<a href="' + esc(p.link) + '" target="_blank" rel="noopener" title="' + esc(p.name + (p.line ? ': ' + p.line : '')) + '">' + inner + '</a>' : '<span title="' + esc(p.name) + '">' + inner + '</span>') + '</li>';
			}).join('') + '</ul></section>';
		};
		if (partnersCache) { return paint(partnersCache); }
		api('partners').then(function (l) { partnersCache = l; paint(l); }).catch(function () {});
	}
	function initials(n) { var w = String(n || '').replace(/[^\w\s]/g, '').trim().split(/\s+/); return ((w[0] || '').charAt(0) + (w[1] || '').charAt(0)).toUpperCase(); }

	function shell(inner, opts) {
		opts = opts || {};
		var tabs = '', t = navItems();
		if (t.length > 1) {
			var cur = t.filter(function (x) { return x[0] === view; })[0] || t[0];
			var btns = t.map(function (x) { return '<button data-go="' + x[0] + '" class="' + (view === x[0] ? 'on' : '') + '"' + (view === x[0] ? ' aria-current="page"' : '') + '>' + x[1] + '</button>'; }).join('');
			tabs = '<nav class="zc-tabs' + (t.length > 3 ? ' many' : '') + '" aria-label="My Canopy">' + btns + '</nav>' +
				(t.length > 3 ? '<nav class="zc-navm" aria-label="My Canopy"><button class="zc-navb" id="zc-navb" aria-expanded="false" aria-controls="zc-navl"><span>' + cur[1] + '</span><svg width="14" height="14" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg></button><div class="zc-navl" id="zc-navl" hidden>' + btns + '</div></nav>' : '');
		}
		root.innerHTML =
			'<header class="zc-top"><a class="zc-brand" href="' + esc(C.main) + '" target="_blank" rel="noopener"><img src="' + esc(C.logo) + '" alt="Zingira Pesa" onerror="this.outerHTML=\'<span class=zc-wordmark>Zingira Pesa</span>\'"></a>' +
			'<div class="zc-top-r">' + (me ? '<span class="zc-hi">' + esc(me.first) + '</span><button class="zc-link" id="zc-out">Log out</button>' : '<span class="zc-tag">Seedling to Canopy</span>') + '</div></header>' +
			tabs + '<main class="zc-main' + (opts.wide ? ' wide' : '') + '">' + inner + '</main>' + (opts.partners ? '<div id="zc-pstrip"></div>' : '') +
			'<footer class="zc-foot"><a href="' + waLink() + '" target="_blank" rel="noopener" class="zc-wa"><span>Need help?</span> WhatsApp us</a><span>Zingira Pesa · Natural Capital. Real Value. Shared Prosperity.</span></footer>';
		var nb = $('#zc-navb');
		if (nb) { nb.onclick = function () { var l = $('#zc-navl'), open = l.hidden; l.hidden = !open; nb.setAttribute('aria-expanded', open ? 'true' : 'false'); }; }
		if (opts.partners) { partnerStrip(); }
		var out = $('#zc-out');
		if (out) { out.onclick = function () { api('logout', { body: {} }).then(function () { location.href = location.pathname; }).catch(function () { location.reload(); }); }; }
		$$('[data-go]').forEach(function (b) { b.onclick = function () { view = b.getAttribute('data-go'); history.replaceState(null, '', view === 'home' ? location.pathname : '#' + view); render(); }; });
		window.scrollTo(0, 0);
	}

	function msg(el, text, ok) { if (el) { el.textContent = text || ''; el.className = 'zc-msg' + (ok ? ' ok' : ''); } }
	function busy(btn, on, label) { if (!btn) { return; } btn.disabled = on; if (label) { btn.innerHTML = on ? '<span class="zc-spin sm"></span> ' + esc(label) : esc(label); } }
	function toast(t) {
		var d = document.createElement('div'); d.className = 'zc-toast'; d.textContent = t; document.body.appendChild(d);
		setTimeout(function () { d.classList.add('in'); }, 10);
		setTimeout(function () { d.classList.remove('in'); setTimeout(function () { d.remove(); }, 400); }, 3600);
	}
	function formData(f) { var d = {}; [].forEach.call(f.elements, function (x) { if (x.name && (x.type !== 'radio' || x.checked)) { d[x.name] = (x.value || '').trim(); } }); return d; }

	/* ---------------- Personal welcome link ---------------- */

	function welcomeLink() {
		shell('<section class="zc-hero"><span class="zc-eyebrow">Seedling · Sapling · Canopy</span><h1>Welcome' + (C.wn ? ', <em>' + esc(C.wn) + '</em>' : ' to <em>My Canopy</em>') + '</h1><p>Opening your account…</p></section>' +
			'<div class="zc-card zc-auth"><p class="zc-msg" role="status"></p><button class="zc-btn" id="zc-go" style="display:none">' + (C.wn ? 'Continue as ' + esc(C.wn) : 'Continue') + '</button><p class="zc-fine">You will stay signed in on this phone. ' + (C.wn ? 'If you are not ' + esc(C.wn) + ', please close this page.' : '') + '</p></div>');
		var b = $('#zc-go'), bl = b.textContent;
		function go() {
			busy(b, true, 'Opening…');
			api('welcome', { body: { w: C.w } }).then(function () { location.replace(String(C.home).replace(/\/$/, '') + '/canopy/'); })
				.catch(function (err) { busy(b, false, bl); msg($('.zc-msg'), err.message); b.style.display = 'none'; C.w = ''; setTimeout(function () { login(err.message); }, 2600); });
		}
		b.onclick = go;
		/* Link previews never run scripts, so opening the link signs the member in straight away. */
		setTimeout(go, 300);
	}

	/* ---------------- Logged out ---------------- */

	function login(note, tab) {
		tab = tab || (C.code ? 'join' : 'login');
		shell(
			'<section class="zc-hero"><span class="zc-eyebrow">Seedling · Sapling · Canopy</span><h1>My <em>Canopy</em></h1><p>Your 90-day mentorship with Zingira Pesa: real projects in your own community, guided by a mentor.</p></section>' +
			'<div class="zc-card zc-auth">' +
			(tab === 'login' ?
				'<form id="zc-login" novalidate><h2 class="zc-h2">Log in</h2><label>WhatsApp number or email<input name="id" required autocomplete="username" inputmode="tel" placeholder="+254 7…"></label>' +
				'<label>Password<input name="password" type="password" required autocomplete="current-password"></label>' +
				'<p class="zc-msg" role="status">' + esc(note || '') + '</p><button class="zc-btn" type="submit">Log in</button>' +
				'<div class="zc-lost"><button type="button" class="zc-btn ghost sm" id="zc-lost">Lost your link or password?</button>' +
				'<div id="zc-lostf" hidden><label>Your full name<input id="zc-lostn" autocomplete="name"></label><a class="zc-btn sm wa" id="zc-losta" href="#" target="_blank" rel="noopener">Ask for a new link on WhatsApp</a><p class="zc-fine" style="text-align:left">We will send you a new personal link. Older links stop working.</p></div></div>' +
				'<p class="zc-fine">New here? Accepted applicants receive a personal link on WhatsApp. <a href="' + esc(C.main) + '/mentorship/#apply" target="_blank" rel="noopener">Apply for the mentorship</a> · <a href="#" data-t="join">I have a cohort code</a></p></form>'
				:
				'<form id="zc-join" novalidate><h2 class="zc-h2">Join with a cohort code</h2><label>Cohort code<input name="code" required autocomplete="off" value="' + esc(C.code) + '" style="text-transform:uppercase"></label>' +
				'<label>Your full name<input name="name" required autocomplete="name"></label>' +
				'<label>WhatsApp number<input name="phone" type="tel" required autocomplete="tel" placeholder="+254 7…"></label>' +
				'<label>Email <small>(optional)</small><input name="email" type="email" autocomplete="email"></label>' +
				'<label>Choose a password<input name="password" type="password" required autocomplete="new-password" minlength="8" placeholder="At least 8 characters"></label>' +
				'<input name="website" class="zc-hp" tabindex="-1" autocomplete="off" aria-hidden="true">' +
				'<p class="zc-msg" role="status"></p><button class="zc-btn" type="submit">Create my account</button>' +
				'<p class="zc-fine"><a href="#" data-t="login">Back to log in</a></p></form>') +
			'</div>'
		);
		$$('[data-t]').forEach(function (b) { b.onclick = function (e) { e.preventDefault(); login('', b.getAttribute('data-t')); }; });
		var lost = $('#zc-lost');
		if (lost) {
			lost.onclick = function () { $('#zc-lostf').hidden = false; lost.hidden = true; $('#zc-lostn').focus(); };
			$('#zc-losta').onclick = function () {
				var nm = $('#zc-lostn').value.trim(), num = ($('[name=id]') || {}).value || '';
				this.href = waLink('Hello, I need a new My Canopy link.' + (nm ? '\nName: ' + nm : '') + (num.trim() ? '\nWhatsApp: ' + num.trim() : ''));
			};
		}
		var f = $('#zc-join') || $('#zc-login');
		f.onsubmit = function (e) {
			e.preventDefault();
			var d = formData(f), m = $('.zc-msg', f), b = $('button[type=submit]', f), label = b.textContent;
			if (f.id === 'zc-join') {
				if (!d.code || !d.name || !d.phone || !d.password) { return msg(m, 'Please fill in all the fields.'); }
				if (d.password.length < 8) { return msg(m, 'Your password needs at least 8 characters.'); }
			} else if (!d.id || !d.password) { return msg(m, 'Please enter your number and password.'); }
			busy(b, true, label); msg(m, '');
			api(f.id === 'zc-join' ? 'join' : 'login', { body: d })
				.then(function () { location.href = /\/join\//.test(location.pathname) ? (C.app || '/canopy/') : location.pathname + location.hash; })
				.catch(function (err) { busy(b, false, label); msg(m, err.message); });
		};
	}

	/* ---------------- Choose a password ---------------- */

	function setPassword() {
		shell('<div class="zc-card zc-auth"><span class="zc-eyebrow">' + (me.area || me.reviewer ? 'Your account' : 'Step 1 of 2') + '</span><h2 class="zc-h2">Hello, <em>' + esc(me.first) + '</em>. Choose a password</h2>' +
			'<p class="zc-lead">You stay signed in on this phone. A password lets you also log in on another phone with your WhatsApp number.</p><form id="zc-pw" novalidate>' +
			'<label>New password<input name="password" type="password" required autocomplete="new-password" minlength="8" placeholder="At least 8 characters"></label>' +
			'<label class="zc-check"><input type="checkbox" id="zc-show"> Show password</label>' +
			'<p class="zc-msg" role="status"></p><button class="zc-btn" type="submit">Save and continue</button><button class="zc-btn ghost sm" type="button" id="zc-skip">' + (me.area || me.reviewer ? 'Not now' : 'Skip for now, keep me signed in') + '</button></form></div>');
		var f = $('#zc-pw');
		$('#zc-skip').onclick = function () { try { localStorage.setItem('zc_skip_pw', String(Date.now())); } catch (x) {} me.needpass = false; render(); };
		$('#zc-show').onchange = function () { f.elements.password.type = this.checked ? 'text' : 'password'; };
		f.onsubmit = function (e) {
			e.preventDefault();
			var p = f.elements.password.value, m = $('.zc-msg', f), b = $('button[type=submit]', f);
			if (p.length < 8) { return msg(m, 'Your password needs at least 8 characters.'); }
			busy(b, true, 'Saving…');
			api('password', { body: { password: p } }).then(function (r) { if (r.nonce) { C.nonce = r.nonce; } me.needpass = false; render(); })
				.catch(function (err) { busy(b, false, 'Save and continue'); msg(m, err.message); });
		};
	}

	/* ---------------- Mentorship Profile (one screen) ---------------- */

	function scale(name, val, opts) {
		return '<div class="zc-scale">' + opts.map(function (o) {
			return '<label><input type="radio" name="' + name + '" value="' + esc(o[0]) + '"' + (String(val) === String(o[0]) ? ' checked' : '') + '><span>' + esc(o[1]) + '</span></label>';
		}).join('') + '</div>';
	}
	var CONF = [['1', 'Nothing yet'], ['2', 'A little'], ['3', 'Some'], ['4', 'Quite a lot'], ['5', 'A lot']];
	var INCOME = [['no', 'Not yet'], ['some', 'A little'], ['yes', 'Yes, regularly']];
	var PROJECT = [['no', 'Not yet'], ['yes', 'Yes']];
	var HOPES = ['Learn a new skill', 'Find a job or internship', 'Start earning from nature work', 'Help my community', 'Meet people in this field'];
	var HARD = ['I only have a phone, no laptop', 'Paying for data bundles', 'Transport', 'Little free time'];
	var Q = {
		conf: 'How much do you know about jobs and income in nature and climate?',
		income: 'Have you ever earned money from farming, nature or environmental work?',
		project: 'Have you ever organised something in your community, such as a clean-up, a group or an event?'
	};
	function chips(name, list, val) {
		var have = String(val || '').split(/\s*;\s*/);
		var extra = have.filter(function (x) { return x && list.indexOf(x) < 0; }).join('; ');
		return '<div class="zc-chips" data-chips="' + name + '">' + list.map(function (o) {
			return '<label><input type="checkbox" value="' + esc(o) + '"' + (have.indexOf(o) > -1 ? ' checked' : '') + '><span>' + esc(o) + '</span></label>';
		}).join('') + '</div><input name="' + name + '_x" class="zc-other" value="' + esc(extra) + '" placeholder="Anything else? (optional)">';
	}
	function chipVal(f, name) {
		var v = $$('[data-chips=' + name + '] input:checked', f).map(function (x) { return x.value; });
		var x = f.elements[name + '_x'].value.trim();
		if (x) { v.push(x); }
		return v.join('; ');
	}

	function profile() {
		var c = me.compass || {}, s = me.seed || {}, keys = Object.keys(me.areas);
		var area = c.area || me.area || me.pref || '';
		var place = c.place || s.place || '';
		var first = !me.area;
		shell('<div class="zc-card zc-compass"><span class="zc-eyebrow">' + (first ? 'Before you start' : 'My profile') + '</span><h2>' + (first ? 'Let’s get you <em>started</em>' : 'Your <em>profile</em>') + '</h2>' +
			(first ? '<div class="zc-new"><b>No experience needed.</b> Seedling to Canopy is for beginners. Your mentor teaches you step by step, and each task tells you exactly what to do. Answer as you are today: there are no wrong answers.</div>' : '') +
			'<form id="zc-cf" novalidate>' +
			'<fieldset><legend><span class="zc-n">1</span>What would you like to learn?</legend><p class="zc-hint">Choose the one that interests you most. You can talk it over with your mentor in your first call.</p><div class="zc-areas">' + keys.map(function (k) {
				var a = me.areas[k];
				return '<label class="zc-area' + (area === k ? ' on' : '') + '" style="--c:' + esc(a.color) + '"><input type="radio" name="area" value="' + k + '"' + (area === k ? ' checked' : '') + '><b>' + esc(a.name) + '</b><span>' + esc(a.plain || a.intro) + '</span></label>';
			}).join('') + '</div></fieldset>' +
			'<fieldset><legend><span class="zc-n">2</span>Where do you live?</legend><p class="zc-hint">Your tasks happen close to home. You do not need a project yet: you will find one in your first month.</p>' +
			'<input name="place" value="' + esc(place) + '" placeholder="Village, estate or town, and county" aria-label="Where you live"></fieldset>' +
			'<fieldset><legend><span class="zc-n">3</span>What do you hope to get from this?</legend><p class="zc-hint">Tick any that apply.</p>' + chips('growth', HOPES, c.growth) + '</fieldset>' +
			'<fieldset><legend><span class="zc-n">4</span>Could anything make it hard to take part? <small>(optional)</small></legend><p class="zc-hint">This helps your mentor plan around it. It will not affect your place.</p>' + chips('help', HARD, c.help) + '</fieldset>' +
			(first ? '<fieldset class="zc-base"><legend><span class="zc-n">5</span>Where you are starting from</legend><p class="zc-hint">We ask the same three questions at the end, so you can see how far you have come. Most people start with “Not yet”, and that is fine.</p>' +
				'<p class="zc-q">' + Q.conf + '</p>' + scale('b_conf', '', CONF) +
				'<p class="zc-q">' + Q.income + '</p>' + scale('b_income', '', INCOME) +
				'<p class="zc-q">' + Q.project + '</p>' + scale('b_project', '', PROJECT) + '</fieldset>' : '') +
			'<input type="hidden" name="roots" value="' + esc(c.roots || s.roots || '') + '"><input type="hidden" name="light" value="' + esc(c.light || s.light || '') + '">' +
			'<p class="zc-msg" role="status"></p><div class="zc-row">' + (first ? '<span></span>' : '<button type="button" class="zc-btn ghost" id="zc-cancel">Cancel</button>') + '<button class="zc-btn" type="submit">' + (first ? 'Start my mentorship' : 'Save') + '</button></div></form></div>');
		var f = $('#zc-cf');
		$$('.zc-area input', f).forEach(function (r) { r.onchange = function () { $$('.zc-area', f).forEach(function (x) { x.classList.toggle('on', $('input', x).checked); }); }; });
		var cancel = $('#zc-cancel'); if (cancel) { cancel.onclick = function () { editProfile = false; render(); }; }
		f.onsubmit = function (e) {
			e.preventDefault();
			var d = formData(f), m = $('.zc-msg', f), b = $('button[type=submit]', f), label = b.textContent;
			d.growth = chipVal(f, 'growth'); d.help = chipVal(f, 'help'); delete d.growth_x; delete d.help_x;
			if (!d.area) { return msg(m, 'Choose what you would like to learn.'); }
			if (!d.place) { return msg(m, 'Tell us where you live.'); }
			if (first && (!d.b_conf || !d.b_income || !d.b_project)) { return msg(m, 'Please answer the three questions in part 5.'); }
			busy(b, true, label);
			api('compass', { body: d }).then(function (r) { me = r; editProfile = false; render(); if (first) { toast('You are in! Your mentor has been told.'); } })
				.catch(function (err) { busy(b, false, label); msg(m, err.message); });
		};
	}
	var editProfile = false;


	/* ---------------- Finding My Canopy again ---------------- */

	var installEvt = null;
	window.addEventListener('beforeinstallprompt', function (e) { e.preventDefault(); installEvt = e; });
	function standalone() { return (window.matchMedia && matchMedia('(display-mode: standalone)').matches) || navigator.standalone; }
	function handy() {
		if (standalone() || store('handy')) { return ''; }
		var addr = String(C.app || '').replace(/^https?:\/\//, '').replace(/\/$/, '');
		return '<section class="zc-card zc-handy" id="zc-handy"><button class="zc-x" id="zc-hx" aria-label="Close">×</button><h3>Keep My Canopy handy</h3>' +
			(me && me.needpass ? '<p>You stay signed in on this phone. To use My Canopy on another phone, <button class="zc-link inl" id="zc-setpw">choose a password</button>, then log in at <b>' + esc(addr) + '</b> with your WhatsApp number.</p>' : '<p>Come back any time at <b>' + esc(addr) + '</b> and log in with your WhatsApp number and password.</p>') +
			'<div class="zc-row zc-acts"><button class="zc-btn sm" id="zc-inst">Add to my home screen</button>' +
			'<a class="zc-btn ghost sm" href="https://wa.me/?text=' + encodeURIComponent('My Canopy (Seedling to Canopy): ' + C.app) + '" target="_blank" rel="noopener">Save the link in WhatsApp</a></div>' +
			'<p class="zc-fine zc-ih" hidden></p></section>';
	}
	function bindHandy() {
		var x = $('#zc-hx'), b = $('#zc-inst'), pw = $('#zc-setpw');
		if (pw) { pw.onclick = function () { setPassword(); }; }
		if (x) { x.onclick = function () { store('handy', 1); $('#zc-handy').remove(); }; }
		if (b) {
			b.onclick = function () {
				if (installEvt) { installEvt.prompt(); installEvt.userChoice.then(function (r) { if (r.outcome === 'accepted') { store('handy', 1); var h = $('#zc-handy'); if (h) { h.remove(); } toast('Added. Look for My Canopy on your home screen.'); } }); return; }
				var ios = /iphone|ipad|ipod/i.test(navigator.userAgent), t = $('.zc-ih');
				t.hidden = false; t.style.textAlign = 'left';
				t.innerHTML = ios ? 'In Safari, tap the <b>Share</b> button, then <b>Add to Home Screen</b>.' : 'Open your browser menu <b>⋮</b>, then tap <b>Add to Home screen</b> or <b>Install app</b>.';
			};
		}
	}

	/* ---------------- Mentee home ---------------- */

	function stepState(i) {
		var st = me.status[i];
		if (st === 'approved') { return 'done'; }
		if (i === 1 || me.status[i - 1] === 'approved') { return st === 'submitted' ? 'wait' : (st === 'changes' ? 'fix' : 'open'); }
		return 'locked';
	}

	function mentorCard() {
		var m = me.mentor, s = me.session || {};
		if (!m) { return ''; }
		var future = s.ts && s.ts > Date.now() / 1000 - 3600;
		return '<section class="zc-card zc-mentor"><div class="zc-mrow"><div class="zc-av">' + esc(m.first.charAt(0)) + '</div><div><small>Your mentor</small><b>' + esc(m.name) + '</b></div>' +
			((m.phone || waNum) ? '<a class="zc-btn sm wa" href="' + personWa(m.phone || waNum, 'Hello ' + m.first + ', ') + '" target="_blank" rel="noopener">WhatsApp</a>' : '') + '</div>' +
			'<div class="zc-sess">' + (future ? '<small>Next session</small><b>' + esc(when(s.ts, true)) + '</b><span class="zc-muted">Your local time · 30 minutes</span>' + (s.meet ? '<a class="zc-btn sm" href="' + esc(s.meet) + '" target="_blank" rel="noopener">Join the call</a>' : '') :
				'<small>Next session</small><span class="zc-muted">Your mentor will set the date and time here, and send it to you on WhatsApp.</span>') + '</div></section>';
	}

	function home() {
		var a = me.areas[me.area], stages = me.stages;
		var states = [1, 2, 3].map(stepState);
		var current = states.indexOf('open') + 1 || states.indexOf('fix') + 1 || states.indexOf('wait') + 1 || 0;
		var done = states.filter(function (s) { return s === 'done'; }).length;
		var dayN = me.joined ? Math.max(1, Math.min(90, Math.floor((Date.now() / 1000 - me.joined) / 86400) + 1)) : 1;
		var head =
			'<section class="zc-head" style="--c:' + esc(a.color) + '"><span class="zc-eyebrow">' + esc(me.cohort ? me.cohort.name : 'Seedling to Canopy') + '</span>' +
			'<h1>Hello, <em>' + esc(me.first) + '</em></h1><p>' + esc(a.name) + (me.compass && me.compass.place ? ' · ' + esc(me.compass.place) : '') + ' · <button class="zc-link light" id="zc-edit">Edit profile</button></p>' +
			'<div class="zc-track">' + [1, 2, 3].map(function (i) {
				return '<div class="zc-tk ' + states[i - 1] + '"><i>' + (states[i - 1] === 'done' ? '✓' : i) + '</i><b>' + esc(stages[i].name) + '</b><small>' + esc(stages[i].when) + '</small></div>';
			}).join('') + '</div><div class="zc-meter"><span style="width:' + Math.round(done / 3 * 100) + '%"></span></div><p class="zc-day">' + (me.cert ? 'Programme complete' : 'Day ' + dayN + ' of 90') + ' · ' + done + ' of 3 steps approved</p></section>';

		var cert = '';
		if (me.cert) {
			cert = '<section class="zc-card zc-cert"><span class="zc-eyebrow">Canopy reached</span><h2>Congratulations, <em>' + esc(me.first) + '</em>!</h2><p>You have completed Seedling to Canopy. Your certificate is ready to download and share.</p><a class="zc-btn" href="' + esc(me.cert) + '" target="_blank" rel="noopener">Open my certificate</a></section>';
			if (!me.exitDone) {
				cert += '<section class="zc-card"><h3>Before you go: three quick questions</h3><p class="zc-muted">The same questions as at the start, so we can see what changed.</p><form id="zc-exit" novalidate>' +
					'<p class="zc-q">' + Q.conf.replace('do you know', 'do you know now') + '</p>' + scale('conf', '', CONF) +
					'<p class="zc-q">' + Q.income.replace('Have you ever', 'Have you now') + '</p>' + scale('income', '', INCOME) +
					'<p class="zc-q">' + Q.project.replace('Have you ever', 'Have you now') + '</p>' + scale('project', '', PROJECT) +
					'<label>What will you do next?<textarea name="next" rows="2"></textarea></label><p class="zc-msg" role="status"></p><button class="zc-btn" type="submit">Send</button></form></section>';
			}
		}

		var cards = [1, 2, 3].map(function (i) {
			var s = a.steps[i], st = states[i - 1], w = me.work[i];
			var badge = { done: 'Approved', wait: 'With your mentor', fix: 'Changes requested', open: 'Your task now', locked: 'Opens later' }[st];
			var inner = '<div class="zc-step-h"><span class="zc-stage">' + esc(stages[i].name) + ' · ' + esc(stages[i].when) + '</span><span class="zc-badge ' + st + '">' + badge + '</span></div><h3>' + esc(s.title) + '</h3>';
			if (st === 'locked') { return '<article class="zc-card zc-step locked">' + inner + '<p class="zc-muted">Opens when your mentor approves the step before.</p></article>'; }
			inner += '<p>' + esc(s.brief) + '</p><div class="zc-deliver"><small>What to hand in</small>' + esc(s.deliver) + '</div>';
			if (w && w.feedback) { inner += '<div class="zc-fb ' + (w.status === 'approved' ? 'ok' : '') + '"><small>Mentor feedback</small>' + nl(w.feedback) + '</div>'; }
			if (st === 'wait') { inner += '<p class="zc-muted">Sent. Your mentor will review it, usually within 3 days, and you will see their feedback here.</p>'; }
			if (w && (st === 'done' || st === 'wait')) { inner += sentBlock(w); }
			if (st === 'open' || st === 'fix') { inner += workForm(i, w); }
			return '<article class="zc-card zc-step ' + st + (i === current ? ' now' : '') + '" id="step' + i + '">' + inner + '</article>';
		}).join('');

		var newbie = done === 0 && !me.cert ? '<section class="zc-card zc-new"><b>New to this? That is expected.</b> Each task below says what to do and what to send. Your mentor explains it in your first call, and you can message them any time you are stuck. Asking questions is part of learning.</section>' : '';
		shell(head + handy() + (me.cert ? cert : mentorCard()) + (me.cert ? '' : cert) + nextEventCard() + newbie + cards +
			'<section class="zc-card zc-tips zc-good"><h3>Good to know</h3>' +
			'<details><summary>Your rhythm</summary><ul><li>About <b>3 hours a week</b> on your assignment.</li><li>A <b>WhatsApp update</b> to your mentor every two weeks.</li><li>One <b>30-minute call</b> a month, plus the monthly cohort webinar.</li></ul></details>' +
			'<details><summary>Stay safe in the field</summary><ul><li>Visit places in <b>daylight</b>, and go with a friend or family member if you can.</li><li>Ask <b>permission</b> before going onto private or community land.</li><li>Ask before you <b>photograph people</b>, and never share photos of children.</li><li>Keep away from wild animals, fast water and steep ground. <b>No task is worth getting hurt.</b></li></ul></details></section>', { partners: true });
		fillNextEvent();
		$('#zc-edit').onclick = function () { editProfile = true; render(); };
		bindHandy();
		$$('.zc-wf').forEach(bindWork);
		var ex = $('#zc-exit');
		if (ex) {
			ex.onsubmit = function (e) {
				e.preventDefault();
				var d = formData(ex), m = $('.zc-msg', ex), b = $('button[type=submit]', ex);
				if (!d.conf || !d.income || !d.project) { return msg(m, 'Please answer the three questions.'); }
				busy(b, true, 'Sending…');
				api('exit', { body: d }).then(function (r) { me = r; render(); toast('Thank you!'); }).catch(function (err) { busy(b, false, 'Send'); msg(m, err.message); });
			};
		}
		if (current && location.hash !== '#top') { var el = $('#step' + current); if (el && done > 0) { setTimeout(function () { el.scrollIntoView({ behavior: 'smooth', block: 'start' }); }, 60); } }
	}

	function sentBlock(w) {
		return '<details class="zc-sent"><summary>What you sent</summary>' + (w.text ? '<p>' + nl(w.text) + '</p>' : '') +
			(w.link ? '<p><a href="' + esc(w.link) + '" target="_blank" rel="noopener">' + esc(w.link) + '</a></p>' : '') +
			(w.photos.length ? '<div class="zc-ph">' + w.photos.map(function (p) { return '<a href="' + esc(p) + '" target="_blank" rel="noopener"><img src="' + esc(p) + '" alt="" loading="lazy"></a>'; }).join('') + '</div>' : '') + '</details>';
	}

	function workForm(i, w) {
		var d = store('draft' + i) || {};
		var text = d.text != null ? d.text : (w ? w.text : ''), link = d.link != null ? d.link : (w ? w.link : '');
		return '<form class="zc-wf" data-step="' + i + '" novalidate>' +
			'<label>Tell us what you did and found<textarea name="text" rows="6" placeholder="Write it in your own words. Short is fine.">' + esc(text) + '</textarea></label>' +
			'<label>Link <small>(optional: Google Drive, a video, a map)</small><input name="link" type="url" inputmode="url" value="' + esc(link) + '" placeholder="https://"></label>' +
			'<label class="zc-file"><input type="file" name="photos" accept="image/\x2a" multiple><span><svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" style="vertical-align:-3px;margin-right:6px"><path d="M4 8h3l2-3h6l2 3h3v11H4z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><circle cx="12" cy="13" r="3.5" fill="none" stroke="currentColor" stroke-width="1.8"/></svg>Add photos</span><small>Up to 6 at a time</small></label><div class="zc-prev"></div>' +
			(w && w.photos.length ? '<p class="zc-muted">' + w.photos.length + ' photo' + (w.photos.length === 1 ? '' : 's') + ' already sent.</p>' : '') +
			'<p class="zc-saved zc-muted"></p><p class="zc-msg" role="status"></p><button class="zc-btn" type="submit">' + (w ? 'Send again to my mentor' : 'Send to my mentor') + '</button></form>';
	}

	/* Shrink photos on the phone so they upload on slow data. */
	function shrink(file) {
		return new Promise(function (resolve) {
			if (!/^image\/(jpeg|png|webp)$/.test(file.type) || !window.URL || !document.createElement('canvas').toBlob) { return resolve(file); }
			var img = new Image(), url = URL.createObjectURL(file);
			img.onload = function () {
				var max = 1600, s = Math.min(1, max / Math.max(img.width, img.height));
				if (s === 1 && file.size < 900000) { URL.revokeObjectURL(url); return resolve(file); }
				var cv = document.createElement('canvas'); cv.width = Math.round(img.width * s); cv.height = Math.round(img.height * s);
				cv.getContext('2d').drawImage(img, 0, 0, cv.width, cv.height);
				cv.toBlob(function (b) { URL.revokeObjectURL(url); resolve(b && b.size < file.size ? new File([b], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : file); }, 'image/jpeg', 0.75);
			};
			img.onerror = function () { URL.revokeObjectURL(url); resolve(file); };
			img.src = url;
		});
	}

	function bindWork(f) {
		var input = $('input[type=file]', f), prev = $('.zc-prev', f), step = f.getAttribute('data-step'), saved = $('.zc-saved', f), t;
		function keep() {
			clearTimeout(t);
			t = setTimeout(function () { store('draft' + step, { text: f.elements.text.value, link: f.elements.link.value }); if (saved) { saved.textContent = 'Draft saved on this phone.'; } }, 500);
		}
		f.elements.text.oninput = keep; f.elements.link.oninput = keep;
		input.onchange = function () {
			prev.innerHTML = '';
			if (input.files.length > 6) { msg($('.zc-msg', f), 'Only the first 6 photos will be sent. Send more afterwards.'); }
			[].slice.call(input.files, 0, 6).forEach(function (file) {
				var img = document.createElement('img'); img.alt = ''; img.src = URL.createObjectURL(file); prev.appendChild(img);
			});
		};
		f.onsubmit = function (e) {
			e.preventDefault();
			var m = $('.zc-msg', f), b = $('button[type=submit]', f), label = b.textContent;
			var text = f.elements.text.value.trim(), link = f.elements.link.value.trim();
			if (text.length < 20 && !link && !input.files.length) { return msg(m, 'Add a few lines about your work, a link or some photos.'); }
			if (link && !/^https?:\/\//i.test(link)) { link = 'https://' + link; }
			busy(b, true, 'Preparing…'); msg(m, '');
			Promise.all([].slice.call(input.files, 0, 6).map(shrink)).then(function (files) {
				var fd = new FormData();
				fd.append('step', step); fd.append('text', text); fd.append('link', link);
				files.forEach(function (file) { fd.append('photos[]', file, file.name); });
				busy(b, true, 'Sending…');
				return api('work', { body: fd });
			}).then(function (r) { store('draft' + step, null); me = r; render(); toast('Sent! Your mentor has been told.'); })
				.catch(function (err) { busy(b, false, label); msg(m, err.message + ' Your text is saved on this phone.'); });
		};
	}

	/* ---------------- Mentor: my mentees ---------------- */

	var GUIDE = [
		'Set the first 30-minute session within a week of a mentee joining.',
		'Review work within 3 days: say what went well and one thing to improve.',
		'Check in on WhatsApp every two weeks, even if it is just a quick hello.',
		'For mentees under 18, keep the guardian informed and never meet alone.',
		'Raise any safety or welfare concern with the lead mentor straight away.'
	];

	function stepDots(st) {
		return '<span class="zc-dots3">' + [1, 2, 3].map(function (i) { var s = st[i] || ''; return '<i class="' + s + '" title="' + esc(me.stages[i].name + ': ' + (s || 'not started')) + '">' + (s === 'approved' ? '✓' : i) + '</i>'; }).join('') + '</span>';
	}

	function mentees() {
		shell('<section class="zc-head plain"><span class="zc-eyebrow">Mentor</span><h1>My <em>mentees</em></h1><p>Set sessions, keep in touch and review work.</p>' + (me.manager ? '<p class="zc-fine" style="text-align:left"><a href="#manage" data-go="manage">Open the programme dashboard</a></p>' : '') + '</section><div id="zc-ml"><div class="zc-boot"><span class="zc-spin"></span></div></div>', { wide: true, partners: true });
		api('mentees').then(function (list) {
			var now = Date.now() / 1000, todo = [];
			if (me.pending) { todo.push('<a href="#review" data-jump="review"><b>' + me.pending + '</b> piece' + (me.pending === 1 ? '' : 's') + ' of work waiting for your review</a>'); }
			list.forEach(function (c) {
				if (c.cert) { return; }
				if (!c.active) { todo.push('<a href="#mm' + c.id + '"><b>' + esc(c.name) + '</b> has not opened their welcome link yet</a>'); } else if (c.profile && (!c.session || c.session < now - 3600)) { todo.push('<a href="#mm' + c.id + '">Set the next session for <b>' + esc(c.name) + '</b></a>'); }
				if (c.active && c.last && daysAgo(c.last) > 14) { todo.push('<a href="#mm' + c.id + '"><b>' + esc(c.name) + '</b> has been quiet for ' + daysAgo(c.last) + ' days</a>'); }
			});
			var html = '<section class="zc-card zc-todo' + (todo.length ? '' : ' ok') + '"><h3>' + (todo.length ? 'Needs your action' : 'All clear') + '</h3>' + (todo.length ? '<ul>' + todo.map(function (x) { return '<li>' + x + '</li>'; }).join('') + '</ul>' : '<p class="zc-muted">Nothing needs your attention right now.</p>') + '</section>';
			html += list.length ? list.map(menteeCard).join('') : '<div class="zc-card zc-empty"><h3>No mentees yet</h3><p>When a mentee is assigned to you, they appear here and you get an email.</p></div>';
			html += '<section class="zc-card zc-tips zc-good"><details' + (list.length ? '' : ' open') + '><summary>Mentor guide</summary><ol>' + GUIDE.map(function (g) { return '<li>' + esc(g) + '</li>'; }).join('') + '</ol></details>';
			html += '<details><summary>My availability and areas</summary><form id="zc-ms" novalidate><div class="zc-r2"><label>Mentees I can take<input name="capacity" type="number" min="0" max="20" value="' + esc(me.capacity || 0) + '"></label>' +
				'<label>My usual Google Meet link<input name="meet" type="url" value="' + esc(me.meet || '') + '" placeholder="https://meet.google.com/…"></label></div>' +
				'<p class="zc-q">Areas I mentor in</p><div class="zc-chips sm" data-chips="myareas">' + Object.keys(me.areas).map(function (k) { return '<label><input type="checkbox" value="' + k + '"' + ((me.myAreas || []).indexOf(k) > -1 ? ' checked' : '') + '><span>' + esc(String(me.areas[k].name).replace(/&amp;/g, '&')) + '</span></label>'; }).join('') + '</div>' +
				'<label class="zc-check"><input type="checkbox" name="paused"' + (me.paused ? ' checked' : '') + '> Pause new mentees for now</label><p class="zc-msg" role="status"></p><button class="zc-btn ghost" type="submit">Save</button></form></details></section>';
			$('#zc-ml').innerHTML = (me.manager ? '' : handy()) + html; bindHandy();
			$$('[data-jump]').forEach(function (a) { a.onclick = function (e) { e.preventDefault(); view = 'review'; history.replaceState(null, '', '#review'); render(); }; });
			$$('.zc-mm').forEach(bindMentee);
			var ms = $('#zc-ms');
			ms.onsubmit = function (e) {
				e.preventDefault();
				var b = $('button', ms);
				busy(b, true, 'Saving…');
				api('mentor', { body: { capacity: ms.elements.capacity.value, meet: ms.elements.meet.value.trim(), paused: ms.elements.paused.checked ? 1 : 0, areas: $$('[data-chips=myareas] input:checked', ms).map(function (i) { return i.value; }) } })
					.then(function (r) { me = r; busy(b, false, 'Save'); msg($('.zc-msg', ms), 'Saved.', true); })
					.catch(function (err) { busy(b, false, 'Save'); msg($('.zc-msg', ms), err.message); });
			};
		}).catch(function (err) { $('#zc-ml').innerHTML = '<div class="zc-card"><p class="zc-msg">' + esc(err.message) + '</p></div>'; });
	}

	function menteeCard(c) {
		var d = daysAgo(c.last), future = c.session && c.session > Date.now() / 1000 - 3600;
		return '<article class="zc-card zc-mm" id="mm' + c.id + '" data-id="' + c.id + '"><div class="zc-mrow"><div class="zc-av">' + esc(c.first.charAt(0)) + '</div><div><b>' + esc(c.name) + '</b>' + (c.minor ? ' <span class="zc-badge fix">Under 18</span>' : '') +
			'<small>' + esc(c.areaName ? c.areaName.replace(/&amp;/g, '&') : 'Profile not confirmed yet') + (c.place ? ' · ' + esc(c.place) : '') + '</small></div>' +
			'<a class="zc-btn sm wa" href="' + personWa(c.phone) + '" target="_blank" rel="noopener">WhatsApp</a></div>' +
			'<div class="zc-mmeta">' + stepDots(c.steps) + '<span class="zc-muted">' + (c.cert ? 'Certificate issued' : (!c.active ? 'Welcome link not opened' : (d === null ? '' : 'Active ' + (d === 0 ? 'today' : d + ' day' + (d === 1 ? '' : 's') + ' ago')))) + '</span></div>' +
			(c.growth || c.help ? '<details class="zc-sent"><summary>Their profile</summary>' + (c.growth ? '<p><b>Hopes to get:</b> ' + nl(c.growth) + '</p>' : '') + (c.help ? '<p><b>May find hard:</b> ' + nl(c.help) + '</p>' : '') + '</details>' : '') +
			'<p class="zc-sline">' + (future ? 'Next session <b>' + esc(when(c.session, true)) + '</b>' : '<span class="zc-muted">No session set yet</span>') + '</p>' +
			'<details class="zc-fold"' + (future ? '' : ' open') + '><summary>' + (future ? 'Change session or send a new link' : 'Set the next session') + '</summary>' +
			'<div class="zc-sessf"><div class="zc-r2"><label>Date and time <small>(your time)</small><input type="datetime-local" name="ts" value="' + esc(future ? localInput(c.session) : '') + '"></label>' +
			'<label>Meet link<input type="url" name="meet" value="' + esc(c.meet || me.meet || '') + '" placeholder="https://meet.google.com/…"></label></div>' +
			'<p class="zc-msg" role="status"></p><div class="zc-row"><button class="zc-btn ghost sm" data-a="resend">' + (c.active ? 'New login link' : 'Resend welcome link') + '</button>' +
			(d !== null && d > 14 && !c.cert ? '<button class="zc-btn ghost sm" data-a="nudge">Nudge</button>' : '') +
			'<button class="zc-btn sm" data-a="session">Save session &amp; tell mentee</button></div></div></details></article>';
	}

	function bindMentee(card) {
		var id = card.getAttribute('data-id'), m = $('.zc-msg', card);
		$$('[data-a]', card).forEach(function (b) {
			b.onclick = function () {
				var a = b.getAttribute('data-a'), label = b.textContent, p;
				if (a === 'nudge') {
					var first = $('b', card).textContent.split(' ')[0];
					window.open(personWa(card.querySelector('.wa').href.replace(/\D/g, '').slice(0, 15), 'Hello ' + first + ', I hope you are well. How is your Seedling to Canopy assignment going? Let me know if anything is holding you up.\n\nMy Canopy: ' + location.origin + location.pathname), '_blank');
					return;
				}
				if (a === 'session') {
					var v = $('[name=ts]', card).value;
					if (!v) { return msg(m, 'Choose the date and time.'); }
					p = api('session', { body: { uid: id, ts: Math.round(new Date(v).getTime() / 1000), meet: $('[name=meet]', card).value.trim() } });
				} else {
					p = api('resend', { body: { uid: id } });
				}
				busy(b, true, label); msg(m, '');
				waAfter(p).then(function () { busy(b, false, label); msg(m, a === 'session' ? 'Saved and emailed. WhatsApp has opened: press send.' : 'New link ready. WhatsApp has opened: press send.', true); })
					.catch(function (err) { busy(b, false, label); msg(m, err.message); });
			};
		});
	}

	/* ---------------- Mentor: review ---------------- */

	var showAll = false;
	function review() {
		shell('<section class="zc-head plain"><span class="zc-eyebrow">Mentor</span><h1>Work to <em>review</em></h1><p>Approve each step, or ask for changes with clear, kind feedback.</p>' +
			'<div class="zc-seg sm"><button data-s="0" class="' + (!showAll ? 'on' : '') + '">Waiting</button><button data-s="1" class="' + (showAll ? 'on' : '') + '">All recent</button></div></section><div id="zc-rl"><div class="zc-boot"><span class="zc-spin"></span></div></div>', { wide: true });
		$$('[data-s]').forEach(function (b) { b.onclick = function () { showAll = b.getAttribute('data-s') === '1'; review(); }; });
		api('review' + (showAll ? '?show=all' : '')).then(function (list) {
			var el = $('#zc-rl');
			if (!list.length) { el.innerHTML = '<div class="zc-card zc-empty"><h3>All caught up</h3><p>No work is waiting for review.</p></div>'; return; }
			el.innerHTML = list.map(function (w) {
				var a = me.areas[w.area] || { name: '', color: '#2E9A4D', steps: {} }, s = (a.steps || {})[w.step] || {};
				return '<article class="zc-card zc-rv" style="--c:' + esc(a.color) + '" data-id="' + w.id + '"><div class="zc-step-h"><span class="zc-stage">' + esc(a.name) + ' · ' + esc(me.stages[w.step] ? me.stages[w.step].name : '') + '</span><span class="zc-badge ' + ({ approved: 'done', changes: 'fix', submitted: 'wait' }[w.status] || '') + '">' + esc({ approved: 'Approved', changes: 'Changes requested', submitted: 'Waiting' }[w.status] || w.status) + '</span></div>' +
					'<h3>' + esc(w.mentee) + '</h3><p class="zc-muted">' + esc(w.cohort) + ' · <a href="' + personWa(w.phone) + '" target="_blank" rel="noopener">WhatsApp</a> · sent ' + new Date(w.date * 1000).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' }) + '</p>' +
					'<div class="zc-deliver"><small>Task: ' + esc(s.title || '') + '</small>' + esc(s.deliver || '') + '</div>' +
					(w.text ? '<p>' + nl(w.text) + '</p>' : '') + (w.link ? '<p><a href="' + esc(w.link) + '" target="_blank" rel="noopener">' + esc(w.link) + '</a></p>' : '') +
					(w.photos.length ? '<div class="zc-ph">' + w.photos.map(function (p) { return '<a href="' + esc(p) + '" target="_blank" rel="noopener"><img src="' + esc(p) + '" alt="" loading="lazy"></a>'; }).join('') + '</div>' : '') +
					'<label>Feedback<textarea rows="3" class="zc-fbt" placeholder="What went well, and one thing to improve">' + esc(w.feedback) + '</textarea></label><p class="zc-msg" role="status"></p>' +
					'<div class="zc-row"><button class="zc-btn ghost" data-r="changes">Ask for changes</button><button class="zc-btn" data-r="approved">Approve</button></div></article>';
			}).join('');
			$$('.zc-rv').forEach(function (card) {
				$$('[data-r]', card).forEach(function (b) {
					b.onclick = function () {
						var m = $('.zc-msg', card), label = b.textContent, fb = $('.zc-fbt', card).value.trim();
						if (b.getAttribute('data-r') === 'changes' && fb.length < 5) { return msg(m, 'Tell the mentee what to change.'); }
						busy(b, true, label);
						api('review/' + card.getAttribute('data-id'), { body: { status: b.getAttribute('data-r'), feedback: fb } })
							.then(function (w) {
								me.pending = Math.max(0, (me.pending || 0) - 1);
								card.classList.add('reviewed'); busy(b, false, label);
								msg(m, (w.status === 'approved' ? 'Approved. The next step is now open for them.' : 'Sent back with your feedback.') + ' They have been emailed.', true);
								if (w.wa) { var a = document.createElement('a'); a.href = w.wa; a.target = '_blank'; a.rel = 'noopener'; a.className = 'zc-btn sm wa'; a.textContent = 'Tell them on WhatsApp'; m.after(a); }
							})
							.catch(function (err) { busy(b, false, label); msg(m, err.message); });
					};
				});
			});
		}).catch(function (err) { $('#zc-rl').innerHTML = '<div class="zc-card"><p class="zc-msg">' + esc(err.message) + '</p></div>'; });
	}

	/* ---------------- Programme manager ---------------- */

	var appShow = 'new', peopleShow = 'mentees', jumpTo = '', seq = 0;
	function go(v, anchor) { view = v; jumpTo = anchor || ''; history.replaceState(null, '', '#' + v); render(); }
	function loading(id) { return '<div id="' + id + '"><div class="zc-boot"><span class="zc-spin"></span></div></div>'; }
	function failed(id, err) { var el = $('#' + id); if (el) { el.innerHTML = '<div class="zc-card"><p class="zc-msg">' + esc(err.message) + '</p></div>'; } }
	function head(eyebrow, title, sub, extra) { return '<section class="zc-head plain"><span class="zc-eyebrow">' + eyebrow + '</span><h1>' + title + '</h1>' + (sub ? '<p>' + sub + '</p>' : '') + (extra || '') + '</section>'; }
	function jump() {
		if (!jumpTo) { return; }
		var el = document.getElementById(jumpTo); jumpTo = '';
		if (el) { setTimeout(function () { el.scrollIntoView({ behavior: 'smooth', block: 'start' }); el.classList.add('zc-hl'); }, 80); }
	}
	function shortDate(ts) { return ts ? new Date(ts * 1000).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' }) : ''; }

	/* Run a management action from a button inside a card. */
	function act(b, data, opts) {
		opts = opts || {};
		var card = b.closest('[data-card]'), m = card ? $('.zc-msg', card) : null, label = b.textContent;
		if (opts.confirm && !window.confirm(opts.confirm)) { return; }
		busy(b, true, label); msg(m, '');
		var p = api('manage', { body: data });
		(opts.wa ? waAfter(p) : p).then(function (r) {
			busy(b, false, label);
			msg(m, r.message || 'Done.', true);
			if (r.wa) { var a = document.createElement('a'); a.href = r.wa; a.target = '_blank'; a.rel = 'noopener'; a.className = 'zc-fine'; a.textContent = 'Open WhatsApp again'; if (m) { m.appendChild(document.createTextNode(' ')); m.appendChild(a); } }
			if (r.reload) { setTimeout(function () { jumpTo = card ? card.id : ''; render(); toast(r.message || 'Done.'); }, r.wa ? 1800 : 300); }
		}).catch(function (err) { busy(b, false, label); msg(m, err.message); });
	}
	function vals(card) {
		var d = {};
		$$('[data-chips=areas]', card).forEach(function (c) { d.areas = $$('input:checked', c).map(function (i) { return i.value; }).join(','); });
		$$('[data-f]', card).forEach(function (x) {
			var k = x.getAttribute('data-f');
			d[k] = x.type === 'checkbox' ? (x.checked ? 1 : '') : (x.type === 'datetime-local' ? (x.value ? Math.round(new Date(x.value).getTime() / 1000) : 0) : x.value.trim());
		});
		return d;
	}
	function bindActs(scope) {
		$$('[data-op]', scope).forEach(function (b) {
			b.onclick = function (e) {
				e.preventDefault();
				var card = b.closest('[data-card]'), d = vals(card);
				d.op = b.getAttribute('data-op'); d.id = b.getAttribute('data-id') || card.getAttribute('data-id') || '';
				act(b, d, { wa: b.hasAttribute('data-wa'), confirm: b.getAttribute('data-confirm') });
			};
		});
		$$('[data-gate]', scope).forEach(function (c) { c.onchange = function () { var a = $('[data-op=accept]', c.closest('[data-card]')); if (a) { a.disabled = !c.checked; } }; });
	}
	function mentorSelect(M, selected, attrs, area) {
		var list = M.mentors.slice().sort(function (a, b) { return (area && b.areas.indexOf(area) > -1 ? 1 : 0) - (area && a.areas.indexOf(area) > -1 ? 1 : 0); });
		return '<select data-f="mentor"' + (attrs || '') + '>' + list.map(function (x) {
			var full = !x.lead && (x.paused || (x.cap && x.load >= x.cap)), match = area && x.areas.indexOf(area) > -1;
			return '<option value="' + x.id + '"' + (x.id === selected ? ' selected' : '') + (full && x.id !== selected ? ' disabled' : '') + '>' + (match ? '★ ' : '') + esc(x.name) + ' (' + x.load + (x.cap && !x.lead ? '/' + x.cap : '') + (x.paused ? ', paused' : '') + ')</option>';
		}).join('') + '</select>' + (area ? '<small class="zc-fine" style="text-align:left;display:block">★ mentors in ' + esc(M.areaNames[area] || '') + '</small>' : '');
	}
	function leadId(M) { var l = M.mentors.filter(function (x) { return x.lead; })[0]; return l ? l.id : 0; }

	function manage() {
		shell(head('Programme', 'Seedling to <em>Canopy</em>', 'Applications, mentees and mentors in one place.') + loading('zc-mg'), { wide: true });
		var my = ++seq;
		api('manage').then(function (M) {
			if (my !== seq) { return; }
			var newApps = M.apps.filter(function (a) { return a.status === 'new' && !a.dup; });
			var certs = M.mentees.filter(function (c) { return c.cert; }).length;
			var html = '<div class="zc-stats">' + [[newApps.length, 'New applications', 'manage', 'apps'], [M.mentees.length, 'Mentees', 'people', ''], [M.mentors.length, 'Mentors', 'people', 'mentors'], [certs, 'Certificates', 'report', '']].map(function (s) {
				return '<button class="zc-stat" data-to="' + s[2] + '" data-anchor="' + s[3] + '"><b>' + s[0] + '</b>' + s[1] + '</button>';
			}).join('') + '</div>';
			html += '<section class="zc-card zc-todo' + (M.todo.length ? '' : ' ok') + '"><h3>' + (M.todo.length ? 'Needs action' : 'All clear') + '</h3>' + (M.todo.length ? '<ul>' + M.todo.map(function (t) {
				var to = /^#app-/.test(t.a) ? ['manage', 'app' + t.a.slice(5)] : (/^#m-/.test(t.a) ? ['people', 'pm' + t.a.slice(3)] : ['review', '']);
				return '<li><a href="#" data-to="' + to[0] + '" data-anchor="' + to[1] + '">' + esc(t.t) + '</a></li>';
			}).join('') + '</ul>' : '<p class="zc-muted">Nothing needs your attention right now.</p>') + '</section>';
			var rows = M.apps.filter(function (a) { return appShow === 'all' || (a.status === 'new' && !a.dup); });
			html += '<h2 class="zc-h2" id="apps">Applications</h2><div class="zc-seg sm"><button data-show="new" class="' + (appShow === 'new' ? 'on' : '') + '">New (' + newApps.length + ')</button><button data-show="all" class="' + (appShow === 'all' ? 'on' : '') + '">All (' + M.apps.length + ')</button></div>';
			html += rows.length ? rows.map(function (a) { return appCard(M, a); }).join('') : '<div class="zc-card zc-empty"><h3>' + (appShow === 'new' ? 'No new applications' : 'No applications yet') + '</h3><p>New applications from the website appear here, and you get an email.</p></div>';
			$('#zc-mg').innerHTML = html;
			$$('[data-show]').forEach(function (b) { b.onclick = function () { appShow = b.getAttribute('data-show'); manage(); }; });
			$$('[data-to]').forEach(function (b) { b.onclick = function (e) { e.preventDefault(); var v = b.getAttribute('data-to'), an = b.getAttribute('data-anchor'); if (v === 'manage' && an && an !== 'apps') { appShow = 'all'; } if (an === 'mentors') { peopleShow = 'mentors'; } else if (v === 'people') { peopleShow = 'mentees'; } if (v === 'manage') { jumpTo = an; manage(); } else { go(v, an); } }; });
			bindActs($('#zc-mg'));
			jump();
		}).catch(function (err) { failed('zc-mg', err); });
	}

	function appCard(M, a) {
		var f = a.f || {}, done = a.status !== 'new' || a.dup, act2 = '';
		if (a.status === 'accepted') {
			act2 = '<span class="zc-badge done">Accepted</span>';
		} else if (a.status === 'notnow') {
			act2 = '<span class="zc-badge">Not now</span><button class="zc-btn ghost sm" data-op="reopen">Undo</button><button class="zc-btn ghost sm danger" data-op="delete_app" data-confirm="Delete this application permanently?">Delete</button>';
		} else if (a.dup) {
			act2 = '<span class="zc-muted">Same number as a newer application.</span><button class="zc-btn ghost sm" data-op="notnow_quiet">Archive</button>';
		} else {
			act2 = (a.type === 'mentee' ? '<label class="zc-full">Mentor' + mentorSelect(M, leadId(M), '', a.akey) + '</label>' : '') +
				(a.minor ? '<label class="zc-check zc-full"><input type="checkbox" data-f="consent" data-gate="1"> Guardian consent confirmed' + (a.guardian ? ' (' + esc(a.guardian) + ')' : '') + '</label>' : '') +
				'<button class="zc-btn ghost sm" data-op="notnow" data-wa>Not now</button><button class="zc-btn sm" data-op="accept" data-wa' + (a.minor ? ' disabled' : '') + '>Accept &amp; send</button>';
		}
		return '<article class="zc-card zc-app' + (done ? ' dim' : '') + '" id="app' + a.id + '" data-card data-id="' + a.id + '">' +
			'<div class="zc-pills"><span class="zc-badge ' + (a.type === 'mentor' ? 'wait' : 'done') + '">' + (a.type === 'mentor' ? 'Mentor' : 'Mentee') + '</span>' + (a.minor ? '<span class="zc-badge fix">Under 18</span>' : '') + (a.dup ? '<span class="zc-badge">Duplicate</span>' : '') + '<span class="zc-muted">' + esc(shortDate(a.date)) + '</span></div>' +
			'<h3>' + esc(a.name) + '</h3><p class="zc-muted">' + esc(a.place) + (a.phone ? (a.place ? ' · ' : '') + '<a href="' + personWa(a.phone) + '" target="_blank" rel="noopener">+' + esc(a.phone) + '</a>' : '') + '</p>' +
			(a.area || a.bg ? '<p>' + (a.area ? '<b>' + esc(a.area) + '</b>' : '') + (a.bg ? (a.area ? '<br>' : '') + '<span class="zc-muted">' + esc(a.bg) + '</span>' : '') + '</p>' : '') +
			'<details class="zc-sent"><summary>All answers</summary><dl class="zc-dl">' + Object.keys(f).map(function (k) { return '<dt>' + esc(k) + '</dt><dd>' + nl(f[k]) + '</dd>'; }).join('') + '</dl></details>' +
			'<p class="zc-msg" role="status"></p><div class="zc-row zc-acts">' + act2 + '</div></article>';
	}

	function people() {
		shell(head('Programme', 'Mentees and <em>mentors</em>', 'Assign mentors, set sessions and manage access.', '<div class="zc-seg sm"><button data-ps="mentees" class="' + (peopleShow === 'mentees' ? 'on' : '') + '">Mentees</button><button data-ps="mentors" class="' + (peopleShow === 'mentors' ? 'on' : '') + '">Mentors</button></div>') + loading('zc-pp'), { wide: true });
		$$('[data-ps]').forEach(function (b) { b.onclick = function () { peopleShow = b.getAttribute('data-ps'); people(); }; });
		var my = ++seq;
		api('manage').then(function (M) {
			if (my !== seq) { return; }
			var html = '';
			if (peopleShow === 'mentees') {
				html = M.mentees.length ? M.mentees.map(function (c) { return pmCard(M, c); }).join('') + '<p class="zc-fine">Session times are in your own time zone; mentees see them in theirs.</p>' : '<div class="zc-card zc-empty"><h3>No mentees yet</h3><p>Accept an application on the Dashboard to add one.</p></div>';
			} else {
				html = '<div id="mentors"></div>' + M.mentors.map(function (x) { return prCard(x, M); }).join('') +
					'<section class="zc-card" data-card id="addmgr"><h3>Add a programme manager</h3><p class="zc-muted">Managers can do everything on these screens, without a website login. They also mentor.</p>' +
					'<div class="zc-r2"><label>Full name<input data-f="name" autocomplete="off"></label><label>WhatsApp number<input data-f="phone" type="tel" placeholder="+254 7…"></label></div>' +
					'<label>Email <small>(optional)</small><input data-f="email" type="email"></label>' +
					'<label class="zc-check"><input type="checkbox" data-f="lead"> Make them the lead mentor</label>' +
					'<p class="zc-msg" role="status"></p><button class="zc-btn" data-op="add_manager" data-wa>Add and send their link</button></section>';
			}
			$('#zc-pp').innerHTML = html;
			bindActs($('#zc-pp'));
			$$('[data-auto]').forEach(function (s) { s.onchange = function () { $('[data-op=assign]', s.closest('[data-card]')).click(); }; });
			jump();
		}).catch(function (err) { failed('zc-pp', err); });
	}

	function pmCard(M, c) {
		var d = daysAgo(c.last), future = c.session && c.session > Date.now() / 1000 - 3600;
		return '<article class="zc-card zc-mm" id="pm' + c.id + '" data-card data-id="' + c.id + '"><div class="zc-mrow"><div class="zc-av">' + esc(c.first.charAt(0)) + '</div><div><b>' + esc(c.name) + '</b>' + (c.minor ? ' <span class="zc-badge fix">Under 18</span>' : '') + (c.partner ? ' <span class="zc-badge done">Ground partner</span>' : '') +
			'<small>' + esc(c.areaName || 'Profile not confirmed yet') + (c.place ? ' · ' + esc(c.place) : '') + ' · +' + esc(c.phone) + '</small></div>' +
			'<a class="zc-btn sm wa" href="' + personWa(c.phone) + '" target="_blank" rel="noopener">WhatsApp</a></div>' +
			'<div class="zc-mmeta">' + stepDots(c.steps) + '<span class="zc-muted">' + (c.cert ? 'Certificate issued' : (!c.active ? 'Welcome link not opened' : (d === null ? '' : 'Active ' + (d === 0 ? 'today' : d + ' day' + (d === 1 ? '' : 's') + ' ago')))) + (c.events ? ' · ' + c.events + ' event' + (c.events === 1 ? '' : 's') + ' attended' : '') + '</span></div>' +
			'<label>Mentor' + mentorSelect(M, c.mentor, ' data-auto') + '</label><button data-op="assign" hidden></button>' +
			'<p class="zc-sline">' + (future ? 'Next session <b>' + esc(when(c.session, true)) + '</b>' : '<span class="zc-muted">No session set yet</span>') + '</p>' +
			'<details class="zc-fold"><summary>' + (future ? 'Change session, links and access' : 'Set a session, links and access') + '</summary>' +
			'<div class="zc-sessf"><div class="zc-r2"><label>Date and time <small>(your time)</small><input type="datetime-local" data-f="ts" value="' + esc(future ? localInput(c.session) : '') + '"></label>' +
			'<label>Meet link<input type="url" data-f="meet" value="' + esc(c.meet || c.defMeet || '') + '" placeholder="https://meet.google.com/…"></label></div></div>' +
			'<div class="zc-row zc-acts"><button class="zc-btn sm" data-op="session" data-wa>Save session &amp; tell mentee</button>' +
			'<button class="zc-btn ghost sm" data-op="resend" data-wa>' + (c.active ? 'New login link' : 'Resend welcome link') + '</button>' +
			(d !== null && d > 14 && !c.cert ? '<button class="zc-btn ghost sm" data-op="nudge" data-wa>Nudge</button>' : '') +
			(c.cert && !c.partner ? '<button class="zc-btn ghost sm" data-op="partner">Make ground partner</button>' : '') +
			'<button class="zc-btn ghost sm danger" data-op="delete" data-confirm="Permanently delete ' + esc(c.name) + ' and all their work? This cannot be undone.">Delete</button></div></details><p class="zc-msg" role="status"></p></article>';
	}

	function prCard(x, M) {
		var acts = '';
		if (x.lead) {
			acts = '<span class="zc-muted">Mentees without another mentor are theirs. Change the lead mentor in Settings.</span>';
		} else {
			acts = '<button class="zc-btn ghost sm" data-op="capacity">Save capacity</button><button class="zc-btn ghost sm" data-op="pause">' + (x.paused ? 'Resume' : 'Pause') + '</button>';
		}
		acts += '<button class="zc-btn ghost sm" data-op="mentor_areas">Save areas</button>';
		if (!x.admin) {
			acts += '<button class="zc-btn ghost sm" data-op="mresend" data-wa>' + (x.active ? 'New login link' : 'Resend welcome link') + '</button>';
			if (!x.self) { acts += '<button class="zc-btn ghost sm" data-op="toggle_manager">' + (x.manager ? 'Remove manager access' : 'Make manager') + '</button>'; }
			if (!x.lead && !x.self) { acts += '<button class="zc-btn ghost sm danger" data-op="deactivate" data-confirm="Deactivate ' + esc(x.name) + '? Their mentees move to the lead mentor and their review history is kept.">Deactivate</button>'; }
		}
		return '<article class="zc-card zc-mm" id="pr' + x.id + '" data-card data-id="' + x.id + '"><div class="zc-mrow"><div class="zc-av">' + esc(x.name.charAt(0)) + '</div><div><b>' + esc(x.name) + '</b>' +
			(x.lead ? ' <span class="zc-badge done">Lead mentor</span>' : '') + (x.manager ? ' <span class="zc-badge wait">Manager</span>' : '') + (x.paused ? ' <span class="zc-badge">Paused</span>' : (!x.active ? ' <span class="zc-badge open">Link not opened</span>' : '')) +
			'<small>' + esc(x.org || '') + (x.phone ? (x.org ? ' · ' : '') + '+' + esc(x.phone) : '') + '</small></div>' + (x.phone ? '<a class="zc-btn sm wa" href="' + personWa(x.phone) + '" target="_blank" rel="noopener">WhatsApp</a>' : '') + '</div>' +
			'<div class="zc-chips sm" data-chips="areas">' + Object.keys(M.areaNames).map(function (k) { return '<label><input type="checkbox" value="' + k + '"' + (x.areas.indexOf(k) > -1 ? ' checked' : '') + '><span>' + esc(M.areaNames[k]) + '</span></label>'; }).join('') + '</div>' +
			'<p class="zc-mmeta"><span><b>' + x.load + '</b> mentee' + (x.load === 1 ? '' : 's') + '</span>' + (x.lead ? '' : '<label class="zc-inl">Can take <input type="number" min="0" max="20" data-f="capacity" value="' + x.cap + '"></label>') + '</p>' +
			'<p class="zc-msg" role="status"></p><div class="zc-row zc-acts">' + acts + '</div></article>';
	}

	function report() {
		shell(head('Programme', 'Programme <em>report</em>', 'Live figures for sponsors and partners, as of ' + new Date().toLocaleDateString('en-GB', { day: 'numeric', month: 'long', year: 'numeric' }) + '.') + loading('zc-rp'), { wide: true });
		var my = ++seq;
		api('manage/report').then(function (R) {
			if (my !== seq) { return; }
			var keys = Object.keys(R.funnel), max = Math.max.apply(null, keys.map(function (k) { return R.funnel[k]; }).concat([1]));
			var html = '<section class="zc-card"><div class="zc-step-h"><h3>Mentee progress</h3><span class="zc-row zc-noprint"><button class="zc-btn ghost sm" id="zc-print">Print or save as PDF</button><button class="zc-btn sm" id="zc-csv">Download CSV</button></span></div>' +
				keys.map(function (k) { var v = R.funnel[k]; return '<div class="zc-bar"><span>' + esc(k) + '</span><div><i style="width:' + Math.max(1, Math.round(v / max * 100)) + '%"></i><b>' + v + '</b></div></div>'; }).join('') + '</section>';
			html += '<div class="zc-grid2">' + Object.keys(R.by).map(function (dim) {
				var vals = R.by[dim], ks = Object.keys(vals);
				return '<section class="zc-card"><h3>By ' + esc(dim.toLowerCase()) + '</h3>' + (ks.length ? '<table class="zc-tbl"><thead><tr><th>' + esc(dim) + '</th><th>Mentees</th><th>Certified</th></tr></thead><tbody>' + ks.map(function (k) { return '<tr><td>' + esc(k) + '</td><td>' + vals[k][0] + '</td><td>' + vals[k][1] + '</td></tr>'; }).join('') + '</tbody></table>' : '<p class="zc-muted">No mentees yet.</p>') + '</section>';
			}).join('') + '</div>';
				html += '<section class="zc-card"><h3>Events</h3>' + (R.events && R.events.length ? '<table class="zc-tbl"><thead><tr><th>Event</th><th>Date</th><th>Registered</th><th>Attended</th></tr></thead><tbody>' + R.events.map(function (e) { return '<tr><td>' + esc(e.title) + '<br><small class="zc-muted">' + esc(e.kind + ' · ' + e.format) + '</small></td><td>' + esc(e.when) + '</td><td>' + e.registered + '</td><td>' + e.attended + '</td></tr>'; }).join('') + '</tbody></table>' : '<p class="zc-muted">Attendance appears here once events have taken place and been marked.</p>') + '</section>';
				html += '<p class="zc-fine">Baseline and end-of-programme answers (confidence, income activity, community project) and events attended per mentee are in the CSV.</p>';
			$('#zc-rp').innerHTML = html;
			$('#zc-print').onclick = function () { window.print(); };
			$('#zc-csv').onclick = function () {
				var q = function (v) { v = String(v == null ? '' : v); return /[",\n]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; };
				var csv = [R.head].concat(R.rows).map(function (r) { return r.map(q).join(','); }).join('\r\n');
				var a = document.createElement('a');
				a.href = URL.createObjectURL(new Blob(['﻿' + csv], { type: 'text/csv;charset=utf-8' }));
				a.download = 'seedling-to-canopy-' + new Date().toISOString().slice(0, 10) + '.csv';
				document.body.appendChild(a); a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
			};
		}).catch(function (err) { failed('zc-rp', err); });
	}

	function settings() {
		shell(head('Programme', 'Programme <em>settings</em>', 'Who gets alerts, who signs, and your cohorts.') + loading('zc-st'), { wide: true });
		var my = ++seq;
		api('manage/settings').then(function (S) {
			if (my !== seq) { return; }
			var s = S.s;
			var field = function (k, label, type, hint) { return '<label>' + label + (hint ? ' <small>(' + hint + ')</small>' : '') + '<input data-f="' + k + '" type="' + (type || 'text') + '" value="' + esc(s[k]) + '"></label>'; };
			var html = '<section class="zc-card" data-card id="set"><h3>General</h3>' +
				'<label>Lead mentor <small>(mentees without another mentor are theirs)</small><select data-f="lead">' + S.leads.map(function (l) { return '<option value="' + l.id + '"' + (l.id === +s.lead ? ' selected' : '') + '>' + esc(l.name) + '</option>'; }).join('') + '</select></label>' +
				'<div class="zc-r2">' + field('notify', 'Send alerts to', 'email') + field('whatsapp', 'WhatsApp help number', 'tel') + '</div>' +
				'<div class="zc-r2">' + field('sender', 'Messages signed by') + field('from', 'Emails sent from', 'email', 'replies come here') + '</div>' +
				'<div class="zc-r2">' + field('signer', 'Certificate signed by') + field('role', 'Signer’s title') + '</div>' +
				'<p class="zc-msg" role="status"></p><button class="zc-btn" data-op="save_settings">Save settings</button></section>';
			html += '<h2 class="zc-h2">Cohorts</h2><p class="zc-muted">New mentees join the newest cohort. Cohort codes are only for group sign-ups at ' + esc(S.joinUrl.replace(/^https?:\/\//, '')) + '; accepted applicants get a personal link.</p>' +
				S.cohorts.map(function (c) { return cohortCard(c); }).join('') + cohortCard(null);
			html += '<h2 class="zc-h2">Email</h2><section class="zc-card" data-card><p class="zc-muted">Alerts go to ' + esc(s.notify) + '.</p><p class="zc-msg" role="status"></p><button class="zc-btn ghost sm" data-op="testmail">Send a test email</button>' +
				(S.log.length ? '<table class="zc-tbl" style="margin-top:14px"><thead><tr><th>When</th><th>To</th><th>Subject</th><th></th></tr></thead><tbody>' + S.log.map(function (l) { return '<tr><td>' + esc(l.when) + '</td><td>' + esc(l.to) + '</td><td>' + esc(l.subject) + '</td><td>' + (l.ok ? '<span class="zc-badge done">Sent</span>' : '<span class="zc-badge fix" title="' + esc(l.err) + '">Failed</span>') + '</td></tr>'; }).join('') + '</tbody></table>' : '<p class="zc-muted">No emails sent yet.</p>') + '</section>';
			$('#zc-st').innerHTML = html;
			bindActs($('#zc-st'));
			jump();
		}).catch(function (err) { failed('zc-st', err); });
	}

	function cohortCard(c) {
		return '<section class="zc-card" data-card id="' + (c ? 'co' + c.id : 'conew') + '" data-id="' + (c ? c.id : '') + '"><div class="zc-step-h"><h3>' + (c ? esc(c.title) : 'Add a cohort') + '</h3>' + (c ? '<span class="zc-muted">' + c.count + ' mentee' + (c.count === 1 ? '' : 's') + (c.newest ? ' · newest' : '') + '</span>' : '') + '</div>' +
			'<label>Name<input data-f="title" value="' + esc(c ? c.title : '') + '" placeholder="e.g. 2027 Intake 1"></label>' +
			'<div class="zc-r2"><label>Cohort code<input data-f="code" value="' + esc(c ? c.code : '') + '" placeholder="Created for you" style="text-transform:uppercase"></label><label>Start date<input type="date" data-f="start" value="' + esc(c ? c.start : '') + '"></label></div>' +
			'<p class="zc-msg" role="status"></p><button class="zc-btn ' + (c ? 'ghost ' : '') + 'sm" data-op="save_cohort">' + (c ? 'Save' : 'Add cohort') + '</button></section>';
	}

	/* ---------------- Events (members) ---------------- */

	function dateTile(ts) {
		var d = new Date(ts * 1000);
		return '<time class="zc-dtile" datetime="' + d.toISOString() + '"><b>' + d.getDate() + '</b>' + d.toLocaleDateString('en-GB', { month: 'short' }) + '</time>';
	}
	function localWhen(e) {
		if (!e.start) { return ''; }
		var o = { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' };
		var s = new Date(e.start * 1000).toLocaleString('en-GB', o);
		if (e.end) { s += '–' + new Date(e.end * 1000).toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' }); }
		return s;
	}
	function whereText(e) { return e.format === 'online' ? 'Online' : (e.format === 'hybrid' ? e.place + ' and online' : e.place); }
	function sameZone(e) { try { return Intl.DateTimeFormat().resolvedOptions().timeZone === e.tz; } catch (x) { return false; } }

	function eventRow(e, past) {
		var act = '';
		if (past) {
			act = e.attended ? '<span class="zc-badge done">You attended</span>' : (e.going ? '<span class="zc-badge">Registered</span>' : '');
		} else if (e.status === 'cancelled') {
			act = '<span class="zc-badge fix">Cancelled</span>';
		} else if (e.going) {
			act = (e.link ? '<a class="zc-btn sm" href="' + esc(e.link) + '" target="_blank" rel="noopener">Join link</a>' : '') + '<button class="zc-btn ghost sm" data-rsvp="0">Cancel my place</button>';
		} else if (e.full) {
			act = '<span class="zc-badge">Fully booked</span>';
		} else {
			act = '<button class="zc-btn sm" data-rsvp="1">I’ll be there</button>';
		}
		return '<article class="zc-ev' + (past ? ' past' : '') + '" data-ev="' + e.id + '">' + dateTile(e.start) + '<div class="zc-evb"><span class="zc-stage">' + esc(e.kindName) + '</span><h3>' + esc(e.title) + '</h3>' +
			'<p class="zc-muted">' + esc(localWhen(e)) + (sameZone(e) ? '' : ' <small>(your time)</small>') + ' · ' + esc(whereText(e)) + '</p>' +
			(!past && e.summary ? '<p class="zc-evs">' + esc(e.summary) + '</p>' : '') +
			(!past && e.going ? '<p class="zc-fine zc-l">' + (e.format === 'in_person' ? 'Your place is saved. See you there.' : (e.link ? 'Your place is saved. Use the join link at the time of the event.' : 'Your place is saved. We will send the join link on WhatsApp.')) + '</p>' : '') +
			'<p class="zc-msg" role="status"></p></div><div class="zc-evc">' + act + '</div></article>';
	}

	function events() {
		shell(head(me.mentee ? 'Seedling to Canopy' : 'Mentor', 'Programme <em>events</em>', 'Webinars, clinics and field days for the cohort. Times show in your own time zone.') + loading('zc-evl'), { partners: true });
		var my = ++seq;
		api('events').then(function (E) {
			if (my !== seq) { return; }
			var html = '<section class="zc-card zc-evlist"><h3>Coming up</h3>' + (E.upcoming.length ? E.upcoming.map(function (e) { return eventRow(e, false); }).join('') : '<p class="zc-muted">No events are scheduled yet. New dates appear here and are shared on WhatsApp.</p>') + '</section>';
			if (E.past.length) {
				html += '<details class="zc-card zc-evlist zc-past"><summary><h3>Earlier events</h3><span class="zc-muted">' + (me.mentee ? E.attended + ' attended' : E.past.length + ' events') + '</span></summary>' + E.past.map(function (e) { return eventRow(e, true); }).join('') + '</details>';
			}
			$('#zc-evl').innerHTML = html;
			bindRsvp($('#zc-evl'), function () { events(); });
		}).catch(function (err) { failed('zc-evl', err); });
	}

	function bindRsvp(scope, after) {
		$$('[data-rsvp]', scope).forEach(function (b) {
			b.onclick = function () {
				var row = b.closest('[data-ev]'), label = b.textContent, going = b.getAttribute('data-rsvp') === '1';
				busy(b, true, label);
				api('events/' + row.getAttribute('data-ev') + '/rsvp', { body: { going: going ? 1 : 0 } })
					.then(function () { toast(going ? 'Your place is saved.' : 'Your place has been cancelled.'); after(); })
					.catch(function (err) { busy(b, false, label); msg($('.zc-msg', row), err.message); });
			};
		});
	}

	/* The next event on the mentee's home page: one quiet line. */
	function nextEventCard() {
		return '<div id="zc-nextev"></div>';
	}
	function fillNextEvent() {
		var el = $('#zc-nextev');
		if (!el) { return; }
		api('events').then(function (E) {
			var e = E.upcoming.filter(function (x) { return x.status !== 'cancelled'; })[0];
			if (!e || !$('#zc-nextev')) { return; }
			el.outerHTML = '<section class="zc-card zc-next" data-ev="' + e.id + '">' + dateTile(e.start) + '<div><small>Next event</small><b>' + esc(e.title) + '</b><span class="zc-muted">' + esc(localWhen(e)) + ' · ' + esc(whereText(e)) + '</span></div>' +
				(e.going ? '<span class="zc-badge done">You’re going</span>' : '') + '<button class="zc-btn ghost sm" data-go2="events">' + (e.going ? 'Details' : 'See events') + '</button></section>';
			var b = $('[data-go2]'); if (b) { b.onclick = function () { go('events'); }; }
		}).catch(function () {});
	}

	/* ---------------- Events (manager) ---------------- */

	var evShow = 'upcoming', evEdit = 0, EV = null;
	function manageEvents() {
		shell(head('Programme', 'Programme <em>events</em>', 'Plan webinars, clinics and field days, take registrations and record who attended.', '<div class="zc-row zc-headacts"><div class="zc-seg sm"><button data-es="upcoming" class="' + (evShow === 'upcoming' ? 'on' : '') + '">Upcoming</button><button data-es="past" class="' + (evShow === 'past' ? 'on' : '') + '">Past</button><button data-es="drafts" class="' + (evShow === 'drafts' ? 'on' : '') + '">Drafts</button></div><button class="zc-btn sm" id="zc-evnew">New event</button></div>') + loading('zc-me'), { wide: true });
		$$('[data-es]').forEach(function (b) { b.onclick = function () { evShow = b.getAttribute('data-es'); evEdit = 0; manageEvents(); }; });
		$('#zc-evnew').onclick = function () { evEdit = -1; paintEvents(); var f = $('#evform'); if (f) { f.scrollIntoView({ behavior: 'smooth', block: 'start' }); $('[data-f=title]', f).focus(); } };
		var my = ++seq;
		api('manage/events').then(function (R) { if (my !== seq) { return; } EV = R; paintEvents(); jump(); }).catch(function (err) { failed('zc-me', err); });
	}

	function paintEvents() {
		var R = EV, list = R[evShow] || [], html = '';
		var editing = evEdit === -1 ? null : list.filter(function (e) { return e.id === evEdit; })[0];
		if (evEdit === -1 || editing) { html += eventForm(editing || null); list = list.filter(function (e) { return e.id !== evEdit; }); }
		html += list.length ? '<section class="zc-card zc-evlist">' + list.map(manageRow).join('') + '</section>' :
			(evEdit ? '' : '<div class="zc-card zc-empty"><h3>' + { upcoming: 'No upcoming events', past: 'No past events yet', drafts: 'No drafts' }[evShow] + '</h3><p>' + (evShow === 'upcoming' ? 'Add the next webinar, grants clinic or field day with <b>New event</b>.' : (evShow === 'drafts' ? 'Events saved as drafts are kept here, out of members’ sight.' : 'Events appear here once their date has passed.')) + '</p></div>');
		$('#zc-me').innerHTML = html + '<p class="zc-fine">Public events also appear on the mentorship page through the <code>[canopy_events]</code> shortcode.</p>';
		$$('[data-edit]').forEach(function (b) { b.onclick = function () { evEdit = +b.getAttribute('data-edit'); paintEvents(); var f = $('#evform'); if (f) { f.scrollIntoView({ block: 'start' }); } }; });
		$$('[data-roster]').forEach(function (b) { b.onclick = function () { roster(+b.getAttribute('data-roster'), b.closest('[data-ev]')); }; });
		$$('[data-invite]').forEach(function (b) { b.onclick = function () { shareInvite(R, +b.getAttribute('data-invite'), b); }; });
		var f = $('#evform'); if (f) { bindEventForm(f); }
	}

	function audNames(R, aud) { return aud.map(function (a) { return R.audiences[a]; }).join(', '); }

	function manageRow(e) {
		var R = EV, badge = e.status === 'cancelled' ? '<span class="zc-badge fix">Cancelled</span>' : (e.status === 'draft' ? '<span class="zc-badge">Draft</span>' : '');
		var count = e.past ? '<b>' + e.attN + '</b> attended · ' + e.count + ' registered' : '<b>' + e.count + '</b>' + (e.cap ? ' of ' + e.cap : '') + ' registered';
		return '<article class="zc-ev" data-ev="' + e.id + '" id="ev' + e.id + '">' + dateTile(e.start) + '<div class="zc-evb"><span class="zc-stage">' + esc(e.kindName) + '</span> ' + badge + '<h3>' + esc(e.title) + '</h3>' +
			'<p class="zc-muted">' + esc(e.whenText) + '<br>' + esc(whereText(e)) + ' · For ' + esc(audNames(R, e.aud).toLowerCase()) + '</p><p class="zc-evcount">' + count + '</p><p class="zc-msg" role="status"></p><div class="zc-roster"></div></div>' +
			'<div class="zc-evc"><button class="zc-btn ghost sm" data-roster="' + e.id + '">' + (e.past ? 'Attendance' : 'Who’s coming') + '</button>' + (e.past ? '' : '<button class="zc-btn ghost sm" data-invite="' + e.id + '">Share invite</button>') + '<button class="zc-btn ghost sm" data-edit="' + e.id + '">Edit</button></div></article>';
	}

	function shareInvite(R, id, b) {
		var e = [].concat(R.upcoming, R.drafts).filter(function (x) { return x.id === id; })[0];
		if (!e) { return; }
		var t = '*' + e.title + '*\n' + e.whenText + '\n' + whereText(e) + (e.summary ? '\n\n' + e.summary : '') + '\n\n' + (e.reg === 'form' && e.regUrl ? 'Register: ' + e.regUrl : (e.aud.indexOf('public') > -1 && e.reg === 'whatsapp' ? 'Reply to this message to register.' : 'Save your place in My Canopy: ' + C.app + '#events')) + '\n\nSeedling to Canopy · Zingira Pesa';
		window.open('https://wa.me/?text=' + encodeURIComponent(t), '_blank', 'noopener');
		msg($('.zc-msg', b.closest('[data-ev]')), 'WhatsApp has opened with the invitation: choose the chat or group.', true);
	}

	function opt(map, val) { return Object.keys(map).map(function (k) { return '<option value="' + esc(k) + '"' + (k === val ? ' selected' : '') + '>' + esc(map[k]) + '</option>'; }).join(''); }

	function eventForm(e) {
		var R = EV, L = (e && e.localIn) || { date: '', from: '17:00', to: '18:00' }, fmt = e ? e.format : 'online', aud = e ? e.aud : ['mentees', 'mentors'], reg = e ? e.reg : 'app';
		return '<section class="zc-card zc-evform" data-card id="evform" data-id="' + (e ? e.id : '') + '"><div class="zc-step-h"><h3>' + (e ? 'Edit event' : 'New event') + '</h3><button class="zc-x" data-cancel aria-label="Close">×</button></div>' +
			'<label>Title<input data-f="title" value="' + esc(e ? e.title : '') + '" placeholder="e.g. February webinar: Pricing what nature gives"></label>' +
			'<div class="zc-r2"><label>Type<select data-f="kind">' + opt(R.kinds, e ? e.kind : 'webinar') + '</select></label><label>Format<select data-f="format">' + opt(R.formats, fmt) + '</select></label></div>' +
			'<div class="zc-r3"><label>Date<input type="date" data-f="date" value="' + esc(L.date) + '"></label><label>Starts<input type="time" data-f="from" value="' + esc(L.from) + '"></label><label>Ends<input type="time" data-f="to" value="' + esc(L.to) + '"></label></div>' +
			'<label>Time zone <small>(the time above is in this zone; members see it in their own)</small><select data-f="tz">' + opt(R.zones, e ? e.tz : R.tz) + '</select></label>' +
			'<label class="zc-ifplace">Venue<input data-f="place" value="' + esc(e ? e.place : '') + '" placeholder="Venue, town and county"></label>' +
			'<label class="zc-iflink">Join link <small>(shown only to members who say they are coming)</small><input type="url" data-f="link" value="' + esc(e ? e.link : '') + '" placeholder="https://meet.google.com/…"></label>' +
			'<label>Short description <small>(optional)</small><textarea data-f="summary" rows="2" maxlength="600">' + esc(e ? e.summary : '') + '</textarea></label>' +
			'<p class="zc-q">Who it is for</p><div class="zc-chips sm" data-chips="aud">' + Object.keys(R.audiences).map(function (k) { return '<label><input type="checkbox" value="' + k + '"' + (aud.indexOf(k) > -1 ? ' checked' : '') + '><span>' + esc(R.audiences[k]) + '</span></label>'; }).join('') + '</div>' +
			'<div class="zc-r2"><label>Registration<select data-f="reg"><option value="app"' + (reg === 'app' ? ' selected' : '') + '>Members save a place in My Canopy</option><option value="whatsapp"' + (reg === 'whatsapp' ? ' selected' : '') + '>My Canopy, and the public on WhatsApp</option><option value="form"' + (reg === 'form' ? ' selected' : '') + '>My Canopy, and the public on a form</option></select></label>' +
			'<label>Places <small>(0 for no limit)</small><input type="number" min="0" data-f="cap" value="' + esc(e ? e.cap : 0) + '"></label></div>' +
			'<label class="zc-ifform">Registration form link<input type="url" data-f="regurl" value="' + esc(e ? e.regUrl : '') + '" placeholder="https://forms.gle/…"></label>' +
			'<div class="zc-r2"><label>Status<select data-f="state"><option value="live"' + (!e || e.status === 'live' ? ' selected' : '') + '>Published</option><option value="draft"' + (e && e.status === 'draft' ? ' selected' : '') + '>Draft (managers only)</option><option value="cancelled"' + (e && e.status === 'cancelled' ? ' selected' : '') + '>Cancelled</option></select></label>' +
			'<label>Registered outside My Canopy <small>(WhatsApp, form)</small><input type="number" min="0" data-f="ext" value="' + esc(e ? e.ext : 0) + '"></label></div>' +
			'<label>Notes for the team <small>(not shown to members)</small><textarea data-f="note" rows="2">' + esc(e ? e.note : '') + '</textarea></label>' +
			'<p class="zc-msg" role="status"></p><div class="zc-row zc-acts">' + (e ? '<button class="zc-btn ghost sm danger" data-del>Delete</button>' : '') + '<span class="zc-sp"></span><button class="zc-btn ghost sm" data-cancel>Cancel</button><button class="zc-btn sm" data-save>' + (e ? 'Save changes' : 'Save event') + '</button></div></section>';
	}

	function bindEventForm(f) {
		var sync = function () {
			var fm = $('[data-f=format]', f).value, rg = $('[data-f=reg]', f).value;
			$('.zc-ifplace', f).hidden = fm === 'online'; $('.zc-iflink', f).hidden = fm === 'in_person'; $('.zc-ifform', f).hidden = rg !== 'form';
		};
		$('[data-f=format]', f).onchange = sync; $('[data-f=reg]', f).onchange = sync; sync();
		$$('[data-cancel]', f).forEach(function (b) { b.onclick = function () { evEdit = 0; paintEvents(); }; });
		var m = $('.zc-msg', f), id = f.getAttribute('data-id');
		var del = $('[data-del]', f);
		if (del) {
			del.onclick = function () {
				if (!window.confirm('Delete this event and its attendance record? This cannot be undone.')) { return; }
				api('manage/event', { body: { id: id, delete: 1 } }).then(function (r) { toast(r.message); evEdit = 0; manageEvents(); }).catch(function (err) { msg(m, err.message); });
			};
		}
		$('[data-save]', f).onclick = function () {
			var b = this, d = vals(f);
			d.id = id; d.aud = $$('[data-chips=aud] input:checked', f).map(function (i) { return i.value; });
			if (!d.title) { return msg(m, 'Give the event a title.'); }
			if (!d.date || !d.from) { return msg(m, 'Enter the date and start time.'); }
			if (!d.aud.length) { return msg(m, 'Choose who the event is for.'); }
			busy(b, true, 'Saving…');
			api('manage/event', { body: d }).then(function (r) {
				toast(r.message); evEdit = 0;
				evShow = r.event.status === 'draft' ? 'drafts' : (r.event.past ? 'past' : 'upcoming'); jumpTo = 'ev' + r.event.id; manageEvents();
			}).catch(function (err) { busy(b, false, id ? 'Save changes' : 'Save event'); msg(m, err.message); });
		};
	}

	function roster(id, row) {
		var box = $('.zc-roster', row);
		if (box.innerHTML) { box.innerHTML = ''; return; }
		box.innerHTML = '<div class="zc-boot sm"><span class="zc-spin"></span></div>';
		api('manage/event/' + id + '/roster').then(function (R) {
			var e = R.event, P = R.people;
			if (!P.length) { box.innerHTML = '<p class="zc-muted">No mentees or mentors are in the programme yet.</p>'; return; }
			box.innerHTML = '<div class="zc-rost"><p class="zc-q">' + (e.past ? 'Tick who attended' : 'Members who saved a place are ticked') + '</p><ul>' + P.map(function (p) {
				return '<li><label class="zc-check"><input type="checkbox" value="' + p.id + '"' + ((e.past ? p.present : p.going) ? ' checked' : '') + (e.past ? '' : ' disabled') + '> <span>' + esc(p.name) + '</span> <small class="zc-muted">' + esc(p.role) + (p.going ? ' · registered' : '') + '</small></label></li>';
			}).join('') + '</ul>' + (e.past ? '<p class="zc-msg" role="status"></p><button class="zc-btn sm" data-att>Save attendance</button>' : '<p class="zc-fine zc-l">Attendance opens here once the event has started.</p>') + '</div>';
			var s = $('[data-att]', box);
			if (s) {
				s.onclick = function () {
					busy(s, true, 'Saving…');
					api('manage/event/' + id + '/attendance', { body: { present: $$('input:checked', box).map(function (i) { return +i.value; }) } })
						.then(function (r) { busy(s, false, 'Save attendance'); msg($('.zc-msg', box), r.message, true); var c = $('.zc-evcount', row); if (c) { c.innerHTML = '<b>' + r.event.attN + '</b> attended · ' + r.event.count + ' registered'; } })
						.catch(function (err) { busy(s, false, 'Save attendance'); msg($('.zc-msg', box), err.message); });
				};
			}
		}).catch(function (err) { box.innerHTML = '<p class="zc-msg">' + esc(err.message) + '</p>'; });
	}

	/* ---------------- Partners and supporters (manager) ---------------- */

	var pEdit = 0, PT = null;
	function partnersView() {
		shell(head('Programme', 'Partners and <em>supporters</em>', 'Organisations that fund, host or support the programme. Only those you switch on appear on the website.', '<div class="zc-row zc-headacts"><span></span><button class="zc-btn sm" id="zc-pnew">Add a partner</button></div>') + loading('zc-pt'), { wide: true });
		$('#zc-pnew').onclick = function () { pEdit = -1; paintPartners(); var f = $('#pform'); if (f) { $('[data-f=name]', f).focus(); } };
		var my = ++seq;
		api('manage/partners').then(function (R) { if (my !== seq) { return; } PT = R; paintPartners(); }).catch(function (err) { failed('zc-pt', err); });
	}

	function paintPartners() {
		var R = PT, shown = R.list.filter(function (p) { return p.show; }).length, html = '';
		html += '<div class="zc-new zc-rule"><b>Only real partners.</b> List an organisation only when Zingira Pesa has actually worked with it, been funded by it or agreed terms with it, and it is happy to be named. Hidden and draft entries never appear on the website.</div>';
		if (pEdit === -1) { html += partnerForm(null); }
		html += R.list.length ? '<section class="zc-card zc-plist"><div class="zc-step-h"><h3>' + R.list.length + ' organisation' + (R.list.length === 1 ? '' : 's') + '</h3><span class="zc-muted">' + shown + ' shown on the website</span></div>' + R.list.map(function (p) { return pEdit === p.id ? partnerForm(p) : partnerRow(p); }).join('') + '</section>' :
			'<div class="zc-card zc-empty"><h3>No partners yet</h3><p>Add funders, implementing partners, supporting companies, universities and media partners as agreements are made.</p></div>';
		$('#zc-pt').innerHTML = html + '<p class="zc-fine">On the website, add the <code>[canopy_partners]</code> shortcode or the “Canopy partners and supporters” block where the strip should appear.</p>';
		$$('[data-pedit]').forEach(function (b) { b.onclick = function () { pEdit = +b.getAttribute('data-pedit'); paintPartners(); }; });
		$$('[data-pshow]').forEach(function (c) {
			c.onchange = function () {
				var row = c.closest('[data-pid]'), m = $('.zc-msg', row);
				api('manage/partner', { body: { id: row.getAttribute('data-pid'), show: c.checked ? 1 : 0 } })
					.then(function (r) { R.list = R.list.map(function (x) { return x.id === r.partner.id ? r.partner : x; }); partnersCache = null; paintPartners(); toast(r.message); })
					.catch(function (err) { c.checked = !c.checked; msg(m, err.message); });
			};
		});
		var f = $('#pform'); if (f) { bindPartnerForm(f); }
	}

	function logoMark(p) { return p.logo ? '<img src="' + esc(p.logo) + '" alt="">' : '<span class="zc-mono">' + esc(initials(p.name)) + '</span>'; }

	function partnerRow(p) {
		var state = p.draft ? '<span class="zc-badge open">Draft</span>' : (p.show ? '<span class="zc-badge done">On the website</span>' : '<span class="zc-badge">Hidden</span>');
		return '<article class="zc-prow" data-pid="' + p.id + '"><div class="zc-plogo">' + logoMark(p) + '</div><div class="zc-pinfo"><b>' + esc(p.name) + '</b> ' + state + '<small>' + esc(p.typeName) + (p.link ? ' · ' + esc(p.link.replace(/^https?:\/\//, '').replace(/\/$/, '')) : '') + '</small>' + (p.line ? '<span class="zc-muted">' + esc(p.line) + '</span>' : '') + '<p class="zc-msg" role="status"></p></div>' +
			'<div class="zc-pact"><label class="zc-switch" title="' + (p.draft ? 'Confirm the draft before showing it' : 'Show on the website') + '"><input type="checkbox" data-pshow' + (p.show ? ' checked' : '') + (p.draft ? ' disabled' : '') + '><span aria-hidden="true"></span><em>Show</em></label><button class="zc-btn ghost sm" data-pedit="' + p.id + '">Edit</button></div></article>';
	}

	function partnerForm(p) {
		var R = PT;
		return '<section class="zc-card zc-pform" id="pform" data-card data-id="' + (p ? p.id : '') + '"><div class="zc-step-h"><h3>' + (p ? 'Edit ' + esc(p.name) : 'Add a partner') + '</h3><button class="zc-x" data-pcancel aria-label="Close">×</button></div>' +
			(p && p.note ? '<p class="zc-fb">' + esc(p.note) + '</p>' : '') +
			'<div class="zc-r2"><label>Organisation name<input data-f="name" value="' + esc(p ? p.name : '') + '"></label><label>Kind of partner<select data-f="type"><option value="">Choose…</option>' + opt(R.types, p ? p.type : '') + '</select></label></div>' +
			'<label>Website<input type="url" data-f="link" value="' + esc(p ? p.link : '') + '" placeholder="https://"></label>' +
			'<label>One line about how they support the programme <small>(up to 140 characters)</small><input data-f="line" maxlength="140" value="' + esc(p ? p.line : '') + '"></label>' +
			'<div class="zc-logoin"><div class="zc-plogo lg">' + (p ? logoMark(p) : '<span class="zc-mono">?</span>') + '</div><div><label class="zc-filebtn">Upload logo <small>(PNG, JPG or WebP, under 2 MB; a transparent PNG works best)</small><input type="file" accept="image/png,image/jpeg,image/webp" data-logo></label>' + (p && p.logo ? '<label class="zc-check"><input type="checkbox" data-f="logo_remove"> Remove the current logo</label>' : '') + '</div></div>' +
			'<label>Internal note <small>(not shown publicly: agreement, contact, renewal date)</small><textarea data-f="note" rows="2">' + esc(p ? p.note : '') + '</textarea></label>' +
			'<div class="zc-r2"><label>Order on the strip <small>(lower comes first)</small><input type="number" data-f="order" value="' + esc(p ? p.order : 0) + '"></label><span></span></div>' +
			'<label class="zc-check"><input type="checkbox" data-f="confirmed"' + (p && !p.draft ? ' checked' : '') + '> We work with this organisation and they are happy to be named</label>' +
			'<label class="zc-check"><input type="checkbox" data-f="show"' + (p && p.show ? ' checked' : '') + '> Show on the website and in My Canopy</label>' +
			'<p class="zc-msg" role="status"></p><div class="zc-row zc-acts">' + (p ? '<button class="zc-btn ghost sm danger" data-pdel>Remove</button>' : '') + '<span class="zc-sp"></span><button class="zc-btn ghost sm" data-pcancel>Cancel</button><button class="zc-btn sm" data-psave>Save</button></div></section>';
	}

	function bindPartnerForm(f) {
		var m = $('.zc-msg', f), id = f.getAttribute('data-id'), file = $('[data-logo]', f);
		$$('[data-pcancel]', f).forEach(function (b) { b.onclick = function () { pEdit = 0; paintPartners(); }; });
		file.onchange = function () { if (file.files[0]) { $('.zc-plogo.lg', f).innerHTML = '<img src="' + URL.createObjectURL(file.files[0]) + '" alt="">'; } };
		var conf = $('[data-f=confirmed]', f), show = $('[data-f=show]', f);
		var gate = function () { show.disabled = !conf.checked; if (!conf.checked) { show.checked = false; } };
		conf.onchange = gate; gate();
		var del = $('[data-pdel]', f);
		if (del) {
			del.onclick = function () {
				if (!window.confirm('Remove this organisation from the list?')) { return; }
				api('manage/partner', { body: { id: id, delete: 1 } }).then(function (r) { toast(r.message); pEdit = 0; partnersCache = null; partnersView(); }).catch(function (err) { msg(m, err.message); });
			};
		}
		$('[data-psave]', f).onclick = function () {
			var b = this, d = vals(f), fd = new FormData();
			if (!d.name) { return msg(m, 'Enter the organisation’s name.'); }
			if (!d.type) { return msg(m, 'Choose what kind of partner this is.'); }
			if (d.link && !/^https?:\/\//i.test(d.link)) { d.link = 'https://' + d.link; }
			Object.keys(d).forEach(function (k) { fd.append(k, d[k] === '' ? '' : d[k]); });
			fd.append('id', id);
			if (file.files[0]) { if (file.files[0].size > 2 * 1048576) { return msg(m, 'The logo is larger than 2 MB.'); } fd.append('logo', file.files[0]); }
			busy(b, true, 'Saving…');
			api('manage/partner', { body: fd }).then(function (r) { toast(r.message); pEdit = 0; partnersCache = null; partnersView(); })
				.catch(function (err) { busy(b, false, 'Save'); msg(m, err.message); });
		};
	}

	/* ---------------- Router ---------------- */

	function render() {
		if (!me) { return login(); }
		if (me.needpass) { var sk = 0; try { sk = +localStorage.getItem('zc_skip_pw') || 0; } catch (x) {} if (Date.now() - sk > 14 * 864e5) { return setPassword(); } }
		if (view === 'events' && (me.mentee || me.reviewer)) {
			if (!me.reviewer && (!me.area || editProfile)) { return profile(); }
			return me.manager ? manageEvents() : events();
		}
		if (view === 'partners' && me.manager) { return partnersView(); }
		if (me.reviewer && (!me.mentee || view !== 'home')) {
			if (view === 'home') { view = me.manager ? 'manage' : 'mentees'; }
			if (me.manager) {
				var mv = { manage: manage, people: people, report: report, settings: settings }[view];
				if (mv) { return mv(); }
			}
			if (view !== 'review') { view = 'mentees'; }
			return view === 'review' ? review() : mentees();
		}
		if (!me.mentee) { return login('This account is not part of the programme.'); }
		if (!me.area || editProfile) { return profile(); }
		return home();
	}

	/* Links such as …/canopy/#events, and the Back button, switch the screen. */
	window.addEventListener('hashchange', function () {
		var v = VIEWS[location.hash] || (location.hash ? '' : 'home');
		if (me && v && v !== view) { view = v; evEdit = 0; pEdit = 0; render(); }
	});

	if (C.w) { welcomeLink(); return; }
	if (!C.logged) { login(); return; }
	api('me').then(function (r) { me = r; render(); }).catch(function () { login(); });
})();
