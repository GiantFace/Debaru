// Build-scriptekhez: a data/allasok.json (a tárhelyen: <home>/debaru-allasok.json, a
// webgyökéren kívül) beolvasása, ellenőrzése és betöltése a tárolóba (a routes.js ebből
// számolja az állásoldalak címeit). Hibánál a build leáll.
import { readFileSync, writeFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
export const JOBS_FILE = resolve(root, 'data/allasok.json')
// a programcsomagba kerülő tartalék: CSAK a látható állások (a rejtett nem kerülhet ki)
export const SNAPSHOT_FILE = resolve(root, 'src/data/allasok.snapshot.json')

export async function loadJobsForBuild({ strict = true, quiet = false } = {}) {
  const { parseJobs, setJobs, jsonErrorWhere } = await import('../../src/lib/jobs.js')
  const text = readFileSync(JOBS_FILE, 'utf8')
  let data
  try { data = JSON.parse(text) } catch (err) {
    const w = jsonErrorWhere(text, err)
    throw new Error(`data/allasok.json: hibás JSON${w ? ` (${w.line}. sor, ${w.col}. oszlop)` : ''}: ${err.message}`)
  }
  const report = parseJobs(data)
  if (!quiet) report.warnings.forEach((w) => console.warn(`  ! allasok.json: ${w}`))
  if (report.errors.length && strict) {
    throw new Error(`data/allasok.json hibás:\n  - ${report.errors.join('\n  - ')}`)
  }
  setJobs(report.jobs, 'build', report.depts)
  return { report, data, text }
}

export async function writeSnapshot(data) {
  const { publicView } = await import('../../src/lib/jobs.js')
  const view = publicView(data)
  writeFileSync(SNAPSHOT_FILE, JSON.stringify(view, null, 2) + '\n')
  return view
}
