import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { alle } from '../meineZusagen'
import { event, item, mockApi, renderAt } from '../test/helpers'

afterEach(() => { vi.restoreAllMocks(); localStorage.clear() })

describe('Zusagen', () => {
  it('Name und Anzahl eingeben, zusagen, Bestätigung sehen', async () => {
    const user = userEvent.setup()
    const fetch = mockApi((url, init) => {
      if (url === '/api/items/1/signups') return { status: 201, body: { token: 'abc' } }
      if (url === '/api/signups/abc') {
        return { body: { signup: { name: 'Erika', count: 2, what: 'Apfelkuchen', message: null, contact: null,
          cancellable: true, item: { id: 1, kind: 'bring', title: 'Kuchen', unit: 'Kuchen', slot_starts_at: null, slot_ends_at: null },
          event: event() } } }
      }
      void init
      return { body: { event: event() } }
    })
    renderAt('/v/ortsfest/p/1')

    await user.type(await screen.findByLabelText('Ihr Name'), 'Erika')
    await user.click(screen.getByRole('button', { name: '+ Mehr' }))
    await user.type(screen.getByLabelText('Was genau? (freiwillig)'), 'Apfelkuchen')
    await user.click(screen.getByRole('button', { name: 'Verbindlich zusagen' }))

    expect(await screen.findByRole('heading', { name: 'Vielen Dank! Ihre Zusage ist eingetragen.' })).toBeInTheDocument()
    expect(screen.getByText('Kuchen: 2 Kuchen')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Zusage zurücknehmen' })).toBeInTheDocument()
    expect(screen.getByRole('link', { name: '030 123 456 78' })).toBeInTheDocument()

    const post = fetch.mock.calls.find(([u]) => u === '/api/items/1/signups')!
    expect(JSON.parse(post[1]!.body as string)).toMatchObject({ name: 'Erika', count: 2, what: 'Apfelkuchen', contact: null })
    expect(alle()).toEqual([{ token: 'abc', slug: 'ortsfest', label: 'Kuchen' }])
  })

  it('ohne Namen erscheint ein Hinweis, nichts wird gesendet', async () => {
    const user = userEvent.setup()
    const fetch = mockApi(() => ({ body: { event: event() } }))
    renderAt('/v/ortsfest/p/1')
    await user.click(await screen.findByRole('button', { name: 'Verbindlich zusagen' }))
    expect(screen.getByRole('alert')).toHaveTextContent('Bitte prüfen Sie Ihre Angaben.')
    expect(screen.getByLabelText('Ihr Name')).toHaveAttribute('aria-invalid', 'true')
    expect(fetch.mock.calls.filter(([u]) => String(u).includes('signups'))).toHaveLength(0)
  })

  it('wenn inzwischen weniger frei ist, wird die Anzahl angepasst', async () => {
    const user = userEvent.setup()
    mockApi((url) =>
      url.endsWith('/signups')
        ? { status: 409, body: { error: 'too_many', remaining: 1 } }
        : { body: { event: event() } },
    )
    renderAt('/v/ortsfest/p/1')
    await user.type(await screen.findByLabelText('Ihr Name'), 'Erika')
    await user.click(screen.getByRole('button', { name: '+ Mehr' }))
    await user.click(screen.getByRole('button', { name: 'Verbindlich zusagen' }))
    expect(await screen.findByRole('alert')).toHaveTextContent('Es sind nur noch 1 frei')
    expect(screen.getByLabelText(/Wie viele Kuchen/)).toHaveValue(1)
  })

  it('Im Team mitmachen: Kontakt und Einwilligung sind Pflicht', async () => {
    const user = userEvent.setup()
    mockApi(() => ({ body: { event: event({ items: [item({ kind: 'team', title: 'Vorbereitungsteam', target: null, remaining: null })] }) } }))
    renderAt('/v/ortsfest/p/1')
    await user.type(await screen.findByLabelText('Ihr Name'), 'Erika')
    expect(screen.queryByLabelText(/Wie viele/)).not.toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'Verbindlich zusagen' }))
    expect(screen.getByLabelText('E-Mail oder Telefon')).toHaveAttribute('aria-invalid', 'true')
  })

  it('Kontakt ohne Einwilligung wird nicht gesendet', async () => {
    const user = userEvent.setup()
    mockApi(() => ({ body: { event: event() } }))
    renderAt('/v/ortsfest/p/1')
    await user.type(await screen.findByLabelText('Ihr Name'), 'Erika')
    await user.click(screen.getByText('Nachricht oder Kontakt angeben (freiwillig)'))
    await user.type(screen.getByLabelText('E-Mail oder Telefon (freiwillig)'), 'erika@example.org')
    await user.click(screen.getByRole('button', { name: 'Verbindlich zusagen' }))
    expect(screen.getByText(/Bitte stimmen Sie zu/)).toBeInTheDocument()
  })
})
