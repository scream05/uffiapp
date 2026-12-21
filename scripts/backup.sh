#!/bin/bash
# Backup von Datenbank + Uploads/Config (Uffni.App und jede Gemeinde-Instanz unter ~/gemeinden); behält die letzten 14 Sicherungen lokal, kopiert jede auf die Synology (scripts/nas-copy.sh).
set -euo pipefail
cd "$(dirname "$0")/.."
mkdir -p backups
docker compose run --rm backup
# Belege der Vereinsverwaltung (/data/vereinsverwaltung, nicht im Standard-Backup des Images) an die neue Sicherung anhängen
docker compose run --rm --no-deps --entrypoint sh backup -c 'f=$(ls -1t /backup/humhub_backup_*.tar | head -1); [ -d /data/vereinsverwaltung ] && tar rf "$f" -C / data/vereinsverwaltung || true'
# Sicherungen enthalten alle Nutzerdaten: nur für smartcity lesbar (der Container schreibt sie als root)
docker compose run --rm --no-deps --entrypoint sh backup -c 'chown 1000:1000 /backup/humhub_backup_*.tar && chmod 600 /backup/humhub_backup_*.tar'
ls -1t backups/humhub_backup_*.tar 2>/dev/null | tail -n +15 | xargs -r rm -f
scripts/prune-logs.sh
echo "$(date '+%F %T') Backup ok"
# Kopie auf die Synology; schlägt sie fehl, bleibt die lokale Sicherung trotzdem gültig
scripts/nas-copy.sh || echo "$(date '+%F %T') NAS-Kopie FEHLGESCHLAGEN" >&2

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
      for d in stadtrat vereinsverwaltung; do [ -d /data/$d ] && tar rf "$f" -C / data/$d; done
      chown 1000:1000 /backup/humhub_backup_*.tar && chmod 600 /backup/humhub_backup_*.tar' )
  ls -1t "$dir"/backups/humhub_backup_*.tar 2>/dev/null | tail -n +15 | xargs -r rm -f
  echo "$(date '+%F %T') Backup $slug ok: $(basename "$(ls -1t "$dir"/backups/humhub_backup_*.tar | head -1)")"
  BACKUP_DIR="$dir/backups" NAS_DIR="humhub-$slug" scripts/nas-copy.sh
}
for dir in "${GEMEINDEN_DIR:-$HOME/gemeinden}"/*/; do
  dir=${dir%/}
  [ -f "$dir/compose.yml" ] && [ -f "$dir/.env" ] || continue
  instanz_sichern "$dir" || echo "$(date '+%F %T') Backup/NAS-Kopie $(basename "$dir") FEHLGESCHLAGEN" >&2
done
