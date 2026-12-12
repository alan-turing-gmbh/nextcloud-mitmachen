import { createContext, useContext, useState, type FormEvent } from 'react'
import { Link, Outlet, useNavigate } from 'react-router-dom'
import { api } from '../api'
import { Feld, Meldung } from '../components/Feld'
import { LoadError, Loading } from '../components/Layout'
import { TEAM } from '../texte'
import { useLoad } from '../useLoad'
import type { Member } from './types'

const MemberContext = createContext<Member | null>(null)
export const useMember = () => useContext(MemberContext)!

/** Zeigt den Team-Bereich nur angemeldeten Teammitgliedern, sonst die Anmeldung. */
export function TeamGate() {
  const { state, reload } = useLoad(
    () =>
      api<{ member: Member }>('/team/me')
        .then((r) => r.member)
        .catch((e) => (e?.status === 401 ? null : Promise.reject(e))),
    [],
  )
  const navigate = useNavigate()

  if (state.status === 'loading') return <Loading />
  if (state.status === 'error') return <LoadError notFound={false} />
  if (!state.data) return <Login />

  async function abmelden() {
    await api('/team/session', { method: 'DELETE' }).catch(() => undefined)
    navigate('/team')
    reload()
  }

  return (
    <MemberContext.Provider value={state.data}>
      <nav className="team-leiste nicht-drucken" aria-label={TEAM.titel}>
        <Link to="/team">{TEAM.uebersicht}</Link>
        <Link to="/team/mitglieder">{TEAM.mitglieder}</Link>
        <span className="leise">{TEAM.angemeldetAls(state.data.name)}</span>
        <button type="button" className="link-knopf" onClick={abmelden}>{TEAM.abmelden}</button>
      </nav>
      <Outlet />
    </MemberContext.Provider>
  )
}

export function Login() {
  const [email, setEmail] = useState('')
  const [gesendet, setGesendet] = useState(false)
  const [fehler, setFehler] = useState<string | null>(null)

  async function senden(e: FormEvent) {
    e.preventDefault()
    if (!email.trim()) return setFehler(TEAM.fehler.feld('email', 'required'))
    try {
      await api('/team/login', { method: 'POST', body: { email: email.trim() } })
      setGesendet(true)
    } catch {
      setFehler(TEAM.fehler.netzwerk)
    }
  }

  return (
    <>
      <h1>{TEAM.login.titel}</h1>
      {gesendet ? (
        <Meldung art="gut" text={TEAM.login.gesendet} />
      ) : (
        <form onSubmit={senden} noValidate>
          <p>{TEAM.login.text}</p>
          <Feld id="email" label={TEAM.login.email} fehler={fehler ?? undefined}>
            <input type="email" autoComplete="email" value={email} onChange={(e) => setEmail(e.target.value)} />
          </Feld>
          <button type="submit" className="knopf-breit">{TEAM.login.senden}</button>
        </form>
      )}
    </>
  )
}
