import { defineConfig, loadEnv } from 'vite'
import react from '@vitejs/plugin-react'

// Éles build csak éles Turnstile site key-jel: kulcs nélkül a kód a Cloudflare teszt-kulcsára
// esne vissza, amit az éles szerver (helyesen) elutasít, így minden űrlapküldés elbukna.
// Kivétel előnézethez: ALLOW_TEST_TURNSTILE=1 npm run build. A Cloudflare Workers Builds (a
// workers.dev előnézet, ahol PHP nincs, így űrlapot sem fogad) magától ide esik: ott a
// WORKERS_CI=1 változó mindig be van állítva. Az éles (cPanel) build ettől nem lazul.
function requireTurnstileKey(mode) {
  return {
    name: 'debaru-require-turnstile-key',
    apply: 'build',
    buildStart() {
      const env = loadEnv(mode, process.cwd(), '')
      const key = env.VITE_TURNSTILE_SITE_KEY || ''
      const isTest = key === '' || /^[123]x0+AA$/.test(key)
      const preview = process.env.ALLOW_TEST_TURNSTILE === '1' || process.env.WORKERS_CI === '1'
      if (isTest && !preview) {
        this.error('Hiányzik az éles VITE_TURNSTILE_SITE_KEY (vagy teszt-kulcs). Add meg: VITE_TURNSTILE_SITE_KEY=<site key> npm run build (előnézethez: ALLOW_TEST_TURNSTILE=1).')
      }
      if (isTest) {
        this.warn('Előnézeti build Turnstile teszt-kulccsal: élesre (cPanel) így NEM tölthető fel.')
      }
    },
  }
}

// Vite + React — gyors HMR, statikus asset kiszolgálás a public/ mappából.
export default defineConfig(({ mode }) => ({
  plugins: [react(), requireTurnstileKey(mode)],
  // fejlesztésben az /api hívások a helyi PHP-szerverre mennek: php -S 127.0.0.1:8787 -t public
  server: { open: true, proxy: { '/api': 'http://127.0.0.1:8787' } },
  build: {
    rollupOptions: {
      output: {
        // React + Router külön, ritkán változó vendor-chunkba (jobb cache ismételt látogatáskor)
        manualChunks: { react: ['react', 'react-dom', 'react-router-dom'] },
      },
    },
  },
}))
