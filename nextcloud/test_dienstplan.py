#!/usr/bin/env python3
"""
Prüft den Dienstplan der Nextcloud-App „Mitmachen“ von außen, so wie Menschen
ihn benutzen: Tabelle einlesen, Gottesdienst anlegen, Dienst übernehmen und
abgeben (mit Konto und über den persönlichen Link), Rechte und Widgets.

Der Test legt eigene Gottesdienste („Testgottesdienst …“), Personen
(„Testperson …“) und ein Konto („testkonto“) an und räumt sie wieder weg.
Vorhandene Einträge im Dienstplan bleiben unberührt.

Voraussetzung: ./einrichten.sh ist gelaufen.
Aufruf: python3 -I test_dienstplan.py
"""
import base64
import datetime
import html
import http.cookiejar
import json
import os
import re
import subprocess
import sys
import threading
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


def zeilen(abfrage):
    text = sql(abfrage)
    return [z.split("|") for z in text.split("\n")] if text else []


class Sitzung:
    """Ein Browser mit Cookies: angemeldet (Basic Auth) oder anonym."""

    def __init__(self, user=None, passwort=PW):
        self.user = user
        self.passwort = passwort
        self.oeffner = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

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

    def post(self, pfad, felder, anfragetoken=None):
        """Formular absenden. Angemeldet genügt der Kopf OCS-APIRequest als Schutz
        gegen fremde Seiten; anonym muss das Formular-Token der Seite mitkommen."""
        felder = list(felder.items()) if isinstance(felder, dict) else list(felder)
        kopf = {"Content-Type": "application/x-www-form-urlencoded"}
        if anfragetoken is not None:
            felder.append(("requesttoken", anfragetoken))
        elif self.user:
            kopf["OCS-APIRequest"] = "true"
        return self._anfrage(pfad, urllib.parse.urlencode(felder).encode(), kopf)

    def ocs(self, pfad):
        status, body, _ = self._anfrage(pfad, kopf={"OCS-APIRequest": "true", "Accept": "application/json"})
        return json.loads(body)["ocs"]["data"] if status == 200 else None


def text_von(seite):
    """Sichtbarer Text einer Seite, ohne Kopfbereich, Skripte und Markup."""
    seite = re.sub(r"<head.*?</head>|<script.*?</script>|<style.*?</style>", " ", seite, flags=re.S)
    return re.sub(r"\s+", " ", html.unescape(re.sub(r"<[^>]+>", " ", seite)))


def karten(seite, ueberschrift):
    """Karten eines Abschnitts der Seite hinter dem persönlichen Link: {Titel-Zeile: sichtbarer Text}"""
    abschnitt = seite.split(f">{ueberschrift}</h3>", 1)[1].split("<h3", 1)[0] if f">{ueberschrift}</h3>" in seite else ""
    return [text_von(k) for k in abschnitt.split('<li class="mm-karte">')[1:]]


def dienst(name):
    return int(sql(f"select id from oc_mitmachen_duties where name = '{name}'"))


def eintraege(termin):
    """Wer in einem Gottesdienst eingetragen ist: {Dienst: [Name, …]}"""
    ergebnis = {}
    for dienstname, art, uid, person in zeilen(
        "select d.name, a.kind, coalesce(a.user_id, ''), coalesce(p.name, '') from oc_mitmachen_assign a "
        "join oc_mitmachen_duties d on d.id = a.duty_id left join oc_mitmachen_persons p on p.id = a.person_id "
        f"where a.appointment_id = {termin} order by d.sort_order, a.seat"
    ):
        ergebnis.setdefault(dienstname, []).append({"user": uid, "person": person, "none": "–"}[art] if art in ("user", "person") else "–")
    return ergebnis


def testtermine():
    return [int(z[0]) for z in zeilen("select id from oc_mitmachen_appointments where title like 'Testgottesdienst %' order by date_key, time_key")]


def aufraeumen(buero):
    for termin in testtermine():
        buero.post(f"{APP}/verwalten/termin/{termin}/loeschen", {})
    for (pid,) in zeilen("select id from oc_mitmachen_persons where name like 'Testperson %'"):
        buero.post(f"{APP}/verwalten/personen/{pid}/loeschen", {})
    occ("user:delete", "testkonto")
    # Fehlversuche mit falschen Links zählen für die Adresse dieses Rechners; für den nächsten Lauf zurücksetzen
    netz = subprocess.run(["docker", "network", "inspect", testumgebung.NETZ, "-f", "{{(index .IPAM.Config 0).Gateway}}"],
                          capture_output=True, text=True).stdout.strip()
    if netz:
        occ("security:bruteforce:reset", netz)
    return netz


TABELLE = """**2099: Tabelle für den Test**

| Datum | Uhrzeit | Sonn-/Feiertag | Besonderheiten | Liturgie/Predigt | Lektor | Technik | Farbe |
|-------|---------|----------------|----------------|------------------|--------|---------|-------|
| 4.1.  | 10:00   | Testgottesdienst Einlesen 1 | Abendmahl | Testperson Predigt | 😩 | Testperson Technik; Testperson Zwei | grün |
| 11.1. | 10:00   | Testgottesdienst Einlesen 2 | | 😩 | | ohne | weiß |
| 18.1. |         | Testgottesdienst Einlesen 3 | | Testperson Predigt? | Testperson Zwei | 😟 | |
"""
LEER = "| Datum | Uhrzeit | Sonn-/Feiertag | Liturgie/Predigt | Lektor | Technik |\n|---|---|---|---|---|---|\n"

