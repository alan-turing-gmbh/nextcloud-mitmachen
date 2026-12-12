import { useState, type FormEvent } from 'react'
import { api } from '../api'
import { Feld, Meldung } from '../components/Feld'
import { LoadError, Loading } from '../components/Layout'
import { TEAM } from '../texte'
import { useLoad } from '../useLoad'
import { feldFehler } from './fehler'
import { useMember } from './TeamGate'
import type { FieldErrors, Member } from './types'

export default function Mitglieder() {
  const ich = useMember()
  const { state, reload } = useLoad(() => api<{ members: Member[] }>('/team/members').then((r) => r.members), [])
  const [name, setName] = useState('')
  const [email, setEmail] = useState('')
  const [fehler, setFehler] = useState<FieldErrors>({})
  const [meldung, setMeldung] = useState<string | null>(null)
  const [fragen, setFragen] = useState<Member | null>(null)

  async function hinzufuegen(e: FormEvent) {
    e.preventDefault()
    try {
      await api('/team/members', { method: 'POST', body: { name, email } })
      setName(''); setEmail(''); setFehler({}); setMeldung(null)
      reload()
    } catch (err) {
      const f = feldFehler(err)
      setFehler(f.felder)
      setMeldung(f.meldung)
    }
  }

  async function entfernen(m: Member) {
    await api(`/team/members/${m.id}`, { method: 'DELETE' })
    setFragen(null)
    reload()
  }

  if (state.status === 'loading') return <Loading />
  if (state.status === 'error') return <LoadError notFound={false} />

  return (
    <>
      <h1>{TEAM.mitglied.titel}</h1>
      <p>{TEAM.mitglied.text}</p>
      <ul className="zusagen-liste">
        {state.data.map((m) => (
          <li key={m.id}>
            <div className="zeile">
              <span><strong>{m.name}</strong> {m.id === ich.id && TEAM.mitglied.du}<br />{m.email}</span>
              {m.id !== ich.id && (
                <button type="button" className="link-knopf" onClick={() => setFragen(m)}>
                  {TEAM.mitglied.entfernen}<span className="nur-vorleser">: {m.name}</span>
                </button>
              )}
            </div>
            {fragen?.id === m.id && (
              <div className="kasten kasten-warn">
                <p>{TEAM.mitglied.entfernenFrage(m.name)}</p>
                <div className="aktionen">
                  <button type="button" onClick={() => entfernen(m)}>{TEAM.mitglied.entfernen}</button>
                  <button type="button" className="knopf-zweit" onClick={() => setFragen(null)}>{TEAM.formular.abbrechen}</button>
                </div>
              </div>
            )}
          </li>
        ))}
      </ul>

      <h2>{TEAM.mitglied.hinzufuegen}</h2>
      <Meldung text={meldung} />
      <form onSubmit={hinzufuegen} noValidate>
        <Feld id="name" label={TEAM.mitglied.name} fehler={fehler.name}>
          <input type="text" value={name} onChange={(e) => setName(e.target.value)} />
        </Feld>
        <Feld id="email" label={TEAM.mitglied.email} fehler={fehler.email}>
          <input type="email" value={email} onChange={(e) => setEmail(e.target.value)} />
        </Feld>
        <button type="submit">{TEAM.mitglied.hinzufuegen}</button>
      </form>
    </>
  )
}
