import { useEffect, useState } from 'react'

// Hozzájárulás a külső tartalmakhoz (YouTube-videók, Google Térkép).
// Ezek betöltésekor a látogató IP-címe és eszközadatai a Google-hoz kerülnek, ezért csak
// hozzájárulás után töltődnek be: a sütisávon az „Összes elfogadása”, vagy a helyőrzőn a
// „Betöltés” gomb (ez utóbbi csak a külső tartalmakra szól, az analitikára nem).
// Visszavonás: az adatkezelési tájékoztató „Hozzájárulás visszavonása” gombja.

export const CONSENT_KEY = 'debaru-cookie-consent' // 'all' | 'necessary'
const MEDIA_KEY = 'debaru-media-consent'           // '1': külső tartalmak engedélyezve
const EVT = 'debaru:consent'

export function mediaAllowed() {
  try {
    return localStorage.getItem(CONSENT_KEY) === 'all' || localStorage.getItem(MEDIA_KEY) === '1'
  } catch {
    return false
  }
}

export function notifyConsent() {
  window.dispatchEvent(new Event(EVT))
}

export function allowMedia() {
  try { localStorage.setItem(MEDIA_KEY, '1') } catch { /* privát mód: csak erre az oldalbetöltésre */ }
  window.__debaruMedia = true
  notifyConsent()
}

export function resetConsent() {
  try {
    localStorage.removeItem(CONSENT_KEY)
    localStorage.removeItem(MEDIA_KEY)
  } catch { /* privát mód */ }
  window.__debaruMedia = false
  notifyConsent()
}

// [engedélyezve?, engedélyezés]. Az első renderelés mindig false (az előrenderelt HTML-ben sincs
// külső tartalom), a tényleges állapot a betöltés után áll be.
export function useMediaConsent() {
  const [ok, setOk] = useState(false)
  useEffect(() => {
    const update = () => setOk(mediaAllowed() || window.__debaruMedia === true)
    update()
    window.addEventListener(EVT, update)
    window.addEventListener('storage', update)
    return () => {
      window.removeEventListener(EVT, update)
      window.removeEventListener('storage', update)
    }
  }, [])
  return [ok, allowMedia]
}
