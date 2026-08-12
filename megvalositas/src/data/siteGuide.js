// Telephelyi útmutató FUTÁROKNAK — GEOMETRIA (szerkezet). A feliratok az i18n-ben:
// siteGuide.*  A koordináták a viewBox rendszerében (0,0 = bal felső). Skála ~2.4 egység/m.
//
// A megküldött műholdképek (50/100/150/250/263,18 m mérés) alapján rekonstruált,
// MÉTERARÁNYOS nyomvonal jobbszögű kanyarokkal:
//   behajtó (Prielle Kornélia u. 12., fent) → ~112 m le a KÉT Kodolányi-épület mellett →
//   ~20 m balra → ~76 m le → ~55 m jobbra a PM-International mellett → DEBARU átvétel.
// A `dest: true` a tényleges cél (Debaru) — kiemelt színnel; a többi épület tájékozódási pont.
export const siteGuide = {
  viewBox: '0 0 720 640',
  street: { x: 0, y: 0, w: 720, h: 46, labelX: 360, labelY: 30 }, // Prielle Kornélia u. (fent)
  site: { x: 20, y: 52, w: 680, h: 566, r: 18 },
  buildings: [
    { key: 'kodolanyi1', label: 'kodolanyi', x: 150, y: 92, w: 205, h: 108, lx: 252, ly: 150 },
    { key: 'kodolanyi2', label: 'kodolanyi', x: 150, y: 226, w: 205, h: 140, lx: 252, ly: 300 },
    { key: 'pm', label: 'pm', x: 392, y: 348, w: 112, h: 128, lx: 448, ly: 418 },
    // a Debarutól BALRA lévő szomszéd épület (név megerősítésre vár -> most felirat nélkül)
    { key: 'neighbor', x: 402, y: 500, w: 126, h: 96 },
    { key: 'debaru', label: 'debaru', dest: true, x: 546, y: 498, w: 128, h: 100, lx: 610, ly: 552 },
  ],
  parking: { x: 478, y: 92, w: 170, h: 200, cols: 3, rows: 4, lx: 563, ly: 116 },
  // átvételi ajtó a Debaru doboz nyugati élén (a nyomvonal vége felé)
  door: { x1: 546, y1: 530, x2: 546, y2: 566 },
  // méterarányos nyomvonal: le → balra → le → jobbra (jobbszögű kanyarok)
  route: [[430, 70], [430, 339], [382, 339], [382, 505], [546, 505]],
  segLabels: [
    { x: 417, y: 205, text: '≈112 m', rot: -90 },
    { x: 366, y: 400, text: '≈76 m', rot: -90 },
    { x: 462, y: 494, text: '≈55 m' },
  ],
  markers: [
    { key: 'gate', x: 430, y: 70, step: 0 },
    { key: 'turn', x: 382, y: 339, step: 1 },
    { key: 'entrance', x: 546, y: 505, step: 2 },
  ],
}
