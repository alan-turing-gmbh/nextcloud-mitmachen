#!/usr/bin/env python3
"""
Prüft den Team-Bereich der Mitmach-App (Stufe 2) und die Hintergrundläufe
(Stufe 3) in der Nextcloud von außen, so wie Menschen sie benutzen:

- Veranstaltungen und Posten anlegen, ändern, kopieren, löschen
- Zusagen für andere eintragen und zurücknehmen
- Aushang mit QR-Code und Liste zum Abhaken
- Erinnerung zwei Tage vorher, Löschlauf 30 Tage danach
- E-Mail an Angefragte
- Übernahme aus dem Export der bisherigen App

Der Test arbeitet mit den Konten der Entwicklungs-Nextcloud (anna und bernd
im Team, jana nicht), legt eigene Veranstaltungen an (Kurzname „test-tm-…“)
und räumt alles wieder weg.

Voraussetzung: ./einrichten.sh ist gelaufen (mit Mailpit auf Port 4425).
Aufruf: python3 -I test_team.py
"""
import base64
import datetime
import html
import http.cookiejar
import json
import os
import re
import secrets
import subprocess
import sys
import threading
import time
import urllib.error
import urllib.parse
import urllib.request
from zoneinfo import ZoneInfo

# testumgebung.py liegt neben den Tests; mit python3 -I steht dieser Ordner nicht im Suchpfad
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import testumgebung  # noqa: E402

HIER = os.path.dirname(os.path.abspath(__file__))
NC = testumgebung.NC
APP = "/apps/mitmachen"
MAILPIT = testumgebung.MAILPIT
BERLIN = ZoneInfo("Europe/Berlin")


def lies_env():
    werte = {}
    with open(os.path.join(HIER, ".env"), encoding="utf-8") as datei:
        for zeile in datei:
            zeile = zeile.strip()
            if zeile and not zeile.startswith("#") and "=" in zeile:
                k, v = zeile.split("=", 1)
                werte[k] = v
    return werte


ENV = lies_env()
PW = ENV["NC_DEMO_PASSWORD"]
fehler = 0
anzahl = 0


def pruefe(name, bedingung, hinweis=""):
    global fehler, anzahl
    anzahl += 1
    if bedingung:
        print(f"  ok   {name}")
    else:
        fehler += 1
        print(f"  FEHLER {name} {hinweis}")


def compose(*args, eingabe=None):
    return subprocess.run(["docker", "compose", *args], cwd=HIER, capture_output=True, text=True, input=eingabe)


def occ(*args, eingabe=None, umgebung=None):
    env = [x for k, v in (umgebung or {}).items() for x in ("-e", f"{k}={v}")]
    return compose("exec", "-T", "-u", "www-data", *env, "app", "php", "occ", *args, eingabe=eingabe)


def sql(abfrage):
    return testumgebung.sql(compose, abfrage)


def zeilen(abfrage):
    text = sql(abfrage)
    return [z.split("|") for z in text.split("\n")] if text else []


class Sitzung:
    """Ein Browser mit Cookies: angemeldet (Basic Auth) oder anonym."""

    def __init__(self, user=None, passwort=None):
        self.user = user
        self.passwort = passwort or PW
        self.oeffner = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        if user:
            # Wie im Browser: erst eine Seite laden, dann gibt es die Sitzung für die Meldungen
            self.get(f"{APP}/dienstplan")

    def _anfrage(self, pfad, daten=None, kopf=None):
        url = pfad if pfad.startswith("http") else NC + pfad
        anfrage = urllib.request.Request(url, data=daten, method="POST" if daten is not None else "GET")
        if self.user:
            token = base64.b64encode(f"{self.user}:{self.passwort}".encode()).decode()
            anfrage.add_header("Authorization", f"Basic {token}")
        for k, v in (kopf or {}).items():
            anfrage.add_header(k, v)
        try:
            with self.oeffner.open(anfrage, timeout=60) as antwort:
                return antwort.status, antwort.read().decode("utf-8", "replace"), antwort.geturl()
        except urllib.error.HTTPError as e:
            return e.code, e.read().decode("utf-8", "replace"), e.geturl()

    def get(self, pfad):
        return self._anfrage(pfad)

    def post(self, pfad, felder, schutz=True):
        """Formular absenden. Angemeldet genügt der Kopf OCS-APIRequest als Schutz gegen fremde Seiten."""
        kopf = {"Content-Type": "application/x-www-form-urlencoded"}
        if schutz:
            kopf["OCS-APIRequest"] = "true"
        return self._anfrage(pfad, urllib.parse.urlencode(felder).encode(), kopf)

    def ocs(self, pfad):
        status, body, _ = self._anfrage(pfad, kopf={"OCS-APIRequest": "true", "Accept": "application/json"})
        return json.loads(body)["ocs"]["data"] if status == 200 else None

    def widget(self):
        daten = self.ocs("/ocs/v2.php/apps/dashboard/api/v2/widget-items?widgets[]=mitmachen-anfragen&limit=30") or {}
        return daten.get("mitmachen-anfragen", {}).get("items", [])


def text_von(seite):
    """Sichtbarer Text einer Seite, ohne Kopfbereich, Skripte und Markup."""
    seite = re.sub(r"<head.*?</head>|<script.*?</script>|<style.*?</style>", " ", seite, flags=re.S)
    return re.sub(r"\s+", " ", html.unescape(re.sub(r"<[^>]+>", " ", seite)))


def meldung(seite):
    """Die Meldung nach einem Formular, oder ''."""
    m = re.search(r'<div class="mm-meldung[^"]*"[^>]*>(.*?)</div>', seite, flags=re.S)
    return text_von(m.group(1)).strip() if m else ""


