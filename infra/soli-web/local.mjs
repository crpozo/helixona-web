// A stand-in for Soli's service, for trying the widget on this computer without AWS:  node local.mjs
// It finds the website passages exactly like the real service, but does not call a model or a voice: it
// answers with the start of the best passage. Point the widget at it from the browser console:
//   localStorage.setItem('hx-soli-url', 'http://localhost:8787/')
import http from 'node:http'
import fs from 'node:fs'
import { GREET, GREETING, buildIndex, buildSystem, cleanTurns, parseReply, retrieve, searchQuery } from './core.mjs'

const index = buildIndex(JSON.parse(fs.readFileSync(new URL('./knowledge.json', import.meta.url), 'utf8')))
const PORT = Number(process.env.PORT || 8787)
const LIMIT = Number(process.env.LIMIT || 0) // answer this many questions, then say "limit" (0 = no limit)
let used = 0
const MEDICAL = /\b(should i take|my (pain|symptom|headache|diagnosis|labs?|results?)|i have (had )?(a |an )?(headache|pain|fatigue|rash|fever)|what dose|is it safe for me|will it (help|cure) (me|my))\b/i

http.createServer((req, res) => {
  const cors = { 'access-control-allow-origin': req.headers.origin || '*', 'access-control-allow-headers': 'content-type', 'access-control-allow-methods': 'POST' }
  const send = (code, body) => { res.writeHead(code, { ...cors, 'content-type': 'application/json' }); res.end(JSON.stringify(body)) }
  if (req.method === 'OPTIONS') { res.writeHead(204, cors); return res.end() }
  let raw = ''
  req.on('data', (c) => { raw += c })
  req.on('end', () => {
    let body = {}; try { body = JSON.parse(raw || '{}') } catch {}
    if (req.url.endsWith('/hello')) return send(200, { text: GREETING, links: [], call: false, audio: null })
    if (req.url.endsWith('/token')) return send(502, { error: 'no speech service on this computer' })
    if (!req.url.endsWith('/reply')) return send(404, { error: 'not found' })
    if (LIMIT && ++used > LIMIT) return send(429, { error: 'limit' })
    const turns = cleanTurns(body.messages)
    if (!turns.length) return send(400, { error: 'nothing to answer' })
    const q = turns[turns.length - 1].text
    const hits = retrieve(index, searchQuery(turns))
    buildSystem(index, hits) // built as the real service would, to catch mistakes
    let rawAnswer
    if (q === GREET) rawAnswer = GREETING
    else if (MEDICAL.test(q)) rawAnswer = 'I can’t give medical advice; a Helixona provider would need to answer that. You can become a patient, or call the clinic. [[link:/become-a-patient/]] [[call]]'
    else if (!hits.length) rawAnswer = 'I don’t have that on the website. You can call the clinic or use the Contact Us page. [[link:/contact-us/]] [[call]]'
    else rawAnswer = `(Sample answer, no model on this computer.) The ${hits[0].title} page says: ${hits[0].text.slice(0, 220).replace(/\s\S*$/, '')}… [[link:${hits[0].path}]]`
    setTimeout(() => send(200, { ...parseReply(rawAnswer, index), model: 'local', audio: null }), 700)
  })
}).listen(PORT, () => console.log(`Soli stand-in on http://localhost:${PORT}/  (${index.list.length} pages)`))
