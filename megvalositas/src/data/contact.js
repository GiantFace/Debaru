// Kapcsolat oldal — SZERKEZET. A szövegek az i18n szótárban élnek (contact.*, forms.*).
// A telephely-cím, telefon, e-mail és a térkép-URL tulajdonnév/szerkezet — itt maradnak.
import { siteGuide } from './siteGuide.js'

// A telephely térkép-linkjei. A Google Maps beágyazás UI-nyelvét (és a POI-kártya
// „Magyarország/Hungary/Ungarn" szövegét) a `hl` paraméter adja, ezért az aktív
// nyelvhez igazítjuk. A cím tulajdonnév → nem fordul.
const MAP_Q = 'Budafoki%20%C3%BAt%2097%2C%201117%20Budapest'
const MAP_HL = { HU: 'hu', EN: 'en', DE: 'de' }
export const mapEmbed = (lang = 'HU') =>
  `https://maps.google.com/maps?q=${MAP_Q}&z=15&hl=${MAP_HL[lang] || 'hu'}&output=embed`
export const MAP_EMBED = mapEmbed('HU')
// a térkép új lapon (hozzájárulás nélkül is, ez csak egy link)
export const mapLink = (lang = 'HU') => `https://www.google.com/maps/search/?api=1&query=${MAP_Q}&hl=${MAP_HL[lang] || 'hu'}`

// A behajtó (sorompó) valós koordinátája — ugyanaz a pont, mint a telephelyi
// útmutató 1-es jelölője. A postai cím Budafoki út 97., de autóval a Prielle
// Kornélia u. 12. felőli sorompónál lehet behajtani, ezért a navigáció ide visz.
export const GATE = siteGuide.markers.find((m) => m.key === 'gate')

// Elérhetőség-kártyák — ikon + cím-kulcs (i18n) + tulajdonnév (cím/telefon/e-mail).
export const contactCards = [
  // a telephely-kártyán Google Maps / Waze gomb visz a behajtóhoz (nav: true)
  { icon: 'pin', titleKey: 'contact.cards.location', lines: ['1117 Budapest,', 'Budafoki út 97.'], nav: true },
  { icon: 'phone', titleKey: 'contact.cards.phone', links: [
    { label: '+36 1 445 4166', href: 'tel:+3614454166' },
    { label: 'info@debaru.hu', href: 'mailto:info@debaru.hu' },
  ] },
]
