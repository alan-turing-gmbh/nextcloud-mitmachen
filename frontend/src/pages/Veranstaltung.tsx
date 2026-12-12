import { Link, useParams } from 'react-router-dom'
import { api } from '../api'
import { LoadError, Loading } from '../components/Layout'
import { Telefon } from '../components/Telefon'
import { deadline, eventWhen, slot } from '../format'
import { fuerVeranstaltung } from '../meineZusagen'
import { T } from '../texte'
import type { Item, PublicEvent } from '../types'
import { useLoad } from '../useLoad'

export default function Veranstaltung() {
  const { slug = '' } = useParams()
  const { state } = useLoad(() => api<{ event: PublicEvent }>(`/events/${encodeURIComponent(slug)}`), [slug])

  if (state.status === 'loading') return <Loading />
  if (state.status === 'error') return <LoadError notFound={state.notFound} />
  const e = state.data.event
  const vorbei = new Date(e.ends_at).getTime() < Date.now()

  return (
    <>
      <h1>{e.title}</h1>
      <p className="wann">{eventWhen(e.starts_at, e.ends_at)}</p>
      {e.location && <p>{e.location}</p>}
      {e.description && <p>{e.description}</p>}

      {vorbei && e.items.length === 0 ? (
        <div className="kasten"><p>{T.veranstaltung.vorbei}</p></div>
      ) : !e.external_url && e.items.length === 0 ? (
        <div className="kasten"><p>{T.veranstaltung.ohneAnmeldung}</p></div>
      ) : e.external_url ? (
        <div className="kasten">
          <p>{T.veranstaltung.externHinweis}</p>
          <a className="knopf knopf-breit" href={e.external_url} rel="noopener noreferrer">
            {T.veranstaltung.externAnmelden}
          </a>
        </div>
      ) : (
        <>
          {vorbei ? (
            <div className="kasten"><p>{T.veranstaltung.vorbei}</p></div>
          ) : (
          <section className="kasten" aria-labelledby="fehlt-titel">
            <h2 id="fehlt-titel">{T.veranstaltung.esFehltNoch}</h2>
            {e.missing.length === 0 ? (
              <p>{T.veranstaltung.allesDa}</p>
            ) : (
              <ul className="fehlt">
                {e.missing.map((m) => (
                  <li key={m.item_id}>
                    <Link to={`/v/${e.slug}/p/${m.item_id}`}>{m.text}</Link>
                  </li>
                ))}
              </ul>
            )}
          </section>
          )}

          <MeineZusagen slug={e.slug} />

          <h2>{T.veranstaltung.allePosten}</h2>
          <ul className="karten">
            {e.items.map((item) => <Posten key={item.id} item={item} slug={e.slug} />)}
          </ul>
        </>
      )}

      <Telefon nummer={e.phone} />
      <p><Link to="/kalender">{T.veranstaltung.zumKalender}</Link></p>
      <p><Link to="/">{T.zurStartseite}</Link></p>
    </>
  )
}

function Posten({ item, slug }: { item: Item; slug: string }) {
  const zeit = slot(item.slot_starts_at, item.slot_ends_at)
  return (
    <li className="karte">
      <p className="art">{T.art[item.kind]}</p>
      <h3>{item.title}</h3>
      {zeit && <p className="wann">{zeit}</p>}
      {item.hint && <p>{item.hint}</p>}
      <p className="stand">{T.stand(item)}</p>
      {item.whats.length > 0 && (
        <p>
          {T.schonZugesagt}{' '}
          {item.whats.map((w) => (w.count > 1 ? `${w.what} (${w.count})` : w.what)).join(', ')}
        </p>
      )}
      {item.deadline && item.open && <p>{T.frist(deadline(item.deadline))}</p>}
      {item.open ? (
        <Link className="knopf knopf-breit" to={`/v/${slug}/p/${item.id}`}>
          {T.knopf[item.kind]}
          <span className="nur-vorleser">: {item.title}{zeit ? `, ${zeit}` : ''}</span>
        </Link>
      ) : (
        <p className="geschlossen">{T.geschlossen[item.closed_reason ?? 'past']}</p>
      )}
    </li>
  )
}

function MeineZusagen({ slug }: { slug: string }) {
  const meine = fuerVeranstaltung(slug)
  if (meine.length === 0) return null
  return (
    <section aria-labelledby="meine-titel">
      <h2 id="meine-titel">{T.veranstaltung.ihreZusagen}</h2>
      <ul>
        {meine.map((m) => (
          <li key={m.token}>
            <Link to={`/z/${m.token}`}>{T.veranstaltung.zusageAnsehen(m.label)}</Link>
          </li>
        ))}
      </ul>
    </section>
  )
}
