import { useState } from 'react'
import { Link } from 'react-router-dom'
import { PageHead } from '../components/sections/PageHead.jsx'
import { Reveal, RevealStagger } from '../components/ui/Reveal.jsx'
import { ParallaxFade } from '../components/ui/Parallax.jsx'
import { ParallaxImage } from '../components/ui/ParallaxImage.jsx'
import { StatBlock } from '../components/ui/StatBlock.jsx'
import { Button } from '../components/ui/Button.jsx'
import { Arrow } from '../components/ui/Icons.jsx'
import { useDocumentTitle } from '../hooks/useDocumentTitle.js'
import { useT, useLang, useLocalePath } from '../i18n/index.jsx'
import { anchor } from '../lib/routes.js'
import { useContent } from '../i18n/content.js'
import { photos } from '../data/photos.js'
import { applyEmail } from '../data/careers.js'
import '../styles/careers.css'

const S = { fill: 'none', stroke: 'currentColor', strokeWidth: 1.7, strokeLinecap: 'round', strokeLinejoin: 'round' }

// Juttatás-ikonok (a data `icon` kulcsa → SVG). Így a data serializálható marad (DB-ready).
const benefitIcon = {
  growth: <svg viewBox="0 0 24 24" {...S}><path d="M3 17l6-6 4 4 7-7" /><path d="M17 5h4v4" /></svg>,
  projects: <svg viewBox="0 0 24 24" {...S}><rect x="3" y="4" width="18" height="13" rx="2" /><path d="M8 21h8M12 17v4" /></svg>,
  learning: <svg viewBox="0 0 24 24" {...S}><path d="M3 8l9-4 9 4-9 4-9-4z" /><path d="M7 10v4c0 1.6 2.4 3 5 3s5-1.4 5-3v-4" /></svg>,
  team: <svg viewBox="0 0 24 24" {...S}><circle cx="9" cy="8" r="3" /><path d="M3 20a6 6 0 0 1 12 0" /><path d="M16 8a3 3 0 0 1 0 6M22 20a6 6 0 0 0-6-6" /></svg>,
  stability: <svg viewBox="0 0 24 24" {...S}><path d="M12 3l7 3v5c0 5-3.5 8-7 9-3.5-1-7-4-7-9V6l7-3z" /></svg>,
  balance: <svg viewBox="0 0 24 24" {...S}><circle cx="12" cy="12" r="9" /><path d="M12 7v5l3 2" /></svg>,
}

// Állás-metaadat ikonok (helyszín / munkaidő / munkarend).
const metaIcon = {
  location: <svg viewBox="0 0 24 24" {...S}><path d="M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11z" /><circle cx="12" cy="10" r="2.5" /></svg>,
  time: <svg viewBox="0 0 24 24" {...S}><circle cx="12" cy="12" r="9" /><path d="M12 7v5l3 2" /></svg>,
  arrangement: <svg viewBox="0 0 24 24" {...S}><path d="M3 21h18M6 21V7l6-4 6 4v14" /><path d="M10 21v-5h4v5" /></svg>,
  globe: <svg viewBox="0 0 24 24" {...S}><circle cx="12" cy="12" r="9" /><path d="M3 12h18M12 3c2.5 2.4 3.8 5.6 3.8 9s-1.3 6.6-3.8 9c-2.5-2.4-3.8-5.6-3.8-9s1.3-6.6 3.8-9z" /></svg>,
}

