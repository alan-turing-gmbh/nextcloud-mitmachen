import { cloneElement, type ReactElement } from 'react'

interface Props {
  id: string
  label: string
  hilfe?: string
  fehler?: string
  children: ReactElement<Record<string, unknown>>
}

/** Beschriftetes Eingabefeld mit Hilfe- und Fehlertext (verknüpft für Vorlesehilfen). */
export function Feld({ id, label, hilfe, fehler, children }: Props) {
  const beschreibung = [hilfe && `${id}-hilfe`, fehler && `${id}-fehler`].filter(Boolean).join(' ') || undefined
  return (
    <div className="feld">
      <label htmlFor={id}>{label}</label>
      {hilfe && <span className="hilfe" id={`${id}-hilfe`}>{hilfe}</span>}
      {cloneElement(children, { id, 'aria-describedby': beschreibung, 'aria-invalid': fehler ? true : undefined })}
      {fehler && <span className="fehler" id={`${id}-fehler`}>{fehler}</span>}
    </div>
  )
}

export function Meldung({ text, art = 'warn' }: { text: string | null; art?: 'warn' | 'gut' }) {
  if (!text) return null
  return (
    <div role={art === 'warn' ? 'alert' : 'status'} className={`kasten kasten-${art}`}>
      {text}
    </div>
  )
}
