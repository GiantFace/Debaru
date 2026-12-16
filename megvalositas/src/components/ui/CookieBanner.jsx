import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { loadAnalytics } from '../../lib/analytics.js'
import { CONSENT_KEY as KEY, notifyConsent } from '../../lib/consent.js'
import { useT, useLocalePath } from '../../i18n/index.jsx'


// Süti-beállítások sáv. Jelenleg csak működéshez szükséges sütit használunk,
// de a szabványos két gombot (összes / csak szükséges) kínáljuk — jövőálló, és
// a döntést eltároljuk. Default export: a Layout lazy-vel tölti be.
export default function CookieBanner() {
  const t = useT()
  const lp = useLocalePath()
  const [show, setShow] = useState(false)

  useEffect(() => {
    const check = () => { try { setShow(!localStorage.getItem(KEY)) } catch { setShow(true) } }
    check()
    window.addEventListener('debaru:consent', check) // visszavonás után újra megjelenik
    return () => window.removeEventListener('debaru:consent', check)
  }, [])

  const decide = (value) => () => {
    try { localStorage.setItem(KEY, value) } catch { /* pl. privát mód */ }
    if (value === 'all') loadAnalytics() // hozzájárulás után indul az analitika (ha van GA-ID)
    notifyConsent() // az „összes” a külső tartalmakat (videó, térkép) is engedi
    setShow(false)
  }

  if (!show) return null
  return (
    <div className="cookie-banner" role="region" aria-label={t('cookie.aria')}>
      <strong>{t('cookie.title')}</strong>
      <p>
        {t('cookie.text')}<Link to={lp('privacy')}>{t('cookie.link')}</Link>.
      </p>
      <div className="ck-actions">
        <button type="button" className="btn btn-ghost" onClick={decide('necessary')}>{t('cookie.necessary')}</button>
        <button type="button" className="btn btn-primary" onClick={decide('all')}>{t('cookie.acceptAll')}</button>
      </div>
    </div>
  )
}