def oeffentlich(pfad, methode="GET", body=None):
    """Die öffentliche Schnittstelle, ohne Anmeldung."""
    kopf = {"Accept": "application/json", "OCS-APIRequest": "true"}
    daten = None
    if body is not None:
        kopf["Content-Type"] = "application/json"
        daten = json.dumps(body).encode()
    req = urllib.request.Request(f"{NC}{APP}/api{pfad}", data=daten, method=methode)
    for k, v in kopf.items():
        req.add_header(k, v)
    try:
        with urllib.request.urlopen(req, timeout=60) as antwort:
            return antwort.status, json.loads(antwort.read().decode() or "{}")
    except urllib.error.HTTPError as e:
        text = e.read().decode("utf-8", "replace")
        try:
            return e.code, json.loads(text)
        except json.JSONDecodeError:
            return e.code, {"_text": text[:200]}


def mails():
    with urllib.request.urlopen(f"{MAILPIT}/messages?limit=200", timeout=20) as r:
        return json.load(r)["messages"]


def mailtext(mail_id):
    with urllib.request.urlopen(f"{MAILPIT}/message/{mail_id}", timeout=20) as r:
        return json.load(r)["Text"]


def warte_auf_mail(bedingung, sekunden=10):
    ende = time.time() + sekunden
    while time.time() < ende:
        treffer = [m for m in mails() if bedingung(m)]
        if treffer:
            return treffer
        time.sleep(0.3)
    return []


def empfaenger(mail):
    return sorted(a["Address"] for a in mail["To"])


def ortszeit(tage, stunde=10):
    tag = datetime.datetime.now(BERLIN).date() + datetime.timedelta(days=tage)
    return f"{tag.isoformat()}T{stunde:02d}:00"



def aufraeumen():
    wo = "(select id from oc_mitmachen_events where slug like 'test-tm-%')"
    sql(f"delete from oc_mitmachen_signups where item_id in (select id from oc_mitmachen_items where event_id in {wo})")
    sql(f"delete from oc_mitmachen_asks where event_id in {wo}")
    sql(f"delete from oc_mitmachen_items where event_id in {wo}")
    sql("delete from oc_mitmachen_events where slug like 'test-tm-%'")
    netz = subprocess.run(["docker", "network", "inspect", testumgebung.NETZ, "-f", "{{(index .IPAM.Config 0).Gateway}}"],
                          capture_output=True, text=True).stdout.strip()
    if netz:
        occ("security:bruteforce:reset", netz)
    schluessel = compose("exec", "-T", "redis", "redis-cli", "--scan", "--pattern", "*RateLimiting*").stdout.split()
    if schluessel:
        compose("exec", "-T", "redis", "redis-cli", "del", *schluessel)


def va(slug):
    z = sql(f"select id from oc_mitmachen_events where slug = '{slug}'")
    return int(z) if z else None


def posten(eid):
    return {titel: int(pid) for pid, titel in zeilen(f"select id, title from oc_mitmachen_items where event_id = {eid} order by position, id")}


def zusagen(pid):
    """[Name, Anzahl, Was, Kontakt, vom Team] je Zusage eines Postens"""
    return zeilen(f"select coalesce(name, '-'), count, coalesce(what, ''), coalesce(contact, ''), by_team from oc_mitmachen_signups where item_id = {pid} order by id")


def feldfehler(seite):
    return [text_von(m).strip() for m in re.findall(r'<p class="mm-feldfehler"[^>]*>(.*?)</p>', seite, flags=re.S)]


def neue_mails(seit, betreff):
    return [m for m in mails() if m["ID"] not in seit and betreff in m["Subject"]]


def qr_lesen(seite):
    """Liest den QR-Code des Aushangs zurück (braucht OpenCV; sonst None)."""
    try:
        import cv2
        import numpy as np
    except ImportError:
        return None
    m = re.search(r'viewBox="0 0 (\d+) \d+"[^>]*>.*?<path d="([^"]+)"', seite, flags=re.S)
    if not m:
        return ""
    n = int(m.group(1))
    bild = np.full((n, n), 255, dtype=np.uint8)
    for x, y in re.findall(r"M(\d+) (\d+)h1v1h-1z", m.group(2)):
        bild[int(y), int(x)] = 0
    bild = cv2.resize(bild, None, fx=8, fy=8, interpolation=cv2.INTER_NEAREST)
    # Der einfache Leser von OpenCV findet etwa jeden fünften gültigen Code nicht (geprüft an 300 Codes:
    # Reed-Solomon fehlerfrei, Daten und Auffüllung nach ISO 18004); dann den Aruco-Leser versuchen.
    gelesen = cv2.QRCodeDetector().detectAndDecode(bild)[0]
    if not gelesen and hasattr(cv2, "QRCodeDetectorAruco"):
        gelesen = cv2.QRCodeDetectorAruco().detectAndDecode(bild)[0]
    return gelesen


aufraeumen()
lauf = secrets.token_hex(3)
S = f"test-tm-{lauf}"
anna, bernd, jana, gast = Sitzung("anna"), Sitzung("bernd"), Sitzung("jana"), Sitzung()
TITEL = f"Testfest {lauf}"
FORMULAR = {"title": TITEL, "slug": f"{S}-fest", "starts_at": ortszeit(20, 14), "ends_at": ortszeit(20, 18),
            "location": "Testwiese", "description": "Nur für den Test.", "contact_uid": "anna", "deputy_uid": "bernd",
            "phone": "030 0000000", "external_url": ""}

print("Rechte")
status, seite, _ = jana.get(f"{APP}/team/neu")
pruefe("jana (nicht im Team) sieht das Formular nicht", status == 403, str(status))
status, seite, _ = jana.post(f"{APP}/team/neu", FORMULAR)
pruefe("… und kann nichts anlegen", status == 403 and va(f"{S}-fest") is None, str(status))
status, seite, _ = gast.post(f"{APP}/team/neu", FORMULAR)
pruefe("ohne Anmeldung geht es auch nicht", status in (401, 403) and va(f"{S}-fest") is None, str(status))

