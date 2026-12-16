// Kép-helykitöltő az eredeti <image-slot> web-komponens helyett.
// `src` megadásakor a képet jeleníti meg, különben a leíró placeholder szöveget.
// ⚠️ ELŐNÉZET: ha nincs valódi `src`, de a placeholderhez tartozik ideiglenes
// stock fotó (data/stockPhotos.js), azt mutatjuk. Kikapcsolás: állítsd a
// STOCK_PHOTOS_ENABLED-et false-ra, vagy töröld a stockPhotos.js-t és az alábbi
// import + `preview` sort.
// `portraitSrc`: külön vágott kép álló kijelzőre (<picture>, csak az egyik töltődik le).
// `phoneSrc`: kisebb kivágás telefonra (<picture>, PHONE_MEDIA).
// `priority`: a hajtás feletti fejléckép (az LCP-elem): nem lusta, magas prioritással töltődik,
// így a böngésző már a HTML olvasásakor kéri (a lusta kép csak az elrendezés után indulna).
import { STOCK_PHOTOS_ENABLED, stockPhotos } from '../../data/stockPhotos.js'
import { PORTRAIT_MEDIA, PHONE_MEDIA } from '../../data/photos.js'

export function ImageSlot({ src, portraitSrc, alt = '', placeholder = '', className = '', priority = false, phoneSrc }) {
  const preview = !src && STOCK_PHOTOS_ENABLED ? stockPhotos[placeholder] : null
  const img = src || preview
  // React 18 a fetchPriority-t még nem ismeri: kisbetűs HTML-attribútumként adjuk át
  const load = priority ? { loading: 'eager', fetchpriority: 'high' } : { loading: 'lazy', decoding: 'async' }
  const tag = img && <img src={img} alt={alt || placeholder} {...load} />
  return (
    <div className={['img-slot', img && 'has-img', className].filter(Boolean).join(' ')}>
      {!img
        ? <span>{placeholder}</span>
        : portraitSrc || phoneSrc
          ? (
            <picture>
              {phoneSrc && <source media={PHONE_MEDIA} srcSet={phoneSrc} />}
              {portraitSrc && <source media={PORTRAIT_MEDIA} srcSet={portraitSrc} />}
              {tag}
            </picture>
          )
          : tag}
    </div>
  )
}
