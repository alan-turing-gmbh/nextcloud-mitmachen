# Technik der Nextcloud-App „Mitmachen“

Stand: Version 0.5.0, Nextcloud 35. Dieses Dokument beschreibt, woraus die App besteht,
wie die Teile miteinander sprechen und wo sie in die Nextcloud eingehängt ist.
Bedienung und Einrichtung stehen in [README.md](README.md). Die ausführliche
Fassung mit Diagrammen, nach arc42 gegliedert, ist `docs/Technische-Architektur-Mitmachen.html`
(und `.pdf`), gebaut mit `docs/technik/bauen.py`.

## 1. Überblick

Die App ist ein Verzeichnis `mitmachen/`, das in `custom_apps/` der Nextcloud liegt.
Sie bringt keinen eigenen Server mit. Datenbank, Anmeldung, Mailversand und Cron
kommen von der Nextcloud.

```
Browser ohne Konto              Browser mit Konto                  Cron der Nextcloud     occ (Kommandozeile)
   │  React-Oberfläche             │  PHP-Seiten, Dashboard             │                      │
   │  JSON über /api/…             │  Formulare mit requesttoken        │                      │
   ▼                               ▼                                    ▼                      ▼
┌───────────────────────────────────────────────────────────────────────────────────────────────────┐
│ Einstieg     Controller (lib/Controller) · Dashboard-Widgets (lib/Dashboard)                     │
│              Hintergrundaufgaben (lib/BackgroundJob) · Befehle (lib/Command) · Listener          │
├───────────────────────────────────────────────────────────────────────────────────────────────────┤
│ Dienste      EventService · SignupService · AskService · RosterService · Housekeeping · Mails    │
│ (lib/Service) reine Klassen: EventRules · SignupRules · AskRules · Status · Texte · Zeit · Qr    │
│              Einlesen: EventImport · RosterImport · LegacyImport                                 │
├───────────────────────────────────────────────────────────────────────────────────────────────────┤
│ Daten        je Tabelle eine Entity und ein QBMapper (lib/Db)                                     │
└───────────────────────────────────────────────────────────────────────────────────────────────────┘
       │                                   │
       ▼                                   ▼
 Tabellen oc_mitmachen_*            Schnittstellen der Nextcloud (OCP\…):
 in der Datenbank der Nextcloud     Konten, Gruppen, Sitzung, Mailer, Jobliste, App-Einstellungen, URLs
```

Die Regel für Abhängigkeiten: Einstiege rufen Dienste, Dienste rufen Mapper. Ein
Controller greift nie selbst auf die Datenbank zu, und ein Mapper kennt keine Regeln.

## 2. Wie die App in die Nextcloud eingehängt ist

Die Nextcloud lädt Apps über feste Stellen. Diese nutzt die App:

| Stelle der Nextcloud | Datei | Was dort steht |
| --- | --- | --- |
| App-Beschreibung | `appinfo/info.xml` | Name, Version, erlaubte Nextcloud-Version (35), Navigationseintrag „Dienstplan“, Verwaltungsseite, `occ`-Befehle, Hintergrundaufgaben |
| Routen | `appinfo/routes.php` | Adresse → Methode eines Controllers. `team_edit#newEvent` heißt `TeamEditController::newEvent()`. |
| Start der App | `lib/AppInfo/Application.php` (`IBootstrap`) | `register()`: fünf Dashboard-Widgets und der Listener für gelöschte Konten. `boot()`: Navigationseintrag „Mitmachen“, nur für das Team. |
| Abhängigkeiten | Konstruktoren | Die Nextcloud setzt alle Klassen selbst zusammen (Autowiring über die Typen der Konstruktor-Parameter). Es gibt keine eigene Verdrahtung. |
| Datenbankschema | `lib/Migration/Version…php` | Legt beim Einschalten und bei `occ upgrade` Tabellen und Spalten an. |
| Übersetzungen | `l10n/de.json`, `l10n/de_DE.json` | Quelltexte sind englisch (`$l->t()`), übersetzt in „du“ und „Sie“. Texte an die Gemeinde (E-Mails, Aushang) stehen deutsch in `Service/Texte.php`. |
| Vorlagen | `templates/*.php` | PHP-Vorlagen; `p()` maskiert jede Ausgabe. |
| Verwaltung | `lib/Settings/Admin.php`, `AdminSection.php` | Seite Verwaltung → Mitmachen |