buero = Sitzung("gemeindebuero")
anna = Sitzung("anna")
jana = Sitzung("jana")
bernd = Sitzung("bernd")
admin = Sitzung("admin", ENV["NC_ADMIN_PASSWORD"])
netz = aufraeumen(buero)

pruefe("Voraussetzung: Die Gruppe „Hauptamtliche“ verwaltet den Dienstplan",
       occ("config:app:get", "mitmachen", "planner_group").stdout.strip() == "hauptamtliche", "bitte ./einrichten.sh starten")

# ------------------------------------------------------------------ Einlesen
print("Tabelle einlesen (Jahr 2099)")
lauf = occ("mitmachen:dienstplan:einlesen", "-", "--gruppe", "Liturgie/Predigt=verkuendigung", eingabe=TABELLE)
pruefe("occ mitmachen:dienstplan:einlesen läuft durch", lauf.returncode == 0, lauf.stdout + lauf.stderr)
pruefe("drei Gottesdienste gespeichert", "Gottesdienste neu: 3," in lauf.stdout, lauf.stdout)
pruefe("Jahr aus der Überschrift der Datei", sql("select count(*) from oc_mitmachen_appointments where date_key like '2099-%'") == "3")
erster, zweiter, dritter = [int(z[0]) for z in zeilen("select id from oc_mitmachen_appointments where date_key like '2099-%' order by date_key")]
pruefe("Namen stehen als Personen ohne Konto im Plan",
       eintraege(erster) == {"Liturgie/Predigt": ["Testperson Predigt"], "Technik": ["Testperson Technik", "Testperson Zwei"]}, str(eintraege(erster)))
pruefe("„ohne“ heißt: Dienst wird nicht gebraucht", eintraege(zweiter) == {"Technik": ["–"]}, str(eintraege(zweiter)))
pruefe("„Name?“ wird mit dem Hinweis „noch unsicher“ eingetragen",
       sql(f"select note from oc_mitmachen_assign where appointment_id = {dritter} and note is not null") == "noch unsicher")
pruefe("ohne Uhrzeit bleibt die Uhrzeit leer", testumgebung.wahr(sql(f"select time_key is null from oc_mitmachen_appointments where id = {dritter}")))
pruefe("jede Person steht nur einmal auf der Liste", sql("select count(*) from oc_mitmachen_persons where name like 'Testperson %'") == "3")
pruefe("wer einen eingeschränkten Dienst schon hat, bleibt dafür vorgesehen",
       sql("select allowed from oc_mitmachen_persons where name = 'Testperson Predigt'") == f"[{dienst('Liturgie/Predigt')}]")
lauf = occ("mitmachen:dienstplan:einlesen", "-", eingabe=TABELLE)
pruefe("zweiter Lauf legt nichts doppelt an", "Gottesdienste neu: 0, schon vorhanden: 3" in lauf.stdout, lauf.stdout)
lauf = occ("mitmachen:dienstplan:einlesen", "-", "--probe", eingabe=TABELLE.replace("2099", "2098"))
pruefe("Probelauf speichert nichts", "nichts gespeichert" in lauf.stdout and sql("select count(*) from oc_mitmachen_appointments where date_key like '2098-%'") == "0", lauf.stdout)
lauf = occ("mitmachen:dienstplan:einlesen", "-", "--jahr=2099", "--ersetzen", eingabe=LEER)
pruefe("--ersetzen löscht das Jahr samt Einträgen",
       "vorher gelöscht: 3" in lauf.stdout and sql(f"select count(*) from oc_mitmachen_assign where appointment_id in ({erster},{zweiter},{dritter})") == "0", lauf.stdout)


print("Tabelle hochladen unter Verwaltung → Mitmachen (Jahr 2097)")


def hochladen(sitzung, ziel, felder, inhalt, name="tabelle.md"):
    daten, typ = testumgebung.mehrteilig(felder, name, inhalt)
    return sitzung._anfrage(f"{APP}/settings/einlesen/{ziel}", daten, {"Content-Type": typ, "OCS-APIRequest": "true"})


def im_jahr(jahr):
    return sql(f"select count(*) from oc_mitmachen_appointments where date_key like '{jahr}-%'")


WEB = TABELLE.replace("2099", "2097").replace("Testgottesdienst Einlesen", "Testgottesdienst Hochladen")
status, seite, _ = hochladen(admin, "dienstplan", {"modus": "probe"}, WEB)
text = text_von(seite)
pruefe("Probe: Bericht mit Zahlen, nichts gespeichert",
       status == 200 and "Gelesen für 2097 – Gottesdienste: 3" in text and "Probelauf: nichts gespeichert." in text
       and "Gespeichert wurde nichts" in text and im_jahr(2097) == "0", text[:400])
