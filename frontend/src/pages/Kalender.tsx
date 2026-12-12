import { Link, useSearchParams } from 'react-router-dom'
import { api } from '../api'
import { LoadError, Loading } from '../components/Layout'
import {
  MONATE, WOCHENTAGE, daysInMonth, isAllDay, keyOf, local, shortDate, shortWhen, time, weekdayIndex,
} from '../format'
import { T } from '../texte'
import type { CalendarEvent, CalendarResponse } from '../types'
import { useLoad } from '../useLoad'

type Ansicht = 'monat' | 'jahr'

function zahl(wert: string | null, min: number, max: number): number | null {
  const n = Number(wert)
  return wert && Number.isInteger(n) && n >= min && n <= max ? n : null
}

function adresse(jahr: number, monat: number, ansicht: Ansicht): string {
  return ansicht === 'jahr' ? `/kalender?jahr=${jahr}&ansicht=jahr` : `/kalender?jahr=${jahr}&monat=${monat}`
}

/** Wo noch etwas fehlt oder man sich anmelden kann */
function suchtHilfe(e: CalendarEvent): boolean {
  return !e.past && !e.external_url && e.missing.length > 0
}

export default function Kalender() {
  const [params] = useSearchParams()
  const heute = local(new Date())
  const jahr = zahl(params.get('jahr'), 2000, 2100) ?? heute.year
  const ansicht: Ansicht = params.get('ansicht') === 'jahr' ? 'jahr' : 'monat'
  const monat = zahl(params.get('monat'), 1, 12) ?? (jahr === heute.year ? heute.month : 1)
  const { state } = useLoad(() => api<CalendarResponse>(`/calendar?year=${jahr}`), [jahr])

  return (
    <div className="kalender">
      <h1>{T.kalender.titel}</h1>
      <p className="einleitung">{T.kalender.einleitung}</p>
      <Kopf jahr={jahr} monat={monat} ansicht={ansicht} />
      {state.status === 'loading' && <Loading />}
      {state.status === 'error' && <LoadError notFound={false} />}
      {state.status === 'ok' && ansicht === 'monat' && (
        <>
          <MonatsRaster jahr={jahr} monat={monat} events={state.data.events} heute={heute.key} />
          <MonatsListe jahr={jahr} monat={monat} events={state.data.events} heute={heute.key} />
        </>
      )}
      {state.status === 'ok' && ansicht === 'jahr' && <JahresUebersicht jahr={jahr} events={state.data.events} />}
    </div>
  )
}

function Kopf({ jahr, monat, ansicht }: { jahr: number; monat: number; ansicht: Ansicht }) {
  const [vj, vm] = monat === 1 ? [jahr - 1, 12] : [jahr, monat - 1]
  const [nj, nm] = monat === 12 ? [jahr + 1, 1] : [jahr, monat + 1]
  const vorher = ansicht === 'jahr' ? adresse(jahr - 1, 1, 'jahr') : adresse(vj, vm, 'monat')
  const nachher = ansicht === 'jahr' ? adresse(jahr + 1, 1, 'jahr') : adresse(nj, nm, 'monat')
  const vorherName = ansicht === 'jahr' ? String(jahr - 1) : `${MONATE[vm - 1]} ${vj}`
  const nachherName = ansicht === 'jahr' ? String(jahr + 1) : `${MONATE[nm - 1]} ${nj}`
  const titel = ansicht === 'jahr' ? String(jahr) : `${MONATE[monat - 1]} ${jahr}`

  return (
    <div className="kal-kopf">
      <div className="kal-wechsel" role="group" aria-label={T.kalender.ansicht}>
        <Link to={adresse(jahr, monat, 'monat')} aria-current={ansicht === 'monat' ? 'page' : undefined}>
          {T.kalender.monat}
        </Link>
        <Link to={adresse(jahr, monat, 'jahr')} aria-current={ansicht === 'jahr' ? 'page' : undefined}>
          {T.kalender.jahr}
        </Link>
        <Link to="/kalender">{T.kalender.heute}</Link>
      </div>
      <div className="kal-blaettern">
        <Link className="knopf knopf-zweit" to={vorher} aria-label={T.kalender.vorher(vorherName)}>‹</Link>
        <h2 aria-live="polite">{titel}</h2>
        <Link className="knopf knopf-zweit" to={nachher} aria-label={T.kalender.nachher(nachherName)}>›</Link>
      </div>
      <p className="kal-legende"><span className="kal-farbe" aria-hidden="true" /> {T.kalender.legende}</p>
    </div>
  )
}

