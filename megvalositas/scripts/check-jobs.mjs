// Build (és dev) előtt: a data/allasok.json ellenőrzése, a buildkori tartalék
// (src/data/allasok.snapshot.json, csak a látható állások) elkészítése, és összevetés az
// élő oldallal.
//
// Az állásokat élesben az admin felületen szerkesztik, a tárhely adatbázisában (MariaDB).
// A feltöltés ezt nem írja felül, de az előrenderelt állásoldalak és a sitemap a HELYI
// fájlból készülnek. Ha az élő oldal (api/allasok.php) mást mutat, mint a helyi fájl, a build
// leáll: előbb töltsd le az aktuális állapotot (admin → Állások → Letöltés (JSON)), és tedd
// a data/allasok.json helyére.
// Szándékos eltérésnél: ALLASOK_ELTERES_OK=1 npm run build
import { loadJobsForBuild, writeSnapshot } from './lib/jobs-node.mjs'

const LIVE = process.env.ALLASOK_LIVE_URL || 'https://debaru.hu/api/allasok.php'
const offline = process.argv.includes('--offline')

const { report, data } = await loadJobsForBuild()
const view = await writeSnapshot(data)
console.log(`check-jobs: ${report.jobs.length} érvényes állás, ebből ${report.jobs.filter((j) => j.active).length} látható`)

if (!offline && !process.env.ALLASOK_ELTERES_OK) {
  let live = null
  try {
    const res = await fetch(LIVE, { signal: AbortSignal.timeout(5000), headers: { 'cache-control': 'no-cache' } })
    if (res.ok && (res.headers.get('content-type') || '').includes('json')) live = await res.json()
  } catch { /* még nincs élesítve, vagy nincs net: nincs mivel összevetni */ }
  if (live && JSON.stringify(live) !== JSON.stringify(view)) {
    console.error(`\ncheck-jobs: az élő oldal állásai (${LIVE}) ELTÉRNEK a helyi data/allasok.json-tól.
Valaki az admin felületen módosította az állásokat. Töltsd le az aktuális állapotot
(https://debaru.hu/admin → Állások → Letöltés (JSON)), tedd a data/allasok.json helyére, és buildelj újra. (Szándékos eltérésnél: ALLASOK_ELTERES_OK=1)\n`)
    process.exit(1)
  }
  console.log(live ? 'check-jobs: az élő oldal állásai megegyeznek a helyivel' : `check-jobs: az élő oldal nem érhető el (${LIVE}), nincs összevetés`)
}