Zugriffsschutz setzt die Nextcloud über Attribute an den Controller-Methoden durch:

| Attribut | Wirkung |
| --- | --- |
| keines | nur Administratoren, mit CSRF-Schutz (so die Formulare der Verwaltung) |
| `#[NoAdminRequired]` | jedes angemeldete Konto |
| `#[PublicPage]` | auch ohne Anmeldung |
| `#[NoCSRFRequired]` | für Seiten, die man per Link aufruft (GET) |
| `#[UseSession]` | die Methode darf die Sitzung schreiben (Meldung für die nächste Seite) |
| `#[AnonRateLimit]`, `#[BruteForceProtection]` | Bremsen der Nextcloud für öffentliche Adressen |

Ob jemand zum Team oder zur Verwaltung des Dienstplans gehört, prüft die App danach
selbst (`TeamAccess::isTeam()`, `RosterService::isPlanner()`): Administratoren und
eine Gruppe, deren Name in den App-Einstellungen steht (`team_group`, `planner_group`).

Weitere Einstellungen unter Verwaltung → Mitmachen, gelesen von `Service/Organisation`:

| Schlüssel | Bedeutung | ohne Eintrag |
| --- | --- | --- |
| `org_name` | Name der Organisation: Kopf und Titel der öffentlichen Seiten (`data-name` an `#root`), Aushang, Absender und Fußzeile der E-Mails | Name aus Verwaltung → Design (`OCP\Defaults::getName()`) |
| `mail_signature` | Gruß unter „Herzliche Grüße“ in den E-Mails | der Name |
| `roster_term_one`, `roster_term_many` | wie ein Termin im Dienstplan heißt, in Einzahl und Mehrzahl, zum Beispiel „Gottesdienst“ und „Gottesdienste“ | „Termin“ und „Termine“ |
| `roster_colours` | Farbmarkierung je Termin (Wahrheitswert), etwa für die liturgische Farbe | aus |

Die Hauptfarbe der öffentlichen Seiten und der Kalenderblätter kommt aus Verwaltung → Design
(`OCP\Defaults::getColorPrimary()`), wenn weiße Schrift darauf einen Kontrast von mindestens
4,5 : 1 hat, sonst Violett (`Organisation::colour()`).

Die Sätze mit den Wörtern des Dienstplans stehen in `Service/Begriffe`, mit Platzhaltern für
Einzahl (`%1$s`) und Mehrzahl (`%2$s`), übersetzt in `l10n/de.json` und `l10n/de_DE.json`.
Sie sind so gebaut, dass jedes Wort grammatisch passt: die Einzahl nie hinter Artikel oder
Adjektiv, die Mehrzahl nur in der Grundform. Die E-Mail-Texte
(`Service/Texte`) bekommen Name und Gruß als `Absender` übergeben und bleiben reine Funktionen.

## 3. Einstiege

### 3.1 Controller

| Controller | Für wen | Aufgabe |
| --- | --- | --- |
| `OeffentlichController` | alle | Liefert das Gerüst der öffentlichen Seiten aus (`templates/oeffentlich.php`), ohne Kopfzeile der Nextcloud. |
| `ApiController` | alle | JSON-Schnittstelle der öffentlichen Seiten: Veranstaltungen, Kalender, Zusage anlegen, „Meine Zusage“ ansehen, zurücknehmen, Kontakt löschen. |
| `TeamBase` (abstrakt) | Team | Gemeinsames: Zugang, Seitengerüst, Texte zu Eingabefehlern. |
| `TeamController` | Team | Übersicht, Veranstaltung mit Zusagen, Personen anfragen, für jemanden eintragen, Zusage zurücknehmen. |
| `TeamEditController` | Team | Formulare: Veranstaltung und Posten anlegen, ändern, löschen, kopieren. |
| `TeamPrintController` | Team | Aushang mit QR-Code und Liste zum Abhaken, als eigene Seiten zum Drucken. |
| `RosterController` (abstrakt) | Konten | Gemeinsames der Dienstplan-Seiten. |
| `PlanController` | Konten | Dienstplan ansehen, Dienst übernehmen und abgeben. |
| `AskController` | Angefragte | „Anfragen an mich“: zurückmelden, Posten übernehmen und abgeben. |
| `ManageController` | Verwaltung des Dienstplans | Termine, Dienste, Personen ohne Konto, andere eintragen. |
| `LinkController` | Personen ohne Konto | Seite hinter dem persönlichen Link. |
| `SettingsController` | Administratoren | Speichert die beiden Gruppen. |
| `IconController` | Konten | Kalenderblatt als SVG für die Widgets. |

