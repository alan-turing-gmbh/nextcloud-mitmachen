import { ApiError } from '../api'
import { TEAM } from '../texte'
import type { FieldErrors } from './types'

/** Fehlercodes vom Server in Texte für die Felder übersetzen. */
export function feldFehler(err: unknown): { meldung: string; felder: FieldErrors } {
  if (err instanceof ApiError && err.body.fields) {
    const felder: FieldErrors = {}
    for (const [feld, codes] of Object.entries(err.body.fields as Record<string, string[]>)) {
      felder[feld] = TEAM.fehler.feld(feld, codes[0])
    }
    return { meldung: TEAM.fehler.allgemein, felder }
  }
  return { meldung: TEAM.fehler.netzwerk, felder: {} }
}
