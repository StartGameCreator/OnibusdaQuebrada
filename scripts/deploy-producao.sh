#!/usr/bin/env bash
# ─────────────────────────────────────────────────────────────────────────────
# Implantação na VPS de produção (rodar NO SERVIDOR, por SSH, como o usuário do deploy).
#
#   bash scripts/deploy-producao.sh                 # implantação completa
#   bash scripts/deploy-producao.sh --sem-front     # só backend (pula os builds dos sites)
#   bash scripts/deploy-producao.sh --ibge          # também importa estados/municípios do IBGE (com centros)
#   bash scripts/deploy-producao.sh --sem-manutencao
#
# Como não há testes automatizados nesta fase, o script:
#   1) faz backup do banco ANTES de qualquer mudança (e mostra como voltar);
#   2) para no primeiro erro (set -e) e deixa o site em manutenção se a migração falhar;
#   3) termina com conferências rápidas (API, sites e prévias de compartilhamento).
# Não instala nem altera nada fora da pasta do projeto, exceto: recarregar Nginx e reiniciar
# os processos do Supervisor do projeto (onibus-horizon, onibus-reverb, onibus-scheduler).
# ─────────────────────────────────────────────────────────────────────────────
set -euo pipefail

APP="${APP:-/var/www/onibus-da-quebrada}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/onibus-da-quebrada}"
FRONTS=(frontend radio-web news-web imoveis-web gambiras-web carangos-web cultura-web profissionais-web cursos-web eventos-web politica-web motorista-web marceneiro-web botecos-web mecanicos-web tv-web delivery-web)
API_URL="${API_URL:-https://api.daquebrada.app.br}"
CULTURA_URL="${CULTURA_URL:-https://cultura.daquebrada.app.br}"

FRONT=1; IBGE=0; MANUT=1
for a in "$@"; do
  case "$a" in
    --sem-front) FRONT=0 ;;
    --ibge) IBGE=1 ;;
    --sem-manutencao) MANUT=0 ;;
    *) echo "Opção desconhecida: $a"; exit 2 ;;
  esac
done

step() { printf '\n\033[1;33m▶ %s\033[0m\n' "$*"; }
ok()   { printf '  \033[1;32m✓\033[0m %s\n' "$*"; }
warn() { printf '  \033[1;31m!\033[0m %s\n' "$*"; }

cd "$APP/backend"
[ -f .env ] || { echo "Falta $APP/backend/.env (copie de .env.example e preencha)."; exit 1; }
envget() { { grep -E "^$1=" .env || true; } | tail -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }

step "Conferindo o PHP do servidor"
php -r 'exit(version_compare(PHP_VERSION, "8.3", ">=") ? 0 : 1);' || { echo "PHP 8.3+ necessário."; exit 1; }
for ext in gd intl mbstring pdo_pgsql redis curl xml zip bcmath; do php -m | grep -qi "^$ext$" && ok "$ext" || warn "extensão $ext não encontrada"; done
php -r '$g = gd_info(); exit(($g["FreeType Support"] ?? false) && ($g["WebP Support"] ?? false) && ($g["JPEG Support"] ?? false) ? 0 : 1);' \
  && ok "GD com FreeType, JPEG e WebP (fotos e cartões de compartilhamento)" \
  || warn "GD sem FreeType/JPEG/WebP: fotos e cartões de compartilhamento vão falhar"

step "Backup do banco (antes de qualquer mudança)"
mkdir -p "$BACKUP_DIR"
STAMP="$(date +%Y%m%d-%H%M%S)"
DUMP="$BACKUP_DIR/db-$STAMP.dump"
DB_PORT="$(envget DB_PORT)"; DB_HOST="$(envget DB_HOST)"
[ "$(envget DB_CONNECTION)" = "pgsql" ] || { echo "DB_CONNECTION no .env precisa ser pgsql (padrão PostgreSQL)."; exit 1; }
# Formato custom do pg_dump (já comprimido; restaura com pg_restore)
PGPASSWORD="$(envget DB_PASSWORD)" pg_dump --format=custom --no-owner --no-privileges \
  -h "${DB_HOST:-127.0.0.1}" -p "${DB_PORT:-5432}" -U "$(envget DB_USERNAME)" -f "$DUMP" "$(envget DB_DATABASE)"
[ -s "$DUMP" ] && ok "backup em $DUMP ($(du -h "$DUMP" | cut -f1))" || { echo "Backup vazio; parei."; exit 1; }
cp .env "$BACKUP_DIR/env-$STAMP" && chmod 600 "$BACKUP_DIR/env-$STAMP"
echo "  Para voltar o banco:  pg_restore --clean --if-exists --no-owner -h 127.0.0.1 -U USUARIO -d $(envget DB_DATABASE) $DUMP"

if [ "$MANUT" = 1 ]; then
  step "Modo manutenção"
  php artisan down --retry=60 --refresh=30 || true
  trap 'warn "Erro: o site ficou em manutenção. Corrija e rode  php artisan up  (ou volte o backup)."' ERR
fi

step "Dependências do backend (sem pacotes de desenvolvimento)"
composer install --no-dev --optimize-autoloader --no-interaction

step "Motores do Marceneiros (projetos de referência)"
php ../scripts/marcenaria-selftest.php >/tmp/marcenaria-selftest.log && ok "motor paramétrico e interpretação conferidos" || { warn "self-test do Marceneiros falhou: veja /tmp/marcenaria-selftest.log"; exit 1; }