### 3.2 Dashboard-Widgets

Alle Widgets liefern ihre Einträge über die Schnittstelle `IAPIWidgetV2`; das Dashboard
der Nextcloud zeichnet sie. Eigenes JavaScript gibt es dafür nicht.

| Widget | Klasse | Quelle |
| --- | --- | --- |
| Anfragen an mich | `AskedWidget` (`IConditionalWidget`: nur für Angefragte) | `AskService::forUser()` |
| Offene Dienste, Meine Dienste | `OpenDutiesWidget`, `MyDutiesWidget` | `RosterService` |
| Nächste Termine, Hier fehlt noch etwas | `UpcomingWidget`, `HelpNeededWidget` | `EventService` (nur öffentliche Posten) |

### 3.3 Hintergrundaufgaben, Befehle, Listener

| Art | Klasse | Auslöser | Ruft |
| --- | --- | --- | --- |
| Aufgabe | `MailJob` (einmalig) | eine Mail ist gescheitert | `Mails::retry()` |
| Aufgabe | `ReminderJob` (stündlich) | Cron | `Housekeeping::remind()` |
| Aufgabe | `CleanupJob` (täglich) | Cron | `Housekeeping::cleanup()` |
| Befehl | `mitmachen:termine:einlesen` | Mensch | `EventImport`, `EventService::create()`, `AskService::ask()` |
| Befehl | `mitmachen:dienstplan:einlesen` | Mensch | `RosterImport`, `RosterService` |
| Befehl | `mitmachen:alt:einlesen` | Mensch | `LegacyImport` |
| Befehl | `mitmachen:lauf erinnern\|aufraeumen` | Mensch | `Housekeeping` |
| Listener | `UserDeletedListener` | Konto wird gelöscht | `RosterService::forgetUser()`, `AskService::forgetUser()` |

## 4. Dienste

| Dienst | Zuständig für | Benutzt |
| --- | --- | --- |
| `EventService` | Veranstaltungen und Posten lesen, mit Stand versehen, anlegen, ändern, kopieren, löschen | `EventRules`, `Status`, `Zeit`; Mapper für Veranstaltungen, Posten, Zusagen, Anfragen |
| `SignupService` | Zusage anlegen (mit Sperre), finden, zurücknehmen, Kontakt löschen | `SignupRules`, `Status`, `Mails` |
| `AskService` | Anfragen: anfragen, entfernen, zurückmelden, Posten übernehmen und abgeben | `AskRules`, `SignupService`, `EventService`, `Mails`, Konten und Gruppen |
| `RosterService` | Dienstplan: Tafel aufbauen, eintragen, austragen, Personen ohne Konto | eigene Mapper, Konten und Gruppen |
| `Housekeeping` | Erinnern und Aufräumen | Mapper, `Mails` |
| `Mails` | Alle E-Mails; erneuter Versuch über `MailJob` | `Texte`, Mailer und Jobliste der Nextcloud |
| `TeamAccess` | Wer zum Team gehört | App-Einstellungen, Gruppen |
| `Flash` | Meldung für die nächste Seite | Sitzung |

Reine Klassen ohne Datenbank und ohne Nextcloud, deshalb leicht zu testen
(`tests/run.php`):

