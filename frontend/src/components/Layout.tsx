import { useEffect, useRef } from 'react'
import { Link, NavLink, Outlet, useLocation } from 'react-router-dom'
import { T } from '../texte'

export function Layout() {
  const main = useRef<HTMLElement>(null)
  const { pathname } = useLocation()

  // Bei Seitenwechsel den Fokus an den Seitenanfang setzen (Tastatur, Vorlesehilfen).
  useEffect(() => {
    window.scrollTo(0, 0)
    main.current?.focus()
  }, [pathname])

  return (
    <>
      <header className="kopf">
        <Link to="/" className="kopf-name">{T.gemeinde}</Link>
        <nav className="kopf-menue" aria-label={T.menue.name}>
          <NavLink to="/" end>{T.menue.mitmachen}</NavLink>
          <NavLink to="/kalender">{T.menue.kalender}</NavLink>
        </nav>
      </header>
      <main ref={main} tabIndex={-1} className="inhalt">
        <Outlet />
      </main>
    </>
  )
}

export function Loading() {
  return <p role="status">{T.laden}</p>
}

export function LoadError({ notFound }: { notFound: boolean }) {
  return (
    <div role="alert">
      <p>{notFound ? T.nichtGefunden : T.fehlerLaden}</p>
      <p><Link to="/">{T.zurStartseite}</Link></p>
    </div>
  )
}

export function NotFound() {
  return <LoadError notFound />
}