print("Veranstaltung anlegen")
status, seite, _ = anna.get(f"{APP}/team")
pruefe("Übersicht hat den Knopf „Neue Veranstaltung“", status == 200 and "Neue Veranstaltung" in text_von(seite))
status, seite, _ = anna.get(f"{APP}/team/neu")
pruefe("Formular: Anna ist als Ansprechperson vorgewählt", status == 200 and re.search(r'<option value="anna" selected>', seite) is not None)
status, seite, _ = anna.post(f"{APP}/team/neu", FORMULAR | {"title": "", "slug": "Test Fest!", "ends_at": ortszeit(19, 18), "external_url": "anmeldung.example.org"})
fehlerliste = feldfehler(seite)
pruefe("Fehler kommen am Feld zurück, nichts ist gespeichert", status == 422 and va(f"{S}-fest") is None
       and fehlerliste == ["Bitte ausfüllen.", "Nur Kleinbuchstaben, Ziffern und Bindestriche, zum Beispiel ortsfest-2027.",
                           "Das Ende liegt vor dem Beginn.", "Bitte eine vollständige Adresse mit https:// angeben."], str(status) + str(fehlerliste))
pruefe("… die Eingaben stehen noch im Formular", 'value="Test Fest!"' in seite and 'value="Testwiese"' in seite)
status, seite, _ = anna.post(f"{APP}/team/neu", FORMULAR | {"starts_at": "morgen"})
pruefe("unverständliche Zeit: Hinweis", status == 422 and "Bitte Datum und Uhrzeit angeben." in feldfehler(seite), str(feldfehler(seite)))
status, seite, adresse = anna.post(f"{APP}/team/neu", FORMULAR)
FEST = va(f"{S}-fest")
pruefe("angelegt, weiter zur Veranstaltung mit Meldung", FEST is not None and adresse.endswith(f"/team/v/{FEST}") and meldung(seite).startswith(f"Angelegt: {TITEL}."), meldung(seite))
pruefe("Ansprechperson und Vertretung gespeichert", zeilen(f"select contact_uid, deputy_uid, phone from oc_mitmachen_events where id = {FEST}") == [["anna", "bernd", "030 0000000"]])
pruefe("ohne Posten: Hinweis mit Link", "noch keine Posten" in text_von(seite))
status, daten = oeffentlich(f"/events/{S}-fest")
pruefe("die öffentliche Seite gibt es sofort", status == 200 and daten["event"]["title"] == TITEL, str(status))
status, seite, _ = anna.post(f"{APP}/team/neu", FORMULAR)
pruefe("derselbe Kurzname noch einmal: vergeben", status == 422 and feldfehler(seite) == ["Dieser Kurzname ist schon vergeben."], str(feldfehler(seite)))

print("Posten")
P = f"{APP}/team/v/{FEST}/posten"
leer = {"hint": "", "target": "", "unit": "", "slot_starts_at": "", "slot_ends_at": "", "deadline": ""}
status, seite, _ = anna.post(P, leer | {"kind": "bring", "title": "Kuchen", "target": "0", "unit": "Kuchen"})
pruefe("Zielmenge 0: Hinweis", status == 422 and feldfehler(seite) == ["Bitte eine Zahl größer als 0 angeben."], str(feldfehler(seite)))
status, seite, _ = anna.post(P, leer | {"kind": "help", "title": "Standdienst", "slot_starts_at": ortszeit(20, 16), "slot_ends_at": ortszeit(20, 14)})
pruefe("Zeitfenster verkehrt herum: Hinweis", status == 422 and feldfehler(seite) == ["Das Ende liegt vor dem Beginn."], str(feldfehler(seite)))
status, seite, _ = anna.post(P, leer | {"kind": "bring", "title": "Kuchen", "target": "3", "unit": "Kuchen", "hint": "Bitte ohne Sahne"})
pruefe("Kuchen hinzugefügt", meldung(seite) == "Hinzugefügt: Kuchen.", meldung(seite))
anna.post(P, leer | {"kind": "help", "title": "Standdienst", "target": "2", "slot_starts_at": ortszeit(20, 14), "slot_ends_at": ortszeit(20, 16)})
anna.post(P, leer | {"kind": "team", "title": "Im Festteam mitmachen", "target": "7"})
anna.post(P, leer | {"kind": "help", "title": "Kasse zählen", "target": "1", "internal": "1"})
status, seite, _ = jana.post(P, leer | {"kind": "attend", "title": "Ich komme"})
pruefe("jana kann keinen Posten anlegen", status == 403, str(status))
POSTEN = posten(FEST)
pruefe("vier Posten in der Reihenfolge des Anlegens", list(POSTEN) == ["Kuchen", "Standdienst", "Im Festteam mitmachen", "Kasse zählen"], str(list(POSTEN)))
pruefe("Helfen zählt in Personen, Team hat keine Zielmenge, intern ist gesetzt",
       zeilen(f"select title, coalesce(unit, ''), coalesce(cast(target as char), ''), internal from oc_mitmachen_items where event_id = {FEST} order by position")
       == [["Kuchen", "Kuchen", "3", "f"], ["Standdienst", "Personen", "2", "f"], ["Im Festteam mitmachen", "", "", "f"], ["Kasse zählen", "Personen", "1", "t"]])
status, daten = oeffentlich(f"/events/{S}-fest")
pruefe("öffentlich stehen drei Posten, der interne nicht", [i["title"] for i in daten["event"]["items"]] == ["Kuchen", "Standdienst", "Im Festteam mitmachen"])

