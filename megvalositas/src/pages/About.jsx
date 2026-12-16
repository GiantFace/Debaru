import { PageHead } from '../components/sections/PageHead.jsx'
import { VideoBand } from '../components/sections/VideoBand.jsx'
import { Reveal, RevealStagger } from '../components/ui/Reveal.jsx'
import { StatBlock } from '../components/ui/StatBlock.jsx'
import { ParallaxMedia } from '../components/ui/ParallaxMedia.jsx'
import { Button } from '../components/ui/Button.jsx'
import { infoIcons } from '../components/ui/Icons.jsx'
import { photos } from '../data/photos.js'
import { useDocumentTitle } from '../hooks/useDocumentTitle.js'
import { useT, useLocalePath } from '../i18n/index.jsx'
import { useContent } from '../i18n/content.js'

// Rólunk oldal — a terv rolunk.html hű React változata.
export default function About() {
  const t = useT()
  const lp = useLocalePath()
  const { about } = useContent()
  const { head, story, stats, values, milestones, team } = about
  useDocumentTitle(head.crumb, head.lede)
  return (
    <>
      <PageHead placeholder={head.placeholder} src={photos.aboutHero} trail={[{ label: head.crumb }]} title={head.title} lede={head.lede} />

      {/* történet + számok */}
      <section className="section">
        <div className="wrap">
          <div className="split" style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 64, alignItems: 'start' }}>
            <Reveal>
              <div className="eyebrow">{story.eyebrow}</div>
              <h2 style={{ fontSize: 'clamp(26px,3vw,38px)', margin: '16px 0 20px' }}>{story.title}</h2>
              {story.paragraphs.map((p, i) => (
                <p key={i} className="muted" style={{ marginBottom: i < story.paragraphs.length - 1 ? 16 : 0 }}>{p}</p>
              ))}
            </Reveal>
            <RevealStagger className="grid g-2" step={90} style={{ gap: 16 }}>
              {stats.map((s) => (
                <div className="card" key={s.label}>
                  {s.text
                    ? <div className="stat"><div className="num" style={{ fontSize: 26 }}>{s.text}</div><div className="lbl">{s.label}</div></div>
                    : <StatBlock to={s.to} suffix={s.suffix} label={s.label} numSize={44} />}
                </div>
              ))}
            </RevealStagger>
          </div>
        </div>
      </section>

      {/* nagy fotó — a történet és a számdobozok alatt */}
      <section className="section" style={{ paddingTop: 0 }}>
        <div className="wrap">
          <ParallaxMedia reveal speed={0.15} style={{ height: 440 }} placeholder={head.heroPlaceholder} src={photos.aboutWide} />
        </div>
      </section>

      {/* full-bleed háttérvideó */}
      <VideoBand videoId="8t5K-FrwARQ" poster="/kepek/rolunk.webp" start={3} eyebrow={t('about.video.eyebrow')} title={t('about.video.title')} />

      {/* értékek */}
      <section className="section">
        <div className="wrap">
          <Reveal className="eyebrow">{t('about.valuesTitle.eyebrow')}</Reveal>
          <Reveal as="h2" style={{ fontSize: 'clamp(28px,4vw,44px)', margin: '16px 0 48px', maxWidth: '16ch' }}>{t('about.valuesTitle.title')}</Reveal>
          <RevealStagger className="grid g-4" step={90}>
            {values.map((v) => {
              const Icon = infoIcons[v.icon]
              return (
                <div className="card" key={v.title}>
                  <div className="ico"><Icon /></div>
                  <h3 style={{ fontSize: 18 }}>{v.title}</h3>
                  <p>{v.desc}</p>
                </div>
              )
            })}
          </RevealStagger>
        </div>
      </section>

      <hr className="divider" />

      {/* mérföldkövek */}
      <section className="section">
        <div className="wrap">
          <Reveal className="eyebrow">{t('about.milestonesTitle.eyebrow')}</Reveal>
          <Reveal as="h2" style={{ fontSize: 'clamp(28px,4vw,44px)', margin: '16px 0 48px' }}>{t('about.milestonesTitle.title')}</Reveal>
          <RevealStagger step={90}>
            {milestones.map((m, i) => (
              <div key={m.year} style={{ display: 'grid', gridTemplateColumns: '120px 1fr', gap: 28, padding: '22px 0', borderTop: '1px solid var(--border)', borderBottom: i === milestones.length - 1 ? '1px solid var(--border)' : undefined }}>
                <div className="kicker-num" style={{ fontSize: 22, color: 'var(--accent-2)' }}>{m.year}</div>
                <div>
                  <h3 style={{ fontSize: 19, marginBottom: 6 }}>{m.title}</h3>
                  <p className="muted" style={{ fontSize: 15 }}>{m.desc}</p>
                </div>
              </div>
            ))}
          </RevealStagger>
        </div>
      </section>

      <hr className="divider" />

      {/* csapat */}
      <section className="section">
        <div className="wrap">
          <Reveal as="h2" style={{ fontSize: 'clamp(30px,4.4vw,48px)', margin: '0 0 48px', textAlign: 'center' }}>{t('about.teamTitle')}</Reveal>
          <RevealStagger className="grid g-2" step={80}>
            {team.map((tm) => (
              <div key={tm.name} style={{ textAlign: 'center' }}>
                {/* a portré helye egyelőre nincs kint; később vissza:
                    <ParallaxMedia speed={0.06} style={{ height: 300, marginBottom: 16 }} placeholder={t('about.teamPlaceholder')} /> */}
                <h3 style={{ fontSize: 19 }}>{tm.name}</h3>
                <p className="muted" style={{ fontSize: 14.5 }}>{tm.role}</p>
              </div>
            ))}
          </RevealStagger>
        </div>
      </section>

      {/* CTA */}
      <section className="section-sm">
        <div className="wrap">
          <Reveal className="card" style={{ textAlign: 'center', padding: '72px 32px', background: 'linear-gradient(180deg,var(--card-hover),var(--card))', borderColor: 'var(--accent-line)' }}>
            <h2 style={{ fontSize: 'clamp(28px,4vw,44px)', maxWidth: '20ch', margin: '0 auto 18px' }}>{t('about.cta.title')}</h2>
            <Button to={lp('contact')} arrow>{t('about.cta.button')}</Button>
          </Reveal>
        </div>
      </section>
    </>
  )
}
