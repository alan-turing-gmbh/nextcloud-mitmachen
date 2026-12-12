#!/usr/bin/env python3
"""
Prüft die Mitmach-App in der Nextcloud von außen, so wie Menschen sie benutzen:
öffentliche Seiten, Zusagen (auch viele gleichzeitig), „Meine Zusage“,
E-Mails, Team-Bereich, Rechte und die beiden Widgets.

Der Test liest eigene Veranstaltungen ein (Kurzname „test-mm-…“) und räumt
sie samt Zusagen wieder weg. Vorhandene Veranstaltungen bleiben unberührt.

Voraussetzung: ./einrichten.sh ist gelaufen (mit Mailpit auf Port 4425).
Aufruf: python3 -I test_mitmachen.py
"""
import base64
import datetime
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


def occ(*args, eingabe=None):
    return compose("exec", "-T", "-u", "www-data", "app", "php", "occ", *args, eingabe=eingabe)


def app_wert(schluessel):
    """Einstellung der App lesen; None, wenn sie nicht gesetzt ist."""
    lauf_ = occ("config:app:get", "mitmachen", schluessel)
    return lauf_.stdout.strip() if lauf_.returncode == 0 else None


def app_setzen(schluessel, wert):
    if wert is None:
        occ("config:app:delete", "mitmachen", schluessel)
    else:
        occ("config:app:set", "mitmachen", schluessel, f"--value={wert}", "--type=string")


def sql(abfrage):
    return testumgebung.sql(compose, abfrage)


def anfrage(pfad, methode="GET", daten=None, kopf=None, user=None, oeffner=None):
    """Gibt (Status, Text, Kopfzeilen) zurück."""
    url = pfad if pfad.startswith("http") else NC + pfad
    req = urllib.request.Request(url, data=daten, method=methode)
    if user:
        req.add_header("Authorization", "Basic " + base64.b64encode(f"{user}:{PW}".encode()).decode())
    for k, v in (kopf or {}).items():
        req.add_header(k, v)
    oeffnen = (oeffner or urllib.request.build_opener()).open
    try:
        with oeffnen(req, timeout=60) as antwort:
            return antwort.status, antwort.read().decode("utf-8", "replace"), antwort.headers
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode("utf-8", "replace"), e.headers


def api(pfad, methode="GET", body=None, ocs=True):
    """Wie die Oberfläche: JSON, mit dem Kopf OCS-APIRequest."""
    kopf = {"Accept": "application/json"}
    if ocs:
        kopf["OCS-APIRequest"] = "true"
    daten = None
    if body is not None:
        kopf["Content-Type"] = "application/json"
        daten = json.dumps(body).encode()
    status, text, _ = anfrage(f"{APP}/api{pfad}", methode, daten, kopf)
    try:
        return status, json.loads(text) if text else {}
    except json.JSONDecodeError:
        return status, {"_text": text[:200]}


def zusagen(item_id, **felder):
    return api(f"/items/{item_id}/signups", "POST", felder)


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


def ortszeit(tage, stunde=10):
    tag = datetime.datetime.now(BERLIN).date() + datetime.timedelta(days=tage)
    return f"{tag.isoformat()}T{stunde:02d}:00"


def aufraeumen():
    sql("delete from oc_mitmachen_signups where item_id in (select i.id from oc_mitmachen_items i "
        "join oc_mitmachen_events e on e.id = i.event_id where e.slug like 'test-mm-%')")
    sql("delete from oc_mitmachen_items where event_id in (select id from oc_mitmachen_events where slug like 'test-mm-%')")
    sql("delete from oc_mitmachen_events where slug like 'test-mm-%'")
    netz = subprocess.run(["docker", "network", "inspect", testumgebung.NETZ, "-f", "{{(index .IPAM.Config 0).Gateway}}"],
                          capture_output=True, text=True).stdout.strip()
    if netz:
        occ("security:bruteforce:reset", netz)
    # Die Bremse für Zusagen (60 je Adresse in 10 Minuten) zählt auch die Testläufe mit.
    # Ihre Zähler liegen in Redis; für den nächsten Lauf zurücksetzen.
    schluessel = compose("exec", "-T", "redis", "redis-cli", "--scan", "--pattern", "*RateLimiting*").stdout.split()
    if schluessel:
        compose("exec", "-T", "redis", "redis-cli", "del", *schluessel)
    return netz


