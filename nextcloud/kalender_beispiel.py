"""Legt in einer Test-Nextcloud drei Beispielkalender an, wie für die Gemeinde vorgeschlagen.

- „Gottesdienste“: alle Gottesdienste (öffentlich; daraus soll später der Dienstplan lesen)
- „Gemeindetermine“: öffentliche Termine wie Gruppen, Feste, Konzerte (daraus später Mitmachen)
- „Gruppen und Räume“: Internes wie Raumbuchungen, Reinigung, Sitzungen, private Feiern

Die Kalender gehören dem Konto „gemeindebuero“ und sind für Gruppen freigegeben. Alle Termine
sind erfunden. Das Skript kann beliebig oft laufen: Es legt Fehlendes an und überschreibt die
Beispieltermine (feste UIDs), andere Termine bleiben unberührt.

Voraussetzung: Kalender-App installiert, Beispielkonten aus einrichten.sh.
Für die Nextcloud mit MariaDB: NC_URL=http://127.0.0.1:4490 python3 -I kalender_beispiel.py
"""

import base64
import datetime as dt
import os
import sys
import urllib.error
import urllib.request

# testumgebung.py liegt daneben; mit python3 -I steht dieser Ordner nicht im Suchpfad
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import testumgebung  # noqa: E402

HIER = os.path.dirname(os.path.abspath(__file__))
BESITZER = "gemeindebuero"


def lies_env():
    werte = {}
    with open(os.path.join(HIER, ".env"), encoding="utf-8") as datei:
        for zeile in datei:
            zeile = zeile.strip()
            if zeile and not zeile.startswith("#") and "=" in zeile:
                k, v = zeile.split("=", 1)
                werte[k] = v
    return werte


PW = lies_env()["NC_DEMO_PASSWORD"]
AUTH = "Basic " + base64.b64encode(f"{BESITZER}:{PW}".encode()).decode()
DAV = f"{testumgebung.NC}/remote.php/dav/calendars/{BESITZER}"

# Kalender: URI, Anzeigename, Farbe, Freigaben {Gruppe: darf bearbeiten}
KALENDER = [
    ("gottesdienste", "Gottesdienste", "#B7791F",
     {"hauptamtliche": True, "mitmach-team": False, "ehrenamtliche": False}),
    ("gemeindetermine", "Gemeindetermine", "#2E7D32",
     {"hauptamtliche": True, "mitmach-team": True, "ehrenamtliche": False}),
    ("gruppen-und-raeume", "Gruppen und Räume", "#7B1FA2",
     {"hauptamtliche": True, "mitmach-team": False}),
]

KIRCHE = "Dorfkirche Musterstadt"
GH = "Gemeindehaus Musterstadt"
PH = "Pfarrhaus Musterstadt"

