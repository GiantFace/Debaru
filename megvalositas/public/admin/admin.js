// Debaru admin: listaszerkesztő és valós idejű előnézet az állás szerkesztő oldalán.
// Csak textContent-et ír (soha nem innerHTML-t), hálózatot nem használ (CSP: connect-src 'none').

// Jelszó megjelenítése / elrejtése (minden oldalon; a gomb JS nélkül rejtve marad)
document.querySelectorAll('[data-pw]').forEach((btn) => {
  const input = btn.previousElementSibling
  if (!input) return
  btn.hidden = false
  btn.addEventListener('click', () => {
    const show = input.type === 'password'
    input.type = show ? 'text' : 'password'
    const label = show ? 'Jelszó elrejtése' : 'Jelszó megjelenítése'
    btn.setAttribute('aria-pressed', String(show))
    btn.setAttribute('aria-label', label)
    btn.title = label
    input.focus()
  })
})

// Tartalékkódok másolása egyben (soronként egy kód)
document.querySelectorAll('[data-copy-codes]').forEach((btn) => {
  const box = btn.closest('.rc')
  const label = btn.querySelector('span')
  if (!box || !navigator.clipboard) return
  btn.hidden = false
  btn.addEventListener('click', () => {
    const text = [...box.querySelectorAll('.code-v')].map((el) => el.textContent.trim()).join('\n')
    navigator.clipboard.writeText(text).then(() => {
      label.textContent = 'Másolva'
      setTimeout(() => { label.textContent = 'Másolás' }, 2000)
    })
  })
})

// Napló szűrők: lenyíló és dátum mező változására azonnal szűr (szövegnél Enter vagy a Szűrés gomb)
const auditForm = document.getElementById('af')
if (auditForm) {
  document.querySelectorAll('select[form="af"], input[type="date"][form="af"]').forEach((el) => {
    el.addEventListener('change', () => auditForm.requestSubmit())
  })
  // üres mezők ne kerüljenek a címbe
  auditForm.addEventListener('formdata', (ev) => {
    for (const [k, v] of [...ev.formData.entries()]) if (v === '') ev.formData.delete(k)
  })
}

// Értesítés (toast): bezárás gombbal; a siker 4,5 mp + kiúszás után kikerül az oldalról
document.querySelectorAll('.toast').forEach((t) => {
  const x = t.querySelector('[data-toast-close]')
  if (x) {
    x.hidden = false
    x.addEventListener('click', () => t.classList.add('gone'))
  }
  t.addEventListener('animationend', (ev) => { if (ev.animationName === 'toast-out') t.classList.add('gone') })
})

// Kategóriák: a sor Mentés gombja csak akkor aktív, ha a sorban tényleg változott valami
// (JS nélkül mindig aktív marad). Inaktív alapgombnál az Enter nem küld semmit.
document.querySelectorAll('form.dept-row [data-row-save]').forEach((btn) => {
  const row = btn.form
  const fields = [...row.querySelectorAll('input[type="text"], input:not([type])')]
  const orig = fields.map((f) => f.value)
  const sync = () => {
    const dirty = fields.some((f, i) => f.value.trim() !== orig[i].trim())
    btn.disabled = !dirty
    row.classList.toggle('dirty', dirty)
    btn.title = dirty ? 'Mentés' : 'Nincs mentetlen módosítás'
  }
  fields.forEach((f) => f.addEventListener('input', sync))
  sync()
})

