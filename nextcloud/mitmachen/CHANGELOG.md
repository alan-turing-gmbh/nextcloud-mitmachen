# Änderungen

Alle nennenswerten Änderungen an der App „Mitmachen“. Aufbau nach
[Keep a Changelog](https://keepachangelog.com/de/1.1.0/), Versionen nach
[Semantic Versioning](https://semver.org/lang/de/).

## [Unreleased]

## 0.6.0 – 2026-12-17

### Hinzugefügt
- Name der Organisation und Gruß unter den E-Mails als Einstellung unter Verwaltung → Mitmachen.
  Ohne Eintrag gilt der Name aus Verwaltung → Design. Der Name steht im Kopf und Titel der
  öffentlichen Seiten, auf dem Aushang und als Absender der E-Mails.
- Wie die Termine im Dienstplan heißen, stellt jede Organisation unter Verwaltung → Mitmachen
  selbst ein, in Einzahl und Mehrzahl (etwa „Gottesdienst“ und „Gottesdienste“, „Probe“ und
  „Proben“); ohne Eintrag „Termin“ und „Termine“. Dazu eine zuschaltbare Farbmarkierung je
  Termin, zum Beispiel für die liturgische Farbe.
- Daten einlesen im Browser unter Verwaltung → Mitmachen: Dienstplan-Tabelle, Termine und der
  Export der bisherigen Mitmach-App, jeweils erst zur Probe. Die Kommandozeile ist dafür nicht mehr nötig.

### Geändert
- Der Dienstplan ist nicht mehr auf Gottesdienste zugeschnitten. Klassen, Tabelle
  (`mitmachen_appointments`, Spalte `appointment_id`) und Adressen (`/termin/…`) heißen
  allgemein; Texte und Beispiele passen für jede Art von Termin. Installationen einer
  Vorabversion bitte neu einrichten.
- Die öffentlichen Seiten und die Kalenderblätter im Dashboard nehmen die Farbe aus
  Verwaltung → Design, wenn weiße Schrift darauf gut lesbar ist, sonst Violett.
- Das Einlesen einer Tabelle erkennt die Titelspalte auch als „Titel“, „Termin“ oder
  „Bezeichnung“ und die Besonderheiten auch als „Hinweis“.
- Die Befehle `mitmachen:dienstplan:einlesen`, `mitmachen:termine:einlesen` und `mitmachen:alt:einlesen`
  nutzen dieselben Regeln wie das Hochladen im Browser (`Service/Einlesen`).
- Entwickelt und getestet wird nur noch mit MariaDB 11.8.
- Hinweistexte ohne „Gemeindebrief“, „Gemeindebüro“ und „unsere Gemeinde“, damit die App auch
  für Vereine und andere Gruppen passt.
- Lizenzangabe als SPDX-Kennung (`AGPL-3.0-or-later`), Beschreibung auch auf Englisch,
  Verweise auf Repository und Fehlermeldungen.

### Behoben
- `tests/run.php` meldet einen Abbruch mitten im Lauf jetzt als Fehler statt still mit 0 zu enden.

## 0.5.0 – 2026-11-17

### Hinzugefügt
- Team-Bereich mit Formularen: Veranstaltungen und Posten anlegen, ändern, löschen, für das
  nächste Jahr kopieren; Zusagen für andere eintragen und zurücknehmen.
- Aushang als A4-Seite mit eigenem QR-Code und Liste zum Abhaken.
- Erinnerung zwei Tage vorher und Löschlauf 30 Tage nach der Veranstaltung, auch für Anfragen.
- E-Mail an angefragte Personen; Übernahme der Zusagen vom bisherigen Server
  (`occ mitmachen:alt:einlesen`), mit gültigen Links aus alten Bestätigungen.

## 0.4.0

### Hinzugefügt
- Anfragen an bestimmte Personen mit dem Widget „Anfragen an mich“, Rückmeldung und Übernahme
  von Posten mit einem Klick; Posten „nur für Angefragte“.

## 0.3.0

### Hinzugefügt
- Die öffentlichen Seiten laufen in der Nextcloud: Zusagen ohne Konto, Bestätigung, „Meine Zusage“,
  Kalender, E-Mails an Ansprechperson und Vertretung, Widgets „Nächste Termine“ und
  „Hier fehlt noch etwas“.

## 0.2.0

### Hinzugefügt
- Dienstplan (zunächst für Gottesdienste) mit Widgets „Offene Dienste“ und „Meine Dienste“, persönlichen
  Links für Personen ohne Konto und Diensten, die nur bestimmte Gruppen übernehmen.

## 0.1.0

### Hinzugefügt
- Erste Fassung: Widgets mit Daten der bisherigen Mitmach-App auf einem eigenen Server.