// Szakterület-ikonok az állás-kártya csempéjéhez — mind villamos témájú (a `dept` kulcs alapján).
const deptIcon = {
  // Tervezés → áramköri rajz (csomópontok + vezetéknyomok)
  tervezes: <svg viewBox="0 0 24 24" {...S}><circle cx="5" cy="6" r="2" /><circle cx="5" cy="18" r="2" /><circle cx="19" cy="12" r="2" /><path d="M7 6h4a2 2 0 0 1 2 2 2 2 0 0 0 2 2h2M7 18h4a2 2 0 0 0 2-2 2 2 0 0 1 2-2h2" /></svg>,
  // Automatizálás → PLC / vezérlő (chip lábakkal)
  automatizalas: <svg viewBox="0 0 24 24" {...S}><rect x="7" y="7" width="10" height="10" rx="1.5" /><path d="M10 7V4M14 7V4M10 20v-3M14 20v-3M7 10H4M7 14H4M20 10h-3M20 14h-3" /></svg>,
  // Gyártás → kapcsolószekrény (ajtó + DIN-sínek)
  gyartas: <svg viewBox="0 0 24 24" {...S}><rect x="5" y="3" width="14" height="18" rx="1.5" /><path d="M9 3v18" /><path d="M6.6 11v2" /><path d="M12 8h4.5M12 12h4.5M12 16h4.5" /></svg>,
  // Kivitelezés → villám (áramellátás)
  kivitelezes: <svg viewBox="0 0 24 24" {...S}><path d="M13 2 4 14h6l-1 8 9-12h-6l1-8z" /></svg>,
  // Gyakornoki → villanykörte (ötlet + villamos)
  gyakornok: <svg viewBox="0 0 24 24" {...S}><path d="M9.5 18h5M10.5 21h3" /><path d="M12 3a6 6 0 0 0-3.8 10.6c.5.5.8 1.1.9 1.8l.1.6h5.6l.1-.6c.1-.7.4-1.3.9-1.8A6 6 0 0 0 12 3z" /></svg>,
  // az adminban felvett új területek → csillagkulcs (szerszám)
  other: <svg viewBox="0 0 24 24" {...S}><path d="M14.7 6.3a4 4 0 0 0 5 5L21 13l-8 8-3-3 8-8-1.3-1.3a4 4 0 0 0-5-5L14 2z" /><path d="M3 21l6-6" /></svg>,
}