// Megerősítés visszafordíthatatlan műveletek előtt (törlés, letiltás, új meghívó): felugró ablak.
// OK után a kérés confirm=1-gyel megy el; a szerver enélkül nem hajtja végre (JS nélkül
// megerősítő oldalt ad). Alapból a Mégse gomb kap fókuszt, az Esc is mégse.
const confirmBtns = document.querySelectorAll('[data-confirm]')
if (confirmBtns.length && typeof HTMLDialogElement === 'function') {
  const dlg = document.createElement('dialog')
  dlg.className = 'confirm'
  const h = document.createElement('h2')
  const p = document.createElement('p')
  const acts = document.createElement('div')
  acts.className = 'actions'
  const no = document.createElement('button')
  no.type = 'button'; no.className = 'ghost'; no.textContent = 'Mégse'
  const yes = document.createElement('button')
  yes.type = 'button'; yes.className = 'danger'
  acts.append(no, yes)
  dlg.append(h, p, acts)
  document.body.append(dlg)
  let pending = null
  no.addEventListener('click', () => dlg.close())
  dlg.addEventListener('close', () => { pending = null })
  dlg.addEventListener('click', (ev) => { if (ev.target === dlg) dlg.close() }) // kattintás a háttérre
  yes.addEventListener('click', () => {
    const btn = pending
    dlg.close()
    if (!btn || !btn.form) return
    let c = btn.form.querySelector('input[name="confirm"]')
    if (!c) {
      c = document.createElement('input')
      c.type = 'hidden'; c.name = 'confirm'
      btn.form.append(c)
    }
    c.value = '1'
    btn.form.requestSubmit(btn)
  })
  confirmBtns.forEach((btn) => {
    btn.addEventListener('click', (ev) => {
      const c = btn.form && btn.form.querySelector('input[name="confirm"]')
      if (c && c.value === '1') return // már megerősítve
      ev.preventDefault()
      pending = btn
      h.textContent = btn.dataset.confirm
      p.textContent = btn.dataset.confirmText || ''
      yes.textContent = btn.dataset.confirmOk || 'Rendben'
      dlg.showModal()
      no.focus()
    })
  })
}

