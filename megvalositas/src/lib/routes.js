// Nyelvi útvonalak — EGYETLEN FORRÁS. A magyar a gyökérben él (nincs /hu), az angol
// /en, a német /de alatt, a saját nyelvén elnevezett címekkel. Ezt használja az App
// (útvonalak), a nyelvváltó (az adott oldal megfelelője), a hreflang, a sitemap és az
// előrenderelés is. Tiszta JS (nincs React), így a build-scriptek is importálhatják.
import { activeJobs, findJob } from './jobs.js'

export const LANGS = ['HU', 'EN', 'DE']
export const DEFAULT_LANG = 'HU'
export const HREFLANG = { HU: 'hu', EN: 'en', DE: 'de' }
const PREFIX = { HU: '', EN: '/en', DE: '/de' }

// Oldal-kulcs → cím nyelvenként.
export const PAGES = {
  home:     { HU: '/', EN: '/en', DE: '/de' },
  about:    { HU: '/rolunk', EN: '/en/about', DE: '/de/ueber-uns' },
  services: { HU: '/szolgaltatasok', EN: '/en/services', DE: '/de/leistungen' },
  projects: { HU: '/projektjeink', EN: '/en/projects', DE: '/de/projekte' },
  careers:  { HU: '/karrier', EN: '/en/careers', DE: '/de/karriere' },
  contact:  { HU: '/kapcsolat', EN: '/en/contact', DE: '/de/kontakt' },
  privacy:  { HU: '/adatvedelem', EN: '/en/privacy', DE: '/de/datenschutz' },
  terms:    { HU: '/aszf', EN: '/en/terms', DE: '/de/agb' },
  imprint:  { HU: '/impresszum', EN: '/en/legal-notice', DE: '/de/impressum' },
}