step "Motor de notas do Botecos (contas conferidas à mão)"
php ../scripts/botecos-selftest.php >/tmp/botecos-selftest.log && ok "notas, desempates e horários conferidos" || { warn "self-test do Botecos falhou: veja /tmp/botecos-selftest.log"; exit 1; }

step "Motores do Mecânicos (horários, notas e distância conferidos à mão)"
php ../scripts/delivery-selftest.php >/tmp/delivery-selftest.log && ok "contas do delivery conferidas" || { warn "self-test do Delivery Food falhou: veja /tmp/delivery-selftest.log"; exit 1; }
php ../scripts/mecanicos-selftest.php >/tmp/mecanicos-selftest.log && ok "agenda e reputação conferidas" || { warn "self-test do Mecânicos falhou: veja /tmp/mecanicos-selftest.log"; exit 1; }

step "Motores da TV (links de vídeo, grade e audiência conferidos à mão)"
php ../scripts/tv-selftest.php >/tmp/tv-selftest.log && ok "fontes de vídeo e grade conferidas" || { warn "self-test da TV falhou: veja /tmp/tv-selftest.log"; exit 1; }

step "Migrações e papéis"
php artisan migrate --force
php artisan db:audit && ok "auditoria do banco sem problema crítico" || warn "auditoria do banco apontou problema crítico: veja Saúde do Sistema → Banco de dados"
php artisan db:seed --class=RolesAndPermissionsSeeder --force
php artisan storage:link 2>/dev/null || true

step "Caches do Laravel"
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

if [ "$IBGE" = 1 ]; then
  step "IBGE: estados, municípios e centros (precisa de saída para servicodados.ibge.gov.br)"
  php artisan geo:ibge --centroids || warn "importação do IBGE falhou; o resto segue. Tente depois com uma UF: php artisan geo:ibge --uf=DF --centroids"
fi

if [ "$FRONT" = 1 ]; then
  for f in "${FRONTS[@]}"; do
    [ -d "$APP/$f" ] || continue
    step "Build do site: $f"
    cd "$APP/$f"
    [ -f .env.production ] || warn "$f sem .env.production (VITE_API_URL etc.); usando padrões"
    npm ci --no-audit --no-fund
    npm run build
    ok "$f/dist pronto"
  done
  cd "$APP/backend"
fi

step "Processos (fila, tempo real, agendador)"
php artisan horizon:terminate 2>/dev/null || true
php artisan queue:restart 2>/dev/null || true
if command -v supervisorctl >/dev/null; then
  sudo supervisorctl reread && sudo supervisorctl update
  sudo supervisorctl restart onibus-horizon onibus-reverb onibus-scheduler || warn "confira os nomes em infrastructure/supervisor/onibus.conf"
else
  warn "supervisorctl não encontrado: reinicie Horizon, Reverb e o agendador do seu jeito"
fi

step "Nginx"
if command -v nginx >/dev/null; then
  sudo nginx -t && sudo systemctl reload nginx && ok "configuração válida e recarregada"
else
  warn "nginx não encontrado neste servidor"
fi

if [ "$MANUT" = 1 ]; then
  trap - ERR
  php artisan up
  ok "site no ar"
fi

step "Conferências rápidas"
check() { # url, texto esperado, user-agent
  local body; body="$(curl -fsSL -A "${3:-Mozilla/5.0}" --max-time 20 "$1" 2>/dev/null || true)"
  if [ -n "$body" ] && { [ -z "$2" ] || grep -q "$2" <<<"$body"; }; then ok "$1"; else warn "$1 não respondeu como esperado"; fi
}
check "$API_URL/api/v1/health" ""
check "$API_URL/api/v1/cultura/catalog" "segments"
check "$API_URL/api/v1/geo/states" "uf"
check "$API_URL/api/v1/botecos/catalogo" "categories"
check "$API_URL/api/v1/delivery/catalogo" "categories"
check "$API_URL/api/v1/mecanicos/catalogo" "categories"
check "$API_URL/api/v1/tv/catalogo" "channels"
check "$CULTURA_URL/" "og:image"
check "$CULTURA_URL/noticias" "root"
# Prévia como o WhatsApp vê (precisa existir ao menos um perfil ativo)
SLUG="$(php artisan tinker --execute='echo optional(\App\Domains\Culture\Models\CultureProfile::where("status","active")->first())->slug;' 2>/dev/null | tail -1 || true)"
if [ -n "$SLUG" ]; then
  OG="$(curl -fsSL -A 'WhatsApp/2.24 A' --max-time 30 "$CULTURA_URL/@$SLUG" || true)"
  grep -q 'og:image:type" content="image/jpeg"' <<<"$OG" && ok "prévia do perfil @$SLUG com cartão JPEG" || warn "prévia do perfil @$SLUG sem cartão JPEG (veja storage/logs)"
  IMG="$(grep -o 'og:image" content="[^"]*' <<<"$OG" | head -1 | sed 's/.*content="//')"
  case "$IMG" in https://*) curl -fsSI --max-time 20 "$IMG" | grep -qi 'content-type: image/jpeg' && ok "imagem pública em https: $IMG" || warn "imagem da prévia não abre: $IMG" ;;
                 *) warn "og:image não é https ($IMG): confira a URL do disco de fotos" ;; esac
else
  warn "nenhum perfil ativo da Cultura ainda: teste a prévia depois de criar um"
fi

printf '\n\033[1;32mPronto.\033[0m Backup: %s\n' "$DUMP"
echo "Depois: teste um perfil no Depurador de Compartilhamento do Facebook e num grupo do WhatsApp."
