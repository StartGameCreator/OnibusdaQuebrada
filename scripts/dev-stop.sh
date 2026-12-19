#!/usr/bin/env bash
# Interrompe os serviços iniciados por dev-start.sh
set -euo pipefail
RUN="$(cd "$(dirname "$0")/.." && pwd)/.run"
for f in "$RUN"/*.pid; do
  [ -e "$f" ] || { echo "Nenhum serviço registrado."; exit 0; }
  name="$(basename "$f" .pid)"; pid="$(cat "$f")"
  if kill -0 "$pid" 2>/dev/null; then kill "$pid" && echo "✓ $name parado"; else echo "• $name já estava parado"; fi
  rm -f "$f"
done
