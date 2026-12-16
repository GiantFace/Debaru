// public/sitemap.xml generálása (build előtt fut).
//
// Két dolgot old meg:
//  1. az aloldalak listája az adatmodulokból jön, tehát új projekt vagy állás
//     felvételekor nem lehet elfelejteni a sitemapet frissíteni;
//  2. minden URL kap <lastmod>-ot, a hozzá tartozó forrásfájlok utolsó commit-
//     dátumából (git); nem commitolt módosításnál és git nélkül a fájlok módosítási ideje.
//
// A lastmod szándékosan oldalanként külön fájllistából számol, nem a teljes
// i18n szótárból: így egy apró szövegjavítás nem jelenti azt minden kereső felé,
// hogy az összes aloldal megváltozott.
import { execFileSync } from 'node:child_process'
import { statSync, writeFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..')
const ORIGIN = 'https://debaru.hu'

const { loadJobsForBuild } = await import('./lib/jobs-node.mjs')
await loadJobsForBuild({ quiet: true }) // az állásoldalak a data/allasok.json-ból
const { allRoutes, hreflangAlternates, HREFLANG } = await import('../src/lib/routes.js')

const PAGE = 'src/pages'
const DATA = 'src/data'

// oldal-kulcs -> [prioritás, változási gyakoriság, a tartalmát adó forrásfájlok]
const META = {
  home: [1.0, 'monthly', [`${PAGE}/Home.jsx`, `${DATA}/partners.js`, `${DATA}/videos.js`]],
  about: [0.8, 'monthly', [`${PAGE}/About.jsx`, `${DATA}/about.js`]],
  services: [0.9, 'monthly', [`${PAGE}/Services.jsx`, `${DATA}/services.js`]],
  projects: [0.9, 'monthly', [`${PAGE}/Projects.jsx`, `${DATA}/projects.js`]],
  careers: [0.8, 'weekly', [`${PAGE}/Careers.jsx`, `${DATA}/careers.js`, 'data/allasok.json']],
  job: [0.6, 'weekly', [`${PAGE}/JobDetail.jsx`, 'data/allasok.json']],
  contact: [0.9, 'monthly', [`${PAGE}/Contact.jsx`, `${DATA}/contact.js`, `${DATA}/siteGuide.js`]],
  privacy: [0.3, 'yearly', [`${PAGE}/Legal.jsx`]],
  terms: [0.3, 'yearly', [`${PAGE}/Legal.jsx`]],
  imprint: [0.3, 'yearly', [`${PAGE}/Legal.jsx`]],
}
// minden nyelvi változat (a jelentkezési űrlapok noindexesek, nem kerülnek bele)
const pages = allRoutes({ includeApply: false }).map((r) => [r.path, ...META[r.key]])

const mtimeDate = (files) => {
  const times = files.map((f) => { try { return statSync(resolve(root, f)).mtimeMs } catch { return 0 } })
  const newest = Math.max(0, ...times)
  return new Date(newest || Date.now()).toISOString().slice(0, 10)
}

const lastmod = (files) => {
  try {
    // még nem commitolt módosítás → a fájl módosítási ideje a friss
    const dirty = execFileSync('git', ['status', '--porcelain', '--', ...files], { cwd: root, encoding: 'utf8' }).trim()
    if (dirty) return mtimeDate(files)
    const out = execFileSync('git', ['log', '-1', '--format=%cs', '--', ...files], { cwd: root, encoding: 'utf8' }).trim()
    if (/^\d{4}-\d{2}-\d{2}$/.test(out)) return out
  } catch { /* nincs git vagy nincs commit — jöhet a tartalék */ }
  return mtimeDate(files)
}

// minden URL mellé a nyelvi párjai (hreflang) és az x-default (a magyar)
const altLinks = (path) => {
  const alt = hreflangAlternates(path) // csak magyar állásnál csak a magyar
  return [...Object.entries(alt).map(([l, p]) => [HREFLANG[l], p]), ['x-default', alt.HU]]
    .map(([hl, p]) => `\n    <xhtml:link rel="alternate" hreflang="${hl}" href="${ORIGIN}${p}"/>`).join('')
}
const rows = pages.map(([path, priority, changefreq, files]) =>
  `  <url><loc>${ORIGIN}${path}</loc><lastmod>${lastmod(files)}</lastmod>` +
  `<changefreq>${changefreq}</changefreq><priority>${priority.toFixed(1)}</priority>${altLinks(path)}\n  </url>`)

const xml = `<?xml version="1.0" encoding="UTF-8"?>
<!-- GENERÁLT: a scripts/gen-sitemap.mjs állítja elő build előtt. Kézzel ne szerkeszd;
     az oldallista és a nyelvi címek a src/lib/routes.js-ből jönnek. -->
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">
${rows.join('\n')}
</urlset>
`

writeFileSync(resolve(root, 'public/sitemap.xml'), xml)
console.log(`gen-sitemap: ${rows.length} URL -> public/sitemap.xml`)