print("Ändern")
status, seite, _ = anna.get(f"{APP}/team/posten/{POSTEN['Kuchen']}")
pruefe("Posten-Formular zeigt die Werte", status == 200 and 'value="Bitte ohne Sahne"' in seite and re.search(r'value="bring" checked', seite) is not None)
status, seite, _ = anna.post(f"{APP}/team/posten/{POSTEN['Kuchen']}", leer | {"kind": "bring", "title": "Kuchen", "target": "4", "unit": "Kuchen", "hint": "Bitte ohne Sahne"})
pruefe("Zielmenge auf 4 geändert", meldung(seite) == "Gespeichert." and sql(f"select target from oc_mitmachen_items where id = {POSTEN['Kuchen']}") == "4", meldung(seite))
status, seite, _ = anna.get(f"{APP}/team/v/{FEST}/bearbeiten")
pruefe("Formular der Veranstaltung zeigt die Werte", status == 200 and f'value="{S}-fest"' in seite and re.search(r'<option value="bernd" selected>', seite) is not None)
status, seite, _ = anna.post(f"{APP}/team/v/{FEST}/bearbeiten", FORMULAR | {"slug": "ortsfest"})
pruefe("Kurzname einer anderen Veranstaltung: vergeben", status == 422 and feldfehler(seite) == ["Dieser Kurzname ist schon vergeben."], str(feldfehler(seite)))
status, seite, _ = anna.post(f"{APP}/team/v/{FEST}/bearbeiten", FORMULAR | {"location": "Testwiese am Dorfanger", "contact_uid": "admin-gibt-es-nicht"})
pruefe("Ort geändert; unbekanntes Konto wird nicht Ansprechperson", meldung(seite) == "Gespeichert."
       and zeilen(f"select location, coalesce(contact_uid, '-') from oc_mitmachen_events where id = {FEST}") == [["Testwiese am Dorfanger", "-"]], meldung(seite))
anna.post(f"{APP}/team/v/{FEST}/bearbeiten", FORMULAR | {"location": "Testwiese am Dorfanger"})

print("Für jemanden eintragen")
E = f"{APP}/team/posten/{POSTEN['Kuchen']}/eintragen"
seit = {m["ID"] for m in mails()}
status, seite, adresse = anna.post(E, {"name": "Frau Zettel", "count": "2", "what": "Apfelkuchen", "contact": f"zettel-{lauf}@example.org", "consent": "1", "message": "vom Zettel"})
pruefe("eingetragen, mit Meldung, zurück zum Posten", meldung(seite) == "Eingetragen: Frau Zettel." and f"/team/v/{FEST}" in adresse, meldung(seite))
pruefe("… als „vom Team eingetragen“", zusagen(POSTEN["Kuchen"]) == [["Frau Zettel", "2", "Apfelkuchen", f"zettel-{lauf}@example.org", "t"]] and "vom Team eingetragen" in text_von(seite))
best = warte_auf_mail(lambda m: m["ID"] not in seit and m["Subject"].startswith("Ihre Zusage: Kuchen"))
pruefe("Frau Zettel bekommt die Bestätigung", len(best) == 1 and empfaenger(best[0]) == [f"zettel-{lauf}@example.org"])
team = warte_auf_mail(lambda m: m["ID"] not in seit and m["Subject"].startswith("Neue Zusage: Kuchen"))
pruefe("die Vertretung erfährt es, Anna (hat selbst eingetragen) nicht", len(team) == 1 and empfaenger(team[0]) == ["bernd@example.org"], str([empfaenger(m) for m in team]))
status, seite, _ = anna.post(E, {"name": "Herr Ohne", "count": "1", "contact": "030 1234567"})
pruefe("Kontakt ohne Einwilligung: nicht eingetragen", meldung(seite).startswith("Nicht eingetragen.") and "Einwilligung" in meldung(seite) and len(zusagen(POSTEN["Kuchen"])) == 1, meldung(seite))
status, seite, _ = anna.post(E, {"name": "Familie Viel", "count": "3"})
pruefe("mehr als frei ist: nicht eingetragen", meldung(seite) == "Nicht eingetragen: Es sind nur noch 2 frei." and len(zusagen(POSTEN["Kuchen"])) == 1, meldung(seite))
status, seite, _ = anna.post(f"{APP}/team/posten/{POSTEN['Im Festteam mitmachen']}/eintragen", {"name": "Herr Team"})
pruefe("Team-Posten ohne Kontakt: nicht eingetragen", "Kontakt" in meldung(seite) and zusagen(POSTEN["Im Festteam mitmachen"]) == [], meldung(seite))
status, seite, _ = anna.post(f"{APP}/team/posten/{POSTEN['Kasse zählen']}/eintragen", {"name": "Frau Kasse", "count": "1"})
pruefe("auch in einen internen Posten kann das Team eintragen", meldung(seite) == "Eingetragen: Frau Kasse.", meldung(seite))
status, seite, _ = anna.post(f"{APP}/team/posten/{POSTEN['Kasse zählen']}/eintragen", {"name": "Herr Zuviel", "count": "1"})
pruefe("voller Posten: nicht eingetragen", meldung(seite) == "Nicht eingetragen: Dieser Posten ist voll.", meldung(seite))
status, seite, _ = jana.post(E, {"name": "Jana selbst", "count": "1"})
pruefe("jana kann niemanden eintragen", status == 403 and len(zusagen(POSTEN["Kuchen"])) == 1, str(status))

