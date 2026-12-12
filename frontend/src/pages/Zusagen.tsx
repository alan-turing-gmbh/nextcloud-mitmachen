import { useRef, useState, type FormEvent } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { api, ApiError } from '../api'
import { LoadError, Loading } from '../components/Layout'
import { Telefon } from '../components/Telefon'
import { slot } from '../format'
import { merken } from '../meineZusagen'
import { T } from '../texte'
import type { Item, PublicEvent } from '../types'
import { useLoad } from '../useLoad'

type Fehler = Partial<Record<'name' | 'count' | 'what' | 'message' | 'contact' | 'consent', string>>

export default function Zusagen() {
  const { slug = '', itemId = '' } = useParams()
  const { state } = useLoad(() => api<{ event: PublicEvent }>(`/events/${encodeURIComponent(slug)}`), [slug])

  if (state.status === 'loading') return <Loading />
  if (state.status === 'error') return <LoadError notFound={state.notFound} />
  const event = state.data.event
  const item = event.items.find((i) => String(i.id) === itemId)
  if (!item) return <LoadError notFound />

  return <Formular event={event} item={item} />
}

/** Bei Teilnehmen, Helfen und Mitbringen mit Zielmenge wird die Anzahl abgefragt. */
function fragtAnzahl(item: Item) {
  return item.kind === 'attend' || item.kind === 'help' || (item.kind === 'bring' && item.target !== null)
}

