#!/usr/bin/env bash
# Instala o agente da Saúde do Sistema (rodar como root na VPS).
set -euo pipefail
DIR="$(cd "$(dirname "$0")" && pwd)"
install -d -m 700 /etc/daquebrada
if [[ ! -f /etc/daquebrada/health-agent.env ]]; then
  install -m 600 "$DIR/health-agent.env.example" /etc/daquebrada/health-agent.env
  echo "Edite /etc/daquebrada/health-agent.env e preencha TOKEN (o mesmo de HEALTH_AGENT_TOKEN no backend)."
fi
sed "s#/opt/onibus-da-quebrada#$(cd "$DIR/../.." && pwd)#" "$DIR/daquebrada-health-agent.service" > /etc/systemd/system/daquebrada-health-agent.service
install -m 644 "$DIR/daquebrada-health-agent.timer" /etc/systemd/system/
systemctl daemon-reload
systemctl enable --now daquebrada-health-agent.timer
echo "Pronto. Teste sem enviar: python3 $DIR/daquebrada-health-agent.py --print"
