// Merkt sich auf diesem Gerät die eigenen Zusagen (nur der Rücknahme-Schlüssel
// und eine Beschriftung), damit man sie später wiederfindet und zurücknehmen kann.
// Es wird nichts an den Server gesendet.

export interface Gemerkt {
  token: string
  slug: string
  label: string
}

const KEY = 'meine-zusagen'

export function alle(): Gemerkt[] {
  try {
    const raw = localStorage.getItem(KEY)
    return raw ? (JSON.parse(raw) as Gemerkt[]) : []
  } catch {
    return []
  }
}

function speichern(list: Gemerkt[]) {
  try {
    localStorage.setItem(KEY, JSON.stringify(list.slice(-50)))
  } catch {
    // Privater Modus o. Ä.: dann eben nicht merken.
  }
}

export function merken(eintrag: Gemerkt) {
  speichern([...alle().filter((e) => e.token !== eintrag.token), eintrag])
}

export function vergessen(token: string) {
  speichern(alle().filter((e) => e.token !== token))
}

export function fuerVeranstaltung(slug: string): Gemerkt[] {
  return alle().filter((e) => e.slug === slug)
}