netz = aufraeumen()
lauf = secrets.token_hex(3)
S = f"test-mm-{lauf}"
TESTTERMINE = {"events": [
    {"slug": f"{S}-fest", "title": f"Testfest {lauf}", "start": ortszeit(20, 14), "end": ortszeit(20, 18),
     "location": "Testwiese", "description": "Ein Fest nur für den Test.", "phone": "030 000 000",
     "contact": "anna", "deputy": "bernd",
     "items": [
         {"kind": "bring", "title": "Kuchen", "unit": "Kuchen", "target": 5, "hint": "Bitte vorher sagen, welchen."},
         {"kind": "help", "title": "Aufbau", "target": 3, "slot_start": ortszeit(20, 12), "slot_end": ortszeit(20, 14)},
         {"kind": "attend", "title": "Ich komme", "deadline": ortszeit(-1)[:10]},
         {"kind": "team", "title": "Im Festteam mitmachen"},
         {"kind": "bring", "title": "Salate"},
     ]},
    {"slug": f"{S}-vorbei", "title": f"Vergangenes Testfest {lauf}", "start": ortszeit(-3, 14), "end": ortszeit(-3, 18),
     "items": [{"kind": "help", "title": "Abbau"}]},
    {"slug": f"{S}-extern", "title": f"Testfreizeit {lauf}", "start": ortszeit(40), "end": ortszeit(45),
     "external_url": "https://anmeldung.example.org/freizeit", "items": [{"kind": "attend", "title": "Mitfahren"}]},
]}

print("Einlesen")
r = occ("mitmachen:termine:einlesen", "-", eingabe=json.dumps(TESTTERMINE))
pruefe("drei Testveranstaltungen angelegt", "Angelegt: 3" in r.stdout, r.stdout + r.stderr)
r = occ("mitmachen:termine:einlesen", "-", eingabe=json.dumps(TESTTERMINE))
pruefe("zweiter Lauf legt nichts doppelt an", "Angelegt: 0, schon vorhanden: 3" in r.stdout, r.stdout)
r = occ("mitmachen:termine:einlesen", "-", eingabe='{"events":[{"slug":"' + S + '-kaputt","title":"X","start":"2027-02-31"}]}')
pruefe("falsches Datum wird gemeldet, nichts angelegt", r.returncode == 1 and "2027-02-31" in r.stdout + r.stderr, r.stdout)

print("Termine hochladen unter Verwaltung → Mitmachen")
web_oeffner = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
web_kopf = {"Authorization": "Basic " + base64.b64encode(f"admin:{ENV['NC_ADMIN_PASSWORD']}".encode()).decode(), "OCS-APIRequest": "true"}
WEBTERMIN = {"events": [{"slug": f"{S}-hochgeladen", "title": f"Hochgeladen {lauf}", "start": ortszeit(30, 15), "end": ortszeit(30, 17),
                         "items": [{"kind": "help", "title": "Aufbau", "target": 2}]}]}
for modus, erwartet, gibt_es in (("probe", "Neu wären: 1", False), ("einlesen", "Angelegt: 1", True)):
    daten, typ = testumgebung.mehrteilig({"modus": modus}, "termine.json", json.dumps(WEBTERMIN), "application/json")
    status, seite, _ = anfrage(APP + "/settings/einlesen/termine", "POST", daten, {**web_kopf, "Content-Type": typ}, oeffner=web_oeffner)
    angelegt = sql(f"select count(*) from oc_mitmachen_events where slug = '{S}-hochgeladen'") == "1"
    pruefe(f"Termine hochladen, {modus}", status == 200 and erwartet in seite and angelegt == gibt_es, f"{status} {re.sub(r'<[^>]+>', ' ', seite)[-400:]}")

print("Öffentliche Seiten")
for pfad in ("/", "/kalender", f"/v/{S}-fest", f"/v/{S}-fest/p/1", "/z/" + "a" * 24):
    status, seite, kopf = anfrage(APP + pfad)
    nonce = re.search(r"script-src 'nonce-([^']+)'", kopf.get("Content-Security-Policy", ""))
    pruefe(f"{pfad} liefert die Oberfläche mit Nonce", status == 200 and nonce is not None
           and f'nonce="{nonce.group(1)}"' in seite and "mitmachen.js" in seite, f"{status}")