print("Öffentliche Zusage und Zurücknehmen")
seit = {m["ID"] for m in mails()}
status, daten = oeffentlich(f"/items/{POSTEN['Standdienst']}/signups", "POST", {"name": "Herr Öffentlich", "count": 1, "contact": f"oeffentlich-{lauf}@example.org", "consent": True})
pruefe("öffentliche Zusage klappt", status == 201, str(status) + str(daten)[:200])
team = warte_auf_mail(lambda m: m["ID"] not in seit and m["Subject"].startswith("Neue Zusage: Standdienst"))
pruefe("Ansprechperson und Vertretung bekommen die Nachricht", len(team) == 1 and empfaenger(team[0]) == ["anna@example.org", "bernd@example.org"], str([empfaenger(m) for m in team]))
status, daten = oeffentlich(f"/items/{POSTEN['Kasse zählen']}/signups", "POST", {"name": "Fremd", "count": 1})
pruefe("der interne Posten nimmt öffentlich nichts an", status == 404, str(status))
zid = sql(f"select id from oc_mitmachen_signups where item_id = {POSTEN['Standdienst']}")
status, seite, _ = jana.post(f"{APP}/team/zusage/{zid}/zuruecknehmen", {})
pruefe("jana kann keine Zusage zurücknehmen", status == 403 and len(zusagen(POSTEN["Standdienst"])) == 1, str(status))
seit = {m["ID"] for m in mails()}
status, seite, _ = anna.post(f"{APP}/team/zusage/{zid}/zuruecknehmen", {})
pruefe("anna nimmt sie zurück: gelöscht, mit Meldung", meldung(seite) == "Zurückgenommen: die Zusage von Herr Öffentlich." and zusagen(POSTEN["Standdienst"]) == [], meldung(seite))
absage = warte_auf_mail(lambda m: m["ID"] not in seit and m["Subject"].startswith("Absage: Standdienst"))
pruefe("die Vertretung erfährt es, Anna nicht", len(absage) == 1 and empfaenger(absage[0]) == ["bernd@example.org"], str([empfaenger(m) for m in absage]))
status, seite, _ = anna.post(f"{APP}/team/zusage/{zid}/zuruecknehmen", {})
pruefe("noch einmal: Meldung", "gibt es nicht (mehr)" in meldung(seite), meldung(seite))

print("Aushang und Liste")
status, seite, _ = anna.get(f"{APP}/team/v/{FEST}/aushang")
text = text_von(seite)
pruefe("Aushang: Titel, Zeit, Ort, Telefon", status == 200 and TITEL in text and "14 bis 18 Uhr" in text and "Testwiese am Dorfanger" in text and "Oder rufen Sie an: 030 0000000" in text, text[:300])
pruefe("… was noch fehlt, ohne den internen Posten", "Es fehlt noch:" in text and "2 Kuchen" in text and "Standdienst" in text and "Im Festteam mitmachen" in text and "Kasse" not in text, text[:400])
pruefe("… ohne Kopfzeile der Nextcloud, ohne fremde Quellen", 'id="header"' not in seite and "http" not in "".join(re.findall(r'(?:src|href)="([^"]+)"', seite)).replace(NC, ""))
gelesen = qr_lesen(seite)
if gelesen is None:
    print("  (OpenCV fehlt: QR-Code nicht zurückgelesen)")
else:
    pruefe("… der QR-Code führt zur öffentlichen Seite", gelesen.endswith(f"/apps/mitmachen/v/{S}-fest"), repr(gelesen))
status, seite, _ = jana.get(f"{APP}/team/v/{FEST}/aushang")
pruefe("jana sieht den Aushang nicht", status == 403, str(status))
status, seite, _ = anna.get(f"{APP}/team/v/{FEST}/liste")
text = text_von(seite)
pruefe("Liste: Namen, Kontakt, Nachricht, Summe", status == 200 and "Frau Zettel" in text and f"zettel-{lauf}@example.org" in text and "vom Zettel" in text and "Summe: 2" in text and "Frau Kasse" in text, text[:300])
pruefe("… leere Zeilen für offene Plätze: 2 Kuchen, 2 Standdienst, 3 Team", seite.count('class="leerzeile"') == 7, str(seite.count('class="leerzeile"')))
status, seite, _ = jana.get(f"{APP}/team/v/{FEST}/liste")
pruefe("jana sieht die Liste nicht", status == 403, str(status))

print("Kopieren")
status, seite, _ = anna.get(f"{APP}/team/v/{FEST}/kopieren")
tag = (datetime.datetime.now(BERLIN).date() + datetime.timedelta(days=20 + 364)).isoformat()
pruefe("Vorschlag: 52 Wochen später, Kurzname mit Jahr", status == 200 and f'value="{tag}"' in seite and f'value="{S}-fest-{tag[:4]}"' in seite, tag)
status, seite, _ = anna.post(f"{APP}/team/v/{FEST}/kopieren", {"start_date": tag, "slug": f"{S}-fest"})
pruefe("vergebener Kurzname: Hinweis", status == 422 and feldfehler(seite) == ["Dieser Kurzname ist schon vergeben."], str(feldfehler(seite)))
status, seite, _ = anna.post(f"{APP}/team/v/{FEST}/kopieren", {"start_date": "", "slug": f"{S}-kopie"})
pruefe("ohne Datum: Hinweis", status == 422 and feldfehler(seite) == ["Bitte ein Datum angeben."], str(feldfehler(seite)))
status, seite, adresse = anna.post(f"{APP}/team/v/{FEST}/kopieren", {"start_date": tag, "slug": f"{S}-kopie"})
KOPIE = va(f"{S}-kopie")
pruefe("Kopie angelegt, weiter zur neuen Veranstaltung", KOPIE is not None and adresse.endswith(f"/team/v/{KOPIE}") and meldung(seite).startswith("Kopiert."), meldung(seite))
KP = posten(KOPIE)
pruefe("alle vier Posten übernommen, keine Zusagen", list(KP) == list(POSTEN) and all(zusagen(p) == [] for p in KP.values()))
alt = zeilen(f"select starts_at, ends_at from oc_mitmachen_events where id = {FEST}")[0]
neu = zeilen(f"select starts_at, ends_at from oc_mitmachen_events where id = {KOPIE}")[0]
ort = lambda ts: datetime.datetime.fromtimestamp(int(ts), BERLIN)
pruefe("gleicher Wochentag, gleiche Uhrzeit", (ort(neu[0]).date() - ort(alt[0]).date()).days == 364 and ort(neu[0]).time() == ort(alt[0]).time() and ort(neu[1]).time() == ort(alt[1]).time())
slot = zeilen(f"select slot_starts_at, slot_ends_at from oc_mitmachen_items where id = {KP['Standdienst']}")[0]
pruefe("das Zeitfenster ist mitgewandert", ort(slot[0]).date().isoformat() == tag and ort(slot[0]).hour == 14 and ort(slot[1]).hour == 16)
pruefe("Hinweis, Zielmenge und „nur für Angefragte“ übernommen",
       zeilen(f"select coalesce(hint, ''), target from oc_mitmachen_items where id = {KP['Kuchen']}") == [["Bitte ohne Sahne", "4"]]
       and testumgebung.wahr(sql(f"select internal from oc_mitmachen_items where id = {KP['Kasse zählen']}")))

