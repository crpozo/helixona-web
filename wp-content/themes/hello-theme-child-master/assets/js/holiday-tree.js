/**
 * Christmas tree next to the header's "Book Now" (December 2026).
 * A small animated tree; hovering or focusing it shows "Holiday Specials"; it links to the
 * Holiday Specials page (the specials unlocked so far). Shown Dec 1–25, California time.
 * Data: window.HX_XMAS (inc/holiday-popup.php). Styles: assets/css/holiday-popup.css.
 */
(function () {
	'use strict';

	/*
	 * boot() runs once. The page calls it right after the header's HTML (inc/holiday-popup.php), so the
	 * tree and the "Holiday Specials" button are in place before the header is first drawn: the menu
	 * never shows in one spot and then moves. If that call did not happen, it runs when the page is parsed.
	 */
	var booted = false;
	function boot() {
	if (booted) return;
	var C = window.HX_XMAS;
	if (!C || !C.specialsUrl) return;
	booted = true;

	function today() {
		try {
			var p = {};
			new Intl.DateTimeFormat('en-US', { timeZone: C.tz, year: 'numeric', month: '2-digit', day: '2-digit' })
				.formatToParts(new Date()).forEach(function (x) { p[x.type] = x.value; });
			if (p.year && p.month && p.day) return p.year + '-' + p.month + '-' + p.day;
		} catch (err) { /* old browser: the server's date */ }
		return C.today || '';
	}
	var preview = !!C.preview;
	var d = today();
	if (!preview && (d < C.year + '-12-01' || d > C.year + '-12-25')) {
		// Out of season on this visitor's calendar: drop the header layout the server set for the season.
		if (document.body) document.body.classList.remove('hx-xmas-on', 'hx-xmas-wide');
		return;
	}

	var LABEL = C.specialsLabel || 'Holiday Specials';
	/*
	 * The tree: layered greens, a gold garland that shimmers, twinkling lights, a glowing star with a
	 * slow shine, and gold sparkles drifting up around it. All motion is CSS (holiday-popup.css).
	 */
	var SVG = '<svg class="hx-tree__svg" viewBox="0 0 40 48" aria-hidden="true" focusable="false">'
		+ '<defs>'
		+ '<linearGradient id="hx-tree-g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#3a9d63"/><stop offset="1" stop-color="#124d2b"/></linearGradient>'
		+ '<radialGradient id="hx-tree-s" cx=".5" cy=".45" r=".6"><stop offset="0" stop-color="#fff7dc"/><stop offset=".55" stop-color="#f1d08a"/><stop offset="1" stop-color="#c49a4e"/></radialGradient>'
		+ '</defs>'
		+ '<g class="hx-tree__body">'
		+ '<rect x="17.5" y="40" width="5" height="7" rx="1" fill="#6b4423"/>'
		+ '<path d="M20 5 31 20H9z" fill="url(#hx-tree-g)"/>'
		+ '<path d="M20 14 34 31H6z" fill="url(#hx-tree-g)"/>'
		+ '<path d="M20 24 37 42H3z" fill="url(#hx-tree-g)"/>'
		+ '<path class="hx-tree__garland" d="M11.5 18.2Q19 22.6 28.6 16.8M8.2 29Q19 34.2 31.8 27.6M5.2 40Q18 45.4 34.8 38.4" fill="none" stroke="#e8cc8f" stroke-width=".9" stroke-linecap="round"/>'
		+ '<circle class="hx-tree__light hx-tree__light--a" cx="15" cy="19.6" r="1.5" fill="#ff5a5f"/>'
		+ '<circle class="hx-tree__light hx-tree__light--b" cx="24" cy="19.4" r="1.5" fill="#fff1c4"/>'
		+ '<circle class="hx-tree__light hx-tree__light--c" cx="12.5" cy="30.6" r="1.5" fill="#8fd0ff"/>'
		+ '<circle class="hx-tree__light hx-tree__light--d" cx="21" cy="31.3" r="1.5" fill="#ff5a5f"/>'
		+ '<circle class="hx-tree__light hx-tree__light--a" cx="28.5" cy="29.2" r="1.5" fill="#fff1c4"/>'
		+ '<circle class="hx-tree__light hx-tree__light--b" cx="9.5" cy="41.5" r="1.5" fill="#f1d08a"/>'
		+ '<circle class="hx-tree__light hx-tree__light--c" cx="19" cy="42.6" r="1.5" fill="#ff5a5f"/>'
		+ '<circle class="hx-tree__light hx-tree__light--d" cx="29" cy="40.6" r="1.5" fill="#8fd0ff"/>'
		+ '</g>'
		+ '<circle class="hx-tree__halo" cx="20" cy="5.4" r="6" fill="#f4d58d"/>'
		+ '<path class="hx-tree__star" d="M20 0l1.9 3.9 4.3.6-3.1 3 .7 4.3L20 9.8l-3.8 2 .7-4.3-3.1-3 4.3-.6z" fill="url(#hx-tree-s)"/>'
		+ '<path class="hx-tree__spark hx-tree__spark--1" d="M4 14l.8 1.7 1.7.8-1.7.8-.8 1.7-.8-1.7-1.7-.8 1.7-.8z" fill="#f4d58d"/>'
		+ '<path class="hx-tree__spark hx-tree__spark--2" d="M36 10l.7 1.5 1.5.7-1.5.7-.7 1.5-.7-1.5-1.5-.7 1.5-.7z" fill="#fff1c4"/>'
		+ '<path class="hx-tree__spark hx-tree__spark--3" d="M37.5 26l.6 1.3 1.3.6-1.3.6-.6 1.3-.6-1.3-1.3-.6 1.3-.6z" fill="#f4d58d"/>'
		+ '<path class="hx-tree__spark hx-tree__spark--4" d="M2 30l.6 1.3 1.3.6-1.3.6-.6 1.3-.6-1.3-1.3-.6 1.3-.6z" fill="#fff1c4"/>'
		+ '<path class="hx-tree__spark hx-tree__spark--5" d="M30 2l.7 1.5 1.5.7-1.5.7-.7 1.5-.7-1.5-1.5-.7 1.5-.7z" fill="#fff7dc"/>'
		+ '<path class="hx-tree__spark hx-tree__spark--6" d="M8 4l.6 1.3 1.3.6-1.3.6-.6 1.3-.6-1.3-1.3-.6 1.3-.6z" fill="#f4d58d"/>'
		+ '<g class="hx-tree__ring"><g class="hx-tree__orbit">'
		+ '<circle cx="20" cy="4" r="1.3" fill="#fff7dc"/><circle cx="20" cy="48" r="1" fill="#f4d58d"/>'
		+ '</g></g>'
		+ '<g class="hx-tree__snow" fill="#ffffff">'
		+ '<circle class="hx-tree__flake hx-tree__flake--1" cx="5" cy="-4" r=".9"/>'
		+ '<circle class="hx-tree__flake hx-tree__flake--2" cx="14" cy="-8" r=".7"/>'
		+ '<circle class="hx-tree__flake hx-tree__flake--3" cx="27" cy="-6" r=".9"/>'
		+ '<circle class="hx-tree__flake hx-tree__flake--4" cx="36" cy="-3" r=".7"/>'
		+ '<circle class="hx-tree__flake hx-tree__flake--5" cx="20" cy="-10" r=".6"/>'
		+ '</g>'
		+ '</svg>';
	/* Each tree gets its own gradient ids: a gradient defined inside a hidden copy (display: none) would
	   leave the visible trees without colour. */
	var uid = 0;
	function svg() {
		uid += 1;
		return SVG.replace(/hx-tree-([gs])/g, 'hx-tree-$1' + uid);
	}

	function link(cls, inner) {
		var el = document.createElement('a');
		el.className = cls;
		el.href = C.specialsUrl;
		el.innerHTML = inner;
		return el;
	}
	/*
	 * The "Holiday Specials" button is a copy of the "Book Now" button itself (same markup, so the header's
	 * own styles give it exactly the same look and hover), with its text and link changed.
	 */
	function twin(widget) {
		var copy = widget.cloneNode(true);
		copy.classList.add('hx-hs__btn');
		copy.removeAttribute('id');
		var a = copy.tagName === 'A' ? copy : copy.querySelector('a');
		if (a) {
			a.href = C.specialsUrl;
			a.removeAttribute('data-hx-tree');
			a.removeAttribute('id');
			a.removeAttribute('target');
			var label = a.querySelector('.elementor-button-text') || a;
			label.textContent = LABEL;
		}
		return copy;
	}
	function tree(withTip) {
		var t = link('hx-tree', svg() +(withTip ? '<span class="hx-tree__tip" aria-hidden="true">' + LABEL + '</span>' : ''));
		t.setAttribute('aria-label', LABEL);
		return t;
	}

	/*
	 * Two placements, decided by the row the "Book Now" button sits in:
	 *  - a horizontal row of buttons (desktop header): a compact gold-outline "Holiday Specials" button
	 *    and the tree go after "Book Now", as their own item of that row. On load the tree slides to the
	 *    right and the button opens in the space it leaves (CSS, body.hx-xmas-wide). Where the header is
	 *    too narrow for the button, only the tree is shown and a small caption appears under it on hover.
	 *  - anything else (stacked buttons on phones): just the tree, beside "Book Now".
	 */
	function add() {
		var links = document.querySelectorAll('header a, [data-elementor-type="header"] a');
		Array.prototype.forEach.call(links, function (a) {
			if (!/^\s*book now\s*$/i.test(a.textContent || '')) return;
			if (a.closest && a.closest('.hx-mnav__ctas, .e-off-canvas')) return; // the mobile drawer keeps its two-button row
			if (a.getAttribute('data-hx-tree') || a.offsetParent === null) return; // hidden for this screen size: looked at again on resize
			var widget = (a.closest && a.closest('.elementor-widget')) || a.parentNode;
			var row = widget.parentNode;
			var cs = row ? window.getComputedStyle(row) : null;
			var inRow = !!cs && /flex/.test(cs.display) && /^row/.test(cs.flexDirection);
			a.setAttribute('data-hx-tree', '1');
			var small = a.closest && a.closest('.elementor-hidden-desktop');
			if (inRow && small) {
				// Phone / tablet header: the button row is already full width, so the tree sits at the
				// right end of the logo row instead (the menu icon is kept on the left), placed by fit().
				var t = tree(true);
				t.classList.add('hx-tree--tuck');
				if (window.getComputedStyle(small).position === 'static') small.style.position = 'relative';
				small.appendChild(t);
			} else if (inRow) {
				var box = document.createElement('div');
				box.className = 'hx-hs';
				box.appendChild(twin(widget));
				box.appendChild(tree(true));
				row.classList.add('hx-hs-row');
				row.insertBefore(box, widget.nextSibling);
			} else {
				a.parentNode.classList.add('hx-tree-host');
				a.parentNode.insertBefore(tree(true), a.nextSibling);
			}
		});
		fit();
	}

	/* The wide layout (button + tree in the row) is kept only while the header really has room for it. */
	/* Phone / tablet: centre the tucked tree on the logo row, on the side away from the menu icon. */
	function tuck() {
		Array.prototype.forEach.call(document.querySelectorAll('.hx-tree--tuck'), function (t) {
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
			// Menu icon on the left (holiday-popup.css moves it there in season), tree on the right edge.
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
		body.classList.add('hx-xmas-on');
		if (!box || !window.matchMedia || !window.matchMedia('(min-width: 1500px)').matches) {
			body.classList.remove('hx-xmas-wide');
			return;
		}
		// While the sticky header is slim (hx-menu.js) its measurements are not the ones this check was made
		// for: keep what was decided with the full header (at load, or the last time at the top of the page).
		if (body.classList.contains('hx-header-stuck') && box.classList.contains('is-ready')) return;
		body.classList.add('hx-xmas-wide');
		var btn = box.querySelector('.hx-hs__btn');
		var row = box.parentNode;
		var inner = (box.closest && box.closest('.e-con-inner')) || row;
		var top = box.getBoundingClientRect().top;
		var wrapped = Array.prototype.some.call(row.children, function (c) { return c.offsetParent !== null && Math.abs(c.getBoundingClientRect().top - top) > 30; });
		// A few pixels of overflow (borders, the tree's sway) do not mean the row is too narrow.
		var over = inner.scrollWidth > inner.clientWidth + 6 || document.documentElement.scrollWidth > document.documentElement.clientWidth + 1;
		if (wrapped || over || !btn || !btn.offsetWidth) {
			body.classList.remove('hx-xmas-wide');
			return;
		}
		// How far the tree travels on arrival: the button's width plus the gap between the two.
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
	// The sticky header changed height (hx-menu.js): only the phone/tablet tree needs placing again.
	window.addEventListener('hx:header-resize', tuck);

	/* Holiday Specials page: a click on a graphic opens it large (same dialog style as the pop-up). */
	document.addEventListener('click', function (ev) {
		var link = ev.target && ev.target.closest ? ev.target.closest('[data-hx-xs-zoom]') : null;
		if (!link || typeof window.HTMLDialogElement !== 'function') return;
		var img = link.querySelector('img');
		if (!img) return;
		ev.preventDefault();
		var dialog = document.createElement('dialog');
		dialog.className = 'hx-xmas hx-xmas--zoom';
		dialog.setAttribute('aria-label', img.alt || LABEL);
		dialog.innerHTML = '<div class="hx-xmas__card"><button type="button" class="hx-xmas__close" aria-label="Close"><span aria-hidden="true">&times;</span></button>'
			+ '<div class="hx-xmas__scroll"><img class="hx-xmas__img" alt=""></div>'
			+ '<div class="hx-xmas__bar"><a class="hx-xmas__cta"></a></div></div>';
		var big = dialog.querySelector('img');
		big.src = link.href;
		big.alt = img.alt;
		var cta = dialog.querySelector('.hx-xmas__cta');
		cta.href = C.bookUrl;
		cta.textContent = C.bookLabel || 'Book Now';
		document.body.appendChild(dialog);
		function shut() { if (dialog.open) dialog.close(); if (dialog.parentNode) dialog.parentNode.removeChild(dialog); }
		dialog.querySelector('.hx-xmas__close').addEventListener('click', shut);
		dialog.addEventListener('click', function (e) { if (e.target === dialog) shut(); });
		dialog.addEventListener('close', shut);
		dialog.showModal();
	});
	}

	window.hxTreeBoot = boot;
	boot();
	if (!booted) document.addEventListener('DOMContentLoaded', boot);
})();
