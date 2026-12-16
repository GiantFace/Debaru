import { useState } from 'react'
import { Link } from 'react-router-dom'
import { Arrow, Play } from '../ui/Icons.jsx'
import { VideoLightbox } from '../ui/VideoLightbox.jsx'
import { useParallax } from '../../hooks/useParallax.js'
import { useT } from '../../i18n/index.jsx'
import { useMediaConsent } from '../../lib/consent.js'

// Hozzájárulás előtt saját borítókép (a YouTube-előnézet is a Google-tól jönne).
const LOCAL_POSTERS = ['/kepek/szolg-kozlekedes.webp', '/kepek/projektjeink-hero.webp', '/kepek/szolg-energiaellatas.webp']

// Videó-borítókép erős, görgetés-vezérelt belső parallaxszal (a kép a keretén
// belül mozog, mélységérzet). Külön komponens, mert a hookot nem lehet map-ben hívni.
function VideoThumb({ v, i, onPlay }) {
  const t = useT()
  const par = useParallax(0.11)
  const [ok] = useMediaConsent()
  const local = v.poster || LOCAL_POSTERS[i % LOCAL_POSTERS.length]
  return (
    <div className="vc-thumb">
      <div className="vc-thumb-par" ref={par}>
        {ok ? (
          <img
            key="yt" src={`https://img.youtube.com/vi/${v.id}/maxresdefault.jpg`} alt={v.title} loading="lazy"
            onError={(e) => { e.currentTarget.src = `https://img.youtube.com/vi/${v.id}/hqdefault.jpg` }}
          />
        ) : (
          <img key="local" src={local} alt={v.title} loading="lazy" />
        )}
      </div>
      <span className="vc-scrim" />
      {v.tag && <span className="vc-tag">{v.tag}</span>}
      <button className="vc-play" onClick={onPlay} aria-label={t('videoGallery.playAria', { title: v.title })}><Play /></button>
    </div>
  )
}

// Videó-kártyák rácsa. A kártya a projektre (esettanulmány) linkel, a play gomb
// a YouTube-videót nyitja lightboxban; a specs-ek a referencia paraméterei.
// `projectLink=false` (pl. magán a projekt oldalon) → az egész kártya videót játszik.
export function VideoGallery({ videos, projectLink = false }) {
  const t = useT()
  const [active, setActive] = useState(null)
  return (
    <>
      <div className="vgrid">
        {videos.map((v, i) => (
          <div className="vcard" key={v.id}>
            <VideoThumb v={v} i={i} onPlay={() => setActive(v.id)} />
            <div className="vc-info">
              <h3>{v.title}</h3>
              {v.specs && <ul className="vc-specs">{v.specs.map((s) => <li key={s}>{s}</li>)}</ul>}
              {projectLink && <span className="vc-cta">{t('videoGallery.viewProject')} <Arrow /></span>}
            </div>
            {/* stretched link: az egész kártya a projektre visz (a play gomb fölötte marad),
                a projekt oldalon viszont maga a kártya is videót játszik */}
            {projectLink
              ? <Link to={v.href} className="vc-cover" aria-label={t('videoGallery.projectAria', { title: v.title })} />
              : <button className="vc-cover" onClick={() => setActive(v.id)} aria-label={t('videoGallery.playAria', { title: v.title })} />}
          </div>
        ))}
      </div>
      <VideoLightbox videoId={active} onClose={() => setActive(null)} />
    </>
  )
}
