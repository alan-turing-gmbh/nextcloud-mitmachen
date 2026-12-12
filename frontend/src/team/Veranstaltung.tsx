import { useState, type FormEvent } from 'react'
import { Link, useParams } from 'react-router-dom'
import { api, ApiError } from '../api'
import { Feld, Meldung } from '../components/Feld'
import { LoadError, Loading } from '../components/Layout'
import { eventWhen, longDate, slot } from '../format'
import { T, TEAM } from '../texte'
import { useLoad } from '../useLoad'
import { feldFehler } from './fehler'
import type { FieldErrors, TeamEvent, TeamItem, TeamSignup } from './types'

export function useTeamEvent(id: string) {
  return useLoad(() => api<{ event: TeamEvent }>(`/team/events/${encodeURIComponent(id)}`).then((r) => r.event), [id])
}

export default function Veranstaltung() {
  const { id = '' } = useParams()
  const { state, reload } = useTeamEvent(id)

  if (state.status === 'loading') return <Loading />
  if (state.status === 'error') return <LoadError notFound={state.notFound} />
  const e = state.data

  return (
    <>
      <h1>{e.title}</h1>
      <p className="wann">{eventWhen(e.starts_at, e.ends_at)}</p>
      {e.location && <p>{e.location}</p>}
      <p>
        {TEAM.veranstaltung.adresse} <a href={`/v/${e.slug}`}>{e.url}</a>
      </p>
      {e.past && <Meldung art="gut" text={TEAM.veranstaltung.vorbei} />}

      <div className="knopfreihe">
        <Link className="knopf knopf-zweit" to={`/team/v/${e.id}/bearbeiten`}>{TEAM.veranstaltung.bearbeiten}</Link>
        {!e.external_url && (
          <Link className="knopf knopf-zweit" to={`/team/v/${e.id}/posten/neu`}>{TEAM.veranstaltung.postenNeu}</Link>
        )}
        <Link className="knopf knopf-zweit" to={`/team/v/${e.id}/aushang`}>{TEAM.veranstaltung.aushang}</Link>
        {!e.external_url && (
          <Link className="knopf knopf-zweit" to={`/team/v/${e.id}/liste`}>{TEAM.veranstaltung.liste}</Link>
        )}
        <Link className="knopf knopf-zweit" to={`/team/v/${e.id}/kopieren`}>{TEAM.veranstaltung.kopieren}</Link>
      </div>

      {e.external_url ? (
        <p>{TEAM.veranstaltung.extern} <a href={e.external_url}>{e.external_url}</a></p>
      ) : (
        <>
          <EsFehltNoch text={e.missing_text} />
          {e.items.map((item) => <Posten key={item.id} eventId={e.id} item={item} onChange={reload} />)}
        </>
      )}
    </>
  )
}

function EsFehltNoch({ text }: { text: string }) {
  const [kopiert, setKopiert] = useState(false)

  async function kopieren() {
    try {
      await navigator.clipboard.writeText(text)
    } catch {
      // Ältere Browser: Text markieren, dann kann man ihn selbst kopieren.
      const feld = document.getElementById('fehlt-text') as HTMLTextAreaElement | null
      feld?.select()
      document.execCommand?.('copy')
    }
    setKopiert(true)
    setTimeout(() => setKopiert(false), 3000)
  }

  return (
    <section className="kasten" aria-labelledby="fehlt-titel">
      <h2 id="fehlt-titel">{TEAM.veranstaltung.esFehltNoch}</h2>
      <Feld id="fehlt-text" label={TEAM.veranstaltung.textHilfe}>
        <textarea className="kopiertext" readOnly value={text} />
      </Feld>
      <button type="button" onClick={kopieren}>{TEAM.veranstaltung.kopierenKnopf}</button>
      <span role="status" className="leise">{kopiert ? ` ${TEAM.veranstaltung.kopiert}` : ''}</span>
    </section>
  )
}

function Posten({ eventId, item, onChange }: { eventId: number; item: TeamItem; onChange: () => void }) {
  const [eintragen, setEintragen] = useState(false)
  const zeit = slot(item.slot_starts_at, item.slot_ends_at)

  return (
    <section className="karte" aria-labelledby={`posten-${item.id}`}>
      <p className="art">{T.art[item.kind]}</p>
      <h2 id={`posten-${item.id}`}>{item.title}</h2>
      {zeit && <p className="wann">{zeit}</p>}
      <p className="stand">{item.stand}</p>
      {item.deadline && <p>{T.frist(longDate(item.deadline))}</p>}
      {!item.open && item.closed_reason && <p className="geschlossen">{T.geschlossen[item.closed_reason]}</p>}
      <p><Link to={`/team/v/${eventId}/posten/${item.id}`}>{TEAM.veranstaltung.postenBearbeiten}<span className="nur-vorleser">: {item.title}</span></Link></p>

      <h3>{TEAM.veranstaltung.zusagen}</h3>
      {item.signup_list.length === 0 ? (
        <p className="leise">{TEAM.veranstaltung.keineZusagen}</p>
      ) : (
        <ul className="zusagen-liste">
          {item.signup_list.map((s) => <Zusage key={s.id} s={s} item={item} onChange={onChange} />)}
        </ul>
      )}

      {eintragen ? (
        <Eintragen item={item} onDone={() => { setEintragen(false); onChange() }} onCancel={() => setEintragen(false)} />
      ) : (
        <button type="button" className="knopf-zweit" onClick={() => setEintragen(true)}>
          {TEAM.veranstaltung.eintragen}<span className="nur-vorleser">: {item.title}{zeit ? `, ${zeit}` : ''}</span>
        </button>
      )}
    </section>
  )
}

