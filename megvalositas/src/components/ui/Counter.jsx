import { useEffect, useLayoutEffect, useRef, useState } from 'react'
import { useInView } from '../../hooks/useInView.js'
import { prefersReducedMotion, liteMode } from '../../hooks/motion.js'

// Keresőrobot, headless böngésző, képernyőkép-készítő: ezeknél nincs animáció,
// mindig a végérték látszik (különben a kivonatban / képen „0+" maradna).
const isBot = typeof navigator !== 'undefined' &&
  (navigator.webdriver || /bot|crawl|spider|slurp|lighthouse|headless|preview/i.test(navigator.userAgent))

// Számláló, ami láthatóvá váláskor 0-ról a célértékig fut (easeOutCubic).
// Alapból a VÉGÉRTÉK van a DOM-ban; csak a képernyőn kívül induló számláló áll
// vissza 0-ra (festés előtt, így nem villan), és az fut fel, amikor beér a képbe.
// `className`/`style` a szám-elemet szabja (bento: "n", oldalak: "num").
export function Counter({ to, decimals = 0, suffix = '', duration = 1000, className = 'n', style }) {
  const [ref, inView] = useInView({ threshold: 0.5, rootMargin: '0px' })
  const [val, setVal] = useState(to)
  const armed = useRef(false)

  useLayoutEffect(() => {
    if (isBot || prefersReducedMotion || liteMode || !ref.current) return
    const r = ref.current.getBoundingClientRect()
    if (r.top >= window.innerHeight || r.bottom <= 0) { armed.current = true; setVal(0) }
  }, [])

  useEffect(() => {
    if (!inView || !armed.current) return
    armed.current = false
    let raf, t0
    const tick = (now) => {
      t0 ??= now
      const p = Math.min(1, (now - t0) / duration)
      setVal(to * (1 - Math.pow(1 - p, 3)))
      if (p < 1) raf = requestAnimationFrame(tick)
      else setVal(to)
    }
    raf = requestAnimationFrame(tick)
    return () => cancelAnimationFrame(raf)
  }, [inView, to, duration])

  const text = val.toFixed(decimals).replace(/\.0+$/, '')
  return (
    <div className={className} ref={ref} style={style}>
      {text}{suffix && <span className="suf">{suffix}</span>}
    </div>
  )
}
