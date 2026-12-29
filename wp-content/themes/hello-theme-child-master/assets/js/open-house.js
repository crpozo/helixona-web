/**
 * Open House icon next to the header's "Book Now" (Grand Opening & Open House, January 22, 2027).
 * A small door that opens onto a warm light, with an "Open House" button where there is room; both link to
 * the /open-house/ page. Gone by itself when the event ends.
 * Data: window.HX_OPEN_HOUSE (inc/open-house.php). Styles: assets/css/open-house.css.
 */
(function () {
	'use strict';

	/*
	 * boot() runs once. The page calls it right after the header's HTML (inc/open-house.php), so the
	 * icon and the "Open House" button are in place before the header is first drawn: the menu
	 * never shows in one spot and then moves. If that call did not happen, it runs when the page is parsed.
	 */
	var booted = false;
	function boot() {
	if (booted) return;
	var C = window.HX_OPEN_HOUSE;
	if (!C || !C.url) return;
	booted = true;

	if (Date.now() >= Date.parse(C.ends)) {
		// A stored copy of the page seen after the event: drop the header layout the server set for it.
		if (document.body) document.body.classList.remove('hx-hs-on', 'hx-hs-wide');
		return;
	}

	var LABEL = C.label;
	/* The door: a gold frame, warm light inside, the leaf swinging open, gold sparkles. Motion is CSS (open-house.css). */
	var SVG = '<svg class="hx-door__svg" viewBox="0 0 40 48" aria-hidden="true" focusable="false">'
		+ '<defs>'
		+ '<radialGradient id="hx-door-g" cx=".5" cy=".6" r=".75"><stop offset="0" stop-color="#fffbea"/><stop offset=".5" stop-color="#f7d98f"/><stop offset="1" stop-color="#c08a35"/></radialGradient>'
		+ '<linearGradient id="hx-door-f" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#f7d98f" stop-opacity=".85"/><stop offset="1" stop-color="#f7d98f" stop-opacity="0"/></linearGradient>'
		+ '</defs>'
		+ '<path class="hx-door__floor" d="M9 41h22l7 7H2z" fill="url(#hx-door-f)"/>'
		+ '<path class="hx-door__light" d="M9 41V16a11 11 0 0 1 22 0v25z" fill="url(#hx-door-g)"/>'
		+ '<g class="hx-door__leaf">'
		+ '<path d="M9 41V16a11 11 0 0 1 22 0v25z" fill="#4a3216" stroke="#8d6a35" stroke-width=".8"/>'
		+ '<path d="M13 25v-8.5a7 7 0 0 1 14 0V25zM13 28.5h14V38H13z" fill="none" stroke="#d6b981" stroke-width=".9"/>'
		+ '<circle cx="28.6" cy="27" r="1.3" fill="#f7d98f"/>'
		+ '</g>'
		+ '<path d="M7.5 42V16a12.5 12.5 0 0 1 25 0v26" fill="none" stroke="#e8cc8f" stroke-width="2" stroke-linecap="round"/>'
		+ '<path class="hx-door__spark hx-door__spark--1" d="M4 10l.8 1.7 1.7.8-1.7.8-.8 1.7-.8-1.7-1.7-.8 1.7-.8z" fill="#f4d58d"/>'
		+ '<path class="hx-door__spark hx-door__spark--2" d="M36 6l.8 1.7 1.7.8-1.7.8-.8 1.7-.8-1.7-1.7-.8 1.7-.8z" fill="#fff1c4"/>'
		+ '<path class="hx-door__spark hx-door__spark--3" d="M37.5 26l.6 1.3 1.3.6-1.3.6-.6 1.3-.6-1.3-1.3-.6 1.3-.6z" fill="#f4d58d"/>'
		+ '<path class="hx-door__spark hx-door__spark--4" d="M2.5 29l.6 1.3 1.3.6-1.3.6-.6 1.3-.6-1.3-1.3-.6 1.3-.6z" fill="#fff1c4"/>'
		+ '</svg>';
	/* Each icon gets its own gradient ids: a gradient defined inside a hidden copy (display: none) would
	   leave the visible icons without colour. */
	var uid = 0;
	function svg() {
		uid += 1;
		return SVG.replace(/hx-door-([gf])/g, 'hx-door-$1' + uid);
	}

	function link(cls, inner) {
		var el = document.createElement('a');
		el.className = cls;
		el.href = C.url;
		el.innerHTML = inner;
		return el;
	}
	/*
	 * The "Open House" button is a copy of the "Book Now" button itself (same markup, so the header's
	 * own styles give it exactly the same look and hover), with its text and link changed.
	 */
	function twin(widget) {
		var copy = widget.cloneNode(true);
		copy.classList.add('hx-hs__btn');
		copy.removeAttribute('id');
		var a = copy.tagName === 'A' ? copy : copy.querySelector('a');
		if (a) {
			a.href = C.url;
			a.removeAttribute('data-hx-door');
			a.removeAttribute('id');
			a.removeAttribute('target');
			var label = a.querySelector('.elementor-button-text') || a;
			label.textContent = LABEL;
		}
		return copy;
	}
	function door(withTip) {
		var t = link('hx-door', svg() +(withTip ? '<span class="hx-door__tip" aria-hidden="true">' + LABEL + '</span>' : ''));
		t.setAttribute('aria-label', LABEL);
		return t;
	}

	/*
	 * Two placements, decided by the row the "Book Now" button sits in:
	 *  - a horizontal row of buttons (desktop header): a compact gold-outline "Open House" button
	 *    and the icon go after "Book Now", as their own item of that row. On load the icon slides to the
	 *    right and the button opens in the space it leaves (CSS, body.hx-hs-wide). Where the header is
	 *    too narrow for the button, only the icon is shown and a small caption appears under it on hover.
	 *  - anything else (stacked buttons on phones): just the icon, beside "Book Now".
	 */
	function add() {
		var links = document.querySelectorAll('header a, [data-elementor-type="header"] a');
		Array.prototype.forEach.call(links, function (a) {
			if (!/^\s*book now\s*$/i.test(a.textContent || '')) return;
			if (a.closest && a.closest('.hx-mnav__ctas, .e-off-canvas')) return; // the mobile drawer keeps its two-button row
			if (a.getAttribute('data-hx-door') || a.offsetParent === null) return; // hidden for this screen size: looked at again on resize
			var widget = (a.closest && a.closest('.elementor-widget')) || a.parentNode;
			var row = widget.parentNode;
			var cs = row ? window.getComputedStyle(row) : null;
			var inRow = !!cs && /flex/.test(cs.display) && /^row/.test(cs.flexDirection);
			a.setAttribute('data-hx-door', '1');
			var small = a.closest && a.closest('.elementor-hidden-desktop');
			if (inRow && small) {
				// Phone / tablet header: the button row is already full width, so the icon sits at the
				// right end of the logo row instead (the menu icon is kept on the left), placed by fit().
				var t = door(true);
				t.classList.add('hx-door--tuck');
				if (window.getComputedStyle(small).position === 'static') small.style.position = 'relative';
				small.appendChild(t);
			} else if (inRow) {
				var box = document.createElement('div');
				box.className = 'hx-hs';
				box.appendChild(twin(widget));
				box.appendChild(door(true));
				row.classList.add('hx-hs-row');
				row.insertBefore(box, widget.nextSibling);
			} else {
				a.parentNode.classList.add('hx-door-host');
				a.parentNode.insertBefore(door(true), a.nextSibling);
			}
		});
		fit();
	}

	/* The wide layout (button + tree in the row) is kept only while the header really has room for it. */
	/* Phone / tablet: centre the tucked icon on the logo row, on the side away from the menu icon. */
	function tuck() {
		Array.prototype.forEach.call(document.querySelectorAll('.hx-door--tuck'), function (t) {
			var host = t.parentNode;
			if (!host || !host.offsetWidth) return;
			var hr = host.getBoundingClientRect();
			var icon = null;
			Array.prototype.some.call(host.querySelectorAll('.elementor-icon, .elementor-menu-toggle'), function (e) {
				if (e.offsetParent !== null && e.getBoundingClientRect().top - hr.top < 140) { icon = e; return true; }
				return false;
			});
			var ref = icon || host.querySelector('img');
			if (!ref) return;
			var r = ref.getBoundingClientRect();
			// Menu icon on the left (open-house.css moves it there), icon on the right edge.
			var pad = parseFloat(window.getComputedStyle(host).paddingRight) || 20;
			t.style.top = Math.round(r.top - hr.top + r.height / 2 - t.offsetHeight / 2) + 'px';
			t.style.left = 'auto';
			t.style.right = pad + 'px';
		});
	}

	function fit() {
		tuck();
		var body = document.body;
		var box = document.querySelector('.hx-hs');
		body.classList.add('hx-hs-on');
		if (!box || !window.matchMedia || !window.matchMedia('(min-width: 1500px)').matches) {
			body.classList.remove('hx-hs-wide');
			return;
		}
		// While the sticky header is slim (hx-menu.js) its measurements are not the ones this check was made
		// for: keep what was decided with the full header (at load, or the last time at the top of the page).
		if (body.classList.contains('hx-header-stuck') && box.classList.contains('is-ready')) return;
		body.classList.add('hx-hs-wide');
		var btn = box.querySelector('.hx-hs__btn');
		var row = box.parentNode;
		var inner = (box.closest && box.closest('.e-con-inner')) || row;
		var top = box.getBoundingClientRect().top;
		var wrapped = Array.prototype.some.call(row.children, function (c) { return c.offsetParent !== null && Math.abs(c.getBoundingClientRect().top - top) > 30; });
		// A few pixels of overflow (borders, the icon's sway) do not mean the row is too narrow.
		var over = inner.scrollWidth > inner.clientWidth + 6 || document.documentElement.scrollWidth > document.documentElement.clientWidth + 1;
		if (wrapped || over || !btn || !btn.offsetWidth) {
			body.classList.remove('hx-hs-wide');
			return;
		}
		// How far the icon travels on arrival: the button's width plus the gap between the two.
		var gap = parseFloat(window.getComputedStyle(box).columnGap) || 12;
		box.style.setProperty('--hx-hs-shift', (btn.offsetWidth + gap) + 'px');
		// The arrival animation plays once per page: later checks (resize, load, the sticky header
		// getting slimmer) never start it again.
		if (!box.classList.contains('is-ready')) {
			box.classList.add('is-ready');
			setTimeout(function () { box.classList.add('is-done'); }, 1700);
		}
	}

	if (document.body) add();
	else document.addEventListener('DOMContentLoaded', add);
	// Elementor finishes the header (sticky copy, mobile layout) after load on some pages: look once more.
	window.addEventListener('load', add);
	var timer;
	window.addEventListener('resize', function () { clearTimeout(timer); timer = setTimeout(add, 150); });
	// The sticky header changed height (hx-menu.js): only the phone/tablet icon needs placing again.
	window.addEventListener('hx:header-resize', tuck);

	}

	window.hxOpenHouseBoot = boot;
	boot();
	if (!booted) document.addEventListener('DOMContentLoaded', boot);
})();
