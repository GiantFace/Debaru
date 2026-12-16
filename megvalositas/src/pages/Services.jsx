import { PageHead } from '../components/sections/PageHead.jsx'
import { Reveal, RevealStagger } from '../components/ui/Reveal.jsx'
import { ParallaxImage } from '../components/ui/ParallaxImage.jsx'
import { Button } from '../components/ui/Button.jsx'
import { Check } from '../components/ui/Icons.jsx'
import { photos } from '../data/photos.js'
import { useDocumentTitle } from '../hooks/useDocumentTitle.js'
import { useT, useLang, useLocalePath } from '../i18n/index.jsx'
import { anchor } from '../lib/routes.js'
import { useContent } from '../i18n/content.js'

// Szolgáltatások áttekintő — minden blokkból „Ajánlatot kérek" visz a Kapcsolatra.
export default function Services() {
  const t = useT()
  const lp = useLocalePath()
  const { lang } = useLang()
  const { services, servicesHead } = useContent()
  useDocumentTitle(servicesHead.crumb, servicesHead.lede)
  return (
    <>
      <PageHead placeholder={servicesHead.placeholder} src={photos.servicesHero} trail={[{ label: servicesHead.crumb }]} title={servicesHead.title} lede={servicesHead.lede}>
        <Reveal className="chips" delay={200}>
          {services.map((s) => <a key={s.slug} className="chip" href={`#${anchor(s.slug, lang)}`}>{s.chip}</a>)}
        </Reveal>
      </PageHead>

      <div className="wrap">
        {services.map((s, i) => (
          <Reveal as="section" className="svc" id={anchor(s.slug, lang)} key={s.slug} style={i === services.length - 1 ? { borderBottom: '1px solid var(--border)' } : undefined}>
            <div>
              <span className="tag">{s.n} · {s.tagLabel}</span>
              <h2 style={{ fontSize: 'clamp(26px,3vw,36px)', margin: '16px 0 12px' }}>{s.title}</h2>
              <p className="muted">{s.desc}</p>
              <ul>
                {s.items.map((it) => <li key={it}><Check />{it}</li>)}
              </ul>
              <div style={{ marginTop: 24 }}>
                <Button to={lp('contact')} arrow>{t('common.quote')}</Button>
              </div>
            </div>
            <ParallaxImage className="svc-media media" speed={0.16} style={{ height: 380 }} placeholder={s.placeholder} src={s.photo} />
          </Reveal>
        ))}
      </div>

      {/* saját fejlesztések (K+F) */}
      <section className="section">
        <div className="wrap">
          <Reveal className="eyebrow">{t('services.rnd.eyebrow')}</Reveal>
          <Reveal as="h2" style={{ fontSize: 'clamp(26px,3.4vw,40px)', margin: '16px 0 14px', maxWidth: '22ch' }}>{t('services.rnd.title')}</Reveal>
          <Reveal as="p" className="lede" style={{ marginBottom: 40 }}>{t('services.rnd.lede')}</Reveal>
          <RevealStagger className="grid g-4" step={80}>
            {t('services.rnd.items').map((it) => (
              <div className="card" key={it.title}>
                <h3 style={{ fontSize: 18 }}>{it.title}</h3>
                <p>{it.desc}</p>
              </div>
            ))}
          </RevealStagger>
        </div>
      </section>

      <section className="section-sm">
        <div className="wrap">
          <Reveal className="card" style={{ textAlign: 'center', padding: '72px 32px', background: 'linear-gradient(180deg,var(--card-hover),var(--card))', borderColor: 'var(--accent-line)' }}>
            <h2 style={{ fontSize: 'clamp(28px,4vw,44px)', maxWidth: '22ch', margin: '0 auto 18px' }}>{t('services.cta.title')}</h2>
            <p className="lede" style={{ margin: '0 auto 32px', textAlign: 'center' }}>{t('services.cta.text')}</p>
            <Button to={lp('contact')} arrow>{t('services.cta.button')}</Button>
          </Reveal>
        </div>
      </section>
    </>
  )
}
