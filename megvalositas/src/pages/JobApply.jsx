import { lazy, Suspense, useEffect, useRef, useState } from 'react'
import { useParams, Navigate, Link } from 'react-router-dom'
import { isValidPhoneNumber } from 'react-phone-number-input/min'
import { PageHead } from '../components/sections/PageHead.jsx'
import { Reveal } from '../components/ui/Reveal.jsx'
import { Button } from '../components/ui/Button.jsx'
import { Field } from '../components/ui/Field.jsx'
import { Turnstile } from '../components/ui/Turnstile.jsx'
import { Check, Close, Upload, Warn, Arrow } from '../components/ui/Icons.jsx'
import { useToast } from '../hooks/useToast.jsx'
import { useDocumentTitle } from '../hooks/useDocumentTitle.js'
import { useT, useLang, useLocalePath } from '../i18n/index.jsx'
import { jobFromSlug } from '../lib/routes.js'
import { useContent } from '../i18n/content.js'
import { submitForm, submitErrorText, serverFieldErrors, ENDPOINTS } from '../lib/submitForm.js'
import { photos } from '../data/photos.js'
import '../styles/careers.css'

// A telefon-mező lazy chunkban (a nehéz lib + zászlók külön töltődnek)
const PhoneField = lazy(() => import('../components/ui/PhoneField.jsx'))

const MAX_FILE = 10 * 1024 * 1024 // 10 MB / fájl
const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/
const URL_RE = /^https?:\/\/.+/i
const fmtSize = (b) => (b < 1024 * 1024 ? `${Math.round(b / 1024)} KB` : `${(b / 1024 / 1024).toFixed(1)} MB`)

// Újrahasznált fájlfeltöltő (dropzone) — önéletrajzhoz és motivációs levélhez is.
function FileDrop({ label, hint, accept, files, onAdd, onRemove, error }) {
  const t = useT()
  const ref = useRef(null)
  const [drag, setDrag] = useState(false)
  const onDrop = (e) => { e.preventDefault(); setDrag(false); if (e.dataTransfer.files?.length) onAdd(e.dataTransfer.files) }
  return (
    <div className={`field group${error ? ' error' : ''}`}>
      <span className="grp-label">{label}</span>
      <div
        className={`dropzone${drag ? ' drag' : ''}`} onClick={() => ref.current?.click()}
        onDragOver={(e) => { e.preventDefault(); setDrag(true) }} onDragLeave={(e) => { e.preventDefault(); setDrag(false) }} onDrop={onDrop}
      >
        <Upload className="dz-ico" />
        <div><strong>{t('careers.apply.dropzoneStrong')}</strong>{t('careers.apply.dropzoneRest')}</div>
        <div className="dz-hint">{hint}</div>
        <input ref={ref} type="file" hidden accept={accept} onChange={(e) => { onAdd(e.target.files); e.target.value = '' }} />
      </div>
      {files.length > 0 && (
        <div className="file-list">
          {files.map((f, i) => (
            <div className="file-item" key={`${f.name}-${i}`}>
              <span className="fi-name">{f.name}</span>
              <span className="fi-size">{fmtSize(f.size)}</span>
              <button type="button" className="fi-x" aria-label={t('forms.remove')} onClick={() => onRemove(i)}><Close /></button>
            </div>
          ))}
        </div>
      )}
      {error && <span className="err" role="alert"><Warn />{error}</span>}
    </div>
  )
}

// Frontend validáció, a szótár hibaüzeneteivel (ugyanaz a szigor, mint a kapcsolati űrlapon).
function validate(f, phone, cv, cover, t) {
  const e = {}
  if (!f.nev.trim()) e.nev = t('forms.nameReq')
  else if (f.nev.trim().length < 2) e.nev = t('forms.nameShort')

  if (!f.email.trim()) e.email = t('forms.emailReq')
  else if (!EMAIL_RE.test(f.email.trim())) e.email = t('forms.emailInvalid')

  if (phone && !isValidPhoneNumber(phone)) e.tel = t('forms.phoneInvalid')

  if (f.linkedin.trim() && !URL_RE.test(f.linkedin.trim())) e.linkedin = t('careers.apply.errors.linkedinInvalid')

  if (!cv.length) e.cv = t('careers.apply.errors.cvReq')
  if (!cover.length) e.cover = t('careers.apply.errors.coverReq')

  if (!f.gdpr) e.gdpr = t('careers.apply.errors.gdprReq')
  return e
}

const EMPTY = { nev: '', email: '', linkedin: '', gdpr: false }
const TS_LANG = { HU: 'hu', EN: 'en', DE: 'de' } // oldal-nyelv -> Turnstile nyelvkód

