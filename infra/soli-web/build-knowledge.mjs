// Builds knowledge.json: the copy of the website's text that ships with the service (used when the live copy
// cannot be read). Run:  node build-knowledge.mjs [site address]
// It asks the site for its own export first (the theme's /hx/v1/soli-knowledge); a site whose theme does not
// have it yet is read page by page through the standard WordPress addresses.
import fs from 'node:fs'
import { strip, cleanPath, validKnowledge } from './core.mjs'

const SITE = (process.argv[2] || 'https://helixona.com/development').replace(/\/+$/, '')
const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36'
const get = (url, o = {}) => fetch(url, { headers: { 'user-agent': UA, accept: '*/*' }, ...o })
const SKIP = new Set(['/home/', '/new-intake/', '/blog/'])

async function fromTheme() {
  try { const r = await get(`${SITE}/?rest_route=/hx/v1/soli-knowledge`); if (!r.ok) return null; const k = await r.json(); return validKnowledge(k) ? k : null } catch { return null }
}

async function all(type) {
  const out = []
  for (let page = 1; page < 10; page++) {
    const r = await get(`${SITE}/?rest_route=/wp/v2/${type}&per_page=100&page=${page}&_fields=slug,link,title,content`)
    if (!r.ok) break
    const list = await r.json(); out.push(...list)
    if (list.length < 100) break
  }
  return out
}

/** The readable part of a full page: what is inside <main>, or the body without header, navigation and footer. */
function mainText(html) {
  const m = html.match(/<main\b[\s\S]*<\/main>/i)
  const body = m ? m[0] : html.replace(/^[\s\S]*<body[^>]*>/i, '')
  return strip(body.replace(/<(header|footer|nav)\b[\s\S]*?<\/\1>/gi, ' '))
}

async function fromPages() {
  const base = new URL(SITE + '/').pathname
  const pages = []
  for (const type of ['pages', 'posts']) {
    for (const p of await all(type)) {
      const path = cleanPath('/' + new URL(p.link).pathname.slice(base.length))
      if (SKIP.has(path)) continue
      const live = await get(p.link, { redirect: 'manual' })
      if (live.status >= 300) { console.log('  skipped (moved or not public):', path); continue }
      let text = strip(p.content?.rendered)
      if (text.length < 200) text = mainText(await live.text())
      const title = path === '/' ? 'Home' : strip(p.title?.rendered)
      if (text.length < 80) { console.log('  skipped (no text):', path); continue }
      pages.push({ path, title, text, terms: [] })
    }
  }
  return { site: SITE, built: new Date().toISOString(), pages }
}

let k = await fromTheme()
console.log(k ? 'Read from the site\'s own export.' : 'The site has no export yet; reading it page by page…')
if (!k) k = await fromPages()
if (!validKnowledge(k)) { console.error('The site did not return usable content. Nothing written.'); process.exit(1) }
fs.writeFileSync(new URL('./knowledge.json', import.meta.url), JSON.stringify(k))
console.log(`knowledge.json: ${k.pages.length} pages, ${k.pages.reduce((s, p) => s + p.text.length, 0)} characters`)
