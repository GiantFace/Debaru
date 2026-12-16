import { Component, useEffect } from 'react'
import { Button } from './Button.jsx'
import { useT } from '../../i18n/index.jsx'

// Egy kódrész (lazy oldal-chunk) nem töltődött be — tipikusan új telepítés után, amikor
// a nyitva hagyott lap még a régi fájlneveket kéri. Ilyenkor egy újratöltés megoldja.
const CHUNK_ERROR = /dynamically imported module|Importing a module script failed|error loading dynamically imported module|ChunkLoadError/i
export const isChunkError = (err) => CHUNK_ERROR.test(`${err?.name} ${err?.message}`)

// Egyszeri automatikus újratöltés. Ha 10 mp-en belül már volt egy, nem töltünk újra
// (végtelen ciklus ellen) — ilyenkor a hibaoldal jelenik meg a kézi gombbal.
const RELOAD_KEY = 'debaru-chunk-reload'
export function reloadOnce() {
  try {
    const last = Number(sessionStorage.getItem(RELOAD_KEY) || 0)
    if (Date.now() - last < 10000) return false
    sessionStorage.setItem(RELOAD_KEY, String(Date.now()))
  } catch (e) { /* sessionStorage tiltva: egyszer akkor is megpróbáljuk */ }
  window.location.reload()
  return true
}

// A hibaoldal tartalma (függvénykomponens, hogy a szótár elérhető legyen).
function ErrorFallback() {
  const t = useT()
  // világos háttér, nincs sötét fejléckép → a menü sötét szövegű legyen (mint a 404-oldalon)
  useEffect(() => {
    document.body.classList.remove('hero-light')
    return () => document.body.classList.add('hero-light')
  }, [])
  return (
    <section className="section" style={{ minHeight: '60vh', display: 'grid', alignItems: 'center' }}>
      <div className="wrap" style={{ maxWidth: 640, textAlign: 'center' }}>
        <h1 style={{ fontSize: 'clamp(28px,4vw,42px)', margin: '0 0 16px' }}>{t('errorBoundary.title')}</h1>
        <p className="muted" style={{ margin: '0 0 28px' }}>{t('errorBoundary.text')}</p>
        <div style={{ display: 'flex', gap: 12, justifyContent: 'center', flexWrap: 'wrap' }}>
          <Button onClick={() => window.location.reload()}>{t('errorBoundary.reload')}</Button>
          <Button variant="ghost" href="/">{t('errorBoundary.home')}</Button>
        </div>
      </div>
    </section>
  )
}

// Hibahatár az oldaltartalom körül: egy oldal hibája ne fehér képernyőt adjon, a menü és
// a lábléc használható marad. `resetKey` (az útvonal) változásakor újra próbálkozik.
export class ErrorBoundary extends Component {
  state = { error: null }

  static getDerivedStateFromError(error) {
    return { error }
  }

  componentDidCatch(error) {
    if (isChunkError(error)) reloadOnce()
  }

  componentDidUpdate(prev) {
    if (this.state.error && prev.resetKey !== this.props.resetKey) this.setState({ error: null })
  }

  render() {
    return this.state.error ? <ErrorFallback /> : this.props.children
  }
}