felder = dict(re.findall(r'<input type="hidden" name="(\w+)" value="([^"]*)"', seite))
pruefe("nach der Probe: „Jetzt einlesen“ mit dem gelesenen Inhalt, ohne neue Dateiauswahl",
       felder.get("modus") == "einlesen" and base64.b64decode(felder.get("inhalt", "")).decode() == WEB and "Jetzt einlesen" in seite, str(sorted(felder)))
felder.pop("requesttoken", None)
status, seite, _ = hochladen(admin, "dienstplan", felder, None)
text = text_von(seite)
pruefe("Jetzt einlesen: drei Gottesdienste gespeichert", status == 200 and "Gespeichert – Gottesdienste neu: 3," in text and "Eingelesen." in text
       and im_jahr(2097) == "3" and "Jetzt einlesen" not in text, text[:400])
status, seite, _ = hochladen(admin, "dienstplan", {"modus": "einlesen"}, WEB)
pruefe("noch einmal: nichts doppelt", "Gottesdienste neu: 0, schon vorhanden: 3" in text_von(seite) and im_jahr(2097) == "3")
status, seite, _ = hochladen(buero, "dienstplan", {"modus": "einlesen", "jahr": "2096"}, WEB)
pruefe("ohne Administratorrechte: abgewiesen, nichts gespeichert", status == 403 and im_jahr(2096) == "0", str(status))
status, seite, _ = hochladen(admin, "dienstplan", {"modus": "einlesen"}, None)
pruefe("ohne Datei: Hinweis", "Bitte wählen Sie eine Datei aus." in text_von(seite), text_von(seite)[:300])
status, seite, _ = hochladen(admin, "dienstplan", {"modus": "einlesen"}, "Grüße".encode("latin-1"))
pruefe("falsche Kodierung: Hinweis", "nicht als UTF-8-Text gespeichert" in text_von(seite), text_von(seite)[:300])
status, seite, _ = hochladen(admin, "dienstplan", {"modus": "einlesen"}, LEER)
pruefe("ohne Jahr: Hinweis, nichts gespeichert", "Bitte das Jahr angeben" in text_von(seite) and "Probleme" not in text_von(seite)
       and "Nicht alles ließ sich einlesen" in text_von(seite), text_von(seite)[:300])
status, seite, _ = admin.get("/settings/admin/mitmachen")
pruefe("Verwaltungsseite: drei Formulare zum Hochladen",
       status == 200 and seite.count('enctype="multipart/form-data"') == 3 and "Daten einlesen" in seite, str(status))

# ---------------------------------------------------------------- Verwaltung
print("Formulare der Verwaltung (gemeindebuero)")
heute = datetime.datetime.now(BERLIN).date()
tag_a = (heute + datetime.timedelta(days=1)).isoformat()
tag_b = (heute + datetime.timedelta(days=2)).isoformat()
alle_dienste = [int(z[0]) for z in zeilen("select id from oc_mitmachen_duties order by sort_order")]
kaffee = dienst("Kirchenkaffee")
lektor, technik, kirchdienst, liturgie = dienst("Lektor"), dienst("Technik"), dienst("Kirchdienst"), dienst("Liturgie/Predigt")

status, seite, _ = buero.get(f"{APP}/verwalten/termin")
pruefe("Formular „Gottesdienst anlegen“ mit einem Haken je Dienst", status == 200 and seite.count('name="needed[]"') == len(alle_dienste), str(status))
felder = [("date", tag_a), ("time", "06:00"), ("title", "Testgottesdienst A"), ("notes", "Abendmahl"), ("color", "grün")]
status, seite, adresse = buero.post(f"{APP}/verwalten/termin", felder + [("needed[]", d) for d in alle_dienste if d != kaffee])
termin_a = int(sql("select id from oc_mitmachen_appointments where title = 'Testgottesdienst A'") or 0)
pruefe("Gottesdienst anlegen führt auf seine Seite", status == 200 and adresse.endswith(f"/termin/{termin_a}") and "Gottesdienst angelegt." in text_von(seite), f"{status} {adresse}")
pruefe("Seite zeigt Tag, Uhrzeit und Besonderheit", "Testgottesdienst A" in seite and ", 06:00" in text_von(seite) and "Abendmahl" in seite)
pruefe("Dienst ohne Haken steht als „nicht gebraucht“ im Plan", eintraege(termin_a) == {"Kirchenkaffee": ["–"]}, str(eintraege(termin_a)))
buero.post(f"{APP}/verwalten/termin", [("date", tag_b), ("time", "06:00"), ("title", "Testgottesdienst B")] + [("needed[]", d) for d in alle_dienste])
termin_b = int(sql("select id from oc_mitmachen_appointments where title = 'Testgottesdienst B'") or 0)
status, seite, _ = buero.post(f"{APP}/verwalten/termin/{termin_b}", [("date", tag_b), ("time", "07:30"), ("title", "Testgottesdienst B"), ("notes", "Taufe"), ("color", "weiß")] + [("needed[]", d) for d in alle_dienste])
pruefe("Gottesdienst ändern", sql(f"select time_key || ' ' || notes || ' ' || color from oc_mitmachen_appointments where id = {termin_b}") == "07:30 Taufe weiß")
status, seite, _ = buero.post(f"{APP}/verwalten/termin", [("date", "kein Datum"), ("title", "Testgottesdienst Falsch")])
pruefe("ungültiges Datum wird abgewiesen", "Bitte ein gültiges Datum eingeben." in text_von(seite) and sql("select count(*) from oc_mitmachen_appointments where title = 'Testgottesdienst Falsch'") == "0")

