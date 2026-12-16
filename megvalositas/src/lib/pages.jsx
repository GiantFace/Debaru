import { lazy } from 'react'
import { photos, PORTRAIT_MEDIA } from '../data/photos.js'
import { findJob } from './jobs.js'
import { resolvePath } from './routes.js'

// Route-onkénti code-splitting, ELŐTÖLTHETŐ oldalakkal. A `preload()` letölti az oldal
// kódját; ha már megjött, az oldal szinkron renderel (nincs Suspense-villanás), így a
// lapváltás-animáció a kész új oldalról készít pillanatképet.
function lazyPage(factory) {
  let Loaded = null
  let promise = null
  const preload = () => {
    if (!promise) {
      promise = factory().then((m) => (Loaded = m.default)).catch((err) => { promise = null; throw err })
    }
    return promise
  }
  const Lazy = lazy(() => preload().then((C) => ({ default: C })))
  function Page(props) {
    return Loaded ? <Loaded {...props} /> : <Lazy {...props} />
  }
  Page.preload = preload
  return Page
}

export const Home = lazyPage(() => import('../pages/Home.jsx'))
export const About = lazyPage(() => import('../pages/About.jsx'))
export const Services = lazyPage(() => import('../pages/Services.jsx'))
export const Projects = lazyPage(() => import('../pages/Projects.jsx'))
export const Careers = lazyPage(() => import('../pages/Careers.jsx'))
export const JobDetail = lazyPage(() => import('../pages/JobDetail.jsx'))
export const JobApply = lazyPage(() => import('../pages/JobApply.jsx'))
export const Contact = lazyPage(() => import('../pages/Contact.jsx'))
export const Legal = lazyPage(() => import('../pages/Legal.jsx'))
export const NotFound = lazyPage(() => import('../pages/NotFound.jsx'))

// Oldal-kulcs → komponens + fejléckép (a kulcsok és a nyelvi címek: src/lib/routes.js).
// A fejlécképet a lapváltás előtt betöltjük, hogy ne az üres képhely villanjon.
const PAGE_BY_KEY = {
  // a főoldal hero-ja álló kijelzőn a vágott változat (ugyanaz, amit a <picture> választ)
  home: [Home, () => (window.matchMedia(PORTRAIT_MEDIA).matches ? photos.homeHeroPortrait : photos.homeHero)],
  about: [About, photos.aboutHero],
  services: [Services, photos.servicesHero],
  projects: [Projects, photos.projectsHero],
  careers: [Careers, photos.careersHero],
  job: [JobDetail, (slug) => jobPhoto(slug)],
  apply: [JobApply, (slug) => jobPhoto(slug)],
  contact: [Contact, photos.contactHero],
  privacy: [Legal, photos.privacyHero, { doc: 'privacy' }],
  terms: [Legal, photos.termsHero, { doc: 'terms' }],
  imprint: [Legal, photos.imprintHero, { doc: 'imprint' }],
}
const jobPhoto = (slug) => findJob(slug)?.photo || photos.careersHero

// Az App útvonalaihoz: kulcs → elem (a jogi oldalaknál a doc propspal).
export function pageElement(key) {
  const [Page, , props] = PAGE_BY_KEY[key]
  return <Page {...props} />
}

// Régi, átirányító címek: a céloldal kódját és képét töltjük elő.
const LEGACY = [['/szolgaltatasok/', 'services'], ['/projektjeink/', 'projects'], ['/projekt', 'projects']]
function findRoute(pathname) {
  const r = resolvePath(pathname)
  if (r) return { ...r, entry: PAGE_BY_KEY[r.key] }
  const legacy = LEGACY.find(([p]) => pathname.startsWith(p))
  return legacy ? { key: legacy[1], entry: PAGE_BY_KEY[legacy[1]] } : null
}

// Az adott útvonal oldalkódjának előtöltése (ismeretlen útvonalnál a 404-oldalé).
export function preloadRoute(pathname) {
  const hit = findRoute(pathname)
  return (hit ? hit.entry[0] : NotFound).preload()
}

// A fejléckép letöltése + dekódolása; sosem dob hibát (kép nélkül is mehet a váltás).
const heroCache = new Map()
export function preloadHero(pathname) {
  const hit = findRoute(pathname)
  const hero = hit?.entry[1]
  const url = typeof hero === 'function' ? hero(hit.slug) : hero
  if (!url) return Promise.resolve()
  if (!heroCache.has(url)) {
    const img = new Image()
    img.src = url
    heroCache.set(url, img.decode().catch(() => {}))
  }
  return heroCache.get(url)
}
