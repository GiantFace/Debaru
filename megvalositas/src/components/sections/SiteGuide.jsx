import { useEffect, useRef, useState } from 'react'
import { useT } from '../../i18n/index.jsx'
import { siteGuide as G } from '../../data/siteGuide.js'
import '../../styles/site-guide.css'

// útvonal-pontokból SVG path „d”
const toPath = (pts) => pts.map((p, i) => `${i ? 'L' : 'M'} ${p[0]} ${p[1]}`).join(' ')

// parkoló-rács vonalai (oszlop/sor osztók) — csak vizuális
function parkingSlots({ x, y, w, h, cols, rows }) {
  const lines = []
  for (let c = 1; c < cols; c++) lines.push({ x1: x + (w / cols) * c, y1: y, x2: x + (w / cols) * c, y2: y + h })
  for (let r = 1; r < rows; r++) lines.push({ x1: x, y1: y + (h / rows) * r, x2: x + w, y2: y + (h / rows) * r })
  return lines
}

// Interaktív telephelyi térkép: a sorompótól a bejárati ajtóig. Tiszta SVG + CSS,
// nincs külső függőség; az útvonal nézetbe éréskor „megrajzolódik”, a lépések és a
// jelölők kölcsönösen kiemelik egymást. Minden felirat i18n-ből (siteGuide.*).
export function SiteGuide() {
  const t = useT()
  const lbl = t('siteGuide.labels')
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
              {/* telekhatár */}
              <rect className="sg-site" x={G.site.x} y={G.site.y} width={G.site.w} height={G.site.h} rx={G.site.r} />

              {/* utca */}
              <rect className="sg-street" x={G.street.x} y={G.street.y} width={G.street.w} height={G.street.h} />
              <text className="sg-street-label" x={G.street.labelX} y={G.street.labelY} textAnchor="middle">{lbl.street}</text>

              {/* parkoló + rács + felirat */}
              <rect className="sg-parking" x={G.parking.x} y={G.parking.y} width={G.parking.w} height={G.parking.h} rx="8" />
              {parkingSlots(G.parking).map((l, i) => (
                <line key={i} className="sg-slot" x1={l.x1} y1={l.y1} x2={l.x2} y2={l.y2} />
              ))}
              <text className="sg-zone-label" x={G.parking.lx} y={G.parking.ly} textAnchor="middle">{lbl.parking}</text>

              {/* épületek + feliratok */}
              {G.buildings.map((b) => (
                <g key={b.key}>
                  <rect className={`sg-building${b.dest ? ' dest' : ''}`} x={b.x} y={b.y} width={b.w} height={b.h} rx="6" />
                  {b.label && <text className={`sg-bld-label${b.dest ? ' dest' : ''}`} x={b.lx} y={b.ly} textAnchor="middle">{lbl[b.label]}</text>}
                </g>
              ))}
              {/* átvételi ajtó jelzés a főépület élén */}
              <line className="sg-door" x1={G.door.x1} y1={G.door.y1} x2={G.door.x2} y2={G.door.y2} />

              {/* útvonal: halvány alap + animált accent vonal (key=play → újraindul) */}
              <path className="sg-route-base" d={d} />
              <path key={play} className="sg-route" d={d} pathLength="1" />

              {/* szakasz-távolságok (kb. méter) */}
              {(G.segLabels || []).map((s, i) => (
                <text key={i} className="sg-seg-label" x={s.x} y={s.y} textAnchor="middle"
                  transform={s.rot ? `rotate(${s.rot} ${s.x} ${s.y})` : undefined}>{s.text}</text>
              ))}

              {/* számozott jelölők */}
              {G.markers.map((m) => (
                <g
                  key={m.key}
                  className={`sg-marker ${m.key}${active === m.step ? ' on' : ''}`}
                  onMouseEnter={() => setActive(m.step)}
                  onMouseLeave={() => setActive(null)}
                >
                  <circle cx={m.x} cy={m.y} r="17" />
                  <text x={m.x} y={m.y} textAnchor="middle" dominantBaseline="central">{m.step + 1}</text>
                </g>
              ))}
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
