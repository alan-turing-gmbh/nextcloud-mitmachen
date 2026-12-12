import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { mockApi } from '../test/helpers'
import Anmelden from './Anmelden'
import { Liste } from './Druck'
import { naechstesJahr, slugMitJahr } from './Kopieren'
import { TeamGate } from './TeamGate'
import type { TeamEvent } from './types'
import Uebersicht from './Uebersicht'
import Veranstaltung from './Veranstaltung'
import { slugVorschlag } from './VeranstaltungForm'

afterEach(() => vi.restoreAllMocks())

function renderTeam(path: string) {
  return render(
    <MemoryRouter initialEntries={[path]}>
      <Routes>
        <Route path="/team/anmelden" element={<Anmelden />} />
        <Route path="/team" element={<TeamGate />}>
          <Route index element={<Uebersicht />} />
          <Route path="v/:id" element={<Veranstaltung />} />
          <Route path="v/:id/liste" element={<Liste />} />
        </Route>
      </Routes>
    </MemoryRouter>,
  )
}

const anna = { id: 1, name: 'Anna Beispiel', email: 'anna@example.org' }

const ortsfest: TeamEvent = {
  id: 7, title: 'Kaffee-Stand beim Ortsfest', slug: 'ortsfest',
  starts_at: '2027-06-04T12:00:00Z', ends_at: '2027-06-06T16:00:00Z',
  location: 'Festwiese', description: null, phone: '030 1', external_url: null,
  contact_id: 1, deputy_id: 2, local: { starts_at: '2027-06-04T14:00', ends_at: '2027-06-06T18:00' },
  url: 'https://mitmachen.example.org/v/ortsfest', past: false,
  missing: ['9 Kuchen'], missing_text: 'Für „Kaffee-Stand beim Ortsfest“ suchen wir noch:\n– 9 Kuchen',
  items: [{
    id: 1, kind: 'bring', title: 'Kuchen', hint: null, target: 12, unit: 'Kuchen',
    slot_starts_at: null, slot_ends_at: null, deadline: null, taken: 3, signups: 2, remaining: 9,
    open: true, closed_reason: null, whats: [], stand: '3 von 12 Kuchen zugesagt',
    local: { slot_starts_at: null, slot_ends_at: null, deadline: null },
    signup_list: [
      { id: 11, name: 'Erika', count: 2, what: 'Apfelkuchen', message: 'Bringe Sahne mit', contact: 'erika@example.org',
        consent_at: '2026-11-13T10:00:00Z', by_team: false, inserted_at: '2026-11-13T10:00:00Z', anonymized: false },
      { id: 12, name: 'Frau Lehmann', count: 1, what: null, message: null, contact: '030 555',
        consent_at: '2026-11-13T10:00:00Z', by_team: true, inserted_at: '2026-11-13T10:00:00Z', anonymized: false },
    ],
  }],
}

describe('Anmeldung', () => {
  it('ohne Sitzung erscheint die Anmeldung per E-Mail-Link', async () => {
    const user = userEvent.setup()
    const fetch = mockApi((url) => (url === '/api/team/me' ? { status: 401, body: { error: 'unauthorized' } } : { body: { ok: true } }))
    renderTeam('/team')
    await user.type(await screen.findByLabelText('Ihre E-Mail-Adresse'), 'anna@example.org')
    await user.click(screen.getByRole('button', { name: 'Anmeldelink schicken' }))
    expect(await screen.findByRole('status')).toHaveTextContent('kommt gleich eine E-Mail')
    const post = fetch.mock.calls.find(([u]) => u === '/api/team/login')!
    expect(JSON.parse(post[1]!.body as string)).toEqual({ email: 'anna@example.org' })
  })

  it('der Link meldet erst nach einem Tipp an; ungültige Links werden erklärt', async () => {
    const user = userEvent.setup()
    const fetch = mockApi(() => ({ status: 401, body: { error: 'invalid_token' } }))
    renderTeam('/team/anmelden?token=abc')
    expect(fetch).not.toHaveBeenCalled()
    await user.click(screen.getByRole('button', { name: 'Jetzt anmelden' }))
    expect(await screen.findByRole('alert')).toHaveTextContent('abgelaufen oder ungültig')
    expect(JSON.parse(fetch.mock.calls[0][1]!.body as string)).toEqual({ token: 'abc' })
  })
})

