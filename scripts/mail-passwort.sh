#!/bin/bash
# Neues Mail-Passwort übernehmen, ohne Admin-Anmeldung (das Passwort läuft nie über Chat oder Kommandozeile).
#
# Uffenheim (Google-App-Passwort für app@rundumuffni.de):
#   1. Passwort als einzige Zeile in secrets/mail_app_passwort speichern (Leerzeichen egal)
#   2. scripts/mail-passwort.sh
#   Setzt es für Versand und Mail-Eingang, löscht die Datei danach und prüft den Mail-Eingang.
#
# Andere Gemeinde-Instanz (instanzen/ANLEITUNG.md), eigenes Postfach per SMTP:
#   1. Passwort als einzige Zeile in ~/gemeinden/<slug>/secrets/mail_passwort speichern (chmod 600)
#   2. INSTANZ=~/gemeinden/<slug> scripts/mail-passwort.sh
#   Setzt nur das Passwort. Server/Port/Benutzer/Absender stehen in den HumHub-Mail-Einstellungen der Instanz.
#   Kein Mail-Eingang-Test: bauhof/mail-abrufen und kurse/unzustellbar sind fest auf imap.gmail.com eingestellt
#   und laufen nur für Uffenheim (nie für eine Instanz mit anderem Postfach starten – das Passwort ginge an Google).
set -euo pipefail
cd "$(dirname "$0")/.."
if [ -n "${INSTANZ:-}" ]; then
  F="$INSTANZ/secrets/mail_passwort"
  export COMPOSE_FILE="$INSTANZ/compose.yml"
else
  F=secrets/mail_app_passwort
fi
[ -s "$F" ] || { echo "Datei $F fehlt oder ist leer"; exit 1; }
C=$(docker compose ps -q humhub)
docker cp "$F" "$C":/tmp/mailpw >/dev/null
docker compose exec -T humhub sh -c 'chown www-data:www-data /tmp/mailpw && chmod 600 /tmp/mailpw'
# setup/mail-passwort läuft als www-data und löscht /tmp/mailpw selbst; die Datei hier erst nach Erfolg löschen
if scripts/run-setup.sh mail-passwort; then
  shred -u "$F" 2>/dev/null || rm -f "$F"
else
  docker compose exec -T humhub rm -f /tmp/mailpw
  echo "Nicht übernommen – $F bleibt liegen"; exit 1
fi
if [ -z "${INSTANZ:-}" ]; then
  echo "Mail-Eingang (Probelauf):"
  docker compose exec -T -u www-data humhub /app/yii bauhof/mail-abrufen 1 2>&1 | tail -2
fi