pruefe("keine Suchmaschinen", "noindex" in (kopf.get("X-Robots-Tag") or ""))
status, _, _ = anfrage(APP + "/oeffentlich/mitmachen.js")
status, _, kopf = anfrage("/custom_apps/mitmachen/oeffentlich/mitmachen.js")
pruefe("Skript der Oberfläche ist erreichbar", status == 200 and "javascript" in (kopf.get("Content-Type") or ""), str(status))

print("Schnittstelle: lesen")
status, daten = api("/events")
alle = {e["slug"]: e for e in daten.get("events", [])}
fest = alle.get(f"{S}-fest")
pruefe("Startseite enthält das Testfest", status == 200 and fest is not None)
pruefe("vergangene Veranstaltung fehlt auf der Startseite", f"{S}-vorbei" not in alle)
pruefe("externe Anmeldung: keine Posten", alle.get(f"{S}-extern", {}).get("items") == [])
posten = {i["title"]: i for i in fest["items"]} if fest else {}
kuchen, aufbau, komme, team, salate = (posten.get(t, {}).get("id") for t in ("Kuchen", "Aufbau", "Ich komme", "Im Festteam mitmachen", "Salate"))
pruefe("fünf Posten in der Reihenfolge der Datei", [i["title"] for i in fest["items"]] == ["Kuchen", "Aufbau", "Ich komme", "Im Festteam mitmachen", "Salate"])
pruefe("Helfen zählt in Personen", posten["Aufbau"]["unit"] == "Personen")
pruefe("Frist abgelaufen: geschlossen", posten["Ich komme"]["open"] is False and posten["Ich komme"]["closed_reason"] == "deadline")
fehlt = [m["text"] for m in fest["missing"]]
pruefe("Es fehlt noch: Kuchen, Aufbau mit Zeitfenster, Team, Salate", len(fehlt) == 4 and fehlt[0] == "5 Kuchen"
       and fehlt[1].startswith("Aufbau, ") and fehlt[1].endswith("–14 Uhr: 3 Personen") and fehlt[2:] == ["Im Festteam mitmachen", "Salate"], str(fehlt))
status, daten = api(f"/events/{S.upper()}-FEST")
pruefe("Kurzname in Großbuchstaben geht auch", status == 200 and daten["event"]["slug"] == f"{S}-fest")
status, daten = api("/events/gibt-es-nicht")
pruefe("unbekannte Veranstaltung: 404", status == 404 and daten.get("error") == "not_found")
jahr = int(ortszeit(20)[:4])
status, daten = api(f"/calendar?year={jahr}")
kal = {e["slug"]: e for e in daten.get("events", [])}
pruefe("Kalender enthält das Testfest mit Stand", status == 200 and kal.get(f"{S}-fest", {}).get("items") == 5
       and kal[f"{S}-fest"]["open"] == 4 and kal[f"{S}-fest"]["past"] is False)
status, daten = api("/calendar?year=1999")
pruefe("Kalender: ungültiges Jahr", status == 400 and daten.get("error") == "invalid_year")

print("Zusagen")
status, daten = api(f"/items/{kuchen}/signups", "POST", {"name": "Erika"}, ocs=False)
pruefe("ohne Schutzkopf abgelehnt (CSRF)", status == 412, str(status))
status, daten = zusagen(kuchen, name="Spam", website="http://spam.example")
pruefe("Falle für Spam-Programme", status == 422 and daten == {"error": "invalid", "fields": {}}, str(daten))
status, daten = zusagen(kuchen, count=1)
pruefe("ohne Name: Fehler am Feld", status == 422 and daten.get("fields") == {"name": ["required"]}, str(daten))
status, daten = zusagen(kuchen, name="Erika", contact="erika@example.org")
pruefe("Kontakt ohne Einwilligung", status == 422 and daten.get("fields") == {"consent": ["consent"]}, str(daten))
status, daten = zusagen(team, name="Tim")
pruefe("Team: Kontakt ist Pflicht", status == 422 and "contact" in daten.get("fields", {}), str(daten))
status, daten = zusagen(kuchen, name=f"Erika {lauf}", count=2, what="Apfelkuchen", contact=f"erika-{lauf}@example.org",
                        consent=True, message="Komme um 12")