print("Rechte: anna gehört nicht zur Verwaltung")
for pfad in ("/verwalten/termin", "/verwalten/personen", "/verwalten/dienste", f"/verwalten/termin/{termin_a}"):
    status, _, _ = anna.get(APP + pfad)
    pruefe(f"{pfad}: kein Zugriff", status == 403, str(status))
status, _, _ = anna.post(f"{APP}/verwalten/termin", [("date", tag_a), ("title", "Testgottesdienst Fremd")])
pruefe("anna kann keinen Gottesdienst anlegen", status == 403 and sql("select count(*) from oc_mitmachen_appointments where title = 'Testgottesdienst Fremd'") == "0", str(status))
status, _, _ = anna.post(f"{APP}/verwalten/termin/{termin_a}/eintragen", {"duty": lektor, "who": "u:jana"})
pruefe("anna kann niemand anderen eintragen", status == 403 and eintraege(termin_a) == {"Kirchenkaffee": ["–"]}, str(status))
status, _, _ = anna.post(f"{APP}/verwalten/termin/{termin_a}/loeschen", {})
pruefe("anna kann keinen Gottesdienst löschen", status == 403 and termin_a in testtermine(), str(status))
status, _, _ = Sitzung("anna").post(f"{APP}/termin/{termin_a}/uebernehmen", {"duty": lektor}, anfragetoken="falsch")
pruefe("Formular von einer fremden Seite (ohne gültiges Token) wird abgewiesen", status == 412 and "Lektor" not in eintraege(termin_a), str(status))

# ------------------------------------------------------------ Selbst eintragen
print("Dienst übernehmen und abgeben (mit Konto)")
status, seite, _ = anna.get(f"{APP}/dienstplan")
pruefe("anna sieht den Plan mit dem neuen Gottesdienst", status == 200 and "Testgottesdienst A" in seite, str(status))
pruefe("offener Dienst hat einen Knopf „Übernehmen“", f'action="/apps/mitmachen/termin/{termin_a}/uebernehmen"' in seite)
_, janas_seite, _ = jana.get(f"{APP}/dienstplan")
pruefe("jana sieht denselben offenen Dienst", f'action="/apps/mitmachen/termin/{termin_a}/uebernehmen"' in janas_seite)
status, seite, adresse = anna.post(f"{APP}/termin/{termin_a}/uebernehmen", {"duty": lektor})
pruefe("ein Klick trägt anna als Lektorin ein", eintraege(termin_a).get("Lektor") == ["anna"], str(eintraege(termin_a)))
pruefe("Meldung mit „Rückgängig“ auf der nächsten Seite", "Eingetragen: Lektor," in text_von(seite) and "Rückgängig" in seite, adresse)
status, seite, _ = anna.get(f"{APP}/dienstplan")
pruefe("Meldung erscheint nur einmal", "Eingetragen: Lektor," not in text_von(seite))
status, seite, _ = jana.post(f"{APP}/termin/{termin_a}/uebernehmen", {"duty": lektor})
pruefe("jana klickt danach auf ihrer alten Seite: Der Dienst bleibt bei anna, sie bekommt eine Meldung", eintraege(termin_a).get("Lektor") == ["anna"] and "inzwischen jemand anderes" in text_von(seite), str(eintraege(termin_a)))
anna.post(f"{APP}/termin/{termin_a}/uebernehmen", {"duty": lektor})
pruefe("doppelter Klick trägt nicht doppelt ein", eintraege(termin_a).get("Lektor") == ["anna"])
status, seite, _ = anna.post(f"{APP}/termin/{termin_a}/uebernehmen", {"duty": liturgie})
pruefe("Liturgie/Predigt ist für anna gesperrt", "Liturgie/Predigt" not in eintraege(termin_a) and "nur bestimmte Personen" in text_von(seite), str(eintraege(termin_a)))
bernd.post(f"{APP}/termin/{termin_a}/uebernehmen", {"duty": liturgie})
pruefe("bernd (Gruppe Verkündigungsdienst) kann Liturgie/Predigt übernehmen", eintraege(termin_a).get("Liturgie/Predigt") == ["bernd"], str(eintraege(termin_a)))
status, seite, _ = anna.post(f"{APP}/termin/{termin_a}/uebernehmen", {"duty": kaffee})
pruefe("ein nicht gebrauchter Dienst lässt sich nicht übernehmen", eintraege(termin_a).get("Kirchenkaffee") == ["–"] and "nicht gebraucht" in text_von(seite))
jana.post(f"{APP}/termin/{termin_a}/abgeben", {"duty": lektor})
pruefe("jana kann annas Dienst nicht abgeben", eintraege(termin_a).get("Lektor") == ["anna"])
status, seite, _ = anna.post(f"{APP}/termin/{termin_a}/abgeben", {"duty": lektor, "back": "termin"})
pruefe("anna gibt den Dienst ab, er ist wieder offen", "Lektor" not in eintraege(termin_a) and "Der Dienst ist wieder offen." in text_von(seite))
anna.post(f"{APP}/termin/{termin_a}/uebernehmen", {"duty": technik})
status, seite, _ = anna.get(f"{APP}/dienstplan?zeige=meine")
pruefe("„Meine Dienste“ zeigt nur den eigenen Gottesdienst", "Testgottesdienst A" in seite and "Testgottesdienst B" not in seite)
status, seite, _ = anna.get(f"{APP}/termin/{termin_a}")
pruefe("Seite des Gottesdienstes: eigener Dienst mit „Abgeben“, offener mit „Übernehme ich“", "Abgeben" in seite and "Übernehme ich" in seite and "Jemanden eintragen" not in seite)

