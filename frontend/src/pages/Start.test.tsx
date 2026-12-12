import { render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { afterEach, describe, expect, it, vi } from 'vitest'
import Start from './Start'

afterEach(() => vi.restoreAllMocks())

function mockEvents(events: unknown[]) {
  vi.spyOn(globalThis, 'fetch').mockResolvedValue(new Response(JSON.stringify({ events })))
}

describe('Startseite „Mitmachen“', () => {
  it('zeigt Veranstaltungen mit dem, was noch fehlt', async () => {
    mockEvents([
      {
        slug: 'ortsfest', title: 'Kaffee-Stand beim Ortsfest',
        starts_at: '2027-06-04T12:00:00Z', ends_at: '2027-06-06T16:00:00Z',
        external_url: null, items: [{ id: 1 }],
        missing: [{ item_id: 1, text: '12 Kuchen' }],
      },
    ])
    render(<MemoryRouter><Start /></MemoryRouter>)
    expect(await screen.findByRole('heading', { name: 'Kaffee-Stand beim Ortsfest' })).toBeInTheDocument()
    expect(screen.getByText('12 Kuchen')).toBeInTheDocument()
    expect(screen.getByRole('link', { name: /Ansehen und zusagen: Kaffee-Stand beim Ortsfest/ })).toHaveAttribute('href', '/v/ortsfest')
  })

  it('Termine ohne Aufruf stehen nur bei den nächsten Terminen, mit Link zum Kalender', async () => {
    mockEvents([
      {
        slug: 'christvesper', title: 'Christvesper',
        starts_at: '2026-12-24T12:30:00Z', ends_at: '2026-12-24T12:30:00Z',
        external_url: null, items: [], missing: [],
      },
    ])
    render(<MemoryRouter><Start /></MemoryRouter>)
    expect(await screen.findByText(/keine Aufrufe/)).toBeInTheDocument()
    expect(screen.queryByRole('heading', { name: 'Christvesper' })).toBeNull()
    expect(screen.getByRole('link', { name: 'Christvesper' })).toHaveAttribute('href', '/v/christvesper')
    expect(screen.getByText(/Do 24.12., 13.30 Uhr/)).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Alle Termine im Kalender' })).toHaveAttribute('href', '/kalender')
  })

  it('sagt freundlich, wenn es keine Aufrufe gibt', async () => {
    mockEvents([])
    render(<MemoryRouter><Start /></MemoryRouter>)
    expect(await screen.findByText(/keine Aufrufe/)).toBeInTheDocument()
  })
})
