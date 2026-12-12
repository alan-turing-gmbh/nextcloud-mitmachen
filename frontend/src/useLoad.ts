import { useCallback, useEffect, useState } from 'react'
import { ApiError } from './api'

type State<T> = { status: 'loading' } | { status: 'error'; notFound: boolean } | { status: 'ok'; data: T }

/** Lädt Daten beim Anzeigen; `reload` lädt neu (z. B. nach einer Zusage). */
export function useLoad<T>(load: () => Promise<T>, deps: unknown[]) {
  const [state, setState] = useState<State<T>>({ status: 'loading' })
  // eslint-disable-next-line react-hooks/exhaustive-deps
  const run = useCallback(load, deps)

  const reload = useCallback(() => {
    run()
      .then((data) => setState({ status: 'ok', data }))
      .catch((e) => setState({ status: 'error', notFound: e instanceof ApiError && e.status === 404 }))
  }, [run])

  useEffect(() => {
    setState({ status: 'loading' })
    reload()
  }, [reload])

  return { state, reload }
}
