// Űrlap beküldése a PHP-végpontra (multipart/form-data). Siker esetén resolve-ol,
// hibánál `{ code }` mezős Error-t dob (a szerver `error` kódja, vagy 'network').
// A végpontok a cPanel-en a public_html/api alatt élnek (public/api/*.php).
export const ENDPOINTS = { contact: '/api/contact.php', apply: '/api/apply.php' }

const TIMEOUT_MS = 60_000 // nagy mellékletnél lassú hálózaton is kitart

export async function submitForm(endpoint, fields, files = {}) {
  const fd = new FormData()
  for (const [k, v] of Object.entries(fields)) fd.append(k, v ?? '')
  for (const [k, list] of Object.entries(files)) list.forEach((f) => fd.append(`${k}[]`, f))

  const ctrl = new AbortController()
  const timer = setTimeout(() => ctrl.abort(), TIMEOUT_MS)
  try {
    const res = await fetch(endpoint, { method: 'POST', body: fd, signal: ctrl.signal, credentials: 'same-origin' })
    const data = await res.json().catch(() => null)
    if (res.ok && data?.ok) return
    throw Object.assign(new Error('submit'), {
      code: data?.error || (res.status === 429 ? 'rate' : 'server'),
      fields: Array.isArray(data?.fields) ? data.fields : [], // pl. trágár szöveg: a hibás mezők
    })
  } catch (e) {
    throw e.code ? e : Object.assign(new Error('network'), { code: 'network' })
  } finally {
    clearTimeout(timer)
  }
}

// A szerver hibakódja -> felhasználói üzenet (a szótár forms.* kulcsai).
export function submitErrorText(code, t) {
  switch (code) {
    case 'rate': return t('forms.rateLimited')
    case 'profanity': return t('forms.profanity')
    case 'captcha': return t('forms.captchaFailed')
    case 'file_size':
    case 'too_large': return t('forms.fileTooBig')
    case 'file_type':
    case 'file': return t('forms.fileType')
    default: return t('forms.sendError')
  }
}

// A szerver által visszautasított mezők (pl. trágár szöveg) -> { mező: üzenet }, a mezők alá.
export function serverFieldErrors(err, t) {
  if (err?.code !== 'profanity') return {}
  return Object.fromEntries((err.fields || []).map((k) => [k, t('forms.profanityField')]))
}
