import React from 'react'
import { createRoot } from 'react-dom/client'
import App from './App.jsx'
import { reloadOnce } from './components/ui/ErrorBoundary.jsx'
import { loadDict } from './i18n/index.jsx'
import { preloadRoute } from './lib/pages.jsx'
import { loadJobs } from './lib/jobs.js'
import { langFromPath } from './lib/routes.js'
import './styles/tokens.css'
import './styles/base.css'
import './styles/components.css'

// Új telepítés után a nyitva hagyott lap a régi kódrészeket kérné: a Vite ezt jelzi,
// ilyenkor egyszer újratöltjük az oldalt (a többit az ErrorBoundary kezeli).
window.addEventListener('vite:preloadError', (e) => { if (reloadOnce()) e.preventDefault() })

// Az induló nyelv szótára és az oldal kódja a render ELŐTT töltődik: így az első
// render már a kész oldal (nincs Suspense- vagy nyelvi villanás), és az előrenderelt
// HTML-t (scripts/prerender.mjs) pontosan ugyanaz a tartalom váltja. Az állások a tárhelyen
// lévő, webgyökéren kívüli állásfájlból jönnek, az api/allasok.php-n át (src/lib/jobs.js); az oldalkód előtöltése ehhez kell (állásoldal).
const { pathname } = window.location
Promise.all([
  loadDict(langFromPath(pathname)),
  loadJobs().then(() => preloadRoute(pathname)).catch(() => {}),
]).finally(() => {
  createRoot(document.getElementById('root')).render(
    <React.StrictMode>
      <App />
    </React.StrictMode>,
  )
})
