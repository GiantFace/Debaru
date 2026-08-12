// Telephelyi útmutató — GEOMETRIA (szerkezet). A feliratok az i18n-ben: siteGuide.*
// A koordináták a viewBox rendszerében értendők (0,0 = bal felső). A VALÓS telephelyhez
// elég ezeket a számokat átírni — az összes felirat és az animáció ehhez igazodik.
// PLACEHOLDER elrendezés: utcai sorompó → belső hajtósáv → parkoló (bal) → főépület
// bejárati ajtaja (jobb). A markers[].step a siteGuide.steps[] indexére mutat.
export const siteGuide = {
  viewBox: '0 0 880 560',
  site: { x: 24, y: 24, w: 832, h: 456, r: 20 },
  street: { x: 0, y: 488, w: 880, h: 72, labelX: 440, labelY: 532 },
  // épületek (kulcs -> i18n felirat: siteGuide.labels.<key>)
  buildings: [
    { key: 'workshop', x: 64, y: 64, w: 300, h: 66, lx: 214, ly: 101 },
    { key: 'building', x: 480, y: 64, w: 320, h: 230, lx: 640, ly: 172 },
  ],
  // parkoló zóna (rácsvonalak: cols/rows) + felirat
  parking: { x: 64, y: 150, w: 300, h: 300, cols: 3, rows: 4, lx: 214, ly: 176 },
  // bejárati ajtó jelzése a főépület alsó élén
  door: { x: 600, y: 294, w: 34 },
  // útvonal-pontok (a rajzolt vonalhoz): sorompó -> fel -> jobbra -> ajtó
  route: [[400, 480], [400, 340], [600, 340], [600, 297]],
  // számozott jelölők: pozíció + a hozzá tartozó lépés indexe (siteGuide.steps)
  markers: [
    { key: 'gate', x: 400, y: 480, step: 0 },
    { key: 'parking', x: 214, y: 300, step: 1 },
    { key: 'entrance', x: 600, y: 294, step: 2 },
  ],
}
