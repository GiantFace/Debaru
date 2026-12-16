import { Link } from 'react-router-dom'
import { footer } from '../../data/content.js'
import { useT, useLocalePath } from '../../i18n/index.jsx'

// 413x104-es WebP (a legnagyobb megjelenés 26 px magas, 4x-es kijelzőig éles); a nagy PNG
// csak a strukturált adat (index.html, JSON-LD) logója
const LOGO = '/assets/debaru-logo-h104.webp'

export function Footer() {
  const t = useT()
  const lp = useLocalePath()
  return (
    <footer className="footer">
      <div className="wrap">
        <div className="cols">
          <div className="foot-brand">
            <img src={LOGO} alt={t('footer.brandAlt')} width="413" height="104" />
            <p className="muted" style={{ fontSize: '14.5px', maxWidth: '34ch' }}>
              {t('footer.tagline')}
            </p>
          </div>

          {footer.columns.map((col) => (
            <div key={col.key}>
              <h3>{t(`footer.title.${col.key}`)}</h3>
              {col.links.map((l) => {
                const label = l.label ?? t(l.labelKey)
                return l.page
                  ? <Link key={label} to={lp(l.page, { hash: l.hash })}>{label}</Link>
                  : <a key={label} href={l.href}>{label}</a>
              })}
              {col.address && (
                <span className="muted" style={{ display: 'block', fontSize: '14.5px', padding: '5px 0' }}>
                  {t('footer.address').split('\n').map((line, i, arr) => (
                    <span key={i}>{line}{i < arr.length - 1 && <br />}</span>
                  ))}
                </span>
              )}
            </div>
          ))}
        </div>

        <div className="foot-bottom">
          <span>© {new Date().getFullYear()} Debaru Kft. · {t('footer.taxLabel')}: 14277148-2-43 · {t('footer.rights')}</span>
          <span className="foot-legal">
            <Link to={lp('privacy')}>{t('footer.legal.privacy')}</Link>
            <span aria-hidden="true">·</span>
            <Link to={lp('terms')}>{t('footer.legal.terms')}</Link>
            <span aria-hidden="true">·</span>
            <Link to={lp('imprint')}>{t('footer.legal.imprint')}</Link>
          </span>
        </div>
      </div>
    </footer>
  )
}
