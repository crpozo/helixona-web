/**
 * "The 12 Days of Christmas" pop-up (inc/holiday-popup.php → window.HX_XMAS).
 * Dec 1–12: that day's graphic · Dec 13–25: the summary · California time.
 * Once per day per browser, on whatever page the visitor opens first that day: after it has been shown it
 * stays away until the next California day, even if the browser is closed and reopened.
 * The day already shown is remembered in localStorage (a two-day cookie when localStorage is not available).
 * Preview: ?xmas=1 … 12, ?xmas=13 = summary (ignores the date and whether it was already shown).
 */
(function () {
	'use strict';

	var C = window.HX_XMAS;
	if (!C || !C.items) return;

	/** Today in the facility's time zone, "YYYY-MM-DD". */
	function today() {
		try {
			var p = {};
			new Intl.DateTimeFormat('en-US', { timeZone: C.tz, year: 'numeric', month: '2-digit', day: '2-digit' })
				.formatToParts(new Date()).forEach(function (x) { p[x.type] = x.value; });
			if (p.year && p.month && p.day) return p.year + '-' + p.month + '-' + p.day;
		} catch (err) { /* old browser: the server's date */ }
		return C.today || '';
	}

	function readCookie() {
		var m = document.cookie.match(new RegExp('(?:^|; )' + C.cookie + '=([^;]*)'));
		return m ? m[1] : '';
	}

	/* The California day ("YYYY-MM-DD") on which this browser last saw the pop-up. */
	var KEY = C.cookie || 'hx_xmas';
	var storageOk = true;
	function seenDay() {
		try {
			var v = window.localStorage.getItem(KEY);
			if (v !== null) return v;
		} catch (err) { storageOk = false; }
		return readCookie();
	}
	function markSeen(day) {
		try { window.localStorage.setItem(KEY, day); } catch (err) { storageOk = false; }
		// The cookie is the fallback, and also covers browsers that clear localStorage but keep cookies.
		document.cookie = C.cookie + '=' + day + '; path=' + (C.path || '/') + '; max-age=172800; SameSite=Lax';
	}

	if (C.onSpecials) return; // on the Holiday Specials page the specials are already on screen
	var preview = +C.preview || 0; // ?xmas=N, already checked on the server (staff only)

	var index = preview;
	if (!index) {
		var d = today();
		if (d < C.year + '-12-01' || d > C.year + '-12-25') return;
		var day = +d.slice(8, 10);
		index = day <= 12 ? day : 13;
		if (seenDay() === d) return; // already shown today
	}
	var item = C.items[index]; // the page only carries today's graphic (and a previewed one)
	if (!item) return;

	function open() {
		if (document.querySelector('.hx-xmas')) return;
		var supportsDialog = typeof window.HTMLDialogElement === 'function';
		var dialog = document.createElement(supportsDialog ? 'dialog' : 'div');
		dialog.className = 'hx-xmas' + (item.tall ? ' hx-xmas--tall' : '');
		dialog.setAttribute('aria-label', 'The 12 Days of Christmas at Helixona');
		if (!supportsDialog) { dialog.setAttribute('role', 'dialog'); dialog.setAttribute('aria-modal', 'true'); }

		var close = document.createElement('button');
		close.type = 'button';
		close.className = 'hx-xmas__close';
		close.setAttribute('aria-label', 'Close');
		close.innerHTML = '<span aria-hidden="true">&times;</span>';

		var img = pre; // the element that was just downloaded and decoded: it paints at once
		img.className = 'hx-xmas__img';
		img.width = item.w;
		img.height = item.h;
		img.alt = item.alt;

		var scroll = document.createElement('div');
		scroll.className = 'hx-xmas__scroll';
		scroll.appendChild(img);

		var cta = document.createElement('a');
		cta.className = 'hx-xmas__cta';
		cta.href = C.bookUrl;
		cta.textContent = C.bookLabel || 'Book Now';

		var bar = document.createElement('div');
		bar.className = 'hx-xmas__bar';
		bar.appendChild(cta);

		var card = document.createElement('div');
		card.className = 'hx-xmas__card';
		card.appendChild(close);
		card.appendChild(scroll);
		card.appendChild(bar);
		dialog.appendChild(card);
		document.body.appendChild(dialog);

		function shut() {
			if (supportsDialog && dialog.open) dialog.close();
			if (dialog.parentNode) dialog.parentNode.removeChild(dialog);
			document.removeEventListener('keydown', onKey);
		}
		function onKey(ev) { if (ev.key === 'Escape') shut(); }
		close.addEventListener('click', shut);
		dialog.addEventListener('click', function (ev) { if (ev.target === dialog) shut(); }); // backdrop
		dialog.addEventListener('close', shut);
		document.addEventListener('keydown', onKey);

		if (supportsDialog) dialog.showModal();
		else { dialog.className += ' hx-xmas--fallback'; close.focus(); }

		if (!preview) markSeen(today());
	}

	/** Load the graphic first, so the pop-up never opens empty; a failed download shows nothing. */
	var pre = new Image();
	function start() {
		pre.onload = function () {
			pre.onload = null;
			if (pre.decode) pre.decode().then(open, open);
			else open();
		};
		pre.src = item.src;
	}
	// At the visitor's first tap, scroll, key or mouse move, or five seconds after the page has finished
	// loading, whichever comes first. Opened any earlier, the graphic (close to half a megabyte) slows down
	// the page's own first screen on a phone connection, and on most pages it is the biggest thing on
	// screen, so the page is measured as "slow to show its main content" by Google.
	var started = false;
	var EVENTS = ['pointerdown', 'keydown', 'touchstart', 'scroll', 'wheel', 'mousemove'];
	function begin() {
		if (started) return;
		started = true;
		EVENTS.forEach(function (t) { window.removeEventListener(t, begin, { passive: true }); });
		start();
	}
	EVENTS.forEach(function (t) { window.addEventListener(t, begin, { passive: true }); });
	function later() { setTimeout(begin, 5000); }
	if (document.readyState === 'complete') later();
	else window.addEventListener('load', later);
})();
