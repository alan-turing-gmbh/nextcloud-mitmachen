import { useState } from 'react'
import { useNavigate, useSearchParams } from 'react-router-dom'
import { api } from '../api'
import { Meldung } from '../components/Feld'
import { TEAM } from '../texte'

/**
 * Ziel des Anmeldelinks. Die Anmeldung passiert erst nach einem Tipp – so
 * lösen Link-Vorschauen in E-Mail-Programmen sie nicht versehentlich aus.
 */
export default function Anmelden() {
  const [params] = useSearchParams()
  const navigate = useNavigate()
  const [fehler, setFehler] = useState<string | null>(null)

  async function anmelden() {
    try {
      await api('/team/session', { method: 'POST', body: { token: params.get('token') ?? '' } })
      navigate('/team', { replace: true })
    } catch {
      setFehler(TEAM.login.ungueltig)
    }
  }

  return (
    <>
      <h1>{TEAM.login.einloesenTitel}</h1>
      <Meldung text={fehler} />
      {fehler ? (
        <a className="knopf knopf-breit" href="/team">{TEAM.login.neuerLink}</a>
      ) : (
        <>
          <p>{TEAM.login.einloesenText}</p>
          <button type="button" className="knopf-breit" onClick={anmelden}>{TEAM.login.einloesen}</button>
        </>
      )}
    </>
  )
}