| Klasse | Inhalt |
| --- | --- |
| `EventRules`, `SignupRules`, `AskRules` | Prüfen Eingaben. Ergebnis: bereinigte Werte und Fehlercodes je Feld (`required`, `length`, `format`, …). Die Texte dazu stehen an der Oberfläche. |
| `Status` | Stand eines Postens: zugesagt, frei, offen oder geschlossen (voll, Frist, vorbei); „was fehlt noch“. |
| `Texte` | Alle deutschen Texte an die Gemeinde: E-Mails, „Es fehlt noch“, „Wer macht was“. |
| `Zeit` | Rechnen und Schreiben in Berliner Zeit; gespeichert wird Unix-Zeit. |
| `Qr` | QR-Code als SVG (Byte-Modus, Fehlerkorrektur M, Versionen 1 bis 10). |
| `PublicJson` | Was die öffentliche Schnittstelle zeigt: Zahlen und „Was genau?“, nie Namen. |

Dieselben Regeln gelten für jeden Weg: Eine Zusage von der öffentlichen Seite, eine vom
Team und ein übernommener Posten einer angefragten Person laufen alle durch
`SignupService::create()`.

## 5. Daten

```
mitmachen_events ──1:n── mitmachen_items ──1:n── mitmachen_signups
       │                                              (uid: Konto, wenn eine angefragte Person zusagt)
       └────1:n── mitmachen_asks (event_id, uid, state, answer)

mitmachen_appointments ──1:n── mitmachen_assign ──n:1── mitmachen_duties
                                  │
                                  └── entweder user_id (Konto) oder person_id → mitmachen_persons (Name, Link)
```

| Tabelle (`oc_` davor) | Entity | Wichtige Spalten |
| --- | --- | --- |
| `mitmachen_events` | `Event` | `slug` (eindeutig), `starts_at`, `ends_at`, `contact_uid`, `deputy_uid`, `external_url` |
| `mitmachen_items` | `Item` | `kind` (attend, bring, help, team), `target`, `unit`, `slot_*`, `deadline`, `internal` |
| `mitmachen_signups` | `Signup` | `name`, `count`, `what`, `contact`, `consent_at`, `cancel_token` (eindeutig), `by_team`, `uid`, `reminded_at`, `anonymized_at` |
| `mitmachen_asks` | `Ask` | `event_id` + `uid` (eindeutig), `hint`, `state` (open, yes, no), `answer` |
| `mitmachen_appointments`, `_duties`, `_assign`, `_persons` | `Appointment`, `Duty`, `Assignment`, `Person` | Dienstplan |

Fremdschlüssel legt die Nextcloud nicht an. Zusammengehöriges löschen deshalb die
Dienste selbst, in einer Transaktion (`EventService::delete()`, `deleteItem()`,
`AskService::remove()`).

Zwei Fallen der Nextcloud-Entities, die hier schon einmal zugeschlagen haben:

- Der Vorgabewert in der PHP-Klasse muss dem der Datenbank entsprechen. Sonst hält die
  Entity den Wert für unverändert und schreibt ihn nicht.
- Boolesche Spalten müssen `NULL` erlauben (Vorgabe der Nextcloud für alle Datenbanken).

## 6. Abläufe

### 6.1 Zusage von der öffentlichen Seite

```
Browser                  ApiController         SignupService                 Datenbank          Mails
  │ POST /api/items/7/signups (JSON, Kopf OCS-APIRequest)
  ├──────────────────────────►│ signup()
  │                           ├────────────────────►│ create(7, Eingaben)
  │                           │                     │ BEGIN
  │                           │                     ├── Posten 7 lesen und sperren (FOR UPDATE) ─►│
  │                           │                     │   SignupRules::validate()
  │                           │                     │   Status::of(): offen? genug frei?
  │                           │                     ├── Zusage einfügen ───────────────────────►│
  │                           │                     │ COMMIT
  │                           │                     ├── confirmation(), signupCreated() ────────────────►│ Mailserver
  │◄── 201 {token} (Schlüssel für „Meine Zusage“) ──┤                                                    │ gescheitert → MailJob
```

Die Sperre auf dem Posten ist der Schutz gegen Überbuchung: Zwei gleichzeitige Zusagen
auf den letzten Platz laufen nacheinander durch die Prüfung, die zweite bekommt
`too_many` oder `closed`.

Die öffentliche Oberfläche schickt bei jeder ändernden Anfrage den Kopf
`OCS-APIRequest: true`. Fremde Webseiten können ihn nicht setzen; damit ist der
CSRF-Schutz der Nextcloud erfüllt, ohne dass die Seite einen Schlüssel braucht.

### 6.2 Formular im Team-Bereich