function Formular({ event, item }: { event: PublicEvent; item: Item }) {
  const navigate = useNavigate()
  const [name, setName] = useState('')
  const [count, setCount] = useState(1)
  const [what, setWhat] = useState('')
  const [message, setMessage] = useState('')
  const [contact, setContact] = useState('')
  const [consent, setConsent] = useState(false)
  const [website, setWebsite] = useState('')
  const [fehler, setFehler] = useState<Fehler>({})
  const [meldung, setMeldung] = useState<string | null>(null)
  const [rest, setRest] = useState<number | null>(item.remaining)
  const [geschlossen, setGeschlossen] = useState(!item.open)
  const [sendet, setSendet] = useState(false)
  const meldungRef = useRef<HTMLDivElement>(null)

  const istTeam = item.kind === 'team'
  const max = Math.min(rest ?? 100, 100)
  const zeit = slot(item.slot_starts_at, item.slot_ends_at)

  function zeigeMeldung(text: string) {
    setMeldung(text)
    // Nach dem Rendern zur Meldung springen, damit sie gelesen wird.
    setTimeout(() => meldungRef.current?.focus(), 0)
  }

  async function absenden(e: FormEvent) {
    e.preventDefault()
    const f: Fehler = {}
    if (!name.trim()) f.name = T.fehler.required
    if (istTeam && !contact.trim()) f.contact = T.fehler.required
    if (contact.trim() && !consent) f.consent = T.fehler.consent
    setFehler(f)
    if (Object.keys(f).length > 0) return zeigeMeldung(T.fehler.allgemein)

    setSendet(true)
    setMeldung(null)
    try {
      const body = {
        name: name.trim(),
        count: fragtAnzahl(item) ? count : 1,
        what: item.kind === 'bring' ? what.trim() || null : null,
        message: message.trim() || null,
        contact: contact.trim() || null,
        consent: contact.trim() ? consent : false,
        website,
      }
      const { token } = await api<{ token: string }>(`/items/${item.id}/signups`, { method: 'POST', body })
      merken({ token, slug: event.slug, label: `${item.title}${zeit ? `, ${zeit}` : ''}` })
      navigate(`/z/${token}`, { state: { neu: true, email: contact.includes('@') } })
    } catch (err) {
      setSendet(false)
      if (!(err instanceof ApiError)) return zeigeMeldung(T.fehler.netzwerk)
      const b = err.body as { error?: string; remaining?: number; fields?: Record<string, string[]> }
      if (b.error === 'too_many' && typeof b.remaining === 'number') {
        setRest(b.remaining)
        setCount(Math.max(1, b.remaining))
        return zeigeMeldung(T.fehler.zuViele(b.remaining))
      }
      if (b.error === 'closed' || b.error === 'not_found') {
        setGeschlossen(true)
        return zeigeMeldung(T.fehler.geschlossen)
      }
      if (b.fields) {
        const ff: Fehler = {}
        for (const [k, codes] of Object.entries(b.fields)) {
          const code = codes[0] as keyof typeof T.fehler
          ff[k as keyof Fehler] = typeof T.fehler[code] === 'string' ? (T.fehler[code] as string) : T.fehler.invalid
        }
        setFehler(ff)
      }
      zeigeMeldung(T.fehler.allgemein)
    }
  }

  const meldungBox = meldung && (
    <div ref={meldungRef} tabIndex={-1} role="alert" className="kasten kasten-warn">
      {meldung}
    </div>
  )

  if (geschlossen) {
    return (
      <>
        <h1>{item.title}</h1>
        {meldungBox}
        <p className="geschlossen">{T.geschlossen[item.closed_reason ?? 'full']}</p>
        <p><Link to={`/v/${event.slug}`}>{T.bestaetigung.zurVeranstaltung(event.title)}</Link></p>
        <Telefon nummer={event.phone} />
      </>
    )
  }

  const kontaktFelder = (
    <>
      <div className="feld">
        <label htmlFor="contact">{istTeam ? T.formular.kontaktPflicht : T.formular.kontakt}</label>
        <span className="hilfe" id="contact-hilfe">
          {istTeam ? T.formular.kontaktHilfeTeam : T.formular.kontaktHilfe}
        </span>
        <input
          id="contact" type="text" inputMode="email" autoComplete="email" maxLength={120}
          value={contact} onChange={(e) => setContact(e.target.value)}
          aria-invalid={!!fehler.contact} aria-describedby={fehler.contact ? 'contact-hilfe contact-fehler' : 'contact-hilfe'}
          required={istTeam}
        />
        {fehler.contact && <span className="fehler" id="contact-fehler">{fehler.contact}</span>}
      </div>
      {(contact.trim() !== '' || istTeam) && (
        <div className="feld">
          <div className="ankreuzen">
            <input
              id="consent" type="checkbox" checked={consent} onChange={(e) => setConsent(e.target.checked)}
              aria-invalid={!!fehler.consent} aria-describedby={fehler.consent ? 'consent-fehler' : undefined}
            />
            <label htmlFor="consent">{T.formular.einwilligung}</label>
          </div>
          {fehler.consent && <span className="fehler" id="consent-fehler">{fehler.consent}</span>}
        </div>
      )}
      <div className="feld">
        <label htmlFor="message">{T.formular.nachricht}</label>
        <span className="hilfe" id="message-hilfe">{T.formular.nachrichtHilfe}</span>
        <textarea
          id="message" maxLength={1000} value={message} onChange={(e) => setMessage(e.target.value)}
          aria-describedby="message-hilfe"
        />
      </div>
    </>
  )

  return (
    <>
      <p className="art">{event.title}</p>
      <h1>{T.formular.titel[item.kind]}</h1>
      <p className="wann">{item.title}{zeit ? `, ${zeit}` : ''}</p>
      {item.hint && <p>{item.hint}</p>}
      {meldungBox}

      <form onSubmit={absenden} noValidate>
        <p className="leise">{T.formular.pflichtHinweis}</p>

        <div className="feld">
          <label htmlFor="name">{T.formular.name}</label>
          <span className="hilfe" id="name-hilfe">{T.formular.nameHilfe}</span>
          <input
            id="name" type="text" autoComplete="name" maxLength={80} required
            value={name} onChange={(e) => setName(e.target.value)}
            aria-invalid={!!fehler.name} aria-describedby={fehler.name ? 'name-hilfe name-fehler' : 'name-hilfe'}
          />
          {fehler.name && <span className="fehler" id="name-fehler">{fehler.name}</span>}
        </div>

        {fragtAnzahl(item) && (
          <div className="feld">
            <label htmlFor="count">{T.formular.anzahl(item)}</label>
            {rest !== null && <span className="hilfe" id="count-hilfe">{T.formular.nochFrei(rest, item)}</span>}
            <div className="zahl">
              <button type="button" className="knopf-zweit" onClick={() => setCount(Math.max(1, count - 1))}
                disabled={count <= 1}>{T.formular.weniger}</button>
              <input
                id="count" type="number" inputMode="numeric" min={1} max={max} value={count}
                onChange={(e) => setCount(Math.max(1, Math.min(max, Number(e.target.value) || 1)))}
                aria-describedby={rest !== null ? 'count-hilfe' : undefined} aria-invalid={!!fehler.count}
              />
              <button type="button" className="knopf-zweit" onClick={() => setCount(Math.min(max, count + 1))}
                disabled={count >= max}>{T.formular.mehr}</button>
            </div>
            {fehler.count && <span className="fehler">{fehler.count}</span>}
          </div>
        )}

        {item.kind === 'bring' && (
          <div className="feld">
            <label htmlFor="what">{T.formular.was}</label>
            <span className="hilfe" id="what-hilfe">{T.formular.wasHilfe}</span>
            <input id="what" type="text" maxLength={80} value={what} onChange={(e) => setWhat(e.target.value)}
              aria-describedby="what-hilfe" />
          </div>
        )}

        {istTeam ? kontaktFelder : (
          <details className="freiwillig" open={!!(fehler.contact || fehler.consent) || undefined}>
            <summary>{T.formular.freiwillig}</summary>
            {kontaktFelder}
          </details>
        )}

        <div className="falle" aria-hidden="true">
          <label htmlFor="website">{T.formular.falle}</label>
          <input id="website" type="text" tabIndex={-1} autoComplete="off" value={website}
            onChange={(e) => setWebsite(e.target.value)} />
        </div>

        <button type="submit" className="knopf-breit" disabled={sendet}>
          {sendet ? T.formular.senden : T.formular.absenden}
        </button>
      </form>

      <p className="aktionen"><Link to={`/v/${event.slug}`}>{T.zurueck}</Link></p>
      <Telefon nummer={event.phone} />
    </>
  )
}
