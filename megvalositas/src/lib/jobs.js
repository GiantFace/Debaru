// ÁLLÁSOK: az egyetlen adatforrás egy JSON-fájl a tárhelyen, a webgyökéren KÍVÜL
// (<home>/debaru-allasok.json; a forráskódban: data/allasok.json). A weben közvetlenül nem
// érhető el: a böngésző az /api/allasok.php-tól kapja, és abból csak a LÁTHATÓ állásokat,
// csak az ismert mezőkkel. Nincs adatbázis: a fájlt a cPanel fájlkezelőjében lehet
// szerkeszteni, az oldal minden betöltéskor a friss állapotot kapja. Útmutató: ALLASOK.md.
//
// Biztonság (a fájl tartalma soha nem fut kódként):
//  - JSON, nem JavaScript: adat, amit csak beolvasunk; nincs eval, nincs HTML-beszúrás
//    (a React minden szöveget szövegként, escape-elve jelenít meg);
//  - szigorú ellenőrzés (fehérlista): ismert mezők, típus, hossz, darabszám; az azonosító
//    és a címek csak kisbetű/szám/kötőjel, a kép csak a saját /kepek/ mappából jöhet;
//    ismeretlen mezőt figyelmen kívül hagyunk;
//  - a hibás állás kimarad (a többi megjelenik); ha az egész fájl olvashatatlan, a buildkori
//    másolat jelenik meg (src/data/allasok.snapshot.json, csak a látható állások), így
//    elgépelés nem viheti el az álláslistát.
// Tiszta JS (nincs React): a build-scriptek (sitemap, előrenderelés) is ezt használják.
// Hibalistát a böngészőben nem mutatunk (se oldalon, se konzolon): a fájl ellenőrzése
// a fejlesztői gépen fut (npm run allasok:ellenorzes), lásd ALLASOK.md.

// Területek (a Karrier oldal szűrői): a fájl "teruletek" listájából, az adminban szerkeszthetők.
// Ha a fájlban nincs ilyen lista, ez az alapértelmezés érvényes.
export const DEFAULT_DEPTS = [
  { kulcs: 'tervezes', hu: 'Tervezés', en: 'Design', de: 'Planung' },
  { kulcs: 'automatizalas', hu: 'Automatizálás', en: 'Automation', de: 'Automatisierung' },
  { kulcs: 'gyartas', hu: 'Gyártás', en: 'Manufacturing', de: 'Fertigung' },
  { kulcs: 'kivitelezes', hu: 'Kivitelezés', en: 'Installation', de: 'Montage' },
  { kulcs: 'gyakornok', hu: 'Gyakornok', en: 'Internship', de: 'Praktikum' },
]
export const DEPTS = DEFAULT_DEPTS.map((d) => d.kulcs)
const DEPT_KEY_RE = /^[a-z][a-z0-9-]{1,30}$/
const DEPT_FIELDS = ['kulcs', 'hu', 'en', 'de']
const MAX_DEPTS = 20
export const EMPLOYMENT = ['FULL_TIME', 'PART_TIME', 'INTERN', 'CONTRACTOR', 'TEMPORARY']
const LANG_KEYS = { HU: 'hu', EN: 'en', DE: 'de' }
const MAX_JOBS = 40

const SLUG_RE = /^[a-z0-9]+(?:-[a-z0-9]+)*$/
const DATE_RE = /^\d{4}-\d{2}-\d{2}$/
const PHOTO_RE = /^\/kepek\/[a-z0-9][a-z0-9_-]*(?:\.[a-z0-9_-]+)*\.(?:webp|jpe?g|png|avif)$/i

// szövegmezők: [mező a fájlban, belső név, kötelező, max. hossz]
const TEXT = [
  ['cim', 'title', true, 120],
  ['osszefoglalo', 'summary', true, 400],
  ['szint', 'level', false, 60],
  ['helyszin', 'location', true, 80],
  ['munkaido', 'type', true, 80],
  ['munkarend', 'arrangement', true, 80],
  ['tapasztalat', 'experience', false, 80],
  ['nyelv', 'language', false, 120],
]
// listák: [mező, belső név, kötelező, max. elemszám, max. hossz / elem]
const LISTS = [
  ['attekintes', 'overview', true, 6, 1200],
  ['feladatok', 'responsibilities', true, 20, 300],
  ['elvarasok', 'requirements', true, 20, 300],
  ['elony', 'niceToHave', false, 20, 300],
  ['kinalunk', 'offer', false, 20, 300],
]