```
Browser                           TeamEditController                         EventService
  │ GET /team/neu                        │
  ├─────────────────────────────────────►│ newEvent() → Vorlage team-formular
  │ POST /team/neu (requesttoken)        │
  ├─────────────────────────────────────►│ createEvent()
  │                                      │   Zeiten umrechnen (Zeit::parseLocal)
  │                                      │   EventRules::event() → Fehler?
  │◄── 422, Formular mit Eingaben ───────┤   ja
  │                                      ├── nein ──────────────────────────────►│ create()
  │                                      │   Flash::ok("Angelegt …")
  │◄── 303 nach /team/v/{id} ────────────┤
  │ GET /team/v/{id}                     │
  ├─────────────────────────────────────►│ TeamController::event(): Flash::take() zeigt die Meldung einmal
```

Die Seiten hinter der Anmeldung haben kein eigenes JavaScript. Jede Änderung ist ein
Formular mit `requesttoken`; danach leitet die App weiter (Post/Redirect/Get), damit
ein Neuladen nichts doppelt absendet. Ausnahme: `js/drucken.js` auf den beiden
Druckseiten öffnet nur den Druckdialog.

### 6.3 Anfrage an bestimmte Personen

```
Team                     AskService            Mails           Angefragte Person
 │ ask(Veranstaltung, Konto, Vorschlag)
 ├──────────────────────►│ Anfrage speichern (state open)
 │                       ├── asked() ───────────►│ E-Mail „Bitte um Rückmeldung“
 │                                                       │ Widget „Anfragen an mich“ (AskedWidget)
 │                                                       │ Seite /anfragen/{id} (AskController)
 │                       │◄── answer(yes, Text) oder take(Posten) ──┤
 │                       │    take() → SignupService::create(…, uid)   ← zählt öffentlich mit
 │◄── askAnswered(): E-Mail an Ansprechperson und Vertretung ───────┤
```

### 6.4 Erinnern und Aufräumen

```
Cron der Nextcloud ──► ReminderJob (stündlich) ──► Housekeeping::remind()
                           SignupMapper::findUnreminded() → je Zusage reminderDue()? → Mails::reminder() → reminded_at setzen
                   ──► CleanupJob (täglich) ──► Housekeeping::cleanup()
                           Veranstaltungen, die seit 30 Tagen vorbei sind:
                           SignupMapper::anonymizeByItems() · AskMapper::deleteByEvents()
```

`Housekeeping::reminderDue()` ist eine reine Funktion: Beginn in den nächsten 48 Stunden,
E-Mail mit Einwilligung, noch nicht erinnert, Zusage älter als ein Tag, kein Team-Posten.
Scheitert eine Erinnerung, bleibt `reminded_at` leer und der nächste Lauf versucht es wieder.

## 7. Die öffentliche Oberfläche

Die öffentlichen Seiten sind die React-Anwendung aus `../frontend` (TypeScript, Vite),
dieselbe wie in der bisherigen Elixir-App.

| Schritt | Was passiert |
| --- | --- |
| Bauen | `npm run build:nextcloud` schreibt `mitmachen.js` und `mitmachen.css` nach `mitmachen/oeffentlich/` (nicht im Repository; `paket.sh` baut sie frisch). |
| Ausliefern | `OeffentlichController` gibt `templates/oeffentlich.php` als `TemplateResponse` mit `RENDER_AS_BLANK` aus: eigenes HTML-Gerüst, Skript mit der Nonce der Nextcloud (`$_['cspNonce']`). |
| Adressen | `frontend/src/basis.ts` erkennt am Pfad, dass die Seite unter `…/apps/mitmachen` läuft, und setzt das vor alle Seiten- und API-Adressen. |
| Routen | Für jede Seite der Oberfläche gibt es eine Route, die dasselbe Gerüst liefert (`/`, `/kalender`, `/v/{slug}`, `/v/{slug}/p/{id}`, `/z/{token}`). |

Die Sicherheitsrichtlinie der Nextcloud (CSP) gilt auch hier: Skripte nur mit Nonce,
keine fremden Quellen. Schriften, Skripte oder Statistikdienste von außen gibt es nicht.

## 8. Schutz und Datenschutz in der Technik

