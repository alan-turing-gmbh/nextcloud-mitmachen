import { Route, Routes } from 'react-router-dom'
import { Layout, NotFound } from './components/Layout'
import Kalender from './pages/Kalender'
import MeineZusage from './pages/MeineZusage'
import Start from './pages/Start'
import Veranstaltung from './pages/Veranstaltung'
import Zusagen from './pages/Zusagen'
import Anmelden from './team/Anmelden'
import { Aushang, Liste } from './team/Druck'
import Kopieren from './team/Kopieren'
import Mitglieder from './team/Mitglieder'
import PostenForm from './team/PostenForm'
import { TeamGate } from './team/TeamGate'
import Uebersicht from './team/Uebersicht'
import TeamVeranstaltung from './team/Veranstaltung'
import { NeueVeranstaltung, VeranstaltungBearbeiten } from './team/VeranstaltungForm'

export default function App() {
  return (
    <Routes>
      <Route element={<Layout />}>
        <Route index element={<Start />} />
        <Route path="kalender" element={<Kalender />} />
        <Route path="v/:slug" element={<Veranstaltung />} />
        <Route path="v/:slug/p/:itemId" element={<Zusagen />} />
        <Route path="z/:token" element={<MeineZusage />} />

        <Route path="team/anmelden" element={<Anmelden />} />
        <Route path="team" element={<TeamGate />}>
          <Route index element={<Uebersicht />} />
          <Route path="mitglieder" element={<Mitglieder />} />
          <Route path="v/neu" element={<NeueVeranstaltung />} />
          <Route path="v/:id" element={<TeamVeranstaltung />} />
          <Route path="v/:id/bearbeiten" element={<VeranstaltungBearbeiten />} />
          <Route path="v/:id/kopieren" element={<Kopieren />} />
          <Route path="v/:id/posten/neu" element={<PostenForm />} />
          <Route path="v/:id/posten/:itemId" element={<PostenForm />} />
          <Route path="v/:id/aushang" element={<Aushang />} />
          <Route path="v/:id/liste" element={<Liste />} />
        </Route>

        <Route path="*" element={<NotFound />} />
      </Route>
    </Routes>
  )
}
