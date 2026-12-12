import { Link, useParams } from 'react-router-dom'
import { LoadError, Loading } from '../components/Layout'
import { eventWhen, slot } from '../format'
import { T, TEAM } from '../texte'
import { useTeamEvent } from './Veranstaltung'

function Druckleiste({ id }: { id: number }) {
  return (
    <div className="aktionen nicht-drucken">
      <button type="button" onClick={() => window.print()}>{TEAM.druck.drucken}</button>
      <Link to={`/team/v/${id}`}>{TEAM.formular.abbrechen}</Link>
    </div>
  )
}

/** A4-Aushang: offene Posten, QR-Code, Adresse und Telefonnummer. */
export function Aushang() {
  const { id = '' } = useParams()
  const { state } = useTeamEvent(id)
  if (state.status === 'loading') return <Loading />
  if (state.status === 'error') return <LoadError notFound={state.notFound} />
  const e = state.data
  const adresse = e.url.replace(/^https?:\/\//, '')

  return (
    <>
      <Druckleiste id={e.id} />
      <article className="aushang">
        <p className="gross">{T.gemeinde}</p>
        <p className="gross"><strong>{TEAM.druck.machMit}</strong></p>
        <h1>{e.title}</h1>
        <p className="gross">{eventWhen(e.starts_at, e.ends_at)}</p>
        {e.location && <p className="gross">{e.location}</p>}
        {!e.external_url && (
          e.missing.length > 0 ? (
            <>
              <h2>{TEAM.druck.esFehltNoch}</h2>
              <ul>{e.missing.map((m) => <li key={m}>{m}</li>)}</ul>
            </>
          ) : (
            <p className="gross">{TEAM.druck.allesDa}</p>
          )
        )}
        <p className="gross">{TEAM.druck.qrHilfe}</p>
        <img className="qr" src={`/api/qr/${e.slug}`} alt={adresse} />
        <p className="adresse">{adresse}</p>
        {e.phone && <p className="gross">{TEAM.druck.oderAnrufen} <strong>{e.phone}</strong></p>}
      </article>
    </>
  )
}

/** Teilnehmer- und Helferliste zum Abhaken. */
export function Liste() {
  const { id = '' } = useParams()
  const { state } = useTeamEvent(id)
  if (state.status === 'loading') return <Loading />
  if (state.status === 'error') return <LoadError notFound={state.notFound} />
  const e = state.data
  const jetzt = new Date().toLocaleString('de-DE', { timeZone: 'Europe/Berlin', dateStyle: 'medium', timeStyle: 'short' })

  return (
    <>
      <Druckleiste id={e.id} />
      <h1>{TEAM.druck.liste}: {e.title}</h1>
      <p>{eventWhen(e.starts_at, e.ends_at)}{e.location ? ` · ${e.location}` : ''}</p>
      <p className="leise">{TEAM.druck.stand(jetzt)}</p>

      {e.items.map((item) => {
        const zeit = slot(item.slot_starts_at, item.slot_ends_at)
        const summe = item.signup_list.reduce((n, s) => n + s.count, 0)
        // Leere Zeilen für offene Plätze, damit die Liste auch als Eintragezettel dient
        const leer = item.open ? Math.min(item.remaining ?? 3, 10) : 0
        return (
          <section key={item.id}>
            <h2>{item.title}{zeit ? `, ${zeit}` : ''}</h2>
            <p>{item.stand}</p>
            {item.signup_list.length === 0 && leer === 0 ? (
              <p className="leise">{TEAM.druck.leer}</p>
            ) : (
              <div className="tabelle-scroll">
                <table className="abhaken">
                  <thead>
                    <tr>
                      <th scope="col">{TEAM.druck.haken}</th>
                      <th scope="col">{TEAM.druck.name}</th>
                      <th scope="col">{TEAM.druck.anzahl}</th>
                      {item.kind === 'bring' && <th scope="col">{TEAM.druck.was}</th>}
                      <th scope="col">{TEAM.druck.kontakt}</th>
                      <th scope="col">{TEAM.druck.nachricht}</th>
                    </tr>
                  </thead>
                  <tbody>
                    {item.signup_list.map((s) => (
                      <tr key={s.id}>
                        <td className="haken">☐</td>
                        <td>{s.name ?? TEAM.veranstaltung.geloescht}</td>
                        <td>{s.count}</td>
                        {item.kind === 'bring' && <td>{s.what}</td>}
                        <td>{s.contact}</td>
                        <td>{s.message}</td>
                      </tr>
                    ))}
                    {Array.from({ length: leer }, (_, i) => (
                      <tr key={`leer-${i}`} className="leerzeile">
                        <td className="haken">☐</td><td /><td />{item.kind === 'bring' && <td />}<td /><td />
                      </tr>
                    ))}
                  </tbody>
                  <tfoot>
                    <tr>
                      <td />
                      <th scope="row">{TEAM.veranstaltung.summe(summe)}</th>
                      <td colSpan={item.kind === 'bring' ? 4 : 3} />
                    </tr>
                  </tfoot>
                </table>
              </div>
            )}
          </section>
        )
      })}
    </>
  )
}
