#!/bin/bash
# Führt scripts/SetupController.php im HumHub-Container aus, z. B.:
#   scripts/run-setup.sh spaces
set -euo pipefail
cd "$(dirname "$0")/.."
# Andere Gemeinde-Instanz (instanzen/ANLEITUNG.md): INSTANZ=~/gemeinden/<slug> scripts/run-setup.sh <befehl> –
# alle docker-compose-Aufrufe gehen dann an deren Container (Code, legal/ und design/ kommen weiter von hier)
if [ -n "${INSTANZ:-}" ]; then
  export COMPOSE_FILE="$INSTANZ/compose.yml"
fi
# Abhängigkeiten des KI-Assistenten (Claude-SDK) nach modules/ki-assistent/vendor (nicht im Git)
if [ "${1:-}" = ki-composer ]; then
  exec docker run --rm -u "$(id -u):$(id -g)" -v "$PWD/modules/ki-assistent:/app" -e COMPOSER_HOME=/tmp composer:2 \
    composer install --no-interaction --no-dev --optimize-autoloader
fi
# MP3-Kodierer für „Stadtrat kurz erklärt“ (lameenc = LAME, LGPL) nach modules/stadtrat/vendor-py (nicht im Git);
# das python3 im HumHub-Container (3.13) lädt es von dort, das offizielle Image bleibt unverändert
if [ "${1:-}" = stadtrat-mp3 ]; then
  exec docker run --rm -u "$(id -u):$(id -g)" -v "$PWD/modules/stadtrat:/m" -e HOME=/tmp python:3.13-slim \
    pip install --no-cache-dir --disable-pip-version-check --target /m/vendor-py lameenc
fi
# Abhängigkeiten des Gewerbeverzeichnisses (QR-Codes der Gutscheine, bacon/bacon-qr-code) nach modules/gewerbe/vendor (nicht im Git)
if [ "${1:-}" = gewerbe-composer ]; then
  exec docker run --rm -u "$(id -u):$(id -g)" -v "$PWD/modules/gewerbe:/app" -e COMPOSER_HOME=/tmp composer:2 \
    composer install --no-interaction --no-dev --optimize-autoloader
