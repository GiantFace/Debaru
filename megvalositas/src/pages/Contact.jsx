import { lazy, Suspense, useEffect, useRef, useState } from 'react'
import { isValidPhoneNumber } from 'react-phone-number-input/min'
import { PageHead } from '../components/sections/PageHead.jsx'
import { SiteGuide } from '../components/sections/SiteGuide.jsx'
import { Reveal } from '../components/ui/Reveal.jsx'
import { Button } from '../components/ui/Button.jsx'
import { Field } from '../components/ui/Field.jsx'
import { Select } from '../components/ui/Select.jsx'
import { Turnstile } from '../components/ui/Turnstile.jsx'
import { Check, Close, Upload, Warn, infoIcons } from '../components/ui/Icons.jsx'
import { useToast } from '../hooks/useToast.jsx'
import { useDocumentTitle } from '../hooks/useDocumentTitle.js'
import { useT, useLang, useLocalePath } from '../i18n/index.jsx'
import { useContent } from '../i18n/content.js'
import { mapEmbed, mapLink, GATE } from '../data/contact.js'
import { ExternalConsent } from '../components/ui/ExternalConsent.jsx'
import { useMediaConsent } from '../lib/consent.js'
import { photos } from '../data/photos.js'
import { NavLinks } from '../components/ui/NavLinks.jsx'
import { submitForm, submitErrorText, serverFieldErrors, ENDPOINTS } from '../lib/submitForm.js'

// A telefon-mező lazy chunkban (a nehéz lib + zászlók külön töltődnek)
const PhoneField = lazy(() => import('../components/ui/PhoneField.jsx'))

const MSG_MAX = 5000
const OTHER_MAX = 100 // "Egyéb" pontosító mező max. hossza
const MAX_FILE = 10 * 1024 * 1024 // 10 MB / fájl
const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/
const fmtSize = (b) => (b < 1024 * 1024 ? `${Math.round(b / 1024)} KB` : `${(b / 1024 / 1024).toFixed(1)} MB`)

// Teljes frontend validáció — a hibaüzenetek a szótárból (forms.* / contact.errors.*).
function validate(f, phone, t) {
  const e = {}
  if (!f.nev.trim()) e.nev = t('forms.nameReq')
  else if (f.nev.trim().length < 2) e.nev = t('forms.nameShort')

  if (!f.email.trim()) e.email = t('forms.emailReq')
  else if (!EMAIL_RE.test(f.email.trim())) e.email = t('forms.emailInvalid')

  if (phone && !isValidPhoneNumber(phone)) e.tel = t('forms.phoneInvalid')

  if (!f.uzenet.trim()) e.uzenet = t('contact.errors.messageReq')
  else if (f.uzenet.length > MSG_MAX) e.uzenet = t('contact.errors.messageMax', { n: MSG_MAX })

  if (!f.gdpr) e.gdpr = t('forms.gdprReq')
  return e
}

// A "terület"/"határidő" választást INDEXKÉNT tároljuk (nem a lefordított feliratként),
// hogy nyelvváltáskor a kijelzett szöveg mindig az aktuális szótárból jöjjön.
const EMPTY = { nev: '', ceg: '', email: '', teruletIdx: '', teruletEgyeb: '', hataridoIdx: '', uzenet: '', gdpr: false }
const TS_LANG = { HU: 'hu', EN: 'en', DE: 'de' } // oldal-nyelv -> Turnstile nyelvkód
// oldal-nyelv -> telefon alap-ország (hívókód): HU +36, EN 🇬🇧 +44, DE +49.
// Az EN a brit zászlóhoz igazodik (a nyelvválasztóban is Union Jack).
const LANG_COUNTRY = { HU: 'HU', EN: 'GB', DE: 'DE' }

