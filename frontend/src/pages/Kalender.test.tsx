import { render, screen, within } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { afterEach, describe, expect, it, vi } from 'vitest'
import type { CalendarEvent } from '../types'
import Kalender from './Kalender'

afterEach(() => vi.restoreAllMocks())

function termin(over: Partial<CalendarEvent>): CalendarEvent {
  return {
    slug: 'x', title: 'Termin', starts_at: '2027-12-05T14:00:00Z', ends_at: '2027-12-05T17:00:00Z',
    location: null, description: null, external_url: null, past: false, items: 0, open: 0, missing: [],
    ...over,
  }
}

function zeige(pfad: string, events: CalendarEvent[]) {
  const fetch = vi.spyOn(globalThis, 'fetch').mockResolvedValue(
    new Response(JSON.stringify({ year: 2027, years: { first: 2025, last: 2027 }, events })),
  )
  render(
    <MemoryRouter initialEntries={[pfad]}>
      <Routes><Route path="/kalender" element={<Kalender />} /></Routes>
    </MemoryRouter>,
  )
  return fetch
}

const markt = termin({
  slug: 'weihnachtsmarkt-2027', title: 'Weihnachtsmarkt Musterstadt',
  location: 'Kirchgarten', description: 'Mit Ständen, Musik und Glühwein.',
  items: 2, open: 2, missing: ['Kuchen: 10 Kuchen', 'Standdienst Sa 5.12., 15–17 Uhr: 2 Personen'],
})
const vesper = termin({
  slug: 'christvesper', title: 'Christvesper mit Krippenspiel',
  starts_at: '2027-12-24T12:30:00Z', ends_at: '2027-12-24T12:30:00Z', location: 'Dorfkirche',
})
const fahrt = termin({
  slug: 'freizeit', title: 'Kinderfreizeit', starts_at: '2027-11-29T23:00:00Z', ends_at: '2027-12-02T22:59:00Z',
})

describe('Kalender', () => {
  it('lädt das Jahr und zeigt die Termine des Monats mit dem Wichtigsten', async () => {
    const fetch = zeige('/kalender?jahr=2027&monat=12', [fahrt, markt, vesper])
    expect(fetch).toHaveBeenCalledWith('/api/calendar?year=2027', expect.anything())
    expect(await screen.findByRole('heading', { name: 'Dezember 2027' })).toBeInTheDocument()

    const marktEintrag = screen.getByRole('heading', { name: 'Weihnachtsmarkt Musterstadt' }).closest('li')!
    expect(within(marktEintrag).getByText(/15–18 Uhr/)).toBeInTheDocument()
    expect(within(marktEintrag).getByText(/Kirchgarten/)).toBeInTheDocument()
    expect(within(marktEintrag).getByText(/Kuchen: 10 Kuchen/)).toBeInTheDocument()
    expect(within(marktEintrag).getByRole('link', { name: 'Mitmachen: Weihnachtsmarkt Musterstadt' }))
      .toHaveAttribute('href', '/v/weihnachtsmarkt-2027')

    // ohne bekanntes Ende nur die Anfangszeit, ohne Posten kein Aufruf
    const vesperEintrag = screen.getByRole('heading', { name: 'Christvesper mit Krippenspiel' }).closest('li')!
    expect(within(vesperEintrag).getByText(/13.30 Uhr/)).toBeInTheDocument()
    expect(within(vesperEintrag).queryByRole('link', { name: /Mitmachen/ })).toBeNull()

    // im Vormonat begonnen: steht am 1. mit „noch bis“
    const tag1 = screen.getByRole('heading', { name: /Mittwoch 1\. Dezember/ }).closest('li')!
    expect(within(tag1).getByText(/noch bis Do 2.12./)).toBeInTheDocument()
  })

  it('blättert zum Vor- und Folgemonat, auch über den Jahreswechsel', async () => {
    zeige('/kalender?jahr=2027&monat=12', [])
    expect(await screen.findByText(/noch keine Termine/)).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Zurück zu November 2027' })).toHaveAttribute('href', '/kalender?jahr=2027&monat=11')
    expect(screen.getByRole('link', { name: 'Weiter zu Januar 2028' })).toHaveAttribute('href', '/kalender?jahr=2028&monat=1')
  })

  it('Jahresansicht: alle Monate, Hilfe gesucht ist markiert', async () => {
    zeige('/kalender?jahr=2027&ansicht=jahr', [markt, vesper])
    expect(await screen.findByRole('heading', { name: '2027' })).toBeInTheDocument()
    const dezember = screen.getByRole('region', { name: 'Dezember' })
    expect(within(dezember).getByRole('link', { name: 'Weihnachtsmarkt Musterstadt' })).toBeInTheDocument()
    expect(within(dezember).getByText('Hilfe gesucht')).toBeInTheDocument()
    expect(within(screen.getByRole('region', { name: 'Januar' })).getByText('Keine Termine')).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Weiter zu 2028' })).toHaveAttribute('href', '/kalender?jahr=2028&ansicht=jahr')
  })

  it('vergangene Termine zeigen keinen Aufruf mehr', async () => {
    zeige('/kalender?jahr=2027&monat=12', [{ ...markt, past: true, missing: [], open: 0 }])
    const eintrag = (await screen.findByRole('heading', { name: 'Weihnachtsmarkt Musterstadt' })).closest('li')!
    expect(within(eintrag).getByText('Vorbei')).toBeInTheDocument()
    expect(within(eintrag).queryByRole('link', { name: /Mitmachen/ })).toBeNull()
  })
})
