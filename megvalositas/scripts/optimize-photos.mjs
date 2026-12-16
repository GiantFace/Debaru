// A weboldal fotóinak előállítása: fotok-eredeti/ → public/kepek/*.webp
//
// Az eredetik (a megrendelő számozott fotói + 2 szabad licencű netes kép) a
// fotok-eredeti/ mappában vannak, ez nincs verziózva (~50 MB). A kimenet már
// átméretezett, EXIF-mentes WebP, ez kerül a buildbe. Futtatás:
//   node scripts/optimize-photos.mjs                 (mind)
//   node scripts/optimize-photos.mjs karrier-csapat  (csak a megnevezett kimenet(ek))
//
// Melyik kép melyik helyre: a megrendelő „Ferinek weblaphoz képek.xlsx” táblája
// alapján (hely → fotó sorszáma). A kimeneti nevekre a src/data/photos.js és a
// src/data/services.js hivatkozik.
//
// A túl kicsi vagy életlen eredetik helyett a fotok-eredeti/feljavitott/ mappában lévő,
// Real-ESRGAN (realesrgan-x4plus) AI-val 4x-esre felskálázott változatot használjuk
// (2026-10-20, képenként előtte-utána átnézve). A 20-ast és a 21-est nem, mert azokba
// kitalált feliratokat rajzolt; az eredetik változatlanul megmaradtak.
import { readdirSync, mkdirSync, statSync, existsSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import sharp from 'sharp'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..')
const SRC = resolve(root, 'fotok-eredeti')
const OUT = resolve(root, 'public/kepek')

// forrás (sorszám vagy fájlnév) → kimeneti név, max. szélesség, opcionális vágás.
// A szolgáltatás-képek helye fekvő (~3:2), ezért azokat előre arra vágjuk (`height`),
// így az álló telefonfotókból nem utazik feleslegesen a nem látszó rész.
const PHOTOS = [
  // hero_3: videókocka, perspektíva-korrekcióval kiegyenesítve (hero_3-egyenes.jpg), majd
  // AI-val 4x-esre felskálázva. Álló kijelzőre külön, a kapcsolószekrényre vágott változat
  // megy, mert ott a széles képből csak egy keskeny sáv látszik (így az is éles marad).
  { src: 'feljavitott/hero_3-egyenes.jpg', out: 'fooldal-hero', width: 2560 },
  { src: 'feljavitott/hero_3-egyenes.jpg', out: 'fooldal-hero-allo', width: 1530, quality: 74, crop: { left: 2592, top: 0, width: 2776, height: 3264 } },
  { src: 21, out: 'fooldal-muhely', width: 1600 },
  // új Rólunk-fejléc (2026-10-20, a 18-as helyett), AI-feljavítva; az EX-táblák épek maradtak
  { src: 'feljavitott/Rolunk.jpg', out: 'rolunk-hero', width: 2000 },
  { src: 'feljavitott/11.jpg', out: 'rolunk', width: 2000 },
  // váltójelző LED-nyíl (2026-10-20, a 7-es helyett); úgy vágva, hogy a nyíl a kép közepén legyen,
  // így a fejlécben (object-fit: cover, középre igazítva) minden képernyőméreten középen és egészben látszik
  { src: 'feljavitott/projektek.jpg', out: 'projektjeink-hero', width: 2000, crop: { left: 0, top: 0, width: 3544, height: 1793 } },
  { src: 20, out: 'szolgaltatasok-hero', width: 2000 },
  { src: 22, out: 'kapcsolat-hero', width: 2000 },
  // Telefonos (≤600 px széles képernyő) fejlécváltozatok: a fejlécdoboz ott legfeljebb ~0,87
  // arányú, az object-fit: cover a széles képből csak a közepét mutatja. A középső négyzetes
  // kivágás ugyanazt a képrészt adja, harmadakkora fájlban (src/data/photos.js, phoneHeads).
  { src: 'feljavitott/Rolunk.jpg', out: 'rolunk-hero-mobil', width: 1200, height: 1200, quality: 74 },
  { src: 'feljavitott/projektek.jpg', out: 'projektjeink-hero-mobil', width: 1000, height: 1000, quality: 74, crop: { left: 0, top: 0, width: 3544, height: 1793 } },
  { src: 20, out: 'szolgaltatasok-hero-mobil', width: 1000, height: 1000, quality: 74 },
  { src: 22, out: 'kapcsolat-hero-mobil', width: 1000, height: 1000, quality: 74 },
  { src: 24, out: 'szolg-bms', width: 1400, height: 1000 },
  { src: 'feljavitott/16.jpg', out: 'szolg-energiaellatas', width: 1400, height: 1000 },
  { src: 'feljavitott/13.jpg', out: 'szolg-berendezesgyartas', width: 1400, height: 1000 },
  { src: 'feljavitott/15.jpg', out: 'szolg-karbantartas', width: 1400, height: 1000 },
  { src: 'feljavitott/6.jpg', out: 'szolg-kozlekedes', width: 1400, height: 1000 },
  { src: 'feljavitott/26.jpg', out: 'szolg-tisztater', width: 1400, height: 1000 },
  // saját SCADA-felület (2026-10-20, a netes kép helyett); feliratos, ezért NEM AI-feljavított
  { src: 'scada.jpeg', out: 'szolg-scada', width: 1400, height: 1000 },
  // KNX (2026-10-20, a netes CC0 kép helyett); feliratos és elmosott hátterű, ezért NEM
  // AI-feljavított (a háttérmodulokra kitalált jeleket rajzolt). 800x500, nem nagyítjuk.
  { src: 'KNX.jpeg', out: 'szolg-knx', width: 1400, height: 1000 },
  // Felülvizsgálatok és ATEX kártya (2026-11-17): nyitott kültéri elosztó villámjellel, saját fotó
  // (a 8-as; 1215 px széles, nem nagyítjuk)
  { src: 8, out: 'szolg-felulvizsgalat', width: 1400, height: 1000 },
  // Karrier oldal csapatsávja (2026-11-17): a mérnökiroda munka közben (a 18-as, AI-feljavított)
  { src: 'feljavitott/18.jpg', out: 'karrier-csapat', width: 2000 },
]

const files = readdirSync(SRC)
const find = (src) => {
  const name = typeof src === 'number' ? files.find((f) => f.split('.')[0] === String(src)) : src
  if (!name || !existsSync(resolve(SRC, name))) throw new Error(`Hiányzó forrás a fotok-eredeti/ mappában: ${src}`)
  return resolve(SRC, name)
}

mkdirSync(OUT, { recursive: true })
const only = process.argv.slice(2)
for (const p of PHOTOS.filter((x) => !only.length || only.includes(x.out))) {
  let img = sharp(find(p.src)).rotate() // EXIF-tájolás alkalmazása (álló telefonfotók)
  if (p.crop) img = img.extract(p.crop)
  const file = resolve(OUT, `${p.out}.webp`)
  const info = await img
    .resize({ width: p.width, height: p.height, fit: 'cover', withoutEnlargement: true })
    .webp({ quality: p.quality ?? 78, effort: 5 })
    .toFile(file)
  console.log(`${p.out}.webp  ${info.width}x${info.height}  ${Math.round(statSync(file).size / 1024)} KB`)
}
