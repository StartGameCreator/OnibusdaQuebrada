#!/usr/bin/env bash
# Bateria completa do ERP/PDV Marceneiros (ADR-084). Rodar NO SERVIDOR, na raiz do projeto:
#   bash scripts/erp-bateria.sh            # tudo
#   bash scripts/erp-bateria.sh --rapido   # sem a suíte inteira do Laravel
# Precisa das dependências de desenvolvimento (composer install, com PHPUnit) e do php-sqlite3:
# os testes rodam em SQLite na memória e NÃO tocam no PostgreSQL de produção.
# Gera o relatório em storage/logs/erp-bateria-AAAAMMDD-HHMM.log (fora do repositório).
set -u
cd "$(dirname "$0")/.."
ROOT=$(pwd)
STAMP=$(date +%Y%m%d-%H%M)
LOG="$ROOT/backend/storage/logs/erp-bateria-$STAMP.log"
mkdir -p "$(dirname "$LOG")"
FAIL=0
pass() { echo "✓ $1" | tee -a "$LOG"; }
fail() { echo "✗ $1" | tee -a "$LOG"; FAIL=$((FAIL + 1)); }
run() { # nome, comando…
  local name=$1; shift
  echo "── $name" >>"$LOG"
  if "$@" >>"$LOG" 2>&1; then pass "$name"; else fail "$name (veja o log)"; fi
}

echo "Bateria ERP/PDV Marceneiros — $(date '+%d/%m/%Y %H:%M')" | tee "$LOG"
php -r 'exit(extension_loaded("pdo_sqlite") ? 0 : 1);' || { fail "php-sqlite3 ausente (apt install php8.3-sqlite3)"; }
php -r 'exit(extension_loaded("zip") ? 0 : 1);' || { fail "extensão zip ausente (exportação Excel)"; }
[ -f backend/vendor/bin/phpunit ] || { fail "PHPUnit ausente: rode composer install (com dev) numa cópia ou antes de abrir ao público"; }

# 1. motores (PHP puro, sem banco)
run "Motores do ERP (casos calculados à mão)" php scripts/marcenaria-selftest.php
run "Motores do Barbeiros (horários, comissão, cupom, fila, Nuvemshop)" php scripts/barbearia-selftest.php

# 2. auditorias estáticas
run "Isolamento entre marcenarias (rotas e controllers)" python3 scripts/audit-tenant.py
run "Banco: colunas e tabelas usadas pelo código" python3 scripts/audit-db.py
run "Imports, namespaces e rotas" node scripts/audit-imports.mjs
run "PDV: preço de balcão (TypeScript = PHP)" node --experimental-strip-types scripts/pos-pricing-check.mjs

# 3. testes de integração do ERP, um por fase (banco de teste em memória)
if [ -f backend/vendor/bin/phpunit ]; then
  for t in ErpFoundation ErpPos ErpCommercial ErpStockPurchasing ErpPcp ErpFinance ErpProposal ErpLogistics ErpWorkforce ErpAssistant ErpReports ErpComments ErpSupport ErpDemoCompany WhatsappCrmInternal MarcenariaFlow HubLogin Barbeiros; do
    run "Laravel: $t" bash -c "cd backend && php artisan test --filter=$t"
  done
  if [ "${1:-}" != "--rapido" ]; then
    run "Laravel: suíte completa do ecossistema" bash -c "cd backend && php artisan test"
  fi
fi

# 4. rotas registradas (sem erro de carregamento) e migrações pendentes
run "Rotas carregam" bash -c "cd backend && php artisan route:list --path=api/v1/marceneiro --json > /dev/null"
run "Migrações aplicadas" bash -c "cd backend && ! php artisan migrate:status | grep -q Pending"

# 5. front-ends compilam
if command -v npx >/dev/null; then
  run "marceneiro-web: TypeScript" bash -c "cd marceneiro-web && npx tsc -b"
  run "marceneiro-web: build" bash -c "cd marceneiro-web && npx vite build"
fi

echo | tee -a "$LOG"
if [ "$FAIL" -eq 0 ]; then echo "Tudo certo. Relatório: $LOG" | tee -a "$LOG"; else echo "$FAIL item(ns) com falha. Relatório: $LOG" | tee -a "$LOG"; fi
exit $FAIL
