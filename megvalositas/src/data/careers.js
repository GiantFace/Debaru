import { YEARS_ACTIVE, TEAM_SIZE } from './content.js'

// KARRIER — SZERKEZET. A szövegek az i18n szótárban élnek (careers.*, forms.*).
// A useContent() fésüli a slug/kulcs szerint.
// AZ ÁLLÁSHIRDETÉSEK NEM ITT VANNAK: egyetlen központi fájlban, a data/allasok.json-ban
// (a tárhelyen a webgyökéren kívül: <home>/debaru-allasok.json), útmutató: ALLASOK.md,
// betöltés/ellenőrzés: src/lib/jobs.js, kiszolgálás: public/api/allasok.php.

// Ide érkeznek a jelentkezések (később: karrier@debaru.hu vagy ATS-integráció).
export const applyEmail = 'info@debaru.hu'

// Kultúra-statisztikák — szám + suffix (szerkezet); felirat: careers.cultureStats[i].
export const cultureStats = [
  { to: TEAM_SIZE },
  { to: YEARS_ACTIVE },
  { text: true },
  { to: 100, suffix: "+" },
]

// Juttatások — ikon-kulcs (szerkezet); cím/leírás: careers.benefits[i].
export const benefits = [
  { icon: "growth" },
  { icon: "projects" },
  { icon: "learning" },
  { icon: "team" },
  { icon: "stability" },
  { icon: "balance" },
]

// Jelentkezési lépések — sorszám (szerkezet); cím/leírás: careers.hiringSteps[i].
export const hiringSteps = [
  { n: "01" },
  { n: "02" },
  { n: "03" },
  { n: "04" },
]

// Szűrő-osztályok — kulcs (szerkezet); felirat: careers.departments.<key>.
export const departments = [
  { key: "all" },
  { key: "tervezes" },
  { key: "automatizalas" },
  { key: "gyartas" },
  { key: "kivitelezes" },
  { key: "gyakornok" },
]

