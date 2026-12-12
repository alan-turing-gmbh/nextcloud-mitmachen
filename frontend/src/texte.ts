// Alle Texte der Oberfläche an einem Ort. Anrede: „Sie“.
import type { Item, Kind } from './types'

const n = (count: number, one: string, many: string) => (count === 1 ? one : many)
const clean = (s: string) => s.replace(/\s+/g, ' ').trim()

// Name der Organisation: Die Nextcloud schreibt ihn in data-name von #root
// (Einstellung unter Verwaltung → Mitmachen). Ohne Angabe gilt „Mitmachen“.
const VORGABE_NAME = 'Mitmachen'
export function nameDerOrganisation(wurzel: HTMLElement | null = typeof document === 'undefined' ? null : document.getElementById('root')): string {
  const name = wurzel?.dataset.name?.trim()
  return name ? name : VORGABE_NAME
}

export const T = {
  gemeinde: nameDerOrganisation(),
  laden: 'Wird geladen …',
  fehlerLaden: 'Die Seite konnte nicht geladen werden. Bitte versuchen Sie es später noch einmal.',
  nichtGefunden: 'Diese Seite gibt es nicht (mehr).',
  zurStartseite: 'Zur Übersicht „Mitmachen“',
  zurueck: 'Zurück',
  telefon: 'Rückfragen gern telefonisch:',

  start: {
    titel: 'Mitmachen',
    einleitung:
      'Hier sehen Sie, wo gerade Hilfe gebraucht wird. Tippen Sie auf eine Veranstaltung und sagen Sie mit einem Tipp zu – ohne Anmeldung.',
    keine: 'Im Moment gibt es keine Aufrufe. Schauen Sie gern später wieder vorbei.',
    ansehen: 'Ansehen und zusagen',
    allesDa: 'Es ist alles da. Vielen Dank!',
    externerLink: 'Anmeldung über eine eigene Seite',
  },

  veranstaltung: {
    esFehltNoch: 'Es fehlt noch',
    allesDa: 'Im Moment ist alles da. Vielen Dank!',
    allePosten: 'So können Sie mitmachen',
    externAnmelden: 'Zur Anmeldung',
    externHinweis:
      'Für diese Veranstaltung melden Sie sich über eine eigene Seite an. Dort werden die nötigen Angaben abgefragt.',
    ihreZusagen: 'Ihre Zusagen auf diesem Gerät',
    zusageAnsehen: (label: string) => `${label} – ansehen oder zurücknehmen`,
    ohneAnmeldung: 'Eine Anmeldung ist nicht nötig. Kommen Sie einfach vorbei – Sie sind herzlich willkommen.',
    vorbei: 'Diese Veranstaltung ist vorbei.',
    zumKalender: 'Alle Termine im Kalender',
  },

  menue: {
    name: 'Hauptmenü',
    mitmachen: 'Mitmachen',
    kalender: 'Kalender',
  },

  startTermine: {
    titel: 'Die nächsten Termine',
    alle: 'Alle Termine im Kalender',
  },

  kalender: {
    titel: 'Kalender',
    einleitung:
      'Alle Termine und Veranstaltungen. Wo noch Hilfe gebraucht wird, ist der Termin farbig markiert.',
    ansicht: 'Ansicht',
    monat: 'Monat',
    jahr: 'Jahr',
    heute: 'Heute',
    heuteMarke: 'heute',
    vorher: (wer: string) => `Zurück zu ${wer}`,
    nachher: (wer: string) => `Weiter zu ${wer}`,
    termineIm: (monat: string) => `Termine im ${monat}`,
    keineImMonat: 'In diesem Monat stehen noch keine Termine im Kalender.',
    keineImJahr: 'Keine Termine',
    nochBis: (datum: string) => `noch bis ${datum}`,
    fehlt: 'Es fehlt noch:',
    weitere: (n: number) => `und ${n} ${n === 1 ? 'weiterer Posten' : 'weitere Posten'}`,
    mitmachen: 'Mitmachen',
    anmelden: 'Anmelden',
    anmeldungMoeglich: 'Anmeldung möglich.',
    allesDa: 'Alles da – vielen Dank!',
    vorbei: 'Vorbei',
    extern: 'Anmeldung über eine eigene Seite.',
    hilfeGesucht: 'Hilfe gesucht',
    legende: 'Farbig markiert: Hier wird noch Hilfe gebraucht.',
    mehrAmTag: (n: number) => `+ ${n} weitere`,
  },

  art: {
    attend: 'Teilnehmen',
    bring: 'Mitbringen',
    help: 'Helfen',
    team: 'Im Team mitmachen',
  } satisfies Record<Kind, string>,

  knopf: {
    attend: 'Ich komme',
    bring: 'Ich bringe etwas mit',
    help: 'Ich helfe',
    team: 'Ich mache mit',
  } satisfies Record<Kind, string>,

  stand(item: Item): string {
    const unit = item.unit ?? ''
    switch (item.kind) {
      case 'attend':
        return item.target
          ? `${item.taken} von ${item.target} Plätzen vergeben`
          : `${item.taken} ${n(item.taken, 'Person kommt', 'Personen kommen')}`
      case 'bring':
        return item.target
          ? clean(`${item.taken} von ${item.target} ${unit} zugesagt`)
          : `Bisher ${item.signups} ${n(item.signups, 'Zusage', 'Zusagen')}`
      case 'help':
        return item.target
          ? `${item.taken} von ${item.target} ${n(item.target, 'Person', 'Personen')} zugesagt`
          : `${item.taken} ${n(item.taken, 'Person hilft', 'Personen helfen')} mit`
      case 'team':
        return `Bisher ${item.signups} ${n(item.signups, 'Rückmeldung', 'Rückmeldungen')}`
    }
  },

  geschlossen: {
    full: 'Voll – vielen Dank!',
    deadline: 'Die Anmeldefrist ist abgelaufen.',
    past: 'Die Veranstaltung ist vorbei.',
    external: 'Anmeldung nur über die eigene Seite.',
  } as Record<string, string>,

  frist: (datum: string) => `Zusagen bis ${datum}`,
  schonZugesagt: 'Schon zugesagt:',

  formular: {
    titel: {
      attend: 'Ich komme',
      bring: 'Ich bringe etwas mit',
      help: 'Ich helfe',
      team: 'Ich möchte im Team mitmachen',
    } satisfies Record<Kind, string>,
    pflichtHinweis: 'Pflicht ist nur Ihr Name.',
    name: 'Ihr Name',
    nameHilfe: 'Vor- und Nachname, damit das Team Sie zuordnen kann.',
    anzahl(item: Item): string {
      switch (item.kind) {
        case 'attend': return 'Wie viele Personen kommen (Sie eingeschlossen)?'
        case 'help': return 'Wie viele Personen helfen (Sie eingeschlossen)?'
        default: return item.unit ? `Wie viele ${item.unit}?` : 'Wie viele?'
      }
    },
    nochFrei: (rest: number, item: Item) =>
      item.kind === 'bring'
        ? clean(`Noch ${rest} ${item.unit ?? ''} frei.`)
        : `Noch ${rest} ${n(rest, 'Platz', 'Plätze')} frei.`,
    weniger: '− Weniger',
    mehr: '+ Mehr',
    was: 'Was genau? (freiwillig)',
    wasHilfe: 'Zum Beispiel „Apfelkuchen“. Das sehen andere, damit nicht alle dasselbe mitbringen.',
    freiwillig: 'Nachricht oder Kontakt angeben (freiwillig)',
    nachricht: 'Nachricht an das Team (freiwillig)',
    nachrichtHilfe: 'Sieht nur das Team.',
    kontakt: 'E-Mail oder Telefon (freiwillig)',
    kontaktPflicht: 'E-Mail oder Telefon',
    kontaktHilfe: 'Mit E-Mail-Adresse bekommen Sie eine Bestätigung und zwei Tage vorher eine Erinnerung.',
    kontaktHilfeTeam: 'Damit sich das Team bei Ihnen melden kann.',
    einwilligung:
      'Ich bin einverstanden, dass meine E-Mail-Adresse oder Telefonnummer für diese Veranstaltung gespeichert wird, damit das Team mich erreichen kann. Sie wird 30 Tage nach der Veranstaltung gelöscht. Ich kann das jederzeit über den Link in der Bestätigung widerrufen.',
    absenden: 'Verbindlich zusagen',
    senden: 'Wird gesendet …',
    falle: 'Dieses Feld bitte leer lassen',
  },

  fehler: {
    allgemein: 'Bitte prüfen Sie Ihre Angaben.',
    netzwerk: 'Die Zusage konnte nicht gesendet werden. Bitte prüfen Sie die Internetverbindung und versuchen Sie es noch einmal.',
    required: 'Bitte ausfüllen.',
    length: 'Das ist zu lang.',
    number: 'Bitte eine Zahl von 1 bis 100 eingeben.',
    format: 'Bitte eine E-Mail-Adresse oder Telefonnummer eingeben.',
    consent: 'Bitte stimmen Sie zu – oder lassen Sie das Kontaktfeld leer.',
    invalid: 'Bitte prüfen.',
    zuViele: (rest: number) => `Es sind nur noch ${rest} frei. Wir haben die Anzahl angepasst – bitte noch einmal zusagen.`,
    geschlossen: 'Dieser Posten ist inzwischen geschlossen.',
  } as const,

  bestaetigung: {
    danke: 'Vielen Dank! Ihre Zusage ist eingetragen.',
    titel: 'Ihre Zusage',
    merken:
      'Diese Seite ist auf diesem Gerät gespeichert. Hier können Sie Ihre Zusage später ansehen oder zurücknehmen.',
    mailKommt: 'Sie bekommen gleich eine Bestätigung per E-Mail.',
    teamMeldetSich: 'Das Team meldet sich bei Ihnen.',
    rueckgaengig: 'Zusage zurücknehmen',
    wirklich: 'Möchten Sie Ihre Zusage wirklich zurücknehmen?',
    jaZuruecknehmen: 'Ja, zurücknehmen',
    nein: 'Nein, Zusage behalten',
    zurueckgenommen: 'Ihre Zusage ist zurückgenommen und gelöscht.',
    gibtEsNicht: 'Diese Zusage gibt es nicht mehr. Sie wurde zurückgenommen oder nach der Veranstaltung gelöscht.',
    kontaktLoeschen: 'Nur meine E-Mail-Adresse / Telefonnummer löschen',
    kontaktGeloescht: 'Ihre Kontaktangabe ist gelöscht. Ihre Zusage bleibt bestehen.',
    nichtMehrMoeglich: 'Die Veranstaltung ist vorbei, die Zusage kann nicht mehr zurückgenommen werden.',
    zurVeranstaltung: (titel: string) => `Zurück zu „${titel}“`,
    name: 'Name',
    umfang: 'Zusage',
    was: 'Was genau',
    nachricht: 'Nachricht',
    kontakt: 'Kontakt',
    wann: 'Wann',
    ort: 'Ort',
  },

  umfang(kind: Kind, count: number, unit: string | null): string {
    switch (kind) {
      case 'attend':
      case 'help':
        return `${count} ${n(count, 'Person', 'Personen')}`
      case 'bring':
        return clean(`${count} ${unit ?? ''}`)
      case 'team':
        return 'Interesse gemeldet'
    }
  },
}