# (Kalender, UID, Titel, Beginn, Ende, Ort, Wiederholung, Sichtbarkeit beim Teilen)
TERMINE = [
    # Gottesdienste
    ("gottesdienste", "gd-sonntag", "Gottesdienst", "2026-11-29 10:00", "11:00", KIRCHE, "FREQ=WEEKLY;UNTIL=20270627T090000Z", None),
    ("gottesdienste", "gd-christvesper-krippenspiel", "Christvesper mit Krippenspiel", "2026-12-24 15:00", "16:00", KIRCHE, None, None),
    ("gottesdienste", "gd-christvesper", "Christvesper", "2026-12-24 17:00", "18:00", KIRCHE, None, None),
    ("gottesdienste", "gd-christnacht", "Christnacht", "2026-12-24 23:00", "23:59", KIRCHE, None, None),
    ("gottesdienste", "gd-christfest1", "Gottesdienst am 1. Weihnachtstag", "2026-12-25 10:00", "11:00", KIRCHE, None, None),
    ("gottesdienste", "gd-christfest2", "Gottesdienst am 2. Weihnachtstag", "2026-12-26 10:00", "11:00", KIRCHE, None, None),
    ("gottesdienste", "gd-altjahresabend", "Gottesdienst zum Altjahresabend", "2026-12-31 17:00", "18:00", KIRCHE, None, None),
    # Gemeindetermine (öffentlich)
    ("gemeindetermine", "gt-christenlehre", "Christenlehre", "2026-12-02 15:00", "16:00", GH, "FREQ=WEEKLY;UNTIL=20270630T130000Z", None),
    ("gemeindetermine", "gt-chor", "Chorprobe", "2026-12-02 18:00", "19:30", GH, "FREQ=WEEKLY;UNTIL=20270630T160000Z", None),
    ("gemeindetermine", "gt-krabbelgruppe", "Krabbelgruppe", "2026-12-03 10:30", "12:00", GH, "FREQ=WEEKLY;UNTIL=20270701T083000Z", None),
    ("gemeindetermine", "gt-kirchenkaffee", "Kirchenkaffee und Kinderkirche", "2027-01-03 11:00", "12:00", GH, "FREQ=MONTHLY;BYDAY=1SU;UNTIL=20270606T090000Z", None),
    ("gemeindetermine", "gt-adventsfeier-60plus", "Adventsfeier 60+", "2026-12-11 14:30", "16:30", GH, None, None),
    ("gemeindetermine", "gt-neujahrsempfang", "Neujahrsempfang", "2027-01-10 11:00", "13:00", GH, None, None),
    ("gemeindetermine", "gt-weltgebetstag", "Weltgebetstag", "2027-03-05 18:00", "20:00", KIRCHE, None, None),
    ("gemeindetermine", "gt-osterfruehstueck", "Osterfrühstück", "2027-03-28 08:30", "10:30", GH, None, None),
    ("gemeindetermine", "gt-ortsfest", "Ortsfest Musterstadt", "2027-06-05 14:00", "18:00", "Festwiese Musterstadt", None, None),
    # Gruppen und Räume (intern)
    ("gruppen-und-raeume", "gr-reinigung", "Reinigung Gemeindehaus", "2026-11-30 08:00", "11:00", GH, "FREQ=WEEKLY;UNTIL=20270628T060000Z", None),
    ("gruppen-und-raeume", "gr-dienstberatung", "Dienstberatung", "2026-12-01 10:00", "11:30", PH, "FREQ=WEEKLY;UNTIL=20270629T080000Z", None),
    ("gruppen-und-raeume", "gr-konfirmanden", "Konfirmandenunterricht", "2026-12-03 17:00", "18:30", GH, "FREQ=WEEKLY;UNTIL=20270701T150000Z", None),
    ("gruppen-und-raeume", "gr-gkr", "Sitzung Gemeindekirchenrat", "2026-12-21 19:30", "21:30", PH, "FREQ=MONTHLY;BYDAY=3MO;UNTIL=20270621T173000Z", None),
    ("gruppen-und-raeume", "gr-generalprobe", "Generalprobe Krippenspiel", "2026-12-23 13:30", "15:00", KIRCHE, None, None),
    ("gruppen-und-raeume", "gr-familienfeier", "Familienfeier Beispiel (Vermietung)", "2026-12-19 14:00", "18:00", GH, None, "CONFIDENTIAL"),
]

VTIMEZONE = """BEGIN:VTIMEZONE
TZID:Europe/Berlin
BEGIN:DAYLIGHT
TZOFFSETFROM:+0100
TZOFFSETTO:+0200
TZNAME:CEST
DTSTART:19700329T020000
RRULE:FREQ=YEARLY;BYMONTH=3;BYDAY=-1SU
END:DAYLIGHT
BEGIN:STANDARD
TZOFFSETFROM:+0200
TZOFFSETTO:+0100
TZNAME:CET
DTSTART:19701025T030000
RRULE:FREQ=YEARLY;BYMONTH=10;BYDAY=-1SU
END:STANDARD
END:VTIMEZONE"""


