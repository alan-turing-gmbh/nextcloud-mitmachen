#!/usr/bin/env python3
"""
Prüft die Anfragen an bestimmte Personen in der Nextcloud von außen, so wie
Menschen sie benutzen: Das Team fragt Konten für eine Veranstaltung an, die
Angefragten sehen das im Widget „Anfragen an mich“, melden zurück, was sie
übernehmen, und übernehmen Posten mit einem Klick.

Der Test legt eigene Konten („testan-…“), eine Gruppe und eigene
Veranstaltungen (Kurzname „test-an-…“) an und räumt alles wieder weg.
Vorhandene Veranstaltungen, Konten und Anfragen bleiben unberührt.

Voraussetzung: ./einrichten.sh ist gelaufen (mit Mailpit auf Port 4425).
Aufruf: python3 -I test_anfragen.py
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
KONTEN = {"testan-jana": "Test Jana", "testan-doris": "Test Doris", "testan-tobias": "Test Tobias",
          "testan-neu": "Test Neu", "testan-vier": "Test Vier"}
GRUPPE = "testan-kreis"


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

    def __init__(self, user=None):
        self.user = user
        self.oeffner = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        if user:
            # Wie im Browser: erst eine Seite laden, dann gibt es die Sitzung für die Meldungen
            self.get(f"{APP}/anfragen")

    def _anfrage(self, pfad, daten=None, kopf=None):
        url = pfad if pfad.startswith("http") else NC + pfad
        anfrage = urllib.request.Request(url, data=daten, method="POST" if daten is not None else "GET")
        if self.user:
            token = base64.b64encode(f"{self.user}:{PW}".encode()).decode()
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
    wo = "(select id from oc_mitmachen_events where slug like 'test-an-%')"
    sql(f"delete from oc_mitmachen_signups where item_id in (select id from oc_mitmachen_items where event_id in {wo})")
    sql(f"delete from oc_mitmachen_asks where event_id in {wo}")
    sql(f"delete from oc_mitmachen_items where event_id in {wo}")
    sql("delete from oc_mitmachen_events where slug like 'test-an-%'")
    for uid in KONTEN:
        occ("user:delete", uid)
    occ("group:delete", GRUPPE)
    # Für neue Konten stellt die Nextcloud Hintergrundaufgaben ein (Beispieldateien, E-Mail prüfen).
    # Für die gelöschten Testkonten liefen sie ins Leere und füllten das Protokoll mit Warnungen.
    sql("delete from oc_jobs where argument like '%\"testan-%'")
    netz = subprocess.run(["docker", "network", "inspect", testumgebung.NETZ, "-f", "{{(index .IPAM.Config 0).Gateway}}"],
                          capture_output=True, text=True).stdout.strip()
    if netz:
        occ("security:bruteforce:reset", netz)
    schluessel = compose("exec", "-T", "redis", "redis-cli", "--scan", "--pattern", "*RateLimiting*").stdout.split()
    if schluessel:
        compose("exec", "-T", "redis", "redis-cli", "del", *schluessel)


def stand(eid, uid):
    """Zustand und Antwort einer Anfrage, oder None."""
    z = zeilen(f"select state, coalesce(answer, '') from oc_mitmachen_asks where event_id = {eid} and uid = '{uid}'")
    return tuple(z[0]) if z else None


def zusagen_von(posten_id):
    """Wer hat den Posten übernommen? Konten in der Reihenfolge des Eingangs ('-' = ohne Konto)."""
    return [z[0] for z in zeilen(f"select coalesce(uid, '-') from oc_mitmachen_signups where item_id = {posten_id} order by id")]


aufraeumen()
lauf = secrets.token_hex(3)
S = f"test-an-{lauf}"
for uid, name in KONTEN.items():
    occ("user:add", "--password-from-env", f"--display-name={name} {lauf}", uid, umgebung={"NC_PASS": PW, "OC_PASS": PW})
occ("group:add", "--display-name=Test-Kreis", GRUPPE)
for uid in ("testan-doris", "testan-vier"):
    occ("group:adduser", GRUPPE, uid)

TESTTERMINE = {"events": [
    {"slug": f"{S}-basteln", "title": f"Testbasteln {lauf}", "start": ortszeit(10, 15), "end": ortszeit(10, 17),
     "location": "Testhaus", "description": "Basteln nur für den Test.", "contact": "anna", "deputy": "bernd",
     "items": [
         {"kind": "help", "title": "Aufbau", "target": 2, "internal": True, "slot_start": ortszeit(10, 14), "slot_end": ortszeit(10, 15)},
         {"kind": "help", "title": "Abholen", "target": 1, "internal": True},
         {"kind": "bring", "title": "Kekse", "unit": "Dosen", "target": 5},
         {"kind": "team", "title": "Im Bastelteam mitmachen", "internal": True},
     ],
     "asked": ["testan-jana", {"uid": "testan-doris", "hint": "Adventskranz binden"}, "testan-tobias", f"gibtsnicht-{lauf}"]},
    {"slug": f"{S}-vorbei", "title": f"Vergangenes Testbasteln {lauf}", "start": ortszeit(-3, 14), "end": ortszeit(-3, 18),
     "items": [{"kind": "help", "title": "Abbau", "internal": True}], "asked": ["testan-jana"]},
    {"slug": f"{S}-extern", "title": f"Testfahrt {lauf}", "start": ortszeit(40), "end": ortszeit(45),
     "external_url": "https://anmeldung.example.org/fahrt", "items": [{"kind": "attend", "title": "Mitfahren"}], "asked": ["testan-jana"]},
]}

print("Einlesen")
r = occ("mitmachen:termine:einlesen", "-", eingabe=json.dumps(TESTTERMINE))
pruefe("drei Veranstaltungen mit fünf Anfragen angelegt", "Angelegt: 3" in r.stdout and "Anfragen: 5" in r.stdout, r.stdout + r.stderr)
pruefe("unbekanntes Konto wird gemeldet und übersprungen", f"gibtsnicht-{lauf}" in r.stdout and "übersprungen" in r.stdout, r.stdout)
BASTELN = int(sql(f"select id from oc_mitmachen_events where slug = '{S}-basteln'"))
VORBEI = int(sql(f"select id from oc_mitmachen_events where slug = '{S}-vorbei'"))
EXTERN = int(sql(f"select id from oc_mitmachen_events where slug = '{S}-extern'"))
POSTEN = {titel: int(pid) for pid, titel in zeilen(f"select id, title from oc_mitmachen_items where event_id = {BASTELN}")}
ABBAU = int(sql(f"select id from oc_mitmachen_items where event_id = {VORBEI}"))
pruefe("Anfragen sind offen, der Vorschlag ist gespeichert",
       zeilen(f"select uid, state, coalesce(hint, '') from oc_mitmachen_asks where event_id = {BASTELN} order by id")
       == [["testan-jana", "open", ""], ["testan-doris", "open", "Adventskranz binden"], ["testan-tobias", "open", ""]])

jana, doris, tobias, neu = Sitzung("testan-jana"), Sitzung("testan-doris"), Sitzung("testan-tobias"), Sitzung("testan-neu")
anna, fremd = Sitzung("anna"), Sitzung("jana")
SEITE = f"{APP}/anfragen/{BASTELN}"

print("Posten „nur für Angefragte“ bleiben intern")
status, daten = oeffentlich(f"/events/{S}-basteln")
pruefe("öffentliche Seite zeigt nur „Kekse“", status == 200 and [i["title"] for i in daten["event"]["items"]] == ["Kekse"], str(daten)[:300])
pruefe("… und sucht nur danach", [m["text"] for m in daten["event"]["missing"]] == ["Kekse: 5 Dosen"], str(daten["event"]["missing"]))
status, daten = oeffentlich(f"/items/{POSTEN['Aufbau']}/signups", "POST", {"name": "Fremde Person"})
pruefe("ohne Konto kann niemand „Aufbau“ zusagen", status == 404 and zusagen_von(POSTEN["Aufbau"]) == [], f"{status} {daten}")
jahr = ortszeit(10)[:4]
status, daten = oeffentlich(f"/calendar?year={jahr}")
im_kalender = [e for e in daten.get("events", []) if e["slug"] == f"{S}-basteln"]
pruefe("Kalender zählt nur den öffentlichen Posten", len(im_kalender) == 1 and im_kalender[0]["items"] == 1 and im_kalender[0]["missing"] == ["Kekse: 5 Dosen"], str(im_kalender))
offen = [i for i in (anna.ocs("/ocs/v2.php/apps/dashboard/api/v2/widget-items?widgets[]=mitmachen-offen&limit=30") or {}).get("mitmachen-offen", {}).get("items", [])
         if i["title"] == f"Testbasteln {lauf}"]
pruefe("Widget „Hier fehlt noch etwas“ nennt nur „Kekse“", len(offen) == 1 and "5 Dosen" in offen[0]["subtitle"] and "Aufbau" not in offen[0]["subtitle"], str(offen))

print("Widget „Anfragen an mich“")
vorhanden = lambda s: "mitmachen-anfragen" in (s.ocs("/ocs/v2.php/apps/dashboard/api/v1/widgets") or {})
pruefe("angefragte Person hat das Widget", vorhanden(jana))
pruefe("wer nicht angefragt ist, hat es nicht", not vorhanden(neu))
eintraege = jana.widget()
basteln = [i for i in eintraege if i["title"] == f"Testbasteln {lauf}"]
pruefe("Testbasteln mit „Bitte zurückmelden“ und Link zur Rückmeldung", len(basteln) == 1 and basteln[0]["subtitle"].startswith("Bitte zurückmelden · ")
       and basteln[0]["link"].endswith(SEITE) and "/icon/offen/" in basteln[0]["iconUrl"], str(basteln))
pruefe("auch die Fahrt mit externer Anmeldung steht da", any(i["title"] == f"Testfahrt {lauf}" for i in eintraege))
pruefe("Vergangenes steht nicht da", not any("Vergangenes" in i["title"] for i in eintraege))
w = (jana.ocs("/ocs/v2.php/apps/dashboard/api/v1/widgets") or {}).get("mitmachen-anfragen", {})
pruefe("Knopf führt zu allen Anfragen", any(b["link"].endswith(f"{APP}/anfragen") for b in w.get("buttons", [])), str(w.get("buttons")))

print("Seite „Anfragen an mich“")
status, seite, _ = jana.get(f"{APP}/anfragen")
text = text_von(seite)
pruefe("Liste nennt Testbasteln und Testfahrt, nichts Vergangenes", status == 200 and f"Testbasteln {lauf}" in text and f"Testfahrt {lauf}" in text and "Vergangenes" not in text)
status, seite, _ = doris.get(SEITE)
text = text_von(seite)
pruefe("doris sieht Veranstaltung, Ansprechperson und die Bitte um Rückmeldung", status == 200 and f"Testbasteln {lauf}" in text and "Testhaus" in text
       and "Ansprechperson: Anna Beispiel" in text and "Das Team bittet Sie um eine Rückmeldung" in text, str(status))
pruefe("… den Vorschlag des Teams, schon ins Feld eingetragen", "Vorschlag vom Team: Adventskranz binden" in text and 'value="Adventskranz binden"' in seite)
pruefe("… alle Posten, auch die internen", all(t in text for t in ("Aufbau", "Abholen", "Kekse", "Im Bastelteam mitmachen")) and "nur für Angefragte" in text)
pruefe("… und wer sonst angefragt ist", f"Test Jana {lauf}" in text and f"Test Tobias {lauf}" in text and "das sind Sie" in text and "noch keine Rückmeldung" in text)
status, seite, adresse = neu.get(SEITE)
pruefe("wer nicht angefragt ist, landet bei der Liste mit einer Meldung", adresse.endswith(f"{APP}/anfragen") and "nicht angefragt" in meldung(seite)
       and f"Testbasteln {lauf}" not in seite, adresse)
status, seite, adresse = neu.get(f"{APP}/anfragen/999999999")
pruefe("… dieselbe Meldung, wenn es die Veranstaltung gar nicht gibt", adresse.endswith(f"{APP}/anfragen") and "nicht angefragt" in meldung(seite))
status, seite, adresse = Sitzung().get(SEITE)
pruefe("ohne Anmeldung: abgewiesen oder zur Anmeldung", (status == 401 or "/login" in adresse) and f"Testbasteln {lauf}" not in seite, f"{status} {adresse}")
status, seite, _ = jana.get(f"{APP}/dienstplan")
pruefe("Dienstplan zeigt den Reiter „Anfragen an mich (2)“", "Anfragen an mich (2)" in text_von(seite))
status, seite, _ = neu.get(f"{APP}/dienstplan")
pruefe("… nicht für Leute ohne Anfrage", status == 200 and "Anfragen an mich" not in text_von(seite))

print("Zurückmelden")
status, seite, adresse = doris.post(f"{SEITE}/antwort", {"state": "yes", "answer": "  Adventskranz   binden "})
text = text_von(seite)
pruefe("doris ist dabei und übernimmt den Vorschlag", stand(BASTELN, "testan-doris") == ("yes", "Adventskranz binden")
       and meldung(seite).startswith("Gespeichert: Sie sind dabei") and "Sie übernehmen: Adventskranz binden" in text, meldung(seite))
post = warte_auf_mail(lambda m: m["Subject"] == f"Rückmeldung: Testbasteln {lauf}")
inhalt = mailtext(post[0]["ID"]) if post else ""
pruefe("Ansprechperson und Vertretung bekommen eine Mail", len(post) == 1 and empfaenger(post[0]) == ["anna@example.org", "bernd@example.org"], str(post)[:200])
pruefe("… mit Name, Rückmeldung, Stand und Link in den Team-Bereich", f"Test Doris {lauf} hat sich für „Testbasteln {lauf}“" in inhalt
       and "Übernimmt:   Adventskranz binden" in inhalt and "1 von 3 Angefragten hat sich zurückgemeldet" in inhalt
       and f"{APP}/team/v/{BASTELN}#anfragen" in inhalt, inhalt[:400])
doris.post(f"{SEITE}/antwort", {"state": "yes", "answer": "Adventskranz binden"})
time.sleep(1)
pruefe("dieselbe Rückmeldung noch einmal: keine zweite Mail", len([m for m in mails() if m["Subject"] == f"Rückmeldung: Testbasteln {lauf}"]) == 1)
pruefe("Widget zeigt jetzt die Rückmeldung", any(i["subtitle"].startswith("Dabei: Adventskranz binden · ") and "/icon/termin/" in i["iconUrl"]
                                               for i in doris.widget() if i["title"] == f"Testbasteln {lauf}"), str(doris.widget()))
status, seite, _ = doris.post(f"{SEITE}/antwort", {"state": "vielleicht", "answer": "x"})
pruefe("weder „dabei“ noch „kann nicht“: Meldung, nichts geändert", "Bitte wählen Sie" in meldung(seite) and stand(BASTELN, "testan-doris") == ("yes", "Adventskranz binden"), meldung(seite))
status, seite, _ = doris.post(f"{SEITE}/antwort", {"state": "yes", "answer": "x" * 201})
pruefe("zu langer Text: Meldung, nichts geändert", "zu lang" in meldung(seite) and stand(BASTELN, "testan-doris") == ("yes", "Adventskranz binden"), meldung(seite))
status, seite, _ = doris.post(f"{SEITE}/antwort", {"state": "no"}, schutz=False)
pruefe("Formular von einer fremden Seite wird abgewiesen", status == 412 and stand(BASTELN, "testan-doris")[0] == "yes", str(status))
status, seite, _ = neu.post(f"{SEITE}/antwort", {"state": "yes", "answer": "Ich auch"})
pruefe("wer nicht angefragt ist, kann nichts zurückmelden", "nicht angefragt" in meldung(seite) and stand(BASTELN, "testan-neu") is None, meldung(seite))

print("Posten übernehmen")
status, seite, adresse = tobias.post(f"{SEITE}/uebernehmen", {"item": POSTEN["Aufbau"]})
pruefe("tobias übernimmt „Aufbau“ mit einem Klick", zusagen_von(POSTEN["Aufbau"]) == ["testan-tobias"] and meldung(seite).startswith("Eingetragen: Aufbau")
       and adresse.split("#")[0].endswith(SEITE), f"{meldung(seite)} {adresse}")
pruefe("… das gilt als Rückmeldung „dabei“", stand(BASTELN, "testan-tobias") == ("yes", ""))
pruefe("… die Seite zeigt es ihm", "Das haben Sie übernommen" in text_von(seite) and "1 von 2 Personen zugesagt" in text_von(seite))
pruefe("… der Name ist der des Kontos", sql(f"select name from oc_mitmachen_signups where item_id = {POSTEN['Aufbau']}") == f"Test Tobias {lauf}")
post = warte_auf_mail(lambda m: m["Subject"] == f"Neue Zusage: Aufbau – Testbasteln {lauf}")
pruefe("das Team bekommt die gewohnte Mail „Neue Zusage“", len(post) == 1 and f"Test Tobias {lauf}" in mailtext(post[0]["ID"]) and empfaenger(post[0]) == ["anna@example.org", "bernd@example.org"])
status, seite, _ = tobias.post(f"{SEITE}/uebernehmen", {"item": POSTEN["Aufbau"]})
pruefe("zweimal dasselbe: Meldung, kein zweiter Eintrag", "schon übernommen" in meldung(seite) and zusagen_von(POSTEN["Aufbau"]) == ["testan-tobias"], meldung(seite))
status, seite, _ = doris.get(SEITE)
pruefe("doris sieht, wer aus dem Kreis schon dabei ist", f"Aus Ihrem Kreis schon dabei: Test Tobias {lauf}" in text_von(seite))

antworten = {}


def klick(name, sitzung):
    antworten[name] = sitzung.post(f"{SEITE}/uebernehmen", {"item": POSTEN["Abholen"]})


faeden = [threading.Thread(target=klick, args=(n, s)) for n, s in (("jana", jana), ("doris", doris), ("tobias", tobias))]
for f in faeden:
    f.start()
for f in faeden:
    f.join()
wer = zusagen_von(POSTEN["Abholen"])
pruefe("drei klicken gleichzeitig auf „Abholen“ (1 Person): genau eine bekommt es", len(wer) == 1, str(wer))
pruefe("… die anderen lesen, dass jemand schneller war", sum("schneller" in meldung(a[1]) for a in antworten.values()) == 2,
       str([meldung(a[1]) for a in antworten.values()]))

status, seite, _ = jana.post(f"{SEITE}/uebernehmen", {"item": POSTEN["Kekse"], "count": "2", "what": "Vanillekipferl"})
pruefe("jana bringt 2 Dosen Kekse mit", "Eingetragen: Kekse – 2 Dosen (Vanillekipferl)" in meldung(seite) and "testan-jana" in zusagen_von(POSTEN["Kekse"]), meldung(seite))
status, daten = oeffentlich(f"/events/{S}-basteln")
kekse = daten["event"]["items"][0]
pruefe("die öffentliche Seite zählt mit: noch 3 Dosen, ohne Namen", kekse["remaining"] == 3 and kekse["whats"] == [{"what": "Vanillekipferl", "count": 2}]
       and "Test Jana" not in json.dumps(daten), str(kekse))
status, seite, _ = doris.post(f"{SEITE}/uebernehmen", {"item": POSTEN["Kekse"], "count": "0"})
pruefe("Anzahl 0: Meldung", "Zahl von 1 bis 100" in meldung(seite), meldung(seite))
status, seite, _ = doris.post(f"{SEITE}/uebernehmen", {"item": POSTEN["Kekse"], "count": "9"})
pruefe("mehr als noch frei: Meldung mit der Zahl", "nur noch 3 frei" in meldung(seite) and zusagen_von(POSTEN["Kekse"]) == ["testan-jana"], meldung(seite))
status, seite, _ = jana.post(f"{SEITE}/uebernehmen", {"item": POSTEN["Im Bastelteam mitmachen"]})
pruefe("„Im Team mitmachen“ geht mit Konto ohne Kontaktangabe", zusagen_von(POSTEN["Im Bastelteam mitmachen"]) == ["testan-jana"], meldung(seite))
status, seite, _ = jana.post(f"{SEITE}/uebernehmen", {"item": ABBAU})
pruefe("Posten einer anderen Veranstaltung: abgewiesen", "geht nicht" in meldung(seite) and zusagen_von(ABBAU) == [], meldung(seite))
status, daten = oeffentlich(f"/items/{POSTEN['Kekse']}/signups", "POST", {"name": f"Erika Öffentlich {lauf}"})
pruefe("öffentliche Zusage für „Kekse“ geht weiter wie bisher", status == 201, str(daten))
status, seite, _ = doris.get(SEITE)
pruefe("Angefragte sehen keine Namen von der öffentlichen Seite", f"Erika Öffentlich {lauf}" not in seite and "3 von 5 Dosen zugesagt" in text_von(seite))

print("Abgeben und absagen")
status, seite, _ = tobias.post(f"{SEITE}/abgeben", {"item": POSTEN["Aufbau"]})
pruefe("tobias gibt „Aufbau“ wieder ab", meldung(seite).startswith("Abgegeben: Aufbau") and zusagen_von(POSTEN["Aufbau"]) == [], meldung(seite))
post = warte_auf_mail(lambda m: m["Subject"] == f"Absage: Aufbau – Testbasteln {lauf}")
pruefe("das Team bekommt die gewohnte Mail „Absage“", len(post) == 1 and f"Test Tobias {lauf} hat für" in mailtext(post[0]["ID"]))
status, seite, _ = tobias.post(f"{SEITE}/abgeben", {"item": POSTEN["Aufbau"]})
pruefe("noch einmal abgeben: Meldung", "geht nicht" in meldung(seite), meldung(seite))
hatte_abholen = wer == ["testan-jana"]
status, seite, _ = jana.post(f"{SEITE}/antwort", {"state": "no", "answer": "Vanillekipferl"})
pruefe("jana sagt ab", stand(BASTELN, "testan-jana") == ("no", "") and meldung(seite).startswith("Gespeichert: Sie können nicht") and "Sie haben abgesagt" in text_von(seite), meldung(seite))
pruefe("… ihre Posten sind wieder frei", "testan-jana" not in zusagen_von(POSTEN["Kekse"]) + zusagen_von(POSTEN["Im Bastelteam mitmachen"]) + zusagen_von(POSTEN["Abholen"]))
post = warte_auf_mail(lambda m: m["Subject"] == f"Rückmeldung: Testbasteln {lauf}" and "kann nicht" in mailtext(m["ID"]))
inhalt = mailtext(post[0]["ID"]) if post else ""
pruefe("… das Team erfährt beides in einer Mail", len(post) == 1 and f"Test Jana {lauf} hat sich" in inhalt and "Wieder frei:" in inhalt and "Kekse" in inhalt
       and "Im Bastelteam mitmachen" in inhalt and ("Abholen" in inhalt) == hatte_abholen, inhalt[:400])
pruefe("… ohne einzelne Absage-Mails", not [m for m in mails() if m["Subject"] == f"Absage: Kekse – Testbasteln {lauf}"])
status, daten = oeffentlich(f"/events/{S}-basteln")
pruefe("die öffentliche Seite zählt wieder 4 freie Dosen", daten["event"]["items"][0]["remaining"] == 4, str(daten["event"]["items"][0]))
pruefe("Widget zeigt „Abgesagt“", any(i["subtitle"].startswith("Abgesagt · ") for i in jana.widget() if i["title"] == f"Testbasteln {lauf}"))
status, seite, _ = jana.post(f"{SEITE}/uebernehmen", {"item": POSTEN["Aufbau"]})
pruefe("jana überlegt es sich: Ein übernommener Posten macht aus der Absage ein „dabei“", stand(BASTELN, "testan-jana") == ("yes", "")
       and zusagen_von(POSTEN["Aufbau"]) == ["testan-jana"], meldung(seite))
pruefe("Widget nennt den Posten", any(i["subtitle"].startswith("Dabei: Aufbau")  for i in jana.widget() if i["title"] == f"Testbasteln {lauf}"), str(jana.widget())[:300])

print("Vergangenes und externe Anmeldung")
status, seite, _ = jana.get(f"{APP}/anfragen/{VORBEI}")
pruefe("vergangene Veranstaltung: nur noch ansehen", status == 200 and "Diese Veranstaltung ist vorbei." in text_von(seite) and "Ich bin dabei" not in seite and "Übernehme ich" not in seite)
status, seite, _ = jana.post(f"{APP}/anfragen/{VORBEI}/antwort", {"state": "yes", "answer": "zu spät"})
pruefe("… keine Rückmeldung mehr", "vorbei" in meldung(seite) and stand(VORBEI, "testan-jana") == ("open", ""), meldung(seite))
status, seite, _ = jana.post(f"{APP}/anfragen/{VORBEI}/uebernehmen", {"item": ABBAU})
pruefe("… kein Posten mehr", "vorbei" in meldung(seite) and zusagen_von(ABBAU) == [], meldung(seite))
status, seite, _ = jana.get(f"{APP}/anfragen/{EXTERN}")
pruefe("externe Anmeldung: nur der Link, keine Posten", "https://anmeldung.example.org/fahrt" in seite and "Mitfahren" not in text_von(seite) and "Übernehme ich" not in seite)
status, seite, _ = jana.post(f"{APP}/anfragen/{EXTERN}/antwort", {"state": "yes", "answer": "Ich fahre den Bus"})
pruefe("… zurückmelden geht trotzdem", stand(EXTERN, "testan-jana") == ("yes", "Ich fahre den Bus"), meldung(seite))

print("Team-Bereich")
TEAM = f"{APP}/team/v/{BASTELN}"
status, seite, _ = anna.get(TEAM)
text = text_von(seite)
pruefe("anna sieht die Angefragten mit ihren Rückmeldungen", status == 200 and "Angefragte Personen" in text and "3 von 3 haben sich zurückgemeldet." in text
       and f"Test Doris {lauf} – Adventskranz binden" in text and "Vorschlag: Adventskranz binden" in text, text[:600])
kopiertext = html.unescape(re.search(r'<textarea id="mm-wer-macht-was"[^>]*>(.*?)</textarea>', seite, flags=re.S).group(1))
zeilen_text = kopiertext.split("\n")
pruefe("Kopiertext „Wer macht was“ nennt Posten und Personen", zeilen_text[0] == f"Testbasteln {lauf}"
       and any(z.startswith("Aufbau, ") and z.endswith(f": Test Jana {lauf} · noch offen: 1 Person") for z in zeilen_text)
       and f"Kekse: Erika Öffentlich {lauf} · noch offen: 4 Dosen" in zeilen_text
       and f"Test Doris {lauf}: Adventskranz binden" in zeilen_text and f"Test Tobias {lauf}: dabei" in zeilen_text, kopiertext)
fehlt = html.unescape(re.search(r'<textarea id="mm-fehlt-text"[^>]*>(.*?)</textarea>', seite, flags=re.S).group(1))
pruefe("Kopiertext „Es fehlt noch“ für den Aushang nennt nur Öffentliches", "– Kekse: 4 Dosen" in fehlt and "Aufbau" not in fehlt and "Abholen" not in fehlt, fehlt)
pruefe("Posten sind als „nur für Angefragte“ markiert, Zusagen mit Konto als „angefragt“", text.count("nur für Angefragte") == 3 and "angefragt" in text.split("Aufbau", 1)[1])
status, seite, _ = anna.get(f"{APP}/team")
zeile = next((z for z in seite.split('<li class="mm-va">') if f"Testbasteln {lauf}" in z), "")
pruefe("Übersicht: alle zurückgemeldet", "3 Personen angefragt" in text_von(zeile), text_von(zeile))
zeile = next((z for z in seite.split('<li class="mm-va">') if f"Testfahrt {lauf}" in z), "")
pruefe("… bei der Fahrt nichts mehr offen", "1 Person angefragt" in text_von(zeile), text_von(zeile))

status, seite, adresse = anna.post(f"{TEAM}/anfragen", {"who": "testan-neu", "hint": "Sterne falten"})
pruefe("anna fragt eine weitere Person an", stand(BASTELN, "testan-neu") == ("open", "") and meldung(seite).startswith(f"Angefragt: Test Neu {lauf}.")
       and adresse.endswith(f"{TEAM}#anfragen"), f"{meldung(seite)} {adresse}")
pruefe("… die Seite zählt die offene Rückmeldung", "3 von 4 haben sich zurückgemeldet." in text_von(seite) and f"Test Neu {lauf} – noch keine Rückmeldung" in text_von(seite))
pruefe("… die Person hat jetzt das Widget mit der Veranstaltung", vorhanden(neu) and [i["title"] for i in neu.widget()] == [f"Testbasteln {lauf}"])
status, seite, _ = neu.get(SEITE)
pruefe("… und sieht den Vorschlag", "Vorschlag vom Team: Sterne falten" in text_von(seite))
status, seite, _ = anna.get(f"{APP}/team")
zeile = next((z for z in seite.split('<li class="mm-va">') if f"Testbasteln {lauf}" in z), "")
pruefe("Übersicht: 1 Rückmeldung offen", "1 Rückmeldung offen" in text_von(zeile), text_von(zeile))
status, seite, _ = anna.post(f"{TEAM}/anfragen", {"who": "testan-neu", "hint": "Strohsterne"})
pruefe("dieselbe Person noch einmal: bleibt eine Anfrage, der Vorschlag wird ersetzt", "war schon angefragt" in meldung(seite)
       and zeilen(f"select hint from oc_mitmachen_asks where event_id = {BASTELN} and uid = 'testan-neu'") == [["Strohsterne"]], meldung(seite))
status, seite, _ = anna.post(f"{TEAM}/anfragen", {"group": GRUPPE})
pruefe("ganze Gruppe anfragen: nur wer noch fehlt", meldung(seite) == "1 Person angefragt. 1 war schon angefragt."
       and stand(BASTELN, "testan-vier") == ("open", "") and stand(BASTELN, "testan-doris") == ("yes", "Adventskranz binden"), meldung(seite))
status, seite, _ = anna.post(f"{TEAM}/anfragen", {"who": "", "group": ""})
pruefe("nichts gewählt: Meldung", "Bitte wählen Sie eine Person oder eine Gruppe" in meldung(seite), meldung(seite))
status, seite, _ = anna.post(f"{TEAM}/anfragen", {"who": f"gibtsnicht-{lauf}"})
pruefe("unbekanntes Konto: Meldung", "gibt es nicht" in meldung(seite), meldung(seite))
status, seite, _ = anna.post(f"{APP}/team/v/{VORBEI}/anfragen", {"who": "testan-neu"})
pruefe("vergangene Veranstaltung: niemand mehr anfragen", "vorbei" in meldung(seite) and stand(VORBEI, "testan-neu") is None, meldung(seite))
status, seite, _ = fremd.post(f"{TEAM}/anfragen", {"who": "jana"})
pruefe("jana (nicht im Team) kann niemanden anfragen", status == 403 and stand(BASTELN, "jana") is None, str(status))
jana_anfrage = sql(f"select id from oc_mitmachen_asks where event_id = {BASTELN} and uid = 'testan-jana'")
status, seite, _ = fremd.post(f"{APP}/team/anfrage/{jana_anfrage}/entfernen", {})
pruefe("… und keine Anfrage entfernen", status == 403 and stand(BASTELN, "testan-jana") is not None, str(status))
status, seite, _ = anna.post(f"{APP}/team/anfrage/{jana_anfrage}/entfernen", {})
pruefe("anna entfernt jana: Anfrage und übernommener Posten sind weg", stand(BASTELN, "testan-jana") is None and zusagen_von(POSTEN["Aufbau"]) == []
       and meldung(seite) == f"Test Jana {lauf} ist nicht mehr angefragt. 1 Zusage dieser Person wurde gelöscht.", meldung(seite))
pruefe("… die öffentliche Zusage bleibt", zusagen_von(POSTEN["Kekse"]) == ["-"], str(zusagen_von(POSTEN["Kekse"])))
status, seite, adresse = jana.get(SEITE)
pruefe("… jana kommt nicht mehr auf die Seite", adresse.endswith(f"{APP}/anfragen") and "nicht angefragt" in meldung(seite))
status, seite, _ = anna.post(f"{APP}/team/anfrage/{jana_anfrage}/entfernen", {})
pruefe("noch einmal entfernen: Meldung", "gibt es nicht (mehr)" in meldung(seite), meldung(seite))

print("Konto gelöscht")
doris.post(f"{SEITE}/uebernehmen", {"item": POSTEN["Aufbau"]})
pruefe("doris hat einen Posten", "testan-doris" in zusagen_von(POSTEN["Aufbau"]))
occ("user:delete", "testan-doris")
pruefe("mit dem Konto verschwinden Anfrage und Posten", stand(BASTELN, "testan-doris") is None and "testan-doris" not in zusagen_von(POSTEN["Aufbau"])
       and sql("select count(*) from oc_mitmachen_signups where uid = 'testan-doris'") == "0")
status, seite, _ = anna.get(TEAM)
pruefe("Team-Seite kommt damit zurecht", status == 200 and f"Test Doris {lauf}" not in text_von(seite))

print("Aufräumen")
aufraeumen()
pruefe("Testveranstaltungen, Anfragen und Konten entfernt", sql("select count(*) from oc_mitmachen_events where slug like 'test-an-%'") == "0"
       and sql("select count(*) from oc_mitmachen_asks where uid like 'testan-%'") == "0"
       and "testan-jana" not in occ("user:list").stdout)

print(f"\n{anzahl} Prüfungen, {fehler} Fehler")
sys.exit(1 if fehler else 0)
