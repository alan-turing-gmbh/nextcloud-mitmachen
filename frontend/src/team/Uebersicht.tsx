import { Link } from 'react-router-dom'
import { api } from '../api'
import { LoadError, Loading } from '../components/Layout'
import { eventWhen } from '../format'
import { TEAM } from '../texte'
import { useLoad } from '../useLoad'
import type { TeamEventSummary } from './types'

export default function Uebersicht() {
  const { state } = useLoad(() => api<{ events: TeamEventSummary[] }>('/team/events'), [])

  if (state.status === 'loading') return <Loading />
  if (state.status === 'error') return <LoadError notFound={false} />
  const kommend = state.data.events.filter((e) => !e.past).reverse()
  const vergangen = state.data.events.filter((e) => e.past)

  return (
    <>
      <h1>{TEAM.titel}</h1>
      <Link className="knopf knopf-breit" to="/team/v/neu">{TEAM.liste.neu}</Link>

      <h2>{TEAM.liste.kommend}</h2>
      {kommend.length === 0 && <p>{TEAM.liste.keine}</p>}
      <ul className="karten">{kommend.map((e) => <Karte key={e.id} e={e} />)}</ul>

      {vergangen.length > 0 && (
        <details className="freiwillig">
          <summary>{TEAM.liste.vergangen} ({vergangen.length})</summary>
          <ul className="karten">{vergangen.map((e) => <Karte key={e.id} e={e} />)}</ul>
        </details>
      )}
    </>
  )
}

function Karte({ e }: { e: TeamEventSummary }) {
  return (
    <li className="karte">
      <h3><Link to={`/team/v/${e.id}`}>{e.title}</Link></h3>
      <p className="wann">{eventWhen(e.starts_at, e.ends_at)}</p>
      <p>
        {e.external_url ? TEAM.liste.extern : `${TEAM.liste.zusagen(e.signups)} · ${TEAM.liste.fehlt(e.missing.length)}`}
      </p>
    </li>
  )
}
