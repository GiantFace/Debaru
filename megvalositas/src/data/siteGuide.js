// Telephelyi útmutató FUTÁROKNAK — GEOMETRIA (szerkezet). A feliratok az i18n-ben:
// siteGuide.*  A koordináták a viewBox rendszerében (0,0 = bal felső). A valós
// elrendezéshez elég ezeket a számokat átírni — a feliratok és az animáció ehhez igazodik.
//
// Elrendezés a műholdkép/rajz alapján: behajtó FENT a Prielle Kornélia u. 12. felől →
// hosszú belső út lefelé → jobbra az átvételi pontig (főépület). markers[].step a
// siteGuide.steps[] indexére mutat.
export const siteGuide = {
  viewBox: '0 0 760 600',
  street: { x: 0, y: 0, w: 760, h: 52, labelX: 380, labelY: 33 }, // Prielle Kornélia u. (fent)
  site: { x: 24, y: 64, w: 712, h: 500, r: 20 },
  buildings: [
    { key: 'workshop', x: 60, y: 82, w: 230, h: 70, lx: 175, ly: 122 },
    { key: 'building', x: 440, y: 378, w: 290, h: 156, lx: 585, ly: 462 },
  ],
  parking: { x: 60, y: 176, w: 230, h: 300, cols: 3, rows: 4, lx: 175, ly: 202 },
  // átvételi ajtó a főépület bal élén (függőleges vonal)
  door: { x1: 440, y1: 413, x2: 440, y2: 449 },
  // útvonal: behajtó (fent) → hosszan le → jobbra az ajtóig
  route: [[360, 64], [360, 431], [440, 431]],
  markers: [
    { key: 'gate', x: 360, y: 64, step: 0 },
    { key: 'parking', x: 175, y: 300, step: 1 },
    { key: 'entrance', x: 440, y: 431, step: 2 },
  ],
}
