// Fotók — kép-hely → fájl a public/kepek/ alatt (nyelvfüggetlen, a placeholder-
// szöveg csak alt-szövegként marad). A szolgáltatás-képek a services.js-ben vannak.
// A fájlokat a scripts/optimize-photos.mjs állítja elő a fotok-eredeti/ mappából.
// Álló kijelző (telefon, álló tablet): itt a széles fejlécképből csak keskeny sáv látszik,
// ezért ahol van, külön vágott változatot kap (ImageSlot `portraitSrc`).
export const PORTRAIT_MEDIA = '(max-aspect-ratio: 1/1)'
// Telefon: itt az aloldalak fejlécdoboza legfeljebb ~0,87 arányú, a széles képből csak a közepe
// látszik; ehhez a középső négyzetes kivágás elég (scripts/optimize-photos.mjs, *-hero-mobil).
export const PHONE_MEDIA = '(max-width: 600px)'

export const photos = {
  homeHero: '/kepek/fooldal-hero.webp',
  homeHeroPortrait: '/kepek/fooldal-hero-allo.webp', // álló kijelzőre (PORTRAIT_MEDIA)
  workshop: '/kepek/fooldal-muhely.webp',
  aboutHero: '/kepek/rolunk-hero.webp',
  aboutWide: '/kepek/rolunk.webp',
  projectsHero: '/kepek/projektjeink-hero.webp',
  servicesHero: '/kepek/szolgaltatasok-hero.webp',
  contactHero: '/kepek/kapcsolat-hero.webp',
  // Karrier és jogi oldalak fejlécei: mind a Kapcsolat-oldal képe
  careersHero: '/kepek/kapcsolat-hero.webp',
  careersTeam: '/kepek/karrier-csapat.webp', // a Karrier oldal csapatsávja
  privacyHero: '/kepek/kapcsolat-hero.webp',
  termsHero: '/kepek/kapcsolat-hero.webp',
  imprintHero: '/kepek/kapcsolat-hero.webp',
}

// fejléckép → telefonos változata (ImageSlot `phoneSrc`, a PageHead adja át)
export const phoneHeads = {
  '/kepek/rolunk-hero.webp': '/kepek/rolunk-hero-mobil.webp',
  '/kepek/projektjeink-hero.webp': '/kepek/projektjeink-hero-mobil.webp',
  '/kepek/szolgaltatasok-hero.webp': '/kepek/szolgaltatasok-hero-mobil.webp',
  '/kepek/kapcsolat-hero.webp': '/kepek/kapcsolat-hero-mobil.webp',
}
