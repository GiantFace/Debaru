import { BrowserRouter, Routes, Route, Navigate } from 'react-router-dom'
import { ToastProvider } from './hooks/useToast.jsx'
import { LanguageProvider } from './i18n/index.jsx'
import { Layout } from './components/layout/Layout.jsx'
import { routePatterns } from './lib/routes.js'

// Az oldalak előtölthető, route-onként külön chunkban (src/lib/pages.jsx) — így pl. a
// telefon-lib csak a Kapcsolat oldallal töltődik, és a lapváltás-animáció kész oldalt kap.
import { pageElement, NotFound } from './lib/pages.jsx'

// Útvonalak — közös Layout (nav + footer), alatta az oldalak mindhárom nyelven
// (a címek a src/lib/routes.js-ben). A nyelvet az URL adja, ezért a LanguageProvider
// a Router alatt van.
export default function App() {
  return (
    <ToastProvider>
      <BrowserRouter>
      <LanguageProvider>
        <Routes>
          <Route element={<Layout />}>
            {routePatterns().map((r) => (
              <Route key={r.path} path={r.path} element={pageElement(r.key)} />
            ))}
            {/* régi szolgáltatás- és projekt-aloldalak → az áttekintőre (a kliens kérésére nincs külön aloldal) */}
            <Route path="/szolgaltatasok/:slug" element={<Navigate to="/szolgaltatasok" replace />} />
            <Route path="/projektjeink/:slug" element={<Navigate to="/projektjeink" replace />} />
            <Route path="/projekt" element={<Navigate to="/projektjeink" replace />} />
            <Route path="*" element={<NotFound />} />
          </Route>
        </Routes>
      </LanguageProvider>
      </BrowserRouter>
    </ToastProvider>
  )
}
