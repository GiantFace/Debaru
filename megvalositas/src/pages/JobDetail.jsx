import { useEffect } from 'react'
import { useParams, Link } from 'react-router-dom'
import { PageHead } from '../components/sections/PageHead.jsx'
import { Reveal } from '../components/ui/Reveal.jsx'
import { Button } from '../components/ui/Button.jsx'
import { Arrow, Check } from '../components/ui/Icons.jsx'
import { useDocumentTitle } from '../hooks/useDocumentTitle.js'
import { useJsonLd, breadcrumbLd } from '../hooks/useJsonLd.js'
import { useT, useLang, useLocalePath } from '../i18n/index.jsx'
import { jobFromSlug } from '../lib/routes.js'
import { useContent } from '../i18n/content.js'
import { photos } from '../data/photos.js'
import '../styles/careers.css'

// Közös checklist-elem.
const CheckItem = ({ children }) => (
  <li style={{ display: 'flex', gap: 12, alignItems: 'flex-start', color: 'var(--muted)', fontSize: 15 }}>
    <Check style={{ width: 19, height: 19, color: 'var(--accent-2)', flexShrink: 0, marginTop: 2 }} />{children}
  </li>
)

// JobPosting strukturált adat (Google Jobs / SEO), az állás mezőiből építve.
// A validThrough csak akkor kerül bele, ha az allasok.json-ban van "hatarido".
function useJobPostingJsonLd(job) {
  useEffect(() => {
    if (!job) return
    const data = {
      '@context': 'https://schema.org',
      '@type': 'JobPosting',
      title: job.title,
      description: [job.summary, ...job.overview].join(' '),
      datePosted: job.postedAt,
      ...(job.validThrough && { validThrough: `${job.validThrough}T23:59:59+01:00` }),
      employmentType: job.employmentType,
      hiringOrganization: { '@type': 'Organization', name: 'Debaru Kft.', sameAs: 'https://debaru.hu' },
      jobLocation: {
        '@type': 'Place',
        address: { '@type': 'PostalAddress', addressLocality: job.location, addressCountry: 'HU' },
      },
      directApply: true,
    }
    const el = document.createElement('script')
    el.type = 'application/ld+json'
    el.textContent = JSON.stringify(data)
    document.head.appendChild(el)
    return () => el.remove()
  }, [job])
}

// Lezárult / törölt / lejárt állás címe: a régi linkről érkező ne üres oldalt kapjon,
// hanem tájékoztatást és a nyitott pozíciókat; a keresők felé noindex.
function ClosedJob() {
  const t = useT()
  const lp = useLocalePath()
  useDocumentTitle(t('careers.detail.closedTitle'))
  useEffect(() => {
    const el = document.createElement('meta')
    el.name = 'robots'; el.content = 'noindex, follow'; el.dataset.page = ''
    document.head.appendChild(el)
    return () => el.remove()
  }, [])
  return (
    <section className="section" style={{ paddingTop: 140 }}>
      <div className="wrap" style={{ maxWidth: 720 }}>
        <div className="eyebrow">{t('careers.detail.closedEyebrow')}</div>
        <h1 style={{ fontSize: 'clamp(30px,4.4vw,48px)', margin: '16px 0 18px' }}>{t('careers.detail.closedTitle')}</h1>
        <p className="muted" style={{ fontSize: 17, marginBottom: 30 }}>{t('careers.detail.closedText')}</p>
        <Button to={lp('careers', { hash: 'poziciok' })} arrow>{t('careers.detail.closedBtn')}</Button>
      </div>
    </section>
  )
}

