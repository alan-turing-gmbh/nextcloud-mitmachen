// Datum und Uhrzeit immer in der Zeitzone der Gemeinde anzeigen.
const TZ = 'Europe/Berlin'

const dateLong = new Intl.DateTimeFormat('de-DE', {
  timeZone: TZ, weekday: 'long', day: 'numeric', month: 'long', year: 'numeric',
})
const dateShort = new Intl.DateTimeFormat('de-DE', {
  timeZone: TZ, weekday: 'short', day: 'numeric', month: 'numeric',
})
const dayKey = new Intl.DateTimeFormat('en-CA', { timeZone: TZ, year: 'numeric', month: '2-digit', day: '2-digit' })
const hm = new Intl.DateTimeFormat('de-DE', { timeZone: TZ, hour: 'numeric', minute: '2-digit' })

/** „9.30“ oder „14“ (volle Stunde), wie im Gemeindebrief üblich */
export function time(iso: string): string {
  const [h, m] = hm.format(new Date(iso)).split(':')
  return m === '00' ? String(Number(h)) : `${Number(h)}.${m}`
}

/** „Samstag, 2. Oktober 2027“ */
export function longDate(iso: string): string {
  return dateLong.format(new Date(iso))
}

/** „Sa 2.10.“ (wie im Gemeindebrief und in den E-Mails) */
export function shortDate(iso: string): string {
  return dateShort.format(new Date(iso)).replace(/^(\p{L}+)\.?,? /u, '$1 ')
}

function sameDay(a: string, b: string): boolean {
  return dayKey.format(new Date(a)) === dayKey.format(new Date(b))
}

const partsFmt = new Intl.DateTimeFormat('en-CA', {
  timeZone: TZ, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
})

export interface LocalParts { year: number; month: number; day: number; hour: number; minute: number; key: string }

/** Datum und Uhrzeit in Ortszeit; `key` ist „2026-11-25“ (zum Vergleichen und Sortieren). */
export function local(iso: string | Date): LocalParts {
  const p = Object.fromEntries(partsFmt.formatToParts(new Date(iso)).map((x) => [x.type, x.value]))
  const [year, month, day, hour, minute] = [p.year, p.month, p.day, p.hour, p.minute].map(Number)
  return { year, month, day, hour, minute, key: `${p.year}-${p.month}-${p.day}` }
}

/** Ganztägig: von 0.00 bis 23.59 Uhr Ortszeit (so werden Termine ohne Uhrzeit gespeichert). */
export function isAllDay(start: string, end: string): boolean {
  const s = local(start)
  const e = local(end)
  return s.hour === 0 && s.minute === 0 && e.hour === 23 && e.minute === 59
}

/** Ohne bekanntes Ende sind Beginn und Ende gleich: dann nur „10 Uhr“. */
function sameTime(a: string, b: string): boolean {
  return new Date(a).getTime() === new Date(b).getTime()
}

/** Uhrzeit nur, wenn sie bekannt ist (nicht 0.00 am Anfang bzw. 23.59 am Ende) */
function withTime(datum: string, iso: string, isEnd: boolean): string {
  const p = local(iso)
  const unknown = isEnd ? p.hour === 23 && p.minute === 59 : p.hour === 0 && p.minute === 0
  return unknown ? datum : `${datum}, ${time(iso)} Uhr`
}

/** „Samstag, 2. Oktober 2027, 15–17 Uhr“, „…, 10 Uhr“, „…, ganztägig“ oder „… bis …“ */
export function eventWhen(start: string, end: string): string {
  const oneDay = sameDay(start, end)
  if (oneDay && isAllDay(start, end)) return `${longDate(start)}, ganztägig`
  if (oneDay && sameTime(start, end)) return `${longDate(start)}, ${time(start)} Uhr`
  if (oneDay) return `${longDate(start)}, ${time(start)}–${time(end)} Uhr`
  return `${withTime(longDate(start), start, false)} bis ${withTime(longDate(end), end, true)}`
}

/** Kurz für den Kalender: „15–18 Uhr“, „10 Uhr“, „ganztägig“ oder „Fr 11.9., 14 Uhr bis So 13.9.“ */
export function shortWhen(start: string, end: string): string {
  if (!sameDay(start, end)) {
    return `${withTime(shortDate(start), start, false)} bis ${withTime(shortDate(end), end, true)}`
  }
  if (isAllDay(start, end)) return 'ganztägig'
  if (sameTime(start, end)) return `${time(start)} Uhr`
  return `${time(start)}–${time(end)} Uhr`
}

export const MONATE = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember']
export const WOCHENTAGE = ['Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag']

/** „2026-11-05“ */
export function keyOf(year: number, month: number, day: number): string {
  return `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`
}

export function daysInMonth(year: number, month: number): number {
  return new Date(Date.UTC(year, month, 0)).getUTCDate()
}

/** 0 = Montag … 6 = Sonntag */
export function weekdayIndex(year: number, month: number, day: number): number {
  return (new Date(Date.UTC(year, month - 1, day)).getUTCDay() + 6) % 7
}

/** „Sa 5.6., 12–16 Uhr“ */
export function slot(start: string | null, end: string | null): string | null {
  if (!start) return null
  if (!end) return `${shortDate(start)}, ${time(start)} Uhr`
  return `${shortDate(start)}, ${time(start)}–${time(end)} Uhr`
}

/** „bis Freitag, 19. März 2027“ */
export function deadline(iso: string): string {
  return longDate(iso)
}
