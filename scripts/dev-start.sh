#!/usr/bin/env bash
# Inicia os serviços de desenvolvimento (Linux / WSL2 Debian). Uso: scripts/dev-start.sh
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
RUN="$ROOT/.run"
mkdir -p "$RUN"

need() { command -v "$1" >/dev/null || { echo "Falta: $1"; exit 1; }; }
need php; need node

[ -d "$ROOT/backend/vendor" ] || { echo "Rode 'composer install' em backend/ antes."; exit 1; }
[ -d "$ROOT/frontend/node_modules" ] || { echo "Rode 'npm install' em frontend/ antes."; exit 1; }

if ! redis-cli ping >/dev/null 2>&1; then
  echo "Redis não responde. Inicie com: sudo service redis-server start"
fi

start() { # nome, diretório, comando
  local name="$1" dir="$2"; shift 2
  if [ -f "$RUN/$name.pid" ] && kill -0 "$(cat "$RUN/$name.pid")" 2>/dev/null; then
    echo "• $name já está rodando"; return
  fi
  (cd "$dir" && nohup "$@" >"$RUN/$name.log" 2>&1 & echo $! >"$RUN/$name.pid")
  echo "✓ $name iniciado (log: .run/$name.log)"
}

start api      "$ROOT/backend"  php artisan serve --host=127.0.0.1 --port=8000
start reverb   "$ROOT/backend"  php artisan reverb:start --port=8080
start queue    "$ROOT/backend"  php artisan queue:work --tries=3
start schedule "$ROOT/backend"  php artisan schedule:work
start web      "$ROOT/frontend" npm run dev -- --host 127.0.0.1 --port 5173
# Demais sites (só os que já têm node_modules). Uso: scripts/dev-start.sh [app ...] para iniciar só alguns.
SITES=(radio-web:5174 news-web:5175 imoveis-web:5176 gambiras-web:5177 carangos-web:5178 cultura-web:5179 profissionais-web:5180 cursos-web:5181 eventos-web:5182 politica-web:5183 motorista-web:5184 marceneiro-web:5185 botecos-web:5192 mecanicos-web:5193 tv-web:5194 delivery-web:5195)
for item in "${SITES[@]}"; do
  app="${item%%:*}"; port="${item##*:}"
  if [ "$#" -gt 0 ] && [[ ! " $* " =~ " $app " ]]; then continue; fi
  [ -d "$ROOT/$app/node_modules" ] && start "${app%-web}" "$ROOT/$app" npm run dev -- --host 127.0.0.1 --port "$port"
done

echo "API: http://127.0.0.1:8000/api/v1/health  |  Ônibus: http://127.0.0.1:5173  |  Marceneiros: http://127.0.0.1:5185  (portas 5174–5185 e 5192 para os demais sites)"