def anfrage(methode, url, body=None, typ="application/xml; charset=utf-8"):
    req = urllib.request.Request(url, method=methode, data=body.encode() if body else None,
                                 headers={"Authorization": AUTH, "Content-Type": typ})
    try:
        with urllib.request.urlopen(req) as antwort:
            return antwort.status
    except urllib.error.HTTPError as fehler:
        return fehler.code


def ics(uid, titel, beginn, ende, ort, regel, klasse):
    tag, zeit = beginn.split(" ")
    start = tag.replace("-", "") + "T" + zeit.replace(":", "") + "00"
    stop = tag.replace("-", "") + "T" + ende.replace(":", "") + "00"
    stempel = dt.datetime.now(dt.timezone.utc).strftime("%Y%m%dT%H%M%SZ")
    zeilen = [
        "BEGIN:VCALENDAR", "VERSION:2.0", "PRODID:-//Mitmachen//Beispielkalender//DE",
        VTIMEZONE, "BEGIN:VEVENT", f"UID:beispiel-{uid}@musterstadt.example", f"DTSTAMP:{stempel}",
        f"DTSTART;TZID=Europe/Berlin:{start}", f"DTEND;TZID=Europe/Berlin:{stop}",
        f"SUMMARY:{titel}", f"LOCATION:{ort}", "DESCRIPTION:Erfundener Beispieltermin.",
    ]
    if regel:
        zeilen.append(f"RRULE:{regel}")
    if klasse:
        zeilen.append(f"CLASS:{klasse}")
    zeilen += ["END:VEVENT", "END:VCALENDAR"]
    return "\r\n".join("\r\n".join(z.split("\n")) for z in zeilen) + "\r\n"


fehler = 0
for uri, name, farbe, freigaben in KALENDER:
    status = anfrage("MKCALENDAR", f"{DAV}/{uri}/", f"""<?xml version="1.0" encoding="UTF-8"?>
<c:mkcalendar xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav" xmlns:a="http://apple.com/ns/ical/">
 <d:set><d:prop>
  <d:displayname>{name}</d:displayname>
  <a:calendar-color>{farbe}</a:calendar-color>
  <c:supported-calendar-component-set><c:comp name="VEVENT"/></c:supported-calendar-component-set>
 </d:prop></d:set>
</c:mkcalendar>""")
    angelegt = {201: "angelegt", 405: "schon vorhanden"}.get(status)
    if angelegt is None:
        fehler += 1
    teile = "".join(
        f"<o:set><d:href>principal:principals/groups/{gruppe}</d:href>{'<o:read-write/>' if schreiben else ''}</o:set>"
        for gruppe, schreiben in freigaben.items())
    geteilt = anfrage("POST", f"{DAV}/{uri}/",
                      f'<?xml version="1.0" encoding="utf-8"?><o:share xmlns:d="DAV:" xmlns:o="http://owncloud.org/ns">{teile}</o:share>')
    if geteilt not in (200, 204):
        fehler += 1
    rechte = ", ".join(f"{g} ({'bearbeiten' if s else 'lesen'})" for g, s in freigaben.items())
    print(f"Kalender „{name}“: {angelegt or f'Fehler {status}'}; freigegeben für {rechte}"
          + ("" if geteilt in (200, 204) else f" – Fehler {geteilt} beim Freigeben"))

for kalender, uid, titel, beginn, ende, ort, regel, klasse in TERMINE:
    status = anfrage("PUT", f"{DAV}/{kalender}/beispiel-{uid}.ics", ics(uid, titel, beginn, ende, ort, regel, klasse),
                     typ="text/calendar; charset=utf-8")
    if status not in (201, 204):
        fehler += 1
        print(f"  Fehler {status}: {titel}")
print(f"{len(TERMINE)} Beispieltermine geschrieben, {fehler} Fehler")
sys.exit(1 if fehler else 0)
