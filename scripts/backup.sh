#!/bin/bash
# Backup von Datenbank + Uploads/Config (Uffni.App und jede Gemeinde-Instanz unter ~/gemeinden); behält die letzten 14 Sicherungen lokal, kopiert jede auf die Synology (scripts/nas-copy.sh).
set -euo pipefail
cd "$(dirname "$0")/.."
mkdir -p backups

# Dateien vom Server (nicht in /data) als server-dateien.tar.gz an eine Sicherung anhängen: Code samt Git, compose.yml,
# .env, secrets/, Stadtwissen, Crontab. Ohne Daten, die schon gesichert sind, und ohne neu ladbare Modelle.
#   server_anhaengen <sicherung.tar> <ordner>
server_anhaengen() {
  local ziel=$1 dir=$2 tmp rc=0
  tmp=$(mktemp -d -p "$(dirname "$ziel")" .server.XXXXXX)
  crontab -l > "$tmp/crontab.txt" 2>/dev/null || true
  cp /etc/cron.d/humhub-backup "$tmp/cron.d-humhub-backup" 2>/dev/null || true
  # Pfade mit ./ am Anfang, --anchored: nur diese Ordner auf oberster Ebene, nicht gleichnamige in Modulen
  tar czf "$tmp/server-dateien.tar.gz" --warning=no-file-changed --anchored \
    --exclude=./humhub-data --exclude=./mysql-data --exclude=./backups --exclude=./sicherung \
    --exclude=./embeddings/cache --exclude=./vorleser/stimmen --exclude=./vorleser/whisper \
    --exclude=./audioguide/werkzeug/stimmen --exclude='./abfall/offline-*' \
    -C "$tmp" crontab.txt $([ -f "$tmp/cron.d-humhub-backup" ] && echo cron.d-humhub-backup) -C "$dir" . || rc=$?
  # 1 = eine Datei hat sich beim Lesen geändert (laufender Betrieb), Archiv ist trotzdem brauchbar
  if [ "$rc" -le 1 ]; then rc=0; tar rf "$ziel" -C "$tmp" server-dateien.tar.gz || rc=$?; fi
  rm -rf "$tmp"
  return "$rc"
}

# Fehler werden gezählt und gemeldet, brechen aber die übrigen Schritte nicht ab. In Funktionen, die mit „||“ aufgerufen
# werden, gilt „set -e“ nicht – deshalb dort jeder Schritt ausdrücklich mit „|| return 1“.
FEHLER=0
fehlgeschlagen() { FEHLER=$((FEHLER + 1)); echo "$(date '+%F %T') $* FEHLGESCHLAGEN" >&2; }

exec 9>backups/.lock
flock -n 9 || { echo "$(date '+%F %T') Backup läuft schon, übersprungen" >&2; exit 0; }

# Neueste Sicherung in einem Ordner, aber nur, wenn sie aus DIESEM Lauf stammt (jünger als die Startmarke) – sonst würde
# nach einem gescheiterten Dump alles Weitere an die Sicherung von gestern gehängt und „ok“ gemeldet
frische_sicherung() {
  find "$1" -maxdepth 1 -name 'humhub_backup_*.tar' -newer "$START" -printf '%T@ %p\n' | sort -rn | head -1 | cut -d' ' -f2-
}

# Archiv lesbar und Datenbank-Dump darin vollständig?
pruefen() {
  # Listen erst ganz lesen: Beendet grep die Pipe vorzeitig, meldet „pipefail“ sonst bei großen Archiven einen Fehler
  local ziel=$1 liste dump ende
  liste=$(tar tf "$ziel") || return 1
  dump=$(grep -E '^humhub_db_.*\.sql\.gz$' <<< "$liste") || return 1
  grep -E '^humhub_storage_backup_.*\.tar\.gz$' <<< "$liste" >/dev/null || return 1
  ende=$(tar xOf "$ziel" "$dump" | gzip -dc | tail -c 200) || return 1
  [[ $ende == *'Dump completed'* ]] || return 1
}

# Zusatzdaten außerhalb des Standard-Backups des Images anhängen und Rechte setzen (die Sicherung enthält alle Nutzerdaten:
# nur für smartcity lesbar, der Container schreibt sie als root)
ANHAENGEN='set -e; f="/backup/$1"; shift
  for d in "$@"; do if [ -d "/data/$d" ]; then tar rf "$f" -C / "data/$d"; fi; done
  chown 1000:1000 /backup/humhub_backup_*.tar; chmod 600 /backup/humhub_backup_*.tar'

