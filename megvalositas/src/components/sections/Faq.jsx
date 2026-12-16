import { useState } from 'react'
import { Reveal } from '../ui/Reveal.jsx'
import { Parallax } from '../ui/Parallax.jsx'
import { Plus } from '../ui/Icons.jsx'
import { useT, useLang } from '../../i18n/index.jsx'
import { anchor } from '../../lib/routes.js'
import { useJsonLd } from '../../hooks/useJsonLd.js'

// Gyakori kérdések — akkordeon (grid-rows 0fr→1fr sima nyitás), a lap alján.
export function Faq() {
  const t = useT()
  const { lang } = useLang()
  const items = t('faq.items')
  const [open, setOpen] = useState(0) // az első nyitva indul
  // FAQPage strukturált adat: a kérdés-válaszok géppel olvasható formában (keresők, AI-válaszok)
  useJsonLd({
    '@context': 'https://schema.org',
    '@type': 'FAQPage',
    mainEntity: items.map((it) => ({ '@type': 'Question', name: it.q, acceptedAnswer: { '@type': 'Answer', text: it.a } })),
  })
  return (
    <section className="section" id={anchor('faq', lang)}>
      <div className="wrap">
        <Parallax speed={0.09}>
          <Reveal className="eyebrow">{t('faq.eyebrow')}</Reveal>
          <Reveal as="h2" style={{ fontSize: 'clamp(30px,4vw,48px)', margin: '16px 0 40px', maxWidth: '18ch' }}>
            {t('faq.title')}
          </Reveal>
        </Parallax>

        <Reveal className="faq">
          {items.map((it, i) => (
            <div className={`faq-item${open === i ? ' open' : ''}`} key={it.q}>
              <button className="faq-q" onClick={() => setOpen(open === i ? -1 : i)} aria-expanded={open === i}>
                {it.q}
                <span className="faq-ico"><Plus /></span>
              </button>
              <div className="faq-a"><div><p>{it.a}</p></div></div>
            </div>
          ))}
        </Reveal>
      </div>
    </section>
  )
}
