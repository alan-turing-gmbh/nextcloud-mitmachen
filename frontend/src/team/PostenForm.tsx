import { useState, type FormEvent } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { api } from '../api'
import { Feld, Meldung } from '../components/Feld'
import { LoadError, Loading } from '../components/Layout'
import { T, TEAM } from '../texte'
import type { Kind } from '../types'
import { feldFehler } from './fehler'
import type { FieldErrors, TeamItem } from './types'
import { useTeamEvent } from './Veranstaltung'

const ARTEN: Kind[] = ['attend', 'bring', 'help', 'team']

export default function PostenForm() {
  const { id = '', itemId } = useParams()
  const { state } = useTeamEvent(id)
  if (state.status === 'loading') return <Loading />
  if (state.status === 'error') return <LoadError notFound={state.notFound} />
  const item = itemId ? state.data.items.find((i) => String(i.id) === itemId) : undefined
  if (itemId && !item) return <LoadError notFound />
  return <Formular eventId={state.data.id} item={item} />
}

function Formular({ eventId, item }: { eventId: number; item?: TeamItem }) {
  const navigate = useNavigate()
  const [kind, setKind] = useState<Kind>(item?.kind ?? 'bring')
  const [title, setTitle] = useState(item?.title ?? '')
  const [hint, setHint] = useState(item?.hint ?? '')
  const [target, setTarget] = useState(item?.target ? String(item.target) : '')
  const [unit, setUnit] = useState(item?.kind === 'bring' ? item.unit ?? '' : '')
  const [von, setVon] = useState(item?.local.slot_starts_at ?? '')
  const [bis, setBis] = useState(item?.local.slot_ends_at ?? '')
  const [frist, setFrist] = useState(item?.local.deadline ?? '')
  const [fehler, setFehler] = useState<FieldErrors>({})
  const [meldung, setMeldung] = useState<string | null>(null)
  const [loeschenFragen, setLoeschenFragen] = useState(false)
  const zurueck = `/team/v/${eventId}`

  async function speichern(ev: FormEvent) {
    ev.preventDefault()
    const body = {
      kind, title, hint: hint || null,
      target: kind === 'team' || !target ? null : Number(target),
      unit: kind === 'bring' ? unit || null : null,
      slot_starts_at: von || null, slot_ends_at: bis || null, deadline: frist || null,
    }
    try {
      await api(item ? `/team/items/${item.id}` : `/team/events/${eventId}/items`, { method: item ? 'PUT' : 'POST', body })
      navigate(zurueck)
    } catch (err) {
      const f = feldFehler(err)
      setFehler(f.felder)
      setMeldung(f.meldung)
    }
  }

  async function loeschen() {
    await api(`/team/items/${item!.id}`, { method: 'DELETE' })
    navigate(zurueck)
  }

  return (
    <>
      <h1>{item ? TEAM.posten.bearbeitenTitel : TEAM.posten.neuTitel}</h1>
      <Meldung text={meldung} />
      <form onSubmit={speichern} noValidate>
        <fieldset>
          <legend>{TEAM.posten.art}</legend>
          <div className="wahl">
            {ARTEN.map((k) => (
              <label key={k}>
                <input type="radio" name="kind" value={k} checked={kind === k} onChange={() => setKind(k)} />
                <span><strong>{T.art[k]}</strong><br />{TEAM.posten.artHilfe[k]}</span>
              </label>
            ))}
          </div>
        </fieldset>
        <Feld id="title" label={TEAM.posten.titel} fehler={fehler.title}>
          <input type="text" value={title} onChange={(e) => setTitle(e.target.value)} />
        </Feld>
        <Feld id="hint" label={TEAM.posten.hinweis}>
          <textarea value={hint} onChange={(e) => setHint(e.target.value)} />
        </Feld>
        {kind !== 'team' && (
          <div className="zwei-spalten">
            <Feld id="target" label={kind === 'bring' ? TEAM.posten.ziel : TEAM.posten.zielPersonen}
              hilfe={TEAM.posten.zielHilfe} fehler={fehler.target}>
              <input type="number" min={1} value={target} onChange={(e) => setTarget(e.target.value)} />
            </Feld>
            {kind === 'bring' && (
              <Feld id="unit" label={TEAM.posten.einheit} hilfe={TEAM.posten.einheitHilfe}>
                <input type="text" value={unit} onChange={(e) => setUnit(e.target.value)} />
              </Feld>
            )}
          </div>
        )}
        {kind === 'help' && (
          <div className="zwei-spalten">
            <Feld id="slot_starts_at" label={TEAM.posten.von} fehler={fehler.slot_starts_at}>
              <input type="datetime-local" value={von} onChange={(e) => setVon(e.target.value)} />
            </Feld>
            <Feld id="slot_ends_at" label={TEAM.posten.bis} fehler={fehler.slot_ends_at}>
              <input type="datetime-local" value={bis} onChange={(e) => setBis(e.target.value)} />
            </Feld>
          </div>
        )}
        <Feld id="deadline" label={TEAM.posten.frist} hilfe={TEAM.posten.fristHilfe} fehler={fehler.deadline}>
          <input type="datetime-local" value={frist} onChange={(e) => setFrist(e.target.value)} />
        </Feld>
        <button type="submit" className="knopf-breit">{TEAM.posten.speichern}</button>
      </form>
      <p className="aktionen"><Link to={zurueck}>{TEAM.formular.abbrechen}</Link></p>

      {item && (
        loeschenFragen ? (
          <div className="kasten kasten-warn">
            <p>{TEAM.posten.loeschenFrage(item.signup_list.length)}</p>
            <div className="aktionen">
              <button type="button" onClick={loeschen}>{TEAM.posten.loeschen}</button>
              <button type="button" className="knopf-zweit" onClick={() => setLoeschenFragen(false)}>{TEAM.formular.abbrechen}</button>
            </div>
          </div>
        ) : (
          <p><button type="button" className="link-knopf" onClick={() => setLoeschenFragen(true)}>{TEAM.posten.loeschen}</button></p>
        )
      )}
    </>
  )
}
