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

docker compose run --rm backup
# Daten ausserhalb des Standard-Backups des Images anhängen: Belege der Vereinsverwaltung, Ratskurzfassungen samt Audio,
# WhatsApp-Dateien, Bilder der Neuigkeiten (das große Mitteilungsblatt-Archiv sichert scripts/nas-archiv.sh)
docker compose run --rm --no-deps --entrypoint sh backup -c 'f=$(ls -1t /backup/humhub_backup_*.tar | head -1); for d in vereinsverwaltung stadtrat whatsapp neuigkeiten; do if [ -d /data/$d ]; then tar rf "$f" -C / data/$d; fi; done'
# Sicherungen enthalten alle Nutzerdaten: nur für smartcity lesbar (der Container schreibt sie als root)
docker compose run --rm --no-deps --entrypoint sh backup -c 'chown 1000:1000 /backup/humhub_backup_*.tar && chmod 600 /backup/humhub_backup_*.tar'
server_anhaengen "$(ls -1t backups/humhub_backup_*.tar | head -1)" "$PWD" || echo "$(date '+%F %T') Server-Dateien (Code, Zugangsdaten) FEHLGESCHLAGEN" >&2
ls -1t backups/humhub_backup_*.tar 2>/dev/null | tail -n +15 | xargs -r rm -f
scripts/prune-logs.sh
echo "$(date '+%F %T') Backup ok"
# Kopie auf die Synology; schlägt sie fehl, bleibt die lokale Sicherung trotzdem gültig
scripts/nas-copy.sh || echo "$(date '+%F %T') NAS-Kopie FEHLGESCHLAGEN" >&2
scripts/nas-archiv.sh || echo "$(date '+%F %T') Archiv Mitteilungsblatt FEHLGESCHLAGEN" >&2

# Weitere Gemeinde-Instanzen (~/gemeinden/<slug>/compose.yml, Mandantenfähigkeit): gleiches Backup-Skript aus dem
# Image im Container der Instanz (eigene Datenbank + /data), Ablage ~/gemeinden/<slug>/backups (14 Stück),
# NAS-Kopie verschlüsselt nach humhub-<slug>. Fehler einer Instanz brechen die übrigen nicht ab.
instanz_sichern() {
  local dir=$1 slug
  slug=$(basename "$dir")
  mkdir -p "$dir/backups"
  chmod 700 "$dir/backups"
  ( cd "$dir"
    # --entrypoint: humhub-backup.sh verlangt PID 1; run veröffentlicht ohne --service-ports keine Ports
    docker compose run --rm --no-deps -T -u root -v "$dir/backups:/backup" \
      -e HUMHUB_DOCKER__BACKUP_MERGE_ARCHIVES=true --entrypoint /app/bin/humhub-backup.sh humhub >/dev/null
    # Zusatzdaten ausserhalb des Standard-Backups (Ratskurzfassungen samt Audio, Vereinsverwaltung) anhängen, dann Rechte
    docker compose run --rm --no-deps -T -u root -v "$dir/backups:/backup" --entrypoint sh humhub -c '
      f=$(ls -1t /backup/humhub_backup_*.tar | head -1)
      for d in stadtrat vereinsverwaltung whatsapp neuigkeiten; do if [ -d /data/$d ]; then tar rf "$f" -C / data/$d; fi; done
      chown 1000:1000 /backup/humhub_backup_*.tar && chmod 600 /backup/humhub_backup_*.tar' )
  server_anhaengen "$(ls -1t "$dir"/backups/humhub_backup_*.tar | head -1)" "$dir" || echo "$(date '+%F %T') Server-Dateien $slug FEHLGESCHLAGEN" >&2
  ls -1t "$dir"/backups/humhub_backup_*.tar 2>/dev/null | tail -n +15 | xargs -r rm -f
  echo "$(date '+%F %T') Backup $slug ok: $(basename "$(ls -1t "$dir"/backups/humhub_backup_*.tar | head -1)")"
  BACKUP_DIR="$dir/backups" NAS_DIR="humhub-$slug" scripts/nas-copy.sh
}
for dir in "${GEMEINDEN_DIR:-$HOME/gemeinden}"/*/; do
  dir=${dir%/}
  [ -f "$dir/compose.yml" ] && [ -f "$dir/.env" ] || continue
  instanz_sichern "$dir" || echo "$(date '+%F %T') Backup/NAS-Kopie $(basename "$dir") FEHLGESCHLAGEN" >&2
done