// Karrier oldal, adatvezérelt (data/careers.js). Nyitott pozíciók szűrhető listával;
// az állások a központi allasok.json-ból jönnek (src/lib/jobs.js).
export default function Careers() {
  const t = useT()
  const lp = useLocalePath()
  const { lang } = useLang()
  const { careers } = useContent()
  const { head, intro, cultureStats, benefits, values, hiringSteps, departments, jobs } = careers
  useDocumentTitle(head.crumb, head.lede)
  const [filter, setFilter] = useState('all')
  const shown = jobs.filter((j) => filter === 'all' || j.dept === filter)

  return (
    <>
      <PageHead
        placeholder={head.placeholder}
        src={photos.careersHero}
        trail={[{ label: head.crumb }]}
        title={head.title}
        lede={head.lede}
      />

      {/* intro + kultúra-statisztikák */}
      <section className="section">
        <div className="wrap">
          <div className="split" style={{ display: 'grid', gridTemplateColumns: '1.3fr 1fr', gap: 56, alignItems: 'center' }}>
            <Reveal>
              <div className="eyebrow">{intro.eyebrow}</div>
              <h2 style={{ fontSize: 'clamp(24px,3.4vw,36px)', margin: '16px 0 18px', maxWidth: '20ch' }}>{intro.title}</h2>
              {intro.paragraphs.map((p, i) => (
                <p key={i} className="muted" style={{ marginBottom: i < intro.paragraphs.length - 1 ? 14 : 0 }}>{p}</p>
              ))}
            </Reveal>
            <ParallaxFade speed={0.14} className="card" style={{ padding: '34px 30px' }}>
              <div className="grid g-2" style={{ gap: 26 }}>
                {cultureStats.map((s) => s.text
                  ? <div className="stat" key={s.label}><div className="num" style={{ fontSize: 22 }}>{s.text}</div><div className="lbl" style={{ fontSize: 13 }}>{s.label}</div></div>
                  : <StatBlock key={s.label} to={s.to} suffix={s.suffix} label={s.label} numSize={36} lblSize={13} />)}
              </div>
            </ParallaxFade>
          </div>
        </div>
      </section>

      <hr className="divider" />

      {/* juttatások */}
      <section className="section">
        <div className="wrap">
          <Reveal className="eyebrow">{t('careers.benefitsEyebrow')}</Reveal>
          <Reveal as="h2" style={{ fontSize: 'clamp(26px,4vw,40px)', margin: '16px 0 44px', maxWidth: '18ch' }}>{t('careers.benefitsHeading')}</Reveal>
          <RevealStagger className="grid g-3" step={80}>
            {benefits.map((b) => (
              <div className="card" key={b.title}>
                <div className="benefit-ic">{benefitIcon[b.icon]}</div>
                <h3 style={{ fontSize: 19, marginBottom: 8 }}>{b.title}</h3>
                <p>{b.desc}</p>
              </div>
            ))}
          </RevealStagger>
        </div>
      </section>

      {/* teljes szélességű parallax kép-sáv */}
      <section className="career-band">
        <ParallaxImage className="cb-media" speed={0.24} placeholder={t('careers.cultureHeroPlaceholder')} src={photos.careersTeam} />
        <div className="cb-scrim" />
        <div className="cb-inner wrap">
          <Reveal className="eyebrow">{t('careers.bandEyebrow')}</Reveal>
          <Reveal as="h2" delay={80}>{t('careers.bandHeading.0')}<br />{t('careers.bandHeading.1')}</Reveal>
        </div>
      </section>

      {/* nyitott pozíciók */}
      <section className="section" id={anchor('poziciok', lang)}>
        <div className="wrap">
          <Reveal className="eyebrow">{t('careers.openEyebrow')}</Reveal>
          <Reveal as="h2" style={{ fontSize: 'clamp(26px,4vw,40px)', margin: '16px 0 26px', maxWidth: '18ch' }}>{t('careers.openHeading')}</Reveal>
          <Reveal className="chips" style={{ marginBottom: 30 }}>
            {departments.map((d) => (
              <button key={d.key} className={`chip${filter === d.key ? ' on' : ''}`} onClick={() => setFilter(d.key)}>{d.label}</button>
            ))}
          </Reveal>
          <div className="job-list">
            {shown.map((j) => (
              <Link className="job-card" to={lp('job', { slug: j.slug })} key={j.slug}>
                <span className="jc-ic">{deptIcon[j.dept] || deptIcon.other}</span>
                <div className="jc-main">
                  <div className="jc-top">
                    <h3>{j.title}</h3>
                    {j.level && <span className="jc-level">{j.level}</span>}
                  </div>
                  <p className="jc-sum">{j.summary}</p>
                  <div className="job-meta">
                    <span className="job-badge dept">{j.department}</span>
                    {j.foreign && <span className="job-badge foreign">{metaIcon.globe}{t('careers.foreignBadge')}</span>}
                    <span className="job-badge">{metaIcon.location}{j.location}</span>
                    <span className="job-badge">{metaIcon.time}{j.type}</span>
                    <span className="job-badge">{metaIcon.arrangement}{j.arrangement}</span>
                  </div>
                </div>
                <span className="jc-arrow"><Arrow /></span>
              </Link>
            ))}
            {shown.length === 0 && (
              <div className="job-empty">{t('careers.empty')}</div>
            )}
          </div>
        </div>
      </section>

      <hr className="divider" />

      {/* értékek / kultúra */}
      <section className="section">
        <div className="wrap">
          <Reveal className="eyebrow">{t('careers.valuesEyebrow')}</Reveal>
          <Reveal as="h2" style={{ fontSize: 'clamp(26px,4vw,40px)', margin: '16px 0 44px', maxWidth: '16ch' }}>{t('careers.valuesHeading')}</Reveal>
          <RevealStagger className="grid g-2" step={80}>
            {values.map((v) => (
              <div className="card" key={v.title}>
                <h3 style={{ fontSize: 19, marginBottom: 8 }}>{v.title}</h3>
                <p>{v.desc}</p>
              </div>
            ))}
          </RevealStagger>
        </div>
      </section>

      <hr className="divider" />

      {/* jelentkezési folyamat */}
      <section className="section">
        <div className="wrap">
          <Reveal className="eyebrow">{t('careers.processEyebrow')}</Reveal>
          <Reveal as="h2" style={{ fontSize: 'clamp(26px,4vw,40px)', margin: '16px 0 48px', maxWidth: '16ch' }}>{t('careers.processHeading')}</Reveal>
          <RevealStagger className="grid g-4" step={90}>
            {hiringSteps.map((s) => (
              <div key={s.n}>
                <div className="kicker-num">{s.n}</div>
                <h3 style={{ fontSize: 19, margin: '14px 0 8px' }}>{s.title}</h3>
                <p className="muted" style={{ fontSize: 14.5 }}>{s.desc}</p>
              </div>
            ))}
          </RevealStagger>
        </div>
      </section>

      <hr className="divider" />

      {/* spontán jelentkezés CTA */}
      <section className="section-sm">
        <div className="wrap">
          <ParallaxFade speed={0.1} className="card" style={{ textAlign: 'center', padding: '72px 32px', background: 'linear-gradient(180deg,var(--card-hover),var(--card))', borderColor: 'var(--accent-line)' }}>
            <h2 style={{ fontSize: 'clamp(26px,4vw,40px)', maxWidth: '22ch', margin: '0 auto 14px' }}>{t('careers.ctaTitle')}</h2>
            <p className="muted" style={{ margin: '0 auto 28px', maxWidth: '46ch' }}>{t('careers.ctaText')}</p>
            <Button href={`mailto:${applyEmail}?subject=${encodeURIComponent(t('careers.applySubject'))}`} arrow>{t('careers.ctaButton')}</Button>
          </ParallaxFade>
        </div>
      </section>
    </>
  )
}