| Gefahr | Schutz | Wo |
| --- | --- | --- |
| Überbuchung bei gleichzeitigen Zusagen | Zeilensperre in einer Transaktion | `ItemMapper::lock()`, `SignupService::create()` |
| Formulare von fremden Seiten (CSRF) | `requesttoken` der Nextcloud; öffentlich der Kopf `OCS-APIRequest` | Nextcloud, `frontend/src/api.ts` |
| Massenhaft Zusagen | 60 je Adresse in 10 Minuten | `#[AnonRateLimit]` in `ApiController` |
| Spam-Programme | ein für Menschen unsichtbares Feld; ist es ausgefüllt, wird die Zusage abgelehnt | `ApiController::signup()` |
| Schlüssel und Links durchprobieren | Bremse der Nextcloud nach Fehlversuchen | `#[BruteForceProtection]` in `ApiController`, `LinkController` |
| Namen auf öffentlichen Seiten | Die Schnittstelle baut ihre Antwort nur aus Zahlen und „Was genau?“ | `PublicJson` |
| Interne Posten öffentlich | herausgefiltert, bevor etwas öffentlich wird; öffentlich nicht zusagbar | `EventService::publicOnly()`, `SignupService::create()` |
| Kontakt ohne Einwilligung | Regel lehnt ab; gespeichert wird der Zeitpunkt | `SignupRules::validate()` |
| Namen im Protokoll | Protokolliert wird nur die Art der Mail; Adressen in Fehlertexten werden entfernt | `Mails::send()`, `Mails::redact()` |
| Daten bleiben für immer | Löschlauf nach 30 Tagen; Listener beim Löschen eines Kontos | `Housekeeping`, `UserDeletedListener` |
| Skripte in Eingaben (XSS) | `p()` maskiert jede Ausgabe; der QR-Code ist das einzige unmaskierte Stück und stammt aus `Qr::svg()` | `templates/` |

## 9. Tests

| Datei | Art | Prüft |
| --- | --- | --- |
| `mitmachen/tests/run.php` | Regeln, in der Nextcloud ausgeführt | Zeiten, Stand, Texte, Prüfregeln, Einlesen, QR-Code, Erinnerung |
| `test_mitmachen.py` | von außen über HTTP | öffentliche Seiten, Schnittstelle, Zusagen, gleichzeitige Zusagen, E-Mails, Widgets |
| `test_anfragen.py` | von außen | Anfragen, Widget, Rückmelden, Rechte |
| `test_dienstplan.py` | von außen | Dienstplan, Verwaltung, persönlicher Link |
| `test_team.py` | von außen | Team-Formulare, Eintragen, Kopieren, Aushang, Liste, Erinnern, Aufräumen, Übernahme |
| `../frontend` (`npm test`) | Oberfläche | Seiten der React-Anwendung |

Die Tests von außen melden sich mit den Beispiel-Konten an, legen eigene Daten an
(erkennbar am Kurznamen `test-…`) und räumen sie wieder weg. E-Mails fängt Mailpit ab.

Alle Tests laufen gegen MariaDB 11.8, wie bei vielen Hostern von Nextcloud. Die App selbst
nutzt nur den QueryBuilder der Nextcloud und kennt keine Datenbank-Eigenheiten; geprüft werden
andere Datenbanken nicht mehr (bis 0.5.0 auch PostgreSQL 17). Prüfabfragen der Tests laufen über
`testumgebung.sql()`: Felder mit `|`, Wahrheitswerte als `t`/`f`, `NULL` als leerer Text.

## 10. Eine Funktion ergänzen

1. Regel als reine Funktion in `lib/Service` schreiben und in `tests/run.php` prüfen.
2. Dienst erweitern; er wirft `InvalidInput` (Fehlercodes je Feld) oder eine eigene Ausnahme.
3. Controller-Methode mit den passenden Attributen und Route in `appinfo/routes.php`.
4. Vorlage in `templates/`; neue Texte englisch mit `$l->t()` und in beide Dateien unter `l10n/`.
5. Neue Spalte: neue Migration in `lib/Migration`, Version in `appinfo/info.xml` erhöhen,
   `occ upgrade`.
6. Test von außen ergänzen, alle Testreihen laufen lassen, `./paket.sh`.