print("E-Mail an Angefragte")
seit = {m["ID"] for m in mails()}
status, seite, _ = anna.post(f"{APP}/team/v/{FEST}/anfragen", {"who": "jana", "group": "", "hint": "Kuchentheke"})
bitte = warte_auf_mail(lambda m: m["ID"] not in seit and m["Subject"] == f"Bitte um Rückmeldung: {TITEL}")
pruefe("jana bekommt die Bitte um Rückmeldung", len(bitte) == 1 and empfaenger(bitte[0]) == ["jana@example.org"], str([m["Subject"] for m in mails() if m["ID"] not in seit]))
if bitte:
    t = mailtext(bitte[0]["ID"])
    pruefe("… mit Vorschlag, Termin, Link und wer gefragt hat", "Kuchentheke" in t and "Anna Beispiel hat Sie" in t and f"/apps/mitmachen/anfragen/{FEST}" in t and "14 Uhr" in t, t[:400])
seit = {m["ID"] for m in mails()}
anna.post(f"{APP}/team/v/{FEST}/anfragen", {"who": "jana", "group": "", "hint": "Kuchentheke und Kasse"})
anna.post(f"{APP}/team/v/{FEST}/anfragen", {"who": "anna", "group": "", "hint": ""})
time.sleep(1.5)
pruefe("noch einmal anfragen und sich selbst anfragen: keine weitere Mail", neue_mails(seit, "Bitte um Rückmeldung") == [])

print("Erinnerung")
# Eine eigene Veranstaltung in 36 Stunden; die Zusagen altern per SQL.
bald = datetime.datetime.now(BERLIN) + datetime.timedelta(hours=36)
r = occ("mitmachen:termine:einlesen", "-", eingabe=json.dumps({"events": [
    {"slug": f"{S}-bald", "title": f"Testessen {lauf}", "start": bald.strftime("%Y-%m-%dT%H:%M"), "end": (bald + datetime.timedelta(hours=2)).strftime("%Y-%m-%dT%H:%M"),
     "contact": "anna", "items": [{"kind": "attend", "title": "Ich komme"}, {"kind": "team", "title": "Küchenteam"}]}]}))
BALD = va(f"{S}-bald")
BP = posten(BALD)
for name, pid, kontakt in (("Früh Zugesagt", BP["Ich komme"], f"frueh-{lauf}@example.org"), ("Gerade Zugesagt", BP["Ich komme"], f"gerade-{lauf}@example.org"),
                           ("Nur Telefon", BP["Ich komme"], "030 7654321"), ("Team Interesse", BP["Küchenteam"], f"kueche-{lauf}@example.org")):
    oeffentlich(f"/items/{pid}/signups", "POST", {"name": name, "count": 1, "contact": kontakt, "consent": True})
oeffentlich(f"/items/{BP['Ich komme']}/signups", "POST", {"name": "Ohne Kontakt", "count": 1})
sql(f"update oc_mitmachen_signups set created_at = created_at - 3 * 86400 where item_id in ({BP['Ich komme']}, {BP['Küchenteam']}) and name <> 'Gerade Zugesagt'")
vorher = int(re.search(r"Fällig wären: (\d+)", occ("mitmachen:lauf", "erinnern", "--probe").stdout).group(1))
pruefe("Probe: genau eine Erinnerung ist fällig, nichts verschickt", vorher == 1 and sql(f"select count(*) from oc_mitmachen_signups where item_id = {BP['Ich komme']} and reminded_at is not null") == "0", str(vorher))
seit = {m["ID"] for m in mails()}
r = occ("mitmachen:lauf", "erinnern")
erinnert = warte_auf_mail(lambda m: m["ID"] not in seit and m["Subject"].startswith("Erinnerung: Ich komme"))
pruefe("die Erinnerung geht an die frühe Zusage mit E-Mail", "Erinnerungen verschickt: 1" in r.stdout and len(erinnert) == 1 and empfaenger(erinnert[0]) == [f"frueh-{lauf}@example.org"], r.stdout)
if erinnert:
    t = mailtext(erinnert[0]["ID"])
    token = sql(f"select cancel_token from oc_mitmachen_signups where item_id = {BP['Ich komme']} and name = 'Früh Zugesagt'")
    pruefe("… mit Termin und dem Link zum Absagen", f"Testessen {lauf}" in t and f"/apps/mitmachen/z/{token}" in t and "Zur Erinnerung" in t, t[:300])
pruefe("nicht erinnert: gerade zugesagt, nur Telefon, ohne Kontakt, Team-Posten",
       zeilen(f"select name from oc_mitmachen_signups where item_id in ({BP['Ich komme']}, {BP['Küchenteam']}) and reminded_at is not null") == [["Früh Zugesagt"]])
seit = {m["ID"] for m in mails()}
r = occ("mitmachen:lauf", "erinnern")
time.sleep(1)
pruefe("ein zweiter Lauf erinnert nicht noch einmal", "Erinnerungen verschickt: 0" in r.stdout and neue_mails(seit, "Erinnerung:") == [], r.stdout)

