// useContent() — a data/ SZERKEZETET fésüli össze az aktív nyelv i18n
// SZÖVEGÉVEL. A komponensek ezt használják a strukturált listákhoz (services,
// később jobs, projektek stb.), így a szöveg csak a szótárban van, a szerkezet
// (id/slug/ikon/szám) a data/ modulokban.
import { useMemo } from 'react'
import { useDict, useLang, makeT } from './index.jsx'
import { services as serviceStruct } from '../data/services.js'
import { aboutStats, values as aboutValues, milestones as aboutMilestones, team as aboutTeam } from '../data/about.js'
import { highlightList as highlightStruct } from '../data/projects.js'
import { cultureStats, benefits as careerBenefits, hiringSteps } from '../data/careers.js'
import { activeJobs, departments as jobDepartments, deptLabel } from '../lib/jobs.js'
import { contactCards as contactCardStruct } from '../data/contact.js'
import { bkvVideos as videoStruct } from '../data/videos.js'

// Szerkezet + index szerinti szöveg összefésülése (about.<key>[i]).
const mergeByIndex = (t, struct, key) => struct.map((s, i) => ({ ...s, ...t(`${key}.${i}`) }))

// Állás az adott nyelven, a komponensek által várt alakban. Az adatok a tárhelyen lévő
// allasok.json-ból jönnek (src/lib/jobs.js); a terület neve és az adatlap feliratai a szótárból.
function jobView(j, lang, t) {
  const x = j.text[lang]
  // a terület neve az állásfájl "teruletek" listájából (adminban szerkeszthető)
  const department = deptLabel(j.dept, lang) || t(`careers.departments.${j.dept}`)
  const L = (k) => t(`careers.detail.facts.${k}`)
  const facts = [
    { label: L('dept'), value: department },
    { label: L('location'), value: x.location },
    { label: L('type'), value: x.type },
    { label: L('arrangement'), value: x.arrangement },
    x.language && { label: L('language'), value: x.language },
    x.experience && { label: L('experience'), value: x.experience },
  ].filter(Boolean)
  return {
    slug: j.id, dept: j.dept, foreign: j.foreign, photo: j.photo, employmentType: j.employmentType,
    postedAt: j.postedAt, validThrough: j.validThrough, ...x, department, facts,
  }
}

export function buildContent(dict, lang = 'HU') {
  const t = makeT(dict)

  // Állások: az allasok.json aktív állásai az aktuális nyelven
  const jobs = activeJobs(lang).map((j) => jobView(j, lang, t))

  return {
    // Szolgáltatások: slug + sorszám (szerkezet) + szöveg (services.items.<slug>)
    servicesHead: t('services.head'),
    services: serviceStruct.map((s) => ({ ...s, ...t(`services.items.${s.slug}`) })),

    // Rólunk: fej/story szöveg + index szerint fésült listák
    about: {
      head: t('about.head'),
      story: t('about.story'),
      stats: mergeByIndex(t, aboutStats, 'about.stats'),
      values: mergeByIndex(t, aboutValues, 'about.values'),
      milestones: mergeByIndex(t, aboutMilestones, 'about.milestones'),
      team: mergeByIndex(t, aboutTeam, 'about.team'),
    },

    // Projektek: fej + a brosúra kiemelt referenciái (index szerint)
    projects: {
      head: t('projects.head'),
      highlights: mergeByIndex(t, highlightStruct, 'projects.highlights'),
      catLabel: t('projects.catLabel'),
    },

    // Karrier: fej/intro + index szerint fésült listák + állások (slug szerint)
    careers: {
      head: t('careers.head'),
      intro: t('careers.intro'),
      cultureStats: mergeByIndex(t, cultureStats, 'careers.cultureStats'),
      benefits: mergeByIndex(t, careerBenefits, 'careers.benefits'),
      values: t('careers.values'),
      hiringSteps: mergeByIndex(t, hiringSteps, 'careers.hiringSteps'),
      // szűrők: "Mind" + az állásfájl területei közül azok, amelyekben van nyitott állás
      departments: [{ key: 'all', label: t('careers.departments.all') },
        ...jobDepartments().filter((d) => jobs.some((j) => j.dept === d.kulcs)).map((d) => ({ key: d.kulcs, label: deptLabel(d.kulcs, lang) }))],
      jobs,
      jobBySlug: Object.fromEntries(jobs.map((j) => [j.slug, j])),
    },

    // Kapcsolat: fej + terület/határidő listák + elérhetőség-kártyák
    contact: {
      head: t('contact.head'),
      areas: t('contact.areas'),
      timelines: t('contact.timelines'),
      cards: contactCardStruct.map((c) => ({ ...c, title: t(c.titleKey) })),
    },

    // Jogi dokumentumok (a teljes tartalom a szótárban — jogi fordítás külön)
    legal: t('legal.docs'),

    // BKV-videók: szerkezet (id/href) + szöveg (videos[i])
    videos: videoStruct.map((v, i) => ({ ...v, ...t(`videos.${i}`) })),
  }
}

export function useContent() {
  const dict = useDict()
  const { lang } = useLang()
  return useMemo(() => buildContent(dict, lang), [dict, lang])
}