// ---------------------------------------------------------------------------
// Team-Bereich
// ---------------------------------------------------------------------------

export const TEAM = {
  titel: 'Team-Bereich',
  angemeldetAls: (name: string) => `Angemeldet als ${name}`,
  abmelden: 'Abmelden',
  uebersicht: 'Alle Veranstaltungen',
  mitglieder: 'Teammitglieder',
  oeffentlicheSeite: 'Öffentliche Seite ansehen',

  login: {
    titel: 'Anmelden im Team-Bereich',
    text: 'Geben Sie Ihre E-Mail-Adresse ein. Sie bekommen einen Link, mit dem Sie sich ohne Passwort anmelden.',
    email: 'Ihre E-Mail-Adresse',
    senden: 'Anmeldelink schicken',
    gesendet:
      'Wenn die Adresse zum Team gehört, kommt gleich eine E-Mail mit dem Anmeldelink. Er gilt 30 Minuten. Schauen Sie bitte auch im Spam-Ordner nach.',
    einloesenTitel: 'Anmelden',
    einloesenText: 'Tippen Sie auf den Knopf, um sich im Team-Bereich anzumelden.',
    einloesen: 'Jetzt anmelden',
    ungueltig: 'Dieser Anmeldelink ist abgelaufen oder ungültig. Bitte fordern Sie einen neuen an.',
    neuerLink: 'Neuen Anmeldelink anfordern',
  },

  liste: {
    neu: 'Neue Veranstaltung',
    kommend: 'Kommende Veranstaltungen',
    vergangen: 'Vergangene Veranstaltungen',
    keine: 'Noch keine Veranstaltungen.',
    zusagen: (n: number) => `${n} ${n === 1 ? 'Zusage' : 'Zusagen'}`,
    fehlt: (n: number) => (n === 0 ? 'Alles da' : `Es fehlt noch: ${n} ${n === 1 ? 'Posten' : 'Posten'}`),
    extern: 'Externe Anmeldung',
  },

  veranstaltung: {
    bearbeiten: 'Veranstaltung bearbeiten',
    postenNeu: 'Posten hinzufügen',
    kopieren: 'Für nächstes Jahr kopieren',
    aushang: 'Aushang drucken',
    liste: 'Liste zum Abhaken',
    esFehltNoch: 'Es fehlt noch – Text zum Kopieren',
    textHilfe: 'Für Abkündigung, Aushang und Messenger.',
    kopierenKnopf: 'Text kopieren',
    kopiert: 'Kopiert!',
    adresse: 'Adresse für Zusagen:',
    postenBearbeiten: 'Posten bearbeiten',
    keineZusagen: 'Noch keine Zusagen.',
    zusagen: 'Zusagen',
    vomTeam: 'vom Team eingetragen',
    geloescht: '(Name gelöscht)',
    einwilligung: (datum: string) => `Einwilligung am ${datum}`,
    zuruecknehmen: 'Zurücknehmen',
    wirklich: (name: string) => `Zusage von ${name} wirklich zurücknehmen?`,
    eintragen: 'Für jemanden eintragen',
    eintragenTitel: 'Zusage für jemanden eintragen',
    eintragenHilfe: 'Zum Beispiel nach einem Anruf, von einem Zettel oder aus einem Gespräch.',
    eintragenKnopf: 'Zusage eintragen',
    abbrechen: 'Abbrechen',
    einwilligungTeam: 'Die Person ist einverstanden, dass ihre E-Mail-Adresse oder Telefonnummer für diese Veranstaltung gespeichert wird.',
    extern: 'Diese Veranstaltung hat eine externe Anmeldung. Öffentlich wird nur dieser Link gezeigt:',
    vorbei: 'Diese Veranstaltung ist vorbei.',
    summe: (n: number) => `Summe: ${n}`,
  },

  formular: {
    neuTitel: 'Neue Veranstaltung',
    bearbeitenTitel: 'Veranstaltung bearbeiten',
    titel: 'Titel',
    titelHilfe: 'Zum Beispiel „Kaffee-Stand beim Ortsfest“.',
    slug: 'Kurzname für die Adresse',
    slugHilfe: 'Nur Kleinbuchstaben, Ziffern und Bindestriche. Die Seite heißt dann …/v/kurzname.',
    beginn: 'Beginn',
    ende: 'Ende',
    ort: 'Ort',
    beschreibung: 'Beschreibung',
    ansprechperson: 'Ansprechperson',
    vertretung: 'Vertretung',
    personHilfe: 'Bekommt eine E-Mail bei jeder Zusage und Absage.',
    niemand: '– niemand –',
    telefon: 'Telefon für Rückfragen',
    extern: 'Externer Anmeldelink (optional)',
    externHilfe: 'Nur für Anmeldungen mit Adresse, Geburtsdatum oder Bezahlung (z. B. Freizeiten). Dann zeigt die Seite nur diesen Link.',
    speichern: 'Speichern',
    loeschen: 'Veranstaltung löschen',
    loeschenFrage: 'Veranstaltung mit allen Posten und Zusagen wirklich löschen?',
    abbrechen: 'Abbrechen',
  },

  posten: {
    neuTitel: 'Posten hinzufügen',
    bearbeitenTitel: 'Posten bearbeiten',
    art: 'Art',
    artHilfe: {
      attend: '„Ich komme“ – mit Personenzahl, z. B. Frühstück.',
      bring: 'Etwas mitbringen – mit Zielmenge („12 Kuchen“) oder ohne.',
      help: 'Eine Aufgabe mit Zeitfenster, z. B. eine Schicht am Stand.',
      team: 'Interesse am Team melden – Kontakt ist Pflicht, das Team meldet sich.',
    },
    titel: 'Titel',
    hinweis: 'Hinweis (optional)',
    ziel: 'Zielmenge (optional)',
    zielHilfe: 'Ist sie erreicht, schließt der Posten. Leer lassen für „so viele wie möglich“.',
    zielPersonen: 'Personenzahl (optional)',
    einheit: 'Einheit',
    einheitHilfe: 'Zum Beispiel „Kuchen“ oder „Salate“.',
    von: 'Zeitfenster von (optional)',
    bis: 'Zeitfenster bis',
    frist: 'Frist (optional)',
    fristHilfe: 'Danach sind keine Zusagen mehr möglich.',
    speichern: 'Speichern',
    loeschen: 'Posten löschen',
    loeschenFrage: (n: number) =>
      n > 0 ? `Posten mit ${n} ${n === 1 ? 'Zusage' : 'Zusagen'} wirklich löschen?` : 'Posten wirklich löschen?',
  },

  kopie: {
    titel: 'Für nächstes Jahr kopieren',
    text: 'Alle Posten werden übernommen, Zusagen nicht. Zeitfenster und Fristen verschieben sich mit.',
    beginn: 'Neuer erster Tag',
    slug: 'Neuer Kurzname',
    knopf: 'Kopie anlegen',
  },

  mitglied: {
    titel: 'Teammitglieder',
    text: 'Teammitglieder können sich per E-Mail-Link anmelden und alles im Team-Bereich bearbeiten.',
    name: 'Name',
    email: 'E-Mail-Adresse',
    hinzufuegen: 'Hinzufügen',
    entfernen: 'Entfernen',
    entfernenFrage: (name: string) => `${name} wirklich aus dem Team entfernen?`,
    du: '(Sie)',
  },

  druck: {
    drucken: 'Drucken',
    machMit: 'Machen Sie mit!',
    esFehltNoch: 'Es fehlt noch:',
    allesDa: 'Im Moment ist alles da – vielen Dank!',
    qrHilfe: 'QR-Code mit dem Handy scannen und mit einem Tipp zusagen:',
    oderAnrufen: 'Oder rufen Sie an:',
    liste: 'Liste zum Abhaken',
    stand: (datum: string) => `Stand: ${datum}`,
    haken: 'Da',
    name: 'Name',
    anzahl: 'Anzahl',
    was: 'Was genau',
    kontakt: 'Kontakt',
    nachricht: 'Nachricht',
    leer: 'Keine Zusagen',
  },

  fehler: {
    allgemein: 'Bitte prüfen Sie die markierten Felder.',
    netzwerk: 'Das hat nicht geklappt. Bitte prüfen Sie die Internetverbindung.',
    feld(feld: string, code: string): string {
      const speziell: Record<string, string> = {
        'slug.format': 'Nur Kleinbuchstaben, Ziffern und Bindestriche, z. B. ortsfest-2027.',
        'slug.unique': 'Dieser Kurzname ist schon vergeben.',
        'ends_at.order': 'Das Ende liegt vor dem Beginn.',
        'slot_ends_at.order': 'Das Ende liegt vor dem Beginn.',
        'slot_starts_at.required': 'Bitte auch den Beginn angeben.',
        'external_url.format': 'Bitte eine vollständige Adresse mit https:// angeben.',
        'email.format': 'Bitte eine gültige E-Mail-Adresse angeben.',
        'email.unique': 'Diese Adresse gehört schon zum Team.',
        'start_date.required': 'Bitte ein Datum angeben.',
      }
      const allgemein: Record<string, string> = {
        required: 'Bitte ausfüllen.',
        number: 'Bitte eine Zahl größer als 0.',
        length: 'Das ist zu lang.',
        format: 'Bitte prüfen.',
        cast: 'Bitte prüfen.',
        consent: 'Bitte die Einwilligung bestätigen – oder den Kontakt leer lassen.',
      }
      return speziell[`${feld}.${code}`] ?? allgemein[code] ?? 'Bitte prüfen.'
    },
  },
}
