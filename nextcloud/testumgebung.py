"""Gemeinsame Einstellungen der Tests: welche Nextcloud, und Abfragen an ihre Datenbank (MariaDB).

Ohne Angaben gilt die Entwicklungs-Nextcloud aus docker-compose.yml (Port 4480, Mailpit 4425).
Eine andere Nextcloud wählen die Umgebungsvariablen NC_URL, MAILPIT_URL, COMPOSE_FILE und
COMPOSE_PROJECT_NAME.
"""

import os

NC = os.environ.get("NC_URL", "http://127.0.0.1:4480")
MAILPIT = os.environ.get("MAILPIT_URL", "http://127.0.0.1:4425/api/v1")
# Docker-Netz der Nextcloud; dessen Gateway ist die Adresse, mit der die Tests ankommen
NETZ = os.environ.get("COMPOSE_PROJECT_NAME", "gemeinde-nextcloud") + "_default"

# `||` verkettet Text wie in Standard-SQL; die Spalten vom Typ BOOLEAN der App kommen als t/f zurück
_SITZUNG = "SET SESSION sql_mode = CONCAT(@@sql_mode, ',PIPES_AS_CONCAT');\n"
_WAHRHEITSWERTE = ("internal", "by_team")


def _vorbereiten(abfrage):
    import re
    teile = re.split(r"(?i)(\sfrom\s)", abfrage, maxsplit=1)
    teile[0] = re.sub(r"(?<![\w(])(" + "|".join(_WAHRHEITSWERTE) + r")(?![\w)])",
                      r"(case when \1 is null then null when \1 then 't' else 'f' end)", teile[0])
    return _SITZUNG + "".join(teile) + ";\n"


def sql(compose, abfrage):
    """Führt eine Abfrage in der Datenbank der Nextcloud aus und gibt das Ergebnis als Text zurück.

    Mehrere Felder kommen mit | getrennt, mehrere Zeilen mit Zeilenumbruch, NULL als leerer Text.
    Das Passwort liest der Datenbank-Container selbst; es erscheint hier nicht.
    """
    lauf = compose("exec", "-T", "db", "sh", "-c",
                   'MYSQL_PWD="$MARIADB_PASSWORD" exec mariadb -u nextcloud -N -B nextcloud',
                   eingabe=_vorbereiten(abfrage))
    if lauf.returncode != 0:
        raise RuntimeError(lauf.stderr)
    # Nur Zeilenumbrüche abschneiden: Am Zeilenende stehen bei leeren Feldern Tabulatoren
    text = lauf.stdout.strip("\n")
    if not text:
        return ""
    return "\n".join("|".join("" if feld == "NULL" else feld for feld in zeile.split("\t"))
                     for zeile in text.split("\n"))


def wahr(text):
    """Ergebnis eines Vergleichs in SQL (1/0) oder einer BOOLEAN-Spalte (t/f)"""
    return text in ("t", "1")


def mehrteilig(felder, dateiname, inhalt, typ="text/plain"):
    """Formular mit Datei (multipart/form-data). inhalt None: ohne Datei.

    Gibt (Daten, Content-Type) zurück."""
    import secrets
    grenze = "----mitmachen" + secrets.token_hex(8)
    teile = [f'--{grenze}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode() for k, v in felder.items()]
    if inhalt is not None:
        kopf = (f'--{grenze}\r\nContent-Disposition: form-data; name="datei"; filename="{dateiname}"\r\n'
                f"Content-Type: {typ}\r\n\r\n").encode()
        teile.append(kopf + (inhalt if isinstance(inhalt, bytes) else inhalt.encode()) + b"\r\n")
    teile.append(f"--{grenze}--\r\n".encode())
    return b"".join(teile), f"multipart/form-data; boundary={grenze}"