print("Sechs Leute klicken gleichzeitig auf denselben offenen Dienst")
leute = [Sitzung(u) for u in ("anna", "jana", "tobias", "doris", "bernd", "gemeindebuero")]
for mensch in leute:
    mensch.get(f"{APP}/termin/{termin_b}")
start = threading.Barrier(len(leute))


def klick(mensch):
    start.wait()
    mensch.post(f"{APP}/termin/{termin_b}/uebernehmen", {"duty": kirchdienst})


faeden = [threading.Thread(target=klick, args=(m,)) for m in leute]
for f in faeden:
    f.start()
for f in faeden:
    f.join()
gewonnen = eintraege(termin_b).get("Kirchdienst", [])
pruefe("genau eine Person bekommt den Dienst", len(gewonnen) == 1, str(gewonnen))
if gewonnen:
    Sitzung(gewonnen[0]).post(f"{APP}/termin/{termin_b}/abgeben", {"duty": kirchdienst})

print("Für andere eintragen (gemeindebuero)")
status, seite, _ = buero.get(f"{APP}/termin/{termin_a}")
pruefe("Verwaltung sieht „Jemanden eintragen“ und „Bearbeiten“", "Jemanden eintragen" in seite and "Bearbeiten" in seite)
auswahl = seite[seite.index(f'id="wer-{liturgie}"'):seite.index(f'id="neu-{liturgie}"')]
pruefe("Auswahl für Liturgie/Predigt nennt nur die Gruppe", 'value="u:bernd"' in auswahl and 'value="u:anna"' not in auswahl)
buero.post(f"{APP}/verwalten/termin/{termin_a}/eintragen", {"duty": kirchdienst, "who": "u:jana", "note": "kommt 9:30"})
pruefe("ein Konto eintragen, mit Hinweis",
       eintraege(termin_a).get("Kirchdienst") == ["jana"] and sql(f"select note from oc_mitmachen_assign where appointment_id = {termin_a} and duty_id = {kirchdienst}") == "kommt 9:30")
buero.post(f"{APP}/verwalten/termin/{termin_a}/eintragen", {"duty": lektor, "newName": "Testperson Erika"})
pruefe("ein neuer Name kommt auf die Liste ohne Konto und in den Plan",
       eintraege(termin_a).get("Lektor") == ["Testperson Erika"] and sql("select count(*) from oc_mitmachen_persons where name = 'Testperson Erika'") == "1", str(eintraege(termin_a)))
status, seite, _ = buero.post(f"{APP}/verwalten/termin/{termin_a}/eintragen", {"duty": lektor, "newName": "testperson erika"})
pruefe("dieselbe Person nicht zweimal", eintraege(termin_a).get("Lektor") == ["Testperson Erika"] and "schon eingetragen" in text_von(seite))
buero.post(f"{APP}/verwalten/termin/{termin_a}/eintragen", {"duty": lektor, "who": "u:doris"})
pruefe("zweite Person im selben Dienst", eintraege(termin_a).get("Lektor") == ["Testperson Erika", "doris"], str(eintraege(termin_a)))
eintrag = sql(f"select id from oc_mitmachen_assign where appointment_id = {termin_a} and user_id = 'doris'")
buero.post(f"{APP}/verwalten/eintrag/{eintrag}/entfernen", {})
pruefe("Eintrag entfernen", eintraege(termin_a).get("Lektor") == ["Testperson Erika"])
status, seite, _ = buero.post(f"{APP}/verwalten/termin/{termin_a}/bedarf", {"duty": lektor, "needed": 0})
pruefe("„nicht gebraucht“ geht nicht, solange jemand eingetragen ist", eintraege(termin_a).get("Lektor") == ["Testperson Erika"] and "zuerst den Eintrag entfernen" in text_von(seite))
buero.post(f"{APP}/verwalten/termin/{termin_a}/bedarf", {"duty": kaffee, "needed": 1})
pruefe("„wird doch gebraucht“ macht den Dienst wieder offen", "Kirchenkaffee" not in eintraege(termin_a))
person = int(sql("select id from oc_mitmachen_persons where name = 'Testperson Erika'"))
status, seite, _ = buero.post(f"{APP}/verwalten/personen", {"name": "Testperson Erika"})
pruefe("derselbe Name kommt nicht zweimal auf die Liste", "steht schon auf der Liste" in text_von(seite))