/** Termine, die an einem Tag (Schlüssel „2026-11-25“) stattfinden */
function amTag(events: CalendarEvent[], key: string): CalendarEvent[] {
  return events.filter((e) => local(e.starts_at).key <= key && local(e.ends_at).key >= key)
}

/**
 * Monatsraster für breite Bildschirme. Für Vorlesehilfen und Tastatur ausgeblendet:
 * Dieselben Termine stehen darunter in der Liste.
 */
function MonatsRaster({ jahr, monat, events, heute }: { jahr: number; monat: number; events: CalendarEvent[]; heute: string }) {
  const versatz = weekdayIndex(jahr, monat, 1)
  const tage = daysInMonth(jahr, monat)
  const zellen: (number | null)[] = [...Array(versatz).fill(null), ...Array.from({ length: tage }, (_, i) => i + 1)]
  while (zellen.length % 7 !== 0) zellen.push(null)
  const wochen = Array.from({ length: zellen.length / 7 }, (_, i) => zellen.slice(i * 7, i * 7 + 7))

  return (
    <table className="kal-raster" aria-hidden="true">
      <thead>
        <tr>{WOCHENTAGE.map((w) => <th key={w}>{w.slice(0, 2)}</th>)}</tr>
      </thead>
      <tbody>
        {wochen.map((woche, i) => (
          <tr key={i}>
            {woche.map((tag, j) => {
              if (!tag) return <td key={j} className="kal-leer" />
              const key = keyOf(jahr, monat, tag)
              const liste = amTag(events, key)
              return (
                <td key={j} className={key === heute ? 'kal-heute' : undefined}>
                  {liste.length > 0 ? (
                    <a className="kal-nr" href={`#tag-${key}`} tabIndex={-1}>{tag}</a>
                  ) : (
                    <span className="kal-nr">{tag}</span>
                  )}
                  {liste.slice(0, 3).map((e) => (
                    <Link
                      key={e.slug}
                      to={`/v/${e.slug}`}
                      tabIndex={-1}
                      className={`kal-chip${suchtHilfe(e) ? ' kal-chip-hilfe' : ''}${e.past ? ' kal-chip-vorbei' : ''}`}
                    >
                      {local(e.starts_at).key === key && !isAllDay(e.starts_at, e.ends_at) && (
                        <span className="kal-chip-zeit">{time(e.starts_at)} </span>
                      )}
                      {e.title}
                    </Link>
                  ))}
                  {liste.length > 3 && <span className="kal-mehr">{T.kalender.mehrAmTag(liste.length - 3)}</span>}
                </td>
              )
            })}
          </tr>
        ))}
      </tbody>
    </table>
  )
}

function MonatsListe({ jahr, monat, events, heute }: { jahr: number; monat: number; events: CalendarEvent[]; heute: string }) {
  const erster = keyOf(jahr, monat, 1)
  const letzter = keyOf(jahr, monat, daysInMonth(jahr, monat))
  const gruppen = new Map<string, CalendarEvent[]>()
  for (const e of events) {
    const von = local(e.starts_at).key
    if (von > letzter || local(e.ends_at).key < erster) continue
    const tag = von < erster ? erster : von
    gruppen.set(tag, [...(gruppen.get(tag) ?? []), e])
  }
  const tage = [...gruppen.keys()].sort()

  return (
    <section aria-labelledby="kal-liste-titel">
      <h2 id="kal-liste-titel" className="nur-vorleser">{T.kalender.termineIm(`${MONATE[monat - 1]} ${jahr}`)}</h2>
      {tage.length === 0 && <p>{T.kalender.keineImMonat}</p>}
      <ol className="kal-liste">
        {tage.map((key) => {
          const [y, m, d] = key.split('-').map(Number)
          return (
            <li key={key} id={`tag-${key}`} className={`kal-tag${key === heute ? ' kal-tag-heute' : ''}`}>
              <h3 className="kal-datum">
                <span className="kal-wtag">{WOCHENTAGE[weekdayIndex(y, m, d)]}</span>{' '}
                <span className="kal-tagnr">{d}.</span>{' '}
                <span className="nur-vorleser">{MONATE[m - 1]}</span>
                {key === heute && <span className="kal-heute-marke">{T.kalender.heuteMarke}</span>}
              </h3>
              <ul className="kal-termine">
                {gruppen.get(key)!.map((e) => <Termin key={e.slug} e={e} tag={key} />)}
              </ul>
            </li>
          )
        })}
      </ol>
    </section>
  )
}

