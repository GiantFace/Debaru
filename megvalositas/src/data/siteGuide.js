// Telephelyi útmutató FUTÁROKNAK — GEOMETRIA (szerkezet). A feliratok az i18n-ben:
// siteGuide.*  A koordináták a viewBox rendszerében (0,0 = bal felső). Skála ~2.4 egység/m.
//
// A megküldött műholdképek (50/100/150/250/263,18 m mérés) alapján rekonstruált,
// MÉTERARÁNYOS nyomvonal jobbszögű kanyarokkal:
//   behajtó (Prielle Kornélia u. 12., fent) → ~112 m le → ~20 m balra → ~76 m le →
//   ~55 m jobbra → átvétel a PM-International épület déli oldalán.  (≈263 m összesen)
export const siteGuide = {
  viewBox: '0 0 720 640',
  street: { x: 0, y: 0, w: 720, h: 46, labelX: 360, labelY: 30 }, // Prielle Kornélia u. (fent)
  site: { x: 20, y: 52, w: 680, h: 566, r: 18 },
  // épületek: egyedi key + i18n felirat-kulcs (label -> siteGuide.labels.<label>)
  // A behajtó felől jobbra (a térképen balra/nyugatra) a KÉT Kodolányi-épület.
  buildings: [
    { key: 'kodolanyi1', label: 'kodolanyi', x: 150, y: 92, w: 205, h: 108, lx: 252, ly: 150 },
    { key: 'kodolanyi2', label: 'kodolanyi', x: 150, y: 226, w: 205, h: 140, lx: 252, ly: 300 },
    { key: 'pm', label: 'pm', x: 395, y: 352, w: 170, h: 163, lx: 480, ly: 436 },
  ],
  parking: { x: 478, y: 92, w: 170, h: 215, cols: 3, rows: 4, lx: 563, ly: 116 },
  // átvételi ajtó a PM épület déli élén (a route vége)
  door: { x1: 497, y1: 515, x2: 531, y2: 515 },
  // méterarányos nyomvonal: le → balra → le → jobbra (jobbszögű kanyarok)
  route: [[430, 70], [430, 339], [382, 339], [382, 521], [514, 521]],
  // szakasz-hosszak (kb.) a szakaszok mentén
  segLabels: [
    { x: 417, y: 205, text: '≈112 m', rot: -90 },
    { x: 369, y: 430, text: '≈76 m', rot: -90 },
    { x: 450, y: 539, text: '≈55 m' },
  ],
  markers: [
    { key: 'gate', x: 430, y: 70, step: 0 },
    { key: 'turn', x: 382, y: 339, step: 1 },
    { key: 'entrance', x: 514, y: 521, step: 2 },
  ],
}
