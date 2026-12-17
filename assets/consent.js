/* MKTG Consent: banner, preferences, embeds, consent record. Uses vanilla-cookieconsent (MIT). */
(function (w, d) {
	var S = w.mktgConsent, CC = w.CookieConsent;
	if (!S || !CC) { return; }
	var C = S.cfg, lang = (d.documentElement.lang || 'en').slice(0, 2).toLowerCase(), T = C.text[lang] || C.text.en;
	var copy = S.strict ? T.strict : (T[C.model] || T.standard), gpcAuto = false, root;

	function send(path, data) {
		var body = JSON.stringify(data);
		try {
			w.fetch(C.rest + path, { method: 'POST', body: body, headers: { 'Content-Type': 'application/json' }, keepalive: true, credentials: 'omit' }).catch(function () {});
		} catch (e) {}
	}
	function record(cookie, changed) {
		var p = CC.getUserPreferences(), action = gpcAuto ? 'gpc' : { all: 'accept', necessary: 'decline', custom: 'custom' }[p.acceptType];
		send('consent', { id: cookie.consentId, action: action, changed: changed ? 1 : 0, cats: cookie.categories, model: S.strict ? 'strict' : C.model, rev: C.rev, v: C.version, gpc: S.gpc ? 1 : 0, lang: lang });
	}
	function decide(o, changed) {
		record(o.cookie, changed);
		if (S.apply(o.cookie.categories)) { setTimeout(function () { location.reload(); }, 250); } else { embeds(); }
	}

	function section(cat) {
		var s = { title: T.cats[cat][0], description: T.cats[cat][1], linkedCategory: cat }, rows = C.table[cat] || [];
		if (rows.length) { s.cookieTable = { headers: { n: T.th[0], p: T.th[1] }, body: rows.map(function (r) { return { n: r[0], p: r[1] }; }) }; }
		return s;
	}
	var shown = ['functional', 'analytics', 'marketing'].filter(function (c) { return !C.scanned || (C.table[c] || []).length; });
	var cats = { necessary: { enabled: true, readOnly: true } };
	['functional', 'analytics', 'marketing'].forEach(function (c) { cats[c] = { enabled: !S.strict && S.cats[c] }; });

	var links = C.links.map(function (l) { return '<a href="' + l[1] + '"' + (C.newtab ? ' target="_blank" rel="noopener"' : '') + '>' + T[l[0]] + '</a>'; }).join('');
	var cookie = { name: C.cookie, expiresAfterDays: C.days, sameSite: 'Lax', secure: location.protocol === 'https:' };
	if (C.domain) { cookie.domain = C.domain; }
	var L = { card: ['cloud', 'bottom center'], bar: ['bar inline', 'bottom'], corner: ['box', 'bottom left'], center: ['box wide', 'middle center'] }[C.layout];
	var tr = {
		consentModal: { title: copy.title, description: copy.text + (links ? '<span class="mktgc-links">' + links + '</span>' : ''), acceptAllBtn: T.accept, acceptNecessaryBtn: T.reject, showPreferencesBtn: T.prefs },
		preferencesModal: { title: T.pm_title, acceptAllBtn: T.accept, acceptNecessaryBtn: T.reject, savePreferencesBtn: T.save, closeIconLabel: T.close,
			sections: [{ description: T.pm_text + (S.gpc ? ' <strong>' + T.gpc + '</strong>' : '') }, section('necessary')].concat(shown.map(section), [{ title: T.more, description: '<span class="mktgc-id"></span>' + (links ? '<span class="mktgc-links">' + links + '</span>' : '') }]) }
	};
	var auto = S.gpc && !S.decided;

	CC.run({
		mode: S.strict ? 'opt-in' : 'opt-out', revision: C.rev, manageScriptTags: false, autoClearCookies: false, autoShow: !auto, disablePageInteraction: !!C.overlay || C.layout === 'center',
		hideFromBots: true, cookie: cookie, categories: cats,
		guiOptions: { consentModal: { layout: L[0], position: L[1], equalWeightButtons: C.emphasis === 'equal' }, preferencesModal: { layout: 'box', equalWeightButtons: C.emphasis === 'equal' } },
		onFirstConsent: function (o) { decide(o, false); },
		onChange: function (o) { gpcAuto = false; decide(o, true); },
		onModalReady: function (o) {
			root = d.getElementById('cc-main');
			if (C.logo && o.modalName === 'consentModal') {
				var t = o.modal.querySelector('.cm__texts') || o.modal, i = d.createElement('img');
				i.src = C.logo; i.alt = ''; i.className = 'mktgc-logo'; t.insertBefore(i, t.firstChild);
			}
		},
		onModalShow: function (o) {
			var id = d.querySelector('#cc-main .mktgc-id'), c = CC.getCookie('consentId');
			if (o.modalName === 'preferencesModal' && id) { id.textContent = c ? T.id + ' ' + c : T.noid; }
		},
		language: { default: 'x', translations: { x: tr } }
	}).then(function () {
		if (auto) {
			// Global Privacy Control is already an answer: record it, don't ask again.
			gpcAuto = true;
			CC.acceptCategory(['functional', 'analytics', 'marketing'].filter(function (c) { return S.cats[c]; }));
			toast(T.gpc);
		}
	});
	if (C.theme === 'dark') { d.documentElement.classList.add('cc--darkmode'); }

	function toast(msg) {
		var t = d.createElement('div'), b = d.createElement('button');
		t.className = 'mktgc-toast'; t.setAttribute('role', 'status'); t.textContent = msg + ' ';
		b.type = 'button'; b.textContent = T.settings; b.onclick = function () { t.remove(); open(); };
		t.appendChild(b); d.body.appendChild(t);
		setTimeout(function () { t.remove(); }, 8000);
	}
	function open() { CC.showPreferences(); }
	S.open = open;

	/* "Cookie settings": next to the footer's privacy link when there is one, otherwise a small badge. */
	d.addEventListener('click', function (e) {
		var a = e.target.closest && e.target.closest('a[href$="#cookie-settings"],[data-cookie-settings]');
		if (a) { e.preventDefault(); open(); }
	});
	(function () {
		if (C.badge === 'none' || d.querySelector('a[href$="#cookie-settings"],[data-cookie-settings]')) { return; }
		if (C.badge === 'auto') {
			var f = d.querySelectorAll('footer a[href], .site-footer a[href], [data-elementor-type="footer"] a[href], #footer a[href]'), p = null;
			[].forEach.call(f, function (a) { if (/privacy|privacidad/i.test(a.getAttribute('href') + a.textContent)) { p = a; } });
			if (p) {
				var li = p.closest('li'), n = (li || p).cloneNode(true), a = li ? n.querySelector('a') : n;
				[n].concat([].slice.call(n.querySelectorAll('[id]'))).forEach(function (x) { x.removeAttribute('id'); });
				a.setAttribute('href', '#cookie-settings'); a.removeAttribute('target'); a.removeAttribute('aria-current');
				var label = a; while (label.children.length === 1 && !label.textContent.replace(label.children[0].textContent, '').trim()) { label = label.children[0]; }
				label.textContent = T.settings;
				(li || p).after(li ? '' : d.createTextNode(' \u00a0|\u00a0 '), n);
				return;
			}
		}
		var b = d.createElement('button');
		b.type = 'button'; b.className = 'mktgc-badge'; b.setAttribute('aria-label', T.settings); b.title = T.settings; b.setAttribute('data-cookie-settings', '');
		b.innerHTML = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 7h9M19 7h1M4 17h1M11 17h9"/><circle cx="16" cy="7" r="2.6"/><circle cx="8" cy="17" r="2.6"/></svg>';
		d.body.appendChild(b);
	})();

	/* Blocked video and map frames get a clear "load" panel instead of an empty box. */
	function embeds() {
		[].forEach.call(d.querySelectorAll('.mktgc-embed'), function (x) { if (S.allowed(x.dataset.cat)) { x.remove(); } });
		[].forEach.call(d.querySelectorAll('iframe[data-mktgc]:not([data-mktgc-ui])'), function (f) {
			var name = (C.names[f.getAttribute('data-mktgc-v')] || ''), cat = f.getAttribute('data-mktgc');
			f.setAttribute('data-mktgc-ui', '1');
			if (!name || cat === 'never') { return; }
			panel(f.parentNode, name, cat);
		});
		// Elementor builds its players in the browser, so there is no iframe in the page to find.
		if (!S.allowed('functional')) {
			[].forEach.call(d.querySelectorAll('.elementor-widget-video[data-settings]:not([data-mktgc-ui])'), function (v) {
				var m = /"video_type":"(youtube|vimeo)"|"youtube_url"/.exec(v.getAttribute('data-settings'));
				if (!m || v.querySelector('iframe[data-mktgc]')) { return; }
				v.setAttribute('data-mktgc-ui', '1');
				panel(v.querySelector('.elementor-wrapper') || v, m[1] === 'vimeo' ? 'Vimeo' : 'YouTube', 'functional');
			});
		}
	}
	function panel(box, name, cat) {
		var p = d.createElement('div'), t = d.createElement('p'), b = d.createElement('button');
		p.className = 'mktgc-embed'; p.dataset.cat = cat;
		t.textContent = T.embed.replace('%s', name);
		b.type = 'button'; b.textContent = T.embed_btn;
		b.onclick = function () { S.once = true; S.run(); embeds(); };
		p.appendChild(t); p.appendChild(b);
		if (getComputedStyle(box).position === 'static') { box.style.position = 'relative'; }
		box.appendChild(p);
	}
	embeds();

	/* Cookie-free totals for every visitor: page views, where visits come from, calls and forms.
	   Nothing is stored in the browser and no identifier is sent. A visit starts when the visitor arrives from somewhere else. */
	if (C.counts) {
		var count = function (m, src) { var o = { m: m, p: location.pathname, a: S.cats.analytics ? 1 : 0 }; if (src) { o.src = src; } send('count', o); };
		var src = null;
		try {
			var nav = (performance.getEntriesByType && performance.getEntriesByType('navigation')[0]) || {}, q = new URLSearchParams(location.search);
			var ref = d.referrer ? new URL(d.referrer).hostname : '', bare = function (h) { return h.replace(/^www\./, ''); };
			if (nav.type !== 'reload' && nav.type !== 'back_forward' && (!ref || bare(ref) !== bare(location.hostname))) {
				src = { r: ref, s: q.get('utm_source') || '', md: q.get('utm_medium') || '', c: q.get('utm_campaign') || '',
					k: q.has('gclid') || q.has('gbraid') || q.has('wbraid') ? 'g' : q.has('msclkid') ? 'b' : q.has('fbclid') ? 'f' : '' };
			}
		} catch (e) {}
		count('view', src);
		d.addEventListener('click', function (e) { var a = e.target.closest && e.target.closest('a[href^="tel:"]'); if (a) { count('call'); } });
		d.addEventListener('wpcf7mailsent', function () { count('form'); });
		if (w.jQuery) { w.jQuery(d).on('submit_success gform_confirmation_loaded wpformsAjaxSubmitSuccess', function () { count('form'); }); }
	}
})(window, document);
