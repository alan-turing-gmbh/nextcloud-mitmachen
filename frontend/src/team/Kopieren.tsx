import { useState, type FormEvent } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { api } from '../api'
import { Feld, Meldung } from '../components/Feld'
import { LoadError, Loading } from '../components/Layout'
import { TEAM } from '../texte'
import { feldFehler } from './fehler'
import type { FieldErrors, TeamEvent } from './types'
import { useTeamEvent } from './Veranstaltung'

/** Vorschlag: 52 Wochen später – gleicher Wochentag (Ortsfest bleibt Freitag bis Sonntag). */
export function naechstesJahr(localStart: string): string {
  const [y, m, d] = localStart.slice(0, 10).split('-').map(Number)
  const datum = new Date(Date.UTC(y, m - 1, d + 364))
  return datum.toISOString().slice(0, 10)
}

export function slugMitJahr(slug: string, datum: string): string {
  return `${slug.replace(/-\d{4}$/, '')}-${datum.slice(0, 4)}`
}

export default function Kopieren() {
  const { id = '' } = useParams()
  const { state } = useTeamEvent(id)
  if (state.status === 'loading') return <Loading />
  if (state.status === 'error') return <LoadError notFound={state.notFound} />
  return <Formular e={state.data} />
}

function Formular({ e }: { e: TeamEvent }) {
  const navigate = useNavigate()
  const vorschlag = naechstesJahr(e.local.starts_at)
  const [datum, setDatum] = useState(vorschlag)
  const [slug, setSlug] = useState(slugMitJahr(e.slug, vorschlag))
  const [fehler, setFehler] = useState<FieldErrors>({})
  const [meldung, setMeldung] = useState<string | null>(null)

  async function kopieren(ev: FormEvent) {
    ev.preventDefault()
    try {
      const r = await api<{ event: TeamEvent }>(`/team/events/${e.id}/copy`, { method: 'POST', body: { start_date: datum, slug } })
      navigate(`/team/v/${r.event.id}`)
    } catch (err) {
      const f = feldFehler(err)
      setFehler(f.felder)
      setMeldung(f.meldung)
    }
  }

  return (
    <>
      <h1>{TEAM.kopie.titel}</h1>
      <p><strong>{e.title}</strong></p>
      <p>{TEAM.kopie.text}</p>
      <Meldung text={meldung} />
      <form onSubmit={kopieren} noValidate>
        <Feld id="start_date" label={TEAM.kopie.beginn} fehler={fehler.start_date}>
          <input type="date" value={datum} onChange={(ev) => { setDatum(ev.target.value); setSlug(slugMitJahr(e.slug, ev.target.value)) }} />
        </Feld>
        <Feld id="slug" label={TEAM.kopie.slug} hilfe={TEAM.formular.slugHilfe} fehler={fehler.slug}>
          <input type="text" value={slug} onChange={(ev) => setSlug(ev.target.value)} autoCapitalize="none" />
        </Feld>
        <button type="submit" className="knopf-breit">{TEAM.kopie.knopf}</button>
      </form>
      <p className="aktionen"><Link to={`/team/v/${e.id}`}>{TEAM.formular.abbrechen}</Link></p>
    </>
  )
}
