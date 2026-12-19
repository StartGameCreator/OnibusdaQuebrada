# Ônibus da Quebrada

**Conectando pessoas e destinos.** Plataforma de informação e rastreamento de ônibus do Distrito Federal e Entorno: PWA para passageiros, área operacional para motoristas/cobradores e painel para empresas e administração.

> Estado atual: **fases 1 a 6 escritas, mais a Rádio da Quebrada** (site `radio-web/`, AzuraCast e salas de bate-papo) **e o portal Notícias da Quebrada** (`news-web/` e redação no painel); (MVP, mobilidade, rede dos profissionais, publicidade e pagamentos, Lojas da Quebrada, rastreadores e app nativo), **dependências ainda não instaladas** e testes ainda não executados com o framework. Veja [`PROJECT_STATUS.md`](PROJECT_STATUS.md).

## Documentação completa

Toda a documentação num arquivo só: [`docs/DOCUMENTACAO_COMPLETA.md`](docs/DOCUMENTACAO_COMPLETA.md) (e `.pdf`). Gere de novo depois de mudar qualquer documento: `python3 scripts/build-docs.py --pdf /usr/bin/google-chrome`.

## Estrutura

```
backend/         Laravel 13 (API /api/v1, Sanctum, Socialite, Reverb, Horizon)
frontend/        React + TypeScript + Vite + Tailwind (PWA)
infrastructure/  Docker, Nginx, Redis, Supervisor
scripts/         iniciar/parar/verificar serviços, ícones, auditoria de imports
docs/            arquitetura, banco, OpenAPI, manuais, pendências, auditoria
```

## Instalação (desenvolvimento — Linux ou Windows 11 + WSL2 Debian)

Requisitos: PHP 8.3+ (pdo_pgsql, redis, intl, mbstring, pcntl), Composer 2, Node 20+, PostgreSQL 16+ (recomendado 17), Redis 7.

Banco (uma vez): `sudo -u postgres createuser -P onibus && sudo -u postgres createdb -O onibus onibus_da_quebrada` (a senha vai só no `backend/.env`).

```bash
# Backend
cd backend
cp .env.example .env            # preencha DB_*, GOOGLE_*, REVERB_* e ONIBUS_SUPERADMIN_EMAIL
composer install
php artisan key:generate
php artisan install:broadcasting --reverb   # gera config/reverb.php e chaves (não sobrescreva routes/channels.php)
php artisan migrate --seed       # papéis, municípios/RAs, calendários, feriados nacionais e dados DEMO (fora de produção)
php artisan test

# Frontend
cd ../frontend
cp .env.example .env            # VITE_REVERB_APP_KEY = REVERB_APP_KEY do backend
npm install
npm run typecheck && npm test

# Subir tudo
cd .. && scripts/dev-start.sh   # API :8000, Reverb :8080, filas, scheduler, PWA :5173
scripts/dev-status.sh
scripts/dev-stop.sh
```

Alternativa: `docker compose up -d` (PostgreSQL, Redis, PHP-FPM, Reverb, Horizon, Nginx).

### Dados oficiais (GTFS)
```bash
cd backend && php artisan onibus:import-gtfs /caminho/gtfs-semob.zip --source=SEMOB-DF
```
Ou pelo painel: **Importar GTFS**. Os dados entram aguardando validação.

### Simulador de veículos
```bash
cd backend && php artisan onibus:simulate --interval=5 --duration=600
```
Opera apenas veículos e linhas `DEMO-` (fictícios, com selo "Demonstração"). Recusa rodar em produção.

### Login Google
1. Google Cloud Console → APIs e serviços → Credenciais → ID do cliente OAuth (Aplicativo Web).
2. URI de redirecionamento autorizado: `${APP_URL}/api/v1/auth/google/callback`.
3. Preencha `GOOGLE_CLIENT_ID` e `GOOGLE_CLIENT_SECRET`. Sem isso, `/auth/google/redirect` responde 503 com mensagem clara.

