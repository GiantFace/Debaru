// Zászló-SVG-k másolása a public/flags mappába (build előtt fut).
//
// A react-phone-number-input `flags` importja mind a 265 országzászlót React
// komponensként a JS bundle-be teszi (~228 kB). Ehelyett a `flagUrl` propot
// használjuk: a zászlók sima képfájlok, és a böngésző csak azt tölti le, amelyik
// éppen látszik (a kiválasztott ország). A mappa generált, nincs verziókövetve.
import { cpSync, mkdirSync, readdirSync, rmSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..')
const src = resolve(root, 'node_modules/country-flag-icons/3x2')
const dest = resolve(root, 'public/flags')

rmSync(dest, { recursive: true, force: true })
mkdirSync(dest, { recursive: true })
cpSync(src, dest, { recursive: true, filter: (p) => !/\.(js|json|zip)$/.test(p) }) // csak az SVG-k (a csomag zip-je nem kell a webre)

const n = readdirSync(dest).filter((f) => f.endsWith('.svg')).length
console.log(`gen-flags: ${n} zászló -> public/flags`)
