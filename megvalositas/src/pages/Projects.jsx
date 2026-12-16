import { useMemo } from 'react'
import { PageHead } from '../components/sections/PageHead.jsx'
import { Reveal } from '../components/ui/Reveal.jsx'
import { VideoGallery } from '../components/sections/VideoGallery.jsx'
import { Button } from '../components/ui/Button.jsx'
import { photos } from '../data/photos.js'
import { useDocumentTitle } from '../hooks/useDocumentTitle.js'
import { useT, useLocalePath } from '../i18n/index.jsx'
import { useContent } from '../i18n/content.js'

// A legkésőbbi évszám kiolvasása a „2018–2019” / „2011-” alakú mezőkből (rendezéshez).
function latestYear(y) {
  const nums = String(y).match(/\d{4}/g)
  return nums ? Math.max(...nums.map(Number)) : 0
}

// Projektjeink oldal — referenciavideók + kiemelt referenciák listája (a brosúra szerint).
export default function Projects() {
  const t = useT()
  const lp = useLocalePath()
  const { projects, videos } = useContent()
  const { head, highlights, catLabel } = projects
  useDocumentTitle(head.crumb, head.lede)

  // lista év szerint csoportosítva, legfrissebb évvel elöl (idővonalhoz)
  const groups = useMemo(() => {
    const sorted = [...highlights].sort((a, b) => latestYear(b.y) - latestYear(a.y))
    const map = new Map()
    for (const r of sorted) {
      const y = latestYear(r.y)
      if (!map.has(y)) map.set(y, [])
      map.get(y).push(r)
    }
    return [...map.entries()].map(([year, items]) => ({ year, items }))
  }, [highlights])

  return (
    <>
      <PageHead placeholder={head.placeholder} src={photos.projectsHero} trail={[{ label: head.crumb }]} title={head.title} lede={head.lede} />

      {/* referenciavideók — a BKV Etele téri munkáról */}
      <section className="section" style={{ paddingTop: 16 }} id="videok">
        <div className="wrap">
          <Reveal className="eyebrow">{t('projects.videosEyebrow')}</Reveal>
          <Reveal as="h2" style={{ fontSize: 'clamp(28px,4vw,44px)', margin: '16px 0 40px', maxWidth: '20ch' }}>
            {t('projects.videosHeading')}
          </Reveal>
          <Reveal><VideoGallery videos={videos} /></Reveal>
        </div>
      </section>

      {/* Kiemelt referenciák — idővonal */}
      <section className="section" style={{ paddingTop: 8 }} id="referenciak">
        <div className="wrap">
          <Reveal className="eyebrow">{t('projects.featuredEyebrow')}</Reveal>
          <Reveal as="h2" style={{ fontSize: 'clamp(28px,4vw,44px)', margin: '16px 0 40px', maxWidth: '22ch' }}>
            {t('projects.featuredHeading')}
          </Reveal>

          <div className="timeline">
            {groups.map((g) => (
              <div className="tl-group" key={g.year}>
                <div className="tl-year">
                  <span className="y">{g.year}</span>
                </div>
                <div className="tl-items">
                  {g.items.map((r, i) => (
                    <article className="tl-card" key={`${r.felh}-${i}`}>
                      <div className="tl-head">
                        <h3 className="tl-felh">{r.felh}</h3>
                        <span className={`ref-cat ref-cat--${r.cat}`}>{catLabel[r.cat]}</span>
                      </div>
                      {r.fel && <p className="tl-desc">{r.fel}</p>}
                    </article>
                  ))}
                </div>
              </div>
            ))}
          </div>
        </div>
      </section>

      <section className="section-sm">
        <div className="wrap">
          <Reveal className="card" style={{ textAlign: 'center', padding: '72px 32px', background: 'linear-gradient(180deg,var(--card-hover),var(--card))', borderColor: 'var(--accent-line)' }}>
            <h2 style={{ fontSize: 'clamp(28px,4vw,44px)', maxWidth: '20ch', margin: '0 auto 18px' }}>{t('projects.ctaTitle')}</h2>
            <Button to={lp('contact')} arrow>{t('projects.ctaButton')}</Button>
          </Reveal>
        </div>
      </section>
    </>
  )
}
