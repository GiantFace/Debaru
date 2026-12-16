// Szolgáltatások — SZERKEZET (a kliens 2026-os hibalistája alapján, 8 terület).
// A `slug` az áttekintő horgony (#slug) és az ikon-kulcs (serviceIcons), az `n` a
// sorszám a tag-ben, a `photo` a szolgáltatás fotója (scripts/optimize-photos.mjs).
// Minden SZÖVEG az i18n szótárban él (services.head / services.items.<slug>).
export const services = [
  { slug: 'bms', n: '01', photo: '/kepek/szolg-bms.webp' },
  { slug: 'energiaellatas', n: '02', photo: '/kepek/szolg-energiaellatas.webp' },
  { slug: 'berendezesgyartas', n: '03', photo: '/kepek/szolg-berendezesgyartas.webp' },
  { slug: 'karbantartas', n: '04', photo: '/kepek/szolg-karbantartas.webp' },
  // a főoldali bento 4x4-es rácsán nem szerepel
  { slug: 'felulvizsgalat', n: '05', photo: '/kepek/szolg-felulvizsgalat.webp', bento: false },
  { slug: 'kotottpalyas-kozlekedes', n: '06', photo: '/kepek/szolg-kozlekedes.webp' },
  { slug: 'tisztateri-villamoskivitelezes', n: '07', photo: '/kepek/szolg-tisztater.webp' },
  { slug: 'scada', n: '08', photo: '/kepek/szolg-scada.webp' },
  { slug: 'knx', n: '09', photo: '/kepek/szolg-knx.webp' },
]