// Piszkozat gyorsítótár — POZÍCIÓNKÉNT külön kulcson (a slug alapján). A fájlokat
// nem tudjuk tárolni (a File nem szerializálható), csak a szöveges mezőket.
const draftKey = (slug) => `debaru-apply-draft-${slug}`
// A piszkozat személyes adat: 7 nap után nem töltjük vissza, hanem töröljük.
const DRAFT_TTL = 7 * 24 * 3600 * 1000
const loadDraft = (slug) => {
  try {
    const d = JSON.parse(localStorage.getItem(draftKey(slug)))
    if (d && typeof d.t === 'number' && Date.now() - d.t < DRAFT_TTL) return d
    localStorage.removeItem(draftKey(slug))
  } catch { /* hibás / nincs */ }
  return null
}

// Dedikált állásjelentkezési űrlap (/karrier/:slug/jelentkezes).
// A slug azonosítja a pozíciót (fejléc + rejtett mező). Csatolmány: önéletrajz +
// motivációs levél (fájlként). Védelem: Turnstile CAPTCHA + honeypot + piszkozat-mentés.
export default function JobApply() {
  const t = useT()
  const { lang } = useLang()
  const lp = useLocalePath()
  const { careers } = useContent()
  const { jobBySlug } = careers
  const { slug: urlSlug } = useParams()
  const slug = jobFromSlug(urlSlug, lang)
  const job = slug ? jobBySlug[slug] : null
  useDocumentTitle(job ? `${t('careers.apply.docTitlePrefix')} · ${job.title}` : undefined, job?.summary)
  const toast = useToast()

  const [form, setForm] = useState(() => { const d = loadDraft(slug); return d?.form ? { ...EMPTY, ...d.form } : EMPTY })
  const [phone, setPhone] = useState(() => loadDraft(slug)?.phone)
  const [touched, setTouched] = useState({})
  const [cv, setCv] = useState([])
  const [cover, setCover] = useState([])
  const [hp, setHp] = useState('') // honeypot — botcsapda
  const [captcha, setCaptcha] = useState('') // Turnstile token
  const [captchaKey, setCaptchaKey] = useState(0)
  const [sending, setSending] = useState(false)
  const [serverErr, setServerErr] = useState({}) // a szerver által visszautasított mezők (trágár szöveg)

  // piszkozat mentése/törlése (pozíciónkénti kulcson) — csak szöveges mezők
  useEffect(() => {
    const has = form.nev || form.email || form.linkedin || form.gdpr || phone
    try {
      if (has) localStorage.setItem(draftKey(slug), JSON.stringify({ form, phone, t: Date.now() }))
      else localStorage.removeItem(draftKey(slug))
    } catch { /* pl. privát mód vagy tele a tár */ }
  }, [form, phone, slug])

  // Az űrlapoldal ne kerüljön a keresőkbe (a hirdetés oldala igen); a linkeket követheti.
  useEffect(() => {
    const el = document.createElement('meta')
    el.name = 'robots'; el.content = 'noindex, follow'; el.dataset.page = ''
    document.head.appendChild(el)
    return () => el.remove()
  }, [])

  // Nyelvváltáskor a Turnstile új nyelven renderel újra -> a korábbi token érvénytelen.
  useEffect(() => { setCaptcha('') }, [lang])

  if (!job) return <Navigate to={lp('careers')} replace />

  const errors = { ...serverErr, ...validate(form, phone, cv, cover, t) }
  const showErr = (k) => (touched[k] && errors[k]) || undefined
  const update = (k) => (e) => {
    setForm((f) => ({ ...f, [k]: e.target.value }))
    if (serverErr[k]) setServerErr((s) => { const n = { ...s }; delete n[k]; return n }) // átírta: a szerver újra ellenőrzi
  }
  const setField = (k, v) => setForm((f) => ({ ...f, [k]: v }))
  const markTouched = (k) => () => setTouched((t) => ({ ...t, [k]: true }))

  // fájl hozzáadása egy adott mezőhöz (max. 2 fájl / mező), méret-ellenőrzéssel
  const addTo = (setter, key) => (list) => {
    const incoming = Array.from(list)
    if (incoming.some((f) => f.size > MAX_FILE)) toast(t('forms.fileTooBig'))
    const ok = incoming.filter((f) => f.size <= MAX_FILE)
    setter((prev) => [...prev, ...ok].slice(0, 2))
    setTouched((t) => ({ ...t, [key]: true }))
  }
  const removeFrom = (setter) => (i) => setter((prev) => prev.filter((_, idx) => idx !== i))

  const resetForm = () => { setForm(EMPTY); setPhone(undefined); setCv([]); setCover([]); setTouched({}); setServerErr({}); setHp(''); setCaptcha(''); setCaptchaKey((k) => k + 1) }

  const onSubmit = async (e) => {
    e.preventDefault()
    if (sending) return
    if (hp) { resetForm(); toast(t('careers.apply.toasts.success')); return }
    const hasErr = Object.keys(errors).length > 0
    if (hasErr || !captcha) {
      setTouched((tt) => ({ ...tt, nev: true, email: true, tel: true, linkedin: true, cv: true, cover: true, gdpr: true, captcha: true }))
      toast(hasErr ? t('forms.fixErrors') : t('forms.captcha'))
      const first = document.querySelector('.field.error input, .field.error textarea, .field.error .PhoneInputInput, .field.error .dropzone, .check.error input')
      if (first) first.focus?.()
      return
    }
    // A szerver (public/api/apply.php) a Turnstile tokent a secret key-jel ellenőrzi,
    // és a pályázatot (önéletrajz + motivációs levél csatolva) levélben továbbítja.
    setSending(true)
    try {
      await submitForm(ENDPOINTS.apply, {
        allas: job.slug, // a szerver ez alapján az allasok.json-ból ellenőrzi és nevezi meg a pozíciót
        pozicio: `${job.title} (${job.slug})`,
        nev: form.nev, email: form.email, tel: phone || '', linkedin: form.linkedin,
        gdpr: form.gdpr ? '1' : '', lang, company_url: hp, captcha,
      }, { cv, cover })
      toast(t('careers.apply.toasts.success'))
      resetForm()
    } catch (err) {
      toast(submitErrorText(err.code, t))
      const fieldErr = serverFieldErrors(err, t)
      if (Object.keys(fieldErr).length) {
        setServerErr(fieldErr)
        setTouched((tt) => ({ ...tt, ...Object.fromEntries(Object.keys(fieldErr).map((k) => [k, true])) }))
      }
      // a Turnstile token egyszer használatos: új kell a következő próbálkozáshoz
      setCaptcha(''); setCaptchaKey((k) => k + 1)
    } finally {
      setSending(false)
    }
  }

  return (
    <>
      <PageHead
        placeholder={job.title}
        src={job.photo || photos.careersHero}
        trail={[{ label: t('careers.apply.trailLabel'), to: lp('careers') }, { label: job.title, to: lp('job', { slug: job.slug }) }, { label: t('careers.apply.trailApply') }]}
        tag={job.department}
        title={t('careers.apply.title')}
        lede={t('careers.apply.lede', { title: job.title })}
      />

      <section className="section" style={{ paddingTop: 24 }}>
        <div className="wrap">
          <div className="split" style={{ display: 'grid', gridTemplateColumns: '1.3fr 1fr', gap: 56, alignItems: 'start' }}>
            {/* űrlap */}
            <Reveal className="card" style={{ padding: 36 }}>
              {/* melyik pozícióra jelentkezik — jól láthatóan azonosítva */}
              <div className="apply-for">
                <span className="af-label">{t('careers.apply.forLabel')}</span>
                <div className="af-job">
                  <span className="af-title">{job.title}</span>
                  <span className="job-badge dept">{job.department}</span>
                </div>
              </div>

              <form onSubmit={onSubmit} noValidate>
                {/* a pozíció a beküldött adatban is (rejtett mező) */}
                <input type="hidden" name="pozicio" value={`${job.title} (${job.slug})`} readOnly />

                {/* honeypot: képernyőn kívüli botcsapda */}
                <div className="hp-field" aria-hidden="true">
                  <label htmlFor="company_url">{t('forms.honeypot')}</label>
                  <input id="company_url" name="company_url" type="text" tabIndex={-1} autoComplete="off" value={hp} onChange={(e) => setHp(e.target.value)} />
                </div>

                <div className="grid g-2" style={{ gap: 18 }}>
                  <Field id="nev" label={t('careers.apply.nameLabel')} error={showErr('nev')} filled={!!form.nev}>
                    <input id="nev" value={form.nev} onChange={update('nev')} onBlur={markTouched('nev')} placeholder={t('forms.namePlaceholder')} autoComplete="name" aria-invalid={!!showErr('nev')} />
                  </Field>
                  <Field id="email" label={t('careers.apply.emailLabel')} error={showErr('email')} filled={!!form.email}>
                    <input id="email" type="email" value={form.email} onChange={update('email')} onBlur={markTouched('email')} placeholder={t('careers.apply.emailPlaceholder')} autoComplete="email" aria-invalid={!!showErr('email')} />
                  </Field>
                </div>

                <div className="grid g-2" style={{ gap: 18 }}>
                  <Field id="tel" label={t('careers.apply.phoneLabel')} error={showErr('tel')} filled={!!phone} always>
                    <Suspense fallback={<div className="phone-skeleton" aria-hidden="true" />}>
                      <PhoneField value={phone} onChange={setPhone} onBlur={markTouched('tel')} numberInputProps={{ id: 'tel' }} placeholder={t('forms.phonePlaceholder')} />
                    </Suspense>
                  </Field>
                  <Field id="linkedin" label={t('careers.apply.linkedinLabel')} error={showErr('linkedin')} filled={!!form.linkedin}>
                    <input id="linkedin" value={form.linkedin} onChange={update('linkedin')} onBlur={markTouched('linkedin')} placeholder={t('careers.apply.linkedinPlaceholder')} autoComplete="url" inputMode="url" aria-invalid={!!showErr('linkedin')} />
                  </Field>
                </div>

                {/* csatolmányok: önéletrajz + motivációs levél — mindkettő fájlként, egymás mellett */}
                <div className="apply-files">
                  <FileDrop
                    label={<>{t('careers.apply.cvLabel')}<span className="opt">{t('careers.apply.fileOpt')}</span></>}
                    hint={t('careers.apply.fileHint')} accept=".pdf,.docx"
                    files={cv} onAdd={addTo(setCv, 'cv')} onRemove={removeFrom(setCv)} error={showErr('cv')}
                  />
                  <FileDrop
                    label={<>{t('careers.apply.coverLabel')}<span className="opt">{t('careers.apply.fileOpt')}</span></>}
                    hint={t('careers.apply.fileHint')} accept=".pdf,.docx"
                    files={cover} onAdd={addTo(setCover, 'cover')} onRemove={removeFrom(setCover)} error={showErr('cover')}
                  />
                </div>

                {/* GDPR */}
                <div className={`field group${showErr('gdpr') ? ' error' : ''}`} style={{ marginTop: 4, marginBottom: 20 }}>
                  <label className={`check${showErr('gdpr') ? ' error' : ''}`}>
                    <input type="checkbox" checked={form.gdpr} onChange={(e) => { setField('gdpr', e.target.checked); setTouched((t) => ({ ...t, gdpr: true })) }} />
                    <span className="box"><Check /></span>
                    <span>{t('careers.apply.gdpr1')}<a href={lp('privacy')} target="_blank" rel="noopener noreferrer">{t('forms.gdprLink')}</a>{t('careers.apply.gdpr2')}</span>
                  </label>
                  {showErr('gdpr') && <span className="err" role="alert"><Warn />{errors.gdpr}</span>}
                </div>

                {/* Cloudflare Turnstile CAPTCHA — ugyanaz a védelem, mint a kapcsolati űrlapon */}
                <div className={`field group${touched.captcha && !captcha ? ' error' : ''}`} style={{ marginBottom: 18 }}>
                  <Turnstile key={captchaKey} language={TS_LANG[lang] || 'auto'} onVerify={(tok) => { setCaptcha(tok); setTouched((s) => ({ ...s, captcha: true })) }} onExpire={() => setCaptcha('')} />
                  {touched.captcha && !captcha && <span className="err" role="alert"><Warn />{t('forms.captcha')}</span>}
                </div>

                <Button type="submit" arrow disabled={sending} aria-busy={sending} style={{ width: '100%', justifyContent: 'center' }}>{sending ? t('forms.sending') : t('careers.apply.submit')}</Button>
              </form>
            </Reveal>

            {/* oldalsáv — a pozíció adatai + vissza a teljes leíráshoz */}
            <Reveal delay={100}>
              <div className="card" style={{ position: 'sticky', top: 96 }}>
                <h3 style={{ fontFamily: 'var(--body)', fontSize: 12.5, letterSpacing: '.12em', textTransform: 'uppercase', color: 'var(--faint)', marginBottom: 14 }}>{t('careers.apply.sidebarHeading')}</h3>
                <p className="muted" style={{ fontSize: 14.5, marginBottom: 20 }}>{job.summary}</p>
                <div style={{ display: 'flex', flexDirection: 'column', gap: 14 }}>
                  {job.facts.map((f) => (
                    <div key={f.label}>
                      <div className="muted" style={{ fontSize: 13 }}>{f.label}</div>
                      <div style={{ fontWeight: 600 }}>{f.value}</div>
                    </div>
                  ))}
                </div>
                <hr className="divider" style={{ margin: '22px 0' }} />
                <Link to={lp('job', { slug: job.slug })} className="btn btn-ghost" style={{ width: '100%', justifyContent: 'center' }}>
                  <Arrow style={{ transform: 'rotate(180deg)' }} />{t('careers.apply.backBtn')}
                </Link>
              </div>
            </Reveal>
          </div>
        </div>
      </section>
    </>
  )
}