print("Löschlauf")
# Das Testessen war vor 31 Tagen; dazu eine Anfrage.
anna.post(f"{APP}/team/v/{BALD}/anfragen", {"who": "jana", "group": "", "hint": ""})
token = sql(f"select cancel_token from oc_mitmachen_signups where item_id = {BP['Ich komme']} and name = 'Früh Zugesagt'")
sql(f"update oc_mitmachen_events set starts_at = starts_at - 33 * 86400, ends_at = ends_at - 33 * 86400 where id = {BALD}")
r = occ("mitmachen:lauf", "aufraeumen", "--probe")
m = re.search(r"Betroffen wären: (\d+) Veranstaltungen, Namen und Kontakte von (\d+) Zusagen, (\d+) Anfragen", r.stdout)
pruefe("Probe: 1 Veranstaltung, 5 Zusagen, 1 Anfrage; nichts gelöscht", m is not None and m.groups() == ("1", "5", "1")
       and sql(f"select count(*) from oc_mitmachen_signups where item_id = {BP['Ich komme']} and name is not null") == "4", r.stdout)
r = occ("mitmachen:lauf", "aufraeumen")
pruefe("Lauf meldet dieselben Zahlen", "Gelöscht: 1 Veranstaltungen, Namen und Kontakte von 5 Zusagen, 1 Anfragen" in r.stdout, r.stdout)
pruefe("Name, Kontakt, Einwilligung, Schlüssel sind weg; die Anzahl bleibt",
       zeilen(f"select count(*), sum(count), count(name), count(contact), count(consent_at), count(cancel_token), count(anonymized_at) from oc_mitmachen_signups where item_id in ({BP['Ich komme']}, {BP['Küchenteam']})")
       == [["5", "5", "0", "0", "0", "0", "5"]])
pruefe("die Anfrage ist gelöscht", sql(f"select count(*) from oc_mitmachen_asks where event_id = {BALD}") == "0")
pruefe("die Veranstaltung mit einer Zusage in der Zukunft bleibt unberührt", zusagen(POSTEN["Kuchen"])[0][0] == "Frau Zettel" and sql(f"select count(*) from oc_mitmachen_asks where event_id = {FEST}") == "2")
status, daten = oeffentlich(f"/signups/{token}")
pruefe("der Link „Meine Zusage“ gilt nicht mehr", status == 404, str(status))
status, seite, _ = anna.get(f"{APP}/team/v/{BALD}")
pruefe("im Team-Bereich steht „(Name gelöscht)“", status == 200 and "(Name gelöscht)" in text_von(seite) and "Früh Zugesagt" not in seite)
r = occ("mitmachen:lauf", "aufraeumen")
pruefe("ein zweiter Lauf findet nichts mehr", "Gelöscht: 0 Veranstaltungen" in r.stdout, r.stdout)

print("Übernahme aus der bisherigen App")
ALT = {"format": "mitmachen-export-1", "exported_at": "2026-11-17T12:00:00Z", "events": [
    {"slug": f"{S}-alt", "title": f"Altes Fest {lauf}", "starts_at": "2027-09-04T12:00:00Z", "ends_at": "2027-09-04T16:00:00Z", "location": "Altwiese",
     "description": None, "phone": "030 1111111", "external_url": None, "contact_email": "anna@example.org", "deputy_email": f"unbekannt-{lauf}@example.org",
     "items": [
         {"kind": "bring", "title": "Salate", "hint": None, "target": 6, "unit": "Salate", "slot_starts_at": None, "slot_ends_at": None, "deadline": None, "signups": [
             {"name": "Alt Eins", "count": 2, "what": "Nudelsalat", "message": "bis dann", "contact": f"alt1-{lauf}@example.org", "consent_at": "2026-11-01T10:00:00Z",
              "cancel_token": f"alt{lauf}AAAAAAAAAAAAAAAAAA", "by_team": False, "reminded_at": None, "anonymized_at": None, "created_at": "2026-11-01T10:00:00Z"},
             {"name": "Alt Zwei", "count": 1, "what": None, "message": None, "contact": "030 2222222", "consent_at": None,
              "cancel_token": f"alt{lauf}BBBBBBBBBBBBBBBBBB", "by_team": True, "reminded_at": None, "anonymized_at": None, "created_at": "2026-11-02T10:00:00Z"},
             {"name": None, "count": 1, "what": "Brot", "message": None, "contact": None, "consent_at": None,
              "cancel_token": None, "by_team": False, "reminded_at": None, "anonymized_at": "2026-10-01T03:30:00Z", "created_at": "2026-08-01T10:00:00Z"}]},
         {"kind": "help", "title": "Aufbau", "hint": None, "target": 2, "unit": "Personen", "slot_starts_at": "2027-09-04T10:00:00Z", "slot_ends_at": "2027-09-04T12:00:00Z", "deadline": None, "signups": []}]},
    {"slug": f"{S}-fest", "title": TITEL, "starts_at": "2027-09-04T12:00:00Z", "ends_at": "2027-09-04T16:00:00Z", "items": [
         {"kind": "bring", "title": "Kuchen", "signups": [
             {"name": "Alt Drei", "count": 1, "what": "Streusel", "contact": None, "consent_at": None, "cancel_token": f"alt{lauf}CCCCCCCCCCCCCCCCCC", "by_team": False, "created_at": "2026-11-03T10:00:00Z"}]},
         {"kind": "help", "title": "Gibt es nicht", "signups": [{"name": "Alt Vier", "count": 1, "cancel_token": f"alt{lauf}DDDDDDDDDDDDDDDDDD", "created_at": "2026-11-03T10:00:00Z"}]}]}]}
