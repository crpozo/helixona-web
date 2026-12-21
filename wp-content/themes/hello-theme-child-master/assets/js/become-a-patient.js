/* Helixona – Become a Patient / Book a Treatment (Dev Spec v1, Oct 29 2026).
   Screen 00 → Chronic A1–A8 (inquiry for human review, never a booking) or Health
   Optimization: H1 catalog → H5 time → B1 details → B2 consent → B3 note → B4 confirm,
   or provider-guided H9 → contact → H10 (PPO review or card hold) → survey link.
   #book-a-treatment opens straight on H1 (Individual Therapies). Catalog in
   become-a-patient-catalog.js; data handling in become-a-patient-api.js: contact details
   to WordPress, health answers only to AWS, card data never leaves the page.
   No console output, no storage. */
(function () {
	'use strict';

	var root = document.querySelector('.hxp');
	var shell = root && root.querySelector('[data-hxp-shell]');
	var CAT = window.HxCatalog;
	if (!shell || !CAT) { return; }

	var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

	var HEADINGS = {
		path: 'What Brings You to Helixona?', a1: 'Healing Is a Team Effort', a2: 'Are You Ready to Take an Active Role in Your Recovery?',
		a3: "Let's Make Sure Your Care Is Accessible", a4: "Let's Review Your Insurance", a5: 'Just a Few More Details',
		a7: "Let's Help You Find the Right Care", a8: "Let's Review Your Care Options", a8h: "Let's Review Your Care Options",
		h1: 'How Would You Like to Experience Helixona?', h5: "Let's Find a Time That Works for You",
		b1: 'Your Details', b2: 'Informed Consent', b3: 'Anything We Should Know?', b4: 'Review and Confirm',
		h9: "Let's Explore Your Health Goals", contact: "First, let's get to know you.", h10: 'How Would You Like to Cover Your Visit?'
	};
	var NEXT_LABEL = { a5: 'Submit My Inquiry', h1: 'Continue to Scheduling', b4: 'Confirm Booking' };
	var CAT_INTRO = {
		experience: 'Explore thoughtfully paired experiences designed to make time for yourself at Helixona. Select an experience to view what is included, approximate duration, preparation, and availability.',
		individual: 'Choose an eligible individual therapy. Bundle options appear alongside the single session so you can choose what works for you.',
		bundle: 'Enjoy more visits with a multi-session bundle. Select a bundle, then book your first eligible appointment. You can plan the remaining sessions later.'
	};
	var WINDOWS = { early: [8, 0], morning: [10, 0], afternoon: [13, 30], late: [16, 0] };
	var WINDOW_ORDER = ['early', 'morning', 'afternoon', 'late'];
	var WALLET = { apple_pay: 'Apple Pay', google_pay: 'Google Pay' };

	var s = {
		step: 'path', entry: 'patient', path: null, ho: 'direct',
		readiness: null, zip: '', transport: null, payer: null, cashPay: false, files: {}, uploaded: {},
		first: '', last: '', email: '', phone: '', dob: '', address: '',
		payMethod: 'card', cardName: '', card: '', exp: '', cvc: '', billingZip: '', saveCard: false,
		tab: null, query: '', item: null, sessions: 1,
		slot: null, assist: false, calendar: false, prefDays: [], prefWindows: [], prefDate: '', filtered: false,
		consents: {}, signature: false, signName: '', esign: false, occasion: '', policy: false,
		hoGoal: null, hoInterest: null, hoAttend: null, payment: null,
		touched: {}, attempted: {}, submitting: false, error: null, done: null, reference: '',
		sched: null, schedMode: 'intro', schedTried: false // chronic thank-you: screening call within 7 days
	};

	var $ = function (sel, ctx) { return (ctx || shell).querySelector(sel); };
	var $$ = function (sel, ctx) { return (ctx || shell).querySelectorAll(sel); };
	var esc = function (t) { return String(t == null ? '' : t).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
	var money = function (c) { return c == null ? 'Price on request' : '$' + (c / 100).toLocaleString('en-US', { minimumFractionDigits: c % 100 ? 2 : 0 }); };

	/* ---- step configuration (a small state machine) ---- */
	function steps() {
		var list = s.entry === 'book' ? [] : ['path'];
		if (s.path === 'chronic') {
			list.push('a1', 'a2');
			if (s.readiness === 'office_visits_only') { list.push('a7'); }
			else {
				list.push('a3', 'a4');
				// Medi-Cal coverage → Medi-Cal note (end). HMO → HMO note; continues only with cash-pay.
				var note = MEDICAL_NOTE[s.payer] ? 'a8' : s.payer === 'hmo' ? 'a8h' : null;
				if (note) { list.push(note); }
				if (!note || (note === 'a8h' && s.cashPay)) { list.push('a5'); }
			}
		} else if (s.path === 'optimize' || s.entry === 'book') {
			if (s.ho === 'provider') { list.push('h9', 'contact', 'h10'); }
			else { list.push('h1', 'h5', 'b1', 'b2', 'b3', 'b4'); }
		}
		return list;
	}
	var MEDICAL_NOTE = { medicare_medical: true, hmo_medical: true };
	var TERMINAL = { a7: true, a8: true, a8h: true }; // informational screens, no Continue button
	var SUBMIT = { a5: true, h10: true, b4: true };

	/* ---- selection helpers ---- */
	function item() { return s.item ? CAT.byId(s.item) : null; }
	function itemPrice() {
		var it = item();
		if (!it) { return null; }
		if (it.category === 'individual' && s.sessions > 1) {
			var opt = it.bundle_options.filter(function (o) { return o.sessions === s.sessions; })[0];
			return opt ? opt.price_cents : null;
		}
		return it.price_cents;
	}
	function itemLabel() {
		var it = item();
		if (!it) { return ''; }
		return it.name + (it.category === 'individual' && s.sessions > 1 ? ' · ' + s.sessions + ' sessions' : '');
	}
	function consentServices() {
		var it = item();
		if (!it) { return []; }
		return it.includes.length ? it.includes.map(function (id) { return CAT.byId(id); }).filter(Boolean) : [it];
	}

	/* ---- sample availability (ECW in production). Never Sunday. ---- */
	function isSunday(d) { return d.getDay() === 0; }
	function slotLabel(d) {
		return d.toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric' }) + ' · ' + d.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' });
	}
	function slots() {
		var out = [];
		var want = s.calendar ? 12 : 4;
		var days = s.filtered && s.prefDays.length ? s.prefDays.map(Number) : null;
		var wins = s.filtered && s.prefWindows.length ? s.prefWindows : null;
		var only = s.filtered && s.prefDate ? s.prefDate : null;
		var d = new Date();
		d.setHours(0, 0, 0, 0);
		if (only) { d = new Date(only + 'T00:00:00'); d.setDate(d.getDate() - 1); }
		for (var i = 0; i < 60 && out.length < want; i++) {
			d.setDate(d.getDate() + 1);
			if (isSunday(d)) { continue; } // hard rule: no Sunday appointments
			if (days && days.indexOf(d.getDay()) < 0) { continue; }
			if (only && i > 0) { break; }
			// Two sample openings per day, rotating through the windows.
			var pick = wins ? wins.slice() : [WINDOW_ORDER[i % 4], WINDOW_ORDER[(i + 2) % 4]];
			pick.sort(function (a, b) { return WINDOW_ORDER.indexOf(a) - WINDOW_ORDER.indexOf(b); });
			for (var w = 0; w < pick.length && out.length < want; w++) {
				var t = new Date(d);
				t.setHours(WINDOWS[pick[w]][0], WINDOWS[pick[w]][1]);
				out.push({ id: t.toISOString(), label: slotLabel(t) });
			}
		}
		return out;
	}

	/* ---- validation ---- */
	var emailOk = function () { return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(s.email.trim()); };
	/* US phone numbers only: 10 digits (a leading country code 1 is dropped), shown as (XXX) XXX-XXXX. */
	function phoneDigits(v) {
		var d = String(v || '').replace(/\D/g, '');
		if (d.length > 10 && d.charAt(0) === '1') { d = d.slice(1); }
		return d.slice(0, 10);
	}
	function formatPhone(v) {
		var d = phoneDigits(v);
		if (d.length < 4) { return d; }
		if (d.length < 7) { return '(' + d.slice(0, 3) + ') ' + d.slice(3); }
		return '(' + d.slice(0, 3) + ') ' + d.slice(3, 6) + '-' + d.slice(6);
	}
	var phoneOk = function () { return /^[2-9]\d{2}[2-9]\d{6}$/.test(phoneDigits(s.phone)); };
	function errors() {
		var e = {};
		if (!s.path) { e.path = true; }
		if (!s.first.trim()) { e.first = true; }
		if (!s.last.trim()) { e.last = true; }
		if (!emailOk()) { e.email = true; }
		if (!phoneOk()) { e.phone = true; }
		if (!s.dob) { e.dob = true; }
		if (s.address.trim().length < 5) { e.address = true; }
		if (!s.payMethod) { e.payMethod = true; }
		if (s.payMethod === 'card') { // wallets (Apple Pay / Google Pay) collect card details in their own sheet
			if (s.cardName.trim().length < 2) { e.cardName = true; }
			if (s.card.replace(/\D/g, '').length < 12 || !s.exp.trim() || !s.cvc.trim()) { e.card = true; }
			if (!/^\d{5}$/.test(s.billingZip.trim())) { e.billingZip = true; }
		}
		if (!s.readiness) { e.readiness = true; }
		if (!/^\d{5}$/.test(s.zip.trim())) { e.zip = true; }
		if (!s.transport) { e.transport = true; }
		if (!s.payer) { e.payer = true; }
		if (!s.item) { e.item = true; }
		if (!s.slot && !s.assist) { e.slot = true; }
		if (s.prefDate && isSunday(new Date(s.prefDate + 'T00:00:00'))) { e.prefDate = true; }
		if (consentServices().some(function (x) { return !s.consents[x.id]; })) { e.consent = true; }
		if (!s.signature && s.signName.trim().length < 2) { e.signature = true; }
		if (!s.esign) { e.esign = true; }
		if (!s.policy) { e.policy = true; }
		if (!s.hoGoal) { e.hoGoal = true; }
		if (!s.hoInterest) { e.hoInterest = true; }
		if (!s.hoAttend) { e.hoAttend = true; }
		if (!s.payment) { e.payment = true; }
		return e;
	}
	var PAY_FIELDS = ['payMethod', 'cardName', 'card', 'billingZip'];
	var STEP_FIELDS = {
		path: ['path'], a2: ['readiness'], a3: ['zip', 'transport'], a4: ['payer'],
		a5: ['first', 'last', 'email', 'phone'], h1: ['item'], h5: ['slot'],
		b1: ['first', 'last', 'email', 'phone', 'dob', 'address', 'zip'].concat(PAY_FIELDS), b2: ['consent', 'signature', 'esign'], b4: ['policy'],
		h9: ['hoGoal', 'hoInterest', 'hoAttend'], contact: ['first', 'last', 'email', 'phone'], h10: ['payment']
	};
	function stepFields(step) {
		var f = (STEP_FIELDS[step] || []).slice();
		if (step === 'h9' && s.hoInterest === 'therapies') { f = ['hoInterest']; }
		if (step === 'h10' && s.payment === 'card_hold') { f = f.concat(PAY_FIELDS); }
		return f;
	}
	function stepValid(step) {
		var e = errors();
		return stepFields(step).every(function (k) { return !e[k]; });
	}

	function go(step) {
		s.step = step;
		s.error = null;
		if (step === 'h1' && !s.tab) { s.tab = s.entry === 'book' ? 'individual' : 'experience'; }
		render(true);
	}

	function advance() {
		var list = steps();
		var i = list.indexOf(s.step);
		if (!stepValid(s.step)) {
			s.attempted[s.step] = true;
			render();
			return;
		}
		// H9: "Individual therapies or curated experiences" → direct selection, not the provider path.
		if (s.step === 'h9' && s.hoInterest === 'therapies') { s.ho = 'direct'; go('h1'); return; }
		if (SUBMIT[s.step]) { submit(); return; }
		if (i < list.length - 1) { go(list[i + 1]); }
	}

	/* ---- submission: only the branch the patient is on ---- */
	function submit() {
		var api = window.HxPatientAPI;
		var kind = s.path === 'chronic' && s.entry !== 'book' ? 'chronic' : s.ho === 'provider' ? 'provider' : 'booking';
		var path = kind === 'chronic' ? 'chronic' : kind === 'provider' ? 'ho-provider' : 'ho-therapies';
		var reference = api ? api.newReferenceId() : '';

		// Contact + logistics (no health details) → WordPress.
		var pii = {
			reference_id: reference,
			path: path,
			first_name: s.first.trim(), last_name: s.last.trim(), email: s.email.trim(), phone: formatPhone(s.phone),
			channels: [], times: [], provider: '', format: '',
			therapy: kind === 'booking' ? itemLabel() : '',
			payment_method: kind === 'booking' || s.payment === 'card_hold' ? s.payMethod : '', // method only, never card data
			save_card: (kind === 'booking' || s.payment === 'card_hold') && s.payMethod === 'card' && s.saveCard,
			slot: kind === 'booking' ? (s.assist ? 'Team to help schedule' : (slots().filter(function (x) { return x.id === s.slot; })[0] || {}).label || '') : ''
		};
		// Screening answers are health information → AWS only (skipped while the endpoint is off).
		var phi = null;
		if (kind === 'chronic') {
			phi = { reference_id: reference, readiness: s.readiness, zip: s.zip.trim(), transport: s.transport, payer: s.payer, cash_pay: s.payer === 'hmo' && s.cashPay, insurance_card: { front: !!s.uploaded.a5_front, back: !!s.uploaded.a5_back } };
		} else if (kind === 'provider') {
			phi = { reference_id: reference, goal: s.hoGoal, interest: s.hoInterest, attend: s.hoAttend, payment: s.payment, insurance_card: s.payment === 'ppo_review' ? { front: !!s.uploaded.h10_front, back: !!s.uploaded.h10_back } : null };
		} else {
			// Booking: address, consent record and e-signature go to secure storage only.
			phi = {
				reference_id: reference, dob: s.dob, address: s.address.trim(), zip: s.zip.trim(), booking_note: s.occasion.trim(),
				consent: {
					services: consentServices().map(function (x) { return { id: x.id, version: x.consent_version }; }),
					signed_at: new Date().toISOString(),
					signature_png: s.signature ? signPad.toDataURL('image/png') : '',
					typed_name: s.signature ? '' : s.signName.trim()
				}
			};
		}

		s.submitting = true;
		s.error = null;
		render();

		var finish = function () {
			s.submitting = false;
			s.done = kind;
			s.reference = reference;
			// Card fields are only part of the simulated checkout: clear them once done.
			s.card = ''; s.exp = ''; s.cvc = ''; s.cardName = ''; s.billingZip = '';
			$$('[data-hxp-input="card"],[data-hxp-input="exp"],[data-hxp-input="cvc"],[data-hxp-input="cardName"],[data-hxp-input="billingZip"]').forEach(function (el) { el.value = ''; });
			go('done');
			if (window.gtag) { window.gtag('event', 'become_a_patient_submit', { path: path }); } // path only, no personal data
		};
		var fail = function (msg) {
			s.submitting = false;
			s.error = msg || "We couldn't send your inquiry just now. Please try again in a moment.";
			render();
		};

		if (!api) { fail('Something went wrong. Please call (949) 257-2644.'); return; }
		if (root.getAttribute('data-mode') === 'mockup') {
			// Display-only mockup: payloads are built (structure ready) but nothing is sent anywhere.
			window.setTimeout(finish, 900);
			return;
		}

		(async function () {
			try {
				await api.sendPHIToAWS(phi, root.getAttribute('data-phi-endpoint') || '');
				var hp = $('[data-hxp-honeypot]');
				var res = await api.sendInquiry(root.getAttribute('data-ajax'), root.getAttribute('data-token'), hp ? hp.value : '', pii);
				if (!res || !res.success) {
					fail((res && res.data && res.data.message) || "We couldn't send your inquiry just now. Please try again in a moment.");
					return;
				}
				if (path !== 'chronic') { await api.sendHealthOptimizationPath(pii); }
				finish();
			} catch (err) {
				fail(err && err.message ? err.message + ' Please call (949) 257-2644.' : "We couldn't send your inquiry just now. Please try again in a moment.");
			}
		})();
	}

	/* ---- catalog (H1–H4) ---- */
	function matches(it, q) {
		if (!q) { return true; }
		var hay = [it.name, it.short_description].concat(it.includes.map(function (id) { var x = CAT.byId(id); return x ? x.name : ''; })).join(' ').toLowerCase();
		return q.split(/\s+/).every(function (w) { return hay.indexOf(w) >= 0; });
	}
	var TAG = { individual: 'Individual Therapy', experience: 'Curated Experience', bundle: 'Treatment Bundle' };

	/* What to expect + contraindications. Experiences and bundles use their included services. */
	function parts(it) {
		var inc = it.includes.length ? it.includes.map(function (id) { return CAT.byId(id); }).filter(Boolean) : [];
		return inc.length ? inc : [it];
	}
	function expectHtml(it) {
		var list = parts(it);
		if (list.length === 1) { return '<p>' + esc(list[0].what_to_expect) + '</p>'; }
		return list.map(function (x) { return '<p><strong>' + esc(x.name) + '.</strong> ' + esc(x.what_to_expect) + '</p>'; }).join('');
	}
	function contraList(it) {
		var seen = {};
		var out = [];
		parts(it).forEach(function (x) { (x.contraindications || []).forEach(function (c) { if (!seen[c]) { seen[c] = true; out.push(c); } }); });
		return out;
	}
	function contraHtml(it) {
		var list = contraList(it);
		if (!list.length) { return '<div class="hxp-contra"><span class="hxp-label">Contraindications</span><p>Contraindications for this service will appear here once confirmed by our medical team. If you are pregnant, have an implanted device or a serious medical condition, please ask our team before booking.</p></div>'; }
		return '<div class="hxp-contra"><span class="hxp-label">Contraindications</span><p>Please talk with our team before booking if any of the following apply to you:</p><ul>' +
			list.map(function (c) { return '<li>' + esc(c) + '</li>'; }).join('') + '</ul></div>';
	}

	function renderCatalog() {
		var q = s.query.trim().toLowerCase();
		var list = (q ? CAT.all : CAT[s.tab] || []).filter(function (it) { return it.active && matches(it, q); });
		var html = list.map(function (it) {
			var on = s.item === it.id;
			var price = money(it.price_cents);
			var meta = it.duration_minutes ? it.duration_minutes + ' min' : 'Duration TBC';
			var extra = '';
			if (it.category === 'experience' && it.compare_cents) {
				extra = '<span class="hxp-item__save">Individual total ' + money(it.compare_cents) + ' · save ' + money(it.compare_cents - it.price_cents) + '</span>';
			}
			if (it.category === 'bundle' && it.sessions && it.price_cents) {
				extra = '<span class="hxp-item__save">' + money(Math.round(it.price_cents / it.sessions)) + ' per session' + (it.compare_cents ? ' · save ' + money(it.compare_cents - it.price_cents) : '') + '</span>';
			}
			if (it.category === 'individual' && it.bundle_options.length && it.price_cents) {
				extra = '<span class="hxp-item__save">5 and 10-session bundles available</span>';
			}
			var body = '';
			if (it.requires_provider_clearance) {
				body = '<div class="hxp-item__gate"><span>Requires provider evaluation.</span> <button type="button" class="hxp-link" data-hxp-clearance>Start here</button></div>';
			} else if (on) {
				var inc = it.includes.length ? '<p><span class="hxp-label">Includes</span><br>' + it.includes.map(function (id) { var x = CAT.byId(id); return esc(x ? x.name : id); }).join(' · ') + '</p>' : '';
				var opts = '';
				if (it.category === 'individual' && it.bundle_options.length && it.price_cents) {
					opts = '<div class="hxp-group"><span class="hxp-label">Sessions</span><div class="hxp-wrap-row">' +
						[{ sessions: 1, price_cents: it.price_cents }].concat(it.bundle_options).map(function (o) {
							var per = o.sessions > 1 ? ' (' + money(Math.round(o.price_cents / o.sessions)) + '/session)' : '';
							return '<button type="button" class="hxp-chip" aria-pressed="' + (s.sessions === o.sessions) + '" data-hxp-sessions="' + o.sessions + '"><span aria-hidden="true" class="hxp-dot"></span><span>' + (o.sessions === 1 ? 'Single session' : o.sessions + ' sessions') + ' · ' + money(o.price_cents) + per + '</span></button>';
						}).join('') + '</div></div>';
				}
				body = '<div class="hxp-item__more">' + inc + opts +
					'<div><span class="hxp-label">What to expect</span>' + expectHtml(it) + '</div>' +
					contraHtml(it) +
					'<p><span class="hxp-label">Preparation</span><br>' + esc(it.preparation_instructions) + '</p>' +
					'<p><span class="hxp-label">Availability</span><br>The earliest available times are shown on the next step.' + (it.category === 'experience' ? ' Your experience is booked as one arrival time.' : '') + '</p>' +
					'<div class="hxp-item__actions"><button type="button" class="hxp-continue" data-hxp-tonext>Continue to Scheduling</button></div></div>';
			} else if (it.clearance_tbc) {
				body = '';
			}
			return '<div role="listitem" class="hxp-item' + (on ? ' is-on' : '') + (it.requires_provider_clearance ? ' is-gated' : '') + '">' +
				'<button type="button" class="hxp-item__head" aria-pressed="' + on + '"' + (it.requires_provider_clearance ? ' disabled' : '') + ' data-hxp-item="' + esc(it.id) + '">' +
				'<span class="hxp-therapy__main">' + (q ? '<span class="hxp-item__tag">' + TAG[it.category] + '</span>' : '') +
				'<span class="hxp-serif hxp-therapy__name">' + esc(it.name) + '</span>' +
				'<span class="hxp-therapy__desc">' + esc(it.short_description) + '</span>' + extra + '</span>' +
				'<span class="hxp-therapy__meta">' + (it.requires_provider_clearance ? '' : '<span class="hxp-therapy__price">' + price + '</span><span class="hxp-therapy__duration">' + meta + '</span>') + '</span>' +
				'</button>' + body + '</div>';
		}).join('');
		if (!list.length) { html = '<p class="hxp-small">No results for “' + esc(s.query) + '”. Try another word, or <button type="button" class="hxp-link" data-hxp-clear>clear the search</button>.</p>'; }
		$('[data-hxp-catalog]').innerHTML = html;
		$$('[data-hxp-tab]').forEach(function (t) {
			var sel = !q && t.getAttribute('data-hxp-tab') === s.tab;
			t.setAttribute('aria-selected', sel ? 'true' : 'false');
		});
		bind('catIntro', q ? 'Showing results across Curated Experiences, Individual Therapies and Treatment Bundles.' : CAT_INTRO[s.tab] || '');
	}

	function renderSlots() {
		var list = slots();
		$('[data-hxp-slots]').innerHTML = list.map(function (x) {
			var p = x.label.split(' · ');
			return '<button type="button" class="hxp-chip" aria-pressed="' + (s.slot === x.id) + '" data-hxp-slot="' + esc(x.id) + '"><span aria-hidden="true" class="hxp-dot"></span><span class="hxp-slot"><span class="hxp-slot__day">' + esc(p[0]) + '</span><span class="hxp-slot__time">' + esc(p[1]) + ' · Irvine</span></span></button>';
		}).join('') || '<p class="hxp-small">No times match those preferences. Try fewer filters or ask our team to help.</p>';
		$('[data-hxp-calendar]').textContent = s.calendar ? 'Show Fewer Times' : 'View Full Calendar';
	}

	/* Screening call (chronic thank-you): sample openings in the next 7 days only, never Sunday. */
	var CALL_TIMES = [[9, 0], [10, 30], [13, 0], [15, 30]];
	function callSlots() {
		var out = [];
		var d = new Date();
		d.setHours(0, 0, 0, 0);
		for (var i = 1; i <= 7; i++) {
			d.setDate(d.getDate() + 1);
			if (isSunday(d)) { continue; }
			[CALL_TIMES[i % 4], CALL_TIMES[(i + 2) % 4]].sort(function (a, b) { return a[0] - b[0]; }).forEach(function (h) {
				var t = new Date(d);
				t.setHours(h[0], h[1]);
				out.push({ id: t.toISOString(), label: slotLabel(t) });
			});
		}
		return out;
	}
	function renderCallSlots() {
		$('[data-hxp-sched-slots]').innerHTML = callSlots().map(function (x) {
			var p = x.label.split(' · ');
			return '<button type="button" class="hxp-chip" aria-pressed="' + (s.sched === x.id) + '" data-hxp-call="' + esc(x.id) + '"><span aria-hidden="true" class="hxp-dot"></span><span class="hxp-slot"><span class="hxp-slot__day">' + esc(p[0]) + '</span><span class="hxp-slot__time">' + esc(p[1]) + ' · Phone call</span></span></button>';
		}).join('');
	}

	function renderConsents() {
		var wrap = $('[data-hxp-consents]');
		wrap.innerHTML = consentServices().map(function (x) {
			return '<div class="hxp-consent"><span class="hxp-serif hxp-consent__title">' + esc(x.name) + '</span>' +
				'<div><span class="hxp-label">What to expect</span><p class="hxp-consent__info">' + esc(x.what_to_expect) + '</p></div>' +
				contraHtml(x) +
				'<div><span class="hxp-label">Consent</span><div class="hxp-consent__text" tabindex="0">' + esc(x.consent_text) + '<br><br><span class="hxp-small">Version ' + esc(x.consent_version) + '</span></div></div>' +
				'<label class="hxp-check"><input type="checkbox" data-hxp-consent="' + esc(x.id) + '"' + (s.consents[x.id] ? ' checked' : '') + '><span>I have read and understand this consent.</span></label></div>';
		}).join('');
	}

	/* ---- rendering ---- */
	function pad(n) { return n < 10 ? '0' + n : '' + n; }

	function bind(name, text) {
		$$('[data-hxp-bind="' + name + '"]').forEach(function (el) { el.textContent = text; });
	}
	function show(name, on) {
		$$('[data-hxp-show="' + name + '"]').forEach(function (el) { el.hidden = !on; });
	}

	function render(stepChanged) {
		var list = steps();
		var isDone = s.step === 'done';
		var idx = Math.max(0, list.indexOf(s.step));
		var total = list.length;
		var current = isDone ? total : idx + 1;
		var e = errors();
		var att = s.attempted[s.step];

		// Progress
		$('[data-hxp-progress]').hidden = isDone;
		bind('stepLabel', 'Step ' + pad(current) + (total > 1 ? ' of ' + pad(total) : '')); // the total is known once a path is chosen
		bind('flowLabel', s.entry === 'book' && s.ho !== 'provider' ? 'Book a Treatment' : s.path === 'chronic' ? 'Chronic / Complex Chronic Recovery' : s.path === 'optimize' || s.entry === 'book' ? 'Health Optimization' : 'Become a Patient');
		var bars = $('[data-hxp-bars]');
		bars.setAttribute('aria-valuemax', total);
		bars.setAttribute('aria-valuenow', current);
		if (bars.children.length !== total) {
			bars.innerHTML = '';
			for (var b = 0; b < total; b++) { var bar = document.createElement('div'); bar.className = 'hxp-bar'; bars.appendChild(bar); }
		}
		Array.prototype.forEach.call(bars.children, function (bar, i) { bar.classList.toggle('is-on', i < current); });

		// Steps and confirmations
		$$('[data-hxp-step]').forEach(function (el) { el.hidden = el.getAttribute('data-hxp-step') !== s.step; });
		$$('[data-hxp-done]').forEach(function (el) { el.hidden = !(isDone && el.getAttribute('data-hxp-done') === s.done); });
		$('[data-hxp-restart-wrap]').hidden = !isDone;

		// Choice state
		$$('[data-hxp-key]').forEach(function (el) {
			var key = el.getAttribute('data-hxp-key');
			var val = el.getAttribute('data-hxp-val');
			var on = el.hasAttribute('data-hxp-multi') ? s[key].indexOf(val) >= 0 : s[key] === val;
			el.setAttribute('aria-pressed', on ? 'true' : 'false');
		});

		// Errors: only on the visible step, after a blur or a Continue attempt
		var stepEl = $('[data-hxp-step="' + s.step + '"]');
		if (stepEl) {
			$$('[data-hxp-err]', stepEl).forEach(function (el) {
				var k = el.getAttribute('data-hxp-err');
				var bad = !!e[k] && (k === 'prefDate' || !!att || !!s.touched[k]) && (k === 'prefDate' || stepFields(s.step).indexOf(k) >= 0);
				el.hidden = !bad;
				var input = $('[data-hxp-input="' + k + '"]', stepEl);
				if (input) { input.classList.toggle('is-invalid', bad); input.setAttribute('aria-invalid', bad ? 'true' : 'false'); }
			});
		}

		// Conditional blocks
		show('payWallet', s.payMethod === 'apple_pay' || s.payMethod === 'google_pay');
		show('payCardFields', s.payMethod === 'card');
		show('signHint', !s.signature);
		show('payPPO', s.payment === 'ppo_review');
		show('payCard', s.payment === 'card_hold');
		show('toTherapies', s.hoInterest === 'therapies');
		show('assist', s.assist);
		show('schedIntro', s.schedMode === 'intro');
		show('schedPicker', s.schedMode === 'picker');
		show('schedDone', s.schedMode === 'done');
		show('schedLater', s.schedMode === 'later');
		show('schedErr', s.schedMode === 'picker' && s.schedTried && !s.sched);
		var call = callSlots().filter(function (x) { return x.id === s.sched; })[0];
		bind('schedLabel', call ? call.label : '');
		bind('schedStatus', s.schedMode === 'done' && call ? 'Scheduled · ' + call.label : 'Upcoming');
		if (s.schedMode === 'picker') { renderCallSlots(); }
		show('booked', !s.assist);
		// No time picked yet ("Ask Our Team"): nothing is charged until staff confirm the slot.
		bind('bookEyebrow', s.assist ? 'Request received' : 'Booking confirmed');
		bind('bookTitle', s.assist ? 'Thank you' : "You're booked");
		bind('paidLabel', s.assist ? 'Due when your time is confirmed' : 'Paid');
		bind('dueLabel', s.assist ? 'Due when your time is confirmed' : 'Total due today');

		// Screen content
		if (s.step === 'h1') { renderCatalog(); }
		if (s.step === 'h5') { renderSlots(); }
		if (s.step === 'b2' && stepChanged) { renderConsents(); sizePad(); }

		// Text bindings
		var it = item();
		var slot = slots().filter(function (x) { return x.id === s.slot; })[0];
		bind('first', s.first.trim());
		bind('email', s.email.trim());
		bind('phone', formatPhone(s.phone));
		bind('fullName', (s.first + ' ' + s.last).trim());
		bind('itemName', it ? itemLabel() : '[Selection]');
		bind('itemCoord', it && it.category === 'experience' ? ' — one arrival time, with rooms, equipment and staff coordinated.' : '.');
		bind('itemPrice', money(itemPrice()));
		bind('slotLabel', s.assist ? 'Our team will help you schedule' : slot ? slot.label : (s.slotLabel || '[Date and time]'));
		bind('walletName', WALLET[s.payMethod] || '');
		bind('cardLabel', WALLET[s.payMethod] ? WALLET[s.payMethod] : s.card.replace(/\D/g, '').length >= 4 ? 'Card •••• ' + s.card.replace(/\D/g, '').slice(-4) + (s.saveCard ? ' · saved for future purchases' : '') : '—');
		bind('today', new Date().toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' }));
		bind('policy', CAT.policy);
		bind('occasionCount', String(s.occasion.length));
		bind('paymentLabel', s.payment === 'ppo_review' ? 'PPO insurance · benefits review' : s.payment === 'card_hold' ? 'Credit card hold' : '—');
		bind('findNote', s.filtered ? 'Showing the next times that match your preferences.' : '');
		bind('reference', s.reference || '[REFERENCE]');
		Object.keys(s.files).forEach(function (k) { bind('files_' + k, s.files[k]); });
		var find = $('[data-hxp-find]');
		if (find) { find.disabled = !!e.prefDate; }

		// Error box
		$('[data-hxp-alert]').hidden = !s.error;
		bind('errorText', s.error || '');

		// Navigation
		var canBack = idx > 0 && !isDone;
		$('[data-hxp-nav]').hidden = isDone;
		$('[data-hxp-back]').hidden = !canBack;
		$('[data-hxp-noback]').hidden = canBack;
		var next = $('[data-hxp-next]');
		next.hidden = !!TERMINAL[s.step];
		next.textContent = s.submitting ? 'Sending…' : NEXT_LABEL[s.step] || 'Continue';
		next.disabled = s.submitting;
		next.setAttribute('aria-busy', s.submitting ? 'true' : 'false');

		$('[data-hxp-announce]').textContent = isDone ? 'Submission complete.' : 'Step ' + current + ' of ' + total + ': ' + (HEADINGS[s.step] || '');

		if (stepChanged) {
			var r = shell.getBoundingClientRect();
			if (r.top < 0 || r.top > window.innerHeight * 0.6) {
				shell.scrollIntoView({ block: 'start', behavior: reduce ? 'auto' : 'smooth' });
			}
		}
	}

	/* ---- events ---- */
	$$('[data-hxp-key]').forEach(function (el) {
		el.addEventListener('click', function () {
			var key = el.getAttribute('data-hxp-key');
			var val = el.getAttribute('data-hxp-val');
			if (el.hasAttribute('data-hxp-multi')) {
				var i = s[key].indexOf(val);
				if (i >= 0) { s[key].splice(i, 1); } else { s[key].push(val); }
			} else {
				if (key === 'payer' && s.payer !== val) { s.cashPay = false; }
				s[key] = val;
			}
			render();
		});
	});

	// The same field can live on several screens (A5, B1, contact): keep every copy in sync.
	$$('[data-hxp-input]').forEach(function (el) {
		var key = el.getAttribute('data-hxp-input');
		el.addEventListener('input', function () {
			if (key === 'phone') {
				// Reformat as (XXX) XXX-XXXX and keep the caret after the same digit.
				var raw = el.value.replace(/\D/g, '');
				var caret = el.selectionStart == null ? el.value.length : el.selectionStart;
				var before = el.value.slice(0, caret).replace(/\D/g, '').length;
				if (raw.length > 10 && raw.charAt(0) === '1') { before = Math.max(0, before - 1); }
				var out = formatPhone(el.value);
				var pos = 0;
				for (var seen = 0; pos < out.length && seen < before; pos++) { if (/\d/.test(out.charAt(pos))) { seen++; } }
				el.value = out;
				if (document.activeElement === el && el.setSelectionRange) { el.setSelectionRange(pos, pos); }
			}
			s[key] = el.value;
			$$('[data-hxp-input="' + key + '"]').forEach(function (o) { if (o !== el) { o.value = el.value; } });
			render();
		});
		el.addEventListener('blur', function () { s.touched[key] = true; render(); });
	});

	$$('[data-hxp-file]').forEach(function (el) {
		el.addEventListener('change', function () {
			var key = el.getAttribute('data-hxp-file');
			var names = Array.prototype.map.call(el.files || [], function (f) { return f.name; });
			s.uploaded[key] = names.length > 0;
			s.files[key] = names.length ? names.join(', ') + ' (selected — not uploaded in this preview)' : el.getAttribute('data-hxp-hint') || '';
			render();
		});
	});

	// Catalog: search, tabs, selection, sessions, clearance gate
	$('[data-hxp-search]').addEventListener('input', function (ev) { s.query = ev.target.value; render(); });
	$$('[data-hxp-tab]').forEach(function (t) {
		t.addEventListener('click', function () {
			s.tab = t.getAttribute('data-hxp-tab');
			s.query = '';
			$('[data-hxp-search]').value = '';
			render();
		});
	});
	$('[data-hxp-catalog]').addEventListener('click', function (ev) {
		var head = ev.target.closest('[data-hxp-item]');
		var sess = ev.target.closest('[data-hxp-sessions]');
		if (ev.target.closest('[data-hxp-clearance]')) {
			// Clearance-required therapy → Become a Patient flow (provider evaluation first).
			s.entry = 'patient'; s.path = null; s.ho = 'direct'; s.item = null;
			go('path');
			return;
		}
		if (ev.target.closest('[data-hxp-tonext]')) { advance(); return; }
		if (ev.target.closest('[data-hxp-clear]')) { s.query = ''; $('[data-hxp-search]').value = ''; render(); return; }
		if (sess) { s.sessions = Number(sess.getAttribute('data-hxp-sessions')); render(); return; }
		if (head && !head.disabled) {
			var id = head.getAttribute('data-hxp-item');
			if (s.item !== id) { s.item = id; s.sessions = 1; s.slot = null; s.consents = {}; } // default is ONE session, never a bundle
			render();
		}
	});
	$('[data-hxp-provider]').addEventListener('click', function () { s.ho = 'provider'; if (!s.path) { s.path = 'optimize'; } go('h9'); });

	// Scheduling
	$('[data-hxp-slots]').addEventListener('click', function (ev) {
		var b = ev.target.closest('[data-hxp-slot]');
		if (!b) { return; }
		s.slot = b.getAttribute('data-hxp-slot');
		s.assist = false;
		render();
	});
	$('[data-hxp-find]').addEventListener('click', function () { s.filtered = true; s.slot = null; render(); });
	$('[data-hxp-calendar]').addEventListener('click', function () { s.calendar = !s.calendar; render(); });
	$('[data-hxp-assist]').addEventListener('click', function () { s.assist = true; s.slot = null; render(); });

	// Consent, policy, B4
	$('[data-hxp-consents]').addEventListener('change', function (ev) {
		var id = ev.target.getAttribute('data-hxp-consent');
		if (id) { s.consents[id] = ev.target.checked; render(); }
	});
	// Checkboxes (policy, save card, e-signature agreement): the same box can live on several screens.
	$$('[data-hxp-check]').forEach(function (el) {
		el.addEventListener('change', function () {
			var key = el.getAttribute('data-hxp-check');
			s[key] = el.checked;
			$$('[data-hxp-check="' + key + '"]').forEach(function (o) { o.checked = el.checked; });
			render();
		});
	});

	/* ---- B2 electronic signature pad (pointer events: mouse, finger, stylus) ---- */
	var signPad = $('[data-hxp-signpad]');
	var padCtx = null;
	var drawing = false;
	function sizePad() {
		var r = signPad.getBoundingClientRect();
		var dpr = window.devicePixelRatio || 1;
		if (!r.width || (padCtx && signPad.width === Math.round(r.width * dpr) && signPad.height === Math.round(r.height * dpr))) { return; }
		var prev = s.signature ? signPad.toDataURL() : null;
		signPad.width = Math.round(r.width * dpr);
		signPad.height = Math.round(r.height * dpr);
		padCtx = signPad.getContext('2d');
		padCtx.setTransform(dpr, 0, 0, dpr, 0, 0);
		padCtx.lineWidth = 2;
		padCtx.lineCap = 'round';
		padCtx.lineJoin = 'round';
		padCtx.strokeStyle = '#080808';
		if (prev) { var img = new Image(); img.onload = function () { padCtx.drawImage(img, 0, 0, r.width, r.height); }; img.src = prev; }
	}
	function padPoint(ev) { var r = signPad.getBoundingClientRect(); return [ev.clientX - r.left, ev.clientY - r.top]; }
	signPad.addEventListener('pointerdown', function (ev) {
		sizePad();
		if (!padCtx) { return; }
		drawing = true;
		if (signPad.setPointerCapture) { signPad.setPointerCapture(ev.pointerId); }
		var pt = padPoint(ev);
		padCtx.beginPath();
		padCtx.moveTo(pt[0], pt[1]);
		padCtx.lineTo(pt[0] + 0.1, pt[1] + 0.1);
		padCtx.stroke();
		ev.preventDefault();
	});
	signPad.addEventListener('pointermove', function (ev) {
		if (!drawing) { return; }
		var pt = padPoint(ev);
		padCtx.lineTo(pt[0], pt[1]);
		padCtx.stroke();
		ev.preventDefault();
	});
	var endStroke = function () { if (drawing) { drawing = false; s.signature = true; s.touched.signature = true; render(); } };
	signPad.addEventListener('pointerup', endStroke);
	signPad.addEventListener('pointercancel', endStroke);
	function clearPad() {
		if (padCtx) { padCtx.clearRect(0, 0, signPad.width, signPad.height); }
		s.signature = false;
	}
	$('[data-hxp-signclear]').addEventListener('click', function () { clearPad(); render(); });
	window.addEventListener('resize', function () { if (s.step === 'b2') { sizePad(); } });

	// HMO note: continue the application with cash-pay options (A5).
	$('[data-hxp-cashpay]').addEventListener('click', function () { s.cashPay = true; go('a5'); });

	// Chronic thank-you: schedule the screening call now (next 7 days) or get an email reminder.
	$('[data-hxp-sched-open]').addEventListener('click', function () { s.schedMode = 'picker'; render(); });
	$('[data-hxp-sched-slots]').addEventListener('click', function (ev) {
		var b = ev.target.closest('[data-hxp-call]');
		if (b) { s.sched = b.getAttribute('data-hxp-call'); render(); }
	});
	$('[data-hxp-sched-confirm]').addEventListener('click', function () {
		s.schedTried = true;
		if (s.sched) { s.schedMode = 'done'; } // production: book on the coordinator calendar, email confirmation + reminder
		render();
	});
	$('[data-hxp-sched-later]').addEventListener('click', function () { s.sched = null; s.schedMode = 'later'; render(); });

	// A7 "Reconsider My Options" → A2
	$$('[data-hxp-goto]').forEach(function (b) {
		b.addEventListener('click', function () { s.readiness = null; go(b.getAttribute('data-hxp-goto')); });
	});

	$('[data-hxp-next]').addEventListener('click', function () { if (!s.submitting) { advance(); } });
	$('[data-hxp-back]').addEventListener('click', function () {
		if (s.step === 'h9' && s.entry === 'book') { s.ho = 'direct'; go('h1'); return; }
		var list = steps();
		var i = list.indexOf(s.step);
		if (s.step === 'h9') { s.ho = 'direct'; go('h1'); return; }
		if (i > 0) { go(list[i - 1]); }
	});
	$('[data-hxp-restart]').addEventListener('click', function () {
		s.step = s.entry === 'book' ? 'h1' : 'path'; s.done = null; s.submitting = false; s.error = null; s.attempted = {};
		s.item = null; s.slot = null; s.assist = false; s.consents = {}; s.policy = false; s.occasion = '';
		s.esign = false; s.signName = ''; clearPad();
		s.sched = null; s.schedMode = 'intro'; s.schedTried = false; s.cashPay = false;
		$$('[data-hxp-check="policy"],[data-hxp-check="esign"]').forEach(function (el) { el.checked = false; });
		$$('[data-hxp-input="signName"]').forEach(function (el) { el.value = ''; });
		render(true);
	});

	/* Deep links: #chronic, #health-optimization, #book-a-treatment (Flow B: straight to therapies).
	   Also on hashchange, so a header link to #book-a-treatment works while already on the page. */
	function fromHash() {
		var hash = (window.location.hash || '').replace('#', '');
		var entry = { 'chronic': ['patient', 'chronic', null, 'a1'], 'chronic-complex': ['patient', 'chronic', null, 'a1'], 'health-optimization': ['patient', 'optimize', 'experience', 'h1'], 'book-a-treatment': ['book', null, 'individual', 'h1'], 'book': ['book', null, 'individual', 'h1'] }[hash];
		if (!entry) { return false; }
		s.entry = entry[0]; s.path = entry[1]; s.tab = entry[2]; s.step = entry[3];
		s.ho = 'direct'; s.done = null; s.item = null; s.slot = null; s.assist = false; s.query = '';
		return true;
	}
	fromHash();
	window.addEventListener('hashchange', function () { if (fromHash()) { render(true); } });

	render();
})();