// Piszkozat gyorsítótár: gépelés közben ment, frissítés után visszatölt, küldés után törlődik.
// (Fájlokat nem tárolunk — a File objektum nem szerializálható.)
const DRAFT_KEY = 'debaru-contact-draft'
// A piszkozat személyes adat: 7 nap után nem töltjük vissza, hanem töröljük.
const DRAFT_TTL = 7 * 24 * 3600 * 1000
const loadDraft = () => {
  try {
    const d = JSON.parse(localStorage.getItem(DRAFT_KEY))
    if (d && typeof d.t === 'number' && Date.now() - d.t < DRAFT_TTL) return d
    localStorage.removeItem(DRAFT_KEY)
  } catch { /* hibás / nincs */ }
  return null
}

export default function Contact() {
  const t = useT()
  const [mapOk] = useMediaConsent() // a Google Térkép csak hozzájárulás után töltődik be
  const lp = useLocalePath()
  const { lang } = useLang()
  const { contact } = useContent()
  const { head, areas, timelines, cards } = contact
  const OTHER_IDX = areas.length - 1 // az "Egyéb" opció a lista utolsó eleme
  useDocumentTitle(head.crumb, head.lede)
  const toast = useToast()
  const [form, setForm] = useState(() => { const d = loadDraft(); return d?.form ? { ...EMPTY, ...d.form } : EMPTY })
  const [phone, setPhone] = useState(() => loadDraft()?.phone)
  const [touched, setTouched] = useState({})
  const [files, setFiles] = useState([])
  const [drag, setDrag] = useState(false)
  const [hp, setHp] = useState('') // honeypot — botcsapda
  const [captcha, setCaptcha] = useState('') // Turnstile token
  const [captchaKey, setCaptchaKey] = useState(0) // remount = widget újratöltés
  const [sending, setSending] = useState(false)
  const [serverErr, setServerErr] = useState({}) // a szerver által visszautasított mezők (trágár szöveg)
  const fileRef = useRef(null)

  // piszkozat mentése/törlése a beírt adatok alapján (küldéskor a form üresre áll -> törlődik)
  useEffect(() => {
    const has = form.nev || form.ceg || form.email || form.teruletIdx !== '' || form.teruletEgyeb || form.hataridoIdx !== '' || form.uzenet || form.gdpr || phone
    try {
      if (has) localStorage.setItem(DRAFT_KEY, JSON.stringify({ form, phone, t: Date.now() }))
      else localStorage.removeItem(DRAFT_KEY)
    } catch { /* pl. privát mód vagy tele a tár */ }
  }, [form, phone])

  // Nyelvváltáskor a Turnstile új nyelven renderel újra -> a korábbi token érvénytelen.
  useEffect(() => { setCaptcha('') }, [lang])

  const errors = { ...serverErr, ...validate(form, phone, t) }
  const showErr = (k) => (touched[k] && errors[k]) || undefined

  const update = (k) => (e) => {
    setForm((f) => ({ ...f, [k]: e.target.value }))
    if (serverErr[k]) setServerErr((s) => { const n = { ...s }; delete n[k]; return n }) // átírta: a szerver újra ellenőrzi
  }
  const setField = (k, v) => setForm((f) => ({ ...f, [k]: v }))
  const markTouched = (k) => () => setTouched((t) => ({ ...t, [k]: true }))

  const addFiles = (list) => {
    const incoming = Array.from(list)
    if (incoming.some((f) => f.size > MAX_FILE)) toast(t('forms.fileTooBig'))
    const ok = incoming.filter((f) => f.size <= MAX_FILE)
    setFiles((prev) => [...prev, ...ok].slice(0, 6))
  }
  const onDrop = (e) => { e.preventDefault(); setDrag(false); if (e.dataTransfer.files?.length) addFiles(e.dataTransfer.files) }

  // terület váltása: a feliratot indexre képezzük; ha nem "Egyéb", a pontosítót ürítjük
  const setTerulet = (label) => setForm((f) => {
    const idx = label === '' ? '' : areas.indexOf(label)
    return { ...f, teruletIdx: idx, teruletEgyeb: idx === OTHER_IDX ? f.teruletEgyeb : '' }
  })

  const resetForm = () => { setForm(EMPTY); setPhone(undefined); setFiles([]); setTouched({}); setServerErr({}); setHp(''); setCaptcha(''); setCaptchaKey((k) => k + 1) }

  const onSubmit = async (e) => {
    e.preventDefault()
    if (sending) return
    // honeypot: ha kitöltötték, bot — csendben elvetjük (nem áruljuk el a csapdát)
    if (hp) { resetForm(); toast(t('contact.toasts.success')); return }
    const hasErr = Object.keys(errors).length > 0
    if (hasErr || !captcha) {
      setTouched((tt) => ({ ...tt, nev: true, email: true, tel: true, uzenet: true, gdpr: true, captcha: true }))
      toast(hasErr ? t('forms.fixErrors') : t('forms.captcha'))
      const first = document.querySelector('.field.error input, .field.error textarea, .field.error .PhoneInputInput, .check.error input')
      if (first) first.focus()
      return
    }
    // A szerver (public/api/contact.php) a Turnstile tokent a secret key-jel ellenőrzi,
    // és a levelet az info@debaru.hu címre küldi hitelesített SMTP-n.
    setSending(true)
    try {
      await submitForm(ENDPOINTS.contact, {
        nev: form.nev, ceg: form.ceg, email: form.email, tel: phone || '',
        terulet: form.teruletIdx === '' ? '' : areas[form.teruletIdx],
        teruletEgyeb: form.teruletEgyeb,
        hatarido: form.hataridoIdx === '' ? '' : timelines[form.hataridoIdx],
        uzenet: form.uzenet, gdpr: form.gdpr ? '1' : '', lang,
        company_url: hp, captcha,
      }, { files })
      toast(t('contact.toasts.success'))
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

  const msgLen = form.uzenet.length
  const msgWarn = msgLen > MSG_MAX - 200

  return (
    <>
      <PageHead placeholder={head.placeholder} src={photos.contactHero} trail={[{ label: head.crumb }]} title={head.title} lede={head.lede} />

      <section className="section" style={{ paddingTop: 24 }} id="urlap">
        <div className="wrap">
          <h2 className="sr-only">{t('contact.srHeading')}</h2>
          <div className="split" style={{ display: 'grid', gridTemplateColumns: '1.3fr 1fr', gap: 56, alignItems: 'start' }}>
            {/* űrlap */}
            <Reveal className="card" style={{ padding: 36 }}>
              <form onSubmit={onSubmit} noValidate>
                {/* honeypot: képernyőn kívüli botcsapda — ember nem látja, nem tölti ki */}
                <div className="hp-field" aria-hidden="true">
                  <label htmlFor="company_url">{t('forms.honeypot')}</label>
                  <input id="company_url" name="company_url" type="text" tabIndex={-1} autoComplete="off" value={hp} onChange={(e) => setHp(e.target.value)} />
                </div>

                <div className="grid g-2" style={{ gap: 18 }}>
                  <Field id="nev" label={t('forms.nameLabel')} error={showErr('nev')} filled={!!form.nev}>
                    <input id="nev" value={form.nev} onChange={update('nev')} onBlur={markTouched('nev')} placeholder={t('forms.namePlaceholder')} autoComplete="name" aria-invalid={!!showErr('nev')} />
                  </Field>
                  <Field id="ceg" label={t('contact.cegLabel')} error={showErr('ceg')} filled={!!form.ceg}>
                    <input id="ceg" value={form.ceg} onChange={update('ceg')} placeholder={t('contact.cegPlaceholder')} autoComplete="organization" aria-invalid={!!showErr('ceg')} />
                  </Field>
                </div>

                <div className="grid g-2" style={{ gap: 18 }}>
                  <Field id="email" label={t('forms.emailLabel')} error={showErr('email')} filled={!!form.email}>
                    <input id="email" type="email" value={form.email} onChange={update('email')} onBlur={markTouched('email')} placeholder={t('contact.emailPlaceholder')} autoComplete="email" aria-invalid={!!showErr('email')} />
                  </Field>
                  {/* telefon: a zászló a beírt szám országkódjából jön (nem választható) */}
                  <Field id="tel" label={t('forms.phoneLabel')} error={showErr('tel')} filled={!!phone} always>
                    <Suspense fallback={<div className="phone-skeleton" aria-hidden="true" />}>
                      <PhoneField key={lang} defaultCountry={LANG_COUNTRY[lang] || 'HU'} value={phone} onChange={setPhone} onBlur={markTouched('tel')} numberInputProps={{ id: 'tel' }} placeholder={t('forms.phonePlaceholder')} />
                    </Suspense>
                  </Field>
                </div>

                <div className="grid g-2" style={{ gap: 18 }}>
                  <Select label={t('contact.areaLabel')} optional options={areas} value={form.teruletIdx === '' ? '' : areas[form.teruletIdx]} placeholder={t('contact.areaPlaceholder')} onChange={setTerulet} />
                  <Select label={t('contact.timelineLabel')} optional options={timelines} value={form.hataridoIdx === '' ? '' : timelines[form.hataridoIdx]} placeholder={t('contact.timelinePlaceholder')} onChange={(label) => setField('hataridoIdx', label === '' ? '' : timelines.indexOf(label))} />
                </div>

                {/* "Egyéb" választásakor opcionális, rövid pontosító mező */}
                {form.teruletIdx === OTHER_IDX && (
                  <Field
                    id="teruletEgyeb" label={t('contact.otherLabel')} error={showErr('teruletEgyeb')} filled={!!form.teruletEgyeb}
                    footer={<span className={`char-count${form.teruletEgyeb.length > OTHER_MAX - 20 ? ' warn' : ''}`}>{form.teruletEgyeb.length} / {OTHER_MAX}</span>}
                  >
                    <input id="teruletEgyeb" value={form.teruletEgyeb} onChange={update('teruletEgyeb')} maxLength={OTHER_MAX} placeholder={t('contact.otherPlaceholder')} aria-invalid={!!showErr('teruletEgyeb')} />
                  </Field>
                )}

                <Field
                  id="uzenet" label={t('contact.messageLabel')} error={showErr('uzenet')} filled={!!form.uzenet}
                  footer={<span className={`char-count${msgWarn ? ' warn' : ''}`}>{msgLen} / {MSG_MAX}</span>}
                >
                  <textarea id="uzenet" value={form.uzenet} onChange={update('uzenet')} onBlur={markTouched('uzenet')} maxLength={MSG_MAX} placeholder={t('contact.messagePlaceholder')} aria-invalid={!!showErr('uzenet')} />
                </Field>

                {/* fájlcsatolás */}
                <div className="field group">
                  <span className="grp-label">{t('contact.attachLabel')}<span className="opt">{t('contact.attachOpt')}</span></span>
                  <div
                    className={`dropzone${drag ? ' drag' : ''}`} onClick={() => fileRef.current?.click()}
                    onDragOver={(e) => { e.preventDefault(); setDrag(true) }} onDragLeave={(e) => { e.preventDefault(); setDrag(false) }} onDrop={onDrop}
                  >
                    <Upload className="dz-ico" />
                    <div><strong>{t('contact.dropzoneStrong')}</strong>{t('contact.dropzoneRest')}</div>
                    <div className="dz-hint">{t('contact.dropzoneHint')}</div>
                    <input ref={fileRef} type="file" hidden multiple accept=".pdf,.png,.jpg,.jpeg,.dwg,.zip" onChange={(e) => { addFiles(e.target.files); e.target.value = '' }} />
                  </div>
                  {files.length > 0 && (
                    <div className="file-list">
                      {files.map((f, i) => (
                        <div className="file-item" key={`${f.name}-${i}`}>
                          <span className="fi-name">{f.name}</span>
                          <span className="fi-size">{fmtSize(f.size)}</span>
                          <button type="button" className="fi-x" aria-label={t('forms.remove')} onClick={() => setFiles(files.filter((_, idx) => idx !== i))}><Close /></button>
                        </div>
                      ))}
                    </div>
                  )}
                </div>

                {/* GDPR */}
                <div className={`field group${showErr('gdpr') ? ' error' : ''}`} style={{ marginBottom: 20 }}>
                  <label className={`check${showErr('gdpr') ? ' error' : ''}`}>
                    <input type="checkbox" checked={form.gdpr} onChange={(e) => { setField('gdpr', e.target.checked); setTouched((t) => ({ ...t, gdpr: true })) }} />
                    <span className="box"><Check /></span>
                    <span>{t('contact.gdpr1')}<a href={lp('privacy')} target="_blank" rel="noopener noreferrer">{t('forms.gdprLink')}</a>{t('contact.gdpr2')}</span>
                  </label>
                  {showErr('gdpr') && <span className="err" role="alert"><Warn />{errors.gdpr}</span>}
                </div>

                {/* Cloudflare Turnstile CAPTCHA — a beküldés csak sikeres ellenőrzés után enged */}
                <div className={`field group${touched.captcha && !captcha ? ' error' : ''}`} style={{ marginBottom: 18 }}>
                  <Turnstile key={captchaKey} language={TS_LANG[lang] || 'auto'} onVerify={(tok) => { setCaptcha(tok); setTouched((s) => ({ ...s, captcha: true })) }} onExpire={() => setCaptcha('')} />
                  {touched.captcha && !captcha && <span className="err" role="alert"><Warn />{t('forms.captcha')}</span>}
                </div>

                <Button type="submit" arrow disabled={sending} aria-busy={sending} style={{ width: '100%', justifyContent: 'center' }}>{sending ? t('forms.sending') : t('contact.submit')}</Button>
              </form>
            </Reveal>

            {/* elérhetőségek + bizalmi blokk — az űrlap jóval magasabb, ezért az
                oszlop tapad: görgetéskor együtt mozog a nézettel (lefelé és felfelé is) */}
            <Reveal delay={100} className="sticky-col">
              {cards.map((c) => {
                const Icon = infoIcons[c.icon]
                const inner = (
                  <>
                    <div className="ico"><Icon /></div>
                    <div className="ic-body">
                      <h3>{c.title}</h3>
                      <p className="muted">
                        {c.links
                          ? c.links.map((l, j) => <span key={l.href}>{j > 0 && <br />}<a href={l.href}>{l.label}</a></span>)
                          : c.lines.map((line, j) => <span key={j}>{j > 0 && <br />}{line}</span>)}
                      </p>
                      {/* a navigáció a behajtóhoz visz, nem a postai címre */}
                      {c.nav && (
                        <div className="ic-nav">
                          <p className="ic-nav-t">
                            <b>{t('contact.cards.gateLabel')}</b>
                            {t('contact.cards.gateNote')}
                          </p>
                          <NavLinks lat={GATE.lat} lon={GATE.lon} />
                        </div>
                      )}
                    </div>
                  </>
                )
                // href esetén az egész kártya kattintható (pl. telephely -> Google Maps útvonal)
                return c.href ? (
                  <a className="card info-card is-link" key={c.title} href={c.href} target="_blank" rel="noopener noreferrer"
                    style={{ marginBottom: 16 }} aria-label={`${c.title}: ${c.lines?.join(' ')}`}>
                    {inner}
                  </a>
                ) : (
                  <div className="card info-card" key={c.title} style={{ marginBottom: 16 }}>
                    {inner}
                  </div>
                )
              })}
            </Reveal>
          </div>
        </div>
      </section>

      {/* telephelyi útmutató — interaktív SVG: sorompótól a bejárati ajtóig.
          Előbb a bejutás, utána a tágabb környéket mutató Google Maps. */}
      <SiteGuide />

      {/* térkép — beágyazott Google Maps + brand-jelvény a jobb felső sarokban */}
      <section className="section" style={{ paddingTop: 0 }}>
        <div className="wrap">
          <Reveal className="media" style={{ height: 420 }}>
            {mapOk ? (
              <iframe
                title={t('contact.mapTitle')}
                src={mapEmbed(lang)} width="100%" height="100%" style={{ border: 0, display: 'block' }}
                loading="lazy" referrerPolicy="strict-origin-when-cross-origin" allowFullScreen
              />
            ) : (
              <ExternalConsent kind="map" external={mapLink(lang)} />
            )}
            <div className="map-badge"><img src="/assets/debaru-logo-h104.webp" alt="Debaru" width="413" height="104" /></div>
          </Reveal>
        </div>
      </section>
    </>
  )
}
