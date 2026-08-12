import { useEffect, useRef, useState } from 'react'
import { useT } from '../../i18n/index.jsx'
import { siteGuide as G } from '../../data/siteGuide.js'
import '../../styles/site-guide.css'

// útvonal-pontokból SVG path „d”
const toPath = (pts) => pts.map((p, i) => `${i ? 'L' : 'M'} ${p[0]} ${p[1]}`).join(' ')

// Interaktív telephelyi térkép OSM valós épület-körvonalakkal (© OpenStreetMap).
// Tiszta SVG + CSS; az útvonal nézetbe éréskor „megrajzolódik”, a lépések és a
// jelölők kölcsönösen kiemelik egymást. A szórt szöveg i18n-ből (siteGuide.*),
// az épület/utca-nevek tulajdonnevek (a generált data/siteGuide.js-ben).
export function SiteGuide() {
  const t = useT()
  const steps = t('siteGuide.steps')
  const [active, setActive] = useState(null) // kiemelt lépés indexe
  const [play, setPlay] = useState(0)        // növelve újraindítja a rajz-animációt
  const gridRef = useRef(null)
  const started = useRef(false)

  // első nézetbe éréskor egyszer elindítjuk a rajzolást
  useEffect(() => {
    const el = gridRef.current
    if (!el) return
    const io = new IntersectionObserver((entries) => {
      entries.forEach((e) => {
        if (e.isIntersecting && !started.current) { started.current = true; setPlay((p) => p + 1) }
      })
    }, { threshold: 0.3 })
    io.observe(el)
    return () => io.disconnect()
  }, [])

  const d = toPath(G.route)
  const [, , W, H] = G.viewBox.split(' ').map(Number)

  return (
    <section className="section site-guide" aria-labelledby="sg-title">
      <div className="wrap">
        <div className="sg-head">
          <span className="eyebrow">{t('siteGuide.eyebrow')}</span>
          <h2 id="sg-title">{t('siteGuide.title')}</h2>
          <p className="lede">{t('siteGuide.lede')}</p>
        </div>

        <div className="sg-grid" ref={gridRef}>
          <div className="sg-map">
            <svg viewBox={G.viewBox} role="img" aria-label={t('siteGuide.aria')} preserveAspectRatio="xMidYMid meet">
              <rect className="sg-bg" x="0" y="0" width={W} height={H} />

              {/* utcák (OSM, halvány vonalak) */}
              {(G.roads || []).map((r, i) => (
                <path key={i} className="sg-road" d={r.d} />
              ))}

              {/* épületek (OSM valós körvonalak) + feliratok */}
              {G.buildings.map((b, i) => (
                <g key={i}>
                  <path className={`sg-building${b.dest ? ' dest' : ''}`} d={b.d} />
                  {b.label && <text className={`sg-bld-label${b.dest ? ' dest' : ''}`} x={b.lx} y={b.ly} textAnchor="middle">{b.label}</text>}
                </g>
              ))}

              {/* utca-felirat (bejárat) */}
              {G.streetLabel && (
                <text className="sg-street-label" x={G.streetLabel.x} y={G.streetLabel.y} textAnchor="middle">{G.streetLabel.text}</text>
              )}

              {/* átvételi ajtó jelzés a Debaru épület déli élén */}
              {G.door && <line className="sg-door" x1={G.door.x1} y1={G.door.y1} x2={G.door.x2} y2={G.door.y2} />}

              {/* útvonal: halvány alap + animált accent vonal (key=play → újraindul) */}
              <path className="sg-route-base" d={d} />
              <path key={play} className="sg-route" d={d} pathLength="1" />

              {/* számozott jelölők */}
              {G.markers.map((m) => (
                <g
                  key={m.key}
                  className={`sg-marker ${m.key}${active === m.step ? ' on' : ''}`}
                  onMouseEnter={() => setActive(m.step)}
                  onMouseLeave={() => setActive(null)}
                >
                  <circle cx={m.x} cy={m.y} r="15" />
                  <text x={m.x} y={m.y} textAnchor="middle" dominantBaseline="central">{m.step + 1}</text>
                </g>
              ))}

              {/* attribúció (OSM licenc) */}
              {G.attrib && <text className="sg-attrib" x={W - 6} y={H - 6} textAnchor="end">{G.attrib}</text>}
            </svg>
          </div>

          <ol className="sg-steps">
            {steps.map((s, i) => (
              <li
                key={i}
                className={active === i ? 'on' : undefined}
                tabIndex={0}
                aria-label={t('siteGuide.stepAria', { n: i + 1 })}
                onMouseEnter={() => setActive(i)}
                onMouseLeave={() => setActive(null)}
                onFocus={() => setActive(i)}
                onBlur={() => setActive(null)}
              >
                <span className="sg-num" aria-hidden="true">{i + 1}</span>
                <span className="sg-text">{s}</span>
              </li>
            ))}
          </ol>
        </div>

        <button type="button" className="sg-replay" onClick={() => setPlay((p) => p + 1)}>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
            <path d="M3 12a9 9 0 1 0 3-6.7L3 8" /><path d="M3 3v5h5" />
          </svg>
          {t('siteGuide.replay')}
        </button>
      </div>
    </section>
  )
}
