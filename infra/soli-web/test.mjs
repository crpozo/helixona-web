// Checks the parts that need no AWS:  node test.mjs
import fs from 'node:fs'
import assert from 'node:assert/strict'
import { buildIndex, buildSystem, cleanTurns, parseReply, retrieve, searchQuery, validKnowledge, cleanPath, GREET } from './core.mjs'

const k = JSON.parse(fs.readFileSync(new URL('./knowledge.json', import.meta.url), 'utf8'))
assert.ok(validKnowledge(k)); assert.ok(!validKnowledge({ pages: [] })); assert.ok(!validKnowledge({ pages: Array(9).fill({ path: 1 }) }))
const index = buildIndex(k)

// The right page comes first for everyday questions.
const expect = [
  ['Where are you located?', ['/contact-us/']],
  ['Do you take insurance?', ['/understanding-insurance-at-helixona/']],
  ['What is EBOO therapy?', ['/eboo-therapy/']],
  ['tell me about the salt room', ['/halo-therapy-salt-room/', '/services-and-tech/', '/booking/']],
  ['Are you hiring nurses?', ['/registered-nurse/', '/careers/']],
  ['How do I become a patient?', ['/become-a-patient/', '/what-to-expect/', '/contact-us/']],
  ['What happens at my first visit?', ['/what-to-expect/', '/the-helixona-healing-journey/', '/complex-chronic-illness-office-visits/', '/wellness-longevity-office-visits/']],
  ['Do you treat long covid?', ['/long-covid-post-viral-syndrome-treatment/']],
  ['who are the doctors', ['/team/', '/our-story/', '/about-us/', '/', '/team-founders/']],
  ['I am a doctor and want to refer a patient', ['/referring-providers/', '/information-for-referring-providers/']],
]
let bad = 0
for (const [q, paths] of expect) {
  const hits = retrieve(index, q); const top = hits.slice(0, 3).map((h) => h.path)
  const ok = top.some((p) => paths.includes(p)); if (!ok) bad++
  console.log(ok ? 'ok  ' : 'MISS', q, '->', [...new Set(hits.map((h) => h.path))].slice(0, 4).join(' '), `(${hits.reduce((s, h) => s + h.text.length, 0)} chars)`)
}
assert.equal(bad, 0, 'some questions did not find their page')
assert.deepEqual(retrieve(index, 'what is the the of'), [])

// A short follow-up keeps the subject of the question before it.
const turns = cleanTurns([{ role: 'assistant', text: 'x' }, { role: 'user', text: GREET }, { role: 'assistant', text: 'Hello' }, { role: 'user', text: 'What is EBOO therapy?' }, { role: 'assistant', text: '…' }, { role: 'user', text: 'How long is it?' }])
assert.equal(turns[0].role, 'user')
assert.match(searchQuery(turns), /EBOO/)
assert.equal(cleanTurns([{ role: 'user', text: 'a'.repeat(5000) }])[0].text.length, 600)
assert.equal(searchQuery(cleanTurns([{ role: 'user', text: 'Tell me about the salt room prices' }, { role: 'assistant', text: '…' }, { role: 'user', text: 'Are you hiring nurses?' }])), 'Are you hiring nurses?')
assert.match(searchQuery(cleanTurns([{ role: 'user', text: 'Tell me about the salt room' }, { role: 'assistant', text: '…' }, { role: 'user', text: 'And the price?' }])), /salt room/)

// Only pages that exist become buttons; tags and addresses never reach the visitor.
const r = parseReply('You can start on the **Become a Patient** page https://evil.example/x . [[link:/become-a-patient]] [[link:https://evil.example/]] [[link:/nope/]] [[link:/booking/]] [[link:/team/]] [[call]] [[open:/patient/x]]', index)
assert.deepEqual(r.links.map((l) => l.path), ['/become-a-patient/', '/booking/']); assert.equal(r.call, true)
assert.equal(r.text, 'You can start on the Become a Patient page.')
assert.equal(cleanPath('https://helixona.com/a/b?x=1#y'), '/a/b/'); assert.equal(cleanPath('/'), '/')

const sys = buildSystem(index, retrieve(index, 'Do you take insurance?'))
assert.match(sys, /Understanding Insurance at Helixona: \/understanding-insurance-at-helixona\//)
console.log(`\nAll checks passed. ${index.list.length} pages, ${index.chunks.length} passages. One turn sends about ${Math.round(sys.length / 4)} tokens of instructions and website text.`)