// Egy állás önálló, SEO-barát oldala (/karrier/:slug) — a Projekt-detail mintájára.
export default function JobDetail() {
  const t = useT()
  const { lang } = useLang()
  const lp = useLocalePath()
  const { careers } = useContent()
  const { jobs, jobBySlug } = careers
  const { slug: urlSlug } = useParams()
  const slug = jobFromSlug(urlSlug, lang)
  const job = slug ? jobBySlug[slug] : null
  useDocumentTitle(job ? `${job.title} · ${t('careers.detail.docTitleSuffix')}` : undefined, job?.summary)
  useJobPostingJsonLd(job)
  useJsonLd(job && breadcrumbLd([
    { name: 'Debaru', url: lp('home') },
    { name: t('careers.detail.trailLabel'), url: lp('careers') },
    { name: job.title, url: lp('job', { slug: job.slug }) },
  ]))
  if (!job) return <ClosedJob />

  const related = jobs.filter((x) => x.slug !== job.slug).slice(0, 5)
  const applyTo = lp('apply', { slug: job.slug })

  return (
    <>
      <PageHead
        placeholder={job.title}
        src={job.photo || photos.careersHero}
        trail={[{ label: t('careers.detail.trailLabel'), to: lp('careers') }, { label: job.title }]}
        tag={job.department}
        title={job.title}
        lede={job.summary}
      />

      {/* áttekintés + feladatok + elvárások + sticky oldalsáv */}
      <section className="section" style={{ paddingTop: 40 }}>
        <div className="wrap">
          <div className="split" style={{ display: 'grid', gridTemplateColumns: '1.5fr 1fr', gap: 64, alignItems: 'stretch' }}>
            <div>
              <Reveal>
                <div className="eyebrow">{t('careers.detail.aboutEyebrow')}</div>
                <h2 style={{ fontSize: 'clamp(24px,3vw,32px)', margin: '16px 0 16px' }}>{t('careers.detail.overviewHeading')}</h2>
                {job.overview.map((par, i) => (
                  <p key={i} className="muted" style={{ marginBottom: i < job.overview.length - 1 ? 14 : 0 }}>{par}</p>
                ))}
              </Reveal>

              <Reveal style={{ marginTop: 34 }}>
                <div className="eyebrow" style={{ marginBottom: 14 }}>{t('careers.detail.respEyebrow')}</div>
                <ul style={{ listStyle: 'none', padding: 0, margin: 0, display: 'grid', gap: 12 }}>
                  {job.responsibilities.map((it) => <CheckItem key={it}>{it}</CheckItem>)}
                </ul>
              </Reveal>

              <Reveal style={{ marginTop: 34 }}>
                <div className="eyebrow" style={{ marginBottom: 14 }}>{t('careers.detail.reqEyebrow')}</div>
                <ul style={{ listStyle: 'none', padding: 0, margin: 0, display: 'grid', gap: 12 }}>
                  {job.requirements.map((it) => <CheckItem key={it}>{it}</CheckItem>)}
                </ul>
              </Reveal>

              {job.niceToHave && job.niceToHave.length > 0 && (
                <Reveal style={{ marginTop: 34 }}>
                  <div className="eyebrow" style={{ marginBottom: 14 }}>{t('careers.detail.niceEyebrow')}</div>
                  <ul style={{ listStyle: 'none', padding: 0, margin: 0, display: 'grid', gap: 12 }}>
                    {job.niceToHave.map((it) => <CheckItem key={it}>{it}</CheckItem>)}
                  </ul>
                </Reveal>
              )}
            </div>

            <Reveal as="div">
              <div className="card" style={{ position: 'sticky', top: 96 }}>
                <h3 style={{ fontFamily: 'var(--body)', fontSize: 12.5, letterSpacing: '.12em', textTransform: 'uppercase', color: 'var(--faint)', marginBottom: 18 }}>{t('careers.detail.factsHeading')}</h3>
                <div style={{ display: 'flex', flexDirection: 'column', gap: 16 }}>
                  {job.facts.map((f) => (
                    <div key={f.label}>
                      <div className="muted" style={{ fontSize: 13 }}>{f.label}</div>
                      <div style={{ fontWeight: 600 }}>{f.value}</div>
                    </div>
                  ))}
                </div>
                <hr className="divider" style={{ margin: '22px 0' }} />
                <Button to={applyTo} arrow className="job-apply">{t('careers.detail.applyBtn')}</Button>
                <p className="muted" style={{ fontSize: 12.5, marginTop: 12, textAlign: 'center' }}>{t('careers.detail.applyNote')}</p>
              </div>
            </Reveal>
          </div>
        </div>
      </section>

      <hr className="divider" />

      {/* amit kínálunk + CTA */}
      <section className="section">
        <div className="wrap">
          <div className="split" style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 56, alignItems: 'center' }}>
            <Reveal>
              <div className="eyebrow">{t('careers.detail.offerEyebrow')}</div>
              <h2 style={{ fontSize: 'clamp(24px,3vw,34px)', margin: '16px 0 22px', maxWidth: '16ch' }}>{t('careers.detail.offerHeading')}</h2>
              <ul style={{ listStyle: 'none', padding: 0, margin: 0, display: 'grid', gap: 14 }}>
                {job.offer.map((o) => (
                  <li key={o} style={{ display: 'flex', gap: 12, alignItems: 'flex-start', fontSize: 16 }}>
                    <Check style={{ width: 20, height: 20, color: 'var(--accent-2)', flexShrink: 0, marginTop: 3 }} />{o}
                  </li>
                ))}
              </ul>
            </Reveal>
            <Reveal className="card" style={{ textAlign: 'center', padding: '56px 32px', background: 'linear-gradient(180deg,var(--card-hover),var(--card))', borderColor: 'var(--accent-line)' }}>
              <h3 style={{ fontSize: 'clamp(22px,3vw,30px)', maxWidth: '18ch', margin: '0 auto 16px' }}>{t('careers.detail.ctaTitle')}</h3>
              <p className="muted" style={{ margin: '0 auto 26px', maxWidth: '34ch' }}>{t('careers.detail.ctaText')}</p>
              <Button to={applyTo} arrow>{t('careers.detail.ctaButton')}</Button>
            </Reveal>
          </div>
        </div>
      </section>

      <hr className="divider" />

      {/* további pozíciók */}
      <section className="section-sm">
        <div className="wrap">
          <Reveal className="eyebrow">{t('careers.detail.moreEyebrow')}</Reveal>
          <Reveal as="div" className="chips" style={{ marginTop: 18 }}>
            {related.map((x) => (
              <Link key={x.slug} className="chip" to={lp('job', { slug: x.slug })}>{x.title}</Link>
            ))}
          </Reveal>
        </div>
      </section>

      <section className="section-sm" style={{ paddingTop: 0 }}>
        <div className="wrap">
          <Reveal style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 24, flexWrap: 'wrap' }}>
            <Button variant="ghost" to={lp('careers')}><Arrow style={{ transform: 'rotate(180deg)' }} />{t('careers.detail.allBtn')}</Button>
            <Button to={applyTo} arrow>{t('careers.detail.applyBtn')}</Button>
          </Reveal>
        </div>
      </section>
    </>
  )
}
