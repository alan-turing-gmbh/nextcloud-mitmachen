import { screen } from '@testing-library/react'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { event, item, mockApi, renderAt } from '../test/helpers'

afterEach(() => { vi.restoreAllMocks(); localStorage.clear() })

describe('Veranstaltungsseite', () => {
  it('zeigt „Es fehlt noch“ und den Stand jedes Postens', async () => {
    mockApi(() => ({
      body: {
        event: event({
          items: [
            item({ whats: [{ what: 'Apfelkuchen', count: 1 }, { what: 'Käsekuchen', count: 2 }] }),
            item({ id: 2, kind: 'help', title: 'Standdienst', target: 2, taken: 2, remaining: 0, open: false,
              closed_reason: 'full', unit: 'Personen', slot_starts_at: '2027-06-05T10:00:00Z', slot_ends_at: '2027-06-05T14:00:00Z' }),
            item({ id: 3, kind: 'attend', title: 'Ich komme', target: null, taken: 23, remaining: null, unit: 'Personen' }),
          ],
        }),
      },
    }))
    renderAt('/v/ortsfest')

    expect(await screen.findByRole('heading', { name: 'Es fehlt noch' })).toBeInTheDocument()
    expect(screen.getByRole('link', { name: '8 Kuchen' })).toHaveAttribute('href', '/v/ortsfest/p/1')
    expect(screen.getByText('4 von 12 Kuchen zugesagt')).toBeInTheDocument()
    expect(screen.getByText(/Apfelkuchen, Käsekuchen \(2\)/)).toBeInTheDocument()
    expect(screen.getByText('2 von 2 Personen zugesagt')).toBeInTheDocument()
    expect(screen.getByText('Voll – vielen Dank!')).toBeInTheDocument()
    expect(screen.getByText('23 Personen kommen')).toBeInTheDocument()
    expect(screen.getByRole('link', { name: /Ich bringe etwas mit: Kuchen/ })).toBeInTheDocument()
    expect(screen.getByRole('link', { name: '030 123 456 78' })).toHaveAttribute('href', 'tel:03012345678')
  })

  it('zeigt bei externem Anmeldelink nur diesen Link', async () => {
    mockApi(() => ({ body: { event: event({ external_url: 'https://example.org/freizeit', items: [], missing: [] }) } }))
    renderAt('/v/ortsfest')
    expect(await screen.findByRole('link', { name: 'Zur Anmeldung' })).toHaveAttribute('href', 'https://example.org/freizeit')
    expect(screen.queryByText('Es fehlt noch')).not.toBeInTheDocument()
  })

  it('meldet unbekannte Veranstaltungen verständlich', async () => {
    mockApi(() => ({ status: 404, body: { error: 'not_found' } }))
    renderAt('/v/gibtsnicht')
    expect(await screen.findByText('Diese Seite gibt es nicht (mehr).')).toBeInTheDocument()
  })
})
