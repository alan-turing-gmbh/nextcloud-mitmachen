import { T } from '../texte'

export function Telefon({ nummer }: { nummer: string | null }) {
  if (!nummer) return null
  return (
    <p className="telefon">
      {T.telefon} <a href={`tel:${nummer.replace(/[^0-9+]/g, '')}`}>{nummer}</a>
    </p>
  )
}