# ------------------------------------------------------------------- Widgets
print("Dashboard")
widgets = anna.ocs("/ocs/v2.php/apps/dashboard/api/v1/widgets") or {}
for wid, titel in (("mitmachen-dienste-offen", "Offene Dienste"), ("mitmachen-dienste-meine", "Meine Dienste")):
    w = widgets.get(wid)
    pruefe(f"Widget „{titel}“ ist angemeldet", bool(w) and w["title"] == titel and 2 in w["item_api_versions"], str(w and w.get("title")))
    pruefe(f"„{titel}“ hat einen Knopf zum Dienstplan", bool(w) and any("/apps/mitmachen/" in b["link"] for b in w.get("buttons", [])))
abfrage = urllib.parse.urlencode([("widgets[]", "mitmachen-dienste-offen"), ("widgets[]", "mitmachen-dienste-meine"), ("limit", "7")])
daten = anna.ocs(f"/ocs/v2.php/apps/dashboard/api/v2/widget-items?{abfrage}") or {}
meine = daten.get("mitmachen-dienste-meine", {}).get("items", [])
offen = daten.get("mitmachen-dienste-offen", {}).get("items", [])
pruefe("„Meine Dienste“ nennt annas Dienst und führt zum Gottesdienst",
       [(i["title"], i["link"].split("/apps/")[1]) for i in meine if "Testgottesdienst" in i["subtitle"]] == [("Technik", f"mitmachen/termin/{termin_a}")], json.dumps(meine, ensure_ascii=False))
erste = [i for i in offen if i["title"].startswith("Testgottesdienst")]
pruefe("„Offene Dienste“ beginnt mit den nächsten Gottesdiensten", [i["title"] for i in offen[:2]] == ["Testgottesdienst A", "Testgottesdienst B"], json.dumps([i["title"] for i in offen], ensure_ascii=False))
pruefe("anna sieht nur, was sie selbst übernehmen kann",
       bool(erste) and erste[0]["subtitle"].endswith("Fehlt: Kirchenkaffee · Kinderkirche") and "Liturgie" not in erste[1]["subtitle"], json.dumps([i["subtitle"] for i in erste], ensure_ascii=False))
daten = buero.ocs(f"/ocs/v2.php/apps/dashboard/api/v2/widget-items?{abfrage}") or {}
alle_offen = [i for i in daten.get("mitmachen-dienste-offen", {}).get("items", []) if i["title"] == "Testgottesdienst B"]
pruefe("die Verwaltung sieht alles Offene, auch Liturgie/Predigt", bool(alle_offen) and "Fehlt: Liturgie/Predigt · Orgel/Musik" in alle_offen[0]["subtitle"], str(alle_offen))
if offen:
    status, _, _ = anna.get(offen[0]["iconUrl"])
    pruefe("Kalenderblatt zum Eintrag", status == 200, str(status))

# -------------------------------------------------------- Persönlicher Link
print("Ohne Konto: persönlicher Link")
status, seite, _ = buero.get(f"{APP}/verwalten/personen")
treffer = re.search(r'id="link-%d"[^>]*value="([^"]+)"' % person, seite)
link = html.unescape(treffer.group(1)) if treffer else ""
pfad = urllib.parse.urlparse(link).path
pruefe("Liste zeigt für Testperson Erika einen Link mit langem Zufallsteil", bool(re.fullmatch(r"/apps/mitmachen/p/[A-Za-z0-9]{40}", pfad)), pfad[:24])
gast = Sitzung()
status, seite, _ = gast.get(pfad)
sichtbar = text_von(seite)
pruefe("Seite öffnet ohne Anmeldung", status == 200 and "Hallo Testperson Erika" in sichtbar, str(status))
eigene = karten(seite, "Meine Dienste")
gesucht = [k for k in karten(seite, "Hier wird noch jemand gesucht") if "Testgottesdienst A" in k]
pruefe("„Meine Dienste“ zeigt den eigenen Dienst mit „Abgeben“", len(eigene) == 1 and "Testgottesdienst A" in eigene[0] and "Lektor" in eigene[0] and "Abgeben" in eigene[0], str(eigene))
pruefe("„Hier wird noch jemand gesucht“ bietet nur Offenes an",
       len(gesucht) == 1 and "Kirchenkaffee übernehmen" in gesucht[0] and "Kinderkirche übernehmen" in gesucht[0]
       and "Technik" not in gesucht[0] and "Kirchdienst" not in gesucht[0], str(gesucht))
