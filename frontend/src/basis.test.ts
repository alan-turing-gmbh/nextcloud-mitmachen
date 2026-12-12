import { describe, expect, it } from 'vitest'
import { basisVon } from './basis'

describe('basisVon', () => {
  it('ist leer in der Elixir-App', () => {
    expect(basisVon('/')).toBe('')
    expect(basisVon('/v/ortsfest')).toBe('')
    expect(basisVon('/kalender')).toBe('')
  })

  it('findet die Nextcloud-App mit und ohne index.php', () => {
    expect(basisVon('/apps/mitmachen/')).toBe('/apps/mitmachen')
    expect(basisVon('/apps/mitmachen')).toBe('/apps/mitmachen')
    expect(basisVon('/index.php/apps/mitmachen/v/ortsfest')).toBe('/index.php/apps/mitmachen')
    expect(basisVon('/cloud/index.php/apps/mitmachen/z/abc')).toBe('/cloud/index.php/apps/mitmachen')
  })

  it('verwechselt keine anderen Apps', () => {
    expect(basisVon('/apps/mitmachenx/')).toBe('')
  })
})