;(() => {
  'use strict'
  const form = document.getElementById('jobform')
  const pv = document.getElementById('preview')
  if (!form) return

  // ugyanaz a tisztítás, mint mentéskor a szerveren (job_clean)
  const clean = (s) => String(s || '')
    .replace(/[\u0000-\u001f\u007f\u2028\u2029]/g, ' ')
    .replace(/\s+/g, ' ')
    .trim()
    .replace(/\s*—\s*/g, ' - ')

  // ---------- Listaszerkesztő ----------
  const fieldOf = (li) => li && li.querySelector('input, textarea')

  function refreshList(lst) {
    const items = lst.querySelectorAll('.lst-item')
    const max = Number(lst.dataset.max) || 99
    const add = lst.querySelector('.add')
    if (add) add.hidden = items.length >= max
    items.forEach((li, i) => {
      li.querySelector('[data-act="up"]').disabled = i === 0
      li.querySelector('[data-act="down"]').disabled = i === items.length - 1
    })
  }

  function addItem(lst, after) {
    const ol = lst.querySelector('.lst-items')
    const max = Number(lst.dataset.max) || 99
    if (ol.children.length >= max) return
    const li = ol.querySelector('.lst-item').cloneNode(true)
    fieldOf(li).value = ''
    if (fieldOf(li).tagName === 'TEXTAREA') fieldOf(li).style.height = ''
    if (after) after.after(li); else ol.append(li)
    refreshList(lst)
    fieldOf(li).focus()
  }

  function removeItem(li) {
    const lst = li.closest('.lst')
    const ol = li.parentNode
    if (ol.children.length === 1) { fieldOf(li).value = ''; fieldOf(li).focus(); return }
    const next = li.previousElementSibling || li.nextElementSibling
    li.remove()
    refreshList(lst)
    const f = fieldOf(next)
    if (f) { f.focus(); f.setSelectionRange(f.value.length, f.value.length) }
  }

  form.addEventListener('click', (e) => {
    const b = e.target.closest('[data-act]')
    if (!b || !form.contains(b)) return
    const lst = b.closest('.lst')
    const li = b.closest('.lst-item')
    const act = b.dataset.act
    if (act === 'add') addItem(lst, null)
    else if (act === 'del') removeItem(li)
    else if (act === 'up' && li.previousElementSibling) { li.after(li.previousElementSibling); refreshList(lst); b.focus() }
    else if (act === 'down' && li.nextElementSibling) { li.before(li.nextElementSibling); refreshList(lst); b.focus() }
    update()
  })

  // Enter: új elem az aktuális után; Backspace üres elemen: törlés
  form.addEventListener('keydown', (e) => {
    const f = e.target
    const li = f.closest && f.closest('.lst-item')
    if (!li || !(f.matches('input, textarea'))) return
    const enter = e.key === 'Enter' || e.code === 'Enter' || e.code === 'NumpadEnter' || e.keyCode === 13
    if (enter && !e.shiftKey && !e.isComposing) {
      e.preventDefault()
      addItem(li.closest('.lst'), li)
      update()
    } else if (e.key === 'Backspace' && f.value === '' && li.parentNode.children.length > 1) {
      e.preventDefault()
      removeItem(li)
      update()
    }
  })

  // Beillesztés több sorral: minden sor külön elem lesz
  form.addEventListener('paste', (e) => {
    const f = e.target
    const li = f.closest && f.closest('.lst-item')
    if (!li) return
    const text = (e.clipboardData || window.clipboardData).getData('text')
    const lines = text.split(/\r?\n/).map((s) => s.replace(/^\s*[-•*–]\s+/, '').trim()).filter(Boolean)
    if (lines.length < 2) return
    e.preventDefault()
    const lst = li.closest('.lst')
    f.value = (f.value ? f.value + ' ' : '') + lines[0]
    let at = li
    for (const line of lines.slice(1)) {
      const ol = lst.querySelector('.lst-items')
      if (ol.children.length >= (Number(lst.dataset.max) || 99)) break
      const n = at.cloneNode(true)
      fieldOf(n).value = line
      at.after(n)
      at = n
    }
    refreshList(lst)
    fieldOf(at).focus()
    update()
  })

  // bekezdésmezők magassága a tartalomhoz igazodik (szélességük rögzített)
  const fit = (ta) => { ta.style.height = 'auto'; ta.style.height = ta.scrollHeight + 2 + 'px' }
  form.addEventListener('input', (e) => { if (e.target.matches('.lst textarea')) fit(e.target) })
  document.querySelectorAll('.lst textarea').forEach(fit)
  document.querySelectorAll('details.lang').forEach((d) => d.addEventListener('toggle', () => d.querySelectorAll('.lst textarea').forEach(fit)))

  document.querySelectorAll('.lst').forEach(refreshList)

  // ---------- Webcím (slug) ----------
  // Az állás nevéből automatikusan készül, amíg kézzel át nem írják (új állásnál, vagy ha üres).
  // Gépelés közben is tisztít: ékezet nélkül, kisbetű, szám, kötőjel; a szerver pontosan ugyanígy
  // (jobs.php job_slugify). A foglalt webcímet azonnal jelzi; a megjelent állásé zárolt.
  const SLUG_MAP = { á: 'a', à: 'a', â: 'a', ä: 'a', ã: 'a', å: 'a', ā: 'a', ą: 'a', ă: 'a', é: 'e', è: 'e', ê: 'e', ë: 'e', ē: 'e', ě: 'e', ę: 'e',
    í: 'i', ì: 'i', î: 'i', ï: 'i', ī: 'i', ó: 'o', ò: 'o', ô: 'o', ö: 'o', ő: 'o', õ: 'o', ø: 'o', ō: 'o', ú: 'u', ù: 'u', û: 'u', ü: 'u', ű: 'u', ů: 'u', ū: 'u',
    ý: 'y', ÿ: 'y', ç: 'c', č: 'c', ć: 'c', š: 's', ś: 's', ș: 's', ş: 's', ž: 'z', ź: 'z', ż: 'z', ň: 'n', ń: 'n', ñ: 'n', ř: 'r', ť: 't', ț: 't', ţ: 't',
    ď: 'd', đ: 'd', ľ: 'l', ĺ: 'l', ł: 'l', ß: 'ss', æ: 'ae', œ: 'oe' }
  const slugChars = (s, lang) => {
    s = s.toLowerCase()
    if (lang === 'de') s = s.replace(/[äöüß]/g, (c) => ({ ä: 'ae', ö: 'oe', ü: 'ue', ß: 'ss' })[c])
    return s.replace(/[^\x00-\x7f]/g, (c) => SLUG_MAP[c] ?? c).replace(/[^a-z0-9]+/g, '-')
  }
  const slugify = (s, lang) => {
    let r = slugChars(s, lang).replace(/^-+|-+$/g, '')
    if (r.length > 90) {
      r = r.slice(0, 90)
      const cut = r.lastIndexOf('-')
      r = (cut > 40 ? r.slice(0, cut) : r).replace(/-+$/, '')
    }
    return r
  }
  let taken = {}
  try { taken = JSON.parse((document.getElementById('slug-taken') || {}).textContent || '{}') } catch { taken = {} }
  document.querySelectorAll('.slug[data-slug]').forEach((box) => {
    const lang = box.dataset.slug
    const input = box.querySelector('input')
    const msg = box.querySelector('[data-slug-msg]')
    const title = form.elements.namedItem(`${lang}[cim]`)
    const unlock = box.querySelector('[data-slug-edit]')
    // automatikus, ha üres, vagy pontosan a mostani névből készült (és nem zárolt)
    let auto = !box.hasAttribute('data-locked') && (input.value === '' || input.value === slugify(title ? title.value : '', lang))
    const check = () => {
      const v = input.value.replace(/-+$/, '')
      const who = v && taken[lang] && Object.prototype.hasOwnProperty.call(taken[lang], v) ? taken[lang][v] : null
      let text = msg.dataset.hint
      let cls = ''
      if (who !== null) {
        let n = 2
        while (Object.prototype.hasOwnProperty.call(taken[lang], `${v}-${n}`)) n++
        text = `Ez a webcím már foglalt${who ? ` (${who})` : ''}. Válassz másikat, pl. ${v}-${n}`
        cls = 'bad'
      } else if (!v && title && title.value.trim()) {
        text = 'A webcím nem lehet üres: írj be legalább egy betűt vagy számot.'
        cls = 'bad'
      } else if (!input.readOnly && box.hasAttribute('data-locked')) {
        text = 'Figyelem: mentés után a régi link (megosztások, keresőtalálatok) nem fog működni.'
        cls = 'warn'
      }
      msg.textContent = text
      msg.className = 'slug-msg' + (cls ? ' ' + cls : '')
      box.classList.toggle('bad', cls === 'bad')
    }
    if (title) {
      title.addEventListener('input', () => {
        if (!auto || input.readOnly) return
        input.value = slugify(title.value, lang)
        check()
      })
    }
    input.addEventListener('input', () => {
      // gépelés közben tisztít, de a végén álló kötőjelet hagyja (a következő szó jön)
      const pos = input.selectionStart === input.value.length
      const clean = slugChars(input.value, lang).replace(/^-+/, '').replace(/-{2,}/g, '-').slice(0, 90)
      if (clean !== input.value) {
        input.value = clean
        if (pos) input.setSelectionRange(clean.length, clean.length)
      }
      auto = clean === ''
      check()
    })
    input.addEventListener('change', () => {
      input.value = slugify(input.value, lang)
      if (input.value === '' && title) { auto = true; input.value = slugify(title.value, lang) }
      check()
      if (pv) update()
    })
    if (unlock) {
      unlock.hidden = false
      unlock.addEventListener('click', () => {
        input.readOnly = false
        unlock.hidden = true
        input.focus()
        input.setSelectionRange(input.value.length, input.value.length)
        check()
      })
    }
    check()
  })

  // ---------- Előnézet ----------
  if (!pv) return
  const depts = JSON.parse(pv.dataset.depts || '{}')
  const langs = Object.keys(depts)
  const lists = ['attekintes', 'feladatok', 'elvarasok', 'elony', 'kinalunk']
  const texts = ['cim', 'osszefoglalo', 'szint', 'helyszin', 'munkaido', 'munkarend', 'tapasztalat', 'nyelv']
  const valueOf = (name) => { const el = form.elements.namedItem(name); return el && 'value' in el ? el.value : '' }
  const listOf = (l, k) => Array.from(form.querySelectorAll(`[name="${l}[${k}][]"]`), (el) => clean(el.value)).filter(Boolean)

  function setText(key, v) {
    pv.querySelectorAll(`[data-p="${key}"]`).forEach((el) => {
      el.textContent = v || el.dataset.ph || ''
      el.classList.toggle('ph', !v)
    })
    pv.querySelectorAll(`[data-sec="${key}"]`).forEach((s) => { s.hidden = !v })
  }

  function setList(key, items) {
    pv.querySelectorAll(`[data-l="${key}"]`).forEach((box) => {
      const tag = box.dataset.tag || 'li'
      box.replaceChildren(...items.map((t) => { const n = document.createElement(tag); n.textContent = t; return n }))
    })
    pv.querySelectorAll(`[data-sec="${key}"]`).forEach((s) => { s.hidden = items.length === 0 })
  }

  function update() {
    const dept = valueOf('terulet')
    for (const l of langs) {
      let empty = true
      for (const k of texts) {
        const v = clean(valueOf(`${l}[${k}]`))
        if (v) empty = false
        setText(`${l}:${k}`, v)
      }
      for (const k of lists) {
        const items = listOf(l, k)
        if (items.length) empty = false
        setList(`${l}:${k}`, items)
      }
      const slug = l === 'hu' ? valueOf('azonosito') : valueOf(`${l}[slug]`)
      pv.querySelectorAll(`[data-url="${l}"]`).forEach((el) => { el.textContent = clean(slug).toLowerCase() })
      pv.querySelectorAll(`[data-dept="${l}"]`).forEach((el) => { el.textContent = (depts[l] && depts[l][dept]) || el.textContent })
      pv.querySelectorAll(`[data-off="${l}"]`).forEach((el) => { el.hidden = !empty })
    }
    const photo = form.querySelector('input[name="kep"]:checked')
    const src = photo && /^\/kepek\/[\w.-]+$/.test(photo.value) ? photo.value : pv.dataset.defaultPhoto
    pv.querySelectorAll('img[data-photo]').forEach((img) => { if (img.getAttribute('src') !== src) img.src = src })
    const aktiv = form.elements.namedItem('aktiv')
    pv.querySelectorAll('[data-flag="hidden"]').forEach((el) => { el.hidden = !aktiv || aktiv.checked })
  }

  form.addEventListener('input', update)
  form.addEventListener('change', update)

  // a szerkesztett nyelv előnézete jelenjen meg
  form.addEventListener('focusin', (e) => {
    const d = e.target.closest && e.target.closest('details.lang[data-lang]')
    const r = d && document.getElementById('pv-' + d.dataset.lang)
    if (r && !r.checked) r.checked = true
  })

  // mentetlen módosítás jelzése a mentés sávon, és figyelmeztetés kilépéskor
  let dirty = false
  const bar = form.querySelector('.savebar')
  form.addEventListener('input', (e) => { if (e.target.closest('#ai')) return; dirty = true; bar && bar.classList.add('dirty') })
  form.addEventListener('submit', () => { dirty = false })
  window.addEventListener('beforeunload', (e) => { if (dirty) { e.preventDefault(); e.returnValue = '' } })
  // ---------- Fordítás AI-val ----------
  const ai = document.getElementById('ai')
  if (!ai) return
  const limits = JSON.parse(ai.dataset.limits || '{}')
  const listNames = { attekintes: 'áttekintés', feladatok: 'feladatok', elvarasok: 'elvárások', elony: 'előnyt jelent', kinalunk: 'amit kínálunk' }
  const aiIn = ai.querySelector('[data-ai="in"]')
  const aiMsg = ai.querySelector('.ai-msg')
  const aiPrompt = ai.querySelector('[data-ai="prompt"]')
  const say = (cls, t) => { aiMsg.className = 'ai-msg ' + cls; aiMsg.textContent = t; aiMsg.hidden = !t }

  function huContent() {
    const o = {}
    for (const k of texts) o[k] = clean(valueOf(`hu[${k}]`))
    for (const k of lists) o[k] = listOf('hu', k)
    return o
  }

  function buildPrompt(hu) {
    const lim = (k) => Array.isArray(limits[k]) ? limits[k][1] : limits[k]
    return [
      'Fordítsd le az alábbi magyar álláshirdetést angolra és németre egy mérnöki cég (Debaru) karrieroldalára.',
      '',
      'Szabályok:',
      '- Csak egyetlen JSON objektummal válaszolj, magyarázat nélkül.',
      '- Szerkezet: {"en": {...}, "de": {...}}. Mindkettőben pontosan ugyanazok a mezők legyenek, mint a magyar JSON-ban, plusz egy "slug" mező.',
      '- "slug": az állás nevének rövid webcím-változata az adott nyelven, csak kisbetű (a-z), szám és kötőjel, pl. "electrical-design-engineer". Németben ä, ö, ü, ß helyett ae, oe, ue, ss.',
      '- A listákban (attekintes, feladatok, elvarasok, elony, kinalunk) ugyanannyi elem legyen, ugyanabban a sorrendben, mint a magyarban. Az üres mező maradjon üres ("" vagy []).',
      '- Ne használj hosszú gondolatjelet (—), helyette kötőjelet, vesszőt vagy pontot.',
      `- Legfeljebb ennyi karakter: cim ${lim('cim')}, osszefoglalo ${lim('osszefoglalo')}, szint ${lim('szint')}, helyszin/munkaido/munkarend/tapasztalat ${lim('helyszin')}, nyelv ${lim('nyelv')}, bekezdés ${lim('attekintes')}, listaelem ${lim('feladatok')}.`,
      '- Hangnem: szakmai, közvetlen, toborzási szöveg. Németül magázó (Sie) formában.',
      '- Helynevek, cégnevek, szoftver- és szabványnevek (pl. EPLAN, TIA Portal) maradjanak változatlanok.',
      '',
      'A magyar szöveg:',
      JSON.stringify(hu, null, 2),
    ].join('\n')
  }

  ai.addEventListener('click', async (e) => {
    const b = e.target.closest('[data-ai]')
    if (!b) return
    if (b.dataset.ai === 'copy') {
      const hu = huContent()
      if (!hu.cim) { say('err', 'Előbb töltsd ki a magyar szöveget.'); return }
      const text = buildPrompt(hu)
      aiPrompt.value = text
      let ok = false
      try { await navigator.clipboard.writeText(text); ok = true } catch (_) { ok = false }
      if (!ok) {
        aiPrompt.hidden = false
        aiPrompt.focus(); aiPrompt.select()
        try { ok = document.execCommand('copy') } catch (_) { ok = false }
      }
      say(ok ? 'ok' : 'err', ok ? 'Prompt kimásolva. Illeszd be egy AI chatbe, a válaszát pedig ide.' : 'Nem sikerült a vágólapra tenni: jelöld ki és másold ki lent.')
      if (ok) aiPrompt.hidden = true
      aiIn.focus()
    } else if (b.dataset.ai === 'fill') {
      fill(aiIn.value)
    }
  })

  function parseAnswer(t) {
    t = String(t || '').replace(/[“”„]/g, '"')
    const a = t.indexOf('{')
    const z = t.lastIndexOf('}')
    if (a < 0 || z < a) throw new Error('nincs JSON')
    return JSON.parse(t.slice(a, z + 1))
  }

  function setListItems(l, k, items) {
    const first = form.querySelector(`[name="${l}[${k}][]"]`)
    const lst = first && first.closest('.lst')
    if (!lst) return
    const ol = lst.querySelector('.lst-items')
    const tpl = ol.querySelector('.lst-item')
    const max = Number(lst.dataset.max) || 99
    const vals = (items.length ? items : ['']).slice(0, max)
    const nodes = vals.map((v) => { const n = tpl.cloneNode(true); fieldOf(n).value = v; return n })
    ol.replaceChildren(...nodes)
    lst.querySelectorAll('textarea').forEach(fit)
    refreshList(lst)
  }

  function fill(raw) {
    let data
    try { data = parseAnswer(raw) } catch (_) {
      say('err', 'Ezt nem tudom beolvasni. Az AI teljes válaszát illeszd be (egy { ... } JSON objektumot).')
      return
    }
    const hu = huContent()
    const done = []
    const warn = []
    for (const [l, name] of [['en', 'angol'], ['de', 'német']]) {
      const o = data && typeof data[l] === 'object' && !Array.isArray(data[l]) ? data[l] : null
      if (!o) { warn.push(`hiányzik a(z) ${name} rész`); continue }
      const str = (v) => typeof v === 'string' ? clean(v) : ''
      const slugEl = form.elements.namedItem(`${l}[slug]`)
      if (slugEl && !slugEl.readOnly) slugEl.value = slugify(str(o.slug) || str(o.cim), l) // megjelent (zárolt) webcímet nem ír felül
      for (const k of texts) {
        const el = form.elements.namedItem(`${l}[${k}]`)
        if (el) el.value = str(o[k])
      }
      for (const k of lists) {
        const arr = Array.isArray(o[k]) ? o[k].map(str).filter(Boolean) : []
        setListItems(l, k, arr)
        if (arr.length !== hu[k].length) warn.push(`${name} ${listNames[k] || k}: ${arr.length} elem, magyarul ${hu[k].length}`)
      }
      const d = form.querySelector(`details.lang[data-lang="${l}"]`)
      if (d) d.open = true
      done.push(name)
    }
    if (!done.length) { say('err', 'A válaszban nincs "en" vagy "de" rész.'); return }
    form.querySelectorAll('.slug input').forEach((el) => el.dispatchEvent(new Event('change'))) // webcím-jelzések frissítése
    update()
    dirty = true
    if (bar) bar.classList.add('dirty')
    const r = document.getElementById('pv-' + (done[0] === 'angol' ? 'en' : 'de'))
    if (r) r.checked = true
    if (!warn.length) aiIn.value = ''
    say(warn.length ? 'err' : 'ok', `Kitöltve: ${done.join(', ')}. Nézd át mentés előtt.` + (warn.length ? ' Figyelem: ' + warn.join('; ') + '.' : ''))
  }
})()

