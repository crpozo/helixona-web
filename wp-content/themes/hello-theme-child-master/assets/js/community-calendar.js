/**
 * Helixona Community Calendar (page-templates/community-calendar.php).
 * Data: window.HX_CC from inc/community-calendar.php — events as rules (one date, or weekly on
 * chosen days). Dates are the facility's local calendar dates ("YYYY-MM-DD"); all date maths
 * below runs in UTC so the visitor's own time zone never shifts a day. "Today" and the
 * current-time line come from the facility's time zone (CFG.tz), not from the visitor's clock.
 *
 * Views  : Day · Week (time grids) · Month · Year · Schedule (list).
 * Colours: every event carries its own colour (each BioCharger treatment has one); falls back to the type colour.
 * Filters: calendars (event types) + BioCharger treatments, search, mini calendar / "go to date".
 * Keys   : with the focus inside the calendar — D W M Y A (views) · T (today) · J/N next · K/P previous.
 * Links  : #v=month&d=2026-12-01&show=biocharger,book-club&hide=lyme-stack
 *          (the old form still works: #biocharger, #book-club, #lecture, #open-house, #education).
 */
(function () {
	'use strict';

	var CFG = window.HX_CC;
	var root = document.getElementById('hx-cc');
	var dialog = document.getElementById('hx-cc-dialog');
	if (!CFG || !root) return;

	var DAY = 86400000;
	var TYPES = CFG.types || {};
	var TYPE_KEYS = Object.keys(TYPES);
	var EVENTS = CFG.events || [];
	var GROUPS = CFG.groups || []; // BioCharger treatments: { key, label, color, type }
	var GROUP_KEYS = GROUPS.map(function (g) { return g.key; });
	var TZ = CFG.tz || 'America/Los_Angeles';
	var MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
	var WD_SHORT = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
	var WD_LONG = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
	var WEEK_ORDER = [1, 2, 3, 4, 5, 6, 0];
	var VIEWS = [['day', 'Day', 'D'], ['week', 'Week', 'W'], ['month', 'Month', 'M'], ['year', 'Year', 'Y'], ['schedule', 'Schedule', 'A']];
	var HOUR_PX = 104;       // time grid: height of one hour (a 30-minute session fits its name on two lines + the time)
	var DEFAULT_MIN = 60;    // an event without an end time is drawn one hour tall
	var MONTH_MAX = 5;       // month view: events per day before "+N more"
	var SCHEDULE_DAYS = 14;
	var SEARCH_DAYS = 60;

	/* ---------- dates ("YYYY-MM-DD" <-> UTC ms) ---------- */
	function pad(n) { return (n < 10 ? '0' : '') + n; }
	function ms(s) { var p = s.split('-'); return Date.UTC(+p[0], +p[1] - 1, +p[2]); }
	function str(t) { var d = new Date(t); return d.getUTCFullYear() + '-' + pad(d.getUTCMonth() + 1) + '-' + pad(d.getUTCDate()); }
	function validDate(s) { return /^\d{4}-\d{2}-\d{2}$/.test(s) && str(ms(s)) === s; }
	function dow(s) { return new Date(ms(s)).getUTCDay(); }
	function addDays(s, n) { return str(ms(s) + n * DAY); }
	function monday(s) { var w = dow(s); return addDays(s, w === 0 ? -6 : 1 - w); }
	function firstOfMonth(s) { return s.slice(0, 8) + '01'; }
	function addMonths(s, n) {
		var d = new Date(ms(firstOfMonth(s)));
		d.setUTCMonth(d.getUTCMonth() + n);
		return str(d.getTime());
	}
	function daysBetween(a, b) { return Math.round((ms(b) - ms(a)) / DAY); }
	function dayNum(s) { return +s.slice(8, 10); }
	function monthName(s) { return MONTHS[+s.slice(5, 7) - 1]; }
	function longDate(s) { return WD_LONG[dow(s)] + ', ' + monthName(s) + ' ' + dayNum(s) + ', ' + s.slice(0, 4); }
	function shortDate(s) { return monthName(s).slice(0, 3) + ' ' + dayNum(s); }
	function spanTitle(a, b) {
		var sameMonth = a.slice(0, 7) === b.slice(0, 7);
		var sameYear = a.slice(0, 4) === b.slice(0, 4);
		return shortDate(a) + (sameYear ? '' : ', ' + a.slice(0, 4)) + ' – ' + (sameMonth ? dayNum(b) : shortDate(b)) + ', ' + b.slice(0, 4);
	}
	function mins(t) { return +t.slice(0, 2) * 60 + +t.slice(3, 5); }
	function timeLabel(t) {
		if (!t) return '';
		var hh = +t.slice(0, 2), m = t.slice(3, 5);
		return (hh % 12 || 12) + ':' + m + ' ' + (hh < 12 ? 'AM' : 'PM');
	}
	function hourLabel(hh) { return (hh % 12 || 12) + ' ' + (hh % 24 < 12 ? 'AM' : 'PM'); }
	function timeRange(e) {
		if (!e.start) return 'All day';
		return timeLabel(e.start) + (e.end ? ' – ' + timeLabel(e.end) : '');
	}
	/** "9:00 – 9:30 AM" (the first AM/PM is dropped when both are the same): narrow week columns. */
	function tightRange(e) {
		if (!e.start || !e.end) return timeRange(e);
		var a = timeLabel(e.start), b = timeLabel(e.end);
		return (a.slice(-2) === b.slice(-2) ? a.slice(0, -3) : a) + ' – ' + b;
	}
	function endMin(e) {
		var s = mins(e.start);
		var en = e.end ? mins(e.end) : s + DEFAULT_MIN;
		return Math.min(24 * 60, en > s ? en : s + DEFAULT_MIN);
	}
	function addMinutes(t, n) {
		var m = Math.min(23 * 60 + 59, mins(t) + n);
		return pad(Math.floor(m / 60)) + ':' + pad(m % 60);
	}

	/* ---------- the facility's clock ---------- */
	function clock() {
		var out = { date: CFG.today, min: null };
		try {
			var p = {};
			new Intl.DateTimeFormat('en-US', { timeZone: TZ, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' })
				.formatToParts(new Date()).forEach(function (x) { p[x.type] = x.value; });
			var d = p.year + '-' + p.month + '-' + p.day;
			if (validDate(d)) { out.date = d; out.min = (+p.hour % 24) * 60 + +p.minute; }
		} catch (err) { /* old browser: the server's date */ }
		return out;
	}
	function tzShort() {
		try {
			var hit = '';
			new Intl.DateTimeFormat('en-US', { timeZone: TZ, timeZoneName: 'short' }).formatToParts(new Date())
				.forEach(function (x) { if (x.type === 'timeZoneName') hit = x.value; });
			return hit;
		} catch (err) { return ''; }
	}
	var NOW = clock();
	var TODAY = NOW.date;
	var PHONE = !!(window.matchMedia && window.matchMedia('(max-width: 760px)').matches);
	var DEFAULT_VIEW = PHONE ? 'schedule' : 'week';

	/* ---------- state ---------- */
	var state = {
		view: DEFAULT_VIEW,
		anchor: TODAY,
		mini: firstOfMonth(TODAY), // month shown in the small calendar
		active: TYPE_KEYS.slice(), // event types that are on
		hide: [],                  // treatments that are off
		q: ''
	};

	function readHash() {
		var raw = '';
		try { raw = decodeURIComponent((location.hash || '').replace(/^#/, '')); } catch (err) { return; }
		if (!raw) return;
		function list(v, allowed) { return v.split(',').filter(function (k, i, a) { return allowed.indexOf(k) !== -1 && a.indexOf(k) === i; }); }
		if (raw.indexOf('=') === -1) { // old links: #biocharger,book-club
			var keys = list(raw, TYPE_KEYS);
			if (keys.length) state.active = keys;
			return;
		}
		raw.split('&').forEach(function (pair) {
			var i = pair.indexOf('=');
			var k = pair.slice(0, i), v = pair.slice(i + 1);
			if (k === 'v' && VIEWS.some(function (x) { return x[0] === v; })) state.view = v;
			if (k === 'd' && validDate(v)) state.anchor = v;
			if (k === 'show') { var on = list(v, TYPE_KEYS); if (on.length) state.active = on; }
			if (k === 'hide') state.hide = list(v, GROUP_KEYS);
		});
	}
	function writeHash() {
		var parts = [];
		if (state.view !== DEFAULT_VIEW) parts.push('v=' + state.view);
		if (state.anchor !== TODAY) parts.push('d=' + state.anchor);
		if (state.active.length !== TYPE_KEYS.length) parts.push('show=' + state.active.join(','));
		if (state.hide.length) parts.push('hide=' + state.hide.join(','));
		if (window.history && history.replaceState) history.replaceState(null, '', location.pathname + location.search + (parts.length ? '#' + parts.join('&') : ''));
	}

	/* ---------- events -> occurrences ---------- */
	function ec(e) { return e.color || (TYPES[e.type] || {}).color || '#8a6d1f'; }
	function typeLabel(type) { return (TYPES[type] || {}).label || ''; }
	function typePlural(type) { return (TYPES[type] || {}).plural || typeLabel(type); }

	function shown(e) {
		if (state.active.indexOf(e.type) === -1) return false;
		return !(e.group && state.hide.indexOf(e.group) !== -1);
	}
	function matches(e, q) {
		if (!q) return true;
		return [e.title, e.presenter, e.book, e.author, e.location, typeLabel(e.type)].join(' ').toLowerCase().indexOf(q) !== -1;
	}
	function chapterFor(e, date) {
		var hit = '';
		(e.readings || []).forEach(function (r) {
			if (r[0] <= date && daysBetween(r[0], date) <= 6) hit = r[1];
		});
		return hit;
	}

	function occurrences(from, to, q) {
		var out = [];
		q = (q || '').trim().toLowerCase();
		EVENTS.forEach(function (e) {
			if (!shown(e) || !matches(e, q)) return;
			if (e.repeat !== 'weekly') {
				if (e.date >= from && e.date <= to) out.push({ e: e, date: e.date, chapter: chapterFor(e, e.date) });
				return;
			}
			var days = e.days && e.days.length ? e.days : [dow(e.date)];
			var startWeek = monday(e.date);
			var interval = Math.max(1, e.interval || 1);
			var d = e.date > from ? e.date : from;
			var end = e.until && e.until < to ? e.until : to;
			for (; d <= end; d = addDays(d, 1)) {
				if (days.indexOf(dow(d)) === -1) continue;
				if ((daysBetween(startWeek, monday(d)) / 7) % interval !== 0) continue;
				if (e.skip && e.skip.indexOf(d) !== -1) continue;
				out.push({ e: e, date: d, chapter: chapterFor(e, d) });
			}
		});
		out.sort(function (a, b) {
			return a.date < b.date ? -1 : a.date > b.date ? 1 : (a.e.start || '').localeCompare(b.e.start || '') || a.e.title.localeCompare(b.e.title);
		});
		return out;
	}
	function byDate(list) {
		var map = {};
		list.forEach(function (o) { (map[o.date] = map[o.date] || []).push(o); });
		return map;
	}
	function isPast(o) {
		if (o.date !== TODAY) return o.date < TODAY;
		return !!o.e.start && NOW.min !== null && endMin(o.e) <= NOW.min;
	}

	/**
	 * Title + second line. "BioCharger Community Session: Lyme Stack" → "BioCharger – Lyme Stack"
	 * (lead "BioCharger", name "Lyme Stack"; the month view only has room for the name).
	 */
	function labels(o) {
		var e = o.e;
		var sub = e.type === 'book-club' ? (o.chapter || e.book || '') : (e.presenter || '');
		if (e.type === 'biocharger' && e.short) return { title: 'BioCharger – ' + e.short, lead: 'BioCharger', name: e.short, sub: sub };
		var title = e.title;
		if (e.short) {
			title = e.short;
			if (!sub) sub = typeLabel(e.type);
		}
		return { title: title, lead: '', name: title, sub: sub };
	}

	/* ---------- DOM helper ---------- */
	function h(tag, attrs, kids) {
		var el = document.createElement(tag);
		Object.keys(attrs || {}).forEach(function (k) {
			var v = attrs[k];
			if (v === null || v === undefined || v === false) return;
			if (k === 'class') el.className = v;
			else if (k === 'text') el.textContent = v;
			else if (k === 'html') el.innerHTML = v;
			else if (k.slice(0, 2) === 'on') el.addEventListener(k.slice(2), v);
			else if (k === 'style') el.style.cssText = v;
			else el.setAttribute(k, v === true ? '' : v);
		});
		(kids || []).forEach(function (c) { if (c) el.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); });
		return el;
	}
	function fill(box, kids) {
		box.innerHTML = '';
		kids.forEach(function (k) { if (k) box.appendChild(k); });
	}
	function cvar(c) { return '--hx-cc-c:' + c; }

	/* ---------- shell (built once; the boxes are refilled on every change) ---------- */
	var miniBox = h('div', { class: 'hx-cc__minibox' });
	var legendBox = h('div', { class: 'hx-cc__legendbox' });
	var mainBox = h('div', { class: 'hx-cc__main' });
	var upBox = h('div', { class: 'hx-cc__upbox' });
	var searchInput = h('input', {
		type: 'search', class: 'hx-cc__search', placeholder: 'Search events', 'aria-label': 'Search events', autocomplete: 'off',
		oninput: function () { state.q = searchInput.value; render(); }
	});
	var dateInput = h('input', {
		type: 'date', class: 'hx-cc__goto', 'aria-label': 'Go to date',
		onchange: function () { if (validDate(dateInput.value)) goTo(dateInput.value); }
	});
	root.innerHTML = '';
	root.appendChild(h('aside', { class: 'hx-cc__side', 'aria-label': 'Calendar filters' }, [
		miniBox,
		h('div', { class: 'hx-cc__tools' }, [searchInput, h('label', { class: 'hx-cc__goto-wrap' }, [h('span', { text: 'Go to date' }), dateInput])]),
		legendBox
	]));
	root.appendChild(mainBox);
	root.appendChild(upBox);
	if (CFG.editUrl) {
		root.appendChild(h('p', { class: 'hx-cc__admin' }, [h('a', { href: CFG.editUrl, text: 'Manage events in WordPress' })]));
	}

	/* ---------- navigation ---------- */
	function range() {
		var a = state.anchor;
		if (state.view === 'day') return [a, a];
		if (state.view === 'week') return [monday(a), addDays(monday(a), 6)];
		if (state.view === 'month') return [firstOfMonth(a), addDays(addMonths(a, 1), -1)];
		if (state.view === 'year') return [a.slice(0, 4) + '-01-01', a.slice(0, 4) + '-12-31'];
		return [a, addDays(a, SCHEDULE_DAYS - 1)];
	}
	function rangeTitle() {
		var r = range();
		if (state.view === 'day') return longDate(r[0]);
		if (state.view === 'month') return monthName(r[0]) + ' ' + r[0].slice(0, 4);
		if (state.view === 'year') return r[0].slice(0, 4);
		return spanTitle(r[0], r[1]);
	}
	function update() {
		state.mini = firstOfMonth(state.anchor);
		writeHash();
		render();
	}
	function move(dir) {
		var a = state.anchor;
		if (state.view === 'day') a = addDays(a, dir);
		else if (state.view === 'week') a = addDays(a, 7 * dir);
		else if (state.view === 'month') a = addMonths(a, dir);
		else if (state.view === 'year') a = addMonths(a, 12 * dir);
		else a = addDays(a, SCHEDULE_DAYS * dir);
		state.anchor = a;
		update();
	}
	function setView(v) {
		var r = range();
		if (TODAY >= r[0] && TODAY <= r[1]) state.anchor = TODAY; // leaving "this week/month/year" lands on today
		state.view = v;
		update();
	}
	function goTo(d, view) {
		state.anchor = d;
		if (view) state.view = view;
		else if (state.view === 'year') state.view = 'day';
		update();
	}
	function clearSearch() { state.q = ''; searchInput.value = ''; }

	/* ---------- render ---------- */
	function render() {
		NOW = clock();
		TODAY = NOW.date;
		var q = state.q.trim();
		fill(miniBox, [miniCalendar()]);
		fill(legendBox, [legend()]);
		fill(mainBox, [toolbar(!!q), q ? searchResults(q) : view()]);
		fill(upBox, [upcoming()]);
		if (document.activeElement !== dateInput) dateInput.value = state.anchor;
	}
	function view() {
		var r = range();
		if (state.view === 'day') return timeGrid([r[0]]);
		if (state.view === 'week') return weekView();
		if (state.view === 'month') return monthView();
		if (state.view === 'year') return yearView();
		return scheduleView();
	}

	function toolbar(searching) {
		var r = range();
		var unit = state.view === 'schedule' ? 'two weeks' : state.view;
		var kids = [];
		if (!searching) {
			kids.push(h('div', { class: 'hx-cc__nav' }, [
				h('button', { type: 'button', class: 'hx-cc__today', disabled: TODAY >= r[0] && TODAY <= r[1] && state.view !== 'schedule' || state.anchor === TODAY, onclick: function () { state.anchor = TODAY; update(); }, text: 'Today' }),
				h('button', { type: 'button', class: 'hx-cc__arrow', 'aria-label': 'Previous ' + unit, onclick: function () { move(-1); } }, [h('span', { 'aria-hidden': 'true', text: '‹' })]),
				h('button', { type: 'button', class: 'hx-cc__arrow', 'aria-label': 'Next ' + unit, onclick: function () { move(1); } }, [h('span', { 'aria-hidden': 'true', text: '›' })])
			]));
		}
		kids.push(h('h2', { class: 'hx-cc__range', 'aria-live': 'polite', text: searching ? 'Search results' : rangeTitle() }));
		kids.push(h('div', { class: 'hx-cc__views', role: 'group', 'aria-label': 'Calendar view' }, VIEWS.map(function (v) {
			var on = !searching && state.view === v[0];
			return h('button', {
				type: 'button',
				class: 'hx-cc__view' + (on ? ' is-on' : ''),
				'aria-pressed': on ? 'true' : 'false',
				title: v[1] + ' view (' + v[2] + ')',
				onclick: function () { clearSearch(); setView(v[0]); },
				text: v[1]
			});
		})));
		return h('div', { class: 'hx-cc__toolbar' }, kids);
	}

	/* ---------- small month grid (side calendar + year view) ---------- */
	function monthGrid(first, o) {
		var start = monday(first);
		var end = o.sixRows ? addDays(start, 41) : addDays(monday(addDays(addMonths(first, 1), -1)), 6);
		var grid = h('div', { class: 'hx-cc__mm-grid' });
		WEEK_ORDER.forEach(function (w) { grid.appendChild(h('span', { class: 'hx-cc__mm-wd', 'aria-hidden': 'true', text: WD_SHORT[w].slice(0, 2) })); });
		for (var d = start; d <= end; d = addDays(d, 1)) {
			var inMonth = d.slice(0, 7) === first.slice(0, 7);
			if (!inMonth && o.blankOut) { grid.appendChild(h('span', { class: 'hx-cc__mm-blank' })); continue; }
			grid.appendChild(monthGridDay(d, inMonth, o));
		}
		return grid;
	}
	function monthGridDay(d, inMonth, o) {
		var list = o.map ? (o.map[d] || []) : [];
		var kids = [h('span', { class: 'hx-cc__mm-num', text: String(dayNum(d)) })];
		if (list.length) {
			var seen = [];
			list.forEach(function (x) { var c = ec(x.e); if (seen.indexOf(c) === -1) seen.push(c); });
			kids.push(h('span', { class: 'hx-cc__mm-dots', 'aria-hidden': 'true' }, seen.slice(0, 4).map(function (c) { return h('i', { style: cvar(c) }); })));
		}
		return h('button', {
			type: 'button',
			class: 'hx-cc__mm-day' + (inMonth ? '' : ' is-out') + (d === TODAY ? ' is-today' : '') + (o.from && d >= o.from && d <= o.to ? ' is-range' : ''),
			'aria-label': longDate(d) + (list.length ? ', ' + list.length + (list.length === 1 ? ' event' : ' events') : ''),
			'aria-current': d === TODAY ? 'date' : null,
			onclick: function () { o.onDay(d); }
		}, kids);
	}

	function miniCalendar() {
		var r = range();
		var first = state.mini;
		function step(n) { state.mini = addMonths(state.mini, n); fill(miniBox, [miniCalendar()]); }
		return h('div', { class: 'hx-cc__mini' }, [
			h('div', { class: 'hx-cc__mini-head' }, [
				h('button', { type: 'button', class: 'hx-cc__mini-title', title: 'Open this month', onclick: function () { goTo(first, 'month'); }, text: monthName(first) + ' ' + first.slice(0, 4) }),
				h('button', { type: 'button', class: 'hx-cc__mini-arrow', 'aria-label': 'Previous month', onclick: function () { step(-1); } }, [h('span', { 'aria-hidden': 'true', text: '‹' })]),
				h('button', { type: 'button', class: 'hx-cc__mini-arrow', 'aria-label': 'Next month', onclick: function () { step(1); } }, [h('span', { 'aria-hidden': 'true', text: '›' })])
			]),
			monthGrid(first, { sixRows: true, from: state.view === 'year' ? '' : r[0], to: r[1], onDay: function (d) { goTo(d); } })
		]);
	}

	/* ---------- calendars + treatments (checkboxes; chips on small screens) ---------- */
	function legend() {
		var allOn = state.active.length === TYPE_KEYS.length && !state.hide.length;
		function box(label, c, on, toggle, only) {
			return h('li', {}, [h('label', { class: 'hx-cc__cal' + (on ? ' is-on' : ''), style: cvar(c) }, [
				h('input', { type: 'checkbox', checked: on, onchange: toggle }),
				h('span', { class: 'hx-cc__cal-text', text: label }),
				only ? h('button', { type: 'button', class: 'hx-cc__only', 'aria-label': 'Show only ' + label, onclick: function (ev) { ev.preventDefault(); only(); }, text: 'Only' }) : null
			])]);
		}
		function done() { writeHash(); render(); }

		var types = h('ul', { class: 'hx-cc__cals' });
		TYPE_KEYS.forEach(function (k) {
			var on = state.active.indexOf(k) !== -1;
			types.appendChild(box(TYPES[k].plural, TYPES[k].color, on, function () {
				state.active = on ? state.active.filter(function (x) { return x !== k; }) : TYPE_KEYS.filter(function (x) { return x === k || state.active.indexOf(x) !== -1; });
				done();
			}, function () { state.active = [k]; state.hide = []; done(); }));
		});

		var kids = [
			h('div', { class: 'hx-cc__legend-head' }, [
				h('h3', { class: 'hx-cc__legend-title', text: 'Calendars' }),
				allOn ? null : h('button', { type: 'button', class: 'hx-cc__link', onclick: function () { state.active = TYPE_KEYS.slice(); state.hide = []; done(); }, text: 'Show all' })
			]),
			types
		];

		if (GROUPS.length) {
			var treatments = h('ul', { class: 'hx-cc__cals' });
			GROUPS.forEach(function (g) {
				var typeOn = state.active.indexOf(g.type) !== -1;
				var on = typeOn && state.hide.indexOf(g.key) === -1;
				var siblings = GROUPS.filter(function (x) { return x.type === g.type; }).map(function (x) { return x.key; });
				function only() {
					if (!typeOn) state.active = TYPE_KEYS.filter(function (x) { return x === g.type || state.active.indexOf(x) !== -1; });
					state.hide = state.hide.filter(function (x) { return siblings.indexOf(x) === -1; }).concat(siblings.filter(function (x) { return x !== g.key; }));
					done();
				}
				treatments.appendChild(box(g.label, g.color, on, function () {
					if (!typeOn) return only(); // the whole calendar was off: turn it on with just this treatment
					state.hide = on ? state.hide.concat(g.key) : state.hide.filter(function (x) { return x !== g.key; });
					if (siblings.every(function (x) { return state.hide.indexOf(x) !== -1; })) { // none left: the calendar itself goes off
						state.hide = state.hide.filter(function (x) { return siblings.indexOf(x) === -1; });
						state.active = state.active.filter(function (x) { return x !== g.type; });
					}
					done();
				}, only));
			});
			kids.push(h('h3', { class: 'hx-cc__legend-title hx-cc__legend-title--sub', text: 'BioCharger treatments' }));
			kids.push(treatments);
		}
		return h('div', { class: 'hx-cc__legend' }, kids);
	}

	/* ---------- event buttons ---------- */
	function chip(o, wide) { // one line: month cell, all-day row
		var e = o.e;
		var l = labels(o);
		return h('button', {
			type: 'button',
			class: 'hx-cc__chip' + (isPast(o) ? ' is-past' : ''),
			style: cvar(ec(e)),
			title: l.title + ' · ' + timeRange(e),
			onclick: function () { openDialog(o); }
		}, [
			e.start ? h('span', { class: 'hx-cc__chip-time', text: timeLabel(e.start).replace(':00', '').replace(' ', '').toLowerCase() }) : null,
			h('span', { class: 'hx-cc__chip-title', text: wide ? l.title : l.name })
		]);
	}
	function row(o) { // list line: schedule, search results, "+N more"
		var e = o.e;
		var l = labels(o);
		return h('button', { type: 'button', class: 'hx-cc__row' + (isPast(o) ? ' is-past' : ''), style: cvar(ec(e)), onclick: function () { openDialog(o); } }, [
			h('span', { class: 'hx-cc__row-bar', 'aria-hidden': 'true' }),
			h('span', { class: 'hx-cc__row-time', text: timeRange(e) }),
			h('span', { class: 'hx-cc__row-body' }, [
				h('span', { class: 'hx-cc__row-title', text: l.title }),
				l.sub ? h('span', { class: 'hx-cc__row-sub', text: l.sub }) : null
			])
		]);
	}
	function empty(text) { return h('p', { class: 'hx-cc__empty', text: text }); }

	/* ---------- day + week: time grid ---------- */
	function weekView() {
		var start = monday(state.anchor);
		var days = [];
		for (var i = 0; i < 7; i++) days.push(addDays(start, i));
		return timeGrid(days, true);
	}

	/** Side-by-side columns for events that overlap. */
	function layout(items) {
		items.sort(function (a, b) { return a.s - b.s || b.en - a.en; });
		var cluster = [], ends = [], clusterEnd = -1;
		function flush() { cluster.forEach(function (it) { it.cols = ends.length; }); cluster = []; ends = []; }
		items.forEach(function (it) {
			if (cluster.length && it.s >= clusterEnd) flush();
			var c = 0;
			while (c < ends.length && ends[c] > it.s) c++;
			ends[c] = it.en;
			it.col = c;
			cluster.push(it);
			clusterEnd = Math.max(clusterEnd, it.en);
		});
		flush();
		return items;
	}

	function timeGrid(days, isWeek) {
		var map = byDate(occurrences(days[0], days[days.length - 1]));
		// Sundays are closed: show the column only when something is on.
		if (isWeek && !map[days[6]]) days = days.slice(0, 6);
		var lo = 9 * 60, hi = 17 * 60, anyAllDay = false;
		days.forEach(function (d) {
			(map[d] || []).forEach(function (o) {
				if (!o.e.start) { anyAllDay = true; return; }
				lo = Math.min(lo, mins(o.e.start));
				hi = Math.max(hi, endMin(o.e));
			});
		});
		var h0 = Math.floor(lo / 60), h1 = Math.ceil(hi / 60);
		var px = function (m) { return (m - h0 * 60) / 60 * HOUR_PX; };

		var head = h('div', { class: 'hx-cc__tg-row hx-cc__tg-head' }, [h('div', { class: 'hx-cc__tg-corner', text: tzShort() })]);
		var allday = h('div', { class: 'hx-cc__tg-row hx-cc__tg-allday' }, [h('div', { class: 'hx-cc__tg-corner', text: 'All day' })]);
		var hours = h('div', { class: 'hx-cc__tg-hours', 'aria-hidden': 'true' });
		for (var hh = h0; hh < h1; hh++) hours.appendChild(h('span', { style: 'top:' + (hh - h0) * HOUR_PX + 'px', text: hourLabel(hh) }));
		var body = h('div', { class: 'hx-cc__tg-row hx-cc__tg-body', style: 'height:' + (h1 - h0) * HOUR_PX + 'px' }, [hours]);

		days.forEach(function (d) {
			var list = map[d] || [];
			var cls = (d === TODAY ? ' is-today' : '') + (d < TODAY ? ' is-past' : '');
			head.appendChild(h('div', { class: 'hx-cc__tg-day' + cls }, [h('button', {
				type: 'button', class: 'hx-cc__tg-daybtn', disabled: !isWeek,
				'aria-label': longDate(d) + (isWeek ? '. Open day' : ''), 'aria-current': d === TODAY ? 'date' : null,
				onclick: function () { goTo(d, 'day'); }
			}, [
				h('span', { class: 'hx-cc__tg-name', text: WD_SHORT[dow(d)] }),
				h('span', { class: 'hx-cc__tg-num', text: String(dayNum(d)) })
			])]));

			allday.appendChild(h('div', { class: 'hx-cc__tg-cell' }, list.filter(function (o) { return !o.e.start; }).map(function (o) { return chip(o, !isWeek); })));

			var col = h('div', { class: 'hx-cc__tg-col' + cls, role: 'list', 'aria-label': longDate(d) });
			layout(list.filter(function (o) { return o.e.start; }).map(function (o) { return { o: o, s: mins(o.e.start), en: endMin(o.e) }; })).forEach(function (it) {
				var e = it.o.e;
				var l = labels(it.o);
				var w = 100 / it.cols;
				col.appendChild(h('div', { role: 'listitem' }, [h('button', {
					type: 'button',
					class: 'hx-cc__tev' + (it.en - it.s < 30 ? ' is-short' : '') + (isPast(it.o) ? ' is-past' : ''),
					style: cvar(ec(e)) + ';top:' + px(it.s) + 'px;height:' + Math.max(22, px(it.en) - px(it.s)) + 'px;left:' + it.col * w + '%;width:' + w + '%',
					title: l.title + ' · ' + timeRange(e),
					onclick: function () { openDialog(it.o); }
				}, [
					// "BioCharger – " + the name kept whole: a narrow column breaks the line before the name, never inside it
					l.lead ? h('span', { class: 'hx-cc__tev-title' }, [l.lead + ' – ', h('span', { class: 'hx-cc__nw', text: l.name })]) : h('span', { class: 'hx-cc__tev-title', text: l.title }),
					h('span', { class: 'hx-cc__tev-time', text: isWeek ? tightRange(e) : timeRange(e) }),
					l.sub && it.cols === 1 && !isWeek ? h('span', { class: 'hx-cc__tev-sub', text: l.sub }) : null
				])]));
			});
			if (d === TODAY && NOW.min !== null) {
				col.appendChild(h('span', { class: 'hx-cc__now', 'aria-hidden': 'true', 'data-h0': h0, 'data-h1': h1, style: nowStyle(h0, h1) }));
			}
			body.appendChild(col);
		});

		var any = days.some(function (d) { return (map[d] || []).length; });
		return h('div', { class: 'hx-cc__tg' + (isWeek ? ' hx-cc__tg--week' : ' hx-cc__tg--day'), style: '--hx-cc-cols:' + days.length + ';--hx-cc-hour:' + HOUR_PX + 'px' }, [
			h('div', { class: 'hx-cc__tg-in' }, [head, anyAllDay ? allday : null, body]),
			any ? null : empty(isWeek ? 'No events this week.' : 'No events on this day.')
		]);
	}
	function nowStyle(h0, h1) {
		var inside = NOW.min !== null && NOW.min >= h0 * 60 && NOW.min <= h1 * 60;
		return inside ? 'top:' + (NOW.min - h0 * 60) / 60 * HOUR_PX + 'px' : 'display:none';
	}

	/* ---------- month ---------- */
	function monthView() {
		var first = firstOfMonth(state.anchor);
		var start = monday(first);
		var end = addDays(monday(addDays(addMonths(first, 1), -1)), 6);
		var map = byDate(occurrences(start, end));
		var grid = h('div', { class: 'hx-cc__month', role: 'grid', 'aria-label': rangeTitle() });
		var head = h('div', { class: 'hx-cc__month-head', role: 'row' });
		WEEK_ORDER.forEach(function (w) { head.appendChild(h('span', { role: 'columnheader', text: WD_SHORT[w] })); });
		grid.appendChild(head);
		var body = h('div', { class: 'hx-cc__month-body' });
		for (var d = start; d <= end; d = addDays(d, 1)) body.appendChild(monthCell(d, map[d] || [], d.slice(0, 7) === first.slice(0, 7)));
		grid.appendChild(body);
		return grid;
	}
	function monthCell(d, list, inMonth) {
		var cell = h('div', { role: 'gridcell', class: 'hx-cc__cell' + (inMonth ? '' : ' is-out') + (d === TODAY ? ' is-today' : '') });
		cell.appendChild(h('button', {
			type: 'button', class: 'hx-cc__cell-num',
			'aria-label': longDate(d) + (list.length ? ', ' + list.length + (list.length === 1 ? ' event' : ' events') : '') + '. Open day',
			'aria-current': d === TODAY ? 'date' : null,
			onclick: function () { goTo(d, 'day'); },
			text: (dayNum(d) === 1 ? monthName(d).slice(0, 3) + ' ' : '') + dayNum(d)
		}));
		if (!list.length) return cell;
		var visible = list.length > MONTH_MAX ? list.slice(0, MONTH_MAX - 1) : list;
		var ul = h('ul', { class: 'hx-cc__cell-list' });
		visible.forEach(function (o) { ul.appendChild(h('li', {}, [chip(o, false)])); });
		if (visible.length < list.length) {
			ul.appendChild(h('li', {}, [h('button', { type: 'button', class: 'hx-cc__more', onclick: function () { openDay(d, list); }, text: '+' + (list.length - visible.length) + ' more' })]));
		}
		cell.appendChild(ul);
		// Small screens: coloured dots instead of the list; tap = that day's events.
		var seen = [];
		list.forEach(function (o) { var c = ec(o.e); if (seen.indexOf(c) === -1) seen.push(c); });
		cell.appendChild(h('button', { type: 'button', class: 'hx-cc__cell-dots', 'aria-label': list.length + ' events on ' + longDate(d), onclick: function () { openDay(d, list); } },
			seen.slice(0, 6).map(function (c) { return h('i', { style: cvar(c) }); })));
		return cell;
	}

	/* ---------- year ---------- */
	function yearView() {
		var y = state.anchor.slice(0, 4);
		var map = byDate(occurrences(y + '-01-01', y + '-12-31'));
		var grid = h('div', { class: 'hx-cc__year' });
		for (var m = 1; m <= 12; m++) {
			(function (first) {
				grid.appendChild(h('section', { class: 'hx-cc__year-month' + (first.slice(0, 7) === TODAY.slice(0, 7) ? ' is-current' : '') }, [
					h('button', { type: 'button', class: 'hx-cc__year-title', onclick: function () { goTo(first, 'month'); }, text: monthName(first) }),
					monthGrid(first, { blankOut: true, map: map, onDay: function (d) { goTo(d, 'day'); } })
				]));
			})(y + '-' + pad(m) + '-01');
		}
		return grid;
	}

	/* ---------- schedule + search results ---------- */
	function dayList(list, none) {
		if (!list.length) return h('div', { class: 'hx-cc__sched' }, [empty(none)]);
		var map = byDate(list);
		var box = h('div', { class: 'hx-cc__sched' });
		Object.keys(map).sort().forEach(function (d) {
			var ul = h('ul', { class: 'hx-cc__sched-list' });
			map[d].forEach(function (o) { ul.appendChild(h('li', {}, [row(o)])); });
			box.appendChild(h('section', { class: 'hx-cc__sched-day' + (d === TODAY ? ' is-today' : ''), 'aria-label': longDate(d) }, [
				h('button', { type: 'button', class: 'hx-cc__sched-date', 'aria-label': longDate(d) + '. Open day', onclick: function () { clearSearch(); goTo(d, 'day'); } }, [
					h('span', { class: 'hx-cc__sched-num', text: String(dayNum(d)) }),
					h('span', { class: 'hx-cc__sched-wd', text: (d === TODAY ? 'Today · ' : '') + WD_SHORT[dow(d)] + ', ' + monthName(d).slice(0, 3) })
				]),
				ul
			]));
		});
		return box;
	}
	function scheduleView() {
		var r = range();
		return dayList(occurrences(r[0], r[1]), 'No events between ' + spanTitle(r[0], r[1]) + '.');
	}
	function searchResults(q) {
		var list = occurrences(TODAY, addDays(TODAY, SEARCH_DAYS - 1), q);
		var box = dayList(list, 'Nothing in the next ' + SEARCH_DAYS + ' days matches your search.');
		box.insertBefore(h('p', { class: 'hx-cc__found' }, [
			list.length + (list.length === 1 ? ' event' : ' events') + ' in the next ' + SEARCH_DAYS + ' days for “' + q + '”. ',
			h('button', { type: 'button', class: 'hx-cc__link', onclick: function () { clearSearch(); render(); }, text: 'Clear search' })
		]), box.firstChild);
		return box;
	}

	/** "Coming up": the next special events (everything but the daily BioCharger sessions). */
	function upcoming() {
		var list = occurrences(TODAY, addDays(TODAY, 90)).filter(function (o) { return o.e.type !== 'biocharger'; });
		var seen = {};
		list = list.filter(function (o) { // a weekly event shows its next meeting only
			if (o.e.repeat === 'weekly') { if (seen[o.e.id]) return false; seen[o.e.id] = true; }
			return true;
		}).slice(0, 6);
		if (!list.length) return null;
		var ul = h('ul', { class: 'hx-cc__up-list' });
		list.forEach(function (o) {
			var e = o.e;
			var detail = [];
			if (e.type === 'book-club') {
				if (e.book) detail.push(e.book + (e.author ? ' by ' + e.author : ''));
				if (o.chapter) detail.push('This week: ' + o.chapter);
			}
			if (e.presenter) detail.push(e.presenter);
			ul.appendChild(h('li', {}, [h('button', { type: 'button', class: 'hx-cc__up', style: cvar(ec(e)), onclick: function () { openDialog(o); } }, [
				h('span', { class: 'hx-cc__up-date' }, [
					h('span', { class: 'hx-cc__up-month', text: monthName(o.date).slice(0, 3) }),
					h('span', { class: 'hx-cc__up-day', text: String(dayNum(o.date)) })
				]),
				h('span', { class: 'hx-cc__up-body' }, [
					h('span', { class: 'hx-cc__up-type', text: typeLabel(e.type) }),
					h('span', { class: 'hx-cc__up-title', text: e.title }),
					h('span', { class: 'hx-cc__up-meta', text: WD_LONG[dow(o.date)] + ' · ' + timeRange(e) + (detail.length ? ' · ' + detail.join(' · ') : '') })
				])
			])]));
		});
		return h('section', { class: 'hx-cc__upcoming', 'aria-labelledby': 'hx-cc-up-h' }, [
			h('h2', { class: 'hx-cc__up-heading', id: 'hx-cc-up-h', text: 'Coming up' }),
			ul
		]);
	}

	/* ---------- dialogs ---------- */
	function showDialog(c, kids) {
		var inner = dialog.querySelector('.hx-cc__dialog-inner');
		inner.style.setProperty('--hx-cc-c', c);
		dialog.style.setProperty('--hx-cc-c', c);
		fill(inner, [h('button', { type: 'button', class: 'hx-cc__close', 'aria-label': 'Close', onclick: closeDialog }, [h('span', { 'aria-hidden': 'true', text: '×' })])].concat(kids));
		if (dialog.open) return;
		if (typeof dialog.showModal === 'function') dialog.showModal();
		else dialog.setAttribute('open', '');
	}
	function closeDialog() {
		if (typeof dialog.close === 'function') dialog.close();
		else dialog.removeAttribute('open');
	}
	dialog.addEventListener('click', function (ev) { if (ev.target === dialog) closeDialog(); }); // backdrop

	/** Everything on one day ("+N more" in the month view). */
	function openDay(d, list) {
		var ul = h('ul', { class: 'hx-cc__sched-list' });
		list.forEach(function (o) { ul.appendChild(h('li', {}, [row(o)])); });
		showDialog('var(--hx-gold)', [
			h('p', { class: 'hx-cc__dialog-type', text: list.length + (list.length === 1 ? ' event' : ' events') }),
			h('h2', { class: 'hx-cc__dialog-title', id: 'hx-cc-dialog-title', text: longDate(d) }),
			ul,
			h('div', { class: 'hx-cc__actions' }, [h('button', { type: 'button', class: 'hx-btn hx-btn--ghost', onclick: function () { closeDialog(); goTo(d, 'day'); }, text: 'Open day view' })])
		]);
	}

	function openDialog(o) {
		var e = o.e;
		var rows = [];
		rows.push(['When', longDate(o.date) + ' · ' + timeRange(e)]);
		if (e.repeat === 'weekly') rows.push(['Repeats', repeatText(e)]);
		if (e.location) rows.push(['Where', e.location]);
		if (e.presenter) rows.push(['Presenter', e.presenter]);
		if (e.type === 'book-club') {
			rows.push(['Book', e.book ? e.book + (e.author ? ' by ' + e.author : '') : 'To be announced']);
			if (o.chapter) rows.push(['This week', o.chapter]);
		}
		var dl = h('dl', { class: 'hx-cc__facts' });
		rows.forEach(function (r) { dl.appendChild(h('dt', { text: r[0] })); dl.appendChild(h('dd', { text: r[1] })); });

		var actions = h('div', { class: 'hx-cc__actions' });
		if (e.link) actions.appendChild(h('a', { class: 'hx-btn hx-btn--gold', href: e.link, target: /^https?:/.test(e.link) && e.link.indexOf(location.host) === -1 ? '_blank' : null, rel: 'noopener', text: e.linkLabel || 'RSVP' }));
		actions.appendChild(h('a', { class: 'hx-btn hx-btn--ghost', href: googleUrl(o), target: '_blank', rel: 'noopener', text: 'Add to Google Calendar' }));
		actions.appendChild(h('button', { type: 'button', class: 'hx-cc__link', onclick: function () { downloadIcs(o); }, text: 'Apple / Outlook (.ics)' }));
		var only = e.group ? e.short : typePlural(e.type);
		actions.appendChild(h('button', {
			type: 'button', class: 'hx-cc__link',
			onclick: function () {
				state.active = [e.type];
				state.hide = e.group ? GROUPS.filter(function (g) { return g.type === e.type && g.key !== e.group; }).map(function (g) { return g.key; }) : [];
				clearSearch();
				closeDialog();
				update();
			},
			text: 'Show only ' + only
		}));

		showDialog(ec(e), [
			h('p', { class: 'hx-cc__dialog-type' }, [h('span', { class: 'hx-cc__dot', 'aria-hidden': 'true' }), typeLabel(e.type)]),
			h('h2', { class: 'hx-cc__dialog-title', id: 'hx-cc-dialog-title', text: e.type === 'biocharger' ? labels(o).title : e.title }),
			dl,
			e.html && e.html.replace(/<[^>]*>/g, '').trim() ? h('div', { class: 'hx-cc__desc', html: e.html }) : null,
			actions
		]);
	}

	function repeatText(e) {
		var days = (e.days && e.days.length ? e.days : [dow(e.date)]).slice().sort(function (a, b) { return ((a + 6) % 7) - ((b + 6) % 7); });
		var names = days.map(function (d) { return WD_LONG[d]; });
		var list = names.length > 1 ? names.slice(0, -1).join(', ') + ' and ' + names[names.length - 1] : names[0];
		return (e.interval > 1 ? 'Every ' + e.interval + ' weeks on ' : 'Every ') + list + (e.until ? ' until ' + shortDate(e.until) + ', ' + e.until.slice(0, 4) : '');
	}

	/* ---------- add to calendar (this one occurrence) ---------- */
	function plainDesc(o) {
		var e = o.e;
		var desc = (e.html || '').replace(/<\/p>/g, '\n').replace(/<[^>]*>/g, '').trim();
		if (e.type === 'book-club' && (e.book || o.chapter)) desc = [e.book ? 'Book: ' + e.book + (e.author ? ' by ' + e.author : '') : '', o.chapter ? 'This week: ' + o.chapter : '', desc].filter(Boolean).join('\n');
		return desc;
	}
	function stamps(o) { // [start, end, allDay]
		var e = o.e;
		var d = o.date.replace(/-/g, '');
		if (!e.start) return [d, addDays(o.date, 1).replace(/-/g, ''), true];
		var endT = e.end && e.end > e.start ? e.end : addMinutes(e.start, DEFAULT_MIN);
		return [d + 'T' + e.start.replace(':', '') + '00', d + 'T' + endT.replace(':', '') + '00', false];
	}
	function googleUrl(o) {
		var e = o.e;
		var s = stamps(o);
		var q = ['action=TEMPLATE', 'text=' + encodeURIComponent(e.title), 'dates=' + s[0] + '/' + s[1]];
		if (!s[2] && /\//.test(TZ)) q.push('ctz=' + encodeURIComponent(TZ));
		var desc = plainDesc(o);
		if (desc) q.push('details=' + encodeURIComponent(desc));
		if (e.location) q.push('location=' + encodeURIComponent(e.location));
		return 'https://calendar.google.com/calendar/render?' + q.join('&');
	}
	function icsText(s) { return String(s || '').replace(/\\/g, '\\\\').replace(/\n/g, '\\n').replace(/([,;])/g, '\\$1'); }
	function downloadIcs(o) {
		var e = o.e;
		var s = stamps(o);
		var lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Helixona//Community Calendar//EN', 'CALSCALE:GREGORIAN', 'BEGIN:VEVENT',
			'UID:hx-' + e.id + '-' + o.date.replace(/-/g, '') + '@' + (CFG.site || 'helixona.com'),
			'DTSTAMP:' + new Date().toISOString().replace(/[-:]/g, '').replace(/\.\d+/, '')];
		var tz = s[2] ? ';VALUE=DATE' : (/\//.test(TZ) ? ';TZID=' + TZ : '');
		lines.push('DTSTART' + tz + ':' + s[0]);
		lines.push('DTEND' + tz + ':' + s[1]);
		var desc = plainDesc(o);
		lines.push('SUMMARY:' + icsText(e.title));
		if (desc) lines.push('DESCRIPTION:' + icsText(desc));
		if (e.location) lines.push('LOCATION:' + icsText(e.location));
		lines.push('URL:' + location.href.split('#')[0]);
		lines.push('END:VEVENT', 'END:VCALENDAR');
		var blob = new Blob([lines.join('\r\n') + '\r\n'], { type: 'text/calendar;charset=utf-8' });
		var a = h('a', { href: URL.createObjectURL(blob), download: (e.title.replace(/[^\w]+/g, '-').replace(/^-|-$/g, '').toLowerCase() || 'event') + '-' + o.date + '.ics' });
		document.body.appendChild(a);
		a.click();
		setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 0);
	}

	/* ---------- keyboard (only with the focus inside the calendar) ---------- */
	root.addEventListener('keydown', function (ev) {
		if (ev.ctrlKey || ev.metaKey || ev.altKey || ev.defaultPrevented) return;
		var t = ev.target;
		if (t && /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName)) return;
		var k = (ev.key || '').toLowerCase();
		var hit = VIEWS.filter(function (v) { return v[2].toLowerCase() === k; })[0];
		var before = document.activeElement;
		if (hit) { clearSearch(); setView(hit[0]); }
		else if (k === 't') { state.anchor = TODAY; update(); }
		else if (k === 'j' || k === 'n') move(1);
		else if (k === 'k' || k === 'p') move(-1);
		else return;
		ev.preventDefault();
		if (!root.contains(before) || !document.body.contains(before)) { // the focused button was redrawn: keep the keys working
			var on = mainBox.querySelector('.hx-cc__view.is-on') || mainBox.querySelector('.hx-cc__view');
			if (on) on.focus();
		}
	});

	/* ---------- go ---------- */
	readHash();
	state.mini = firstOfMonth(state.anchor);
	window.addEventListener('hashchange', function () {
		state.view = DEFAULT_VIEW; state.anchor = TODAY; state.active = TYPE_KEYS.slice(); state.hide = [];
		readHash();
		state.mini = firstOfMonth(state.anchor);
		render();
	});
	setInterval(function () { // the current-time line; a new day redraws everything
		var n = clock();
		if (n.date !== TODAY) { if (!dialog.open) render(); return; }
		NOW = n;
		Array.prototype.forEach.call(root.querySelectorAll('.hx-cc__now'), function (el) {
			el.style.cssText = nowStyle(+el.getAttribute('data-h0'), +el.getAttribute('data-h1'));
		});
	}, 60000);
	render();
})();
