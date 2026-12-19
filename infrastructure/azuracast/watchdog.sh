#!/usr/bin/env bash
# Vigia dos containers do AzuraCast (executado a cada minuto pelo systemd).
# 1) Se o container "azuracast" não estiver rodando, sobe os serviços.
# 2) Se /api/status falhar 3 vezes seguidas, reinicia os containers.
# A estação em si (Liquidsoap/Icecast) é vigiada pela API do Laravel (radio:health),
# que pede reinício da estação ao AzuraCast quando ela fica fora do ar.
set -uo pipefail
BASE=/var/azuracast
STATE=/var/lib/azuracast-watchdog.failures
PORT=$(grep -E '^AZURACAST_HTTP_PORT=' "$BASE/.env" 2>/dev/null | cut -d= -f2)
PORT=${PORT:-8580}
log() { logger -t azuracast-watchdog "$*"; echo "$*"; }

cd "$BASE" || exit 1

if [[ "$(docker inspect -f '{{.State.Running}}' azuracast 2>/dev/null)" != "true" ]]; then
  log "Container azuracast parado; subindo serviços."
  ./docker.sh up
  exit 0
fi

if curl -fsS --max-time 10 "http://127.0.0.1:${PORT}/api/status" >/dev/null; then
  echo 0 > "$STATE"
  exit 0
fi

FAILS=$(( $(cat "$STATE" 2>/dev/null || echo 0) + 1 ))
echo "$FAILS" > "$STATE"
log "API do AzuraCast sem resposta (${FAILS}/3)."
if (( FAILS >= 3 )); then
  log "Reiniciando containers do AzuraCast."
  ./docker.sh restart
  echo 0 > "$STATE"
fi
