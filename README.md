# Mitmachen

*A Nextcloud app with volunteer sign-up pages and a duty roster for parishes, clubs and
other groups. The user interface is in German.*

„Mitmachen“ ist eine App für Nextcloud 35. Sie hilft Gemeinden, Vereinen und anderen
Gruppen, Ehrenamtliche zu finden und Dienste zu verteilen.

Webseite mit Bildern: <https://alan-turing-gmbh.github.io/nextcloud-mitmachen/>

- **Mitmach-Seiten:** Jeder Aufruf bekommt eine öffentliche Seite. Dort sagt man ohne Konto
  mit einem Tipp zu und sieht, was noch fehlt. Ein Kalender zeigt alle Termine. Das Team
  legt Veranstaltungen in der Nextcloud an, sieht die Zusagen, trägt für andere ein und
  druckt Aushang mit QR-Code und Liste zum Abhaken. Zwei Tage vorher erinnert die App per
  E-Mail; 30 Tage nach der Veranstaltung löscht sie Namen und Kontaktdaten.
- **Anfragen an bestimmte Personen:** Steht schon fest, wer mitmacht, fragt das Team diese
  Personen an. Sie antworten im Widget „Anfragen an mich“.
- **Dienstplan:** Wer macht die Technik, wer steht an der Kasse, wer liest? Offene Dienste
  übernimmt man mit einem Klick; wer kein Konto hat, bekommt einen persönlichen Link. Wie die
  Termine heißen, legt jede Organisation selbst fest, etwa Gottesdienste, Proben oder
  Schichten, auf Wunsch mit Farbmarkierung.

Fünf Widgets für das Dashboard zeigen nächste Termine, wo noch Hilfe fehlt, Anfragen, offene
und eigene Dienste.

## Installation

Über den App Store der Nextcloud: Apps → „Mitmachen“ suchen → „Herunterladen und
aktivieren“. Ohne App Store: das Paket `mitmachen-<version>.tar.gz` nach `custom_apps/`
entpacken und mit `occ app:enable mitmachen` einschalten.

Eingerichtet wird alles unter Verwaltung → Mitmachen: Name der Organisation, Gruß unter den
E-Mails, wie die Termine im Dienstplan heißen, die Gruppen für das Team und für die
Verwaltung des Dienstplans. Dort lassen sich auch eine Dienstplan-Tabelle (Markdown, etwa aus
Excel) und Veranstaltungen (JSON) einlesen, jeweils erst zur Probe. Beispiele:
[`nextcloud/beispiel-dienstplan.md`](nextcloud/beispiel-dienstplan.md) und
[`nextcloud/beispiel-termine.json`](nextcloud/beispiel-termine.json).

Für die E-Mails muss unter Verwaltung → Grundeinstellungen ein Mailserver eingetragen sein.

## Datenschutz

- Keine externen Schriften, Skripte oder Statistikdienste. Die App ruft keine fremden Server auf.
- Bei einer Zusage wird nur gespeichert, was nötig ist; Kontaktdaten nur mit Einwilligung.
  30 Tage nach der Veranstaltung löscht die App Namen und Kontaktdaten.
- Von Personen ohne Konto im Dienstplan speichert die App nur den Namen.
- Die Namen im Dienstplan sehen nur angemeldete Benutzer der Nextcloud.

## Entwicklung

Voraussetzungen: Docker mit Compose, Node.js 24 und Python 3 (nur die Standardbibliothek).

```sh
cd nextcloud
./einrichten.sh          # Nextcloud 35, MariaDB 11.8, Redis, Mailpit, Beispielkonten und -daten
docker compose down      # stoppen; die Daten bleiben in den Docker-Volumes
```

Danach läuft die Nextcloud unter <http://localhost:4480>, die öffentlichen Seiten unter
<http://localhost:4480/apps/mitmachen/>; E-Mails fängt Mailpit unter <http://localhost:4425>
ab. Die Passwörter erzeugt `einrichten.sh` in `nextcloud/.env` (nicht im Repository). Die
Beispieldaten sind die einer erfundenen Kirchengemeinde („Musterstadt“); alle Personen sind
erfunden.

Die App liegt direkt aus `nextcloud/mitmachen/` in der Nextcloud; geänderte PHP-Dateien wirken
sofort. Neue Adressen in `appinfo/routes.php` kennt die Nextcloud erst nach
`docker compose restart app`. Die öffentlichen Seiten sind eine kleine React-Oberfläche in
`frontend/`; gebaut wird sie mit `cd frontend && npm ci && npm run build:nextcloud` nach
`nextcloud/mitmachen/oeffentlich/`.

### Tests

```sh
cd nextcloud
docker compose exec -u www-data app php custom_apps/mitmachen/tests/run.php
python3 -I test_mitmachen.py
python3 -I test_dienstplan.py
python3 -I test_anfragen.py
python3 -I test_team.py
cd ../frontend && npm test
```

Die Python-Tests arbeiten gegen die laufende Entwicklungs-Nextcloud, legen eigene Testdaten
an und räumen sie wieder weg.

### Paket

`nextcloud/paket.sh` baut die öffentlichen Seiten und erzeugt
`nextcloud/dist/mitmachen-<version>.tar.gz` (ohne Tests). Wie die App aufgebaut ist, steht in
[`nextcloud/TECHNIK.md`](nextcloud/TECHNIK.md), die Änderungen in
[`nextcloud/mitmachen/CHANGELOG.md`](nextcloud/mitmachen/CHANGELOG.md).

## Mitwirken und Sicherheit

Fehler und Wünsche gern als Issue. Wie Beiträge aussehen sollen, steht in
[`CONTRIBUTING.md`](CONTRIBUTING.md). Sicherheitslücken bitte vertraulich melden, siehe
[`SECURITY.md`](SECURITY.md).

## Lizenz

AGPL-3.0-or-later, siehe [`LICENSE`](LICENSE). Die öffentlichen Seiten enthalten Pakete unter
der MIT-Lizenz, siehe
[`nextcloud/mitmachen/THIRD_PARTY_NOTICES.md`](nextcloud/mitmachen/THIRD_PARTY_NOTICES.md).
