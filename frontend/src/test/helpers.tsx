import { render } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { vi } from 'vitest'
import type { Item, PublicEvent } from '../types'
import MeineZusage from '../pages/MeineZusage'
import Veranstaltung from '../pages/Veranstaltung'
import Zusagen from '../pages/Zusagen'

export function item(over: Partial<Item> = {}): Item {
  return {
    id: 1, kind: 'bring', title: 'Kuchen', hint: null, target: 12, unit: 'Kuchen',
    slot_starts_at: null, slot_ends_at: null, deadline: null,
    taken: 4, signups: 3, remaining: 8, open: true, closed_reason: null, whats: [],
    ...over,
  }
}

export function event(over: Partial<PublicEvent> = {}): PublicEvent {
  return {
    slug: 'ortsfest', title: 'Kaffee-Stand beim Ortsfest',
    starts_at: '2027-06-04T12:00:00Z', ends_at: '2027-06-06T16:00:00Z',
    location: 'Festwiese', description: null, phone: '030 123 456 78', external_url: null,
    items: [item()], missing: [{ item_id: 1, text: '8 Kuchen' }],
    ...over,
  }
}

type Handler = (url: string, init?: RequestInit) => { status?: number; body: unknown }

/** fetch durch eine Funktion ersetzen; gibt den Mock zurück, um Aufrufe zu prüfen. */
export function mockApi(handler: Handler) {
  return vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
    const { status = 200, body } = handler(String(input), init)
    return new Response(JSON.stringify(body), { status })
  })
}

export function renderAt(path: string) {
  return render(
    <MemoryRouter initialEntries={[path]}>
      <Routes>
        <Route path="/v/:slug" element={<Veranstaltung />} />
        <Route path="/v/:slug/p/:itemId" element={<Zusagen />} />
        <Route path="/z/:token" element={<MeineZusage />} />
      </Routes>
    </MemoryRouter>,
  )
}