pruefe("Zusage mit E-Mail: angelegt", status == 201 and len(daten.get("token", "")) == 24, str(daten))
erika = daten.get("token", "")
status, daten = zusagen(kuchen, name=f"Telefon {lauf}", count=1, contact="030 1234567", consent=True)
pruefe("Zusage mit Telefon: angelegt", status == 201)
telefon = daten.get("token", "")
status, daten = zusagen(kuchen, name="Zu viele", count=3)
pruefe("mehr als frei: „nur noch 2“", status == 409 and daten == {"error": "too_many", "remaining": 2}, str(daten))
status, daten = zusagen(komme, name="Zu spät")
pruefe("Frist abgelaufen", status == 409 and daten == {"error": "closed", "reason": "deadline"}, str(daten))
vorbei = api(f"/events/{S}-vorbei")[1]["event"]["items"][0]["id"]
status, daten = zusagen(vorbei, name="Zu spät")
pruefe("Veranstaltung vorbei", status == 409 and daten.get("reason") == "past", str(daten))
status, daten = api(f"/events/{S}-extern")
status, daten = zusagen(sql(f"select i.id from oc_mitmachen_items i join oc_mitmachen_events e on e.id = i.event_id where e.slug = '{S}-extern'"), name="X")
pruefe("externe Anmeldung: keine eigenen Zusagen", status == 409 and daten.get("reason") == "external", str(daten))
status, daten = zusagen(999999999, name="X")
pruefe("unbekannter Posten: 404", status == 404)
status, daten = zusagen(team, name=f"Tim {lauf}", contact=f"tim-{lauf}@example.org", consent=True, count=7)
pruefe("Team: Rückmeldung zählt als eine", status == 201)

status, daten = api(f"/events/{S}-fest")
seite = json.dumps(daten, ensure_ascii=False)
k = next(i for i in daten["event"]["items"] if i["title"] == "Kuchen")
pruefe("Stand Kuchen: 3 von 5, zwei Zusagen", (k["taken"], k["signups"], k["remaining"]) == (3, 2, 2), str(k))
pruefe("„Was genau?“ ist öffentlich", k["whats"] == [{"what": "Apfelkuchen", "count": 2}], str(k["whats"]))
pruefe("öffentlich keine Namen, Kontakte, Nachrichten", f"Erika {lauf}" not in seite and "example.org" not in seite
       and "1234567" not in seite and "Komme um 12" not in seite)

print("Viele gleichzeitig: Aufbau sucht 3 Personen, 8 sagen gleichzeitig zu")
ergebnisse = []
def gleichzeitig(n):
    ergebnisse.append(zusagen(aufbau, name=f"Parallel {n}"))
faeden = [threading.Thread(target=gleichzeitig, args=(n,)) for n in range(8)]
for f in faeden:
    f.start()
for f in faeden:
    f.join()
codes = sorted(s for s, _ in ergebnisse)
pruefe("genau 3 angenommen, 5 abgelehnt", codes == [201] * 3 + [409] * 5, str(codes))
pruefe("abgelehnt mit „voll“ oder „zu viele“", all(d.get("error") in ("closed", "too_many") for s, d in ergebnisse if s == 409))
a = next(i for i in api(f"/events/{S}-fest")[1]["event"]["items"] if i["title"] == "Aufbau")
pruefe("Aufbau: 3 von 3, geschlossen", (a["taken"], a["open"], a["closed_reason"]) == (3, False, "full"), str(a))

print("Meine Zusage")
status, daten = api(f"/signups/{erika}")
eigen = daten.get("signup", {})
pruefe("eigene Angaben sichtbar", status == 200 and eigen.get("name") == f"Erika {lauf}" and eigen.get("contact") == f"erika-{lauf}@example.org"
       and eigen.get("cancellable") is True and eigen.get("event", {}).get("slug") == f"{S}-fest", str(daten)[:200])
status, daten = api(f"/signups/{erika}/forget-contact", "POST", {})
pruefe("Kontakt löschen: Zusage bleibt", status == 200 and daten["signup"]["contact"] is None and daten["signup"]["name"] == f"Erika {lauf}")
pruefe("… auch Einwilligung gelöscht", sql(f"select concat(coalesce(contact, '-'), consent_at) from oc_mitmachen_signups where cancel_token = '{erika}'") == "",
       sql(f"select contact, consent_at from oc_mitmachen_signups where cancel_token = '{erika}'"))