describe('Veranstaltung im Team-Bereich', () => {
  it('zeigt Zusagen mit Namen, Kontakt und Nachricht', async () => {
    mockApi((url) => (url === '/api/team/me' ? { body: { member: anna } } : { body: { event: ortsfest } }))
    renderTeam('/team/v/7')
    expect(await screen.findByText('Erika')).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'erika@example.org' })).toHaveAttribute('href', 'mailto:erika@example.org')
    expect(screen.getByRole('link', { name: '030 555' })).toHaveAttribute('href', 'tel:030555')
    expect(screen.getByText('„Bringe Sahne mit“')).toBeInTheDocument()
    expect(screen.getByText('vom Team eingetragen')).toBeInTheDocument()
    expect(screen.getByLabelText(/Für Abkündigung/)).toHaveValue(ortsfest.missing_text)
    expect(screen.getByText('Angemeldet als Anna Beispiel')).toBeInTheDocument()
  })

  it('für jemanden eintragen und zurücknehmen', async () => {
    const user = userEvent.setup()
    const fetch = mockApi((url, init) => {
      if (url === '/api/team/me') return { body: { member: anna } }
      if (init?.method === 'POST') return { status: 201, body: { signup: {} } }
      if (init?.method === 'DELETE') return { body: { ok: true } }
      return { body: { event: ortsfest } }
    })
    renderTeam('/team/v/7')
    await user.click(await screen.findByRole('button', { name: /Für jemanden eintragen/ }))
    await user.type(screen.getByLabelText('Ihr Name'), 'Herr Schulz')
    await user.clear(screen.getByLabelText('Wie viele Kuchen?'))
    await user.type(screen.getByLabelText('Wie viele Kuchen?'), '2')
    await user.click(screen.getByRole('button', { name: 'Zusage eintragen' }))
    const post = fetch.mock.calls.find(([u, i]) => u === '/api/team/items/1/signups' && i?.method === 'POST')!
    expect(JSON.parse(post[1]!.body as string)).toMatchObject({ name: 'Herr Schulz', count: 2 })

    await user.click(screen.getByRole('button', { name: /Zurücknehmen\s*: Erika/ }))
    expect(screen.getByText('Zusage von Erika wirklich zurücknehmen?')).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'Zurücknehmen' }))
    expect(fetch.mock.calls.some(([u, i]) => u === '/api/team/signups/11' && i?.method === 'DELETE')).toBe(true)
  })

  it('Liste zum Abhaken mit Summe', async () => {
    mockApi((url) => (url === '/api/team/me' ? { body: { member: anna } } : { body: { event: ortsfest } }))
    renderTeam('/team/v/7/liste')
    expect(await screen.findByRole('cell', { name: 'Erika' })).toBeInTheDocument()
    expect(screen.getByRole('cell', { name: 'Apfelkuchen' })).toBeInTheDocument()
    expect(screen.getByRole('rowheader', { name: 'Summe: 3' })).toBeInTheDocument()
  })
})

describe('Hilfen', () => {
  it('Kopie fürs nächste Jahr: gleicher Wochentag, Kurzname mit Jahr', () => {
    expect(naechstesJahr('2027-06-04T14:00')).toBe('2028-06-02') // Freitag → Freitag
    expect(slugMitJahr('ortsfest', '2028-06-02')).toBe('ortsfest-2028')
    expect(slugMitJahr('ortsfest-2027', '2028-06-02')).toBe('ortsfest-2028')
  })

  it('Kurzname aus dem Titel', () => {
    expect(slugVorschlag('Osterfrühstück 2027')).toBe('osterfruehstueck-2027')
    expect(slugVorschlag('Kaffee-Stand beim Ortsfest!')).toBe('kaffee-stand-beim-ortsfest')
  })
})
