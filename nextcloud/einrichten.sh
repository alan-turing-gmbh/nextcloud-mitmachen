#!/usr/bin/env bash
# Richtet die lokale Entwicklungs-Nextcloud ein und startet sie.
# Kann beliebig oft laufen: Vorhandenes bleibt, Fehlendes wird ergänzt.
set -euo pipefail
cd "$(dirname "$0")"

zufall() { tr -dc 'A-Za-z0-9' </dev/urandom | head -c "$1"; }

if [ ! -f .env ]; then
  umask 077
  cat >.env <<EOF
# Lokale Entwicklungs-Nextcloud – nicht ins Repository
NC_HOST=localhost
NC_BIND=127.0.0.1
NC_DB_PASSWORD=$(zufall 32)
NC_ADMIN_PASSWORD=$(zufall 20)
# Gemeinsames Passwort aller Beispiel-Benutzer
NC_DEMO_PASSWORD=$(zufall 16)
EOF
  echo "Passwörter erzeugt: $(pwd)/.env"
fi
set -a
. ./.env
set +a

# Die öffentlichen Seiten (React) liegen gebaut in mitmachen/oeffentlich/
if [ ! -f mitmachen/oeffentlich/mitmachen.js ]; then
  (cd ../frontend && { [ -d node_modules ] || npm ci; } && npm run build:nextcloud)
fi

docker compose up -d

occ() { docker compose exec -T -u www-data app php occ "$@"; }

# Zeilen einer Tabelle zählen (MariaDB; das Passwort liest der Datenbank-Container selbst)
zaehle() {
  echo "select count(*) from $1" |
    docker compose exec -T db sh -c 'MYSQL_PWD="$MARIADB_PASSWORD" exec mariadb -u nextcloud -N -B nextcloud'
}

echo -n "Warte auf die Installation"
until occ status --output=json 2>/dev/null | grep -q '"installed":true'; do
  echo -n .
  sleep 3
done
echo

# Grundeinstellungen: Deutsch (Sie), deutsche Telefonnummern, Hintergrundaufgaben per Cron
occ config:system:set default_language --value=de_DE
occ config:system:set default_locale --value=de_DE
occ config:system:set default_phone_region --value=DE
occ config:system:set maintenance_window_start --type=integer --value=1
occ background:cron
# E-Mails landen in Mailpit: http://$NC_HOST:4425
occ config:system:set mail_smtpmode --value=smtp
occ config:system:set mail_smtphost --value=mail
occ config:system:set mail_smtpport --type=integer --value=1025
occ config:system:set mail_smtpauth --type=boolean --value=false
occ config:system:set mail_from_address --value=mitmachen
occ config:system:set mail_domain --value=example.org
# Keine Willkommens-Mails an die erfundenen Adressen, kein Abgleich der
# Passwörter mit einem externen Dienst, kein Einführungsfenster
occ config:app:set core newUser.sendEmail --value=no
occ config:app:set password_policy enforceHaveIBeenPwned --value=0
occ app:disable firstrunwizard >/dev/null || true

# Gruppen
gruppe() { occ group:info "$1" >/dev/null 2>&1 || occ group:add --display-name="$2" "$1"; }
gruppe mitmach-team "Mitmach-Team"
gruppe hauptamtliche "Hauptamtliche"
gruppe ehrenamtliche "Ehrenamtliche"
# Kreise, die bestimmte Dienste übernehmen dürfen
gruppe verkuendigung "Verkündigungsdienst"
gruppe kirchenmusik "Kirchenmusik"

# Beispiel-Benutzer: dieselben erfundenen Personen wie in der User Journey
benutzer() {
  local uid=$1 name=$2 mail=$3
  shift 3
  if ! occ user:info "$uid" >/dev/null 2>&1; then
    docker compose exec -T -u www-data -e NC_PASS="$NC_DEMO_PASSWORD" app \
      php occ user:add --password-from-env --display-name="$name" --email="$mail" "$uid" >/dev/null
    echo "Benutzer angelegt: $uid ($name)"
  fi
  for g in "$@"; do occ group:adduser "$g" "$uid" 2>/dev/null || true; done
  occ user:setting "$uid" core timezone Europe/Berlin
}
benutzer bernd "Bernd Beispiel" bernd@example.org mitmach-team hauptamtliche verkuendigung
benutzer gemeindebuero "Gemeindebüro" gemeindebuero@example.org mitmach-team hauptamtliche
benutzer anna "Anna Beispiel" anna@example.org mitmach-team ehrenamtliche
benutzer jana "Jana Beispielhaft" jana@example.org ehrenamtliche
benutzer tobias "Tobias Muster" tobias@example.org ehrenamtliche kirchenmusik
benutzer doris "Doris Neumann" doris@example.org ehrenamtliche
occ user:setting admin core timezone Europe/Berlin