r = occ("mitmachen:alt:einlesen", "-", eingabe="{\"events\": []}")
pruefe("fremde Datei wird abgelehnt", r.returncode == 1 and "kein Export" in r.stdout, r.stdout + r.stderr)
r = occ("mitmachen:alt:einlesen", "-", "--probe", eingabe=json.dumps(ALT))
pruefe("Probe: 1 neue Veranstaltung, 4 neue Zusagen, nichts gespeichert", "Neu wären: 1 Veranstaltungen, 4 Zusagen. Schon vorhanden: 1 Veranstaltungen, 0 Zusagen." in r.stdout and va(f"{S}-alt") is None, r.stdout + r.stderr)
admin_sitzung = Sitzung("admin", ENV["NC_ADMIN_PASSWORD"])
daten, typ = testumgebung.mehrteilig({"modus": "probe"}, "export.json", json.dumps(ALT), "application/json")
status, seite, _ = admin_sitzung._anfrage(f"{APP}/settings/einlesen/alt", daten, {"Content-Type": typ, "OCS-APIRequest": "true"})
pruefe("Übernahme im Browser zur Probe: dieselben Zahlen, nichts gespeichert",
       status == 200 and "Neu wären: 1 Veranstaltungen, 4 Zusagen. Schon vorhanden: 1 Veranstaltungen, 0 Zusagen." in seite and va(f"{S}-alt") is None, str(status))
seit = {m["ID"] for m in mails()}
r = occ("mitmachen:alt:einlesen", "-", eingabe=json.dumps(ALT))
ALTID = va(f"{S}-alt")
pruefe("übernommen", "Übernommen: 1 Veranstaltungen, 4 Zusagen. Schon vorhanden: 1 Veranstaltungen, 0 Zusagen." in r.stdout and ALTID is not None, r.stdout + r.stderr)
pruefe("fehlender Posten und unbekannte Vertretung werden gemeldet, ohne die Adresse zu nennen",
       "Gibt es nicht" in r.stdout and "Vertretung" in r.stdout and f"unbekannt-{lauf}" not in r.stdout, r.stdout)
AP = posten(ALTID) if ALTID else {}
pruefe("Ansprechperson über die E-Mail-Adresse gefunden", zeilen(f"select coalesce(contact_uid, '-'), coalesce(deputy_uid, '-') from oc_mitmachen_events where id = {ALTID}") == [["anna", "-"]])
pruefe("Zusagen mit Name, Was, Kontakt nur mit Einwilligung, „vom Team“",
       zusagen(AP["Salate"]) == [["-", "1", "Brot", "", "f"], ["Alt Eins", "2", "Nudelsalat", f"alt1-{lauf}@example.org", "f"], ["Alt Zwei", "1", "", "", "t"]]
       or sorted(zusagen(AP["Salate"])) == sorted([["-", "1", "Brot", "", "f"], ["Alt Eins", "2", "Nudelsalat", f"alt1-{lauf}@example.org", "f"], ["Alt Zwei", "1", "", "", "t"]]), str(zusagen(AP["Salate"])))
status, daten = oeffentlich(f"/signups/alt{lauf}AAAAAAAAAAAAAAAAAA")
pruefe("der alte Link „Meine Zusage“ gilt unter der neuen Adresse", status == 200, str(status))
pruefe("die Zusage zur vorhandenen Veranstaltung ist beim richtigen Posten", ["Alt Drei", "1", "Streusel", "", "f"] in zusagen(POSTEN["Kuchen"]))
time.sleep(1.5)
pruefe("beim Übernehmen geht keine E-Mail hinaus", [m for m in mails() if m["ID"] not in seit] == [], str([m["Subject"] for m in mails() if m["ID"] not in seit]))
r = occ("mitmachen:alt:einlesen", "-", eingabe=json.dumps(ALT))
pruefe("ein zweiter Lauf legt nichts doppelt an", "Übernommen: 0 Veranstaltungen, 0 Zusagen. Schon vorhanden: 2 Veranstaltungen, 4 Zusagen." in r.stdout
       and len(zusagen(AP["Salate"])) == 3, r.stdout)

print("Löschen")
status, seite, _ = anna.post(f"{APP}/team/posten/{POSTEN['Kasse zählen']}/loeschen", {})
pruefe("Posten mit Zusage gelöscht, mit Meldung", meldung(seite) == "Gelöscht: Kasse zählen. 1 Zusage wurde mit gelöscht." and "Kasse zählen" not in posten(FEST), meldung(seite))
status, seite, _ = jana.post(f"{APP}/team/v/{FEST}/loeschen", {})
pruefe("jana kann die Veranstaltung nicht löschen", status == 403 and va(f"{S}-fest") == FEST, str(status))
status, seite, _ = anna.get(f"{APP}/team/v/{FEST}/bearbeiten")
pruefe("vor dem Löschen steht, wie viele Zusagen es gibt", "Es gibt 2 Zusagen." in text_von(seite), text_von(seite)[-400:])
status, seite, adresse = anna.post(f"{APP}/team/v/{FEST}/loeschen", {})
pruefe("gelöscht, zurück zur Übersicht", meldung(seite) == f"Gelöscht: {TITEL}. 2 Zusagen wurden mit gelöscht." and adresse.endswith("/team"), meldung(seite))
pruefe("Posten, Zusagen und Anfragen sind mit weg", va(f"{S}-fest") is None and sql(f"select count(*) from oc_mitmachen_items where event_id = {FEST}") == "0"
       and sql(f"select count(*) from oc_mitmachen_asks where event_id = {FEST}") == "0"
       and sql(f"select count(*) from oc_mitmachen_signups where item_id in ({', '.join(str(p) for p in POSTEN.values())})") == "0")
status, daten = oeffentlich(f"/events/{S}-fest")
pruefe("die öffentliche Seite gibt es nicht mehr", status == 404, str(status))
status, seite, _ = anna.get(f"{APP}/team/v/{FEST}")
pruefe("Team-Seite: nicht gefunden", status == 404, str(status))

print("Aufräumen")
aufraeumen()
pruefe("Testveranstaltungen entfernt", sql("select count(*) from oc_mitmachen_events where slug like 'test-tm-%'") == "0")

print(f"\n{anzahl} Prüfungen, {fehler} Fehler")
sys.exit(1 if fehler else 0)
