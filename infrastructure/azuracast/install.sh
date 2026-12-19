#!/usr/bin/env bash
# Instala o AzuraCast (motor da Rádio da Quebrada) com o script oficial, em portas
# que não conflitam com o Nginx/Reverb do Ônibus da Quebrada. Rodar como root na VPS.
# Documentação oficial: https://www.azuracast.com/docs/getting-started/installation/docker/
set -euo pipefail

BASE=/var/azuracast
HTTP_PORT="${AZURACAST_HTTP_PORT:-8580}"
HTTPS_PORT="${AZURACAST_HTTPS_PORT:-8543}"

mkdir -p "$BASE" && cd "$BASE"
if [[ ! -f docker.sh ]]; then
  curl -fsSL https://raw.githubusercontent.com/AzuraCast/AzuraCast/main/docker.sh > docker.sh
  chmod a+x docker.sh
fi

# Portas web do AzuraCast ficam atrás do nosso Nginx (TLS em azuracast.daquebrada.app.br).
# 8000–8499 continuam sendo usadas pelas estações (Icecast) e pelo DJ ao vivo.
cat > .env <<ENV
COMPOSE_PROJECT_NAME=azuracast
AZURACAST_HTTP_PORT=${HTTP_PORT}
AZURACAST_HTTPS_PORT=${HTTPS_PORT}
AZURACAST_SFTP_PORT=2022
AZURACAST_PUID=1000
AZURACAST_PGID=1000
NGINX_TIMEOUT=1800
ENV

# Canal estável (o padrão do script é "rolling release")
yes 'Y' | ./docker.sh setup-release || true
yes '' | ./docker.sh install

# Restringe a porta HTTP interna ao Nginx local (as portas de streaming continuam públicas)
cp -n "$(dirname "$0")/docker-compose.override.yml" "$BASE/docker-compose.override.yml" 2>/dev/null || true
./docker.sh restart

echo
echo "AzuraCast instalado. Próximos passos:"
echo " 1. Configure o Nginx (infrastructure/azuracast/nginx-radio.conf) e o certificado TLS."
echo " 2. Abra https://azuracast.daquebrada.app.br, crie o superadministrador e a estação."
echo " 3. Em 'Minha conta > Chaves de API', gere uma chave e cadastre no painel do Ônibus da Quebrada (Rádio > Motor AzuraCast)."
echo " 4. Ative o vigia: cp systemd/* /etc/systemd/system/ && systemctl enable --now azuracast-watchdog.timer azuracast-backup.timer"