# Die App „Mitmachen“ einschalten
occ app:enable mitmachen
# Neue Benutzer sehen die Widgets der App zuerst
occ config:app:set dashboard layout --value="mitmachen-anfragen,mitmachen-dienste-offen,mitmachen-dienste-meine,mitmachen-termine,mitmachen-offen,recommendations,activity"

# Mitmach-App: Das Mitmach-Team sieht die Zusagen. Solange es keine Veranstaltungen gibt,
# werden die erfundenen Beispiele eingelesen, dazu die Datei aus TERMINE_DATEI in .env.
occ config:app:set mitmachen team_group --value=mitmach-team --type=string
# Name der Organisation, Gruß unter den E-Mails und die Wörter des Dienstplans (Verwaltung →
# Mitmachen): Die Beispiele sind die einer Kirchengemeinde. Was schon eingestellt ist, bleibt.
einstellung() { occ config:app:get mitmachen "$1" >/dev/null 2>&1 || occ config:app:set mitmachen "$1" --value="$2" --type="${3:-string}"; }
einstellung org_name "${ORG_NAME:-Ev. Kirchengemeinde Musterstadt}"
einstellung mail_signature "${MAIL_SIGNATURE:-Ihre Kirchengemeinde}"
einstellung roster_term_one Gottesdienst
einstellung roster_term_many Gottesdienste
einstellung roster_colours true boolean
if [ "$(zaehle oc_mitmachen_events)" = "0" ]; then
  occ mitmachen:termine:einlesen - <beispiel-termine.json
  if [ -n "${TERMINE_DATEI:-}" ]; then occ mitmachen:termine:einlesen - <"$TERMINE_DATEI"; fi
fi

# Dienstplan: Die Hauptamtlichen verwalten ihn. Solange er leer ist, wird eine Tabelle eingelesen:
# die erfundene Beispieltabelle oder die Datei, die in .env als DIENSTPLAN_DATEI steht.
occ config:app:set mitmachen planner_group --value=hauptamtliche --type=string
if [ "$(zaehle oc_mitmachen_appointments)" = "0" ]; then
  occ mitmachen:dienstplan:einlesen - \
    --gruppe "Liturgie/Predigt=verkuendigung" --gruppe "Orgel/Musik=kirchenmusik" \
    <"${DIENSTPLAN_DATEI:-beispiel-dienstplan.md}"
fi

# Kalender: Kalender-App und Raumverwaltung, drei Häuser als Räume und drei Beispielkalender
# (kalender_beispiel.py). Die beiden Apps kommen aus dem App Store; ohne Internet entfällt das.
docker compose exec -T app chown www-data:www-data /var/www/html/custom_apps
apps() { occ app:list --output=json; }
for app in calendar calendar_resource_management; do
  apps | grep -q "\"$app\"" || occ app:install "$app" || echo "Hinweis: $app ließ sich nicht installieren (kein App Store erreichbar?)"
done
if apps | grep -q '"calendar_resource_management"' && ! occ calendar-resource:resources:list | grep -q dorfkirche; then
  for haus in "Dorfkirche Musterstadt|dorfkirche|other" "Gemeindehaus Musterstadt|gemeindehaus|meeting-room" "Pfarrhaus Musterstadt|pfarrhaus|meeting-room"; do
    IFS='|' read -r name uid typ <<<"$haus"
    gebaeude=$(occ calendar-resource:building:create "$name" | tail -1)
    etage=$(occ calendar-resource:story:create "$gebaeude" "Erdgeschoss" | tail -1)
    occ calendar-resource:room:create "$etage" "$uid" "${name% Musterstadt}" "raum.$uid@example.org" "$typ" >/dev/null
    echo "Raum angelegt: ${name% Musterstadt}"
  done
fi
if apps | grep -q '"calendar"'; then
  NC_URL=http://127.0.0.1:4480 python3 -I kalender_beispiel.py || echo "Hinweis: Beispielkalender nicht angelegt"
fi

cat <<EOF

Nextcloud läuft: ${NC_URL:-http://$NC_HOST:4480}
Öffentliche Seiten: ${NC_URL:-http://$NC_HOST:4480}/apps/mitmachen/
E-Mails (Mailpit): ${MAILPIT_WEB:-http://$NC_HOST:4425}
Anmelden als admin oder als bernd, gemeindebuero, anna, jana, tobias, doris.
Die Passwörter stehen in $(pwd)/.env
EOF