status, daten = api(f"/signups/{telefon}", "DELETE")
pruefe("zurücknehmen", status == 200 and daten == {"ok": True})
status, daten = api(f"/signups/{telefon}")
pruefe("zurückgenommen ist gelöscht", status == 404)
k = next(i for i in api(f"/events/{S}-fest")[1]["event"]["items"] if i["title"] == "Kuchen")
pruefe("der Platz ist wieder frei", k["remaining"] == 3, str(k))
# Nach der Veranstaltung kann man nicht mehr zurücknehmen
status, daten = zusagen(salate, name=f"Salat {lauf}")
salat = daten.get("token", "")
sql(f"update oc_mitmachen_events set ends_at = unix_timestamp() - 60 where slug = '{S}-fest'")
status, daten = api(f"/signups/{salat}", "DELETE")
pruefe("nach dem Ende nicht mehr zurücknehmen", status == 409 and daten == {"error": "closed", "reason": "past"}, str(daten))
pruefe("… die Seite sagt es auch", api(f"/signups/{salat}")[1]["signup"]["cancellable"] is False)
sql(f"update oc_mitmachen_events set ends_at = unix_timestamp() + 30 * 86400 where slug = '{S}-fest'")
status, _ = api("/signups/" + "x" * 24)
pruefe("unbekannter Schlüssel: 404", status == 404)

print("E-Mails")
bestaetigung = warte_auf_mail(lambda m: any(t["Address"] == f"erika-{lauf}@example.org" for t in m["To"]))
pruefe("Bestätigung an Erika", len(bestaetigung) == 1, str(len(bestaetigung)))
if bestaetigung:
    text = mailtext(bestaetigung[0]["ID"])
    pruefe("Betreff", bestaetigung[0]["Subject"] == f"Ihre Zusage: Kuchen – Testfest {lauf}", bestaetigung[0]["Subject"])
    pruefe("Absender ist der Name aus den Einstellungen", bestaetigung[0]["From"]["Name"] == app_wert("org_name"), bestaetigung[0]["From"]["Name"])
    pruefe("Gruß aus den Einstellungen", f"Herzliche Grüße\n{app_wert('mail_signature') or app_wert('org_name')}\n" in text.replace("\r\n", "\n"))
    pruefe("Inhalt: Umfang, Telefon, Link „Meine Zusage“", "2 Kuchen (Apfelkuchen)" in text and "Rückfragen: 030 000 000" in text
           and f"/apps/mitmachen/z/{erika}" in text and "Abmelden und Ihre Daten löschen" in text)
team_mails = warte_auf_mail(lambda m: m["Subject"] == f"Neue Zusage: Kuchen – Testfest {lauf}" and f"Erika {lauf}" in mailtext(m["ID"]))
pruefe("Ansprechperson und Vertretung bekommen eine Mail", bool(team_mails)
       and sorted(t["Address"] for t in team_mails[0]["To"]) == ["anna@example.org", "bernd@example.org"])
if team_mails:
    text = mailtext(team_mails[0]["ID"])
    pruefe("… mit Kontakt, Nachricht, Stand und Link zum Team-Bereich", f"erika-{lauf}@example.org" in text and "Komme um 12" in text
           and "Stand jetzt: 2 von 5 Kuchen zugesagt." in text and "/apps/mitmachen/team/v/" in text)
pruefe("Telefon: keine Bestätigung per Mail", not [m for m in mails() if m["Subject"].startswith("Ihre Zusage") and f"Telefon {lauf}" in mailtext(m["ID"])])
absage = warte_auf_mail(lambda m: m["Subject"] == f"Absage: Kuchen – Testfest {lauf}")
pruefe("Absage geht an das Team", bool(absage) and f"Telefon {lauf} hat für" in mailtext(absage[0]["ID"]))
pruefe("Protokoll ohne Adressen", f"erika-{lauf}" not in compose("exec", "-T", "app", "cat", "/var/www/html/data/nextcloud.log").stdout)

