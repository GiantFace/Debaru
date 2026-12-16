import { useEffect, useRef, useState } from 'react'
import { useT } from '../../i18n/index.jsx'
import { siteGuide as G } from '../../data/siteGuide.js'
import { NavLinks } from '../ui/NavLinks.jsx'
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
  const [navKey, setNavKey] = useState(null) // nyitott navigációs buborék jelölő-kulcsa
  const gridRef = useRef(null)
  const mapRef = useRef(null)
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

  // a navigációs buborék bezárása kívülre kattintásra / Escape-re
  useEffect(() => {
    if (!navKey) return
    const onDown = (e) => { if (!mapRef.current?.contains(e.target)) setNavKey(null) }
    const onKey = (e) => { if (e.key === 'Escape') setNavKey(null) }
    document.addEventListener('pointerdown', onDown)
    document.addEventListener('keydown', onKey)
    return () => { document.removeEventListener('pointerdown', onDown); document.removeEventListener('keydown', onKey) }
  }, [navKey])

  const d = toPath(G.route)
  const [, , W, H] = G.viewBox.split(' ').map(Number)
  const navMarker = G.markers.find((m) => m.key === navKey && m.lat != null)

  return (
    <section className="section site-guide" aria-labelledby="sg-title">
      <div className="wrap">
        <div className="sg-head">
          <span className="eyebrow">{t('siteGuide.eyebrow')}</span>
          <h2 id="sg-title">{t('siteGuide.title')}</h2>
          <p className="lede">{t('siteGuide.lede')}</p>
        </div>

        <div className="sg-grid" ref={gridRef}>
          <div className="sg-side">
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

            {/* a telephelyen belülre nem lehet navigálni: a GPS csak a sorompóig visz */}
            <p className="sg-note">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.1" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="9" /><path d="M12 8h.01M11 12h1v4h1" />
              </svg>
              <span>{t('siteGuide.note')}</span>
            </p>
          </div>

          <div className="sg-map" ref={mapRef}>
            <div className="sg-map-inner">
              <svg viewBox={G.viewBox} role="img" aria-label={t('siteGuide.aria')} preserveAspectRatio="xMidYMid meet">
                <rect className="sg-bg" x="0" y="0" width={W} height={H} />

                {/* utcák (OSM, halvány vonalak) */}
                {(G.roads || []).map((r, i) => (
                  <path key={i} id={r.label ? `sg-road-${i}` : undefined} className="sg-road" d={r.d} />
                ))}

                {/* utcanevek a vonal mentén (utcánként a leghosszabb szakaszon) */}
                {(G.roads || []).map((r, i) => (r.label ? (
                  <text key={`rl-${i}`} className="sg-road-label" textAnchor="middle" dy="-6">
                    <textPath href={`#sg-road-${i}`} startOffset={r.at || '50%'}>{r.name}</textPath>
                  </text>
                ) : null))}

                {/* épületek (OSM valós körvonalak) + feliratok.
                    label = tulajdonnév (nem fordul), labelKey = fordítható leíró felirat
                    annak az épületnek, aminek nincs neve. Keskeny épületnél a "lines"
                    tördeli a feliratot, hogy ne lógjon rá a nyomvonalra. */}
                {G.buildings.map((b, i) => {
                  const name = b.labelKey ? t(b.labelKey) : b.label
                  if (!name) return <path key={i} className="sg-building" d={b.d} />
                  return (
                    <g key={i}>
                      <path className={`sg-building${b.dest ? ' dest' : ''}`} d={b.d} />
                      <text className={`sg-bld-label${b.dest ? ' dest' : ''}${b.labelKey ? ' generic' : ''}${b.lines ? ' multi' : ''}`} x={b.lx} y={b.ly} textAnchor="middle">
                        {b.lines
                          ? b.lines.map((ln, k) => <tspan key={k} x={b.lx} dy={k ? '1.12em' : 0}>{ln}</tspan>)
                          : name}
                      </text>
                    </g>
                  )
                })}

                {/* átvételi ajtó jelzés a Debaru épület déli élén */}
                {G.door && <line className="sg-door" x1={G.door.x1} y1={G.door.y1} x2={G.door.x2} y2={G.door.y2} />}

                {/* útvonal: halvány alap + animált accent vonal (key=play → újraindul) */}
                <path className="sg-route-base" d={d} />
                <path key={play} className="sg-route" d={d} pathLength="1" />

                {/* számozott jelölők; ahol van valós koordináta, ott gombként navigációt nyit */}
                {G.markers.map((m) => {
                  const hasNav = m.lat != null
                  const toggle = () => setNavKey((k) => (k === m.key ? null : m.key))
                  return (
                    <g
                      key={m.key}
                      className={`sg-marker ${m.key}${active === m.step ? ' on' : ''}${hasNav ? ' has-nav' : ''}`}
                      role={hasNav ? 'button' : undefined}
                      tabIndex={hasNav ? 0 : undefined}
                      aria-expanded={hasNav ? navKey === m.key : undefined}
                      aria-label={hasNav ? t('siteGuide.navAria', { n: m.step + 1 }) : undefined}
                      onClick={hasNav ? toggle : undefined}
                      onKeyDown={hasNav ? (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); toggle() } } : undefined}
                      onMouseEnter={() => setActive(m.step)}
                      onMouseLeave={() => setActive(null)}
                    >
                      {hasNav && <circle className="sg-marker-hit" cx={m.x} cy={m.y} r="22" />}
                      <circle cx={m.x} cy={m.y} r="15" />
                      <text x={m.x} y={m.y} textAnchor="middle" dominantBaseline="central">{m.step + 1}</text>
                    </g>
                  )
                })}

                {/* attribúció (OSM licenc) */}
                {G.attrib && <text className="sg-attrib" x={W - 6} y={H - 6} textAnchor="end">{G.attrib}</text>}
              </svg>

              {/* navigációs buborék a kattintott jelölőnél (Google Maps / Waze) */}
              {navMarker && (
                <div
                  /* a térkép alsó harmadában a buborék felfelé nyílik, hogy ne lógjon ki a kártyából */
                  className={`sg-nav${navMarker.y / H > 0.6 ? ' up' : ''}`}
                  style={{ left: `${(navMarker.x / W) * 100}%`, top: `${(navMarker.y / H) * 100}%` }}
                  role="dialog"
                  aria-label={t(`siteGuide.navTitle.${navMarker.key}`)}
                >
                  <p className="sg-nav-t">{t(`siteGuide.navTitle.${navMarker.key}`)}</p>
                  <NavLinks lat={navMarker.lat} lon={navMarker.lon} className="col" />
                  <button type="button" className="sg-nav-x" onClick={() => setNavKey(null)} aria-label={t('siteGuide.navClose')}>×</button>
                </div>
              )}
            </div>
          </div>
        </div>

        <div className="sg-foot">
          <button type="button" className="sg-replay" onClick={() => setPlay((p) => p + 1)}>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
              <path d="M3 12a9 9 0 1 0 3-6.7L3 8" /><path d="M3 3v5h5" />
            </svg>
            {t('siteGuide.replay')}
          </button>
          <p className="sg-hint">{t('siteGuide.navHint')}</p>
        </div>
      </div>
    </section>
  )
}
