#!/usr/bin/env bash
# Mostra o estado dos serviços de desenvolvimento
RUN="$(cd "$(dirname "$0")/.." && pwd)/.run"
for name in api reverb queue schedule web radio news imoveis gambiras carangos cultura profissionais cursos eventos politica motorista marceneiro botecos mecanicos tv delivery; do
  f="$RUN/$name.pid"
  [ -f "$f" ] || [ "$name" = api ] || [ "$name" = web ] || continue
  if [ -f "$f" ] && kill -0 "$(cat "$f")" 2>/dev/null; then echo "● $name  rodando (pid $(cat "$f"))"; else echo "○ $name  parado"; fi
done
redis-cli ping >/dev/null 2>&1 && echo "● redis  ok" || echo "○ redis  sem resposta"
curl -fsS http://127.0.0.1:8000/api/v1/health >/dev/null 2>&1 && echo "● health ok" || echo "○ health indisponível"
