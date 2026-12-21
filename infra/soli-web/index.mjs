// Soli on the Helixona website. One AWS Lambda behind a Function URL (same account and same AssemblyAI key as
// the patient app's Soli, but a separate function: nothing here touches helixona-soli-voice).
//   POST /hello  -> Soli's greeting, spoken (no model call; the audio is kept in memory)
//   POST /token  -> short-lived AssemblyAI streaming token for the visitor's microphone
//   POST /reply  -> Soli's answer from the website's own text (AssemblyAI LLM Gateway; Amazon Bedrock as backup),
//                   spoken by AssemblyAI text-to-speech, voice "Montgomery" (Amazon Polly as backup)
// The website's text is read from the site itself (KNOWLEDGE_URL) and refreshed every 30 minutes; knowledge.json,
// shipped with the function, is used when the site cannot be read.
// Every visitor has a limit per hour and per day, and the whole service has one per day (DynamoDB counters,
// which keep a scrambled form of the address only and expire on their own). No conversation is stored.
import fs from 'node:fs'
import crypto from 'node:crypto'
import { SecretsManagerClient, GetSecretValueCommand } from '@aws-sdk/client-secrets-manager'
import { BedrockRuntimeClient, ConverseCommand } from '@aws-sdk/client-bedrock-runtime'
import { PollyClient, SynthesizeSpeechCommand } from '@aws-sdk/client-polly'
import { DynamoDBClient, UpdateItemCommand } from '@aws-sdk/client-dynamodb'
import { GREET, GREETING, buildIndex, buildSystem, cleanTurns, parseReply, retrieve, searchQuery, validKnowledge } from './core.mjs'

const secrets = new SecretsManagerClient({})
const bedrock = new BedrockRuntimeClient({})
const polly = new PollyClient({})
const dynamo = new DynamoDBClient({})
const env = process.env
const ALLOWED = (env.ALLOWED_ORIGINS || '').split(',').map((s) => s.trim()).filter(Boolean)
const num = (v, d) => (Number.isFinite(Number(v)) && Number(v) > 0 ? Number(v) : d)
// How much one visitor (one internet address) and everyone together may use.
const LIMITS = {
  reply: { hour: num(env.REPLIES_PER_HOUR, 30), day: num(env.REPLIES_PER_DAY, 80), all: num(env.REPLIES_ALL_PER_DAY, 3000) },
  token: { hour: num(env.MIC_PER_HOUR, 12), day: num(env.MIC_PER_DAY, 30), all: num(env.MIC_ALL_PER_DAY, 1500) },
  hello: { hour: num(env.HELLO_PER_HOUR, 20), day: num(env.HELLO_PER_DAY, 60), all: num(env.HELLO_ALL_PER_DAY, 6000) },
}

const json = (statusCode, body) => ({ statusCode, headers: { 'content-type': 'application/json', 'cache-control': 'no-store' }, body: JSON.stringify(body) })

let apiKey
async function key() {
  if (!apiKey) apiKey = (await secrets.send(new GetSecretValueCommand({ SecretId: env.ASSEMBLYAI_SECRET }))).SecretString.trim()
  return apiKey
}

/* ---------- limits ---------- */
async function count(k, ttl) {
  const r = await dynamo.send(new UpdateItemCommand({ TableName: env.LIMITS_TABLE, Key: { k: { S: k } },
    UpdateExpression: 'ADD n :one SET expires = if_not_exists(expires, :t)',
    ExpressionAttributeValues: { ':one': { N: '1' }, ':t': { N: String(ttl) } }, ReturnValues: 'UPDATED_NEW' }))
  return Number(r.Attributes?.n?.N || 0)
}
/** true when this visitor (or the whole service) has used up the allowance for this kind of request. */
async function overLimit(kind, ip) {
  if (!env.LIMITS_TABLE) return false
  const now = Math.floor(Date.now() / 1000); const hour = Math.floor(now / 3600); const day = Math.floor(now / 86400)
  const who = crypto.createHash('sha256').update(`${env.LIMITS_SALT || 'soli'}|${ip}`).digest('hex').slice(0, 24)
  const L = LIMITS[kind]
  try {
    const [h, d, a] = await Promise.all([
      count(`${kind}#${who}#h${hour}`, (hour + 2) * 3600),
      count(`${kind}#${who}#d${day}`, (day + 2) * 86400),
      count(`${kind}#all#d${day}`, (day + 2) * 86400),
    ])
    if (a > L.all) console.log('limit', kind, 'service-wide daily limit reached')
    return h > L.hour || d > L.day || a > L.all
  } catch (e) {
    // The counters are down: answer anyway (the function's concurrency cap still bounds the cost) and say so in the log.
    console.log('limits unavailable', e.name, e.message)
    return false
  }
}