// Oldalon belüli horgonyok (#...) nyelvenként: kulcs → { HU, EN, DE }. A kulcs a
// szolgáltatás slugja, ill. 'faq'. Ami nincs itt, változatlanul marad.
const ANCHORS = {
  faq: { HU: 'gyik', EN: 'faq', DE: 'faq' },
  bms: { HU: 'bms', EN: 'bms', DE: 'gebaeudeleittechnik' },
  energiaellatas: { HU: 'energiaellatas', EN: 'power-supply', DE: 'energieversorgung' },
  berendezesgyartas: { HU: 'berendezesgyartas', EN: 'equipment-manufacturing', DE: 'schaltschrankbau' },
  karbantartas: { HU: 'karbantartas', EN: 'maintenance', DE: 'wartung' },
  felulvizsgalat: { HU: 'felulvizsgalat', EN: 'inspections', DE: 'pruefungen' },
  'kotottpalyas-kozlekedes': { HU: 'kotottpalyas-kozlekedes', EN: 'rail-transport', DE: 'schienenverkehr' },
  'tisztateri-villamoskivitelezes': { HU: 'tisztateri-villamoskivitelezes', EN: 'cleanroom', DE: 'reinraum' },
  scada: { HU: 'scada', EN: 'scada', DE: 'scada' },
  knx: { HU: 'knx', EN: 'knx', DE: 'knx' },
  poziciok: { HU: 'nyitott-poziciok', EN: 'open-positions', DE: 'offene-stellen' },
}
export const anchor = (key, lang = DEFAULT_LANG) => ANCHORS[key]?.[lang] ?? key
// Nyelvváltáskor a horgony átfordítása ('#faq' EN → '#gyik' HU); ismeretlent nem bánt.
export function translateHash(hash, from, to) {
  if (!hash) return ''
  const id = hash.replace(/^#/, '')
  const key = Object.keys(ANCHORS).find((k) => ANCHORS[k][from] === id)
  return '#' + (key ? anchor(key, to) : id)
}

const APPLY = { HU: 'jelentkezes', EN: 'apply', DE: 'bewerbung' }

// Állások címe nyelvenként: a magyar az "azonosito", az angol/német a fájl "slug" mezője
// (data/allasok.json, src/lib/jobs.js). Csak a látható (aktív) állások.
export const jobSlug = (id, lang) => findJob(id)?.slugs[lang] ?? id

// A lokalizált címrészből az állás azonosítója; ismeretlennél (vagy ha az adott nyelven
// nincs meg az állás) null.
export function jobFromSlug(slug, lang) {
  return activeJobs(lang).find((j) => j.slugs[lang] === slug)?.id ?? null
}

// Cím előállítása: localePath('services', 'DE') → '/de/leistungen';
// állásnál: localePath('job', 'EN', { slug }) / localePath('apply', 'EN', { slug }).
export function localePath(key, lang = DEFAULT_LANG, { slug, hash } = {}) {
  let p
  if (key === 'job' || key === 'apply') {
    p = `${PAGES.careers[lang]}/${jobSlug(slug, lang)}${key === 'apply' ? `/${APPLY[lang]}` : ''}`
  } else {
    p = PAGES[key]?.[lang] ?? PAGES.home[lang]
  }
  return hash ? `${p}#${anchor(hash, lang)}` : p
}

// A cím nyelve az előtagból (/en, /de); minden más magyar.
export function langFromPath(pathname = '/') {
  const m = /^\/(en|de)(\/|$)/.exec(pathname)
  return m ? m[1].toUpperCase() : 'HU'
}

const trim = (p) => (p.length > 1 ? p.replace(/\/+$/, '') : p)

// Cím → { key, lang, slug? }; ismeretlen címnél null.
export function resolvePath(pathname) {
  const path = trim(pathname || '/')
  const lang = langFromPath(path)
  for (const [key, byLang] of Object.entries(PAGES)) {
    if (byLang[lang] === path) return { key, lang }
  }
  const base = PAGES.careers[lang]
  if (path.startsWith(base + '/')) {
    const [s, apply, extra] = path.slice(base.length + 1).split('/')
    const slug = jobFromSlug(s, lang)
    if (slug && !extra && (!apply || apply === APPLY[lang])) return { key: apply ? 'apply' : 'job', lang, slug }
  }
  return null
}

// Ugyanannak az oldalnak a címe mindhárom nyelven (nyelvváltó). Ismeretlen címnél a
// nyelvek főoldala; olyan állásnál, ami egy nyelven nincs meg, ott a Karrier oldal.
export function alternates(pathname) {
  const r = resolvePath(pathname)
  return Object.fromEntries(LANGS.map((l) => {
    if (!r) return [l, PAGES.home[l]]
    if ((r.key === 'job' || r.key === 'apply') && !findJob(r.slug)?.text[l]) return [l, PAGES.careers[l]]
    return [l, localePath(r.key, l, { slug: r.slug })]
  }))
}

// hreflang-párok: csak a valódi nyelvi megfelelők (egy csak magyar állásnál csak a magyar).
export function hreflangAlternates(pathname) {
  const r = resolvePath(pathname)
  if (!r) return {}
  const alt = alternates(pathname)
  const langs = r.key === 'job' || r.key === 'apply' ? LANGS.filter((l) => findJob(r.slug)?.text[l]) : LANGS
  return Object.fromEntries(langs.map((l) => [l, alt[l]]))
}

// Az összes előrenderelendő / sitemapbe kerülő cím: [{ path, key, lang, slug? }].
// A jelentkezési oldalak nem kerülnek a sitemapbe (űrlap), de előrenderelődnek.
export function allRoutes({ includeApply = true } = {}) {
  const out = []
  for (const lang of LANGS) {
    for (const key of Object.keys(PAGES)) out.push({ path: PAGES[key][lang], key, lang })
    for (const j of activeJobs(lang)) {
      out.push({ path: localePath('job', lang, { slug: j.id }), key: 'job', lang, slug: j.id })
      if (includeApply) out.push({ path: localePath('apply', lang, { slug: j.id }), key: 'apply', lang, slug: j.id })
    }
  }
  return out
}

// Útvonal-minták a React Routernek, nyelvenként (az állásoknál :slug paraméterrel).
export function routePatterns() {
  const out = []
  for (const lang of LANGS) {
    for (const key of Object.keys(PAGES)) out.push({ key, lang, path: PAGES[key][lang] })
    out.push({ key: 'job', lang, path: `${PAGES.careers[lang]}/:slug` })
    out.push({ key: 'apply', lang, path: `${PAGES.careers[lang]}/:slug/${APPLY[lang]}` })
  }
  return out
}