// valódi naptári nap (a 2026-02-30-at a Date.parse elfogadná, ezért visszaalakítva is összevetjük)
const validDate = (s) => DATE_RE.test(s) && !Number.isNaN(Date.parse(`${s}T00:00:00Z`)) && new Date(`${s}T00:00:00Z`).toISOString().slice(0, 10) === s
// helyi dátum ÉÉÉÉ-HH-NN alakban (a határidő a nap végéig érvényes)
export const today = () => {
  const d = new Date()
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

// Szöveg tisztítása: vezérlőkarakterek ki, szóközök összevonva; a gondolatjel (—) helyett
// kötőjel (a weboldal szövegeiben nem használunk gondolatjelet).
function cleanText(v, max, where, field, report) {
  if (typeof v !== 'string') return { error: `${where}: a(z) "${field}" mező nem szöveg` }
  // eslint-disable-next-line no-control-regex
  let s = v.replace(/[\u0000-\u001F\u007F\u2028\u2029]/g, ' ').replace(/\s+/g, ' ').trim()
  if (s.includes('—')) {
    s = s.replace(/\s*—\s*/g, ' - ')
    report.warnings.push(`${where}: a(z) "${field}" mezőben gondolatjel (—) volt, kötőjelre cseréltük`)
  }
  if (s.length > max) return { error: `${where}: a(z) "${field}" túl hosszú (${s.length} karakter, legfeljebb ${max})` }
  return { value: s }
}

function readLang(raw, lang, id, report) {
  const where = `"${id}" állás, ${LANG_KEYS[lang]} nyelv`
  if (raw == null) return null
  if (typeof raw !== 'object' || Array.isArray(raw)) { report.errors.push(`${where}: a nyelvi blokk nem { ... } objektum`); return null }
  const out = {}
  const errs = []
  if (lang === 'HU') out.slug = id
  else if (typeof raw.slug !== 'string' || !SLUG_RE.test(raw.slug) || raw.slug.length > 90) {
    errs.push(`${where}: a "slug" hiányzik vagy hibás (csak kisbetű, szám, kötőjel; pl. "site-electrician")`)
  } else out.slug = raw.slug

  for (const [key, name, required, max] of TEXT) {
    const v = raw[key]
    if (v == null || v === '') { if (required) errs.push(`${where}: hiányzik a(z) "${key}" mező`); else out[name] = ''; continue }
    const r = cleanText(v, max, where, key, report)
    if (r.error) errs.push(r.error); else out[name] = r.value
  }
  for (const [key, name, required, maxItems, max] of LISTS) {
    const v = raw[key] ?? []
    if (!Array.isArray(v)) { errs.push(`${where}: a(z) "${key}" mező nem lista ([ "...", "..." ])`); continue }
    const items = []
    for (const item of v) {
      const r = cleanText(item, max, where, key, report)
      if (r.error) errs.push(r.error); else if (r.value) items.push(r.value)
    }
    if (required && items.length === 0) errs.push(`${where}: a(z) "${key}" lista üres`)
    if (items.length > maxItems) errs.push(`${where}: a(z) "${key}" listában túl sok elem (${items.length}, legfeljebb ${maxItems})`)
    out[name] = items
  }
  if (errs.length) { report.errors.push(...errs); return null }
  return out
}

// A területlista ellenőrzése (ugyanez a PHP-ban: public/admin/lib/jobs.php job_depts()).
export function parseDepts(data, report = { errors: [], warnings: [] }) {
  const raw = data && typeof data === 'object' && !Array.isArray(data) ? data.teruletek : undefined
  if (raw == null) return DEFAULT_DEPTS
  if (!Array.isArray(raw)) { report.errors.push('A "teruletek" nem lista ([ ... ])'); return DEFAULT_DEPTS }
  if (raw.length > MAX_DEPTS) report.errors.push(`Túl sok terület (${raw.length}); csak az első ${MAX_DEPTS} érvényes`)
  const out = []
  const seen = new Set()
  raw.slice(0, MAX_DEPTS).forEach((d, i) => {
    const where = `${i + 1}. terület`
    if (!d || typeof d !== 'object' || Array.isArray(d)) { report.errors.push(`${where}: nem { ... } objektum`); return }
    if (typeof d.kulcs !== 'string' || !DEPT_KEY_RE.test(d.kulcs)) { report.errors.push(`${where}: a "kulcs" hiányzik vagy hibás (kisbetűvel kezdődik; kisbetű, szám, kötőjel)`); return }
    if (seen.has(d.kulcs)) { report.errors.push(`${where}: a "${d.kulcs}" kulcs már szerepel`); return }
    const o = { kulcs: d.kulcs }
    for (const l of ['hu', 'en', 'de']) {
      const r = cleanText(d[l] ?? '', 40, `"${d.kulcs}" terület`, l, report)
      if (r.error || !r.value) { report.errors.push(r.error || `"${d.kulcs}" terület: hiányzik a(z) "${l}" név`); return }
      o[l] = r.value
    }
    seen.add(d.kulcs)
    out.push(o)
  })
  return out.length ? out : DEFAULT_DEPTS
}

// A fájl tartalmának ellenőrzése. Visszaad: { jobs, depts, errors, warnings }.
// jobs: az összes ÉRVÉNYES állás (az inaktívak és lejártak is, active: false jelzéssel).
export function parseJobs(data, { now = today() } = {}) {
  const report = { jobs: [], depts: DEFAULT_DEPTS, errors: [], warnings: [] }
  report.depts = parseDepts(data, report)
  const deptKeys = report.depts.map((d) => d.kulcs)
  const list = data && typeof data === 'object' && !Array.isArray(data) ? data.allasok : null
  if (!Array.isArray(list)) { report.errors.push('A fájlban nincs "allasok": [ ... ] lista'); return report }
  if (list.length > MAX_JOBS) report.errors.push(`Túl sok állás (${list.length}); csak az első ${MAX_JOBS} jelenik meg`)

  const seen = { HU: new Set(), EN: new Set(), DE: new Set() }
  list.slice(0, MAX_JOBS).forEach((raw, i) => {
    const n = `${i + 1}. állás`
    if (!raw || typeof raw !== 'object' || Array.isArray(raw)) { report.errors.push(`${n}: nem { ... } objektum`); return }
    const id = raw.azonosito
    if (typeof id !== 'string' || !SLUG_RE.test(id) || id.length > 90) {
      report.errors.push(`${n}: az "azonosito" hiányzik vagy hibás (csak kisbetű, szám, kötőjel; pl. "villamos-tervezomernok")`); return
    }
    const where = `"${id}" állás`
    const errs = []
    if (seen.HU.has(id)) errs.push(`${where}: ez az azonosító már szerepel egy korábbi állásnál`)
    if (!deptKeys.includes(raw.terulet)) errs.push(`${where}: a "terulet" értéke ezek egyike legyen: ${deptKeys.join(', ')}`)
    if (!EMPLOYMENT.includes(raw.foglalkoztatas)) errs.push(`${where}: a "foglalkoztatas" értéke ezek egyike legyen: ${EMPLOYMENT.join(', ')}`)
    if (raw.aktiv != null && typeof raw.aktiv !== 'boolean') errs.push(`${where}: az "aktiv" értéke true vagy false legyen (idézőjel nélkül)`)
    if (raw.kulfoldi != null && typeof raw.kulfoldi !== 'boolean') errs.push(`${where}: a "kulfoldi" értéke true vagy false legyen (idézőjel nélkül)`)
    if (raw.kep != null && raw.kep !== '' && (typeof raw.kep !== 'string' || !PHOTO_RE.test(raw.kep) || raw.kep.includes('..'))) {
      errs.push(`${where}: a "kep" csak a /kepek/ mappában lévő kép lehet (pl. "/kepek/szolg-bms.webp")`)
    }
    if (typeof raw.meghirdetve !== 'string' || !validDate(raw.meghirdetve)) errs.push(`${where}: a "meghirdetve" dátum ÉÉÉÉ-HH-NN alakú legyen (pl. "2026-07-01")`)
    const deadline = raw.hatarido ?? ''
    if (deadline !== '' && (typeof deadline !== 'string' || !validDate(deadline))) errs.push(`${where}: a "hatarido" üres ("") vagy ÉÉÉÉ-HH-NN alakú dátum legyen`)

    const text = {}
    const slugs = {}
    for (const lang of Object.keys(LANG_KEYS)) {
      const block = readLang(raw[LANG_KEYS[lang]], lang, id, report)
      if (!block) continue
      if (lang !== 'HU' && seen[lang].has(block.slug)) { report.errors.push(`${where}: a(z) ${LANG_KEYS[lang]} "slug" már szerepel egy korábbi állásnál`); continue }
      const { slug, ...rest } = block
      text[lang] = rest
      slugs[lang] = slug
    }
    if (!text.HU) errs.push(`${where}: a magyar ("hu") blokk kötelező, és hibátlannak kell lennie`)
    if (errs.length) { report.errors.push(...errs); return }

    for (const lang of Object.keys(slugs)) seen[lang].add(slugs[lang])
    const expired = deadline !== '' && deadline < now
    if (expired) report.warnings.push(`${where}: a határidő (${deadline}) lejárt, ezért nem jelenik meg`)
    if (raw.aktiv === false) report.warnings.push(`${where}: "aktiv": false, ezért nem jelenik meg`)
    for (const lang of ['EN', 'DE']) if (!text[lang]) report.warnings.push(`${where}: nincs hibátlan ${LANG_KEYS[lang]} blokk, ezért ${lang === 'EN' ? 'angolul' : 'németül'} nem jelenik meg`)
    report.jobs.push({
      id,
      dept: raw.terulet,
      employmentType: raw.foglalkoztatas,
      foreign: raw.kulfoldi === true,
      photo: raw.kep || '',
      postedAt: raw.meghirdetve,
      validThrough: deadline || undefined,
      active: raw.aktiv !== false && !expired,
      slugs,
      text,
    })
  })
  return report
}

// --- Tároló: a betöltött állások (a render előtt töltődik, utána nem változik) ---
let JOBS = []
let SOURCE = 'none'
let DEPT_LIST = DEFAULT_DEPTS
export const setJobs = (jobs, source = 'build', depts = DEFAULT_DEPTS) => { JOBS = jobs; SOURCE = source; DEPT_LIST = depts }
export const departments = () => DEPT_LIST
// a terület neve az adott nyelven (lang: 'HU' | 'EN' | 'DE')
export const deptLabel = (key, lang) => (DEPT_LIST.find((d) => d.kulcs === key) || {})[LANG_KEYS[lang] || 'hu'] || ''
export const jobsSource = () => SOURCE
// a látható (aktív) állások, amelyeknek van szövege az adott nyelven
export const activeJobs = (lang) => JOBS.filter((j) => j.active && j.text[lang])
export const findJob = (id) => JOBS.find((j) => j.id === id && j.active) || null

export const JOBS_URL = '/api/allasok.php'

// A nyilvános nézet (ugyanaz, mint a PHP public_jobs()): csak a látható állások, csak az ismert
// mezőkkel. Ebből készül a buildkori másolat, és ezzel vetjük össze az élő oldalt.
const JOB_FIELDS = ['azonosito', 'terulet', 'foglalkoztatas', 'kulfoldi', 'kep', 'meghirdetve', 'hatarido']
const JOB_LANG_FIELDS = ['slug', 'cim', 'osszefoglalo', 'szint', 'helyszin', 'munkaido', 'munkarend', 'tapasztalat', 'nyelv', 'attekintes', 'feladatok', 'elvarasok', 'elony', 'kinalunk']
const pick = (o, keys) => Object.fromEntries(keys.filter((k) => k in o).map((k) => [k, o[k]]))
export function publicView(data, { now = today() } = {}) {
  const list = Array.isArray(data?.allasok) ? data.allasok : []
  const open = (j) => j && typeof j === 'object' && !Array.isArray(j) && j.aktiv !== false
    && (typeof j.hatarido !== 'string' || j.hatarido === '' || j.hatarido >= now)
  const view = {
    allasok: list.filter(open).map((j) => {
      const o = pick(j, JOB_FIELDS)
      for (const l of ['hu', 'en', 'de']) if (j[l] && typeof j[l] === 'object' && !Array.isArray(j[l])) o[l] = pick(j[l], JOB_LANG_FIELDS)
      return o
    }),
  }
  // területek: csak az ismert mezők (az ellenőrzés a böngészőben, parseDepts)
  if (Array.isArray(data?.teruletek)) {
    view.teruletek = data.teruletek.filter((d) => d && typeof d === 'object' && !Array.isArray(d)).map((d) => pick(d, DEPT_FIELDS))
  }
  return view
}

// JSON-szintaktikai hiba helye sorban/oszlopban (a böngésző vagy a Node hibaüzenetéből).
export function jsonErrorWhere(text, err) {
  const msg = String(err?.message || '')
  const lc = /line (\d+) column (\d+)/.exec(msg)
  if (lc) return { line: Number(lc[1]), col: Number(lc[2]) }
  const pos = /position (\d+)/.exec(msg)
  if (!pos) return null
  const before = text.slice(0, Number(pos[1]))
  return { line: before.split('\n').length, col: before.length - before.lastIndexOf('\n') }
}

// Böngészőben: a tárhelyen lévő fájl beolvasása az api/allasok.php-n át (mindig frissen).
// Ha nem olvasható vagy egyetlen érvényes állás sincs benne, a buildkori másolat jön.
export async function loadJobs() {
  try {
    const res = await fetch(JOBS_URL, { cache: 'no-cache', credentials: 'omit' })
    if (!res.ok) throw new Error(`HTTP ${res.status}`)
    const report = parseJobs(await res.json())
    if (report.jobs.length || !report.errors.length) { setJobs(report.jobs, 'live', report.depts); return }
    throw new Error('nincs érvényes állás')
  } catch {
    // a részleteket szándékosan nem írjuk ki (a konzolt bárki látja); ellenőrzés: ALLASOK.md
    try {
      const { default: snapshot } = await import('../data/allasok.snapshot.json')
      const r = parseJobs(snapshot)
      setJobs(r.jobs, 'snapshot', r.depts)
    } catch { setJobs([], 'none') }
  }
}
