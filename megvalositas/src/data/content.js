// Oldal-szintű SZERKEZET (útvonalak, kulcsok, számok). A szövegek az i18n
// szótárakban élnek (src/i18n/*.json); a komponensek useT()/useContent()-tel
// olvassák. Itt csak nem-fordítandó szerkezet marad.

// Főnavigáció — szerkezet (oldal-kulcs, a nyelvi cím: src/lib/routes.js); a felirat az i18n szótárból (nav.*).
export const nav = [
  { key: 'home', page: 'home' },
  { key: 'about', page: 'about' },
  { key: 'services', page: 'services' },
  { key: 'projects', page: 'projects' },
  { key: 'contact', page: 'contact' },
]

// Egyetlen forrás az évekre és a létszámra: minden oldal innen olvassa.
export const FOUNDED = 2008
export const YEARS_ACTIVE = new Date().getFullYear() - FOUNDED
export const TEAM_SIZE = 15

// Hero-statok — az érték (v) szerkezet/tulajdonnév; a felirat: i18n hero.stats[i].
export const heroStats = [{ v: String(YEARS_ACTIVE) }, { v: 'SIL2' }]

// Bento vezető statok — szám + suffix szerkezet; a felirat: i18n bento.stats.*.
export const bentoStats = {
  years: { to: YEARS_ACTIVE },
  projects: { to: 100, suffix: '+' },
}

// Munkafolyamat — csak a sorszám szerkezet; cím/leírás: i18n process.steps[i].
export const processSteps = [{ n: '01' }, { n: '02' }, { n: '03' }, { n: '04' }]

// Lábléc — szerkezet (oldal-kulcs + horgony; a nyelvi cím: src/lib/routes.js); a feliratok az i18n szótárból.
// A `labelKey` az i18n útvonal; a nyers `label` tulajdonnév (telefon/e-mail).
export const footer = {
  columns: [
    { key: 'company', links: [
      { labelKey: 'nav.about', page: 'about' },
      { labelKey: 'nav.services', page: 'services' },
      { labelKey: 'nav.projects', page: 'projects' },
      { labelKey: 'nav.careers', page: 'careers' },
      { labelKey: 'nav.contact', page: 'contact' },
      { labelKey: 'nav.faq', page: 'home', hash: 'faq' },
    ] },
    { key: 'services', links: [
      { labelKey: 'footer.services.bms', page: 'services', hash: 'bms' },
      { labelKey: 'footer.services.energiaellatas', page: 'services', hash: 'energiaellatas' },
      { labelKey: 'footer.services.berendezesgyartas', page: 'services', hash: 'berendezesgyartas' },
      { labelKey: 'footer.services.karbantartas', page: 'services', hash: 'karbantartas' },
      { labelKey: 'footer.services.felulvizsgalat', page: 'services', hash: 'felulvizsgalat' },
      { labelKey: 'footer.services.kotottpalyas', page: 'services', hash: 'kotottpalyas-kozlekedes' },
      { labelKey: 'footer.services.tisztateri', page: 'services', hash: 'tisztateri-villamoskivitelezes' },
      { labelKey: 'footer.services.scada', page: 'services', hash: 'scada' },
      { labelKey: 'footer.services.knx', page: 'services', hash: 'knx' },
    ] },
    { key: 'contact', links: [
      { label: '+36 1 445 4166', href: 'tel:+3614454166' },
      { label: 'info@debaru.hu', href: 'mailto:info@debaru.hu' },
    ], address: true },
  ],
}
