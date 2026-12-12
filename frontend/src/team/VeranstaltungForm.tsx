import { useEffect, useState, type FormEvent } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { api } from '../api'
import { Feld, Meldung } from '../components/Feld'
import { LoadError, Loading } from '../components/Layout'
import { TEAM } from '../texte'
import { useLoad } from '../useLoad'
import { feldFehler } from './fehler'
import type { FieldErrors, Member, TeamEvent } from './types'
import { useTeamEvent } from './Veranstaltung'

type Werte = {
  title: string; slug: string; starts_at: string; ends_at: string; location: string; description: string
  phone: string; external_url: string; contact_id: string; deputy_id: string
}

const leer: Werte = {
  title: '', slug: '', starts_at: '', ends_at: '', location: '', description: '',
  phone: '', external_url: '', contact_id: '', deputy_id: '',
}

function ausEvent(e: TeamEvent): Werte {
  return {
    title: e.title, slug: e.slug, starts_at: e.local.starts_at, ends_at: e.local.ends_at,
    location: e.location ?? '', description: e.description ?? '', phone: e.phone ?? '',
    external_url: e.external_url ?? '', contact_id: e.contact_id ? String(e.contact_id) : '',
    deputy_id: e.deputy_id ? String(e.deputy_id) : '',
  }
}

/** Kurzname aus dem Titel vorschlagen: „Kaffee-Stand beim Ortsfest“ → „kaffee-stand-beim-ortsfest“ */
export function slugVorschlag(titel: string) {
  return titel.toLowerCase()
    .replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss')
    .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 60)
}

export function NeueVeranstaltung() {
  return <Formular start={leer} />
}

export function VeranstaltungBearbeiten() {
  const { id = '' } = useParams()
  const { state } = useTeamEvent(id)
  if (state.status === 'loading') return <Loading />
  if (state.status === 'error') return <LoadError notFound={state.notFound} />
  return <Formular start={ausEvent(state.data)} id={state.data.id} />
}

function Formular({ start, id }: { start: Werte; id?: number }) {
  const navigate = useNavigate()
  const members = useLoad(() => api<{ members: Member[] }>('/team/members').then((r) => r.members), [])
  const [w, setW] = useState<Werte>(start)
  const [slugBerührt, setSlugBerührt] = useState(!!id)
  const [fehler, setFehler] = useState<FieldErrors>({})
  const [meldung, setMeldung] = useState<string | null>(null)
  const [loeschenFragen, setLoeschenFragen] = useState(false)

  useEffect(() => {
    if (!slugBerührt) setW((v) => ({ ...v, slug: slugVorschlag(v.title) }))
  }, [w.title, slugBerührt])

  const set = (k: keyof Werte) => (e: { target: { value: string } }) => setW({ ...w, [k]: e.target.value })

  async function speichern(ev: FormEvent) {
    ev.preventDefault()
    const body = {
      ...w,
      contact_id: w.contact_id ? Number(w.contact_id) : null,
      deputy_id: w.deputy_id ? Number(w.deputy_id) : null,
    }
    try {
      const r = await api<{ event: TeamEvent }>(id ? `/team/events/${id}` : '/team/events', { method: id ? 'PUT' : 'POST', body })
      navigate(`/team/v/${r.event.id}`)
    } catch (err) {
      const f = feldFehler(err)
      setFehler(f.felder)
      setMeldung(f.meldung)
    }
  }

  async function loeschen() {
    await api(`/team/events/${id}`, { method: 'DELETE' })
    navigate('/team')
  }

  const personen = members.state.status === 'ok' ? members.state.data : []

  return (
    <>
      <h1>{id ? TEAM.formular.bearbeitenTitel : TEAM.formular.neuTitel}</h1>
      <Meldung text={meldung} />
      <form onSubmit={speichern} noValidate>
        <Feld id="title" label={TEAM.formular.titel} hilfe={TEAM.formular.titelHilfe} fehler={fehler.title}>
          <input type="text" value={w.title} onChange={set('title')} />
        </Feld>
        <Feld id="slug" label={TEAM.formular.slug} hilfe={TEAM.formular.slugHilfe} fehler={fehler.slug}>
          <input type="text" value={w.slug} onChange={(e) => { setSlugBerührt(true); set('slug')(e) }} autoCapitalize="none" />
        </Feld>
        <div className="zwei-spalten">
          <Feld id="starts_at" label={TEAM.formular.beginn} fehler={fehler.starts_at}>
            <input type="datetime-local" value={w.starts_at} onChange={set('starts_at')} />
          </Feld>
          <Feld id="ends_at" label={TEAM.formular.ende} fehler={fehler.ends_at}>
            <input type="datetime-local" value={w.ends_at} onChange={set('ends_at')} />
          </Feld>
        </div>
        <Feld id="location" label={TEAM.formular.ort} fehler={fehler.location}>
          <input type="text" value={w.location} onChange={set('location')} />
        </Feld>
        <Feld id="description" label={TEAM.formular.beschreibung} fehler={fehler.description}>
          <textarea value={w.description} onChange={set('description')} />
        </Feld>
        <div className="zwei-spalten">
          <Feld id="contact_id" label={TEAM.formular.ansprechperson} hilfe={TEAM.formular.personHilfe}>
            <select value={w.contact_id} onChange={set('contact_id')}>
              <option value="">{TEAM.formular.niemand}</option>
              {personen.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}
            </select>
          </Feld>
          <Feld id="deputy_id" label={TEAM.formular.vertretung} hilfe={TEAM.formular.personHilfe}>
            <select value={w.deputy_id} onChange={set('deputy_id')}>
              <option value="">{TEAM.formular.niemand}</option>
              {personen.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}
            </select>
          </Feld>
        </div>
        <Feld id="phone" label={TEAM.formular.telefon} fehler={fehler.phone}>
          <input type="tel" value={w.phone} onChange={set('phone')} />
        </Feld>
        <Feld id="external_url" label={TEAM.formular.extern} hilfe={TEAM.formular.externHilfe} fehler={fehler.external_url}>
          <input type="url" value={w.external_url} onChange={set('external_url')} />
        </Feld>
        <button type="submit" className="knopf-breit">{TEAM.formular.speichern}</button>
      </form>

      <p className="aktionen"><Link to={id ? `/team/v/${id}` : '/team'}>{TEAM.formular.abbrechen}</Link></p>

      {id && (
        loeschenFragen ? (
          <div className="kasten kasten-warn">
            <p>{TEAM.formular.loeschenFrage}</p>
            <div className="aktionen">
              <button type="button" onClick={loeschen}>{TEAM.formular.loeschen}</button>
              <button type="button" className="knopf-zweit" onClick={() => setLoeschenFragen(false)}>{TEAM.formular.abbrechen}</button>
            </div>
          </div>
        ) : (
          <p><button type="button" className="link-knopf" onClick={() => setLoeschenFragen(true)}>{TEAM.formular.loeschen}</button></p>
        )
      )}
    </>
  )
}
