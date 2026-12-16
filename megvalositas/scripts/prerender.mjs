// Előrenderelés (build után fut): minden nyelvi oldalról kész HTML a dist/ alá.
//
// Miért: az oldal kliensoldali React. A Google lefuttatja a JavaScriptet, az AI-keresők
// robotjai (GPTBot, ClaudeBot, PerplexityBot) és sok előnézet-készítő viszont nem, nekik
// enélkül üres <div id="root"> jutna. Így minden cím a saját tartalmával, címével,
// leírásával, canonical- és hreflang-linkjeivel érkezik; a böngészőben a React ugyanazt
// rendereli újra (a main.jsx a render előtt betölti a nyelvet és az oldal kódját).
//
// Hogyan: a dist/ üres SPA-vázát kiszolgáljuk egy helyi szerverrel, a gépen lévő Chrome-mal
// (playwright-core, külön böngésző letöltése nélkül) megnyitjuk az összes címet, és a
// renderelt tartalmat a vázba írjuk. A váz 404.html néven megmarad: az ismeretlen címeket
// az kapja (404-es státusszal), és a React ott a 404-oldalt rendereli.
//
// Kimenet: '/' → dist/index.html, '/rolunk' → dist/rolunk.html, '/en/about' → dist/en/about.html
// (Apache: .htaccess, Cloudflare: html_handling automatikusan kiszolgálja kiterjesztés nélkül).
import { createServer } from 'node:http'
import { readFileSync, writeFileSync, mkdirSync, existsSync, statSync } from 'node:fs'
import { dirname, extname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { chromium } from 'playwright-core'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..')
const dist = join(root, 'dist')
const { loadJobsForBuild } = await import('./lib/jobs-node.mjs')
await loadJobsForBuild({ quiet: true }) // az állásoldalak listája a data/allasok.json-ból
const { allRoutes } = await import('../src/lib/routes.js')

const shell = readFileSync(join(dist, 'index.html'), 'utf8')
if (!shell.includes('<div id="root"></div>')) throw new Error('prerender: a dist/index.html nem üres SPA-váz (már előrenderelt?). Futtasd újra a vite buildet.')
// 404-váz: saját cím + noindex (a React a 404-oldalt rendereli, a státusz a szervertől 404)
writeFileSync(join(dist, '404.html'), shell
  .replace(/<title>[^<]*<\/title>/, '<title>404 · Debaru Kft.</title>')
  .replace('</head>', '  <meta name="robots" content="noindex" />\n</head>'))
// Állás-váz: a tárhelyen (allasok.json) később felvett, még elő nem renderelt állás címét
// az Apache ezzel szolgálja ki 200-zal (.htaccess), a React az api/allasok.php-ból rendereli.
writeFileSync(join(dist, '_allas.html'), shell)

const TYPES = { '.js': 'text/javascript', '.css': 'text/css', '.json': 'application/json', '.svg': 'image/svg+xml', '.png': 'image/png', '.jpg': 'image/jpeg', '.webp': 'image/webp', '.woff2': 'font/woff2', '.ico': 'image/x-icon', '.xml': 'application/xml', '.txt': 'text/plain', '.webmanifest': 'application/manifest+json' }

// Helyi szerver: létező fájl → a fájl; minden más → az üres váz (az oldalak a kliensen renderelnek).
const snapshot = readFileSync(join(root, 'src/data/allasok.snapshot.json'))
const server = createServer((req, res) => {
  const p = decodeURIComponent(new URL(req.url, 'http://x').pathname)
  // a tárhely api/allasok.php-ja helyett a buildkori (csak látható) állások
  if (p === '/api/allasok.php') { res.writeHead(200, { 'content-type': 'application/json' }); res.end(snapshot); return }
  const file = join(dist, p)
  if (file.startsWith(dist) && extname(p) && existsSync(file) && statSync(file).isFile()) {
    res.writeHead(200, { 'content-type': TYPES[extname(p)] || 'application/octet-stream' })
    res.end(readFileSync(file))
  } else if (extname(p) && extname(p) !== '.html') {
    res.writeHead(404); res.end()
  } else {
    res.writeHead(200, { 'content-type': 'text/html; charset=utf-8' }); res.end(shell)
  }
})
await new Promise((ok) => server.listen(0, '127.0.0.1', ok))
const base = `http://127.0.0.1:${server.address().port}`

let browser
try {
  browser = await chromium.launch({ channel: process.env.PRERENDER_CHROME_CHANNEL || 'chrome' })
} catch (e) {
  // A Cloudflare Workers Builds gépén (workers.dev előnézet, WORKERS_CI=1) nincs Chrome: ott
  // minden cím az üres vázat kapja, és a böngészőben a React rendereli (az előnézet noindex,
  // előrenderelés nélkül is teljes). Máshol (helyi / éles build) a hiányzó Chrome hiba marad.
  if (process.env.WORKERS_CI !== '1') throw e
  for (const r of allRoutes()) {
    if (r.path === '/') continue
    const file = join(dist, `${r.path.slice(1)}.html`)
    mkdirSync(dirname(file), { recursive: true })
    writeFileSync(file, shell)
  }
  server.close()
  console.warn(`prerender: nincs Chrome (${e.message.split('\n')[0]}); előnézet: ${allRoutes().length} cím üres vázzal, kliensoldali rendereléssel.`)
  process.exit(0)
}
const context = await browser.newContext({ viewport: { width: 1366, height: 900 }, serviceWorkers: 'block' })
// külső hívások (térkép, YouTube, Turnstile, analitika) nem kellenek a pillanatképhez
await context.route(/^https?:\/\/(?!127\.0\.0\.1)/, (r) => r.abort())

const esc = (s) => s.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;')
// A cserék mindig függvénnyel: szöveges cserénél a tartalomban lévő „$&”, „$1”, „$'” minta
// (pl. egy állásleírásban) a regex-találatra cserélődne, és elrontaná az oldalt.
const setMeta = (html, attr, name, value) => value == null ? html
  : html.replace(new RegExp(`(<meta ${attr}="${name}" content=")[^"]*(")`), (_, a, b) => a + esc(value) + b)

const routes = allRoutes().slice(0, Number(process.env.PRERENDER_LIMIT) || undefined)
const T0 = Date.now()
const lap = (m) => process.env.PRERENDER_DEBUG && console.log(`${((Date.now() - T0) / 1000).toFixed(1)}s ${m}`)
let n = 0
for (const r of routes) {
  const page = await context.newPage()
  const errors = []
  page.on('pageerror', (e) => errors.push(e.message))
  lap(`${r.path} newPage`)
  await page.goto(base + r.path, { waitUntil: 'domcontentloaded' })
  lap(`${r.path} goto`)
  await page.waitForSelector('#root h1', { timeout: 15000 })
  lap(`${r.path} h1`)
  await page.waitForTimeout(250) // effektek: cím, meta, JSON-LD, hreflang

  const snap = await page.evaluate(() => {
    const rootEl = document.getElementById('root').cloneNode(true)
    // Átmeneti, kliensoldali elemek nem kellenek a HTML-be (a React újra hozzáadja).
    rootEl.querySelectorAll('.cookie-banner, .toast, .toasts, script, iframe, noscript').forEach((el) => el.remove())
    // A belépő animációk KEZDŐ állapota (mint a React első renderjén), hogy a betöltéskor
    // ne villanjon: a látható tartalom → rejtett → beúszás helyett csak beúszás legyen.
    rootEl.querySelectorAll('[data-reveal], [data-reveal-stagger]').forEach((el) => {
      el.classList.remove('in')
      if (!el.getAttribute('class')) el.removeAttribute('class')
    })
    const meta = (sel) => document.head.querySelector(sel)?.getAttribute('content') ?? null
    const lds = [...document.head.querySelectorAll('script[type="application/ld+json"]')].slice(1).map((s) => s.textContent)
    const alts = [...document.head.querySelectorAll('link[rel="alternate"][hreflang]')].map((l) => [l.hreflang, l.href])
    return {
      html: rootEl.innerHTML,
      lang: document.documentElement.lang,
      title: document.title,
      desc: meta('meta[name="description"]'),
      ogTitle: meta('meta[property="og:title"]'),
      ogDesc: meta('meta[property="og:description"]'),
      ogUrl: meta('meta[property="og:url"]'),
      ogLocale: meta('meta[property="og:locale"]'),
      twTitle: meta('meta[name="twitter:title"]'),
      twDesc: meta('meta[name="twitter:description"]'),
      canonical: document.head.querySelector('link[rel="canonical"]')?.getAttribute('href'),
      robots: meta('meta[name="robots"][data-page]'),
      lds,
      alts,
    }
  })
  await page.close()
  if (errors.length) throw new Error(`prerender: hiba a(z) ${r.path} oldalon: ${errors[0]}`)

  let out = shell.replace(/<html lang="[^"]*"/, () => `<html lang="${esc(snap.lang)}"`)
  out = out.replace(/<title>[^<]*<\/title>/, () => `<title>${esc(snap.title)}</title>`)
  out = setMeta(out, 'name', 'description', snap.desc)
  out = setMeta(out, 'property', 'og:title', snap.ogTitle)
  out = setMeta(out, 'property', 'og:description', snap.ogDesc)
  out = setMeta(out, 'property', 'og:url', snap.ogUrl)
  out = setMeta(out, 'property', 'og:locale', snap.ogLocale)
  out = setMeta(out, 'name', 'twitter:title', snap.twTitle)
  out = setMeta(out, 'name', 'twitter:description', snap.twDesc)
  if (snap.canonical) out = out.replace(/(<link rel="canonical" href=")[^"]*(")/, (_, a, b) => a + esc(snap.canonical) + b)
  const head = [
    ...snap.alts.map(([hl, href]) => `<link rel="alternate" hreflang="${esc(hl)}" href="${esc(href)}" />`),
    ...(snap.robots ? [`<meta name="robots" content="${esc(snap.robots)}" />`] : []),
    ...snap.lds.map((j) => `<script type="application/ld+json">${j.replace(/</g, '\\u003c')}</script>`),
  ].map((l) => `  ${l}\n`).join('')
  out = out.replace('</head>', () => `${head}</head>`)
  out = out.replace('<div id="root"></div>', () => `<div id="root">${snap.html}</div>`)

  const file = r.path === '/' ? join(dist, 'index.html') : join(dist, `${r.path.slice(1)}.html`)
  mkdirSync(dirname(file), { recursive: true })
  writeFileSync(file, out)
  n++
}

await browser.close()
server.close()
console.log(`prerender: ${n} oldal -> dist/ (+ 404.html és _allas.html váz)`)
