import { describe, expect, it } from 'vitest'
import { eventWhen, shortWhen, slot, time } from './format'

describe('Zeitangaben in Berliner Zeit', () => {
  it('zeigt volle Stunden ohne Minuten', () => {
    expect(time('2027-06-05T10:00:00Z')).toBe('12')
    expect(time('2027-03-13T08:30:00Z')).toBe('9.30')
  })

  it('zeigt ein Zeitfenster', () => {
    expect(slot('2027-06-05T10:00:00Z', '2027-06-05T14:00:00Z')).toBe('Sa 5.6., 12–16 Uhr')
  })

  it('zeigt mehrtägige Veranstaltungen mit bekannten Uhrzeiten', () => {
    expect(eventWhen('2027-06-04T12:00:00Z', '2027-06-06T16:00:00Z')).toBe(
      'Freitag, 4. Juni 2027, 14 Uhr bis Sonntag, 6. Juni 2027, 18 Uhr',
    )
    // ohne Uhrzeit gespeichert: 0.00 bis 23.59 Uhr Ortszeit
    expect(eventWhen('2026-09-17T22:00:00Z', '2026-09-20T21:59:00Z')).toBe(
      'Freitag, 18. September 2026 bis Sonntag, 20. September 2026',
    )
    expect(shortWhen('2026-09-11T12:00:00Z', '2026-09-13T21:59:00Z')).toBe('Fr 11.9., 14 Uhr bis So 13.9.')
  })

  it('ganztägig und nur mit Anfangszeit', () => {
    expect(eventWhen('2026-11-10T23:00:00Z', '2026-11-11T22:59:00Z')).toBe('Mittwoch, 11. November 2026, ganztägig')
    expect(shortWhen('2026-11-10T23:00:00Z', '2026-11-11T22:59:00Z')).toBe('ganztägig')
    expect(eventWhen('2026-12-24T12:30:00Z', '2026-12-24T12:30:00Z')).toBe('Donnerstag, 24. Dezember 2026, 13.30 Uhr')
    expect(shortWhen('2026-12-06T12:00:00Z', '2026-12-06T17:00:00Z')).toBe('13–18 Uhr')
  })
})