### Publicidade e pagamentos
Sem `ASAAS_API_KEY`, fora de produção a cobrança usa o modo de testes (códigos Pix marcados como não pagáveis, botão "Simular pagamento" no painel). Em produção sem chave, a cobrança fica indisponível. Planos e preços são cadastrados em **Admin → Comercial e anúncios**.

### Rastreadores físicos e app nativo
- Rastreador: cadastre em **Admin → Veículos → Rastreadores**; o aparelho envia `POST /api/v1/trackers/positions` com `Authorization: Bearer odqt_…`.
- App nativo: veja [`mobile/README.md`](mobile/README.md).

## Produção (VPS Linux — ex.: Hostinger VPS, Debian 13)

Domínio **daquebrada.app.br**, um subdomínio por produto:

| Endereço | O que é |
|---|---|
| `onibus.daquebrada.app.br` | App Ônibus da Quebrada (PWA) |
| `radio.daquebrada.app.br` | Site da Rádio da Quebrada |
| `noticias.daquebrada.app.br` | Portal Notícias da Quebrada |
| `api.daquebrada.app.br` | API e WebSocket usados pelos três |
| `azuracast.daquebrada.app.br` | Painel e streaming do AzuraCast |

Builds: `VITE_API_URL=https://api.daquebrada.app.br/api/v1` e `VITE_REVERB_HOST=api.daquebrada.app.br` em `frontend/`, `radio-web/` e `news-web/` (o portal não usa Reverb); no backend, `APP_URL=https://api.daquebrada.app.br` e as URLs dos sites em `FRONTEND_URL`, `RADIO_FRONTEND_URL` e `NEWS_FRONTEND_URL`.

- `infrastructure/nginx/production.conf` (TLS, HSTS, proxy do Reverb em `/app`, rate limit).
- `infrastructure/supervisor/onibus.conf` (Horizon, Reverb, Scheduler).
- `APP_ENV=production`, `APP_DEBUG=false`, `ONIBUS_SIMULATOR_ENABLED=false`, tiles de mapa próprios ou contratados (`VITE_MAP_STYLE_URL`).
- Não usar hospedagem compartilhada: Reverb, filas e Redis precisam de processos persistentes.

## Documentação
- [Arquitetura e decisões](docs/ARQUITETURA.md)
- [Banco de dados (diagrama ER)](docs/BANCO_DE_DADOS.md)
- [API OpenAPI](docs/openapi.yaml)
- [Manual administrativo](docs/MANUAL_ADMINISTRATIVO.md)
- [Manual para motoristas e cobradores](docs/MANUAL_MOTORISTA_COBRADOR.md)
- [Manual do passageiro](docs/MANUAL_PASSAGEIRO.md)
- [Manual da empresa — Central de operação](docs/MANUAL_EMPRESA.md)
- [Manual do anunciante e da equipe comercial](docs/MANUAL_ANUNCIANTE.md)
- [Contrato proposto da API do Marketplace](docs/MARKETPLACE_API.md)
- [Rádio da Quebrada — site, AzuraCast e salas](docs/RADIO_DA_QUEBRADA.md)
- [Instalação do AzuraCast em containers](infrastructure/azuracast/README.md)
- [Notícias da Quebrada — portal e redação](docs/NOTICIAS_DA_QUEBRADA.md)
- [Compartilhamento: Open Graph e imagens de prévia](docs/COMPARTILHAMENTO.md)
- [Assistente Gemini da redação](docs/ASSISTENTE_GEMINI.md)
- [Reuniões da redação com Google Meet](docs/REUNIOES.md)
- [App nativo (Capacitor)](mobile/README.md)
- [Pendências e integrações externas](docs/PENDENCIAS.md)
- [Relatório de auditoria](docs/AUDITORIA.md)
- Regras permanentes de desenvolvimento: [CLAUDE.md](CLAUDE.md)
