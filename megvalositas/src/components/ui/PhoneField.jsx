import PhoneInput from 'react-phone-number-input/min'
import 'react-phone-number-input/style.css'

// A telefon-mező külön, lazy-töltött chunkban: a nehéz lib így nem terheli a
// kezdeti bundle-t, csak akkor töltődik be, amikor a form megjelenik.
//
// A "/min" a kisebb libphonenumber-metaadatot használja. A csomag 3.4.17-ben a
// gyökér-import is ide mutat, tehát ez ma nem méretnyereség, viszont explicit, és
// megvéd attól, hogy egy későbbi verzió a teljes metaadatra váltsa a gyökeret.
// A Contact és a JobApply is innen importálja az isValidPhoneNumber-t, hogy a két
// oldal ugyanazon a metaadaton dolgozzon.
//
// Zászlók: a `flags` import mind a 265 országot React komponensként a bundle-be
// tenné (~228 kB). A `flagUrl` helyette képfájlra mutat a public/flags mappából
// (a scripts/gen-flags.mjs másolja oda build előtt), így csak a ténylegesen
// megjelenő zászló töltődik le, kb. 4 kB.
export default function PhoneField(props) {
  return <PhoneInput international defaultCountry="HU" flagUrl="/flags/{XX}.svg" {...props} />
}
