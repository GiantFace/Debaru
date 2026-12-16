import { useEffect } from 'react'
import { flushSync } from 'react-dom'
import { useNavigate } from 'react-router-dom'
import { preloadRoute, preloadHero } from '../lib/pages.jsx'
import { prefersReducedMotion, liteMode } from './motion.js'

// Lapváltás-animáció a böngésző saját View Transition API-jával: pillanatkép a régi és az
// új oldalról, az áttűnést a GPU végzi (a CSS a base.css-ben). Nincs animációs könyvtár,
// lapváltás közben nem fut JS-animáció.
//
// Egyetlen dokumentum-szintű figyelő kezel minden belső linket (Link, NavLink, Button,
// sima <a>), így a 11 linkhasználó komponenshez nem kell nyúlni. A link fölé érve (egér,
// fókusz) előtöltjük a céloldal kódját; lenyomáskor (egér, érintés) a fejlécképét is, hogy
// az áttűnés a kész fotóval induljon, ne az üres képhellyel. Hoverre a kép nem töltődik,
// hogy ne menjen fölöslegesen adat.

// Safari (WebKit, macOS és iOS; a GestureEvent csak ott létezik): a lapváltás-animáció
// szaggatott (2026-10-20), ezért ott animáció nélkül, azonnal váltunk.
const isWebKit = typeof window !== 'undefined' && 'GestureEvent' in window

const canAnimate = () =>
  typeof document.startViewTransition === 'function' && !prefersReducedMotion && !liteMode && !isWebKit

// Belső, oldalra mutató link? (nem külső, nem új lap, nem letöltés, nem fájl, pl. PDF)
function internalAnchor(target) {
  const a = target?.closest?.('a[href]')
  if (!a || a.origin !== window.location.origin) return null
  if ((a.target && a.target !== '_self') || a.hasAttribute('download')) return null
  if (/\.[a-z0-9]{2,5}$/i.test(a.pathname)) return null
  return a
}

// Ha az oldalkód ennyi idő alatt nem jön meg (lassú net), animáció nélkül váltunk; a
// fejlécképre legfeljebb eddig várunk, utána kép nélkül is indul az áttűnés.
const PRELOAD_WAIT_MS = 250

export function usePageTransitions() {
  const navigate = useNavigate()

  useEffect(() => {
    const onIntent = (e) => {
      const a = internalAnchor(e.target)
      if (a) preloadRoute(a.pathname).catch(() => {})
    }
    const onPress = (e) => {
      const a = internalAnchor(e.target)
      if (a) { preloadRoute(a.pathname).catch(() => {}); preloadHero(a.pathname) }
    }

    const onClick = (e) => {
      if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return
      const a = internalAnchor(e.target)
      // ugyanazon az oldalon (pl. #szekció) marad a megszokott viselkedés
      if (!a || a.pathname === window.location.pathname || !canAnimate()) return
      e.preventDefault() // a React Router Link ezt látva nem navigál; innentől mi vezérlünk
      const to = a.pathname + a.search + a.hash
      const deadline = new Promise((r) => setTimeout(() => r(false), PRELOAD_WAIT_MS))
      const code = preloadRoute(a.pathname).then(() => true, () => false)
      const hero = preloadHero(a.pathname)
      Promise.race([code, deadline]).then((loaded) => {
        if (!loaded) { navigate(to); return }
        // áttűnés közben a böngésző nem számol hovert a fejlécre: a kattintott pont addig tartja
        a.setAttribute('data-vt-hold', '')
        return Promise.race([hero, deadline]).then(() => document.startViewTransition(() => {
          flushSync(() => navigate(to))
          // az új pillanatkép már a lap tetejéről készüljön (instant: a html smooth görgetése helyett)
          if (!a.hash) window.scrollTo({ top: 0, behavior: 'instant' })
        }).finished).finally(() => setTimeout(() => a.removeAttribute('data-vt-hold'), 150))
      })
    }

    // capture: a React gyökér-figyelője előtt fut, így a preventDefault időben érvényes
    document.addEventListener('click', onClick, true)
    document.addEventListener('pointerover', onIntent, { passive: true })
    document.addEventListener('focusin', onIntent)
    document.addEventListener('pointerdown', onPress, { passive: true })
    return () => {
      document.removeEventListener('click', onClick, true)
      document.removeEventListener('pointerover', onIntent)
      document.removeEventListener('focusin', onIntent)
      document.removeEventListener('pointerdown', onPress)
    }
  }, [navigate])
}
