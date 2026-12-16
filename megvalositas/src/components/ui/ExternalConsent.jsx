import { Link } from 'react-router-dom'
import { Play } from './Icons.jsx'
import { allowMedia } from '../../lib/consent.js'
import { useT, useLocalePath } from '../../i18n/index.jsx'

// Helyőrző külső tartalom (YouTube-videó, Google Térkép) helyén: amíg a látogató nem kattint,
// semmi nem töltődik be a Google-tól. kind: 'video' | 'map'; external: a tartalom címe új lapon.
export function ExternalConsent({ kind = 'video', external, className = '', compact = false }) {
  const t = useT()
  const lp = useLocalePath()
  return (
    <div className={`ext-consent ext-consent--${kind}${compact ? ' ext-consent--compact' : ''} ${className}`}>
      <p className="ext-consent-text">
        {t(kind === 'map' ? 'consent.mapText' : 'consent.videoText')}{' '}
        <Link to={lp('privacy')}>{t('consent.privacyLink')}</Link>
      </p>
      <div className="ext-consent-actions">
        <button type="button" className="btn btn-primary ext-consent-btn" onClick={allowMedia}>
          {kind === 'video' && <Play />}{t(kind === 'map' ? 'consent.loadMap' : 'consent.loadVideo')}
        </button>
        {external && (
          <a className="ext-consent-link" href={external} target="_blank" rel="noopener noreferrer">
            {t(kind === 'map' ? 'consent.openMap' : 'consent.openYoutube')}
          </a>
        )}
      </div>
    </div>
  )
}
