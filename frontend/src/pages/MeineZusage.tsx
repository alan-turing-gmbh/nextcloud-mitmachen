import { useEffect, useRef, useState } from 'react'
import { Link, useLocation, useParams } from 'react-router-dom'
import { api, ApiError } from '../api'
import { LoadError, Loading } from '../components/Layout'
import { Telefon } from '../components/Telefon'
import { eventWhen, slot } from '../format'
import { vergessen } from '../meineZusagen'
import { T } from '../texte'
import type { OwnSignup } from '../types'
import { useLoad } from '../useLoad'

type Ansicht = 'zeigen' | 'fragen' | 'zurueckgenommen'

/** Bestätigungsseite nach dem Zusagen und Ziel des Links in jeder E-Mail. */
export default function MeineZusage() {
  const { token = '' } = useParams()
  const location = useLocation()
  const neu = (location.state as { neu?: boolean; email?: boolean } | null) ?? {}
  const { state } = useLoad(() => api<{ signup: OwnSignup }>(`/signups/${encodeURIComponent(token)}`), [token])
  const [ansicht, setAnsicht] = useState<Ansicht>('zeigen')
  const [signup, setSignup] = useState<OwnSignup | null>(null)
  const [hinweis, setHinweis] = useState<string | null>(null)
  const [fehler, setFehler] = useState<string | null>(null)
  const hinweisRef = useRef<HTMLDivElement>(null)

  useEffect(() => {
    if (state.status === 'ok') setSignup(state.data.signup)
    if (state.status === 'error' && state.notFound) vergessen(token)
  }, [state, token])

  useEffect(() => {
    if (hinweis || fehler) hinweisRef.current?.focus()
  }, [hinweis, fehler, ansicht])

  if (state.status === 'loading') return <Loading />
  if (state.status === 'error' && state.notFound) {
    return (
      <>
        <h1>{T.bestaetigung.titel}</h1>
        <p>{T.bestaetigung.gibtEsNicht}</p>
        <p><Link to="/">{T.zurStartseite}</Link></p>
      </>
    )
  }
  if (state.status === 'error') return <LoadError notFound={false} />
  const s = signup ?? state.data.signup
  const zurVeranstaltung = (
    <Link to={`/v/${s.event.slug}`}>{T.bestaetigung.zurVeranstaltung(s.event.title)}</Link>
  )

  async function zuruecknehmen() {
    try {
      await api(`/signups/${encodeURIComponent(token)}`, { method: 'DELETE' })
      vergessen(token)
      setAnsicht('zurueckgenommen')
      setHinweis(T.bestaetigung.zurueckgenommen)
    } catch (e) {
      setFehler(e instanceof ApiError && e.status === 409 ? T.bestaetigung.nichtMehrMoeglich : T.fehler.netzwerk)
      setAnsicht('zeigen')
    }
  }

  async function kontaktLoeschen() {
    try {
      const r = await api<{ signup: OwnSignup }>(`/signups/${encodeURIComponent(token)}/forget-contact`, { method: 'POST' })
      setSignup(r.signup)
      setHinweis(T.bestaetigung.kontaktGeloescht)
    } catch {
      setFehler(T.fehler.netzwerk)
    }
  }

  if (ansicht === 'zurueckgenommen') {
    return (
      <>
        <h1>{T.bestaetigung.titel}</h1>
        <div ref={hinweisRef} tabIndex={-1} role="status" className="kasten kasten-gut">{hinweis}</div>
        <p>{zurVeranstaltung}</p>
        <Telefon nummer={s.event.phone} />
      </>
    )
  }

  if (ansicht === 'fragen') {
    return (
      <>
        <h1>{T.bestaetigung.wirklich}</h1>
        <Angaben s={s} />
        <div className="aktionen">
          <button type="button" onClick={zuruecknehmen}>{T.bestaetigung.jaZuruecknehmen}</button>
          <button type="button" className="knopf-zweit" onClick={() => setAnsicht('zeigen')}>
            {T.bestaetigung.nein}
          </button>
        </div>
      </>
    )
  }

  return (
    <>
      {neu.neu ? <h1>{T.bestaetigung.danke}</h1> : <h1>{T.bestaetigung.titel}</h1>}
      {(hinweis || fehler) && (
        <div ref={hinweisRef} tabIndex={-1} role={fehler ? 'alert' : 'status'}
          className={`kasten ${fehler ? 'kasten-warn' : 'kasten-gut'}`}>
          {fehler ?? hinweis}
        </div>
      )}
      <Angaben s={s} />
      {neu.neu && neu.email && <p>{T.bestaetigung.mailKommt}</p>}
      {s.item.kind === 'team' && <p>{T.bestaetigung.teamMeldetSich}</p>}
      {neu.neu && <p className="leise">{T.bestaetigung.merken}</p>}

      <p className="aktionen">{zurVeranstaltung}</p>

      {s.cancellable ? (
        <div className="aktionen">
          <button type="button" className="knopf-zweit" onClick={() => { setFehler(null); setHinweis(null); setAnsicht('fragen') }}>
            {T.bestaetigung.rueckgaengig}
          </button>
        </div>
      ) : (
        <p>{T.bestaetigung.nichtMehrMoeglich}</p>
      )}
      {s.contact && (
        <p><button type="button" className="link-knopf" onClick={kontaktLoeschen}>{T.bestaetigung.kontaktLoeschen}</button></p>
      )}
      <Telefon nummer={s.event.phone} />
    </>
  )
}

function Angaben({ s }: { s: OwnSignup }) {
  const zeit = slot(s.item.slot_starts_at, s.item.slot_ends_at)
  return (
    <div className="karte">
      <h2>{s.event.title}</h2>
      <dl className="angaben">
        <dt>{T.bestaetigung.wann}</dt>
        <dd>{zeit ?? eventWhen(s.event.starts_at, s.event.ends_at)}</dd>
        {s.event.location && (<><dt>{T.bestaetigung.ort}</dt><dd>{s.event.location}</dd></>)}
        <dt>{T.bestaetigung.umfang}</dt>
        <dd>{s.item.title}: {T.umfang(s.item.kind, s.count, s.item.unit)}</dd>
        {s.what && (<><dt>{T.bestaetigung.was}</dt><dd>{s.what}</dd></>)}
        <dt>{T.bestaetigung.name}</dt>
        <dd>{s.name}</dd>
        {s.contact && (<><dt>{T.bestaetigung.kontakt}</dt><dd>{s.contact}</dd></>)}
        {s.message && (<><dt>{T.bestaetigung.nachricht}</dt><dd>{s.message}</dd></>)}
      </dl>
    </div>
  )
}