pruefe("zeigt keine Namen anderer", not any(n in sichtbar for n in ("Anna Beispiel", "Jana Beispielhaft", "Bernd Beispiel", "jana", "kommt 9:30")))
pruefe("bietet Liturgie/Predigt nicht an", "Liturgie/Predigt übernehmen" not in sichtbar)
token = re.search(r'data-requesttoken="([^"]+)"', seite).group(1)
status, _, _ = Sitzung().post(f"{pfad}/uebernehmen", {"appointment": termin_b, "duty": lektor})
pruefe("Absenden ohne Formular-Token wird abgewiesen", status == 412 and "Lektor" not in eintraege(termin_b), str(status))
status, seite, _ = gast.post(f"{pfad}/uebernehmen", {"appointment": termin_b, "duty": lektor}, anfragetoken=token)
pruefe("Dienst übernehmen über den Link", eintraege(termin_b).get("Lektor") == ["Testperson Erika"] and "Eingetragen: Lektor," in text_von(seite), str(eintraege(termin_b)))
status, seite, _ = gast.post(f"{pfad}/uebernehmen", {"appointment": termin_b, "duty": liturgie}, anfragetoken=token)
pruefe("gesperrter Dienst bleibt auch über den Link gesperrt", "Liturgie/Predigt" not in eintraege(termin_b) and "nur bestimmte Personen" in text_von(seite))
status, seite, _ = gast.post(f"{pfad}/uebernehmen", {"appointment": termin_a, "duty": technik}, anfragetoken=token)
pruefe("vergebener Dienst lässt sich nicht überschreiben", eintraege(termin_a).get("Technik") == ["anna"] and "inzwischen jemand anderes" in text_von(seite))
status, seite, _ = gast.post(f"{pfad}/abgeben", {"appointment": termin_a, "duty": technik}, anfragetoken=token)
pruefe("fremden Dienst abgeben geht nicht", eintraege(termin_a).get("Technik") == ["anna"])
status, seite, _ = gast.post(f"{pfad}/abgeben", {"appointment": termin_b, "duty": lektor}, anfragetoken=token)
pruefe("eigenen Dienst abgeben", "Lektor" not in eintraege(termin_b) and "Der Dienst ist wieder offen." in text_von(seite))
status, seite, _ = anna.get(f"{APP}/termin/{termin_a}")
pruefe("mit Konto sieht man den Namen im Plan", "Testperson Erika" in seite and "ohne Konto" in seite)
buero.post(f"{APP}/verwalten/personen/{person}", [("name", "Testperson Erika"), ("allowed[]", liturgie)])
status, seite, _ = gast.get(pfad)
pruefe("mit Haken in der Liste darf sie auch Liturgie/Predigt", "Liturgie/Predigt übernehmen" in text_von(seite))
status, _, _ = Sitzung().get(f"{APP}/p/{'x' * 40}")
pruefe("unbekannter Link: Seite nicht gefunden", status == 404, str(status))
if netz:
    versuche = occ("security:bruteforce:attempts", netz, "mitmachen-link", "--output=json").stdout
    pruefe("Fehlversuch wird gezählt (Schutz gegen Durchprobieren)", json.loads(versuche or "{}").get("attempts", 0) >= 1, versuche)
buero.post(f"{APP}/verwalten/personen/{person}/link", {})
status, _, _ = Sitzung().get(pfad)
neu = sql(f"select token from oc_mitmachen_persons where id = {person}")
pruefe("neuer Link: Der alte gilt nicht mehr, der neue schon", status == 404 and Sitzung().get(f"{APP}/p/{neu}")[0] == 200, str(status))

# ------------------------------------------------------------ Konto und Löschen
print("Konten")
buero.post(f"{APP}/verwalten/personen/{person}/konto", {"account": "doris"})
pruefe("„Hat jetzt ein Konto“: Dienste gehen auf das Konto über",
       eintraege(termin_a).get("Lektor") == ["doris"] and sql(f"select count(*) from oc_mitmachen_persons where id = {person}") == "0", str(eintraege(termin_a)))
pruefe("der persönliche Link gilt danach nicht mehr", Sitzung().get(f"{APP}/p/{neu}")[0] == 404)
occ("user:add", "--password-from-env", "--display-name=Testkonto", "testkonto", umgebung={"NC_PASS": PW, "OC_PASS": PW})
buero.post(f"{APP}/verwalten/termin/{termin_b}/eintragen", {"duty": technik, "who": "u:testkonto"})
pruefe("neues Konto lässt sich eintragen", eintraege(termin_b).get("Technik") == ["testkonto"], str(eintraege(termin_b)))
occ("user:delete", "testkonto")
pruefe("wird das Konto gelöscht, verschwindet sein Eintrag und der Dienst ist offen", "Technik" not in eintraege(termin_b), str(eintraege(termin_b)))

print("Eigene Wörter für den Dienstplan")
admin = Sitzung("admin", ENV["NC_ADMIN_PASSWORD"])
einzahl_vorher, mehrzahl_vorher = app_wert("roster_term_one"), app_wert("roster_term_many")
farbe_vorher = app_wert("roster_colours") not in (None, "", "0", "false")
planer_vorher = app_wert("planner_group")


def dienstplan_einstellen(einzahl, mehrzahl, farbe):
    """wie die Administration unter Verwaltung → Mitmachen; occ wirkt im Webserver erst verzögert"""
    felder = {"plannerGroup": planer_vorher or "", "roster": "1", "termOne": einzahl or "", "termMany": mehrzahl or ""}
    if farbe:
        felder["colours"] = "1"
    return admin.post(f"{APP}/settings/dienstplan", felder)


