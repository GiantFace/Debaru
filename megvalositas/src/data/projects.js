// Projektek — SZERKEZET. A cégnév (felh) itt marad; minden fordítandó SZÖVEG az i18n
// szótárban él: projects.* (head, highlights[i]). A useContent() fésül.
// A korábbi 12 projekt-aloldal és a 106 tételes teljes referencialista a kliens kérésére
// kikerült (2026-10-20); visszaállítható a git előzményekből (e29af9f).

// Projektjeink oldal listája — a V4 brosúra kiemelt referenciái (szerkezet: év,
// kategória, cégnév); a leírás: projects.highlights[i] (sorindex szerint fésülve).
export const highlightList = [
  { y: "2010", cat: "kozlekedes", felh: "MÁV Zrt." },
  { y: "2014", cat: "villamos", felh: "Audi Hungaria Zrt." },
  { y: "2016", cat: "kozlekedes", felh: "BKV Zrt." },
  { y: "2017", cat: "kozlekedes", felh: "MÁV Zrt." },
  { y: "2024", cat: "villamos", felh: "Hungrana Kft." },
  { y: "2024–2026", cat: "bms", felh: "AP-Systems GmbH" },
]
