// public/llms.txt generálása (build előtt fut): rövid, géppel olvasható, angol nyelvű
// összefoglaló az AI-keresőknek (llmstxt.org formátum), mindhárom nyelvi oldal linkjével. A tények a szótárakból és az adatmodulokból
// jönnek, így nem csúszhatnak el az oldaltól (évek, szolgáltatások, referenciák).
import { readFileSync, writeFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..')
const ORIGIN = 'https://debaru.hu'
const read = (f) => JSON.parse(readFileSync(resolve(root, f), 'utf8'))
const en = read('src/i18n/en.json')

const { localePath } = await import('../src/lib/routes.js')
const { services } = await import('../src/data/services.js')
const { milestones } = await import('../src/data/about.js')
const { FOUNDED, TEAM_SIZE } = await import('../src/data/content.js')

const url = (key, lang, opts) => ORIGIN + localePath(key, lang, opts)
const links = (key) => `[EN](${url(key, 'EN')}) · [HU](${url(key, 'HU')}) · [DE](${url(key, 'DE')})`

const svc = services.map((s) => {
  const e = en.services.items[s.slug]
  return `- [${e.title}](${url('services', 'EN', { hash: s.slug })}): ${e.desc}`
})
const refs = milestones.slice(1).map((m, i) => {
  const e = en.about.milestones[i + 1]
  return `- ${m.year}, ${e.title}: ${e.desc}`
})
const rnd = en.services.rnd.items.map((it) => `- ${it.title}: ${it.desc}`)
const faq = en.faq.items.map((it) => `- ${it.q} ${it.a}`)

const txt = `# Debaru Fejlesztési és Kivitelezési Kft. (Debaru)

> ${en.footer.tagline} Hungarian engineering company in Budapest, founded in ${FOUNDED}, with a team of ${TEAM_SIZE} and its own equipment-manufacturing workshop. Works in Hungary and abroad (e.g. Germany).

Key facts:
- Legal name: Debaru Fejlesztési és Kivitelezési Kft. (short: Debaru Kft.)
- Founded: ${FOUNDED}; registered office: 1117 Budapest, Budafoki út 97., Hungary
- Company registration no.: 01-09-896759; tax no.: 14277148-2-43
- Contact: info@debaru.hu, +36 1 445 4166
- Languages: Hungarian, English, German (the website is available in all three)

## Services

${svc.join('\n')}

## Selected references

${refs.join('\n')}

## In-house development (R&D)

${rnd.join('\n')}

## FAQ

${faq.join('\n')}

## Pages

- Home: ${links('home')}
- About: ${links('about')}
- Services: ${links('services')}
- Projects: ${links('projects')}
- Careers: ${links('careers')}
- Contact: ${links('contact')}

## Optional

- Privacy policy: ${links('privacy')}
- Terms and conditions: ${links('terms')}
- Legal notice: ${links('imprint')}
`

// a „—" (gondolatjel) a látható szövegekben tilos; ha a szótárból mégis bekerülne, cseréljük
writeFileSync(resolve(root, 'public/llms.txt'), txt.replace(/ — /g, ', '))
console.log('gen-llms: public/llms.txt')