/* ---------- the website's text ---------- */
let site = null // { index, at }
async function knowledge() {
  if (site && Date.now() - site.at < 30 * 60 * 1000) return site.index
  let k = null
  if (env.KNOWLEDGE_URL) {
    try {
      const r = await fetch(env.KNOWLEDGE_URL, { signal: AbortSignal.timeout(site ? 2500 : 5000),
        headers: { accept: 'application/json', 'user-agent': 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36 HelixonaSoli/1.0' } })
      const d = r.ok ? await r.json() : null
      if (validKnowledge(d)) k = d; else console.log('knowledge', 'the site answered', r.status, 'without usable content')
    } catch (e) { console.log('knowledge', e.name, e.message) }
  }
  if (!k && site) { site.at = Date.now() - 25 * 60 * 1000; return site.index } // keep what we have, try again in 5 minutes
  let from = 'site'
  if (!k) { k = JSON.parse(fs.readFileSync(new URL('./knowledge.json', import.meta.url), 'utf8')); from = 'shipped copy' }
  site = { index: buildIndex(k), at: from === 'site' ? Date.now() : Date.now() - 25 * 60 * 1000, from }
  console.log('knowledge loaded from the', from, '-', site.index.list.length, 'pages')
  return site.index
}

/* ---------- voice ---------- */
async function speak(text) {
  try {
    const r = await fetch('https://tts.us.assemblyai.com/v1/speech', { method: 'POST', signal: AbortSignal.timeout(12000), headers: { authorization: await key(), 'content-type': 'application/json' },
      body: JSON.stringify({ text: text.slice(0, 1500), voice_id: env.VOICE_ID || 'aai-montgomery', language: 'english', encoding: 'mp3', bit_rate: 64000, stream: false }) })
    if (r.ok) return Buffer.from(await r.arrayBuffer()).toString('base64')
    console.log('assemblyai tts', r.status, (await r.text()).slice(0, 300))
  } catch (e) { console.log('assemblyai tts', e.name, e.message) }
  try {
    const r = await polly.send(new SynthesizeSpeechCommand({ Text: text.slice(0, 1500), OutputFormat: 'mp3', VoiceId: 'Matthew', Engine: 'neural' }))
    return Buffer.from(await r.AudioStream.transformToByteArray()).toString('base64')
  } catch (e) { console.log('polly', e.name) }
  return null
}
let helloAudio = null

/* ---------- the answer ---------- */
const GATEWAY_MODELS = (env.GATEWAY_MODELS || 'claude-haiku-5-5,claude-haiku-4-5-20251001,claude-sonnet-4-6,gemini-2.5-flash,gpt-5-mini').split(',').map((x) => x.trim()).filter(Boolean)
let goodModel
async function think(system, turns) {
  const messages = [{ role: 'system', content: system }, ...turns.map((m) => ({ role: m.role, content: m.text }))]
  for (const model of goodModel ? [goodModel] : GATEWAY_MODELS) {
    try {
      const r = await fetch('https://llm-gateway.assemblyai.com/v1/chat/completions', { method: 'POST', signal: AbortSignal.timeout(14000), headers: { authorization: await key(), 'content-type': 'application/json' }, body: JSON.stringify({ model, max_tokens: 260, temperature: 0.3, messages }) })
      const d = await r.json()
      const c = d?.choices?.[0]?.message?.content
      const t = typeof c === 'string' ? c : Array.isArray(c) ? c.map((x) => x.text || '').join('') : ''
      if (r.ok && t.trim()) { goodModel = model; return { text: t.trim(), model } }
      console.log('llm gateway', model, r.status, JSON.stringify(d).slice(0, 240))
    } catch (e) { console.log('llm gateway', model, e.name, e.message) }
  }
  goodModel = undefined
  const out = await bedrock.send(new ConverseCommand({ modelId: env.MODEL_ID, system: [{ text: system }], messages: turns.map((m) => ({ role: m.role, content: [{ text: m.text }] })), inferenceConfig: { maxTokens: 260, temperature: 0.3 } }))
  return { text: (out.output?.message?.content || []).map((c) => c.text || '').join('').trim(), model: 'backup' }
}

export const handler = async (event) => {
  const origin = event.headers?.origin || ''
  if (ALLOWED.length && !ALLOWED.includes(origin)) return json(403, { error: 'origin not allowed' })
  if ((event.requestContext?.http?.method || 'POST') !== 'POST') return json(405, { error: 'POST only' })
  const path = event.rawPath || '/'
  const ip = event.requestContext?.http?.sourceIp || 'unknown'
  const kind = path.endsWith('/hello') ? 'hello' : path.endsWith('/token') ? 'token' : path.endsWith('/reply') ? 'reply' : null
  if (!kind) return json(404, { error: 'not found' })
  try {
    if ((event.body || '').length > 20000) return json(413, { error: 'too long' })
    if (await overLimit(kind, ip)) return json(429, { error: 'limit' })
    const body = JSON.parse((event.isBase64Encoded ? Buffer.from(event.body || '', 'base64').toString('utf8') : event.body) || '{}')

    if (kind === 'hello') {
      if (body.voice !== false && !helloAudio) helloAudio = await speak(GREETING)
      knowledge().catch(() => {}) // warm up while the visitor reads the greeting
      return json(200, { text: GREETING, links: [], call: false, audio: body.voice === false ? null : helloAudio })
    }

    if (kind === 'token') {
      const r = await fetch('https://token.assemblyai.com/v1/token', { method: 'POST', signal: AbortSignal.timeout(8000), headers: { authorization: await key(), 'content-type': 'application/json' }, body: JSON.stringify({ product: 'streaming', expires_in_seconds: 60, max_session_duration_seconds: 180 }) })
      const d = await r.json()
      if (!r.ok) { console.log('assemblyai', r.status, JSON.stringify(d)); return json(502, { error: 'speech service refused the request' }) }
      return json(200, { token: d.token })
    }

    const turns = cleanTurns(body.messages)
    if (!turns.length || turns[turns.length - 1].role !== 'user') return json(400, { error: 'nothing to answer' })
    const index = await knowledge()
    const system = buildSystem(index, retrieve(index, searchQuery(turns)))
    const { text: raw, model } = await think(system, turns.map((t) => (t.text === GREET ? { ...t, text: '(The visitor opened the assistant.)' } : t)))
    const ans = parseReply(raw, index)
    if (!ans.text) return json(502, { error: 'no answer' })
    return json(200, { ...ans, model, audio: body.voice === false ? null : await speak(ans.text) })
  } catch (e) {
    console.log('error', e.name, e.message)
    return json(500, { error: e.name || 'error' })
  }
}
