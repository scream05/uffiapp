#!/bin/bash
# Vergrößert die Root-Partition auf die ganze virtuelle Platte.
# Aufbau vorher: sda1 (ext4, /) | sda2 (erweitert) > sda5 (Swap) – die Swap-Partition liegt hinter sda1 und blockiert das Wachsen.
# Ablauf: Swap-Partition weg, sda1 bis ans Plattenende, ext4 im laufenden Betrieb vergrößern, Swap als Datei (/swapfile).
# Vorher: virtuelle Platte im Hypervisor vergrößern, Snapshot der VM + scripts/backup.sh.
# Aufruf: sudo bash scripts/platte-vergroessern.sh   (ohne „ja“ als Argument nur Probelauf)
set -euo pipefail

DISK=/dev/sda
ROOT=/dev/sda1
SWAPPART=/dev/sda5
SWAPFILE=/swapfile
SWAPSIZE=4G

[ "$(id -u)" = 0 ] || { echo "Bitte mit sudo starten."; exit 1; }

echo "== Vorher =="
lsblk -o NAME,SIZE,TYPE,FSTYPE,MOUNTPOINT "$DISK"
df -h /

# Sicherheitsprüfungen: genau der erwartete Aufbau, sonst Abbruch
[ "$(findmnt -no SOURCE /)" = "$ROOT" ] || { echo "Abbruch: / liegt nicht auf $ROOT."; exit 1; }
[ "$(findmnt -no FSTYPE /)" = ext4 ] || { echo "Abbruch: / ist kein ext4."; exit 1; }
if [ -b "$SWAPPART" ] && [ "$(lsblk -no FSTYPE "$SWAPPART")" != swap ]; then
  echo "Abbruch: $SWAPPART ist keine Swap-Partition."; exit 1
fi
if [ -b "${DISK}3" ] || [ -b "${DISK}6" ]; then echo "Abbruch: unerwartete weitere Partitionen."; exit 1; fi

if [ "${1:-}" != ja ]; then
  echo
  echo "Probelauf – nichts geändert. Zum Ausführen: sudo bash $0 ja"
  exit 0
fi

command -v growpart >/dev/null || apt-get install -y cloud-guest-utils

# 1. Swap als Datei anlegen (vor dem Abschalten der Partition, damit immer Swap da ist)
if [ ! -f "$SWAPFILE" ]; then
  fallocate -l "$SWAPSIZE" "$SWAPFILE"
  chmod 600 "$SWAPFILE"
  mkswap "$SWAPFILE"
fi
swapon "$SWAPFILE" 2>/dev/null || true

# 2. Swap-Partition abschalten und löschen
if [ -b "$SWAPPART" ]; then
  swapoff "$SWAPPART" || true
  parted -s "$DISK" rm 5
fi
[ -b "${DISK}2" ] && parted -s "$DISK" rm 2
partx -u "$DISK" || true

# 3. fstab und Resume auf die Swap-Datei umstellen
cp -a /etc/fstab "/etc/fstab.vor-vergroesserung.$(date +%Y%m%d%H%M%S)"
sed -i -E '/^[^#].*[[:space:]]swap[[:space:]]/d' /etc/fstab
echo "$SWAPFILE none swap sw 0 0" >> /etc/fstab
echo "RESUME=none" > /etc/initramfs-tools/conf.d/resume
update-initramfs -u

# 4. Partition und Dateisystem vergrößern (im laufenden Betrieb)
growpart "$DISK" 1 || echo "(growpart: nichts zu vergrößern?)"
resize2fs "$ROOT"

echo
echo "== Nachher =="
lsblk -o NAME,SIZE,TYPE,FSTYPE,MOUNTPOINT "$DISK"
df -h /
swapon --show
echo "Fertig. Ein Neustart ist nicht nötig, schadet aber nicht als Test (fstab)."
