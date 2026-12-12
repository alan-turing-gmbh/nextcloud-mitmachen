import { Link } from 'react-router-dom'
import { api } from '../api'
import { LoadError, Loading } from '../components/Layout'
import { eventWhen, shortDate, shortWhen } from '../format'
import { T } from '../texte'
import type { PublicEvent } from '../types'
import { useLoad } from '../useLoad'

export default function Start() {
  const { state } = useLoad(() => api<{ events: PublicEvent[] }>('/events'), [])
  // Aufrufe: Veranstaltungen mit Posten oder eigener Anmeldeseite. Alles andere steht im Kalender.
  const aufrufe = state.status === 'ok' ? state.data.events.filter((e) => e.external_url || e.items.length > 0) : []
  const naechste = state.status === 'ok' ? state.data.events.slice(0, 4) : []

  return (
    <>
      <h1>{T.start.titel}</h1>
      <p className="einleitung">{T.start.einleitung}</p>
      {state.status === 'loading' && <Loading />}
      {state.status === 'error' && <LoadError notFound={false} />}
      {state.status === 'ok' && aufrufe.length === 0 && <p>{T.start.keine}</p>}
      {state.status === 'ok' && (
        <ul className="karten">
          {aufrufe.map((e) => (
            <li key={e.slug} className="karte">
              <h2>{e.title}</h2>
              <p className="wann">{eventWhen(e.starts_at, e.ends_at)}</p>
              {e.external_url ? (
                <p>{T.start.externerLink}</p>
              ) : e.missing.length > 0 ? (
                <>
                  <p className="fehlt-titel">{T.veranstaltung.esFehltNoch}:</p>
                  <ul className="fehlt">
                    {e.missing.map((m) => <li key={m.item_id}>{m.text}</li>)}
                  </ul>
                </>
              ) : (
                <p>{T.start.allesDa}</p>
              )}
              <Link className="knopf" to={`/v/${e.slug}`}>
                {T.start.ansehen}<span className="nur-vorleser">: {e.title}</span>
              </Link>
            </li>
          ))}
        </ul>
      )}
      {state.status === 'ok' && (
        <section aria-labelledby="naechste-titel">
          <h2 id="naechste-titel">{T.startTermine.titel}</h2>
          {naechste.length > 0 && (
            <ul className="naechste">
              {naechste.map((e) => (
                <li key={e.slug}>
                  <span className="kal-kurzdatum">{shortDate(e.starts_at)}, {shortWhen(e.starts_at, e.ends_at)}</span>{' '}
                  <Link to={`/v/${e.slug}`}>{e.title}</Link>
                </li>
              ))}
            </ul>
          )}
          <Link className="knopf knopf-zweit knopf-breit" to="/kalender">{T.startTermine.alle}</Link>
        </section>
      )}
    </>
  )
}
