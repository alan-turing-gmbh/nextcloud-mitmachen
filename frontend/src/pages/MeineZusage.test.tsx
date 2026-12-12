import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { alle, merken } from '../meineZusagen'
import { event, mockApi, renderAt } from '../test/helpers'

afterEach(() => { vi.restoreAllMocks(); localStorage.clear() })

const signup = {
  name: 'Erika', count: 1, what: null, message: null, contact: 'erika@example.org', cancellable: true,
  item: { id: 2, kind: 'help', title: 'Standdienst', unit: 'Personen', slot_starts_at: '2027-06-05T10:00:00Z', slot_ends_at: '2027-06-05T14:00:00Z' },
  event: event(),
}

describe('Rückgängig', () => {
  it('fragt nach und nimmt die Zusage zurück', async () => {
    const user = userEvent.setup()
    merken({ token: 'abc', slug: 'ortsfest', label: 'Standdienst' })
    const fetch = mockApi((_url, init) => (init?.method === 'DELETE' ? { body: { ok: true } } : { body: { signup } }))
    renderAt('/z/abc')

    expect(await screen.findByText('Standdienst: 1 Person')).toBeInTheDocument()
    expect(screen.getByText('Sa 5.6., 12–16 Uhr')).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'Zusage zurücknehmen' }))
    expect(screen.getByRole('heading', { name: /wirklich zurücknehmen/ })).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'Ja, zurücknehmen' }))

    expect(await screen.findByRole('status')).toHaveTextContent('zurückgenommen und gelöscht')
    const del = fetch.mock.calls.find(([, i]) => i?.method === 'DELETE')!
    expect(del[0]).toBe('/api/signups/abc')
    expect((del[1]!.headers as Record<string, string>)['content-type']).toBe('application/json')
    expect(alle()).toEqual([])
  })

  it('Kontakt löschen, Zusage bleibt', async () => {
    const user = userEvent.setup()
    mockApi((url) => url.endsWith('forget-contact') ? { body: { signup: { ...signup, contact: null } } } : { body: { signup } })
    renderAt('/z/abc')
    await user.click(await screen.findByRole('button', { name: /Nur meine E-Mail-Adresse/ }))
    expect(await screen.findByRole('status')).toHaveTextContent('Ihre Kontaktangabe ist gelöscht')
    expect(screen.queryByText('erika@example.org')).not.toBeInTheDocument()
  })

  it('alter Link nach dem Zurücknehmen: verständliche Meldung', async () => {
    merken({ token: 'weg', slug: 'ortsfest', label: 'Kuchen' })
    mockApi(() => ({ status: 404, body: { error: 'not_found' } }))
    renderAt('/z/weg')
    expect(await screen.findByText(/Diese Zusage gibt es nicht mehr/)).toBeInTheDocument()
    expect(alle()).toEqual([])
  })
})
