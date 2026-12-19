#!/usr/bin/env bash
# Backup diário do AzuraCast (configurações, banco e, por padrão, as músicas).
# Mantém 7 cópias. Copie /var/backups/azuracast para fora da VPS (S3, outro servidor).
set -euo pipefail
DEST=/var/backups/azuracast
mkdir -p "$DEST"
cd /var/azuracast
./docker.sh backup "$DEST/azuracast-$(date +%F).tar.gz"
ls -1t "$DEST"/azuracast-*.tar.gz | tail -n +8 | xargs -r rm -f
