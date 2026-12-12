import { describe, expect, it } from 'vitest'
import { nameDerOrganisation } from './texte'

describe('Name der Organisation', () => {
  it('kommt aus data-name von #root', () => {
    const wurzel = document.createElement('div')
    wurzel.dataset.name = '  TSV Musterstadt '
    expect(nameDerOrganisation(wurzel)).toBe('TSV Musterstadt')
  })

  it('ohne Angabe gilt die Vorgabe', () => {
    expect(nameDerOrganisation(null)).toBe('Mitmachen')
    expect(nameDerOrganisation(document.createElement('div'))).toBe('Mitmachen')
  })
})
