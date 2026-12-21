/**
 * Booking directory (/booking/): search + filters working together (Dec 2026).
 * Works on the page's existing HTML widget (.mft-services-wrapper); styles in assets/css/booking.css.
 *  - a filter chip and the search box narrow the list at the same time;
 *  - each chip shows how many services it has, chips without services are hidden;
 *  - "N services" line, "Show all" link, and a message when nothing matches;
 *  - /booking/?filter=water-salt (used by the site search) opens with that filter, and the address
 *    follows the filter so the view can be shared.
 * Replaces the two older inline scripts (functions.php, inc/website-2026.php), which step aside
 * when window.HX_BOOKING_JS is set.
 */
window.HX_BOOKING_JS = true;

(function () {
	'use strict';

	function ready(fn) {
		if (document.readyState !== 'loading') fn();
		else document.addEventListener('DOMContentLoaded', fn);
	}
	function el(tag, cls, text) {
		var e = document.createElement(tag);
		if (cls) e.className = cls;
		if (text) e.textContent = text;
		return e;
	}
	function norm(s) {
		s = String(s || '').toLowerCase();
		try { s = s.normalize('NFD').replace(/[̀-ͯ]/g, ''); } catch (err) { /* old browser */ }
		return s.replace(/\s+/g, ' ').trim();
	}

	ready(function () {
		var wrap = document.querySelector('.mft-services-wrapper');
		var grid = wrap && wrap.querySelector('.mft-services-grid');
		if (!grid) return;
		var cards = Array.prototype.slice.call(grid.querySelectorAll('.mft-service-card'));
		var chips = Array.prototype.slice.call(wrap.querySelectorAll('.mft-filters .filter-btn'));
		var filtersBox = wrap.querySelector('.mft-filters');
		var searchBox = wrap.querySelector('.mft-search-bar');
		var input = wrap.querySelector('#service-search');
		var clear = wrap.querySelector('#search-clear-btn');
		if (!cards.length) return;

		/* ---- one-time tidy-up of the markup ---- */
		cards.forEach(function (card) {
			var seen = {};
			Array.prototype.forEach.call(card.querySelectorAll('p'), function (p) {
				var t = norm(p.textContent);
				// short notes such as "*Maybe covered by insurance" / "Doctor Clearance Required"
				var note = p.classList.contains('mft-clearance') || (t.length < 60 && /(clearance|insurance|required)/.test(t));
				if (!note) return;
				if (!p.classList.contains('mft-clearance')) p.classList.add('hx-bk__note');
				var key = /clearance/.test(t) ? 'clearance' : t;
				if (seen[key]) p.classList.add('hx-bk__dup'); // "Requires clinical clearance" + "Doctor Clearance Required": keep one
				seen[key] = true;
			});
			card._text = norm(card.textContent);
			card._cats = ' ' + (card.getAttribute('data-category') || '') + ' ';
		});

		var bar = el('div', 'hx-bk__bar');
		wrap.insertBefore(bar, wrap.firstChild);
		if (searchBox) bar.appendChild(searchBox);
		if (filtersBox) bar.appendChild(filtersBox);
		var status = el('div', 'hx-bk__status');
		var count = el('span', 'hx-bk__count');
		count.setAttribute('aria-live', 'polite');
		var reset = el('button', 'hx-bk__reset', 'Show all services');
		reset.type = 'button';
		reset.hidden = true;
		status.appendChild(count);
		status.appendChild(reset);
		bar.appendChild(status);

		var empty = el('div', 'hx-bk__empty');
		empty.hidden = true;
		empty.appendChild(el('p', '', 'No services match your search.'));
		empty.appendChild(el('span', '', 'Try another word, or call us at (949) 257-2644 and we will point you to the right service.'));
		var emptyReset = el('button', 'mft-btn', 'Show all services');
		emptyReset.type = 'button';
		emptyReset.style.width = 'auto';
		emptyReset.style.padding = '8px 22px';
		empty.appendChild(emptyReset);
		grid.parentNode.insertBefore(empty, grid.nextSibling);

		if (input) {
			input.setAttribute('placeholder', 'Search services, e.g. IV therapy, laser, salt…');
			input.setAttribute('autocomplete', 'off');
		}
		if (clear) clear.setAttribute('type', 'button');

		/* ---- chips: counts, hide the empty ones ---- */
		var labels = {};
		chips.forEach(function (chip) {
			var f = chip.getAttribute('data-filter');
			labels[f] = chip.textContent.trim();
			var n = f === 'all' ? cards.length : cards.filter(function (c) { return c._cats.indexOf(' ' + f + ' ') !== -1; }).length;
			if (f !== 'all' && !n) { chip.hidden = true; return; }
			chip.type = 'button';
			chip.setAttribute('aria-pressed', 'false');
			var badge = el('span', 'hx-bk__n', String(n));
			badge.setAttribute('aria-hidden', 'true');
			chip.appendChild(badge);
		});

		/* ---- state ---- */
		var state = { filter: 'all', q: '' };

		function apply(pushUrl) {
			var q = norm(state.q);
			var shown = 0;
			cards.forEach(function (card) {
				var ok = (state.filter === 'all' || card._cats.indexOf(' ' + state.filter + ' ') !== -1) && (!q || card._text.indexOf(q) !== -1);
				card.style.display = ok ? 'flex' : 'none';
				if (ok) shown++;
			});
			chips.forEach(function (chip) {
				var on = chip.getAttribute('data-filter') === state.filter;
				chip.classList.toggle('active', on);
				chip.setAttribute('aria-pressed', on ? 'true' : 'false');
			});
			var narrowed = state.filter !== 'all' || !!q;
			var text = '<strong>' + shown + '</strong> ' + (shown === 1 ? 'service' : 'services');
			if (state.filter !== 'all') text += ' in ' + labels[state.filter].replace(/&/g, '&amp;');
			count.innerHTML = text;
			if (q) count.appendChild(document.createTextNode(' for “' + state.q.trim() + '”'));
			reset.hidden = !narrowed;
			empty.hidden = shown !== 0;
			grid.style.display = shown ? '' : 'none';
			if (clear) clear.style.display = q ? 'inline-block' : 'none';
			if (pushUrl && window.history && history.replaceState) {
				var url = new URL(window.location.href);
				if (state.filter === 'all') url.searchParams.delete('filter');
				else url.searchParams.set('filter', state.filter);
				history.replaceState(null, '', url.pathname + url.search + url.hash);
			}
		}
		function showAll() {
			state.filter = 'all';
			state.q = '';
			if (input) input.value = '';
			apply(true);
		}

		chips.forEach(function (chip) {
			chip.addEventListener('click', function () {
				state.filter = chip.getAttribute('data-filter');
				apply(true);
			});
		});
		if (input) {
			input.addEventListener('input', function () { state.q = input.value; apply(false); });
			input.addEventListener('keydown', function (ev) {
				if (ev.key === 'Escape' && input.value) { state.q = ''; input.value = ''; apply(false); }
			});
		}
		if (clear) clear.addEventListener('click', function () { state.q = ''; if (input) { input.value = ''; input.focus(); } apply(false); });
		reset.addEventListener('click', showAll);
		emptyReset.addEventListener('click', showAll);

		var wanted = '';
		try { wanted = (new URLSearchParams(window.location.search).get('filter') || '').replace(/[^a-z-]/g, ''); } catch (err) { /* old browser */ }
		if (wanted && labels[wanted] && chips.some(function (c) { return c.getAttribute('data-filter') === wanted && !c.hidden; })) {
			state.filter = wanted;
		}
		apply(false);
		if (state.filter !== 'all' && wrap.scrollIntoView) wrap.scrollIntoView({ block: 'start' });
	});
})();
