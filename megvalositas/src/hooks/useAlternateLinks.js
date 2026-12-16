import { useEffect } from 'react'
import { useLocation } from 'react-router-dom'
import { HREFLANG, hreflangAlternates, resolvePath, langFromPath } from '../lib/routes.js'

const ORIGIN = 'https://debaru.hu'
const OG_LOCALE = { HU: 'hu_HU', EN: 'en_GB', DE: 'de_DE' }

// hreflang a <head>-ben: az oldal nyelvi változatai + x-default (a magyar).
// (Egy csak magyarul meghirdetett állásnál csak a magyar.)
// Ismeretlen címnél (404) és a jelentkezési űrlapoknál nincs hreflang. Az og:locale az aktuális nyelvé.
export function useAlternateLinks() {
  const { pathname } = useLocation()
  useEffect(() => {
    document.head.querySelectorAll('link[rel="alternate"][hreflang]').forEach((el) => el.remove())
    const og = document.head.querySelector('meta[property="og:locale"]')
    if (og) og.setAttribute('content', OG_LOCALE[langFromPath(pathname)])
    // 404-nél és a (noindex) jelentkezési űrlapoknál nincs hreflang
    const r = resolvePath(pathname)
    if (!r || r.key === 'apply') return
    const alt = hreflangAlternates(pathname)
    const links = [...Object.entries(alt).map(([l, p]) => [HREFLANG[l], p]), ['x-default', alt.HU]].map(([hl, path]) => {
      const el = document.createElement('link')
      el.rel = 'alternate'
      el.hreflang = hl
      el.href = ORIGIN + path
      return el
    })
    links.forEach((el) => document.head.appendChild(el))
  }, [pathname])
}