print("Team-Bereich")
fest_id = sql(f"select id from oc_mitmachen_events where slug = '{S}-fest'")
status, seite, _ = anfrage(f"{APP}/team/v/{fest_id}", user="anna")
pruefe("anna (Team) sieht die Zusagen mit Namen und Nachricht", status == 200 and f"Erika {lauf}" in seite and "Komme um 12" in seite
       and f"tim-{lauf}@example.org" in seite, str(status))
pruefe("… und den Text „Es fehlt noch“", "suchen wir noch:" in seite and "– 3 Kuchen" in seite)
status, seite, _ = anfrage(f"{APP}/team", user="anna")
pruefe("Übersicht nennt das Testfest", status == 200 and f"Testfest {lauf}" in seite)
status, seite, _ = anfrage(f"{APP}/team/v/{fest_id}", user="jana")
pruefe("jana (nicht im Team): verboten", status == 403 and f"Erika {lauf}" not in seite, str(status))
status, seite, _ = anfrage(f"{APP}/team/v/{fest_id}")
pruefe("ohne Anmeldung: zur Anmeldung", status in (401, 303, 302) or "login" in seite[:2000].lower(), str(status))

print("Widgets")
for wer in ("anna", "jana"):
    status, text, _ = anfrage("/ocs/v2.php/apps/dashboard/api/v2/widget-items?widgets[]=mitmachen-offen&widgets[]=mitmachen-termine&limit=30",
                              kopf={"OCS-APIRequest": "true", "Accept": "application/json"}, user=wer)
    daten = json.loads(text)["ocs"]["data"] if status == 200 else {}
    offen = [i for i in daten.get("mitmachen-offen", {}).get("items", []) if i["title"] == f"Testfest {lauf}"]
    pruefe(f"„Hier fehlt noch etwas“ für {wer}: Testfest mit Kuchen", len(offen) == 1 and "3 Kuchen" in offen[0]["subtitle"]
           and offen[0]["link"].endswith(f"/apps/mitmachen/v/{S}-fest"), str(offen)[:200])
status, text, _ = anfrage("/ocs/v2.php/apps/dashboard/api/v1/widgets", kopf={"OCS-APIRequest": "true", "Accept": "application/json"}, user="jana")
w = json.loads(text)["ocs"]["data"].get("mitmachen-termine", {})
pruefe("„Nächste Termine“ führt zum Kalender", any(b["link"].endswith("/apps/mitmachen/kalender") for b in w.get("buttons", [])), str(w.get("buttons")))

print("Aufräumen")
aufraeumen()
pruefe("Testveranstaltungen entfernt", sql(f"select count(*) from oc_mitmachen_events where slug like 'test-mm-%'") == "0")

print("Name der Organisation")
name_vorher = app_wert("org_name")
status, seite, _ = anfrage(APP + "/")
pruefe("öffentliche Seite: Name im Titel und in data-name",
       status == 200 and f"<title>Mitmachen – {name_vorher}</title>" in seite and f'data-name="{name_vorher}"' in seite, seite[:300])
admin_oeffner = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
admin_kopf = {"Authorization": "Basic " + base64.b64encode(f"admin:{ENV['NC_ADMIN_PASSWORD']}".encode()).decode(),
              "OCS-APIRequest": "true", "Content-Type": "application/x-www-form-urlencoded"}
gruss_vorher = app_wert("mail_signature")


def einstellen(name, gruss):
    """Wie die Administration unter Verwaltung → Mitmachen; occ wirkt im Webserver erst verzögert."""
    daten = urllib.parse.urlencode({"orgName": name or "", "signature": gruss or ""}).encode()
    return anfrage(APP + "/settings/allgemein", "POST", daten, admin_kopf, oeffner=admin_oeffner)[0]


try:
    einstellen("TSV <Musterstadt>", gruss_vorher)
    status, seite, _ = anfrage(APP + "/kalender")
    pruefe("ein anderer Name gilt sofort, maskiert",
           "<title>Mitmachen – TSV &lt;Musterstadt&gt;</title>" in seite and 'data-name="TSV &lt;Musterstadt&gt;"' in seite
           and (not name_vorher or name_vorher not in seite), seite[:300])
finally:
    einstellen(name_vorher, gruss_vorher)
pruefe("zurückgestellt", app_wert("org_name") == name_vorher and app_wert("mail_signature") == gruss_vorher)

print(f"\n{anzahl} Prüfungen, {fehler} Fehler")
sys.exit(1 if fehler else 0)
