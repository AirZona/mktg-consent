/* MKTG Consent: runs inline, first thing in <head>. Works out what this visitor allows, tells Google, holds the rest. */
(function (w, d) {
	var C = /*CFG*/null, S = w.mktgConsent = { cfg: C, ran: {}, once: false }, held = [], chain = Promise.resolve();
	var OPT = ['functional', 'analytics', 'marketing'];

	function cookie() {
		var m = d.cookie.match(new RegExp('(?:^|; )' + C.cookie + '=([^;]*)'));
		if (!m) { return null; }
		try { return JSON.parse(decodeURIComponent(m[1])); } catch (e) { return null; }
	}
	function pick(list) { var o = {}; OPT.forEach(function (c) { o[c] = list.indexOf(c) > -1; }); return o; }

	var tz = '';
	try { tz = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (e) {}
	S.strict = C.model === 'strict' || C.zones.some(function (z) { return tz.indexOf(z) === 0; });
	S.gpc = navigator.globalPrivacyControl === true;

	var saved = cookie();
	S.decided = !!(saved && saved.categories && saved.revision === C.rev);
	if (S.decided) {
		S.cats = pick(saved.categories);
	} else if (S.strict) {
		S.cats = pick([]);
	} else {
		// Standard: everything on until declined. Measure: analytics on until declined, marketing waits for Allow.
		// An older "no" still counts while we ask again.
		S.cats = pick(saved && saved.categories ? saved.categories : (C.model === 'measure' ? ['functional', 'analytics'] : OPT));
		if (S.gpc) { C.gpc.forEach(function (c) { S.cats[c] = false; }); }
	}

	S.allowed = function (cat) {
		if (cat === 'necessary') { return true; }
		if (cat === 'never') { return false; }
		if (cat === 'google') { return (C.gmode === 'advanced' && !S.strict) || S.cats.analytics || S.cats.marketing; }
		return !!S.cats[cat] || (cat === 'functional' && S.once);
	};

	/* Google Consent Mode v2 + Microsoft Advertising */
	w.dataLayer = w.dataLayer || [];
	if (!w.gtag) { w.gtag = function () { w.dataLayer.push(arguments); }; }
	function g(v) { return v ? 'granted' : 'denied'; }
	S.signals = function () {
		var ads = g(S.cats.marketing && !C.noads);
		return { ad_storage: ads, ad_user_data: ads, ad_personalization: ads, analytics_storage: g(S.cats.analytics),
			functionality_storage: g(S.cats.functional), personalization_storage: g(S.cats.functional), security_storage: 'granted' };
	};
	w.gtag('consent', 'default', S.signals());
	w.gtag('set', 'ads_data_redaction', true);
	if (C.noads) { w.gtag('set', { allow_google_signals: false, allow_ad_personalization_signals: false }); }
	w.uetq = w.uetq || [];
	w.uetq.push('consent', 'default', { ad_storage: S.signals().ad_storage });

	/* Hold trackers that other scripts (Tag Manager, plugins) try to add to the page. */
	function rule(url) {
		url = String(url);
		for (var i = 0; i < C.rules.length; i++) { if (url.toLowerCase().indexOf(C.rules[i][0]) > -1) { return C.rules[i][1]; } }
		return null;
	}
	[w.HTMLScriptElement, w.HTMLIFrameElement].forEach(function (K) {
		var D = Object.getOwnPropertyDescriptor(K.prototype, 'src'), set = Element.prototype.setAttribute;
		function put(el, url, go) {
			var cat = rule(url);
			if (cat && !S.allowed(cat)) {
				held = held.filter(function (h) { return h.el !== el; });
				held.push({ el: el, cat: cat, go: go });
				el.__mktgcSrc = String(url);
				return;
			}
			delete el.__mktgcSrc;
			go();
		}
		Object.defineProperty(K.prototype, 'src', { configurable: true, enumerable: D.enumerable,
			get: function () { return this.__mktgcSrc || D.get.call(this); },
			set: function (v) { var el = this; put(el, v, function () { D.set.call(el, v); }); } });
		K.prototype.setAttribute = function (n, v) {
			var el = this;
			if (String(n).toLowerCase() === 'src') { put(el, v, function () { set.call(el, n, v); }); } else { set.call(el, n, v); }
		};
	});

	/* Same rule for direct network calls: allowed tools often report to other tools' addresses (Google Analytics to Google Ads). */
	function refused(url) { var cat = rule(url && url.url ? url.url : url); return cat && cat !== 'functional' && !S.allowed(cat); }
	var fetch0 = w.fetch, beacon0 = navigator.sendBeacon;
	if (fetch0) { w.fetch = function (u) { return refused(u) ? Promise.resolve(new Response(null, { status: 204 })) : fetch0.apply(w, arguments); }; }
	if (beacon0) { navigator.sendBeacon = function (u) { return refused(u) ? true : beacon0.apply(navigator, arguments); }; }
	(function () {
		var D = Object.getOwnPropertyDescriptor(HTMLImageElement.prototype, 'src'), open0 = XMLHttpRequest.prototype.open;
		Object.defineProperty(HTMLImageElement.prototype, 'src', { configurable: true, enumerable: D.enumerable, get: D.get, set: function (v) { if (!refused(v)) { D.set.call(this, v); } } });
		XMLHttpRequest.prototype.open = function (m, u) { if (refused(u)) { arguments[1] = 'data:,'; } return open0.apply(this, arguments); };
	})();

	function unpack(el) {
		var b = atob(el.getAttribute('data-mktgc-p')), u = new Uint8Array(b.length);
		for (var i = 0; i < b.length; i++) { u[i] = b.charCodeAt(i); }
		return JSON.parse(new TextDecoder().decode(u));
	}
	function runOne(el) {
		return new Promise(function (done) {
			if (!el.parentNode) { return done(); }
			var p = unpack(el), s = d.createElement('script'), wait = false;
			for (var k in p.a) { s.setAttribute(k, p.a[k]); }
			if (p.t) { s.type = p.t; }
			if (p.s) {
				wait = !('async' in p.a) && !('defer' in p.a);
				s.async = !wait;
				if (wait) { s.onload = s.onerror = done; setTimeout(done, 4000); }
				s.src = p.s;
			} else { s.text = p.c; }
			S.ran[el.getAttribute('data-mktgc')] = 1;
			el.parentNode.replaceChild(s, el);
			if (!wait) { done(); }
		});
	}

	/* Start everything that is allowed now. Page order is kept. */
	S.run = function () {
		[].forEach.call(d.querySelectorAll('script[data-mktgc]:not([data-mktgc-q])'), function (el) {
			if (!S.allowed(el.getAttribute('data-mktgc'))) { return; }
			el.setAttribute('data-mktgc-q', '1');
			chain = chain.then(function () { return runOne(el); }).catch(function () {});
		});
		[].forEach.call(d.querySelectorAll('iframe[data-mktgc]'), function (el) {
			if (!S.allowed(el.getAttribute('data-mktgc'))) { return; }
			var p = unpack(el);
			S.ran[el.getAttribute('data-mktgc')] = 1;
			el.removeAttribute('data-mktgc');
			el.src = p.s;
		});
		var now = held.filter(function (h) { return S.allowed(h.cat); });
		held = held.filter(function (h) { return !S.allowed(h.cat); });
		now.forEach(function (h) { S.ran[h.cat] = 1; delete h.el.__mktgcSrc; h.go(); });
	};

	/* Called by consent.js with the visitor's choice. */
	S.apply = function (list) {
		var before = S.cats, off;
		S.cats = pick(list); S.decided = true;
		w.gtag('consent', 'update', S.signals());
		w.uetq.push('consent', 'update', { ad_storage: S.signals().ad_storage });
		if (w.clarity) { w.clarity('consentv2', { ad_Storage: S.signals().ad_storage, analytics_Storage: S.signals().analytics_storage }); }
		if (w.fbq) { w.fbq('consent', S.cats.marketing ? 'grant' : 'revoke'); }
		w.dataLayer.push({ event: 'mktg_consent_update', consent_analytics: S.cats.analytics, consent_marketing: S.cats.marketing, consent_functional: S.cats.functional });
		off = OPT.filter(function (c) { return !S.cats[c]; });
		S.clear(off);
		S.run();
		d.dispatchEvent(new CustomEvent('mktgc:change', { detail: S.cats }));
		// A script that is already running can't be unloaded, so a withdrawal needs a fresh page.
		return OPT.some(function (c) { return before[c] && !S.cats[c]; }) && Object.keys(S.ran).some(function (c) { return !S.allowed(c); });
	};

	S.clear = function (cats) {
		var hosts = [''], parts = location.hostname.split('.');
		for (var i = 0; i < parts.length - 1; i++) { hosts.push('; domain=.' + parts.slice(i).join('.')); }
		function hit(name) { return cats.some(function (c) { return (C.clear[c] || []).some(function (p) { return p.slice(-1) === '*' ? name.indexOf(p.slice(0, -1)) === 0 : name === p; }); }); }
		d.cookie.split('; ').forEach(function (kv) {
			var n = kv.split('=')[0];
			if (n && hit(n)) { hosts.forEach(function (h) { d.cookie = n + '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/' + h; }); }
		});
		['localStorage', 'sessionStorage'].forEach(function (t) {
			try { Object.keys(w[t]).forEach(function (k) { if (hit(k)) { w[t].removeItem(k); } }); } catch (e) {}
		});
	};

	function start() {
		if (!C.delay || S.interacted) { return S.run(); }
		var ev = ['scroll', 'mousemove', 'touchstart', 'keydown', 'click'], done = false;
		function go() { if (done) { return; } done = true; S.interacted = true; ev.forEach(function (e) { w.removeEventListener(e, go); }); S.run(); }
		ev.forEach(function (e) { w.addEventListener(e, go, { passive: true }); });
		w.addEventListener('load', function () { setTimeout(go, 5000); });
	}
	if (d.readyState === 'loading') { d.addEventListener('DOMContentLoaded', start, { once: true }); } else { start(); }
})(window, document);
