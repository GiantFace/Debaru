// Könnyű, saját i18n réteg — nincs nehéz függőség.
// - HU a fő bundle-ben (0 késés az első festésnél)
// - EN/DE külön, lazy chunk (import()), idle-előtöltéssel → azonnali váltás
// - a nyelvet az URL adja (/en, /de előtag; magyar a gyökérben), lásd src/lib/routes.js;
//   a váltó az adott oldal megfelelő nyelvű címére navigál
// - hiányzó kulcsra HU-fallback, így részleges fordítás is biztonságos
import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react'
import { useLocation, useNavigate } from 'react-router-dom'
import huDict from './hu.json'
import { LANGS, HREFLANG, langFromPath, alternates, localePath, translateHash } from '../lib/routes.js'

export { LANGS }

// Nem-alapértelmezett nyelvek lazy betöltői (külön chunk-ok).
const loaders = {
  EN: () => import('./en.json').then((m) => m.default),
  DE: () => import('./de.json').then((m) => m.default),
}
const cache = { HU: huDict }

export function loadDict(lang) {
  if (cache[lang]) return Promise.resolve(cache[lang])
  const loader = loaders[lang]
  if (!loader) return Promise.resolve(huDict)
  return loader().then((d) => { cache[lang] = d; return d }).catch(() => huDict)
}

function resolvePath(dict, path) {
  return path.split('.').reduce((o, k) => (o == null ? undefined : o[k]), dict)
}
function interpolate(val, vars) {
  if (typeof val !== 'string' || !vars) return val
  return val.replace(/\{(\w+)\}/g, (m, k) => (k in vars ? String(vars[k]) : m))
}

// Fordító gyár egy adott szótárhoz: aktív szótár → HU-fallback → {var} interpoláció.
// A visszatérés lehet string, tömb (split-headline / listák) vagy objektum.
export function makeT(dict) {
  return (path, vars) => {
    let v = resolvePath(dict, path)
    if (v === undefined) v = resolvePath(huDict, path)
    if (v === undefined) return path // hiányzó kulcs → maga a kulcs (fejlesztői jelzés)
    return interpolate(v, vars)
  }
}

const I18nContext = createContext(null)

// A BrowserRouter ALATT él: a nyelv az aktuális címből jön. A main.jsx az első
// render előtt betölti az induló nyelv szótárát, így /de alatt sincs magyar villanás.
export function LanguageProvider({ children }) {
  const { pathname, hash } = useLocation()
  const navigate = useNavigate()
  const lang = langFromPath(pathname)
  const [dicts, setDicts] = useState(() => ({ ...cache }))
  const dict = dicts[lang] ?? huDict

  // Ha a szótár még nincs meg (pl. közvetlen hivatkozás), betöltjük.
  useEffect(() => {
    if (!dicts[lang]) loadDict(lang).then((d) => setDicts((m) => ({ ...m, [lang]: d })))
    document.documentElement.lang = HREFLANG[lang]
  }, [lang, dicts])

  // A többi nyelv előtöltése tétlen időben → a váltás azonnali (nincs várakozás).
  useEffect(() => {
    const idle = window.requestIdleCallback || ((cb) => setTimeout(cb, 1200))
    const cancel = window.cancelIdleCallback || clearTimeout
    const id = idle(() => LANGS.forEach((l) => { if (l !== 'HU') loadDict(l) }))
    return () => cancel(id)
  }, [])

  // Nyelvváltás = ugyanannak az oldalnak a másik nyelvű címére lépés.
  const setLang = useCallback((l) => {
    if (!LANGS.includes(l) || l === lang) return
    loadDict(l).then((d) => {
      setDicts((m) => ({ ...m, [l]: d }))
      navigate(alternates(pathname)[l] + translateHash(hash, lang, l))
    })
  }, [lang, pathname, hash, navigate])

  const value = useMemo(() => ({ lang, dict, setLang }), [lang, dict, setLang])
  return <I18nContext.Provider value={value}>{children}</I18nContext.Provider>
}

export function useLang() {
  const { lang, setLang } = useContext(I18nContext)
  return { lang, setLang }
}

// t(path, vars) — nyelvre memoizált fordítófüggvény (HU-fallback + interpoláció).
export function useT() {
  const { dict } = useContext(I18nContext)
  return useMemo(() => makeT(dict), [dict])
}

// Nyelvhelyes belső cím: lp('contact') → '/kapcsolat' | '/en/contact' | '/de/kontakt'.
export function useLocalePath() {
  const { lang } = useContext(I18nContext)
  return useCallback((key, opts) => localePath(key, lang, opts), [lang])
}

// Nyers aktív szótár (a useContent összefésüléshez).
export function useDict() {
  return useContext(I18nContext).dict
}