function Termin({ e, tag }: { e: CalendarEvent; tag: string }) {
  const begonnen = local(e.starts_at).key < tag
  const wann = begonnen ? T.kalender.nochBis(shortDate(e.ends_at)) : shortWhen(e.starts_at, e.ends_at)
  const hilfe = suchtHilfe(e)
  return (
    <li className={`kal-termin${hilfe ? ' kal-termin-hilfe' : ''}${e.past ? ' kal-termin-vorbei' : ''}`}>
      <p className="kal-zeit">
        {wann}
        {e.location && <span className="kal-ort"> · {e.location}</span>}
      </p>
      <h4><Link to={`/v/${e.slug}`}>{e.title}</Link></h4>
      {e.description && <p className="kal-text">{e.description}</p>}
      <TerminStand e={e} />
    </li>
  )
}

function TerminStand({ e }: { e: CalendarEvent }) {
  if (e.past) return <p className="kal-stand leise">{T.kalender.vorbei}</p>
  if (e.external_url) return <p className="kal-stand">{T.kalender.extern}</p>
  if (e.missing.length > 0) {
    const mehr = e.missing.length - 3
    return (
      <div className="kal-stand">
        <p>
          <strong>{T.kalender.fehlt}</strong> {e.missing.slice(0, 3).join(' · ')}
          {mehr > 0 && ` ${T.kalender.weitere(mehr)}`}
        </p>
        <Link className="knopf knopf-zweit" to={`/v/${e.slug}`}>
          {T.kalender.mitmachen}<span className="nur-vorleser">: {e.title}</span>
        </Link>
      </div>
    )
  }
  if (e.open > 0) {
    return (
      <div className="kal-stand">
        <p>{T.kalender.anmeldungMoeglich}</p>
        <Link className="knopf knopf-zweit" to={`/v/${e.slug}`}>
          {T.kalender.anmelden}<span className="nur-vorleser">: {e.title}</span>
        </Link>
      </div>
    )
  }
  if (e.items > 0) return <p className="kal-stand">{T.kalender.allesDa}</p>
  return null
}

function JahresUebersicht({ jahr, events }: { jahr: number; events: CalendarEvent[] }) {
  const proMonat: CalendarEvent[][] = MONATE.map(() => [])
  for (const e of events) {
    const s = local(e.starts_at)
    proMonat[s.year < jahr ? 0 : s.month - 1].push(e)
  }

  return (
    <div className="kal-jahr">
      {MONATE.map((name, i) => (
        <section key={name} className="kal-monatskarte" aria-labelledby={`monat-${i + 1}`}>
          <h3 id={`monat-${i + 1}`}><Link to={adresse(jahr, i + 1, 'monat')}>{name}</Link></h3>
          {proMonat[i].length === 0 ? (
            <p className="leise">{T.kalender.keineImJahr}</p>
          ) : (
            <ul>
              {proMonat[i].map((e) => (
                <li key={e.slug} className={suchtHilfe(e) ? 'kal-hilfe' : undefined}>
                  <span className="kal-kurzdatum">{shortDate(e.starts_at)}</span>{' '}
                  <Link to={`/v/${e.slug}`}>{e.title}</Link>
                  {suchtHilfe(e) && <span className="kal-badge">{T.kalender.hilfeGesucht}</span>}
                </li>
              ))}
            </ul>
          )}
        </section>
      ))}
    </div>
  )
}