try:
    dienstplan_einstellen("", "", False)
    status, seite, _ = buero.get(f"{APP}/dienstplan")
    pruefe("ohne Einstellung: „Termin“, ohne Farbmarkierung",
           status == 200 and "Termin anlegen" in seite and "Gottesdienst anlegen" not in seite and "mm-farbe" not in seite, str(status))
    status, seite, _ = buero.get(f"{APP}/verwalten/termin/{termin_b}")
    pruefe("Formular: „Termin bearbeiten“, Feld „Titel“, keine Farbe",
           status == 200 and "Termin bearbeiten" in seite and ">Titel</label>" in seite and 'id="termin-farbe"' not in seite, str(status))
    status, seite, _ = buero.get(f"{APP}/termin/{termin_b}")
    pruefe("Seite des Termins ohne Farbpunkt", status == 200 and "mm-farbe" not in seite, str(status))
    dienstplan_einstellen(" Probe ", "Proben", True)
    status, seite, _ = buero.get(f"{APP}/dienstplan")
    pruefe("eigene Wörter: „Probe anlegen“, mit Farbmarkierung", status == 200 and "Probe anlegen" in seite and "mm-farbe" in seite, str(status))
    pruefe("… ohne Leerraum gespeichert", (app_wert("roster_term_one"), app_wert("roster_term_many")) == ("Probe", "Proben"))
    status, seite, _ = admin.get("/settings/admin/mitmachen")
    pruefe("die Verwaltungsseite zeigt die Wörter und wie es im Dienstplan heißt",
           'value="Probe"' in seite and 'value="Proben"' in seite and "„Probe anlegen“ und „Es sind noch keine Proben eingetragen.“" in text_von(seite), str(status))
    admin.post(f"{APP}/settings/dienstplan", {"plannerGroup": planer_vorher or ""})
    pruefe("ohne das Feld „roster“ bleiben Wörter und Farbe", app_wert("roster_term_one") == "Probe" and app_wert("roster_colours") is not None)
    status, _, _ = anna.post(f"{APP}/settings/dienstplan", {"plannerGroup": "", "roster": "1", "termOne": "Fremd", "termMany": "Fremde"})
    pruefe("ohne Administratorrechte bleiben die Wörter", app_wert("roster_term_one") == "Probe", str(status))
finally:
    dienstplan_einstellen(einzahl_vorher, mehrzahl_vorher, farbe_vorher)
pruefe("zurückgestellt", (app_wert("roster_term_one"), app_wert("roster_term_many"), app_wert("planner_group"),
                          app_wert("roster_colours") not in (None, "", "0", "false")) == (einzahl_vorher, mehrzahl_vorher, planer_vorher, farbe_vorher))

print("Einstellungen unter Verwaltung → Mitmachen")
name_vorher, gruss_vorher = app_wert("org_name"), app_wert("mail_signature")
try:
    status, _, _ = anna.post(f"{APP}/settings/allgemein", {"orgName": "Fremd", "signature": ""})
    pruefe("ohne Administratorrechte wird nichts gespeichert", app_wert("org_name") == name_vorher, str(status))
    status, _, _ = admin.post(f"{APP}/settings/allgemein", {"orgName": "  TSV   Musterstadt ", "signature": "Ihr Vorstand"})
    pruefe("die Administration speichert Name und Gruß",
           app_wert("org_name") == "TSV Musterstadt" and app_wert("mail_signature") == "Ihr Vorstand", f"{status} {app_wert('org_name')}")
    status, seite, _ = admin.get("/settings/admin/mitmachen")
    pruefe("… die Verwaltungsseite zeigt beides", 'value="TSV Musterstadt"' in seite and 'value="Ihr Vorstand"' in seite, str(status))
    admin.post(f"{APP}/settings/allgemein", {"orgName": "", "signature": ""})
    pruefe("leer heißt: Voreinstellung", app_wert("org_name") is None and app_wert("mail_signature") is None)
finally:
    admin.post(f"{APP}/settings/allgemein", {"orgName": name_vorher or "", "signature": gruss_vorher or ""})
pruefe("alle Einstellungen zurückgestellt", (app_wert("org_name"), app_wert("mail_signature")) == (name_vorher, gruss_vorher))

print("Datenhaltung")
spalten = sql("select group_concat(column_name order by column_name separator ',') from information_schema.columns where table_schema = database() and table_name = 'oc_mitmachen_persons'")
pruefe("Personen ohne Konto: gespeichert wird nur der Name (keine Adresse, kein Telefon, keine E-Mail)", spalten == "allowed,created_at,id,name,token", spalten)
buero.post(f"{APP}/verwalten/termin/{termin_a}/loeschen", {})
pruefe("Gottesdienst löschen entfernt auch seine Einträge",
       sql(f"select count(*) from oc_mitmachen_appointments where id = {termin_a}") == "0" and sql(f"select count(*) from oc_mitmachen_assign where appointment_id = {termin_a}") == "0")

aufraeumen(buero)
pruefe("aufgeräumt: keine Testdaten mehr im Plan",
       testtermine() == [] and sql("select count(*) from oc_mitmachen_persons where name like 'Testperson %'") == "0")

print(f"\n{anzahl} Prüfungen, {fehler} Fehler")
sys.exit(1 if fehler else 0)