fi
# PDF-Reader des Mitteilungsblatts (pdf.js, Legacy-Build für ältere Handys) nach modules/mitteilungsblatt/pdfjs (nicht im Git)
if [ "${1:-}" = pdfjs ]; then
  V=6.4.299
  T=$(mktemp -d)
  curl -fsSL -o "$T/p.zip" "https://github.com/mozilla/pdf.js/releases/download/v$V/pdfjs-$V-legacy-dist.zip"
  unzip -q "$T/p.zip" -d "$T/x"
  rm -f "$T"/x/web/*.pdf "$T"/x/web/debugger.* "$T"/x/web/*.map "$T"/x/build/*.map
  rm -rf modules/mitteilungsblatt/pdfjs
  mv "$T/x" modules/mitteilungsblatt/pdfjs
  rm -rf "$T"
  echo "pdf.js $V in modules/mitteilungsblatt/pdfjs"
  exit 0
fi
# App-/Browser-Icon (design/icon: rund mit transparenten Ecken für Browser/Android, eckig für Apple) nach uploads/icon.
# HumHub (ab 1.19) legt jede Größe als icon_<xxh32 der Optionen>.png neben icon.png ab und rechnet sie nur aus, wenn die
# Datei fehlt – unsere fertigen PNGs kommen deshalb unter genau diesen Namen dorthin (152/167/180 eckig, Rest rund)
# Eigenes Icon einer Gemeinde-Instanz: modules/designwahl/gemeinden/<GEMEINDE>/icon/ (gleiche Dateien wie design/icon)
if [ "${1:-}" = icon ]; then
  G=$(docker compose exec -T humhub printenv GEMEINDE 2>/dev/null | tr -d '\r' || true); G=${G:-uffenheim}
  I=design/icon; [ -f "modules/designwahl/gemeinden/$G/icon/icon.png" ] && I="modules/designwahl/gemeinden/$G/icon"
  echo "Icon aus $I"
  docker compose exec -T -u www-data humhub sh -c 'rm -rf /data/uploads/icon; mkdir -p /data/uploads/icon'
  docker compose cp "$I/icon.png" humhub:/data/uploads/icon/icon.png >/dev/null
  for n in 32 96 152 167 180 192; do
    name=$(docker compose exec -T humhub php -r "echo 'icon_' . hash('xxh32', json_encode(['square' => $n])) . '.png';")
    docker compose cp "$I/${n}x${n}.png" "humhub:/data/uploads/icon/$name" >/dev/null
  done
  docker compose exec -T humhub chown -R www-data:www-data /data/uploads/icon
  docker compose exec -T -u www-data humhub /app/yii cache/flush-all >/dev/null
  echo "Icon gesetzt: $(docker compose exec -T humhub ls /data/uploads/icon | tr '\n' ' ')"
  exit 0
fi
# Eigene Übersetzungen (design/messages/<sprache>/<Kategorie>.php) nach config/messages – HumHub mischt sie über
# seine eigenen bzw. die der Module, z. B. fehlende Übersetzungen in Mails von Modulen
if [ "${1:-}" = uebersetzungen ]; then
  docker compose exec -T -u www-data humhub mkdir -p /data/config/messages
  docker compose cp design/messages/. humhub:/data/config/messages/ >/dev/null
  docker compose exec -T humhub sh -c 'chown -R www-data:www-data /data/config/messages'
  docker compose exec -T -u www-data humhub /app/yii cache/flush-all >/dev/null
  echo "Übersetzungen: $(cd design/messages && find . -name '*.php' | sed 's|^\./||' | tr '\n' ' ')"
  exit 0
fi
# Störungsmeldung an den Admin: ohne Sperre und ohne Dateien zu kopieren – sie muss auch gehen, während ein anderer Lauf
# (Import, Übersetzung) die Sperre hält; die Aufrufer brechen nach 1–3 Minuten ab
if [ "${1:-}" = admin-hinweis ]; then
  T=/tmp/hinweis-$$
  trap 'docker compose exec -T humhub rm -rf "$T"' EXIT
  docker compose exec -T -u www-data humhub sh -c "umask 077; mkdir $T && cat > $T/SetupController.php" < scripts/SetupController.php
  echo "<?php spl_autoload_register(static function (\$k) { if (\$k === 'SetupController') { require_once '$T/SetupController.php'; } });" \
    | docker compose exec -T -u www-data humhub sh -c "cat > $T/laden.php"
  docker compose exec -T -u www-data -e HUMHUB_CLI_CONFIG__CONTROLLER_MAP__SETUP=SetupController humhub \
    php -d auto_prepend_file="$T/laden.php" /app/bin/yii setup/admin-hinweis "${@:2}"
  exit
fi
# Rechtstexte: melden, wenn die Übersetzungen nicht mehr zum deutschen Text passen (bricht nicht ab)
if [ "${1:-}" = legal ]; then python3 scripts/rechtstexte-pruefen.py || true; fi
# Nur ein Lauf gleichzeitig (Cron + manuell): alle Läufe teilen sich /tmp/SetupController.php, /tmp/legal und /tmp/design
exec 9>/tmp/humhub-run-setup${INSTANZ:+-$(basename "$INSTANZ")}.lock
flock -w 300 9
C=$(docker compose ps -q humhub)
docker cp scripts/SetupController.php "$C":/tmp/SetupController.php
docker compose exec -T humhub rm -rf /tmp/legal
docker cp legal "$C":/tmp/legal
docker compose exec -T humhub rm -rf /tmp/design
docker cp design "$C":/tmp/design
# GEMEINDE fehlt in der Uffni.App: ohne „|| true“ bricht pipefail still ab (alle Uffenheimer Läufe 20.12. 11:15–12:45)
# Gemeinde-Profil: Wappen (wappen.svg/.png) nach /tmp/design/
G=$(docker compose exec -T humhub printenv GEMEINDE 2>/dev/null | tr -d '\r' || true); G=${G:-uffenheim}
for f in wappen.svg wappen.png; do
  if [ -f "modules/designwahl/gemeinden/$G/$f" ]; then docker cp "modules/designwahl/gemeinden/$G/$f" "$C":/tmp/design/$f; fi
done
# SetupController ohne Eingriff in /data/config/console.php laden: Registrierung per Umgebungsvariable (HUMHUB_CLI_CONFIG__…),
# Klasse per auto_prepend_file. Früher wurde console.php für die Dauer des Laufs ausgetauscht – brach der Lauf hart ab oder
# startete der Container dabei neu, fehlte /tmp/SetupController.php und jeder Konsolenbefehl (Cron, Queue) wäre gescheitert.
docker compose exec -T humhub sh -c 'cat > /tmp/setup-laden.php' <<'PHP'
<?php
spl_autoload_register(static function ($k) {
    if ($k === 'SetupController') {
        require_once '/tmp/SetupController.php';
    }
});
PHP
# /app/runtime zurück an www-data: Cache-Dateien, die ein Befehl als root angelegt hat,
# kann HumHub nicht überschreiben und liest dann veraltete Werte (am 17.10.2026: 2FA-Code galt sofort als abgelaufen)
trap 'docker compose exec -T humhub chown -R www-data:www-data /app/runtime' EXIT
docker compose exec -T -u www-data -e HUMHUB_CLI_CONFIG__CONTROLLER_MAP__SETUP=SetupController ${KI_TEST_ENV:+-e "$KI_TEST_ENV"} humhub \
  php -d auto_prepend_file=/tmp/setup-laden.php /app/bin/yii "setup/$1" "${@:2}"
