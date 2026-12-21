/* Soli on the website: the golden sphere at the bottom right of every page. A click opens Soli's phone screen,
   where a visitor can talk or type questions about Helixona and its website. Same Soli as the patient app
   (sphere, voice, screen), with a different job: she answers from the website's own text, never gives medical
   advice, and points to Become a Patient or to the phone when a person at the clinic should answer.
   Settings come from inc/soli-widget.php (window.HX_SOLI). Without a service address Soli still opens and
   points to the site search and the phone, so nothing breaks. No conversation is stored anywhere but this
   browser tab (sessionStorage), so it survives moving from page to page and ends when the tab closes. */
(function () {
  'use strict'
  var C = window.HX_SOLI || {}
  if (window.hxSoliLoaded || !document.body) return
  window.hxSoliLoaded = true

  var URL_ = (function () { var u = C.url || ''; try { u = localStorage.getItem('hx-soli-url') || u } catch (e) {} return u ? u.replace(/\/?$/, '/') : '' })()
  var HOME = (C.home || '/').replace(/\/+$/, '')
  var PHONE = C.phone || '(949) 257-2644'
  var TEL = C.tel || 'tel:+19492572644'
  var GREET = '(The visitor just opened the assistant. Greet them.)'
  var GREETING = "Hello, I'm Soli. What would you like to know about Helixona?"
  var KEY = 'hx-soli'

  /* ---------- small helpers ---------- */
  function el(tag, attrs, kids) {
    var n = document.createElement(tag), k
    for (k in attrs || {}) { if (attrs[k] === false || attrs[k] == null) continue; if (k === 'text') n.textContent = attrs[k]; else if (k === 'html') n.innerHTML = attrs[k]; else if (k.slice(0, 2) === 'on') n.addEventListener(k.slice(2), attrs[k]); else n.setAttribute(k, attrs[k] === true ? '' : attrs[k]) }
    ;(kids || []).forEach(function (c) { if (c) n.appendChild(typeof c === 'string' ? document.createTextNode(c) : c) })
    return n
  }
  var ICON = {
    mic: '<path d="M12 19v3"/><path d="M19 10v2a7 7 0 0 1-14 0v-2"/><rect x="9" y="2" width="6" height="13" rx="3"/>',
    micOff: '<path d="M12 19v3"/><path d="M15 9.34V5a3 3 0 0 0-5.68-1.33"/><path d="M16.95 16.95A7 7 0 0 1 5 12v-2"/><path d="M18.89 13.23A7 7 0 0 0 19 12v-2"/><path d="m2 2 20 20"/><path d="M9 9v3a3 3 0 0 0 5.12 2.12"/>',
    send: '<path d="M14.536 21.686a.5.5 0 0 0 .937-.024l6.5-19a.496.496 0 0 0-.635-.635l-19 6.5a.5.5 0 0 0-.024.937l7.93 3.18a2 2 0 0 1 1.112 1.11z"/><path d="m21.854 2.147-10.94 10.939"/>',
    phone: '<path d="M13.832 16.568a1 1 0 0 0 1.213-.303l.355-.465A2 2 0 0 1 17 15h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2A18 18 0 0 1 2 4a2 2 0 0 1 2-2h3a2 2 0 0 1 2 2v3a2 2 0 0 1-.8 1.6l-.468.351a1 1 0 0 0-.292 1.233 14 14 0 0 0 6.392 6.384"/>',
    sound: '<path d="M11 4.702a.705.705 0 0 0-1.203-.498L6.413 7.587A1.4 1.4 0 0 1 5.416 8H3a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h2.416a1.4 1.4 0 0 1 .997.413l3.383 3.384A.705.705 0 0 0 11 19.298z"/><path d="M16 9a5 5 0 0 1 0 6"/><path d="M19.364 18.364a9 9 0 0 0 0-12.728"/>',
    soundOff: '<path d="M11 4.702a.705.705 0 0 0-1.203-.498L6.413 7.587A1.4 1.4 0 0 1 5.416 8H3a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h2.416a1.4 1.4 0 0 1 .997.413l3.383 3.384A.705.705 0 0 0 11 19.298z"/><line x1="22" x2="16" y1="9" y2="15"/><line x1="16" x2="22" y1="9" y2="15"/>',
    down: '<path d="m6 9 6 6 6-6"/>',
    wait: '<path d="M21 12a9 9 0 1 1-6.219-8.56"/>',
    arrow: '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>',
    reset: '<path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/>'
  }
  function icon(name, size, cls) { return el('span', { class: 'hx-soli__icon' + (cls ? ' ' + cls : ''), 'aria-hidden': 'true', html: '<svg xmlns="http://www.w3.org/2000/svg" width="' + size + '" height="' + size + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' + ICON[name] + '</svg>' }) }

  /** Soli's avatar: the golden sphere (same drawing as the patient app). */
  function orb(size, quiet) {
    function wave(amp, y) { var d = 'M0 ' + y; for (var i = 0; i < 8; i++) d += ' q 12.5 ' + (i % 2 ? amp : -amp) + ' 25 0'; return d }
    var html = '<span class="hx-orb"><span class="hx-orb-blob b1"></span><span class="hx-orb-blob b2"></span><span class="hx-orb-blob b3"></span><span class="hx-orb-blob b4"></span>' +
      '<svg viewBox="0 0 100 100" preserveAspectRatio="none" class="hx-orb-waves"><g class="hx-orb-wave w1"><path d="' + wave(6, 44) + '"/></g><g class="hx-orb-wave w2"><path d="' + wave(4, 55) + '"/></g><g class="hx-orb-wave w3"><path d="' + wave(7, 65) + '"/></g></svg><span class="hx-orb-rim"></span></span>'
    if (!quiet) [[6, 10, 0.13, 0], [101, 46, 0.16, 1.2], [80, 99, 0.1, 2.2], [-3, 62, 0.09, 0.6]].forEach(function (s) {
      html += '<svg viewBox="0 0 24 24" class="hx-orb-sparkle" style="left:' + s[0] + '%;top:' + s[1] + '%;width:' + size * s[2] + 'px;height:' + size * s[2] + 'px;animation-delay:' + s[3] + 's"><path d="M12 0c.9 6.6 4.4 10.1 12 12-7.6 1.9-11.1 5.4-12 12-.9-6.6-4.4-10.1-12-12 7.6-1.9 11.1-5.4 12-12z"/></svg>'
    })
    return el('span', { class: 'hx-orb-wrap' + (quiet ? ' hx-orb-quiet' : ''), style: 'width:' + size + 'px;height:' + size + 'px;--orb:' + size + 'px', 'aria-hidden': 'true', html: html })
  }

  function officeOpen() {
    var p = new Date(new Date().toLocaleString('en-US', { timeZone: 'America/Los_Angeles' }))
    return p.getDay() >= 1 && p.getDay() <= 5 && p.getHours() >= 8 && p.getHours() < 17
  }
  function pageUrl(path) { return HOME + '/' + String(path || '/').replace(/^\/+/, '') }

  /* ---------- the voice service ---------- */
  function post(what, body) {
    return fetch(URL_ + what, { method: 'POST', headers: { 'content-type': 'application/json' }, body: JSON.stringify(body || {}) }).then(function (r) {
      if (r.status === 429) { var e = new Error('limit'); e.limit = true; throw e }
      if (!r.ok) throw new Error(what + ' ' + r.status)
      return r.json()
    })
  }
  /** Opens the microphone and streams it to the speech service. onFinal fires once each time the person stops talking. */
  function startListening(o) {
    return post('token').then(function (d) {
      return navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true, channelCount: 1 } }).then(function (stream) {
        var Ctx = window.AudioContext || window.webkitAudioContext, ctx
        try { ctx = new Ctx({ sampleRate: 16000 }) } catch (e) { ctx = new Ctx() }
        var ws = new WebSocket('wss://streaming.assemblyai.com/v3/ws?sample_rate=' + ctx.sampleRate + '&encoding=pcm_s16le&token=' + encodeURIComponent(d.token))
        ws.binaryType = 'arraybuffer'
        var src = ctx.createMediaStreamSource(stream), proc = ctx.createScriptProcessor(2048, 1, 1), quiet = ctx.createGain()
        quiet.gain.value = 0
        proc.onaudioprocess = function (e) {
          if (ws.readyState !== WebSocket.OPEN || o.muted()) return
          var f = e.inputBuffer.getChannelData(0), pcm = new Int16Array(f.length)
          for (var i = 0; i < f.length; i++) { var v = Math.max(-1, Math.min(1, f[i])); pcm[i] = v < 0 ? v * 0x8000 : v * 0x7fff }
          ws.send(pcm.buffer)
        }
        src.connect(proc); proc.connect(quiet); quiet.connect(ctx.destination)
        var done = -1, closed = false
        function close(why) {
          if (closed) return; closed = true
          try { proc.disconnect(); src.disconnect() } catch (e) {}
          stream.getTracks().forEach(function (t) { t.stop() }); ctx.close().catch(function () {})
          try { if (ws.readyState === WebSocket.OPEN) ws.send(JSON.stringify({ type: 'Terminate' })) } catch (e) {}
          setTimeout(function () { try { ws.close() } catch (e) {} }, 300)
          o.onEnd(why)
        }
        ws.onmessage = function (m) {
          if (typeof m.data !== 'string') return
          var x; try { x = JSON.parse(m.data) } catch (e) { return }
          if (x.type === 'Turn' && !o.muted()) {
            var t = (x.transcript || '').trim()
            if (x.end_of_turn) { if (t && x.turn_order !== done) { done = x.turn_order != null ? x.turn_order : done + 1; o.onPartial(''); o.onFinal(t) } }
            else o.onPartial(t)
          }
          if (x.type === 'Termination') close()
        }
        ws.onerror = function () { close('The speech service could not be reached.') }
        ws.onclose = function () { close() }
        return { stop: function () { close() } }
      })
    })
  }
  var playing = null
  function stopSpeaking() { try { if (playing) playing.pause(); if (window.speechSynthesis) window.speechSynthesis.cancel() } catch (e) {} playing = null }
  /** Plays Soli's reply: the service's recorded voice when there is one, otherwise the browser's voice. */
  function speak(text, audio) {
    stopSpeaking()
    return new Promise(function (res) {
      var ended = false
      function end() { if (!ended) { ended = true; res() } }
      try {
        if (audio) { var a = new Audio('data:audio/mpeg;base64,' + audio); playing = a; a.onended = end; a.onerror = end; a.onpause = end; a.play().catch(end); return }
        if (!window.speechSynthesis || window.speechSynthesis.getVoices().length === 0) return setTimeout(end, 600)
        var u = new SpeechSynthesisUtterance(text); u.lang = 'en-US'; u.onend = end; u.onerror = end; window.speechSynthesis.speak(u)
        setTimeout(end, Math.min(20000, 2000 + text.length * 90))
      } catch (e) { end() }
    })
  }

  /* ---------- state ---------- */
  var S = { open: false, lines: [], hist: [], partial: '', sound: true, usedMic: false, listening: false, thinking: false, speaking: false, ready: !URL_, starting: false, note: '' }
  var mic = null, rec = null, busy = false, greeting = null, asked = false, lastSend = 0
  function save() { try { sessionStorage.setItem(KEY, JSON.stringify({ open: S.open, lines: S.lines.slice(-40), hist: S.hist.slice(-24), sound: S.sound })) } catch (e) {} }
  try { var old = JSON.parse(sessionStorage.getItem(KEY) || 'null'); if (old && Array.isArray(old.lines) && Array.isArray(old.hist)) { S.lines = old.lines; S.hist = old.hist; S.sound = old.sound !== false; S.open = !!old.open } } catch (e) {}

  /* ---------- the screen ---------- */
  var root = el('div', { id: 'hx-soli' })
  var launcher = el('button', { type: 'button', class: 'hx-soli__launcher', 'aria-label': 'Ask Soli, Helixona’s AI companion', 'aria-haspopup': 'dialog', 'aria-expanded': 'false', onclick: function () { setOpen(true) } }, [orb(60, false), el('span', { class: 'hx-soli__hint', text: 'Ask Soli' })])
  var panel = el('div', { class: 'hx-soli__panel', role: 'dialog', 'aria-label': 'Soli, Helixona’s AI companion', hidden: true })
  var screen = el('div', { class: 'hx-soli__screen' })
  panel.appendChild(screen)
  root.appendChild(panel); root.appendChild(launcher)

  var closeBtn = el('button', { type: 'button', class: 'hx-soli__ghost', 'aria-label': 'Close Soli', onclick: function () { setOpen(false) } }, [icon('down', 20)])
  var soundBtn = el('button', { type: 'button', class: 'hx-soli__ghost', onclick: function () { if (S.sound) stopSpeaking(); S.sound = !S.sound; save(); render() } })
  var newBtn = el('button', { type: 'button', class: 'hx-soli__ghost', 'aria-label': 'Start a new conversation', title: 'Start a new conversation', onclick: restart }, [icon('reset', 16)])
  var bar = el('div', { class: 'hx-soli__bar' }, [el('div', { class: 'hx-soli__barside' }, [closeBtn]), el('div', { class: 'hx-soli__title', text: 'Soli' }), el('div', { class: 'hx-soli__barside hx-soli__barside--right' }, [newBtn, soundBtn])])
  var body = el('div', { class: 'hx-soli__body' })
  var input = el('input', { type: 'text', class: 'hx-soli__input', placeholder: 'Or type instead…', 'aria-label': 'Type to Soli', maxlength: '500', autocomplete: 'off', enterkeyhint: 'send', oninput: function () { sendBtn.disabled = !input.value.trim() || S.thinking || S.speaking } })
  var sendBtn = el('button', { type: 'submit', class: 'hx-soli__btn hx-soli__btn--primary hx-soli__send', 'aria-label': 'Send', disabled: true }, [icon('send', 16)])
  var form = el('form', { class: 'hx-soli__form', onsubmit: function (e) { e.preventDefault(); send() } }, [input, sendBtn])
  var actions = el('div', { class: 'hx-soli__actions' })
  var legal = el('p', { class: 'hx-soli__legal' })
  var foot = el('div', { class: 'hx-soli__foot' }, [form, actions, legal])
  screen.appendChild(bar); screen.appendChild(body); screen.appendChild(foot)

  function stateText() {
    return !S.ready ? 'Soli is getting ready…' : S.starting ? 'Connecting the microphone…' : S.speaking ? 'Soli is speaking' : S.thinking ? 'Soli is thinking…' : S.listening ? 'Listening… tap the mic when you are done' : S.lines.length ? 'Tap the mic to keep talking' : 'Tap the mic and Soli will say hello'
  }
  function micButton(big) {
    var wait = !S.ready || S.starting
    return el('button', { type: 'button', class: 'hx-soli__mic' + (big ? ' hx-soli__mic--big' : '') + (S.listening ? ' is-on' : ''), disabled: wait, 'aria-busy': wait ? 'true' : 'false', 'aria-pressed': S.listening ? 'true' : 'false', 'aria-label': wait ? 'Soli is getting ready' : S.listening ? 'Stop listening' : 'Talk to Soli', onclick: toggleMic },
      [wait ? icon('wait', big ? 26 : 22, 'hx-soli__spin') : icon(S.listening ? 'mic' : 'micOff', big ? 28 : 24)])
  }
  function status() { return el('div', { class: 'hx-soli__state' }, [el('span', { class: 'hx-soli__dot' + (S.listening || S.speaking || S.thinking ? ' is-on' : '') }), stateText()]) }
  function bubble(m) {
    var kids = [el('div', { class: 'hx-soli__bubble', text: m.text })]
    if (m.who === 'ai' && ((m.links && m.links.length) || m.call || m.search)) {
      var row = el('div', { class: 'hx-soli__links' })
      ;(m.links || []).forEach(function (l) { row.appendChild(el('a', { class: 'hx-soli__btn hx-soli__btn--link', href: pageUrl(l.path), onclick: save }, [l.label, icon('arrow', 13)])) })
      if (m.search) row.appendChild(el('a', { class: 'hx-soli__btn hx-soli__btn--link', href: HOME + '/?s=' + encodeURIComponent(m.search), onclick: save }, ['Search the website', icon('arrow', 13)]))
      if (m.call) row.appendChild(el('a', { class: 'hx-soli__btn hx-soli__btn--link', href: TEL }, [icon('phone', 13), 'Call ' + PHONE]))
      kids.push(row)
    }
    return el('div', { class: 'hx-soli__line hx-soli__line--' + m.who }, kids)
  }

  function render() {
    var talking = S.lines.length > 0 || !!S.partial || S.thinking
    var active = S.listening || S.speaking || S.thinking
    var wasAtEnd = true
    body.textContent = ''
    body.className = 'hx-soli__body' + (talking ? ' is-talking' : '')
    if (!talking) {
      var h = new Date().getHours()
      var big = orb(screen.clientHeight && screen.clientHeight < 600 ? 116 : 156, false); if (S.listening) big.classList.add('hx-orb-active')
      body.appendChild(el('div', { class: 'hx-soli__hero' }, [big,
        el('h2', { class: 'hx-soli__hello' }, [h < 12 ? 'Good morning' : h < 18 ? 'Good afternoon' : 'Good evening']),
        el('p', { class: 'hx-soli__sub', text: 'I’m Soli. Ask me anything about Helixona.' }),
        status(), micButton(true), S.note ? el('p', { class: 'hx-soli__note', role: 'status', text: S.note }) : null]))
    } else {
      var small = orb(48, true); if (active) small.classList.add('hx-orb-active')
      body.appendChild(el('div', { class: 'hx-soli__head' }, [small, el('div', {}, [el('div', { class: 'hx-soli__name', text: 'Soli' }), status()])]))
      var log = el('div', { class: 'hx-soli__log', 'aria-live': 'polite' })
      S.lines.forEach(function (m) { log.appendChild(bubble(m)) })
      if (S.partial) log.appendChild(el('div', { class: 'hx-soli__line hx-soli__line--me' }, [el('div', { class: 'hx-soli__bubble hx-soli__bubble--partial', text: S.partial })]))
      if (S.thinking) log.appendChild(el('div', { class: 'hx-soli__line hx-soli__line--ai' }, [el('div', { class: 'hx-soli__bubble hx-soli__typing', 'aria-label': 'Soli is thinking', html: '<i></i><i></i><i></i>' })]))
      body.appendChild(log)
      body.appendChild(el('div', { class: 'hx-soli__microw' }, [micButton(false), S.note ? el('p', { class: 'hx-soli__note', role: 'status', text: S.note }) : null]))
      if (wasAtEnd) log.scrollTop = log.scrollHeight
    }
    soundBtn.textContent = ''; soundBtn.appendChild(icon(S.sound ? 'sound' : 'soundOff', 17))
    soundBtn.setAttribute('aria-pressed', S.sound ? 'true' : 'false'); soundBtn.setAttribute('aria-label', S.sound ? 'Turn Soli’s voice off' : 'Turn Soli’s voice on')
    newBtn.hidden = !S.lines.length
    sendBtn.disabled = !input.value.trim() || S.thinking || S.speaking
    actions.textContent = ''
    var open = officeOpen()
    actions.appendChild(open ? el('a', { class: 'hx-soli__btn hx-soli__btn--secondary', href: TEL }, [icon('phone', 13), 'Call the clinic'])
      : el('button', { type: 'button', class: 'hx-soli__btn hx-soli__btn--secondary', disabled: true, 'aria-disabled': 'true' }, [icon('phone', 13), 'Office closed']))
    actions.appendChild(el('a', { class: 'hx-soli__btn hx-soli__btn--secondary', href: C.patientUrl || pageUrl('/become-a-patient/'), onclick: save }, ['Become a Patient']))
    legal.textContent = (open ? PHONE + ' · Mon–Fri, 8 AM–5 PM. ' : 'Office open Mon–Fri, 8 AM–5 PM. ') + 'Soli is an AI companion, not a clinician, and nobody listens live. Please do not share personal health details here. In an emergency call 911.'
  }

  /* ---------- the conversation ---------- */
  function offline(said, limit) {
    return limit
      ? { text: 'I have answered as much as I can for now. Please try again later, or call the clinic at ' + PHONE + '.', call: true, links: [], audio: null }
      : said === GREET ? { text: GREETING, links: [], audio: null }
        : { text: 'I can’t reach my answers right now. You can search the website for that, or call the clinic at ' + PHONE + '.', search: said, call: true, links: [], audio: null }
  }
  /** One exchange: what the visitor said goes in, Soli's answer comes back, is shown and (in a voice conversation) spoken. */
  function turn(said) {
    if (busy) return
    busy = true; S.thinking = true; S.note = ''
    var voice = S.sound && S.usedMic
    if (said !== GREET) S.lines.push({ who: 'me', text: said })
    S.hist.push({ role: 'user', text: said })
    render()
    var p
    if (!URL_) p = Promise.resolve(offline(said))
    else if (said === GREET) p = greeting && (greeting.audio || !voice) ? Promise.resolve(greeting) : post('hello', { voice: voice }).catch(function (e) { return offline(said, e.limit) })
    else p = post('reply', { messages: S.hist, voice: voice }).catch(function (e) { return offline(said, e.limit) })
    p.then(function (ans) {
      greeting = null
      S.hist.push({ role: 'assistant', text: ans.text })
      S.thinking = false
      S.lines.push({ who: 'ai', text: ans.text, links: ans.links || [], call: !!ans.call, search: ans.search || '' })
      save(); render()
      if (voice && S.sound && S.open) { S.speaking = true; render(); return speak(ans.text, ans.audio) }
    }).then(function () { S.speaking = false; busy = false; render() })
  }
  function stopMic() { if (mic) mic.stop(); mic = null; if (rec) try { rec.stop() } catch (e) {} rec = null; S.listening = false; S.partial = '' }
  /** The browser's own speech recognition: used when the voice service is not connected. */
  function browserMic() {
    var SR = window.SpeechRecognition || window.webkitSpeechRecognition
    if (!SR) { S.note = 'This browser has no microphone dictation. You can type below.'; return false }
    try {
      var r = new SR(); r.lang = 'en-US'; r.continuous = true
      r.onresult = function (e) { var x = e.results[e.resultIndex]; if (x.isFinal && !busy) turn(x[0].transcript.trim()) }
      r.onend = function () { S.listening = false; render() }; r.onerror = function () { S.listening = false; render() }
      r.start(); rec = r; S.listening = true; return true
    } catch (e) { return false }
  }
  function toggleMic() {
    if (S.listening) {
      // Tapping the mic when done keeps what was said: the service has not yet marked those words as final.
      var said = S.partial.trim()
      stopMic(); render()
      if (said) turn(said)
      return
    }
    if (!S.ready || S.starting) return
    S.note = ''; S.usedMic = true
    function after() { S.starting = false; render(); if (S.hist.length === 0) turn(GREET) }
    if (URL_) {
      S.starting = true; render()
      startListening({ onPartial: function (t) { S.partial = t; render() }, onFinal: function (t) { turn(t) }, muted: function () { return busy }, onEnd: function (why) { mic = null; S.listening = false; S.partial = ''; if (why) S.note = why; render() } })
        .then(function (m) { mic = m; S.listening = true }, function (e) { S.listening = false; if (e && e.limit) S.note = 'The microphone has been used a lot from this connection. You can type below.'; else if (!browserMic()) S.note = S.note || 'The microphone could not be opened. Allow it in your browser, or type below.' })
        .then(after)
    } else { browserMic(); after() }
  }
  function send() {
    var q = input.value.trim().slice(0, 500)
    if (!q || busy || Date.now() - lastSend < 1200) return
    lastSend = Date.now(); input.value = ''
    if (S.hist.length === 0) S.hist.push({ role: 'user', text: GREET }, { role: 'assistant', text: GREETING })
    turn(q)
  }
  function restart() { stopMic(); stopSpeaking(); busy = false; S.lines = []; S.hist = []; S.partial = ''; S.thinking = false; S.speaking = false; S.note = ''; save(); render(); input.focus() }

  function wake() {
    // Soli is woken up when her screen opens (never on page load): the greeting is fetched ahead and the
    // microphone stays locked until she is ready, so nobody talks to a Soli that is still starting.
    if (asked || !URL_ || S.hist.length) { S.ready = true; return }
    asked = true
    var limit = new Promise(function (r) { setTimeout(function () { r(null) }, 12000) })
    Promise.race([post('hello', { voice: false }).catch(function () { return null }), limit]).then(function (a) { greeting = a; S.ready = true; render() })
  }
  function setOpen(open) {
    S.open = open
    if (open) { wake(); panel.hidden = false; root.classList.add('is-open'); render(); setTimeout(function () { (S.lines.length ? input : closeBtn).focus({ preventScroll: true }) }, 60) }
    else { stopMic(); stopSpeaking(); S.speaking = false; panel.hidden = true; root.classList.remove('is-open'); launcher.focus({ preventScroll: true }) }
    launcher.setAttribute('aria-expanded', open ? 'true' : 'false')
    save()
  }
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && S.open) setOpen(false) })
  window.addEventListener('pagehide', function () { stopMic(); stopSpeaking(); save() })

  document.body.appendChild(root)
  if (S.open) { S.open = false; wake(); S.open = true; panel.hidden = false; root.classList.add('is-open'); launcher.setAttribute('aria-expanded', 'true'); render() }
})()
