#!/usr/bin/env bash
# Backup diário do PostgreSQL da Daquebrada (todos os produtos, inclusive o Marceneiros) + arquivos privados.
# Instalação: ver infrastructure/backup/README.md (timer systemd às 03:40). Nenhuma senha neste arquivo: tudo vem do backend/.env.
set -euo pipefail
APP="${APP:-/var/www/onibus-da-quebrada}"
DEST="${BACKUP_DIR:-/var/backups/daquebrada}"
KEEP_DAYS="${BACKUP_KEEP_DAYS:-14}"
cd "$APP/backend"
envget() { { grep -E "^$1=" .env || true; } | tail -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }
[ "$(envget DB_CONNECTION)" = "pgsql" ] || { echo "Banco não é PostgreSQL"; exit 1; }
mkdir -p "$DEST"
chmod 700 "$DEST"
stamp="$(date +%Y%m%d-%H%M%S)"
db_file="$DEST/banco-$stamp.dump"
PGPASSWORD="$(envget DB_PASSWORD)" pg_dump --format=custom --no-owner --no-privileges \
  -h "$(envget DB_HOST)" -p "$(envget DB_PORT)" -U "$(envget DB_USERNAME)" "$(envget DB_DATABASE)" -f "$db_file.tmp"
mv "$db_file.tmp" "$db_file"
# confere se o arquivo abre (lista o conteúdo sem restaurar)
pg_restore --list "$db_file" >/dev/null
# arquivos privados (documentos, anexos de conversa, fotos de documentos) — o disco público é regenerável a partir do banco + uploads
if [ -d storage/app/private ] || [ -d storage/app ]; then
  tar --exclude='storage/app/public' -czf "$DEST/arquivos-$stamp.tar.gz" storage/app
fi
sha256sum "$db_file" > "$db_file.sha256"
find "$DEST" -type f -mtime +"$KEEP_DAYS" -delete
# cópia para fora da VPS (opcional): configure um remoto do rclone e defina BACKUP_RCLONE_REMOTE, ex.: "s3daquebrada:backups/db"
if [ -n "${BACKUP_RCLONE_REMOTE:-}" ] && command -v rclone >/dev/null; then
  rclone copy "$DEST" "$BACKUP_RCLONE_REMOTE" --max-age 26h
fi
echo "backup ok: $db_file ($(du -h "$db_file" | cut -f1))"