function Zusage({ s, item, onChange }: { s: TeamSignup; item: TeamItem; onChange: () => void }) {
  const [fragen, setFragen] = useState(false)
  const name = s.name ?? TEAM.veranstaltung.geloescht

  async function zuruecknehmen() {
    await api(`/team/signups/${s.id}`, { method: 'DELETE' })
    onChange()
  }

  return (
    <li>
      <div className="zeile">
        <span>
          <strong>{name}</strong> – {T.umfang(item.kind, s.count, item.unit)}
          {s.what && ` (${s.what})`}{' '}
          {s.by_team && <span className="marke">{TEAM.veranstaltung.vomTeam}</span>}
        </span>
        {!fragen && (
          <button type="button" className="link-knopf" onClick={() => setFragen(true)}>
            {TEAM.veranstaltung.zuruecknehmen}<span className="nur-vorleser">: {name}</span>
          </button>
        )}
      </div>
      {s.contact && (
        <div>
          {s.contact.includes('@') ? <a href={`mailto:${s.contact}`}>{s.contact}</a> : <a href={`tel:${s.contact.replace(/[^0-9+]/g, '')}`}>{s.contact}</a>}
          {s.consent_at && <span className="leise"> · {TEAM.veranstaltung.einwilligung(new Date(s.consent_at).toLocaleDateString('de-DE'))}</span>}
        </div>
      )}
      {s.message && <div>„{s.message}“</div>}
      {fragen && (
        <div className="kasten kasten-warn">
          <p>{TEAM.veranstaltung.wirklich(name)}</p>
          <div className="aktionen">
            <button type="button" onClick={zuruecknehmen}>{TEAM.veranstaltung.zuruecknehmen}</button>
            <button type="button" className="knopf-zweit" onClick={() => setFragen(false)}>{TEAM.veranstaltung.abbrechen}</button>
          </div>
        </div>
      )}
    </li>
  )
}

function Eintragen({ item, onDone, onCancel }: { item: TeamItem; onDone: () => void; onCancel: () => void }) {
  const [name, setName] = useState('')
  const [count, setCount] = useState('1')
  const [what, setWhat] = useState('')
  const [contact, setContact] = useState('')
  const [consent, setConsent] = useState(false)
  const [message, setMessage] = useState('')
  const [fehler, setFehler] = useState<FieldErrors>({})
  const [meldung, setMeldung] = useState<string | null>(null)
  const p = `e${item.id}`

  async function senden(ev: FormEvent) {
    ev.preventDefault()
    try {
      await api(`/team/items/${item.id}/signups`, {
        method: 'POST',
        body: { name, count: Number(count) || 1, what: what || null, contact: contact || null, consent, message: message || null },
      })
      onDone()
    } catch (err) {
      if (err instanceof ApiError && err.body.error === 'too_many') {
        setMeldung(T.fehler.zuViele(err.body.remaining as number))
      } else if (err instanceof ApiError && err.body.error === 'closed') {
        setMeldung(T.fehler.geschlossen)
      } else {
        const f = feldFehler(err)
        setFehler(f.felder)
        setMeldung(f.meldung)
      }
    }
  }

  return (
    <form onSubmit={senden} noValidate className="kasten">
      <h3>{TEAM.veranstaltung.eintragenTitel}</h3>
      <p className="leise">{TEAM.veranstaltung.eintragenHilfe}</p>
      <Meldung text={meldung} />
      <Feld id={`${p}-name`} label={T.formular.name} fehler={fehler.name}>
        <input type="text" value={name} onChange={(e) => setName(e.target.value)} maxLength={80} />
      </Feld>
      {item.kind !== 'team' && (
        <Feld id={`${p}-count`} label={T.formular.anzahl(item)} fehler={fehler.count}>
          <input type="number" min={1} value={count} onChange={(e) => setCount(e.target.value)} />
        </Feld>
      )}
      {item.kind === 'bring' && (
        <Feld id={`${p}-what`} label={T.formular.was}>
          <input type="text" value={what} onChange={(e) => setWhat(e.target.value)} maxLength={80} />
        </Feld>
      )}
      <Feld id={`${p}-contact`} label={item.kind === 'team' ? T.formular.kontaktPflicht : T.formular.kontakt} fehler={fehler.contact}>
        <input type="text" value={contact} onChange={(e) => setContact(e.target.value)} maxLength={120} />
      </Feld>
      {contact.trim() && (
        <div className="feld ankreuzen">
          <input id={`${p}-consent`} type="checkbox" checked={consent} onChange={(e) => setConsent(e.target.checked)} />
          <label htmlFor={`${p}-consent`}>{TEAM.veranstaltung.einwilligungTeam}</label>
          {fehler.consent && <span className="fehler">{fehler.consent}</span>}
        </div>
      )}
      <Feld id={`${p}-message`} label={T.formular.nachricht}>
        <textarea value={message} onChange={(e) => setMessage(e.target.value)} maxLength={1000} />
      </Feld>
      <div className="aktionen">
        <button type="submit">{TEAM.veranstaltung.eintragenKnopf}</button>
        <button type="button" className="knopf-zweit" onClick={onCancel}>{TEAM.veranstaltung.abbrechen}</button>
      </div>
    </form>
  )
}