START=$(mktemp -p backups .start.XXXXXX)
trap 'rm -f "$START"' EXIT

uffenheim_sichern() {
  local neu
  docker compose run --rm backup || return 1
  neu=$(frische_sicherung backups); [ -n "$neu" ] || return 1
  # Belege der Vereinsverwaltung, Ratskurzfassungen samt Audio, WhatsApp-Dateien, Bilder der Neuigkeiten
  # (das große Mitteilungsblatt-Archiv sichert scripts/nas-archiv.sh)
  docker compose run --rm --no-deps --entrypoint sh backup -c "$ANHAENGEN" _ "$(basename "$neu")" vereinsverwaltung stadtrat whatsapp neuigkeiten || return 1
  server_anhaengen "$neu" "$PWD" || fehlgeschlagen "Server-Dateien (Code, Zugangsdaten)"
  pruefen "$neu" || return 1
  # Alte erst löschen, wenn die neue geprüft ist
  ls -1t backups/humhub_backup_*.tar 2>/dev/null | tail -n +15 | xargs -r rm -f
  echo "$(date '+%F %T') Backup ok: $(basename "$neu") ($(du -h "$neu" | cut -f1))"
}
if uffenheim_sichern; then
  # Kopie auf die Synology; schlägt sie fehl, bleibt die lokale Sicherung trotzdem gültig
  scripts/nas-copy.sh || fehlgeschlagen "NAS-Kopie"
else
  fehlgeschlagen "Backup"
fi
scripts/nas-archiv.sh || fehlgeschlagen "Archiv Mitteilungsblatt"

# Weitere Gemeinde-Instanzen (~/gemeinden/<slug>/compose.yml, Mandantenfähigkeit): gleiches Backup-Skript aus dem
# Image im Container der Instanz (eigene Datenbank + /data), Ablage ~/gemeinden/<slug>/backups (14 Stück),
# NAS-Kopie verschlüsselt nach humhub-<slug>. Fehler einer Instanz brechen die übrigen nicht ab.
instanz_sichern() {
  local dir=$1 slug neu
  slug=$(basename "$dir")
  mkdir -p "$dir/backups" && chmod 700 "$dir/backups" || return 1
  # --entrypoint: humhub-backup.sh verlangt PID 1; run veröffentlicht ohne --service-ports keine Ports
  ( cd "$dir" && docker compose run --rm --no-deps -T -u root -v "$dir/backups:/backup" \
      -e HUMHUB_DOCKER__BACKUP_MERGE_ARCHIVES=true --entrypoint /app/bin/humhub-backup.sh humhub >/dev/null ) || return 1
  neu=$(frische_sicherung "$dir/backups"); [ -n "$neu" ] || return 1
  ( cd "$dir" && docker compose run --rm --no-deps -T -u root -v "$dir/backups:/backup" --entrypoint sh humhub \
      -c "$ANHAENGEN" _ "$(basename "$neu")" stadtrat vereinsverwaltung whatsapp neuigkeiten ) || return 1
  server_anhaengen "$neu" "$dir" || fehlgeschlagen "Server-Dateien $slug"
  pruefen "$neu" || return 1
  ls -1t "$dir"/backups/humhub_backup_*.tar 2>/dev/null | tail -n +15 | xargs -r rm -f
  echo "$(date '+%F %T') Backup $slug ok: $(basename "$neu") ($(du -h "$neu" | cut -f1))"
  BACKUP_DIR="$dir/backups" NAS_DIR="humhub-$slug" scripts/nas-copy.sh || fehlgeschlagen "NAS-Kopie $slug"
}
for dir in "${GEMEINDEN_DIR:-$HOME/gemeinden}"/*/; do
  dir=${dir%/}
  [ -f "$dir/compose.yml" ] && [ -f "$dir/.env" ] || continue
  instanz_sichern "$dir" || fehlgeschlagen "Backup $(basename "$dir")"
done

# Aufräumen zuletzt: ein Fehler hier darf keine Sicherung verhindern
scripts/prune-logs.sh || fehlgeschlagen "Protokolle kürzen"

# Ergebnis für den Wachhund (meldet Fehler und veraltete Sicherungen per Mail)
echo "$(date +%s) $FEHLER" > backups/.ergebnis
[ "$FEHLER" = 0 ] || { echo "$(date '+%F %T') Sicherung mit $FEHLER Fehler(n) beendet" >&2; exit 1; }
