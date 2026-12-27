# Documentação completa — Ecossistema Daquebrada

**Gerado em 27/12/2026** a partir dos arquivos do repositório (`scripts/build-docs.py`). Não edite este arquivo: edite a fonte indicada em cada seção e gere de novo.

## Resumo

O ecossistema **Daquebrada** é um conjunto de sites e apps para a periferia do Distrito Federal e Entorno, todos servidos por **uma única API** (Laravel 13, PostgreSQL, Redis, Reverb para tempo real, Horizon para filas) e por sites em React + TypeScript + Vite + Tailwind. Login único com Google; cada site tem o próprio domínio.

| Domínio | Pasta | O que é |
|---|---|---|
| daquebrada.app.br | `hub-web/` | Site central: todos os serviços e o login central |
| api.daquebrada.app.br | `backend/` | API única (Laravel) de todos os sites e apps |
| onibus.daquebrada.app.br | `frontend/` | Ônibus da Quebrada (PWA) e todos os painéis administrativos |
| radio.daquebrada.app.br | `radio-web/` | Rádio da Quebrada (AzuraCast, bate-papo) |
| noticias.daquebrada.app.br | `news-web/` | Notícias da Quebrada (portal e redação) |
| imoveis.daquebrada.app.br | `imoveis-web/` | Imóveis da Quebrada |
| gambiras.daquebrada.app.br | `gambiras-web/` | Gambiras da Quebrada (classificados) |
| carangos.daquebrada.app.br | `carangos-web/` | Carangos da Quebrada (veículos) |
| cultura.daquebrada.app.br | `cultura-web/` | Cultura da Quebrada |
| profissionais.daquebrada.app.br | `profissionais-web/` | Profissionais da Quebrada |
| cursos.daquebrada.app.br | `cursos-web/` | Cursos da Quebrada |
| eventos.daquebrada.app.br | `eventos-web/` | Eventos da Quebrada |
| politica.daquebrada.app.br | `politica-web/` | Política da Quebrada |
| motorista.daquebrada.app.br | `motorista-web/` | Motorista da Quebrada (corridas) — também `motorista-app/` (React Native/Expo) |
| marceneiro.daquebrada.app.br | `marceneiro-web/` | Marceneiros da Quebrada (marketplace e ERP de marcenaria) |
| barbeiros.daquebrada.app.br | `barbeiros-web/` | Barbeiros da Quebrada (barbearias, agenda, fila, feed e loja Nuvemshop) |
| botecos.daquebrada.app.br | `botecos-web/` | Botecos da Quebrada (guia gastronômico e concurso Comida de Boteco) |
| mecanicos.daquebrada.app.br | `mecanicos-web/` | Mecânicos da Quebrada (oficinas no mapa, avaliações e agendamento) |
| deliveryfood.daquebrada.app.br | `delivery-web/` | Delivery Food da Quebrada (cardápios, pedidos, entregas e painel da loja) |
| tv.daquebrada.app.br | `tv-web/` | TV da Quebrada (programas, grade e transmissões ao vivo) |
| — | `tv-roku/` | App da TV da Quebrada para televisores Roku |
| — | `mobile/` | App nativo do Ônibus (Capacitor) |

**Números**: 88 migrações de banco, 107 decisões de arquitetura registradas (ADRs), 1648 operações de API documentadas.

**Situação**: todo o código está escrito; **nada foi implantado na VPS ainda**. Dependências (Composer/npm do backend) não foram instaladas no ambiente de desenvolvimento usado, então a bateria de testes do Laravel roda pela primeira vez no servidor. Já conferido fora do servidor: sintaxe de todo o PHP, motores do Marceneiros (`php scripts/marcenaria-selftest.php`), auditoria do banco (`scripts/audit-db.py`), imports (`scripts/audit-imports.mjs`) e build/tipos dos sites.

**Próximo passo**: seguir a **Parte 5 → Checklist da VPS** (servidor, segredos, contas externas, implantação, testes, pagamentos, painel e opcionais). No Marceneiros, **Admin → Marceneiros → Prontidão** confere ao vivo o que falta.

**Princípios que valem para tudo** (detalhes na Parte 2): nada de credencial fictícia nem segredo no repositório; nenhum dado oficial inventado; nenhuma integração externa declarada pronta sem teste real; valores comerciais só no banco, editados pelo superadmin; localização só quando a pessoa toca e sem rastrear em segundo plano; LGPD (dados pessoais criptografados, mínimo necessário, exclusão de conta).

## Como ler

- **Dono / gestão**: Resumo, Parte 1 (situação), Parte 5 (checklist da VPS), Parte 10 (pendências) e os manuais dos sites (Partes 6 a 8).
- **Desenvolvimento**: Partes 2, 3 e 4 e o Apêndice A.
- **Operação**: Parte 5 (implantação, backup, antivírus, TURN, rádio, saúde do sistema).

## Índice

- [Parte 1 — Visão geral e situação](#parte-1-visão-geral-e-situação)
  - [Ônibus da Quebrada](#ônibus-da-quebrada) <small>`README.md`</small>
  - [PROJECT_STATUS — Ônibus da Quebrada](#projectstatus-ônibus-da-quebrada) <small>`PROJECT_STATUS.md`</small>
- [Parte 2 — Regras do projeto](#parte-2-regras-do-projeto)
  - [CLAUDE.md — Regras permanentes do projeto Ônibus da Quebrada](#claudemd-regras-permanentes-do-projeto-ônibus-da-quebrada) <small>`CLAUDE.md`</small>
- [Parte 3 — Arquitetura e decisões (ADRs)](#parte-3-arquitetura-e-decisões-adrs)
  - [Arquitetura — Ônibus da Quebrada](#arquitetura-ônibus-da-quebrada) <small>`docs/ARQUITETURA.md`</small>
- [Parte 4 — Banco de dados](#parte-4-banco-de-dados)
  - [Banco de dados — Fase 1](#banco-de-dados-fase-1) <small>`docs/BANCO_DE_DADOS.md`</small>
  - [Auditoria código × banco (PostgreSQL) — 13/12/2026](#auditoria-código-banco-postgresql-13122026) <small>`docs/AUDITORIA_BANCO.md`</small>
- [Parte 5 — Implantação e operação da VPS](#parte-5-implantação-e-operação-da-vps)
  - [Produção — como a VPS está montada de verdade](#produção-como-a-vps-está-montada-de-verdade) <small>`docs/PRODUCAO_VPS.md`</small>
  - [Checklist da VPS — credenciais e ajustes finais](#checklist-da-vps-credenciais-e-ajustes-finais) <small>`docs/CHECKLIST_VPS.md`</small>
  - [Backup automático (PostgreSQL + arquivos privados)](#backup-automático-postgresql-arquivos-privados) <small>`infrastructure/backup/README.md`</small>
  - [Antivírus de anexos (ClamAV) — ADR-071](#antivírus-de-anexos-clamav-adr-071) <small>`infrastructure/clamav/README.md`</small>
  - [TURN (coturn) para as chamadas — ADR-071](#turn-coturn-para-as-chamadas-adr-071) <small>`infrastructure/coturn/README.md`</small>
  - [AzuraCast — motor da Rádio da Quebrada](#azuracast-motor-da-rádio-da-quebrada) <small>`infrastructure/azuracast/README.md`</small>
  - [Saúde do Sistema](#saúde-do-sistema) <small>`docs/SAUDE_DO_SISTEMA.md`</small>
- [Parte 6 — Ônibus da Quebrada (manuais)](#parte-6-ônibus-da-quebrada-manuais)
  - [Manual do passageiro](#manual-do-passageiro) <small>`docs/MANUAL_PASSAGEIRO.md`</small>
  - [Manual do motorista e do cobrador](#manual-do-motorista-e-do-cobrador) <small>`docs/MANUAL_MOTORISTA_COBRADOR.md`</small>
  - [Manual da empresa — Central de operação](#manual-da-empresa-central-de-operação) <small>`docs/MANUAL_EMPRESA.md`</small>
  - [Manual administrativo (Fase 1)](#manual-administrativo-fase-1) <small>`docs/MANUAL_ADMINISTRATIVO.md`</small>
  - [Manual do anunciante e da equipe comercial](#manual-do-anunciante-e-da-equipe-comercial) <small>`docs/MANUAL_ANUNCIANTE.md`</small>
  - [Integração com o Marketplace Lojas da Quebrada — contrato proposto](#integração-com-o-marketplace-lojas-da-quebrada-contrato-proposto) <small>`docs/MARKETPLACE_API.md`</small>
- [Parte 7 — Sites do ecossistema](#parte-7-sites-do-ecossistema)
  - [Daquebrada — site central (daquebrada.app.br, ADR-087)](#daquebrada-site-central-daquebradaappbr-adr-087) <small>`docs/SITE_CENTRAL.md`</small>
  - [Rádio da Quebrada (radio.daquebrada.app.br)](#rádio-da-quebrada-radiodaquebradaappbr) <small>`docs/RADIO_DA_QUEBRADA.md`</small>
  - [Notícias da Quebrada (noticias.daquebrada.app.br)](#notícias-da-quebrada-noticiasdaquebradaappbr) <small>`docs/NOTICIAS_DA_QUEBRADA.md`</small>
  - [Imóveis da Quebrada — imoveis.daquebrada.app.br](#imóveis-da-quebrada-imoveisdaquebradaappbr) <small>`docs/IMOVEIS_DA_QUEBRADA.md`</small>
  - [Gambiras da Quebrada — gambiras.daquebrada.app.br](#gambiras-da-quebrada-gambirasdaquebradaappbr) <small>`docs/GAMBIRAS_DA_QUEBRADA.md`</small>
  - [Carangos da Quebrada](#carangos-da-quebrada) <small>`docs/CARANGOS_DA_QUEBRADA.md`</small>
  - [Cultura da Quebrada](#cultura-da-quebrada) <small>`docs/CULTURA_DA_QUEBRADA.md`</small>
  - [Profissionais da Quebrada](#profissionais-da-quebrada) <small>`docs/PROFISSIONAIS_DA_QUEBRADA.md`</small>
  - [Cursos da Quebrada](#cursos-da-quebrada) <small>`docs/CURSOS_DA_QUEBRADA.md`</small>
  - [Eventos da Quebrada](#eventos-da-quebrada) <small>`docs/EVENTOS_DA_QUEBRADA.md`</small>
  - [Política da Quebrada](#política-da-quebrada) <small>`docs/POLITICA_DA_QUEBRADA.md`</small>
  - [Motorista da Quebrada](#motorista-da-quebrada) <small>`docs/MOTORISTA_DA_QUEBRADA.md`</small>
  - [Barbeiros da Quebrada (barbeiros.daquebrada.app.br, ADR-088)](#barbeiros-da-quebrada-barbeirosdaquebradaappbr-adr-088) <small>`docs/BARBEIROS_DA_QUEBRADA.md`</small>
  - [Botecos da Quebrada](#botecos-da-quebrada) <small>`docs/BOTECOS_DA_QUEBRADA.md`</small>
  - [Mecânicos da Quebrada](#mecânicos-da-quebrada) <small>`docs/MECANICOS_DA_QUEBRADA.md`</small>
  - [TV da Quebrada](#tv-da-quebrada) <small>`docs/TV_DA_QUEBRADA.md`</small>
  - [TV da Quebrada na Roku](#tv-da-quebrada-na-roku) <small>`docs/TV_ROKU.md`</small>
- [Parte 8 — Marceneiros da Quebrada](#parte-8-marceneiros-da-quebrada)
  - [Marceneiros da Quebrada](#marceneiros-da-quebrada) <small>`docs/MARCENEIROS_DA_QUEBRADA.md`</small>
  - [ERP/PDV Marceneiros da Quebrada — arquitetura e plano de integração](#erppdv-marceneiros-da-quebrada-arquitetura-e-plano-de-integração) <small>`docs/ERP_PDV_ARQUITETURA.md`</small>
  - [Manual do ERP/PDV — Marceneiros da Quebrada](#manual-do-erppdv-marceneiros-da-quebrada) <small>`docs/MANUAL_ERP_MARCENEIROS.md`</small>
  - [Homologação do ERP/PDV Marceneiros (Fase 8)](#homologação-do-erppdv-marceneiros-fase-8) <small>`docs/HOMOLOGACAO_ERP.md`</small>
  - [Auditoria — ERP/PDV Marceneiros × ERP PROMPT MASTER](#auditoria-erppdv-marceneiros-erp-prompt-master) <small>`docs/AUDITORIA_ERP.md`</small>
  - [Auditoria — Marceneiros da Quebrada × PROMPT MASTER](#auditoria-marceneiros-da-quebrada-prompt-master) <small>`docs/AUDITORIA_MARCENEIROS.md`</small>
- [Parte 9 — Recursos compartilhados](#parte-9-recursos-compartilhados)
  - [Messenger da Daquebrada](#messenger-da-daquebrada) <small>`docs/MESSENGER.md`</small>
  - [Compartilhamento (Open Graph e X/Twitter)](#compartilhamento-open-graph-e-xtwitter) <small>`docs/COMPARTILHAMENTO.md`</small>
  - [Assistente Gemini da redação](#assistente-gemini-da-redação) <small>`docs/ASSISTENTE_GEMINI.md`</small>
  - [Reuniões da redação (Google Meet)](#reuniões-da-redação-google-meet) <small>`docs/REUNIOES.md`</small>
  - [WhatsApp CRM da Quebrada (ADR-086)](#whatsapp-crm-da-quebrada-adr-086) <small>`docs/WHATSAPP_CRM.md`</small>
- [Parte 10 — Auditoria geral e pendências](#parte-10-auditoria-geral-e-pendências)
  - [Relatório de auditoria — Fase 1](#relatório-de-auditoria-fase-1) <small>`docs/AUDITORIA.md`</small>
  - [Pendências e integrações externas](#pendências-e-integrações-externas) <small>`docs/PENDENCIAS.md`</small>
- [Apêndice A — Rotas da API](#apêndice-a-rotas-da-api-de-docsopenapiyaml)

# Parte 1 — Visão geral e situação

<!-- fonte: README.md -->
## Ônibus da Quebrada

**Conectando pessoas e destinos.** Plataforma de informação e rastreamento de ônibus do Distrito Federal e Entorno: PWA para passageiros, área operacional para motoristas/cobradores e painel para empresas e administração.

> Estado atual: **fases 1 a 6 escritas, mais a Rádio da Quebrada** (site `radio-web/`, AzuraCast e salas de bate-papo) **e o portal Notícias da Quebrada** (`news-web/` e redação no painel); (MVP, mobilidade, rede dos profissionais, publicidade e pagamentos, Lojas da Quebrada, rastreadores e app nativo), **dependências ainda não instaladas** e testes ainda não executados com o framework. Veja [`PROJECT_STATUS.md`](PROJECT_STATUS.md).

### Documentação completa

Toda a documentação num arquivo só: [`docs/DOCUMENTACAO_COMPLETA.md`](docs/DOCUMENTACAO_COMPLETA.md) (e `.pdf`). Gere de novo depois de mudar qualquer documento: `python3 scripts/build-docs.py --pdf /usr/bin/google-chrome`.

### Estrutura

```
backend/         Laravel 13 (API /api/v1, Sanctum, Socialite, Reverb, Horizon)
frontend/        React + TypeScript + Vite + Tailwind (PWA)
infrastructure/  Docker, Nginx, Redis, Supervisor
scripts/         iniciar/parar/verificar serviços, ícones, auditoria de imports
docs/            arquitetura, banco, OpenAPI, manuais, pendências, auditoria
```

### Instalação (desenvolvimento — Linux ou Windows 11 + WSL2 Debian)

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

#### Dados oficiais (GTFS)
```bash
cd backend && php artisan onibus:import-gtfs /caminho/gtfs-semob.zip --source=SEMOB-DF
```
Ou pelo painel: **Importar GTFS**. Os dados entram aguardando validação.

#### Simulador de veículos
```bash
cd backend && php artisan onibus:simulate --interval=5 --duration=600
```
Opera apenas veículos e linhas `DEMO-` (fictícios, com selo "Demonstração"). Recusa rodar em produção.

#### Login Google
1. Google Cloud Console → APIs e serviços → Credenciais → ID do cliente OAuth (Aplicativo Web).
2. URI de redirecionamento autorizado: `${APP_URL}/api/v1/auth/google/callback`.
3. Preencha `GOOGLE_CLIENT_ID` e `GOOGLE_CLIENT_SECRET`. Sem isso, `/auth/google/redirect` responde 503 com mensagem clara.

#### Publicidade e pagamentos
Sem `ASAAS_API_KEY`, fora de produção a cobrança usa o modo de testes (códigos Pix marcados como não pagáveis, botão "Simular pagamento" no painel). Em produção sem chave, a cobrança fica indisponível. Planos e preços são cadastrados em **Admin → Comercial e anúncios**.

#### Rastreadores físicos e app nativo
- Rastreador: cadastre em **Admin → Veículos → Rastreadores**; o aparelho envia `POST /api/v1/trackers/positions` com `Authorization: Bearer odqt_…`.
- App nativo: veja [`mobile/README.md`](mobile/README.md).

### Produção (VPS Linux — ex.: Hostinger VPS, Debian 13)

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

### Documentação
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

<!-- fonte: PROJECT_STATUS.md -->
## PROJECT_STATUS — Ônibus da Quebrada

Atualizado em 27/12/2026.

> **27/12/2026 — Delivery Food da Quebrada (ADR-107):** site novo em `delivery-web/` com lojas, cardápio, sacola, pedido e acompanhamento, painel da loja, área do entregador e painel da equipe em `/admin/delivery`. Cada loja liga a própria conta do Mercado Pago. **Mercado Pago não testado com credenciais reais; o pagamento pelo site começa desligado** e as lojas recebem na entrega. Falta publicar: `php artisan migrate` (000088), papéis, `DELIVERY_FRONTEND_URL` e domínio. Guia em `docs/DELIVERY_FOOD_DA_QUEBRADA.md`.

> **26/12/2026 — horários da COOPTRO:** `php artisan onibus:import-horarios database/data/horarios-cooptro.json` cadastra a cooperativa de Cidade Ocidental com 8 linhas e 428 partidas dos Quadros de Horários da AGR-GO (página de 15/05/2026) e a tarifa de R$ 6,00 das tabelas de preços da AGR-GO de 2026. São linhas entre cidades de Goiás, por isso não estavam na planilha da ANTT. Entram no ar com o aviso "aguardando validação".

> **26/12/2026 — menu do Ônibus todo em mosaico:** no menu lateral do Ônibus, as funções do app (Início, Mapa ao vivo, Linhas e horários e as outras) também aparecem em ícones, 4 por fila, como o ecossistema. A página aberta fica em amarelo. Publicar: build de `frontend`.

> **26/12/2026 — página de apresentação do ecossistema (ADR-106):** `daquebrada.app.br/conheca`, com link no menu do site central e no botão principal do início. 11 espaços de vídeo do YouTube, preenchidos em `/admin/apresentacao`; espaço vazio não aparece. **Vídeos ainda não gravados; player real do YouTube não testado** (rede bloqueada no ambiente). Publicar: API (sem migração), `route:cache`, build de `hub-web` e `frontend`, e a linha `/conheca` no Nginx.

> **26/12/2026 — envio de vídeo pelo painel da TV (ADR-105):** botão Enviar arquivo no cadastro do programa e do episódio, lista de vídeos enviados e chaves do serviço em `/admin/tv`. Usa o Bunny Stream, que entrega o vídeo ao site e à Roku. **Desligado até criar a conta e preencher as chaves; não testado com o serviço real.** Publicar: `php artisan migrate` (000087) e build do `frontend`.

> **26/12/2026 — app da TV para Roku (ADR-104):** `tv-roku/` com início, canais, programas, programação, pesquisa, ao vivo e player, lendo o mesmo painel da TV. Só mostra vídeo em MP4 ou HLS. Testado em simulador, **não testado em aparelho real**. Publicar primeiro a API na VPS (sem migração). Guia em `docs/TV_ROKU.md`.

> **26/12/2026 — TV da Quebrada (ADR-103):** site novo em `tv-web/` com canais, programas, programação, transmissões ao vivo, player para YouTube, MP4 e HLS e navegação por controle remoto; painel em `/admin/tv`. YouTube real e fontes de terceiros **não testados**. Falta publicar: `php artisan migrate` (000086), papéis, `TV_FRONTEND_URL` e domínio. Guia em `docs/TV_DA_QUEBRADA.md`.

> **26/12/2026 — produção atualizada:** todos os sites estão no ar com o commit `cc6d1fe`, incluindo Botecos (com as páginas das cidades) e Mecânicos, que entrou também no mosaico de todos os sites e da Lojas da Quebrada. A montagem real do servidor (Caddy do ERP na frente, Nginx na 8095), o jeito de publicar e a lista do que foi publicado estão no novo `docs/PRODUCAO_VPS.md`. Falta ligar o backup diário automático.

> **26/12/2026 — Mecânicos da Quebrada (ADR-102):** site novo em `mecanicos-web/` com mapa de oficinas, filtros, avaliações, vídeos, WhatsApp e agendamento, painel da oficina e painel da equipe em `/admin/mecanicos`. Google Agenda, busca no Google e verificação pelo Perfil da Empresa prontos no código e **não testados com credenciais reais**. Precisa de `php artisan migrate` (000085), certificado e chaves. Guia em `docs/MECANICOS_DA_QUEBRADA.md`.

> **25/12/2026 — ícones do ecossistema em todos os sites:** o Barbeiros ganhou o mosaico da Daquebrada no menu (agora também no computador) e no rodapé; Marceneiros e Motorista ganharam no rodapé, e o site central ganhou "Todos os sites" no rodapé. Com isso, o Botecos aparece com ícone e link em todos eles. Publicar: build de `barbeiros-web`, `marceneiro-web`, `motorista-web` e `hub-web`.

> **25/12/2026 — Botecos, expansão regional (ADR-101):** guia e concurso organizados por cidade: Luziânia, Cidade Ocidental, Valparaíso de Goiás e Novo Gama, cada uma com página própria (`/luziania`…), entrada no início, filtros de cidade e bairro, mapa, participantes, notícias e agenda. Concurso com classificação da região, por município e por categoria, e prêmio por município. Papel novo de coordenador municipal, limitado à própria cidade, e indicadores por município em `/admin/botecos`. Outras cidades entram pelo painel. Precisa de `php artisan migrate` (000084), dos papéis e do nginx atualizado.

> **25/12/2026 — Botecos da Quebrada (ADR-100):** site novo em `botecos-web/` com guia de bares e restaurantes, mapa, cardápio, WhatsApp e painel do lojista, mais o concurso Comida de Boteco's com inscrição, jurados pelo celular, notas protegidas, classificação, prêmios e certificados. Equipe em `/admin/botecos`. Mesma identidade visual dos outros sites, com menu lateral e mosaico do ecossistema. 12 testes do Botecos verdes. Precisa de `php artisan migrate` (000083), DNS e certificado antes de publicar. Guia em `docs/BOTECOS_DA_QUEBRADA.md`.

> **24/12/2026 — situação do anúncio no Carangos:** o vendedor vê, no painel e na edição, se o anúncio é rascunho (falta publicar), espera a moderação, foi recusado, está pausado ou venceu, e o que fazer. A liberação é em `/admin/carangos`, aba Em análise.

> **24/12/2026 — modelo por lista no Carangos:** na capa e nos filtros, o modelo deixou de ser digitado: a lista traz os modelos da marca pela Tabela FIPE, primeiro os que têm anúncio. No anúncio, marca, modelo, versão e ano-modelo são escolhidos nas listas, um depois do outro, e a escolha já liga o valor da FIPE. Digitar ficou só para o que a FIPE não tem. A busca por modelo agora compara a palavra inteira ("Gol" não traz "Golf"). Sem migração.

> **24/12/2026 — logos das marcas no Carangos:** "Marcas mais buscadas" mostra a logo no lugar das iniciais. Marca sem arquivo continua com as iniciais. Origem e licença em `carangos-web/src/assets/brands/CREDITOS.md`.

> **24/12/2026 — FIPE nos cartões do Carangos:** a busca, o comparador e o painel do vendedor mostram o valor FIPE do mês e quanto o preço está acima ou abaixo, calculado pelo sistema. O valor muda sozinho quando sai a tabela do mês (`carangos:fipe`). Precisa de `php artisan migrate` (000080).

> **24/12/2026 — Tabela FIPE no Carangos (ADR-095):** `/tabela-fipe` mostra o preço médio do mês por marca, modelo e ano, pela Fipe API v2 (serviço de terceiros, sem credencial). No anúncio, a pessoa escolhe a versão nas listas e vê quanto o preço está acima ou abaixo; a página do veículo mostra o mesmo. Testado com a API real. Precisa de `php artisan migrate` (000079).

> **24/12/2026 — taxa por km para o passageiro:** cada motorista da lista mostra quanto cobra por km, junto do total da corrida, e o passageiro define até quanto aceita pagar por km.

> **24/12/2026 — valor do km no Motorista:** em Dirigir agora, o motorista muda o valor do km num botão deslizante e vê quantas corridas foram pedidas na última hora e quantos motoristas estão disponíveis perto. O passageiro vê primeiro o menor preço e continua escolhendo o motorista. Se o preço subir depois da cotação, o pedido não passa sem ele ver o novo valor.

> **25/12/2026 — Lista de novidades no WhatsApp CRM (ADR-099):** link e QR code para a pessoa pedir novidades, com data e origem do aceite, filtro em Contatos e saída por mensagem. Sem extração de grupos e sem envio em massa. 45 testes verdes, com o simulador.

> **25/12/2026 — WhatsApp CRM com ficha, metas e satisfação (ADR-098):** a ficha mostra os pedidos e anúncios do cliente nos sites, Números e Hoje mostram a meta do mês da equipe e de cada pessoa, e o encerramento pode pedir uma nota de 1 a 5 (desligado até o administrador ligar). 38 testes verdes no SQLite e no PostgreSQL, com o simulador.

> **25/12/2026 — WhatsApp CRM com arquivos (ADR-097):** a conversa mostra foto, áudio, vídeo e documento recebidos, e a equipe envia arquivos e grava voz pelo painel. Tudo criptografado no servidor. 32 testes verdes com o simulador; o envio e o download reais dependem do número conectado.

> **25/12/2026 — WhatsApp CRM com vendas (ADR-096):** `/atendimento` ganhou Hoje, Negócios (funil com valor, responsável, previsão e motivo de perda), tarefas com aviso, Contatos com linha do tempo, planilha e exclusão de dados, relatório de vendas e etapas editáveis, com menu próprio para o celular. Pedido de anúncio ou de orçamento feito ao robô vira negócio sozinho. 22 testes verdes no SQLite e no PostgreSQL; a conexão real com o WhatsApp continua dependendo do QR code.

> **23/12/2026 — menus laterais em mosaico:** em todos os sites com menu lateral (Ônibus e 12 sites), o ecossistema aparece em ícones, 4 por fila, com o mesmo `EcosystemGrid` do rodapé. Lojas vem em primeiro, com destaque; no Ônibus, o cartão da Lojas no alto do menu continua. Barbeiros, que faltava nesses menus, passou a aparecer.

> **23/12/2026 — o app do Ônibus abre nas linhas:** abrir o app pela raiz (ícone instalado, link ou site central) e entrar com a conta agora levam a `/linhas`. Antes, quem entrava, inclusive pelo "Entrar conectado" do site central, caía no Perfil. O Início e o Perfil continuam no menu de baixo, e o acesso da equipe ao painel não mudou.

> **23/12/2026 — busca fixa em Linhas e horários:** em `/linhas`, o título, a busca e o filtro de município ficam fixos no topo e só a lista rola. O espaço de publicidade passou para baixo do filtro e rola com a lista. Mudar a busca ou o município volta ao início dos resultados.

> **23/12/2026 — trajeto das linhas no mapa:** em `/admin/linhas`, cada linha ganhou "Sentidos e trajeto" (ida, volta e desenho do trajeto tocando no mapa); mudar o trajeto de uma linha validada pede nova validação. O mapa aberto por uma linha mostra o trajeto e as paradas. Continua no MapLibre/OpenStreetMap, sem Google. Corrigido também o mapa do passageiro, que ficava com altura zero (o CSS do MapLibre vencia o `absolute`). Nenhuma linha real cadastrada ainda.

> **23/12/2026 — linhas internas do DF (ADR-094):** `php artisan onibus:import-df` baixa da SEMOB-DF (GeoServer público) as linhas, tarifas e horários internos do DF e importa, sem trajeto. Com os arquivos de 23/12/2026: 922 linhas e 42.889 partidas. Horário com fim de validade some do site no dia seguinte ao vencimento, e linha circular aparece como "Circular". Operador pessoa física entra sem o nome.

> **23/12/2026 — trajeto gerado pelo rastreio (ADR-093):** toda madrugada (02:30) o sistema monta o trajeto de cada sentido com as viagens reais dos últimos 30 dias, quando pelo menos 3 viagens passam pelo mesmo caminho; o painel também gera na hora. Trajeto oficial ou desenhado pela equipe nunca é trocado. Testado com viagens simuladas; falta conferir com ônibus de verdade. Precisa de `php artisan migrate` (000078).

> **23/12/2026 — horários oficiais do Entorno:** `php artisan onibus:import-horarios` cadastra 7 empresas, 507 linhas e 7.186 partidas do Quadro de Horários da ANTT de 14/12/2026, com as tarifas da ANTT da mesma data (`database/data/horarios-entorno.json`), sem trajeto. Tudo entra no ar com o aviso "aguardando validação". Reimportar só muda o que mudou na tabela. Validar a linha valida também os horários. Painel e lista pública de linhas ganharam páginas.

> **22/12/2026 — acesso ao painel pelo menu lateral (ADR-091):** botão de engrenagem "Configurações Administrativas" no menu que abre da esquerda, no Ônibus e em 12 sites, só para a equipe; dos outros sites abre o painel já conectado (`POST /auth/handoff` com `to=painel`). No site central, o botão fica no menu e em Minha conta. A lista "Seus serviços" de Minha conta virou mosaico de ícones, 4 por fila. Barbeiros ficou de fora: o menu abre da direita.
>
> **22/12/2026 — painel de controle único (ADR-091):** `/admin` abre num mosaico de ícones (4 por fila) com todos os setores do ecossistema, busca por função e o número de pendências em cada um; tocar no setor (`?setor=`) mostra as funções dele, também em mosaico (`GET /admin/pending`, só contagens e só do que a pessoa pode tratar). O menu virou um menu por setor (gaveta no celular) e cada aba tem endereço próprio (`?aba=`). Cada papel vê só os seus setores; as permissões do servidor não mudaram. Os indicadores do Ônibus ficam em `/admin/painel`. A Lojas da Quebrada entra por atalhos para o painel dela.

> **22/12/2026 — círculo da página inicial com links:** no site central, as seis áreas em volta da logo agora são botões que abrem a página de cada área (`/servicos/<área>`). No celular o círculo continua oculto; os cartões das áreas já fazem esse papel.

> **21/12/2026 — senha do superadmin:** o superadmin entra com e-mail e senha mesmo com o Google ligado (`/entrar` › Acesso da administração); as outras contas, só pelo Google. A senha é cadastrada por ele num link de uso único de 30 minutos (`php artisan auth:password-link email`), que também encerra as sessões abertas.

> **21/12/2026 — logo editável:** o site central e a tela "Entrar com Daquebrada" usam a logo da Lojas da Quebrada, e o superadmin troca em `/admin/logo` (PNG, JPG ou WebP, com opção de esconder o nome ao lado).

> **21/12/2026 — conta central para as lojas (ADR-090), desligada:** a Lojas da Quebrada e a Loja na Rua poderão usar "Entrar com Daquebrada" (só Google), sem unir bancos. Tela `/auth/conectar` no site central com aviso dos dados enviados, código de uso único com PKCE e segredo, e desconexão em Minha conta. 401 testes verdes. Falta o lado das lojas e o teste com credenciais reais.

> **21/12/2026 — Integrações de marketing no painel (só superadmin, `/admin/marketing`, ADR-089):** Google (Analytics 4, Measurement Protocol, Tag Manager, Google Ads, AdSense, Search Console), Microsoft (Clarity, UET, Bing Webmaster), Meta (Pixel e API de Conversões), TikTok (Pixel e Events API), Pinterest, LinkedIn e X, com escolha dos sites e pausa geral. Valores criptografados como as chaves do Google; tokens nunca voltam inteiros. Os 15 sites ganharam um aviso único de cookies (medição e publicidade separadas, escolha válida em todo o domínio) e só carregam as tags com consentimento e fora das telas operacionais. Search Console e Bing verificam por arquivo servido pelo nginx; "Testar conexão" manda um evento de teste ao Meta, TikTok e GA4. Testes: `MarketingSettingsTest` e `frontend/tests/marketing.test.ts`; **393 testes do backend verdes**, `pint --test` ok, `typecheck` dos 15 sites ok.

> **21/12/2026 — tela "Chaves do Google" no painel (só superadmin, `/admin/google`):** ID e chave secreta do cliente OAuth, chave de servidor do Google Maps, chave de navegador do mapa e Map ID passam a ser editados no painel, guardados criptografados (`integration_settings`) e aplicados ao `config()` no boot e antes de cada job, por cima do .env (apagar no painel volta ao .env). Segredos nunca voltam inteiros pela API (só os 4 últimos caracteres); a auditoria guarda só os nomes das chaves. A chave de navegador sai pela API (`/motorista/catalog`) e o `motorista-web` deixa de depender do build. O acesso de teste por senha continua desligando sozinho quando há ID do cliente, agora também vindo do painel. Teste: `GoogleSettingsTest`; **386 testes verdes**, `pint --test` ok, `typecheck` do `frontend/` e do `motorista-web/` ok.

> **21/12/2026 — Open Graph no portal de notícias e na rádio** (`docs/COMPARTILHAMENTO.md`): a capa da matéria vai para as redes como JPEG 1200×630 (antes ia o arquivo enviado, que podia ser WebP e não aparecer no WhatsApp); vídeos, últimas, estados/cidades do IBGE, nacional, busca, expediente, pauta e privacidade ganharam prévia própria (também no Política); a rádio ganhou prévia por página e por sala (sem "tocando agora" e sem mensagens). Corrigido o portal (`?portal=`) lido no construtor do controller de notícias, que podia vazar entre requisições. **375 testes verdes**, `pint --test` ok; regras do Nginx conferidas com `nginx -t` e simulação de robô e pessoa. Não testado nas redes reais (depende do DNS).

> **20/12/2026 — auditoria de rotas da API** (`docs/AUDITORIA.md`): 1.274 rotas conferidas contra controllers, nomes, parâmetros, autenticação e as chamadas dos 14 frontends. Corrigidos 2 erros 500 (`/eventos/og-img` sempre quebrava; bloquear pessoa inexistente no Messenger) e 22 nomes de rota fora do padrão. Novo `RouteSmokeTest` chama todas as rotas e falha se alguma responder 500. **360 testes verdes.** Pendente: 691 rotas sem teste de comportamento (`docs/ROTAS_SEM_TESTE.md`).

> **19/12/2026 — backend executado de verdade no CI:** `vendor/bin/pint --test` passa (158 arquivos formatados) e `php artisan test` roda inteiro: **358 testes verdes** (1 aviso: o teste do clamd por socket é pulado quando o ambiente não tem socket unix). Foram corrigidas 33 falhas, entre elas: datas comparadas como texto no SQLite (`whereDate` em campanhas e horas trabalhadas), padrões do banco que o model não carregava (`status` de usuário, alerta e horas), `$source` faltando no importador GTFS, materiais do plano de corte perdidos na validação, limites de requisição compartilhados entre relatórios e assistente, demo do ERP deixando vínculos de contas reais, e testes desatualizados. As tabelas abaixo ainda são do levantamento de 09/12.

> **20/12/2026 — conferência do fluxo principal do Ônibus:** cadastro de linhas, empresa operadora, login/operação do motorista e do cobrador e rastreamento rodados de novo: 362 testes verdes no backend (4 novos em `LineRegistrationTest`, que cobrem as rotas de cadastro manual de linhas e variantes, que estavam sem teste), `npm run typecheck` e `npm test` do `frontend/` verdes. Continua pendente o teste de ponta a ponta com credenciais reais do Google OAuth e com o Reverb.

### Situação: fases 1 a 6 + Rádio e Notícias da Quebrada com código escrito — **dependências não instaladas, nada executado**

| Módulo | Backend | Frontend | Testes escritos | Testes executados |
|---|---|---|---|---|
| Arquitetura, diretórios, CLAUDE.md, ADRs | ✓ | ✓ | — | — |
| Banco (22 migrations, 78 tabelas) + seeders | ✓ | — | via feature tests | ✗ (sem vendor) |
| Identidade visual (logo, favicon, ícones PWA, splash, tema claro/escuro) | — | ✓ | — | ícones gerados ✓ |
| Autenticação Google + troca de código + dispositivos | ✓ | ✓ | ✓ | ✗ |
| Cadastro de usuários / perfil / vínculo profissional | ✓ | ✓ | ✓ | ✗ |
| Cadastro de empresas e aprovação de vínculos | ✓ | ✓ | ✓ | ✗ |
| Cadastro de veículos (pedido + aprovação, antiduplicidade) | ✓ | ✓ | ✓ | ✗ |
| Cadastro de linhas (fonte obrigatória + validação) | ✓ | ✓ | ✓ | ✗ |
| Cadastro de horários (calendários DU/SAB/DOM/FER) | ✓ | leitura ✓ / edição via API | parcial | ✗ |
| PWA (manifest, SW, offline, instalação, atualização controlada, IndexedDB) | — | ✓ | frescor ✓ | frescor ✓ |
| Mapa interativo (MapLibre + OSM, agrupamento, frescor) | ✓ | ✓ | ✓ | parcial |
| Rastreamento GPS (sessões, validação, Redis, histórico, WebSocket, offline) | ✓ | ✓ | ✓ | Geo ✓ |
| Painel administrativo + dashboard operacional da frota | ✓ | ✓ | ✓ | ✗ |
| Simulador de veículos (somente DEMO) | ✓ | — | — | ✗ |
| LGPD (exportação, pedido de exclusão, retenção) | ✓ | ✓ | — | ✗ |
| **Tela do motorista: rota + frota da empresa no mapa** | ✓ | ✓ | ✓ | ✗ |
| **Passageiros aguardando nos pontos ("Estou no ponto")** | ✓ | ✓ | ✓ | ✗ |
| **Ocorrências na via (registro parado, confirmação, alerta sonoro, moderação)** | ✓ | ✓ | ✓ | ✗ |
| **Passageiro: todos os ônibus com filtro por empresa/destino** | ✓ | ✓ | ✓ | ✗ |
| **Passageiro: usuários do app a bordo (proporção da capacidade)** | ✓ | ✓ | ✓ | ✗ |
| **Passageiro: próximas partidas de hoje** | ✓ | ✓ | ✓ | ✗ |
| **Passageiro: previsão de chegada ao ponto (ETA)** | ✓ | ✓ | ✓ | geometria ✓ |
| **Empresa: Central de operação (frota, a bordo, mapa)** | ✓ | ✓ | ✓ | ✗ |
| **Empresa ↔ motorista: mensagens e comunicados (motorista só parado)** | ✓ | ✓ | ✓ | ✗ |
| **Check-in/check-out automáticos em rodoviárias** | ✓ | ✓ | ✓ | ✗ |
| **Tempo médio de percurso por linha e período** | ✓ | ✓ | ✓ | ✗ |
| **Ocorrências de todas as empresas no painel + pedido de assistência** | ✓ | ✓ | ✓ | ✗ |
| **Avisos automáticos da empresa na chegada/saída de terminais (motorista e central)** | ✓ | ✓ | ✓ | ✗ |
| **Alertas do passageiro: ônibus de um destino saiu/chegou à rodoviária** | ✓ | ✓ | ✓ | ✗ |
| **Notificações no app + Web Push (VAPID, pendente de chaves)** | ✓ | ✓ | parcial | ✗ |
| **Importador GTFS (linhas, pontos, terminais, trajetos, paradas, calendários, horários)** | ✓ | ✓ | ✓ | ✗ |
| **Painel: terminais e pontos (mapa), sequência de paradas, horários, feriados, importações** | ✓ | ✓ | parcial | ✗ |
| **Feriados nas próximas partidas** | ✓ | ✓ | ✓ | ✗ |
| **Favoritos (linhas e pontos com previsão)** | ✓ | ✓ | ✓ | ✗ |
| **Alerta "ônibus chegando no meu ponto" (ETA)** | ✓ | ✓ | ✓ | ✗ |
| **Código de convite da empresa** | ✓ | ✓ | ✓ | ✗ |
| **LGPD: anonimização de contas; rascunhos de Privacidade e Termos** | ✓ | ✓ | ✓ | ✗ |
| **Rádio web (stream, AzuraCast Now Playing, programação, player persistente)** | ✓ | ✓ | ✓ | ✗ |
| **CI (GitHub Actions)** | ✓ | ✓ | — | — |
| **Fase 3 — Rede dos profissionais: conversas diretas, grupos (empresa, canal oficial, linha, terminal, cidade)** | ✓ | ✓ | ✓ | ✗ |
| **Fase 3 — Áudio (até 2 min), fotos, vídeos e documentos; arquivos privados com URL assinada** | ✓ | ✓ | ✓ | ✗ |
| **Fase 3 — Denúncias, bloqueio, moderação e suspensão** | ✓ | ✓ | ✓ | ✗ |
| **Fase 3 — Fotos em ocorrências (só parado; visíveis para moderação e empresas)** | ✓ | ✓ | — | ✗ |
| **Fase 3 — Chamadas WebRTC** | config STUN/TURN ✓ | — | — | ✗ |
| **Fase 4 — Anunciantes, planos (preço definido no painel), campanhas, peças, análise** | ✓ | ✓ | ✓ | ✗ |
| **Fase 4 — Cobrança Pix/boleto/cartão (Asaas; sandbox fora de produção), webhook, faturas** | ✓ | ✓ | ✓ | ✗ |
| **Fase 4 — Veiculação: espaços, segmentação por cidade/linha, limite por hora, relatórios (CTR)** | ✓ | ✓ | ✓ | ✗ |
| **Fase 4 — Google AdSense como complemento, só com consentimento de cookies** | ✓ | ✓ | ✓ | ✗ |
| **Fase 5 — Lojas da Quebrada: destaques, lojas próximas, ofertas e cupons locais; config no painel** | ✓ | ✓ | — | ✗ |
| **Fase 6 — Rastreadores físicos (token por aparelho, só em operação ativa)** | ✓ | ✓ | ✓ | ✗ |
| **Fase 6 — App nativo Capacitor com GPS em segundo plano (ponte no PWA)** | — | ✓ (projeto base) | — | ✗ (não compilado) |
| **Rádio da Quebrada — integração AzuraCast (programação, locutores, músicas, controle)** | ✓ | ✓ painel | ✓ (HTTP simulado) | ✗ |
| **Rádio — containers AzuraCast, vigia, reinício automático e backup** | ✓ scripts | — | ✓ (reinício) | ✗ (não instalado) |
| **Rádio — site radio.daquebrada.app.br (player, programação, pedidos)** | ✓ | ✓ (`radio-web/`) | ✓ | ✗ |
| **Rádio — câmera do estúdio (janela de vídeo do locutor no topo do site; YouTube/Vimeo/Facebook pela lista fechada ou HLS/MP4 próprio, sem som)** | ✓ | ✓ (`radio-web/`, painel Rádio web) | ✓ | ✗ (falta testar com a live real) |
| **Rádio — salas de bate-papo públicas com moderação** | ✓ | ✓ | ✓ | ✗ |
| **Notícias — redação (repórter/editor, revisão, agendamento, errata, editorias, pautas)** | ✓ | ✓ painel | ✓ | ✗ |
| **Notícias — portal noticias.daquebrada.app.br (capa, matéria, editorias, busca, pauta, RSS, prévia social)** | ✓ | ✓ (`news-web/`) | ✓ | ✗ |
| **Notícias — vídeos YouTube/Facebook (link ou iframe), carrossel de destaques, faixa e página de vídeos** | ✓ | ✓ | ✓ | ✗ |
| **Notícias — assistente Gemini (conta Google do jornalista ou chave própria; pesquisa com fontes, rascunho, títulos, revisão, checagem)** | ✓ | ✓ | ✓ (HTTP simulado) | ✗ |
| **Reuniões da redação — Google Meet via Google Agenda, convites, aviso no painel, ata com versão, tarefas, resumo com Gemini** | ✓ | ✓ | ✓ (HTTP simulado) | ✗ |

### Verificação do frontend sem dependências
O `tsc` 7 já presente no ambiente foi usado para checar o frontend: **nenhum erro de sintaxe** e nenhum erro de tipo atribuível ao nosso código, além dos causados pela ausência de `node_modules`. Dois ajustes reais foram corrigidos.

### Próximos passos imediatos
1. `composer install` e `npm install` (Packagist estava **bloqueado** pela rede deste ambiente; npm acessível).
2. `php artisan test`, `npm run typecheck`, `npm test`, `npm run build` — corrigir o que aparecer.
3. ~~Validar migrations em PostgreSQL~~ — feito em 19/12/2026 no PostgreSQL 16: `migrate --seed`, `migrate:fresh --seed` e `migrate:rollback` sem erro. A suíte rodada contra o PostgreSQL mostrou 14 testes que só falhavam lá, corrigidos: `FOR UPDATE` junto com `max()` (versão do projeto e do orçamento agora travam a linha do projeto), colunas de situação curtas demais (migração 000071) e sentidos da linha sem `ORDER BY`. As 32 falhas que restam acontecem igual no SQLite e não têm relação com o banco.
4. Configurar Google OAuth e Reverb; testar login e WebSocket de ponta a ponta.

### Adiantado da Fase 2 (pedido em 09/12/2026)
Pontos de parada e sequência por sentido, contagem anônima de passageiros aguardando, Central de Ocorrências (motoristas, cobradores e fiscais; registro e confirmação só com o veículo parado; alerta sonoro na rota; moderação; expiração automática).

Central de operação da empresa (pedido em 09/12/2026): frota, mensagens com motoristas, rodoviárias, tempos de percurso e ocorrências de todas as empresas.

Também adiantados (pedido em 09/12/2026): catálogo público de ônibus, "Estou neste ônibus", próximas partidas e previsão de chegada (modelo inicial por distância no itinerário).

### Decisões tomadas
Ver `docs/ARQUITETURA.md` (ADR-001 a ADR-006).

### Pendências
Ver `docs/PENDENCIAS.md`.

### Ainda não construído
- **Chamadas de voz/vídeo WebRTC**: só a configuração STUN/TURN existe; falta a sinalização e a interface (exige servidor TURN próprio).
- **Login unificado com o Marketplace**: depende de o Marketplace oferecer OAuth/OpenID.
- **Google Ad Manager** (além do AdSense) e relatórios de faturamento por região.
- Aviso por horário programado (exige escala de viagens); polígono de terminal; ETA com histórico.
- Projetos `android/` e `ios/` gerados, ícones nativos e publicação nas lojas.

### Verificação feita nesta entrega
`php -l` em 245 arquivos PHP (0 erros), auditoria de imports/rotas (`scripts/audit-imports.mjs`: 245 PHP, 140 TS nos três sites, 384 imports, OK) e `tsc` sem erros atribuíveis ao código (só os causados pela falta de `node_modules`). **Nenhum teste foi executado.**

### Imóveis da Quebrada (imoveis.daquebrada.app.br) — estrutura pronta, não executada
- Backend: migração 000026, domínio `RealEstate` (anúncios, moderação, busca com filtros/facetas/mapa, contatos, favoritos, denúncias), conversão de fotos para WebP (GD nativo, 480/960/1600 px, sem metadados, original descartado), comandos `imoveis:webp` e `media:webp`, testes `RealEstateTest`.
- Frontend novo `imoveis-web/`: capa com busca, resultados lista + mapa, página do imóvel com galeria, painel do anunciante com envio de fotos, favoritos, Messenger e menu do ecossistema. Moderação em Administração → Imóveis.
- Documentação: `docs/IMOVEIS_DA_QUEBRADA.md`.

### Gambiras da Quebrada (gambiras.daquebrada.app.br) — estrutura pronta, não executada
- Backend: migração 000027, domínio `Gambiras` (anúncios com regras de conteúdo, análise por risco, fotos WebP, chat por anúncio com proposta e troca, avaliações, denúncias, moderação), seed de categorias, testes `GambirasTest`.
- Frontend novo `gambiras-web/`. Moderação em Administração → Gambiras. Documentação: `docs/GAMBIRAS_DA_QUEBRADA.md`.

### Carangos da Quebrada (carangos.daquebrada.app.br) — estrutura pronta, não executada
- Backend: migração 000028, domínio `Carangos` (particulares e revendas com CNPJ conferido, anúncios com ficha técnica, histórico declarado, regras de conteúdo, análise por risco com mediana de preço do próprio portal e placa repetida, fotos WebP, contatos com proposta/troca/financiamento, WhatsApp sem expor número, comparação, FIPE opcional não testada, moderação), seed de marcas, testes `CarangosTest`.
- Frontend novo `carangos-web/`. Moderação em Administração → Carangos. Documentação: `docs/CARANGOS_DA_QUEBRADA.md`.
- Agenda dos Antigos (migração 000029): feed de eventos de carros antigos com moderação, "Vou", novidades com aviso em tempo real, cancelamento visível, .ics e Open Graph; testes `CarangosEventsTest`.

### Cultura da Quebrada (cultura.daquebrada.app.br) — estrutura pronta, não executada
- Backend: migração 000030, domínio `Culture` (participante 16+, perfil de artista, links e players, posts, curtidas, comentários, seguir, feed, grupos com moderação própria, agenda de shows, pedidos de orçamento, denúncias com cópia, projetos de incentivo com assessoria e planos no banco), papel `culture_advisor`, testes `CulturaTest`.
- Frontend novo `cultura-web/`. Moderação e assessoria em Administração → Cultura. Documentação: `docs/CULTURA_DA_QUEBRADA.md`.
- IBGE e mapa (migração 000032): comando `geo:ibge` (estados, municípios e centros pela API oficial; **não testado contra a API real**), endpoints `/geo/states`, seletor Estado › Cidade com todos os municípios, localização do agente com consentimento e painel `/admin/cultura/mapa` (cluster, indicadores, CSV sem contato). Testes `IbgeImportTest` e novo caso em `CulturaTest`.
- Notícias da cultura (migração 000033): fontes RSS/Atom de sites oficiais cadastradas no painel `/admin/cultura/noticias` (testar antes de salvar, filtros por palavra, moderação), coleta `cultura:news` com proteção contra SSRF, página `/noticias` e bloco na home. Testes `CulturaNewsTest` (feeds simulados; **nenhum site real testado**).
- Currículo estilo LinkedIn e compartilhamento (migração 000034): trajetória, formação, cursos/certificados, prêmios/reconhecimentos e editais com selo "conferido" pela equipe; editor `/painel/curriculo`; cartão Open Graph JPEG 1200×630 por perfil, prévias de post e grupo, botões WhatsApp/Facebook. Testes `CulturaResumeTest`. **Não testado nas redes reais.**

### Profissionais da Quebrada (profissionais.daquebrada.app.br)
- Marketplace de serviços de todas as áreas: pedido de orçamento com até N propostas, pedido direto, contato pelo perfil (conversa do marketplace e WhatsApp opcional), serviços com preço fixo e agenda online. Sem intermediação de pagamento.
- Selo de documento (CPF/CNPJ conferido, foto privada apagada após a decisão), registro em conselho obrigatório para serviços regulamentados, avaliações só de quem contratou e concluiu, portfólio, denúncias e moderação.
- Cobrança pronta e desligada (planos, créditos por pedido, destaque pago "Patrocinado"), com valores só no painel e ativação manual auditada.
- Backend: domínio `Pros`, migração 000035, `ProsSeeder`, controllers `Profissionais/*` e `Admin/ProsAdminController`. Frontend novo `profissionais-web/` (porta 5180) e telas no painel administrativo. Documentação: `docs/PROFISSIONAIS_DA_QUEBRADA.md`.
- **Não executado e sem testes automatizados** (decisão do responsável). Verificado só com `php -l`, `tsc` e a auditoria de imports.
- Localização IBGE + GPS (migração 000036): códigos IBGE de UF e município no formulário, GPS do profissional e do pedido (oculto, ~110 m), sugestão de município pelo GPS (`/geo/nearest`), distância real no aviso de pedidos e busca "Perto de mim". Não testado.
- "Estou disponível" (migração 000037): aviso obrigatório de localização, faixa verde fixa enquanto disponível, posição ao vivo a cada 60 s/150 m, "Disponível agora" na busca e no perfil, expiração automática (10 min sem posição, 12 h). Não testado em celulares.
- Contato no perfil (migração 000038): botão público "Chamar no WhatsApp" (redireciona pelo servidor para wa.me, conta cliques), redes sociais em lista fechada com host validado, e Messenger da Daquebrada no padrão LinkedIn (Conectar → Aceitar → Mensagem). Não testado.
- Mapa "Online agora": página pública `/mapa` (ponto ~1 km, filtros IBGE, perto de mim com raio, atualização 30 s) e painel `/admin/profissionais/online` (ponto ao vivo, sinal, números do dia, cartão no Painel). Depende de `npm install` (maplibre-gl no profissionais-web) e de `VITE_MAP_STYLE_URL` em produção. Não testado.
- Situação online / em atendimento / off-line (migração 000039) e busca `/por-cidade` em blocos com bolinhas verde, amarela e vermelha; botão "Em atendimento" na faixa de disponibilidade. Não testado.
- Mapa público com as 3 situações (online, indisponível, off-line), filtros por situação e abas Mapa/Lista no celular. Não testado.
- Currículo do profissional (migração 000040): certificados com foto e conferência pela moderação, vida profissional e linha do tempo com cada serviço confirmado pelo cliente e marcos. Não testado.
- Cursos da Quebrada (migração 000041): site próprio cursos.daquebrada.app.br (`cursos-web/`), página do curso com aulas do YouTube/Facebook por iframe, progresso do aluno e administração `/admin/cursos`. Não testado.
- Site `cursos-web/` (9º frontend): vitrine, curso, meus cursos, login Google, Messenger, prévia de link; redirecionamento dos endereços antigos do Profissionais. Depende de DNS, certificado, `.env` e `npm install`. Não testado.
- Aulas com conteúdo escrito no projeto (migração 000042) e vídeos de YouTube, Facebook, Instagram, TikTok, Vimeo, Dailymotion e Google Drive (vídeo principal opcional + vídeos no texto). Não testado.
- **Eventos da Quebrada** (migração 000043, `eventos-web/`, 10º frontend): coberturas com reportagem, vídeo e galeria WebP em lote; agenda com flyer e ingresso; parceiros fotógrafos/produtores com revisão; curtir, comentar, Me achei!, baixar com marca d'água e remoção imediata (LGPD); moderação em `/admin/eventos`. Não testado.
- **Política da Quebrada** (migração 000044, `politica-web/`, 11º frontend): portal de notícias com `?portal=politica`, editorias próprias, filtros do IBGE (estado → cidade → esfera), páginas por estado/cidade/nacional e "Sua região". Não testado.
- Notícias da Quebrada com os mesmos filtros do IBGE (estado → cidade → esfera, páginas por estado/cidade/Brasil, "Sua quebrada" nacional, redirecionamento de `/regiao/{id}`). Não testado.
- **Motorista da Quebrada** (migração 000045, `motorista-web/`, 12º frontend): corridas de carro, moto, entregas, carro grande e fretes; radar de motoristas disponíveis, cada motorista com a própria tabela de preço, escolha do motorista pelo passageiro, PIN para iniciar, chat, acompanhamento compartilhado, avaliação, pagamento direto ao motorista (dinheiro, Pix, maquininha), estrutura de Mercado Pago por motorista (checkout desligado), promoções com lojistas (cupom e desconto com adesão), cadastro com documentos e aprovação no painel, radar da equipe. Não testado; Google Maps e Mercado Pago dependem de chaves no `.env`.
- **App Android do Motorista** (`motorista-app/`, React Native + Expo SDK 58): passageiro, motorista e conta com as mesmas funções do site; login Google pelo navegador do sistema (`?app=motorista_app`). Não instalado, não compilado, sem APK gerado: depende de `npm install` e de EAS Build ou Android SDK (ver `motorista-app/README.md`).
- **Banco padrão PostgreSQL** (ADR-061, migração 000046): `.env.example`, Docker, deploy (`pg_dump`/`pg_restore`), saúde do sistema e documentação; SQL do código ajustado para o PostgreSQL e busca sem diferenciar acentos (`unaccent`). Migrações ainda não executadas (dependem do Composer).
- **Auditoria código × banco** (`docs/AUDITORIA_BANCO.md`, `scripts/audit-db.py`): 189 tabelas, 375 FKs e 155 models conferidos; corrigidos `rides.delivery` (json → text por ser criptografado), limite de precisão do GPS (smallint do PostgreSQL) e busca de e-mail no login sem diferenciar maiúsculas.
- **Auditoria do banco na Saúde do Sistema** (ADR-062): aba Banco de dados, comando `db:audit` (diário 04:45 e no deploy), verificação na Visão geral, registro no log e migração 000047 (índices das chaves estrangeiras no PostgreSQL). Não executado (depende do Composer).
- **Saúde do Sistema no Docker** (dez/2026): agente 1.1 também roda como container (`health-agent` + `docker-proxy` só leitura no `docker-compose.yml`, funciona no Docker Desktop do Windows); manda logs de todos os containers, uso de disco do Docker e o journal da VPS. Aba Containers com CPU/memória por container, disco do Docker e "Ver log"; aba Logs agrupada (Laravel, arquivos, containers, sistema) com modo ao vivo. Testado com `php artisan test` e um Docker simulado; falta ligar na máquina com Docker real.
- **Marceneiros da Quebrada — fase 1** (ADR-063, migrações 000048–000050, `marceneiro-web/`, 13º frontend, porta 5185): banco completo de todas as fases (tabelas `mc_*`), multiempresa com papéis e permissões, vitrine, busca com filtros (cidade IBGE, bairro, especialidade, tipo, nota, preço, “perto de mim”), portfólio com fotos WebP e vídeos, pedidos de orçamento com funil, CRM, agenda de visitas técnicas, conversa, equipe por convite, avaliações, painel do superadmin (indicadores, moderação, regras comerciais, planos, especialidades). Frontend: `tsc` e `vite build` ok. Backend: não executado (sem Composer aqui). Fases 2–6 (IA, motor paramétrico, 3D, plano de corte, orçamento, Mercado Pago, ERP) ainda não implementadas — ver `docs/MARCENEIROS_DA_QUEBRADA.md`.
- **Marceneiros da Quebrada — fase 2** (ADR-064): motor paramétrico (balcão, aéreo, guarda-roupa, estante) com testes de projetos de referência — **executados aqui**: `php scripts/marcenaria-selftest.php` → 23 ok; interpretação da descrição por regras e por IA (Gemini da pessoa) com trava anti-invenção; projetos com versões, requisitos com origem/confiança/validação, geração, estados e validação técnica; editor de módulos, 3D (Three.js) e vista frontal no painel; assistente público e “Meus projetos” para o cliente. Camada Laravel (rotas, gravação, seeders) não executada (sem Composer).
- **Marceneiros da Quebrada — fase 3** (ADR-065, migração 000051): plano de corte MaxRects e guilhotina (serra, refilo, veio, retalhos, sequência de cortes), sobras viram retalhos ao finalizar, lista de materiais com custo do catálogo, manual de montagem pelo grafo, etiquetas com QR, impressão/PDF pelo navegador, catálogo da marcenaria (chapas, fitas, ferragens ligadas ao motor, preços) e liberação de documentos com checksum só após validação. Motores executados aqui: `php scripts/marcenaria-selftest.php` → 35 ok (7 casos de corte, 5 de manual/BOM). Camada Laravel não executada (sem Composer).
- **Marceneiros da Quebrada — fase 4** (ADR-066): orçamento (materiais + serviços + indiretos + margem + desconto + imposto, comissão informada), envio após validação, aceite pelo cliente com endereço, pedido, Kanban de vendas, Mercado Pago marketplace (OAuth da marcenaria, Checkout Pro com marketplace_fee, webhook com assinatura e consulta à API, estorno), baixa manual opcional, garantia legal na conclusão e avaliação. Motores executados aqui: 41 ok no self-test (6 casos novos: contas do orçamento, mínimo de comissão, item sem preço, transições, assinatura do webhook). Integração com o Mercado Pago **não testada** (checkout desligado por padrão); camada Laravel não executada.
- **Marceneiros da Quebrada — gestão e fluxo do cliente** (ADR-067, migração 000052): Kanban de produção, estoque com baixa automática, contas a pagar/receber, fluxo de caixa, rentabilidade e desperdício, garantias; agendamento de montagem, anexos privados (foto, áudio, vídeo, PDF), aprovação formal de alterações, estados “Aguardando aprovação” e “Em acabamento”; dados pessoais removidos antes da IA; backup diário (pg_dump + arquivos privados, systemd). Self-test 44 ok. `tests/Feature/MarcenariaFlowTest.php` escrito para rodar no servidor; camada Laravel não executada aqui.
- **Marceneiros da Quebrada — fornecedores, projetos digitais e planos** (ADR-068, migração 000053): área do fornecedor com aprovação, cotação a partir da lista de materiais com comparação (motor `RfqComparator`), compra → conta a pagar → estoque; loja de projetos prontos com pacote congelado, arquivos privados e link assinado de 10 min; planos pagos ativados pela equipe com vencimento automático; abas novas no painel do superadmin. Self-test 48 ok; 3 testes de integração novos em `MarcenariaFlowTest` (rodar no servidor).
- **Marceneiros da Quebrada — publicidade e WhatsApp preparado** (ADR-069, migração 000054): espaços `marceneiro_banner` e `marceneiro_fornecedores` no sistema de anúncios; consentimento de WhatsApp, fila e agendador prontos com conector não configurado (nenhum envio). Self-test 49 ok; 2 testes de integração novos.
- **Marceneiros da Quebrada — cobrança de segundo nível (liberada)** (ADR-070, migração 000055): 8 serviços com regra desligada e sem preço, uso medido, carteira pré-paga, repasse ao cliente pelo orçamento; telas no superadmin (Cobranças) e no painel (Consumo). Self-test 51 ok; 3 testes de integração novos.
- **Marceneiros da Quebrada — prontidão e integrações opcionais** (ADR-071, migração 000056): tela de prontidão; antivírus (clamd, protocolo testado), S3 nos arquivos privados, WhatsApp Cloud API, recarga/planos pelo Mercado Pago da plataforma, AdSense com consentimento, chamadas de voz/vídeo (WebRTC + coturn). Tudo desligado sem credencial; self-test 55 ok; 3 testes de integração novos.
- **Marceneiros da Quebrada — tutorial com balões** (ADR-072, migração 000057): 9 roteiros (cliente, marceneiro, fornecedor), aparecem na primeira visita de cada tela, progresso salvo na conta, botão “?” para rever. Conferido no navegador (celular e computador) com a API simulada.
- **Marceneiros — ERP/PDV Fase 1** (ADR-073, migração 000058): filiais e depósitos, perfis de acesso sob medida (sem escalada de privilégio), módulos por plano (desligado = tudo liberado), menu agrupado e recolhível, paleta Ctrl+K, painel executivo com gráficos e CSV. Motor `Kpi` testado aqui (59 casos ok); `ErpFoundationTest` escrito para rodar no servidor. Telas conferidas no navegador (claro, escuro, celular) com API simulada.
- **Marceneiros — ERP/PDV Fase 2A** (ADR-074, migração 000059): PDV em tela cheia (toque, teclado, leitor USB, câmera, balança, peça cortada com fita, sobras, cupom sem valor fiscal 58/80 mm), produtos e tabelas de preço com importação CSV, caixa com turnos, sangria/suprimento/transferência e fechamento por cédula, pagamento misto e a prazo, fila de corte do balcão e venda sem internet com sincronização idempotente. Motores `PosPricing`, `CashCount`, `Barcode`, `Installments` testados aqui (66 casos ok) e espelho TS conferido; `ErpPosTest` escrito para o servidor. Telas conferidas no navegador com API simulada.
- **Marceneiros — ERP/PDV Fase 5B** (ADR-079, migração 000064): proposta com link público protegido (aprovar, pedir alteração, recusar) e registro imutável da decisão (versão, hora, nome, documento mascarado, IP, hash do conteúdo), cronograma de pagamento por etapa ligado ao pedido, conversões (pedido, OP, contas a receber, reserva de chapas, compras), contratos por modelo (revisão jurídica registrada, aceite eletrônico simples) e fiscal preparado e desligado (certificado A1 criptografado, regras do contador versionadas, pré-nota conferida; emissão bloqueada). Motores `Proposal`, `ContractText`, `FiscalCheck` testados aqui (83 casos ok no total); `ErpProposalTest` escrito para o servidor. Telas conferidas com API simulada (proposta pública no celular).
- **Marceneiros — ERP/PDV Fase 6A** (ADR-080, migração 000065): veículos e equipes, agenda de entregas e montagens a partir do pedido, roteiro do dia, volumes com etiqueta VOL-, checklists, app do montador no celular (manual, projeto, peças, ferragens, fotos, assinatura, termo com código), ocorrências, pedido acompanhando; assistência técnica (chamado do cliente com fotos, sugestão de garantia, especificação original, reposição RP-, visita técnica, custos sem estimativa, cobrança fora da garantia, nota do cliente). Motores `RoutePlan` e `AfterSales` testados aqui (85 casos ok no total); `ErpLogisticsTest` escrito para o servidor. Telas conferidas com API simulada (montador e cliente no celular).
- **Marceneiros — ERP/PDV Fase 6B** (ADR-081, migração 000066): pessoas (fichas de colaboradores e terceirizados, horas por projeto e etapa com aprovação e reflexo no custeio, produtividade, bonificações e reembolsos lançados no financeiro, documentos e treinamentos com validade, agenda, histórico e conferência da folha em CSV) e portal do cliente (`/meu-portal`: pendências, parcelas, fabricação, entregas, aceite de contrato pela conta, manual de montagem, garantia, assistência, orçamentos e projetos). Motor `Workforce` testado aqui (88 casos ok no total); `ErpWorkforceTest` escrito para o servidor. Telas conferidas com API simulada (minhas horas e portal no celular).
- **Marceneiros — ERP/PDV Fase 7A** (ADR-082, migração 000067): assistente do ERP com 13 ferramentas fechadas de leitura (regras ou Gemini da própria pessoa só para escolher a consulta; números montados no servidor; permissão por ferramenta; auditoria) e avisos automáticos (caixa de avisos com sino, 11 avisos por evento e por data, configuráveis, sem repetição). Motor `AssistantRouter` testado aqui com as perguntas da seção 32 (91 casos ok no total); `ErpAssistantTest` escrito para o servidor. Telas conferidas com API simulada.
- **Marceneiros — ERP/PDV Fase 7B** (ADR-083): 29 relatórios gerenciais (vendas, financeiro, estoque, chapas, produção, pós-venda) por permissão, sem cálculo paralelo, com exportação Excel (.xlsx próprio, conferido no LibreOffice e no openpyxl), CSV e PDF pela página de impressão. Motores `Report`/`Xlsx` testados aqui (94 casos ok no total); `ErpReportsTest` escrito para o servidor (roda os 29 relatórios).
- **Marceneiros — ERP/PDV Fase 8** (ADR-084, migração 000068): empresa demonstrativa (`php artisan marceneiro:demo`, pelos serviços reais, sem pagamento real nem fiscal, contas reais ligadas por papel), bateria `scripts/erp-bateria.sh`, auditoria de isolamento (333 métodos, 0 achados), auditoria das 47 seções (`AUDITORIA_ERP.md`), manual por função, roteiro de homologação e comentários internos em projetos/ordens. **Os testes Laravel (14 suítes do ERP, incluindo o ponta a ponta com a demo) estão escritos e precisam rodar no servidor.**
- **Marceneiros — lacunas da auditoria do ERP** (ADR-085, migração 000069): importação de produtos por Excel (.xlsx) com leitor próprio (sem biblioteca, com trava contra XXE), superadmin com uso por empresa, log de segurança e suporte, e chamados de suporte da marcenaria para a plataforma. Leitor testado aqui (95 casos ok no total); `ErpSupportTest` escrito para o servidor.
- **WhatsApp CRM com IA** (ADR-086, `whatsapp-crm/` em Python + painel `/atendimento`): até 4 atendentes num número, robô com dados reais (ônibus, pedidos do Marceneiros com telefone conferido, Jornal, dúvidas frequentes), IA opcional só para entender, fila com distribuição, funil, notas, indicadores e auditoria. Conexão por QR code (não oficial, risco de bloqueio). 13 testes Python verdes e painel testado no navegador com o simulador; **conexão real com o WhatsApp não testada** aqui.
- **Mecânicos da Quebrada** (ADR-102, `mecanicos-web/` em mecanicos.daquebrada.app.br): oficinas no mapa, avaliações, agendamento e painéis. Pronto no código; falta publicar e ligar as chaves do Google.
- **TV da Quebrada na Roku** (ADR-104, `tv-roku/`): app para televisores Roku. Pronto no código; falta aparelho real, vídeos em MP4 ou HLS e envio à loja.
- **TV da Quebrada** (ADR-103, `tv-web/` em tv.daquebrada.app.br): canais, programas, grade, ao vivo e painel. Pronto no código; falta publicar e testar com o YouTube real.
- **Botecos da Quebrada** (ADR-100, `botecos-web/` em botecos.daquebrada.app.br): guia gastronômico e concurso com jurados. Pronto no código; falta publicar.
- **Barbeiros da Quebrada** (ADR-088, `barbeiros-web/` em barbeiros.daquebrada.app.br): marketplace de barbearias com busca por perto, agendamento com o barbeiro, fila pelo celular, sinal pelo Mercado Pago da própria barbearia (desligado até testar em sandbox), avaliações e feed de cortes; painel com agenda, fila, caixa e comissão, clientes e campanhas com aceite; loja de produtos masculinos pela Nuvemshop; superadmin com moderação. Motores testados aqui e site percorrido com API simulada; `BarbeirosTest` (8) escrito para o servidor; **Mercado Pago e Nuvemshop não testados com credenciais reais**.
- **Site central daquebrada.app.br** (ADR-087, `hub-web/`): site institucional em páginas (Início, Sobre, Serviços por área, Uma conta para tudo) e **login central** (entra uma vez e abre qualquer site já conectado; sair de todos de uma vez). Testado no navegador (computador e celular) com API simulada; `HubLoginTest` escrito para o servidor.
- **Marceneiros — ERP/PDV Fase 5A** (ADR-078, migração 000063): financeiro completo sobre os títulos existentes (plano de contas, centros de custo, contas e saldos, baixa parcial, estorno sem exclusão, recorrências, renegociação, inadimplência, fluxo e projeção, DRE por competência e caixa, comissões), conciliação OFX/CSV/Mercado Pago (relatório de dinheiro liberado, documentação consultada) e custeio previsto × realizado por projeto com margem e markup separados. Motores `Finance`, `StatementParser`, `ProjectCost` testados aqui (80 casos ok no total); `ErpFinanceTest` escrito para o servidor. Telas conferidas com API simulada.
- **Marceneiros — ERP/PDV Fase 4** (ADR-077, migração 000062): PCP com etapas configuráveis, liberação só com validação técnica, apontamento (tempo, checklist, fotos), programação por capacidade finita com Gantt, calendário e capacidade; MRP integrado ao plano de corte e às ferragens do projeto; máquinas com manutenção preventiva/corretiva; qualidade com inspeções, não conformidades, retrabalho e custo do erro; rastreio por peça com QR. Motores `Scheduler`, `Mrp`, `ShopFloor` testados aqui (75 casos ok no total); `ErpPcpTest` escrito para o servidor. Telas conferidas no navegador com API simulada (computador e celular).
- **Marceneiros — ERP/PDV Fase 3** (ADR-076, migração 000061): chapas individuais com etiqueta, reserva exclusiva por projeto e histórico; sobras com custo proporcional à área (sem custo em dobro), condição, anúncio na vitrine e venda no PDV pelo código; inventário com ajuste; fornecedores, pedidos de compra com aprovação, recebimento parcial pelo pedido ou XML da NF-e (seguro contra XXE), contas a pagar, devolução, avaliação e sugestão de compra. Motores `SheetCosting`, `PurchaseNeeds`, `NfeParser` testados aqui (71 casos ok no total); `ErpStockPurchasingTest` escrito para o servidor. Telas conferidas no navegador com API simulada.
- **Marceneiros — ERP/PDV Fase 2B** (ADR-075, migração 000060): Pix QR e maquininha Point do Mercado Pago no PDV pela API de Orders (documentação oficial consultada; confirmação só pela notificação + consulta; estorno no cancelamento; **desligado** até teste real), trocas e devoluções parciais com crédito do cliente e vale-compra, cupom por e-mail, CRM com funis Kanban e atividades, ficha 360° do cliente PF/PJ. Regras do Mercado Pago testadas aqui (68 casos ok no total); `ErpCommercialTest` escrito para o servidor, com a API do Mercado Pago simulada. Telas conferidas no navegador com API simulada.

# Parte 2 — Regras do projeto

<!-- fonte: CLAUDE.md -->
## CLAUDE.md — Regras permanentes do projeto Ônibus da Quebrada

Estas regras valem para qualquer agente ou pessoa que trabalhe neste repositório.

### Stack fixa
- Backend: Laravel 13 (PHP >= 8.3), API REST versionada em `/api/v1`, Sanctum, Socialite (Google), Reverb, Horizon, Redis, PostgreSQL 16+ (padrão do projeto, ADR-061; SQL portável, testes em SQLite).
- Frontend: React + TypeScript + Vite + Tailwind CSS v4 + React Router + TanStack Query + Zustand + Lucide.
- Mapas: OpenStreetMap + MapLibre GL JS. Roteamento: OSRM (pendente).

### Arquitetura
- Código de negócio vive em `backend/app/Domains/<Domínio>/{Models,Services,Events,Enums,Support}`.
- Integrações externas vivem em `backend/app/Integrations/<Provedor>` e são acessadas por interfaces.
- Controllers HTTP ficam em `backend/app/Http/Controllers/Api/V1/{Public,Auth,Operational,Admin,Network,Advertising}` e são finos.
- Frontend organizado por módulo em `frontend/src/modules/<módulo>`. O site da rádio fica em `radio-web/`, o portal de notícias em `news-web/` e o portal de imóveis em `imoveis-web/`, os classificados em `gambiras-web/`, o portal de veículos em `carangos-web/`, a rede da cultura em `cultura-web/` o marketplace de serviços em `profissionais-web/`, os cursos em vídeo em `cursos-web/`, as coberturas de festas em `eventos-web/` o portal de política em `politica-web/` o guia gastronômico em `botecos-web/` as oficinas mecânicas em `mecanicos-web/` o delivery em `delivery-web/` a TV em `tv-web/` (visual próprio de televisão), o app da TV para Roku em `tv-roku/` e o app de corridas em `motorista-web/` (mesma API e mesmo design; o Eventos em versão noturna; o Política é o portal de notícias com `?portal=politica` e filtros do IBGE). As pastas `messenger/` e o arquivo `ecosystem.ts` são idênticos nos treze frontends; a pasta `src/marketing/` é idêntica nos 19 sites web; `LessonContent.tsx` é idêntico em cursos-web, eventos-web e no admin. Veículos e imóveis não entram no Gambiras; peças e acessórios não entram no Carangos. No Carangos, a placa completa nunca é pública (só o final) e nenhuma taxa de juros ou preço de referência é inventado: FIPE só vem da integração configurada, e o simulador usa a taxa informada por quem simula. `news-web/src/components/Markdown.tsx` e `frontend/src/modules/news/Markdown.tsx` devem ficar idênticos.
- O AzuraCast é um sistema externo em containers próprios: integrar só pela API (`app/Integrations/AzuraCast`), nunca editar o banco dele.

### Regras invioláveis
1. **Nunca inventar dados oficiais de transporte** (linhas, itinerários, horários, tarifas). Dados oficiais só entram por importação com `source`, `source_updated_at` e `validation_status`.
2. **Dados de demonstração** sempre com `is_demo = true`, prefixo `DEMO-` e selo visual "DEMONSTRAÇÃO". O simulador recusa rodar em produção.
3. **Privacidade (LGPD):** localização do profissional só é coletada durante `operational_sessions` ativas. O mapa público mostra o **veículo**, nunca o nome/foto/contato do motorista ou cobrador.
4. **Nunca apresentar posição antiga como tempo real.** Toda posição exibida carrega `recorded_at` e um estado: `live`, `delayed`, `stale`, `offline_replay`.
5. **Sem publicidade e sem chat na tela de condução.** A tela operacional exige o mínimo de toques.
6. **PWA não rastreia em segundo plano.** Não fingir que o Service Worker obtém GPS. Alertar o profissional quando o rastreamento parar. Só o app nativo (`mobile/`, Capacitor) coleta com a tela bloqueada, e somente durante a operação iniciada. Rastreadores físicos só alimentam uma operação ativa.
13. **Salas da rádio:** sem mensagens privadas, apelido no lugar do nome, filtros de links/contatos, denúncia e moderação. Qualquer mudança que reduza essas proteções precisa de aprovação explícita.
14. **Messenger:** conversa só entre conexões aceitas; idade mínima declarada de 16 anos; 16–17 anos fora da busca, sem convite de adultos e com links/contatos bloqueados; presença (online, de onde, "ouvindo") desligada por padrão e só para conexões; moderação vê apenas o trecho denunciado; nunca na tela de condução. Reduzir qualquer uma dessas proteções exige aprovação explícita.
12. **Publicidade:** sempre identificada ("Patrocinado"/"Publicidade"), passa por análise, nunca na área operacional; AdSense só com consentimento de cookies. Pagamento fictício (sandbox) nunca em produção.
7. Isolamento entre empresas: dados operacionais privados filtrados por `company_id` via policies/escopos; testes cobrem isso.
8. Sem segredos no repositório. Só `.env.example` com valores vazios ou marcados `CHANGE_ME`.
9. Integração externa só é "concluída" depois de testada com credenciais reais. Até lá: estrutura + teste simulado + entrada em `docs/PENDENCIAS.md`.
10. Não modificar o Marketplace Lojas da Quebrada nem compartilhar banco com ele. Única exceção, aprovada por Jones em 21/12/2026: o botão "Entrar com Daquebrada" e o vínculo de conta (ADR-090), com backup antes e OK dele para publicar.
11. Valores comerciais (planos, preços) vêm do banco/painel, nunca do código.

### Convenções
- Tabelas e colunas em inglês, `snake_case`; textos de interface em português do Brasil.
- Rotas nomeadas `api.v1.<area>.<recurso>.<ação>`.
- Toda rota criada tem controller implementado e teste.
- Ao terminar um módulo: rodar `php artisan test` e `npm run typecheck && npm test`; atualizar `PROJECT_STATUS.md`.
- Ao terminar uma fase: auditoria de nomes, namespaces, imports, rotas, banco e segurança, registrada em `docs/AUDITORIA.md`.
- Pedir autorização apenas para operações destrutivas, custos externos, credenciais ou mudanças em sistemas existentes.

15. Cultura da Quebrada: rede para 16+ (faixa de idade declarada); cachê, pedido de show e projeto de edital só para 18+. O cachê é sempre o valor informado pelo artista ("a partir de"), nunca calculado pelo sistema; preços dos planos de assessoria só no banco. Links e players só de plataformas da lista fechada; players carregam ao tocar (YouTube no modo sem cookies). Leis e editais citados no guia precisam do aviso de conferir o edital vigente; não prometer aprovação. Denúncia guarda cópia do conteúdo; bloqueios do ecossistema valem na rede. Localização do agente só com consentimento, arredondada (~1 km), visível só no painel administrativo, nunca na API pública nem na planilha. Estados e municípios vêm do IBGE (`geo:ibge`); municípios novos entram inativos para Ônibus e portais. Notícias da cultura só de feeds de sites oficiais (lista de domínios em config), cadastrados pela equipe: guardar título, resumo curto e link com a fonte, nunca a matéria inteira; não pré-cadastrar fonte sem conferir. Currículo (formação, certificados, prêmios, editais, atividades) é declarado pelo agente; selo "conferido" só pela equipe e cai se o dado mudar; links só de domínios oficiais ou da lista fechada. Prévia de compartilhamento em JPEG 1200×630 (nunca WebP no og:image).
16. **Profissionais da Quebrada:** contratar e oferecer serviços só para 18+ (declarado). A plataforma não intermedia pagamento. Preços de planos, créditos e destaque só no banco/painel; cobrança desligada até a equipe ligar; destaque pago sempre marcado "Patrocinado". Foto de documento só em disco privado, vista só pela moderação (auditada) e apagada após a decisão; o número do documento nunca aparece. Serviço regulamentado só com registro no conselho conferido. Avaliação só de quem contratou e confirmou o serviço. Localização sempre no padrão IBGE (UF e município da lista oficial); GPS opcional gravado com ~110 m de precisão, validado contra o município e nunca exposto (só bairro e distância). "Estou disponível" exige localização (aviso obrigatório ao ligar; para parar de compartilhar, "Ficar indisponível"), guarda só o último ponto e apaga ao desligar; sem posição por 10 min ou após 12 h, desliga sozinho. Cursos (ADR-053/055, cursos.daquebrada.app.br em `cursos-web/`): conteúdo escrito no projeto, vídeo fora (YouTube, Facebook, Instagram, TikTok, Vimeo, Dailymotion, Drive) guardado só como provedor + referência pelo `CourseVideo`, nunca HTML colado; `LessonContent.tsx` idêntico em cursos-web e no admin; iframe só após tocar em Assistir. Currículo: certificados declarados (conferidos só pela moderação, com auditoria) e vida profissional, sem links; linha do tempo com cada serviço confirmado pelo cliente, sem nome do cliente, endereço ou valor. Situação em 3 cores (online verde, em atendimento amarelo, off-line vermelho) calculada na hora, sem histórico. Mapa/lista públicos: online e indisponível com ponto ao vivo arredondado (~1 km); off-line com o cadastro numa grade de ~2 km ou o centro do município; ponto ao vivo (~110 m) só no painel, com auditoria. WhatsApp preenchido vira botão público (redirecionamento pelo servidor, número fora da página); redes sociais só da lista fechada com host conferido. Sem links soltos e sem pedido de pagamento adiantado em perfil, proposta e mensagem; conversas do marketplace sempre ligadas a pedido/contratação e separadas do Messenger (regra 14 continua valendo).
17. **Eventos da Quebrada** (eventos.daquebrada.app.br, `eventos-web/`, ADR-056): publicam só a equipe (Superadministrador/Editor direto; Repórter, fotógrafos e produtores parceiros aprovados passam por revisão). Fotos sempre em WebP (480/960/1600/2400, sem EXIF/GPS; o original é apagado). Pedido de remoção tira a foto do ar na hora, sem login; a equipe confirma (apaga de vez) ou devolve com auditoria; nunca exigir que a pessoa prove algo antes de esconder. "Me achei!" é visível só para a própria pessoa (nunca listar publicamente quem se marcou). Download só em JPEG com marca d'água e crédito. Comentários sem links, com filtro de palavras, limite por minuto e ocultação automática com 5 denúncias. Link de ingresso só de plataformas da lista (`EventCatalog::TICKET_HOSTS`), sempre https e `nofollow`; a plataforma não vende ingresso. Vídeos só pelo `CourseVideo` (lista fechada). Prévia de link em JPEG 1200×630.
18. **Política da Quebrada** (politica.daquebrada.app.br, `politica-web/`, ADR-057): mesma redação, mesmo fluxo de revisão e mesma API do portal de notícias (`/news/*?portal=politica`); a editoria define o portal. Estados e municípios só da lista do IBGE; cada matéria tem UF, município e esfera (municipal, estadual, nacional) para os filtros. Apartidário: não declarar apoio a partido, candidatura ou governo em texto do sistema; opinião só na editoria Opinião, assinada. Matéria de política nunca é patrocinada (o fluxo força `is_sponsored = false`). Não inventar números, votações nem resultados: só fontes oficiais citadas pela redação; resultado de eleição só o oficial da Justiça Eleitoral.
19. **Motorista da Quebrada** (motorista.daquebrada.app.br, `motorista-web/`, ADR-059): cada motorista define a própria tabela de preço por categoria (valores só do banco); o passageiro escolhe o motorista vendo o preço de cada um. Pagamento direto ao motorista (dinheiro, Pix, maquininha); o app não cobra nem intermedeia dinheiro nesta fase e o checkout do Mercado Pago (OAuth por motorista, tokens criptografados) fica desligado até ser testado com credenciais reais. Só motorista aprovado (CNH com EAR, CRLV, antecedentes, selfie, conferidos pela equipe em disco privado com auditoria) aparece no radar, e só com o app aberto: posição apagada ao ficar indisponível; o radar público mostra posição aproximada e sem identificação. Telefones nunca são mostrados (chat da corrida); o Pix aparece ao passageiro só com a viagem em andamento; a viagem começa só com o PIN do passageiro. Chaves do Google Maps só em `.env` (servidor e navegador separadas). Promoções com lojistas ligadas por link; o projeto Lojas da Quebrada não é alterado; desconto na corrida só com adesão do motorista.
20. **Banco PostgreSQL** (ADR-061): SQL escrito à mão precisa rodar no PostgreSQL (e no SQLite dos testes): booleano comparado com `TRUE`/`FALSE` (nunca `= 1`), sem `HAVING` em apelido sem `GROUP BY`, sem funções só do MySQL (`TIMESTAMPDIFF`, `IFNULL`, `IF()`, `GROUP_CONCAT`, `FIELD()`), coluna qualificada pela tabela nos incrementos de `upsert` e busca de texto com `whereLikeText`/`orWhereLikeText` (sem diferenciar maiúsculas nem acentos). Lembrar que no PostgreSQL `NULL` vem por último em ordem crescente.
21. **Marceneiros da Quebrada** (marceneiro.daquebrada.app.br, `marceneiro-web/`, ADR-063, tabelas `mc_*`): SaaS multiempresa — toda consulta do painel passa por `WorkshopAccess::member()` (vínculo ativo + permissão do papel) e filtra por `workshop_id`; nunca confiar em id vindo do cliente sem esse filtro. Valores comerciais (comissão em pontos-base, destaque, crédito de IA, planos) só do banco (`mc_settings`, `mc_plans`), editados pelo superadmin/woodwork_admin com auditoria; nada de percentual fixo no código. Medidas em milímetros e dinheiro em centavos (inteiros). A IA nunca inventa medida: todo requisito guarda origem, confiança e validação; projeto preliminar fica marcado e nada vai para produção sem validação técnica. Pagamento nunca é aprovado pelo retorno do navegador — só por webhook autenticado com idempotência (fase 4, desligado até testar com credenciais reais). CPF/CNPJ, telefones, endereços e tokens criptografados; documento só mascarado na vitrine; localização só por toque em "Perto de mim", uma leitura arredondada, sem guardar. Avaliação só de pedido concluído. Motor paramétrico (ADR-064): `app/Domains/Marcenaria/Engine` é PHP puro (não importar Laravel ali) e determinístico; toda mudança no motor precisa manter `php scripts/marcenaria-selftest.php` verde — os valores esperados de `backend/tests/Marcenaria/reference_projects.php` são contas feitas à mão, não copie a saída do motor para o teste. Plano de corte (ADR-065): nada sai como liberado para produção sem validação técnica da mesma versão (número + hash); preços só do catálogo da marcenaria. Pagamento (ADR-066): aprovar só pelo webhook com assinatura válida + consulta a /v1/payments/{id} conferindo referência, valor e moeda; checkout fica desligado até teste real no sandbox. Gestão (ADR-067): estoque, financeiro, produção e garantias sempre filtrados pela marcenaria do `WorkshopAccess`; lançamentos gerados por pagamento são imutáveis; anexos da conversa ficam no disco `local` (nunca `public`) e só saem pela rota autenticada; todo texto do cliente que vai para a IA passa pelo `Redactor`. Fornecedores e digitais (ADR-068): cotação nunca leva preço da marcenaria nem dado do cliente; total da proposta sempre recalculado no servidor; arquivo de projeto digital só sai por link assinado de curta duração para pedido pago do próprio comprador; plano pago só ativado pela equipe depois de receber (nada de cobrança simulada). WhatsApp (ADR-069): nenhum envio sem provedor real testado, consentimento registrado e modelo aprovado; mensagem só com o assunto, nunca dado pessoal. Segundo nível (ADR-070): serviço novo que possa ser cobrado entra em `McCatalog::PAID_FEATURES` + linha desligada em `mc_charge_rules` (migração) e passa por `ChargeService::run()`; preço, pagador e franquia só do banco; nada é cobrado com a regra desligada. Integrações (ADR-071): todo upload privado passa por `PrivateFiles::put()` (antivírus + disco configurado); nenhuma integração liga sem credencial e flag; a tela de prontidão nunca exibe segredo; chamadas não gravam áudio/vídeo. Tutorial (ADR-072): tela nova ou função nova importante ganha `data-tour` no elemento e um passo no roteiro da tela em `marceneiro-web/src/tour/tours.ts` (texto curto, linguagem simples); mudou muito um roteiro, suba a `version`. ERP (ADR-073): tela nova do ERP entra em `NAV` (`marceneiro-web/src/pages/erp/ErpNav.tsx`) com permissão e módulo; permissão nova vai para `McCatalog::PERMISSION_GROUPS` com rótulo; endpoint que concede acesso usa `assertCanGrant`; indicador sem dado real ainda vai para `not_available_yet`, nunca número estimado. PDV (ADR-074): preço e total sempre recalculados no servidor (`PosService`); toda conta nova de balcão vai para `Engine/PosPricing` com caso feito à mão em `tests/Marcenaria/erp_pos_cases.php` e o espelho TS (`marceneiro-web/src/pages/pos/pricing.ts`) acompanha — rode `node --experimental-strip-types scripts/pos-pricing-check.mjs`; pagamento conferido pelo operador fica `confirmation=operator` e nunca é mostrado como confirmado pela API; forma nova de pagamento entra em `McCatalog::PAYMENT_METHODS` dizendo se vale offline; movimento de caixa não se edita nem se apaga; cupom sem módulo fiscal sempre traz “documento sem valor fiscal”. Mercado Pago no PDV (ADR-075): toda chamada nova à API de Orders vai em `MercadoPagoMarketplace` com `X-Idempotency-Key`, e toda regra (corpo, status, valor) em `Payments/MpOrders.php` com caso em `tests/Marcenaria/erp_mp_orders_cases.php`; nunca aprovar cobrança sem consulta à API conferindo referência e valor; estorno externo sempre antes da mudança local; antes de usar outra modalidade, ler a documentação oficial e anotar a data no cabeçalho de `MpOrders`. Crédito do cliente é razão imutável (só lançamentos novos); vale-compra só muda por `CreditService`. CRM: todo dado de cliente filtrado pela marcenaria; documento e endereço sempre criptografados e mostrados mascarados. Estoque e compras (ADR-076): toda entrada/saída passa por `OperationsService::move` (saldo agregado) e, se for chapa, também por `StockService` (evento em `mc_sheet_events`); custo de sobra só por `SheetCosting::split` (nunca custo em dobro); reserva de chapa sempre com `lockForUpdate`; XML de terceiros só por `Engine/NfeParser` (sem DTD/entidade, sem rede); fornecedor e custo nunca na API pública; aprovação de compra respeita `purchasing.approve` e o limite da marcenaria. PCP e qualidade (ADR-077): fabricação só inicia em ordem liberada (`PcpService::releaseBlock` = validação técnica); toda mudança de etapa passa por `PcpService::act` (evento imutável, tempo por `ShopFloor::minutes`); conta nova de programação, MRP ou custo de erro vai para `Engine/Scheduler`, `Engine/Mrp` ou `Engine/ShopFloor` com caso feito à mão em `tests/Marcenaria/erp_pcp_cases.php`; tempo padrão de etapa, custo/hora e preço nunca vêm inventados (vazio = não medido, e a tela avisa); foto da produção só em disco privado; nunca enviar comando a máquina. Financeiro (ADR-078): título liquidado nunca se apaga nem muda de valor — só estorno (`FinanceService::reverse`) e novo lançamento; dinheiro em conta só por `mc_fin_movements` (imutável); conta nova de baixa, DRE, projeção, conciliação ou custeio vai para `Engine/Finance`, `Engine/StatementParser` ou `Engine/ProjectCost` com caso em `tests/Marcenaria/erp_finance_cases.php`; plano de contas não traz alíquota; leitura de extrato nunca usa parser XML; número de conta bancária só com os 4 últimos dígitos; margem e markup sempre separados. Propostas, contratos e fiscal (ADR-079): proposta enviada e contrato enviado não mudam (hash em `ProposalService::contentHash`/`content_hash`); link público só por token aleatório com o SHA-256 no banco; decisão do cliente é imutável e guarda documento só mascarado + HMAC; aceite pela conta e pelo link passam por `CommerceService::orderFromQuote`; modelo de contrato é rascunho sujeito à revisão jurídica; fiscal nunca traz alíquota, CFOP ou CST no código (só `mc_fiscal_rules` do contador), certificado e CSC sempre criptografados, e nada de emissão fingida — sem biblioteca homologada e `MARCENARIA_FISCAL_ENABLED`, emitir responde `fiscal_disabled`. Entregas e assistência (ADR-080): montador/motorista só acessa trabalho da própria equipe (`LogisticsService::assertCrew`); mudança de status de entrega só por `LogisticsService::act`, e o pedido só anda pelas transições do `CommerceService::moveOrder` (nunca forçar status); conta nova de rota, garantia, custo de atendimento ou termo vai para `Engine/RoutePlan` ou `Engine/AfterSales` com caso feito à mão em `tests/Marcenaria/erp_logistics_cases.php`; endereço/telefone da entrega criptografados, documento de quem recebeu só mascarado, fotos e assinatura em disco privado; cobertura de garantia é sugestão — quem decide é a pessoa, e cobrança ao cliente só por ação explícita com `finance.manage`; custo sem preço fica incompleto, nunca estimado. Pessoas e portal (ADR-081): acesso ao painel continua só pelo vínculo/papel; ficha de colaborador não dá permissão; custo/hora só com `costs.view` e nunca inventado; ninguém aprova as próprias horas ou despesas; bonificação e reembolso só viram conta a pagar por ação com `finance.manage`; conta nova de horas, ocupação, validade ou planilha da folha vai para `Engine/Workforce` com caso em `tests/Marcenaria/erp_workforce_cases.php`; nada é enviado a sistema de folha sem integração homologada. Portal do cliente usa a conta única do ecossistema (não criar cadastro/login próprio nem link mágico) e só mostra o que é do usuário (`customer_user_id`), nunca custo/margem, e nota fiscal só autorizada. Assistente e avisos (ADR-082): ferramenta nova do assistente entra em `AssistantRouter::TOOLS` (com caso em `tests/Marcenaria/erp_assistant_cases.php`), em `AssistantService::PERMS` e em `run()` como leitura pelos serviços existentes — nunca escrita, nunca SQL vindo da IA, e a resposta é montada no servidor; aviso novo entra em `McCatalog::AUTOMATIONS` e sai só por `AutomationService::fire` (depois do commit, uma vez por referência + marco). Relatórios (ADR-083): relatório novo entra em `ReportService::REPORTS` (com permissões) e lê pelos serviços existentes; coluna de custo/margem leva `cost => true`; formatação e exportação só por `Engine/Report` e `Engine/Xlsx` — sem lib de planilha/PDF nova sem autorização. Homologação (ADR-084): dados de demonstração só pela `Erp/DemoCompany` (nunca pagamento registrado como real, nunca documento fiscal, vitrine em rascunho, pessoas fictícias sem senha); controller novo do painel precisa passar no `scripts/audit-tenant.py`; suíte nova do ERP entra na lista do `scripts/erp-bateria.sh` e na tabela do `docs/HOMOLOGACAO_ERP.md`. Lacunas (ADR-085): leitura de .xlsx só por `Engine/XlsxReader` (nunca desligar a trava de DTD/entidades); superadmin vê contagens e trilha de ações, nunca o conteúdo privado das marcenarias; consulta ao log de segurança é auditada.
22. **WhatsApp CRM** (`whatsapp-crm/`, ADR-086): o robô nunca inventa resposta — texto sai de dados do ecossistema (API pública ou endpoint interno com token) ou das dúvidas frequentes; a IA só classifica e sua saída é validada; nunca criar rota de disparo em massa nem de início de conversa com número que não escreveu; todo envio passa pelo `Sender` (limites); telefone e mensagem sempre por `Crypto` (nunca em texto no banco); situação de pedido só com telefone conferido no Laravel; acesso só por atendente cadastrado (máx. 4) ou papel de administrador, sempre validando o token no `/me` do ecossistema; ação de gestão vai para `wa_audit_logs`; vendas (ADR-096): valor de negócio só o informado pela equipe, nunca estimado; tarefa nunca manda mensagem; cadastro à mão não abre conversa e o telefone do contato não é editável; exportar e apagar contato só administrador, com auditoria; coluna nova entra em `ADDED_COLUMNS`; arquivos (ADR-097) só por `wacrm/media.py`: criptografados fora da pasta pública, foto enviada sem EXIF/GPS, documento só da lista fechada, nunca guardar visualização única; ficha, metas e pesquisa (ADR-098): pedidos e anúncios do cliente só de quem já escreveu, consultados na hora pelo endpoint interno e nunca copiados para o CRM; meta só a informada pela equipe; pesquisa de satisfação só no encerramento de conversa atendida por pessoa, no máximo uma a cada 7 dias, nunca depois nem em lista; lista de novidades (ADR-099): só entra quem manda a mensagem do link pelo próprio WhatsApp, a equipe só pode tirar, sair funciona por mensagem, nunca ler participantes de grupo, e o CRM não envia para a lista; testes em `whatsapp-crm/tests` (`pytest`) precisam ficar verdes.
23. **Site central e login central** (`hub-web/`, ADR-087): destino de login e de handoff só pela lista fechada `GoogleAuthController::FRONTS` (nunca URL vinda do navegador); handoff sempre com o código de uso único do login e auditado; site novo do ecossistema entra em `FRONTS`, no CORS (`*_FRONTEND_URL`) e em `hub-web/src/services/catalog.ts`; o site central não mostra número inventado — dado ao vivo só das APIs públicas, com aviso quando vazio. Apresentação (`/conheca`, ADR-106): vídeo só do YouTube pelo painel (`PresentationVideos::SLOTS`), espaço vazio não aparece, player só depois do toque; sem promessa de ganho, e história só de pessoa real com autorização.
24. **Barbeiros da Quebrada** (`barbeiros-web/`, ADR-088): toda rota do painel chama `ShopAccess::member()` e confere a permissão (`BbCatalog::PERMS`); horário de agendamento sai sempre do motor `Engine\Slots` dentro de transação com trava no barbeiro; sinal só aprovado pelo webhook assinado; campanha só para `offers=true`, só como aviso no site, nunca WhatsApp/SMS/e-mail; telefone e e-mail de cliente não aparecem no painel; a loja só lê da Nuvemshop (`read_products`) e a compra é feita lá; preço e taxa nunca no código.
25. **Integrações de marketing** (`/admin/marketing`, ADR-089): IDs e tokens só pelo painel do superadmin ou `.env` (`IntegrationSettings`, criptografados); token de servidor nunca vai ao navegador nem volta inteiro pela API. Nenhuma tag carrega sem consentimento (medição e publicidade separadas, cookie `dq_consent` do domínio), nem em painel, tela operacional, login ou link com token; página enviada sem query string. Matéria de política continua sem patrocínio e a tela de condução sem nada disso. Evento de servidor (CAPI, Events API, Measurement Protocol) só com consentimento de publicidade e sem dado pessoal em texto; plataforma nova entra em `IntegrationSettings::KEYS` + `MarketingCatalog` + `src/marketing/marketing.ts` dos 19 sites + CSP do nginx onde houver.
26. **Conta central** (ADR-090, `config/connect.php`): Lojas da Quebrada e Loja na Rua entram com a conta Daquebrada, e a conta Daquebrada só entra pelo Google. Única exceção, pedida por Jones em 21/12/2026: o superadmin listado em `TEST_LOGIN_EMAILS` também entra com senha, cadastrada por ele no link de uso único (`auth:password-link`, 30 min); senha nunca em mensagem nem definida por outra pessoa. O outro sistema recebe só identificador próprio, nome e e-mail confirmado, nunca um token do Daquebrada; enviar outro dado exige aprovação. Endereço de retorno só da configuração, nunca do navegador; troca do código só de servidor para servidor, com segredo e PKCE. Primeira entrada sempre com aviso e confirmação. Conta antiga com o mesmo e-mail nunca é ligada sem a senha antiga. No ERP, nunca criar usuário, empresa ou permissão. Desligada por `CONNECT_ENABLED` até ser testada com os sistemas reais.
27. **Painel de controle único** (`/admin`, ADR-091): tela ou aba nova do painel entra em `frontend/src/modules/admin/catalog.ts` com setor e papéis iguais aos do controller (o `tests/adminCatalog.test.ts` confere), e aba usa `useTab` (`?aba=`). Fila nova de moderação ou aprovação entra em `PendingWork` e em `PENDING`, só como contagem e só para quem pode tratá-la.
28. **Botecos da Quebrada** (`botecos-web/`, ADR-100, tabelas `bt_*`): ficha de jurado enviada nunca muda, só é anulada com motivo (HMAC encadeado, `EvaluationService::verify`); nota individual e comentário de jurado nunca saem na API pública nem no painel do lojista; jurado não avalia estabelecimento próprio; conta nova de nota, desempate ou horário vai para `Engine/Scoring` ou `Engine/Hours` com caso feito à mão em `tests/Botecos/engine_cases.php` (`php scripts/botecos-selftest.php`). WhatsApp só por redirecionamento do servidor; responsável, e-mail e razão social só para o dono e a equipe; posição do visitante não é guardada e a do jurado vira só distância. Link do Google Meu Negócio não dá acesso à conta. Destaque pago sempre "Patrocinado"; preço de plano só no banco, sem cobrança simulada. Permissão da equipe em `BtCatalog::PERMS`. Região (ADR-101): cidade atendida só em `bt_cities`, pelo painel, nunca fixa no código; todo estabelecimento tem município e bairro; tela nova de primeiro nível no `botecos-web` entra em `BtRegion::RESERVED` e na lista do nginx; critérios, pesos e desempate são da edição, iguais em todos os municípios; coordenador municipal passa por `BtAccess::scope`/`handles`, só na própria cidade, e nunca vê nota nem muda regra, resultado ou prêmio.
29. **Mecânicos da Quebrada** (`mecanicos-web/`, ADR-102, tabelas `me_*`): toda rota do painel passa por `MeAccess::workshop()` com a permissão (`MeCatalog::MEMBER_PERMS`) e filtra pela oficina; permissão da equipe em `MeCatalog::PERMS`. Horário só pelo motor `Engine/Slots`, dentro de transação com trava na oficina; o banco é a fonte da verdade, falha do Google nunca derruba nem confirma agendamento, e mudança feita no Google vira conflito para a pessoa decidir. Do Google só se guarda o Place ID; nota do Google só ao vivo, só com o mapa do Google, nunca somada à interna nem posta no schema.org. "Propriedade comercial verificada" só pela API do Perfil da Empresa ou por documento conferido pela equipe com o motivo registrado; escolher o lugar na busca nunca verifica. Tokens OAuth criptografados e por oficina. WhatsApp só por redirecionamento do servidor; dados do cliente do agendamento só para a oficina. Vídeo só YouTube pelo código. Aviso só é "enviado" quando o provedor aceita. Conta nova de horário, nota ou distância vai para `app/Domains/Mecanica/Engine` com caso feito à mão em `tests/Mecanica/engine_cases.php` (`php scripts/mecanicos-selftest.php`).
30. **TV da Quebrada** (`tv-web/`, ADR-103, tabelas `tv_*`): "Ao vivo" só para transmissão ligada e com sinal na fonte (`TvStream`, conferida por `tv:signal`); programa gravado na grade é "No ar agora", e nunca simular live. O servidor não guarda nem retransmite vídeo: só provedor + referência pelo `Engine/Source`; MP4 e HLS só de domínio liberado pelo superadministrador; nunca HTML colado. Player do YouTube só depois do toque. Publicar exige responsável e base do direito de exibição; autorização vencida tira do ar. Permissão da equipe em `TvCatalog::PERMS`, publicação e aprovação só por `TvAccess`; transmissões, canais, banners, início, equipe e configurações só do superadministrador. Audiência só em somas do dia, sem IP nem pessoa. Tela nova de primeiro nível no `tv-web` entra em `TvCatalog::RESERVED` e na lista do nginx. Tudo funciona pelas setas (`app/remote.ts`), com foco visível. Conta nova de grade, fonte ou audiência vai para `Engine/` com caso em `tests/Tv/engine_cases.php` (`php scripts/tv-selftest.php`).
31. **App da TV para Roku** (`tv-roku/`, ADR-104): só lê a API pública da TV, sempre por `api()` com `?aparelho=roku`; o que toca no app é decidido no servidor (`TvApp`), só MP4 e HLS. Nunca tentar tocar nem abrir o YouTube no app (regra da Roku) nem mostrar cartão que não toca. Sem login, sem dado pessoal enviado; histórico e lista só no aparelho. Mesma regra de "Ao vivo" e "No ar agora" da regra 30. Pacote até 4 MB; `npm run check` verde; subir `build_version` a cada envio. Exigência nova da Roku se confere em developer.roku.com, com a data no `docs/TV_ROKU.md`. Senha de assinatura e do aparelho nunca no repositório.
32. **Envio de vídeo da TV** (ADR-105, `tv_uploads`): o arquivo vai do navegador direto ao serviço externo, sempre pela interface `Integrations/Tv/VideoHost`; nunca pelo nosso servidor. Chave da conta só no servidor, no `.env` ou no painel do superadministrador (`IntegrationSettings`, grupo `tv`). Aviso do serviço exige assinatura e só dispara consulta: vale o que a API do serviço responde. Vídeo em preparo não publica; apagar no serviço só por ação da pessoa e sem uso em programa. Contratar ou trocar de serviço exige aprovação de Jones.
33. **Delivery Food da Quebrada** (`delivery-web/`, ADR-107, tabelas `dl_*`): toda rota do painel passa por `DlAccess::store()` com a permissão (`DlCatalog::MEMBER_PERMS`) e filtra pela loja; permissão da equipe em `DlCatalog::PERMS`. Estado do pedido só muda por `OrderService::move`, seguindo `Engine/OrderFlow`; preço, taxa e desconto sempre recalculados no servidor. O cliente paga à loja: cobrança só com o token do Mercado Pago daquela loja, tokens criptografados e nunca na API; aprovar só pela consulta à API (referência, valor, moeda e conta), nunca pela volta do navegador; pagamento pelo site desligado (`DELIVERY_CHECKOUT_ENABLED`) até teste com contas de teste; ligar a conta não garante split. Comissão, planos e valor da rede de entregadores só pelo painel; acerto (`dl_ledger`) só com lançamento novo. Loja fechada, pausada ou lotada nunca aparece aceitando pedido. Posição do entregador só com ele disponível, só a última, visível ao cliente só com o pedido a caminho e sempre com horário; nunca simular. Contato e endereço do cliente criptografados, fora do painel da equipe e da cozinha, apagados após 2 anos; documento do entregador apagado após a decisão. Aviso só é "enviado" quando o serviço aceita. Serviço de entrega de fora só por link da lista `TRACKING_HOSTS`. Conta nova vai para `Engine/` com caso feito à mão em `tests/Delivery/engine_cases.php` (`php scripts/delivery-selftest.php`). Tela nova de primeiro nível entra em `DlCatalog::RESERVED`.

# Parte 3 — Arquitetura e decisões (ADRs)

<!-- fonte: docs/ARQUITETURA.md -->
## Arquitetura — Ônibus da Quebrada

### Visão geral

```mermaid
flowchart LR
  subgraph Clientes
    P[PWA Passageiro]
    O[PWA Operacional<br/>motorista/cobrador]
    A[Painel Admin/Empresa]
  end
  subgraph VPS Linux
    N[Nginx + TLS]
    API[Laravel 13 API /api/v1<br/>PHP-FPM]
    RV[Laravel Reverb<br/>WebSocket]
    HZ[Horizon / Queues]
    SC[Scheduler]
    R[(Redis<br/>posições ao vivo, cache, filas)]
    DB[(PostgreSQL 17<br/>dados + histórico)]
    S3[(Storage S3)]
  end
  G[Google OAuth]
  OSM[Tiles OSM / MapLibre]
  O -- POST posições 5-15s --> N --> API
  API -- última posição --> R
  API -- amostras --> HZ --> DB
  API -- broadcast --> RV
  RV -- ws --> P
  P -- GET linhas/posições --> N
  API --> DB
  API <--> G
  P --> OSM
  SC -- expira posições antigas --> R
```

### Domínios (backend/app/Domains)
| Domínio | Responsabilidade | Fase |
|---|---|---|
| Identity | usuários, papéis, permissões, login Google, sessões/dispositivos | 1 |
| Geolocation | estados, municípios, RAs, bairros; cálculo geodésico | 1 |
| Company | empresas de transporte, membros, vínculos | 1 |
| Fleet | veículos, atribuições por turno | 1 |
| Transit | linhas, variantes (sentidos), terminais, pontos | 1 (pontos: 2) |
| Schedule | calendários de serviço e horários | 1 |
| Tracking | sessões operacionais, validação GPS, posições ao vivo e histórico | 1 |
| Administration | auditoria, configurações, indicadores | 1 |
| Driver, Trip, Prediction, Communication, Occurrence, Advertising, Billing, Radio, Marketplace, Notification | | 2–5 |

### Fluxo de rastreamento
1. Profissional verificado (`company_members.status = approved`) abre sessão: empresa → veículo → variante da linha → turno.
2. Backend garante **uma sessão ativa por veículo e uma por usuário** (lock em Redis + checagem no banco).
3. O app envia lotes de amostras (`POST /operational/sessions/{id}/positions`). Amostras gravadas offline chegam com `recorded_at` antigo e flag `offline_replay`.
4. `PositionValidator` rejeita: precisão > limite, timestamp no futuro, salto impossível (velocidade implícita > limite), fora da área de operação.
5. Amostra válida e mais recente → `LivePositionStore` (Redis hash, TTL) → evento `VehiclePositionUpdated` em `tracking.live` e `tracking.line.{id}`.
6. Histórico: 1 amostra a cada N segundos por sessão (amostragem) em `vehicle_position_history`.
7. Scheduler expira posições sem atualização; o frontend classifica frescor em `live` (<30s), `delayed` (<120s), `stale`.

### Limitações assumidas (PWA)
- GPS só é coletado com o app em primeiro plano; usamos Screen Wake Lock quando disponível e alertamos ao perder o foco.
- No app nativo (Capacitor, `mobile/`) a coleta continua com a tela bloqueada; rastreadores físicos enviam por `POST /api/v1/trackers/positions`. Origens de sessão: `pwa`, `native`, `simulator`.

### Decisões (ADRs)
- **ADR-001** RBAC próprio (tabelas `roles`, `permissions`) em vez de pacote externo: menos dependências, escopo por empresa no pivot.
- **ADR-002** Login Google com troca de código de uso único: o callback não coloca token na URL; o SPA troca `code` (TTL 60s) por token Sanctum.
- **ADR-003** Posição ao vivo em Redis, histórico amostrado no MySQL com coluna `POINT SRID 4326` + índice espacial (MySQL) e lat/lng decimais para portabilidade. *(Substituído em parte pelo ADR-061: o banco passou a ser PostgreSQL; consultas espaciais futuras devem usar PostGIS.)*
- **ADR-004** Service Worker escrito à mão (sem plugin) para controle total da atualização de versão.
- **ADR-005** Identidade: o Marketplace é SPA e só expõe `theme-color #ffe600` publicamente; adotamos a paleta do briefing (`#FFD500`) e registramos a diferença em pendências.
- **ADR-007** Segurança viária na tela do motorista: registrar/confirmar ocorrência exige velocidade ≤ 5 km/h, checada no aparelho e no servidor (última posição recebida). Alertas chegam por som/vibração, sem exigir toque.
- **ADR-008** "Estou no ponto" anônimo: identificador aleatório do aparelho guardado como HMAC; contagens abaixo de 3 aparecem como faixa "1–2".
- **ADR-009** ETA inicial = distância restante ao longo do itinerário ÷ velocidade média dos últimos 10 min da viagem (limitada a 8–50 km/h) + 20 s por ponto intermediário, faixa ±25% (mín. 1 min). Descarta posições com mais de 2 min, ônibus a mais de 300 m do itinerário e os que já passaram do ponto. Calculado sob demanda (sem persistir em `arrival_predictions`, que fica para o modelo com histórico/horário/dia da semana).
- **ADR-010** "A bordo" = usuários do app que confirmaram embarque, conferidos uma vez pela proximidade do ônibus (≤150 m + precisão), exibidos como contagem e % da capacidade cadastrada — rotulado como "não é lotação real".
- **ADR-011** Mensagens empresa↔profissional (texto) em `conversations`/`messages`, broadcast em canais privados `company.{id}` e `user.{id}`. Motorista só envia parado (StoppedGuard compartilhado com ocorrências) e a tela só exibe o texto parado. Áudio, foto, vídeo e grupos ficam para a Fase 3.
- **ADR-012** Check-in/check-out de terminais por cerca virtual (150 m, histerese de 50 m) sobre as posições aceitas; viagem = saída de um terminal → chegada a outro, gravada em `trips` para o tempo médio de percurso.
- **ADR-013** Alertas de terminal disparados no check-in/check-out detectado por GPS: regras da empresa (`company_alert_rules`, com variáveis {prefixo} {linha} {destino} {terminal} {hora}) viram mensagem automática ao motorista e/ou aviso na central; alertas anônimos de passageiros (`passenger_alerts`, por terminal + evento + linha/destino, "uma vez" 12 h ou "sempre" 30 dias) viram notificação no app e, com chaves VAPID, Web Push. Identificador do aparelho trafega no cabeçalho `X-Device-Id`, nunca na URL.
- **ADR-014** Importação GTFS idempotente (chave `source` + `source_reference`), em fila (Horizon) quando enviada pelo painel; extrai só `.txt` da raiz do zip (proteção contra path traversal); horários ≥ 24:00 do GTFS normalizados para o dia seguinte; um itinerário representativo por (linha, sentido, letreiro).
- **ADR-015** Feriados: em feriado, "próximas partidas" usam o calendário de feriados; sem ele, o de domingo. Só os feriados nacionais de data fixa vêm no seed.
- **ADR-016** Rádio: um único elemento de áudio no app (continua tocando ao navegar), sem autoplay, metadados via Media Session; "tocando agora" lido direto da API pública Now Playing do AzuraCast.
- **ADR-017** Rede dos profissionais em tabelas próprias (`chat_rooms`, `chat_room_members`, `chat_messages`), separadas das mensagens empresa↔motorista. Só profissionais com vínculo aprovado participam; o canal oficial da empresa só aceita postagem de gestores. Anexos em disco privado com tipo detectado pelo conteúdo e servidos por URL assinada temporária. Motorista só envia parado (mesmo StoppedGuard).
- **ADR-018** Publicidade própria primeiro: o AdServer escolhe uma peça aprovada por sorteio ponderado pela prioridade do plano, respeitando cidade/linha; sem peça elegível, usa AdSense somente se o espaço estiver habilitado, houver `ADSENSE_CLIENT_ID` e o usuário tiver aceitado os cookies. Contagens de exibição e clique são agregadas por dia (sem identificar o usuário). A área operacional nunca recebe anúncios.
- **ADR-019** Pagamentos atrás da interface `PaymentGateway`: Asaas quando há chave; sandbox (códigos explicitamente não pagáveis) apenas fora de produção; em produção sem chave a cobrança retorna 503. O webhook é idempotente e o valor sempre vem do plano cadastrado no painel.
- **ADR-020** Marketplace só por API REST com cache de 10 min e saneamento de campos (somente links https); falha da API cai para os destaques manuais.
- **ADR-021** Rastreador físico autentica com token próprio (`odqt_{id}.{segredo}`, hash SHA-256 no banco) e só alimenta a operação ativa do veículo, iniciada pelo motorista com linha e sentido; sem operação, o lote é recusado (409) e nada é publicado. As amostras passam pelo mesmo `PositionIngestionService`.
- **ADR-022** App nativo = Capacitor empacotando o mesmo build do PWA. O plugin de localização em segundo plano é acessado por `window.Capacitor.Plugins`, então o PWA não depende dele; no navegador continua `watchPosition`.
- **ADR-023** Rádio da Quebrada = AzuraCast (containers oficiais, isolados) + nossa API como fachada. O navegador nunca recebe a chave do AzuraCast; dados públicos têm cache curto (10 s no ar, 60 s agenda, 5 min biblioteca de pedidos). Sem AzuraCast, o site usa a URL de streaming e a grade cadastradas — nunca inventa a música tocando.
- **ADR-024** Disponibilidade em duas camadas: o vigia do servidor (systemd) cuida dos containers; o agendador do Laravel cuida da estação (`is_online`) e pede reinício pela API com espera mínima entre tentativas. Eventos ficam em `radio_health_events`.
- **ADR-025** Segundo frontend (`radio-web/`) reaproveita a mesma API, login Google (retorno escolhido por cookie de lista fechada `onibus|radio|noticias`) e o mesmo design. Sessão própria no navegador (`rdq-auth`).
- **ADR-026** Salas de bate-papo pensadas para público jovem: só públicas, apelido em vez de nome, bloqueio de links e contatos, modo lento, denúncia com ocultação automática ("menor em risco" oculta na hora), silenciar/banir, retenção de 90 dias. Leitura pública por canal Reverb público; escrita só pela API autenticada.
- **ADR-027** Domínio único `daquebrada.app.br` com subdomínios por produto: `onibus.` (PWA), `radio.` (site da rádio), `noticias.` (portal, reservado), `api.` (uma API para os três, com CORS e retorno do login por lista fechada) e `azuracast.` (painel e streaming). Um certificado TLS cobre todos.
- **ADR-028** Portal de notícias como terceiro frontend (`news-web/`) da mesma API. Fluxo editorial repórter → editor com estados `draft/review/scheduled/published/archived`; endereço estável após publicar; publicada só arquiva. Corpo em Markdown restrito, sem HTML, renderizado como elementos React (nada de `innerHTML`). Prévia social por página Open Graph servida pela API só a robôs (map do Nginx), mantendo o site como SPA.
- **ADR-029** Vídeos por lista fechada de provedores (YouTube via `youtube-nocookie.com`, Facebook via plugin oficial). Entrada aceita link ou `<iframe>`, mas só provedor + referência são guardados; o mesmo analisador existe no PHP e no TypeScript. Player com "fachada" (capa + play) que só carrega o iframe após o clique.
- **ADR-030** Assistente de redação com Gemini API chamada só pelo backend. Credencial por jornalista: OAuth do Google (mesma conta do login, conferida pelo e-mail verificado do id_token; refresh token criptografado; renovação e revogação) ou chave própria do AI Studio. Busca do Google (`google_search`) só em pesquisa e checagem; rascunho, títulos e revisão usam saída JSON estruturada sem busca. Prompt de sistema com regras jornalísticas fixas; marca `ai_assisted` na matéria; registro de uso sem conteúdo; limite diário e por minuto.
- **ADR-047** "Estou disponível" no Profissionais: modo de atendimento que só existe com localização (aviso obrigatório ao ligar, sem opção de desligar o GPS e continuar disponível; para parar, "Ficar indisponível"). Posição ao vivo em `pro_profiles.live_*` (último ponto, ~110 m, oculto), atualizada pelo navegador com `watchPosition` (60 s ou 150 m), com prioridade sobre o GPS do cadastro e o centro do município no cálculo de distância (`COALESCE(live, cadastro, centro)`). Expiração no servidor a cada minuto (10 min sem posição, 12 h no máximo), alinhada às regras 3 e 6 (localização só durante a sessão ativa; PWA não rastreia em segundo plano, então quem fecha o site fica indisponível). Sessões em `pro_availability_sessions` sem trilha.
- **ADR-048** Contato no perfil do Profissionais: (a) **WhatsApp público** — quem preenche o número ganha o botão verde "Chamar no WhatsApp" para qualquer visitante, sem login; o botão aponta para `GET /profissionais/p/{slug}/whatsapp`, que responde 302 para `wa.me/55…?text=…` (o número não fica no HTML/JSON da página, o que reduz captura por robôs; throttle 30/min; clique contado 1×/hora por IP em `whatsapp_clicks`). (b) **Redes sociais** em lista fechada (Instagram, Facebook, TikTok, YouTube, LinkedIn, Kwai, X, Threads, Pinterest, Behance), aceitando link ou @usuário, com o host conferido por plataforma — continua proibido link solto na bio. (c) **Messenger da Daquebrada** no perfil, padrão LinkedIn: Conectar → convite → Aceitar → Mensagem (abre a janela do dock). Nada da regra 14 foi reduzido: mensagem só entre conexões aceitas, 16+, bloqueios. O chat do marketplace (ligado a pedido) continua separado como "Mensagem pelo site".
- **ADR-049** Mapa "Online agora" do Profissionais. Público (`/mapa`, `GET /profissionais/online`): só quem está com "Estou disponível" ligado e sinal nos últimos 10 min; ponto arredondado em 2 casas (~1,1 km) e levemente espalhado para não empilhar, distância calculada no servidor com o ponto real; filtros da busca (área → serviço, UF → município do IBGE, texto, verificados) e "Perto de mim" com raio 2–50 km; município escolhido vira raio a partir do centro IBGE do município (vale onde a pessoa está agora, não só o cadastro); até 500 pontos, atualização a cada 30 s. Painel (`/admin/profissionais/online`, Moderador/Admin regional/Comercial/Super): ponto ao vivo (~110 m), cor pelo sinal (até 3 min / 3–10 min), há quanto tempo está disponível, números do dia (de `pro_availability_sessions`), por área/UF/município; atualiza a cada 20 s, auditoria 1×/10 min por pessoa (`pros.online_map.view`); cartão no Painel principal. Sem contatos no painel, sem trajeto/histórico (regras 3 e 6).
- **ADR-050** Situação do profissional em 3 cores: **online** (verde: "Estou disponível" com sinal e livre), **em atendimento** (amarelo: online, mas marcou "Em atendimento" na faixa de disponibilidade ou tem serviço aceito com horário cobrindo agora — sem horário de fim, 2 h) e **off-line** (vermelho). Calculada no SQL (`ProProfile::scopeWithPresence`, `presence_rank` 0/1/2), sem guardar histórico; `busy_since`/`busy_order_id` no perfil (migração 000039) e minutos ocupados somados em `pro_availability_sessions.busy_minutes`. "Em atendimento" mantém a localização ligada (é a mesma sessão operacional, regra 3) e desliga junto com "Ficar indisponível"/expiração. Busca `/por-cidade` (`GET /profissionais/by-place`): estado ou cidade pelo cadastro IBGE do profissional, lista ordenada online → em atendimento → off-line com totais por bloco. Bolinha também nos cartões da busca, no perfil e nos mapas; na relevância só quem está livre ganha o impulso de disponível.
- **ADR-051** Mapa e lista públicos com as 3 situações. `GET /profissionais/online?status=online,busy,offline`: online e indisponível (em atendimento) pela posição ao vivo em ~1 km; off-line pelo ponto do cadastro numa grade de 0,02° (~2 km) — local de onde o profissional sai, possivelmente a casa, por isso mais grosso que o ao vivo — ou, sem GPS, o centro do município IBGE (até 300 off-line por consulta, por avaliação). Distância sempre calculada com o ponto real. Ordem: online → indisponível → off-line, cada grupo por distância. Na interface, "Em atendimento" aparece para o cliente como **Indisponível** (amarelo). Celular com abas Mapa/Lista.
- **ADR-052** Currículo e linha do tempo do profissional (padrão LinkedIn, como no Cultura). `pro_credentials` (certificado, certificação, diploma, curso técnico, NR, prêmio; ano/mês, carga horária, validade, código de validação, foto do certificado no pipeline WebP como `pro_media` role `certificate`) — declarado pelo profissional, "conferido" pela moderação (auditado; perde o conferido se mudar nome/instituição/ano/código/foto). `pro_experiences` (empregado, autônomo, empresa/MEI, bico, aprendiz, voluntário, estudo; período, cidade IBGE). Sem links (regra 16). Linha do tempo calculada (sem tabela própria): experiências + certificados + entrada na plataforma + selo de documento + registros conferidos + **cada serviço com status `done` (confirmado pelo cliente)** + marcos 1/10/25/50/100/250/500/1000. Do serviço aparecem só o nome do serviço (preço fixo → título do serviço; pedido → serviço do catálogo), cidade, data e avaliação visível — nunca cliente, endereço ou valor. `pro_orders.in_history` deixa o profissional ocultar um serviço do público (a avaliação continua contando).
- **ADR-053** Cursos da Quebrada (`App\Domains\Learning`, tabelas `courses`, `course_lessons`, `course_progress`; vitrine em site próprio, `cursos.daquebrada.app.br` (`cursos-web/`, porta 5181; ADR-054), administração em `/admin/cursos` para Superadministrador e Editor do portal). Os vídeos continuam no YouTube/Facebook: a aula guarda só provedor + referência, lidos pelo mesmo `VideoEmbed` do portal de notícias (lista fechada de domínios; aceita link ou `<iframe>` colado; o HTML colado nunca é guardado) + playlist do YouTube (`videoseries`). Iframe com youtube-nocookie e carregado só quando a pessoa toca em "Assistir" (sem cookies de terceiros antes do play); CSP `frame-src` restrita aos dois players no nginx do Profissionais. Progresso por usuário logado (aula assistida, % do curso, "Continuar assistindo"). Sem certificado automático: assistir vídeo incorporado não é verificável.
- **ADR-054** Cursos ganham subdomínio próprio: `cursos-web/` (9º frontend, mesma base do Profissionais: React 19/Vite/Tailwind, login Google `?app=cursos`, sessão própria `cdq-auth`, Messenger `cursos_site`, `ecosystem.ts` com `cursos`). Rotas: `/` vitrine, `/curso/{slug}`, `/meus-cursos` (`GET /cursos/meus`), `/sobre`, `/privacidade`. Prévia de link: nginx manda robôs para `GET /cursos/og/{slug}` (miniatura do YouTube ou `og-image.png`). `profissionais.daquebrada.app.br/cursos[/slug]` redireciona 301 (nginx e SPA). Link "Cursos da Quebrada" em todos os menus/rodapés do ecossistema.
- **ADR-055** Aula = conteúdo escrito no projeto + vídeo hospedado fora. `course_lessons.content` (Markdown restrito, até 100 mil caracteres, renderizado como React pelo `LessonContent.tsx`, idêntico em `cursos-web/src/components/` e `frontend/src/modules/admin/cursos/`: títulos, listas, passo a passo, citações, caixas Dica/Atenção/Importante/Cuidado/Exercício/Resumo, código, imagens e links só https). Vídeo principal opcional (aula pode ser só leitura) e vídeos extras no meio do texto (link sozinho num parágrafo; o servidor reconhece e devolve em `embeds` — o cliente nunca monta iframe a partir do texto). `CourseVideo` aceita YouTube (vídeo, Shorts vertical, live, playlist), Facebook, Instagram (post/reel/IGTV, também o blockquote de incorporar), TikTok (vídeo e blockquote), Vimeo (inclusive não listado com hash), Dailymotion e Google Drive; links curtos (fb.watch, vm.tiktok.com) recusados porque exigiriam visitar o link. Formato vertical para Shorts/Reels/TikTok. CSP `frame-src` do nginx de `cursos.` = `CourseVideo::FRAME_HOSTS`.
- **ADR-056** Eventos da Quebrada (`App\Domains\Events`, `eventos-web/` porta 5182, 10º frontend, visual noturno na identidade amarelo/preto). Portal de coberturas (reportagem em Markdown restrito via `LessonContent`, vídeo pelo `CourseVideo`, galeria) e agenda (flyer, data/hora, local, cidade IBGE, estilos, classificação, preço, ingresso só de plataformas da lista, "Como chegar" e "Pôr na agenda" do Google). Publicação: Superadministrador/Editor do portal publicam direto; Repórter e parceiros aprovados (fotógrafo/produtor, `ev_partners`) enviam para revisão em `/admin/eventos`. Fotos em `ev_media` pelo mesmo `WebpConverter` (480/960/1600/2400, qualidade 84, sem EXIF/GPS, miniatura borrada, original apagado; fila `media`; envio em lote de 3 em paralelo com redução no aparelho para 2560 px; até 800 por cobertura). Público: curtir (cobertura/foto), comentar (sem links, filtro, 3/min, 5 denúncias ocultam), "Me achei!" (lista só da pessoa), baixar (JPEG 2400 px com marca d'água gerado por GD e guardado em cache), pedir remoção sem login (foto sai do ar na hora; equipe apaga de vez ou devolve, auditado). Prévia de link: nginx manda robôs para `/eventos/og/{cobertura|evento}/{slug}` com JPEG 1200×630 recortado da capa/flyer (`/eventos/og-img/{id}.jpg`).
- **ADR-057** Política da Quebrada (`politica-web/`, porta 5183, 11º frontend) é o portal de notícias com outro portal na mesma redação: `news_categories.portal` e `news_articles.portal` (noticias|politica; a editoria define), `state_uf` e `geo_scope` (municipal|estadual|nacional) preenchidos pelo `NewsWorkflow::geo` a partir do município do IBGE. Toda a API pública `/news/*` aceita `?portal=` (o `politica-web` acrescenta sozinho no `api()`), com filtros `uf`, `municipality_id` e `scope`, cache da capa por portal e `GET /news/places` (contagem por UF e por cidade). Front: cópia do `news-web` com "Sua região" no padrão IBGE (estado → cidade, guardado no navegador), `/estados` (grade das 27 UFs com contagem), `/estado/{uf}[/{município}]`, `/nacional` e o filtro estado/cidade/esfera em editorias, vídeos, últimas e busca. Pautas do leitor com `portal`. Editoriais iniciais criadas pela migração (prefixo `pol-`). Matéria de política nunca patrocinada. Prévia de link pelo nginx com `?portal=politica`.
- **ADR-058** Os filtros do IBGE do Política valem também no Notícias da Quebrada: "Sua quebrada" passa a ser estado → cidade de todo o Brasil (lista do IBGE, chave `ndq-place`; quem tinha escolhido cidade na lista antiga do DF/Entorno é migrado no navegador), `/estados`, `/estado/{uf}[/{município}]`, `/nacional` ("Brasil"), filtro estado/cidade/esfera em editorias, vídeos, últimas e busca, pauta com estado → cidade. `/regiao/{id}` antigo redireciona para `/estado/{uf}/{id}`. No painel, a matéria dos dois portais usa o mesmo seletor IBGE (estado, município e esfera).
- **ADR-059** Motorista da Quebrada (`motorista-web/`, porta 5184, 12º frontend; domínio `App\Domains\Rides`, migração 000045). Modelo mais simples que o da Uber: em vez de despacho automático, o passageiro vê os motoristas disponíveis perto (raio de 8 km; 20 km para frete) com o preço calculado pela tabela de cada um (`RideCatalog::price`: bandeirada + km + minuto + ajudantes, nunca abaixo da mínima), escolhe um e o motorista tem 40 s para aceitar (o motorista fica reservado nesse tempo; expira pela agenda a cada minuto e também na leitura). Status requested → accepted → arrived → in_progress (PIN de 4 dígitos do passageiro, 6 tentativas) → completed | cancelled | expired | declined. Tempo real pelo canal `user.{id}` (`MessengerEvent ride.*`); sem Reverb, as telas consultam a API. Posição do motorista enviada pelo site a cada 10 s só com a tela aberta (`POST /motorista/painel/posicao`), apagada ao ficar indisponível; a agenda desliga quem parou de mandar sinal. Google Maps Platform pelo backend (Places API New para busca, Geocoding para endereço do ponto, Routes API para rota, com cache) com chave de servidor; sem chave ou com falha, rota estimada (linha reta × 1,35, 24 km/h) marcada como estimativa. O mapa usa Google Maps JavaScript com chave de navegador própria ou MapLibre quando não há chave. Mercado Pago: só a estrutura de OAuth por motorista (conectar/desconectar, tokens `encrypted`), checkout desligado (`onibus.rides.checkout_enabled=false`). Promoções (`ride_promos`): cupom de loja liberado ao concluir a corrida (opcionalmente perto da loja) ou desconto na corrida bancado pelo motorista que aderir (`ride_promo_drivers`).
- **ADR-060** App nativo do Motorista em React Native com Expo (`motorista-app/`, SDK 58, RN 0.88, expo-router, react-native-maps com Google). Mesma API do site; login Google pelo navegador do sistema com `?app=motorista_app`, que devolve para `motoristadaquebrada://app/auth/retorno?code=` (troca pelo token em `/auth/exchange`, guardado no `expo-secure-store`). Localização só em primeiro plano (`ACCESS_BACKGROUND_LOCATION` bloqueada; o GPS e o envio de posição param quando o app vai para segundo plano). APK pelo EAS Build (perfil `preview`) ou Gradle local; chave do Maps SDK for Android por variável de ambiente no build.
- **ADR-061** Banco padrão PostgreSQL (16+, recomendado 17) no lugar do MySQL, em produção, Docker e documentação. O schema já era portável (Blueprint do Laravel, sem enum nem recurso só do MySQL); ajustes no código: presença dos profissionais filtrada por `WHERE` com a expressão (o PostgreSQL não aceita `HAVING` em apelido sem `GROUP BY`), booleanos comparados com `TRUE`, média de sessões calculada no PHP (sem `TIMESTAMPDIFF`), incrementos de `upsert` com coluna qualificada (`tabela.total + 1`, senão o `ON CONFLICT` acusa ambiguidade) e busca de texto pela macro `whereLikeText`, que no PostgreSQL usa `unaccent(coluna) ILIKE unaccent(?)` (extensão `unaccent` criada na migração 000046), mantendo o comportamento do MySQL de não diferenciar maiúsculas nem acentos. Backup do deploy com `pg_dump --format=custom` e volta com `pg_restore`. Testes automatizados seguem em SQLite.
- **ADR-062** Auditoria do banco dentro da Saúde do Sistema (`DatabaseAuditor`, comando `db:audit`, aba Banco de dados). Confere o banco real, não as migrações: padrão PostgreSQL, migrações pendentes, extensões, models × colunas, tipos × casts, índices dos upserts, chaves estrangeiras sem índice, colunas smallint perto do limite, autovacuum, consultas presas, conexões, taxa de cache e tamanhos. Roda diariamente às 04:45, no deploy e sob demanda (superadmin, auditado). O resultado fica em cache, vira a verificação "Auditoria do banco" da Visão geral e é escrito no log. A migração 000047 cria índice para toda chave estrangeira sem cobertura, porque o PostgreSQL não faz isso sozinho, ao contrário do MySQL.
- **ADR-063** Marceneiros da Quebrada (`marceneiro-web/`, porta 5185, 13º frontend; domínio `App\Domains\Marcenaria`, migrações 000048–000050, tabelas `mc_*`). Marketplace e SaaS de marcenaria dentro do ecossistema (mesma API, login Google, Messenger e Reverb), modelado para todas as fases do PROMPT MASTER: vitrine/tenant (`mc_workshops`) com equipe e papéis (owner, manager, designer, cutting_operator, assembler, collaborator → mapa de permissões em `McCatalog::PERMISSIONS`), CRM, pedidos de orçamento, visitas, conversas; engenharia (projetos com 15 estados, versões, requisitos com origem/confiança/validação, módulos, componentes, grafo de montagem, plano de corte, sobras, documentos técnicos, uso de IA); comércio (orçamentos versionados com snapshot de preço, pedidos de um vendedor, pagamentos com chave de idempotência, webhooks com request_id único, comissões em pontos-base, estornos, assinaturas, avaliações por pedido, garantias, cotações a fornecedores, estoque e financeiro). Fase 1 implementada: arquitetura, banco, multiempresa, identidade visual (amarelo/preto + madeira, Fluent, claro/escuro), marketplace com busca e vitrine, cadastro de profissionais, portfólio WebP/vídeo, pedidos, agenda, conversa, equipe, avaliações e painel do superadmin com regras comerciais. Fases 2–6 (IA, motor paramétrico, editor 3D, plano de corte, BOM, manual, orçamento automático, Mercado Pago marketplace, ERP) têm tabelas prontas e serão implementadas com testes dos motores. `ForeignKeyIndexer` cria índices das FKs no PostgreSQL. Papel novo `woodwork_admin`.
- **ADR-064** Marceneiros fase 2 — motor paramétrico e projetos. Motor em PHP puro (`App\Domains\Marcenaria\Engine`, sem Laravel) para ser testável sem framework: `ParametricEngine` com modelos balcão, aéreo, guarda-roupa e estante (`Modules/*`), regras construtivas em mm (`Rules`, personalizáveis por marcenaria em `mc_parametric_rules`), saída determinística (peças com fita e posição 3D, ferragens com a regra que gerou cada quantidade, grafo de ligações, avisos, erros e hash SHA-256 da geometria). Medidas nunca têm padrão: faltou medida = erro `missing_dimension`. `NarrativeInterpreter` extrai requisitos por regras (trecho de origem, confiança, número sem unidade vira pergunta); `MarcenariaAi` usa o Gemini da própria pessoa (mesmo `AiCredential` da redação) e passa a resposta por travas no servidor (chaves conhecidas, trecho citado precisa existir, medida precisa sair de número escrito, confiança ≤ 0,8, tudo pendente). Projetos com versões imutáveis (`snapshot` = entrada + resultado), requisitos por versão, estados com travas (`ProjectService::TRANSITIONS`), validação técnica (`projects.validate`) exige versão sem erro, nenhum requisito pendente e a conferência de `McCatalog::VALIDATION_CHECKLIST`; qualquer mudança derruba a validação. Visualização: Three.js (carregado sob demanda) e vista frontal SVG. Testes: projetos de referência calculados à mão em `backend/tests/Marcenaria/` (PHPUnit e `php scripts/marcenaria-selftest.php`, que roda sem Composer).
- **ADR-065** Marceneiros fase 3 — produção. `CuttingOptimizer` (PHP puro): MaxRects (BSSF/BLSF/BAF/bottom-left) e guilhotina (BAF/BSSF, divisão pelo eixo menor ou maior) com folga de serra e refilo; roda 16 a 32 variantes determinísticas (ordem, pontuação, giro) e fica com a de menos chapas novas, depois menos perda, depois maior retalho; peça com veio não gira em chapa com veio; usa retalhos do estoque antes de abrir chapa; guilhotina devolve a sequência de cortes. `AssemblyPlanner` monta o manual pelo grafo de ligações (fundo em canal e divisórias antes do tampo; fundo pregado depois de conferir o esquadro; corrediças na etapa das frentes). `Bom` calcula custo de material só com preços do catálogo (o que não tem preço fica listado à parte). Migração 000051: `mc_hardware.engine_key` (liga a ferragem da marcenaria à chave do motor), `mc_projects.material_choices`, resumo e finalização do plano. Trava de produção: finalizar plano e liberar documentos exige validação técnica da MESMA versão (número e hash). PDF pelo navegador (páginas `/imprimir/...` com marca PRELIMINAR quando não liberado); etiquetas com QR gerado no navegador (pacote `qrcode`).
- **ADR-066** Marceneiros fase 4 — comercial. `QuoteCalculator` (PHP puro, centavos, arredondamento para cima por etapa): materiais da lista de materiais (item sem preço bloqueia), serviços, custos indiretos, margem, desconto e imposto “por dentro”; comissão da plataforma (pontos-base + mínimo de `mc_settings`) é informativa e sai do valor recebido pelo split. Orçamento versionado com `price_snapshot`; envio exige validação técnica da versão atual; aceite exige a mesma versão (projeto mudou = orçamento novo) e cria pedido de um vendedor. `OrderFlow` controla as transições (produção só com projeto validado e plano de corte final). Mercado Pago “Split de Pagamentos 1:1” conforme a documentação oficial consultada em 13/12/2026: OAuth por marcenaria (só o dono liga; tokens criptografados; renovação com refresh_token), preferência do Checkout Pro criada com o token da marcenaria e `marketplace_fee`, `X-Idempotency-Key`, `external_reference` = chave do pagamento; webhook grava tudo (`request_id` único), valida `x-signature` (HMAC-SHA256 do manifesto `id;request-id;ts`, `MpSignature`) e só então consulta `/v1/payments/{id}` e confere referência, valor e moeda — o retorno do navegador nunca aprova. Estorno total pela API. Baixa manual só se `offline_payment_allowed`. Garantia legal de 90 dias registrada na conclusão (CDC art. 26, II). Checkout desligado por padrão (`MARCENARIA_CHECKOUT_ENABLED=false`) até testar no sandbox; projetos digitais e cobrança de assinaturas ficaram para depois.
- **ADR-067** Marceneiros — gestão da marcenaria e fluxo do cliente. `OperationsService` reúne quadro de produção (Kanban por etapa de `McCatalog::PRODUCTION_STAGES`, responsável e prazo), estoque (`mc_inventory` + `mc_inventory_movements`; entrada, saída e ajuste que define o saldo; só itens lançados são controlados; plano de corte finalizado baixa chapas novas e o início da produção baixa as ferragens ligadas ao motor), financeiro (contas a pagar/receber; venda paga gera entrada bruta e, no Mercado Pago, tarifa e comissão como saídas já pagas; no pagamento manual a comissão fica em aberto; estorno gera saída; lançamento vindo de pagamento não se edita), fluxo de caixa (`Engine/CashFlow`, PHP puro, testado à mão), rentabilidade por pedido (retrato do orçamento − comissão − tarifa) e desperdício dos planos finais, e garantias (vencem sozinhas; acionamento registrado). Fluxo do cliente: estado “Em acabamento” (`in_production → finishing → ready`), “Aguardando aprovação” quando o cliente abre o orçamento enviado, agendamento de montagem (`mc_visits.kind = assembly`, só com pedido pronto/em transporte e uma ativa por pedido), anexos privados na conversa (foto, áudio gravado no navegador, vídeo, PDF; disco `local`, entregues só pela API com token) e pedido de aprovação formal de alteração. Antes de ir para a IA, o texto do cliente passa pelo `Engine/Redactor` (tira e-mail, CPF, CNPJ, telefone, CEP e número da casa; mantém medidas). Backup diário com `pg_dump` + arquivos privados (`infrastructure/backup`).
- **ADR-068** Marceneiros — fornecedores, projetos digitais e planos. **Fornecedores** (`mc_suppliers`, seção 20): cadastro próprio do usuário (documento e telefone criptografados), fica em análise até a equipe aprovar; cobertura por UF. **Cotações** (`mc_rfqs`/`mc_rfq_responses`): a marcenaria monta a partir da lista de materiais do projeto (`RfqComparator::itemsFromBom` — sem os preços dela e sem dados do cliente) ou de itens avulsos, envia por área+região ou por convite; o fornecedor responde item a item; o total é sempre recalculado (`RfqComparator`, PHP puro, centavos arredondados para cima, empate por prazo e depois por id) e a comparação mostra o mais barato completo, o mais rápido e a compra dividida. Escolher gera conta a pagar; receber dá entrada no estoque só dos itens que existem no catálogo. **Projetos digitais** (`mc_digital_products`, seção 19): só de projeto validado com plano final; o pacote (3D, plano, lista sem preços, manual) é congelado na criação; arquivos extras no disco `local`; compra = pedido `kind=digital` sem projeto, comissão por `digital_product_commission_bp` + `commission_min_cents` (`DigitalSale`); o conteúdo só sai com pedido pago, o primeiro acesso conclui o pedido (antes disso cabe estorno) e os downloads usam `URL::temporarySignedRoute` de 10 minutos amarrado a pedido, arquivo e comprador; arquivo retirado depois de vendido continua para quem já comprou. **Planos**: mesmo padrão do Profissionais — a marcenaria pede, a equipe ativa depois de receber (registro em `mc_subscriptions`, despesa lançada no financeiro da marcenaria), o agendador devolve ao gratuito no vencimento. Cobrança online de planos e venda de créditos de IA ficam para depois (exigem consultar a documentação oficial de assinaturas do provedor e teste real).
- **ADR-069** Marceneiros — publicidade e preparação do WhatsApp. **Publicidade**: dois espaços novos no sistema de anúncios do ecossistema (`marceneiro_banner` na busca e na loja de projetos prontos; `marceneiro_fornecedores` no painel, em Cotações e Catálogo), vendidos pelo fluxo de anunciantes já existente (planos, campanhas, cobrança, moderação); os fornecedores patrocinados só aparecem com a regra `supplier_ads_enabled` ligada, lida fora do cache do catálogo; anúncio sempre identificado e sem AdSense. **WhatsApp** (seção 22, "prepare integração futura"): interface `Integrations/WhatsApp/WhatsAppGateway` com o único conector `UnconfiguredWhatsApp`; consentimento explícito por pessoa (`mc_notification_prefs`, telefone criptografado, data de aceite e de saída; sair apaga o número e a fila); `McNotifier` só enfileira (`mc_whatsapp_outbox`) com provedor configurado + consentimento + modelo aprovado por evento (`services.whatsapp.templates`); o texto leva só o assunto (`WhatsAppNotifier::text`). Sem provedor, nada é gravado. Implementar um provedor exige consultar a documentação oficial e testar com conta real antes de ligar.
- **ADR-070** Marceneiros — cobrança de serviços de segundo nível, **toda liberada**. Serviços listados em `McCatalog::PAID_FEATURES` (gerar versão, IA, plano de corte, liberação de documentos, orçamento automático, cotação com fornecedores, publicar projeto digital, assistente do cliente), cada um com regra em `mc_charge_rules` criada **desligada e sem preço**: interruptor, quem paga (marceneiro ou cliente, conforme o serviço permite), preço por uso, franquia grátis do mês (o plano pode dar mais com a chave `free_<serviço>` nos limites) e anotação; só o superadmin muda, com auditoria. Todo uso é medido em `mc_usage_events` (mesmo grátis) para decidir com números. Decisão pura em `Engine/ChargeDecision`: desligada/sem preço → liberado; dentro da franquia → liberado; marceneiro paga → carteira pré-paga (`mc_wallets`/`mc_wallet_entries`, recarga lançada pela equipe depois de receber; sem saldo, 402); cliente paga → a taxa entra no próximo orçamento do projeto como item “Serviços da plataforma”, somada à comissão (vai para a plataforma no split; a marcenaria recebe o mesmo) e fica “faturada” quando o pedido é pago; sem projeto, carteira do cliente. Projeto sem cliente vinculado não é cobrado. Se a ação falha depois de registrada (orçamento), o uso é cancelado e estornado.
- **ADR-071** Marceneiros — prontidão e integrações opcionais (itens 9 e 10 do checklist da VPS), todas desligadas sem credencial. **Prontidão** (`ReadinessService`, Admin → Marceneiros → Prontidão): confere ao vivo servidor, regras comerciais, pagamentos, publicidade e comunicação, mostrando só “preenchido/vazio”, nunca o segredo. **Antivírus**: `Support/Security/VirusScanner` (PHP puro, protocolo INSTREAM do clamd, testado contra um clamd falso com socket real) + `UploadGuard` em anexos da conversa, arquivos de projeto digital e mídias da rede de mensagens; ligado e fora do ar = upload recusado. **Arquivos privados**: `PrivateFiles` grava no disco `ONIBUS_MEDIA_DISK` (local ou S3 privado), guarda o disco de cada arquivo e entrega por stream autenticado. **WhatsApp**: conector `MetaCloudWhatsApp` (POST graph.facebook.com/{versão}/{PHONE_NUMBER_ID}/messages, modelo com `language.policy=deterministic`, conforme a documentação oficial consultada em 14/12/2026), escolhido só com `WHATSAPP_PROVIDER=meta_cloud` e credenciais; não testado. **Cobrança da plataforma** (`PlatformCheckout`, `mc_platform_charges`): recarga da carteira e compra de plano pelo Checkout Pro com o Access Token da aplicação da própria plataforma (sem split); confirmação só pelo webhook assinado já existente + consulta a /v1/payments/{id}, conferindo referência `plat_…`, valor e moeda; idempotente; estorno de recarga desconta da carteira. Desligada sem `MARCENARIA_PLATFORM_CHECKOUT_ENABLED`. **AdSense** no site do Marceneiros só com consentimento (LGPD) e espaço programático ligado. **Chamadas de voz e vídeo** na conversa: WebRTC ponto a ponto; o servidor só repassa a sinalização (`mc.call` no canal privado), registra “Chamada · N min” na conversa e entrega credenciais TURN temporárias (`TurnCredentials`, padrão coturn `use-auth-secret`); Nginx libera câmera e microfone só no próprio site.
- **ADR-072** Marceneiros — tutorial com balões. Motor próprio, sem biblioteca (`marceneiro-web/src/tour/Tour.tsx`): escurece a tela, destaca o elemento marcado com `data-tour` (rola até ele, inclusive na barra de abas horizontal do celular), mostra o balão com seta abaixo ou acima conforme couber, e oferece Pular, Voltar, Próximo e Entendi; teclado (Esc, setas), foco no balão, `role=dialog`, respeita “reduzir movimento”. Roteiros por tela e perfil em `tour/tours.ts` (cliente: início, busca, vitrine, conversa, compra; marceneiro: painel, projeto, conversa; fornecedor); passo `optional` some se o alvo não estiver na tela (aba sem permissão, função desligada). Aparece sozinho na primeira visita de cada tela; concluir ou pular grava em `mc_user_tours` (na conta, para não repetir em outro aparelho) e no aparelho para quem não entrou — ao entrar, o que foi visto sobe para a conta. `version` do roteiro faz ele reaparecer quando mudar bastante. Botão “?” fixo reabre as dicas da tela; em Avisos dá para mostrar todas de novo.
- **ADR-073** Marceneiros — ERP/PDV, Fase 1 (fundação). Plano completo em `docs/ERP_PDV_ARQUITETURA.md`. Tudo dentro do domínio `Marcenaria` (prefixo `mc_`), reaproveitando clientes, materiais, pedidos e o motor de engenharia — sem cadastro paralelo. Novas tabelas `mc_branches` (filial; CNPJ/endereço/telefone criptografados), `mc_warehouses` (depósito: geral, chapas, retalhos, showroom, veículo) e `mc_role_profiles` (perfil de acesso sob medida); `mc_inventory.warehouse_id`; `mc_orders.channel/branch_id/seller_user_id`; `mc_plans.modules` e `mc_workshops.module_overrides`. Toda marcenaria nasce com Matriz (MAT) e Depósito principal (DEP) — as antigas ganham os dois na migração e o estoque vai para o DEP. Papéis novos: vendedor, caixa, financeiro, compras, entregador; permissões agrupadas em `McCatalog::PERMISSION_GROUPS`. Membro com perfil usa as permissões do perfil (dono sempre total); **ninguém concede permissão que não tem** e ninguém muda o próprio acesso. Módulos (`McCatalog::ERP_MODULES`) só limitam quando `erp_module_gating` estiver ligado (desligado = tudo liberado, como na cobrança de segundo nível). Painel executivo (`Erp/DashboardService` + motor puro `Engine/Kpi`): números só do banco, por período/canal/filial com comparação ao período anterior; custo/margem só com `costs.view` e financeiro só com `finance.view`; exporta CSV (auditado). Indicadores que dependem de fases futuras aparecem listados como “ainda não medidos”, nunca com número inventado. Front: menu lateral agrupado e recolhível (§37), faixa rolável no celular, paleta Ctrl+K / “/”, telas Painel executivo, Filiais e depósitos, Perfis de acesso; perfil escolhido em Equipe.
- **ADR-074** Marceneiros — ERP/PDV, Fase 2A (PDV, produtos e caixa). Migração 000059. **Produtos** (`mc_products`) são a camada de venda: SKU, código de barras (dígito verificado), código de balança (PLU), unidade (unidade, chapa, m, m², m³, kg, kit, hora, diária, corte, furo, peça), dimensões, custo, preço, mínimo/máximo, dados fiscais só para conferência; chapa aponta para `mc_materials` (o tamanho vem do catálogo técnico, sem segundo cadastro). **Tabelas de preço** (`mc_price_tables` + `mc_product_prices`) com vigência; sem preço na tabela vale o do produto. Importação CSV com relatório por linha. **PDV** em tela cheia (`/pdv/{marcenaria}`): toque e teclado (F2 busca, F4 cliente, F8 suspende, F9 recebe), leitor USB como teclado, câmera (BarcodeDetector), etiqueta de balança EAN-13 prefixo 2 (peso ou preço, configurável), QR `mc:p:{id}`/`mc:o:{id}`, peça cortada com área, cortes, fita e política (área ou chapa inteira) pelo motor puro `Engine/PosPricing` (espelho TS em `pages/pos/pricing.ts`, conferido por `scripts/pos-pricing-check.mjs`), sobras, item avulso (só com “alterar preços”), cliente rápido, vendedor, desconto por item e geral com limite da marcenaria (acima disso só com `pos.discount`), acréscimo, suspender/retomar, cancelar (`pos.cancel`, motivo; devolve estoque, lança devolução no caixa aberto e estorno no financeiro), fila de corte do balcão e cupom 58/80 mm pela impressão do navegador **sempre marcado “documento sem valor fiscal”**. **Pagamento** misto com troco só em dinheiro (`PosPricing::settle`), cartão/Pix/transferência **conferidos pelo operador** (gravado como `confirmation=operator`, nunca como confirmação eletrônica), boleto/a prazo viram contas a receber parceladas (`Engine/Installments`; cliente obrigatório). **Caixa** (`mc_cash_registers/sessions/movements`): vários caixas por filial, um turno aberto por caixa (índice parcial), movimentos imutáveis com operador e hora, sangria/transferência com motivo e limitadas ao dinheiro da gaveta, fechamento com contagem por cédula (`Engine/CashCount`) e diferença justificada; relatórios por operador e por caixa. **Sem internet** (seção 34): catálogo no IndexedDB, fila de vendas com `client_uuid` (idempotente no servidor), só dinheiro e maquininha; na sincronização vale o preço cobrado e toda diferença (preço, desconto acima do limite, estoque, sobra já vendida, turno) vira aviso para conferência. O servidor recalcula tudo; total enviado pelo aparelho nunca é aceito. Ajuste de inventário passa a exigir `stock.adjust`. Vendas do PDV entram no painel executivo como canal “PDV (balcão)”.
- **ADR-075** Marceneiros — ERP/PDV, Fase 2B (comercial). Migração 000060. **Mercado Pago no PDV** pela API de Orders, com a conta OAuth da própria marcenaria, conforme a documentação oficial consultada em 14/12/2026 (resumo e regras em `Payments/MpOrders.php`): Pix por QR na tela (`type online`, `payment_method pix/bank_transfer`, `payer.email` obrigatório, validade mínima de 30 min) e maquininha Point em modo PDV (`type point`, `terminal_id`, valor com 2 casas, crédito/débito/Pix na maquininha; listagem `GET /terminals/v1/list` e modo PDV `PATCH /terminals/v1/setup`). Toda chamada leva `X-Idempotency-Key`; a cobrança (`mc_pos_charges`, referência `pdv-{id}-{aleatório}` sem dado pessoal) só vira aprovada pela notificação do tópico **order** (mesma validação `x-signature` do ADR-066) seguida de `GET /v1/orders/{id}` conferindo referência e valor — divergência nunca aprova; Point em `action_required` vira “conferir no visor”. A venda só aceita o pagamento com a cobrança aprovada, desta venda e deste valor (`confirmation=api`); cobrança não se reaproveita. Cancelar venda estorna no Mercado Pago (`POST /v1/orders/{id}/refund`) **antes** de mexer no sistema. Cobrança paga sem venda aparece no Caixa para estornar. Tudo desligado por `MARCENARIA_POS_MP_ENABLED` até testar com usuário de teste e maquininha real. **Trocas e devoluções** parciais (`mc_pos_returns`, `returned_quantity`): valor proporcional ao pago (descontos rateados por `PosPricing::allocate`, acréscimo não volta), devolvido em dinheiro (caixa aberto), **crédito do cliente** (`mc_customer_credits`, razão imutável, saldo = soma, trava o cliente ao gastar) ou **vale-compra** (`mc_vouchers`, código de 10 caracteres sem letras ambíguas, saldo parcial, validade opcional); venda com devolução não é cancelada inteira. Formas `store_credit`/`voucher` (`confirmation=internal`, sem lançamento financeiro novo); cancelamento devolve o saldo. **Cupom por e-mail** (Laravel Mail; sem SMTP só vai para o log). **CRM** (seção 13): funis Kanban (`mc_crm_pipelines/stages/deals/activities`, funil padrão com as 12 etapas do prompt criado no primeiro uso, etapas aberto/ganho/perdido, perda exige motivo), origem do lead (`McCatalog::LEAD_SOURCES`), atividades com lembrete, importação dos pedidos do marketplace para o funil, e **ficha 360° do cliente** com PF/PJ, CPF/CNPJ (validado, criptografado, mascarado), endereço criptografado, contato responsável, preferências de material/acabamento e histórico (balcão, marketplace, projetos, pedidos, visitas, garantias, negócios, atividades). PDV ganhou atalho para o fluxo de projeto (motor de engenharia, sem cálculo paralelo).
- **ADR-079** Marceneiros — ERP/PDV, Fase 5B (propostas, contratos e fiscal preparado). Migração 000064. **Proposta** sobre o orçamento existente (`mc_quotes`, sem tabela paralela): prazo, garantia, condições, formas e **cronograma de pagamento por etapa** (`Engine/Proposal::schedule`, pontos-base que somam 100%, centavos exatos; gatilhos aprovação, início da produção, entrega, conclusão ou data). Ao enviar, o conteúdo fica congelado com **hash** (`Proposal::hash`, JSON canônico); proposta enviada não muda (nova condição = nova versão). **Link público protegido**: token aleatório de 48 caracteres, só o SHA-256 no banco, mostrado uma vez, expira na validade e pode ser revogado; mostra a proposta sem custos/margem, imprime em PDF pelo navegador e permite **aprovar** (nome + CPF/CNPJ + confirmação), **pedir alteração** ou **recusar**. Cada decisão é imutável (`mc_quote_decisions`: versão, hora, nome, documento mascarado + HMAC, e-mail criptografado, IP, navegador, hash do conteúdo, canal link/conta/presencial); conteúdo que não confere com o hash é recusado. O aceite pela conta do cliente e pelo link usam o mesmo `CommerceService::orderFromQuote` (preços da proposta congelada). **Conversões**: pedido, ordem de produção (só com validação técnica), contas a receber pelo cronograma (`mc_order_payment_stages`: "na aprovação" e "em data" já cobram; os demais cobram quando o pedido muda de etapa — `moveOrder` → `billStages`; pagamento integral pelo Mercado Pago cancela parcelas não pagas para não cobrar em dobro), reserva de chapas (`StockService::reserve`) e rascunho de compra das faltas do projeto (MRP). **Contratos**: 7 modelos iniciais por tipo (fabricação, venda, serviços, montagem, instalação, projeto digital, kit) marcados "sujeito à revisão jurídica"; editar o texto cria nova versão com revisão pendente e a marcenaria registra quem revisou; campos `{{…}}` vêm do pedido e o que faltar fica `[[campo — preencher]]` e bloqueia o envio (`Engine/ContractText`); texto final congelado com hash; aceite eletrônico simples pelo link (nome, documento mascarado, IP, navegador, data); provedor de assinatura eletrônica preparado (`MARCENARIA_ESIGN_PROVIDER`, campos de envelope) e não usado sem integração homologada. **Fiscal preparado e desligado** (seção 27): configuração por empresa (regime, ambiente homologação, IE/IM, séries e numeração, CSC criptografado), **certificado A1** aberto com `openssl_pkcs12_read`, guardado criptografado em disco privado, nunca devolvido; **regras fiscais versionadas** (CFOP, CST/CSOSN, código de serviço e alíquotas em pontos-base informadas e aprovadas pelo contador, vigência — nada fixo no código; mudar cria versão nova); **pré-nota** montada de venda do balcão (NCM e GTIN do produto) ou pedido e conferida por `Engine/FiscalCheck` (regime, certificado válido, série/número, regra vigente, NCM 8 dígitos, GTIN válido, CSOSN no Simples, CST no regime normal, código do serviço e ISS na NFS-e); emissão responde 503 `fiscal_disabled` enquanto a biblioteca oficial (NFePHP) não estiver instalada, homologada e ligada (`MARCENARIA_FISCAL_ENABLED`) — nunca simula autorização, e todo comprovante segue "sem valor fiscal".
- **ADR-080** Marceneiros — ERP/PDV, Fase 6A (entregas, montagens, app do montador, garantia e assistência). Migração 000065. **Logística** (seção 29): veículos (`mc_vehicles`, modelo `DeliveryVehicle`), equipes (`mc_crews`, membros validados na marcenaria + terceirizados por nome) e agendamentos (`mc_deliveries`, EN-) de entrega, montagem, ambos ou visita de assistência, a partir do pedido (endereço do pedido e data da montagem pedida pelo cliente aproveitados; endereço e telefone criptografados). **Roteiro do dia** por `Engine/RoutePlan` (haversine, vizinho mais próximo + melhorias por realocação e inversão; paradas sem coordenada vão para o fim; distância em linha reta, a tela manda conferir no mapa; exige a localização da marcenaria). **Volumes** com etiqueta VOL- (QR) ligados às peças PC- do pedido; checklist de carregamento e de ferramentas; não sai com checklist aberto ou volume não carregado. Estados scheduled → loading → in_transit → on_site → completed/failed/cancelled; o pedido acompanha pelas transições existentes (`CommerceService::moveOrder`, a caminho → em montagem → concluído), pulando as já passadas; se o fluxo não permitir, a ação segue e devolve um aviso. **Conclusão**: quem recebeu, CPF/CNPJ só mascarado, assinatura desenhada (foto privada), nota e comentário; termo de conclusão com código SHA-256 (`Engine/AfterSales::term`); ocorrência aberta vira pendência no termo e o pedido não conclui. **Ocorrências** (avaria, peça faltando/errada, medida, acesso…) com fotos; pedido de peça abre chamado de assistência. **App do montador**: `/painel/{id}/montagem/{job}` no celular, com endereço e rota no mapa, ligação, projeto 3D, manual de montagem (`ProductionService::assembly`), ferragens do BOM, peças, checklists, leitura de volume, ocorrências, fotos e aceite; permissão `logistics.execute` e só os trabalhos da própria equipe/motorista (`assertCrew`). **Assistência** (seção 25): chamados (`mc_service_tickets`, AT-) do cliente (Minhas compras, com fotos), do painel ou de ocorrência; sugestão de cobertura por `AfterSales::warranty` sobre `mc_warranties` (decisão humana); especificação original (projeto, materiais, ferragens, peças com chapa e lote); peças com preço (sem preço = custo incompleto); custos por `AfterSales::cost` (custo/hora do centro de trabalho escolhido; nada estimado); fora da garantia, cobrança vira conta a receber pelo `FinanceService` (exige `finance.manage`); ordem de reposição RP- no PCP; visita técnica entra na agenda de entregas; histórico imutável (`mc_ticket_events`) e nota do cliente após resolvido. Permissões novas: `logistics.view/manage/execute`, `service.view/manage`.
- **ADR-081** Marceneiros — ERP/PDV, Fase 6B (pessoas e portal do cliente). Migração 000066. **Pessoas** (seção 28): o acesso continua no vínculo do painel (papéis e perfis, ADR-073); `mc_employees` (CL-) é a ficha de cada colaborador — próprio ou terceirizado, com ou sem acesso —, função (marceneiro, projetista, vendedor, operador, auxiliar, montador, motorista, administrativo, caixa, terceirizado), documento criptografado e mascarado, custo/hora informado pela marcenaria (só visível com `costs.view`) e matrícula para a folha. **Apontamento de horas** (`mc_time_entries`) por projeto, ordem de produção e etapa (medição, projeto, produção, acabamento, montagem, entrega, assistência, vendas, administrativo, treinamento): a própria pessoa aponta (até 7 dias para trás, nunca no futuro), sem sobreposição no mesmo dia (`Engine/Workforce::overlaps`), e a gestão aprova ou recusa com motivo — ninguém aprova as próprias horas; lançamento pela gestão já nasce aprovado. Horas aprovadas fora da fábrica entram no **custeio** do projeto (`CostingService`: montagem/entrega → Montagem, demais → Horas de trabalho) pelo custo/hora de cada pessoa; sem custo/hora o custo fica incompleto; produção já vem do PCP e não é contada de novo. **Produtividade** por pessoa: horas aprovadas por etapa, ocupação sobre a jornada da marcenaria (`Workforce::available`/`utilizationBp`, só para quem é da casa), etapas do PCP concluídas, entregas/montagens, chamados resolvidos e vendas — sem ranking automático. **Bonificações/comissões** e **despesas com reembolso** (comprovante privado por `PrivateFiles`) passam por aprovação e viram contas a pagar no financeiro por ação explícita (`finance.manage`); reembolso com projeto entra no custo dele. **Documentos** e **treinamentos** com validade e alerta (vencido / vence em 30 dias). **Agenda** e **histórico de serviços** montados das entregas, etapas do PCP e chamados. **Folha**: conferência mensal (horas, bonificações, reembolsos, matrícula) e planilha CSV para o contador (`Workforce::payrollCsv`, proteção contra fórmula) — integração com sistema de folha fica preparada pela matrícula, sem envio automático. **Portal do cliente** (seção 30, `/meu-portal`): identidade do cliente é a conta única do ecossistema (raiz Ônibus da Quebrada, mesma tabela `users`) — sem cadastro, senha ou link mágico próprio da Marceneiros; o CRM só liga `mc_customers.user_id` a essa conta. Uma visão só, com os mesmos dados do ERP — o que precisa do cliente (orçamento, contrato, pagamento), cada pedido com etapa, parcelas do cronograma (pago / a pagar / na etapa), fabricação (etapa e progresso do PCP), entregas e termo, contratos (leitura e **aceite pela conta**, mesmo registro do link com usuário, IP e hash — `ContractService::signByAccount`), notas fiscais só quando autorizadas (hoje nenhuma; aviso de documento sem valor fiscal), manual de montagem e cuidados para imprimir, garantia, assistência e avaliação; orçamentos, projetos (3D) e visitas.
- **ADR-082** Marceneiros — ERP/PDV, Fase 7A (assistente com ferramentas fechadas e avisos automáticos). Migração 000067. **Assistente** (seção 32, `/painel/{id}/assistente`): a pergunta vira UMA ferramenta de uma lista fechada de 13 (faturamento, projetos mais lucrativos, chapas a comprar, projetos atrasados, parcelas vencidas, vendedores, estoque baixo, economia com sobras, custo real de um projeto, máquinas e manutenção, orçamentos sem resposta, chamados abertos, entregas agendadas). Por padrão, por regras (`Engine/AssistantRouter`: palavras-chave + período em português — hoje, ontem, esta semana, semana passada, mês passado, este ano, nome do mês, últimos N dias); com o Gemini da própria pessoa (opcional), a IA só devolve nome da ferramenta, período e termo de busca num esquema JSON fechado, e o servidor valida tudo (`AssistantRouter::sanitizeAi`: ferramenta da lista, datas até hoje e até 5 anos, busca só letras/números). Cada ferramenta lê pelos serviços existentes (Dashboard, Costing, MRP, Finance, Stock, Machine, Logistics…) e exige a permissão correspondente de quem pergunta; o texto e os números da resposta são montados no servidor — o modelo nunca responde, nunca gera SQL e nenhuma ferramenta escreve (nada de preço, pagamento, exclusão ou emissão). A pergunta passa pelo `Redactor` e fica registrada (`mc_assistant_logs`: modo, ferramenta, argumentos, resultado ok/sem ferramenta/sem permissão/erro); chamada ao Gemini em `mc_ai_request_logs`; o modo IA passa por `ChargeService` (`erp_assistant_ai`, desligado). **Avisos automáticos** (seção 33): caixa de avisos persistente (`mc_notifications`, sino no topo e `/avisos`) + evento em tempo real `mc.notice`; por evento (depois do commit): orçamento enviado, orçamento aprovado, pagamento confirmado (cliente e financeiro), produção iniciada e concluída, entrega e montagem agendadas (remarcação avisa de novo); por data (agendador diário 07:10): parcela do cronograma perto do vencimento, fim da garantia, material em falta (MRP) e documentos/treinamentos vencendo. Cada marcenaria liga/desliga e define as antecedências; `mc_automation_logs` (único por aviso + referência + marco, gravado com ON CONFLICT DO NOTHING) impede repetição e não quebra a transação de quem chamou; falha de aviso nunca derruba a ação. WhatsApp segue o ADR-069 (o `mc.notice` não vai para o WhatsApp).
- **ADR-083** Marceneiros — ERP/PDV, Fase 7B (relatórios gerenciais). Sem migração. **29 relatórios** (seção 35) em `Erp/ReportService`, por grupo: Vendas (por período, vendedor, cliente, produto, canal, curva ABC, comissões), Financeiro (faturamento, lucratividade, fluxo de caixa realizado, contas a pagar, contas a receber, inadimplência por idade, documentos fiscais), Estoque (saldo e valor, inventário/contagens, giro e cobertura, consumo de materiais, consumo de ferragens), Chapas (aproveitamento por plano, desperdício e descarte por mês, sobras reaproveitadas com economia), Produção (ordens concluídas com dias e atraso, produtividade por pessoa, horas de máquina real × previsto, retrabalho/não conformidades) e Pós-venda (entregas, montagens com pontualidade e nota, garantias com chamados). Cada relatório lê pelos serviços e tabelas existentes (Dashboard, Finance, Costing, Stock, Workforce…; nenhum cálculo paralelo), exige a permissão do seu grupo e devolve colunas tipadas (texto, inteiro, número, dinheiro, %, data) + linhas + totais; colunas de custo/margem saem sem `costs.view`. **Exportação**: CSV (`;`, BOM, proteção contra fórmula) e Excel `.xlsx` gerado sem biblioteca (`Engine/Xlsx`: números como números, dinheiro com 2 casas, datas como datas, título, cabeçalho fixo e linha de total — só precisa da extensão zip, já exigida); **PDF** pela página de impressão `/imprimir-relatorio/{w}/{chave}` (A4 paisagem, "salvar como PDF" do navegador), como nas outras impressões do sistema. Período até 2 anos; exportação auditada (`marcenaria.report_export`). Curva ABC e giro em `Engine/Report` com casos à mão. A tela antiga de relatórios (pedidos com custo do orçamento) foi substituída pela de Lucratividade; o endpoint antigo continua.
- **ADR-084** Marceneiros — ERP/PDV, Fase 8 (homologação). Migração 000068. **Empresa demonstrativa** (`Erp/DemoCompany`, comando `php artisan marceneiro:demo`): "Marcenaria Exemplo (demo)" montada pelos serviços reais — equipe com papéis, clientes, preços fictícios, máquinas, produtos do balcão com estoque, conta e despesas fixas, 5 projetos gerados pelo motor (com escolha de chapas, plano de corte e validação), orçamentos enviados, pedidos em várias etapas (avançados por `moveOrder`, **sem Payment** — pagamento fictício não é registrado como real), etapas do PCP com tempos, 24 vendas de balcão em dinheiro de demonstração, entrega concluída com termo, montagem agendada, chamado de assistência, fichas e horas. Cada etapa isolada (falha vira aviso no relatório). Vitrine em rascunho (fora do marketplace); em produção só com `--allow-production`. As pessoas fictícias (@demo.daquebrada.local) **não têm senha**: o login é a conta única do ecossistema, então `--member=email:papel` liga contas reais e `--customer=email` faz uma conta real virar a cliente da cozinha (portal). `--remove` apaga na ordem que as chaves restritivas exigem (comissões → pagamentos → pedidos → projetos → marcenaria) e só as pessoas fictícias. **Comentários internos** (`mc_comments`) em projetos, pedidos e ordens de produção (seção 33): quem vê o item comenta, @Nome avisa a pessoa, só o autor apaga em até 15 minutos, cliente não vê. **Homologação**: `scripts/erp-bateria.sh` (motores, auditorias, 14 suítes do ERP, suíte completa, rotas, migrações pendentes, builds; relatório em `storage/logs`), `scripts/audit-tenant.py` (todo método do painel com `$workshop` passa por `access->member`, inclusive via helpers; toda rota aponta para método existente), `docs/HOMOLOGACAO_ERP.md` (roteiro manual por papel com a demo), `docs/MANUAL_ERP_MARCENEIROS.md` (manual por função) e `docs/AUDITORIA_ERP.md` (47 seções do PROMPT MASTER).
- **ADR-085** Marceneiros — lacunas da auditoria do ERP. Migração 000069. **Importação de Excel** sem biblioteca: `Engine/XlsxReader` lê a primeira aba do .xlsx (textos compartilhados e em linha, números, booleanos, datas pelo formato da célula, valor calculado das fórmulas) com travas contra arquivo malicioso (sem DTD/entidades — XXE —, limite de tamanho descompactado e de linhas) e converte para o CSV que o importador de produtos do PDV já usa (mesmas regras e permissões); ida e volta com o `Engine/Xlsx` testada, e lido também de arquivos do openpyxl e do LibreOffice. **Superadmin** (seção 42): aba *Uso por empresa* (usuários ativos, projetos, pedidos e vendas de balcão em 30 dias, pedidos de IA, espaço dos arquivos privados do ERP, chamados abertos, última atividade, módulos) — só contagens, sem abrir dados privados; aba *Segurança* com a trilha de ações sensíveis do `audit_logs` (equipe/perfis, módulos, exportações, cancelamentos, estornos, descontos, fechamento de caixa, contratos, preços, pagamentos manuais) com filtro, e a própria consulta é auditada; aba *Suporte*. **Suporte da plataforma** (`mc_support_tickets`/`mc_support_messages`, SP-): a marcenaria abre chamado em *Suporte da plataforma* (quem edita a empresa vê todos; os demais, os próprios; até 20 em aberto), a plataforma responde pelo superadmin e quem abriu recebe o aviso; mensagens imutáveis.
- **ADR-086** WhatsApp CRM com IA (`whatsapp-crm/`, Python/FastAPI, painel em `frontend/` › `/atendimento`). Um número de WhatsApp Business atendido por até 4 atendentes (contas Google do ecossistema, vinculadas pelo e-mail no 1º acesso; superadmin administra). **Conector por QR code (WhatsApp Web, `neonize`/whatsmeow), não oficial, escolhido pelo responsável ciente do risco de bloqueio**; o conector é uma interface (`connectors/base.py`) com simulador para testes, e a Cloud API oficial (ADR-069) continua preparada no backend. Proteções: sem disparo em massa nem início de conversa, limite por minuto, intervalo por conversa, “digitando…”, SAIR, grupos/status fora. Robô: regras sem IA + Gemini opcional que **só classifica** (saída validada); resposta sempre montada com dados reais — linhas/horários (`/lines`), notícias (`/news/articles`), situação de pedido do Marceneiros pelo endpoint interno `POST /internal/whatsapp/order-status` (token próprio `WHATSAPP_CRM_INTERNAL_TOKEN`, 404 sem token, só responde se o telefone do WhatsApp for o do cliente do pedido, comparando DDD + 8 dígitos) e dúvidas frequentes cadastradas; sem dado, passa para pessoa. Fila com distribuição automática (menos conversas primeiro, limite por atendente), horário de atendimento, transferência, assinatura do atendente, reenvio de falha, funil de 6 etapas, etiquetas, notas, histórico, indicadores e auditoria. Telefone e mensagens criptografados (Fernet, `WACRM_DATA_KEY`) e busca por HMAC; tempo real por WebSocket com ticket de uso único. Tabelas `wa_*` no mesmo PostgreSQL, criadas pelo serviço; processo único (`--workers 1`), Supervisor + Nginx em `/whatsapp-crm/`. Conexão real com o WhatsApp não testada neste ambiente.
- **ADR-087** Site central `daquebrada.app.br` (`hub-web/`) com login central. Site institucional em páginas (Início, Sobre, Serviços por área, Uma conta para tudo, Minha conta), com visual suave (fundo creme, amarelo só de destaque, mesma marca), cada página leva à seguinte; notícias e rádio ao vivo pelas APIs públicas só na área Informação. Login: Google com `?app=hub`; a ida para outro site já conectado usa `POST /auth/handoff {app}`, que gera o mesmo código de uso único do login (lista fechada `GoogleAuthController::FRONTS`, sem URL vinda do navegador, sem `hub`/app nativo, auditado `identity.handoff`) e manda para `/auth/retorno` do site, que já existia em todos — nenhum site foi alterado. `POST /auth/logout-all` encerra todos os tokens (auditado). A lista de destinos do login passou a ser uma constante (`FRONTS`), com o mesmo comportamento de antes. Nginx com `www` → raiz e CSP restrita à API.
- **ADR-088** Barbeiros da Quebrada (`barbeiros.daquebrada.app.br`, `barbeiros-web/`, domínio `App\Domains\Barbearia`, tabelas `bb_*`, migração 000070). Marketplace de barbearias com agendamento (motor puro de horários livres em minutos do dia, fuso America/Sao_Paulo, reserva com `lockForUpdate` no barbeiro), fila pelo celular por token de 24 caracteres, caixa com comissão (desconto rateado, comissão arredondada para baixo) e fechamento do dia, clientes e campanhas só dentro do site e só para quem aceitou ofertas (`bb_follows.offers`, limite 4 a cada 30 dias), avaliações e feed de cortes (selo verificado por atendimento concluído; 3 denúncias escondem). Sinal pelo Mercado Pago com OAuth de cada barbearia (Checkout Pro com o token dela, taxa da plataforma zero, aprovação só por webhook assinado + consulta de `/v1/payments/{id}`), desligado por `BARBEARIA_CHECKOUT_ENABLED=false`. Loja de produtos masculinos por app Nuvemshop da plataforma (`read_products`, API 2025-03, cópia em `bb_store_products` a cada 30 min, compra feita na Nuvemshop pelo `canonical_url`; a Storefront API foi descartada por depender de liberação manual). Superadmin em `/admin/barbeiros` sem acesso a agenda, caixa ou clientes das barbearias.
- **ADR-102** Mecânicos da Quebrada (`mecanicos.daquebrada.app.br`, `mecanicos-web/`, domínio `App\Domains\Mecanica`, tabelas `me_*`, migração 000085, papel `mechanic_admin`). Um frontend com site e painel da oficina; a equipe usa o `/admin` único. Agenda com o banco como fonte da verdade: motor puro `Engine/Slots`, trava da oficina na transação e chave de repetição no pedido; o Google Agenda entra como leitura de ocupado e cópia dos eventos, com fila de reenvio e conflito decidido pela pessoa. O login do Google da pessoa continua separado da autorização da agenda da oficina: mesmo cliente OAuth e mesmo endereço de retorno, com consentimento próprio, estado de uso único e conclusão feita por quem começou. Escopos mínimos `calendar.events.owned` e `calendar.calendarlist.readonly`. Do Places só fica o Place ID, porque os termos não deixam guardar o resto; a nota do Google só aparece com o mapa do Google pelo mesmo motivo, e sem a chave de navegador o mapa é MapLibre com OpenStreetMap. Verificação de propriedade só pelo Perfil da Empresa (desligada até o Google aprovar o acesso) ou por documento conferido pela equipe. Acompanhamento sem conta por link com HMAC. Descartado: iframe do Google Maps com a nota, raspagem de avaliações e mensagem automática de WhatsApp sem provedor oficial.
- **ADR-107** Delivery Food da Quebrada (`deliveryfood.daquebrada.app.br`, `delivery-web/`, domínio `App\Domains\Delivery`, tabelas `dl_*`, migração 000088, papel `delivery_admin`). Um frontend com site, painel da loja e área do entregador; a equipe usa `/admin/delivery`. Entrada só com Google (escolha de Jones em 26/12/2026). O dinheiro vai direto à loja: cada uma liga a própria conta do Mercado Pago por OAuth, e a cobrança é criada com o token dela; por isso a comissão padrão é anotada no acerto (`dl_ledger`), e o split fica opcional, porque depende de conta elegível no Mercado Pago. Aprovação só por consulta à API depois do aviso assinado. Estados do pedido numa máquina única (`Engine/OrderFlow`), contas em `Engine/` sem Laravel. Entregador da loja, rede própria por cidade ou serviço de fora registrado à mão; nenhuma API de entrega contratada. Motorista e Delivery não dividem cadastro de entregador, porque os documentos e a aprovação são diferentes.
- **ADR-106** Página de apresentação do ecossistema (`/conheca` no `hub-web/`), pedida por Jones em 26/12/2026. Os vídeos ficam no YouTube e o superadministrador cola o link em `/admin/apresentacao`; o servidor guarda só o código do vídeo por espaço, numa lista fechada (`PresentationVideos::SLOTS`), em `system_settings` (sem migração), e monta o endereço com o `CourseVideo`. Espaço vazio não vira player: a página mostra os ícones da área. Sem número de usuários, promessa de ganho ou depoimento que não seja real. `conheca.html` é gerado no build para a prévia do link, que não executa JavaScript.
- **ADR-105** Envio de vídeo da TV por serviço externo (migração 000087, `tv_uploads`), escolha de Jones em 26/12/2026. Interface `Integrations\Tv\VideoHost`, com `BunnyVideoHost` (Bunny Stream): o servidor abre o vídeo e assina a autorização TUS (24 h, só daquele vídeo); o arquivo vai do navegador direto ao serviço, que prepara as qualidades e entrega HLS ao site e à Roku. A chave da conta nunca chega ao navegador. O aviso do serviço precisa de assinatura HMAC e só dispara uma consulta: vale a situação respondida pela API, também conferida a cada 5 min (`tv:uploads`). Vídeo que ainda está sendo preparado não publica. Apagar no serviço é ação da pessoa e só para vídeo sem uso. Sem as chaves, o envio fica desligado e o resto da TV funciona igual. Descartados: guardar vídeo na VPS (disco, banda e conversão) e Cloudflare Stream (cobra por minuto guardado e assistido, mais previsível e em geral mais caro para acervo).
- **ADR-104** App da TV para Roku (`tv-roku/`, BrightScript e SceneGraph, sem biblioteca de terceiros no pacote). Usa a mesma API pública da TV com `?aparelho=roku`: `Support\TvApp` filtra tudo (início, canais, busca, grade, ao vivo) para o que toca no app, só MP4 e HLS, com cache separado, porque a Roku não oferece player do YouTube e proíbe abrir outro app. A API passou a mandar `time` pronto no fuso da TV, pois o aparelho não converte fuso de outra região, e `playable` na transmissão. Descartados: Direct Publisher (encerrado pela Roku), plataformas prontas pagas e um app que só espelha o site (a Roku não tem navegador). Histórico e lista ficam no aparelho; não há login no app.
- **ADR-103** TV da Quebrada (`tv.daquebrada.app.br`, `tv-web/`, domínio `App\Domains\Tv`, tabelas `tv_*`, migração 000086, papéis `tv_editor` e `tv_contributor`). O servidor guarda só o endereço do vídeo (provedor + referência, conferidos por `Engine\Source`) e nunca hospeda nem retransmite: YouTube pelo player oficial sem cookies, carregado só depois do toque; MP4 e HLS só em `https` e de domínio liberado pelo superadministrador (`media_hosts`). "Ao vivo" exige transmissão ligada e sinal na fonte, conferido a cada minuto por `StreamProbe` (interface; YouTube Data API ou lista HLS); três falhas tiram o selo. A grade de gravados diz "No ar agora", nunca "Ao vivo". Horários em UTC no banco e fuso da emissora em `tv_settings`. Publicar exige responsável e base do direito de exibição, com prazo opcional que tira do ar. Audiência por somas do dia, com token de reprodução e tempo medido pelo servidor, sem IP nem pessoa. Canais ficam no primeiro nível do endereço: `TvCatalog::RESERVED` guarda os nomes das telas, repetidos no Nginx. As rotas públicas da TV saem do limite geral da API (120 por minuto por IP), porque nas operadoras de celular muita gente usa o mesmo IP, e têm limites próprios. A CSP do site aceita `https:` em `media-src` e `connect-src`, já que os domínios de vídeo são do painel; em troca, `script-src` só acrescenta `www.youtube.com`. Navegação por setas própria (`app/remote.ts`), sem biblioteca. Rejeitado: envio de arquivo de vídeo para a VPS, simular transmissão e plugin de TV.
- **ADR-089** Integrações de marketing (`/admin/marketing`, só superadmin). Google (GA4, Measurement Protocol, Tag Manager, Google Ads, AdSense, arquivo do Search Console), Microsoft (Clarity, UET, BingSiteAuth.xml), Meta (Pixel, token da API de Conversões, código de teste), TikTok (Pixel, Events API, código de teste), Pinterest, LinkedIn e X. Valores na mesma `integration_settings` (criptografados, grupo `marketing` em `IntegrationSettings::KEYS`), aplicados ao `config('marketing.*')` por cima do .env; catálogo em `App\Domains\Marketing\Support\MarketingCatalog`. Os sites recebem só IDs públicos por `GET /marketing/tags/{site}`, separados em `analytics` e `marketing`; o componente `src/marketing/` (idêntico em todos os sites) só carrega cada categoria depois do consentimento, guardado no cookie `dq_consent` do domínio `.daquebrada.app.br` (vale para todos os sites), nunca nas rotas excluídas (painéis, telas operacionais, login, links com token) e manda as páginas sem query string. Verificação de propriedade: arquivo HTML do Google e `BingSiteAuth.xml` servidos pelo nginx de cada site via API; meta tags não, porque os robôs não executam o JavaScript dos sites (DNS TXT é o caminho recomendado). Tokens de servidor só são usados, por ora, no "Testar conexão" (evento único com código de teste e `external_id` fixo, `App\Integrations\Marketing\HttpServerEventsClient`); eventos de conversão pelo servidor ficam pendentes. O aviso único substitui o antigo `ConsentBanner` do app do Ônibus (o AdSense continua só com consentimento de publicidade).
- **ADR-101** Expansão regional do Botecos (migração 000084). Estado → município → bairro → estabelecimento, usando os municípios do IBGE e os bairros já existentes; `bt_cities` só diz onde o Botecos atua, com o endereço da página, e cidade nova entra pelo painel. Cidade e bairro são obrigatórios para enviar o cadastro; bairro digitado fora da lista entra na lista oficial quando a equipe aprova. Página da cidade em `/{slug}`, com os nomes das telas reservados (`BtRegion::RESERVED`, repetidos no nginx). Edição sem cidade marcada vale para todas as ligadas. A ficha, os pesos e o desempate são da edição, nunca do município, para a nota ser comparável; a classificação por município é um recorte da mesma conta, congelado com o resultado. Coordenador municipal é o papel `boteco_coordinator` ligado ao município em `role_user.municipality_id`, sem tabela nova: cuida de cadastros, visitas, reportagens e eventos da própria cidade, e não vê notas nem mexe em regra, resultado ou prêmio. Reportagens e eventos reaproveitam Notícias (editoria Gastronomia) e Eventos, com a revisão de cada um; as pautas dos leitores, que têm contato, ficam só com a redação. Visualizações das páginas são contadas no servidor por dia (`bt_page_views`), sem dado do visitante. Descartado: um subdomínio por cidade.
- **ADR-100** Botecos da Quebrada (`botecos.daquebrada.app.br`, `botecos-web/`, domínio `App\Domains\Botecos`, tabelas `bt_*`, migração 000083). Um só frontend com três áreas (site, lojista e jurado) e o painel da equipe dentro do `/admin` único, com o papel novo `boteco_admin`. Reaproveita login, municípios e bairros, anúncios (`botecos_banner`), marketing com consentimento e o conversor de fotos; não repete nada do ERP da Lojas. Ficha do jurado imutável com HMAC encadeado por edição, em vez de assinatura digital com certificado, que exigiria um certificado por jurado. Notas em inteiros (décimos na ficha, centésimos na média) para a conta não depender de arredondamento de ponto flutuante. Resultado congelado na publicação; reabrir exige motivo. WhatsApp e rota por redirecionamento do servidor, para contar o clique e não expor o número. Planos e destaques ligados à mão pela equipe até existir cobrança testada. A identidade visual é a do ecossistema, por decisão de Jones em 25/12/2026, no lugar da identidade própria da primeira versão. Descartado: ler dados do Google Meu Negócio, que exigiria autorização da conta do lojista.
- **ADR-099** Lista de novidades no WhatsApp CRM (`services/news.py`). Pedido original: extrair contatos de grupos para uma lista de transmissão. Não foi feito, porque quem está em um grupo não autorizou receber mensagem e o envio em massa pela conexão não oficial pode bloquear o número. No lugar, um link `wa.me` (e QR code) com a frase "Quero receber novidades (origem)": a pessoa escreve primeiro, e o CRM grava `news_at` e `news_origin` e confirma. A própria mensagem é a prova do aceite. SAIR tira da lista sem desligar o robô. A equipe pode tirar, nunca incluir. O CRM não envia para a lista; o canal do WhatsApp pode ir junto na confirmação.
- **ADR-098** Ficha do ecossistema, metas e satisfação no WhatsApp CRM. A ficha consulta `POST /internal/whatsapp/customer` (mesmo token da situação de pedido) e mostra pedidos do Marceneiros, campanhas e anúncios do Carangos, Imóveis e Gambiras das contas com aquele telefone, sem valor de pedido, e-mail, documento ou sobrenome. Como o telefone fica criptografado, `Identity\Services\PhoneAccounts` monta um índice HMAC em cache por 10 min (sem número aberto); com muitas contas, trocar por coluna de hash. Só vale para quem já escreveu: um número digitado pela equipe não abre dados de ninguém. O telefone do cadastro é declarado, e a tela avisa. O CRM não guarda cópia. Metas mensais ficam em `wa_settings` (`goals`) e contam só negócios ganhos com valor. A pesquisa (`services/survey.py`) é uma pergunta de 1 a 5 na mensagem de encerramento, desligada por padrão; só a nota sozinha, em até 24 h, conta como resposta; nota 1 ou 2 cria tarefa interna.
- **ADR-097** Arquivos no WhatsApp CRM (`wacrm/media.py`). Guardados criptografados em disco, um por mensagem, com nome sorteado e fora do banco, para não inchar o PostgreSQL. O download roda depois de a mensagem entrar, para não atrasar a conversa nem o robô. O envio recebe o arquivo puro no corpo, com nome e legenda em cabeçalho (sem dependência de formulário e sem dado pessoal no log). Foto enviada é refeita sem EXIF, voz vira OGG/Opus pelo ffmpeg e documento segue uma lista fechada de extensões. Só tipos conhecidos saem como `inline`. Visualização única não é guardada, em respeito a quem mandou.
- **ADR-096** Vendas no WhatsApp CRM (`wacrm/services/sales.py`, `wacrm/sales_routes.py`). O funil deixa de ser uma etapa do contato e passa a ser de **negócios** (`wa_deals`), porque a mesma pessoa pode ter mais de uma compra em andamento. Valor em centavos e opcional: sem valor aparece como "Sem valor" e é contado à parte, nunca estimado, e por isso não há previsão por probabilidade. Etapas abertas e motivos de perda ficam no banco, "Ganho" e "Perdido" são fixas e perder exige motivo. Tarefa é lembrete interno e nunca manda mensagem. Cliente cadastrado à mão não abre conversa; ao escrever, é reconhecido pelo telefone (com ou sem o nono dígito), que não pode ser editado porque confere a identidade na situação de pedido. Colunas novas em tabela existente entram sozinhas na subida (`ADDED_COLUMNS`, só acréscimo). Exportar contatos e apagar os dados de um cliente (LGPD): só administrador, com auditoria.
- **ADR-095** Tabela FIPE no Carangos pela Fipe API v2 (Parallelum), serviço de terceiros, porque a FIPE não tem API oficial. Só o servidor consulta (`FipeClient`), sempre com o mês de referência no pedido, já que o provedor guarda cada endereço por até 24 dias; a resposta fica em cache até a referência seguinte, com teto diário próprio e pausa após falha. O anúncio guarda código e ano/combustível escolhidos nas listas (`fipe_code`, `fipe_year`) e uma cópia do valor do mês com a referência, para os cartões da busca não consultarem o provedor; o agendador troca essa cópia a cada tabela nova. Consulta por placa ficou de fora. Detalhes em `docs/CARANGOS_DA_QUEBRADA.md`.
- **ADR-094** Linhas internas do DF pela SEMOB (`Integrations/Semob/SemobTimetable` + `TimetableImporter`). Lê duas camadas do GeoServer público, horários e nome/tarifa, sem o desenho do trajeto. O fim de validade e os dias fora do padrão viram calendários próprios (`SSSSSNN|2026-12-27`), com `ends_on`; tabela vencida não aparece ao passageiro. Domingo vale também para feriado. Linha dividida entre empresas fica com a que tem mais partidas. Operador pessoa física não tem o nome guardado (LGPD): a linha entra sem empresa. Arquivo com colunas diferentes ou menos de 500 linhas não importa nada.
- **ADR-093** Trajeto da linha gerado pelo rastreio (`RouteFromTracking` + `RouteTrace`, PHP puro). Usa só operações encerradas dos últimos 30 dias: descarta GPS ruim, corta onde faltou sinal e a volta feita na mesma operação, exige pelo menos 3 viagens no mesmo sentido e guarda só os trechos por onde a maioria passou. Se a maioria das viagens recentes sair do trajeto gerado, ele é refeito. `line_variants.route_source` diz a origem (`tracking`, `manual`, vazio = importado); só `tracking` é trocado sozinho. O passageiro vê "Trajeto feito pelo rastreio dos ônibus", e a validação da linha (dado oficial) não muda. Guarda o caminho e o número de viagens, nunca veículo ou profissional. Sentido sem trajeto grava o histórico a cada 10 s, em vez de 30 s; a retenção é a mesma.
- **ADR-092** Câmera do locutor no servidor de vídeo próprio (sem YouTube, para não arriscar bloqueio por direitos autorais). O AzuraCast só trabalha com áudio, então o vídeo roda num MediaMTX em container separado (`deploy/video`): recebe RTMP do OBS em `live/<slug>`, só repassa (sem recodificar) e entrega HLS pelo nginx em `radio.daquebrada.app.br/video/`. Publicar exige a chave da rádio, conferida pela API (`POST /radio-web/video-auth`, com segredo do `.env`); só o SHA-256 da chave fica no banco e ela aparece uma vez ao ser gerada. Assistir é público e sem som (o áudio continua no player da rádio). Sem gravação e sem API do MediaMTX ligada.
- **ADR-091** Painel de controle único. `frontend/src/modules/admin/catalog.ts` é o mapa de setores, telas, abas e papéis; dele saem a página inicial do painel, o menu e a busca, e um teste falha se uma tela de `/admin` ficar fora. `GET /admin/pending` (`PendingWork`) soma as filas por setor com a mesma regra de acesso de cada controller; gestor de empresa conta só a própria. O mapa só esconde o que a pessoa não usa: quem autoriza continua sendo o servidor. Descartado: juntar os painéis da Lojas, das barbearias e das marcenarias numa tela só (são de cada empresa ou de outro sistema; entram como atalho). Acesso pelo menu lateral: botão de engrenagem "Configurações Administrativas" no Ônibus e nos 12 sites com menu que abre da esquerda (`src/components/AdminAccess.tsx`, idêntico), só para os papéis de `ADMIN_ROLES`; abre já conectado por `POST /auth/handoff {app: onibus, to: painel}`, com destino por nome em lista fechada. O site central tem o mesmo botão no menu e em Minha conta (`hub-web/src/components/AdminAccess.tsx`).
- **ADR-090** Conta central para a Lojas da Quebrada e a Loja na Rua (ERP), sem unir bancos. Código de autorização com PKCE (S256) sobre o login central: o sistema manda a pessoa para `daquebrada.app.br/auth/conectar`, ela confirma o envio de nome e e-mail, e o servidor do sistema troca o código (60 s, uso único, guardado por hash) em `POST /auth/connect/{client}/token` com o segredo dele. A resposta traz só `sub`, `name`, `email` e `email_verified`; `sub` é um UUID por pessoa e por sistema (`connect_links`). Descartados: copiar cadastros entre bancos (cada site gravaria no banco do outro) e Laravel Passport (o `/oauth/authorize` dele usa sessão, e os sites usam token). Lista fechada em `config/connect.php`, desligada por `CONNECT_ENABLED=false`.
- **ADR-078** Marceneiros — ERP/PDV, Fase 5A (financeiro e custeio). Migração 000063. **Sem tabela paralela**: `mc_financial_transactions` ganha plano de contas, centro de custo, conta prevista, projeto, competência, principal baixado, documento, recorrência, renegociação e motivo de estorno; títulos antigos continuam valendo (categoria antiga cai na conta pelo `legacy_category`; liquidado sem movimento conta pela data de pagamento). **Plano de contas gerencial** (`mc_chart_accounts`, modelo inicial `McCatalog::DEFAULT_CHART`, grupos do DRE receita/deduções/custo/despesa/financeiro/fora; editável, **sem alíquota**), **centros de custo**, **contas** (banco, caixa, carteira, Mercado Pago, cartão; número só com os 4 últimos dígitos; saldo = inicial + movimentos). **Movimentos imutáveis** (`mc_fin_movements`): baixa parcial com juros e desconto (`Engine/Finance::settle`, nunca passa do saldo), estorno = movimento oposto e título "estornado" (nada é apagado; título com baixa só muda por estorno; título de venda só pela própria venda), cancelamento só sem baixa, transferências em par. Situações separadas: previsto, vencido, parcial, liquidado, cancelado, estornado, renegociado. **Recorrências** geram os títulos dos próximos 60 dias (idempotente por recorrência + vencimento). **Renegociação** troca títulos em aberto por novas parcelas (originais ficam "renegociados"). **Inadimplência** por idade (`Finance::aging`). **Fluxo** realizado × previsto por mês e **projeção diária** de saldo (`Finance::projection`); **DRE gerencial** por competência ou caixa, por centro de custo (`Finance::dre`; adiantamentos/aportes fora). **Comissões** de vendedores pelo percentual informado na hora (nada fixo). **Conciliação** (`mc_bank_statements`/`_lines`): OFX 1.x/2.x lido por texto (sem parser XML), CSV com colunas escolhidas e o **relatório de dinheiro liberado do Mercado Pago** (colunas da documentação oficial consultada em 18/12/2026; só `RECORD_TYPE=release`; líquido = `NET_CREDIT_AMOUNT − NET_DEBIT_AMOUNT`, tarifa `MP_FEE_AMOUNT`) em `Engine/StatementParser`; linha repetida não entra (`fitid` único por conta); sugestões por valor exato + data ± 7 dias + texto (`Finance::match`) e, no Mercado Pago, pelo `SOURCE_ID` do pagamento (pedido ou cobrança do PDV); conciliar baixa o título (líquido + tarifa fecham o bruto e a tarifa vira despesa, sem duplicar a do pedido), lança novo, registra transferência/saque ou ignora. **Custeio por projeto** (`Erp/CostingService` + `Engine/ProjectCost`): previsto pela lista de materiais do motor e tempos estimados; realizado pelas chapas físicas (parte do custo após o rateio das sobras), sobras usadas, etapas apontadas (estação = trabalho, máquina = hora de máquina + energia pela potência e preço do kWh), retrabalho, contas a pagar do projeto pelo plano de contas (terceiros, frete, consumíveis, montagem, impostos, tarifas, comissões) e despesas indiretas (% configurável); margem (lucro ÷ preço) e markup (lucro ÷ custo) separados; dado faltante marca incompleto, nunca vira zero. Rentabilidade por tipo de móvel, modalidade e material principal.
- **ADR-077** Marceneiros — ERP/PDV, Fase 4 (engenharia e produção). Migração 000062. **PCP** (seção 20): etapas configuráveis por marcenaria (`mc_operation_types`; 16 etapas do prompt criadas no primeiro uso com tempo e máquina **em branco** — nada inventado), cada ordem de produção ganha etapas (`mc_production_operations`) com responsável, máquina/estação, datas previstas e reais, tempo estimado e executado (pelos eventos imutáveis `mc_operation_events` e `Engine/ShopFloor::minutes`), checklist, fotos (WebP em disco **privado**, servidas só pelo painel autenticado), observações, registro de materiais usados (a baixa de estoque continua pelo plano de corte e pelo pedido) e dependências. **Liberação da fabricação** só com a validação técnica do projeto (`technical_validated_at` e não preliminar) e etapas definidas; iniciar exige ordem liberada, dependências concluídas e máquina ativa; concluir exige checklist completo e, se a etapa pede, inspeção aprovada. O Kanban antigo (`stage`) segue a primeira etapa aberta pelo mesmo `moveCard` (baixa das chapas em corte, ADR-076). **Programação** por capacidade finita (`Engine/Scheduler`: uma etapa por vez em cada máquina, janela diária = capacidade da máquina, dias úteis e início do expediente da marcenaria, prioridade → prazo → ordem; dependência circular fica de fora e é avisada; etapa sem tempo conta 0 e é listada). Visões: prioridades, quadro de etapas, calendário, cronograma (Gantt), capacidade por máquina (% do dia) e carga por pessoa (minutos; jornada individual entra com o módulo de funcionários). **Máquinas** (seção 22, `mc_work_centers`, `mc_maintenances`): dados técnicos, custo/hora (`costs.view`), potência (kWh estimado do uso), capacidade diária, uso pelas etapas apontadas, preventiva por horas de uso ou data e corretiva que para a máquina (o PCP não deixa iniciar etapa nela). **Nenhum comando é enviado a equipamentos**; `integration_note` só registra o formato oficial previsto. **Qualidade** (seção 23): checklists por tipo (10 tipos, itens iniciais editáveis), inspeções imutáveis; reprovada abre não conformidade (`mc_nonconformities`, NC-) com causa, gravidade, peça perdida, retrabalho como nova etapa da mesma ordem e custo do erro (`ShopFloor::reworkCost`: área da peça × custo da chapa física ou preço do catálogo + minutos do retrabalho × custo/hora da máquina + extras; sem preço marca incompleto, nunca estima); Pareto das causas (`ShopFloor::pareto`). **Rastreio por peça** (seção 24): cada peça do plano de corte **final** vira `mc_production_pieces` com código único PC-0000001 e QR `mc:pc:{código}`, ligada à chapa física de origem; leitura no chão de fábrica registra o passo uma vez (`mc_piece_events`, único por peça+passo), concluir uma etapa registra o passo nas peças restantes (anotado); histórico da chapa (lote) ao pedido e ao cliente. **MRP** (seção 21, `Erp/MrpService` + `Engine/Mrp`, sem tabela própria e sem cálculo paralelo): chapas do plano de corte (motor de engenharia) e ferragens do resultado da versão (pela `engine_key`, mesmo caminho da baixa); demanda de pedidos aguardando pagamento/pagos (chapas + ferragens) e em produção (só chapas enquanto o plano não é final); atende por reserva do projeto → estoque livre → pedidos de compra aprovados/enviados pela data → compra nova em hoje + prazo do último fornecedor; mostra necessidade bruta e líquida, data ideal de compra, disponibilidade e atraso por ordem; gera rascunhos de pedido (mesmo `ordersFromSuggestions`, origem `mrp`) e reserva chapas para o projeto.
- **ADR-076** Marceneiros — ERP/PDV, Fase 3 (estoque e compras). Migração 000061. **Chapas individuais** (`mc_sheets`, código CH-000001 com etiqueta Code 39): material do catálogo técnico (sem segundo cadastro), medidas, veio, lote, custo, depósito e local; situação disponível → reservada → em corte → consumida (ou danificada/descartada, com baixa no estoque) e histórico imutável (`mc_sheet_events`). **Reserva exclusiva** por projeto com trava de linha (chapa de outro projeto = 409; sem chapas livres suficientes = 422). Ao finalizar o plano de corte (`ProductionService::finalize`) a chapa reservada do projeto — ou a disponível mais antiga — vai para “em corte” e as sobras geradas herdam **custo proporcional à área** (`Engine/SheetCosting::split`: sobras arredondadas para baixo, o resto fica no projeto), sem custo em dobro; mover o cartão para depois do corte consome a chapa. **Sobras** ganham código SB-, veio, depósito, condição (boa, com marcas, danificada), origem, custo, descarte com motivo e anúncio opcional com preço (`prices.edit`) que aparece na vitrine (`GET /marceneiro/profissionais/{slug}/sobras`, sem custo); o PDV lê o código SB-. Economia com reaproveitamento por período (`SheetCosting::savings`). **Inventário** (`mc_stock_counts`): foto do saldo na abertura, contagem, fechamento que ajusta só o que diferiu (`stock.adjust`), diferença em valor pelo custo médio. **Compras**: fornecedores privados da marcenaria (`mc_vendors`; CPF/CNPJ validado, criptografado, mascarado e com hash para achar duplicado), código do item no fornecedor com fator de conversão (`mc_vendor_items`, aprendido no recebimento), histórico de preços; pedido de compra PC- (rascunho → aguardando aprovação → aprovado → enviado → recebido em parte/recebido), aprovado na hora por quem tem `purchasing.approve` ou até o limite configurado (`purchase_auto_approve_cents`, vazio = sempre pede aprovação). **Recebimento** RC- a partir do pedido ou do **XML da NF-e** (`Engine/NfeParser`: recusa DOCTYPE/ENTITY, `LIBXML_NONET`, chave com dígito verificador; a mesma chave não entra duas vezes; aviso se o destinatário não for a marcenaria): aceita/recusa por item, lote, custo médio ponderado (`mc_inventory.avg_cost_cents`, `SheetCosting::weightedAverage`), chapas criadas por unidade, contas a pagar pelas duplicatas da nota (se a soma bater) ou parcelas mensais, avaliação do fornecedor (prazo e qualidade). **Devolução ao fornecedor** com baixa de estoque e crédito a receber. **Sugestão de compra** (`Engine/PurchaseNeeds`): abaixo do mínimo ou comprometido por projeto, descontando pedidos em aberto, agrupada por fornecedor em rascunhos de pedido. A NF-e importada é só leitura de dados — nenhum documento fiscal é emitido.
- **ADR-046** Localização do Profissionais no padrão IBGE com GPS: Estado e Município sempre da lista oficial (códigos IBGE de 2 e 7 dígitos exibidos no formulário), região e bairro; ponto GPS opcional do profissional (base de atendimento) e do pedido, arredondado a ~110 m, validado (Brasil e até 60 km do centro do município escolhido) e oculto da API pública. Sugestão de município pelo GPS via centro mais próximo (`/geo/nearest`). Distâncias reais (haversine) no aviso de pedidos e na lista de pedidos, com pré-filtro por centros de município; busca "Perto de mim" com filtro e ordenação em SQL (aproximação equiretangular, válida para as distâncias de até 80 km usadas) e `COALESCE` para cair no centro do município quando não há GPS.
- **ADR-045** Profissionais da Quebrada (marketplace de serviços): domínio `Pros` com árvore de áreas/serviços editável (conselho exigido por serviço), perfis com selo de documento (HMAC do CPF/CNPJ, foto em disco privado apagada após a decisão) e registros em conselho conferidos; quatro formas de contratar (pedido de orçamento com até N propostas, pedido direto, serviço com preço fixo, horário na agenda) que convergem num único registro de contratação com ciclo pedido → combinado → concluído (só o cliente conclui) e avaliação só depois disso. Aviso de pedidos por raio entre centros de municípios (IBGE) e raio de cada profissional. Conversa do marketplace própria (`pro_threads`), ligada ao contexto, sem links e com alerta automático de golpe, separada do Messenger social. Sem intermediação de pagamento. Cobrança modelada (planos, créditos por pedido com extrato e devolução, destaque pago limitado e marcado) mas desligada por configuração no banco (`pro_settings`); ativação manual pela equipe com auditoria até haver gateway. Prévia de compartilhamento do perfil reaproveita o gerador de cartões da Cultura (ADR-044).
- **ADR-044** Open Graph da Cultura para Facebook e WhatsApp: robôs (lista do `map $news_preview_bot`) recebem HTML só com metatags para perfil, publicação e grupo. Imagem do perfil é um cartão JPEG 1200×630 gerado com GD/FreeType (desenho em 2× e redução, fonte Inter OFL no repositório), guardado no disco público com nome derivado do conteúdo (troca de dado = nova URL, sem depender de limpar cache das redes) e trava por perfil. Fotos de post/grupo convertidas de WebP para JPEG. Falha no cartão cai na imagem padrão do site (registrada no log).
- **ADR-043** Currículo do agente cultural no estilo LinkedIn: tabelas próprias para credenciais (diploma, certificado, curso, prêmio, reconhecimento, edital) e atividades (trajetória com período e "atual"). Itens são declarados; selo "conferido" só pela equipe, removido quando o agente altera dados conferíveis. Links limitados a domínios oficiais ou à lista fechada de plataformas (mantém a regra 15); foto do documento pelo pipeline WebP, com aviso para cobrir dados pessoais.
- **ADR-042** Notícias da cultura por RSS/Atom de sites oficiais: fontes cadastradas pelo painel (moderação, assessoria de cultura, editores), sem fonte pré-carregada. Coleta pelo agendador (`cultura:news`, 15 min), com intervalo por fonte, ETag/Last-Modified, recuo exponencial em erro e pausa após 20 falhas. Proteção contra SSRF: só https, domínios públicos da lista configurável (`gov.br`, `leg.br`, `jus.br`, `mp.br`, `def.br`, `ebc.com.br`), sem IP/porta, DNS conferido e fixado (CURLOPT_RESOLVE), redirecionamentos revalidados, limite de tamanho e tempo; parser recusa DOCTYPE/ENTITY e usa LIBXML_NONET. Guarda só título, resumo curto em texto puro e link (sem copiar a matéria nem imagens), com atribuição à fonte; leitura completa no site do órgão. Duplicatas por hash do guid por fonte. Testado só com feeds simulados.
- **ADR-041** Estados e municípios oficiais do IBGE e mapa dos agentes culturais: comando `geo:ibge` lê a API de Localidades (estados com região, municípios com código de 7 dígitos) e, com `--centroids`, a malha municipal em GeoJSON para calcular o centro de cada município (centroide do maior polígono). Casa pelo código IBGE ou pelo slug `nome-uf` (mantém os IDs do DF e Entorno); municípios novos entram inativos para não inflar Ônibus/Imóveis/Gambiras/Carangos, e a Cultura lê todos por `GET /geo/states/{UF}/municipalities`. Se o IBGE falhar, nada é gravado. Localização do agente cultural só com consentimento, arredondada em ~1 km, invisível ao público; sem ponto, o painel usa o centro do município. Painel com cluster no MapLibre, indicadores e CSV sem contato nem coordenada, com auditoria. Importador testado só com respostas simuladas.
- **ADR-040** Filtro da Cultura por perfil cultural e lugar: segmento cultural com os valores exatos da lista "Segmento cultural da atividade" do padrão de dados da PNAB (MinC/SNIIC), atuações (ocupações) próprias agrupadas por segmento, perfil com até 4 segmentos e 4 atuações extras. Busca em cascata segmento › atuação › UF › cidade › RA, com endpoint de contagens em que cada etapa ignora o próprio filtro e os dependentes. Coluna `municipalities.uf` (cópia da sigla do estado, mantida no `saving` do model) criada também para corrigir consultas de Imóveis, Gambiras, Carangos e Cultura que já liam esse campo.
- **ADR-039** Cultura da Quebrada como sétimo frontend (`cultura-web/`): rede social da cultura independente no mesmo backend (domínio `Culture`). Participante (16+, faixa declarada) separado do perfil de artista (um por conta); cachê "a partir de", pedido de orçamento e projetos de edital só 18+. Links ilimitados por plataforma de lista fechada (domínios conferidos), com players oficiais montados no servidor e carregados só ao tocar (YouTube sem cookies; CSP `frame-src` no Nginx). Feed por consulta (quem sigo + meus grupos), sem fan-out; avisos em tempo real pelo canal `user.{id}`. Grupos abertos/fechados com moderação própria (dono, moderadores) além da moderação da plataforma; denúncia guarda cópia do conteúdo; `user_blocks` vale aqui. Pedido de show com contato criptografado visível só ao artista. Projetos de incentivo (PNAB, FAC-DF, LIC-DF, Rouanet, municipais) com orçamento/cronograma/equipe/checklist, pedido de assessoria, planos com preço no banco e papel novo `culture_advisor`; notas internas ou compartilhadas. Mídias num único `culture_media` com o mesmo `WebpConverter`.
- **ADR-038** Agenda dos Antigos dentro do Carangos (não no portal de notícias): feed de eventos de carros e motos antigos divulgados pelos próprios organizadores. Todo evento novo passa pela moderação (moderador/editor publicam direto); texto editado volta para análise, mas mudança de data/local vira atualização automática no feed e aviso em tempo real (evento `carangos.event_update` no canal privado `user.{id}`) para quem marcou "Vou". Cancelado continua visível com aviso. Racha/"pega" em via pública é recusado (crime, CTB art. 308) e links só no campo oficial (https). Lugar do evento é público (ponto exato). Arquivo .ics gerado no servidor (RFC 5545, linhas dobradas sem quebrar UTF-8). Fotos pelo mesmo `WebpConverter`.
- **ADR-037** Carangos da Quebrada como sexto frontend (`carangos-web/`), inspirado na experiência dos grandes portais de veículos (busca por marca/modelo/ano/preço/km, ficha técnica, comparação, revendas, simulador): particulares (até 5 veículos) e revendas com CNPJ validado no dígito e conferido pela moderação (estoque, 0 km, página própria). Publicação imediata com análise por risco: primeiro anúncio da conta, frases de golpe, telefone/link no texto, preço abaixo da mediana de anúncios parecidos do próprio portal (sem dado oficial inventado) e placa repetida (hash HMAC; placa completa criptografada e nunca pública). Leilão/sinistro mencionado no texto exige a marcação no histórico. Contato por formulário (com proposta, troca e financiamento) e WhatsApp sem expor o número; sem chat novo. FIPE por integração opcional de terceiros, desligada por padrão e não testada; simulador Price no navegador com a taxa informada pelo usuário. Fotos com o mesmo `WebpConverter`.
- **ADR-036** Gambiras da Quebrada como quinto frontend (`gambiras-web/`): classificados de venda, troca, doação e serviços, sem veículos e imóveis (recusados com explicação; imóveis apontam para o Imóveis da Quebrada). Publicação imediata com análise prévia só por sinais de risco (golpe, valor alto, conta nova, link). Chat por anúncio, separado do Messenger (não exige conexão, exige 18+), com propostas de preço e de troca, aviso de segurança automático, bloqueio do ecossistema e denúncia com evidência. Ponto de encontro sugerido a partir de terminais oficiais validados. `WebpConverter` movido para o domínio `Media` e reaproveitado.
- **ADR-035** Imóveis da Quebrada como quarto frontend (`imoveis-web/`) na mesma API. Fotos convertidas com a extensão GD nativa (sem pacote novo) em WebP 480/960/1600, sem metadados, original descartado, disco público com cache imutável servido pelo Nginx; redução prévia no navegador. Anúncio passa por moderação; edições de conteúdo voltam para análise, mudanças só de preço não. Localização aproximada por deslocamento fixo (derivado do id + APP_KEY) quando o anunciante não mostra o endereço. Telefone do anunciante criptografado e só usado para gerar o link do WhatsApp.
- **ADR-034** Messenger como canal novo e separado das conversas de trabalho: 1:1 entre conexões aceitas, texto criptografado com o cast `encrypted`, eventos no canal privado já existente `user.{id}`, presença em cache (TTL 150 s) com visibilidade opcional por conexão e linha "ouvindo" baseada no aviso do app logado (sem cruzar com a audiência anônima). Idade por faixa declarada (sem data de nascimento); 16–17 com regras extras. Bloqueios reaproveitam `user_blocks`. Moderação só por denúncia, com evidência copiada no momento da denúncia.
- **ADR-033** Saúde do Sistema em duas partes: verificações da aplicação (banco, Redis, fila, Horizon, agendador, Reverb, storage, log, configuração, rádio) feitas pelo Laravel, e métricas da VPS/serviços/containers enviadas por um agente Python só-leitura em systemd (root por causa do Docker) com token próprio, em vez de dar ao PHP acesso ao socket do Docker (equivalente a root). Logs lidos só de uma lista permitida, mascarados no servidor e auditados. Série por minuto (14 dias) e eventos de mudança de estado (90 dias); crítico também vai para o log.
- **ADR-032** Audiência da rádio medida pelos próprios players (app do ônibus, site da rádio, portal) com sessão anônima por "play" (UUID gerado no aparelho; sem usuário, IP ou id persistente), batida a cada 60 s com tempo calculado e limitado no servidor e fim por `sendBeacon`. Origem de chegada reduzida a lista fechada (utm_source/referência). Geolocalização só com consentimento próprio da rádio (separado da permissão do mapa): arredondada no aparelho (~1 km), guardada como geohash 6 + município/RA mais próximos; células com menos de 3 sessões ocultas. Brutos por 30 dias; agregados por hora/dia ficam. O AzuraCast continua sendo a contagem técnica total (inclui players externos).
- **ADR-031** Reuniões com Google Meet criadas pela Google Calendar API (`conferenceData.createRequest`, `hangoutsMeet`, `conferenceDataVersion=1`, `sendUpdates=all`) na agenda do organizador, que conecta a própria conta Google (mesma do login; mesmo cliente e callback OAuth do Gemini, com finalidade no `state`). Sem link do Meet, nada é gravado. O Meet não pode ser incorporado em iframe; o painel abre uma janela ao lado e mantém pauta, ata (controle de versão otimista) e tarefas.
- **ADR-006** OpenAPI mantido à mão em `docs/openapi.yaml` até a instalação de gerador (pendência).

# Parte 4 — Banco de dados

<!-- fonte: docs/BANCO_DE_DADOS.md -->
## Banco de dados — Fase 1

Tabelas das fases seguintes (mensagens, ocorrências, publicidade, rádio etc.) serão criadas nas respectivas fases.

```mermaid
erDiagram
  users ||--o{ role_user : tem
  roles ||--o{ role_user : ""
  roles ||--o{ permission_role : ""
  permissions ||--o{ permission_role : ""
  states ||--o{ municipalities : ""
  municipalities ||--o{ administrative_regions : ""
  administrative_regions ||--o{ neighborhoods : ""
  municipalities ||--o{ neighborhoods : ""
  companies ||--o{ company_members : ""
  users ||--o{ company_members : ""
  companies }o--o{ municipalities : company_municipality
  companies ||--o{ vehicles : ""
  vehicles ||--o{ vehicle_assignments : ""
  users ||--o{ vehicle_assignments : ""
  companies ||--o{ transit_lines : opera
  transit_lines ||--o{ line_variants : sentidos
  municipalities ||--o{ transit_lines : ""
  municipalities ||--o{ terminals : ""
  municipalities ||--o{ bus_stops : ""
  line_variants ||--o{ schedules : ""
  service_calendars ||--o{ schedules : ""
  users ||--o{ operational_sessions : ""
  vehicles ||--o{ operational_sessions : ""
  line_variants ||--o{ operational_sessions : ""
  operational_sessions ||--o{ vehicle_position_history : ""
  users ||--o{ audit_logs : ""
  line_variants ||--o{ route_stops : ""
  bus_stops ||--o{ route_stops : ""
  bus_stops ||--o{ stop_waits : ""
  users ||--o{ occurrences : relata
  operational_sessions ||--o{ occurrences : ""
  occurrences ||--o{ occurrence_votes : ""
  companies ||--o{ conversations : ""
  users ||--o{ conversations : motorista
  conversations ||--o{ messages : ""
  operational_sessions ||--o{ terminal_visits : ""
  terminals ||--o{ terminal_visits : ""
  operational_sessions ||--o{ trips : ""
  terminals ||--o{ trips : "origem/destino"
  operational_sessions ||--o{ onboard_checkins : ""
  users ||--o{ occurrence_votes : ""
  occurrences ||--o{ occurrence_attachments : fotos
  chat_rooms ||--o{ chat_room_members : ""
  users ||--o{ chat_room_members : ""
  chat_rooms ||--o{ chat_messages : ""
  chat_messages ||--o{ message_attachments : ""
  chat_messages ||--o{ message_reports : ""
  users ||--o{ user_blocks : ""
  users ||--o| advertisers : ""
  advertisers ||--o{ advertising_campaigns : ""
  advertising_plans ||--o{ advertising_campaigns : ""
  advertising_campaigns ||--o{ advertising_creatives : ""
  advertising_creatives ||--o{ advertising_impressions : "por dia"
  advertising_creatives ||--o{ advertising_clicks : "por dia"
  advertisers ||--o{ subscriptions : ""
  subscriptions ||--o{ invoices : ""
  invoices ||--o{ payments : ""
  vehicles ||--o{ tracker_devices : ""
  radio_stations ||--o{ radio_programs : ""
  radio_stations ||--o{ radio_health_events : ""
  radio_chat_rooms ||--o{ radio_chat_messages : ""
  users ||--o| radio_chat_profiles : apelido
  users ||--o{ radio_chat_messages : ""
  radio_chat_messages ||--o{ radio_chat_reports : ""
  news_categories ||--o{ news_articles : ""
  users ||--o{ news_articles : "autor"
  municipalities ||--o{ news_articles : ""
  news_articles ||--o{ news_article_views : "por dia"
  users ||--o{ news_tips : "leitor"
  municipalities ||--o{ radio_listen_sessions : "aprox."
  administrative_regions ||--o{ radio_listen_sessions : "aprox."
  radio_programs ||--o{ radio_listen_sessions : "no ar"
```

#### Gambiras da Quebrada (migração 000027)
- `gambira_categories` (seed `GambirasSeeder`), `gambira_profiles` (18+ declarado, nota, negócios, suspensão), `gambira_listings` (venda/troca/doação/serviço, estado, entrega, local aproximado, status com análise, subir/expirar), `gambira_photos` (WebP), `gambira_chats` (por anúncio e comprador; lido até, negócio fechado), `gambira_messages` (texto criptografado, proposta de preço, proposta de troca, avisos do sistema), `gambira_reviews`, `gambira_favorites`, `gambira_reports` (com evidência do chat).

#### Carangos da Quebrada (migração 000028)
- `car_brands` (seed `CarangosSeeder`; tipos que cada marca faz, populares), `car_advertisers` (particular ou revenda; CNPJ com dígito verificado e conferência da moderação, telefone criptografado, endereço/horário públicos só da revenda conferida, 18+ declarado, suspensão), `car_listings` (tipo, 0 km/usado, marca/modelo/versão, anos, km, combustível, câmbio, carroceria, cor, portas, cilindrada, placa criptografada + hash HMAC + final público, preço, troca/financiamento, itens e histórico em listas fechadas, código FIPE opcional, local arredondado, status com análise e motivos, destaque, expiração), `car_photos` (WebP 400/800/1600), `car_leads` (formulário com proposta, veículo na troca e interesse em financiar; cliques no WhatsApp), `car_favorites`, `car_reports`.

#### Agenda dos Antigos (migração 000029)
- `car_events` (tipo, título, chamada, texto, temas em lista fechada, início/fim, lugar e endereço públicos, cidade/RA, ponto, entrada grátis/observação, aceita expositores, organizador e link oficial https, status pending/published/rejected/cancelled com motivos, destaque, contagem de "Vou" e visualizações), `car_event_photos` (WebP), `car_event_updates` (novidade, mudança, cancelamento), `car_event_rsvps` (quem vai e se vai expor), `car_event_reports`.

#### Migração 000037
- `pro_profiles`: `is_available`, `available_since`, `live_lat`, `live_lng`, `live_accuracy_m`, `live_at` (só enquanto disponível; apagados ao ficar indisponível), índice (is_available, live_at).
- `pro_availability_sessions` (perfil, início, fim, motivo do fim, número de atualizações). Sem trilha de posições.

#### Migração 000036
- `pro_profiles`: `neighborhood`, `lat`, `lng` (3 casas, ~110 m), `geo_source`, `geo_updated_at`, índice (status, lat, lng). Coordenadas ocultas na API pública.
- `pro_requests`: `lat`, `lng` opcionais do local do serviço (mesma precisão, ocultos).

#### Migração 000035 (Profissionais da Quebrada)
- `pro_categories` (área/serviço, ícone, conselho exigido, créditos por pedido, perguntas do pedido), `pro_plans` (preço e limites, só no banco), `pro_profiles` (perfil, cidade/região/raio, WhatsApp criptografado, HMAC e 4 últimos dígitos do documento, situação do selo, nota, serviços feitos, tempo de resposta, plano, créditos), `pro_profile_category`.
- `pro_media` (avatar, capa, portfólio, fotos do pedido; WebP), `pro_licenses` (conselho, UF, número único, situação), `pro_verification_files` (arquivo privado de conferência, apagado após a decisão).
- `pro_services` (preço fixo/"a partir de", unidade, duração, agenda online), `pro_availability` (janelas semanais), `pro_time_off`.
- `pro_requests` (pedido de orçamento: serviço, detalhes, respostas, cidade/região/bairro, urgência, orçamento, limite e contagem de propostas, validade), `pro_quotes` (proposta: mensagem, preço e tipo, início, duração, situação, forma de cobrança e créditos gastos, tempo de resposta).
- `pro_orders` (contratação: origem, serviço/pedido/proposta, preço combinado, horário, endereço criptografado, situação e confirmações), `pro_reviews` (uma por contratação, critérios, resposta, visibilidade).
- `pro_threads` e `pro_messages` (conversa do marketplace), `pro_favorites`, `pro_reports` (com cópia do conteúdo).
- Cobrança: `pro_credit_packages`, `pro_credit_entries` (extrato), `pro_subscriptions` (ativação manual com nota), `pro_sponsorships` (destaque pago com exibições e cliques), `pro_settings` (cobrança ligada, propostas por pedido, validade, vagas de patrocinado, devolução, contato).

#### Migração 000034
- `culture_credentials` (perfil, tipo, título, instituição, ano/mês, nível ou colocação, código de validação, link, descrição, foto do documento em `culture_media` com papel `document`, ordem, conferido em/por).
- `culture_activities` (perfil, tipo, título, onde/com quem, função, local, município, início e fim em ano/mês, atual, descrição, link, ordem).

#### Migração 000033
- `culture_news_sources` (nome, feed e hash único, site, esfera, UF, município, segmento, palavras para incluir/descartar, intervalo, ativa, situação, último erro, falhas seguidas, últimas leituras, próxima leitura, ETag, Last-Modified, total de itens, quem cadastrou).
- `culture_news_items` (fonte, hash do guid único por fonte, título, resumo curto, link, categorias, data, visível/oculta com motivo e quem ocultou, cliques).

#### Migração 000032
- `states.region_code` e `states.region_name` (região do IBGE: N, NE, CO, SE, S), preenchidos pelo `geo:ibge`.
- `culture_profiles.lat`, `lng` (decimal 8,5, gravados com 2 casas, ~1 km), `geo_source` (gps | pin), `geo_consent_at`; índice (status, lat, lng). Só com consentimento; nunca saem na API pública.

#### Migração 000031
- `municipalities.uf` (sigla do estado, preenchida a partir de `states` e mantida pelo model). Corrige consultas dos portais que já usavam esse campo.
- `culture_profiles`: `segment` (principal), `segments` (até 4, lista oficial PNAB/MinC), `occupations` (até 4 atuações extras); `kind` passa a ter 20 caracteres; `culture_projects.area` usa os mesmos segmentos.

#### Cultura da Quebrada (migração 000030)
- `culture_members` (participante 16+, faixa de idade, cidade, suspensão), `culture_profiles` (perfil de artista: linguagem, nome, @endereço, bio, gêneros/técnicas, formação, cidade/RA, aceita show + cachê "a partir de"/até + observação, foto/capa, verificado, contadores), `culture_links` (redes e plataformas, destaque do player), `culture_media` (imagens WebP de perfil, post, show e grupo), `culture_posts` (mural ou grupo; tipo, texto, obra, link da plataforma, show), `culture_likes`, `culture_comments`, `culture_follows`, `culture_groups` e `culture_group_members` (aberto/fechado, papéis e status), `culture_shows` e `culture_show_rsvps`, `culture_bookings` (pedido de show com contato criptografado e resposta/proposta do artista), `culture_reports` (com cópia do conteúdo), `culture_projects` (projeto de incentivo: textos, orçamento, cronograma, equipe, checklist, total), `culture_service_plans` (planos da assessoria; preço no banco), `culture_advisories` (pedido, responsável, etapa, orçamento do serviço), `culture_project_notes` (internas ou compartilhadas).

#### Imóveis da Quebrada (migração 000026)
- `property_advertisers` (1 por usuário: proprietário/corretor/imobiliária, CRECI e conferência, telefone criptografado, suspensão), `properties` (anúncio, valores em centavos, endereço, lat/lng, status, expiração, destaque, contadores), `property_photos` (WebP: larguras geradas, tamanhos, miniatura borrada; o original fica só até converter), `property_leads` (telefone criptografado; canal formulário/WhatsApp), `property_favorites`, `property_reports`.

#### Messenger (migração 000025)
- `messenger_profiles` (1 por usuário: nome, título, cidade, faixa de idade, opções de presença, suspensão), `messenger_connections` (par único, pending/accepted/declined), `messenger_conversations` (1:1, par único, `has_teen`), `messenger_messages` (texto criptografado; `deleted_at`; texto zerado após 30 dias), `messenger_conversation_states` (lida até, arquivada, silenciada, limpa) e `messenger_reports` (evidência copiada).

#### Saúde do Sistema (migração 000024)
- `system_health_snapshots`: série por minuto das métricas principais e do estado geral (14 dias).
- `system_health_events`: mudanças de estado de cada verificação (90 dias).

#### Audiência da rádio (migração 000023)
- `radio_listen_sessions`: uma linha por "play", id UUID do aparelho; origem, plataforma, aparelho, chegada, flag de conta logada, consentimento, `geo_cell` (geohash) e município/RA aproximados. Sem `user_id`, IP ou coordenadas. Apagadas após 30 dias.
- `radio_audience_hourly`, `radio_audience_peaks`, `radio_audience_geo_daily`, `radio_audience_programs`: agregados recalculáveis (rollup idempotente), mantidos.

### Pontos importantes
- `vehicles`: únicos por `(company_id, fleet_number)` e por `plate` global.
- `operational_sessions`: coluna gerada `active_vehicle_key` única impede duas sessões ativas no mesmo veículo; idem `active_user_key` por usuário.
- `vehicle_position_history`: `lat/lng DECIMAL(10,7)`, índice `(operational_session_id, recorded_at)`; (no desenho antigo em MySQL havia coluna `location POINT SRID 4326`; no PostgreSQL, usar PostGIS quando houver consulta espacial) com índice espacial (criada só quando o driver é MySQL).
- Dados oficiais: `transit_lines` e `schedules` têm `source`, `source_reference`, `source_updated_at`, `validation_status` (`pending`, `validated`, `rejected`).
- `is_demo` em empresas, veículos e linhas.
- `stop_waits`: aguardo anônimo (`device_hash` = HMAC do identificador aleatório do aparelho), um por aparelho, expira em 20 min. Só exposto como contagem agregada.
- `occurrences`: `status` pending → confirmed (2 confirmações) / official (fiscal/admin) / dismissed / resolved / expired; validade por categoria; `reported_by` nunca é exposto publicamente.
- Retenção: histórico de posições é apagado após `ONIBUS_POSITION_HISTORY_RETENTION_DAYS` (padrão 180) por tarefa agendada.

- Fase 3: `chat_rooms` (`type` direct/company/official/line/terminal/city; `direct_key` único "menor:maior" para conversa direta), anexos em `message_attachments` com caminho privado; `users.chat_suspended_until`.
- Fase 4: `advertising_impressions`/`advertising_clicks` guardam só o total diário por peça e espaço (coluna `total`). `payments.provider_ref` é único para idempotência do webhook. `advertisers.document` só aparece para a equipe comercial.
- Fase 5: `marketplace_integrations.api_key` com cast `encrypted`; `marketplace_clicks` agregados por dia e destino.
- Fase 6: `tracker_devices.token_hash` (SHA-256, único); o token em texto só é mostrado na criação/rotação.

- Rádio: `radio_stations.azuracast_api_key` com cast `encrypted`; `health_status` (unknown/online/offline/unreachable), `offline_since`, `last_recovery_at`. `radio_chat_profiles.nickname` único (comparação sem maiúsculas); só guarda `age_confirmed_at`, nunca a data de nascimento. `radio_chat_messages` apagadas após 90 dias.

- Reuniões: `google_accounts` (1 por usuário, tokens criptografados), `meetings` (evento e link do Meet, pauta, ata com `notes_version`, resumo), `meeting_participants` (resposta e entrada), `meeting_tasks`.
- IA: `ai_credentials` (1 por usuário; `refresh_token`, `access_token` e `api_key` criptografados), `ai_requests` (ação, modelo, tokens; sem texto); `news_articles.ai_assisted`.
- Notícias: `format` (article/video), `video_provider` + `video_ref` (nunca o HTML do iframe), `video_is_live`, `carousel_order`; `news_articles.slug` único e estável após publicar; `body` em Markdown restrito; soft delete; `news_article_views` só com total diário (sem leitor); `news_tips` visíveis só para a redação, e-mail do leitor só com `contact_allowed`.

O script SQL de referência (`database/schema/pgsql-schema.sql`) será gerado com `php artisan schema:dump` após a primeira instalação — pendência registrada.


#### Migração 000038
`pro_profiles`: `socials` (JSON `{plataforma: url https}`, só plataformas de `ProCatalog::SOCIALS`, host validado) e `whatsapp_clicks` (contador, sem IP gravado; deduplicação 1 h em cache). `show_whatsapp` passa a ser `true` sempre que há número.

#### Migração 000039
`pro_profiles`: `busy_since` (timestamp, "Em atendimento"), `busy_order_id` (FK `pro_orders`, null on delete). `pro_availability_sessions`: `busy_minutes`.

#### Migração 000040
`pro_credentials` (certificados; `media_id` → `pro_media`, `verified_at/by`), `pro_experiences` (vida profissional; `municipality_id` IBGE) e `pro_orders.in_history` (bool, padrão verdadeiro).

#### Migração 000041
`courses` (slug, título, área do Profissionais, nível, professor, status draft/published/archived, destaque, ordem, visitas), `course_lessons` (módulo, título, provider youtube/youtube_playlist/facebook, ref, minutos, posição) e `course_progress` (usuário × aula assistida).

#### Migração 000042
`course_lessons.content` (longText, Markdown restrito) e `provider`/`ref` passam a aceitar nulo (aula só de leitura).

#### Migração 000043 (Eventos)
`ev_partners` (fotógrafo/produtor, status pending/approved/rejected/suspended), `ev_events` (agenda), `ev_coverages` (reportagem, vídeo, contadores), `ev_media` (WebP; `hidden_at` para remoção/moderação; curtidas, downloads, marcações), `ev_photo_tags` ("Me achei!"), `ev_removals` (contato criptografado, hash do IP), `ev_likes`, `ev_comments`.

#### Migração 000044 (Política)
`news_categories.portal`, `news_articles.portal` + `state_uf` + `geo_scope` (com índices por portal), `news_tips.portal`. Preenche a UF das matérias que já têm município e cria 9 editorias do portal de política (`pol-municipios`, `pol-estados`, `pol-congresso`, `pol-governo-federal`, `pol-justica`, `pol-eleicoes`, `pol-fiscalize`, `pol-entrevistas`, `pol-opiniao`).

#### Migração 000045 (Motorista da Quebrada)
- `ride_drivers`: um por usuário; cidade base (IBGE), situação (draft|pending|approved|rejected|suspended), formas de pagamento aceitas, chave Pix (`encrypted`), Mercado Pago (status, user_id, tokens `encrypted`, expiração), disponibilidade (`is_online`, `live_lat/lng/heading/accuracy`, `live_at`, veículo do dia, corrida atual) e reputação.
- `ride_vehicles`: tipo (car|moto|van|utility|truck), placa (antiga ou Mercosul), marca, modelo, cor, ano, lugares, nota de carga, categorias atendidas (car|moto|delivery|xl|freight) e situação da conferência.
- `ride_driver_docs`: CNH com EAR, CRLV (por veículo), antecedentes e selfie no disco privado `local` (antecedentes e selfie apagados após a aprovação).
- `ride_tariffs`: tabela de cada motorista por categoria, em centavos (bandeirada, km, minuto, mínima, ajudante).
- `rides`: passageiro, motorista, veículo, categoria, status, origem/destino, distância, duração, polyline, fonte da rota (google|estimate), preço, desconto, valor final, promoção, forma de pagamento, recado, dados da entrega (`text` com `encrypted:array`), ajudantes, PIN, prazo para aceitar e horários de cada etapa; `share_token` para acompanhamento.
- `ride_messages` (chat da corrida), `ride_ratings` (uma por lado), `ride_promos` (cupom de loja ou desconto), `ride_promo_drivers` (adesão do motorista), `ride_coupons` (cupom liberado ao passageiro).

#### Migração 000046 (padrão PostgreSQL)
- Cria a extensão `unaccent` (só quando o banco é PostgreSQL), usada pela busca de texto `whereLikeText`.
- Banco padrão: PostgreSQL 16+ (ADR-061). Booleanos são `boolean` de verdade, JSON é `json`, `id()` vira `bigserial`.

#### Migração 000047 (índices das chaves estrangeiras)
- `ForeignKeyIndexer::run()` cria índice para toda FK sem índice (o PostgreSQL não cria sozinho). As migrações seguintes chamam o mesmo utilitário para as tabelas que criam.

#### Migrações 000048–000050 (Marceneiros da Quebrada, ADR-063)
Medidas em milímetros (inteiros), dinheiro em centavos, percentuais em pontos-base (100 = 1%). Dados sensíveis com cast `encrypted`.
- **000048 — fundação (fase 1):** `mc_settings` (regras comerciais chave/valor), `mc_plans`, `mc_specialties`, `mc_workshops` (tenant: tipo, slug, documento/telefones/endereço criptografados + documento mascarado, cidade IBGE, ponto arredondado, raio e cidades atendidas, situação draft|pending|active|suspended, nota, destaque, plano), `mc_workshop_specialty`, `mc_workshop_members` (papel, convite por hash SHA-256 com validade), `mc_professional_profiles`, `mc_services`, `mc_portfolios`, `mc_portfolio_media` (WebP em vários tamanhos ou vídeo por link), `mc_customers` (CRM por empresa), `mc_quote_requests`, `mc_availability`, `mc_visits` (endereço criptografado), `mc_conversations`, `mc_messages`.
- **000049 — engenharia (fases 2–3):** `mc_suppliers`, `mc_material_colors`, `mc_materials`, `mc_material_prices`, `mc_hardware`, `mc_hardware_rules`, `mc_furniture_templates`, `mc_parametric_rules`, `mc_projects` (15 estados, preliminar, checklist de validação), `mc_project_versions` (snapshot), `mc_project_requirements` (origem, confiança, validação), `mc_project_dimensions`, `mc_project_modules`, `mc_project_components`, `mc_project_materials`, `mc_project_hardware`, `mc_project_assemblies` (grafo de montagem), `mc_cutting_plans`, `mc_material_offcuts`, `mc_cutting_sheets`, `mc_cutting_pieces`, `mc_assembly_steps`, `mc_technical_documents`, `mc_ai_requests`, `mc_ai_usage`.
- **000050 — comércio e gestão (fases 4–5):** `mc_quotes` (versionado, snapshot de preço), `mc_quote_items`, `mc_digital_products`, `mc_orders` (um vendedor por pedido), `mc_order_items`, `mc_production_orders` (etapa do Kanban), `mc_payment_accounts` (OAuth do Mercado Pago por empresa, tokens criptografados), `mc_payments` (`idempotency_key` única), `mc_payment_webhooks` (`request_id` único), `mc_commissions`, `mc_refunds`, `mc_subscriptions`, `mc_reviews` (uma por pedido), `mc_warranties`, `mc_rfqs`, `mc_rfq_responses`, `mc_inventory`, `mc_inventory_movements`, `mc_financial_transactions`.

#### Migração 000051 (Marceneiros — produção, ADR-065)
- `mc_hardware.engine_key` + índice (`workshop_id`, `engine_key`): liga a ferragem do catálogo à chave do motor (ex.: `dobradica_35`).
- `mc_projects.material_choices` (json): chapa por uso (`carcass_18`, `front_18`, `back_6`…) e fita por espessura.
- `mc_cutting_plans`: `summary` (json por material, heurística, erros), `finalized_at`, `finalized_by_user_id`, índice (`project_version_id`, `status`).
- `mc_material_offcuts`: índice (`workshop_id`, `material_id`, `status`).

#### Migração 000052 (Marceneiros — montagem e gestão, ADR-067)
- `mc_visits.kind` (`technical` | `assembly`, padrão `technical`) e `mc_visits.order_id` (FK `mc_orders`, nula) + índices das FKs.
- Índices `mc_production_orders` (`workshop_id`, `stage`, `position`) para o Kanban e `mc_financial_transactions` (`workshop_id`, `status`, `due_on`) para contas em aberto e fluxo de caixa.

#### Migração 000053 (Marceneiros — fornecedores, digitais e planos, ADR-068)
- `mc_suppliers`: `kinds` (json), `contact_phone` (criptografado), `contact_email`, `website`, `review_note`.
- `mc_rfqs`: `code` (único), `title`, `kinds`, `supplier_ids` (convite direto), `uf`, `notes`, `created_by_user_id`, `winner_response_id` (FK `mc_rfq_responses`), `received_at`, `payable_id` (FK `mc_financial_transactions`), índice (`status`, `closes_at`).
- `mc_rfq_responses`: `status` (submitted | accepted | declined | withdrawn), `notes`, `user_id`.
- `mc_digital_products`: `project_id`, `package` (json congelado), `cover_path`, `license_terms`, `commission_bp`, índice (`status`, `created_at`).
- `mc_orders`: `digital_product_id`, `commission_bp`, `downloaded_at`.
- `mc_workshops`: `plan_expires_at`, `plan_requested_slug`. `mc_subscriptions`: `source`, `note`, `created_by_user_id`, índice (`status`, `ends_at`).

#### Migração 000054 (Marceneiros — publicidade e WhatsApp, ADR-069)
- Linhas em `advertising_placements`: `marceneiro_banner`, `marceneiro_fornecedores` (também no `AdvertisingSeeder`).
- `mc_notification_prefs`: `user_id` (único), `whatsapp_opt_in`, `whatsapp_phone` (criptografado), `whatsapp_opt_in_at`, `whatsapp_opt_out_at`, `events` (json).
- `mc_whatsapp_outbox`: `user_id`, `event`, `template`, `params`, `status` (queued | sent | failed), `attempts`, `provider`, `provider_message_id`, `error`, `sent_at`; índice (`status`, `id`).

#### Migração 000055 (Marceneiros — cobrança de segundo nível, ADR-070)
- `mc_charge_rules`: `feature` (único), `enabled` (padrão falso), `payer` (workshop | customer), `price_cents` (nulo), `free_quota_month`, `notes`, `updated_by_user_id`. A migração cria as 8 regras desligadas.
- `mc_usage_events`: `feature`, `workshop_id`, `user_id`, `project_id`, `payer`, `mode` (free | quota | wallet | order), `amount_cents`, `status` (done | pending | billed | cancelled), `order_id`, `period` (AAAA-MM); índices por serviço/data, marcenaria/serviço/mês, pessoa/serviço/mês e projeto/situação.
- `mc_wallets` (`owner_type` workshop | user, `owner_id`, `balance_cents`, único por dono) e `mc_wallet_entries` (`delta_cents`, `balance_after_cents`, `reason` topup | usage | adjust | refund, `usage_event_id`, `note`, `created_by_user_id`).

#### Migração 000056 (Marceneiros — cobranças da plataforma, ADR-071)
- `mc_platform_charges`: `reference` (única, `plat_…` = external_reference no Mercado Pago), `kind` (wallet_topup | plan), `owner_type`/`owner_id`, `plan_id`, `periods`, `amount_cents`, `status` (pending | approved | rejected | refunded | cancelled), `preference_id`, `provider_payment_id`, `provider_data`, `approved_at`, `created_by_user_id`; índice (`owner_type`, `owner_id`, `status`).

#### Migração 000057 (Marceneiros — tutorial, ADR-072)
- `mc_user_tours`: `user_id`, `tour`, `status` (done | skipped), `version`; único (`user_id`, `tour`).

#### Migração 000058 (Marceneiros — ERP fundação, ADR-073)
- `mc_branches`: `workshop_id`, `name`, `code` (único por marcenaria), `document`/`address`/`phone` criptografados, `document_masked`, `municipality_id`, `is_main`, `active`.
- `mc_warehouses`: `workshop_id`, `branch_id`, `name`, `code` (único por marcenaria), `kind` (general | sheets | offcuts | showroom | vehicle), `is_default`, `active`.
- `mc_role_profiles`: `workshop_id`, `name` (único por marcenaria), `description`, `permissions` (json).
- Colunas: `mc_workshop_members.profile_id` (nulo ao apagar o perfil) e `branch_ids`; `mc_plans.modules`; `mc_workshops.module_overrides`; `mc_orders.channel` (padrão `marketplace`), `branch_id`, `seller_user_id` + índices (`workshop_id`, `paid_at`) e (`workshop_id`, `channel`); `mc_inventory.warehouse_id`.
- Dados: cria Matriz (MAT) e Depósito principal (DEP) para cada marcenaria existente e liga o estoque ao DEP.

#### Migração 000059 (Marceneiros — PDV, produtos e caixa, ADR-074)
- `mc_price_tables`: `workshop_id`, `name` (único), `kind` (retail, wholesale, resale, partner, consumer, marketplace, promo, other), `is_default`, `active`, `valid_from`, `valid_until`.
- `mc_products`: `workshop_id`, `sku` (único), `barcode`, `plu`, `kind` (good, service, sheet, furniture, digital), `name`, `description`, `category`, `subcategory`, `brand`, `manufacturer`, `vendor_name`, `unit`, `material_id`, `hardware_id`, `length_mm`, `width_mm`, `thickness_mm`, `weight_g`, `color`, `texture`, `cost_cents`, `avg_cost_cents`, `price_cents`, `price_m2_cents`, `min_stock`, `max_stock`, `location`, `fiscal` (json), `photo_media_id`, `track_stock`, `weighable`, `pos_visible`, `active`.
- `mc_product_prices`: `price_table_id`, `product_id` (únicos juntos), `price_cents`.
- `mc_cash_registers`: `workshop_id`, `branch_id`, `warehouse_id`, `name`, `code` (único), `active`.
- `mc_cash_sessions`: `register_id`, abertura (`opened_by`, `opened_at`, `opening_cents`), fechamento (`closed_by`, `closed_at`, `expected_cents`, `counted_cents`, `difference_cents`, `count_detail`, `summary`, `justification`), `status`; índice único parcial `mc_cash_sessions_one_open` (um turno aberto por caixa).
- `mc_cash_movements` (imutável): `session_id`, `kind` (opening, sale, change, supply, withdrawal, transfer_out, transfer_in, refund…), `method`, `amount_cents` (com sinal), `user_id`, `sale_id`, `related_session_id`, `note`, `created_at`.
- `mc_pos_sales`: `code` (PDV-000001, único por marcenaria), `client_uuid` (único — idempotência), filial, caixa, turno, cliente, tabela, vendedor, operador, `status` (completed, suspended, cancelled, discarded), totais (`gross`, `subtotal`, `discount`, `surcharge`, `total`, `paid`, `change`, `receivable`, `cost`), `draft` (venda suspensa), `offline`, `offline_created_at`, `sync_warnings`, cancelamento (quem, quando, motivo).
- `mc_pos_sale_items`: `kind` (product, cut_piece, offcut, custom), descrição, unidade, quantidade, preços, desconto, custo, `spec` (medidas, cortes, fita, política da peça cortada), `cut_status` (fila de corte).
- `mc_pos_payments`: `method`, `amount_cents`, `status` (confirmed, scheduled, refunded, cancelled), `confirmation` (operator | receivable | api), `installments`, `auth_code`, `provider`, `provider_ref`, `confirmed_by`.
- Colunas: `mc_financial_transactions.pos_sale_id` e `installment_number`; `mc_workshops.pos_settings` (limite de desconto, preço de corte e fita, política de corte, balança, cupom, estoque negativo).

#### Migração 000060 (Marceneiros — comercial: Mercado Pago no PDV, trocas, crédito, CRM, ADR-075)
- `mc_pos_charges`: `sale_client_uuid`, `sale_id`, `register_id`, `method` (pix_mp | point), `amount_cents`, `status` (pending, approved, needs_check, failed, cancelled, expired, refunded), `status_detail`, `external_reference` (único), `idempotency_key` (único), `mp_order_id` (único), `mp_payment_id`, `terminal_id`, `qr_code`, `qr_code_base64`, `ticket_url`, `approved_at`, `last_checked_at`, `refunded_at`, `created_by`.
- `mc_cash_registers.mp_terminal_id` (maquininha Point do caixa).
- `mc_vouchers`: `code` (único por marcenaria), `initial_cents`, `balance_cents`, `customer_id`, `expires_on`, `status` (active, used, cancelled), `origin_sale_id`, `created_by`.
- `mc_customer_credits` (imutável): `customer_id`, `amount_cents` (com sinal), `kind` (return, used, refund, manual), `pos_sale_id`, `note`, `user_id`, `created_at`.
- `mc_pos_returns`: `sale_id`, `refund_to` (cash, store_credit, voucher), `amount_cents`, `reason`, `session_id`, `voucher_id`, `user_id`, `items` (json), `created_at`; `mc_pos_sale_items.returned_quantity`; `mc_pos_payments.charge_id` e `voucher_id`.
- `mc_customers`: `person_type` (pf | pj), `document` (criptografado), `document_masked`, `address` (criptografado), `contact_name`, `preferences` (json).
- `mc_crm_pipelines` (`name` único por marcenaria, `is_default`, `position`), `mc_crm_stages` (`pipeline_id`, `name`, `kind` open/won/lost, `position`), `mc_crm_deals` (`pipeline_id`, `stage_id`, `customer_id`, `quote_request_id`, `project_id`, `title`, `value_cents`, `source`, `owner_user_id`, `expected_close_on`, `lost_reason`, `position`, `closed_at`), `mc_crm_activities` (`deal_id`, `customer_id`, `kind`, `body`, `due_at`, `done_at`, `user_id`).

#### Migração 000061 (Marceneiros — estoque e compras, ADR-076)
- `mc_sheets`: `code` (CH-, único por marcenaria), `material_id`, fabricante, cor, espessura/comprimento/largura, `grain`, `lot`, `cost_cents`, `consumed_cost_cents`, `warehouse_id`, `location`, `status` (available, reserved, cutting, partial, offcuts, consumed, damaged, discarded), `reserved_project_id`/`reserved_by`/`reserved_at`, `cutting_sheet_id`, `receipt_id`, `notes`. `mc_sheet_events` (imutável): `sheet_id` ou `offcut_id`, `kind`, `from_status`, `to_status`, `project_id`, `from_warehouse_id`, `to_warehouse_id`, `note`, `user_id`, `created_at`.
- `mc_material_offcuts`: `code` (SB-), `grain`, `warehouse_id`, `cost_cents`, `condition` (good, marks, damaged), `source_project_id`, `source_sheet_id`, `used_plan_id`, `marketplace_listed`, `price_cents`, `discarded_at`, `discard_reason`. `mc_inventory.avg_cost_cents`.
- `mc_stock_counts` (`warehouse_id`, `status` open/closed, `note`, `opened_by`, `closed_by`, `closed_at`) e `mc_stock_count_items` (`count_id`, `inventory_id`, `expected`, `counted`).
- `mc_vendors`: `supplier_id` (ligação opcional ao fornecedor da plataforma), nome, `document` (criptografado), `document_masked`, `document_hash` (HMAC), contato, telefone e e-mail (criptografados), cidade, condições, prazo de entrega, `rating_sum`, `rating_count`, `active`. `mc_vendor_items` (`vendor_id`, `vendor_code` único por fornecedor, `item_type`, `item_id`, `conversion`). `mc_vendor_prices` (histórico: item, `unit_cost_cents`, `source`/`source_id`, `recorded_at`).
- `mc_purchase_orders`: `code` (PC-), `vendor_id`, `status` (draft, pending_approval, approved, sent, partial, received, cancelled), `total_cents`, `expected_on`, `installments`, `first_due_days`, `warehouse_id`, `notes`, `origin` (json), `created_by`, `approved_by`/`approved_at`, `sent_at`, `cancelled_at`. `mc_purchase_order_items` (`purchase_order_id`, item, descrição, unidade, `quantity`, `received_quantity`, `unit_cost_cents`, `total_cents`).
- `mc_purchase_receipts`: `code` (RC-), `purchase_order_id`, `vendor_id`, `warehouse_id`, `nfe_key` (indexada; repetida = recusada), `nfe_number`, `total_cents`, `rating_delivery`, `rating_quality`, `notes`, `received_by`, `received_at`. `mc_purchase_receipt_items` (`po_item_id`, item, `quantity`, `rejected_quantity`, `returned_quantity`, `unit_cost_cents`, `lot`, `note`). `mc_purchase_returns` (`receipt_id`, `amount_cents`, `reason`, `items` json).

#### Migração 000062 (Marceneiros — PCP, qualidade, máquinas e rastreio, ADR-077)
- `mc_work_centers`: `branch_id`, `kind` (machine | station), `type` (McCatalog::MACHINE_TYPES), `name` (único por marcenaria), `manufacturer`, `model`, `serial`, `capacity_note`, `restrictions`, `hourly_cost_cents`, `power_kw`, `daily_minutes`, `status` (active, maintenance, inactive), `preventive_every_hours`, `integration_note`.
- `mc_maintenances`: `work_center_id`, `kind` (preventive | corrective), `status` (scheduled, done, cancelled), `due_on`, `done_at`, `description`, `cost_cents`, `downtime_minutes`, `user_id`.
- `mc_operation_types`: `key` (único por marcenaria), `name`, `stage` (Kanban), `piece_step`, `position`, `default_minutes`, `default_work_center_id`, `checklist` (json), `quality_kind`, `default_on`, `active`.
- `mc_production_orders`: `priority` (1–5), `planned_start`, `planned_end`, `released_at`, `released_by`.
- `mc_production_operations`: `production_order_id`, `operation_type_id`, `name`, `stage`, `piece_step`, `position`, `status` (pending, in_progress, paused, done, skipped), `assigned_user_id`, `work_center_id`, `planned_start`/`planned_end`, `started_at`/`finished_at`, `estimated_minutes`, `actual_minutes`, `checklist`, `depends_on`, `materials` (json), `notes`, `quality_kind`, `is_rework`, `nonconformity_id`. `mc_operation_events` (imutável): `operation_id`, `kind` (start, pause, resume, finish, reopen, skip), `user_id`, `note`, `at`.
- `mc_production_pieces`: `production_order_id`, `cutting_piece_id` (único por ordem), `uid` (PC-0000001, único por marcenaria), `component_code`, `name`, medidas, `material_id`, `sheet_id` (chapa física), `plan_sheet_index`, `last_step`, `status` (ok, nonconforming, scrapped). `mc_piece_events`: `piece_id`, `step` (único por peça), `operation_id`, `user_id`, `note`, `at`.
- `mc_quality_checklists` (`kind` único por marcenaria, `name`, `items`, `active`), `mc_quality_inspections` (imutável: `production_order_id`, `operation_id`, `piece_id`, `kind`, `results`, `passed`, `user_id`, `created_at`).
- `mc_nonconformities`: `code` (NC-), `production_order_id`, `operation_id`, `inspection_id`, `piece_id`, `cause` (McCatalog::NC_CAUSES), `severity`, `description`, `status` (open, rework, closed), `scrap_piece`, `material_cost_cents`, `labor_minutes`, `labor_cost_cents`, `extra_cost_cents`, `total_cost_cents`, `cost_complete`, `rework_operation_id`, `resolution`, `closed_by`, `closed_at`.
- `mc_production_photos`: `operation_id` ou `nonconformity_id`, `path` (disco local privado), `bytes`, `user_id`, `created_at`.

#### Migração 000063 (Marceneiros — financeiro e conciliação, ADR-078)
- `mc_chart_accounts`: `code` (único por marcenaria), `name`, `dre_group` (revenue, deductions, cost, expense, financial, off), `legacy_category`, `active`. `mc_cost_centers`: `code`, `name`, `active`.
- `mc_fin_accounts`: `kind` (bank, cash, wallet, mercadopago, card), `name` (único), `bank_code`, `number_masked` (só os 4 últimos dígitos), `opening_balance_cents`, `opening_on`, `active`.
- `mc_fin_recurrences`: `kind`, `description`, `amount_cents`, `chart_account_id`, `cost_center_id`, `counterparty`, `frequency` (weekly, monthly, yearly), `next_on`, `ends_on`, `active`, `created_by`. `mc_fin_renegotiations`: `counterparty`, `original_ids`, `original_cents`, `new_total_cents`, `installments`, `note`, `user_id`.
- `mc_financial_transactions`: + `chart_account_id`, `cost_center_id`, `account_id`, `project_id`, `recurrence_id` (único com `due_on`), `renegotiation_id`, `competence_on`, `paid_principal_cents`, `document`, `notes`, `reversed_at`, `reversal_reason`; `status` passa a aceitar `partial`, `reversed` e `renegotiated`.
- `mc_fin_movements` (imutável): `account_id`, `transaction_id`, `transfer_group`, `direction` (in, out), `amount_cents`, `principal_cents`, `interest_cents`, `discount_cents`, `on`, `description`, `reversal_of_id`, `reversed`, `user_id`, `created_at`.
- `mc_bank_statements` (`account_id`, `source` ofx/csv/mercadopago, `filename`, `from_on`, `to_on`, `lines`, `duplicates`) e `mc_bank_statement_lines` (`fitid` único por conta, `posted_on`, `amount_cents` com sinal, `fee_cents`, `description`, `reference`, `status` unmatched/matched/ignored, `movement_id`, `transaction_id`).

#### Migração 000085 (Mecânicos da Quebrada, ADR-102)
- Cadastro: `me_categories` (23 iniciais, ordem pelo painel), `me_cities` (página da cidade), `me_workshops` (slug único com cidade e UF; `status` draft/pending/reviewing/approved/rejected/suspended; documento, responsável e contatos privados criptografados; `document_hash` para achar repetido; `google_place_id`, `google_state` none/found/claimed/verified; `rules` json da agenda; apagada com `deleted_at`), `me_workshop_categories`, `me_members` (owner/manager/attendant, convite por e-mail).
- Conteúdo: `me_photos` (categoria, ordem, principal, `hidden` pela equipe), `me_videos` (só o código do YouTube), `me_services` (preço "a partir de" em centavos, opcional; duração; recursos que ocupa).
- Agenda: `me_resources`, `me_blocks`, `me_bookings` (código, `request_key` única, horários em UTC, dados do cliente criptografados, `sync_status` none/pending/synced/error/conflict), `me_booking_events` (histórico), `me_google_connections` (uma por oficina e finalidade, tokens criptografados), `me_google_busy` e `me_sync_logs` (60 dias).
- Reputação e uso: `me_reviews` (uma por pessoa e oficina, cinco notas, ligada ao agendamento quando houve), `me_reports` (cópia do conteúdo denunciado), `me_notifications` (canal e resultado do envio), `me_metrics` (soma do dia, sem pessoa).

#### Migração 000088 (Delivery Food da Quebrada, ADR-107)
- Base: `dl_settings`, `dl_categories`, `dl_cities` (município atendido, rede de entregadores e valores), `dl_plans`, `dl_banners`.
- Loja: `dl_stores` (responsável e documento criptografados, regra de taxa, horários, pausa), `dl_store_category`, `dl_members` (função na loja), `dl_zones` (taxa ou recusa por bairro), `dl_sections`, `dl_products` (preço em centavos, estoque), `dl_option_groups` e `dl_options`.
- Pagamento: `dl_payment_accounts` (conta Mercado Pago de uma loja, tokens criptografados), `dl_payments`, `dl_payment_events` (aviso recebido, único por evento), `dl_commission_rules`, `dl_subscriptions`, `dl_ledger` (acerto com a loja, só lançamentos novos).
- Pedido: `dl_orders` (código, chave única por pessoa, valores, cópia da regra de comissão, contato e endereço criptografados), `dl_order_items` (cópia de nome, preço e opções), `dl_order_events` (quem mudou e quando), `dl_coupons`, `dl_coupon_uses`, `dl_promotions`.
- Entrega: `dl_couriers` (CPF criptografado, só a última posição), `dl_courier_docs` (arquivo privado, apagado após a decisão), `dl_store_couriers`, `dl_deliveries`, `dl_delivery_offers`.
- Relação: `dl_addresses`, `dl_reviews`, `dl_reports`, `dl_favorites`, `dl_loyalty`, `dl_tickets`, `dl_ticket_messages`, `dl_notices` (canal e resultado do envio), `dl_push`, `dl_metrics` (soma do dia, sem pessoa).

#### Migração 000086 (TV da Quebrada, ADR-103)
- Conteúdo: `tv_categories` (canais, com `parent_id` nulo, e categorias; os seis canais pedidos entram na migração), `tv_people`, `tv_media` (provedor youtube/mp4/hls + referência, duração, responsável, base do direito e prazo; nunca o arquivo), `tv_programs` (`status` draft/review/rejected/published/unpublished, `publish_at`, classificação, destaque, patrocinador), `tv_program_people`, `tv_seasons`, `tv_episodes`. Programa avulso é um programa com um episódio.
- `tv_uploads` (000087): vídeo enviado pelo painel ao serviço externo: código no serviço, título, tamanhos, duração, situação (`uploading`, `processing`, `ready`, `failed`) e quem enviou. O arquivo nunca fica no nosso servidor.
- Exibição: `tv_slots` (grade em UTC, sem sobreposição) e `tv_streams` (ao vivo: `status`, `signal`, `fails`, `checked_at`).
- Site: `tv_banners`, `tv_blocks` (fileiras do início) e `tv_settings`.
- Pessoas e números: `tv_history` e `tv_watchlist` (só de quem entrou com a conta), `tv_metrics` e `tv_visits` (somas por dia e aparelho) e `tv_reports` (texto e contato criptografados).

#### Migração 000084 (Botecos — expansão regional, ADR-101)
- `bt_cities`: município atendido, `slug` único (página `/{slug}`), nome curto, ordem e ligada/desligada. As quatro cidades iniciais entram na migração ou no `BotecosRegionSeeder`, se o município já existir.
- `bt_edition_cities`: cidades de cada edição; vazio = todas as ligadas. `bt_editions.municipality_id` fica, mas não é mais lido.
- `bt_page_views`: soma de visualizações por página e dia, sem dado do visitante.
- Colunas: `bt_places.neighborhood_id` (bairro da lista oficial), `bt_prizes.per_city` (um premiado por município), `bt_entries.final_city_position` (colocação no município, congelada no resultado). Editoria `gastronomia` em `news_categories`.

#### Migração 000083 (Botecos da Quebrada, ADR-100)
- Guia: `bt_categories` (12 iniciais), `bt_plans` (preço só aqui; vazio = a definir), `bt_places` (slug único; `status` draft/pending/published/rejected/paused/suspended; `legal_name`, `responsible_name` e `email` criptografados; lat/lng; `hours` e `payments` json; `featured_until` e `featured_kind` paid/prize), `bt_place_photos` (facade/ambience/dish, `hidden` pela equipe), `bt_menu_items` (centavos; vazio = consulte), `bt_metrics` (visitas, WhatsApp, mapa e redes por dia; sem pessoa).
- Concurso: `bt_editions` (datas, regulamento, `live_ranking`, `min_visits`, `weights`, `tiebreakers`, `results_at`), `bt_edition_categories`, `bt_entries` (código CB-, um por estabelecimento e edição, colocação e nota congeladas no resultado), `bt_jurors` (convite por e-mail), `bt_visits` (única por inscrição e jurado).
- `bt_evaluations` (imutável): `scores` em décimos por item, `score` em centésimos, `comment` criptografado, `photos` com sha256 em disco privado, `distance_m`, `prev_hash` e `hash` (HMAC encadeado por edição), anulação com autor e motivo.
- Prêmios: `bt_sponsors` (cotas master/ouro/prata/apoio), `bt_prizes` (por colocação geral ou da categoria, ou manual), `bt_awards` (código PR-, entrega).

#### Migração 000070 (Barbeiros da Quebrada, ADR-088)
- Barbearia e equipe: `bb_shops` (slug único, `status` draft/published/suspended, endereço, lat/lng, `hours` jsonb, `booking` jsonb com regras de agendamento, `queue_enabled`/`queue_open`, nota média), `bb_shop_photos`, `bb_members` (`role` owner/manager/barber/reception, `perms`, `schedule` jsonb, comissão em pontos-base de serviço e de produto, convite por e-mail), `bb_services` (duração, preço, "a partir de", comissão própria opcional), `bb_blocks` (bloqueios de agenda).
- Agenda e pagamento: `bb_appointments` (código BB-, cliente com conta ou de balcão com nome/telefone criptografados, `starts_at`/`ends_at` em UTC, status, sinal, cupom), `bb_appointment_items`, `bb_payment_accounts` (OAuth Mercado Pago da barbearia, tokens criptografados), `bb_payments` (modelo `DepositPayment`: preferência, id do pagamento, status, estorno).
- Fila: `bb_queue_entries` (número do dia, token de 24 caracteres para acompanhar sem login, status waiting/called/in_service/done/left).
- Caixa: `bb_shop_products` (balcão, estoque opcional), `bb_sales` (código VD-, forma de pagamento, desconto, cancelamento com motivo), `bb_sale_items` (barbeiro e comissão por item), `bb_cash_closings` (um por dia, esperado × contado).
- Social: `bb_reviews` (uma por atendimento, resposta da barbearia), `bb_posts` (foto WebP, legenda, tags, verificado), `bb_post_likes`, `bb_post_comments`, `bb_reports`, `bb_follows` (`offers` = aceite de ofertas).
- Clientes e campanhas: `bb_campaigns` (público, status, destinatários), `bb_coupons`, `bb_coupon_uses`, `bb_notices` (único por usuário + campanha).
- Loja: `bb_store_categories`, `bb_store_products` (cópia da Nuvemshop, `featured`), `bb_integrations` (loja conectada, token criptografado, última sincronização e erro).

#### Migração 000069 (Marceneiros — suporte da plataforma, ADR-085)
- `mc_support_tickets`: `workshop_id`, `user_id`, `code` (SP-), `category`, `subject`, `status` (open, answered, waiting, closed), `priority` (low, normal, high), `last_message_at`.
- `mc_support_messages` (imutável): `ticket_id`, `user_id`, `from_platform`, `body`, `created_at`.

#### Migração 000068 (Marceneiros — comentários internos, ADR-084)
- `mc_comments`: `workshop_id`, `target_type` (project, order, production_order), `target_id`, `user_id`, `body`, `created_at`. Índice por marcenaria + alvo.

#### Migração 000067 (Marceneiros — assistente e avisos, ADR-082)
- `mc_assistant_logs`: `workshop_id`, `user_id`, `question` (sem dados pessoais), `mode` (rules, ai), `tool`, `args`, `status` (ok, no_tool, forbidden, error), `error`, `created_at`.
- `mc_notifications`: `user_id`, `workshop_id`, `event`, `title`, `body`, `link`, `read_at`, `created_at`.
- `mc_automation_logs`: `workshop_id`, `key`, `ref_type`, `ref_id`, `period`, `recipients` — único (`workshop_id`, `key`, `ref_type`, `ref_id`, `period`).
- `mc_charge_rules`: + `erp_assistant_ai` (desligada).

#### Migração 000066 (Marceneiros — pessoas, ADR-081)
- `mc_employees`: `user_id` (acesso, opcional), `code` (CL-), `name`, `kind` (staff, outsourced), `job_role`, `document` (criptografado) + `document_masked`, `phone` (criptografado), `email`, `hired_on`, `terminated_on`, `status`, `hourly_cost_cents` (opcional), `payroll_ref`, `notes`.
- `mc_time_entries`: `employee_id`, `project_id`, `production_order_id`, `stage`, `work_date`, `started_at`/`ended_at` (hora), `minutes`, `note`, `status` (pending, approved, rejected), `decided_by`, `decided_at`, `decision_note`, `created_by`.
- `mc_employee_bonuses`: `employee_id`, `kind` (bonus, commission), `description`, `amount_cents`, `month` (AAAA-MM), `status` (pending, approved, posted, cancelled), `transaction_id`.
- `mc_expense_claims`: `employee_id`, `project_id`, `category`, `description`, `amount_cents`, `spent_on`, `receipt_disk`/`receipt_path` (privado), `status` (submitted, approved, rejected, posted), decisão, `transaction_id`.
- `mc_employee_documents`: `employee_id`, `kind` (contract, id, aso, certificate, other), `name`, `disk`/`path` (privado), `mime`, `bytes`, `expires_on`.
- `mc_trainings`: `employee_id`, `title`, `provider`, `completed_on`, `expires_on`, `hours`, `notes`.

#### Migração 000065 (Marceneiros — entregas, montagens e assistência, ADR-080)
- `mc_vehicles`: `name` (único por marcenaria), `plate`, `capacity_kg`, `capacity_m3`, `status` (active, maintenance, inactive), `notes`.
- `mc_crews`: `name`, `kind` (delivery, assembly, both), `leader_user_id`, `member_ids` (json de usuários da marcenaria), `external_members` (texto), `active`.
- `mc_deliveries`: `code` (EN-), `order_id`, `ticket_id`, `kind` (delivery, installation, both, assistance), `status` (scheduled, loading, in_transit, on_site, completed, failed, cancelled), `scheduled_start/end`, `route_date`, `route_position`, `vehicle_id`, `crew_id`, `driver_user_id`, `address` e `contact_phone` (criptografados), `lat`/`lng`, `contact_name`, `loading_checklist`/`tools_checklist` (json), `instructions`, `departed_at`, `arrived_at`, `completed_at`, `received_by_name`, `received_by_document` (mascarado), `completion_term`, `completion_hash`, `customer_rating`, `customer_comment`, `failure_reason`, `labor_minutes`, `created_by`.
- `mc_delivery_volumes`: `delivery_id`, `code` (VOL-), `description`, `piece_uids` (json PC-), `loaded_at`, `delivered_at`, `damaged`.
- `mc_delivery_occurrences`: `delivery_id`, `kind`, `description`, `parts_needed` (json), `status` (open, resolved), `resolution`, `ticket_id`, `user_id`.
- `mc_service_tickets`: `code` (AT-), `order_id`, `project_id`, `warranty_id`, `customer_user_id`, `customer_id`, `channel`, `category`, `priority`, `description`, `status` (open, scheduled, in_service, waiting_parts, resolved, closed, rejected), `under_warranty` (decisão), `warranty_note` (sugestão), `assigned_user_id`, `parts` (json com preço unitário ou vazio), custos em centavos (`parts`, `labor`, `travel`, `extra`, `total`), `labor_minutes`, `cost_complete`, `charged_to`, `receivable_id`, `production_order_id` (RP-), `resolution`, `customer_rating`, `customer_comment`, `resolved_at`, `closed_at`.
- `mc_ticket_events` (imutável): `ticket_id`, `kind`, `body`, `user_id`, `by_customer`, `created_at`.
- `mc_logistics_photos`: `delivery_id`/`occurrence_id`/`ticket_id`, `kind` (delivery, signature, damage, site, installed, ticket), `path` (disco privado), `bytes`, `user_id`, `by_customer`.

#### Migração 000064 (Marceneiros — propostas, contratos e fiscal preparado, ADR-079)
- `mc_quotes`: + `customer_id`, `delivery_days`, `warranty_text`, `payment_terms`, `conditions`, `payment_methods` (json), `payment_schedule` (json: label, bp, trigger, due_days, due_on), `content_hash`, `decided_at`; status passa a aceitar `changes_requested`.
- `mc_quote_links`: `quote_id`, `token_hash` (SHA-256, único), `expires_at`, `revoked_at`, `views`, `last_viewed_at`, `created_by`.
- `mc_quote_decisions` (imutável): `quote_id`, `version`, `decision` (approved, changes_requested, rejected), `signer_name`, `signer_document_masked`, `signer_document_hash` (HMAC), `signer_email` (criptografado), `message`, `content_hash`, `via` (link, account, inperson), `user_id`, `ip`, `user_agent`, `created_at`.
- `mc_order_payment_stages`: `order_id`, `position`, `label`, `trigger` (approval, production, delivery, completion, date), `due_on`, `due_days`, `amount_cents`, `status` (pending, billed, cancelled), `transaction_id`, `billed_at`.
- `mc_contract_templates`: `kind`, `name`, `body`, `version`, `legal_review` (pending, reviewed), `reviewed_by`, `reviewed_at`, `active`. `mc_contracts`: `code` (CT-), `template_id`, `template_version`, `quote_id`, `order_id`, `customer_id`, `kind`, `title`, `body` (congelado), `content_hash`, `status` (draft, sent, signed, cancelled), `token_hash`, `link_expires_at`, dados do aceite (nome, documento mascarado, IP, navegador), `signature_provider`, `provider_envelope_id`, datas e motivo de cancelamento.
- `mc_fiscal_settings` (uma por marcenaria): `regime`, `environment`, IE/IM, `nfse_standard`, séries e próximos números NF-e/NFC-e, `nfce_csc_id`/`nfce_csc` (criptografados), `certificate_path` (arquivo criptografado em disco privado), `certificate_password` (criptografada), `certificate_subject`, `certificate_document`, `certificate_valid_until`, `accountant_name`, `accountant_contact` (criptografado), `enabled`.
- `mc_fiscal_rules`: `name`, `operation`, `document_model` (55, 65, nfse), `cfop`, `icms_cst`, `icms_csosn`, `taxes` (json em pontos-base, do contador), `service_code`, `version`, `valid_from`, `valid_until`, `approved_by`, `active`.
- `mc_fiscal_documents`: `model`, `status` (draft, invalid, ready), `environment`, `rule_id`, `rule_version`, `pos_sale_id`, `order_id`, `total_cents`, `payload`, `issues`, `number`, `series`, `access_key`, `xml_path` (para quando a emissão existir).


### WhatsApp CRM (ADR-086) — tabelas `wa_*`

Criadas pelo próprio serviço Python (`whatsapp-crm/wacrm/models.py`, `create_all` na subida), no mesmo PostgreSQL. Telefone e textos criptografados com Fernet (`WACRM_DATA_KEY`); busca exata por HMAC.

- `wa_agents`: `user_id` (conta do ecossistema, preenchido no 1º acesso), `name`, `email` (único), `active`, `online`, `max_open`, `last_seen_at`. No máximo 4 ativos.
- `wa_contacts`: `jid_hash` (único) + `jid_enc`, `phone_hash` + `phone_enc`, `push_name`, `display_name`, `tags` (json), `stage` (legado; o funil agora é dos negócios), `topic`, `email_enc`, `company`, `city`, `source`, `owner_id`, `news_at` (quando aceitou novidades), `news_origin`, `opted_out`, `blocked`, `last_message_at`.
- `wa_conversations`: `contact_id`, `status` (bot, queue, assigned, closed), `agent_id`, `topic`, `bot_state` (json), `unread`, `close_reason`, `opened_at`, `queued_at`, `first_response_at`, `closed_at`, `last_message_at`, `survey_sent_at`, `survey_score` (1 a 5), `survey_at`.
- `wa_messages`: `conversation_id`, `direction` (in, out), `author` (contact, bot, agent, system, phone), `agent_id`, `body_enc`, `kind`, `wa_id` (único, evita duplicar), `status` (received, pending, sent, delivered, read, failed), `error`, `intent`, `media_state` (pending, ready, failed, too_big, once), `media_key` (arquivo criptografado no disco), `media_mime`, `media_name_enc`, `media_size`.
- `wa_notes`: `contact_id`, `agent_id`, `author_name`, `body_enc`.
- `wa_deals` (ADR-096): `contact_id`, `title`, `value_cents` (vazio = não informado), `status` (open, won, lost), `stage`, `topic`, `agent_id`, `expected_close`, `lost_reason`, `stage_at`, `closed_at`.
- `wa_tasks` (ADR-096): `contact_id`, `deal_id`, `agent_id`, `kind`, `title_enc`, `due_at`, `done_at`, `notified_at`.
- `wa_activities` (ADR-096): `contact_id`, `deal_id`, `kind`, `body_enc`, `author_name`. Linha do tempo do cliente.
- `wa_faq`: `question`, `answer`, `keywords`, `topic`, `active`, `position`.
- `wa_quick_replies`: `shortcut` (único), `body`.
- `wa_settings`: `key` (bot, distribution, sales, legacy_funnel), `value` (json).
- `wa_audit_logs`: `user_id`, `action`, `target`, `context` (json).

<!-- fonte: docs/AUDITORIA_BANCO.md -->
## Auditoria código × banco (PostgreSQL) — 13/12/2026

Escopo: as 46 migrações (189 tabelas, 375 chaves estrangeiras) contra o backend inteiro (155 models, serviços, controllers, regras de validação), com o PostgreSQL como banco padrão (ADR-061).

No servidor, a mesma conferência roda contra o banco real na **Saúde do Sistema → Banco de dados** (`php artisan db:audit`, diária, ADR-062).

Ferramenta estática: `python3 scripts/audit-db.py` (leitura estática; roda sem Composer). Ela monta o esquema final das migrações e confere:

- **Models:** a tabela existe; `$fillable` e `casts` batem com as colunas; `created_at`/`updated_at` e `deleted_at` existem quando o model usa; as relações `belongsTo`, `hasMany`, `hasOne` e `belongsToMany` apontam para colunas e pivôs que existem.
- **Consultas:** as colunas usadas em `Model::where/orderBy/...` e em `DB::table()` existem, assim como as referências `tabela.coluna` em joins, selects e filtros.
- **Chaves estrangeiras:** `constrained()` aponta para uma tabela que existe e que foi criada antes.
- **Validação:** as regras `exists:` / `unique:` e `Rule::exists` / `Rule::unique` apontam para tabela e coluna que existem.
- **Específico do PostgreSQL:**
  - inteiros "unsigned" viram inteiros com sinal (`smallint` vai só até 32767);
  - coluna `json` não aceita igualdade nem `DISTINCT`;
  - `upsert` precisa de um índice único nas colunas de conflito;
  - os tipos dos casts precisam combinar com os tipos das colunas.

**Resultado atual: 0 achados novos.** Os 34 avisos restantes foram conferidos à mão e são falsos positivos. Ficam registrados no próprio script (`REVIEWED`), com o motivo de cada um.

### Problemas encontrados e corrigidos

| # | Onde | Problema | Correção |
|---|---|---|---|
| 1 | `rides.delivery` (migração 000045) | Coluna `json` com cast `encrypted:array`: o valor criptografado não é JSON e o PostgreSQL recusaria o insert de toda entrega ou frete | Coluna passou a ser `text` |
| 2 | `pro_profiles.live_accuracy_m` e `ride_drivers.live_accuracy_m` | O código limitava a precisão do GPS a 65535, mas no PostgreSQL a coluna é `smallint` (máx. 32767); um GPS impreciso derrubaria o envio de posição | Limite trocado para 32767 |
| 3 | Login Google (`GoogleLoginService`) | Busca do usuário por e-mail com diferença entre maiúsculas e minúsculas (no MySQL não havia); o superadmin cadastrado com letra maiúscula não seria reconhecido | E-mail normalizado em minúsculas e busca com `LOWER(email)` |
| 4 | Filtro de presença dos profissionais | `HAVING` em apelido sem `GROUP BY` (não existe no PostgreSQL) | `wherePresence()` com a expressão |
| 5 | Comparações em SQL escrito à mão | `is_available = 1` em coluna booleana | `= TRUE` |
| 6 | Painel de profissionais online | `TIMESTAMPDIFF` (só existe no MySQL) | Média calculada no PHP |
| 7 | Contadores de visualizações e cliques (`upsert`) | `total + 1` é ambíguo no `ON CONFLICT` | `tabela.total + 1` |
| 8 | 48 buscas de texto | `LIKE` diferencia maiúsculas e acentos no PostgreSQL | `whereLikeText` (`unaccent` + `ILIKE`, migração 000046) |
| 10 | Todas as chaves estrangeiras | O PostgreSQL não cria índice para chave estrangeira (o MySQL criava): filtros e exclusões em cascata ficariam lentos | Migração 000047 cria os índices que faltam; a auditoria diária avisa se aparecer um novo |
| 9 | 23 ordenações decrescentes | `NULL` viria primeiro | `orderByDescNullsLast` |

Os itens 4 a 9 vieram da conversão para PostgreSQL (ADR-061). O item 4 foi testado direto no PostgreSQL 16, e o 7 foi reproduzido nele antes de ser corrigido.

### Conferido e sem problema

- Todas as 375 chaves estrangeiras apontam para tabelas existentes, criadas antes.
- Os 155 models encontram suas tabelas. `$fillable`, casts, timestamps e relações batem com as colunas, incluindo as colunas criadas por métodos auxiliares e laços (procedência no transporte, dias da semana nos calendários, tabelas de métricas de anúncios).
- Os 3 `upsert` têm índice único nas colunas de conflito.
- Não há `enum`, `fullText`, índice espacial nem funções do MySQL no esquema; `->after()` é ignorado sem erro no PostgreSQL.
- Nenhuma semente grava `id` à mão, então não há sequência desalinhada.
- Os `GROUP BY` com apelido (audiência da rádio) são aceitos pelo PostgreSQL.
- O único `catch (QueryException)` dentro de transação relança a exceção, então a transação é desfeita corretamente.
- Comparar booleano com parâmetro inteiro funciona: testado com PDO no PostgreSQL 16.

### O que esta auditoria não cobre

- **Execução real das migrações.** Depende do `composer install`, e repo.packagist.org está bloqueado neste ambiente. Assim que for liberado: `php artisan migrate:fresh --seed` no PostgreSQL e depois `php artisan test`.
- Desempenho (planos de consulta e índices para volume real).
- Tamanhos de texto vindos de formulários. Onde a validação aceita mais caracteres que a coluna, o código corta ou normaliza antes de gravar (campanha da rádio, Instagram, CNPJ, placa). Mesmo assim, vale observar os logs nos primeiros dias.

# Parte 5 — Implantação e operação da VPS

<!-- fonte: docs/PRODUCAO_VPS.md -->
## Produção — como a VPS está montada de verdade

Atualizado em 26/12/2026. Este documento descreve o servidor **como ele está**, não como o `production.conf` imagina. O `docs/CHECKLIST_VPS.md` continua sendo a lista de credenciais e passos; aqui ficam a montagem real, o jeito de publicar e o que já está no ar. Nenhum segredo aparece aqui: só nomes de variáveis e caminhos.

### 1. A máquina divide espaço com outros sistemas

A VPS (Debian 13, IP 189.24.31.219, disco de 99 GB) **não é só do Daquebrada**. Ela já rodava, antes do projeto, dois sistemas que não podem cair:

| Sistema | Onde | Como roda |
|---|---|---|
| ERP Loja na Rua (`lojanarua.com.br`) | `/srv/erp` | Docker: `erp-app-1`, `erp-queue-1`, `erp-scheduler-1`, `erp-postgres-1`, `erp-redis-1`, `erp-docker-proxy-1` e **`erp-caddy-1`** |
| Marketplace Lojas da Quebrada (`lojasdaquebrada.com.br`) | `/srv/lojasdaquebrada` | Docker: `lojasdaquebrada-web-1` (imagem `lojasdaquebrada:release`, porta 127.0.0.1:8092), `-queue-1`, `-scheduler-1` |

Regras de convivência:
- **Quem atende as portas 80 e 443 é o Caddy do ERP** (`erp-caddy-1`), e é ele que emite e renova os certificados (Let's Encrypt automático). O Nginx do host **nunca** escuta 80/443 e o certbot não é usado.
- O banco do ERP (`erp-postgres-1`) não é tocado. O Daquebrada tem o próprio PostgreSQL no host.
- A Lojas da Quebrada só muda com o OK do Jones (regra 10 do `CLAUDE.md`); ver a seção 6.

### 2. Caminho de uma visita

```
navegador ──443──▶ erp-caddy-1 (TLS) ──▶ 172.18.0.1:8095 ──▶ Nginx do host ──▶ dist/ de cada site
                                                                         └──▶ PHP-FPM 8.4 (API Laravel)
                                                                         └──▶ 127.0.0.1:8085 Reverb · 127.0.0.1:8090 WhatsApp CRM
```

- **Caddy**: o arquivo é `/srv/erp/infrastructure/docker/production/Caddyfile`, montado dentro do container. O bloco "Ônibus da Quebrada" lista todos os domínios `*.daquebrada.app.br` numa linha só e encaminha para `172.18.0.1:8095`; a rádio (`azuracast.daquebrada.app.br`) tem bloco próprio. **Cópia do bloco** em `/etc/daquebrada/caddy-daquebrada.snippet`: se uma atualização do ERP apagar o bloco, é só colar de novo. Cópias antigas do Caddyfile em `/etc/daquebrada/caddy-backup/`.
- **Nginx do host**: `/etc/nginx/sites-enabled/daquebrada.app.br`, um `server` por domínio, todos com `listen 8095;` e `if ($odq_internal = 0) { return 403; }`. A variável vem de `/etc/nginx/conf.d/00-daquebrada-guard.conf` e só aceita pedidos que vieram pelo Caddy. Os `proxy_pass` internos (prévias de link, sitemap, verificação de marketing) usam `http://127.0.0.1:8095/api/v1/...` com `Host: api.daquebrada.app.br` — e **não** `https://127.0.0.1/...` como está no `production.conf` do repositório.
- Ao levar um bloco novo do `production.conf` para o servidor, trocar `listen 443 ssl` + `ssl_certificate*` por `listen 8095;` + a linha do `$odq_internal`, e os `proxy_pass https://127.0.0.1/` por `http://127.0.0.1:8095/` (sem as linhas `proxy_ssl_*`).

### 3. Serviços do Daquebrada no host

| Peça | Versão / endereço |
|---|---|
| Código | `/var/www/onibus-da-quebrada` (sem `.git`; o arquivo `REVISION` diz o commit publicado) |
| PHP | 8.4 (FPM), dono dos arquivos `daquebrada` |
| PostgreSQL | 17, base `onibus_da_quebrada` |
| Redis | 8 |
| Nginx | 1.26, porta 8095 |
| Supervisor | `onibus-horizon`, `onibus-reverb` (127.0.0.1:8085), `onibus-scheduler` (`schedule:work`), `onibus-whatsapp-crm` (uvicorn em 127.0.0.1:8090) |
| AzuraCast | container `azuracast` (externo, só pela API) |
| Servidor de vídeo | container `daquebrada-video` (MediaMTX, RTMP 1935) |

Arquivos de configuração e chaves ficam em `/etc/daquebrada/` (somente root). Saúde do WhatsApp CRM: `curl 127.0.0.1:8090/api/health`.

### 4. Sites no ar (26/12/2026)

Commit publicado: `cc6d1fe` (PR 63). Todos atrás do Caddy, com certificado válido:

`daquebrada.app.br` e `www` (hub-web) · `api` · `onibus` (frontend e painéis) · `radio` · `noticias` · `imoveis` · `gambiras` · `carangos` · `cultura` · `profissionais` · `cursos` · `eventos` · `politica` · `motorista` · `marceneiro` · `barbeiros` · `botecos` · `mecanicos` · `azuracast`

Publicações recentes:

| Data | O quê | Commit | Migração |
|---|---|---|---|
| 25/12 | WhatsApp CRM: lista de novidades (ADR-099) | `6a58c04` (PR 59) | colunas `news_at`/`news_origin` |
| 25/12 | Botecos da Quebrada (ADR-100), domínio novo no Caddy e no Nginx | `769428b` (PR 60) | 000083 |
| 25/12 | Botecos, páginas das cidades (ADR-101) | `ab5dd94` (PR 61) | 000084 |
| 25/12 | Botecos no mosaico de Barbeiros, Marceneiros, Motorista e site central | `373133c` (PR 62) | — |
| 26/12 | Mecânicos da Quebrada (ADR-102), domínio novo no Caddy e no Nginx; todos os sites com o Mecânicos no mosaico | `cc6d1fe` (PR 63) | 000085 |

Variáveis já colocadas no `backend/.env` nessas publicações: `BOTECOS_FRONTEND_URL`, `MECANICOS_FRONTEND_URL`. As chaves do Google Maps/Places/Agenda do Mecânicos **ainda não** estão configuradas (o site funciona sem elas, com o mapa padrão).

### 5. Como publicar uma versão da `main`

Feito do computador do Jones (WSL), por SSH com a chave `daquebrada_vps`. Sempre com o OK do Jones.

1. **Conferir o que entra**: `git log <último publicado>..<commit novo>` só pode ter os PRs pedidos. Se `composer.json/lock` ou `whatsapp-crm/requirements*` mudaram, parar e instalar as dependências antes.
2. **Backup e código**: o script de deploy faz `pg_dump` em `/var/backups/onibus-da-quebrada/db-AAAAMMDD-HHMMSS.dump`, guarda a mídia do WhatsApp CRM (`wacrm-media-*.tgz`), envia o código do commit e confere o `/api/health`.
3. **Backend**, como usuário `daquebrada`: variáveis novas no `.env`; `php artisan migrate --force`; `db:seed --class=RolesAndPermissionsSeeder --force` quando há papel novo; `config:cache` e `route:cache`; `systemctl reload php8.4-fpm`; `supervisorctl restart onibus-horizon onibus-scheduler onibus-whatsapp-crm`.
4. **Domínio novo**: cópia do Nginx em `/etc/daquebrada/nginx-daquebrada.bak-*`, bloco novo antes de `# ── Rádio da Quebrada` (adaptado como na seção 2), `nginx -t` e `reload` (se falhar, a cópia volta); depois o domínio entra na linha do Caddyfile **escrevendo no mesmo arquivo** (o container monta o arquivo; trocar o arquivo quebra a montagem), também no `caddy-daquebrada.snippet`, e `docker exec erp-caddy-1 caddy validate` + `caddy reload` (se falhar, a cópia volta). O certificado sai sozinho em segundos.
5. **Sites**: o build é feito no computador local (`vite build --mode production` com `VITE_API_URL=https://api.daquebrada.app.br/api/v1` e as `VITE_REVERB_*`), conferindo que nenhum endereço local (`127.0.0.1:8000/8090`) ficou no resultado. Cada site vai por `tar` para `dist.new` e troca de lugar com `dist`; a versão anterior fica em `dist.old` para voltar na hora. Site novo vai **antes** dos outros, porque o link dele já aparece no mosaico.
6. **Conferir por fora**: código 200 nos sites, na API e no sitemap; `noindex` nas áreas privadas; prévia de link (robô do WhatsApp) com 404 para página inexistente; e sempre `lojasdaquebrada.com.br` e `lojanarua.com.br` em 200.

Para voltar atrás: `dist.old` para os sites; `pg_restore` do dump do dia para o banco; a cópia do Nginx ou do Caddyfile para a configuração.

### 6. Lojas da Quebrada (mudanças autorizadas)

Mudanças no front da Lojas (repositório `KeyLojasdaQuebrada`) só com o OK do Jones. Em 25 e 26/12 entraram: o mosaico do ecossistema no menu (com o Mecânicos) e o botão "Cadastrar com Google" no padrão do Google. Procedimento usado:

1. Baixar da `main` só os arquivos que mudaram (`public/index.html` e os `public/assets/*` novos) e conferir o sha256 enviado por quem programou.
2. Backup em `/etc/daquebrada/lojas-<nome>-<data>/` (`container-public.tgz`, `bundle-public.tgz`, `index.container.html`) e marca da imagem atual como `lojasdaquebrada:antes-<nome>-<data>`.
3. Conferir que o `index.html` no ar aponta para os arquivos esperados; se não, parar.
4. `docker cp` dos assets novos e, por último, do `index.html`; os assets antigos ficam.
5. Copiar os mesmos arquivos para `/srv/lojasdaquebrada/bundle/public` e gravar na imagem (`FROM lojasdaquebrada:release` + `COPY`, marcada de novo como `release`), para a mudança sobreviver a um reinício do container.
6. Conferir: site 200, `/api/categories` 200, `/api/auth/google/options` com `google_available: true` e `lojanarua.com.br` 200.

Para voltar: copiar o `index.container.html` do backup para dentro do container e marcar a imagem `antes-…` como `release`.

### 7. Backups

- **A cada publicação**: dump do banco e mídia do WhatsApp CRM em `/var/backups/onibus-da-quebrada/` (cerca de 160 MB em 26/12). Não há limpeza automática dessa pasta.
- **Backup diário automático: ainda não ligado.** O `daquebrada-backup.timer` descrito em `infrastructure/backup/README.md` não está instalado no servidor. Só existe o backup próprio do AzuraCast (`azuracast-backup.timer`). Ver `docs/PENDENCIAS.md`.
- Nenhuma cópia sai da VPS ainda (`BACKUP_RCLONE_REMOTE` vazio).

<!-- fonte: docs/CHECKLIST_VPS.md -->
## Checklist da VPS — credenciais e ajustes finais

Lista do que falta e depende de credencial, conta externa ou ação no servidor. Siga na ordem: cada bloco libera o seguinte.
Marque `[x]` conforme for fazendo. Nenhum segredo vai para o repositório (só no `.env` do servidor).

> **Situação em 26/12/2026:** o servidor está no ar com todos os sites (commit `cc6d1fe`). A montagem real é diferente da deste checklist em dois pontos: o TLS e as portas 80/443 são do **Caddy do ERP** (não do Nginx nem do certbot), e o Nginx do host escuta na **8095**. Como está montado, como publicar e o que já foi publicado: `docs/PRODUCAO_VPS.md`. Os itens marcados abaixo foram conferidos no servidor; os desmarcados ainda dependem de credencial, conta externa ou teste.

Legenda: 🔴 obrigatório para subir · 🟡 necessário para a função citada · ⚪ opcional / futuro

---

### 1. Servidor e DNS 🔴

- [x] DNS (registro A) apontando para o IP da VPS: a raiz `daquebrada.app.br` e `www` (site central, ADR-087), `api`, `onibus`, `radio`, `noticias`, `imoveis`, `gambiras`, `carangos`, `cultura`, `profissionais`, `cursos`, `eventos`, `politica`, `motorista`, `marceneiro`, `barbeiros`, `botecos`, `mecanicos`, `tv` (`.daquebrada.app.br`)
- [x] Pacotes: PHP (no servidor, 8.4 + `pgsql`, `redis`, `gd`/`imagick`, `intl`, `zip`), PostgreSQL 17, Redis, Nginx, Supervisor, Composer
- [x] Banco: criar usuário e base `onibus_da_quebrada` com senha forte
- [x] Nginx: `infrastructure/nginx/production.conf` (+ `infrastructure/azuracast/nginx-radio.conf` para a rádio) — **no servidor, adaptado para a porta 8095 atrás do Caddy** (`docs/PRODUCAO_VPS.md`, seção 2)
- [x] TLS: no servidor quem emite é o Caddy do ERP (domínio novo entra na linha do Caddyfile); o certbot não é usado
- [x] Supervisor: `infrastructure/supervisor/onibus.conf` (horizon, reverb, scheduler) e `onibus-whatsapp-crm`

### 2. Segredos gerados no próprio servidor 🔴

Não dependem de terceiros — gere e cole no `backend/.env` (copiado de `.env.example`):

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://api.daquebrada.app.br` (precisa ser https: os links de download dos projetos digitais são assinados com ele)
- [ ] `*_FRONTEND_URL` de cada site com `https://…` (os comentários do `.env.example` listam os domínios)
- [ ] `SANCTUM_STATEFUL_DOMAINS` com os domínios dos sites
- [ ] `APP_KEY` → `php artisan key:generate`
- [ ] `DB_PASSWORD` (a do passo 1)
- [ ] `REDIS_PASSWORD` (se ativar senha no Redis)
- [ ] `REVERB_APP_ID` / `REVERB_APP_KEY` / `REVERB_APP_SECRET` → `php artisan install:broadcasting` (ou `openssl rand -hex 16` para cada); `REVERB_HOST=api.daquebrada.app.br`, `REVERB_SCHEME=https`, porta 443 pelo Nginx
- [ ] `HEALTH_AGENT_TOKEN` → `openssl rand -hex 32` (o mesmo token no agente `infrastructure/health-agent`)
- [ ] `WEBPUSH_VAPID_PUBLIC_KEY` / `WEBPUSH_VAPID_PRIVATE_KEY` → `npx web-push generate-vapid-keys` (🟡 sem elas, avisos só dentro do app)
- [ ] `RADIO_CHAT_BLOCKED_WORDS` (lista de palavras proibidas no bate-papo)

### 3. Contas externas essenciais 🔴

#### Google Cloud — login de todos os sites
- [ ] Criar cliente OAuth (Web) → `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` (podem ser coladas pelo superadmin em Admin → Chaves do Google, que vale por cima do .env)
- [ ] URIs de retorno autorizados:
  - `https://api.daquebrada.app.br/api/v1/auth/google/callback` (login)
  - `https://api.daquebrada.app.br/api/v1/ai/google/callback` (Gemini e Google Meet)
- [ ] Tela de consentimento publicada (domínio, política de privacidade `/privacidade`)
- [ ] `ONIBUS_SUPERADMIN_EMAIL` = seu e-mail Google (o seeder cria o superadmin)
- [ ] ⚪ `GEMINI_QUOTA_PROJECT` (se o projeto do OAuth for o que conta a cota)

#### Google Maps Platform
- [ ] `GOOGLE_MAPS_SERVER_KEY` (Routes, Places, Geocoding) restrita pelo IP da VPS 🟡 Motorista e endereços
- [ ] Chave de navegador (restrita a motorista.daquebrada.app.br) e Map ID: em Admin → Chaves do Google (vai ao `motorista-web` pela API, sem novo build); `VITE_GOOGLE_MAPS_BROWSER_KEY` só como alternativa 🟡
- [ ] `motorista-app`: `GOOGLE_MAPS_ANDROID_KEY` / `GOOGLE_MAPS_IOS_KEY` e `EAS_PROJECT_ID` 🟡 só para gerar o APK/IPA

#### Mapas (tiles)
- [ ] 🟡 Escolher provedor de tiles e preencher `VITE_MAP_STYLE_URL` nos sites que usam mapa (`frontend`, `imoveis-web`, `gambiras-web`, `carangos-web`, `cultura-web`, `motorista-web`, `botecos-web`, `mecanicos-web`). Sem isso usam o estilo de demonstração (não serve para produção)

### 4. `.env.production` de cada site 🔴

Em cada pasta `*-web/` e em `frontend/` (o deploy avisa se faltar):

```
VITE_API_URL=https://api.daquebrada.app.br/api/v1
VITE_REVERB_APP_KEY=<o mesmo REVERB_APP_KEY do backend>
VITE_REVERB_HOST=api.daquebrada.app.br
VITE_REVERB_PORT=443
VITE_REVERB_SCHEME=https
```
- [ ] frontend · radio-web · news-web · imoveis-web · gambiras-web · carangos-web · cultura-web · profissionais-web · cursos-web · eventos-web · politica-web · motorista-web · marceneiro-web · **barbeiros-web** · **botecos-web** · **mecanicos-web** · **tv-web** · hub-web
- [ ] `motorista-app/.env` (`EXPO_PUBLIC_*`) se for gerar o app

### 5. Primeira implantação 🔴

- [ ] `bash scripts/deploy-producao.sh --ibge` (faz backup, `composer install`, migrações, builds dos sites, reinicia processos; `--ibge` importa estados e municípios)
- [ ] `php artisan db:seed` (papéis, superadmin, catálogos — inclusive Marceneiros e espaços de anúncio)
- [ ] `php artisan storage:link`
- [x] `php artisan horizon:install` (se ainda não publicado)
- [x] Cron do agendador ativo (o Supervisor roda `onibus-scheduler`) — confere com `php artisan schedule:list` (deve listar `marceneiro:expire-plans`, `marceneiro:whatsapp-outbox`, `barbeiros:expire-pending` e `barbeiros:loja-sync`)
- [ ] **Ainda não ligado no servidor (26/12):** backup diário: seguir `infrastructure/backup/README.md` (`/etc/daquebrada/backup.env` + `systemctl enable --now daquebrada-backup.timer`) e **testar uma restauração**
- [ ] ⚪ Cópia do backup para fora da VPS: `BACKUP_RCLONE_REMOTE`

### 6. Bateria de testes no servidor 🔴

> O deploy instala sem pacotes de desenvolvimento (`composer install --no-dev`), então o PHPUnit não vem junto. Para testar: `composer install` (com dev) numa cópia do projeto ou antes de abrir ao público, rodar os testes e voltar com `composer install --no-dev`. Os testes rodam em SQLite na memória (`phpunit.xml`), sem tocar no PostgreSQL de produção — precisa do pacote `php8.3-sqlite3`.


- [ ] `cd backend && php artisan test` (tudo)
- [ ] `php artisan test --filter=Marcenaria` (motores + `MarcenariaFlowTest`: isolamento, papéis, orçamento, webhook, montagem, anexos, financeiro, cotações, projetos digitais, planos, WhatsApp, anúncios, cobranças)
- [ ] `php scripts/marcenaria-selftest.php` → 55 ok
- [ ] `python3 scripts/audit-db.py` e `php artisan db:audit` (Saúde do Sistema)
- [ ] Me mandar a saída do que falhar para corrigir

### 7. Testes manuais que só funcionam com as credenciais 🔴

- [ ] Login Google em cada site (inclusive `marceneiro.` e o painel admin)
- [ ] Tempo real (Reverb): conversa abre e recebe mensagem sem recarregar
- [ ] Push no celular (com VAPID)
- [ ] Upload de foto/áudio na conversa do Marceneiros (áudio no iPhone)
- [ ] Download de projeto digital pelo link assinado (confere `APP_URL` https)

### 8. Pagamentos 🟡

#### Página de apresentação (ADR-106), nesta ordem

- [ ] API: código novo e `php artisan route:cache` (sem migração e sem variável nova).
- [ ] Nginx, no bloco de `daquebrada.app.br`: `location = /conheca { expires -1; try_files /conheca.html /index.html; }` e, na CSP, `frame-src https://www.youtube-nocookie.com;`. Depois `nginx -t` e `reload`.
- [ ] Build de `hub-web` e de `frontend`.
- [ ] Conferir `https://daquebrada.app.br/conheca`, a prévia do link no WhatsApp e, com o primeiro vídeo colado no painel, o player.

#### TV da Quebrada (ADR-103), nesta ordem
- [ ] Conferir que `tv.daquebrada.app.br` resolve para o IP da VPS (o DNS foi criado em 26/12) e acrescentar o domínio na linha do Caddyfile (ou `certbot … --expand`)
- [ ] `TV_FRONTEND_URL=https://tv.daquebrada.app.br` no `backend/.env` e `VITE_API_URL` no `tv-web/.env.production`
- [ ] `php artisan migrate --force` (000086), `php artisan db:seed --class=RolesAndPermissionsSeeder --force` e `php artisan db:seed --class=AdvertisingSeeder --force`
- [ ] Refazer os caches (`config`, `route`) e reiniciar o agendador, que confere o sinal das transmissões a cada minuto (`tv:signal`)
- [ ] Build do `tv-web` e, só depois, dos outros sites (o link já aparece neles); bloco da TV do `production.conf`, `nginx -t` e recarregar
- [ ] 🟡 `YOUTUBE_API_KEY`: no Google Cloud, ativar **YouTube Data API v3** e criar uma chave restrita a essa API e ao IP da VPS. Sem ela, a TV funciona, mas o fim de uma live no YouTube depende da equipe ou do horário de término
- [ ] 🟡 Domínios de MP4 e HLS em `/admin/tv`, aba Configurações (só se for usar fonte própria)
- [ ] Dar os papéis em `/admin/tv`, aba Equipe
- [ ] Publicar o primeiro programa com vídeo do YouTube, assistir no computador, no celular e em uma televisão, e mandar o link no WhatsApp para ver a prévia
- [ ] Fazer uma live de teste não listada, ligar e encerrar pelo painel
- [ ] App Roku (ADR-104): publicar a API com `?aparelho=roku` (sem migração), limpar o cache da aplicação e abrir `https://api.daquebrada.app.br/api/v1/tv/inicio?aparelho=roku`. O app não fica na VPS
- [ ] Envio de vídeo (ADR-105): `php artisan migrate --force` (000087), refazer `config` e `route`, build do `frontend`. As chaves entram depois pelo painel; sem elas, o botão não aparece

#### Delivery Food da Quebrada (ADR-107)

- [ ] DNS: registro A `deliveryfood` → `189.24.31.219` respondendo
- [ ] Domínio na linha do Caddyfile e bloco do Nginx (`docs/PRODUCAO_VPS.md`, seção 2), `nginx -t` e recarregar
- [ ] `DELIVERY_FRONTEND_URL=https://deliveryfood.daquebrada.app.br` no `backend/.env` e `VITE_API_URL` no `delivery-web/.env.production`. O `APP_URL` da API continua o de sempre
- [ ] `php artisan migrate --force` (000088) e `php artisan db:seed --class=RolesAndPermissionsSeeder --force`. Se as quatro cidades não aparecerem, `php artisan db:seed --class=DeliveryRegionSeeder --force`
- [ ] Refazer `config`, `route` e `event`, reiniciar Horizon, Reverb e o agendador
- [ ] Build do `delivery-web` e, só depois, dos outros sites (o link já aparece neles)
- [ ] Entrar com Google pelo site novo, cadastrar uma loja, aprovar em `/admin/delivery`, fazer um pedido pago na entrega até "Entregue" e apagar a loja de teste
- [ ] Dar o papel em `/admin/delivery`, aba Usuários
- [ ] 🟡 Mercado Pago: aplicação, URL de retorno, webhook e chaves (`docs/DELIVERY_FOOD_DA_QUEBRADA.md`); testar com contas de teste antes de `DELIVERY_CHECKOUT_ENABLED=true`
- [ ] 🟡 Avisos no aparelho: chaves `WEBPUSH_VAPID_*`; e-mail: `MAIL_*`

#### Mecânicos da Quebrada (ADR-102), nesta ordem
- [x] Conferir que `mecanicos.daquebrada.app.br` já resolve para o IP da VPS (o DNS foi registrado) e ampliar o certificado (no servidor: domínio acrescentado na linha do Caddyfile, 26/12)
- [x] `MECANICOS_FRONTEND_URL=https://mecanicos.daquebrada.app.br` no `backend/.env` e `VITE_API_URL` no `mecanicos-web/.env.production`. O `APP_URL` da API continua o de sempre: ela é a mesma de todos os sites
- [x] `php artisan migrate --force` (000085) e `php artisan db:seed --class=RolesAndPermissionsSeeder --force`. Se as quatro cidades não aparecerem no site, `php artisan db:seed --class=MecanicosRegionSeeder --force`
- [x] Build do `mecanicos-web` e, só depois, dos outros sites (o link já aparece neles); `nginx -t` e recarregar
- [ ] 🟡 Google Maps e Places: no Google Cloud, ativar **Maps JavaScript API** e **Places API (New)** com faturamento; chave de navegador (`GOOGLE_MAPS_BROWSER_KEY`) restrita também a `https://mecanicos.daquebrada.app.br/*`, chave de servidor (`GOOGLE_MAPS_SERVER_KEY`) restrita ao IP
- [ ] 🟡 Google Agenda: ativar **Google Calendar API**, incluir os escopos `calendar.events.owned` e `calendar.calendarlist.readonly` na tela de consentimento e pedir a verificação do aplicativo. O endereço de retorno é o já cadastrado (`…/api/v1/ai/google/callback`). Até a verificação, só contas de teste conseguem conectar
- [ ] 🟡 Perfil da Empresa: pedir o acesso às APIs no formulário do Google ("Application for Basic API Access"); só depois de aprovado, `MECANICOS_BUSINESS_PROFILE_ENABLED=true` e `config:cache`
- [ ] 🟡 `MAIL_*` para os avisos por e-mail
- [ ] Dar o papel em `/admin/mecanicos`, aba Usuários, Administradores
- [ ] Cadastrar uma oficina de teste, aprovar, marcar um horário por outro celular, confirmar, remarcar e cancelar; mandar o link no WhatsApp para ver a prévia; depois apagar a oficina de teste

#### Botecos da Quebrada (ADR-100), nesta ordem
- [x] DNS de `botecos.daquebrada.app.br` e certificado com o novo domínio (no servidor: linha do Caddyfile, 25/12)
- [x] `BOTECOS_FRONTEND_URL=https://botecos.daquebrada.app.br` no `backend/.env` e `VITE_API_URL` no `botecos-web/.env.production`
- [x] `php artisan migrate --force` (000083) e `php artisan db:seed --class=RolesAndPermissionsSeeder --force`
- [x] Build do `botecos-web` e, só depois, dos outros sites (o link do Botecos já aparece neles); `nginx -t` e recarregar
- [ ] Dar o papel Administrador do Botecos a quem vai aprovar cadastros e organizar o concurso
- [ ] Entrar com Google no site, cadastrar um estabelecimento de teste, aprovar, abrir a página e mandar o link no WhatsApp para ver a prévia

#### Botecos — expansão regional (ADR-101), depois do bloco acima
- [x] `php artisan migrate --force` (000084) e `php artisan db:seed --class=RolesAndPermissionsSeeder --force`
- [x] Em `/admin/botecos`, aba Cidades e coordenadores, conferir as quatro cidades. Se vierem vazias, os municípios ainda não estavam no banco: `php artisan db:seed --class=BotecosRegionSeeder --force`
- [x] Atualizar o nginx com o `production.conf` (prévia das páginas das cidades), `nginx -t` e recarregar
- [x] Build do `botecos-web`, do `frontend` e dos outros sites (o atalho do painel passou a reconhecer o coordenador)
- [x] Abrir `/luziania`, `/cidade-ocidental`, `/valparaiso-de-goias` e `/novo-gama` e mandar um dos links no WhatsApp para ver a prévia
- [ ] Dar acesso a cada coordenador municipal pelo painel

#### Nuvemshop — loja do Barbeiros da Quebrada
- [ ] Criar o app no portal de parceiros Nuvemshop com permissão `read_products` e redirect `https://api.daquebrada.app.br/api/v1/barbeiros/nuvemshop/retorno` → `NUVEMSHOP_APP_ID`, `NUVEMSHOP_CLIENT_SECRET`, `NUVEMSHOP_USER_AGENT` (nome do app + e-mail de contato)
- [ ] Superadmin → Barbeiros → Loja: Conectar loja e Sincronizar agora; conferir os produtos em `barbeiros.daquebrada.app.br/loja`

#### Mercado Pago — Marceneiros (marketplace com split) e Motorista
- [ ] Criar aplicação no painel de desenvolvedores do Mercado Pago (modo marketplace) → `MERCADOPAGO_CLIENT_ID`, `MERCADOPAGO_CLIENT_SECRET`
- [ ] Redirect URIs cadastradas na aplicação:
  - Marceneiros: `https://api.daquebrada.app.br/api/v1/marceneiro/mercadopago/retorno` → `MARCENARIA_MP_REDIRECT_URI`
  - Motorista: `https://api.daquebrada.app.br/api/v1/motorista/mercadopago/callback` → `MERCADOPAGO_REDIRECT_URI`
  - Barbeiros: `https://api.daquebrada.app.br/api/v1/barbeiros/mercadopago/retorno` → `BARBEARIA_MP_REDIRECT_URI` (webhook: `…/api/v1/barbeiros/mercadopago/webhook`; testar em sandbox antes de `BARBEARIA_CHECKOUT_ENABLED=true`)
- [ ] Webhook: `https://api.daquebrada.app.br/api/v1/marceneiro/mercadopago/webhook` (evento *payments*) → copiar a assinatura secreta para `MERCADOPAGO_WEBHOOK_SECRET`
- [ ] **Teste em sandbox** com contas de teste (vendedor + comprador): conectar a marcenaria, pagar, conferir webhook aprovado, comissão, estorno
- [ ] Só depois: `MARCENARIA_CHECKOUT_ENABLED=true`
- [ ] Conferir na prática se `marketplace_fee` é valor ou percentual (a documentação é ambígua; o código envia valor em reais)

#### Asaas — anúncios (e futura cobrança de planos/carteira)
- [ ] Conta Asaas (sandbox primeiro) → `PAYMENTS_PROVIDER=asaas`, `ASAAS_API_KEY`, `ASAAS_BASE_URL` (sandbox → produção)
- [ ] Webhook: `https://api.daquebrada.app.br/api/v1/payments/webhook` com token → `ASAAS_WEBHOOK_TOKEN`
- [ ] Teste: anunciante compra campanha e o pagamento confirma sozinho

### 9. Configurações no painel do superadmin (sem credencial, mas antes de abrir) 🟡

> **Admin → Marceneiros → Prontidão** confere tudo isto ao vivo (e as credenciais dos blocos 2, 3, 8 e 10) e diz o que falta.

Admin → Marceneiros:
- [ ] **Regras comerciais**: comissão (pontos-base), comissão mínima, comissão de projetos digitais, aprovação de novas vitrines, validade de orçamento, baixa manual permitida, publicidade de fornecedores
- [ ] **Planos**: preço e limites do plano pago (criado inativo)
- [ ] **Cobranças**: deixar tudo liberado (já vem assim) — decidir depois
- [ ] Admin → Comercial: incluir os espaços `marceneiro_banner` e `marceneiro_fornecedores` nos planos de anúncio
- [ ] Rádio: cadastrar URL, estação e chave do AzuraCast no painel (ficam criptografadas)

### 10. Opcionais (código pronto, ligam com a credencial) ⚪

- [ ] **S3**: `ONIBUS_MEDIA_DISK=s3` + `AWS_*` (arquivos privados do Marceneiros e da rede de mensagens já usam o disco configurado). Sem isso: disco local + backup
- [ ] **AdSense**: `ADSENSE_CLIENT_ID` após aprovação; em Admin → Comercial ligue “programático” e o slot no espaço `marceneiro_banner` (o site pede consentimento de cookies)
- [ ] **Chamadas de voz e vídeo**: coturn (`infrastructure/coturn/README.md`), DNS `turn.daquebrada.app.br`, firewall, `WEBRTC_ENABLED=true`, `WEBRTC_TURN_URL`, `WEBRTC_TURN_SECRET`; testar com um aparelho no 4G
- [ ] **Antivírus**: clamd (`infrastructure/clamav/README.md`) e `CLAMAV_ADDRESS=unix:///run/clamav/clamd.ctl`; testar com o arquivo EICAR
- [ ] **WhatsApp**: conta WhatsApp Business na Meta, número registrado, token de usuário do sistema → `WHATSAPP_PROVIDER=meta_cloud`, `WHATSAPP_META_TOKEN`, `WHATSAPP_META_PHONE_NUMBER_ID`; criar e aprovar os 6 modelos (1 variável cada) → `WHATSAPP_TPL_*`; testar com seu número (conector não testado)
- [ ] **Recarga de carteira e planos pelo site**: Access Token de produção da aplicação Mercado Pago da plataforma → `MERCADOPAGO_PLATFORM_ACCESS_TOKEN` (+ `MERCADOPAGO_PLATFORM_USER_ID`); testar no sandbox (token `TEST-…`) e então `MARCENARIA_PLATFORM_CHECKOUT_ENABLED=true`
- [ ] FIPE — testada com a API real em 24/12/2026; funciona sem credencial (token gratuito opcional em `FIPE_API_TOKEN`)
- [ ] Facebook App ID da Cultura (`CULTURA_FACEBOOK_APP_ID`) — já integrado

---

Referências: `docs/PENDENCIAS.md` (lista completa por módulo), `docs/MARCENEIROS_DA_QUEBRADA.md` (manuais), `docs/ASSISTENTE_GEMINI.md` e `docs/REUNIOES.md` (Google), `infrastructure/backup/README.md`.

<!-- fonte: infrastructure/backup/README.md -->
## Backup automático (PostgreSQL + arquivos privados)

Diário às 03:40, mantém 14 dias em `/var/backups/daquebrada` (pasta 700) e confere cada arquivo com `pg_restore --list` e SHA-256.

```bash
sudo cp infrastructure/backup/daquebrada-backup.{service,timer} /etc/systemd/system/
sudo systemctl daemon-reload && sudo systemctl enable --now daquebrada-backup.timer
sudo systemctl start daquebrada-backup.service && journalctl -u daquebrada-backup -n 20   # teste
```

Opcional — `/etc/daquebrada/backup.env`: `BACKUP_DIR`, `BACKUP_KEEP_DAYS`, `BACKUP_RCLONE_REMOTE` (cópia fora da VPS com rclone; **recomendado**: backup só na mesma máquina não protege contra perda do servidor).

Restaurar: `pg_restore --clean --no-owner -d onibus_da_quebrada banco-AAAAMMDD-HHMMSS.dump` (teste a restauração em outro banco antes de precisar dela).

O health agent pode vigiar o timer: inclua `daquebrada-backup` na variável `TIMERS` de `health-agent.env`.

<!-- fonte: infrastructure/clamav/README.md -->
## Antivírus de anexos (ClamAV) — ADR-071

Verifica anexos da conversa do Marceneiros, arquivos de projeto digital e mídias da rede de mensagens antes de gravar.

1. `sudo apt install clamav-daemon clamav-freshclam`
2. `sudo systemctl enable --now clamav-freshclam clamav-daemon` (o freshclam atualiza as assinaturas)
3. Em `/etc/clamav/clamd.conf` confira `LocalSocket /run/clamav/clamd.ctl` e `StreamMaxLength 60M` (maior que o maior anexo aceito: 50 MB)
4. Dê ao usuário do PHP acesso ao socket: `sudo usermod -aG clamav www-data` (ou o usuário do deploy) e reinicie o PHP-FPM
5. `backend/.env`: `CLAMAV_ADDRESS=unix:///run/clamav/clamd.ctl`
6. Teste: envie na conversa um arquivo de texto com a assinatura de teste EICAR → deve aparecer "O arquivo foi bloqueado pelo antivírus".

Ligado e fora do ar = upload recusado ("Não foi possível verificar o arquivo agora"), para nada passar sem verificação. Memória: o clamd usa cerca de 1 GB de RAM.

<!-- fonte: infrastructure/coturn/README.md -->
## TURN (coturn) para as chamadas — ADR-071

Sem TURN, chamadas entre redes com NAT restrito (4G, redes corporativas) não conectam.

1. DNS: `turn.daquebrada.app.br` → IP da VPS; incluir no certbot.
2. `sudo apt install coturn` e, em `/etc/default/coturn`, `TURNSERVER_ENABLED=1`.
3. `openssl rand -hex 32` → segredo. Coloque em `/etc/turnserver.conf` (`static-auth-secret`, a partir de `turnserver.conf` desta pasta) e em `backend/.env` (`WEBRTC_TURN_SECRET`).
4. `backend/.env`:
   ```
   WEBRTC_ENABLED=true
   WEBRTC_TURN_URL=turn:turn.daquebrada.app.br:3478,turns:turn.daquebrada.app.br:5349
   WEBRTC_TURN_SECRET=<segredo>
   ```
5. Firewall: 3478 udp/tcp, 5349 tcp, 49160–49200 udp. `sudo systemctl enable --now coturn`.
6. Teste: abra uma conversa do Marceneiros em dois aparelhos em redes diferentes (um no 4G) e faça uma chamada de voz e uma de vídeo.

O backend entrega a cada pessoa uma credencial que vence em `WEBRTC_TURN_TTL` segundos (padrão 1 h); não existe senha fixa no navegador.

<!-- fonte: infrastructure/azuracast/README.md -->
## AzuraCast — motor da Rádio da Quebrada

O AzuraCast roda em **containers próprios** (imagem oficial `ghcr.io/azuracast/azuracast`), separado do Ônibus da Quebrada. A nossa API só conversa com ele pela API REST (cabeçalho `X-API-Key`). Nada aqui foi executado: é o roteiro de instalação.

```
Ouvinte ──HTTPS──▶ Nginx ──▶ radio-web/dist            (radio.daquebrada.app.br)
                     │
                     └─────▶ 127.0.0.1:8580 AzuraCast   (azuracast.daquebrada.app.br: painel, /api, /listen)
Locutor (BUTT/OBS) ──▶ porta 8005 (DJ ao vivo) do AzuraCast
Laravel ──X-API-Key──▶ https://azuracast.daquebrada.app.br/api  (programação, locutores, músicas, saúde)
```

### Instalação (VPS Debian/Ubuntu, como root)

```bash
cd /opt/onibus-da-quebrada/infrastructure/azuracast
./install.sh                     # baixa o docker.sh oficial, instala Docker se preciso, sobe o AzuraCast nas portas 8580/8543
cp nginx-radio.conf /etc/nginx/sites-available/radio && ln -s ../sites-available/radio /etc/nginx/sites-enabled/
# certificado único de todos os subdomínios (se ainda não foi emitido com a API e o app de ônibus)
certbot certonly --nginx --cert-name daquebrada.app.br -d api.daquebrada.app.br -d onibus.daquebrada.app.br -d radio.daquebrada.app.br -d azuracast.daquebrada.app.br -d noticias.daquebrada.app.br
nginx -t && systemctl reload nginx
```

Confira os requisitos mínimos de CPU, memória e disco na documentação oficial do AzuraCast antes de dimensionar a VPS; o AzuraCast e o Ônibus da Quebrada podem ficar na mesma máquina ou em máquinas separadas.

#### Configuração no AzuraCast (primeiro acesso)

1. Abra `https://azuracast.daquebrada.app.br` e crie o superadministrador.
2. **Administração → Configurações do sistema**: "URL base do site" = `https://azuracast.daquebrada.app.br`; ative **"Usar proxy web para a rádio"** (o streaming passa a sair em `https://azuracast.daquebrada.app.br/listen/...`, sem conteúdo misto no site).
3. Crie a estação (ex.: nome curto `radio_da_quebrada`, fuso `America/Sao_Paulo`). Ative **pedidos de música** e **DJs ao vivo** se for usar.
4. Em **Pedidos**: como todos os pedidos do site saem do IP do nosso servidor, deixe o limite de pedidos por IP do AzuraCast alto ou desativado — o limite por pessoa (4 por hora) é aplicado pela nossa API.
5. **Minha conta → Chaves de API**: gere uma chave para um usuário com permissão de administrar a estação.
6. No painel do Ônibus da Quebrada: **Rádio: AzuraCast e salas → AzuraCast e saúde**, preencha endereço, estação e chave e clique em **Salvar e testar**.

### Mantendo a rádio no ar

| Camada | Quem cuida | Como |
|---|---|---|
| Containers | Docker | `restart: unless-stopped` do arquivo oficial |
| Containers travados | `watchdog.sh` (systemd, a cada minuto) | Sobe os serviços se o container parar; reinicia tudo após 3 falhas seguidas em `/api/status` |
| Estação (Liquidsoap/Icecast) | Laravel `radio:health` (agendador, a cada minuto) | Se `is_online` ficar falso por 2 min, pede `POST /station/{id}/restart` (no máximo a cada 10 min) e registra no painel |
| Dados | `backup.sh` (systemd, diário às 04:30) | `./docker.sh backup`, mantém 7 cópias em `/var/backups/azuracast` |

```bash
cp systemd/* /etc/systemd/system/
systemctl daemon-reload
systemctl enable --now azuracast-watchdog.timer azuracast-backup.timer
journalctl -t azuracast-watchdog -f      # acompanhar o vigia
```

Copie os backups para fora da VPS (outro servidor ou armazenamento de objetos). Atualizações: `cd /var/azuracast && ./docker.sh update` (faça backup antes).

### Portas

- `8580`/`8543`: interface web do AzuraCast, só em `127.0.0.1` (atrás do Nginx).
- `8000`, `8005`, `8006`: primeira estação (ouvintes Icecast diretos, DJ ao vivo, …). Abra no firewall só a porta de DJ se os locutores transmitirem de fora.
- `2022`: SFTP para enviar lotes de músicas.

`docker-compose.override.yml` usa `!override` (Docker Compose 2.24+). Cada estação nova precisa de mais três portas no arquivo.

### Direitos autorais

Rádio web no Brasil precisa de licença do **ECAD** para execução pública de músicas. Envie à biblioteca apenas músicas licenciadas ou com autorização dos artistas.

<!-- fonte: docs/SAUDE_DO_SISTEMA.md -->
## Saúde do Sistema

Painel do superadministrador em **Administração → Saúde do Sistema** (`/admin/saude`). Junta, numa tela só, o estado da VPS, dos serviços, dos containers (AzuraCast e outros), da aplicação, da rádio e das integrações, além dos logs, da fila e do histórico de mudanças.

### De onde vêm os dados

| Parte | Quem coleta | Como |
|---|---|---|
| CPU, memória, swap, discos, carga, rede, uptime, sistema | Agente da VPS | `/proc`, `statvfs` |
| Serviços do systemd (nginx, php-fpm, postgresql, redis, supervisor, docker, cron) | Agente | `systemctl show` |
| Programas do Supervisor (Horizon, Reverb, agendador) | Agente | `supervisorctl status` |
| Timers (vigia e backup do AzuraCast) | Agente | `systemctl show *.timer` |
| Containers (estado, health, reinícios, CPU, memória, últimas linhas de log dos que estão com problema) | Agente | `docker ps / stats / inspect / logs` |
| Certificados HTTPS dos subdomínios | Agente | conexão TLS na porta 443 |
| Atualizações de segurança e reinício pendente | Agente | `apt-check`, `/var/run/reboot-required` |
| Banco, Redis, fila, Horizon, agendador, Reverb, storage, erros no log, configuração, extensões do PHP | A própria aplicação | a cada minuto, pelo agendador, e ao abrir o painel |
| Transmissão da rádio | Vigia da rádio (`radio:health`) | já existente |
| Integrações | Configuração | só diz **configurada / não configurada** — não é teste com credenciais reais |

O agente fica em `infrastructure/health-agent/` (Python 3 da própria VPS, sem pacotes extras). Ele **só lê**: não reinicia nada. Quem recupera o AzuraCast continua sendo o `watchdog.sh`.

### Instalação do agente (na VPS, como root)

```bash
openssl rand -hex 32                     # gere o token
# no .env do backend: HEALTH_AGENT_TOKEN=<token>  e depois: php artisan optimize
cd /var/www/onibus-da-quebrada/infrastructure/health-agent
./install.sh                              # cria /etc/daquebrada/health-agent.env (chmod 600) e o timer
nano /etc/daquebrada/health-agent.env     # TOKEN=<o mesmo token>
python3 daquebrada-health-agent.py --print   # confere o que seria enviado, sem enviar
systemctl start daquebrada-health-agent.service && journalctl -u daquebrada-health-agent -n 20
```

### Agente como container (Docker local, inclusive Windows, ou servidor só com Docker)

O `docker-compose.yml` traz dois serviços:

- `docker-proxy` (`ghcr.io/tecnativa/docker-socket-proxy`): expõe a API do Docker **só para leitura** (`POST=0`), liberando só containers e `/system/df`. O agente nunca recebe o socket direto.
- `health-agent` (`python:3.13-alpine`): roda o mesmo script com `--loop 60`. No Docker Desktop ele mede a máquina virtual do Docker (CPU, memória e disco onde os containers rodam), não o Windows.

```bash
openssl rand -hex 32                      # gere o token (ou qualquer texto longo e aleatório)
# .env da raiz do projeto (lido pelo docker compose):  HEALTH_AGENT_TOKEN=<token>
# backend/.env (lido pelo Laravel):                    HEALTH_AGENT_TOKEN=<o mesmo token>
docker compose up -d docker-proxy health-agent
docker compose logs -f health-agent       # sem erro = chegando no painel
```

Se a API não estiver no serviço `nginx` do compose, ajuste `HEALTH_AGENT_API_URL` no `.env` da raiz (ex.: `http://host.docker.internal:8000/api/v1/internal/health/agent`). Sem token, o agente fica parado esperando, sem reiniciar sem parar.

O que ele manda, além de CPU, memória e disco: estado, health, CPU, memória e reinícios de cada container, as últimas 80 linhas de log de **todos** os containers (`CONTAINER_LOGS=all`) e quanto o Docker ocupa (imagens, containers, volumes, cache de build; atualizado a cada 10 min). Na VPS (systemd) ele também manda os avisos e erros da última hora do journal (`JOURNAL=1`).

Sem `HEALTH_AGENT_TOKEN`, o endpoint `POST /api/v1/internal/health/agent` responde 404 e o painel mostra só a parte da aplicação.

### Estados e limites

Saudável, Atenção, Crítico, Sem dados (e "Informação" para integrações, que não contam no estado geral). Limites em `config/onibus.php → system_health.thresholds`:

| Verificação | Atenção | Crítico |
|---|---|---|
| CPU | 80% | 95% |
| Memória | 85% | 95% |
| Swap | 50% | 80% |
| Disco / inodes | 80% | 90% |
| Carga por núcleo | 1,5 | 3,0 |
| Latência do banco | 100 ms | 500 ms |
| Latência do Redis | 20 ms | 100 ms |
| Tarefas na fila | 500 | 5000 |
| Tarefas com falha em 24 h | 1 | 50 |
| Certificado HTTPS | 21 dias | 7 dias |
| Agente sem enviar | — | 180 s |
| Agendador sem rodar | 150 s | 300 s |

Serviços listados em `HEALTH_EXPECTED_SERVICES` ficam **críticos** se pararem. `APP_DEBUG=true` em produção é crítico.

### Logs

- Lê o fim (2 MB) de `storage/logs/*.log` e dos arquivos em `HEALTH_EXTRA_LOGS` (Supervisor). O arquivo é escolhido por um id, nunca por caminho vindo do navegador.
- Também lista, agrupados, os logs enviados pelo agente: um por container (`container/<nome>`, últimas linhas, nível deduzido do texto ou do cabeçalho do Laravel) e o journal do sistema (`sistema/journal`). A aba Containers tem um botão "Ver log" por container, e a aba Logs tem o modo "Ao vivo" (15 s).
- Filtro por nível mínimo e busca por texto; mensagem, contexto e rastro de pilha separados.
- **Mascaramento** antes de sair do servidor: tokens Bearer/Basic, senhas e chaves (`password=`, `"token":`, `api_key` …), JWT, chaves Google (`AIza…`), Asaas, GitHub, e-mails (`f***@dominio`), CPF e o último bloco de IPs. Os logs dos containers são mascarados de novo ao chegar.
- Cada consulta de log fica registrada na auditoria (`system_health.logs_viewed`). Reenviar ou apagar tarefas com falha também.
- Para os logs do Supervisor aparecerem, o usuário do PHP (www-data) precisa ter leitura em `/var/log/onibus/`.

### Histórico e eventos

- `system_health_snapshots`: uma linha por minuto (CPU, memória, disco, carga, containers, latência do banco, fila, rede), mantida por `HEALTH_HISTORY_DAYS` (14). Gráficos de 6 h a 7 dias.
- `system_health_events`: cada mudança de estado (ex.: CPU saudável → crítico), mantida por 90 dias. Mudanças para crítico também vão para o log do Laravel como `critical`, o que permite ligar um alerta externo (e-mail, Slack, Telegram) a partir do log.
- Agendador: `system-health:record` (cada minuto, inclui o batimento do agendador) e `system-health:purge` (04:20).

### Segurança

- Painel e API só para `super_admin`.
- No modo container, o agente fala com o Docker só pelo `docker-proxy` (só GET; containers e `/system/df`).
- Na VPS, o agente roda como root porque precisa do Docker; o serviço do systemd usa `ProtectHome=read-only`, `PrivateTmp` e `NoNewPrivileges`. O token fica em `/etc/daquebrada/health-agent.env` com `chmod 600`.
- O relatório do agente é saneado (só campos conhecidos, textos curtos, até 3 MB, no máximo 200 linhas de log por container) e o endpoint tem limite de 10 chamadas por minuto.

### Banco de dados (auditoria)

A aba **Banco de dados** confere o banco real contra o código (ADR-062). Ela roda sozinha todo dia às 04:45 (`php artisan db:audit`), também no deploy, e pelo botão "Rodar agora". O resultado aparece na aba e na verificação "Auditoria do banco" da Visão geral, e vai para o log (aba Logs): `info` quando está tudo certo, `warning` para pontos de atenção e `error` para críticos.

| Verificação | O que confere | Estado |
|---|---|---|
| Banco padrão | Driver PostgreSQL, versão 16 ou maior | atenção se for outro banco ou versão antiga |
| Migrações | Migrações pendentes | atenção com a lista |
| Extensões | `unaccent` (busca sem acento) | crítico se faltar |
| Models × tabelas | Tabela, colunas de `$fillable`, casts, timestamps e soft delete existem | crítico com a lista |
| Tipos × casts | Criptografado em texto, booleano em boolean, json em json/texto | crítico com a lista |
| Índices únicos dos contadores | Índices exigidos pelos `upsert` (visualizações e cliques) | crítico se faltar |
| Chaves estrangeiras com índice | Toda chave estrangeira tem índice (o PostgreSQL não cria sozinho; migração 000047) | atenção com a lista |
| Colunas pequenas | Colunas `smallint` com valor acima de 30000 (limite 32767) | atenção |
| Autovacuum | Tabelas com muitas linhas mortas | atenção |
| Consultas demoradas | Consultas rodando há mais de 1 minuto | atenção, com o pid |
| Conexões | Conexões em uso × `max_connections` | atenção a partir de 70%, crítico a partir de 90% |
| Leituras da memória | Taxa de cache do PostgreSQL | atenção abaixo de 95% |
| Maiores tabelas | Top 10 por tamanho | informação |

A Visão geral marca a auditoria como atrasada se ela não rodar há mais de 48 h (sinal de agendador parado). A versão estática para desenvolvimento, sem banco, é `python3 scripts/audit-db.py`.

# Parte 6 — Ônibus da Quebrada (manuais)

<!-- fonte: docs/MANUAL_PASSAGEIRO.md -->
## Manual do passageiro

Não precisa de cadastro para nada disto.

### Ver os ônibus
- **Mapa:** ônibus em operação agora. Use os filtros no topo para escolher **empresa** e **destino**. Verde = posição ao vivo, laranja = atrasada, cinza = desatualizada.
- **Início → Todos os ônibus:** lista de todos os ônibus cadastrados, em operação ou não, com filtros por empresa, destino, prefixo e "Em operação".

### Horários
**Linhas → escolha a linha → sentido.** O destaque amarelo mostra as **próximas partidas de hoje**; abaixo fica a grade completa por dia (úteis, sábados, domingos, feriados). Horários são os programados pela fonte oficial indicada na página.

### Previsão de chegada no seu ponto
1. Abra a linha, escolha o sentido e encontre o seu ponto.
2. Toque em **Estou aqui**. Isso também avisa os motoristas da linha que há gente esperando (só a contagem, nunca quem é).
3. A previsão aparece logo abaixo e na tela Início: "~4 min (entre 3 e 6 min)", distância e quantos pontos faltam.
4. Quer só consultar, sem avisar? Toque em **Previsão** ao lado do ponto.

A previsão é uma **estimativa** calculada pela posição e velocidade recentes do ônibus ao longo do itinerário. Só usa ônibus com posição de até 2 minutos. Quando nenhum ônibus está transmitindo, aparecem as próximas partidas **programadas** do terminal.

### Meus alertas (saída e chegada na rodoviária)
**Início → Meus alertas.** Escolha a rodoviária, se quer ser avisado quando o ônibus **sair** ou **chegar**, e a linha/destino (ou "qualquer ônibus"). Marque "Avisar sempre" para valer 30 dias; sem marcar, avisa só na próxima vez (válido por 12 h). Até 10 alertas ativos.

O aviso aparece dentro do app. Toque em **Ativar notificações no celular** para receber também com o app fechado (quando o serviço estiver configurado; no iPhone, só com o app instalado na Tela de Início). A saída e a chegada são detectadas pelo GPS do ônibus.

### Favoritos e "avise-me quando estiver chegando"
Toque na ★ de uma linha ou de um ponto. Pontos favoritos aparecem no Início com a previsão de chegada. Na previsão de um ponto, toque em **Avise-me quando estiver chegando** e escolha quantos minutos antes (2 a 15).

### Rádio
Na aba **Rádio**, toque em Ouvir. O player continua tocando enquanto você navega pelo app e aparece acima do menu inferior. A rádio nunca começa a tocar sozinha.

### Usuários a bordo
No mapa, toque num ônibus e em **Estou neste ônibus** quando embarcar (o app confere uma vez, pela sua localização, que você está perto dele; a posição não é guardada). Ao descer, toque em **Desci do ônibus**.

O número mostrado é de **usuários do app a bordo**, com a proporção sobre a capacidade do veículo. **Não é a lotação real**: muitos passageiros não usam o app. Para não identificar ninguém, 1 ou 2 pessoas aparecem como "1–2".

<!-- fonte: docs/MANUAL_MOTORISTA_COBRADOR.md -->
## Manual do motorista e do cobrador

### Antes do primeiro uso
1. Abra o Ônibus da Quebrada no celular e instale o app (menu **Ajuda → Instalar o app**).
2. Toque em **Perfil → Entrar com Google**.
3. Complete o perfil escolhendo **Motorista** ou **Cobrador** e sua cidade.
4. Em **Vínculo profissional**, informe o **código da empresa** (fornecido pelo gestor) e sua matrícula.
5. Aguarde a aprovação. Entrar com o Google **não** libera a operação: a empresa ou a administração precisa aprovar.

### Iniciar a operação (com o ônibus parado)
1. **Início → Área operacional**.
2. Escolha o **ônibus** (prefixo), a **linha**, o **sentido** e o **turno**.
3. Toque em **Iniciar operação** e permita o acesso à localização.
4. Coloque o celular no suporte com a **tela aberta**. O app tenta manter a tela acesa.

Se o ônibus não aparecer na lista, peça ao gestor de frota para cadastrá-lo ou aprovar o pedido.

### Durante a viagem
- **Não mexa no celular dirigindo.** A tela mostra só o essencial.
- Faixa verde **Transmitindo**: tudo certo.
- Faixa vermelha **Pausado — app em segundo plano**: o celular bloqueou ou outro app abriu. Quando estiver parado com segurança, volte para a tela do Ônibus da Quebrada.
- Faixa laranja **Sem internet**: as posições ficam guardadas no aparelho e são enviadas quando a conexão voltar. Para o passageiro elas aparecem como atrasadas, nunca como "ao vivo".

### O que a tela mostra durante a operação
- **Mapa da rota:** sua linha em amarelo, outras linhas da empresa em cinza, o seu ônibus (ponto amarelo) e os **ônibus da empresa** em operação, com o número da linha. O mapa acompanha o ônibus sozinho; não precisa tocar.
- **Passageiros aguardando:** pontos azuis com número mostram quantas pessoas avisaram no app "Estou no ponto". Por privacidade, 1 ou 2 pessoas aparecem como "1–2". Não representa todos os passageiros, só quem usa o botão.
- **Alertas na rota:** acidentes, quedas/obstáculos, vias interditadas, congestionamentos e ônibus quebrados a até 400 m do seu trajeto aparecem no topo, com **aviso sonoro e vibração** quando surge um novo. Vermelho = oficial (validado por fiscal/administração); laranja = relato de colegas.

### Mensagens da empresa
Com o ônibus em movimento, aparece só o aviso "N nova(s) mensagem(ns) da empresa — leia quando parar" e o celular vibra. Parado, a conversa aparece na tela: responda com um toque (Ok, entendido · Estou parado no ponto · Trânsito lento · Cheguei ao terminal · Preciso de ajuda) ou escreva.

### Entrada e saída nas rodoviárias
São registradas automaticamente pelo GPS quando o ônibus entra ou sai de um terminal. Você não precisa fazer nada.

### Registrar uma ocorrência (somente parado)
1. Pare o ônibus com segurança. Acima de 5 km/h o botão fica bloqueado — no aparelho e no servidor.
2. Toque em **Registrar ocorrência** e escolha a situação: **Preciso de assistência** (sua empresa vê com prioridade), Acidente, Queda ou obstáculo na pista, Via interditada, Congestionamento, Ônibus quebrado, Desvio, Outra.
3. O local é a posição atual do ônibus. Não precisa digitar nada.

Se já houver um alerta igual por perto, seu registro conta como confirmação. Com o ônibus parado, você também pode responder **Ainda está lá** ou **Não está mais** nos alertas de colegas. Dois "não está mais" removem o alerta; cada alerta expira sozinho.

### Encerrar
Ao fim da viagem ou do turno: **Encerrar operação → Confirmar**. Se esquecer, o sistema encerra sozinho após 30 minutos sem sinal.

### Privacidade
- Sua localização só é coletada enquanto a operação está ativa.
- Passageiros veem o **ônibus** (linha, prefixo, empresa), nunca seu nome, foto ou telefone.
- Em **Perfil → Privacidade** você pode baixar seus dados ou pedir a exclusão da conta.

### Rede dos profissionais
Toque em **Rede** (na tela inicial da operação) para conversar com colegas verificados: conversas diretas e grupos da empresa, da linha, do terminal e da cidade. O **canal oficial** da empresa só recebe avisos dos gestores. Dá para enviar texto, foto, vídeo, documento e áudio de até 2 minutos — **sempre com o ônibus parado**. Use **Denunciar** em mensagens abusivas e **Bloquear** para não receber conversas de alguém.

### App nativo (opcional)
Se a empresa distribuir o app **Ônibus da Quebrada** para Android/iPhone, a posição continua sendo enviada com a tela bloqueada. Conceda a localização "o tempo todo". Uma notificação fixa mostra que a operação está ativa; ela some ao tocar em **Encerrar operação**.

<!-- fonte: docs/MANUAL_EMPRESA.md -->
## Manual da empresa — Central de operação

Acesso: **/admin/operacao** (responsável pela empresa, gestor de frota e fiscal com vínculo aprovado). Cada empresa só vê os próprios ônibus, motoristas e mensagens. A exceção são as ocorrências no mapa, que aparecem para todas as empresas.

### Frota e mapa
- **Ônibus:** todos os veículos da empresa, em operação ou parados, com prefixo e placa.
- **Operação:** quem está operando cada ônibus, turno, linha e destino, e há quanto tempo chegou a última posição.
- **A bordo (app):** usuários do app que tocaram em "Estou neste ônibus", com a proporção sobre a capacidade cadastrada. **Não é a lotação real.**
- **Último terminal:** horário de entrada e de saída nas últimas 24 h.
- **Mapa:** mostra os ônibus da empresa e todas as ocorrências ativas de qualquer empresa. Contorno amarelo indica ocorrência registrada pela sua empresa.

### Mensagens
- **Conversas:** uma por motorista ou cobrador aprovado. O número vermelho indica mensagens não lidas.
- **Comunicado para todos:** envia a mesma mensagem a todos os profissionais aprovados.
- **Segurança:** em movimento, o motorista só vê um aviso de "nova mensagem". Ele lê e responde **com o ônibus parado**, com respostas prontas de um toque ou texto. O servidor bloqueia o envio dele acima de 5 km/h.
- **Status:** "lida" e "enviada" indicam se o motorista já leu.

### Avisos automáticos
Na aba **Avisos automáticos**, crie regras do tipo "**na chegada** à Rodoviária X" ou "**na saída** de qualquer terminal", opcionalmente de uma linha. Quando o GPS detecta o evento:
- **Enviar ao motorista:** a mensagem chega na tela dele como "Aviso automático" (lida só com o ônibus parado).
- **Avisar a central:** aparece no sino do painel, por exemplo "Ônibus 12345 chegou a Rodoviária B às 14:32".

Use as variáveis {prefixo}, {linha}, {destino}, {terminal} e {hora} no texto. As regras podem ser pausadas ou apagadas; o painel mostra quantas vezes cada uma disparou. Só responsável e gestor de frota criam regras; o fiscal vê.

### Rodoviárias (check-in / check-out)
- **Registro automático:** entrada e saída são gravadas quando o ônibus em operação entra ou sai do raio de 150 m de um terminal cadastrado. Não depende de o motorista tocar em nada.
- **Filtros:** por dia e por terminal. A tabela mostra a permanência e quais ônibus estão no terminal agora.

### Tempo de percurso
- **O que é uma viagem:** da saída de um terminal até a chegada ao terminal seguinte.
- **O que aparece:** por linha e sentido, a média, a mediana, o mínimo e o máximo, e a média por período do dia (madrugada, picos, entre picos, noite).
- **O que é descartado:** voltas ao mesmo terminal (manobras), percursos com menos de 2 minutos e percursos com mais de 6 horas.

### Ocorrências
- **Todas as empresas:** assistências e situações atípicas registradas por motoristas de qualquer empresa.
- **Prioridade:** urgentes (pedido de assistência, acidente, ônibus quebrado) da sua empresa aparecem primeiro, com destaque vermelho.
- **Quem relatou:** nas ocorrências da sua empresa aparece o nome do motorista; nas de outras empresas, só o nome da empresa.
- **Seu ônibus mais próximo:** o painel mostra qual é e a que distância está, para apoiar o atendimento.

### Requisitos
- **Terminais e rodoviárias:** precisam estar cadastrados com coordenadas, com fonte oficial; o simulador de demonstração já traz terminais fictícios.
- **Tempo real:** mensagens e alertas chegam na hora com o Reverb configurado; sem ele, o painel se atualiza sozinho a cada 10 a 30 segundos.

### Rastreadores físicos
Em **Veículos → Rastreadores**, cadastre o GPS embarcado do ônibus. O token aparece **uma única vez**: copie e configure no aparelho (ou no servidor do fabricante) para enviar as posições a `POST /api/v1/trackers/positions`. As posições só aparecem no mapa enquanto um motorista estiver com a operação iniciada naquele veículo (é ele quem informa linha e sentido). Use **Novo token** se o anterior vazar e **Desativar** ao retirar o aparelho.

<!-- fonte: docs/MANUAL_ADMINISTRATIVO.md -->
## Manual administrativo (Fase 1)

### Perfis e acesso
| Perfil | O que faz no painel |
|---|---|
| Superadministrador | Tudo. Definido por `ONIBUS_SUPERADMIN_EMAIL` + login Google com esse e-mail. |
| Administrador regional | Empresas, vínculos, veículos, linhas, horários, painel. |
| Empresa de transporte / Gestor de frota | Só a própria empresa: aprovar vínculos, cadastrar/aprovar veículos, monitorar frota. |
| Fiscal de operação | Ver a frota da própria empresa. |

O painel fica em **/admin**. Todo acesso é verificado no servidor; empresas não enxergam dados umas das outras.

### Rotina
1. **Painel de controle** (`/admin`): abra pelo botão de engrenagem **Configurações Administrativas**, no menu que desliza da esquerda no Ônibus e nos sites (só aparece para quem é da equipe). a busca acha qualquer função pelo nome; o mosaico mostra os setores, e o número vermelho é o que está pendente em cada um. Toque no setor para ver as pendências e as funções dele. O menu lateral segue os mesmos setores. Cada pessoa vê só o que o seu perfil alcança.
2. **Empresas → Vínculos**: aprove motoristas/cobradores somente após conferir a identidade e a matrícula. Aprovar concede o papel correspondente; revogar retira.
3. **Veículos**: aprove veículos pedidos por motoristas (situação *Aguardando aprovação*). Placa duplicada é bloqueada automaticamente.
4. **Linhas**: cadastre manualmente apenas com **fonte oficial** (ex.: SEMOB-DF, ANTT, operadora). Toda linha entra *Aguardando validação*; valide depois de conferir com a fonte. Em **Sentidos e trajeto**, dentro da linha, cadastre a ida e a volta. O trajeto é gerado sozinho pelas viagens reais (pelo menos 3 pelo mesmo caminho); para corrigir, desenhe tocando no mapa, na ordem em que o ônibus passa. Mudar o trajeto de uma linha validada devolve a linha para *Aguardando validação*.

5. **Ocorrências** (administradores, moderadores e fiscais): **Oficializar** transforma um relato em informação oficial (vermelho no mapa); **Resolvida** e **Descartar** retiram o alerta. Quem relatou só é visível aqui, nunca para o público.
6. **Pontos de parada:** cadastrados em Terminais e pontos, com fonte oficial. Sem pontos cadastrados, a contagem de passageiros aguardando não aparece.

7. **Importar GTFS** (Painel → Importar GTFS ou `php artisan onibus:import-gtfs arquivo.zip --source=SEMOB-DF`): traz pontos, terminais, linhas, trajetos, sequência de paradas, calendários e horários. Tudo entra "aguardando validação". Reenviar o mesmo feed atualiza.
8. **Terminais e pontos:** cadastro manual tocando no mapa; aba "Sequência de paradas" define a ordem dos pontos de cada sentido.
9. **Horários das empresas:** `php artisan onibus:import-horarios` cadastra empresas, linhas, tarifas e horários da ANTT para o Entorno. A linha aparece ao passageiro com o aviso "aguardando validação": confira a grade e toque em **Validar** para tirar o aviso. As linhas da **COOPTRO** (entre cidades de Goiás) entram com `php artisan onibus:import-horarios database/data/horarios-cooptro.json`. As **linhas internas do DF** vêm de outro comando, `php artisan onibus:import-df`, que baixa da SEMOB e atualiza linhas, tarifas e horários internos do DF. Rode de novo quando a SEMOB trocar a tabela: horário vencido some do site sozinho.
10. **Horários e feriados:** cole a grade ("05:10 05:40 …") por sentido e calendário, com a fonte; cadastre feriados distritais, municipais e móveis.
11. **Rádio web:** URL oficial do streaming, API Now Playing do AzuraCast e grade de programação (perfil Administrador da rádio).
12. **Convite:** cada empresa tem um código de convite (Empresas); os profissionais o informam no Perfil. Gere um novo se vazar.

### Regras de dados
- **Nunca** cadastrar linha, itinerário ou horário sem fonte. Na dúvida, deixe pendente.
- Dados `DEMO-` são fictícios, existem só fora de produção e aparecem com selo "Demonstração".
- Todas as ações administrativas ficam em `audit_logs` (quem, quando, o quê, IP).

### LGPD
- Exportação: o próprio usuário baixa seus dados em Perfil.
- Exclusão: pedidos ficam com `deletion_requested_at`; a efetivação (anonimização) precisa de procedimento definido com o encarregado de dados — pendência registrada.
- Histórico de posições é apagado automaticamente após `ONIBUS_POSITION_HISTORY_RETENTION_DAYS` (padrão 180 dias).

<!-- fonte: docs/MANUAL_ANUNCIANTE.md -->
## Manual do anunciante e da equipe comercial

### Para o anunciante (comércio local)

1. **Entre com sua conta Google** e toque em **Anuncie conosco** na tela inicial.
2. **Cadastre o negócio:** nome, CPF ou CNPJ, categoria, telefone e e-mail de cobrança. A equipe comercial confere os dados antes de liberar as campanhas.
3. **Crie uma campanha:** escolha um plano (preço, duração e espaços aparecem na tela), dê um nome, escolha a data de início e onde o anúncio vai aparecer.
4. **Adicione as peças:**
   - *Banner*: imagem (JPG, PNG ou WebP até 2 MB) + título.
   - *Card patrocinado*: título e texto curto.
   - *Oferta*: produto e preço no texto.
   - *Cupom*: título + código do cupom (aparece em "Ofertas e cupons").
   - *Patrocínio da rádio*: texto exibido na página da rádio.
5. **Pague** por Pix (QR Code ou copia e cola), boleto ou cartão. Depois da confirmação, a campanha vai para análise.
6. **Acompanhe:** em *Minhas campanhas → Relatório* você vê exibições, cliques e a taxa de clique por dia. Dá para **pausar**, **retomar** e **renovar** (a renovação cria uma cópia que começa no dia seguinte ao fim da atual).

Regras:

- Todo anúncio aparece com a etiqueta **Patrocinado**.
- Anúncios nunca aparecem para motoristas durante a operação.
- O anúncio é mostrado para pessoas da cidade informada no perfil delas. O número de vezes por hora para a mesma pessoa é limitado.
- Conteúdo enganoso, ilegal, de apostas ou ofensivo é recusado.

### Para a equipe comercial

Menu **Admin → Comercial e anúncios** (perfil *Gestor comercial*):

| Aba | O que fazer |
|---|---|
| Resumo | Receita do mês e total, faturas em aberto, anunciantes e campanhas, exibições e taxa de clique dos últimos 30 dias |
| Planos e preços | Criar e editar planos: nome, nível, **preço em reais**, duração, número máximo de cidades, prioridade (peso no sorteio) e espaços incluídos. Nenhum plano existe até ser cadastrado aqui |
| Espaços e AdSense | Ligar/desligar cada espaço, limite de exibições por hora por aparelho e, se quiser, o slot do AdSense usado quando não houver anúncio próprio |
| Anunciantes | Aprovar, recusar ou suspender cadastros. Aprovar dá ao usuário o perfil de anunciante |
| Campanhas | Ver as peças e aprovar ou recusar (com observação, que o anunciante vê). Campanhas aprovadas entram no ar na data de início |
| Faturas | Situação das cobranças. No ambiente de testes aparece **Simular pagamento** |

Rotinas automáticas (a cada hora): campanhas agendadas entram no ar na data de início, campanhas vencidas são encerradas e assinaturas expiradas são marcadas.

### Lojas da Quebrada

Menu **Admin → Lojas da Quebrada**: endereço do Marketplace, destaques manuais (lojas, produtos, ofertas e cupons) e, quando o Marketplace oferecer API, a URL base e a chave. O contrato esperado está em `docs/MARKETPLACE_API.md`.

<!-- fonte: docs/MARKETPLACE_API.md -->
## Integração com o Marketplace Lojas da Quebrada — contrato proposto

> **Status: proposta.** A API do Marketplace ainda não existe ou não foi apresentada. Este documento descreve o que o Ônibus da Quebrada espera consumir. Enquanto ela não estiver disponível, a seção "Lojas da Quebrada" usa os destaques cadastrados à mão no painel (`/admin/marketplace`) e as ofertas dos anunciantes locais.

### Princípios

- O Ônibus da Quebrada **não acessa o banco** do Marketplace. A comunicação é só por API REST com HTTPS.
- Compras, pagamentos e cadastro de lojistas acontecem **no Marketplace**. O app de ônibus só exibe vitrines e leva o usuário até lá.
- Nenhum dado pessoal do passageiro é enviado ao Marketplace. Coordenadas, quando enviadas, são arredondadas a 2 casas decimais (~1 km).
- Se a API falhar ou demorar mais de 5 s, o app usa os destaques manuais sem mostrar erro ao usuário.

### Autenticação

`Authorization: Bearer <chave>` — chave emitida pelo Marketplace para o Ônibus da Quebrada, cadastrada no painel administrativo. Ela fica criptografada no banco e nunca é enviada ao navegador.

### `GET /v1/highlights`

Parâmetros (todos opcionais):

| Parâmetro | Tipo | Descrição |
|---|---|---|
| `lat`, `lng` | número | Posição aproximada (2 casas decimais) para "lojas perto de você" |
| `region` | texto | Sempre `df-entorno` nesta fase |

Resposta `200`:

```json
{
  "products": [
    { "title": "Cesta básica", "subtitle": "Mercadinho do Zé", "image_url": "https://…", "link_url": "https://lojasdaquebrada.com.br/p/123", "price_cents": 8990 }
  ],
  "stores": [
    { "title": "Mercadinho do Zé", "subtitle": "Ceilândia Norte", "image_url": "https://…", "link_url": "https://lojasdaquebrada.com.br/l/zé", "distance_m": 850 }
  ],
  "offers": [
    { "title": "10% em lanches", "subtitle": "Lanchonete X", "link_url": "https://…", "coupon_code": "BUSAO10" }
  ]
}
```

Campos aceitos por item: `title` (até 80), `subtitle` (até 120), `image_url` e `link_url` (somente `https://`), `price_cents` (inteiro), `distance_m` (inteiro), `coupon_code` (até 30), `kind`. Campos desconhecidos são descartados e cada lista é limitada a 20 itens (`MarketplaceClient::sanitize`).

Cache no Ônibus da Quebrada: 10 minutos por região aproximada.

### Contagem de acessos

O app conta, de forma agregada e sem identificar o usuário, quantos toques levaram ao Marketplace (`POST /api/v1/marketplace/click` com `target` = `site`, `featured`, `store` ou `offer`). O total aparece no painel administrativo. Se o Marketplace quiser atribuição, os links podem receber `?utm_source=onibusdaquebrada&utm_medium=app`; o app não acrescenta identificadores.

### Pendências para ativar

1. O Marketplace publicar a API (ou outra equivalente) e emitir a chave.
2. Cadastrar a URL base e a chave em **Admin → Lojas da Quebrada** e marcar "Buscar destaques pela API".
3. Testar em homologação. A integração só deve ser considerada concluída depois desse teste.

# Parte 7 — Sites do ecossistema

<!-- fonte: docs/SITE_CENTRAL.md -->
## Daquebrada — site central (daquebrada.app.br, ADR-087)

O endereço principal do ecossistema mostra todos os serviços da Daquebrada num lugar só e cuida do **login central**.

- **Código:** pasta `hub-web/` (React, Vite e Tailwind, como os outros sites). Porta de desenvolvimento: 5190.
- **Identidade:** a mesma dos outros sites. Amarelo `#FFD500`, preto `#171717`, superfícies no estilo Fluent e a fonte do sistema. A logo, por enquanto, é a da Lojas da Quebrada (`hub-web/public/logo-lojas-da-quebrada.webp`), e o superadmin troca em **Admin → Logo do site** sem publicar de novo.

### Páginas

O visual é institucional: fundo creme, bastante espaço, letras grandes e o amarelo só como destaque. Cada página mostra pouca coisa e leva à próxima.

| Endereço | O que mostra |
|---|---|
| `/` | Apresentação da empresa com a ilustração das 6 áreas em volta da marca, um resumo de **Quem somos** (link para Sobre), as **6 áreas** (cada uma leva à sua página) e o convite para a conta única. |
| `/conheca` | Apresentação do ecossistema (ADR-106): vídeo de abertura, um dia na quebrada, as 6 áreas em abas com vídeo, por onde começar, como criar a conta, histórias de quem usa, compromissos e perguntas. |
| `/sobre` | Missão, como a Daquebrada chegou aqui (começou pelo ônibus e cresceu ouvindo a comunidade) e os valores: feito para a quebrada, informação de verdade, dados da pessoa protegidos, economia local primeiro. Os textos não trazem números nem datas, porque nada disso foi informado. |
| `/servicos` | As 6 áreas em cartões, cada uma com um título, um texto e os serviços que tem, mais o Lojas da Quebrada (marketplace oficial). |
| `/servicos/:area` | Os serviços da área: o que é cada um, o que dá para fazer e o botão **Acessar**, que vira **Entrar conectado** para quem fez login. Na área Informação aparecem também as últimas matérias e o que está tocando na rádio. No fim, links para as outras áreas. |
| `/conta-unica` | Como funciona o login central, em 4 passos, e a parte de segurança. |
| `/conta` | Minha conta: abrir cada serviço já conectado, ver os aparelhos e sites conectados e sair de tudo. |

O cadastro de serviços fica em `hub-web/src/services/catalog.ts`, com os mesmos endereços do `ecosystem.ts` dos outros sites. O rodapé mostra todos os sites com ícone, a partir do mesmo cadastro. Serviço novo no ecossistema: acrescente aqui e na lista fechada do backend (`GoogleAuthController::FRONTS`).

### Vídeos da apresentação (ADR-106)

Em **Admin → Sistema e ajustes → Vídeos da apresentação** (`/admin/apresentacao`, só superadministrador) há 11 espaços: abertura, as 6 áreas, a conta e 3 histórias. Cole o link do YouTube e salve; a página muda na hora. Vídeo "não listado" funciona; "privado" ou com a incorporação desligada, não. O espaço sem vídeo não aparece para o público, e a parte de histórias só existe quando há pelo menos uma.

Regras do texto e dos vídeos: nada de número de usuários sem fonte, promessa de ganho ou depoimento encenado. História só com pessoa real e autorização dela.

O build gera também `dist/conheca.html`, com título e descrição próprios para a prévia do link; o Nginx serve esse arquivo em `/conheca`.

### Login central — como funciona

1. **Entrar no site central.** A pessoa entra com o Google no site central. O pedido vai para `GET /api/v1/auth/google/redirect?app=hub`, o Google devolve para `daquebrada.app.br/auth/retorno` e o código é trocado por um token deste site.
2. **Abrir um serviço já conectado.** Ao tocar em **Entrar conectado**, o site central chama `POST /api/v1/auth/handoff {app}`. O backend:
   - confere o `app` numa **lista fechada** de sites (não aceita URL vinda do navegador; ficam de fora `hub` e o app nativo);
   - gera o mesmo **código de uso único e curta duração** do login Google (`exchange_code_ttl`);
   - registra `identity.handoff` na auditoria;
   - devolve o endereço `https://<site>/auth/retorno?code=…`.
3. **O site de destino troca o código.** Todos os sites já têm a página `/auth/retorno`. Ela troca o código por um token do próprio site, sem nenhuma mudança neles.
4. **Sair de tudo.** `POST /api/v1/auth/logout-all` apaga todos os tokens da pessoa, ou seja, todos os sites e aparelhos, e registra `identity.logout_all`. Cada aparelho também pode ser encerrado em **Minha conta**.

Cada site continua com o próprio token, e o login direto em cada site continua funcionando como antes.

**O que não foi feito:** os sites não leem o login do site central sozinhos, sem clique. O login é guardado separadamente em cada endereço, e fazer isso sem clique exigiria mudar todos os sites. O caminho é o site central: entrar uma vez e abrir os serviços por ele.

### Entrar com Daquebrada em outros sistemas (ADR-090)

Vale para a Lojas da Quebrada (`lojas`) e a Loja na Rua (`lojanarua`). Está desligado até ser testado com cada sistema.

1. O sistema cria `state` e `code_verifier` aleatórios, guarda os dois na sessão da pessoa e abre:
   `https://daquebrada.app.br/auth/conectar?client=lojas&state=…&code_challenge=…&code_challenge_method=S256`
2. A pessoa entra com o Google, se preciso, e na primeira vez confirma o envio do nome e do e-mail.
3. Ela volta ao endereço configurado com `?code=…&state=…`. O sistema precisa conferir se o `state` é o mesmo que guardou.
4. O servidor do sistema chama `POST /api/v1/auth/connect/lojas/token` com `client_secret`, `code` e `code_verifier`. O código vale 60 segundos e uma única vez.
5. A resposta é `{ sub, name, email, email_verified }`. O sistema procura a conta por `sub`. Se não achar e já existir conta com o mesmo e-mail, pede a senha antiga antes de ligar.

Para ligar, no `backend/.env`: `CONNECT_ENABLED=true`, o segredo (`openssl rand -hex 32`, igual no outro sistema) e o endereço de retorno. Depois, `php artisan migrate` e `php artisan config:cache`. Para desligar, `CONNECT_ENABLED=false`. A pessoa desconecta um sistema em **Minha conta**.

### Implantação

1. **DNS:** registro A de `daquebrada.app.br` e de `www.daquebrada.app.br` para a VPS. O certificado TLS precisa incluir os dois (veja `docs/CHECKLIST_VPS.md`).
2. **Backend, no `.env`:** `HUB_FRONTEND_URL=https://daquebrada.app.br`. Isso também libera o CORS. Depois, rode `php artisan config:cache`.
3. **Build do site:**
   ```bash
   cd hub-web
   npm ci
   VITE_API_URL=https://api.daquebrada.app.br/api/v1 npm run build
   ```
4. **Nginx:** os blocos já estão em `infrastructure/nginx/production.conf`. O `www` redireciona para a raiz, e há uma CSP restrita à API.
5. **Testes:**
   ```bash
   php artisan test --filter=HubLogin
   ```

<!-- fonte: docs/RADIO_DA_QUEBRADA.md -->
## Rádio da Quebrada (radio.daquebrada.app.br)

Rádio web com foco no público jovem, usando o **mesmo backend** do Ônibus da Quebrada e o **mesmo design** (tokens, superfícies e botões), em tema escuro com acento rosa.

| Parte | Onde |
|---|---|
| Motor de rádio (playlists, AutoDJ, locutores ao vivo, streaming) | AzuraCast em containers — `infrastructure/azuracast/` |
| Integração e administração | `backend/app/Integrations/AzuraCast`, `Domains/Radio`, painel **Rádio: AzuraCast e salas** |
| Salas de bate-papo | `backend/app/Domains/RadioChat`, canais Reverb públicos `radio.chat.{sala}` |
| Site público | `radio-web/` (React + Vite + Tailwind, porta 5174 em desenvolvimento) |

### Site (radio-web)

- **Início:** player, música e capa no ar, "ao vivo com…", ouvintes, próxima música, tocadas há pouco, salas mais agitadas.
- **Player fixo** em todas as páginas, com reconexão automática e controles na tela de bloqueio (Media Session). Sem autoplay.
- **Programação:** agenda do AzuraCast (playlists e locutores) + grade editorial cadastrada no painel.
- **Pedidos:** busca na biblioteca liberada para pedidos; exige login; 4 pedidos por hora por pessoa.
- **Salas:** leitura livre; para escrever, login Google + apelido + aceite das regras + declaração de idade mínima.
- **Moderação** (`/moderacao` e ações direto na sala) para os perfis *Moderador* e *Administrador da rádio*.
- Login Google pelo mesmo backend (`/auth/google/redirect?app=radio` volta para o site da rádio).
- **Prévia de links (Open Graph):** robôs do WhatsApp, Facebook, X e outros recebem do Nginx uma página da API com título, descrição e imagem de cada página (início, programação, pedidos, salas, regras, privacidade) e de cada sala. Sem "tocando agora" e sem mensagens. Veja `docs/COMPARTILHAMENTO.md`.

### Layout do site e ecossistema Daquebrada

- **Menu lateral** (botão ☰, abre da esquerda para a direita): ouvir ao vivo, Início, Salas de bate-papo, Pedidos, Programação, Reportagens, Promoções, Lojistas, Perfil, Moderação (só moderadores) e os sites do ecossistema: Ônibus da Quebrada, Notícias da Quebrada, Lojas da Quebrada (lojasdaquebrada.com.br) e Anuncie. Acessível: foco preso no menu, Esc fecha, respeita "reduzir movimento". Os endereços ficam em `radio-web/src/ecosystem.ts`.
- **Início** (responsivo, 2 colunas no desktop): player "No ar" + atalhos → banner patrocinado → **Reportagens** (`/news/articles`, links para noticias.daquebrada.app.br) → **Promoções** (`/marketplace`: cupons de anunciantes locais + ofertas do Lojas da Quebrada) → Salas agitadas → **Lojistas da quebrada** (`/ads/list?placement=radio_site_stores` + lojas do Lojas da Quebrada + "Sua loja aqui") → Tocou há pouco + atalhos do ecossistema. Seções sem conteúdo não aparecem. Âncoras: `/#reportagens`, `/#promocoes`, `/#lojistas`.
- **Novos espaços publicitários**: `radio_site_banner` (banner) e `radio_site_stores` (card/oferta/banner). Só anúncios próprios, sempre marcados "Patrocinado"; o site da rádio não carrega AdSense. Em bancos já existentes rode `php artisan db:seed --class=AdvertisingSeeder` e inclua os espaços nos planos comerciais.
- Rodapé com links da rádio, do ecossistema e "Anuncie aqui"; oculto dentro de uma sala de bate-papo.

### Audiência: onde estão os ouvintes

Painel: **Administração → Rádio: audiência** (`/admin/radio/audiencia`; rádio, comercial e superadmin).

- **Onde ouvem**: cada player do ecossistema se identifica — app do Ônibus da Quebrada (web, PWA ou app Android/iOS), site da rádio e portal de notícias (que ganhou player "ouvir enquanto lê"). Mostra também quantos tinham conta logada (só a contagem; quem é não é guardado).
- **Como chegaram**: `utm_source` do link ou o site anterior, reduzido a uma lista (Ônibus, portal, Lojas, Google, WhatsApp, Instagram, Facebook, YouTube, TikTok, X, outros). Use `?utm_source=whatsapp&utm_campaign=nome` nos links divulgados.
- **Ouvindo agora** (atualiza a cada 15 s), audições, horas, tempo médio, pico simultâneo, linha do tempo por hora/dia, aparelho, programa no ar e exportação CSV.
- **Regiões**: só de quem tocou "Pode usar" no aviso da rádio e liberou a localização no navegador. A posição é arredondada no aparelho (~1 km); o servidor guarda só a célula (geohash 6) e o município / região administrativa mais próximos. Áreas com menos de 3 audições não aparecem. A pessoa muda a escolha na página de Privacidade de qualquer um dos três sites.
- **Retenção**: audições detalhadas por 30 dias (`RADIO_AUDIENCE_RAW_RETENTION_DAYS`); agregados ficam. Agendador: `radio-audience:rollup-hours` (hora em hora), `radio-audience:daily` (04:10) e `radio-audience:close-idle` (10 min).
- **Limites honestos**: conta só quem deu play nos nossos players. Quem ouve o stream direto (VLC, apps de rádio, caixas inteligentes) aparece apenas no total de ouvintes do AzuraCast. Regiões administrativas do DF só aparecem depois que o centro (lat/lng) de cada RA for cadastrado; o seed só tem o centro de Brasília e nenhuma coordenada oficial foi inventada.

### Segurança das salas (público jovem)

- Só salas públicas: **não existe mensagem privada**.
- Aparece só o **apelido**; nome, e-mail e foto do Google nunca são enviados ao chat.
- Bloqueio automático de **links, e-mails, telefones/documentos** e convites para outros apps (WhatsApp, Telegram, Instagram, Discord…), além da lista de palavras definida em `RADIO_CHAT_BLOCKED_WORDS`.
- Modo lento por sala, limite de 20 mensagens/min por pessoa e bloqueio de mensagem repetida.
- Denúncia com 8 motivos; 3 denúncias ocultam a mensagem; **"criança/adolescente em risco" oculta na hora** e vai para o topo da fila.
- Moderação: ocultar/restaurar, silenciar (10 min a 7 dias), banir; tudo no registro de auditoria.
- Idade mínima configurável (`RADIO_CHAT_MIN_AGE`, padrão 16). Guardamos só a confirmação, não a data de nascimento.
- Mensagens apagadas após 90 dias.

### Painel administrativo

**Rádio web** (já existia): nome, logo, descrição e grade editorial.

**Rádio: AzuraCast e salas**:

| Aba | O que faz |
|---|---|
| AzuraCast e saúde | Endereço, estação e chave (criptografada); teste de conexão; situação no ar/fora do ar; tocando agora, ouvintes e fila; pular música, iniciar, parar, derrubar locutor, reiniciar estação; histórico de quedas e reinícios |
| Playlists e agenda | Criar/editar playlists (rotação, 1 a cada X músicas/minutos, 1 por hora), ordem, peso, vinheta, liberar para pedidos e **janelas de horário por dia da semana** |
| Locutores ao vivo | Contas de DJ (usuário/senha para BUTT, Mixxx, OBS), horários e "só no horário" |
| Músicas | Navegar pastas, buscar e enviar arquivos (até 50 MB) |
| Salas de bate-papo | Criar, editar, fechar (só moderadores) e desativar salas; modo lento |

### Endpoints

Públicos: `GET /radio-web/now`, `/radio-web/schedule`, `/radio-web/requests`, `/radio-web/chat/rooms`, `/radio-web/chat/rooms/{sala}/messages`, `/radio-web/og/{página?}` e `/radio-web/og/sala/{sala}` (prévia para robôs, HTML).
Com login: `POST /radio-web/requests/{id}`, `GET|PUT /radio-web/chat/me`, `POST /radio-web/chat/rooms/{sala}/messages`, `POST /radio-web/chat/messages/{id}/report`, moderação em `/radio-web/chat/moderation/*`.
Administração: `/admin/radio/azuracast/*` e `/admin/radio/chat-rooms`. Detalhes em `docs/openapi.yaml`.

### Variáveis

Backend: `RADIO_FRONTEND_URL`, `RADIO_RECOVER_AFTER_MINUTES`, `RADIO_RECOVER_COOLDOWN_MINUTES`, `RADIO_UPLOAD_MAX_MB`, `RADIO_CHAT_MIN_AGE`, `RADIO_CHAT_AUTO_HIDE_REPORTS`, `RADIO_CHAT_BLOCKED_WORDS`.
Site: `VITE_API_URL`, `VITE_REVERB_*` (sem Reverb, as salas atualizam a cada 5 s).

### Instalação do site

```bash
cd radio-web && npm install && npm run build   # gera radio-web/dist, servido pelo Nginx (infrastructure/azuracast/nginx-radio.conf)
```

<!-- fonte: docs/NOTICIAS_DA_QUEBRADA.md -->
## Notícias da Quebrada (noticias.daquebrada.app.br)

Portal de jornalismo local do DF e Entorno. Usa a **mesma API e o mesmo login** do Ônibus e da Rádio da Quebrada e o mesmo design, em tema claro para leitura longa.

| Parte | Onde |
|---|---|
| Site público | `news-web/` (React + Vite + Tailwind, porta 5175 em desenvolvimento) |
| Redação | Painel administrativo → **Notícias: redação** |
| Backend | `app/Domains/News`, `Http/Controllers/Api/V1/News`, `Admin/NewsAdminController` |

### Site

- **Capa:** faixa "Urgente" (plantão), **carrossel de destaques** logo abaixo do menu, **faixa de vídeos** (assiste ali mesmo; tocar em outro vídeo da lista troca o player), últimas, um bloco por editoria, mais lidas (últimos 2 dias), "Trânsito agora" (ocorrências do Ônibus da Quebrada) e "No ar" da Rádio da Quebrada.
- **Matéria:** editoria, região, assinatura, data de publicação e de atualização, tempo de leitura, capa com legenda e crédito, fonte, tags, **errata pública com data**, "Leia também" e compartilhamento (WhatsApp, copiar link e compartilhar do celular).
- **Editorias, busca, tags e página de vídeos** (`/videos`) com paginação.

### Layout do portal (motor de capa inspirado nos grandes portais)

Identidade própria (amarelo #FFD500, preto e branco da Daquebrada); só a organização da capa segue o modelo dos grandes portais de notícias. Nenhum elemento visual, marca ou texto de terceiros é usado.

- **Cabeçalho**: faixa amarela com botão MENU à esquerda, logo ao centro, "Sua quebrada" e busca à direita; abaixo, abas de editorias roláveis (Capa, Últimas, Vídeos e editorias ativas).
- **Menu lateral** (abre da esquerda para a direita): busca, Capa, Últimas, Vídeos, Envie sua pauta, editorias com a cor de cada uma, "Sua quebrada" (escolha da cidade) e o ecossistema Daquebrada (Ônibus da Quebrada, Rádio da Quebrada, Lojas da Quebrada, Anuncie). Endereços em `news-web/src/ecosystem.ts`.
- **Capa**: Urgente → bloco de destaques (carrossel + 2 manchetes laterais com **chamadas relacionadas**, ou a linha do tempo "Agora" quando há poucos destaques) → Sua quebrada → banner → **feed** de posts (chapéu, título, resumo, foto à direita, "Há X h — Em cidade") com botão **Veja mais** e blocos intercalados: vídeos depois do 4º post e uma editoria a cada 5 posts a partir do 9º (as editorias ainda não alcançadas aparecem logo abaixo do feed) → coluna com Mais lidas, Rádio, Trânsito e pauta.
- **Chamadas relacionadas**: `GET /news/home` → `featured[].related` (até 2 matérias da mesma editoria dos últimos 10 dias, sem repetir destaques).
- **Sua quebrada**: cidade guardada só no navegador (`ndq-region`); página `/regiao/:id` usa `GET /news/articles?municipality_id=`.
- **Novas rotas**: `/ultimas`, `/regiao/:id`. Editoria, vídeos e busca também viraram feed com "Veja mais".
- **Matéria**: título grande, linha fina, assinatura e "Atualizado há", barra de progresso de leitura, texto em coluna de leitura, "Veja também" e feed de últimas no fim.
- **Publicidade**: espaços `news_banner` (banner) e `news_feed` (card patrocinado a cada 6 posts), só anúncios próprios, sempre identificados; o portal não carrega AdSense. Em bancos existentes rode `php artisan db:seed --class=AdvertisingSeeder` e inclua os espaços nos planos.

### Vídeos (YouTube e Facebook)

- Na redação, escolha o formato **Vídeo** e cole o **link** ou o **código `<iframe>`** do YouTube ou do Facebook. Aceita: `youtube.com/watch`, `youtu.be`, `/shorts/`, `/live/`, `/embed/`; Facebook `/{página}/videos/{id}`, `/watch/?v=`, `/reel/` e `/share/v/`. A prévia aparece na hora.
- Para colocar vídeos **no meio do texto**, use o botão de vídeo da barra: o link fica sozinho num parágrafo e o site mostra o player ali.
- O sistema **nunca guarda nem publica o HTML colado**: extrai só o ID (YouTube) ou o endereço do vídeo (Facebook) e monta o player a partir de domínios fixos (`youtube-nocookie.com` e o plugin oficial do Facebook). Domínios fora da lista são recusados.
- O player só carrega o YouTube/Facebook quando o leitor toca no play (página mais leve e sem cookies de terceiros antes disso).
- Vídeo do YouTube sem capa usa a miniatura do próprio vídeo (na capa, no carrossel e na prévia das redes). O Facebook não fornece miniatura: envie uma capa. Vídeos do Facebook precisam ser **públicos** para tocar fora do Facebook.
- Marque **"Transmissão ao vivo"** para o selo "Ao vivo" (lives do YouTube usam o mesmo link).

### Carrossel de destaques

- Mostra as matérias marcadas como **Destaque** (texto ou vídeo), na ordem da **posição no carrossel** definida pelo editor e depois pela data; se houver menos de 3, completa com as mais recentes que têm imagem. Até 8 slides.
- Troca sozinho a cada 6,5 s e pausa ao passar o mouse, focar com o teclado ou trocar de aba; tem botão de pausa, setas, indicadores, teclado (← →) e deslizar com o dedo. Quem pede "menos movimento" no aparelho não tem troca automática.
- Formato 4:5 no celular, 16:9 no tablet e 21:9 no computador.
- **Envie sua pauta:** exige login; só a redação vê. O e-mail do leitor só aparece para os jornalistas se ele autorizar contato.
- **Expediente e política editorial** e **Privacidade** (textos para revisão jurídica).
- **RSS** em `https://api.daquebrada.app.br/api/v1/news/feed.xml` (também em `/rss` no portal).
- **Prévia no WhatsApp e redes sociais:** o Nginx encaminha robôs de prévia de `/materia/{slug}`, `/editoria/{slug}` e das demais páginas (vídeos, últimas, estados/cidades, nacional, busca, expediente, pauta, privacidade) para uma página da API com as tags Open Graph e X/Twitter. Leitores recebem o site normal. A capa vai como JPEG 1200×630 (WebP não aparece no WhatsApp); matéria sem capa usa a imagem padrão do portal. Veja `docs/COMPARTILHAMENTO.md`.

### Redação (fluxo editorial)

| Papel | Pode |
|---|---|
| **Repórter** (`news_reporter`) | Escrever rascunhos, enviar capa e imagens, mandar para revisão, ver as próprias matérias e as publicadas, ver pautas |
| **Editor** (`news_editor`) | Tudo do repórter + editar qualquer matéria, publicar agora ou agendar, devolver com observação, arquivar, marcar destaque, plantão e patrocinado, registrar errata, gerenciar editorias |

Rascunho → Em revisão → Publicada (ou Agendada) → Arquivada. Matéria publicada só é alterada por editor, e o endereço (`/materia/...`) não muda depois da primeira publicação, para não quebrar links compartilhados. Publicada não pode ser excluída, só arquivada. O plantão sai sozinho após 12 horas. Tudo fica no registro de auditoria.

O texto usa Markdown simples (barra de formatação com prévia): intertítulos, negrito, itálico, citação, listas, links e imagens. Não aceita HTML: o site monta o texto sem executar nada que venha da matéria.

Editorias iniciais (editáveis): Quebrada, Mobilidade, Cidade e serviços, Segurança, Trabalho e renda, Cultura, Esporte, Opinião. **Nenhuma matéria vem pronta.**

### Endpoints

Públicos: `GET /news/home`, `/news/categories`, `/news/articles`, `/news/articles/{slug}`, `POST /news/articles/{slug}/view`, `GET /news/feed.xml`, `/news/og/{slug}`, `/news/og/editoria/{slug}`, `/news/og/pagina/{página}/{uf?}/{id?}`.
Com login: `POST /news/tips`.
Redação: `/admin/news/articles` (+ `submit`, `publish`, `unpublish`, `cover`), `/admin/news/images`, `/admin/news/categories`, `/admin/news/tips`.

### Instalação

```bash
cd news-web && npm install && npm run build   # VITE_API_URL=https://api.daquebrada.app.br/api/v1
```
O Nginx (`infrastructure/nginx/production.conf`) serve `news-web/dist` em `noticias.daquebrada.app.br`.

<!-- fonte: docs/IMOVEIS_DA_QUEBRADA.md -->
## Imóveis da Quebrada — imoveis.daquebrada.app.br

Portal de imóveis (venda e aluguel) do DF e Entorno, no mesmo visual da Daquebrada (amarelo, preto e branco) e com a organização dos grandes portais de imóveis: busca por finalidade, tipo e lugar, filtros completos, lista + mapa com etiquetas de preço, página do imóvel com galeria, contato e anúncios parecidos. Nenhum elemento visual, marca ou texto de terceiros foi usado.

> O endereço usado é **imoveis.daquebrada.app.br** (sem acento). Domínios com acento existem, mas viram `xn--…` e confundem as pessoas; se quiser, `imóveis.daquebrada.app.br` pode só redirecionar para ele.

### Para quem procura

- **Busca**: Comprar/Alugar, tipo, cidade ou região administrativa (com sugestões), texto livre.
- **Filtros**: preço mínimo/máximo, quartos, banheiros e vagas mínimos, área, mobiliado, pets, financiamento, só com fotos e comodidades. Tudo na URL: dá para compartilhar uma busca.
- **Ordenação**: relevância (destaques primeiro), mais recentes, menor/maior preço, maior área.
- **Mapa**: etiquetas de preço, realce ao passar o mouse no cartão, "Buscar nesta área".
- **Imóvel**: galeria em mosaico + tela cheia (teclado e toque), custos (aluguel + condomínio + IPTU/12 = total por mês), características, comodidades, mapa (exato ou área aproximada de 300 m), anunciante com selo de CRECI conferido, contato por formulário e WhatsApp, compartilhar, favoritar, denunciar, parecidos na região.
- **Favoritos** com a mesma conta Google dos outros sites, **Messenger** da Daquebrada, **dicas contra golpes**.

### Para quem anuncia (`/anunciar`, `/painel`)

- Cadastro como **proprietário**, **corretor** ou **imobiliária** (CRECI obrigatório para os dois últimos; a moderação confere e libera o selo).
- Editor em etapas: imóvel, valores, endereço com marcação no mapa (e opção de mostrar ou não o endereço), título/descrição e fotos.
- Ciclo: rascunho → **análise** → no ar por 60 dias → renovar, pausar, marcar como vendido/alugado. Mudar só preço/condomínio/IPTU mantém no ar; mudar conteúdo ou fotos volta para análise.
- Contatos recebidos no painel (com WhatsApp/ligar/e-mail) e contagem de cliques no WhatsApp. O telefone do anunciante nunca aparece na página: só abre a conversa quando alguém toca no botão.

### Banco de fotos em WebP

1. No celular/computador, antes de enviar, a foto é reduzida para no máximo 2560 px (JPEG 90%). Isso também resolve HEIC do iPhone no Safari.
2. O servidor guarda o arquivo só até converter (fila `media`) e gera **WebP em 480, 960 e 1600 px** (lado maior; nunca amplia), qualidade 82, com a rotação EXIF corrigida, **sem metadados** (inclusive GPS da câmera) e uma miniatura borrada de ~200 bytes para a página não "pular".
3. O original é apagado. As versões vão para o disco público com nome UUID e `Cache-Control: public, max-age=31536000, immutable`; o Nginx serve direto, sem passar pelo PHP.
4. O site usa `srcset`/`sizes`: o celular baixa 480 ou 960 px, o computador 1600 px.

Teste real feito aqui com uma foto de 4000×3000 px (JPEG de 7 MB): WebP de 12 KB (480), 67 KB (960) e 301 KB (1600) — cerca de 95% menos dados que o original, em ~1 s. Foto menor que 600 px no menor lado é recusada com mensagem clara.

Comandos:

```bash
php artisan imoveis:webp --stats        # quanto o WebP economizou
php artisan imoveis:webp --pending      # converte fotos paradas na fila (também roda a cada 10 min)
php artisan imoveis:webp --reencode     # refaz as versões (mudou qualidade/tamanhos)
php artisan media:webp news/covers                 # simula converter imagens antigas (ex.: capas de notícias)
php artisan media:webp news/covers --apply --news  # converte e atualiza as matérias
```

Requisitos: extensão **GD com WebP** (`php -r 'var_dump(gd_info()["WebP Support"]);'`) e **exif** no PHP; worker da fila `media` (Horizon). Configuração em `config/onibus.php → realestate` (`REALESTATE_PHOTO_DISK`, `REALESTATE_WEBP_QUALITY`).

### Moderação (Administração → Imóveis: moderação)

Aprovar, recusar (com motivo que o anunciante vê), tirar do ar, destaque por 7/15/30 dias (sem cobrança automática: o valor comercial vem do painel comercial), conferir CRECI, suspender anunciante (pausa todos os anúncios) e tratar denúncias. Moderador, comercial e superadmin.

### Compartilhamento

`og-image.png` no mesmo padrão dos outros sites. Links `/imovel/...-{id}` abertos por robôs de redes sociais recebem `GET /api/v1/imoveis/og/{id}` (foto de capa, preço, quartos, área e bairro), via `map $http_user_agent` no Nginx, igual ao portal de notícias.

<!-- fonte: docs/GAMBIRAS_DA_QUEBRADA.md -->
## Gambiras da Quebrada — gambiras.daquebrada.app.br

Classificados do ecossistema Daquebrada no estilo dos grandes sites de classificados, com a identidade da marca (amarelo, preto e branco). "Gambira" é troca: aqui dá para **vender**, fazer **gambira** (trocar), **doar** ("desapega") e oferecer **serviços da quebrada**.

> Endereço usado: **gambiras.daquebrada.app.br** (o domínio da Daquebrada é `.app.br`; se vocês tiverem também `daquebrada.com.br`, ele pode redirecionar para cá). O endereço é configurável em `GAMBIRAS_FRONTEND_URL`.

### O que NÃO entra

- **Veículos** (carro, moto, caminhão…): vão no Carangos da Quebrada (`carangos-web/`, ver `docs/CARANGOS_DA_QUEBRADA.md`); a mensagem de recusa aponta para lá. Peças, capacetes e acessórios podem.
- **Imóveis**: vão para o **Imóveis da Quebrada**; a mensagem de recusa já leva o link.
- **Proibidos**: armas, munição, simulacros, drogas, remédios controlados, anabolizantes, venda de animais (adoção pode, como doação), documentos, contas, cartões, chips, seguidores, falsificados/réplicas/sem procedência.

A checagem fica em `app/Domains/Gambiras/Support/ListingRules.php` (palavras inteiras, sem acento) e roda ao criar e ao editar. As listas devem ser ajustadas pela moderação com o uso real.

### Diferenciais

- **Gambira de verdade**: o anúncio diz o que a pessoa "topa receber"; no chat, quem se interessa toca em **Propor gambira** e oferece um anúncio seu. O anunciante aceita ou recusa com um toque.
- **Proposta de preço** no chat, com aceitar/recusar.
- **Ponto de encontro seguro**: cada anúncio sugere os **terminais de ônibus oficiais (validados)** mais perto, com link "Como chegar" para o Ônibus da Quebrada. Nenhum terminal é inventado: sem dado validado, a seção não aparece.
- **Selo de confiança**: nota (1–5), negócios fechados, tempo de casa e aviso de "conta nova".
- **Negócio fechado → avaliação**: o anunciante marca "fechei com esta pessoa"; o anúncio sai do ar e os dois podem se avaliar.
- **Subir anúncio** grátis a cada 7 dias; anúncio fica 30 dias.
- **Desapega** (doações) e **Serviços da quebrada** com vitrines próprias na capa.
- Fotos em **WebP** (320/640/1280 px), sem metadados, reduzidas no celular antes do envio.
- Localização sempre **aproximada** (~500 m); o ponto marcado é arredondado antes de salvar.

### Segurança

- Só **maiores de 18** (declaração no perfil) anunciam e conversam.
- Anúncios com **sinais de golpe** (Pix antecipado, "envio após pagamento", link externo), **valor acima de R$ 5.000** ou **conta nova com valor acima de R$ 1.000** vão para **análise** antes de publicar.
- Toda conversa começa com um aviso automático de segurança.
- Chat criptografado no banco; **bloqueio** vale no ecossistema todo; **denúncia** de conversa leva à moderação só as últimas 25 mensagens.
- Limites: 15 anúncios novos/dia, 60 ativos, 40 conversas novas/dia, 20 mensagens/min.
- Moderação em **Administração → Gambiras: moderação**: fila de análise, denúncias (golpe e proibidos primeiro), tirar do ar, suspender/reativar conta (suspensão tira todos os anúncios).

### Telas (`gambiras-web/`)

Capa (busca, categorias, gambiras da semana, desapega, serviços, recém-chegados, "como funciona"), busca e categorias com filtros na URL, página do anúncio, perfil público com avaliações, chat (lista + conversa), meus anúncios, editor com fotos, favoritos, regras, segurança, privacidade. Menu lateral do ecossistema e Messenger, como nos outros sites.

### API

Público: `GET /gambiras/catalog|home|search|{id}|sellers/{id}|og/{id}`, `POST /gambiras/{id}/report`.
Logado: `/gambiras/me/profile|listings|chats|favorites` (ver `docs/openapi.yaml`).
Moderação: `/admin/gambiras/queue|listings/{id}/decide|reports|users/{id}/ban`.

<!-- fonte: docs/CARANGOS_DA_QUEBRADA.md -->
## Carangos da Quebrada

Portal de compra e venda de **carros, motos, caminhões e utilitários** do DF e Entorno, em `carangos.daquebrada.app.br`. O frontend fica em `carangos-web/`, usa a mesma API e segue o layout da Daquebrada.

> **Domínio.** O pedido citou `carangos.daquebrada.com.br`. Para seguir os outros sites, a estrutura usa `carangos.daquebrada.app.br`. Se o domínio for outro, troque `CARANGOS_FRONTEND_URL` e o `server_name` do Nginx.

> **Situação.** Nada foi executado. Não houve `composer`, `npm`, migração ou testes. Só foram feitas verificações locais de sintaxe (`php -l`), tipos (`tsc` sem dependências), imports e a validação das regras de conteúdo num teste isolado.

### O que tem (inspirado nos grandes portais de veículos)

- **Busca completa:**
  - por marca, modelo, ano, preço, quilometragem, câmbio, combustível, carroceria, cor, itens e cidade/RA;
  - filtros de revenda ou particular, aceita troca e facilita financiamento;
  - os filtros ficam na URL (link compartilhável), com contagens por marca e por tipo;
  - ordenação por relevância, data, preço, km ou ano.
- **Capa:**
  - busca rápida com abas Carros e Motos;
  - atalhos para as marcas mais buscadas, por carroceria e por faixa de preço;
  - vitrines de destaques, recém-chegados, motos e mais em conta;
  - lista de revendas e chamada para vender.
- **Página do veículo:**
  - galeria e ficha técnica;
  - itens e histórico (com avisos claros para leilão, sinistro e alienação);
  - descrição e, quando o anunciante escolheu a versão, o valor de referência da FIPE com a diferença em %;
  - área aproximada (só para particular), terminal de ônibus validado para o primeiro encontro e simulador de financiamento;
  - contato, denúncia e veículos parecidos.
- **Contato:**
  - **WhatsApp sem expor o número**: o link é gerado só no clique, com a mensagem pronta;
  - formulário com **proposta de valor**, **veículo na troca** e **quero financiar**;
  - os contatos chegam no painel em tempo real, pelo mesmo evento do Messenger.
- **Comparar** até 3 veículos lado a lado. A lista fica só no navegador.
- **Revendas:**
  - CNPJ validado no dígito e **conferido pela moderação**;
  - depois disso a loja ganha selo, página própria com estoque, endereço e horário, 0 km e limite maior de anúncios.
- **Painel do anunciante:** cadastro, veículos (rascunho, publicar, pausar, renovar, vendi, apagar), fotos e contatos recebidos.
- **Tabela FIPE:** página de consulta. Preço por marca, modelo e ano, com o mês de referência (ver abaixo).
- **Simulador de financiamento** pela Tabela Price, calculado no navegador.
- **Páginas de ajuda:** compra segura (checklist, golpe do intermediário, vistoria cautelar), regras e privacidade.

### Regras de conteúdo e segurança

- **Quem pode anunciar:** só maiores de 18 anos, por declaração. Particular pode ter até 5 veículos ativos. Revenda conferida tem limite configurável.
- **Proibido:** veículo sem documento, clonado ("dublê"), roubado, ou com chassi/motor adulterado. Esses anúncios são recusados com explicação.
- **Histórico:**
  - se o texto falar em leilão ou sinistro, o item correspondente precisa estar marcado no histórico;
  - frases como "não é de leilão" e "sem sinistro" não disparam essa regra;
  - a página sempre informa que o histórico é **declarado pelo anunciante**.
- **Análise antes de ir ao ar** (o anúncio vai para a fila da moderação) quando há:
  - primeiro anúncio da conta;
  - frases típicas de golpe (Pix antecipado, "estou viajando", intermediário…);
  - telefone ou link no texto;
  - preço abaixo de 60% da **mediana de anúncios parecidos no próprio portal** (mesma marca, modelo e ano ±1, com pelo menos 5 anúncios). Não é dado oficial, serve só como alarme;
  - conta nova com preço abaixo de 80% dessa mediana;
  - **mesma placa** anunciada por outra pessoa.
- **Placa:**
  - fica criptografada, com um hash HMAC para achar duplicados;
  - a página mostra **só o último número**;
  - só o dono vê a placa completa no painel.
- **Fotos e localização:**
  - mínimo de 3 fotos para publicar e até 20;
  - as fotos viram WebP 400/800/1600, sem metadados nem GPS;
  - a localização de particular é arredondada e aparece como área de ~800 m;
  - revenda mostra o endereço da loja.
- **Destaque:** o prazo é definido no painel. **Valores comerciais ficam no banco, nunca no código.**

### Tabela FIPE

A FIPE não tem API oficial. `FipeClient` usa a **Fipe API v2** (`https://fipe.parallelum.com.br/api/v2`), serviço de terceiros, testada com dados reais em 24/12/2026.

- **Onde aparece:** página `/tabela-fipe`; no formulário do anúncio, a pessoa escolhe marca, modelo, versão e ano-modelo nas listas e o anúncio guarda `fipe_code` + `fipe_year` (ano e combustível, ex.: `2020-5`; `32000-5` é 0 km); na página do veículo, o valor do mês e a diferença em %.
- **Modelos por lista:** a FIPE lista versões ("COMPASS LIMITED 2.0 4x2 Flex"), não modelos. `Support/VehicleModels` separa em modelo ("Compass") e versão, e liga a marca do portal à da FIPE. `GET /carangos/models?brand=jeep&type=car` devolve a lista com o número de anúncios (`versions=1` traz as versões). Modelo com nome de duas palavras que saiu cortado: incluir em `PHRASES` e no `VehicleModelsTest`. FIPE desligada ou sem resposta: a busca lista só os modelos anunciados e o anúncio aceita digitar.
- **Cartões, comparador e painel do vendedor:** mostram o valor FIPE do mês e quanto o preço está acima ou abaixo. O valor fica guardado no anúncio (`fipe_price_cents`, `fipe_month`): a busca nunca consulta o provedor. É gravado ao salvar o anúncio, e o agendador (`carangos:fipe`, de hora em hora) troca quando sai a tabela do mês. Anúncio sem versão escolhida não mostra FIPE.
- **Mês de referência:** o provedor guarda cada endereço por até 24 dias. Por isso todo pedido leva `reference=<código do mês>` e a lista de meses leva o dia (`d=AAAAMMDD`). Não tirar isso: o preço do mês passado passaria por atual.
- **Cache próprio:** a resposta vale até sair a referência seguinte (conferida a cada 6 horas).
- **Limites do provedor:** 500 consultas por dia sem token, 1.000 com o token gratuito (fipe.api.br). O teto próprio (`FIPE_DAILY_LIMIT`) para antes: 480 ou 950.
- **Falha:** as consultas param por 2 minutos (30 se o provedor avisar excesso) e vale a última resposta guardada, que mostra o próprio mês de referência. Sem nada guardado, o site não mostra valor. Nenhum preço é inventado.
- **Dúvida de combustível:** anúncio só com o código e mais de um combustível no ano usa o combustível declarado; se ainda houver dúvida, não mostra valor.
- **Fora do escopo:** consulta por placa (o provedor trata como experimental e a placa é dado sensível aqui) e histórico de preços.
- **Desligar:** `FIPE_ENABLED=false`.

### Financiamento

O simulador **não sugere taxa de juros**: quem simula informa a taxa que o banco ofereceu. A página explica que é só uma estimativa e que não inclui IOF, tarifas e seguros (comparar pelo CET).

### Configuração

| Variável | Padrão | Uso |
|---|---|---|
| `CARANGOS_FRONTEND_URL` | `http://127.0.0.1:5178` | CORS, retorno do login Google (`?app=carangos`), links |
| `CARANGOS_LISTING_DAYS` | 60 | dias no ar (renovável a partir de 7 dias antes) |
| `CARANGOS_LISTINGS_PER_DAY` | 10 | anúncios criados por dia por conta |
| `CARANGOS_ACTIVE_PRIVATE` / `CARANGOS_ACTIVE_DEALER` | 5 / 300 | veículos ativos |
| `FIPE_ENABLED` | true | liga ou desliga a Tabela FIPE |
| `FIPE_API_URL` / `FIPE_API_TOKEN` | vazio (usa a Fipe API v2, sem token) | provedor e token gratuito, se precisar de mais consultas |
| `FIPE_DAILY_LIMIT` | 480 sem token, 950 com token | teto diário de consultas ao provedor |

Fotos usam o mesmo disco e qualidade do Imóveis (`REALESTATE_PHOTO_DISK`, `REALESTATE_WEBP_QUALITY`) e a fila `media`. O agendador expira anúncios de hora em hora (`carangos:expire`).

### Rotas

- Públicas: `/api/v1/carangos/*`
- Do anunciante: `/api/v1/carangos/me/*`, com login
- Moderação: `/api/v1/admin/carangos/*`. Acesso para moderador, gestor comercial e superadmin.

A lista completa está em `docs/openapi.yaml`. No painel, a moderação fica em **Administração → Carangos: moderação**: revendas aguardando CNPJ, fila de análise com mediana e placa repetida, recusar com motivo, destaque, suspender anunciante e denúncias.

### Para colocar no ar

1. Confirme o domínio e crie o DNS. Inclua o nome no certificado: a linha do `certbot` está no Nginx.
2. Defina `CARANGOS_FRONTEND_URL` no backend.
3. Rode `php artisan migrate` (migração 000028) e `php artisan db:seed --class=CarangosSeeder` (marcas; revise a lista).
4. Em `carangos-web/`, rode `npm install` e `npm run build`. Configure `VITE_API_URL` e, se quiser, o mapa e o Reverb, como nos outros sites.
5. Para o primeiro encontro aparecer na página, valide os terminais no painel.
6. Defina quem confere CNPJ de revendas e modera a fila.
7. Peça ao jurídico para revisar as regras, a privacidade e a responsabilidade sobre o histórico declarado.
8. Rode `php artisan test --filter=CarangosTest`.

### Agenda dos Antigos (feed de eventos de carros antigos)

Em `/antigos`: encontros, exposições, passeios/comboios, feiras e concursos de carros e motos antigos.

- **Agenda** por data (próximos, este fim de semana, 30 dias, já aconteceram), agrupada por mês, com filtros de cidade, tema (Fusca/VW a ar, Opala, americanos, motos…), tipo e "só grátis". Aba **Novidades**: eventos recém-divulgados e posts dos organizadores, do mais novo para o mais antigo.
- **Página do evento:** cartaz/fotos, data, lugar com mapa e "Como chegar", entrada, se aceita expositores, organizador com link oficial, linha do tempo de novidades, **Vou** (e "vou levar meu antigo para expor"), **Salvar na agenda** (.ics), compartilhar (com prévia Open Graph) e denúncia.
- **Divulgar** (`/antigos/divulgar`, com login): todo evento novo passa pela moderação. Depois de publicado, o organizador posta novidades; mudar data ou local vira aviso automático; mudar o texto volta para a moderação; cancelar mantém o evento visível com o aviso. Quem marcou "Vou" recebe tudo em tempo real (com o Reverb ligado).
- **Regras:** racha, "pega" e manobra em via pública são recusados (crime); link só no campo do perfil oficial (https). Até 5 eventos por dia por pessoa.
- **Onde mais aparece:** aba no topo do site, menu lateral, seção "Próximos encontros de antigos" na capa, "Meus eventos" no painel e moderação em Administração → Carangos.

### Fora do escopo

- **Peças e acessórios** vão no Gambiras da Quebrada (que agora aponta veículos para o Carangos).
- **Imóveis** vão no Imóveis da Quebrada.
- Ainda não existem:
  - chat próprio (o contato é por formulário e WhatsApp);
  - consulta automática de débitos ou de placa (depende de serviço contratado);
  - laudo cautelar integrado;
  - planos pagos para revendas.

<!-- fonte: docs/CULTURA_DA_QUEBRADA.md -->
## Cultura da Quebrada

Rede social da cultura independente do DF e Entorno, em `cultura.daquebrada.app.br`. Reúne bandas, músicos, cantores, compositores, DJs, MCs, produtores, coletivos, artesãos, artistas plásticos, grafiteiros, fotógrafos, dança, poesia/slam e teatro/circo. O site fica em `cultura-web/`, usa a mesma API e o layout da Daquebrada.

> **Situação.** Nada foi executado. Não houve `composer`, `npm`, migração ou testes. Foram feitas só verificações locais: sintaxe (`php -l`), tipos (`tsc` sem dependências) e imports. As regras de links e players foram testadas num script isolado.

### Quem pode o quê

| | Visitante | Participante 16–17 | Participante 18+ |
|---|---|---|---|
| Ver perfis, agenda, grupos abertos e publicações | ✓ | ✓ | ✓ |
| Seguir, curtir, comentar, entrar em grupos, publicar | | ✓ | ✓ |
| Perfil de artista com links e player | | ✓ | ✓ |
| Mostrar cachê e receber pedido de show | | | ✓ |
| Pedir orçamento de show | | | ✓ |
| Montar projeto de edital e pedir assessoria | | | ✓ |

A idade é por faixa declarada (16–17 ou 18+), sem data de nascimento. A faixa só pode subir.

### Busca por perfil cultural e lugar

O catálogo (`/artistas`) filtra em cascata: **Segmento cultural › Atuação › Estado › Cidade › Região**. Por exemplo: Música › Músico(a) › Goiás › Valparaíso de Goiás, ou Artes Visuais › Artista plástico(a) › Distrito Federal › Brasília › Ceilândia.

- **Segmento cultural:** usa os valores da lista "Segmento cultural da atividade" do padrão de dados da Política Nacional Aldir Blanc (MinC/SNIIC), com a mesma redação. A lista vai de Arquitetura, Design, Moda e Serviços Criativos até Teatro, passando por Artesanato, Capoeira, Culturas Indígenas, Culturas Tradicionais de Matriz Africana, Hip-Hop, Patrimônio Cultural Imaterial e Áreas Técnicas da Cultura.
- **Atuação:** cerca de 50 ocupações (músico, artesão, artista plástico, mestre de cultura popular, quadrilha junina, produtor cultural, técnico de som…), agrupadas pelos segmentos. Essa lista é da Daquebrada; o padrão de dados da PNAB não traz lista fixa de ocupações.
- **No perfil:** o agente escolhe a atuação principal e até 4 segmentos (o primeiro é o principal) e 4 atuações extras. A busca encontra a pessoa por qualquer um deles.
- **Contagens:** cada lista mostra só opções com perfis e a quantidade, já considerando as outras escolhas (`GET /cultura/artists/facets`). Trocar uma etapa limpa as que dependem dela. Os filtros ficam no endereço da página, que pode ser compartilhado.
- **Estados e cidades (IBGE):** a lista vem da API oficial de Localidades do IBGE, importada pelo comando `php artisan geo:ibge` (27 UFs com região e todos os municípios com o código de 7 dígitos). O filtro mostra todos os estados e, escolhido o estado, todas as cidades dele (com busca sem acento); quem tem perfis aparece primeiro, com a quantidade. Perfil, cadastro na rede, show e pedido de orçamento usam o mesmo seletor Estado › Cidade (`GET /geo/states` e `GET /geo/states/{UF}/municipalities?q=`). Enquanto o importador não rodar, só aparecem o DF (com as RAs) e o Entorno que já estão no banco.
- **Agenda de shows:** também filtra por segmento, estado e cidade.
- **Projetos de incentivo:** a área usa os mesmos segmentos.

### Currículo do perfil (estilo LinkedIn)

O perfil público mostra, além do "Sobre", do player e do mural:

- **Destaques** no topo: quantos prêmios, editais conquistados, diplomas, certificados e atividades.
- **Trajetória:** linha do tempo de atividades (show, turnê, exposição, festival, projeto, oficina dada, residência, gravação, publicação, produção/curadoria, trabalho/cargo, grupo/coletivo, ação social), com função, onde/com quem, cidade (IBGE), período no formato "mar 2019 – atual · 5 anos e 9 meses", descrição e link. As atuais vêm primeiro.
- **Formação acadêmica** (diplomas com nível), **Cursos e certificados**, **Prêmios e reconhecimentos** (inclui títulos como Mestre da Cultura) e **Editais e fomentos conquistados**, cada item com instituição, data, colocação ou carga horária, código de validação, link do comprovante e foto do documento (ampliável).
- **Selo "Conferido pela equipe"**: os itens são informados pelo agente; moderação ou assessoria marcam como conferido (Administração → Cultura: moderação → Perfis → Formação e prêmios) depois de ver a foto, o código na instituição ou o link oficial. Se o agente mudar título, instituição, ano, nível, código ou link de um item conferido, o selo sai.
- **Links** de comprovante e de atividade: só sites oficiais (`gov.br`, `edu.br`, `leg.br`, `jus.br`, `mp.br`, `def.br`, `ebc.com.br`), domínios extras que a equipe incluir em `CULTURA_RESUME_EXTRA_HOSTS` (ex.: universidades com domínio próprio, como `unb.br`) ou as plataformas da lista fechada. Para outros sites, use o código de validação ou a foto. Links soltos nos textos são recusados.
- **Foto do documento** passa pelo mesmo WebP sem metadados; o painel avisa para cobrir CPF, RG, endereço e assinatura, porque a foto fica pública.
- Editor em **Painel → Currículo** (`/painel/curriculo`), com ordem ajustável e prévia de como fica no perfil. Limites: 80 itens de formação/prêmios e 120 atividades.

### Compartilhamento (Open Graph para Facebook e WhatsApp)

- Quando alguém cola o link do perfil (`/@nome`), de uma publicação (`/post/123`) ou de um grupo (`/grupos/nome`) no WhatsApp, Facebook, LinkedIn, X ou Telegram, o Nginx reconhece o robô da rede e entrega uma página só com as metatags (`/api/v1/cultura/og/…`); as pessoas continuam indo para o app.
- **Perfil:** cartão próprio em **JPEG 1200×630** (proporção da prévia grande do Facebook e do WhatsApp), com foto em círculo (ou iniciais), segmento, nome, atuação e gêneros, cidade/RA, selo de verificado e os destaques (Aceita show, prêmios, editais, diplomas, certificados, atividades), mais o endereço do perfil. Fica perto de 80 KB (o WhatsApp pode ignorar imagem grande). O nome do arquivo muda quando o perfil muda, para a rede buscar a imagem nova; a versão antiga é apagada.
- **Publicação:** primeira foto convertida para JPEG (as redes nem sempre leem WebP); sem foto, o cartão do perfil. **Grupo:** imagem do grupo em JPEG ou a imagem padrão do site.
- **Metatags:** `og:type` (profile/article/website), `og:title` (até 70), `og:description` (até 155, com chamada, cidade e destaques), `og:url` canônica, `og:image` + `secure_url`, `type`, `width`, `height` e `alt`, `og:locale` pt_BR, `twitter:card` summary_large_image e `fb:app_id` se configurado (`CULTURA_FACEBOOK_APP_ID`, opcional).
- **Botões no perfil:** WhatsApp, Facebook, copiar link e o menu de compartilhar do celular.
- Fonte dos cartões: Inter (SIL Open Font License), em `backend/resources/fonts` com a licença.

### Notícias da cultura (RSS de sites oficiais)

Página `/noticias` no site, com bloco na página inicial: editais, leis de incentivo, programas e ações culturais publicados por órgãos públicos.

- **Cadastro pelo painel** (Administração → Cultura: notícias (RSS), `/admin/cultura/noticias`): moderadores, assessores de cultura, editores do portal de notícias e o superadmin. Cada fonte tem nome, endereço do feed (RSS 2.0, RSS 1.0 ou Atom), site, esfera (federal, estadual, municipal, outro), UF e município, segmento opcional, palavras para incluir ou descartar e intervalo de leitura (mínimo 30 min).
- **Testar antes de salvar:** o botão "Testar" lê o feed sem gravar e mostra quais itens entrariam com os filtros. Ao salvar, a primeira leitura já acontece.
- **Só sites oficiais:** https, domínios terminados em `gov.br`, `leg.br`, `jus.br`, `mp.br`, `def.br` e `ebc.com.br` (EBC/Agência Brasil). A lista fica em `CULTURA_NEWS_ALLOWED_SUFFIXES`. O link de cada notícia também precisa ser desses domínios.
- **Segurança da coleta:** sem IP no endereço nem porta própria; o DNS é conferido (nada de rede interna) e fixado na conexão; cada redirecionamento é conferido de novo (até 3); limite de 3 MB e 20 s; XML com DOCTYPE/ENTITY é recusado.
- **O que fica guardado:** título, resumo de até 400 caracteres em texto puro, categorias, data e link. A matéria completa não é copiada; o botão "Ler no site da fonte" leva ao órgão (passa por `/cultura/news/{id}/go`, que conta o clique). Sem imagens do site de origem.
- **Leitura automática:** `cultura:news` a cada 15 minutos; cada fonte respeita o próprio intervalo e usa ETag/Last-Modified. Em erro, a espera dobra (até 24 h). Depois de 20 erros seguidos, a fonte é pausada e aparece no painel com o motivo; ligar de novo zera a contagem.
- **Moderação:** ocultar e mostrar cada notícia, com motivo; tudo na auditoria. Itens com mais de 365 dias são apagados (`cultura:news --prune`, todo dia às 04:50).
- **Filtros no site:** busca, esfera, estado (mostra as fontes daquele estado e as federais) e fonte. A página lista "De onde vêm as notícias".
- **Sugestão conferida:** o painel oferece o feed "Cultura e Esporte" do gov.br (`https://www.gov.br/pt-br/noticias/cultura-artes-historia-e-esportes/RSS`, listado na página oficial de RSS do gov.br), já com palavras de esporte para descartar. Não entra sozinho: a equipe testa e salva.
- **Palavras-filtro** casam o começo da palavra, sem acento e sem maiúscula: "edita" pega edital e editais.

### Mapa dos agentes culturais (painel)

Em **Administração → Cultura: mapa dos agentes** (`/admin/cultura/mapa`), moderadores, assessores de cultura, administradores regionais e o superadmin veem onde estão os fazedores de cultura.

- **Ponto só com autorização.** No perfil, a seção "Mapa da cultura" pede consentimento (LGPD) e deixa usar a localização do aparelho ou marcar no mapa. O ponto é gravado arredondado em 2 casas decimais (cerca de 1 km), nunca aparece no perfil público, na API pública nem na planilha, e some quando a pessoa desmarca.
- **Sem ponto, entra pela cidade.** Quem não autorizou aparece numa bolha no centro do município, calculado a partir da malha municipal do IBGE (`geo:ibge --centroids`).
- **Mapa:** pontos agrupados (cluster) e coloridos por família de segmentos (7 famílias com cor fixa, mais "outros"), bolhas por município, legenda em texto e dica ao passar o mouse.
- **Filtros:** segmento, atuação, estado, cidade (IBGE), aceita show, verificados.
- **Indicadores:** total, com ponto, só pela cidade, aceitam show, verificados, novos em 30 dias, 16–17 anos, estados com agentes; tabelas por segmento, por estado e top 30 municípios (com código IBGE).
- **Planilha CSV** (`GET /admin/cultura/map.csv`): nome, atuações, segmentos, município, UF, código IBGE, RA, aceita show, verificado, seguidores, data e link do perfil. **Sem telefone, e-mail nem coordenada.**
- Cada consulta e exportação fica na auditoria (`cultura.map_viewed`, `cultura.map_exported`).

### Perfil do artista

O endereço do perfil é `/@nome`. O perfil tem:

- foto e capa (WebP);
- linguagem, frase de apresentação, história e gêneros/técnicas (lista fechada);
- formação (banda, coletivo, dança, teatro);
- "na ativa desde", cidade e RA;
- **links sem limite prático** (até 20), escolhidos de uma lista fechada de plataformas:
  - redes: Instagram, TikTok, Facebook, X, Threads, Kwai;
  - vídeo: YouTube, Vimeo;
  - música: Spotify, Deezer, Apple Music, YouTube Music, SoundCloud, Bandcamp, Amazon Music, Tidal, Audiomack;
  - portfólio: Behance;
  - site próprio.

O domínio de cada link é conferido. Endereços como `instagram.com.golpe.com` e IPs são recusados.

**Player:** o servidor monta o player oficial do YouTube (modo sem cookies), Spotify, SoundCloud, Deezer e Vimeo. Na página, ele só carrega quando a pessoa toca. Assim nenhum dado vai para essas plataformas antes do clique, e quem está no 4G economiza internet. O Nginx limita os iframes a esses domínios (`frame-src`).

**Cachê:** só para quem se apresenta e tem 18 anos ou mais. Aparece como "a partir de R$ X" (com "até" opcional e o que inclui) e é **sempre o valor informado pelo artista**. Sem valor, aparece "cachê sob consulta". A Daquebrada não cobra comissão.

### Rede social

- **Feed** ("Quem eu sigo"): publicações dos artistas seguidos e dos grupos de que a pessoa participa. A aba **Descobrir** mostra tudo que é público, com filtros de Lançamentos e Obras.
- **Publicação:**
  - tipos recado, obra/trabalho e lançamento;
  - até 6 imagens com descrição (acessibilidade);
  - um link de plataforma, que vira player;
  - no texto só valem links da lista;
  - quem segue o artista recebe um aviso em tempo real.
- **Curtir, comentar, compartilhar e denunciar.** Quem publicou pode apagar comentários e fechar os comentários.
- **Mensagens:** o botão "Mensagem" envia um convite de conexão pelo Messenger da Daquebrada, que já existe e mantém as regras de lá.
- **Grupos:**
  - **aberto**: qualquer um vê e entra;
  - **fechado**: a entrada é aprovada e as publicações só aparecem para quem participa.
  - Quem cria o grupo modera: aceita e recusa pedidos, apaga publicações, remove participantes, nomeia moderadores e passa a coordenação.
  - Cada grupo pode ter regras próprias, além das regras da rede.
- **Agenda de shows:**
  - o artista divulga com data, lugar, mapa, grátis ou ingresso (link https);
  - o público marca "vou";
  - se mudar data ou lugar, ou se o show for cancelado, quem vai recebe aviso.
- **Bloqueios** do ecossistema (`user_blocks`) valem aqui: quem bloqueou não vê publicações e comentários da outra pessoa.

### Contratação (pedido de orçamento)

O contratante informa:

- tipo de evento, data, cidade e local;
- público e duração;
- quanto pode pagar;
- mensagem e contato (WhatsApp ou e-mail).

O contato fica criptografado e **só o artista vê**. O artista responde de três formas: "Topo / proposta" (com valor), "Só responder" ou "Recusar". Quem pediu acompanha em "Pedidos que fiz" e pode cancelar.

### Moderação

- **Denúncia** de perfil, publicação, comentário, grupo ou show. O sistema guarda uma cópia do conteúdo no momento da denúncia.
- **Painel em Administração → Cultura: moderação:**
  - ocultar conteúdo, suspender perfil ou grupo, ou marcar como improcedente (resolve todas as denúncias do mesmo conteúdo);
  - suspender ou reativar a conta na rede;
  - verificar perfil (selo);
  - reativar conteúdo.
- Toda decisão vai para a auditoria.

### Incentivo à cultura e assessoria

**Guia (`/incentivo`):**

- **PNAB:** Lei 14.399/2022, repasses contínuos que viram editais no DF e nos municípios.
- **FAC-DF:** editais da Secretaria de Cultura do DF; exige o cadastro pedido no edital, o CEAC no caso do FAC.
- **LIC-DF:** incentivo fiscal previsto na Lei Orgânica da Cultura do DF (LC 934/2017).
- **Lei Rouanet:** Lei 8.313/1991.
- **Editais municipais e privados.**

O guia avisa que vale sempre o edital vigente e que ninguém pode garantir aprovação.

**Ferramenta do projeto** (só 18+). Abas:

1. **Dados:** lei ou programa, área, edital, prazo, início e duração.
2. **Textos:** resumo, objetivos, justificativa, público, acessibilidade, democratização/contrapartida e divulgação.
3. **Orçamento:** itens por categoria com quantidade e valor; total e percentual por categoria.
4. **Cronograma:** etapas por mês, com gráfico.
5. **Equipe:** pessoas, funções e mini currículo.
6. **Documentos:** checklist de apoio.
7. **Assessoria:** pedido, acompanhamento e conversa com a equipe.

A ferramenta mostra o que falta preencher e tem versão para imprimir/PDF.

**Assessoria:**

- O artista escolhe um plano ou pede orçamento e aceita os termos: sem garantia de aprovação e valor combinado antes.
- A equipe (papel novo **`culture_advisor`**) assume o projeto, define a etapa e informa o orçamento do serviço:
  - diagnóstico;
  - escrita;
  - orçamento e cronograma;
  - documentos;
  - revisão;
  - inscrição;
  - execução;
  - prestação de contas.
- A equipe troca mensagens com o artista; as **notas internas** o artista não vê.
- Os **planos** (nome, descrição, preço ou "sob consulta") são cadastrados pelo gestor comercial no painel. **Nenhum preço vem no código.**

### Configuração

| Variável | Padrão | Uso |
|---|---|---|
| `CULTURA_FRONTEND_URL` | `http://127.0.0.1:5179` | CORS, retorno do login Google (`?app=cultura`), links |
| `CULTURA_POSTS_PER_HOUR` | 12 | publicações por hora por pessoa |
| `CULTURA_BOOKINGS_PER_DAY` | 10 | pedidos de show por dia por pessoa |

As imagens usam o mesmo disco e qualidade do Imóveis e a fila `media`. A presença no Messenger aparece como "na Cultura da Quebrada".

### Para colocar no ar

1. Confirme o domínio e crie o DNS. Inclua o nome no certificado (`certbot` no Nginx).
2. Defina `CULTURA_FRONTEND_URL`.
3. Rode `php artisan migrate` (migrações 000030 a 000032), depois `php artisan geo:ibge --centroids` para trazer estados e municípios do IBGE com o centro de cada um (municípios novos entram inativos para o Ônibus e os portais; a Cultura usa todos). Precisa de acesso de saída a `servicodados.ibge.gov.br`.
   Rode também `php artisan db:seed --class=RolesAndPermissionsSeeder` (papel `culture_advisor`). Dê o papel às pessoas da assessoria.
4. Em `cultura-web/`, rode `npm install` e `npm run build`.
5. No painel, cadastre os planos de assessoria (Administração → Cultura: assessoria) e as fontes de notícias (Administração → Cultura: notícias (RSS)), testando cada feed antes de salvar. O servidor precisa de saída https para os sites das fontes e o agendador (`schedule:run`) ligado.
6. Peça ao jurídico para revisar os termos da rede, a privacidade e o contrato da assessoria.
7. Rode `php artisan test --filter='CulturaTest|IbgeImportTest|CulturaNewsTest|CulturaResumeTest'`.
8. Teste a prévia no Depurador de Compartilhamento do Facebook (developers.facebook.com/tools/debug) com um perfil real e mande o link num grupo de teste do WhatsApp. O disco de fotos precisa gerar URL https pública (o `og:image` usa a URL do disco).

<!-- fonte: docs/PROFISSIONAIS_DA_QUEBRADA.md -->
## Profissionais da Quebrada

Marketplace de serviços de todas as áreas em `profissionais.daquebrada.app.br` (frontend `profissionais-web/`, porta 5180 em desenvolvimento). Une quem precisa de um serviço a profissionais da região: pedreiro, eletricista, diarista, manicure, mecânico, professor, fotógrafo, contador, advogado e mais (14 áreas e cerca de 110 serviços na semente, editáveis no painel).

> **Situação.** Nada foi executado. Não houve `composer`, `npm`, migração nem testes automatizados (por decisão do responsável, os ajustes finais serão feitos na VPS). Foram feitas só verificações locais: sintaxe PHP (`php -l`), tipos TypeScript (`tsc`, com erros apenas de dependências não instaladas), auditoria de imports/rotas e um teste isolado das validações (CPF, CNPJ, serviços proibidos, frases de golpe, distância).

### Como o cliente contrata

1. **Pedido de orçamento** (`/pedir`, 4 passos): serviço › detalhes (perguntas da área, urgência, orçamento opcional) › onde (estado, cidade do IBGE, região administrativa, bairro) › enviar. Profissionais que fazem o serviço e atendem até a cidade (raio de cada um, a partir do centro dos municípios) recebem aviso em tempo real. Até **N propostas** (padrão 5, no painel). O cliente compara preço, prazo, avaliações e selos, conversa e contrata; o pedido fecha e as outras propostas são recusadas. O rascunho fica no aparelho e sobrevive ao login.
2. **Pedido direto** a um profissional (botão "Pedir orçamento" no perfil): só ele recebe.
3. **Contato direto pelo perfil:** mensagem (conversa do marketplace) e WhatsApp, este só para quem está logado e se o profissional permitir.
4. **Serviço com preço fixo:** o profissional publica pacotes (preço fechado ou "a partir de", por serviço, hora, diária, m², visita, mês, aula ou pessoa). O cliente pede e o profissional aceita.
5. **Agenda de horários:** serviço com duração pode ter agenda online. O cliente escolhe um horário livre (janelas semanais menos folgas e horários já pedidos/combinados, com antecedência mínima de 2 h) e o profissional confirma. Reserva com trava para não marcar duas vezes o mesmo horário.

Toda contratação vira um registro (`pro_orders`) com ciclo: pedido → combinado → concluído (ou recusado/cancelado). O profissional pode marcar "feito", mas só o **cliente fecha**, e só então pode avaliar. O endereço informado pelo cliente fica criptografado e só aparece para o profissional depois que ele aceita.

**Pagamento:** não passa pela plataforma. Preço, prazo e pagamento são combinados direto. A interface avisa para nunca pagar taxa ou sinal adiantado a desconhecidos.

### Confiança e segurança

- **18+** para contratar e para oferecer serviços (declaração obrigatória ao criar perfil, pedir orçamento e contratar).
- **Selo "Documento conferido":** o profissional manda CPF ou CNPJ (validado pelos dígitos) e a foto/PDF do documento. A foto vai para **disco privado**, só a moderação abre (cada abertura fica na auditoria) e ela é **apagada depois da decisão**. O número nunca aparece; fica só um HMAC (um documento por perfil) e os 4 últimos dígitos para o próprio profissional.
- **Registro profissional:** CREA, CAU, CRT, OAB, CRC, CRECI, CRM, CRO, CRP, CRN, CREFITO, CREF, COREN, CRFa, CRMV, CRF. Serviços regulamentados (marcados na árvore) só listam e só recebem pedidos de quem tem o registro **conferido** pela equipe. Um registro (conselho + UF + número) não pode estar em dois perfis.
- **Avaliações só de quem contratou:** uma por contratação concluída pelo cliente, com nota geral, critérios (pontualidade, qualidade, preço justo, comunicação, cuidado), "contrataria de novo" e resposta pública do profissional. O profissional não apaga avaliação; a moderação pode ocultar com motivo.
- **Portfólio** com fotos em WebP (400/800/1600, sem metadados), legenda e serviço; limite pelo plano.
- **Serviços proibidos** bloqueados no texto (invasão de contas, documentos falsos, armas, drogas, conteúdo sexual, "aprovação/cura garantida" etc., com tratamento de negação: "não faço documento falso" passa).
- **Golpe:** frases de pagamento adiantado são recusadas em perfil e propostas; na conversa, a mensagem passa mas entra um aviso automático da Daquebrada.
- **Sem links** em perfil, propostas, mensagens e avaliações.
- **Conversas do marketplace** (`pro_threads`) são sempre ligadas a pedido, contratação ou contato pelo perfil, respeitam bloqueios entre usuários e têm limite de conversas novas por dia e de mensagens por minuto. Não substituem nem alteram o Messenger social (que continua só entre conexões, regra 14).
- **Denúncia** de perfil, pedido, proposta, avaliação e mensagem, com cópia do conteúdo. A moderação arquiva, oculta ou oculta e suspende. Pedido removido devolve todos os créditos gastos nele.

### Cobrança (planos, créditos e destaque pago)

Escolha do responsável: **gratuito por enquanto**, com tudo pronto para cobrar depois. Nada de preço no código (regra 11).

- `pro_settings.billing_enabled = false` (padrão): toda proposta é grátis e sem limite de plano.
- **Planos** (`pro_plans`, painel): preço, período, propostas incluídas (vazio = sem limite), créditos incluídos, limites de serviços e fotos, destaque na busca e selo. A semente cria só o plano padrão **Grátis** (R$ 0).
- **Créditos por pedido:** cada serviço tem um custo em créditos (`quote_credits`, padrão 1). Com cobrança ligada, a proposta usa primeiro a cota do plano e depois créditos. Extrato completo (`pro_credit_entries`); proposta nunca vista de pedido expirado/cancelado devolve o crédito (configurável).
- **Destaque pago** (`pro_sponsorships`): por área/serviço e/ou cidade, com período, valor, exibições e cliques. No máximo `sponsored_slots` no topo da busca, sempre marcado **"Patrocinado"** (regra 12).
- **Sem pagamento online:** o profissional paga à equipe (contato configurável) e o gerente comercial ativa o plano, lança créditos ou cria o destaque no painel, com a forma de pagamento registrada e auditoria.

### Localização: formato IBGE + GPS

- **Cadastro do profissional e pedido de orçamento** usam o mesmo bloco de localização no padrão do IBGE: Estado (sigla, nome e **código IBGE da UF**, 2 dígitos), Município (nome e **código IBGE**, 7 dígitos, da lista oficial importada por `geo:ibge`), região administrativa (quando houver, como as RAs do DF) e bairro/setor.
- **Posição GPS** (botão "Usar meu GPS", alta precisão do aparelho):
  - Profissional: ponto de onde sai para atender (casa, oficina, salão). Opcional, mas recomendado.
  - Cliente: ponto do local do serviço, opcional, no pedido de orçamento.
  - A partir do GPS o sistema **sugere o município do IBGE mais próximo** (`GET /geo/nearest`, pelo centro dos municípios); a pessoa confirma.
  - O ponto precisa estar no Brasil e a até 60 km (config `pros.gps_max_km_from_city`) do centro do município escolhido, para evitar erro de cadastro.
  - Gravado com 3 casas decimais (~110 m). **Nunca sai na API pública**: outros usuários veem só bairro, região, cidade e a distância em km.
  - Trocar de município sem mandar GPS novo apaga o ponto antigo.
- **Uso:** o aviso de pedidos, a lista "Pedidos na sua área" e a busca calculam a **distância real** entre o GPS do profissional e o GPS do pedido. Sem GPS de um dos lados, usam o centro do município (malha do IBGE). Cada profissional só entra se a distância for menor que o raio de atendimento dele.
- **Busca "Perto de mim":** usa o GPS de quem busca só naquela consulta (não grava), mostra "a X km" em cada profissional e ordena do mais perto para o mais longe.
- Os navegadores só liberam o GPS em site com **https**.

### "Estou disponível" (localização obrigatória)

- Botão **"Estou disponível"** no topo (computador) e no resumo do painel. Ao tocar, aparece um **aviso obrigatório**: enquanto disponível, a localização do aparelho é usada o tempo todo, e não há como ficar disponível com a localização desligada.
- Ao confirmar, o navegador pede a permissão de localização. Sem ela, o profissional **não fica disponível**.
- Enquanto disponível:
  - uma **faixa verde fixa** no topo de todas as páginas mostra "Você está disponível · Sua localização está sendo usada" e o tempo;
  - o site manda a posição a cada 60 s ou ao andar 150 m (`watchPosition`);
  - os pedidos e a busca usam essa posição ao vivo para calcular a distância;
  - o perfil e os cartões mostram **"Disponível agora"**;
  - a busca tem o filtro "Disponível agora" e dá um pequeno peso na relevância.
- **Única forma de parar de compartilhar: "Ficar indisponível"** (botão da faixa verde). Ao desligar, a posição ao vivo é **apagada** no servidor.
- **Desliga sozinho** quando:
  - não chega posição nova há 10 min (site fechado, sem sinal ou celular bloqueado: o site não rastreia em segundo plano, regra 6);
  - passam 12 h seguidas;
  - a permissão de localização é retirada;
  - o perfil é pausado ou suspenso.
- Fica guardado só o **último ponto** (sem trilha de percurso), com ~110 m de precisão, nunca exposto. As sessões registram só início, fim, motivo e quantidade de atualizações, e ligar e desligar entram na auditoria.
- Os prazos (60 s, 10 min, 12 h) ficam em `config/onibus.php` (`pros.available_*`).

### Busca e ranking

`/buscar` e `/servicos/{área ou serviço}`: cidade (IBGE, lembrada no aparelho), região administrativa, documento conferido, 4,5+ estrelas, com preços, agenda online, atende online; ordenação por relevância, nota, número de avaliações, serviços feitos ou recentes. A relevância soma avaliação ponderada pelo número de avaliações, documento conferido, serviços concluídos, foto, texto "sobre" e plano com destaque. Profissionais aparecem para cidades cujo centro está dentro do raio máximo (80 km, config) e dentro do raio de atendimento de cada um.

### Telas

- **Site:** início (busca "do que você precisa" com sugestões + cidade, áreas, como funciona, profissionais em destaque, serviços com preço, avaliações reais, confiança, chamada para profissionais), busca/área, perfil (capa, selos, números, serviços e preços com contratar/agendar, portfólio com galeria, avaliações com resumo por critério, horário de atendimento, compartilhar, denunciar), pedido de orçamento, meus pedidos (comparar propostas), serviços contratados (confirmar e avaliar), mensagens, favoritos, como funciona, seja profissional, segurança, regras, privacidade.
- **Painel do profissional:** resumo (contadores e perfil completo), pedidos na área (com proposta), propostas, contratações, agenda (janelas semanais, folgas, horários marcados), preços, portfólio, perfil, selos (documento e registro), avaliações (responder), plano e créditos.
- **Administração:** Profissionais: moderação (números, conferência de documentos e registros com arquivo privado, denúncias, perfis), planos e cobrança (ligar/desligar, planos, pacotes, ativar plano, lançar créditos, destaque pago), áreas e serviços (árvore, conselho, créditos por pedido).
- **Compartilhamento:** `/p/{nome}` tem cartão JPEG 1200×630 próprio para WhatsApp/Facebook (mesmo gerador da Cultura, com a marca do Profissionais).

### Implantação

1. `php artisan migrate` (000035) e `php artisan db:seed --class=ProsSeeder` (áreas, serviços e plano Grátis).
2. Nginx: novo `server` de `profissionais.daquebrada.app.br` e o domínio no certificado (ver `infrastructure/nginx/production.conf`).
3. `.env`: `PROFISSIONAIS_FRONTEND_URL=https://profissionais.daquebrada.app.br`. O frontend usa `profissionais-web/.env.production` com `VITE_API_URL` e as chaves do Reverb.
4. Agendador ligado: `profissionais:expire-requests` e `profissionais:expire-plans` (de hora em hora).
5. `scripts/deploy-producao.sh` já inclui `profissionais-web` no build.
6. Se o IBGE já foi importado (`geo:ibge --centroids`), a busca por raio funciona para todo o país; sem centros, cada pedido chega só a quem é da mesma cidade.


### Contato no perfil: WhatsApp, redes sociais e Messenger

- **WhatsApp:** no painel (Meu perfil → Contato e redes sociais). Preenchido, aparece no perfil o botão verde **Chamar no WhatsApp** para qualquer visitante, sem precisar entrar. O clique passa por `/api/v1/profissionais/p/{slug}/whatsapp`, que manda para a conversa do WhatsApp com a mensagem "Olá, {nome}! Vi seu perfil no Profissionais da Quebrada e queria um orçamento.". O número não fica escrito na página. O painel mostra quantos cliques o botão recebeu. Vazio = sem botão.
- **Redes sociais:** Instagram, Facebook, TikTok, YouTube, LinkedIn, Kwai, X, Threads, Pinterest e Behance. Aceita o link do perfil ou só o @usuário; link de outro site no campo de uma rede é recusado. Aparecem como botões coloridos abaixo do "Sobre".
- **Messenger da Daquebrada (padrão LinkedIn):** no perfil, **Conectar** envia convite; o profissional aceita no Messenger; depois o botão vira **Mensagem** e abre a janelinha de conversa no canto da tela (o mesmo Messenger dos outros sites). Se quem recebeu o convite abre o perfil de quem convidou, aparece **Aceitar conexão**. Regras do Messenger mantidas (conexões aceitas, 16+, bloqueio e denúncia).
- **Mensagem pelo site:** o chat do marketplace, ligado ao pedido/contratação, continua existindo separado.


### Mapa "Online agora"

- **Cliente (`/mapa`, link no menu, na home e no menu do celular):** mapa com todos que estão com "Estou disponível" ligado. Busca por nome/serviço, área → serviço, estado → município (lista do IBGE), "Só verificados" e **Perto de mim** (GPS do aparelho) com raio de 2, 5, 10, 25 ou 50 km. Escolhendo um município, o mapa mostra quem está num raio a partir do centro dele. Pontos agrupados quando estão juntos; tocar num ponto abre o cartão com avaliação, distância, "Ver perfil" e "WhatsApp" (ou "Orçamento"). Lista ao lado, ordenada por distância quando "Perto de mim" está ligado. Atualiza sozinho a cada 30 s.
- **Privacidade:** no mapa público o ponto é aproximado (~1 km). A distância mostrada é calculada no servidor com a posição real.
- **Painel (`/admin/profissionais/online`, menu "Profissionais: online agora (mapa)"):** ponto ao vivo (~110 m), verde = sinal até 3 min, laranja = sinal fraco (pode cair em breve), há quanto tempo está disponível, precisão do GPS, código IBGE do município. Números: online agora, verificados online, sinal fraco, quantos ficaram disponíveis hoje, sessões e tempo médio. Tabelas por área, estado e município. Atualiza a cada 20 s. Cartão "Profissionais online agora" no Painel principal. Consulta auditada.
- **Cadastro:** o endereço do profissional já segue o formulário IBGE (UF com código de 2 dígitos, município com código de 7 dígitos, região, bairro e GPS validado contra o município), o mesmo padrão do Cultura.
- **Produção:** defina `VITE_MAP_STYLE_URL` no profissionais-web (os tiles do OpenStreetMap são só para desenvolvimento).


### Situação: online, em atendimento e off-line

- 🟢 **Online:** ligou "Estou disponível", está com sinal e livre.
- 🟡 **Em atendimento:** está online, mas ocupado. O profissional toca em **Em atendimento** na faixa verde (ela fica amarela) e depois em **Terminei, estou livre**. Também fica amarelo sozinho quando tem um serviço aceito com horário marcado acontecendo agora.
- 🔴 **Off-line:** não está com "Estou disponível" ligado (ou ficou sem sinal por 10 min).
- **Busca por estado ou cidade (`/por-cidade`, no menu):** escolha o estado e, se quiser, a cidade (lista do IBGE), a área/serviço e um nome. A lista vem em blocos: primeiro os online, depois os em atendimento, depois os off-line, cada bloco com o total. Dá para filtrar por situação e ir para o mapa da mesma cidade. Considera a cidade do cadastro do profissional. Atualiza a cada minuto.
- A bolinha aparece também nos cartões da busca normal, no perfil e nos mapas (público e painel).


### Mapa e lista com as 3 situações (cliente)

- O mapa (`/mapa`, menu "Mapa dos profissionais") mostra agora **online** (verde), **indisponível** (amarelo: online, mas em atendimento) e **off-line** (vermelho). Botões no topo ligam e desligam cada situação, com o total de cada uma.
- No celular há as abas **Mapa** e **Lista**; no computador a lista fica ao lado, em blocos: online, indisponível, off-line (por distância quando "Perto de mim" está ligado).
- Posição: online/indisponível = ao vivo, aproximada em ~1 km. Off-line = região do cadastro numa grade de ~2 km, ou o centro da cidade quando não tem GPS cadastrado. O cartão do off-line avisa isso e mostra quando ele esteve ativo.
- Até 500 online/indisponíveis e 300 off-line por consulta (os mais bem avaliados); para ver mais, aproxime a busca por cidade ou raio. A lista completa por estado/cidade fica em `/por-cidade`.


### Currículo e linha do tempo

- **Painel → Currículo (`/painel/curriculo`):**
  - **Certificados e cursos:** tipo (certificado de curso, certificação, diploma, curso técnico, NR, prêmio), nome, instituição, mês/ano, carga horária, validade (NR vence), código de validação, descrição e **foto do certificado** (o site pede para cobrir CPF/RG). Até 60.
  - **Vida profissional:** empregado, autônomo, empresa/MEI, bico, aprendiz, voluntário ou estudo; cargo/curso, empresa/escola, cidade (IBGE), início, fim ou "ainda faço isso", o que fazia. Até 40.
  - Ao lado, a própria linha do tempo, com o botão de ocultar um serviço do público.
- **Perfil público:** resumo ("X anos de profissão · Y serviços feitos aqui · Z certificados"), seções **Experiência**, **Certificados e cursos** (foto ampliável; selo "Conferido pela equipe") e **Linha do tempo** com filtros Tudo / Na plataforma / Vida profissional / Certificados.
- **Cada serviço feito na plataforma entra sozinho na linha do tempo** quando o cliente confirma que foi feito: nome do serviço, cidade, data, nota e comentário da avaliação. Marcos automáticos: primeiro serviço, 10, 25, 50, 100… Nunca aparecem nome do cliente, endereço ou valor.
- **Moderação (`/admin/profissionais`):** bloco "Certificados e cursos" para marcar como conferido (auditado).

<!-- fonte: docs/CURSOS_DA_QUEBRADA.md -->
## Cursos da Quebrada

Site próprio: **cursos.daquebrada.app.br** (`cursos-web/`, porta de desenvolvimento 5181). Endereços antigos `profissionais.daquebrada.app.br/cursos…` redirecionam para cá. Os vídeos continuam hospedados no YouTube ou no Facebook; o site organiza em cursos e aulas e incorpora o player.

### Como cadastrar (painel → Cursos)

1. **Novo curso:** título, subtítulo, área (as mesmas do Profissionais), nível, professor/canal, descrição, destaque e ordem na vitrine.
2. **Nova aula:** cole o link do vídeo **ou** o código `<iframe>` de incorporar. Aceitos:
   - YouTube: `watch?v=`, `youtu.be/`, Shorts, live, `embed/` e **playlist inteira** (`playlist?list=` ou iframe `videoseries`).
   - Facebook: `facebook.com/pagina/videos/123…`, `watch/?v=`, `reel/…`, `share/v/…` e o iframe `plugins/video.php`. O link curto `fb.watch` não serve (abra o vídeo e copie o endereço completo). O vídeo precisa estar **público** e com incorporação permitida.
   - Ao sair do campo, o painel confere o link e mostra a prévia.
3. Título da aula, módulo (agrupa as aulas: "Módulo 1…"), minutos e descrição/material. Ordem com as setas.
4. **Publicar** (precisa de pelo menos uma aula). Rascunho e arquivado não aparecem no site.

### No site

- Vitrine com busca, filtro por área e nível, destaques primeiro, "Continuar assistindo" para quem está logado.
- Página do curso: player (o iframe só carrega ao tocar em "Assistir aula"), lista de aulas por módulo, "Marcar como assistida", "Próxima aula" (marca a atual), barra de progresso, compartilhar, cursos relacionados.
- Capa: miniatura do primeiro vídeo do YouTube; cursos só com Facebook ganham capa desenhada com o título (o Facebook não dá miniatura pública).

### Limites e cuidados

- Até 300 aulas por curso. Quem pode editar: Superadministrador e Editor do portal (auditado: criação, publicação, arquivamento, exclusão).
- Nada de certificado automático: não dá para comprovar que alguém assistiu a um vídeo incorporado. O aluno pode cadastrar o curso no próprio currículo (Profissionais → Currículo).
- nginx de `cursos.`: `frame-src https://www.youtube-nocookie.com https://www.facebook.com` e prévia de link para WhatsApp/Facebook em `/curso/{slug}` (API `GET /cursos/og/{slug}`).

### Páginas do site

- `/` vitrine (busca, áreas, nível, "Continuar assistindo")
- `/curso/{slug}` curso com aulas (`?aula=ID` abre uma aula específica)
- `/meus-cursos` em andamento e concluídos (logado)
- `/sobre`, `/privacidade`, `/entrar`

### Para pôr no ar

1. DNS de `cursos.daquebrada.app.br` apontando para a VPS e o nome no certificado (linha do `certbot` no topo do `infrastructure/nginx/production.conf`).
2. `CURSOS_FRONTEND_URL=https://cursos.daquebrada.app.br` no `.env` da API (CORS e volta do login Google).
3. `cursos-web/.env` a partir do `.env.example` (`VITE_API_URL`, chaves do Reverb) e `scripts/deploy-producao.sh` (já inclui `cursos-web`).
4. Recarregar o nginx.

### Conteúdo escrito + vídeos de várias plataformas (ADR-055)

Cada aula tem:

- **Conteúdo da aula, escrito no painel** (fica no projeto): títulos, listas, passo a passo, caixas de **Dica**, **Atenção**, **Exercício**, imagens, links e blocos de código. O editor tem botões de atalho e aba **Prévia**.
- **Vídeo principal (opcional)**: link ou código de incorporar de YouTube (vídeo, Shorts, live, playlist), Facebook, Instagram (post, reel), TikTok, Vimeo (também não listado), Dailymotion ou Google Drive (arquivo compartilhado "qualquer pessoa com o link"). Sem vídeo, a aula é de leitura.
- **Vídeos no meio do texto**: cole o link do vídeo sozinho numa linha, com linha em branco antes e depois. Vira player no site.
- Vídeos de celular (Shorts, Reels, TikTok) aparecem em pé.
- Links curtos (fb.watch, vm.tiktok.com) não funcionam: abra o vídeo e copie o endereço completo.

<!-- fonte: docs/EVENTOS_DA_QUEBRADA.md -->
## Eventos da Quebrada

**eventos.daquebrada.app.br** (`eventos-web/`, porta de desenvolvimento 5182). Portal de notícias só de eventos: coberturas das festas com fotos e vídeos, e a agenda dos próximos eventos. Visual noturno, na identidade amarelo e preto da Daquebrada.

### Quem publica

| Quem | O que faz | Vai ao ar |
|---|---|---|
| Superadministrador e Editor do portal | Coberturas e eventos pelo painel do site (`/painel`) | Na hora |
| Repórter do portal | Coberturas e eventos | Depois da revisão |
| Fotógrafo/filmmaker parceiro | Coberturas, com crédito e perfil (`/parceiro/nome`) | Depois da revisão |
| Produtor/casa de eventos parceiro | Agenda (e coberturas) | Depois da revisão |

Parceiro pede cadastro em `/painel`; a equipe aprova em **Painel → Eventos (coberturas e agenda)**.

### Cobertura

Título, linha fina, data, local, cidade (IBGE), reportagem (títulos, listas, dicas, imagens, links), vídeo (YouTube, Instagram, TikTok, Facebook, Vimeo, Dailymotion, Google Drive) e galeria.

**Fotos em WebP:** selecione centenas de uma vez; o site reduz no aparelho (até 2560 px) e envia 3 por vez. O servidor gera 480/960/1600/2400 px em WebP (qualidade 84), apaga EXIF/GPS, corrige a rotação, cria a miniatura borrada e apaga o original. O painel mostra quanto foi economizado. Até 800 fotos por cobertura; capa, legenda, ordem e exclusão no painel.

### Público

- Galeria em mosaico, foto em tela cheia (deslizar, setas do teclado), link direto para a foto (`?foto=ID`).
- **Curtir** cobertura e foto; **comentar** (sem links, filtro de palavras, 3 por minuto, oculta com 5 denúncias).
- **Me achei!**: a pessoa se marca e vê tudo em `/minhas-fotos` (só ela vê).
- **Baixar**: JPEG 2400 px com marca d'água `eventos.daquebrada.app.br` (gerado uma vez e guardado; limite por hora).
- **Remover foto** (`/remocao`): sem login, nome + contato + motivo; a foto sai do ar na hora; a equipe apaga de vez ou devolve.

### Agenda

Flyer (WebP), data e hora, local, endereço, cidade, estilos, classificação, preço, link de ingresso (só Sympla, Ingresse, Eventim, Shotgun, Blueticket, Bilheteria Digital, Ticket360 e outras da lista), **Como chegar** (Google Maps), **Pôr na agenda** (Google Agenda), cancelamento e a cobertura do evento quando sair.

### Para pôr no ar

1. `php artisan migrate` (000043) e o worker da fila `media` rodando (Horizon).
2. DNS de `eventos.daquebrada.app.br`, nome no certificado (linha do `certbot` no topo do nginx) e recarregar o nginx.
3. `EVENTOS_FRONTEND_URL=https://eventos.daquebrada.app.br` no `.env` da API; `eventos-web/.env` a partir do `.env.example`; `npm install` e build (o `deploy-producao.sh` já inclui).
4. PHP com GD + WebP + FreeType (já usados pelos outros portais) e `upload_max_filesize`/`post_max_size` ≥ 25M.

<!-- fonte: docs/POLITICA_DA_QUEBRADA.md -->
## Política da Quebrada

**politica.daquebrada.app.br** (`politica-web/`, porta de desenvolvimento 5183). Portal de política com a cara do Notícias da Quebrada e filtros do IBGE (estado → cidade) em todas as listas.

### Como funciona por dentro

- É a **mesma redação** do portal de notícias: mesmas pessoas, mesmo editor, mesma revisão, mesma IA de apoio, mesma errata. No painel (**Notícias**), a **editoria** escolhe o portal: as editorias de política aparecem no grupo "Política da Quebrada".
- Ao escrever uma matéria de política, o painel pede **estado** e **município** (lista do IBGE) e mostra a **esfera**: municipal (tem cidade), estadual (só estado) ou nacional (sem estado, ou marcando "assunto nacional que afeta este estado").
- Matéria de política **não pode ser patrocinada** (o sistema desliga).
- Pautas enviadas pelo site de política chegam na mesma fila de pautas, marcadas como política.

### No site

- Capa igual à do portal de notícias (urgente, carrossel, destaques, feed com "Veja mais", editorias, mais lidas, rádio).
- **Sua região**: o leitor escolhe estado e cidade (IBGE); a capa mostra primeiro a política de lá e o topo ganha o atalho.
- **Política por estado** (`/estados`): as 27 UFs com quantas matérias cada uma tem.
- **Estado e cidade** (`/estado/sp`, `/estado/sp/1234`): feed do lugar, cidades com matérias (com contagem) e filtro por esfera.
- **Nacional** (`/nacional`): Congresso, governo federal, tribunais superiores.
- Filtro **estado → cidade → esfera** também em editorias, vídeos, últimas e busca (fica no endereço: `?uf=SP&cidade=…&esfera=municipal`).
- Menu da esquerda para a direita (celular) com busca, capa, editorias, sua região e todos os sites da Daquebrada.
- Expediente com os compromissos da cobertura política (apartidário, direito de resposta, fontes oficiais, pesquisas só registradas).

### Editorias iniciais

Câmaras e prefeituras · Estados e DF · Congresso Nacional · Governo federal · Justiça e controle · Eleições · Fiscalize · Entrevistas · Opinião. Dá para renomear, recolorir, criar e desativar em **Painel → Notícias → Editorias**.

### Para pôr no ar

1. `php artisan migrate` (000044).
2. DNS de `politica.daquebrada.app.br`, nome no certificado (linha do `certbot` no topo do nginx) e recarregar o nginx.
3. `POLITICA_FRONTEND_URL=https://politica.daquebrada.app.br` no `.env` da API; `politica-web/.env` a partir do `.env.example`; `npm install` e build (o `deploy-producao.sh` já inclui).
4. Estados e municípios precisam estar importados (`php artisan geo:ibge`, já usado pelo Cultura e pelo Profissionais).

### Também no Notícias da Quebrada

Os mesmos filtros (estado → cidade → esfera, `/estados`, `/estado/{uf}/{cidade}`, `/nacional`) valem em noticias.daquebrada.app.br. No painel, todas as matérias usam o seletor do IBGE.

<!-- fonte: docs/MOTORISTA_DA_QUEBRADA.md -->
## Motorista da Quebrada

**motorista.daquebrada.app.br** (`motorista-web/`, porta de desenvolvimento 5184). App de corridas no jeito da Uber, só que mais simples: carro, moto (mototáxi), entregas, carro grande (6 lugares) e fretes e mudanças, com motoristas da região. Backend em `App\Domains\Rides` (migração 000045, ADR-059, regra 19 do CLAUDE.md).

> Nada deste módulo foi executado nem testado. Google Maps e Mercado Pago dependem de chaves no `.env` e de testes com contas reais na VPS.

### Como funciona

**Passageiro**
1. Abre o site: o mapa mostra os motoristas disponíveis por perto (radar com posição aproximada, sem nome) e quantos há em cada categoria.
2. Marca embarque e destino (busca do Google pelo backend, lugares recentes ou "marcar no mapa" arrastando o pino).
3. Vê a lista de motoristas disponíveis com o **preço de cada um** (tabela própria), tempo até chegar, nota, veículo e formas de pagamento. A lista abre com o **menor preço primeiro** (empate: o mais perto) e pode ser ordenada por mais perto ou melhor nota; quem escolhe é o passageiro. Cada motorista mostra a taxa por km ao lado do total, e o passageiro pode definir até quanto aceita pagar por km para ver só quem está dentro do limite. Se o preço subir depois da cotação, o pedido é recusado e a tela mostra o novo valor.
4. Escolhe o motorista e a forma de pagamento (dinheiro, Pix ou maquininha do motorista). Entregas e fretes pedem o que será levado, quem recebe e o tamanho; fretes podem ter ajudantes.
5. O motorista tem 40 s para aceitar. Se recusar ou não responder, o passageiro escolhe outro.
6. Acompanha o carro no mapa, confere a placa e diz o **PIN de 4 números** para a viagem começar. Chat da corrida, "Compartilhar viagem" (link para família, válido até 1 h depois do fim) e botão de emergência 190.
7. No fim: valor a pagar, chave Pix do motorista (aparece só com a viagem em andamento), avaliação e cupons de lojas liberados.

**Motorista**
1. Entra com a conta Google, preenche dados (cidade pelo IBGE), veículos (placa antiga ou Mercosul, categorias que atende) e envia CNH com EAR, CRLV de cada veículo, antecedentes e selfie com a CNH.
2. Monta a tabela de preço por categoria (bandeirada, km, minuto, mínima e ajudante no frete) com simulação. Em **Dirigir agora**, um botão deslizante muda só o valor do km, com a contagem real de corridas pedidas na última hora e de motoristas disponíveis perto. Corrida já pedida mantém o preço.
3. Escolhe formas de pagamento e a chave Pix. Pode ligar a conta Mercado Pago (estrutura para a próxima fase; nada é cobrado pelo app agora).
4. Manda para a equipe. Aprovado, fica **Disponível** no painel "Dirigir": o site envia a posição a cada 10 s só com a tela aberta (tela fica acesa), recebe o pedido com contagem regressiva, aceita, navega pelo Google Maps ou Waze, marca "Cheguei", digita o PIN, conclui (pode baixar o valor, nunca aumentar) e avalia o passageiro.
5. Vê corridas feitas, ganhos por dia e por forma de pagamento e adere (ou não) a promoções de desconto.

**Equipe** (`/admin/motorista`): fila de cadastros, documentos (arquivo privado, cada abertura auditada), veículos, aprovar/recusar/suspender com recado, radar ao vivo com posição exata (auditado), corridas por status ou código e promoções.

### Promoções com lojistas da quebrada
- **Cupom da loja** (`store_coupon`): ao concluir uma corrida, o passageiro recebe o cupom (código fixo ou um por pessoa), opcionalmente só se a corrida terminar a até X metros da loja. Não custa nada ao motorista.
- **Desconto na corrida** (`ride_discount`): porcentagem ou valor fixo (com teto), por categoria, cidade/UF e período. Só vale com motoristas que **aderirem** no painel deles — o desconto sai do preço do motorista e aparece já descontado na lista do passageiro.
- A loja é ligada por link (`merchant_url`, ex.: página no Lojas da Quebrada). O projeto Lojas da Quebrada não é alterado.

### Google Maps Platform
- Backend (`GOOGLE_MAPS_SERVER_KEY`, restringir por IP da VPS): Places API (New) para sugestões e detalhes, Geocoding API para o endereço de um ponto, Routes API para distância, tempo e traçado. Respostas em cache (rota 10 min; endereço e lugar 24 h).
- Site (`VITE_GOOGLE_MAPS_BROWSER_KEY`, restringir ao domínio): mapa com Maps JavaScript API. Sem chave, o mapa usa MapLibre (`VITE_MAP_STYLE_URL`).
- Sem chave de servidor, a busca de endereço fica desligada (só "marcar no mapa") e a rota vira estimativa (linha reta × 1,35 a 24 km/h), indicada como "estimativa" na tela.

### Mercado Pago (estrutura, desligado)
- OAuth por motorista: `POST /motorista/painel/mercadopago/conectar` devolve a URL de autorização; o retorno (`GET /motorista/mercadopago/callback`) troca o código pelo token e guarda `access_token`/`refresh_token` criptografados.
- `config('onibus.rides.checkout_enabled')` fica `false`. Cobrar pelo app exige implementar a preferência de pagamento com o token do motorista, webhooks e testes com contas reais — **não declarar como pronto antes disso**.

### Configuração
Backend `.env`:
```
MOTORISTA_FRONTEND_URL=https://motorista.daquebrada.app.br
GOOGLE_MAPS_SERVER_KEY=
MERCADOPAGO_CLIENT_ID=
MERCADOPAGO_CLIENT_SECRET=
MERCADOPAGO_REDIRECT_URI=https://api.daquebrada.app.br/api/v1/motorista/mercadopago/callback
```
`motorista-web/.env`: `VITE_API_URL`, `VITE_REVERB_*`, `VITE_MAP_STYLE_URL`, `VITE_GOOGLE_MAPS_BROWSER_KEY`, `VITE_GOOGLE_MAPS_MAP_ID` (opcional).

Agenda (`routes/console.php`): `motorista:expire-requests` (a cada minuto) e `motorista:sweep-drivers` (a cada 5 min).

DNS: registro `motorista` apontando para a VPS; incluir `-d motorista.daquebrada.app.br` no certbot (lista em `infrastructure/nginx/production.conf`).

### Privacidade e segurança
- Posição do motorista só com o site aberto e disponível; apagada ao ficar indisponível ou pela agenda quando para de mandar sinal.
- Radar público: posição arredondada (~110 m), sem nome nem placa. Equipe vê a posição exata, com auditoria.
- Telefones não aparecem para ninguém fora da equipe; conversa pelo chat da corrida. Telefone de quem recebe a entrega fica criptografado e só aparece ao motorista da corrida.
- Documentos em disco privado; antecedentes e selfie apagados depois da aprovação.
- Limites: 20 pedidos por hora por passageiro, 6 tentativas de PIN por corrida.

### Pendências
Ver `docs/PENDENCIAS.md` (seção Motorista): chaves do Google, credenciais do Mercado Pago, regras municipais de transporte por aplicativo e mototáxi, termos de uso.

### App Android
O app nativo fica em `motorista-app/` (React Native + Expo). Como gerar o APK: `motorista-app/README.md`.

<!-- fonte: docs/BARBEIROS_DA_QUEBRADA.md -->
## Barbeiros da Quebrada (barbeiros.daquebrada.app.br, ADR-088)

Marketplace de barbearias da quebrada: o cliente acha a barbearia perto, marca horário com o barbeiro, entra na fila pelo celular, paga o sinal online (quando a barbearia liga), avalia e posta o corte num feed. A barbearia tem painel com agenda dos barbeiros, fila, caixa com comissão, clientes e campanhas. A loja de produtos masculinos vem de uma loja **Nuvemshop** da plataforma.

- Site: `barbeiros-web/` (React 19, Vite 7, Tailwind 4, porta 5191). Visual "barba & shop": preto, creme, amarelo da marca como latão, vermelho de poste de barbeiro, títulos em Oswald.
- API: `backend/app/Domains/Barbearia` (tabelas `bb_*`, migração 000070), controllers em `Api/V1/Barbeiros/` e `Api/V1/Admin/BarbeariaAdminController`.
- Superadmin: `frontend` → `/admin/barbeiros` (indicadores, barbearias, moderação, loja).
- Login: Google, conta única do ecossistema (`?app=barbeiros` na lista fechada `FRONTS`).

### Páginas do site

| Rota | O que tem |
|---|---|
| `/` | Busca, "perto de mim", barbearias, feed, produtos, chamada para barbearias |
| `/barbearias` | Busca por nome/bairro, filtros (aberta agora, fila aberta, serviço, cidade), ordem por distância ou nota |
| `/b/:slug` | Vitrine: fotos, serviços com preço, barbeiros, horário, cortes do feed, avaliações, seguir/ofertas, entrar na fila |
| `/b/:slug/agendar` | Serviços → barbeiro (ou qualquer um) → dia e horário livres → confirmar (cupom, observação, aceite de ofertas) → pagamento do sinal se exigido |
| `/fila/:token` | Posição na fila em tempo real, sem login (o link fica com o cliente) |
| `/meus-horarios` | Próximos e anteriores, cancelar dentro da janela, pagar sinal pendente, avaliar |
| `/avisos` | Avisos da conta: confirmações, ofertas das barbearias seguidas (com opção de sair) |
| `/feed`, `/feed/novo` | Mini rede social de cortes: postar foto (vira WebP), marcar barbearia e barbeiro, curtir, comentar, denunciar |
| `/loja`, `/loja/:id` | Produtos copiados da Nuvemshop; o botão leva ao produto na loja Nuvemshop, onde a compra acontece |
| `/para-barbearias` | Apresentação e cadastro da barbearia |
| `/painel/:id/*` | Painel da barbearia (abaixo) |

### Painel da barbearia

Papéis: dono, gerente, barbeiro, recepção. Cada tela confere a permissão no servidor (`ShopAccess`); o barbeiro vê só a própria agenda e as próprias comissões.

- **Hoje**: resumo do dia, próximo cliente, fila, vendas.
- **Agenda**: grade por barbeiro, encaixe pelo balcão, bloqueios (almoço, folga), mudar situação (chegou, atendendo, concluído, faltou, cancelado). Dois horários no mesmo minuto não passam: a reserva trava o barbeiro (`lockForUpdate`).
- **Fila**: abrir/fechar, chamar, atender, concluir, saiu; tempo estimado calculado pela duração dos serviços.
- **Caixa**: venda de serviços e produtos do balcão, desconto (limite para quem não é gerente), cupom, forma de pagamento, cancelamento com motivo, fechamento do dia com conferência da gaveta. Registro gerencial, sem valor fiscal.
- **Comissões**: por barbeiro e período, sobre o valor com desconto, percentual do barbeiro ou do serviço.
- **Clientes**: quem tem conta e já foi atendido (visitas, gasto, última visita, se aceita ofertas). Telefone e e-mail não aparecem (LGPD).
- **Campanhas**: novidade, desconto (cria cupom) ou produto, para todos os seguidores que aceitaram ofertas, sumidos há N dias ou quem fez um serviço. Entrega só dentro do site (aviso), nunca WhatsApp, SMS ou e-mail; até 4 envios a cada 30 dias.
- **Avaliações**: responder; **Serviços e produtos**; **Equipe** (convite por e-mail da conta, horários, comissão); **Vitrine** (dados, fotos, endereço, horários, regras de agendamento); **Pagamentos** (ligar a conta Mercado Pago da barbearia).

### Pagamento do sinal (Mercado Pago)

- Cada barbearia liga a **própria** conta (OAuth); o dinheiro vai direto para ela. A plataforma não cobra taxa.
- Checkout Pro com o token da barbearia. O horário fica "aguardando pagamento" por `pay_timeout_min` e é liberado sozinho (`barbeiros:expire-pending`, a cada 5 min).
- **Aprovação só pelo webhook assinado** (`MpSignature`), conferida em `/v1/payments/{id}` (valor e moeda). O retorno do navegador nunca aprova nada.
- Pago depois de cancelado → estorno automático. Cancelamento pelo cliente dentro da janela → estorno do sinal.
- Desligado por padrão: `BARBEARIA_CHECKOUT_ENABLED=false`. **Não testado com credenciais reais.**

### Loja Nuvemshop

Documentação oficial lida em 19/12/2026 (nuvemshop.dev): API `https://api.nuvemshop.com.br/2025-03/{store_id}`, cabeçalho `Authorization: Bearer` e `User-Agent` obrigatório, paginação por `Link` (até 200 por página), limite de 2 pedidos por segundo.

1. Criar o app no portal de parceiros da Nuvemshop, com permissão **read_products** e URL de redirecionamento `https://api.daquebrada.app.br/api/v1/barbeiros/nuvemshop/retorno`.
2. Preencher `NUVEMSHOP_APP_ID`, `NUVEMSHOP_CLIENT_SECRET` e `NUVEMSHOP_USER_AGENT` (ex.: `Daquebrada (contato@…)`).
3. No superadmin → Barbeiros → Loja: **Conectar loja** (instala o app na loja da plataforma; o código vale 5 minutos) e **Sincronizar agora**. Depois disso sincroniza a cada 30 minutos (`barbeiros:loja-sync`).
4. Produtos sem estoque ou despublicados somem da vitrine; a compra é sempre na Nuvemshop (carrinho, frete e pagamento de lá). **Não testado com uma loja real.**

### Feed e moderação

- Post com selo **verificado** quando ligado a um atendimento concluído naquela barbearia.
- A barbearia pode tirar a marcação dela de um post; o autor apaga o próprio post.
- 3 denúncias escondem o conteúdo até a decisão do superadmin (manter ou remover), tudo auditado.

### Segurança e privacidade

- Isolamento por barbearia em todas as rotas do painel (`access->member()`), conferido por `scripts/audit-tenant.py`.
- Nome e telefone do cliente de balcão, e tokens do Mercado Pago/Nuvemshop, gravados criptografados.
- Superadmin vê indicadores, vitrines e conteúdo denunciado; não vê agenda, caixa nem clientes das barbearias.

### Testes

- `php scripts/barbearia-selftest.php` — motores puros (horários livres, comissão, cupom, fila, regras de sinal e cancelamento, leitura da Nuvemshop): 7 grupos, 0 falhas aqui.
- `php artisan test --filter=Barbeiros` — 8 testes de fluxo (publicação e isolamento, agendamento sem duplicidade, caixa e comissão, fila, campanha com aceite e cupom, avaliação/feed/moderação, sincronização Nuvemshop com `Http::fake`, webhook com assinatura errada). **Rodar no servidor.**
- Site percorrido no navegador (computador e celular) com API simulada: todas as páginas sem erro de console.

<!-- fonte: docs/BOTECOS_DA_QUEBRADA.md -->
## Botecos da Quebrada

Guia de bares, restaurantes e lanches da quebrada, com o concurso gastronômico **Comida de Boteco's da Quebrada**. Endereço: `botecos.daquebrada.app.br`. Código: `botecos-web/` (site, painel do lojista e área do jurado), `App\Domains\Botecos` (regras), tabelas `bt_*` (migrações 000083 e 000084) e `/admin/botecos` (equipe). Decisões: ADR-100 e ADR-101.

Visual: o padrão do ecossistema (amarelo `#FFD500`, preto `#171717`, cinza claro, fonte do sistema), com a barra amarela, o menu lateral e o mosaico iguais aos do Gambiras. A marca é a caneca de chopp no quadrado amarelo; a imagem de compartilhamento sai de `scripts/generate-og-images.py`.

### Quem usa o quê

| Pessoa | Onde | O que faz |
|---|---|---|
| Visitante | site público, sem login | busca por prato, lugar ou bairro, categorias, "perto de mim", mapa, página do estabelecimento, concurso |
| Lojista | `/cadastrar` e `/painel` (conta Google do ecossistema) | dados, ponto no mapa, horário, fotos, cardápio, números da página, inscrição no concurso, prêmios e selos |
| Jurado | `/jurado` (conta Google do e-mail convidado) | aceita o convite, vê as visitas e envia a ficha pelo celular |
| Equipe | `/admin/botecos` e `/admin/botecos/concurso` | aprovação, listas, patrocinadores, planos, edições, jurados, visitas, notas, resultado, prêmios e relatórios |

Papéis da equipe (além do superadministrador): **Administrador do Botecos** faz tudo; **Moderador** cuida só dos cadastros e fotos; **Comercial** cuida de patrocinadores, planos, destaques e relatórios. As notas só aparecem para quem organiza o concurso. O **Coordenador municipal** cuida de uma cidade (veja abaixo).

### Cidades

O guia segue Estado → Município → Bairro → Estabelecimento, e nenhum cadastro é enviado sem cidade e bairro. Começa com Luziânia (`/luziania`), Cidade Ocidental (`/cidade-ocidental`), Valparaíso de Goiás (`/valparaiso-de-goias`) e Novo Gama (`/novo-gama`). A página da cidade mostra categorias, bairros, destaques, lugares, mapa, participantes do concurso, notícias da editoria Gastronomia e agenda. Seção sem conteúdo não aparece.

- **Cidade nova:** `/admin/botecos`, aba Cidades e coordenadores, Nova cidade. Ela ganha página, entrada no início e lugar no sitemap, sem mexer no código.
- **Cidade desligada:** sai do menu e não recebe cadastro novo; os lugares publicados continuam na busca.
- **Bairro fora da lista:** o lojista escreve o nome e, quando a equipe aprova, ele entra na lista oficial. Confira a grafia antes de aprovar.

#### Coordenador municipal

A pessoa entra uma vez com o Google e a equipe dá o acesso pelo e-mail, escolhendo a cidade. Na própria cidade, pode aprovar e acompanhar cadastros, organizar as visitas dos jurados, ver os indicadores e escrever reportagens e eventos, que passam pela revisão da redação e do Eventos. Não aprova o próprio estabelecimento, não vê notas e não muda regras, inscrições, resultado ou prêmios.

#### Concurso na região

A edição vale para todas as cidades ligadas, ou só para as marcadas. A ficha, os pesos e o desempate são os mesmos em todas. O público vê a classificação da região, de cada município e os destaques por categoria. Prêmio "de cada município" é marcado na aba Prêmios, se o regulamento previr, e entregue ao primeiro colocado de cada cidade.

#### Indicadores

Por município: lugares, bairros, cadastros em análise, participantes, visitas de jurados, avaliações, visualizações, cliques no WhatsApp e rotas, mais os lugares mais acessados e a planilha. As visualizações contam uma vez por pessoa a cada 30 minutos.

### Caminho completo

1. O lojista preenche o cadastro e envia. Falta algo obrigatório: a tela diz o quê.
2. A equipe aprova, ou pede ajuste com o motivo.
3. O estabelecimento aparece na página da cidade, na busca, no mapa e no sitemap, com página própria em `/estabelecimento/nome-do-boteco`.
4. O visitante chama no WhatsApp ou abre a rota. O clique é contado no servidor, e o número nunca vai na página.
5. A equipe cria a edição (datas, regulamento, categorias, pesos e desempates) e publica.
6. O lojista inscreve um prato e aceita o regulamento. A equipe aprova a inscrição.
7. A equipe convida os jurados e distribui as visitas. O sistema não deixa jurado avaliar o próprio estabelecimento.
8. O jurado visita, preenche 16 notas (4 critérios com 4 itens, de 0 a 10, de meio em meio ponto) e envia.
9. O sistema calcula médias e classificação. Terminado o período, a equipe publica o resultado, que fica congelado.
10. Os prêmios por colocação são entregues automaticamente aos vencedores, com certificado, selo e, se o prêmio tiver, destaque no portal por um período.

### Regras que não mudam sem aprovação

- **Ficha enviada não se altera.** Cada ficha tem uma assinatura (HMAC) encadeada com a anterior da mesma edição, e o painel avisa se algo foi mexido no banco. Engano se resolve com anulação com motivo, que libera uma ficha nova e fica no histórico.
- **Notas individuais e comentários dos jurados são internos.** O público vê só a média. Cada consulta às fichas é auditada.
- **Classificação parcial** só aparece se a edição permitir.
- **Privacidade:** responsável, e-mail e razão social são criptografados. A posição do visitante serve só para calcular a distância e não é guardada; a do jurado vira só a distância até o endereço. As fotos da visita ficam em disco privado.
- **Google Meu Negócio:** é só um link. O cadastro não dá acesso à conta Google do estabelecimento.
- **Destaque pago** aparece como "Patrocinado"; destaque ganho no concurso, como "Destaque premiado". Preço só no banco, e nada é cobrado pelo sistema: a equipe liga o plano depois de receber.

### Nota e desempate

Média do critério = média dos 4 itens. Média da ficha = média dos critérios pelo peso da edição (peso 1 para todos, se nada for mudado). Nota do participante = média das fichas válidas, com 2 casas. O empate segue a ordem escolhida na edição. As contas de conferência foram feitas à mão em `backend/tests/Botecos/engine_cases.php` e rodam com `php scripts/botecos-selftest.php`.

### Busca e compartilhamento

O nginx entrega a robôs (Google, WhatsApp, Facebook) uma página pronta com título, foto, texto e dados schema.org, por `/api/v1/botecos/og/...`. O sitemap sai de `/sitemap.xml`. Painel, área do jurado e certificados ficam fora da busca. A análise de visitas usa as integrações de marketing do ecossistema, só com consentimento.

### Para publicar

Siga a seção Botecos em `docs/CHECKLIST_VPS.md`.

### Testes

`php artisan test --filter=Botecos` (fluxo completo, permissões, integridade das fichas, todas as rotas) e `php scripts/botecos-selftest.php` (notas, desempates e horários).

<!-- fonte: docs/MECANICOS_DA_QUEBRADA.md -->
## Mecânicos da Quebrada

Marketplace de oficinas mecânicas, com mapa, avaliações e agendamento pelo site. Endereço: `mecanicos.daquebrada.app.br`. Código: `mecanicos-web/` (site e painel da oficina), `App\Domains\Mecanica` (regras), tabelas `me_*` (migração 000085) e `/admin/mecanicos` (equipe). Decisão: ADR-102.

Visual: o padrão do ecossistema (barra amarela, menu lateral e mosaico). A marca é o carro no elevador.

### Quem usa o quê

| Pessoa | Onde | O que faz |
|---|---|---|
| Visitante | site público, sem login | mapa e lista, filtros, página da oficina, WhatsApp, ligação, rota, vídeos e pedido de horário |
| Cliente com conta | `/meus-agendamentos` | guarda e acompanha agendamentos, avisos e avaliação |
| Mecânico | `/cadastrar` e `/painel` | uma ou mais oficinas: dados, fotos, vídeos, serviços, agenda, respostas, números, Google e equipe |
| Equipe | `/admin/mecanicos` | aprovação, moderação, especialidades, cidades, pessoas, destaque, integrações, planilha e auditoria |

Papéis da equipe (além do superadministrador): **Administrador do Mecânicos** faz tudo, menos nomear administradores e ver a auditoria; **Moderador** cuida de cadastros e conteúdo; **Comercial** cuida de destaque e planilha.

Papéis da oficina: **Responsável** faz tudo; **Gerente** faz tudo, menos equipe e Google; **Atendente** só vê e trata agendamentos. O convite é pelo e-mail e só vale depois de aceito.

### Situação do cadastro

Rascunho → Pendente → Em análise → Aprovado, Rejeitado (com motivo, pode corrigir e reenviar) ou Suspenso. Só aprovada aparece no site. O responsável pode tirar do ar e voltar quando quiser.

### Agenda

- **O banco é a fonte da verdade.** O Google Agenda bloqueia horários e recebe os eventos, mas o agendamento existe mesmo se o Google falhar.
- Os horários livres saem do motor `Engine\Slots`: funcionamento, almoço, folgas, feriados, férias, bloqueios, duração, intervalo, antecedência, limite por dia, veículos ao mesmo tempo e recursos (mecânico, elevador, box).
- O pedido confere tudo de novo dentro de uma transação que trava a oficina. Dois pedidos para o mesmo horário: um entra, o outro recebe "Este horário não está mais livre".
- Pedido pendente segura o horário até a oficina responder. A oficina pode ligar a confirmação automática; com o Google Agenda dela fora do ar, o pedido fica pendente mesmo assim.
- O cliente acompanha por um link próprio, sem precisar de conta, e pode cancelar ou remarcar até o prazo da oficina.
- **Mudança feita no Google** (evento apagado ou movido) vira conflito: a oficina escolhe qual horário vale. Nada muda sozinho.
- Envio ao Google que falha fica pendente e é repetido, com registro em Google › Registro das sincronizações.

### Google: três coisas separadas

| Recurso | Para quê | O que precisa |
|---|---|---|
| Places e Maps | achar a oficina no cadastro, mapa e nota do Google | chaves de servidor e de navegador, faturamento |
| Google Agenda | bloquear horários e criar eventos | Calendar API e verificação do aplicativo pelo Google |
| Perfil da Empresa | provar que a oficina é da pessoa | aprovação do Google para usar as APIs |

- Do Google só se guarda o código do lugar (Place ID). Nome, endereço e nota são buscados na hora e não ficam no banco.
- A nota do Google só aparece com o mapa do Google, como os termos dele pedem. Sem a chave de navegador, o site usa o OpenStreetMap e mostra só o botão "Ver no Google".
- A nota do Google e a do Da Quebrada nunca são somadas, e o mecânico não edita nenhuma das duas.
- Situação: **Localização encontrada no Google** (escolheu na busca), **Cadastro reivindicado** (diz que é dele) e **Propriedade comercial verificada** (o Perfil da Empresa confirmou, ou a equipe conferiu um documento e registrou o que viu). Trocar o lugar derruba a verificação.
- `MECANICOS_GOOGLE_DAILY_LIMIT` limita as consultas por dia. Zero desliga.

### Avaliações

Cinco notas (atendimento, qualidade, prazo, organização e custo-benefício), uma por pessoa e oficina, sempre com conta. Quem teve atendimento concluído ganha o selo "Cliente com serviço realizado". A oficina responde, mas não apaga. Denúncia vai para a equipe; três denúncias escondem a avaliação até a conferência. Quem trabalha na oficina não pode avaliá-la.

### Regras que não mudam sem aprovação

- O WhatsApp e o site abrem por redirecionamento do servidor, que conta o toque. O número do WhatsApp não vai na API pública.
- Os números contam uma vez por pessoa a cada 30 minutos, só como soma do dia.
- Tokens do Google, documento, responsável, e-mail, telefone, placa e descrição do problema são criptografados. A equipe acompanha agendamentos sem ver os dados do cliente.
- O cliente pode apagar os próprios dados do agendamento pelo link. A oficina perde o contato, e o evento sai do Google.
- A localização só é usada quando a pessoa toca em "Perto de mim" e não é guardada.
- Vídeo só do YouTube: guarda-se o código do vídeo, nunca HTML, e o player é o sem cookies.
- Destaque pago aparece como "Patrocinado". Nada é cobrado pelo sistema.
- Aviso só é marcado como enviado depois que o servidor de e-mail aceita. Mensagem automática de WhatsApp não existe até haver provedor oficial.

### Cidades

Luziânia, Cidade Ocidental, Valparaíso de Goiás e Novo Gama já têm página (`/oficinas/luziania-go` etc.). Cidade nova: `/admin/mecanicos`, aba Especialidades e cidades. Entra no menu, no sitemap e na busca, sem mexer no código.

### Busca e compartilhamento

O nginx entrega a robôs uma página pronta com título, foto, texto e dados schema.org (`AutoRepair`), por `/api/v1/mecanicos/og/...`. A nota do Google nunca entra no schema.org. O sitemap sai de `/sitemap.xml`. Painel, login e links de agendamento ficam fora da busca.

### Conferência

`php scripts/mecanicos-selftest.php` (contas feitas à mão, sem Laravel) e `php artisan test --filter=Mecanicos`.

### Para publicar

Siga a seção Mecânicos em `docs/CHECKLIST_VPS.md`.

<!-- fonte: docs/TV_DA_QUEBRADA.md -->
## TV da Quebrada

Plataforma de programação de TV da comunidade: canais, programas para ver quando quiser, grade com horários e transmissões ao vivo. Endereço: `tv.daquebrada.app.br`. Código: `tv-web/` (site), `App\Domains\Tv` (regras), tabelas `tv_*` (migração 000086) e `/admin/tv` (painel da equipe). Decisão: ADR-103.

Visual próprio, pensado para televisão: fundo escuro, amarelo só para o que está em foco, e as seis barras de cor da marca, uma para cada canal.

### Quem usa o quê

| Pessoa | Onde | O que faz |
|---|---|---|
| Visitante | site, sem login | canais, programas, programação, ao vivo, pesquisa, compartilhar, denunciar e pedir remoção |
| Pessoa com conta | `/minha-tv` | lista para ver depois e continuar de onde parou, em qualquer aparelho (sem conta também funciona, mas fica só naquele aparelho) |
| Colaborador | `/admin/tv` | cadastra os próprios programas e envia para aprovação |
| Editor | `/admin/tv` | todos os programas, a grade e a audiência |
| Moderador da plataforma | `/admin/tv` | só denúncias e pedidos de remoção |
| Superadministrador | `/admin/tv` | tudo: transmissões, canais, banners, início, equipe, configurações e auditoria |

Três regras se ligam e desligam em Configurações: colaborador precisa de aprovação (ligada), editor pode publicar (ligada) e editor também aprova colaborador (desligada). O papel é dado na aba Equipe, pelo e-mail de quem já entrou uma vez.

### O site

- **Início:** banners grandes e fileiras de programas. A ordem, os títulos e o que cada fileira mostra são do painel. Fileira vazia não aparece. Sem banner no ar, fica a abertura "TV da Quebrada, a televisão da nossa comunidade".
- **Canal** (`/cultura`, `/turismo`…): programas com filtro por categoria. O menu é a lista de canais do painel.
- **Programa** (`/programa/nome`): vídeo, descrição, pessoas, temporadas e episódios, próximas exibições e parecidos. O programa de 18 anos pede confirmação antes de tocar.
- **Programação:** hoje, amanhã, semana, dia anterior e seguinte, com filtro por canal. Horário de Brasília por padrão.
- **Controle remoto e teclado:** as setas andam pela tela, Enter abre, Voltar ou Esc volta para o mesmo cartão e a mesma rolagem. No vídeo: Enter ou espaço pausa, setas avançam 10 segundos, M tira o som, F abre em tela cheia.
- Em telas grandes o texto e os ícones crescem, porque a pessoa está longe.

### O que quer dizer cada aviso

| Aviso | Significado |
|---|---|
| **Ao vivo** | transmissão ligada pela equipe **e com sinal na fonte** |
| **Próxima transmissão** / **Programado** | tem dia e hora, ainda não começou |
| **No ar agora** | o programa gravado que está na grade neste horário; dá para acompanhar do ponto em que a TV está |
| **Encerrado** | já passou |

A cada minuto o servidor confere a fonte (`tv:signal`). Três falhas seguidas tiram o selo e o player. No YouTube, a conferência usa a API de dados com `YOUTUBE_API_KEY`. Sem a chave o sistema não tem como saber do sinal: vale a confirmação de quem pôs no ar, e a transmissão para no horário de término (ou após 6 horas, se não houver horário).

### Fontes de vídeo

| Fonte | Como entra |
|---|---|
| YouTube (vídeo ou ao vivo) | cola-se o link; guarda-se só o código do vídeo. O player oficial, no modo sem cookies, só carrega depois do toque em Assistir |
| MP4 | link `https` de um domínio liberado em Configurações |
| HLS (`.m3u8`) | link `https` de um domínio liberado; troca de qualidade quando a lista oferece |
| Arquivo enviado pelo painel | botão Enviar arquivo de vídeo, no cadastro. O arquivo vai direto para o Bunny Stream, que devolve uma lista HLS |

- **O servidor nunca guarda nem retransmite vídeo.** O arquivo vai direto da fonte para quem assiste.
- HLS e MP4 em outro domínio: a fonte precisa permitir acesso de outros sites (CORS).
- Ninguém cola HTML ou código. Só endereço, conferido no servidor.

### Enviar arquivo de vídeo

Fica desligado até existir uma conta no serviço. Para ligar:

1. Criar a conta em bunny.net e, em **Stream**, uma biblioteca de vídeo. Escolher a região de armazenamento e deixar ligadas só as qualidades usadas (360p, 720p e 1080p bastam), porque cada uma ocupa espaço.
2. Na biblioteca, abrir **API** e copiar Video Library ID, CDN Hostname, API Key e Read-Only API Key para `/admin/tv`, aba Configurações.
3. No mesmo lugar do Bunny, colar em **Webhook** o endereço que o painel mostra.
4. Em **Security**, não ligar bloqueio por domínio nem autenticação por token: a Roku não informa domínio e o vídeo não tocaria.

Depois disso, o botão aparece no cadastro do programa e do episódio. A tela precisa ficar aberta até o envio terminar; se a internet cair por alguns instantes, ele continua de onde parou. O vídeo pode ser salvo na hora e publicado quando ficar pronto. Vídeo sem uso se apaga em Vídeos enviados.

**Preço do Bunny Stream, lido em 26/12/2026** (confirmar em bunny.net antes de contratar): US$ 0,01 por GB guardado ao mês, US$ 0,045 por GB assistido na América do Sul (ou US$ 0,005 na rede de volume), conversão padrão sem custo e mínimo de US$ 1 ao mês.

### Direito de exibição

Todo programa só é publicado com responsável e base da autorização (produção própria, autorizado, licença ou domínio público). Poder incorporar um vídeo do YouTube não é autorização. Se a autorização tem prazo, o vídeo sai do ar sozinho no fim dele. O pedido de remoção chega na aba Denúncias, com o que foi declarado no cadastro.

### Audiência e privacidade

- Reprodução é o vídeo que começou. Visualização é 30 segundos assistidos, ou metade de um vídeo curto. O tempo é medido pelo relógio do servidor, e recarregar a página não conta de novo.
- Guardam-se só somas por dia, por programa e tipo de aparelho. Sem IP, sem identificação de quem assistiu.
- Histórico e lista só vão para o servidor quando a pessoa entra na conta, com botão para apagar. Texto e contato de denúncia ficam criptografados. O pedido de exclusão da conta leva os dois junto.
- Imagens viram WebP sem EXIF.

### Publicidade

Usa o módulo de anúncios que já existe, no espaço `tv_banner` ("TV: banner patrocinado"), sempre identificado. Programa com patrocinador mostra "Patrocinado por". Nada é cobrado pela TV.

### Para publicar

Passos em `docs/CHECKLIST_VPS.md`. Resumo: `TV_FRONTEND_URL`, migração 000086, semeadores de papéis e de anúncios, build do `tv-web`, bloco do Nginx e domínio no certificado.

### Para programar

- Motores puros em `Engine/{Source,Guide,Audience}`; caso novo entra em `tests/Tv/engine_cases.php` (`php scripts/tv-selftest.php`).
- Tela nova de primeiro nível no site entra em `TvCatalog::RESERVED` e na lista do Nginx, para nenhum canal pegar o mesmo endereço.
- Permissão da equipe em `TvCatalog::PERMS`; publicação e aprovação em `TvAccess`.
- Player: `tv-web/src/player/engines.ts` (YouTube e arquivo) e `Player.tsx` (controles). Setas: `tv-web/src/app/remote.ts`.

### Ainda não testado ou não incluído

- Player e transmissão reais do YouTube, e a conferência com a chave da API: no ambiente de programação o YouTube é bloqueado e foi usado um player simulado.
- Fonte HLS e MP4 reais de terceiros, televisores e controles remotos físicos, iPhone e iPad de verdade.
- Envio de arquivo com uma conta real do serviço de vídeo.
- Comentários e cobrança: não fazem parte desta etapa. O app para Roku está em `docs/TV_ROKU.md`.

<!-- fonte: docs/TV_ROKU.md -->
## TV da Quebrada na Roku

App para televisores e aparelhos Roku (`tv-roku/`, ADR-104). Lê os mesmos programas, canais, grade e transmissões do painel `/admin/tv`: publicou no painel, aparece na televisão. Não precisa atualizar o app para trocar conteúdo.

### O que aparece no app

A Roku não tem player do YouTube para outros apps e proíbe mandar a pessoa para o app do YouTube. Por isso o app só mostra vídeo em **MP4 ou HLS**. Programa que só tem YouTube continua no site e não aparece no app, em vez de aparecer e não tocar.

| Tela | O que faz |
|---|---|
| Início | o cartão em foco aparece grande no alto; embaixo, "Na TV agora", as fileiras do painel, Continuar assistindo e Minha lista |
| Canal | programas do canal, com filtro por categoria |
| Programa | Assistir ou Continuar, Ver do começo, Pôr na minha lista, temporadas e parecidos |
| Programação | hoje e os próximos seis dias |
| Pesquisar | teclado da Roku, que também aceita voz |
| Vídeo | controles da própria Roku, volta ao ponto onde parou, emenda no próximo episódio |

- "Ao vivo" e "No ar agora" seguem a mesma regra do site: ao vivo só com transmissão ligada e com sinal.
- Programa de 18 anos pede confirmação antes de tocar.
- O app não pede cadastro. Histórico e lista ficam só no aparelho, com botão para apagar em Sobre. A audiência entra na mesma conta do site, sem saber quem assistiu.

### Instalar na sua TV para testar

1. No controle da Roku: **Início 3 vezes, Cima 2 vezes, Direita, Esquerda, Direita, Esquerda, Direita**.
2. Anote o endereço da tela, ative o modo desenvolvedor, aceite os termos e crie uma senha. A TV reinicia.
3. No computador ou celular **no mesmo Wi-Fi**, abra o endereço no navegador. Usuário `rokudev`, senha a que você criou.
4. Em Upload, escolha `tv-da-quebrada.zip` e toque em Install. O app abre sozinho.

Só cabe um app de teste por aparelho; instalar de novo troca o anterior.

#### O que conferir na TV

- [ ] Abrir, andar por todas as telas e voltar; Voltar no início fecha o app
- [ ] Vídeo gravado: pausar, avançar, sair e continuar de onde parou
- [ ] Vídeo HLS e uma transmissão ao vivo de verdade
- [ ] Série: passar sozinho para o próximo episódio
- [ ] Pesquisa por voz
- [ ] Tirar a internet no meio do vídeo e na abertura
- [ ] Link direto com o app aberto (Deep Linking Tester da Roku); no simulador só foi testado na abertura
- [ ] Aparelho Roku simples, com pouca memória

### Publicar

**Beta** (sem análise da Roku): no painel do desenvolvedor, criar um app Beta e enviar o pacote. Vale 120 dias, com até 20 pessoas convidadas por e-mail. Serve para testar em casa de outras pessoas.

**Loja**: app público, com a análise automática e a certificação da Roku. Antes de enviar é preciso ter:

- programas com MP4 ou HLS no ar, com direito de exibição;
- **miniaturas de avanço (trick play) nos vídeos com mais de 15 minutos**: exigência da Roku, ainda não feita. Depende do serviço de vídeo escolhido;
- política de privacidade em `tv.daquebrada.app.br/privacidade` no ar;
- a lista acima conferida em um aparelho real.

O pacote assinado é gerado no próprio aparelho Roku (Packager). **Guarde a senha da assinatura**: sem ela não dá para atualizar o app.

#### Textos e imagens da loja

- **Nome:** TV da Quebrada
- **Descrição curta (até 300):** A televisão da nossa comunidade: shows, notícias locais, cultura, lazer, turismo, gastronomia e moda da região, com programas gravados e transmissões ao vivo.
- **Descrição longa:** A TV da Quebrada reúne o que acontece perto de você: shows e bandas locais, noticiário da região, passeios, bares e restaurantes, moda e a cultura feita aqui. Escolha um canal, veja a programação do dia, continue de onde parou e monte a sua lista. É grátis e não pede cadastro.
- **Imagens:** pôster de 540x405 (o mesmo desenho de `images/icon_fhd.png`) e até seis telas de 1920x1080, tiradas da televisão com conteúdo real.

### Links diretos (pesquisa e voz da Roku)

| `mediaType` | `contentId` | Resultado |
|---|---|---|
| `movie`, `episode`, `shortFormVideo`, `tvSpecial` | número do episódio | toca o vídeo |
| `series` | endereço do programa (`jornal-da-quebrada`) | toca o episódio certo para a pessoa |
| `season` | endereço do programa | abre a página do programa |
| `live`, `liveFeed` | número da transmissão | toca, se estiver no ar |

Endereço que não existe leva ao início.

### Para programar

- `npm ci`, `npm run check` (compilador BrighterScript) e `npm run build` (gera `dist/tv-da-quebrada.zip`; falha acima de 4 MB). `TV_API_URL=http://IP:8000/api/v1 npm run build` aponta para outra API. A CI roda os três.
- Toda chamada passa por `api()` em `components/lib/api.brs`, que envia `?aparelho=roku`. No servidor, `TvApp` filtra o que toca no app e separa o cache.
- Tela nova: componente em `components/screens` com `params`, `go`, `ready`, `shown` e `takeFocus`, aberta por `MainScene`.
- Antes de cada envio, subir `build_version` no `manifest`.
- Ícones e telas de abertura: `python3 scripts/images.py`. Fonte Inter, licença em `fonts/LICENCA-Inter.txt`.

Fontes consultadas em 26/12/2026: developer.roku.com (certificação, manifesto, links diretos, publicação e preparo do aparelho).

# Parte 8 — Marceneiros da Quebrada

<!-- fonte: docs/MARCENEIROS_DA_QUEBRADA.md -->
## Marceneiros da Quebrada

Marketplace e SaaS de marcenaria em **marceneiro.daquebrada.app.br** (ADR-063). Dentro do ecossistema Daquebrada: mesma API Laravel, mesmo login Google, Messenger, Reverb e painel administrativo. Banco PostgreSQL.

> **Situação honesta (13/12/2026):** fases **1 a 4** implementadas (na 4, sem projetos digitais e sem cobrança de assinaturas). Os motores da fase 2 (paramétrico e interpretação) são PHP puro e **foram executados aqui** contra projetos de referência calculados à mão (`php scripts/marcenaria-selftest.php`: 23 ok). O frontend passou em `tsc`/`vite build` e o 3D foi conferido em navegador headless. A camada Laravel (migrações, seeders, rotas, gravação) **não foi executada** (sem Composer neste ambiente). A integração com o Mercado Pago está escrita mas **não testada** e fica desligada até o teste no sandbox. As fases 5 e 6 têm só o modelo de dados.

### 1. Arquitetura

| Camada | Onde |
|---|---|
| Domínio | `backend/app/Domains/Marcenaria/` (`Models`, `Services`, `Support/McCatalog.php`, `Jobs/ProcessMcMedia.php`) |
| API pública | `Api/V1/Marceneiro/MarceneiroPublicController` → `/api/v1/marceneiro/*` |
| Cliente logado | `MarceneiroMeController` → `/api/v1/marceneiro/*` (Sanctum) |
| Painel da empresa (tenant) | `MarceneiroPanelController` → `/api/v1/marceneiro/painel/{workshop}/*` |
| Superadmin | `Admin/MarcenariaAdminController` → `/api/v1/admin/marcenaria/*` (super_admin ou woodwork_admin) |
| Site | `marceneiro-web/` (React 19, Vite, Tailwind v4, TanStack Query, porta 5185) |
| Admin | `frontend/src/modules/admin/MarcenariaAdminPage.tsx` (`/admin/marcenaria`) |
| Banco | migrações 000048 (fundação), 000049 (engenharia), 000050 (comércio/gestão) — tabelas `mc_*`, ver `docs/BANCO_DE_DADOS.md` |

#### Multiempresa (tenant)
- O tenant é a vitrine (`mc_workshops`). Pessoa ↔ empresa por `mc_workshop_members` (papel + situação).
- Toda ação do painel chama `WorkshopAccess::member($user, $workshopId, $permissão)`: sem vínculo ativo ou sem permissão → 403. Depois disso, toda consulta filtra por `workshop_id`.
- Papéis e permissões (`McCatalog::PERMISSIONS`): **owner** (tudo), **manager**, **designer**, **cutting_operator**, **assembler**, **collaborator**. Permissão `x.manage` inclui `x.view`.
- Convites: token aleatório de 40 caracteres, guardado só o hash SHA-256, validade de 7 dias, aceito apenas pela conta com o mesmo e-mail.

#### Regras comerciais
Nada fixo no código. `mc_settings` (via `PlatformSettings`) guarda comissão (pontos-base), comissão mínima, aprovação obrigatória de vitrine, preço do destaque, preço e cota de crédito de IA, validade de orçamento, limite de pedidos por dia, comissão de projetos digitais e publicidade de fornecedores. Campo vazio = recurso sem cobrança/desligado. Toda alteração é auditada.

#### Privacidade e segurança (LGPD)
- CPF/CNPJ (validados por dígito), telefones, endereço da oficina, endereço da visita, e-mail/telefone do cliente no CRM e tokens de pagamento: cast `encrypted`. Vitrine mostra o documento mascarado.
- Localização: só quando a pessoa toca em “Perto de mim” (uma leitura, 3 casas decimais, não guardada). Ponto da oficina arredondado a 2 casas.
- Avaliação só de pedido concluído (uma por pedido); exibe primeiro nome + inicial.
- Limites de requisição por rota (orçamento, visitas, conversa, convites, criação de vitrine).

### 2. Fases

| Fase | Conteúdo | Situação |
|---|---|---|
| 1 | Arquitetura, banco, autenticação, multiempresa, identidade visual, marketplace, cadastro de profissionais | **Implementada** (não executada no backend) |
| 2 | Assistente (regras + IA opcional), requisitos com origem/confiança/validação, motor paramétrico em mm (balcão, aéreo, guarda-roupa, estante), editor de módulos, 3D e vista frontal, validação técnica | **Implementada** (motores testados; camada Laravel não executada) |
| 3 | Catálogo de chapas/fitas/ferragens com preço, plano de corte (MaxRects e guilhotina), retalhos, lista de materiais, etiquetas com QR, manual de montagem, liberação com checksum (ADR-065) | **Implementada** (motores testados; camada Laravel não executada) |
| 4 | Orçamento automático versionado, aceite, pedidos, Mercado Pago marketplace (OAuth da marcenaria, split com marketplace_fee, webhook com assinatura, estorno), baixa manual opcional, garantia, avaliação (ADR-066) | **Implementada** sem projetos digitais e assinaturas; Mercado Pago não testado (desligado) |
| 5 | Fornecedores e cotações, produção em Kanban, estoque, financeiro | Tabelas prontas |
| 6 | Homologação, testes de ponta a ponta, relatórios | — |

Decisão do responsável: testes automatizados primeiro nos **motores** (geometria paramétrica, plano de corte, orçamento) com projetos de referência. Fase 2: feito para o motor paramétrico e a interpretação.

#### Motor paramétrico (ADR-064)
- **Entrada:** módulos lado a lado (`template` + `params` em mm) e regras construtivas. Largura, altura e profundidade são obrigatórias — o motor nunca completa medida; os demais parâmetros têm padrão e o resultado diz quais vieram do padrão (`origin`).
- **Construção padrão:** laterais passantes; base e tampo entre as laterais; balcão com travessas (recebe a bancada) e pés; fundo em canal (HDF 6 mm, canal de 8 mm a 10 mm da borda) ou pregado; portas e frentes sobrepostas com folga de 3 mm; prateleiras reguláveis com recuo de 20 mm; gavetas com caixa em MDF 15 mm sobre corrediça telescópica (maior comprimento comercial que cabe).
- **Saída:** peças (comprimento no sentido do veio quando há veio, largura, espessura, quantidade, fita por borda, posição 3D), ferragens com a regra que gerou cada quantidade, ligações (minifix + cavilha, dobradiça, corrediça, suporte, encaixe, parafuso), áreas por uso, metros de fita, avisos (porta larga, prateleira que enverga, peça maior que a chapa, fixação na parede) e erros. Hash SHA-256 da geometria em cada versão.
- **Regras práticas marcadas para conferência:** dobradiças pela altura da porta (até 900: 2; 1500: 3; 2000: 4; 2400: 5), minifix pela profundidade (até 400: 2; 600: 3; acima: 4), vão máximo de prateleira (15 mm: 700; 18 mm: 900; 25 mm: 1200), folga de corrediça 13 mm por lado. Cada marcenaria ajusta em *Projetos → Regras construtivas* conforme os catálogos que usa.

#### Interpretação da descrição
- **Regras (grátis, sempre):** tipo de móvel, ambiente, medidas com rótulo (“largura de 1,80 m”), formato A × B × C (com confiança baixa e pedido de confirmação da ordem), quantidades (“3 portas”, “duas gavetas”), cores, materiais e recursos. Número sem unidade vira pergunta. Cada requisito guarda o trecho de origem.
- **IA (opcional):** Gemini com a conta ou chave que o próprio projetista conectou na Daquebrada. A resposta só vira requisito se passar nas travas: chave conhecida, trecho citado existe no texto, medida sai de número escrito no trecho, confiança limitada a 0,8. O que cair numa trava aparece como “descartado” com o motivo.
- Tudo entra **pendente**; só o projetista confirma, rejeita ou corrige.

### 3. Manual do cliente
1. **Buscar**: em *Encontrar marceneiro*, filtre por cidade (lista do IBGE), bairro, especialidade, tipo de profissional, nota mínima, preço inicial, “só quem aceita pedidos” ou “perto de mim”.
2. **Vitrine**: veja portfólio por tipo de móvel (fotos e vídeos), serviços com preço inicial, garantia, condições de pagamento, dados legais e avaliações.
3. **Pedir orçamento**: descreva o que precisa com medidas aproximadas. A medida exata é tirada na visita técnica.
4. **Visita técnica**: escolha um horário livre (mínimo 24 h de antecedência). O endereço só é visto pela marcenaria.
5. **Conversar**: tudo fica em *Conversas*. Avisos chegam em tempo real quando o Reverb está ligado.
6. **Acompanhar/cancelar**: em *Meus pedidos*.
7. **Pagamento**: nesta fase é combinado direto com o profissional. O pagamento pela plataforma chega na fase 4.

### 4. Manual do profissional
1. **Criar vitrine** em *Seja profissional* (até 3 por pessoa). Ela nasce como rascunho.
2. **Completar** em *Painel → Vitrine*: logo, capa, “Sobre” (mín. 40 letras), especialidades, WhatsApp ou telefone, cidade, raio de atendimento, prazo médio, preço inicial, garantia e pagamento. CPF/CNPJ é validado e fica criptografado.
3. **Portfólio**: crie trabalhos por tipo de móvel e envie fotos (convertidas para WebP em 480/960/1600 px) ou links de vídeo (YouTube, Instagram, TikTok, Vimeo, Dailymotion, Google Drive). O limite de mídias vem do plano.
4. **Enviar para publicação** na *Visão geral* quando o checklist estiver completo. Se a plataforma exigir aprovação, a vitrine fica *em análise*.
5. **Pedidos**: mova cada pedido no funil (novo → em contato → visita marcada → orçamento enviado → fechado/perdido).
6. **Agenda**: cadastre janelas semanais (dia, início, fim, duração) e confirme/conclua/cancele visitas.
7. **Clientes**: quem pede orçamento entra automaticamente; dá para cadastrar manualmente, com etiquetas e anotações.
8. **Equipe**: gere convite por e-mail + papel e envie o link. O dono não pode ser removido.
9. **Avaliações**: responda publicamente.

### 4.1 Manual do projetista — Projetos
1. *Painel → Projetos → Novo projeto*: a partir de um pedido de orçamento (a descrição do cliente vem junto) ou avulso.
2. **Interpretar**: “regras” (grátis) ou “com IA”. Confira a lista: confirme, rejeite ou corrija cada requisito. Perguntas sugeridas aparecem em azul para você mandar ao cliente.
3. **Módulos**: escolha o modelo, informe as medidas em mm e ajuste portas, gavetas, prateleiras, vãos, rodapé e fundo. “Usar medidas confirmadas no módulo 1” copia largura/altura/profundidade confirmadas.
4. **Gerar projeto**: o motor calcula. Erros impedem a gravação das peças; avisos são para você decidir. Veja em 3D (esconda as frentes para ver o interior), vista frontal com cotas, lista de peças e ferragens.
5. **Validação técnica** (quem tem `projects.validate`: dono, gerente, projetista): depois de conferir no local, marque todos os itens e valide. Qualquer alteração depois volta o projeto para preliminar.
6. Cada geração cria uma versão; o histórico fica em *Versões*.
7. O cliente vê o projeto em *Meus projetos* (exceto rascunho), sempre com o aviso de preliminar até a validação.

### 4.2 Manual do projetista — Produção (fase 3)
1. **Catálogo** (*Painel → Catálogo e retalhos*): cadastre as chapas que você compra (espessura, formato, veio) e as fitas, e informe os preços. Cadastre suas ferragens e ligue cada uma a um item do motor (“Usar no motor como”). Itens genéricos não têm preço.
2. **Materiais do projeto**: em *Produção → Materiais*, escolha a chapa para cada uso (caixa 18 mm, frentes 18 mm, fundo 6 mm…) e a fita por espessura. A espessura precisa bater com a do cálculo.
3. **Plano de corte**: escolha MaxRects (melhor aproveitamento) ou guilhotina (esquadrejadeira, com sequência de cortes numerada), serra e refilo, e se usa retalhos. O sistema testa várias combinações e fica com a de menos chapas. Sobras aparecem tracejadas.
4. **Finalizar o plano** (exige validação técnica da versão atual): os retalhos usados saem do estoque e as sobras viram retalhos novos.
5. **Lista de materiais**: chapas pelo plano, fita com 10% de perda, ferragens; custo só do que tem preço no catálogo.
6. **Manual de montagem**: gerado das ligações entre as peças. Imprima ou salve em PDF pelo navegador.
7. **Etiquetas**: uma por peça cortada, com QR que abre o projeto no painel. Sem plano final e validação, saem marcadas PRELIMINAR.
8. **Liberação**: registra a versão do documento com a assinatura (checksum) do conteúdo, para saber exatamente o que foi para a produção.

### 4.3 Manual do projetista — Orçamento e vendas (fase 4)
1. Em *Projeto → Produção e orçamento → Orçamento*: escolha a modalidade (móvel montado, kit ou só projeto), lance os serviços (mão de obra, montagem, frete…), custos indiretos, margem, imposto e desconto, e toque em **Calcular**. Os materiais vêm da lista de materiais; item sem preço no catálogo bloqueia.
2. O cálculo mostra o preço ao cliente, a comissão da plataforma (regra do superadmin) e quanto você recebe (antes da tarifa do Mercado Pago).
3. **Salvar** cria um rascunho; **Enviar ao cliente** só depois da validação técnica. Orçamentos anteriores enviados ficam “substituídos”.
4. O cliente aceita informando o endereço; o pedido aparece em *Vendas*.
5. *Vendas → Ligar minha conta Mercado Pago* (só o dono): o dinheiro cai na sua conta já com a comissão separada. Enquanto o pagamento pelo site estiver desligado, combine por fora e, se a plataforma permitir, dê baixa manual.
6. Pedido pago → **Iniciar produção** (exige projeto validado e plano de corte final) → Pronto → Entrega/Montagem → **Concluir** (registra a garantia legal de 90 dias + a sua política). O cliente pode avaliar.
7. Estorno (só o dono, pedido pago e ainda não em produção) devolve pelo Mercado Pago.

### 4.4 Cliente — orçamento e compra
Orçamento chega por aviso e em *Meus projetos*. Ao aceitar, o pedido vai para *Minhas compras*, com o botão de pagamento (quando ligado), a situação passo a passo, a garantia e a avaliação ao final. O pagamento só aparece como aprovado depois que o Mercado Pago confirma para a plataforma.

### 4.6 Gestão da marcenaria (ADR-067)
- **Produção**: cada pedido em produção vira um cartão. Avance ou volte a etapa com as setas, escolha o responsável e o prazo (atrasados ficam em vermelho). Mudar o pedido para “Em acabamento”, “Pronto” ou “Concluído” em Vendas move o cartão sozinho.
- **Estoque**: lance entradas (compra), saídas (uso, perda) e ajustes (contagem — define o saldo). Defina o mínimo de cada item para receber o aviso de estoque baixo. Só itens com algum lançamento são controlados; nesses, o plano de corte final baixa as chapas novas e o início da produção baixa as ferragens ligadas ao motor.
- **Financeiro**: contas a pagar e a receber, com “Paguei/Recebi” e cancelamento. Vendas pagas pelo site entram sozinhas com a tarifa do Mercado Pago e a comissão. O fluxo de caixa mostra recebido, pago, em aberto e o saldo previsto mês a mês.
- **Relatórios**: lucro e margem por pedido (custo do orçamento, impostos, comissão e tarifa) e aproveitamento/sobra de chapa dos planos dos últimos 90 dias. Despesas fixas aparecem no fluxo de caixa, não no lucro do pedido.
- **Garantias**: vigentes, acionadas e vencidas; registre o acionamento e o fim do atendimento.
- **Conversa**: clipe para foto, vídeo ou PDF; microfone grava áudio (até 3 min). “Pedir aprovação de alteração” manda um cartão que o cliente aprova ou recusa — fica registrado.

### 4.7 Cliente — montagem e anexos
Com o pedido pronto, a página da compra mostra “Agendar montagem”: escolha um horário livre e a marcenaria confirma. Na conversa você pode mandar fotos do ambiente, áudio, vídeo e PDF; só você e a marcenaria veem.

### 4.8 Cotações com fornecedores (ADR-068)
Painel → **Cotações** → Nova cotação: escolha um projeto (as chapas vêm do plano de corte; fitas e ferragens da lista) ou digite itens avulsos, as áreas (chapas, ferragens, fitas…) ou fornecedores específicos e o prazo para respostas. Seus preços e os dados do cliente não vão para o fornecedor. A tela compara item a item (o menor preço fica em verde), mostra o mais barato completo, o mais rápido e quanto sairia comprando cada item de quem cobra menos. **Escolher** lança a conta a pagar; **Mercadoria recebida** dá entrada no estoque dos itens que existem no seu catálogo.

### 4.9 Projetos digitais e plano
**Projetos digitais**: escolha um projeto validado com plano final, dê título, preço e licença e confirme que pode vendê-lo. O pacote (3D, plano de corte, lista sem preços, manual) é congelado; envie arquivos extras (PDF, DXF, ZIP, SKP…) e uma capa; publique. Comprador só acessa depois do pagamento; o primeiro acesso conclui a venda. **Plano**: veja o plano atual e peça um pago; a equipe combina o pagamento e ativa.

### 4.10 Fornecedor (`/fornecedor`)
Cadastre a empresa, as áreas e os estados atendidos. Depois da aprovação, as cotações da sua área e região aparecem na lista; preencha o preço unitário do que tem, prazo e validade. O total é calculado pela plataforma. Você é avisado se foi escolhido.

### 4.11 Cliente — projetos prontos (`/projetos-prontos`)
Veja a prévia 3D, o que vem no pacote e a licença; compre e pague. Depois do pagamento, abra em Minhas compras: 3D, plano de corte, materiais e manual (com impressão/PDF) e arquivos para baixar (cada link vale 10 minutos).

### 4.12 Avisos por WhatsApp e publicidade
**Avisos** (menu → Avisos): a pessoa deixa o celular, escolhe os assuntos e aceita. As mensagens só trazem o assunto. Enquanto a plataforma não tiver provedor de WhatsApp ligado, nada é enviado (a tela avisa). Sair apaga o número.
**Publicidade**: anunciantes compram os espaços “Marceneiros: banner” e “fornecedor patrocinado no painel” pelo fluxo normal de anúncios. Os fornecedores patrocinados só aparecem se a regra “Publicidade de fornecedores ligada” estiver ativa.

### 4.13 Cobranças de segundo nível (superadmin)
Admin → Marceneiros → **Cobranças**: cada serviço mostra o uso dos últimos 30 dias (quantas vezes, quantas marcenarias e pessoas). Hoje todos estão **liberados**. Para cobrar: escolha quem paga (marceneiro ou cliente, quando o serviço permite), o preço por uso e a franquia grátis do mês, marque “Cobrando” e salve. Marceneiro paga com crédito pré-pago (lance a recarga em “Carteiras” depois de receber; sem saldo o serviço para com aviso). Cliente paga dentro do orçamento do projeto, como “Serviços da plataforma”, e o valor vai para a plataforma no repasse do pagamento. No painel da marcenaria, **Plano → Consumo do mês** mostra o uso e o que estaria sendo cobrado.

### 4.14 Chamadas, antivírus, pagamentos à plataforma e prontidão (ADR-071)
- **Chamadas**: na conversa, ícones de telefone (voz) e câmera (vídeo). Quem recebe vê “Atender/Recusar” em qualquer tela do site; na equipe, toca para todos e o primeiro que atende fica com a chamada. Nada é gravado; a conversa registra só “Chamada de voz · N min”. Os ícones só aparecem quando as chamadas estão ligadas.
- **Antivírus**: fotos, áudios, vídeos, PDFs e arquivos de projeto digital passam pelo antivírus antes de serem guardados (quando instalado).
- **Pagar à plataforma pelo site**: em Plano, “Assinar/Renovar pelo site” e, no Consumo, “Recarregar crédito” — só aparecem quando a cobrança pela plataforma estiver ligada; o plano e o crédito entram sozinhos quando o Mercado Pago confirma.
- **Prontidão** (superadmin): Admin → Marceneiros → Prontidão lista o que está configurado e o que falta, com o que fazer em cada item.

### 4.15 Tutorial com balões (ADR-072)
Na primeira vez em cada tela, balões explicam as funções: para o **cliente** (início, busca, vitrine, conversa e acompanhamento da compra), para o **marceneiro** (painel com todas as abas, montagem de projeto e conversa) e para o **fornecedor**. Dá para pular a qualquer momento. O botão “?” no canto inferior esquerdo reabre as dicas da tela; em **Avisos → Dicas do site** é possível ver todas de novo. Quem entra com a conta não vê as mesmas dicas repetidas em outro aparelho.
**Para a equipe**: os textos ficam em `marceneiro-web/src/tour/tours.ts`. Para apontar um balão para um botão novo, marque o elemento com `data-tour="nome"` e use esse nome no passo.

### 4.16 ERP — painel executivo, filiais e perfis (ADR-073)
- **Menu**: as telas do painel agora ficam em grupos (Comercial, Engenharia, Produção e estoque, Financeiro, Atendimento, Marketplace, Configurações). Clique no nome do grupo para recolher; o navegador lembra. No celular o menu é a faixa rolável de sempre.
- **Busca rápida**: `Ctrl+K` (ou `/`) abre “Ir para…”; digite parte do nome (“fili”, “estoque”) e Enter.
- **Painel executivo**: faturamento, vendas, ticket médio, orçamentos, conversão, produção (por etapa e atrasos), estoque e corte, agenda e produtividade, com comparação ao período anterior. Filtre por período, canal e filial; baixe a planilha (CSV) ou imprima. Custos e margem só aparecem para quem tem “ver custos”; contas só para quem tem “ver financeiro”. O que ainda não é medido aparece listado no rodapé.
- **Filiais e depósitos**: toda marcenaria começa com a Matriz e o Depósito principal. Cadastre outras filiais e depósitos (chapas, retalhos, showroom, veículo).
- **Perfis de acesso**: para acesso sob medida, crie um perfil marcando as permissões e escolha-o para a pessoa em Equipe. Você só consegue marcar permissões que você mesmo tem; ninguém muda o próprio acesso; o dono sempre tem tudo.
- **Módulos por plano** (superadmin): cada plano pode listar módulos do ERP e cada marcenaria pode ter exceções, mas só valem quando a regra “ERP: limitar módulos pelo plano” estiver ligada. Hoje está desligada: tudo liberado.

### 4.17 PDV de balcão e caixa (ADR-074)
- **Abrir**: menu Comercial → *PDV (balcão)* (abre em tela cheia). Escolha o caixa; se estiver fechado, informe o troco inicial e abra.
- **Vender**: toque no produto ou leia o código (leitor USB, câmera ou digitando + Enter). Etiqueta de balança é lida sozinha (peso ou preço, conforme Configurações do PDV). Chapa abre a janela de **peça cortada**: medidas, quantidade, fita nos lados longos/curtos e se cobra só a área ou a chapa inteira — o preço aparece na hora. Aba *Sobras* vende retalhos pelo preço do m².
- **Atalhos**: F2 busca · F4 cliente · F8 suspende · F9 recebe · Esc fecha janelas.
- **Receber**: lance uma ou mais formas (dinheiro, débito, crédito, Pix, transferência, boleto, a prazo). Só dinheiro dá troco. Cartão e Pix você confere na maquininha ou no banco — comprovante mostrado pelo cliente não vale. Boleto e a prazo pedem cliente e viram parcelas em Contas a receber.
- **Desconto**: até o limite definido pela gestão; acima disso só quem tem permissão de desconto.
- **Sem internet**: o PDV continua vendendo com o catálogo guardado no aparelho, só em dinheiro e maquininha. O cupom sai “provisório” e a venda sobe sozinha quando a internet voltar; diferenças (preço mudou, estoque, desconto) aparecem para conferir em *Vendas do balcão*.
- **Cupom**: impressão do navegador em bobina 58 ou 80 mm, sempre com “documento sem valor fiscal” (a nota fiscal está desligada).
- **Caixa** (Financeiro → *Caixa*): sangria e transferência pedem motivo e não passam do dinheiro da gaveta; para fechar, conte as notas e moedas — diferença precisa de justificativa. Relatório por operador e por caixa.
- **Produtos e preços**: cadastro com SKU, código de barras, unidade, custo, preço, estoque mínimo, dados fiscais (para o contador), tabelas de preço (varejo, atacado, parceiros…) e importação por planilha CSV.
- **Fila de corte do balcão**: as peças cortadas vendidas no PDV aparecem para o operador da serra marcar “cortada”.

### 4.18 Pix, maquininha, trocas e CRM (ADR-075)
- **Pix e maquininha do Mercado Pago no PDV** (aparecem quando a plataforma ligar e a marcenaria tiver conectado a conta Mercado Pago): em *Receber*, escolha *Pix Mercado Pago* (informe o e-mail de quem paga; o QR aparece na tela) ou *Maquininha Mercado Pago* (crédito, débito ou Pix na maquininha). O pagamento só entra na venda quando o Mercado Pago confirma. Se a maquininha pedir conferência, olhe o visor. Para usar a maquininha, em *Caixa › Editar caixa* escolha a Point e toque em *Colocar em modo PDV*.
- **Cobranças sem venda**: se o cliente pagou e a venda não foi concluída, a cobrança aparece no *Caixa* para estornar.
- **Troca ou devolução**: em *Vendas do balcão*, abra a venda › *Troca ou devolução de itens*, marque as quantidades e escolha devolver em dinheiro, **crédito do cliente** ou **vale-compra** (o código aparece na tela). O valor é proporcional ao que o cliente pagou. Crédito e vale são usados como forma de pagamento no PDV.
- **Cupom por e-mail**: na venda, informe o e-mail (ou use o do cadastro) e toque em *Enviar*.
- **Funil de vendas (CRM)**: Comercial › *Funil de vendas*. Arraste os cartões entre as etapas (no celular, use a lista do cartão). Ao marcar como perdido, diga o motivo. *Trazer pedidos do marketplace* coloca os pedidos de orçamento no funil. Em cada negócio registre ligações, WhatsApp e visitas, e agende lembretes.
- **Ficha do cliente**: em *Clientes*, toque no nome: dados PF/PJ (CPF/CNPJ conferido e guardado mascarado), endereço, preferências de material e acabamento, crédito na loja e tudo o que ele já comprou, pediu ou visitou.

### 4.19 Chapas, sobras, inventário e compras (ADR-076)
- **Chapas**: Produção e estoque › *Chapas, sobras e inventário*. *Entrada de chapas* cria uma chapa por unidade (código CH- e etiqueta para imprimir). Marque chapas e toque em *Reservar para projeto*: chapa reservada não vai para outro projeto. Ao finalizar o plano de corte, a chapa reservada (ou a mais antiga livre) entra em corte e as sobras recebem a parte do custo pela área. Avaria e descarte baixam o estoque; o relógio mostra o histórico.
- **Sobras**: aba *Sobras* — custo, condição, local e depósito; *editar* permite anunciar com preço (aparece na sua vitrine, sem custo). No PDV, leia o código SB- da etiqueta. O topo mostra quanto o reaproveitamento economizou.
- **Inventário**: aba *Inventário* › *Começar*, digite o que contou, *Salvar contagem* e *Fechar e ajustar* — só o que diferiu é ajustado, com a diferença em reais.
- **Fornecedores**: cadastro privado da sua marcenaria (CPF/CNPJ conferido e guardado mascarado), com nota média dos recebimentos.
- **Compras**: *Novo pedido* (o último preço pago aparece sozinho) › *Enviar para aprovação* (quem tem “aprovar compras” aprova; abaixo do limite definido em PDV › configurações, aprova sozinho) › *Marcar enviado* › *Receber*. No recebimento, use o pedido ou envie o **XML da NF-e**: o sistema reconhece o fornecedor e os itens (e aprende o código do fornecedor), você ajusta quantidades recusadas, lote e se cria chapas; as contas a pagar saem das duplicatas da nota. *Recebimentos* › *Devolver* registra devolução ao fornecedor. *Sugestão de compra* junta o que está abaixo do mínimo em rascunhos por fornecedor.

### 4.20 Produção: PCP, chão de fábrica, MRP, qualidade e máquinas (ADR-077)
- **Primeiro passo**: Produção e estoque › *Máquinas e manutenção* — cadastre máquinas e bancadas com minutos de trabalho por dia e custo/hora. Depois, em *Planejamento (PCP)* › *Etapas e expediente*, ajuste dias úteis e início do expediente e informe o **tempo médio** de cada etapa (vem em branco de propósito).
- **Ordens**: em *Prioridades*, abra a ordem › escolha as etapas › *Criar etapas*. Ajuste responsável, máquina e tempo em cada etapa. *Liberar fabricação* só aparece depois da validação técnica do projeto.
- **Apontamento**: *Iniciar*, *Pausar*, *Concluir* (pelo painel ou pelo *Chão de fábrica* no celular). A etapa só começa depois das anteriores; só termina com o checklist marcado e, se pedir, com a inspeção aprovada. *Dispensar* e *Reabrir* pedem motivo. Fotos ficam guardadas só para a equipe.
- **Programar produção**: calcula início e fim de cada etapa pela capacidade de cada máquina e avisa as ordens que vão passar do prazo. Veja em *Calendário*, *Cronograma* e *Capacidade* (vermelho = máquina acima do dia).
- **Peças e QR**: com o plano de corte final, cada peça ganha código PC- e etiqueta com QR (*Etiquetas com QR* na ordem). No *Chão de fábrica*, escolha o passo (corte, fita, furação…) e leia a etiqueta; o histórico mostra da chapa de origem até o cliente.
- **Qualidade**: em etapas com inspeção, toque em *Inspecionar* e marque cada item. Reprovou: abre não conformidade; em *Qualidade*, marque se a peça foi perdida, abra o *Retrabalho* (vira etapa da mesma ordem) e encerre com a solução. *Causas e custos* mostra o que mais se repete e quanto custou.
- **MRP**: *Necessidade de materiais* mostra o que falta para os pedidos aprovados e em produção, quando comprar e que ordem atrasa. Marque, escolha o fornecedor e gere rascunhos de pedido; *reservar* separa chapas livres para o projeto.
- **Máquinas**: preventiva por horas de uso ou data; corretiva com máquina parada bloqueia novas etapas nela até concluir. O sistema não envia comandos às máquinas.

### 4.21 Financeiro e custeio (ADR-078)
- **Comece por** Financeiro › *Contas e saldos*: cadastre banco, caixa da loja e Mercado Pago com o saldo inicial. Em *Plano de contas e recorrências*, revise as contas com seu contador e cadastre aluguel, internet etc. como recorrentes.
- **A pagar e a receber**: *Lançamento* cria um título (com parcelas, se quiser). Toque no título para *Baixar* (total ou parte, com juros ou desconto) na conta usada. Errou? *Estornar* (o dinheiro volta pelo movimento contrário; nada é apagado). Título sem baixa se *Cancela*.
- **Conciliação**: *Importar extrato* aceita OFX do banco, CSV (escolha as colunas) e o relatório de dinheiro liberado do Mercado Pago. Para cada linha, *Conciliar* com o título sugerido, *Lançar* como novo (ex.: tarifa), marcar como transferência/saque ou *ignorar*. Importar o mesmo arquivo de novo não duplica.
- **Fluxo e projeção** mostra quanto entrou e saiu por mês e o saldo previsto dia a dia. **DRE** por competência (o mês do lançamento) ou caixa (o que de fato entrou/saiu). **Inadimplência** agrupa por cliente e permite *Renegociar* em novas parcelas. **Comissões**: informe o percentual de cada vendedor e gere as contas a pagar.
- **Custeio e rentabilidade**: escolha o projeto para ver custo previsto × realizado, lucro, **margem** (lucro ÷ preço) e **markup** (lucro ÷ custo). Informe o preço do kWh e o percentual de despesas indiretas; o que faltar aparece como “sem dado”.

### 4.22 Propostas, contratos e fiscal (ADR-079)
- **Proposta**: crie o orçamento no projeto, como antes. Em Comercial › *Propostas e contratos*, abra o rascunho e preencha prazo, garantia, formas de pagamento e o **cronograma** (ex.: 30% na aprovação, 40% no início da produção, 30% na entrega — precisa somar 100%). Envie o orçamento no projeto; a partir daí ele não muda.
- **Link para o cliente**: *Gerar link* e copie (ele só aparece uma vez). O cliente abre no celular, vê a proposta sem seus custos, salva em PDF e **aprova** (nome + CPF/CNPJ), **pede alteração** ou **recusa**. Tudo fica no *Histórico de decisões* com data, hora, IP e o código do conteúdo. Aceitou na loja? Use *Aceite presencial*.
- **Depois de aprovada**: o pedido nasce sozinho; o sinal já vira conta a receber e as outras parcelas são cobradas quando o pedido entra em produção, sai para entrega ou é concluído. Botões para *Gerar ordem de produção*, *Reservar chapas* e *Pedir o que falta*.
- **Contratos**: na proposta aprovada, escolha o modelo. Campos que o sistema não sabe aparecem como [[… — preencher]]: complete na aba *Contratos* e *Enviar para aceite* (link). Em *Modelos de contrato*, ajuste os textos com seu advogado e *Marcar revisado* — os modelos vêm como rascunho.
- **Fiscal**: Financeiro › *Fiscal* deixa tudo pronto com o contador (regime, séries, certificado A1, regras com CFOP/CST/CSOSN e alíquotas). *Conferir* monta a pré-nota de um pedido ou venda e lista o que falta. **A emissão está desligada** até a homologação: os comprovantes continuam “sem valor fiscal”.

### 4.23 Entregas, montagens e assistência (ADR-080)
- **Cadastros**: em Atendimento › *Entregas e montagens* › *Veículos e equipes*, cadastre a van/caminhão e as equipes (líder, pessoas da equipe e terceirizados). Dê o papel **Montador** ou **Motorista** a quem vai a campo.
- **Agendar**: *Agendar*, escolha o pedido, o tipo (entrega, montagem ou os dois), horário, equipe, veículo e os volumes. O endereço vem do pedido. Para o **roteiro do dia**, informe a localização da marcenaria na vitrine e latitude/longitude das paradas; *Montar roteiro do dia* numera as paradas (distância em linha reta — confira no mapa).
- **No celular do montador**: ele vê só os trabalhos da equipe dele. Marca o checklist de carregamento, lê a etiqueta de cada volume, *Saí para a entrega*, *Cheguei no local*, abre o manual, o projeto 3D, as peças e as ferragens, registra ocorrências e fotos e, no fim, coleta nome, documento (guardado mascarado) e assinatura do cliente. O **termo de conclusão** sai com um código de conferência. Com ocorrência aberta, o termo registra a pendência e o pedido não conclui.
- **Assistência técnica**: o cliente pede em *Minhas compras* (com fotos); ocorrência com peça pedida também vira chamado. No chamado: o sistema sugere se está na garantia (quem decide é você), mostra a especificação original (materiais, ferragens, peças com chapa e lote), abre ordem de reposição (RP-) para o PCP, agenda visita técnica, calcula o custo (peça sem preço deixa o custo incompleto) e, fora da garantia, lança a cobrança no financeiro. O cliente acompanha e avalia depois de resolvido.

### 4.24 Pessoas e portal do cliente (ADR-081)
- **Colaboradores**: em Pessoas › *Colaboradores*, *Criar fichas da equipe* traz quem já tem acesso; cadastre também terceirizados. Informe o custo por hora (só quem vê custos enxerga) e a matrícula da folha. Anexe documentos (contrato, ASO…) e treinamentos com validade — o sistema avisa o que vence em 30 dias.
- **Horas**: cada pessoa aponta em *Minhas horas e despesas* (início e fim ou só a duração, por projeto e etapa). A gestão aprova em *Horas*. Horas aprovadas de montagem, entrega, medição e projeto entram no custo do projeto; a fábrica continua no Chão de fábrica.
- **Produtividade**: horas, ocupação da jornada, etapas do PCP, entregas, chamados e vendas de cada pessoa no período.
- **Bonificações e reembolsos**: lance o bônus na ficha; a despesa chega com foto do comprovante. Depois de aprovar, *Lançar no financeiro* cria a conta a pagar.
- **Folha**: *Conferência da folha* mostra horas, bônus e reembolsos do mês e baixa a planilha para o contador. Salário e encargos continuam na folha.
- **Portal do cliente** (`/meu-portal`): o cliente vê o que falta fazer, cada pedido com parcelas, fabricação, entrega, contrato (lê e aceita), manual de montagem, garantia e assistência, além de orçamentos e projetos em 3D.

### 4.25 Assistente e avisos automáticos (ADR-082)
- **Assistente** (Início › *Assistente*): pergunte do seu jeito — "quanto faturei no mês passado?", "quais clientes têm parcela vencida?", "qual foi o custo real do guarda-roupa da Carla?". A resposta traz o número e uma tabela, com o botão para abrir a tela. Cada pessoa só vê o que o acesso dela permite. Com o Gemini conectado, marque *Entender com IA* para perguntas mais soltas — a IA só escolhe a consulta; os números vêm do sistema. O assistente nunca altera nada.
- **Avisos automáticos** (Início › *Avisos automáticos*): ligue ou desligue cada aviso (orçamento enviado/aprovado, pagamento, produção, entrega, montagem, parcela, garantia, material em falta, documentos) e escolha a antecedência. Os avisos chegam no sino do topo, para a equipe certa e para o cliente.

### 4.26 Relatórios gerenciais (ADR-083)
- Em *Relatórios*, escolha o relatório (vendas, financeiro, estoque, chapas, produção ou pós-venda) e o período (atalhos: este mês, mês passado, últimos 90 dias, este ano).
- **Excel** e **CSV** baixam a planilha na hora; **PDF / imprimir** abre a página pronta para imprimir ou "Salvar como PDF".
- Cada pessoa vê só os relatórios do seu acesso; custo e margem aparecem só para quem vê custos.

### 4.27 Homologação, empresa demonstrativa e comentários (ADR-084)
- **Empresa demo**: `php artisan marceneiro:demo --member=seu@email:owner` cria a Marcenaria Exemplo (demo) com dados fictícios para treinar. `--attach` liga mais contas; `--remove` apaga. Detalhes em `MANUAL_ERP_MARCENEIROS.md`.
- **Comentários da equipe**: no projeto e na ordem de produção, escreva para a equipe (o cliente não vê); @Nome avisa a pessoa.
- **Bateria de testes**: `bash scripts/erp-bateria.sh` no servidor; roteiro em `HOMOLOGACAO_ERP.md`.

### 4.5 Assistente público (`/assistente`)
O cliente descreve o móvel; o site mostra o que entendeu, o que falta perguntar e, se as três medidas estiverem no texto, uma prévia 3D. O texto segue preenchido no pedido de orçamento da vitrine escolhida. Não usa IA nem guarda nada.

### 5. Manual do administrador (`/admin/marcenaria`)
- **Indicadores**: vitrines por situação, tipo e UF; pedidos, conversão, visitas, conversas, avaliações; campos das fases 2–5 aparecem zerados até existirem.
- **Vitrines**: filtrar por situação, abrir o detalhe (acesso auditado), publicar, devolver para ajustes ou suspender (recado obrigatório), selo de verificada, destaque até uma data e troca de plano. O profissional recebe aviso em tempo real.
- **Regras comerciais**: todos os valores; vazio = desligado.
- **Planos**: “Grátis” (ativo) e “Profissional” (criado **inativo**, sem preço — defina antes de ativar). A cobrança de assinatura entra na fase 4.
- **Especialidades**: criar/editar (cache público de até 10 min).
- Papel `woodwork_admin` dá acesso a esta área sem ser superadmin.

### 6. Como rodar localmente
```bash
# Linux / WSL
cd backend && composer install && cp .env.example .env && php artisan key:generate
# preencher DB_* (PostgreSQL 16+), REDIS, GOOGLE_*; MARCENEIRO_FRONTEND_URL=http://127.0.0.1:5185
php artisan migrate --seed          # cria mc_* e roda MarcenariaSeeder (+ demo fora de produção)
cd ../marceneiro-web && npm install && cp .env.example .env
cd .. && scripts/dev-start.sh marceneiro-web
```
```powershell
# Windows (PowerShell 7)
.\scripts\dev-start.ps1 -Apps marceneiro-web
.\scripts\dev-status.ps1
.\scripts\dev-stop.ps1
```
Dados de demonstração (`MarcenariaDemoSeeder`, só fora de produção): quatro vitrines marcadas “[DEMONSTRAÇÃO]”, e-mails `marcenariaN@demo.daquebrada.local`, sem fotos.

### 7. Relatório de verificação desta entrega
| Verificação | Resultado |
|---|---|
| `php -l` em migrações, models, services, controllers, seeders | sem erros |
| `scripts/audit-db.py` (estático) | 249 tabelas, 503 FKs; nenhum achado novo |
| `scripts/audit-imports.mjs` | nenhum import, namespace ou rota quebrada |
| `marceneiro-web`: `tsc --noEmit` e `vite build` | ok |
| Os outros 12 sites: `tsc --noEmit` após incluir o link do Marceneiros | ok |
| Validação de CPF/CNPJ e máscaras (`McCatalog`) | testado isolado |
| `php scripts/marcenaria-selftest.php` — 15 projetos de referência (balcão de pia, aéreo, guarda-roupa de 3 vãos, gaveteiro, cozinha com 2 módulos, estante, casos de erro, regras personalizadas, veio), determinismo do hash, 5 casos de interpretação e 2 da trava da IA | **41 ok, 0 falha** (fases 2 a 4) (o verificador também foi conferido com expectativas erradas de propósito: acusa a falha) |
| Orçamento e pagamento: 6 casos (contas do orçamento feitas à mão: custo 974,69 → preço 1.361,71, imposto 81,71, comissão 68,09; quantidade fracionada e comissão mínima; item sem preço bloqueia; sem regra no banco a comissão é zero; transições do pedido; assinatura do webhook conforme o modelo da documentação, recusando id, ts ou segredo trocados) | ok |
| Plano de corte: 7 casos (6 peças em 1 chapa nos dois algoritmos com aproveitamento de 70,76%; 7 peças em 1 chapa girando uma, 2 chapas com veio; peça maior que a chapa; retalho usado antes; sequência da guilhotina; guarda-roupa real com invariantes — sem sobreposição, folga da serra, dentro do refilo, determinístico) | ok |
| Manual e lista de materiais: 5 casos (fundo em canal antes do tampo; fundo pregado depois da caixa; divisórias antes do tampo; corrediças na etapa das frentes; contas de fita, HDF por m² e total) | ok |
| Plano de corte e etiqueta com QR renderizados em Chrome headless | conferido visualmente |
| 3D e vista frontal renderizados em Chrome headless (guarda-roupa e cozinha, com e sem frentes) | conferido visualmente |
| Migrações, seeders e rotas no PostgreSQL | **não executado** (Composer bloqueado aqui) |
| PHPUnit (`tests/Unit/MarcenariaEngineTest.php`, `MarcenariaInterpreterTest.php` — mesmos casos do self-test) | **não executado** (sem Composer); o self-test cobre os mesmos casos |

### 8. Pendências
Ver a seção *Marceneiros da Quebrada* em `docs/PENDENCIAS.md` e a cobertura item a item do PROMPT MASTER em `docs/AUDITORIA_MARCENEIROS.md`.

<!-- fonte: docs/ERP_PDV_ARQUITETURA.md -->
## ERP/PDV Marceneiros da Quebrada — arquitetura e plano de integração

Documento exigido pela seção 47 do PROMPT MASTER do ERP/PDV (recebido em 14/12/2026): auditoria do que já existe, decisões, mapa das 47 seções e fases. O ERP é um **módulo nativo do Marceneiros** (`marceneiro.daquebrada.app.br`, painel em `/painel/{marcenaria}`), usando a mesma base de dados, o mesmo motor de engenharia e a mesma integração Mercado Pago.

### 1. O que já existe (auditoria de 14/12/2026)

**Organização (tenant)**: `mc_workshops` + `mc_workshop_members` (papéis e permissões em `McCatalog::PERMISSIONS`; acesso sempre por `WorkshopAccess::member($user, $workshop, $permissão)`, que devolve 404/403 para outra marcenaria). Um usuário já pode estar em várias marcenarias e trocar pelo seletor do painel sem novo login.

**64 tabelas `mc_*`**, entre elas:

| Área | Já existe | Observação |
|---|---|---|
| Clientes | `mc_customers` (nome, e-mail/telefone criptografados, cidade, origem, etiquetas, notas) | base do CRM — será **estendida**, não duplicada |
| Materiais e ferragens | `mc_materials`, `mc_material_colors`, `mc_material_prices`, `mc_hardware`, `mc_hardware_rules` | fonte do motor paramétrico; o cadastro de produtos do ERP **aponta para eles** |
| Sobras | `mc_material_offcuts` (dimensões, material, plano de origem, situação, local) | o otimizador de corte já usa sobras antes de chapa nova |
| Engenharia | `mc_projects`, versões, requisitos, módulos, componentes, ferragens, montagem, `mc_cutting_plans/sheets/pieces`, `mc_technical_documents` | motor `Engine/*` (PHP puro, 55 testes) — **reutilizado integralmente** |
| Comercial | `mc_quote_requests`, `mc_quotes`/`mc_quote_items` (retrato de preço congelado), `mc_orders`/`mc_order_items`, `mc_digital_products` | `Engine/QuoteCalculator`, `Engine/OrderFlow` |
| Pagamentos | `mc_payment_accounts` (OAuth Mercado Pago por marcenaria), `mc_payments`, `mc_payment_webhooks`, `mc_refunds`, `mc_commissions`, `mc_platform_charges` | webhook com assinatura, consulta à API, idempotência |
| Estoque | `mc_inventory` + `mc_inventory_movements` (saldo por item, mínimo, local) | baixa automática por plano de corte e início de produção |
| Compras | `mc_suppliers` (fornecedores da plataforma), `mc_rfqs`, `mc_rfq_responses` | `Engine/RfqComparator` |
| Produção | `mc_production_orders` (Kanban por etapa, responsável, prazo) | |
| Financeiro | `mc_financial_transactions` (a pagar/receber), `Engine/CashFlow`, relatórios de rentabilidade | lançamentos de pagamento imutáveis |
| Logística e pós-venda | `mc_visits` (visita técnica e montagem), `mc_warranties` | |
| Comunicação | `mc_conversations`/`mc_messages` (anexos privados, aprovações, chamadas), avisos em tempo real, WhatsApp preparado | |
| Planos e cobranças | `mc_plans`, `mc_subscriptions`, `mc_charge_rules`, `mc_usage_events`, `mc_wallets` | tudo configurável pelo superadmin |
| Outros | IA (`MarcenariaAi`, Gemini da própria pessoa), auditoria (`AuditLogger`), antivírus, arquivos privados (local/S3), prontidão, tutorial | |

**Frontend**: `marceneiro-web` (React 19, TypeScript, Vite, Tailwind 4, TanStack Query, Three.js). Painel com 21 abas em lista simples.

### 2. Decisões (onde o prompt e o projeto divergem)

| # | Prompt | Decisão | Por quê |
|---|---|---|---|
| D1 | MySQL ou MariaDB | **PostgreSQL** | Decisão do dono do projeto (12/2026, regra 20 do CLAUDE.md); todo o ecossistema e as 57 migrações já são PostgreSQL |
| D2 | Pastas `Domains/ERP`, `POS`, `CRM`… | Subdomínios **dentro de `App\Domains\Marcenaria`** (`Erp/Pos`, `Erp/Cash`, `Erp/Stock`…), tabelas com prefixo `mc_` | O prompt pede para adaptar sem duplicar; `Marceneiros` já é o domínio. Cálculos ficam em `Engine/` (PHP puro, testável sem Laravel) |
| D3 | `frontend/src/modules/...` | Telas no **`marceneiro-web`** (o painel do Marceneiros); PDV em tela cheia própria (`/pdv/{marcenaria}`) | O `frontend/` é o Ônibus; o domínio do ERP é o do Marceneiros |
| D4 | Tabela `products` | `mc_products` é a **camada de venda/estoque** (SKU, código de barras, preços, fiscal) e **aponta** para `mc_materials`/`mc_hardware` quando for chapa/ferragem | Evita segundo cadastro de materiais; o motor continua lendo a fonte técnica |
| D5 | `accounts_payable` e `accounts_receivable` separadas | Um **razão único** (`mc_financial_transactions`, `kind` a pagar/receber), estendido com conta, centro de custo, plano de contas, competência, parcelas e estorno | Já existe e já é usado por vendas, compras, planos e cobranças |
| D6 | `pos_sales` | **`mc_pos_sales`** para venda de balcão (caixa, cupom); venda sob encomenda e projeto viram **`mc_orders` com `channel`** | Pedido de venda continua com uma fonte só; o PDV tem o próprio ticket |
| D7 | `suppliers` do ERP | **`mc_vendors`**: fornecedores **privados** da marcenaria, com vínculo opcional ao fornecedor da plataforma (`mc_suppliers`) | O fornecedor da plataforma é uma conta pública; o da marcenaria pode ser só um contato |
| D8 | `stock_balances` | `mc_inventory` ganha **depósito** (`warehouse_id`); chapas individuais em `mc_sheets`; sobras continuam em `mc_material_offcuts` (estendida) | Reaproveita o saldo e a baixa automática que já existem |
| D9 | Planos com módulos | Módulos por plano (`mc_plans.modules`) + exceção por marcenaria; **controle desligado por padrão** (`erp_module_gating`) — tudo liberado até o superadmin ligar | Mesma política das cobranças de segundo nível (dono decide depois) |
| D10 | Fiscal com NFePHP | Contrato `FiscalGateway` + conector NFePHP **desligado**; liga com certificado A1 e homologação na SEFAZ-DF; alíquotas e classificações só do banco, revisáveis pelo contador | Decisão do dono (14/12): preparar e deixar desligado |
| D11 | Mercado Pago Point, Pix no PDV | Usar a conta OAuth da própria marcenaria; consultar a documentação oficial **antes de cada modalidade**; confirmação só por API/webhook | Regras do prompt e do projeto |
| D12 | Impressora, leitor, balança | Cupom por impressão do navegador em 58/80 mm (funciona com qualquer térmica instalada); leitor USB funciona como teclado; balança por **etiqueta EAN-13 de peso** (prefixo 2) e, depois, Web Serial | Funciona sem instalar programa no computador do caixa |

### 3. Mapa das 47 seções

Legenda: ✅ existe · ➕ estender o que existe · 🆕 novo · ⏸ preparar desligado

| Seção | Situação | Como |
|---|---|---|
| 1–3 Identificação, preservação, arquitetura | ✅ | Este documento; PostgreSQL (D1) |
| 4 Multi-tenant | ➕ | Filiais `mc_branches`, depósitos `mc_warehouses`; perfis de permissão por marcenaria; módulos por plano |
| 5 Identidade visual | ➕ | Menu lateral recolhível agrupado (§37), abas, atalhos, modo escuro, PDV touch |
| 6 Dashboard executivo | 🆕 | KPIs calculados das tabelas existentes, filtros por período/filial/canal/vendedor |
| 7–8 PDV e PDV de marcenaria | 🆕 | `mc_pos_sales`; unidades (chapa, m, m², m³, kg, kit, hora, diária, cortes, furos, peças); peça sob medida calcula área, cortes, fita e serviços (`Engine/PosPricing`) |
| 9 PDV → projeto inteligente | ➕ | Atalho do PDV para o fluxo de projeto que já existe (motor, 3D, plano, orçamento) |
| 10 Caixa | 🆕 | `mc_cash_registers`, `mc_cash_sessions`, `mc_cash_movements`; conferência por denominação (`Engine/CashCount`) |
| 11 Formas de pagamento | 🆕 | Misto, parcelado, entrada + saldo; cronograma por etapa do projeto → contas a receber |
| 12 Mercado Pago | ➕ | OAuth existente; Pix QR e link no PDV; Point depois de consultar a documentação |
| 13 CRM | ➕ | `mc_customers` estendido (PF/PJ, documentos, endereços, contatos); funis e etapas `mc_crm_pipelines/stages`, atividades |
| 14 Orçamentos | ➕ | `mc_quotes` (já congela preço); link público protegido; aprovação com identidade e versão |
| 15 Contratos | 🆕 | Modelos editáveis e versões; assinatura eletrônica ⏸ |
| 16 Produtos | 🆕 | `mc_products` (D4), variantes, tabelas de preço, importação CSV/Excel/XML |
| 17 Chapas individuais | 🆕 | `mc_sheets` com situação e reserva exclusiva |
| 18 Sobras | ➕ | `mc_material_offcuts` + código, custo atribuído, veio, condição, depósito; venda no PDV/marketplace |
| 19 Compras | ➕ | Cotações ✅; `mc_vendors` (D7), pedidos de compra, recebimento parcial, XML NF-e, avaliação |
| 20 PCP | ➕ | `mc_production_orders` + operações, dependências, centros de trabalho, Kanban/calendário/Gantt |
| 21 MRP | 🆕 | `Engine/Mrp` (necessidade bruta/líquida, faltantes, data de compra) |
| 22 Máquinas | 🆕 | Cadastro, uso, manutenção preventiva/corretiva; nenhum comando às máquinas |
| 23 Qualidade | 🆕 | Checklists, não conformidades, retrabalho com custo |
| 24 Etiquetas e rastreio | ➕ | Etiquetas com QR já existem; eventos de rastreio por peça |
| 25 Financeiro | ➕ | Razão único (D5) + contas, centros de custo, plano de contas, conciliação OFX/CSV/Mercado Pago, DRE |
| 26 Custeio | ➕ | Previsto (orçamento) × realizado (consumos, horas, retrabalho); margem ≠ markup |
| 27 Fiscal | ⏸ | D10 |
| 28 Funcionários | ➕ | Membros + cadastro de colaboradores, apontamento de horas, comissões |
| 29 Entregas e montagem | ➕ | `mc_visits` (montagem) + entregas, veículos, equipes, comprovante, PWA do montador |
| 30 Portal do cliente | ➕ | Já existe (projetos, compras, montagem, conversa); somar parcelas, contratos, notas, chamados |
| 31 Garantia e assistência | ➕ | `mc_warranties` + chamados e ordens de serviço |
| 32 IA empresarial | 🆕 | Ferramentas fechadas (consultas pré-definidas), nunca SQL livre, nada que altere dados |
| 33 Comunicação | ✅➕ | Conversa, anexos, aprovações, avisos, WhatsApp ⏸; comentários em projeto e ordem de produção |
| 34 Offline | 🆕 | IndexedDB (catálogo, rascunhos, fila de operações com UUID); venda offline nunca vira pagamento eletrônico confirmado |
| 35 Relatórios | ➕ | Exportação CSV/Excel/PDF |
| 36 Marketplace | ➕ | Publicar produtos/sobras/projetos escolhidos; nunca custos e margens |
| 37 Menu | ➕ | Menu agrupado exatamente nesta ordem, só com o que o perfil pode ver e o que já funciona |
| 38–40 Estrutura e banco | ✅ | D2, D3, D4–D8 |
| 41 Segurança | ➕ | Permissões novas: cancelar venda, alterar preço, desconto, sangria, ajuste de estoque, estorno, emitir fiscal, ver custos, ver financeiro, exportar clientes |
| 42 Superadmin | ➕ | Módulos por plano e por marcenaria, uso, sem acesso livre a dados privados |
| 43 Planos | ➕ | Gratuito, Profissional, Industrial, Empresarial — nomes, valores, limites e módulos pelo superadmin (D9) |
| 44 Testes | ➕ | Motores em `tests/Marcenaria/*_cases.php` (rodam aqui); integração em `tests/Feature/` (rodam no servidor) |
| 45 Fases | — | Seção 4 |
| 46 Entregáveis | — | Manuais por módulo; empresa demonstrativa fictícia (marcada DEMO) |

### 4. Fases

| Fase | Conteúdo | Estado |
|---|---|---|
| 1 — Fundação | Filiais, depósitos, perfis de permissão, módulos por plano (desligado), menu lateral agrupado e recolhível, paleta de comandos (Ctrl+K), dashboard executivo | **feita** (ADR-073; testes de integração escritos, rodar no servidor) |
| 2A — PDV e caixa | Produtos e tabelas de preço (CSV), PDV (toque + teclado, leitor, câmera, balança por etiqueta, peça cortada, sobras, cupom 58/80 mm), caixa (turnos, sangria, suprimento, transferência, conferência por cédula, relatórios), pagamento misto/troco/a prazo, fila de corte, venda sem internet | **feita** (ADR-074; testes de integração escritos, rodar no servidor) |
| 2B — Comercial | Pix e Point do Mercado Pago pela API de Orders (documentação consultada em 14/12/2026; desligado até teste real), CRM com funis Kanban, atividades e origem do lead, ficha 360° do cliente PF/PJ, trocas/devoluções com crédito interno e vale-compra, cupom por e-mail, atalho PDV → projeto | **feita** (ADR-075; testes de integração escritos, rodar no servidor) |
| 3 — Estoque e compras | Chapas individuais com etiqueta, reserva exclusiva por projeto e histórico; sobras com código, custo proporcional à área, condição, anúncio na vitrine e venda no PDV; economia com reaproveitamento; inventário com ajuste; fornecedores privados, pedidos de compra com aprovação, recebimento parcial/recusa, XML da NF-e, contas a pagar pelas duplicatas, devolução ao fornecedor, avaliação, histórico de preços e sugestão de compra | **feita** (ADR-076; testes de integração escritos, rodar no servidor) |
| Pendências que seguem | Importação Excel (precisa da PhpSpreadsheet no servidor); custo/hora por pessoa nas etapas do PCP (hoje pelo centro de trabalho) | Fase 7 |
| 4 — Engenharia e produção | PCP com etapas configuráveis, liberação só com validação técnica, apontamento com tempo, checklist e fotos, programação por capacidade finita, quadro, calendário, cronograma (Gantt), capacidade por máquina e carga por pessoa; MRP integrado (bruta, líquida, data ideal de compra, atraso por ordem, rascunho de compra, reserva de chapas); máquinas com uso, preventiva e corretiva; qualidade com checklists, inspeções, não conformidades, retrabalho, custo do erro e Pareto; rastreio por peça com QR do plano final até o cliente | **feita** (ADR-077; testes de integração escritos, rodar no servidor) |
| 5A — Financeiro e custeio | Contas a pagar/receber com plano de contas, centros de custo, competência, baixa parcial, estorno sem exclusão, recorrências, renegociação, inadimplência, contas e transferências, conciliação OFX/CSV/Mercado Pago, fluxo e projeção, DRE por competência e caixa, comissões; custeio previsto × realizado por projeto e rentabilidade | **feita** (ADR-078; testes de integração escritos, rodar no servidor) |
| 5B — Propostas, contratos e fiscal | Proposta com condições e cronograma de pagamento por etapa, link público protegido com aprovação/alteração/recusa registradas (versão, hora, identidade, hash), conversões (pedido, OP, contas a receber, reserva, compra), contratos por modelo com revisão jurídica registrada e aceite eletrônico simples, fiscal NF-e/NFC-e/NFS-e preparado e **desligado** (certificado A1, regras do contador versionadas, pré-nota conferida) | **feita** (ADR-079; testes de integração escritos, rodar no servidor) |
| 6A — Logística e pós-venda | Veículos e equipes, agenda de entregas e montagens a partir do pedido, roteiro do dia, volumes com etiqueta e leitura, checklists de carregamento e ferramentas, app do montador no celular (manual, 3D, peças, ferragens, fotos, assinatura), ocorrências, termo de conclusão com código, pedido acompanhando as etapas; assistência técnica com sugestão de garantia, especificação original, reposição RP-, visita técnica, custos sem estimativa e cobrança ao cliente fora da garantia | **feita** (ADR-080; testes de integração escritos, rodar no servidor) |
| 6B — Pessoas e portal do cliente | Fichas de colaboradores (próprios e terceirizados), horas por projeto e etapa com aprovação e reflexo no custeio, produtividade, bonificações, despesas e reembolsos para o financeiro, documentos e treinamentos com validade, agenda e histórico, conferência da folha (CSV); portal do cliente com pendências, parcelas, fabricação, entregas, aceite de contrato, manual, garantia, assistência, orçamentos e projetos | **feita** (ADR-081; testes de integração escritos, rodar no servidor) |
| 7A — Assistente e avisos | Assistente com 13 ferramentas fechadas de leitura (regras ou Gemini da pessoa, só escolhendo a consulta), permissão por ferramenta, auditoria; caixa de avisos e 11 avisos automáticos por evento e por data, configuráveis | **feita** (ADR-082; testes de integração escritos, rodar no servidor) |
| 7B — Relatórios gerenciais | 29 relatórios da seção 35 por grupo e permissão, com exportação Excel (.xlsx), CSV e PDF (página de impressão) | **feita** (ADR-083; testes de integração escritos, rodar no servidor) |
| 8 — Homologação | Empresa demonstrativa pelos serviços reais, bateria `erp-bateria.sh`, auditoria de isolamento, auditoria das 47 seções, manual por função, roteiro de homologação, comentários internos (lacuna da seção 33) | **feita no código** (ADR-084); **a bateria e o roteiro precisam rodar no servidor** |

Cada fase termina com: motores testados aqui, testes de integração escritos para o servidor, documentação, OpenAPI e zip.

<!-- fonte: docs/MANUAL_ERP_MARCENEIROS.md -->
## Manual do ERP/PDV — Marceneiros da Quebrada

Guia de uso por função. Cada pessoa vê no menu só o que o papel e o perfil dela permitem (Equipe › papéis e perfis). O ERP mora dentro do painel da marcenaria (`/painel/{id}`); o cliente usa o próprio site com a conta única do ecossistema.

> Para treinar sem mexer em dados reais, use a **Marcenaria Exemplo (demo)** — veja “Empresa demonstrativa” no fim.

### Primeiros passos (dono ou gerente)

1. **Empresa**: *Minha marcenaria › Editar* — nome, endereço, localização no mapa (usada no roteiro de entregas), dias de produção e garantia.
2. **Equipe**: *Equipe* — convide cada pessoa pelo e-mail da conta do ecossistema e escolha o papel (Gerente, Vendedor, Caixa, Projetista, Operador de corte, Montador, Motorista, Financeiro, Compras). Ajuste perfis se precisar de algo sob medida.
3. **Módulos**: *Configurações › Módulos* — ligue só o que a marcenaria usa.
4. **Catálogo e preços**: *Catálogo* — chapas, fitas e ferragens com o **seu** preço; *Produtos e preços* — itens do balcão, código de barras e tabelas de preço (dá para importar uma planilha **Excel** ou CSV).
5. **Máquinas**: *Máquinas* — cada máquina/posto com custo por hora e intervalo de preventiva (alimenta PCP, custeio e relatórios).
6. **Financeiro**: *Financeiro › Cadastros* — contas bancárias/caixa com saldo inicial, plano de contas e centros de custo.
7. **Pessoas**: *Pessoas › Criar fichas da equipe* e informe o custo/hora de cada um.
8. **Avisos**: *Avisos automáticos* — ligue/desligue e escolha a antecedência.

### Vendedor

- **Pedidos de orçamento** e **Funil (CRM)**: responda o cliente, marque visita técnica, registre cada contato.
- **Clientes**: um cadastro só por cliente (o mesmo do marketplace).
- **Projetos**: descreva, gere pelo motor (módulos e medidas), escolha as chapas, gere o plano de corte e peça a validação técnica.
- **Propostas e contratos**: monte a proposta com etapas de pagamento, envie pelo link ou pela conta do cliente; acompanhe aceite, pedido de alteração ou recusa; gere o contrato pelo modelo.
- **Vendas e orçamentos**: acompanhe cada pedido pelas etapas (aguardando pagamento → pago → produção → pronto → a caminho → montagem → concluído).

### Caixa (PDV de balcão)

- **Abrir o caixa** com o valor de troco, **vender** pelo leitor de código de barras, balança ou busca; desconto acima do limite pede autorização.
- **Pagamento**: dinheiro (troco calculado), Pix e cartão na maquininha — a venda só é “paga” com confirmação (nunca pela tela do cliente).
- **Sem internet**: o PDV continua vendendo e guarda tudo; ao voltar, sincroniza sem duplicar. Pagamento eletrônico feito offline fica “a confirmar”.
- **Sangria, suprimento e fechamento** com conferência por forma de pagamento; diferença precisa de justificativa.
- Comprovante do balcão é **sem valor fiscal** (a emissão fiscal está preparada e desligada).

### Produção (PCP, chão de fábrica, qualidade, máquinas)

- **PCP**: cada pedido pago vira uma ordem de produção; *Gerar etapas* cria corte, fita, furação, montagem e conferência com tempo previsto; programe pela capacidade das máquinas.
- **Chão de fábrica** (celular/tablet): leia a etiqueta da peça (PC-) ou da ordem, *Iniciar / Pausar / Concluir* — o tempo real alimenta custo e relatórios.
- **Chapas e sobras**: cada chapa e sobra tem etiqueta (CH-/SB-), lote e local; reserve para o projeto; sobras voltam a ser usadas no próximo plano.
- **MRP**: mostra o que falta comprar para os pedidos em carteira e até quando pedir.
- **Qualidade**: inspeções por etapa e não conformidades com causa, retrabalho e custo.
- **Máquinas**: manutenção preventiva e corretiva, horas de uso, máquina parada.

### Montador e motorista (celular)

- Em *Entregas e montagens* aparece só o trabalho da sua equipe. Abra o trabalho: endereço e rota no mapa, ligação para o cliente, instruções, projeto 3D, manual de montagem, peças e ferragens.
- **Antes de sair**: marque o checklist de carregamento e leia a etiqueta de cada volume (VOL-). *Saí para a entrega*.
- **No local**: *Cheguei*, fotos do antes/depois, ocorrências (avaria, peça faltando — pedir peça abre chamado para a fábrica).
- **Conclusão**: nome de quem recebeu, CPF/CNPJ (guardado mascarado), assinatura no celular e nota. Sai o **termo de conclusão** com código de conferência. Com ocorrência aberta, o pedido não conclui.
- **Horas e despesas**: em *Minhas horas e despesas*, aponte as horas por projeto e mande despesas com foto do comprovante.

### Financeiro

- **Contas a pagar e a receber**, parcelas, baixa (com juros/desconto), estorno e renegociação; conciliação pelo extrato (OFX/CSV).
- **Cronograma de cobrança** da proposta vira contas a receber na etapa certa do pedido.
- **Fluxo de caixa** realizado e previsto, **DRE** por competência ou caixa, **inadimplência** por idade.
- **Custeio**: custo real de cada projeto (chapas, fitas, ferragens, horas de máquina e de pessoas, terceiros, retrabalho, frete, comissões, impostos, indiretos). “Incompleto” = faltou preço ou custo/hora — o sistema não estima.
- **Comissões, bonificações e reembolsos**: aprovados em Pessoas, viram contas a pagar com um clique (quem lança precisa de permissão do financeiro).
- **Fiscal**: preparado e **desligado** — nada é emitido; documentos aparecem como rascunho sem valor fiscal.

### Gestão (dono e gerente)

- **Painel executivo**: vendas, margem, produção, estoque, financeiro e metas.
- **Assistente**: pergunte “quanto faturei este mês?”, “quais projetos estão atrasados?”, “qual o custo real do guarda-roupa da Carla?”. As respostas vêm dos dados, com o seu acesso; o assistente nunca altera nada.
- **Relatórios**: 29 relatórios (vendas, financeiro, estoque, chapas, produção, pós-venda), por período, em Excel, CSV ou PDF.
- **Pessoas**: fichas, horas com aprovação, produtividade, documentos e treinamentos com validade, conferência da folha para o contador.
- **Assistência técnica**: chamados com sugestão de garantia (a decisão é sua), especificação original das peças, reposição (RP-) no PCP, visita técnica, custo e cobrança fora da garantia.
- **Auditoria**: toda ação importante fica registrada (quem, quando, o quê).
- **Suporte da plataforma**: dúvida ou problema no sistema? *Suporte da plataforma* abre um chamado com a equipe do Marceneiros da Quebrada; a resposta chega no sino.

### Cliente (site, com a conta do ecossistema)

- **Meu portal**: o que falta fazer (orçamento, contrato, pagamento), cada pedido com parcelas, fabricação, entrega, contrato (ler e aceitar), manual de montagem, garantia e assistência; orçamentos, projetos em 3D e visitas.
- **Minhas compras › Assistência**: pedir assistência com fotos, acompanhar e avaliar.
- **Avisos** (sino): orçamento recebido, pagamento confirmado, produção iniciada/concluída, entrega e montagem marcadas, parcela perto do vencimento, garantia acabando.

### Empresa demonstrativa

No servidor: `php artisan marceneiro:demo --member=seu@email:owner --customer=outro@email`

- Cria a **Marcenaria Exemplo (demo)** com equipe, clientes, catálogo e preços fictícios, 5 projetos gerados pelo motor (cozinha, guarda-roupa, estante, lavanderia, rack), orçamentos, pedidos em várias etapas, produção com tempos, 24 vendas de balcão, despesas fixas, entrega concluída com termo, montagem agendada, chamado de assistência e horas da equipe.
- As pessoas fictícias não entram no sistema: `--member=email:papel` liga **contas reais** (dono, gerente, vendedor, caixa, montador…) e `--customer=email` faz uma conta real virar a cliente da cozinha (para ver o portal). Para ligar depois: `--attach`.
- Fica em rascunho, fora do marketplace; nenhum pagamento real, nenhum documento fiscal. Em produção só com `--allow-production`.
- Apagar tudo: `php artisan marceneiro:demo --remove` (contas reais ligadas não são apagadas).

<!-- fonte: docs/HOMOLOGACAO_ERP.md -->
## Homologação do ERP/PDV Marceneiros (Fase 8)

O que precisa rodar e ser conferido **no servidor** antes de abrir o ERP para marcenarias reais. Aqui no ambiente de desenvolvimento só rodam os motores, as auditorias estáticas e os builds — os testes Laravel não rodam aqui (o Packagist é bloqueado), então **nada abaixo está marcado como aprovado até ser executado no servidor**.

### 1. Bateria automática

```bash
cd /caminho/do/projeto
bash scripts/erp-bateria.sh          # tudo (motores, auditorias, 15 suítes do ERP, suíte completa, rotas, builds)
bash scripts/erp-bateria.sh --rapido # sem a suíte completa do ecossistema
```

- Precisa de `composer install` **com** dependências de desenvolvimento (PHPUnit), `php8.3-sqlite3` e a extensão `zip`. Os testes rodam em SQLite na memória e **não tocam no PostgreSQL de produção**. Depois, volte com `composer install --no-dev`.
- Relatório em `backend/storage/logs/erp-bateria-AAAAMMDD-HHMM.log`. Código de saída = número de itens com falha.
- O teste `ErpDemoCompany` monta a empresa demonstrativa inteira (projeto pelo motor → plano de corte → validação → orçamento → pedido → PCP → balcão → financeiro → entregas → assistência → pessoas), roda os 29 relatórios e o assistente sobre ela e apaga tudo — é o teste de ponta a ponta.

| Suíte | Cobre |
|---|---|
| ErpFoundation | módulos, filiais, depósitos, papéis, perfis, auditoria |
| ErpPos | PDV, caixa, offline sem duplicar, pagamentos com confirmação |
| ErpCommercial | CRM, funil, tabelas de preço |
| ErpStockPurchasing | chapas, sobras, estoque, compras, inventário |
| ErpPcp | PCP, etapas, chão de fábrica, MRP, qualidade, máquinas |
| ErpFinance | títulos, baixa, conciliação, DRE, custeio |
| ErpProposal | propostas, aceite por link/conta, contratos, fiscal desligado |
| ErpLogistics | entregas, montagens, app do montador, assistência |
| ErpWorkforce | pessoas, horas, reembolsos, folha, portal do cliente |
| ErpAssistant | assistente com ferramentas fechadas, avisos automáticos |
| ErpReports | 29 relatórios e exportação |
| ErpComments | comentários internos da equipe, isolamento e prazo para apagar |
| ErpSupport | suporte da plataforma, uso por empresa e log de segurança do superadmin |
| ErpDemoCompany | ponta a ponta com a empresa demonstrativa |
| MarcenariaFlow | marketplace: isolamento entre marcenarias, fluxo do cliente |

### 2. Auditorias estáticas (também rodam aqui)

- `python3 scripts/audit-tenant.py` — todo método do painel que recebe a marcenaria passa por `access->member` (isolamento) e toda rota aponta para um método que existe.
- `python3 scripts/audit-db.py` — colunas e tabelas usadas pelo código existem nas migrações.
- `node scripts/audit-imports.mjs` — imports, namespaces e rotas.
- `php scripts/marcenaria-selftest.php` — motores com casos calculados à mão.

### 3. Roteiro manual com a empresa demo

Crie a demo ligando contas reais da equipe de teste (uma por papel) e uma conta de cliente:

```bash
php artisan marceneiro:demo --member=dono@…:owner --member=caixa@…:cashier --member=montador@…:assembler --member=fin@…:finance --customer=cliente@…
```

Marque cada item só depois de ver funcionando:

- [ ] **Dono**: painel executivo com números; assistente responde “quanto faturei nos últimos 90 dias?”; relatório de vendas por canal baixa em Excel e abre no Excel do escritório; PDF pela impressão.
- [ ] **Caixa** (celular ou computador com leitor): abrir caixa, vender 2 itens pelo código de barras, receber em dinheiro com troco, sangria, fechar com conferência. Desligar a internet, vender, religar: a venda sobe uma vez só.
- [ ] **Pix/cartão**: só com credenciais reais do Mercado Pago e maquininha configurada — a venda fica “a confirmar” até a confirmação (nunca pela tela do cliente).
- [ ] **Produção**: no chão de fábrica, ler a etiqueta de uma peça, iniciar e concluir uma etapa; a ordem anda no PCP; MRP mostra o que falta.
- [ ] **Montador** (celular): ver só o trabalho da equipe dele, checklist, ler volume, sair, chegar, foto, assinatura, termo com código; o pedido conclui e o cliente recebe o aviso.
- [ ] **Cliente**: no portal, ver a cozinha com parcelas, fabricação e entrega; ler e aceitar um contrato; pedir assistência com foto; avaliar depois de resolvida.
- [ ] **Financeiro**: baixar uma conta a receber, importar um extrato de teste (OFX/CSV) e conciliar; DRE do mês; lançar um reembolso aprovado.
- [ ] **Pessoas**: montador aponta horas; dono aprova; custo do projeto muda no custeio.
- [ ] **Avisos**: com o agendador rodando, ver os avisos das 07:10 (parcela, garantia, material em falta) no sino.
- [ ] **Isolamento**: uma conta de outra marcenaria não abre nada da demo (URLs digitadas à mão devolvem 403/404).
- [ ] **Desempenho**: relatório de 1 ano e PCP com dezenas de ordens abrem em poucos segundos.
- [ ] `php artisan marceneiro:demo --remove` apaga tudo e as contas reais continuam.

### 4. Fica para depois de credenciais e contratos (não declarar pronto)

- Emissão fiscal (NF-e/NFC-e/NFS-e): preparada e **desligada**; só com certificado, CSC e homologação na SEFAZ/prefeitura.
- Pix e cartão reais: credenciais do Mercado Pago, webhook público e maquininha Point.
- WhatsApp: provedor contratado e modelos aprovados.
- Integração com folha e com rotas/trânsito: dependem de fornecedor e contrato.

<!-- fonte: docs/AUDITORIA_ERP.md -->
## Auditoria — ERP/PDV Marceneiros × ERP PROMPT MASTER

Data: 18/12/2026, fim da Fase 8. Conferência seção a seção do ERP PROMPT MASTER (47 seções) contra o código entregue.

Legenda: ✅ implementado e coberto por teste escrito · ◐ parcial ou dependente de credencial/contrato · ✗ não implementado · ⚙ decisão tomada com o responsável.

> **Importante:** os testes Laravel foram escritos para todas as fases, mas **não rodaram neste ambiente** (o Packagist é bloqueado aqui). Aqui rodaram: motores (`marcenaria-selftest.php`, 94 casos), auditorias estáticas (isolamento, banco, imports, preço do PDV) e os builds. A aprovação de cada ✅ depende da bateria no servidor — `bash scripts/erp-bateria.sh` (ver `HOMOLOGACAO_ERP.md`).

### Resumo

| | Seções |
|---|---|
| ✅ | 1–4, 6–10, 13–26, 28–32, 34–43, 45 |
| ◐ | 11–12 (Mercado Pago sem credenciais testadas), 33 (aprovações genéricas, WhatsApp), 44 (testes escritos, a executar), 46 (alguns entregáveis por convenção do projeto) |
| ⚙ | 27 (fiscal preparado e desligado), 5 (identidade dos Marceneiros, não nova) |
| ✗ | nenhuma seção inteira; itens pontuais listados abaixo |

### Seção a seção

| # | Seção | Situação | Onde / observação |
|---|---|---|---|
| 1 | Identificação | ✅ | ERP dentro do Marceneiros da Quebrada (decisão do responsável) |
| 2 | Preservação do existente | ✅ | Marketplace, motor paramétrico e cadastros reaproveitados; nenhum contrato de API removido; tela antiga de relatórios substituída mantendo o endpoint |
| 3 | Arquitetura | ✅ | Laravel 13 + PostgreSQL, React 19 + Vite + Tailwind 4; motores em PHP puro com casos à mão |
| 4 | Multi-tenant | ✅ | `WorkshopAccess::member` em todo método do painel — `audit-tenant.py`: 333 métodos, 0 achados; filiais, depósitos, caixas |
| 5 | Identidade visual | ⚙ | Segue a identidade do Marceneiros da Quebrada; claro/escuro |
| 6 | Dashboard | ✅ | Painel executivo (ADR-073) com vendas, margem, produção, estoque, financeiro, metas |
| 7–8 | PDV | ✅ | Leitor, balança, troco, desconto com autorização, corte sob medida, sobras no balcão (ADR-074) |
| 9 | PDV × projetos | ✅ | Do cliente ao pedido e à ordem de produção pelo mesmo motor |
| 10 | Caixa | ✅ | Abertura, sangria, suprimento, fechamento com conferência e justificativa |
| 11 | Formas de pagamento | ◐ | Dinheiro, Pix, cartão, misto, crediário; eletrônico só com confirmação |
| 12 | Mercado Pago | ◐ | Implementado conforme a documentação oficial; **sem credenciais reais testadas**; webhook com assinatura; nunca aprova pelo retorno do navegador |
| 13 | CRM | ✅ | Funil, contatos, um cadastro só de cliente |
| 14 | Orçamentos e propostas | ✅ | Etapas de pagamento, link e conta, aceite, alteração, recusa, hash do texto (ADR-079) |
| 15 | Contratos | ✅ | Modelos (marcados para revisão jurídica), aceite por link e pela conta com hash, IP e documento mascarado |
| 16–18 | Produtos, chapas e sobras | ✅ | Etiquetas CH-/SB-, lote, reserva exclusiva, banco de sobras com economia (ADR-075/076); importação de produtos por **Excel (.xlsx)** ou CSV (ADR-085) |
| 19 | Compras | ✅ | Cotação, comparação, pedido, aprovação, recebimento |
| 20 | PCP | ✅ | Ordens, etapas, capacidade, chão de fábrica (ADR-077) |
| 21 | MRP | ✅ | Necessidades líquidas, prazo de compra |
| 22 | Máquinas | ✅ | Preventiva/corretiva, horas, parada; **sem comando direto às máquinas** (conforme a regra) |
| 23 | Qualidade | ✅ | Inspeções, não conformidades, retrabalho, Pareto |
| 24 | Etiquetas e rastreabilidade | ✅ | PC-, CH-, SB-, VOL-, EN-, AT-, RP- com QR |
| 25 | Financeiro | ✅ | Títulos, baixa, estorno, renegociação, conciliação OFX/CSV, DRE, fluxo (ADR-078) |
| 26 | Custeio | ✅ | Por projeto com horas de máquina e de pessoas; incompleto em vez de estimado |
| 27 | Fiscal | ⚙ | Preparado e **desligado** (decisão do responsável); nada emitido; documentos sem valor fiscal identificados |
| 28 | Funcionários | ✅ | Fichas, horas com aprovação, produtividade, bônus, reembolso, documentos, treinamentos, folha (ADR-081) |
| 29 | Entregas e montagem | ✅ | Agenda, roteiro, volumes, app do montador, termo com código (ADR-080) |
| 30 | Portal do cliente | ✅ | `/meu-portal` com a conta única do ecossistema (ADR-081) |
| 31 | Garantia e assistência | ✅ | Chamados, sugestão de cobertura, reposição, visita, custo (ADR-080) |
| 32 | IA no ERP | ✅ | 13 ferramentas fechadas de leitura; IA só escolhe a consulta; sem SQL, sem escrita (ADR-082) |
| 33 | Comunicação | ◐ | Messenger do ecossistema (texto, áudio, imagem, vídeo, documento); **comentários em projetos e ordens** (ADR-084); 10 avisos automáticos da lista + documentos (ADR-082). Falta: fluxo genérico de “aprovações” fora dos já existentes (proposta, contrato, horas, reembolso, desconto); WhatsApp só preparado (provedor e modelos) |
| 34 | Offline | ✅ | PDV offline com fila e idempotência; eletrônico offline fica “a confirmar” |
| 35 | Relatórios | ✅ | 29 relatórios; Excel, CSV e PDF pela impressão (ADR-083) |
| 36 | Marketplace | ✅ | Mesmo cadastro, projetos, pedidos e pagamentos; vitrine demo fora do marketplace |
| 37 | Menu administrativo | ✅ | Menu por grupos com busca (Ctrl K), filtrado por papel e módulo |
| 38–40 | Backend, frontend, banco | ✅ | Domínio `Marcenaria/Erp` + `Engine`; migrações 000058–000068 documentadas em `BANCO_DE_DADOS.md` |
| 41 | Segurança | ✅ | Isolamento auditado, criptografia de dados pessoais, documentos mascarados, arquivos privados, auditoria de ações, limites de requisição |
| 42 | Superadministrador | ✅ | Empresas, planos, assinaturas, módulos por empresa, comissões, volume, consumo de IA, cobranças; **uso por empresa** (usuários, projetos, pedidos, IA, arquivos privados, última atividade), **log de segurança** e **chamados de suporte** (ADR-085) — só contagens e trilha, sem abrir dados privados |
| 43 | Planos | ✅ | Planos configuráveis pelo superadmin (nome, valor, limites, módulos) |
| 44 | Testes | ◐ | 14 suítes de integração + ponta a ponta com a empresa demo, **a executar no servidor**. Cobertos: isolamento, caixa, venda, pagamento misto, cancelamento, estorno, reserva de chapa, sobras, orçamento→pedido, ordem de produção, MRP, custeio, títulos, parcelas, permissões, offline sem duplicar, relatórios. A conferir no servidor: webhooks do Mercado Pago com credencial; **emissão fiscal em homologação ✗** (fiscal desligado) |
| 45 | Fases | ✅ | 1 a 8 entregues (ADR-073 a 084) |
| 46 | Entregáveis | ◐ | Código, migrações, models, controllers, services, seeders, testes, `.env.example`, OpenAPI, Docker, backup, deploy, manuais (`MANUAL_ERP_MARCENEIROS.md`), auditoria (este), relatório de testes (gerado pela bateria no servidor), pendências. **Por convenção do projeto**: regras em services + `WorkshopAccess` em vez de Policies/Actions; factories só de usuário (os testes criam dados pelos serviços). Scripts PowerShell existem para o ambiente de desenvolvimento; a bateria é Bash (roda no servidor Linux) |
| 46 | Empresa demonstrativa | ✅ | `php artisan marceneiro:demo` (ADR-084) |
| 47 | Instrução final | ✅ | Sem pagamento simulado como real, sem documento fiscal fictício como autorizado, motor único, marketplace preservado |

### Achados desta auditoria (corrigidos)

- Superadmin sem uso por empresa, log de segurança e suporte → implementados (ADR-085).
- Importação de Excel pendente desde a Fase 2 (dependia de biblioteca) → leitor próprio com travas (ADR-085).

- Faltavam comentários internos em projetos e ordens de produção (seção 33) → implementados (`mc_comments`, ADR-084).
- A conferência de rotas da auditoria de isolamento confundia grupos aninhados → corrigida (agora acompanha a pilha de grupos); 0 rotas quebradas.

### Pendências que dependem de terceiros

Emissão fiscal (certificado, CSC, homologação), Mercado Pago real (credenciais, webhook público, Point), WhatsApp (provedor e modelos), folha de pagamento e rotas com trânsito (fornecedor e contrato). Ver `PENDENCIAS.md`.

<!-- fonte: docs/AUDITORIA_MARCENEIROS.md -->
## Auditoria — Marceneiros da Quebrada × PROMPT MASTER

Data: 13/12/2026. Objeto: o `onibus-da-quebrada.zip` entregue ao fim da fase 4, conferido contra (a) a pasta de trabalho e (b) o PROMPT MASTER enviado (`4db358bd-attachment.txt`, 1.003 linhas, 30 seções).

Legenda: ✅ implementado · ◐ parcial · ✗ não implementado · ⚙ decisão tomada com o responsável (desvio consciente do prompt).

### 1. Resultado em uma linha

O zip é **idêntico** à pasta de trabalho (nenhum arquivo a mais, a menos ou diferente, fora as pastas excluídas de propósito) e **tudo que foi declarado nas entregas das fases 1 a 4 está nele**. Em relação ao PROMPT MASTER, as fases 1 a 4 estão implementadas com lacunas listadas abaixo; as fases 5 e 6 têm só o modelo de dados. A auditoria achou **2 defeitos reais**, já corrigidos (seção 4).

### 2. Fidelidade do zip

| Conferência | Método | Resultado |
|---|---|---|
| Conteúdo igual à pasta de trabalho | zip extraído em pasta limpa e comparado arquivo a arquivo (`diff -rq`) | **0 diferenças** |
| Exclusões | procura de `node_modules`, `vendor`, `dist`, `.expo`, `.run` e `.env` reais no zip | nenhum incluído |
| Segredos | busca por chaves reais (APP_KEY preenchida, tokens do Mercado Pago, chaves privadas) | nenhum; só `.env.example` com campos vazios |
| Tamanho | — | 4,8 MB compactado, 17 MB extraído |

### 3. Verificações executadas a partir do zip extraído

| Verificação | Resultado |
|---|---|
| `php -l` em todo o backend | 612 arquivos, 0 erros |
| `php scripts/marcenaria-selftest.php` (motores com projetos de referência calculados à mão) | **41 ok, 0 falha** |
| Auditoria estática do banco (`scripts/audit-db.py`) | 249 tabelas, 198 models, 504 FKs, 0 achados novos (48 falsos positivos já conferidos à mão e registrados) |
| Rotas, imports e namespaces (`scripts/audit-imports.mjs`) | 612 PHP + 603 TS, 1.792 imports, nada quebrado |
| Chamadas do `marceneiro-web` × rotas do backend | 126 chamadas conferidas; nenhuma sem rota (os 10 alertas do script eram expressões montadas em tempo de execução, conferidas à mão) |
| `npm ci` + `tsc` + `vite build` do `marceneiro-web` e do `frontend` (admin) | ok |
| `npm ci` + `tsc` dos outros 11 sites (que receberam o link do Marceneiros) | 11 ok |
| OpenAPI | 660 caminhos, YAML válido |
| **Não executado** | migrações, seeders, rotas Laravel e PHPUnit (sem Composer neste ambiente); Mercado Pago real |

### 4. Defeitos encontrados e corrigidos nesta auditoria

1. **Cadastro de vitrine falhava se a pessoa não tocasse no tipo:** a tela “Seja profissional” começava com o tipo `marcenaria`, que não existe na lista do backend (`empresa`, `autonomo`, `projetista`, `montador`) → erro 422. Corrigido para `empresa`; o texto de “Como funciona” também citava “fornecedor” como tipo de vitrine e foi ajustado.
2. **Variável sobrando:** `marceneiro-web/.env.example` e `vite-env.d.ts` tinham `VITE_MAP_STYLE_URL`, herdada do site do Motorista e não usada. Removida.

### 5. Cobertura do PROMPT MASTER, seção por seção

#### 2. Arquitetura tecnológica
| Item | Situação | Evidência / observação |
|---|---|---|
| Laravel 13, React + TypeScript, API `/api/v1`, Sanctum, Google OAuth, Redis/filas, Reverb | ✅ | ecossistema existente; `routes/api.php`, `ProcessMcMedia` (fila), eventos `mc.*` |
| Banco MySQL/MariaDB | ⚙ | PostgreSQL por decisão do responsável (ADR-061) |
| Three.js **e React Three Fiber** | ◐ | Three.js puro (`Viewer3D.tsx`), sem R3F |
| Desenhos SVG/Canvas | ✅ | vista frontal e plano de corte em SVG |
| Motor paramétrico independente | ✅ | `Domains/Marcenaria/Engine` (PHP puro, testado sem Laravel) |
| Nesting 2D | ✅ | `CuttingOptimizer` (MaxRects e guilhotina) |
| PDF por DomPDF ou Chromium headless | ◐ | PDF pelo navegador do usuário (páginas `/imprimir/...`); sem geração no servidor |
| IA com provedores intercambiáveis | ◐ | só Gemini (conta da própria pessoa) + interpretação por regras; não há contrato de provedor trocável |
| Mercado Pago oficial | ◐ | escrito conforme a documentação; não testado, desligado |
| Armazenamento S3 | ✅ | disco configurável do ecossistema |
| PWA | ✅ | `manifest.webmanifest` + `sw.js` |
| OpenAPI | ✅ | `docs/openapi.yaml` |
| Domínios com Services, Actions, DTOs, Contracts, Policies, Events, Jobs e testes | ◐ | Services, Engine, Jobs, eventos e testes; sem Actions/DTOs/Contracts/Policies formais (autorização em `WorkshopAccess`) |

#### 3. Identidade visual — ✅
Amarelo/preto/grafite + tons de madeira, Fluent (superfícies acrílicas), claro/escuro, responsivo (`styles/index.css`, `useTheme`). A identidade do Lojas da Quebrada não estava disponível; foi usada a do ecossistema.

#### 4. Perfis
| Perfil | Situação |
|---|---|
| Superadministrador, administrador da plataforma (`woodwork_admin`) | ✅ |
| Cliente final | ✅ |
| Marceneiro autônomo, empresa, projetista, montador (tipos de vitrine) | ✅ |
| Projetista, montador, operador de plano de corte, colaborador (papéis na equipe) | ✅ |
| Fornecedor de materiais e de ferragens | ✗ (só tabela `mc_suppliers`; fase 5) |
| Ambiente isolado por marcenaria, permissões e configurações próprias | ✅ `WorkshopAccess` + `McCatalog::PERMISSIONS` |

#### 5. Marketplace de marceneiros
| Item | Situação |
|---|---|
| Vitrine `/profissionais/{slug}` com nome, logo, fotos, vídeos, portfólio por categoria, região, especialidades, avaliações, prazo, serviços, orçamento, chat, agenda de visitas, garantia, dados legais | ✅ |
| Projetos prontos à venda na vitrine | ✗ (projetos digitais não feitos) |
| Checkout individual | ◐ por pedido, desligado até o teste do Mercado Pago |
| Busca por cidade, bairro, distância, especialidade, preço, avaliação, disponibilidade | ✅ |
| Reputação só de serviço contratado | ✅ (avaliação exige pedido concluído) |

#### 6. IA para interpretação
| Item | Situação |
|---|---|
| Texto: tipo de móvel, medidas e unidades, requisitos, materiais/acabamentos, ausências, perguntas, dados estruturados, envio ao motor, proposta visual | ✅ (regras + Gemini opcional; prévia 3D no assistente) |
| Calcular componentes e materiais / orçamento preliminar a partir da narrativa | ◐ componentes sim; orçamento só depois que a marcenaria monta (o assistente público não mostra preço) |
| Voz, fotos, esboços, plantas, PDF, desenhos técnicos | ✗ |
| Não inventar medidas; origem, confiança e validação | ✅ trava `numberAppearsIn` + `MarcenariaAi::guard` (testadas) |

#### 7. Motor paramétrico
| Item | Situação |
|---|---|
| mm; laterais, bases, tampos, divisórias, prateleiras, portas, gavetas, fundos, travessas, rodapés, recuos, folgas, sobreposições, consumo | ✅ |
| Nichos | ◐ (estante com colunas; sem módulo “nicho” próprio) |
| Encaixes / posicionamento de ferragens / furação | ◐ ligações com quantidades; sem coordenadas de furação |
| Regras: construção, espessura, veio, fita, folgas, limites estruturais (vão de prateleira) | ✅ |
| Tipo de dobradiça/corrediça por modelo, capacidade de carga, especificação do fabricante | ◐ regras práticas genéricas marcadas para conferência; a marcenaria liga sua ferragem à chave do motor, mas o motor não lê regras por modelo |
| Biblioteca de módulos reutilizáveis | ✅ 4 módulos |

#### 8. Biblioteca de móveis
✅ balcão, aéreo, guarda-roupa, estante (cobre cozinha por composição de módulos). ✗ closet em L, painel de TV, rack, escrivaninha, mesa, bancada, criado-mudo, cômoda, sapateira, gabinete, comercial, escritório, lavanderia. ✗ marcenaria cadastrar o próprio modelo paramétrico (só regras construtivas).

#### 9. Editor 2D/3D
✅ frontal, 3D com rotação 360° e zoom, cotas gerais, alterar dimensões, portas, gavetas, divisórias/vãos, prateleiras, mesma geometria do motor, sem imagem de IA. ◐ esconder frentes (não é simulação de abertura). ✗ vista lateral e superior, vista explodida, cor/material/puxador no editor, simulação de abertura, colisões, ambiente virtual, recálculo automático (exige “Gerar”), edição pelo cliente (o cliente só visualiza).

#### 10–11. Materiais, cores e acabamentos
✅ catálogo central + próprio, preço por chapa/m²/m, espessura, formato, veio, SKU, fabricante, categoria, unidade, data do preço. ◐ campos de cor, textura, foto, peso, fornecedor e estoque existem no banco mas não têm tela. ✗ importação CSV/Excel. ✗ biblioteca visual de cores (`mc_material_colors` sem API/tela). ◐ combinar materiais por uso (caixa, frentes, fundo) sim; tampos/detalhes não; recálculo do orçamento em tempo real não.

#### 12. Plano de corte
✅ chapa real, espessura, serra, refilo, veio, rotação, quantidades, sobras, separação por material, guilhotina com sequência, várias heurísticas comparadas, chapas, áreas, aproveitamento, sobras, identificação e medidas das peças, PDF (pelo navegador). ◐ restrições de máquina (só serra/refilo/algoritmo). ✗ exportação CSV, Excel, SVG (arquivo), DXF; camada CNC.

#### 13. BOM
✅ chapas, peças, fitas, dobradiças, corrediças, puxadores, parafusos, cavilhas, minifix, suportes de prateleira, pés, acessórios (suporte de aéreo, cabideiro). ✗ confirmat, cantoneiras, trilhos, pistões, colas, adesivos, LED (o motor não aplica). ◐ ficha da ferragem: fabricante, modelo, SKU e preço com tela; dimensões, carga, instalação, compatibilidade e fornecedor só no banco.

#### 14. Orçamento
✅ chapas efetivas (sem contar desperdício duas vezes), materiais, ferragens, fita, serviços (corte, furação, usinagem, acabamento, mão de obra, projeto, montagem, transporte, deslocamento), custos indiretos, imposto, comissão, margem, desconto, centavos inteiros, 3 modalidades, versionado com validade e retrato de preços. ◐ taxa de pagamento só informada (não entra no preço); ◐ tabela de preços própria: a marcenaria lança os serviços a cada orçamento (não há tabela salva).

#### 15. Manual de montagem
✅ identificação do projeto e da marcenaria, dimensões, lista de peças e ferragens, ferramentas, numeração, sequência pelo grafo de ligações (testada), segurança, versão e liberação com checksum. ◐ capa simples. ✗ imagem 3D no PDF (usa vista frontal), vista explodida, instruções ilustradas, posição de ferragens, pontos de fixação, diagramas de furação, acabamento e manutenção, QR para a versão digital.

#### 16. Etiquetas
✅ código do projeto e da peça, nome, medidas, material, fita, veio, QR, A4. ✗ cor separada, cliente, marcenaria, impressora térmica.

#### 17. Mercado Pago
✅ (escrito, **não testado**) OAuth oficial sem pedir senha, renovação de token, criptografia, checkout por marcenaria, split com `marketplace_fee`, pedido por vendedor, webhook com assinatura, idempotência, validação de valor/moeda, consulta oficial do pagamento, notificação duplicada ignorada, estorno, auditoria, sandbox/produção pelo `live_mode`, nunca aprova pelo navegador, documentação oficial consultada antes. ◐ histórico de transações e estornos por pedido. ✗ relatórios financeiros e conciliação.

#### 18. Fluxo de contratação
✅ descrever, medidas, proposta visual, escolher marceneiro, validação técnica, orçamento definitivo, aprovar, pagar (desligado), acompanhar fabricação e entrega, documentação (marcenaria imprime), avaliar. ◐ personalizar e escolher materiais (feito pela marcenaria, não pelo cliente); estimativa de preço para o cliente antes do orçamento. ✅ agendar a montagem (dez/2026). Estados: 15 de 15 usados — “Aguardando aprovação” quando o cliente abre o orçamento e “Em acabamento” entre produção e pronto.

#### 19. Projetos digitais — ✅ (dez/2026, ADR-068): pacote do projeto validado, arquivos privados, link temporário, licença; personalização pelo contato com a marcenaria.
#### 20. Fornecedores — ✅ (dez/2026, ADR-068): cadastro com aprovação, cotação a partir da lista de materiais, comparação de preço e prazo, compra → conta a pagar → estoque.
#### 21. ERP
✅ CRM, leads, projetos, orçamentos, pedidos, sobras, colaboradores, histórico de atendimento (conversas), Kanban de vendas. ✅ (dez/2026, ADR-067/068) Kanban de produção, garantias com gestão, agenda de montagem, contas a pagar/receber, fluxo de caixa, estoque de chapas e ferragens com baixa automática, rentabilidade por pedido, indicador de desperdício, gestão de fornecedores e cotações.

#### 22. Comunicação
✅ texto, notificações em tempo real, histórico. ✅ (dez/2026) áudio gravado no navegador, foto, vídeo e PDF como anexos privados; aprovação formal de alterações; preparo para WhatsApp (consentimento, fila, conector não configurado — ADR-069).

#### 23. Monetização
✅ comissão, planos grátis/profissional (limites), destaque, tudo configurável pelo superadmin sem percentual no código. ◐ preço de crédito de IA e publicidade de fornecedor só como regra (sem venda/veiculação). ✅ (dez/2026) venda de projetos digitais com comissão própria; assinatura mensal com ativação pela equipe e vencimento automático. ✅ (dez/2026, ADR-069) publicidade patrocinada e de fornecedores pelo sistema de anúncios do ecossistema. ✗ cobrança online de assinaturas, venda de créditos de IA (hoje a IA usa a conta Gemini da própria pessoa: não há crédito da plataforma para vender), serviços premium de engenharia e otimização avançada de corte.

#### 24. Banco de dados
✅ todas as entidades da lista existem (prefixo `mc_`; `users`, `roles`, `permissions`, `notifications` e `audit_logs` do ecossistema; o tenant é `mc_workshops`), com FKs, índices (inclusive das FKs no PostgreSQL), transações e isolamento por `workshop_id`. ✗ factories do domínio Marcenaria.

#### 25. Estrutura de pastas — ⚙
Integrado ao ecossistema (escolha “Dentro do ecossistema”): um domínio `Marcenaria` com `Engine`, `Models`, `Services`, `Payments`, `Jobs`, `Support` e site `marceneiro-web/`, em vez da árvore de 18 domínios do prompt.

#### 26. Segurança
✅ RBAC, isolamento, proteção a IDOR (consulta sempre filtrada pelo tenant), SQL parametrizado, rate limiting, criptografia de credenciais e dados pessoais, auditoria, validação de upload, preço calculado no servidor, limite diário de IA, projeto preliminar marcado, trava de fabricação (validação da mesma versão por número e hash). ◐ backup só antes de cada deploy (`pg_dump`), sem rotina agendada. ✗ remoção de dados pessoais antes de enviar a narrativa ao Gemini.

#### 27. Painel do superadmin
✅ marceneiros, clientes, projetos, pedidos, volume, comissões, assinaturas, IA, conversão, geografia, avaliações, fornecedores, planos, regras, especialidades. ✗ reclamações e disputas; custo operacional real (o custo de IA fica 0 porque usa a conta da pessoa).

#### 28. Testes obrigatórios
| Teste | Situação |
|---|---|
| Interpretação, conversão de unidades, cálculo dimensional, geometria, plano de corte, sobreposição, veio, desperdício, orçamento, manual, webhook (assinatura), projetos de referência | ✅ executados aqui (41 casos) |
| Versionamento | ◐ determinismo do hash; versões no banco não testadas |
| Compatibilidade de ferragens, colisões | ✗ |
| Isolamento multi-tenant, checkout, idempotência de pagamentos, permissões | ✗ (precisam de testes Feature com banco; nenhum escrito) |

#### 29. Fases
| Fase | Situação |
|---|---|
| 1 Fundação | ✅ |
| 2 Engenharia | ✅ com lacunas do editor e da IA multimodal |
| 3 Planejamento industrial | ✅ com lacunas de exportação e do manual ilustrado |
| 4 Comercialização | ◐ sem projetos digitais; Mercado Pago não testado |
| 5 Gestão empresarial | ✗ |
| 6 Homologação | ✗ |

#### 30. Entregas
✅ backend, frontend, migrações, seeders, demonstração (4 vitrines fictícias), `.env.example`, OpenAPI, scripts Windows e Linux, deploy, subdomínio (nginx + certbot), manuais, relatório de testes, funcionalidades e pendências (`docs/MARCENEIROS_DA_QUEBRADA.md`, `docs/PENDENCIAS.md`). ◐ Docker: o do ecossistema sobe API, fila, Reverb e banco; os sites (inclusive o Marceneiros) são servidos pelo nginx do servidor, como os demais. ◐ demonstração sem projetos, orçamentos ou pedidos de exemplo.

### 6. Alterações em aplicações existentes (transparência)

O prompt pede “não altere aplicações existentes sem autorização”. A integração ao ecossistema (opção escolhida) mexeu, de forma aditiva, em:

- **Todos os sites** (`frontend` e os 12 sites, mais `motorista-app`): entrada `marceneiro` no `ecosystem.ts`; link no menu e no rodapé; tipo `marceneiro_site` no Messenger.
- **Backend compartilhado:** `RoleSlug` (papel `woodwork_admin`), `RolesAndPermissionsSeeder`, `DatabaseSeeder`, `GoogleAuthController` (app `marceneiro`), `PresenceService`, `config/cors.php`, `config/onibus.php`, `config/services.php`, `.env.example` e `routes/api.php`.
- **Painel administrativo** (`frontend/`): página `/admin/marcenaria`, item no menu, papel no `authStore`.
- **Infra e scripts:**
  - `nginx/production.conf` e `deploy-producao.sh`; o deploy agora roda o self-test antes das migrações e para se ele falhar;
  - `dev-start`/`dev-status` passaram a iniciar e mostrar todos os sites;
  - `generate-og-images.py`, `audit-db.py` e `audit-imports.mjs`.

Nenhuma regra de negócio de outro produto foi alterada; o Lojas da Quebrada não foi tocado.

### 7. Prioridades sugeridas

1. Rodar no servidor: `composer install`, `migrate --seed` e testes Feature de isolamento, permissões, versionamento e idempotência (hoje inexistentes).
2. Testar o Mercado Pago no sandbox (incluindo confirmar se `marketplace_fee` é valor) antes de ligar.
3. Fechar os fluxos do cliente que faltam: agendar montagem, estados “Aguardando aprovação” e “Em acabamento”.
4. Fase 5 (fornecedores, estoque, financeiro, Kanban de produção) e projetos digitais.
5. Lacunas de engenharia: mais modelos, vistas lateral/superior e explodida, exportação DXF/CSV, manual ilustrado com furação, IA multimodal.

### 6. Atualização de 14/12/2026 (ADR-067)
Implementado: testes de integração em `backend/tests/Feature/MarcenariaFlowTest.php` (rodar no servidor), backup diário (`infrastructure/backup`), remoção de dados pessoais antes da IA (`Engine/Redactor`), fluxo do cliente (montagem, anexos, aprovações, estados que faltavam) e gestão (produção, estoque, financeiro, relatórios, garantias). Continua faltando: fornecedores/cotações (seção 20), projetos digitais (19), cobrança de assinaturas e serviços premium (23), factories do domínio e o teste real do Mercado Pago no sandbox.

### 7. Atualização de 14/12/2026 (ADR-068)
Implementado: fornecedores e cotações (seção 20), projetos digitais (19), vigência de planos pagos (23, sem cobrança online). Também corrigida a página "O que vem por aí", que ainda listava como futuras funções já prontas. Continua faltando: cobrança online (assinaturas e créditos de IA), publicidade de fornecedores, serviços premium, WhatsApp, factories do domínio e o teste real do Mercado Pago.

### 8. Atualização de 14/12/2026 (ADR-069)
Implementado: espaços de publicidade no Marceneiros e preparação do WhatsApp. Continua faltando (depende de decisão do dono): cobrança online, créditos de IA da plataforma, serviços premium; provedor de WhatsApp; teste real do Mercado Pago.

### 9. Atualização de 14/12/2026 (ADR-070)
Estrutura de cobrança de segundo nível pronta e **toda liberada**: regras por serviço desligadas, uso medido, carteira pré-paga e repasse ao cliente pelo orçamento. Seção 23: “cobrança por serviços premium de engenharia” e “otimização avançada de corte” agora têm onde ser configuradas (plano de corte, documentos, IA, orçamento), sem valor definido. Continua faltando: recarga online da carteira e cobrança online de planos (dependem da escolha do provedor).

### 10. Atualização de 14/12/2026 (ADR-071)
Itens 9 e 10 do checklist da VPS: prontidão no superadmin, antivírus, S3 nos arquivos privados, conector WhatsApp Cloud API, recarga/planos pelo site, AdSense com consentimento, chamadas de voz e vídeo com TURN temporário. Tudo desligado até a credencial; nada disso foi testado contra os serviços reais.

### 11. Atualização de 14/12/2026 (ADR-072)
Tutorial com balões para cliente, marceneiro e fornecedor. Também corrigido o texto da Visão geral do painel, que ainda dizia que plano de corte, orçamento e pagamento estavam “em desenvolvimento”.

# Parte 9 — Recursos compartilhados

<!-- fonte: docs/MESSENGER.md -->
## Messenger da Daquebrada

Mensagens 1:1 no estilo do LinkedIn, para todo o ecossistema: app do Ônibus da Quebrada (passageiro e painel administrativo), site da Rádio e portal de Notícias. **Não aparece na tela de condução do motorista.** É um canal novo, separado das conversas de trabalho (empresa ↔ profissionais e Rede de profissionais).

### Como funciona

- **Ativação**: a pessoa logada declara a faixa de idade (18+, 16–17 ou menos de 16), escolhe nome, título, cidade e recado, e aceita as regras. Menos de 16: não ativa.
- **Conexões**: convite → aceite, como no LinkedIn. Só conexões conversam. Convite recusado só pode ser refeito depois de 30 dias. Limite diário de convites (40 adultos, 10 para 16–17).
- **Conversas**: janela acoplada no canto inferior direito (até 2 abertas no desktop; tela cheia no celular), "digitando…", visto (✓✓), editar em até 15 min, apagar, arquivar, limpar só para mim, silenciar.
- **Perfil e presença (estilo MSN)**: no perfil, a **linha superior** mostra "♫ Ouvindo: Artista — Música" quando a Rádio da Quebrada está tocando para a pessoa; abaixo, "Online no app Ônibus da Quebrada / no site da Rádio / no Notícias / no painel". Cada parte (online, de onde, ouvindo) é uma opção **desligada por padrão** e aparece **só para conexões**. O recado pessoal (status) aparece quando ela não está ouvindo nada.
- **Tempo real**: eventos no canal privado `user.{id}` do Reverb (`messenger.message`, `.message.updated`, `.read`, `.typing`, `.invite`, `.connection`). Sem Reverb configurado, consulta periódica.

### Proteções

| Regra | Como |
|---|---|
| Só conexões conversam | servidor recusa envio sem conexão aceita |
| 16–17 anos | nunca aparece na busca; adultos não podem convidar (resposta genérica, não revela a idade); pode convidar quem conhece; conversas com links, telefones, e-mails e "me chama no zap/insta" bloqueados |
| Bloqueio | reaproveita `user_blocks` (vale no ecossistema), desfaz a conexão, impede convite e mensagem |
| Denúncia | por mensagem ou conversa, com opção de bloquear junto; a moderação vê só as últimas 20 mensagens até o ponto denunciado; "risco a menor" aparece primeiro |
| Suspensão | moderação suspende do Messenger; reativação registrada na auditoria |
| Privacidade | texto das mensagens criptografado no banco (APP_KEY); apagadas somem para os dois e o texto é eliminado em 30 dias (`messenger:purge-deleted`); presença não usa os dados anônimos de audiência da rádio |
| Abuso | 30 mensagens/min, 180 requisições/min por pessoa |

### Telas

- Messenger: componente `MessengerDock` (pasta idêntica em `frontend/src/modules/messenger`, `radio-web/src/messenger`, `news-web/src/messenger`).
- Moderação: **Administração → Messenger: denúncias** (`/admin/messenger`), para moderador e superadmin.

### O que ainda não tem (próximas etapas)

Grupos, envio de fotos/arquivos, notificação push de mensagem nova com o app fechado e busca dentro das conversas (o texto é criptografado no banco).

<!-- fonte: docs/COMPARTILHAMENTO.md -->
## Compartilhamento (Open Graph e X/Twitter)

Os três sites usam **o mesmo bloco de tags, na mesma ordem**, e imagens de prévia no mesmo modelo.

| Site | Imagem padrão (1200×630) | Tags |
|---|---|---|
| onibus.daquebrada.app.br | `frontend/public/og-image.png` | fixas no `frontend/index.html` |
| radio.daquebrada.app.br | `radio-web/public/og-image.png` | fixas no `radio-web/index.html` + dinâmicas por página e por sala |
| noticias.daquebrada.app.br | `news-web/public/og-image.png` | fixas no `news-web/index.html` + dinâmicas por matéria, editoria e demais páginas |
| politica.daquebrada.app.br | `politica-web/public/og-image.png` | as mesmas do portal de notícias, com `?portal=politica` |
| botecos.daquebrada.app.br | `botecos-web/public/og-image.png` | fixas no `botecos-web/index.html` + dinâmicas por estabelecimento e por edição do concurso |
| mecanicos.daquebrada.app.br | `mecanicos-web/public/og-image.png` | fixas no `mecanicos-web/index.html` + dinâmicas por oficina, cidade e especialidade |
| deliveryfood.daquebrada.app.br | `delivery-web/public/og-image.png` | fixas no `delivery-web/index.html` + dinâmicas por loja, cidade e categoria |
| tv.daquebrada.app.br | `tv-web/public/og-image.png` | fixas no `tv-web/index.html` + dinâmicas por programa, episódio e canal |

As imagens são geradas por `python3 scripts/generate-og-images.py`: fundo escuro, marca à esquerda, nome em duas linhas, frase e faixa amarela com o endereço. Para mudar uma frase, edite a lista `SITES` e rode de novo.

### Bloco padrão (nesta ordem)

`title`, `description`, `canonical`, `og:locale` (pt_BR), `og:type`, `og:site_name`, `og:title`, `og:description`, `og:url`, `og:image`, `og:image:type`, `og:image:width`, `og:image:height`, `og:image:alt`, `twitter:card` (summary_large_image), `twitter:title`, `twitter:description`, `twitter:image`, `twitter:image:alt`.

### Matérias e editorias (dinâmico)

Os sites são montados no navegador e os robôs de prévia não executam JavaScript. Por isso o Nginx do portal reconhece os robôs (WhatsApp, Facebook, X, Telegram, LinkedIn, Slack, Discord, Google, Bing, Pinterest) e entrega a eles a página `GET /api/v1/news/og/{slug}` (ou `/og/editoria/{slug}`), com o mesmo bloco e mais:

- `og:type` = `article`; imagem = capa da matéria com tamanho e tipo reais (se o armazenamento for local) e legenda como texto alternativo; sem capa, a imagem padrão do portal;
- `article:published_time`, `article:modified_time`, `article:section` (editoria), um `article:tag` por tag e `author` (assinatura).

A capa da matéria vai para as redes como **JPEG 1200×630** (recorte central, abaixo de 300 KB, sem metadados), gerado na primeira prévia em `news/og/` no disco `public` (`App\Support\Og\OgCoverImage`). Motivo: a redação aceita capa em WebP e PNG grandes, e o WhatsApp e outros robôs não mostram WebP nem imagem pesada. O nome do arquivo vem do caminho da capa: trocou a capa, a prévia antiga é apagada e a URL muda, então as redes buscam a nova. Se o servidor não conseguir gerar (sem GD com JPEG/WebP), vai a capa original.

As demais páginas do portal também têm prévia própria, por `GET /api/v1/news/og/pagina/{página}`: `videos`, `ultimas`, `estados`, `nacional`, `busca`, `expediente`, `envie-sua-pauta`, `privacidade` e `estado/{UF}` ou `estado/{UF}/{id do município}` (nome do estado ou "Município - UF" só da lista do IBGE; fora dela, a prévia padrão). O Política da Quebrada usa as mesmas rotas com `?portal=politica`.

### Rádio (dinâmico)

O Nginx da rádio (`infrastructure/azuracast/nginx-radio.conf`, mapa próprio `$radio_preview_bot` com a mesma lista de robôs) entrega aos robôs `GET /api/v1/radio-web/og/{página}`:

- início: título padrão e a descrição da estação cadastrada no painel;
- `programacao` (com até 4 nomes de programas da grade), `pedidos`, `salas`, `regras` e `privacidade`;
- `salas/{slug}` → `/og/sala/{slug}`: nome e descrição da sala ativa. Nunca leva mensagens, apelidos ou quem está na sala.

A prévia nunca mostra "tocando agora": as redes guardam a prévia em cache e a música já teria mudado. Imagem: a padrão da rádio (1200×630).

O código das páginas mínimas é um só (`App\Support\Og\OgHtml`), usado pelo portal e pela rádio, para o bloco sair igual e na mesma ordem.

### Como testar depois do DNS

1. Depurador de compartilhamento do Facebook: cole o link e clique em "Buscar novamente" (também atualiza a prévia do WhatsApp com o tempo).
2. Mande o link para você mesmo no WhatsApp e no Telegram.
3. `curl -A "WhatsApp/2.23" https://noticias.daquebrada.app.br/materia/<slug>` deve devolver as tags. O mesmo vale para `https://noticias.daquebrada.app.br/videos`, `https://radio.daquebrada.app.br/programacao` e `https://radio.daquebrada.app.br/salas/<slug>`.

Prévias ficam em cache nas redes: depois de trocar a capa ou o título, use "Buscar novamente" no depurador.

<!-- fonte: docs/ASSISTENTE_GEMINI.md -->
## Assistente Gemini da redação

Ajuda repórteres e editores do Notícias da Quebrada a **apurar e escrever**. Fica no editor de matérias (Painel → Notícias: redação) e nas pautas dos leitores ("Apurar e escrever"). Quem decide e publica é sempre o jornalista.

### O que faz

| Ação | Busca na web | Resultado |
|---|---|---|
| **Pesquisar** | Sim (busca do Google) | Briefing em seções (resumo, o que se sabe com fonte, números, o que apurar, quem ouvir, ângulos para a quebrada), lista de fontes e as sugestões de pesquisa do Google |
| **Rascunho** | Não (usa a pesquisa feita) | Título, linha fina, texto em Markdown e tags no editor; dúvidas marcadas com `[VERIFICAR: …]` |
| **Títulos** | Não | 5 títulos e 3 linhas finas para escolher |
| **Revisar** | Não | Texto revisado (ortografia, clareza) sem mudar fatos + notas do que conferir |
| **Checar fatos** | Sim | Cada afirmação do texto com ✅ ⚠️ ❌ ❓ e a fonte |

Regras fixas enviadas ao modelo: não inventar fatos, números, nomes ou falas; ligar cada informação a uma fonte; marcar dúvidas; proteger crianças, adolescentes e vítimas; o texto passa por revisão humana. Matérias em que o assistente foi usado recebem a marcação **"feita com auxílio de IA"**, exibida no fim da matéria. Só o editor pode retirá-la.

### Como o jornalista conecta

Duas formas, escolhidas no próprio painel:

1. **Conta Google (OAuth)** — botão "Conectar com minha conta Google". O Google pede autorização e o sistema confere se a conta autorizada é **a mesma do login no painel** (mesmo e-mail verificado); se for outra, recusa. O acesso fica guardado criptografado e é renovado sozinho; "Desconectar" revoga no Google.
2. **Chave de API própria** — o jornalista cria uma chave em aistudio.google.com e cola no painel. O sistema testa a chave antes de salvar.

#### Quem paga e quem conta o uso

- **Conta Google (OAuth):** a autorização é do jornalista, mas o consumo e a cobrança da Gemini API ficam no **projeto do Google Cloud da plataforma** (o dono do cliente OAuth, ou o projeto em `GEMINI_QUOTA_PROJECT`). Assinaturas pessoais do app Gemini (Google One/AI Pro) **não** valem para a API.
- **Chave própria:** o consumo e a cobrança ficam no projeto do próprio jornalista no AI Studio.

Limites da plataforma: `GEMINI_DAILY_LIMIT_PER_USER` (padrão 80 pedidos/dia por jornalista) e 10 pedidos por minuto. Cada pedido fica registrado (`ai_requests`: ação, modelo, tokens, erro), sem guardar o texto.

### Configuração no Google Cloud (administração)

1. No projeto do Google Cloud do login (o mesmo de `GOOGLE_CLIENT_ID`), ative a **Generative Language API**.
2. Em **Google Auth Platform → Clientes**, no cliente Web já usado pelo login, acrescente o URI de redirecionamento:
   `https://api.daquebrada.app.br/api/v1/ai/google/callback`
3. Em **Acesso a dados (escopos)**, adicione os escopos de `GEMINI_OAUTH_SCOPES` (padrão: `generative-language.retriever` e `cloud-platform`, os usados no guia oficial de OAuth da Gemini API).
4. **Público:** escopos como `cloud-platform` são sensíveis. Para uso fora de uma organização Google Workspace, o app precisa passar pela verificação do Google; até lá, cadastre os jornalistas como **usuários de teste**. Se a redação usar Google Workspace, o tipo **Interno** dispensa a verificação.
5. Ative o faturamento do projeto (a busca do Google na Gemini API é cobrada conforme a tabela de preços).
6. Variáveis (`backend/.env`): `GEMINI_MODEL` (padrão `gemini-3.7-flash`), `GEMINI_OAUTH_SCOPES`, `GEMINI_QUOTA_PROJECT` (opcional), `GEMINI_DAILY_LIMIT_PER_USER`, `GEMINI_MODES` (`google_oauth,api_key`; tire um deles para desativar).

Se o Google responder "escopo insuficiente" ao gerar, confira o passo 3; se responder 403 "API não ativada", o passo 1.

### Privacidade

- Do "Envie sua pauta", só o título, o relato e o local vão para o Gemini — **nunca** nome ou e-mail do leitor.
- O texto enviado é processado pelo Google conforme os termos da Gemini API. Não cole dados pessoais sensíveis nos pedidos.
- As sugestões de pesquisa do Google aparecem junto da pesquisa, como exigem os termos da busca do Google na Gemini API, isoladas e sem scripts.

<!-- fonte: docs/REUNIOES.md -->
## Reuniões da redação (Google Meet)

Painel → **Reuniões (Google Meet)**. Para repórteres e editores do Notícias da Quebrada.

### Como funciona

- **Agendar** ou **Reunião agora**: título, pauta, horário, duração e convidados (só pessoas da redação).
- O sistema cria o evento no **Google Agenda de quem organiza**, já com o **link do Google Meet**, e o Google envia o convite à agenda de cada convidado (pelo e-mail da conta). Editar ou cancelar avisa todo mundo pelo Google Agenda.
- **Entrar**: o Meet abre numa **janela ao lado do painel** (o Google não permite o Meet dentro de outro site). A pauta, a **ata** e as **tarefas** continuam abertas no painel durante a reunião.
- **Aviso no painel**: 15 minutos antes e durante a reunião, aparece uma faixa no topo de qualquer página do painel com o botão "Entrar".
- **Ata**: salva sozinha a cada pausa na digitação. Se outra pessoa salvou antes, o painel avisa para juntar as versões (nada é sobrescrito sem querer).
- **Resumir com Gemini**: usa o assistente da pessoa (ver `docs/ASSISTENTE_GEMINI.md`) para gerar resumo, decisões e tarefas sugeridas a partir da ata. As tarefas só entram na lista se alguém clicar em "Adicionar".
- **Respostas**: cada convidado marca Vai / Talvez / Não vai. O painel mostra quem entrou pelo botão "Entrar" (✓).

Para **criar** reuniões é preciso conectar o Google Agenda (botão na página de Reuniões), com a **mesma conta Google do login no painel**. Para **participar**, não precisa conectar nada.

### Configuração no Google Cloud (administração)

No mesmo projeto e cliente OAuth do login:

1. Ative a **Google Calendar API**.
2. Em **Acesso a dados (escopos)**, adicione `https://www.googleapis.com/auth/calendar.events` (escopo sensível: mesma regra de verificação/usuários de teste do assistente Gemini).
3. O URI de retorno é o mesmo do assistente: `https://api.daquebrada.app.br/api/v1/ai/google/callback`.
4. As contas dos jornalistas precisam ter o Google Meet ativado (contas Google pessoais têm; em Google Workspace, depende do administrador).

Variáveis: `GOOGLE_MEET_SCOPES` (padrão `calendar.events`) e `GOOGLE_MEET_TIMEZONE` (padrão `America/Sao_Paulo`).

### Limites e privacidade

- O e-mail da conta de cada convidado aparece no convite do Google Agenda para os demais participantes.
- O conteúdo da reunião (áudio e vídeo) fica com o Google Meet; o painel guarda pauta, ata, tarefas, respostas e quem clicou em "Entrar".
- Gravação e transcrição do Meet não estão integradas (dependem do plano Google Workspace e de escopos extras).

<!-- fonte: docs/WHATSAPP_CRM.md -->
## WhatsApp CRM da Quebrada (ADR-086)

Atendimento por WhatsApp para todo o ecossistema. Um número de WhatsApp Business é atendido por **até 4 atendentes**. Um robô responde primeiro, usando dados reais do Ônibus da Quebrada, do Marceneiros e do Jornal (Notícias da Quebrada) e as dúvidas frequentes cadastradas.

- **Serviço:** Python, na pasta `whatsapp-crm/`.
- **Painel:** em `onibus.daquebrada.app.br/atendimento` (pasta `frontend/`, módulo `atendimento`).
- **Login:** o mesmo login Google do ecossistema. Não existe cadastro nem senha próprios.

### ⚠️ Conexão não oficial — leia antes de ligar

A conexão é feita pelo **WhatsApp Web, lendo um QR code** (biblioteca `neonize`/whatsmeow). Essa forma **não é a API oficial**: os termos do WhatsApp não permitem automação desse tipo, e **o número pode ser bloqueado** a qualquer momento, sem aviso.

Foi uma escolha do responsável pelo projeto, feita depois de ver essa alternativa. A API oficial da Meta (Cloud API) continua preparada no backend, desde o ADR-069.

O que o sistema faz para reduzir o risco:

- **Só responde a quem escreveu primeiro.** Não existe tela nem rota para mandar mensagem a um número que nunca falou com a gente, nem para fazer disparo em massa.
- **Limita o ritmo de envio.** O padrão é 20 mensagens por minuto, com intervalo mínimo de 1,5 s por conversa e "digitando…" antes de cada mensagem.
- **Respeita quem pediu para sair.** O cliente que envia **SAIR** deixa de receber respostas automáticas.
- **Deixa grupos, status e canais de fora** do CRM.
- **Recomendação:** use um número dedicado ao atendimento, nunca um número pessoal.

**Situação:** a conexão real com o WhatsApp **não foi testada** neste ambiente, porque o acesso à rede do WhatsApp é bloqueado aqui. O teste confirma que o conector monta o cliente e registra os eventos com o `neonize` instalado. Todo o resto (robô, fila, distribuição, painel, API, tempo real) foi testado com o **simulador**.

### Como funciona

1. **Chegada da mensagem.** O cliente escreve e a mensagem entra no CRM. Telefone e texto são gravados **criptografados** (Fernet). A busca por telefone usa um HMAC.
2. **Robô** (`wacrm/bot`). O robô identifica o assunto:
   - **Regras:** funcionam sem IA. São palavras-chave, menu numerado e códigos `PED-XXXXXXXX`.
   - **IA (Gemini, opcional):** só entra quando as regras não entendem, e **apenas classifica** a mensagem. Tudo o que ela devolve é conferido: a intenção precisa estar na lista, a dúvida frequente precisa existir e o código precisa ter o formato certo.
   - **O texto da resposta nunca vem da IA.** Ele é montado com os dados:
     - **Ônibus:** linhas e próximos horários pela API pública (`/lines`), com o link da linha.
     - **Marceneiros:** situação do pedido pelo endpoint interno `POST /api/v1/internal/whatsapp/order-status`. A situação **só é informada se o telefone do WhatsApp for o do cliente do pedido**. A comparação usa o DDD e os 8 últimos dígitos, porque o WhatsApp às vezes omite o 9. Para orçamento, a conversa passa para um atendente, junto com o link do site.
     - **Jornal:** últimas matérias, ou matérias sobre um assunto, pela API pública `/news/articles`.
     - **Dúvidas frequentes:** resposta cadastrada pelo administrador.
   - **Quando não há dado,** o robô diz que não encontrou e oferece um atendente. Se não entender duas vezes (o número é configurável), chama uma pessoa.
3. **Fila e distribuição.**
   - O cliente vai para a fila quando pede ("0", "atendente") ou quando o robô não consegue resolver.
   - A fila é distribuída automaticamente entre os atendentes **online**: primeiro quem tem menos conversas, respeitando o limite de conversas simultâneas de cada um.
   - Fora do horário configurado, o cliente recebe o aviso com o horário de atendimento.
4. **Atendimento.**
   - Ao responder, a conversa passa para quem respondeu e o robô para de responder nela.
   - Uma conversa assumida por um atendente não pode ser tomada por outro; só pode ser transferida.
   - Mensagens podem ser assinadas com o nome do atendente (`*Ana:*`).
   - Mensagens que falham ficam marcadas e podem ser reenviadas.
   - Uma resposta dada direto pelo celular aparece no histórico como "Pelo celular" e também tira o robô da conversa.
5. **CRM.** Cada contato tem:
   - nome, empresa, cidade, e-mail, origem, responsável, etiquetas e assunto;
   - negócios, tarefas e notas internas;
   - linha do tempo com conversas, negócios, tarefas e notas;
   - opção de bloqueio.

   Respostas rápidas são usadas digitando `/atalho`.
6. **Indicadores:**
   - conversas por período;
   - porcentagem resolvida só pelo robô;
   - mediana do tempo até a primeira resposta humana;
   - conversas por assunto;
   - mensagens por atendente;
   - o que o robô entendeu.
7. **Auditoria.** Atribuições, transferências, encerramentos, mudanças de configuração, atendentes, perguntas frequentes e ações de conexão ficam registrados.

### Vendas (ADR-096)

- **Hoje:** primeira tela. Mostra quem espera resposta e há quanto tempo, as tarefas atrasadas e do dia, os negócios sem próximo passo e os que passaram da data prevista. Para o administrador, também o que falta configurar.
- **Negócios:** cada oportunidade tem cliente, valor, responsável, previsão e etapa. No computador, arraste o cartão; no celular, use o seletor. Perder pede o motivo. O valor é opcional e nunca é estimado.
- **Negócio automático:** quando o cliente pede ao robô para anunciar ou um orçamento de móveis, o negócio entra na primeira etapa. Quem assume a conversa vira responsável. Pode ser desligado em Ajustes › Vendas.
- **Tarefas:** lembrete para a equipe, com aviso no aparelho enquanto o painel estiver aberto. **O cliente não recebe nada.**
- **Contatos:** busca, filtros, cadastro à mão e planilha (só administrador). Cadastrar não abre conversa: só dá para responder depois que a pessoa escrever.
- **Números › Vendas:** vendido, em aberto, taxa de fechamento, valor médio, tempo até fechar, motivos de perda e resultado por pessoa.
- **Ajustes › Vendas:** etapas do funil e motivos de perda.
- **Apagar dados (LGPD):** na ficha, só administrador. Apaga cadastro, conversas, negócios, tarefas e notas; fica só o registro na auditoria, sem dados da pessoa.

**Atualização:** ao reiniciar o serviço, as tabelas e colunas novas são criadas sozinhas, e cada contato que já tinha sido movido no funil antigo vira um negócio, uma única vez.

### Arquivos na conversa (ADR-097)

- **Receber:** foto, áudio, vídeo, documento e figurinha são baixados do WhatsApp e aparecem na conversa. A mensagem entra na hora; o arquivo chega logo depois.
- **Enviar:** foto (JPG, PNG, WebP), vídeo MP4, áudio, gravação de voz pelo microfone, PDF, Word, Excel, PowerPoint, ODT, ODS, TXT e CSV, com legenda. Sempre há uma prévia antes de enviar, e o envio conta no mesmo limite por minuto.
- **Privacidade:** a foto enviada vira um JPEG novo, sem os dados do aparelho nem a posição do GPS. Os arquivos ficam criptografados com a `WACRM_DATA_KEY` em `WACRM_MEDIA_PATH` (vazio = `/var/lib/wacrm/media`), fora da pasta pública, e só saem para quem tem acesso ao atendimento. Apagar os dados do cliente apaga também os arquivos.
- **Segurança:** só foto, áudio e vídeo de tipos conhecidos abrem na tela; qualquer outro arquivo é apenas baixado.
- **Servidor:** precisa do `ffmpeg` (áudio e vídeo) e do bloco do Nginx que aceita até 17 MB só nessa rota. A pasta cresce com o uso: acompanhe o disco e **inclua-a no backup**.

### Ficha, metas e satisfação (ADR-098)

- **Pedidos e anúncios nos sites:** a ficha mostra os pedidos do Marceneiros, as campanhas de publicidade e os anúncios do Carangos, Imóveis e Gambiras das contas com o telefone do cliente. Só aparece para quem já escreveu, e o CRM não guarda cópia. O telefone do cadastro é informado pela própria pessoa: confirme quem é antes de passar informação. Telefone novo ou trocado pode levar 10 minutos para aparecer. Usa o mesmo token interno da situação de pedido.
- **Metas do mês:** em Números › Vendas, o administrador define a meta da equipe e de cada atendente. Vale todo mês até mudar. Conta só negócio ganho com valor informado.
- **Pesquisa de satisfação:** ligada em Ajustes › Robô e distribuição (vem **desligada**). Ao encerrar, o cliente recebe uma pergunta de 1 a 5, junto da mensagem de encerramento. Só vai para quem foi atendido por uma pessoa, no máximo uma vez a cada 7 dias, e o atendente pode escolher "Só encerrar". A nota fica na conversa encerrada; qualquer outra mensagem abre conversa nova. Nota 1 ou 2 vira tarefa para quem atendeu. O resultado fica em Números › Atendimento.

### Lista de novidades (ADR-099)

- **Entrar:** em Contatos › Lista de novidades, copie o link ou baixe o QR code e poste no grupo, nos sites ou na loja. Quem toca manda "Quero receber novidades" e entra na lista, com data e origem. Só funciona com o número conectado.
- **Sair:** a pessoa responde SAIR ou "Não quero receber novidades". A equipe também pode tirar pela ficha, mas não pode incluir ninguém.
- **Sem extração de grupos:** o CRM ignora grupos e não lê os participantes.
- **Sem envio:** o CRM **não** manda mensagem para a lista (regra 22). O link de um canal do WhatsApp pode ir junto na confirmação.

### Acesso

| Quem | O que faz |
|---|---|
| Superadmin (papel `super_admin`, configurável em `WACRM_ADMIN_ROLES`) | Vê tudo. Pode se cadastrar como atendente em "Quero atender". Conecta e desconecta o número (QR code). Cadastra até 4 atendentes. Configura o robô, os horários e a distribuição. Edita as dúvidas frequentes e as respostas rápidas. Consulta a auditoria. Só responde clientes se também estiver cadastrado como atendente. |
| Atendente (cadastrado pelo e-mail da conta Google) | Atende as conversas, assume, transfere as próprias, devolve à fila, encerra, atualiza o funil e escreve notas. O vínculo com a conta é feito no primeiro acesso, pelo e-mail. |
| Qualquer outra conta | Não tem acesso. Vê a mensagem "Seu acesso ao atendimento não foi liberado". |

O token do ecossistema é conferido a cada pedido no Laravel (`GET /api/v1/me`), com cache de 60 s. O tempo real usa WebSocket com um **ticket de uso único** que vale 30 s, para o token não aparecer na URL.

### Instalação na VPS

```bash
# 1) Usuário e pastas (a sessão do WhatsApp é segredo)
sudo adduser --system --group --home /var/lib/wacrm wacrm
sudo install -d -o wacrm -g wacrm -m 700 /var/lib/wacrm

# 2) Ambiente Python
cd /var/www/onibus-da-quebrada/whatsapp-crm
python3 -m venv .venv && .venv/bin/pip install -r requirements.txt
sudo apt install ffmpeg          # obrigatório para enviar áudio e vídeo

# 3) Configuração
cp .env.example .env && chmod 600 .env && sudo chown wacrm .env
.venv/bin/python -m wacrm.keygen     # cole em WACRM_DATA_KEY e guarde no cofre (perder a chave = perder o histórico)
openssl rand -hex 32                 # o mesmo valor vai em ECOSYSTEM_INTERNAL_TOKEN (aqui) e WHATSAPP_CRM_INTERNAL_TOKEN (backend/.env)
# banco: crie um usuário wacrm no PostgreSQL com acesso ao banco do ecossistema (as tabelas wa_* são criadas na 1ª subida)

# 4) Backend
cd ../backend && php artisan config:cache

# 5) Processo e Nginx (já estão em infrastructure/)
sudo supervisorctl reread && sudo supervisorctl update && sudo supervisorctl status onibus-whatsapp-crm
sudo nginx -t && sudo systemctl reload nginx

# 6) Painel: no build do frontend, VITE_WHATSAPP_CRM_URL=https://api.daquebrada.app.br/whatsapp-crm/api
```

**Primeiro uso:**

1. Deixe `WACRM_CONNECTOR=simulator` e teste tudo em **Ajustes › Simulador**.
2. Mude para `WACRM_CONNECTOR=whatsapp_web` e reinicie o processo.
3. Em **Ajustes › Conexão**, leia o QR code com o celular do atendimento (WhatsApp Business › Aparelhos conectados).

**Rodar um processo só:** `--workers 1`. A sessão do WhatsApp vive dentro do processo; com dois processos, a conexão cai.

**Backup:** inclua as tabelas `wa_*` no backup do banco e a pasta `/var/lib/wacrm/media`. A sessão em `/var/lib/wacrm/` é opcional: sem ela, basta ler um novo QR code.

### Testes

```bash
cd whatsapp-crm && .venv/bin/pip install -r requirements-dev.txt && .venv/bin/python -m pytest -q   # 45 testes
cd ../backend && php artisan test --filter=WhatsappCrmInternal                                     # endpoint interno
```

Para rodar no PostgreSQL, crie um banco **só de teste** (ele é apagado a cada caso) e informe `WACRM_TEST_DATABASE_URL`.

Os testes Python cobrem:

- regras do robô, validação da saída da IA e limite de envio;
- acesso: só atendentes e superadmin, e no máximo 4 atendentes;
- respostas do robô com dados de ônibus, pedido e notícias;
- proteção do pedido de outra pessoa;
- fila, distribuição, tentativa de "roubar" conversa, transferência, falha e reenvio;
- arquivos recebidos e enviados, com criptografia, tipos recusados e reenvio;
- negócios, tarefas, contatos, relatório, planilha e exclusão de dados;
- pedidos e anúncios na ficha, metas do mês e pesquisa de satisfação;
- entrada e saída da lista de novidades;
- encerramento e reabertura;
- SAIR;
- criptografia no banco;
- mensagem repetida;
- busca por telefone;
- validação das configurações;
- auditoria;
- WebSocket com ticket.

### Limites conhecidos

- **Arquivos:** até 16 MB. Mensagem de visualização única não é guardada; localização e contato aparecem só como aviso. Arquivo que falhar ao baixar continua no celular do atendimento.
- **Esquema do banco:** as tabelas são criadas pelo próprio serviço (`create_all`). Coluna nova opcional entra em `ADDED_COLUMNS` (`wacrm/db.py`); outras mudanças de esquema precisam de migração manual, documentada aqui.
- **Processo único:** um processo atende um número; mais de um número exige mais de uma instância.
- **IA:** usa a `GEMINI_API_KEY` do servidor. O uso entra na conta Google dessa chave.

# Parte 10 — Auditoria geral e pendências

<!-- fonte: docs/AUDITORIA.md -->
## Relatório de auditoria — Fase 1

Data: 09/12/2026 · Ambiente: Ubuntu 24.04, PHP 8.3.6, Node 22.23, Redis 7.0 (MySQL ausente) · **Sem `vendor/` e sem `node_modules/`** (decisão do responsável).

### 27/12/2026 — Delivery Food da Quebrada (ADR-107)

- Rotas: 167 rotas `api.v1[.admin].delivery.*`, todas com controller. `audit-imports` e `audit-tenant` (que passou a conferir também as lojas, 474 métodos) sem achado do módulo. O `audit-db` confundia models de mesmo nome em domínios diferentes; corrigido, sem erro do módulo.
- Testes: 24 de API (também no PostgreSQL 16) e 36 contas feitas à mão; 28 do painel.
- Navegador (computador e celular): sacola, endereço com mapa, pedido, aceite, preparo, escolha do entregador, retirada, código e conclusão; todas as abas da loja e da equipe, sem rolagem lateral nem erro no console.
- Corrigido na conferência: painel da loja quebrava com pedido em andamento; produto com preço só nas opções aparecia por R$ 0,00; vitrine e avisos do Mercado Pago caíam no limite geral da API (120 por minuto por IP).
- Segurança: loja só enxerga o que é dela; tokens, documentos, contato e endereço criptografados e fora da API; valor sempre recalculado no servidor; pagamento só pela API do Mercado Pago após aviso assinado.
- Não testado: Mercado Pago real, login Google no domínio novo, aviso no aparelho, e-mail, GPS e celular físicos e servidor de produção.

### 26/12/2026 — Página de apresentação do ecossistema (ADR-106)

- 3 rotas novas (1 pública e 2 do painel), com controller e 3 testes no SQLite; 28 testes do painel; `audit-imports` sem achado.
- Navegador, com miniatura e player simulados: página com e sem vídeos em 1366, 390 e 320 px, abas pelo teclado, player só depois do toque, título e endereço da página, e o painel colando, recusando e salvando links.
- Segurança: só superadministrador; só vídeo do YouTube, guardado como código; troca registrada na auditoria.
- Nginx: bloco do site central rodado localmente; `/conheca` responde com título próprio e CSP com `frame-src` do YouTube. Achado antigo, não alterado: em `/index.html` o `add_header` do cache apaga a CSP e os outros cabeçalhos herdados nas demais páginas do site central.
- Não testado: player real do YouTube, prévia real no WhatsApp e servidor de produção.

### 26/12/2026 — Envio de vídeo da TV (ADR-105)

- 7 rotas novas (6 do painel e o aviso público assinado), todas com controller e teste; 24 testes de API da TV no SQLite e no PostgreSQL 16.
- Navegador, com o serviço simulado: envio com queda de conexão que continua sozinho, botão Salvar travado durante o envio, situação até "pronto", duração preenchida, lista, chaves e telas em 1366 e 390 px.
- Segurança: chave só no servidor; endereço do serviço só entra se o vídeo foi enviado por aqui; aviso sem assinatura correta é recusado; colaborador só vê o próprio e só envia se a regra permitir; segredo mascarado no painel.
- Não testado: conta real do Bunny Stream.

### 26/12/2026 — App da TV para Roku (ADR-104)

- Backend: nenhuma rota nova; `?aparelho=roku` filtra o conteúdo nas rotas públicas da TV. 21 testes de API da TV no SQLite e no PostgreSQL 16; backend inteiro com 581 testes; `audit-imports` e `audit-tenant` sem achado; `audit-db` sem achado do módulo.
- App: compilador sem erros; pacote de 0,3 MB (limite de 4 MB). Simulador de Roku no navegador: todas as telas, MP4, HLS ao vivo, continuar, próximo episódio, 18 anos, lista, pesquisa, links diretos válidos e inválidos na abertura, sem internet e saída pelo botão Voltar.
- Corrigido na conferência: foco invisível na grade e na programação; dois avisos de carregando juntos; ponto do vídeo perdido ao abrir outro link; canais que não voltavam ao menu depois de abrir sem internet; início remontado sem necessidade ao voltar.
- Não testado: aparelho Roku físico, voz, link direto com o app aberto, memória baixa, análise e certificação da Roku.

### 26/12/2026 — TV da Quebrada (ADR-103)

- Rotas: 76 rotas `api.v1[.admin].tv.*`, todas com controller. `audit-imports`, `audit-db` e `audit-tenant` sem achado do módulo.
- Testes: 34 do módulo (20 de API, também no PostgreSQL 16, e 14 dos motores); backend inteiro com 580 testes; 28 do painel; os 18 sites compilam, incluindo o central.
- Navegador (computador, celular, 320 px, 1920 e 4K): início com e sem conteúdo, canal, programa, episódios, programação, pesquisa, Minha TV, MP4, HLS com troca de qualidade, transmissão HLS, controle por setas, tela cheia, volta para o mesmo cartão, 18 anos, pedido de remoção; no painel: criar, enviar capa, publicar, pôr na grade, repetir o dia, criar canal e mudar a ordem do início.
- Corrigido na conferência: o limite geral da API (120 por minuto por IP) valia também para a TV e derrubaria quem assiste pela rede de celular; rolagem lateral no celular; foco perdido ao carregar o vídeo e em tela cheia; fileira que voltava ao começo; ícones pequenos em 4K; aba do painel fora da vista; mensagem de limite em inglês.
- Segurança: só endereço de vídeo conferido no servidor, sem HTML; sonda de sinal só em domínio liberado; texto e contato de denúncia criptografados; colaborador só vê e muda o próprio conteúdo.
- Nginx: `nginx -t` e uso local do bloco (redirecionamento, noindex, sitemap, prévia para robôs) e CSP conferida no navegador com MP4, HLS e YouTube simulado, sem bloqueio.
- Não testado: YouTube real (rede bloqueada no ambiente), `YOUTUBE_API_KEY`, fontes de terceiros, televisor, controle remoto e iPhone físicos e servidor de produção.

### 26/12/2026 — Mecânicos da Quebrada (ADR-102)

- Rotas: 109 rotas `api.v1[.admin].mecanicos.*`, todas com controller. `audit-imports`, `audit-db` e `audit-tenant` (que passou a conferir também as oficinas, 423 métodos) sem achado do módulo.
- Testes: 21 do módulo no SQLite, e os 20 primeiros também no PostgreSQL 16; backend inteiro com 546 testes verdes; os 17 sites e o site central compilam.
- Concorrência no PostgreSQL: 12 processos pedindo o mesmo horário ao mesmo tempo geraram 1 agendamento e 11 recusas.
- Navegador (computador e celular): agendar, confirmar, remarcar, iniciar, concluir, avaliar, responder, marcar pela oficina, bloquear dia, vídeo, dados, números, aprovar e tirar foto do ar.
- Corrigido na conferência: limites por minuto dividiam o mesmo contador entre rotas; confirmação automática confirmava com o Google Agenda fora do ar (agora fica pendente); dias sobrepostos e barra quebrada no celular; aviso de agenda externa sem haver conexão.
- Nginx: `nginx -t` e uso local do bloco (redirecionamento, noindex, sitemap, prévia para robôs, CSP).
- Não testado: Google (login, mapa, Places, Agenda e Perfil da Empresa) com credenciais reais, tiles do mapa e player do YouTube (rede bloqueada no ambiente), envio real de e-mail, aparelho físico e servidor de produção.

### 25/12/2026 — Botecos, expansão regional (ADR-101)

- Suíte completa do backend verde (508 testes), 28 testes do painel, tipos dos 16 frontends, `audit-imports` e `audit-tenant` sem achado; `audit-db` só com os avisos antigos da Marcenaria.
- Acesso: coordenador testado contra cadastro, visita, evento e planilha de outra cidade, contra notas, regras, resultado, prêmios, e-mail de jurado e pautas dos leitores (com contato), e contra o próprio estabelecimento.
- Banco: 000084 aplicada, desfeita e reaplicada no PostgreSQL 16; fluxo do lojista, do jurado e do visitante percorrido no navegador.
- Corrigido: os limites de acesso do mapa e do contador de visitas dividiam o mesmo contador, e poucas páginas por minuto na mesma rede bloqueavam o mapa. Agora cada um tem o seu.
- Nginx: bloco do Botecos exercitado localmente com robô e com pessoa nas páginas das cidades; endereço inexistente devolve 404 ao robô.
- Não testado: login real do Google, tiles do mapa e aparelho físico.

### 25/12/2026 — Botecos da Quebrada (ADR-100)

- Nomes e rotas: 85 rotas `api.v1[.admin].botecos.*`, todas com controller e chamadas por teste de comportamento. `audit-imports`, `audit-db` e `audit-tenant` sem achado novo do Botecos (três relações `visits()` são falso positivo por nome curto repetido, registradas no script).
- Acesso: dono só vê o próprio cadastro (404 para o resto), jurado só as próprias visitas, moderador não vê notas nem dinheiro.
- Privacidade: a API pública não devolve WhatsApp, responsável, e-mail, notas individuais nem comentários (testado).
- Banco: rodado em SQLite (testes) e PostgreSQL 16 (migração, carga de exemplo e uso pelo navegador).
- Nginx: configuração validada com `nginx -t` e o bloco do Botecos exercitado localmente (prévia para robôs, sitemap, noindex, CSP).
- Não testado: login real do Google, tiles do mapa (rede bloqueada no ambiente) e aparelho físico.

### O que foi verificado

| Verificação | Ferramenta | Resultado |
|---|---|---|
| Sintaxe de todos os arquivos PHP (174) | `php -l` | ✓ sem erros |
| Namespaces × caminhos PSR-4 | `scripts/audit-imports.mjs` | ✓ |
| `use App\…` / `use Database\…` apontam para arquivos existentes | `scripts/audit-imports.mjs` | ✓ |
| Toda rota de `routes/api.php` tem controller e método implementados | `scripts/audit-imports.mjs` | ✓ (99 rotas) |
| Imports internos TS/TSX resolvem e os nomes são exportados | `scripts/audit-imports.mjs` | ✓ (246 imports em 82 arquivos) |
| Cálculos geodésicos (distância, rumo, destino, área DF, distância à rota, projeção no itinerário para ETA) | script PHP sem dependências | ✓ |
| Regra de frescor do mapa (ao vivo/atrasada/desatualizada/offline) | `node --test` com remoção de tipos | ✓ |
| JSON (manifest, composer, package, tsconfig), `sw.js`, scripts shell | `json.tool`, `node --check`, `bash -n` | ✓ |
| TypeScript/TSX (sintaxe e tipos do próprio código) | `tsc` 7 já instalado no ambiente, sem `node_modules` | ✓ sem erros de sintaxe; 2 problemas reais corrigidos; demais erros só por ausência de dependências |
| OpenAPI | parse YAML | ✓ 46 caminhos |

### O que NÃO pôde ser verificado (exige dependências)
- `php artisan test` — 11 suítes escritas (GTFS, feriados, favoritos, alerta de chegada, convite, LGPD, rádio; alertas de terminal da empresa e do passageiro; central de operação: frota, mensagens, rodoviárias, tempo de percurso, ocorrências entre empresas; app do passageiro: catálogo/a bordo/horários/previsão; Geo, PositionValidator, acesso público, troca de código Google, fluxo de rastreamento, isolamento entre empresas, tela do motorista: frota/pontos/ocorrências).
- `npm run typecheck`, `npm test` (Vitest) e `npm run build`.
- Migrations em PostgreSQL real (padrão do projeto, ADR-061).
- Resolução de classes do framework (Illuminate, Sanctum, Socialite) — só checadas por leitura.

### Segurança — revisão manual
- Rotas privadas sob `auth:sanctum`; autorização por policies (`CompanyPolicy`, `VehiclePolicy`, `TransitLinePolicy`) e FormRequests.
- Isolamento entre empresas: listagens filtradas por `approvedCompanyIds()`; acesso direto a outra empresa → 403 (testado).
- Login Google não concede vínculo profissional; operação exige `company_members.status = approved` (testado).
- Token Sanctum nunca trafega na URL (troca de código de uso único, TTL 60 s, hash SHA-256 no cache).
- Sessões operacionais duplicadas bloqueadas por transação + índices únicos (`active_vehicle_key`, `active_user_key`).
- Rate limiting: API 120/min, ingestão GPS 30 lotes/min, autenticação 10/min; Nginx com `limit_req`.
- CORS restrito a `FRONTEND_URL`; HSTS e cabeçalhos de segurança no Nginx de produção.
- Telefone criptografado (`encrypted` cast); `google_id`/telefone ocultos na serialização.
- Payload público de posição sem dados pessoais (testado: nome do motorista não aparece).
- Service Worker nunca faz cache de `/live/`, `/operational/` nem de requisições autenticadas.
- Auditoria (`audit_logs`) em: cadastro, vínculos, veículos, linhas, horários, sessões, dispositivos, LGPD.

- Ocorrências: registro e confirmação bloqueados acima de 5 km/h (aparelho + servidor, testado); autor nunca exposto publicamente (testado); limite de 10 ações/min.
- "Estou no ponto": sem cadastro, identificador do aparelho guardado como HMAC, um aviso por aparelho, contagens < 3 em faixa (testado), limite 6/min por IP.
- Visão do motorista mostra só ônibus da própria empresa e é restrita ao dono da sessão (testado).

- Catálogo público de ônibus não expõe placa (testado). "Estou neste ônibus" usa a localização uma única vez para conferir proximidade e não a armazena.

- Central de operação: cada empresa só acessa a própria frota e conversas (testado com empresa rival); ocorrências de outras empresas aparecem sem nome de pessoa (testado); motorista não envia mensagem em movimento (testado); comunicado só chega a profissionais aprovados (testado).

- Alertas: regras só criadas por gestores da própria empresa (testado); alertas de passageiro isolados por aparelho, limite de 10 ativos, identificador fora da URL (testado); falha no disparo de alertas não interrompe o rastreamento (try/catch no dispatcher).

### Fases 3 a 6 (09/12/2026)
- Rede dos profissionais: só vínculos aprovados participam (testado); salas privadas por canal `chat.room.{id}` com checagem de membro; motorista só envia parado (testado); anexos com tipo detectado pelo conteúdo, limites por tipo, disco privado e URL assinada temporária (testado); bloqueio impede conversa direta (testado); suspensão bloqueia envio.
- Fotos de ocorrência: até 5, só parado, nunca expostas na API pública.
- Publicidade: fluxo completo cadastro → aprovação → campanha → cobrança → análise → veiculação → relatório (testado); segmentação por cidade (testado); AdSense só como complemento (testado); permissões comerciais (testado); webhook sem token correto retorna 401 (testado); contagens agregadas sem identificar usuário; links de anúncio com `rel="sponsored noopener"`; anúncios ausentes da tela operacional (nenhum `AdSlot` em `OperatorLayout`).
- Pagamentos: modo de testes bloqueado em produção (provider binding + `simulatePayment` com `abort_if`); webhook idempotente; valor sempre do plano.
- Marketplace: chave criptografada e oculta na resposta (`$hidden`, `has_api_key`); saneamento de URLs (somente https).
- Rastreadores: token com hash SHA-256 e `hash_equals`; rotação invalida o anterior (testado); empresa não cadastra rastreador em veículo de outra (testado); sem operação ativa nada é publicado (testado); limite por aparelho.
- Verificação: `php -l` 217 arquivos sem erro; `audit-imports` OK (217 PHP, 93 TS, 277 imports); `tsc` sem erros atribuíveis ao código.

### Rádio da Quebrada (10/12/2026)
- AzuraCast: chave criptografada e oculta (`$hidden`, `has_api_key`, testado); senhas de locutores nunca devolvidas ao navegador (testado); só *Administrador da rádio* ou *Superadministrador* administram (testado); upload com tipo de áudio validado e nome de arquivo saneado (sem `..`).
- Reinício automático só depois do limite e com espera mínima (testado com HTTP simulado).
- Salas: leitura pública sem identidade real (testado: nome e e-mail ausentes); escrita exige apelido, regras e idade (testado); links, telefone e convite para app bloqueados (testado); modo lento (testado); 3 denúncias ocultam e "menor em risco" oculta na hora (testado); usuário comum não modera (testado); silenciado não escreve (testado).
- Pedidos de música exigem login e limite por pessoa (testado o login).
- Verificação: `php -l` 235 arquivos sem erro; `audit-imports` cobre os dois frontends (119 TS, 344 imports, OK); `tsc` sem erros atribuíveis ao código.

### Notícias da Quebrada (10/12/2026)
- Público só vê matérias publicadas com data alcançada (testado: rascunho e agendada dão 404; agendada aparece após o horário).
- Repórter não publica, não destaca e não altera matéria publicada (testado); editor corrige com errata datada e o endereço não muda (testado); publicada não pode ser excluída (testado).
- HTML removido do corpo ao salvar (testado) e o site não usa `innerHTML`; links e imagens só `https`.
- Assinatura pública sem e-mail do autor (testado); pauta de leitor visível só à redação e e-mail só com autorização (testado).
- Vídeos: HTML de `<iframe>` colado nunca é salvo nem publicado; só ID/URL extraídos e player montado a partir de `youtube-nocookie.com` e do plugin oficial do Facebook (testado com `onload` malicioso e domínio falso `youtube.com.evil.com`); o site confere de novo o domínio antes de exibir; iframe só carrega após o clique.
- Reuniões: só a redação usa e só convidados (ou editores) veem a reunião (testado); só o organizador edita/cancela no Google Agenda (testado); convites só para perfis da redação; ata com controle de versão (testado); falha na criação do Meet não deixa reunião órfã (testado); conexão do Google Agenda exige a mesma conta do login (testado).
- Gemini: conta Google autorizada precisa ser a do login (testado, inclusive e-mail com maiúsculas); `state` de uso único (testado); tokens e chave criptografados e nunca devolvidos (testado); renovação automática do token (testado); limite diário (testado); só perfis da redação (testado); dados do leitor da pauta nunca enviados; resposta passa por `strip_tags`; sugestões do Google em iframe `sandbox` sem scripts.
- Leituras contadas 1 vez por IP a cada 6 h, só total diário (testado). RSS e páginas Open Graph com escape de HTML/XML; tags de artigo, imagem padrão e prévia de editoria testadas. Os três `index.html` têm exatamente as mesmas tags (conferido por script).

### Auditoria de rotas da API (20/12/2026)

Ambiente: PHP 8.3.6 com `vendor/` instalado, `php artisan route:list`, reflexão sobre as rotas registradas e varredura dos 14 frontends.

| Verificação | Resultado |
|---|---|
| Rotas em `/api/v1` | 1.274 (mais 21 do Horizon fora do prefixo, do pacote) |
| Controller e método existem e são públicos | ✓ todas |
| Nome de rota: todas nomeadas, sem nome repetido, no padrão `api.v1.<area>.<recurso>.<ação>` | ✓ (exceções do framework: `broadcasting/auth`; `api.v1.health` e `api.v1.config` sem área, por serem globais) |
| Mesmo método + URI registrado duas vezes | ✓ nenhum |
| Rota encoberta por outra registrada antes (`/x/{id}` antes de `/x/novo`) | ✓ nenhuma |
| Parâmetro `{x}` × assinatura do método (model binding com nome diferente, `int` sem `whereNumber`) | ✓ nenhum caso que quebre (2 casos de nome diferente, mas posicionais e corretos) |
| Rotas privadas (`/admin`, `/me`, `/painel`, moderação, operação) sem `auth:sanctum` | ✓ nenhuma |
| Escrita pública sem limite de requisições | só `POST /payments/webhook` (esperado: chamado pelo provedor) |
| Chamadas dos frontends (`api()`, `apiUpload()`, `upload()`, `apiDownload()`) × rotas existentes e método HTTP | ✓ 1.228 chamadas literais em 14 apps, todas casam; 65 caminhos montados em variável conferidos à mão |
| WhatsApp CRM → API (`/me`, `/lines`, `/news/articles`, `/internal/whatsapp/order-status`) | ✓ |
| Login central: `FRONTS`, CORS, `config/onibus.php`, `?app=` de cada site e `hub-web/src/services/catalog.ts` | ✓ consistentes |
| Todas as rotas chamadas como visitante, usuário e superadmin, com corpo vazio e id inexistente | 2 erros 500 achados e corrigidos (abaixo) |

#### Erros corrigidos
1. **`GET /eventos/og-img/{id}.jpg` respondia 500 sempre.** `EvMedia::visible()` chamava estaticamente o método de instância `visible()` (o model também tem `scopeVisible`, e o nome igual faz o PHP chamar o método comum). Trocado por `EvMedia::query()->visible()`. A prévia de compartilhamento (og:image) dos eventos e coberturas nunca funcionava.
2. **`POST /messenger/blocks/{userId}` com pessoa inexistente respondia 500** (violação de chave estrangeira). Agora responde 404 "Pessoa não encontrada.".

#### Nomes padronizados
22 nomes de rota que fugiam da convenção do Laravel usada no resto da API foram renomeados (só o nome; URI e comportamento iguais, e nenhum código chamava esses nomes): `create` → `store`, `delete`/`remove` → `destroy`, `list` → `index`. Afeta `barbeiros.*` (feed, painel, fotos, serviços, produtos, bloqueios, campanhas), `marceneiro.*` (pessoas, entregas, propostas, títulos, máquinas, perfis do ERP, arquivos digitais, equipe) e `ads.list` → `ads.index`.

#### Novo teste permanente
`tests/Feature/RouteSmokeTest.php`: (a) toda rota de `/api/v1` tem nome no padrão, sem repetição, e aponta para método existente; (b) nenhuma rota responde 500 a corpo vazio ou id inexistente, para visitante, usuário e superadmin (rede externa simulada fora do ar; 503 de integração desligada é aceito). Rota nova entra automaticamente.

#### Pendências (não corrigidas aqui)
- **691 das 1.274 rotas não são chamadas por nenhum teste** de comportamento; a lista completa por área está em `docs/ROTAS_SEM_TESTE.md`. As maiores lacunas: Marceneiro (207), Admin (183), Profissionais (67, sem nenhum teste), Motorista (43, sem nenhum teste), Eventos (41, sem nenhum teste), Barbeiros (38). O `RouteSmokeTest` só garante que não há 500 na entrada inválida.
- **Idioma dos caminhos misturado:** Ônibus, Admin, Cultura, Gambiras, Carangos e Imóveis usam caminhos em inglês (`/me/listings`), enquanto Barbeiros, Marceneiro, Motorista e Eventos usam português (`/painel/servicos`, `/coberturas`). Não foi alterado porque mudar URI quebra os apps publicados; manter a escolha de cada módulo e decidir o padrão para módulos novos.
- Nomes de ação fora do CRUD (`save` para gravação única, `toggle`, `decide`, etc.) foram mantidos por descreverem a ação.

### Pontos de atenção
1. `php artisan install:broadcasting` pode tentar reescrever `bootstrap/app.php` e `routes/channels.php`: recusar a sobrescrita.
2. As versões das dependências foram fixadas em majors conhecidas e estáveis (ex.: React Router 7, Vite 7, TypeScript 5.9), não nas mais recentes do registro npm (React Router 8, Vite 8, TypeScript 7). Atualizar depois de rodar os testes.
3. Placas `DMO0A..` do seed demo são sintéticas; a coluna é única — se colidirem com veículo real, trocar o padrão do DemoSeeder.
5. A contagem de passageiros pode ser inflada por quem gera vários identificadores; o limite por IP reduz, mas não elimina. Tratar como indicativa.
4. Código da empresa usado no pedido de vínculo é o `id` numérico; avaliar código de convite próprio na Fase 2.
6. Anexos da rede não passam por antivírus; recomenda-se ClamAV antes de abrir para todos os profissionais.
7. A integração com o Asaas foi escrita a partir da documentação pública da API v3 e **não foi testada**; homologar em sandbox.
8. Filtros de texto do chat reduzem, mas não substituem, a moderação humana. O site da rádio fala com jovens: a equipe deve acompanhar as salas, principalmente à noite.

<!-- fonte: docs/PENDENCIAS.md -->
## Pendências e integrações externas

> Para a implantação, siga `docs/CHECKLIST_VPS.md` (ordem dos passos e todas as credenciais). Como o servidor está montado e o que já foi publicado: `docs/PRODUCAO_VPS.md`.

| Item | Situação | O que falta |
|---|---|---|
| Produção (VPS) | Todos os sites no ar desde 26/12/2026 (commit `cc6d1fe`), atrás do Caddy do ERP | **Ligar o backup diário** (`daquebrada-backup.timer`, `infrastructure/backup/README.md`) e testar uma restauração: hoje só há o dump feito a cada publicação; cópia para fora da VPS (`BACKUP_RCLONE_REMOTE`); limpeza dos dumps antigos em `/var/backups/onibus-da-quebrada` |
| Botecos, expansão regional (ADR-101) | Páginas das quatro cidades, concurso por município, coordenadores e indicadores prontos e testados; **no ar desde 25/12/2026** | Escolher os coordenadores (cada um entra uma vez com o Google e a equipe dá o acesso); conferir a lista de bairros de cada cidade; dizer no regulamento oficial se há prêmio por município |
| Delivery Food da Quebrada (ADR-107) | API, site, painel da loja, área do entregador e painel da equipe prontos; testes verdes no SQLite e no PostgreSQL; pedido completo percorrido no navegador | **Publicar na VPS** (`docs/CHECKLIST_VPS.md`); **Mercado Pago não testado com credenciais reais**: Jones cria a aplicação e passa as chaves, testamos com contas de teste e só então ligamos o pagamento pelo site; comissão, planos e valores dos entregadores são definidos por Jones no painel; Uber Direct só com contrato |
| Página de apresentação (ADR-106) | `/conheca` no site central e links dos vídeos em `/admin/apresentacao`, prontos e testados com vídeo simulado | Jones grava os vídeos, sobe no YouTube e cola os links; publicar API, `hub-web`, `frontend` e a linha `/conheca` no Nginx; conferir um vídeo real na página e a prévia do link no WhatsApp |
| Envio de vídeo da TV (ADR-105) | Envio direto do navegador, andamento, lista, aviso assinado e chaves no painel; testes com serviço simulado | **Desligado até haver conta**: Jones cria a conta no Bunny Stream e preenche as chaves em `/admin/tv`, Configurações; **não testado com o serviço real** (envio grande, queda de internet, aviso, tocar no site e na Roku); conferir preço no site do serviço; miniaturas de avanço para a Roku |
| TV da Quebrada na Roku (ADR-104) | App pronto e percorrido em simulador, com MP4, HLS e ao vivo de teste; API com teste no SQLite e no PostgreSQL | **Publicar a API na VPS** antes de instalar; testar em **aparelho Roku real** (`docs/TV_ROKU.md`); vídeos em MP4 ou HLS (só YouTube não aparece no app); **miniaturas de avanço** para vídeos com mais de 15 min, exigidas na certificação; link direto com o app aberto; envio à loja |
| TV da Quebrada (ADR-103) | API, site e painel prontos; testes verdes no SQLite e no PostgreSQL | **Publicar na VPS** (`docs/CHECKLIST_VPS.md`); cadastrar os primeiros programas; dar os papéis; **não testados com serviço real**: player e live do YouTube, conferência de sinal com `YOUTUBE_API_KEY` (YouTube Data API v3), fontes MP4 e HLS de terceiros, televisores e controles físicos. Envio de arquivo de vídeo pelo painel não foi incluído: precisa de armazenamento próprio para vídeo, com custo |
| Mecânicos da Quebrada (ADR-102) | API, site, painel da oficina e painel da equipe prontos; testes verdes no SQLite e no PostgreSQL; **no ar desde 26/12/2026** | Conferir se as quatro cidades aparecem (senão `MecanicosRegionSeeder`); dar o papel de administrador; oficina de teste de ponta a ponta; **não testados com credenciais reais**: Places API, mapa do Google, Google Agenda (precisa da verificação do aplicativo) e Perfil da Empresa (precisa da aprovação do Google); servidor de e-mail; provedor oficial para WhatsApp automático; provedor de tiles se não usar o mapa do Google |
| Botecos da Quebrada (ADR-100) | API, site, painel do lojista, área do jurado e painel da equipe prontos; testes verdes no SQLite e fluxo percorrido no navegador com PostgreSQL; **no ar desde 25/12/2026** | Dar o papel de administrador; provedor de tiles do mapa; login real pelo Google e uma visita de teste com celular de verdade; texto oficial do regulamento e conferência da marca do concurso (parecida com "Comida di Buteco") com advogado; cobrança dos planos (hoje à mão) |
| Integrações de marketing (ADR-089) | Tela `/admin/marketing`, tags nos 15 sites com consentimento, arquivos de verificação e teste de conexão prontos; `MarketingSettingsTest` (7) e `frontend/tests/marketing.test.ts` (5) verdes | Recarregar o nginx (blocos de verificação e CSP do site central e do Barbeiros); preencher os IDs no painel e conferir cada tag no navegador (Tag Assistant, Meta Pixel Helper, TikTok Pixel Helper); **Meta CAPI, TikTok Events API e GA4 Measurement Protocol não testados com credenciais reais** — usar "Testar conexão" e, depois, definir quais eventos do servidor enviar (cadastro, contato, pedido) com o consentimento de publicidade; verificar o domínio por DNS TXT (Search Console, Meta, Pinterest); enviar sitemaps ao Search Console quando existirem |
| Barbeiros da Quebrada (ADR-088) | Backend, site, painel e superadmin prontos; motores testados aqui (7 grupos ok) e site percorrido com API simulada | `php artisan migrate` (000070) e `php artisan test --filter=Barbeiros`; DNS e certificado de `barbeiros.daquebrada.app.br`, `BARBEIROS_FRONTEND_URL`, build do `barbeiros-web`; **Mercado Pago**: cadastrar `https://api.daquebrada.app.br/api/v1/barbeiros/mercadopago/retorno` como redirect (`BARBEARIA_MP_REDIRECT_URI`) e o webhook `…/barbeiros/mercadopago/webhook`, testar em sandbox antes de `BARBEARIA_CHECKOUT_ENABLED=true`; **Nuvemshop**: criar o app (`read_products`), preencher `NUVEMSHOP_*`, conectar e sincronizar pelo superadmin |
| Site central (ADR-087) | `hub-web/` e endpoints `auth/handoff` e `auth/logout-all` prontos | DNS de `daquebrada.app.br` e `www`, certificado com os dois, `HUB_FRONTEND_URL` no backend, build do `hub-web`, `php artisan test --filter=HubLogin`; conferir no celular o "Entrar conectado" em cada site |
| WhatsApp CRM (ADR-086) | Serviço, robô, painel e testes prontos com simulador; conector QR code monta com o neonize | Instalar conforme `docs/WHATSAPP_CRM.md` (venv, `.env`, `WACRM_DATA_KEY`, token interno nos dois lados, Supervisor, Nginx, `VITE_WHATSAPP_CRM_URL`); testar no simulador; ligar `WACRM_CONNECTOR=whatsapp_web` e ler o QR com um **número dedicado**; com ele conectado, testar receber e enviar foto, áudio, vídeo e PDF (ADR-097); recarregar o Nginx (rota de arquivos), conferir o `ffmpeg` e incluir `/var/lib/wacrm/media` no backup; decidir se liga a pesquisa de satisfação (ADR-098, vem desligada); `php artisan test --filter=WhatsappCrmInternal`. Risco de bloqueio do número por ser não oficial |
| Lacunas da auditoria (ADR-085) | Excel, uso/segurança/suporte do superadmin e suporte da marcenaria prontos no código | `php artisan migrate` (000069) e `php artisan test --filter=ErpSupport`; importar uma planilha real de produtos do Excel do escritório |
| ERP Fase 8 — homologação (ADR-084) | Demo, bateria, auditorias, manuais e comentários prontos no código; auditoria estática ok aqui | `php artisan migrate` (000068); `bash scripts/erp-bateria.sh` e corrigir o que falhar; `php artisan marceneiro:demo --member=…` e seguir o roteiro de `HOMOLOGACAO_ERP.md` por papel. Aprovações genéricas na comunicação (fora proposta, contrato, horas, reembolso e desconto, que já têm aprovação) |
| ERP Fase 7B — relatórios gerenciais (ADR-083) | Código, motores testados aqui, telas e impressão conferidas com API simulada | `php artisan test --filter=ErpReports` (roda os 29 relatórios com banco real); abrir um .xlsx exportado no Excel do escritório; conferir os números de um mês fechado com o contador |
| ERP Fase 7A — assistente e avisos (ADR-082) | Código, motor testado aqui, telas conferidas com API simulada | `php artisan migrate` (000067) e `php artisan test --filter=ErpAssistant`; agendador rodando (`schedule:work`/cron) para os avisos das 07:10; testar o modo IA com uma conta Gemini real; o `mc.notice` precisa do Reverb ativo para tempo real (sem ele, o aviso fica no sino) |
| ERP Fase 6B — pessoas e portal do cliente (ADR-081) | Código, motor testado aqui, telas conferidas com API simulada | `php artisan migrate` (000066) e `php artisan test --filter=ErpWorkforce`; criar as fichas da equipe e informar custo/hora; conferir a planilha da folha com o contador; integração com sistema de folha só com contrato/API do fornecedor escolhido. O portal usa a conta única do ecossistema (raiz Ônibus da Quebrada): quem está logado no ecossistema já entra aqui; não haverá cadastro nem link próprio da Marceneiros |
| ERP Fase 6A — entregas, montagens e assistência (ADR-080) | Código, motores testados aqui, telas conferidas com API simulada | `php artisan migrate` (000065) e `php artisan test --filter=ErpLogistics`; dar o papel Montador/Motorista a quem vai a campo e cadastrar equipes; informar a localização da marcenaria na vitrine para o roteiro; fazer uma entrega real de teste pelo celular (foto, assinatura, termo). Roteiro é em linha reta (sem API de mapas/trânsito); ligar um provedor de rotas só com contrato e chave |
| ERP Fase 5B — propostas, contratos e fiscal (ADR-079) | Código, motores testados aqui, telas conferidas com API simulada | `php artisan migrate` (000064) e `php artisan test --filter=ErpProposal`; conferir `MARCENEIRO_FRONTEND_URL` (links públicos); revisar os 7 modelos de contrato com advogado; **fiscal continua desligado**: para ligar, instalar `nfephp-org/sped-nfe` (e a biblioteca da NFS-e do município), homologar com o contador e a SEFAZ/prefeitura, implementar o gateway de emissão e só então `MARCENARIA_FISCAL_ENABLED=true`; assinatura eletrônica com provedor só após contrato e integração homologada |
| ERP Fase 5A — financeiro e custeio (ADR-078) | Código, motores testados aqui, telas conferidas com API simulada | `php artisan migrate` (000063) e `php artisan test --filter=ErpFinance`; importar um OFX real do banco da marcenaria e o relatório de dinheiro liberado do Mercado Pago (baixar no painel do MP) para conferir; revisar o plano de contas com o contador. Fase 5B: orçamento público, contratos, fiscal preparado |
| ERP Fase 4 — PCP, MRP, máquinas e qualidade (ADR-077) | Código, motores testados aqui, telas conferidas com API simulada | `php artisan migrate` (000062) e `php artisan test --filter=ErpPcp` no servidor; conferir que o PHP tem WebP no GD (fotos da produção); cadastrar máquinas e informar o tempo médio de cada etapa (vem em branco); testar a leitura do QR das etiquetas pela câmera do celular e pelo leitor. Fase 5: financeiro e fiscal |
| ERP Fase 3 — estoque e compras (ADR-076) | Código, motores testados aqui, telas conferidas com API simulada | `php artisan migrate` (000061) e `php artisan test --filter=ErpStockPurchasing` no servidor; importar um XML de NF-e real de fornecedor para conferir; imprimir etiquetas na impressora real (60×40 mm). Fase 4: PCP, MRP, máquinas e qualidade |
| ERP Fase 2B — comercial (ADR-075) | Código, regras do Mercado Pago testadas aqui, telas conferidas com API simulada | `php artisan migrate` (000060), `php artisan test --filter=ErpCommercial`; no painel do Mercado Pago ligar o tópico **Order (Mercado Pago)** no webhook; testar Pix e Point com usuário de teste e maquininha em modo PDV; só então `MARCENARIA_POS_MP_ENABLED=true`. Para cupom por e-mail: `MAIL_*` no .env |
| ERP Fase 2A — PDV e caixa (ADR-074) | Código, motores testados aqui, telas conferidas com API simulada | `php artisan migrate` (000059) e `php artisan test --filter=ErpPos` no servidor; testar impressora térmica e leitor reais no balcão. Fase 2B: Pix/Point Mercado Pago (ler a documentação oficial antes), CRM com funis, trocas e crédito interno, cupom por e-mail |
| ERP Fase 1 (ADR-073) | Código, motor `Kpi` testado aqui; telas conferidas com API simulada | `php artisan migrate` (000058) e `php artisan test --filter=ErpFoundation` no servidor. Fases 2–8 do `ERP_PDV_ARQUITETURA.md` |
| Dependências (composer/npm) | **Não instaladas** por decisão do responsável | `composer install` e `npm install`; depois rodar todos os testes. Neste ambiente o Packagist estava bloqueado pela rede |
| Versões mais novas | Fixadas em majors estáveis conhecidas | Avaliar React Router 8, Vite 8, TypeScript 7, Vitest 5, MapLibre 6 após os testes passarem |
| Exclusão de conta (LGPD) | Anonimização automática após 15 dias (`onibus:process-deletions`) | Validar prazo e hipóteses de guarda com o encarregado de dados |
| Termos de uso e Política de privacidade | Rascunhos publicados em /privacidade e /termos | Redação jurídica |
| Código de convite de empresa | ✓ Feito (8 caracteres, regenerável) | — |
| Cadastro de pontos e sequência de paradas | ✓ Tela no painel + importação GTFS | — |
| Fotos em ocorrências | ✓ Até 5 fotos, só parado, armazenamento privado | Relato por voz (opcional) |
| Passageiros relatando ocorrências | Só profissionais verificados relatam | Avaliar relato de passageiros com moderação reforçada |
| Contagem real de passageiros | Conta só quem usa "Estou no ponto" | Integração futura com bilhetagem/contadores, se autorizada |
| Feriados | ✓ Tabela + nacionais fixos no seed | Cadastrar móveis, distritais e municipais com fonte oficial |
| ETA com histórico | Modelo inicial por velocidade recente | Usar histórico por trecho, horário e dia da semana; trânsito externo; persistir `arrival_predictions` para medir erro |
| Notificação "ônibus chegando" | ✓ No app; push depende de VAPID | Chaves VAPID |
| Lotação real | Só usuários do app a bordo | Integração com bilhetagem/contadores, se autorizada |
| Abuso de contagens anônimas | Limite por IP e checagem de proximidade | Monitorar; considerar atestado de dispositivo |
| Mensagens com mídia/grupos | ✓ Rede dos profissionais (Fase 3); antivírus pronto (ADR-071) | Teste de áudio no iPhone (formato `mp4`/`aac` do MediaRecorder); instalar o clamd |
| Cadastro de terminais/rodoviárias | ✓ Tela com mapa + GTFS (location_type=1) | — |
| Cerca de terminal por polígono | Raio fixo de 150 m | Polígono por terminal para rodoviárias grandes |
| Aviso por horário programado | Avisos disparam só por chegada/saída detectada | "Avise 10 min antes da saída programada" exige escala de viagens por veículo |
| Edição de horários no painel | ✓ Feito | — |
| Google OAuth | Estrutura pronta, não testada | Criar credenciais no Google Cloud; preencher `GOOGLE_CLIENT_ID/SECRET/REDIRECT_URI` |
| Laravel Reverb | Configurado por `.env`, não testado | `php artisan install:broadcasting` gera `config/reverb.php`; definir chaves |
| PostgreSQL | Padrão do projeto (ADR-061); servidor 16 rodando no ambiente de testes | Rodar `php artisan migrate --seed` no PostgreSQL (depende do Composer); na VPS instalar PostgreSQL 17 e `php8.3-pgsql` |
| Horizon | Dependência declarada | `php artisan horizon:install` |
| Storage S3 | Variáveis no `.env.example` | Bucket e chaves |
| Tiles de mapa | Usando estilo demo do MapLibre | Escolher provedor de tiles para produção (o tile.openstreetmap.org não é para alto volume) |
| OSRM | Não iniciado (Fase 2) | Servidor OSRM próprio ou provedor |
| Dados SEMOB-DF / ANTT | **Importador GTFS pronto; nenhum feed importado** | Obter o GTFS oficial e rodar `php artisan onibus:import-gtfs` ou enviar em Painel → Importar GTFS; validar no painel |
| Linhas do Entorno (DF–GO) | 507 linhas de 7 empresas prontas para importar (`onibus:import-horarios`), do Quadro de Horários da ANTT de 14/12/2026 | Rodar no servidor. Ficaram de fora: 74 partidas sem dia marcado na planilha (58 da Amazônia Inter), 4 partidas da 7701 para Taguatinga (número da linha do Gama) e 6 linhas só com tarifa, sem horário (7005, 7705, 7706, 7805, 6303, 6307). A ANTT não diz qual tabela vale em feriado: usamos a de domingo. Quando a ANTT publicar planilha nova, gerar o arquivo de novo |
| Linhas da COOPTRO (Goiás) | 8 linhas prontas para importar (`onibus:import-horarios database/data/horarios-cooptro.json`), dos quadros da AGR-GO | Rodar no servidor. Conferir com a cooperativa: seis dos oito quadros são de maio de 2025. A AGR-GO publica em PDF, sem aviso de mudança: quando a página mudar, gerar o arquivo de novo |
| Linhas internas do DF (SEMOB, ADR-094) | Importação pronta e testada com os arquivos reais de 23/12/2026; o download direto só foi testado com simulação | Rodar `php artisan onibus:import-df` no servidor. A SEMOB recusou conexões do ambiente de desenvolvimento: se recusar as do servidor, baixar os dois CSV em um computador no Brasil e usar `--horarios` e `--linhas`. **Rodar de novo depois de 27/12/2026** (4.719 partidas vencem nesse dia e 41 linhas ficam sem horário) e a cada troca de tabela. A SEMOB não informa licença nem data de atualização. A linha 250.3 ficou de fora (sem nome e tarifa). Em 81 linhas divididas entre empresas, só a principal consegue iniciar a operação no app; as de pessoa física ficam sem empresa |
| Trajeto gerado pelo rastreio (ADR-093) | Pronto e testado com viagens simuladas | `php artisan migrate` (000078); conferir o primeiro trajeto real no painel. Se todos os ônibus saírem da mesma garagem com a operação já iniciada, o caminho da garagem pode entrar no trajeto: iniciar a operação no terminal |
| Identidade visual Marketplace | Site é SPA; só `theme-color #ffe600` visível | Acesso ao código/manual de marca para alinhar amarelo e tipografia |
| Ícones PNG | Gerados por script a partir do SVG | Revisão por designer |
| Web Push (VAPID) | Estrutura pronta (minishlink/web-push), sem chaves | Gerar chaves VAPID, HTTPS, testar em Android e iPhone (iOS só com app instalado, 16.4+) |
| OpenAPI | Arquivo manual `docs/openapi.yaml` | Avaliar gerador automático |
| Schema SQL de referência | Pendente | `php artisan schema:dump` em PostgreSQL |
| Rádio web | Player e painel prontos | URL oficial do streaming AzuraCast; CORS da API Now Playing liberado para o domínio do app |
| Versões das dependências | Fixadas em majors estáveis | Atualizar para as mais novas após testes; tsconfig já compatível com TypeScript 7 |
| Chamadas WebRTC | Prontas na conversa do Marceneiros (ADR-071), credencial TURN temporária; rede de mensagens só com a configuração ICE | coturn + teste real; interface de chamada na rede de mensagens |
| Pagamentos (Asaas) | Integração escrita conforme API v3; **não testada** | Conta Asaas, `ASAAS_API_KEY`, `ASAAS_WEBHOOK_TOKEN`, URL do webhook `/api/v1/payments/webhook`; homologar Pix, boleto e cartão em sandbox antes de produção. Em produção sem chave, a cobrança fica indisponível (não há modo fictício) |
| Emissão de nota fiscal | Não implementado | Definir com a contabilidade (o Asaas oferece emissão de NFS-e) |
| Planos e preços de publicidade | **Nenhum plano é criado automaticamente** | Equipe comercial cadastrar em Admin → Comercial |
| Google AdSense | Estrutura pronta, só com consentimento | Conta aprovada, `ADSENSE_CLIENT_ID`, slots por espaço; publicar `ads.txt` na raiz do domínio; atualizar a Política de Privacidade (cookies de terceiros) |
| Conta central nas lojas (ADR-090) | Lado do Daquebrada pronto com teste simulado, desligado | Credenciais do Google; código da Lojas e do ERP que está no ar (mais novo que o GitHub); botão e vínculo em cada um; aviso de exclusão de conta para as lojas; política de privacidade |
| Marketplace Lojas da Quebrada (API) | Contrato **proposto** em `docs/MARKETPLACE_API.md`; hoje usa destaques manuais | API do Marketplace + chave; login unificado depende de OAuth/OpenID do Marketplace |
| Rastreadores físicos | Endpoint `POST /api/v1/trackers/positions` com token por aparelho | Configurar o firmware/servidor do fabricante para enviar JSON por HTTPS; protocolos binários (GT06, Teltonika) exigem um conversor intermediário |
| App nativo (Capacitor) | Projeto base em `mobile/`, não compilado | `npm install`, `cap add android/ios`, permissões (ver `mobile/README.md`), contas Google Play e Apple Developer, declaração de localização em segundo plano |
| AzuraCast | Integração escrita a partir da especificação oficial 0.24.1; scripts de instalação prontos; **nada instalado** | DNS dos subdomínios `radio.` e `azuracast.daquebrada.app.br`; rodar `infrastructure/azuracast/install.sh`; criar estação e chave de API; cadastrar no painel e testar |
| Licença de execução musical | Não tratada pelo sistema | Licença **ECAD** para rádio web; só subir músicas licenciadas |
| Pedidos de música | Todos saem do IP do servidor | Ajustar o limite por IP do AzuraCast (ver `infrastructure/azuracast/README.md`) |
| Salas de bate-papo | Moderação humana + filtros automáticos | Definir equipe e horários de moderação, lista `RADIO_CHAT_BLOCKED_WORDS`, idade mínima (`RADIO_CHAT_MIN_AGE`, padrão 16) e procedimento de denúncia às autoridades com o jurídico |
| Política de privacidade da rádio | Resumo em `/privacidade` do site | Texto jurídico final e link para a política completa |
| Ícones da rádio | Gerados por script | Revisão por designer |
| Domínio daquebrada.app.br | **Comprado.** Subdomínios definidos: `onibus.` (app), `radio.` (rádio), `noticias.` (portal, reservado), `api.` (API compartilhada) e `azuracast.` (painel e streaming) | Criar registros DNS A/AAAA de cada subdomínio para a VPS; emitir o certificado único (comando no topo de `infrastructure/nginx/production.conf`); no Google Cloud, autorizar `https://api.daquebrada.app.br/api/v1/auth/google/callback` |
| Portal de notícias | Portal e redação escritos (`news-web/`); **nada publicado**, nenhuma matéria de exemplo | Montar a equipe (perfis Repórter e Editor), preencher o Expediente (responsável, CNPJ, contato), revisão jurídica da política editorial e da privacidade, política de imagens e direitos autorais |
| Prévia de links (Open Graph) | Mesmo bloco de tags e imagens 1200×630 nos três sites; matérias (capa em JPEG 1200×630), editorias e demais páginas do portal e da Política com tags dinâmicas; rádio com prévia por página e por sala (`nginx-radio.conf`) | Testar após o DNS (roteiro em `docs/COMPARTILHAMENTO.md`), inclusive uma matéria com capa WebP no WhatsApp; conferir que o PHP do servidor tem GD com JPEG e WebP; revisão das imagens por designer |
| Vídeos do Facebook | Plugin oficial de vídeo; só vídeos públicos tocam fora do Facebook | Testar com um vídeo real da página da redação; considerar o "embed" oficial também para Instagram, se pedirem |
| Assistente Gemini | Integração escrita a partir da documentação oficial (OAuth, busca do Google, generateContent); **não testada com o Google** | Ativar a Generative Language API, URI de retorno e escopos no cliente OAuth, usuários de teste ou verificação do app (escopo sensível), faturamento; testar com um jornalista. Definir política interna de uso de IA |
| Reuniões (Google Meet) | Integração com a Google Calendar API escrita a partir da documentação oficial; **não testada com o Google** | Ativar a Google Calendar API e o escopo `calendar.events` no cliente OAuth; testar com duas contas da redação. O Meet abre em janela ao lado: o Google não permite incorporá-lo em outro site |

> **Decisão do responsável (11/12/2026):** seguir sem rodar os testes automatizados por enquanto e fazer os ajustes finais direto na VPS de produção, por SSH. Use `scripts/deploy-producao.sh`: ele faz backup do banco antes de tudo, põe o site em manutenção durante a migração e termina com conferências rápidas. Os testes escritos (`php artisan test`) continuam no projeto para quando quiser rodar.

- [ ] **Profissionais ("Estou disponível"):** rodar a migração 000037 e manter o agendador rodando a cada minuto (`profissionais:expire-available`). Testar em celulares reais: navegadores podem pausar o GPS com a tela bloqueada ou o site em segundo plano. Nesse caso o profissional fica indisponível em até 10 min, como esperado. Rastreio com o app fechado só com app nativo (fora do escopo). O jurídico deve revisar o texto do aviso de localização (LGPD).
- [ ] **Profissionais (GPS):** rodar a migração 000036. Para sugerir o município pelo GPS e calcular distância sem GPS, é preciso ter importado os centros do IBGE (`php artisan geo:ibge --centroids`). O GPS do navegador só funciona com https. Não testado em aparelhos reais.
- [ ] **Profissionais da Quebrada:** rodar a migração 000035 e `db:seed --class=ProsSeeder`; publicar `profissionais.daquebrada.app.br` (Nginx e certificado); preencher `PROFISSIONAIS_FRONTEND_URL` e o `.env.production` do `profissionais-web`. Nada foi testado (sem testes automatizados por decisão do responsável).
- [ ] Profissionais: o jurídico deve revisar regras, privacidade, o aviso de "não intermediamos pagamento" e o tratamento da foto de documento (LGPD: base legal, prazo e descarte). Definir quem confere documentos e registros e como (consulta pública de cada conselho, que a equipe precisa localizar nos sites oficiais).
- [ ] Profissionais: cobrança está desligada. Antes de ligar, cadastrar planos/pacotes/preços no painel, o contato para pagamento e decidir a política de devolução. Pagamento online (gateway) não existe; exige integração e credenciais reais.
- [ ] Profissionais: revisar a árvore de áreas e serviços e os conselhos exigidos com alguém da área jurídica (a semente é ponto de partida, editável no painel).

- [ ] Rádio: rodar `php artisan db:seed --class=AdvertisingSeeder` para criar os espaços `radio_site_banner` e `radio_site_stores`, incluí-los nos planos e testar o novo layout em celular e desktop (não executado nesta etapa).
- [ ] Portal de notícias: rodar o `AdvertisingSeeder` (espaços `news_banner` e `news_feed`), incluí-los nos planos e testar o novo layout da capa, das listas e da matéria em celular e desktop (não executado nesta etapa).
- [ ] Ecossistema: o Lojas da Quebrada (lojasdaquebrada.com.br, marketplace oficial e projeto piloto) aparece em destaque nos menus do Ônibus (menu lateral novo + painel administrativo), da Rádio e do Portal. Lista única em `ecosystem.ts` (arquivo idêntico nos três frontends). A área operacional do motorista ficou sem esses links de propósito, para não distrair quem está dirigindo. Conferir em celular e desktop (não executado).
- [ ] Audiência da rádio: rodar a migração 000023, garantir o agendador (`schedule:run`) ativo, cadastrar o centro (lat/lng) das regiões administrativas e municípios do Entorno a partir de fonte oficial para o mapa por região, revisar o texto de privacidade com o jurídico e rodar `RadioAudienceTest` (não executado).
- [ ] Saúde do Sistema: gerar `HEALTH_AGENT_TOKEN`, instalar o agente na VPS (`infrastructure/health-agent/install.sh`), dar leitura de `/var/log/onibus/` ao www-data, definir `APP_VERSION` no deploy, conferir a lista de serviços esperados e rodar `SystemHealthTest`. Alertas externos (e-mail/Telegram) para eventos críticos ainda não foram ligados (não executado).
- [ ] Messenger: rodar a migração 000025, configurar o Reverb nos três sites (`VITE_REVERB_*`; no portal, `npm install` para laravel-echo/pusher-js), rodar `MessengerTest`, revisar regras e texto de privacidade com o jurídico e definir a equipe de moderação. Ainda não feitos: grupos, anexos, push de mensagem nova com o app fechado (não executado).
- [ ] Imóveis da Quebrada: DNS e certificado de `imoveis.daquebrada.app.br`, `REALESTATE_FRONTEND_URL` no backend, migração 000026, conferir GD com WebP + exif no PHP da VPS, worker da fila `media`, `npm install && npm run build` em `imoveis-web/`, provedor de tiles para o mapa (`VITE_MAP_STYLE_URL`), revisão jurídica da privacidade e das regras de anúncio, definir preços de destaque no painel comercial e rodar `RealEstateTest` (não executado).
- [ ] Gambiras da Quebrada: DNS/certificado de `gambiras.daquebrada.app.br` (confirmar se o domínio é `.app.br` ou `.com.br`), `GAMBIRAS_FRONTEND_URL`, migração 000027 + `php artisan db:seed --class=GambirasSeeder`, `npm install && npm run build` em `gambiras-web/`, terminais validados para o ponto de encontro, revisão jurídica das regras/privacidade, equipe de moderação, ajuste das listas de palavras com uso real e rodar `GambirasTest` (não executado). Veículos agora apontam para o Carangos.
- [ ] Carangos da Quebrada: confirmar o domínio (`carangos.daquebrada.app.br` ou `.com.br`), DNS/certificado, `CARANGOS_FRONTEND_URL`, migração 000028 + `php artisan db:seed --class=CarangosSeeder`, `npm install && npm run build` em `carangos-web/`, revisar a lista de marcas, rodar a migração 000079 e conferir no servidor se `/tabela-fipe` consulta a FIPE (testada com a API real em 24/12/2026; token gratuito em fipe.api.br só se passar de 500 consultas por dia), equipe para conferir CNPJ de revendas, revisão jurídica (regras, privacidade, responsabilidade sobre o histórico declarado), definir no banco os valores de destaque/planos para revendas, terminais validados para o primeiro encontro e rodar `CarangosTest` (não executado).
- [ ] Agenda dos Antigos: migração 000029, rodar `CarangosEventsTest` (não executado), definir quem modera eventos (conferir no perfil oficial do organizador), testar o aviso em tempo real com o Reverb ligado (sem Reverb o aviso não chega; a página mostra as novidades quando aberta), revisão jurídica do texto sobre responsabilidade do organizador.
- [ ] Cultura da Quebrada: confirmar o domínio, DNS/certificado, `CULTURA_FRONTEND_URL`, migração 000030, rodar o seeder de papéis (novo papel `culture_advisor`), `npm install && npm run build` em `cultura-web/`, rodar `CulturaTest` (não executado), cadastrar os planos de assessoria e preços no painel (nenhum preço vem no código), definir equipe de assessoria e de moderação, revisão jurídica (termos da rede, privacidade, contrato da assessoria, sem promessa de aprovação), conferir o guia de leis com a equipe a cada ciclo de editais, testar os players com o CSP de produção e o aviso em tempo real com o Reverb ligado.
- [ ] **Currículo e compartilhamento:** rodar a migração 000034. Conferir que o disco de fotos (`onibus.realestate.photo_disk`) devolve URL **https** pública, senão Facebook/WhatsApp não mostram a imagem. Testar um perfil real no Depurador de Compartilhamento do Facebook e no WhatsApp (nada disso foi testado contra as redes reais). Se quiser `fb:app_id`, criar o app no Meta for Developers e preencher `CULTURA_FACEBOOK_APP_ID`. O PHP do servidor precisa de GD com FreeType, JPEG e WebP.
- [ ] Definir quem da equipe confere diplomas e certificados e como (ver foto, ligar para a instituição, validar código). O jurídico deve revisar o aviso sobre dados pessoais nas fotos de documentos.
- [ ] **Notícias da cultura (RSS):** rodar a migração 000033, ligar o agendador e cadastrar as fontes pelo painel, testando cada uma. A coleta **não foi testada contra nenhum site real** (só feeds simulados). Conferir com a sugestão do gov.br e com os feeds das secretarias de cultura (DF, GO e municípios do Entorno), que a equipe precisa localizar nos sites oficiais. Se algum órgão público usar domínio fora da lista, incluir em `CULTURA_NEWS_ALLOWED_SUFFIXES` depois de conferir.
- [ ] Notícias: o jurídico deve confirmar o uso de título e resumo com atribuição (no gov.br a licença é Creative Commons Atribuição-SemDerivações 3.0; outros órgãos podem ter outra).
- [ ] Rodar as migrações 000031 (corrige o campo `uf` que os portais já usavam) e 000032.
- [ ] **Importar o IBGE:** `php artisan geo:ibge --centroids` (o servidor precisa de saída para `servicodados.ibge.gov.br`). O importador **não foi testado contra a API real**, só com respostas simuladas no formato da documentação. Conferir o resultado: 27 UFs, contagem de municípios por UF e centros (o nome do campo do código na malha é lido como `codarea` ou qualquer valor de 7 dígitos; confirmar com uma UF pequena, ex.: `--uf=DF --uf=AC`).
- [ ] Decidir quais municípios novos ativar para Ônibus/portais (entram inativos; `--activate` liga todos os novos).
- [ ] Mapa dos agentes: revisar com o jurídico o texto de consentimento de localização e incluir o mapa interno na política de privacidade da Cultura. Em produção, definir `VITE_MAP_STYLE_URL` (o estilo padrão usa tiles do OpenStreetMap só para desenvolvimento).

### Motorista da Quebrada

| Item | Situação | O que falta |
|---|---|---|
| Motorista: Google Maps | Busca de endereço, rota e mapa prontos; sem chave usa estimativa e MapLibre | Projeto no Google Cloud com Places API (New), Geocoding API, Routes API e Maps JavaScript API; `GOOGLE_MAPS_SERVER_KEY` (restrita por IP da VPS) no backend e `VITE_GOOGLE_MAPS_BROWSER_KEY` (restrita a motorista.daquebrada.app.br) no `motorista-web/.env`; cota e faturamento |
| Motorista: Mercado Pago | Só OAuth por motorista (conectar/desconectar); checkout desligado | Aplicação "Marketplace" no Mercado Pago, `MERCADOPAGO_CLIENT_ID`, `MERCADOPAGO_CLIENT_SECRET`, `MERCADOPAGO_REDIRECT_URI=https://api.daquebrada.app.br/api/v1/motorista/mercadopago/callback`; testar com contas reais antes de ligar qualquer cobrança |
| Motorista: regras locais | Cadastro e aprovação pela equipe | Conferir a legislação municipal de transporte por aplicativo e mototáxi de cada cidade atendida (alvará, cadastro na prefeitura, seguro APP) e o texto dos termos |
| App Android (motorista-app) | Código pronto, não compilado | `npm install`, chave do Maps SDK for Android (pacote `br.app.daquebrada.motorista` + SHA-1), conta no expo.dev para EAS Build ou Android SDK na máquina; gerar o APK e testar em aparelho; depois, conta de desenvolvedor Google Play para publicar |

### Marceneiros da Quebrada (ADR-063)

Cobertura completa do PROMPT MASTER, item a item: `docs/AUDITORIA_MARCENEIROS.md`.

| Item | Situação | O que falta |
|---|---|---|
| Fase 1 (backend) | Código escrito; `php -l` e auditoria estática do banco sem achados | Rodar `composer install`, `php artisan migrate --seed` (migrações 000048–000050 + `MarcenariaSeeder`) e testar as rotas no PostgreSQL. Nada do backend foi executado aqui (repo.packagist.org bloqueado) |
| Fase 1 (`marceneiro-web/`) | `tsc` sem erros e `vite build` ok | DNS `marceneiro.daquebrada.app.br`, certificado (`-d marceneiro.daquebrada.app.br` no certbot), `MARCENEIRO_FRONTEND_URL` no `backend/.env`, `VITE_API_URL`/Reverb no `marceneiro-web/.env`, redirect do Google OAuth já é o da API (`?app=marceneiro`) |
| Regras comerciais | Tela pronta no painel do superadmin; nenhum valor gravado | Definir comissão, destaque, preço do plano Profissional (criado inativo) e crédito de IA em Admin → Marceneiros → Regras/Planos |
| Fase 2 — motor paramétrico | Pronto: 4 modelos; self-test com 15 projetos de referência + 8 casos de interpretação/trava passando aqui | Mais modelos (painel de TV, rack, escrivaninha, closet em L, canto de cozinha), portas de correr e gavetas no guarda-roupa; **conferir as regras práticas** (dobradiças por altura, minifix por profundidade, folgas de corrediça, vão de prateleira) com os catálogos dos fabricantes que a marcenaria usa e gravar em Regras construtivas |
| Fase 2 — IA | Regras funcionam sem IA; Gemini opcional com a conta/chave da própria pessoa | Decidir se a plataforma terá chave própria (custo por crédito em `ai_credit_price_cents`); leitura de foto/croqui/planta e voz ainda não implementadas |
| Fase 2 — editor | Formulário de módulos + 3D (girar/zoom, esconder frentes) + vista frontal com cotas | Arrastar módulos no 3D, módulos em L/em cima de outros, cotas por peça, exportar DXF/PDF |
| Fase 2 — camada Laravel | Código escrito; não executado | `migrate --seed` (biblioteca de modelos e ferragens genéricas), testar as rotas `projetos/*` e rodar `php artisan test --filter=Marcenaria` |
| Fase 3 — plano de corte, BOM, etiquetas, manual | Pronto: otimizador com 7 casos de referência/invariantes; manual e BOM com 5 casos; impressão em PDF pelo navegador | Exportar para seccionadora/CNC (CSV/DXF por fabricante de máquina), PDF gerado no servidor (precisa de biblioteca via Composer), ilustrações por etapa no manual, furação por modelo de ferragem do fabricante, cadastrar chapas e preços reais no catálogo |
| Fase 4 — orçamento e pedidos | Pronto (contas testadas aqui) | Rodar no banco e testar o fluxo completo com dois usuários (marcenaria e cliente) |
| Fase 4 — Mercado Pago | Código pronto, **não testado**, desligado (`MARCENARIA_CHECKOUT_ENABLED=false`) | Na aplicação do Mercado Pago: cadastrar o redirect `https://api.daquebrada.app.br/api/v1/marceneiro/mercadopago/retorno` (`MARCENARIA_MP_REDIRECT_URI`), configurar o webhook `https://api.daquebrada.app.br/api/v1/marceneiro/mercadopago/webhook` (tópico Pagamentos) e copiar a assinatura secreta para `MERCADOPAGO_WEBHOOK_SECRET`; conta de integrador com KYC exigido pelo split; testar no sandbox com usuários de teste (vendedor e comprador): ligar conta, pagar com Pix/cartão de teste, conferir que o pedido só vira pago pelo webhook, **confirmar se `marketplace_fee` é valor em reais** (a documentação é ambígua; o código envia valor), estorno; só então ligar em produção |
| Fase 4 — projetos digitais e assinaturas | Só tabelas | Venda de projetos digitais (download privado) e cobrança dos planos (assinaturas do Mercado Pago) |
| Fase 5 — fornecedores, produção, estoque, financeiro | Só tabelas | Telas e regras |
| Fase 6 — homologação | — | Testes de ponta a ponta, carga e LGPD (termos e política revisados pelo jurídico) |


| Testes de integração | Escritos, não rodados (sem PHP com dependências aqui) | No servidor: `cd backend && php artisan test --filter=Marcenaria` (motores + `MarcenariaFlowTest`) e corrigir o que falhar |
| Backup automático | Script e timer prontos, não instalados | Seguir `infrastructure/backup/README.md` (criar `/etc/daquebrada/backup.env`, copiar unidades systemd, `systemctl enable --now daquebrada-backup.timer`) e testar uma restauração |
| Fornecedores, projetos digitais, planos | Prontos (ADR-068), não executados aqui | Rodar `php artisan migrate` (000053) e os testes; conferir `APP_URL` com https (o link assinado de download depende dele) e o agendador (`marceneiro:expire-plans`) |
| WhatsApp | Conector Cloud API (Meta) pronto e desligado (ADR-071), não testado | Credenciais e modelos aprovados; teste real (CHECKLIST_VPS bloco 10) |
| Publicidade no Marceneiros | Espaços criados (migração 000054) | Incluir `marceneiro_banner`/`marceneiro_fornecedores` nos planos de anúncio (Admin → Comercial) e ligar `supplier_ads_enabled` quando quiser |
| Cobrança de segundo nível | Pronta e liberada (ADR-070) | Quando decidir: Admin → Marceneiros → Cobranças — quem paga, preço, franquia e ligar. Recarga da carteira é lançada à mão depois de receber |
| Antivírus, S3, TURN/chamadas, AdSense no Marceneiros | Código pronto, desligado (ADR-071) | Instalar/credenciar conforme CHECKLIST_VPS bloco 10; conferir em Admin → Marceneiros → Prontidão |
| Cobrança online de planos e créditos de IA | Recarga de carteira e planos pelo site prontos (Mercado Pago da plataforma, ADR-071), desligados; créditos de IA dependem de conta de IA da plataforma | Decidir o provedor; consultar a documentação oficial de assinaturas antes de implementar |

### Câmera do locutor (servidor de vídeo próprio, ADR-092)

- [ ] Instalar o MediaMTX na VPS (`deploy/video/INSTALAR.md`), com OK do Jones; preencher `RADIO_VIDEO_*` no `.env`.
- [ ] Testar com o OBS de verdade: chave certa publica, chave errada é recusada, vídeo aparece no site da rádio (Android, iPhone e computador).


# Apêndice A — Rotas da API (de docs/openapi.yaml)

Base: `https://api.daquebrada.app.br/api/v1`. 1648 operações documentadas em 41 grupos. “Login” = exige token (Sanctum). A fonte é `docs/openapi.yaml`; rotas internas que não estão lá aparecem em `backend/routes/api.php`.

## Admin

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/admin/apresentacao` | Superadmin: espaços de vídeo da apresentação | sim |
| PUT | `/admin/apresentacao` | Superadmin: grava ou tira (url nula) o vídeo de um espaço (slot, url, caption) | sim |
| GET | `/admin/brand` | Superadmin: logo do site central | sim |
| POST | `/admin/brand` | Superadmin: troca a logo (multipart logo PNG/JPG/WebP até 5 MB) e/ou show_name | sim |
| DELETE | `/admin/brand/logo` | Superadmin: volta à logo padrão | sim |
| GET | `/admin/cursos` | Admin: cursos (POST cria; GET/PUT/DELETE /{id}; POST /{id}/status; POST /{id}/aulas; POST /{id}/aulas/ordem; PUT/DELETE /aulas/{id}; POST /video-preview) | sim |
| POST | `/admin/cursos/content-preview` | Admin: vídeos reconhecidos dentro do texto da aula (prévia do editor) | sim |
| GET | `/admin/eventos` | Admin: filas do Eventos; POST /{parceiro/cobertura/evento}/{id}/decidir, /remocoes/{id}, /comentarios/{id}, /fotos/{id}/ocultar | sim |
| GET | `/admin/profissionais/credentials` | Admin: certificados para conferir (POST /{id}/verify {verified}, auditado) | sim |
| GET | `/admin/profissionais/online` | Admin: mapa ao vivo dos profissionais disponíveis (~110 m) + números do dia (auditado) | sim |

## Administração

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/admin/calendars` | Calendários de serviço | sim |
| PATCH | `/admin/carangos/advertisers/{userId}` | Carangos: confere CNPJ / suspende anunciante | sim |
| GET | `/admin/carangos/dealers` | Carangos: revendas aguardando conferência de CNPJ | sim |
| GET | `/admin/carangos/event-reports` | Agenda dos Antigos: denúncias | sim |
| POST | `/admin/carangos/event-reports/{report}/resolve` | Agenda dos Antigos: resolve denúncia | sim |
| GET | `/admin/carangos/events` | Agenda dos Antigos: eventos por situação | sim |
| POST | `/admin/carangos/events/{event}/decide` | Agenda dos Antigos: publicar, recusar, destaque | sim |
| POST | `/admin/carangos/listings/{listing}/decide` | Carangos: liberar, recusar, destaque | sim |
| GET | `/admin/carangos/queue` | Carangos: anúncios por situação (padrão: em análise) | sim |
| GET | `/admin/carangos/reports` | Carangos: denúncias | sim |
| POST | `/admin/carangos/reports/{report}/resolve` | Carangos: resolve denúncia | sim |
| GET | `/admin/chat-reports` | Denúncias de mensagens | sim |
| PATCH | `/admin/chat-reports/{report}` | Remove mensagem/arquiva denúncia/suspende | sim |
| GET | `/admin/companies` | Empresas (gestores veem só as suas) | sim |
| POST | `/admin/companies` | Cadastra empresa | sim |
| GET | `/admin/companies/{company}` | Detalhe | sim |
| PUT | `/admin/companies/{company}` | Atualiza | sim |
| GET | `/admin/companies/{company}/fleet/live` | Dashboard operacional da frota | sim |
| GET | `/admin/companies/{company}/members` | Vínculos da empresa | sim |
| PATCH | `/admin/companies/{company}/members/{member}` | Aprova | sim |
| GET | `/admin/cultura/advisories` | Cultura: fila da assessoria | sim |
| PATCH | `/admin/cultura/advisories/{advisory}` | Cultura: etapa, status, orçamento, assumir | sim |
| POST | `/admin/cultura/credentials/{id}/verify` | Cultura: marcar/tirar selo "conferido" | sim |
| GET | `/admin/cultura/map` | Cultura: mapa dos agentes (pontos autorizados, bolhas por município e indicadores) | sim |
| GET | `/admin/cultura/map.csv` | Cultura: planilha dos agentes (sem contato nem coordenada) | sim |
| POST | `/admin/cultura/members/{userId}/ban` | Cultura: suspender/reativar conta na rede | sim |
| GET | `/admin/cultura/news/items` | Cultura: notícias recebidas | sim |
| POST | `/admin/cultura/news/items/{item}/hide` | Cultura: ocultar ou mostrar notícia | sim |
| GET | `/admin/cultura/news/sources` | Cultura: fontes RSS (com situação da coleta e sugestões) | sim |
| POST | `/admin/cultura/news/sources` | Cultura: cadastrar fonte RSS de site oficial (faz a primeira leitura) | sim |
| DELETE | `/admin/cultura/news/sources/{source}` | Cultura: apagar fonte e as notícias dela | sim |
| PUT | `/admin/cultura/news/sources/{source}` | Cultura: editar fonte RSS | sim |
| POST | `/admin/cultura/news/sources/{source}/fetch` | Cultura: ler a fonte agora | sim |
| POST | `/admin/cultura/news/test` | Cultura: testar um feed sem gravar | sim |
| GET | `/admin/cultura/plans` | Cultura: planos de assessoria | sim |
| POST | `/admin/cultura/plans` | Cultura: criar plano (comercial) | sim |
| PUT | `/admin/cultura/plans/{plan}` | Cultura: editar plano (comercial) | sim |
| GET | `/admin/cultura/profiles` | Cultura: perfis (moderação) | sim |
| GET | `/admin/cultura/profiles/{profileId}/credentials` | Cultura: formação e prêmios de um perfil (para conferir) | sim |
| POST | `/admin/cultura/profiles/{profileId}/verify` | Cultura: verificar perfil | sim |
| GET | `/admin/cultura/reports` | Cultura: denúncias com cópia do conteúdo | sim |
| POST | `/admin/cultura/reports/{report}/resolve` | Cultura: ocultar/suspender ou improcedente | sim |
| POST | `/admin/cultura/restore/{type}/{id}` | Cultura: reativar conteúdo | sim |
| GET | `/admin/dashboard` | Indicadores (null = disponível em fase futura) | sim |
| POST | `/admin/gambiras/listings/{listing}/decide` | Gambiras: liberar, tirar do ar, destaque | sim |
| GET | `/admin/gambiras/queue` | Gambiras: anúncios em análise | sim |
| GET | `/admin/gambiras/reports` | Gambiras: denúncias | sim |
| POST | `/admin/gambiras/reports/{report}/resolve` | Gambiras: resolve denúncia | sim |
| POST | `/admin/gambiras/users/{userId}/ban` | Gambiras: suspende/reativa conta | sim |
| GET | `/admin/holidays` | Feriados do ano | sim |
| POST | `/admin/holidays` | Cadastra feriado (fonte obrigatória) | sim |
| DELETE | `/admin/holidays/{holiday}` | Remove feriado | sim |
| PATCH | `/admin/imoveis/advertisers/{userId}` | Imóveis: confere CRECI / suspende anunciante | sim |
| GET | `/admin/imoveis/listings` | Imóveis: anúncios por situação (moderação) | sim |
| POST | `/admin/imoveis/listings/{property}/decide` | Imóveis: aprovar, recusar/tirar do ar, destaque | sim |
| GET | `/admin/imoveis/reports` | Imóveis: denúncias abertas | sim |
| POST | `/admin/imoveis/reports/{report}/resolve` | Imóveis: resolve denúncia | sim |
| GET | `/admin/imports` | Histórico de importações | sim |
| POST | `/admin/imports/gtfs` | Envia GTFS (.zip) para importação em fila | sim |
| GET | `/admin/lines` | Linhas (incl. pendentes de validação) | sim |
| POST | `/admin/lines` | Cadastra linha com fonte obrigatória | sim |
| GET | `/admin/lines/{line}` | Sentidos, trajeto e paradas (também com a linha fora do ar) | sim |
| PUT | `/admin/lines/{line}` | Atualiza/valida linha | sim |
| POST | `/admin/lines/{line}/variants` | Cria sentido/itinerário | sim |
| GET | `/admin/marketing` | Integrações de marketing: provedores, campos (tokens mascarados), sites e verificação (superadmin) | sim |
| PUT | `/admin/marketing` | Salva valores, apaga (clear), escolhe sites e pausa (superadmin) | sim |
| POST | `/admin/marketing/test/{provider}` | Evento de teste pela API do servidor (google, meta, tiktok) | sim |
| GET | `/admin/messenger/reports` | Messenger: denúncias (moderador/superadmin) | sim |
| POST | `/admin/messenger/reports/{report}/resolve` | Messenger: decide denúncia (arquivar, advertir, suspender) | sim |
| POST | `/admin/messenger/users/{userId}/unban` | Messenger: reativa acesso | sim |
| GET | `/admin/occurrences` | Fila de moderação (inclui quem relatou) | sim |
| PATCH | `/admin/occurrences/{occurrence}` | Oficializa, descarta ou resolve | sim |
| GET | `/admin/pending` | Painel único: contagem das filas de todos os setores que a pessoa pode tratar | sim |
| GET | `/admin/profissionais/categories` | Profissionais: áreas e serviços (POST cria) | sim |
| GET | `/admin/profissionais/overview` | Profissionais: números | sim |
| GET | `/admin/profissionais/plans` | Profissionais: planos e pacotes (POST cria plano) | sim |
| GET | `/admin/profissionais/profiles` | Profissionais: perfis | sim |
| POST | `/admin/profissionais/profiles/{id}/credits` | Profissionais: lançar créditos | sim |
| POST | `/admin/profissionais/profiles/{id}/plan` | Profissionais: ativar plano (pagamento recebido fora) | sim |
| POST | `/admin/profissionais/profiles/{id}/status` | Profissionais: suspender/reativar | sim |
| GET | `/admin/profissionais/reports` | Profissionais: denúncias | sim |
| POST | `/admin/profissionais/reports/{id}/resolve` | Profissionais: resolver denúncia | sim |
| GET | `/admin/profissionais/settings` | Profissionais: configuração de cobrança (PUT altera) | sim |
| GET | `/admin/profissionais/sponsorships` | Profissionais: destaques pagos (POST cria) | sim |
| GET | `/admin/profissionais/verification-files/{id}` | Profissionais: arquivo privado de conferência (auditado) | sim |
| GET | `/admin/profissionais/verifications` | Profissionais: conferências pendentes (POST decide) | sim |
| PUT | `/admin/radio` | Configura a estação (URL do streaming) | sim |
| GET | `/admin/radio/audience` | Audiência da rádio: origem, aparelho, chegada, linha do tempo, regiões (k-anonimato) e programas | sim |
| GET | `/admin/radio/audience/live` | Ouvintes agora por origem | sim |
| POST | `/admin/radio/programs` | Adiciona programa à grade | sim |
| DELETE | `/admin/radio/programs/{program}` | Remove programa | sim |
| POST | `/admin/stops` | Cadastra ponto (fonte obrigatória) | sim |
| PUT | `/admin/stops/{stop}` | Atualiza/valida ponto | sim |
| GET | `/admin/system-health` | Saúde do Sistema: estado geral, verificações, servidor, containers e aplicação (superadmin) | sim |
| GET | `/admin/system-health/events` | Saúde do Sistema: mudanças de estado | sim |
| GET | `/admin/system-health/failed-jobs` | Saúde do Sistema: tarefas com falha | sim |
| DELETE | `/admin/system-health/failed-jobs/{uuid}` | Apaga registro de tarefa com falha (auditado) | sim |
| POST | `/admin/system-health/failed-jobs/{uuid}/retry` | Reenvia tarefa com falha (auditado) | sim |
| GET | `/admin/system-health/history` | Saúde do Sistema: série histórica | sim |
| GET | `/admin/system-health/logs` | Saúde do Sistema: entradas de log mascaradas (auditado) | sim |
| GET | `/admin/system-health/logs/files` | Saúde do Sistema: arquivos de log disponíveis | sim |
| GET | `/admin/terminals` | Terminais/rodoviárias | sim |
| POST | `/admin/terminals` | Cadastra terminal (fonte obrigatória) | sim |
| PUT | `/admin/terminals/{terminal}` | Atualiza/valida terminal | sim |
| PUT | `/admin/variants/{variant}` | Atualiza sentido | sim |
| POST | `/admin/variants/{variant}/route` | Gera o trajeto pelas viagens reais | sim |
| GET | `/admin/variants/{variant}/schedules` | Horários do sentido | sim |
| PUT | `/admin/variants/{variant}/schedules` | Substitui a grade de um calendário (fonte obrigatória) | sim |
| PUT | `/admin/variants/{variant}/stops` | Define a sequência de pontos do sentido | sim |
| GET | `/admin/vehicles` | Veículos (escopo por empresa) | sim |
| POST | `/admin/vehicles` | Cadastra veículo | sim |
| PUT | `/admin/vehicles/{vehicle}` | Atualiza/aprova veículo | sim |

## Alertas

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/favorites` | Favoritos do aparelho | não |
| POST | `/favorites` | Adiciona linha/ponto aos favoritos | não |
| DELETE | `/favorites/{favorite}` | Remove favorito | não |
| GET | `/notifications` | Avisos recebidos por este aparelho | não |
| POST | `/notifications/read` | Marca avisos como lidos | não |
| GET | `/passenger-alerts` | Alertas deste aparelho (cabeçalho X-Device-Id) | não |
| POST | `/passenger-alerts` | Cria alerta: avisar quando ônibus (linha/destino) sair ou chegar ao terminal | não |
| DELETE | `/passenger-alerts/{alert}` | Apaga alerta (só o próprio aparelho) | não |
| POST | `/push-subscriptions` | Registra assinatura Web Push do aparelho | não |

## Anunciante

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/advertiser/campaigns` | Minhas campanhas | sim |
| POST | `/advertiser/campaigns` | Cria campanha (rascunho) | sim |
| POST | `/advertiser/campaigns/{campaign}/checkout` | Gera cobrança Pix/boleto/cartão | sim |
| POST | `/advertiser/campaigns/{campaign}/creatives` | Adiciona peça (multipart, imagem até 2 MB) | sim |
| PATCH | `/advertiser/campaigns/{campaign}/pause` | Pausa/retoma | sim |
| POST | `/advertiser/campaigns/{campaign}/renew` | Renova (cópia em rascunho) | sim |
| GET | `/advertiser/campaigns/{campaign}/report` | Exibições, cliques e CTR por dia | sim |
| DELETE | `/advertiser/creatives/{creative}` | Remove peça | sim |
| GET | `/advertiser/invoices` | Faturas | sim |
| GET | `/advertiser/plans` | Planos ativos (preços definidos no painel) | sim |
| GET | `/advertiser/profile` | Cadastro do anunciante | sim |
| PUT | `/advertiser/profile` | Cria/atualiza cadastro (CPF/CNPJ) | sim |

## Autenticação

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| POST | `/auth/exchange` | Troca o código por token Sanctum (cada token = um dispositivo) | não |
| GET | `/auth/google/callback` | Retorno do Google; redireciona ao PWA com código de uso único (60 s) | não |
| GET | `/auth/google/redirect` | Redireciona ao Google | não |

## Auth

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/auth/connect/{client}` | Conta central (ADR-090): nome do sistema e se a pessoa já autorizou | sim |
| POST | `/auth/connect/{client}/authorize` | Conta central: autoriza e devolve o endereço de volta com código de uso único (state, code_challenge S256, consent) | sim |
| POST | `/auth/connect/{client}/token` | Conta central, só servidor para servidor: troca o código pela identidade (client_secret, code, code_verifier) | não |
| POST | `/auth/handoff` | Login central (ADR-087): código de uso único para abrir outro site já conectado; app da lista fechada; to=painel (só onibus) abre o painel de controle | sim |
| POST | `/auth/logout-all` | Login central (ADR-087): encerra todos os tokens da conta (todos os sites e aparelhos) | sim |
| GET | `/me/connections` | Sistemas externos autorizados | sim |
| DELETE | `/me/connections/{client}` | Desconecta o sistema externo | sim |

## Barbeiros

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/admin/barbearia` | Indicadores (superadmin) | sim |
| GET | `/admin/barbearia/barbearias` | Barbearias | sim |
| POST | `/admin/barbearia/barbearias/{id}/suspender` | Suspende ou reativa (auditado) | sim |
| GET | `/admin/barbearia/denuncias` | Conteúdo com denúncia aberta | sim |
| POST | `/admin/barbearia/denuncias/{type}/{id}` | Mantém ou remove (auditado) | sim |
| POST | `/admin/barbearia/loja/ligar` | URL de instalação do app Nuvemshop | sim |
| GET | `/admin/barbearia/loja/produtos` | Produtos sincronizados | sim |
| POST | `/admin/barbearia/loja/produtos/{id}/destaque` | Liga/desliga destaque | sim |
| POST | `/admin/barbearia/loja/sincronizar` | Sincroniza produtos agora | sim |
| GET | `/barbeiros/avisos` | Avisos e barbearias seguidas | sim |
| POST | `/barbeiros/avisos/lidos` | Marca avisos como lidos | sim |
| GET | `/barbeiros/barbearias` | Busca de barbearias (q, lat/lng, aberta agora, fila aberta, serviço, cidade) | não |
| GET | `/barbeiros/barbearias/{slug}` | Vitrine da barbearia | não |
| POST | `/barbeiros/barbearias/{slug}/agendar` | Marca horário (trava o barbeiro; sinal se a barbearia exigir) | sim |
| GET | `/barbeiros/barbearias/{slug}/avaliacoes` | Avaliações publicadas | não |
| POST | `/barbeiros/barbearias/{slug}/fila` | Entra na fila e recebe o token | sim |
| GET | `/barbeiros/barbearias/{slug}/horarios` | Horários livres (date, services[], member_id) | não |
| DELETE | `/barbeiros/barbearias/{slug}/seguir` | Deixa de seguir | sim |
| POST | `/barbeiros/barbearias/{slug}/seguir` | Segue (offers = aceite de ofertas) | sim |
| DELETE | `/barbeiros/comentarios/{id}` | Apaga o próprio comentário | sim |
| POST | `/barbeiros/denunciar` | Denuncia post, comentário ou avaliação | sim |
| GET | `/barbeiros/feed` | Feed de cortes (tag, shop, cursor) | não |
| POST | `/barbeiros/feed` | Posta corte (foto multipart) | sim |
| DELETE | `/barbeiros/feed/{id}` | Apaga o próprio post | sim |
| GET | `/barbeiros/feed/{id}/comentarios` | Comentários | não |
| POST | `/barbeiros/feed/{id}/comentarios` | Comenta | sim |
| POST | `/barbeiros/feed/{id}/curtir` | Curte ou descurte | sim |
| GET | `/barbeiros/fila/{token}` | Posição na fila (sem login) | não |
| POST | `/barbeiros/fila/{token}/sair` | Sai da fila (sem login) | não |
| GET | `/barbeiros/inicio` | Início: barbearias, feed e produtos em destaque | não |
| GET | `/barbeiros/loja` | Produtos da loja Nuvemshop (cópia local) | não |
| GET | `/barbeiros/loja/{id}` | Produto e relacionados | não |
| GET | `/barbeiros/mercadopago/retorno` | Retorno do OAuth da barbearia | não |
| POST | `/barbeiros/mercadopago/webhook` | Webhook do Mercado Pago (assinatura x-signature) | não |
| GET | `/barbeiros/meus-horarios` | Horários do cliente | sim |
| POST | `/barbeiros/meus-horarios/{id}/avaliar` | Avalia atendimento concluído | sim |
| POST | `/barbeiros/meus-horarios/{id}/cancelar` | Cancela dentro da janela (estorna o sinal) | sim |
| POST | `/barbeiros/meus-horarios/{id}/pagar` | Link do Checkout Pro do sinal | sim |
| GET | `/barbeiros/nuvemshop/retorno` | Retorno da instalação do app Nuvemshop | não |
| GET | `/barbeiros/painel` | Barbearias e convites do usuário | sim |
| POST | `/barbeiros/painel` | Cria barbearia (rascunho) | sim |
| GET | `/barbeiros/painel/{shop}` | Visão do painel (permissões do membro) | sim |
| PATCH | `/barbeiros/painel/{shop}` | Edita vitrine e regras (shop.edit) | sim |
| GET | `/barbeiros/painel/{shop}/agenda` | Agenda do dia (agenda.all ou agenda.own) | sim |
| POST | `/barbeiros/painel/{shop}/agenda` | Encaixe pelo balcão | sim |
| POST | `/barbeiros/painel/{shop}/agenda/{id}/situacao` | Muda situação do horário | sim |
| GET | `/barbeiros/painel/{shop}/caixa` | Caixa do dia | sim |
| POST | `/barbeiros/painel/{shop}/caixa/fechar` | Fecha o dia (cash.manage) | sim |
| POST | `/barbeiros/painel/{shop}/caixa/vendas` | Registra venda (cash.sell) | sim |
| GET | `/barbeiros/painel/{shop}/campanhas` | Campanhas | sim |
| POST | `/barbeiros/painel/{shop}/campanhas` | Cria campanha (campaigns.manage) | sim |
| POST | `/barbeiros/painel/{shop}/campanhas/{id}/enviar` | Envia como aviso no site (só quem aceitou ofertas) | sim |
| GET | `/barbeiros/painel/{shop}/clientes` | Clientes com conta (sem contato, clients.view) | sim |
| GET | `/barbeiros/painel/{shop}/comissoes` | Comissões por barbeiro e período | sim |
| GET | `/barbeiros/painel/{shop}/fila` | Quadro da fila (queue.manage) | sim |
| POST | `/barbeiros/painel/{shop}/fila` | Adiciona na fila pelo balcão | sim |
| POST | `/barbeiros/painel/{shop}/pagamentos/ligar` | Liga a conta Mercado Pago da barbearia | sim |

## Botecos

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/admin/botecos` | admin overview | sim |
| POST | `/admin/botecos/avaliacoes/{evaluation}/anular` | admin contest evaluations void | sim |
| GET | `/admin/botecos/bairros` | admin neighborhoods | sim |
| POST | `/admin/botecos/bairros` | admin neighborhoods store | sim |
| DELETE | `/admin/botecos/bairros/{id}` | admin neighborhoods destroy | sim |
| PUT | `/admin/botecos/bairros/{id}` | admin neighborhoods update | sim |
| GET | `/admin/botecos/categorias` | admin categories | sim |
| POST | `/admin/botecos/categorias` | admin categories store | sim |
| PUT | `/admin/botecos/categorias/{id}` | admin categories update | sim |
| GET | `/admin/botecos/cidades` | Cidades atendidas e coordenadores | sim |
| POST | `/admin/botecos/cidades` | Nova cidade | sim |
| PUT | `/admin/botecos/cidades/{id}` | Muda endereço, nome curto, ordem ou liga/desliga | sim |
| POST | `/admin/botecos/coordenadores` | Dá acesso de coordenador municipal | sim |
| DELETE | `/admin/botecos/coordenadores/{id}` | Tira o acesso | sim |
| GET | `/admin/botecos/edicoes` | admin contest editions | sim |
| POST | `/admin/botecos/edicoes` | admin contest editions store | sim |
| PUT | `/admin/botecos/edicoes/{id}` | admin contest editions update | sim |
| GET | `/admin/botecos/edicoes/{id}/avaliacoes` | admin contest evaluations | sim |
| POST | `/admin/botecos/edicoes/{id}/capa` | admin contest editions cover | sim |
| GET | `/admin/botecos/edicoes/{id}/classificacao` | admin contest ranking | sim |
| GET | `/admin/botecos/edicoes/{id}/inscricoes` | admin contest entries | sim |
| GET | `/admin/botecos/edicoes/{id}/jurados` | admin contest jurors | sim |
| POST | `/admin/botecos/edicoes/{id}/jurados` | admin contest jurors store | sim |
| DELETE | `/admin/botecos/edicoes/{id}/jurados/{juror}` | admin contest jurors destroy | sim |
| GET | `/admin/botecos/edicoes/{id}/premios` | admin contest prizes | sim |
| POST | `/admin/botecos/edicoes/{id}/premios` | admin contest prizes store | sim |
| DELETE | `/admin/botecos/edicoes/{id}/premios/{prize}` | admin contest prizes destroy | sim |
| PUT | `/admin/botecos/edicoes/{id}/premios/{prize}` | admin contest prizes update | sim |
| POST | `/admin/botecos/edicoes/{id}/premios/{prize}/conceder` | admin contest prizes grant | sim |
| POST | `/admin/botecos/edicoes/{id}/publicar` | admin contest editions publish | sim |
| POST | `/admin/botecos/edicoes/{id}/reabrir` | admin contest results reopen | sim |
| POST | `/admin/botecos/edicoes/{id}/resultado` | admin contest results publish | sim |
| GET | `/admin/botecos/edicoes/{id}/visitas` | admin contest visits | sim |
| POST | `/admin/botecos/edicoes/{id}/visitas` | admin contest visits store | sim |
| POST | `/admin/botecos/edicoes/{id}/visitas/distribuir` | admin contest visits distribute | sim |
| GET | `/admin/botecos/estabelecimentos` | admin places | sim |
| GET | `/admin/botecos/estabelecimentos/{id}` | admin places show | sim |
| POST | `/admin/botecos/estabelecimentos/{id}/decidir` | admin places decide | sim |
| POST | `/admin/botecos/estabelecimentos/{id}/plano` | admin places plan | sim |
| POST | `/admin/botecos/fotos/{id}/ocultar` | admin photos hide | sim |
| GET | `/admin/botecos/indicadores` | Indicadores por município | sim |
| POST | `/admin/botecos/inscricoes/{entry}/decidir` | admin contest entries decide | sim |
| GET | `/admin/botecos/patrocinadores` | admin sponsors | sim |
| POST | `/admin/botecos/patrocinadores` | admin sponsors store | sim |
| PUT | `/admin/botecos/patrocinadores/{id}` | admin sponsors update | sim |
| POST | `/admin/botecos/patrocinadores/{id}/logo` | admin sponsors logo | sim |
| GET | `/admin/botecos/planos` | admin plans | sim |
| POST | `/admin/botecos/planos` | admin plans store | sim |
| PUT | `/admin/botecos/planos/{id}` | admin plans update | sim |
| GET | `/admin/botecos/relatorios/{type}` | admin reports show | sim |
| POST | `/admin/botecos/vencedores/{award}/entrega` | admin contest awards deliver | sim |
| DELETE | `/admin/botecos/visitas/{visit}` | admin contest visits destroy | sim |
| PATCH | `/admin/botecos/visitas/{visit}` | admin contest visits update | sim |
| GET | `/botecos/bairros` | Bairros do município | não |
| GET | `/botecos/catalogo` | Categorias, pagamentos e planos | não |
| GET | `/botecos/certificados/{code}` | Certificado | não |
| GET | `/botecos/cidades/{slug}` | Página da cidade | não |
| GET | `/botecos/concurso` | Edições do concurso | não |
| GET | `/botecos/concurso/{slug}` | Edição, participantes e classificação pública | não |
| GET | `/botecos/estabelecimentos` | Busca por prato, lugar ou bairro (filtros e distância) | não |
| GET | `/botecos/estabelecimentos/{slug}` | Página do estabelecimento | não |
| GET | `/botecos/estabelecimentos/{slug}/ir/{target}` | Redireciona para WhatsApp, rota ou rede e conta o clique | não |
| POST | `/botecos/estabelecimentos/{slug}/visita` | Conta a visita | não |
| GET | `/botecos/fichas/{id}/fotos/{n}` | Foto da ficha (link assinado) | não |
| GET | `/botecos/inicio` | Início do site | não |
| GET | `/botecos/jurado` | juror mine | sim |
| POST | `/botecos/jurado/convites/{id}/aceitar` | juror accept | sim |
| GET | `/botecos/jurado/{edition}` | juror edition | sim |
| POST | `/botecos/jurado/{edition}/visitas/{visit}/avaliar` | juror evaluate | sim |
| GET | `/botecos/mapa` | Pontos do mapa | não |
| GET | `/botecos/og/cidade/{slug}` | Prévia da cidade para robôs | não |
| GET | `/botecos/og/concurso/{slug}` | Prévia de link da edição | não |
| GET | `/botecos/og/estabelecimento/{slug}` | Prévia de link do estabelecimento | não |
| GET | `/botecos/painel` | panel mine | sim |
| POST | `/botecos/painel` | panel store | sim |
| GET | `/botecos/painel/{place}` | panel show | sim |
| PATCH | `/botecos/painel/{place}` | panel update | sim |
| POST | `/botecos/painel/{place}/cardapio` | panel menu store | sim |
| DELETE | `/botecos/painel/{place}/cardapio/{id}` | panel menu destroy | sim |
| PUT | `/botecos/painel/{place}/cardapio/{id}` | panel menu update | sim |
| POST | `/botecos/painel/{place}/cardapio/{id}/foto` | panel menu photo | sim |
| GET | `/botecos/painel/{place}/concurso` | panel contest | sim |
| POST | `/botecos/painel/{place}/concurso` | panel contest enter | sim |
| POST | `/botecos/painel/{place}/concurso/{id}/desistir` | panel contest withdraw | sim |
| POST | `/botecos/painel/{place}/concurso/{id}/foto` | panel contest photo | sim |
| POST | `/botecos/painel/{place}/enviar` | panel submit | sim |
| POST | `/botecos/painel/{place}/fotos` | panel photos store | sim |
| DELETE | `/botecos/painel/{place}/fotos/{id}` | panel photos destroy | sim |
| POST | `/botecos/painel/{place}/imagem/{role}` | panel image | sim |
| GET | `/botecos/painel/{place}/numeros` | panel metrics | sim |
| POST | `/botecos/painel/{place}/pausar` | panel pause | sim |
| GET | `/botecos/selo/{code}.svg` | Selo em SVG | não |
| GET | `/botecos/sitemap.xml` | Sitemap | não |
| POST | `/botecos/visitas` | Conta a visita de uma página (soma do dia) | não |

## Carangos

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/carangos/catalog` | Carangos: marcas, listas fechadas, cidades, FIPE ligada? | não |
| GET | `/carangos/compare` | Carangos: até 3 veículos lado a lado (ids=1,2,3) | não |
| GET | `/carangos/dealers/{userId}` | Carangos: página da revenda conferida | não |
| GET | `/carangos/events` | Agenda dos Antigos: eventos por data (when, cidade, tema, tipo, grátis) | não |
| GET | `/carangos/events/feed` | Agenda dos Antigos: novidades (eventos novos e atualizações) | não |
| GET | `/carangos/events/og/{id}` | Agenda dos Antigos: Open Graph do evento | não |
| GET | `/carangos/events/{id}` | Agenda dos Antigos: evento | não |
| GET | `/carangos/events/{id}/ics` | Agenda dos Antigos: arquivo .ics (salvar na agenda) | não |
| POST | `/carangos/events/{id}/report` | Agenda dos Antigos: denúncia | não |
| GET | `/carangos/fipe/{type}/brands` | Carangos: FIPE marcas (503 se desligada ou sem resposta) | não |
| GET | `/carangos/fipe/{type}/brands/{brand}/models` | Carangos: FIPE modelos | não |
| GET | `/carangos/fipe/{type}/brands/{brand}/models/{model}/years` | Carangos: FIPE anos | não |
| GET | `/carangos/fipe/{type}/brands/{brand}/models/{model}/years/{year}` | Carangos: FIPE preço de referência do mês (404 se não existir) | não |
| GET | `/carangos/home` | Carangos: capa (destaques, recentes, motos, revendas) | não |
| GET | `/carangos/me/advertiser` | Carangos: meu cadastro de anunciante | sim |
| PUT | `/carangos/me/advertiser` | Carangos: salva cadastro (particular/revenda, 18+, CNPJ) | sim |
| GET | `/carangos/me/events` | Agenda: eventos que divulguei | sim |
| POST | `/carangos/me/events` | Agenda: divulgar evento (vai para a moderação) | sim |
| GET | `/carangos/me/events/going` | Agenda: eventos em que marquei Vou | sim |
| DELETE | `/carangos/me/events/{id}` | Agenda: apagar evento em análise/recusado | sim |
| GET | `/carangos/me/events/{id}` | Agenda: meu evento | sim |
| PATCH | `/carangos/me/events/{id}` | Agenda: editar (data/local viram aviso; texto volta à moderação) | sim |
| POST | `/carangos/me/events/{id}/cancel` | Agenda: cancelar (continua visível com aviso) | sim |
| POST | `/carangos/me/events/{id}/photos` | Agenda: cartaz/foto (vira WebP) | sim |
| PUT | `/carangos/me/events/{id}/photos/order` | Agenda: ordem das fotos | sim |
| DELETE | `/carangos/me/events/{id}/photos/{photoId}` | Agenda: apaga foto | sim |
| POST | `/carangos/me/events/{id}/rsvp` | Agenda: Vou / não vou / vou expor | sim |
| POST | `/carangos/me/events/{id}/updates` | Agenda: postar novidade (avisa quem vai) | sim |
| GET | `/carangos/me/favorites` | Carangos: favoritos | sim |
| POST | `/carangos/me/favorites/{id}` | Carangos: liga/desliga favorito | sim |
| GET | `/carangos/me/leads` | Carangos: contatos recebidos | sim |
| POST | `/carangos/me/leads/{lead}/read` | Carangos: marca contato como lido | sim |
| GET | `/carangos/me/listings` | Carangos: meus veículos | sim |
| POST | `/carangos/me/listings` | Carangos: novo anúncio (rascunho) | sim |
| DELETE | `/carangos/me/listings/{id}` | Carangos: apaga rascunho/pausado/recusado/expirado | sim |
| GET | `/carangos/me/listings/{id}` | Carangos: meu anúncio | sim |
| PATCH | `/carangos/me/listings/{id}` | Carangos: edita anúncio | sim |
| POST | `/carangos/me/listings/{id}/photos` | Carangos: foto (vira WebP) | sim |
| PUT | `/carangos/me/listings/{id}/photos/order` | Carangos: ordem das fotos (a primeira é a capa) | sim |
| DELETE | `/carangos/me/listings/{id}/photos/{photoId}` | Carangos: apaga foto | sim |
| POST | `/carangos/me/listings/{id}/{action}` | Carangos: publish / pause / renew / sold | sim |
| GET | `/carangos/models` | Carangos: modelos de uma marca (FIPE e já anunciados), com o número de anúncios; versions=1 traz as versões | não |
| GET | `/carangos/og/{id}` | Carangos: Open Graph do veículo (HTML para robôs) | não |
| GET | `/carangos/search` | Carangos: busca (marca, modelo, ano, preço, km, câmbio, combustível, carroceria, cor, itens, lugar, revenda/particular) | não |
| GET | `/carangos/{id}` | Carangos: veículo (410 se vendido/fora do ar) | não |
| POST | `/carangos/{id}/leads` | Carangos: contato com proposta, troca e financiamento | não |
| POST | `/carangos/{id}/report` | Carangos: denúncia | não |
| POST | `/carangos/{id}/whatsapp` | Carangos: link do WhatsApp (número não aparece na página) | não |

## Comercial

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/admin/commercial/advertisers` | Anunciantes | sim |
| PATCH | `/admin/commercial/advertisers/{advertiser}` | Aprova/recusa/suspende anunciante | sim |
| GET | `/admin/commercial/campaigns` | Campanhas com peças | sim |
| PATCH | `/admin/commercial/campaigns/{campaign}` | Aprova/recusa campanha | sim |
| GET | `/admin/commercial/invoices` | Faturas | sim |
| POST | `/admin/commercial/payments/{payment}/simulate` | Simula pagamento (somente sandbox, fora de produção) | sim |
| PUT | `/admin/commercial/placements/{key}` | Configura espaço (AdSense, limite por hora) | sim |
| GET | `/admin/commercial/plans` | Planos, níveis e espaços | sim |
| POST | `/admin/commercial/plans` | Cria plano | sim |
| PUT | `/admin/commercial/plans/{planId}` | Atualiza plano | sim |
| GET | `/admin/commercial/summary` | Receita, anunciantes, campanhas, exibições | sim |

## Conta

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| POST | `/auth/logout` | Encerra a sessão atual | sim |
| DELETE | `/me` | Solicita exclusão da conta (LGPD) | sim |
| GET | `/me` | Usuário autenticado | sim |
| GET | `/me/devices` | Dispositivos conectados | sim |
| DELETE | `/me/devices/{tokenId}` | Encerra sessão remotamente | sim |
| GET | `/me/export` | Exporta dados pessoais (LGPD) | sim |
| POST | `/me/memberships` | Solicita vínculo com empresa (pendente até aprovação) | sim |
| PUT | `/me/profile` | Completa/atualiza perfil | sim |

## Cultura

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/cultura/artists` | Cultura: catálogo (segmento PNAB/MinC, atuação, UF, cidade, região, gênero, aceita show, cachê até, plataforma) | não |
| GET | `/cultura/artists/facets` | Cultura: contagens do filtro em cascata (segmento, atuação, estado, cidade, região) | não |
| GET | `/cultura/artists/{slug}` | Cultura: perfil do artista (links, player, shows) | não |
| GET | `/cultura/catalog` | Cultura: listas (linguagens, gêneros, plataformas, leis, áreas…) | não |
| GET | `/cultura/groups` | Cultura: grupos | não |
| GET | `/cultura/groups/{slug}` | Cultura: grupo | não |
| GET | `/cultura/home` | Cultura: capa | não |
| GET | `/cultura/me` | Cultura: meu cadastro (participante, perfil, contadores) | sim |
| POST | `/cultura/me/activities` | Cultura: adicionar atividade da trajetória | sim |
| DELETE | `/cultura/me/activities/{id}` | Cultura: apagar atividade | sim |
| PUT | `/cultura/me/activities/{id}` | Cultura: editar atividade | sim |
| POST | `/cultura/me/artists/{profileId}/bookings` | Cultura: pedir orçamento de show (18+) | sim |
| GET | `/cultura/me/bookings/received` | Cultura: pedidos recebidos (com contato) | sim |
| GET | `/cultura/me/bookings/sent` | Cultura: pedidos que fiz | sim |
| POST | `/cultura/me/bookings/{id}/cancel` | Cultura: cancelar pedido feito | sim |
| POST | `/cultura/me/bookings/{id}/read` | Cultura: marcar pedido como lido | sim |
| POST | `/cultura/me/bookings/{id}/reply` | Cultura: responder pedido (proposta, recusa) | sim |
| DELETE | `/cultura/me/comments/{id}` | Cultura: apagar comentário | sim |
| POST | `/cultura/me/credentials` | Cultura: adicionar diploma, certificado, curso, prêmio, reconhecimento ou edital | sim |
| POST | `/cultura/me/credentials/order` | Cultura: ordenar itens do currículo | sim |
| DELETE | `/cultura/me/credentials/{id}` | Cultura: apagar item | sim |
| PUT | `/cultura/me/credentials/{id}` | Cultura: editar item (selo conferido sai se mudar dado conferível) | sim |
| POST | `/cultura/me/credentials/{id}/photo` | Cultura: foto do documento (WebP, pública) | sim |
| GET | `/cultura/me/feed` | Cultura: feed (quem sigo + meus grupos) | sim |
| POST | `/cultura/me/follow/{profileId}` | Cultura: seguir / deixar de seguir | sim |
| GET | `/cultura/me/following` | Cultura: perfis que sigo | sim |
| GET | `/cultura/me/groups` | Cultura: meus grupos | sim |
| POST | `/cultura/me/groups` | Cultura: criar grupo | sim |
| PATCH | `/cultura/me/groups/{id}` | Cultura: editar grupo (moderação) | sim |
| DELETE | `/cultura/me/groups/{id}/join` | Cultura: sair do grupo | sim |
| POST | `/cultura/me/groups/{id}/join` | Cultura: entrar / pedir para entrar | sim |
| GET | `/cultura/me/groups/{id}/members` | Cultura: participantes (moderação do grupo) | sim |
| POST | `/cultura/me/groups/{id}/members/{userId}` | Cultura: approve / reject / ban / unban / promote / demote / transfer | sim |
| GET | `/cultura/me/media/{id}` | Cultura: situação de uma imagem enviada | sim |
| PUT | `/cultura/me/member` | Cultura: entrar na rede (16+, faixa de idade) | sim |
| POST | `/cultura/me/posts` | Cultura: publicar (mural ou grupo; link vira player) | sim |
| DELETE | `/cultura/me/posts/{id}` | Cultura: apagar publicação (autor ou moderação do grupo) | sim |
| POST | `/cultura/me/posts/{id}/comments` | Cultura: comentar | sim |
| POST | `/cultura/me/posts/{id}/like` | Cultura: curtir / descurtir | sim |
| POST | `/cultura/me/posts/{id}/photos` | Cultura: imagem da publicação | sim |
| PUT | `/cultura/me/profile` | Cultura: criar/editar perfil de artista (cachê só 18+) | sim |
| PUT | `/cultura/me/profile/links` | Cultura: links de redes e plataformas (quantos quiser) | sim |
| POST | `/cultura/me/profile/photo` | Cultura: foto ou capa (WebP) | sim |
| GET | `/cultura/me/projects` | Cultura: meus projetos de incentivo | sim |
| POST | `/cultura/me/projects` | Cultura: novo projeto (18+) | sim |
| DELETE | `/cultura/me/projects/{id}` | Cultura: apagar rascunho/arquivado | sim |
| GET | `/cultura/me/projects/{id}` | Cultura: projeto (dono ou assessoria) | sim |
| PATCH | `/cultura/me/projects/{id}` | Cultura: editar projeto | sim |
| POST | `/cultura/me/projects/{id}/advisory` | Cultura: pedir assessoria | sim |
| POST | `/cultura/me/projects/{id}/notes` | Cultura: mensagem no projeto (equipe pode marcar como interna) | sim |
| POST | `/cultura/me/reports` | Cultura: denunciar (perfil, publicação, comentário, grupo, show) | sim |
| GET | `/cultura/me/resume` | Cultura: meu currículo (formação, certificados, prêmios, editais, atividades) | sim |
| GET | `/cultura/me/shows` | Cultura: meus shows | sim |
| POST | `/cultura/me/shows` | Cultura: divulgar show | sim |
| PUT | `/cultura/me/shows/{id}` | Cultura: editar show (avisa quem vai) | sim |
| POST | `/cultura/me/shows/{id}/cancel` | Cultura: cancelar show (avisa quem vai) | sim |
| POST | `/cultura/me/shows/{id}/rsvp` | Cultura: vou / não vou | sim |
| GET | `/cultura/news` | Cultura: notícias de sites oficiais (título, resumo curto, fonte, link) | não |
| GET | `/cultura/news/sources` | Cultura: fontes de notícias ativas | não |
| GET | `/cultura/news/{item}/go` | Cultura: conta o clique e redireciona para a matéria na fonte | não |
| GET | `/cultura/og/grupo/{slug}` | Cultura: Open Graph de grupo | não |
| GET | `/cultura/og/post/{id}` | Cultura: Open Graph de publicação pública | não |
| GET | `/cultura/og/{slug}` | Cultura: Open Graph do perfil | não |
| GET | `/cultura/plans` | Cultura: planos de assessoria ativos (preços do banco) | não |
| GET | `/cultura/posts` | Cultura: publicações (descobrir, mural do perfil, grupo) | não |
| GET | `/cultura/posts/{id}` | Cultura: publicação com comentários | não |
| GET | `/cultura/shows` | Cultura: agenda de shows | não |
| GET | `/cultura/shows/{id}` | Cultura: show | não |

## Cursos

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/cursos` | Cursos da Quebrada: vitrine (q, area, level, page; continue = continuar assistindo, se logado) | não |
| POST | `/cursos/aulas/{id}/progresso` | Marcar aula como assistida {done} | sim |
| GET | `/cursos/meus` | Meus cursos (começados e concluídos, com progresso) | sim |
| GET | `/cursos/og/{slug}` | HTML com Open Graph do curso (para robôs de prévia de link) | não |
| GET | `/cursos/{slug}` | Curso com aulas (iframe montado no servidor: youtube-nocookie ou plugin do Facebook) e meu progresso | não |

## Delivery

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/admin/delivery` | admin overview | sim |
| POST | `/admin/delivery/administradores` | admin admins store | sim |
| DELETE | `/admin/delivery/administradores/{id}` | admin admins destroy | sim |
| GET | `/admin/delivery/atendimento` | admin tickets | sim |
| POST | `/admin/delivery/atendimento/{id}` | admin tickets answer | sim |
| GET | `/admin/delivery/auditoria` | admin audit | sim |
| GET | `/admin/delivery/avaliacoes` | admin reviews | sim |
| GET | `/admin/delivery/banners` | admin banners | sim |
| POST | `/admin/delivery/banners` | admin banners store | sim |
| DELETE | `/admin/delivery/banners/{id}` | admin banners destroy | sim |
| POST | `/admin/delivery/banners/{id}` | admin banners update | sim |
| GET | `/admin/delivery/categorias` | admin categories | sim |
| POST | `/admin/delivery/categorias` | admin categories store | sim |
| PUT | `/admin/delivery/categorias/ordem` | admin categories order | sim |
| DELETE | `/admin/delivery/categorias/{id}` | admin categories destroy | sim |
| PUT | `/admin/delivery/categorias/{id}` | admin categories update | sim |
| GET | `/admin/delivery/cidades` | admin cities | sim |
| POST | `/admin/delivery/cidades` | admin cities store | sim |
| PUT | `/admin/delivery/cidades/{id}` | admin cities update | sim |
| GET | `/admin/delivery/comercial` | admin commercial | sim |
| POST | `/admin/delivery/comissoes` | admin rules store | sim |
| PUT | `/admin/delivery/comissoes/{id}` | admin rules update | sim |
| GET | `/admin/delivery/configuracoes` | admin settings | sim |
| PUT | `/admin/delivery/configuracoes` | admin settings update | sim |
| POST | `/admin/delivery/conteudo/{target}/{id}/ocultar` | admin content hide | sim |
| GET | `/admin/delivery/cupons` | admin coupons | sim |
| POST | `/admin/delivery/cupons` | admin coupons store | sim |
| DELETE | `/admin/delivery/cupons/{id}` | admin coupons destroy | sim |
| PUT | `/admin/delivery/cupons/{id}` | admin coupons update | sim |
| GET | `/admin/delivery/denuncias` | admin reports | sim |
| POST | `/admin/delivery/denuncias/{id}` | admin reports decide | sim |
| GET | `/admin/delivery/documentos/{id}` | admin couriers doc | sim |
| GET | `/admin/delivery/entregadores` | admin couriers | sim |
| GET | `/admin/delivery/entregadores/{id}` | admin couriers show | sim |
| POST | `/admin/delivery/entregadores/{id}/decidir` | admin couriers decide | sim |
| GET | `/admin/delivery/integracoes` | admin integrations | sim |
| GET | `/admin/delivery/lojas` | admin stores | sim |
| POST | `/admin/delivery/lojas` | admin stores store | sim |
| DELETE | `/admin/delivery/lojas/{id}` | admin stores destroy | sim |
| GET | `/admin/delivery/lojas/{id}` | admin stores show | sim |
| POST | `/admin/delivery/lojas/{id}/decidir` | admin stores decide | sim |
| POST | `/admin/delivery/lojas/{id}/destaque` | admin stores feature | sim |
| POST | `/admin/delivery/lojas/{id}/licenca` | admin stores license | sim |
| GET | `/admin/delivery/lojas/{store}/acerto` | admin ledger | sim |
| POST | `/admin/delivery/lojas/{store}/acerto` | admin ledger act | sim |
| GET | `/admin/delivery/pagamentos` | admin payments | sim |
| POST | `/admin/delivery/pagamentos/{id}/conferir` | admin payments recheck | sim |
| GET | `/admin/delivery/pedidos` | admin orders | sim |
| GET | `/admin/delivery/pedidos/{id}` | admin orders show | sim |
| POST | `/admin/delivery/pedidos/{id}/cancelar` | admin orders cancel | sim |
| POST | `/admin/delivery/planos` | admin plans store | sim |
| PUT | `/admin/delivery/planos/{id}` | admin plans update | sim |
| GET | `/admin/delivery/relatorios` | admin report | sim |
| GET | `/admin/delivery/relatorios/{what}.csv` | admin report export | sim |
| GET | `/admin/delivery/usuarios` | admin people | sim |
| GET | `/delivery/avisos` | account notices | sim |
| DELETE | `/delivery/avisos/aparelho` | account push destroy | sim |
| POST | `/delivery/avisos/aparelho` | account push store | sim |
| POST | `/delivery/avisos/lidos` | account notices read | sim |
| GET | `/delivery/bairros` | neighborhoods | não |
| GET | `/delivery/catalogo` | catalog | não |
| GET | `/delivery/cidades/{slug}` | cities show | não |
| POST | `/delivery/convites/{id}` | invites answer | sim |
| GET | `/delivery/cupons` | coupons | não |
| GET | `/delivery/enderecos` | account addresses | sim |
| POST | `/delivery/enderecos` | account addresses store | sim |
| DELETE | `/delivery/enderecos/{id}` | account addresses destroy | sim |
| PUT | `/delivery/enderecos/{id}` | account addresses update | sim |
| GET | `/delivery/entregador` | courier show | sim |
| PUT | `/delivery/entregador` | courier save | sim |
| POST | `/delivery/entregador/disponivel` | courier online | sim |
| POST | `/delivery/entregador/documentos/{kind}` | courier docs store | sim |
| POST | `/delivery/entregador/entregas/{id}/concluir` | courier jobs finish | sim |
| POST | `/delivery/entregador/entregas/{id}/desistir` | courier jobs release | sim |
| POST | `/delivery/entregador/entregas/{id}/retirar` | courier jobs pickup | sim |
| POST | `/delivery/entregador/enviar` | courier submit | sim |
| GET | `/delivery/entregador/historico` | courier history | sim |
| POST | `/delivery/entregador/lojas/{id}` | courier links answer | sim |
| POST | `/delivery/entregador/ofertas/{id}` | courier offers answer | sim |
| POST | `/delivery/entregador/posicao` | courier position | sim |
| POST | `/delivery/entregador/recebimentos/{store}` | courier pay confirm | sim |
| GET | `/delivery/favoritos` | account favorites | sim |
| PUT | `/delivery/favoritos` | account favorites save | sim |
| GET | `/delivery/inicio` | home | não |
| GET | `/delivery/lojas` | stores index | não |
| GET | `/delivery/lojas/{slug}` | stores show | não |
| GET | `/delivery/lojas/{slug}/avaliacoes` | stores reviews | não |
| POST | `/delivery/lojas/{slug}/cotacao` | stores quote | não |
| POST | `/delivery/lojas/{slug}/denuncias` | account reports store | sim |
| GET | `/delivery/lojas/{slug}/ir/{target}` | stores go | não |
| POST | `/delivery/lojas/{slug}/pedidos` | account orders store | sim |
| POST | `/delivery/lojas/{slug}/toque` | stores touch | não |
| GET | `/delivery/mapa` | map | não |
| GET | `/delivery/mercadopago/retorno` | mercadopago return | não |
| POST | `/delivery/mercadopago/webhook` | mercadopago webhook | não |
| GET | `/delivery/minha-conta` | account show | sim |
| GET | `/delivery/og/categoria/{slug}` | og category | não |
| GET | `/delivery/og/cidade/{slug}` | og city | não |
| GET | `/delivery/og/loja/{slug}` | og store | não |
| GET | `/delivery/painel` | panel mine | sim |
| POST | `/delivery/painel` | panel store | sim |
| DELETE | `/delivery/painel/{store}` | panel destroy | sim |
| GET | `/delivery/painel/{store}` | panel show | sim |
| PATCH | `/delivery/painel/{store}` | panel update | sim |
| GET | `/delivery/painel/{store}/atendimento` | panel tickets | sim |
| POST | `/delivery/painel/{store}/atendimento/{id}` | panel tickets answer | sim |
| GET | `/delivery/painel/{store}/avaliacoes` | panel reviews | sim |
| PUT | `/delivery/painel/{store}/avaliacoes/{id}/resposta` | panel reviews reply | sim |
| PUT | `/delivery/painel/{store}/bairros` | panel zones | sim |
| GET | `/delivery/painel/{store}/cardapio` | panel menu | sim |
| PUT | `/delivery/painel/{store}/cardapio/ordem` | panel menu reorder | sim |
| POST | `/delivery/painel/{store}/cupons` | panel coupons store | sim |
| DELETE | `/delivery/painel/{store}/cupons/{id}` | panel coupons destroy | sim |
| PUT | `/delivery/painel/{store}/cupons/{id}` | panel coupons update | sim |
| GET | `/delivery/painel/{store}/entregadores` | panel couriers | sim |
| POST | `/delivery/painel/{store}/entregadores` | panel couriers store | sim |
| DELETE | `/delivery/painel/{store}/entregadores/{id}` | panel couriers destroy | sim |
| POST | `/delivery/painel/{store}/entregadores/{id}/pago` | panel couriers paid | sim |
| POST | `/delivery/painel/{store}/enviar` | panel submit | sim |
| GET | `/delivery/painel/{store}/equipe` | panel team | sim |
| POST | `/delivery/painel/{store}/equipe` | panel team invite | sim |
| DELETE | `/delivery/painel/{store}/equipe/{id}` | panel team destroy | sim |
| PATCH | `/delivery/painel/{store}/funcionamento` | panel operation | sim |
| POST | `/delivery/painel/{store}/imagem/{which}` | panel image | sim |
| GET | `/delivery/painel/{store}/pagamentos` | panel payments | sim |
| POST | `/delivery/painel/{store}/pagamentos/conectar` | panel payments connect | sim |
| DELETE | `/delivery/painel/{store}/pagamentos/conta` | panel payments disconnect | sim |
| POST | `/delivery/painel/{store}/pausar` | panel pause | sim |
| GET | `/delivery/painel/{store}/pedidos` | panel orders | sim |
| GET | `/delivery/painel/{store}/pedidos/{id}` | panel orders show | sim |
| POST | `/delivery/painel/{store}/pedidos/{id}/aceitar` | panel orders accept | sim |
| POST | `/delivery/painel/{store}/pedidos/{id}/cancelar` | panel orders cancel | sim |
| POST | `/delivery/painel/{store}/pedidos/{id}/concluir` | panel orders finish | sim |
| POST | `/delivery/painel/{store}/pedidos/{id}/entrega-externa` | panel orders external | sim |
| POST | `/delivery/painel/{store}/pedidos/{id}/entregador` | panel orders assign | sim |
| POST | `/delivery/painel/{store}/pedidos/{id}/preparar` | panel orders prepare | sim |
| POST | `/delivery/painel/{store}/pedidos/{id}/pronto` | panel orders ready | sim |
| POST | `/delivery/painel/{store}/pedidos/{id}/rede` | panel orders network | sim |
| POST | `/delivery/painel/{store}/pedidos/{id}/reembolso` | panel orders refund | sim |
| POST | `/delivery/painel/{store}/pedidos/{id}/saiu` | panel orders send | sim |
| POST | `/delivery/painel/{store}/produtos` | panel products store | sim |
| DELETE | `/delivery/painel/{store}/produtos/{id}` | panel products destroy | sim |
| PATCH | `/delivery/painel/{store}/produtos/{id}` | panel products quick | sim |
| PUT | `/delivery/painel/{store}/produtos/{id}` | panel products update | sim |
| POST | `/delivery/painel/{store}/produtos/{id}/duplicar` | panel products duplicate | sim |
| POST | `/delivery/painel/{store}/produtos/{id}/foto` | panel products photo | sim |
| GET | `/delivery/painel/{store}/promocoes` | panel promos | sim |
| POST | `/delivery/painel/{store}/promocoes` | panel promotions store | sim |
| DELETE | `/delivery/painel/{store}/promocoes/{id}` | panel promotions destroy | sim |
| PUT | `/delivery/painel/{store}/promocoes/{id}` | panel promotions update | sim |
| GET | `/delivery/painel/{store}/relatorios` | panel reports | sim |
| GET | `/delivery/painel/{store}/relatorios/{what}.csv` | panel reports export | sim |
| POST | `/delivery/painel/{store}/secoes` | panel sections store | sim |
| DELETE | `/delivery/painel/{store}/secoes/{id}` | panel sections destroy | sim |
| PUT | `/delivery/painel/{store}/secoes/{id}` | panel sections update | sim |
| GET | `/delivery/pedidos` | account orders | sim |
| GET | `/delivery/pedidos/{code}` | account orders show | sim |
| GET | `/delivery/pedidos/{code}/ajuda` | account orders tickets | sim |
| POST | `/delivery/pedidos/{code}/ajuda` | account orders tickets store | sim |
| POST | `/delivery/pedidos/{code}/avaliacao` | account orders review | sim |
| POST | `/delivery/pedidos/{code}/cancelar` | account orders cancel | sim |
| POST | `/delivery/pedidos/{code}/conferir` | account orders check | sim |
| POST | `/delivery/pedidos/{code}/pagar` | account orders pay | sim |
| POST | `/delivery/pedidos/{code}/reembolso` | account orders refund | sim |
| GET | `/delivery/pedidos/{code}/repetir` | account orders repeat | sim |
| GET | `/delivery/produtos` | products index | não |
| GET | `/delivery/sitemap.xml` | sitemap | não |

## Empresa

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/admin/companies/{company}/alert-rules` | Avisos automáticos da empresa | sim |
| POST | `/admin/companies/{company}/alert-rules` | Cria aviso automático (chegada/saída de terminal → motorista e/ou central) | sim |
| DELETE | `/admin/companies/{company}/alert-rules/{rule}` | Apaga aviso | sim |
| PUT | `/admin/companies/{company}/alert-rules/{rule}` | Edita/pausa aviso | sim |
| GET | `/admin/companies/{company}/conversations` | Conversas com motoristas/cobradores (não lidas, em operação) | sim |
| GET | `/admin/companies/{company}/conversations/{conversation}/messages` | Mensagens da conversa (marca como lidas) | sim |
| POST | `/admin/companies/{company}/invite-code` | Gera novo código de convite | sim |
| POST | `/admin/companies/{company}/messages` | Envia mensagem a um profissional (driver_user_id) ou comunicado a todos | sim |
| GET | `/admin/companies/{company}/notifications` | Avisos da central (sino) | sim |
| POST | `/admin/companies/{company}/notifications/read` | Marca avisos da central como lidos | sim |
| GET | `/admin/companies/{company}/operations/fleet` | Todos os ônibus da empresa: operador, linha, posição, usuários do app a bordo, último terminal | sim |
| GET | `/admin/companies/{company}/operations/occurrences` | Ocorrências ativas de todas as empresas (nome de pessoa só da própria empresa), urgentes primeiro | sim |
| GET | `/admin/companies/{company}/operations/terminal-events` | Check-in/check-out em rodoviárias no dia | sim |
| GET | `/admin/companies/{company}/operations/trip-times` | Tempo médio/mediano de percurso por linha e período do dia | sim |

## Eventos

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/eventos/agenda` | Agenda (municipality_id, uf, genero, de, q, page); /{slug} detalhe com mapa, ingresso e coberturas | não |
| GET | `/eventos/catalog` | Eventos: estilos, classificação, motivos de remoção, tipos de parceiro, plataformas de ingresso e cidades com conteúdo | não |
| GET | `/eventos/coberturas` | Coberturas publicadas (q, municipality_id, uf, mes, video, page); /{slug} detalhe com 1ª página de fotos; /{slug}/fotos; /{slug}/comentarios | não |
| POST | `/eventos/curtir` | Curtir cobertura ou foto {type, id, on}; também POST /coberturas/{id}/comentarios, /comentarios/{id}/denunciar, /fotos/{id}/me-achei, GET /minhas-fotos | sim |
| GET | `/eventos/fotos/{id}/baixar` | Baixar foto em JPEG (2400 px) com marca d'água; limite por hora | não |
| GET | `/eventos/home` | Eventos: destaques, últimas coberturas, agenda da semana e vídeos | não |
| GET | `/eventos/me` | Eventos: minha situação (equipe, parceiro); POST /me/parceiro; /me/coberturas (CRUD, /enviar, /fotos, /capa, /fotos/ordem); /me/fotos/{id}; /me/eventos (CRUD, /flyer, /cancelar) | sim |
| GET | `/eventos/og/{tipo}/{slug}` | HTML com Open Graph (cobertura/evento) para robôs; imagem em /eventos/og-img/{id}.jpg | não |
| GET | `/eventos/parceiros/{slug}` | Perfil de fotógrafo/produtor aprovado com coberturas e próximos eventos | não |
| POST | `/eventos/remocao` | Pedido de remoção (público): a foto sai do ar na hora {photo_id, name, contact, reason, message, consent} | não |

## Gambiras

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/gambiras/catalog` | Gambiras: categorias e listas | não |
| GET | `/gambiras/home` | Gambiras: capa | não |
| DELETE | `/gambiras/me/blocks/{userId}` | Gambiras: desbloqueia | sim |
| GET | `/gambiras/me/chats` | Gambiras: conversas | sim |
| GET | `/gambiras/me/chats/{chat}` | Gambiras: mensagens | sim |
| POST | `/gambiras/me/chats/{chat}/archive` | Gambiras: arquiva | sim |
| POST | `/gambiras/me/chats/{chat}/deal` | Gambiras: negócio fechado | sim |
| POST | `/gambiras/me/chats/{chat}/messages` | Gambiras: texto, proposta ou gambira | sim |
| POST | `/gambiras/me/chats/{chat}/messages/{message}/answer` | Gambiras: aceita/recusa proposta | sim |
| POST | `/gambiras/me/chats/{chat}/report` | Gambiras: denuncia conversa | sim |
| POST | `/gambiras/me/chats/{chat}/review` | Gambiras: avaliação | sim |
| GET | `/gambiras/me/favorites` | Gambiras: favoritos | sim |
| POST | `/gambiras/me/favorites/{id}` | Gambiras: liga/desliga favorito | sim |
| GET | `/gambiras/me/listings` | Gambiras: meus anúncios | sim |
| POST | `/gambiras/me/listings` | Gambiras: cria anúncio | sim |
| GET | `/gambiras/me/listings/tradeable` | Gambiras: meus anúncios para oferecer em troca | sim |
| GET | `/gambiras/me/listings/{id}` | Gambiras: meu anúncio | sim |
| PATCH | `/gambiras/me/listings/{id}` | Gambiras: edita | sim |
| POST | `/gambiras/me/listings/{id}/chat` | Gambiras: abre conversa sobre o anúncio | sim |
| POST | `/gambiras/me/listings/{id}/photos` | Gambiras: foto (vira WebP) | sim |
| PUT | `/gambiras/me/listings/{id}/photos/order` | Gambiras: ordem das fotos | sim |
| DELETE | `/gambiras/me/listings/{id}/photos/{photoId}` | Gambiras: apaga foto | sim |
| POST | `/gambiras/me/listings/{id}/{action}` | Gambiras: publish / pause / bump / sold / remove | sim |
| GET | `/gambiras/me/profile` | Gambiras: meu perfil | sim |
| PUT | `/gambiras/me/profile` | Gambiras: cria/atualiza perfil (18+) | sim |
| GET | `/gambiras/og/{id}` | Gambiras: Open Graph | não |
| GET | `/gambiras/search` | Gambiras: busca | não |
| GET | `/gambiras/sellers/{userId}` | Gambiras: perfil público e avaliações | não |
| GET | `/gambiras/{id}` | Gambiras: anúncio (com pontos de encontro) | não |
| POST | `/gambiras/{id}/report` | Gambiras: denúncia de anúncio | não |

## Imóveis

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/imoveis/catalog` | Imóveis: listas (tipos, comodidades, cidades, regiões) | não |
| GET | `/imoveis/home` | Imóveis: capa (destaques, novos, cidades) | não |
| GET | `/imoveis/map` | Imóveis: pontos para o mapa | não |
| GET | `/imoveis/me/advertiser` | Imóveis: meu cadastro de anunciante | sim |
| PUT | `/imoveis/me/advertiser` | Imóveis: salva cadastro de anunciante | sim |
| GET | `/imoveis/me/favorites` | Imóveis: favoritos | sim |
| POST | `/imoveis/me/favorites/{id}` | Imóveis: liga/desliga favorito | sim |
| GET | `/imoveis/me/leads` | Imóveis: contatos recebidos | sim |
| POST | `/imoveis/me/leads/{lead}/read` | Imóveis: marca contato como lido | sim |
| GET | `/imoveis/me/listings` | Imóveis: meus anúncios | sim |
| POST | `/imoveis/me/listings` | Imóveis: cria rascunho | sim |
| DELETE | `/imoveis/me/listings/{id}` | Imóveis: apaga rascunho/recusado | sim |
| GET | `/imoveis/me/listings/{id}` | Imóveis: meu anúncio | sim |
| PATCH | `/imoveis/me/listings/{id}` | Imóveis: edita anúncio | sim |
| POST | `/imoveis/me/listings/{id}/photos` | Imóveis: envia foto (vira WebP) | sim |
| PUT | `/imoveis/me/listings/{id}/photos/order` | Imóveis: ordem das fotos | sim |
| DELETE | `/imoveis/me/listings/{id}/photos/{photoId}` | Imóveis: apaga foto | sim |
| GET | `/imoveis/me/listings/{id}/photos/{photoId}` | Imóveis: estado da foto | sim |
| PATCH | `/imoveis/me/listings/{id}/photos/{photoId}` | Imóveis: legenda/capa | sim |
| POST | `/imoveis/me/listings/{id}/{action}` | Imóveis: submit / pause / renew / close | sim |
| GET | `/imoveis/og/{id}` | Imóveis: Open Graph para robôs | não |
| GET | `/imoveis/search` | Imóveis: busca com filtros, ordenação e facetas | não |
| GET | `/imoveis/{id}` | Imóveis: página do anúncio (410 se vendido/alugado) | não |
| POST | `/imoveis/{id}/leads` | Imóveis: contato com o anunciante | não |
| POST | `/imoveis/{id}/report` | Imóveis: denúncia | não |
| POST | `/imoveis/{id}/whatsapp` | Imóveis: link do WhatsApp (registra clique) | não |

## Infraestrutura

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| POST | `/internal/health/agent` | Relatório do agente da VPS (Bearer HEALTH_AGENT_TOKEN; 404 se não configurado) | não |

## Marceneiros

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/admin/marcenaria` | Indicadores da plataforma (superadmin ou woodwork_admin) | sim |
| GET | `/admin/marcenaria/assinaturas` | Pedidos de plano e assinaturas ativas | sim |
| POST | `/admin/marcenaria/carteiras` | Recarga ou ajuste de carteira (após receber) | sim |
| GET | `/admin/marcenaria/cobrancas` | Regras de cobrança de segundo nível e uso em 30 dias | sim |
| PUT | `/admin/marcenaria/cobrancas/{feature}` | Liga/desliga, quem paga, preço e franquia | sim |
| POST | `/admin/marcenaria/especialidades` | Cria/edita especialidade | sim |
| PUT | `/admin/marcenaria/especialidades/{id}` | Cria/edita especialidade | sim |
| GET | `/admin/marcenaria/fornecedores` | Fornecedores (?status) | sim |
| POST | `/admin/marcenaria/fornecedores/{id}/decidir` | Aprova ou suspende fornecedor | sim |
| GET | `/admin/marcenaria/planos` | Planos | sim |
| POST | `/admin/marcenaria/planos` | Cria/edita plano | sim |
| PUT | `/admin/marcenaria/planos/{id}` | Cria/edita plano | sim |
| GET | `/admin/marcenaria/projetos-digitais` | Projetos digitais publicados/suspensos | sim |
| POST | `/admin/marcenaria/projetos-digitais/{id}/suspender` | Suspende ou libera projeto digital | sim |
| GET | `/admin/marcenaria/prontidao` | Prontidão: configurado x pendente (sem segredos) | sim |
| GET | `/admin/marcenaria/regras` | Regras comerciais (comissão, destaque, IA…) | sim |
| PUT | `/admin/marcenaria/regras` | Salva regras comerciais (auditado) | sim |
| GET | `/admin/marcenaria/seguranca` | Superadmin: trilha de ações sensíveis (filtros acao, de, ate); a consulta é auditada | sim |
| GET | `/admin/marcenaria/suporte` | Superadmin: chamados de suporte de todas as marcenarias | sim |
| GET | `/admin/marcenaria/suporte/{id}` | Superadmin: chamado com mensagens | sim |
| POST | `/admin/marcenaria/suporte/{id}` | Superadmin: responde, muda situação ou prioridade | sim |
| GET | `/admin/marcenaria/uso` | Superadmin: contagens por empresa (usuários, projetos, pedidos, balcão, IA, arquivos privados, suporte, última atividade) | sim |
| GET | `/admin/marcenaria/vitrines` | Vitrines para moderação | sim |
| GET | `/admin/marcenaria/vitrines/{id}` | Detalhe da vitrine (auditado) | sim |
| POST | `/admin/marcenaria/vitrines/{id}/decidir` | Publica, suspende, devolve, verifica, destaca, troca plano | sim |
| PUT | `/admin/marcenaria/vitrines/{id}/modulos` | Exceções de módulos do ERP para uma marcenaria | sim |
| POST | `/admin/marcenaria/vitrines/{id}/plano` | Ativa/renova plano após receber | sim |
| POST | `/admin/marcenaria/vitrines/{id}/plano/cancelar` | Cancela plano (volta ao gratuito) | sim |
| POST | `/internal/whatsapp/customer` | WhatsApp CRM (ADR-098): pedidos, campanhas e anúncios das contas com o telefone; token próprio WHATSAPP_CRM_INTERNAL_TOKEN (404 sem token configurado) | não |
| POST | `/internal/whatsapp/order-status` | WhatsApp CRM (ADR-086): situação de pedido PED- só se o telefone conferir com o do cliente; token próprio WHATSAPP_CRM_INTERNAL_TOKEN (404 sem token configurado) | não |
| POST | `/marceneiro/assistencia/{ticketId}` | Cliente: nota (após resolvido) ou recado | sim |
| POST | `/marceneiro/assistencia/{ticketId}/fotos` | Cliente: foto do problema (até 8) | sim |
| GET | `/marceneiro/assistencia/{ticketId}/fotos/{photo}` | Cliente: foto do próprio chamado | sim |
| POST | `/marceneiro/assistente` | Assistente público: interpreta a descrição por regras (sem IA) e devolve prévia 3D quando as medidas estão completas | não |
| GET | `/marceneiro/avisos` | Caixa de avisos do usuário (unread=1 para só não lidos) | sim |
| POST | `/marceneiro/avisos/lidos` | Marca avisos como lidos (ids ou todos) | sim |
| GET | `/marceneiro/biblioteca` | Modelos paramétricos (esquema de parâmetros), regras padrão do motor e itens da conferência técnica | não |
| GET | `/marceneiro/busca` | Busca de vitrines (q, uf, municipality_id, neighborhood, specialty[], kind, min_rating, max_price_cents, available, lat/lng/radius_km, sort) | não |
| GET | `/marceneiro/carteira` | Carteira do cliente | sim |
| POST | `/marceneiro/carteira/recarga` | Recarga da carteira do cliente | sim |
| GET | `/marceneiro/catalog` | Tipos, móveis, faixas de investimento, papéis da equipe, especialidades e planos ativos | não |
| GET | `/marceneiro/chamadas/config` | Chamadas ligadas? + servidores ICE (TURN temporário) | sim |
| GET | `/marceneiro/contrato/{token}` | Contrato pelo link | não |
| POST | `/marceneiro/contrato/{token}/assinar` | Aceite eletrônico simples do contrato | não |
| GET | `/marceneiro/conversas` | Conversas | sim |
| GET | `/marceneiro/conversas/{id}` | Conversa com mensagens | sim |
| POST | `/marceneiro/conversas/{id}` | Envia mensagem | sim |
| POST | `/marceneiro/conversas/{id}/anexo` | Cliente envia anexo (foto, áudio, vídeo, PDF; multipart file) | sim |
| GET | `/marceneiro/conversas/{id}/anexos/{mid}` | Baixa anexo da conversa (privado) | sim |
| POST | `/marceneiro/conversas/{id}/aprovacoes/{mid}` | Cliente aprova ou recusa alteração | sim |
| POST | `/marceneiro/conversas/{id}/chamada` | Sinalização de chamada (ring/accept/decline/offer/answer/ice/hangup) | sim |
| POST | `/marceneiro/convites/{token}` | Aceita convite para a equipe (e-mail precisa bater) | sim |
| GET | `/marceneiro/destaques` | Destaques (patrocinados), mais bem avaliados e recentes | não |
| GET | `/marceneiro/eu` | Minhas vitrines (com papel e permissões), pedidos em aberto e mensagens não lidas | sim |
| GET | `/marceneiro/fornecedor` | Meu cadastro de fornecedor | sim |
| PUT | `/marceneiro/fornecedor` | Cria/atualiza cadastro (novo fica em análise) | sim |
| GET | `/marceneiro/fornecedor/cotacoes` | Cotações abertas para mim e histórico | sim |
| GET | `/marceneiro/fornecedor/cotacoes/{id}` | Cotação (sem preços da marcenaria) | sim |
| DELETE | `/marceneiro/fornecedor/cotacoes/{id}/resposta` | Retira proposta | sim |
| POST | `/marceneiro/fornecedor/cotacoes/{id}/resposta` | Envia/atualiza proposta item a item | sim |
| GET | `/marceneiro/mercadopago/retorno` | Retorno do OAuth do Mercado Pago (state criptografado; só o dono liga a conta) | não |
| POST | `/marceneiro/mercadopago/webhook` | Webhook do Mercado Pago: grava, valida x-signature e consulta /v1/payments/{id} antes de aprovar (401 se assinatura inválida) | não |
| GET | `/marceneiro/meu-portal` | Portal do cliente: pendências, pedidos (parcelas, fabricação, entregas, contratos, notas, garantia), orçamentos, projetos e visitas | sim |
| GET | `/marceneiro/meus-contratos/{contractId}` | Contrato do cliente (enviado ou aceito) | sim |
| POST | `/marceneiro/meus-contratos/{contractId}/aceite` | Aceite do contrato pela conta (nome, CPF/CNPJ mascarado, IP, hash) | sim |
| GET | `/marceneiro/meus-pedidos` | Meus pedidos de orçamento | sim |
| POST | `/marceneiro/meus-pedidos/{id}/cancelar` | Cancela meu pedido | sim |
| GET | `/marceneiro/meus-projetos` | Meus projetos (cliente; não mostra rascunhos) | sim |
| GET | `/marceneiro/meus-projetos-digitais` | Projetos digitais comprados | sim |
| GET | `/marceneiro/meus-projetos-digitais/{orderId}` | Conteúdo comprado (só pago; primeiro acesso conclui) | sim |
| POST | `/marceneiro/meus-projetos-digitais/{orderId}/arquivos/{fileId}/link` | Gera link assinado de 10 minutos | sim |
| GET | `/marceneiro/meus-projetos/{id}` | Projeto do cliente com o resultado do motor (preliminar até validação) | sim |
| GET | `/marceneiro/meus-projetos/{id}/orcamentos` | Orçamentos enviados de um projeto do cliente | sim |
| GET | `/marceneiro/minhas-compras` | Minhas compras | sim |
| GET | `/marceneiro/minhas-compras/{orderId}` | Compra com situação, pagamento, garantia e avaliação | sim |
| GET | `/marceneiro/minhas-compras/{orderId}/assistencia` | Cliente: garantia e chamados do pedido | sim |
| POST | `/marceneiro/minhas-compras/{orderId}/assistencia` | Cliente: pede assistência | sim |
| GET | `/marceneiro/minhas-compras/{orderId}/manual` | Manual de montagem e cuidados (pedido pronto) | sim |
| POST | `/marceneiro/minhas-compras/{orderId}/montagem` | Cliente pede horário de montagem (pedido pronto) | sim |
| POST | `/marceneiro/minhas-compras/{orderId}/pagar` | Abre o checkout do Mercado Pago (se ligado) e devolve a URL | sim |
| GET | `/marceneiro/minhas-visitas` | Minhas visitas | sim |
| POST | `/marceneiro/minhas-visitas/{id}/cancelar` | Cancela minha visita | sim |
| GET | `/marceneiro/notificacoes` | Preferência de avisos por WhatsApp | sim |
| PUT | `/marceneiro/notificacoes` | Aceita (telefone, assuntos) ou sai (apaga o número) | sim |
| GET | `/marceneiro/orcamentos/{quoteId}` | Orçamento para o cliente (sem margem/comissão detalhadas) | sim |
| POST | `/marceneiro/orcamentos/{quoteId}/aceitar` | Aceita o orçamento (endereço + termos) e cria o pedido | sim |
| POST | `/marceneiro/orcamentos/{quoteId}/recusar` | Recusa o orçamento | sim |
| GET | `/marceneiro/painel/{workshop}` | Vitrine pública (dados legais mascarados; checkout desligado até a fase 4) | sim |
| PUT | `/marceneiro/painel/{workshop}` | Edita vitrine (workshop.edit) | sim |
| PUT | `/marceneiro/painel/{workshop}/agenda` | Horários semanais para visita | sim |
| GET | `/marceneiro/painel/{workshop}/assistencia` | Chamados de assistência | sim |
| POST | `/marceneiro/painel/{workshop}/assistencia` | Abre chamado pelo painel | sim |
| GET | `/marceneiro/painel/{workshop}/assistencia/{id}` | Chamado: garantia, peças, custos, visitas, fotos e histórico | sim |
| PUT | `/marceneiro/painel/{workshop}/assistencia/{id}` | Situação, prioridade, garantia, peças, responsável, anotação | sim |
| POST | `/marceneiro/painel/{workshop}/assistencia/{id}/cobrar` | Fora da garantia: lança conta a receber do cliente (finance.manage) | sim |
| PUT | `/marceneiro/painel/{workshop}/assistencia/{id}/custos` | Custos (peça sem preço ou sem custo/hora = incompleto) | sim |
| GET | `/marceneiro/painel/{workshop}/assistencia/{id}/especificacao` | Especificação original: projeto, materiais, ferragens, peças com chapa/lote | sim |
| POST | `/marceneiro/painel/{workshop}/assistencia/{id}/fotos` | Foto do chamado | sim |
| POST | `/marceneiro/painel/{workshop}/assistencia/{id}/reposicao` | Ordem de produção de reposição RP- | sim |
| POST | `/marceneiro/painel/{workshop}/assistencia/{id}/visita` | Agenda visita técnica na agenda de entregas | sim |
| GET | `/marceneiro/painel/{workshop}/assistente` | Ferramentas permitidas, exemplos, Gemini conectado e histórico | sim |
| POST | `/marceneiro/painel/{workshop}/assistente` | Pergunta (rules ou ai): uma ferramenta fechada, só leitura, com a permissão de quem pergunta; auditado | sim |
| GET | `/marceneiro/painel/{workshop}/automacoes` | Avisos automáticos e antecedências (workshop.edit) | sim |
| PUT | `/marceneiro/painel/{workshop}/automacoes` | Liga/desliga avisos e antecedências | sim |
| GET | `/marceneiro/painel/{workshop}/avaliacoes` | Avaliações | sim |
| POST | `/marceneiro/painel/{workshop}/avaliacoes/{id}/resposta` | Responde avaliação | sim |
| POST | `/marceneiro/painel/{workshop}/carteira/recarga` | Recarga da carteira pelo Mercado Pago da plataforma | sim |
| GET | `/marceneiro/painel/{workshop}/catalogo/ferragens` | Ferragens (central + próprias) e chaves do motor | sim |
| POST | `/marceneiro/painel/{workshop}/catalogo/ferragens` | Cria/edita ferragem própria ligada a uma chave do motor | sim |
| PUT | `/marceneiro/painel/{workshop}/catalogo/ferragens/{id}` | Cria/edita ferragem própria ligada a uma chave do motor | sim |
| GET | `/marceneiro/painel/{workshop}/catalogo/materiais` | Chapas e fitas (central + próprias) com o preço da marcenaria | sim |
| POST | `/marceneiro/painel/{workshop}/catalogo/materiais` | Cria/edita chapa ou fita própria (catalog.manage) | sim |
| PUT | `/marceneiro/painel/{workshop}/catalogo/materiais/{id}` | Cria/edita chapa ou fita própria (catalog.manage) | sim |
| PUT | `/marceneiro/painel/{workshop}/catalogo/materiais/{id}/preco` | Preço da marcenaria para um material (auditado) | sim |
| GET | `/marceneiro/painel/{workshop}/clientes` | Clientes (CRM) | sim |
| POST | `/marceneiro/painel/{workshop}/clientes` | Cria/edita cliente | sim |
| PUT | `/marceneiro/painel/{workshop}/clientes/{id}` | Cria/edita cliente | sim |
| DELETE | `/marceneiro/painel/{workshop}/comentarios/{comment}` | Apaga o próprio comentário em até 15 minutos | sim |
| GET | `/marceneiro/painel/{workshop}/comentarios/{type}/{id}` | Comentários internos (project, order, production_order) | sim |
| POST | `/marceneiro/painel/{workshop}/comentarios/{type}/{id}` | Novo comentário (@Nome avisa a pessoa) | sim |
| GET | `/marceneiro/painel/{workshop}/compras/fornecedores` | Fornecedores privados da marcenaria | sim |
| POST | `/marceneiro/painel/{workshop}/compras/fornecedores` | Novo fornecedor (CPF/CNPJ validado, criptografado) | sim |
| PUT | `/marceneiro/painel/{workshop}/compras/fornecedores/{id}` | Edita fornecedor | sim |
| POST | `/marceneiro/painel/{workshop}/compras/nfe` | Lê o XML da NF-e (sem DTD/entidades) e sugere fornecedor e itens; não grava nada | sim |
| GET | `/marceneiro/painel/{workshop}/compras/pedidos` | Pedidos de compra | sim |
| POST | `/marceneiro/painel/{workshop}/compras/pedidos` | Novo pedido (rascunho) | sim |
| GET | `/marceneiro/painel/{workshop}/compras/pedidos/{id}` | Pedido com itens e recebimentos | sim |
| PUT | `/marceneiro/painel/{workshop}/compras/pedidos/{id}` | Edita rascunho | sim |
| POST | `/marceneiro/painel/{workshop}/compras/pedidos/{id}/{action}` | enviar-aprovacao, aprovar, recusar, enviado ou cancelar | sim |
| GET | `/marceneiro/painel/{workshop}/compras/precos` | Histórico de preços de compra do item | sim |
| GET | `/marceneiro/painel/{workshop}/compras/recebimentos` | Recebimentos | sim |
| POST | `/marceneiro/painel/{workshop}/compras/recebimentos` | Recebe mercadoria (estoque, custo médio, chapas, contas a pagar, avaliação) | sim |
| POST | `/marceneiro/painel/{workshop}/compras/recebimentos/{id}/devolver` | Devolução ao fornecedor (baixa e crédito a receber) | sim |
| GET | `/marceneiro/painel/{workshop}/compras/sugestoes` | Sugestão de compra (abaixo do mínimo ou comprometido) | sim |
| POST | `/marceneiro/painel/{workshop}/compras/sugestoes/pedidos` | Gera rascunhos de pedido por fornecedor | sim |
| GET | `/marceneiro/painel/{workshop}/consumo` | Consumo do mês e carteira da marcenaria | sim |
| GET | `/marceneiro/painel/{workshop}/contratos` | Contratos | sim |
| POST | `/marceneiro/painel/{workshop}/contratos` | Gera contrato do modelo + proposta/pedido | sim |
| GET | `/marceneiro/painel/{workshop}/contratos/modelos` | Modelos de contrato (cria os 7 iniciais) | sim |
| POST | `/marceneiro/painel/{workshop}/contratos/modelos` | Novo modelo | sim |
| PUT | `/marceneiro/painel/{workshop}/contratos/modelos/{id}` | Edita modelo (texto novo = nova versão, revisão pendente) | sim |
| POST | `/marceneiro/painel/{workshop}/contratos/modelos/{id}/revisado` | Registra quem revisou juridicamente a versão | sim |
| PUT | `/marceneiro/painel/{workshop}/contratos/{id}` | Edita texto (só rascunho) | sim |
| POST | `/marceneiro/painel/{workshop}/contratos/{id}/cancelar` | Cancela contrato | sim |
| POST | `/marceneiro/painel/{workshop}/contratos/{id}/enviar` | Envia para aceite (link) | sim |
| GET | `/marceneiro/painel/{workshop}/conversas` | Conversas | sim |
| GET | `/marceneiro/painel/{workshop}/conversas/{id}` | Conversa com mensagens | sim |
| POST | `/marceneiro/painel/{workshop}/conversas/{id}` | Envia mensagem | sim |
| POST | `/marceneiro/painel/{workshop}/conversas/{id}/anexo` | Marcenaria envia anexo | sim |
| GET | `/marceneiro/painel/{workshop}/conversas/{id}/anexos/{mid}` | Marcenaria baixa anexo | sim |
| POST | `/marceneiro/painel/{workshop}/conversas/{id}/aprovacao` | Pede aprovação formal de alteração | sim |
| POST | `/marceneiro/painel/{workshop}/conversas/{id}/chamada` | Sinalização de chamada (lado da marcenaria) | sim |
| GET | `/marceneiro/painel/{workshop}/cotacoes` | Cotações da marcenaria | sim |
| POST | `/marceneiro/painel/{workshop}/cotacoes` | Nova cotação (da lista de materiais ou itens avulsos) | sim |
| GET | `/marceneiro/painel/{workshop}/cotacoes/{id}` | Cotação com comparação | sim |
| POST | `/marceneiro/painel/{workshop}/cotacoes/{id}/cancelar` | Cancela cotação aberta | sim |
| POST | `/marceneiro/painel/{workshop}/cotacoes/{id}/escolher` | Escolhe fornecedor e lança conta a pagar | sim |
| POST | `/marceneiro/painel/{workshop}/cotacoes/{id}/receber` | Recebimento: entrada no estoque | sim |
| GET | `/marceneiro/painel/{workshop}/crm/atividades` | Atividades de um negócio ou cliente | sim |
| POST | `/marceneiro/painel/{workshop}/crm/atividades` | Registra ou agenda atividade | sim |
| POST | `/marceneiro/painel/{workshop}/crm/atividades/{id}/feita` | Marca atividade como feita | sim |
| GET | `/marceneiro/painel/{workshop}/crm/clientes/{id}` | Ficha 360° do cliente | sim |
| GET | `/marceneiro/painel/{workshop}/crm/funis` | Funis do CRM (cria o padrão com 12 etapas no primeiro uso) | sim |
| POST | `/marceneiro/painel/{workshop}/crm/funis` | Novo funil | sim |
| PUT | `/marceneiro/painel/{workshop}/crm/funis/{id}` | Renomeia funil e edita etapas | sim |
| GET | `/marceneiro/painel/{workshop}/crm/funis/{pipeline}/quadro` | Quadro Kanban com negócios por etapa | sim |
| POST | `/marceneiro/painel/{workshop}/crm/importar-pedidos` | Traz pedidos de orçamento do marketplace para o funil | sim |
| POST | `/marceneiro/painel/{workshop}/crm/negocios` | Novo negócio | sim |
| PUT | `/marceneiro/painel/{workshop}/crm/negocios/{id}` | Edita negócio | sim |
| POST | `/marceneiro/painel/{workshop}/crm/negocios/{id}/mover` | Move de etapa (perdido exige motivo) | sim |
| GET | `/marceneiro/painel/{workshop}/entregas` | Agenda (gestão vê tudo; montador/motorista só os seus) | sim |
| POST | `/marceneiro/painel/{workshop}/entregas` | Agenda entrega/montagem de um pedido, com volumes VOL- | sim |
| POST | `/marceneiro/painel/{workshop}/entregas/equipes` | Nova equipe (pessoas precisam ser da marcenaria) | sim |
| PUT | `/marceneiro/painel/{workshop}/entregas/equipes/{id}` | Edita equipe | sim |
| GET | `/marceneiro/painel/{workshop}/entregas/fotos/{photo}` | Foto privada (autenticada) | sim |
| GET | `/marceneiro/painel/{workshop}/entregas/meta` | Tipos, situações, veículos, equipes, pessoas e centros de trabalho | sim |
| POST | `/marceneiro/painel/{workshop}/entregas/ocorrencias/{occ}/resolver` | Resolve ocorrência | sim |
| GET | `/marceneiro/painel/{workshop}/entregas/roteiro` | Sugere ordem de visita do dia | sim |
| POST | `/marceneiro/painel/{workshop}/entregas/roteiro` | Sugere ou aplica (apply) o roteiro do dia a partir da marcenaria | sim |
| POST | `/marceneiro/painel/{workshop}/entregas/veiculos` | Novo veículo (logistics.manage) | sim |
| PUT | `/marceneiro/painel/{workshop}/entregas/veiculos/{id}` | Edita veículo | sim |
| GET | `/marceneiro/painel/{workshop}/entregas/{id}` | Trabalho completo para o montador (endereço, manual, peças, ferragens, checklists, ocorrências, fotos, termo) | sim |
| PUT | `/marceneiro/painel/{workshop}/entregas/{id}` | Remarca, troca equipe/veículo, coordenadas e instruções | sim |
| PUT | `/marceneiro/painel/{workshop}/entregas/{id}/checklist` | Marca item do checklist de carregamento ou ferramentas | sim |
| POST | `/marceneiro/painel/{workshop}/entregas/{id}/fotos` | Foto privada (entrega, montado, avaria, local, assinatura) | sim |
| POST | `/marceneiro/painel/{workshop}/entregas/{id}/ocorrencias` | Ocorrência (peça pedida abre chamado de assistência) | sim |
| POST | `/marceneiro/painel/{workshop}/entregas/{id}/volumes` | Novo volume (peças PC- do pedido) | sim |
| POST | `/marceneiro/painel/{workshop}/entregas/{id}/volumes/ler` | Leitura da etiqueta: carregado (antes de sair) ou entregue | sim |
| POST | `/marceneiro/painel/{workshop}/entregas/{id}/{action}` | load, depart, arrive, complete (termo + hash), fail ou cancel; pedido acompanha | sim |
| GET | `/marceneiro/painel/{workshop}/equipe` | Equipe | sim |
| POST | `/marceneiro/painel/{workshop}/equipe` | Convite (link de 7 dias) | sim |
| DELETE | `/marceneiro/painel/{workshop}/equipe/{id}` | Remove da equipe | sim |
| PUT | `/marceneiro/painel/{workshop}/equipe/{id}` | Muda papel | sim |
| POST | `/marceneiro/painel/{workshop}/erp/depositos` | Novo depósito | sim |
| PUT | `/marceneiro/painel/{workshop}/erp/depositos/{id}` | Edita depósito | sim |
| PUT | `/marceneiro/painel/{workshop}/erp/equipe/{memberId}/acesso` | Define perfil e filiais de um membro (members.manage; não vale para o dono nem para si mesmo) | sim |
| GET | `/marceneiro/painel/{workshop}/erp/filiais` | Filiais e depósitos | sim |
| POST | `/marceneiro/painel/{workshop}/erp/filiais` | Nova filial (branches.manage; segunda filial exige módulo multi_branch se o controle estiver ligado) | sim |
| PUT | `/marceneiro/painel/{workshop}/erp/filiais/{id}` | Edita filial (matriz não pode ser desativada) | sim |
| GET | `/marceneiro/painel/{workshop}/erp/indicadores` | Painel executivo (dashboard.view). Filtros from, to, channel, branch_id, seller_user_id; format=csv. Custos só com costs.view; financeiro só com finance.view | sim |
| GET | `/marceneiro/painel/{workshop}/erp/meta` | ERP: módulos liberados, canais, grupos de permissão, filiais | sim |
| GET | `/marceneiro/painel/{workshop}/erp/perfis` | Perfis de acesso | sim |
| POST | `/marceneiro/painel/{workshop}/erp/perfis` | Novo perfil (profiles.manage; só permissões que quem cria possui) | sim |
| DELETE | `/marceneiro/painel/{workshop}/erp/perfis/{id}` | Apaga perfil (membros voltam ao papel) | sim |
| PUT | `/marceneiro/painel/{workshop}/erp/perfis/{id}` | Edita perfil | sim |
| GET | `/marceneiro/painel/{workshop}/estoque` | Estoque controlado | sim |
| GET | `/marceneiro/painel/{workshop}/estoque-erp/chapas` | Chapas individuais com filtros e resumo por material | sim |
| POST | `/marceneiro/painel/{workshop}/estoque-erp/chapas` | Entrada de chapas (uma por unidade, código CH-) | sim |
| POST | `/marceneiro/painel/{workshop}/estoque-erp/chapas/reservar` | Reserva chapas para um projeto (exclusiva; 409 se de outro projeto, 422 se faltar) | sim |
| POST | `/marceneiro/painel/{workshop}/estoque-erp/chapas/{id}/liberar` | Libera a reserva | sim |
| POST | `/marceneiro/painel/{workshop}/estoque-erp/chapas/{id}/situacao` | Avaria, descarte ou recuperação (baixa/volta ao estoque) | sim |
| GET | `/marceneiro/painel/{workshop}/estoque-erp/historico/{type}/{id}` | Histórico da chapa ou sobra (type chapa/sobra) | sim |
| GET | `/marceneiro/painel/{workshop}/estoque-erp/inventarios` | Contagens de inventário | sim |
| POST | `/marceneiro/painel/{workshop}/estoque-erp/inventarios` | Abre contagem (foto do saldo) | sim |
| GET | `/marceneiro/painel/{workshop}/estoque-erp/inventarios/{id}` | Itens da contagem com diferenças | sim |
| PUT | `/marceneiro/painel/{workshop}/estoque-erp/inventarios/{id}` | Grava quantidades contadas | sim |
| POST | `/marceneiro/painel/{workshop}/estoque-erp/inventarios/{id}/fechar` | Fecha e ajusta o que diferiu (stock.adjust) | sim |
| POST | `/marceneiro/painel/{workshop}/estoque-erp/projetos/{project}/corte-concluido` | Consome as chapas em corte do projeto | sim |
| GET | `/marceneiro/painel/{workshop}/estoque-erp/sobras` | Sobras (custo e economia só com costs.view) | sim |
| PUT | `/marceneiro/painel/{workshop}/estoque-erp/sobras/{id}` | Condição, local, anúncio e preço (preço exige prices.edit) | sim |
| POST | `/marceneiro/painel/{workshop}/estoque-erp/sobras/{id}/descartar` | Descarta a sobra com motivo | sim |
| POST | `/marceneiro/painel/{workshop}/estoque-erp/transferir` | Transfere chapas ou sobras entre depósitos | sim |
| POST | `/marceneiro/painel/{workshop}/estoque/movimentos` | Entrada, saída ou ajuste | sim |
| PUT | `/marceneiro/painel/{workshop}/estoque/{id}` | Mínimo e local do item | sim |
| GET | `/marceneiro/painel/{workshop}/financeiro` | Contas a pagar e receber | sim |
| POST | `/marceneiro/painel/{workshop}/financeiro` | Novo lançamento | sim |
| GET | `/marceneiro/painel/{workshop}/financeiro-erp/cadastros` | Plano de contas, centros, contas com saldo e recorrências (gera os títulos recorrentes) | sim |
| POST | `/marceneiro/painel/{workshop}/financeiro-erp/centros-de-custo` | Novo centro de custo | sim |
| PUT | `/marceneiro/painel/{workshop}/financeiro-erp/centros-de-custo/{id}` | Edita centro de custo | sim |
| GET | `/marceneiro/painel/{workshop}/financeiro-erp/comissoes` | Vendas por vendedor no período | sim |
| POST | `/marceneiro/painel/{workshop}/financeiro-erp/comissoes` | Gera contas a pagar de comissão | sim |
| POST | `/marceneiro/painel/{workshop}/financeiro-erp/conciliacao/importar` | Importa OFX, CSV ou relatório de dinheiro liberado do Mercado Pago (sem duplicar) | sim |
| POST | `/marceneiro/painel/{workshop}/financeiro-erp/conciliacao/linhas/{id}` | Concilia, lança, transfere, ignora ou restaura a linha | sim |
| POST | `/marceneiro/painel/{workshop}/financeiro-erp/contas` | Nova conta (banco, caixa, carteira, Mercado Pago) | sim |
| PUT | `/marceneiro/painel/{workshop}/financeiro-erp/contas/{id}` | Edita conta | sim |
| GET | `/marceneiro/painel/{workshop}/financeiro-erp/contas/{id}/conciliacao` | Linhas do extrato com sugestões | sim |
| GET | `/marceneiro/painel/{workshop}/financeiro-erp/contas/{id}/extrato` | Movimentos e saldo da conta no período | sim |
| GET | `/marceneiro/painel/{workshop}/financeiro-erp/contas/{id}/importacoes` | Extratos importados | sim |
| PUT | `/marceneiro/painel/{workshop}/financeiro-erp/custeio/configuracoes` | Preço do kWh e despesas indiretas (%) | sim |
| GET | `/marceneiro/painel/{workshop}/financeiro-erp/custeio/projetos/{project}` | Custo previsto × realizado do projeto, margem e markup | sim |
| GET | `/marceneiro/painel/{workshop}/financeiro-erp/custeio/rentabilidade` | Rentabilidade por tipo de móvel, modalidade e material | sim |
| GET | `/marceneiro/painel/{workshop}/financeiro-erp/dre` | DRE gerencial por competência ou caixa | sim |
| GET | `/marceneiro/painel/{workshop}/financeiro-erp/fluxo` | Fluxo mensal realizado × previsto e projeção diária de saldo | sim |
| GET | `/marceneiro/painel/{workshop}/financeiro-erp/inadimplencia` | Inadimplência por idade e por cliente | sim |
| POST | `/marceneiro/painel/{workshop}/financeiro-erp/plano-de-contas` | Nova conta do plano | sim |
| PUT | `/marceneiro/painel/{workshop}/financeiro-erp/plano-de-contas/{id}` | Edita/ativa conta do plano | sim |
| POST | `/marceneiro/painel/{workshop}/financeiro-erp/recorrencias` | Nova recorrência | sim |
| PUT | `/marceneiro/painel/{workshop}/financeiro-erp/recorrencias/{id}` | Edita/encerra recorrência | sim |
| POST | `/marceneiro/painel/{workshop}/financeiro-erp/renegociacoes` | Renegocia títulos em aberto em novas parcelas | sim |
| GET | `/marceneiro/painel/{workshop}/financeiro-erp/titulos` | Títulos com situação, totais e filtros | sim |
| POST | `/marceneiro/painel/{workshop}/financeiro-erp/titulos` | Novo título (com parcelas) | sim |
| PUT | `/marceneiro/painel/{workshop}/financeiro-erp/titulos/{id}` | Edita título sem baixa ou só a classificação | sim |
| POST | `/marceneiro/painel/{workshop}/financeiro-erp/titulos/{id}/baixar` | Baixa total ou parcial com juros/desconto | sim |
| POST | `/marceneiro/painel/{workshop}/financeiro-erp/titulos/{id}/cancelar` | Cancela título sem baixa | sim |
| POST | `/marceneiro/painel/{workshop}/financeiro-erp/titulos/{id}/estornar` | Estorno por movimento oposto | sim |
| POST | `/marceneiro/painel/{workshop}/financeiro-erp/transferencias` | Transferência entre contas | sim |
| GET | `/marceneiro/painel/{workshop}/financeiro/fluxo` | Fluxo de caixa mensal | sim |
| PUT | `/marceneiro/painel/{workshop}/financeiro/{id}` | Atualiza lançamento manual (pago, cancelado) | sim |
| GET | `/marceneiro/painel/{workshop}/fiscal` | Configuração fiscal (sem segredos), regras e pré-notas; disponibilidade do módulo | sim |
| POST | `/marceneiro/painel/{workshop}/fiscal/certificado` | Certificado A1 (.pfx + senha), guardado criptografado | sim |
| PUT | `/marceneiro/painel/{workshop}/fiscal/configuracoes` | Regime, séries, CSC (criptografado), contador; ligar exige módulo homologado | sim |
| POST | `/marceneiro/painel/{workshop}/fiscal/pre-notas` | Monta e confere pré-nota de pedido ou venda (não emite) | sim |
| POST | `/marceneiro/painel/{workshop}/fiscal/pre-notas/{id}/emitir` | Emissão — responde 503 fiscal_disabled até a homologação | sim |
| POST | `/marceneiro/painel/{workshop}/fiscal/regras` | Nova regra fiscal do contador | sim |
| POST | `/marceneiro/painel/{workshop}/fiscal/regras/{id}` | Nova versão da regra | sim |
| GET | `/marceneiro/painel/{workshop}/fornecedores` | Diretório de fornecedores ativos (?kind&uf&todos) | sim |
| GET | `/marceneiro/painel/{workshop}/garantias` | Garantias | sim |
| PUT | `/marceneiro/painel/{workshop}/garantias/{id}` | Status da garantia | sim |
| POST | `/marceneiro/painel/{workshop}/imagem` | Logo ou capa (WebP) | sim |
| GET | `/marceneiro/painel/{workshop}/manutencoes` | Manutenções | sim |
| POST | `/marceneiro/painel/{workshop}/manutencoes` | Agenda preventiva ou registra corretiva (pode parar a máquina) | sim |
| POST | `/marceneiro/painel/{workshop}/manutencoes/{id}/concluir` | Conclui ou cancela; libera a máquina | sim |
| GET | `/marceneiro/painel/{workshop}/maquinas` | Máquinas com uso, preventiva e energia estimada | sim |
| POST | `/marceneiro/painel/{workshop}/maquinas` | Nova máquina ou estação | sim |
| PUT | `/marceneiro/painel/{workshop}/maquinas/{id}` | Edita máquina | sim |
| GET | `/marceneiro/painel/{workshop}/maquinas/{id}/historico` | Uso (etapas apontadas) e manutenções | sim |
| DELETE | `/marceneiro/painel/{workshop}/midia/{mediaId}` | Remove mídia | sim |
| GET | `/marceneiro/painel/{workshop}/mrp` | MRP: necessidade bruta/líquida, data ideal de compra, atrasos | sim |
| POST | `/marceneiro/painel/{workshop}/mrp/compras` | Rascunhos de pedido de compra a partir das faltas | sim |
| POST | `/marceneiro/painel/{workshop}/mrp/reservas` | Reserva chapas livres para o projeto | sim |
| POST | `/marceneiro/painel/{workshop}/orcamentos/{quoteId}/enviar` | Envia ao cliente (exige validação técnica da versão atual) | sim |
| POST | `/marceneiro/painel/{workshop}/pagamentos/conectar` | URL de autorização OAuth (só o dono) | sim |
| DELETE | `/marceneiro/painel/{workshop}/pagamentos/conta` | Desliga a conta Mercado Pago | sim |
| GET | `/marceneiro/painel/{workshop}/pcp/capacidade` | Carga por dia: máquinas (% da capacidade) e pessoas (minutos) | sim |
| GET | `/marceneiro/painel/{workshop}/pcp/config` | Etapas configuradas (cria as 16 padrão no 1º uso), expediente e catálogos | sim |
| PUT | `/marceneiro/painel/{workshop}/pcp/config/calendario` | Dias úteis, início do expediente e jornada padrão | sim |
| POST | `/marceneiro/painel/{workshop}/pcp/config/etapas` | Nova etapa de fabricação | sim |
| PUT | `/marceneiro/painel/{workshop}/pcp/config/etapas/{id}` | Edita etapa (tempo, máquina, checklist, inspeção) | sim |
| GET | `/marceneiro/painel/{workshop}/pcp/etapas` | Etapas por período, máquina, pessoa e situação | sim |
| PUT | `/marceneiro/painel/{workshop}/pcp/etapas/{id}` | Responsável, máquina, tempo, datas, dependências, notas | sim |
| PUT | `/marceneiro/painel/{workshop}/pcp/etapas/{id}/checklist` | Marca item do checklist | sim |
| POST | `/marceneiro/painel/{workshop}/pcp/etapas/{id}/fotos` | Foto da etapa (disco privado) | sim |
| POST | `/marceneiro/painel/{workshop}/pcp/etapas/{id}/{action}` | iniciar, pausar, retomar, concluir, reabrir ou dispensar | sim |
| GET | `/marceneiro/painel/{workshop}/pcp/fotos/{id}` | Foto da produção (autenticada) | sim |
| GET | `/marceneiro/painel/{workshop}/pcp/ordens` | Lista de prioridades das ordens de produção | sim |
| GET | `/marceneiro/painel/{workshop}/pcp/ordens/{id}` | Ordem com etapas, peças, inspeções, não conformidades e mão de obra | sim |
| PUT | `/marceneiro/painel/{workshop}/pcp/ordens/{id}` | Prioridade, prazo e datas | sim |
| POST | `/marceneiro/painel/{workshop}/pcp/ordens/{id}/etapas` | Adiciona etapa à ordem | sim |
| POST | `/marceneiro/painel/{workshop}/pcp/ordens/{id}/gerar-etapas` | Cria as etapas (sequenciais) e as peças rastreáveis | sim |
| POST | `/marceneiro/painel/{workshop}/pcp/ordens/{id}/liberar` | Libera a fabricação (exige validação técnica do projeto) | sim |
| GET | `/marceneiro/painel/{workshop}/pcp/ordens/{id}/pecas` | Peças com código PC- e QR (etiquetas) | sim |
| POST | `/marceneiro/painel/{workshop}/pcp/ordens/{id}/pecas/gerar` | Cria as peças do plano de corte final que faltam | sim |
| POST | `/marceneiro/painel/{workshop}/pcp/programar` | Programação por capacidade finita (prévia ou grava as datas) | sim |
| POST | `/marceneiro/painel/{workshop}/pcp/rastreio/ler` | Leitura do QR: registra o passo da peça (uma vez por passo) | sim |
| GET | `/marceneiro/painel/{workshop}/pcp/rastreio/{code}` | Histórico da peça: chapa de origem → passos → pedido | sim |
| GET | `/marceneiro/painel/{workshop}/pdv/caixas` | Caixas e turno aberto de cada um | sim |
| POST | `/marceneiro/painel/{workshop}/pdv/caixas` | Novo caixa (branches.manage; segundo caixa exige módulo multi_cash se o controle estiver ligado) | sim |
| PUT | `/marceneiro/painel/{workshop}/pdv/caixas/{id}` | Edita caixa | sim |
| POST | `/marceneiro/painel/{workshop}/pdv/caixas/{id}/abrir` | Abre turno (cash.operate) | sim |
| GET | `/marceneiro/painel/{workshop}/pdv/catalogo` | PDV: catálogo para guardar no aparelho (produtos, tabelas, materiais, sobras, configurações, formas de pagamento, caixas, vendedores) | sim |
| GET | `/marceneiro/painel/{workshop}/pdv/clientes` | PDV: busca de cliente por nome ou telefone | sim |
| POST | `/marceneiro/painel/{workshop}/pdv/clientes` | PDV: cadastro rápido de cliente | sim |
| GET | `/marceneiro/painel/{workshop}/pdv/clientes/{id}/credito` | Saldo de crédito do cliente | sim |
| POST | `/marceneiro/painel/{workshop}/pdv/cobrancas` | Gera cobrança Pix QR ou Point no Mercado Pago (API de Orders; desligado por MARCENARIA_POS_MP_ENABLED) | sim |
| GET | `/marceneiro/painel/{workshop}/pdv/cobrancas/pendentes` | Cobranças pagas sem venda (para estornar) | sim |
| GET | `/marceneiro/painel/{workshop}/pdv/cobrancas/{id}` | Estado da cobrança (check=1 consulta a API, no máximo a cada 10 s) | sim |
| POST | `/marceneiro/painel/{workshop}/pdv/cobrancas/{id}/cancelar` | Cancela cobrança pendente ou estorna paga sem venda | sim |
| GET | `/marceneiro/painel/{workshop}/pdv/codigo` | PDV: busca por código (SKU, EAN, etiqueta de balança, QR mc:p/mc:o) | sim |
| PUT | `/marceneiro/painel/{workshop}/pdv/configuracoes` | Configurações do PDV (limite de desconto, corte, fita, balança, cupom) | sim |
| GET | `/marceneiro/painel/{workshop}/pdv/cortes` | Fila de corte do balcão | sim |
| POST | `/marceneiro/painel/{workshop}/pdv/cortes/{id}/feito` | Marca peça como cortada | sim |
| GET | `/marceneiro/painel/{workshop}/pdv/maquininhas` | Maquininhas Point da conta Mercado Pago | sim |
| POST | `/marceneiro/painel/{workshop}/pdv/maquininhas/modo-pdv` | Coloca a maquininha no modo PDV | sim |
| GET | `/marceneiro/painel/{workshop}/pdv/produtos` | Produtos (custo só com costs.view) | sim |
| POST | `/marceneiro/painel/{workshop}/pdv/produtos` | Novo produto (products.manage; preço exige prices.edit) | sim |
| POST | `/marceneiro/painel/{workshop}/pdv/produtos/importar` | Importa CSV (sku;nome;preco;unidade;codigo_barras;categoria;custo;tipo) | sim |
| PUT | `/marceneiro/painel/{workshop}/pdv/produtos/{id}` | Edita produto | sim |
| POST | `/marceneiro/painel/{workshop}/pdv/sincronizar` | Envia até 50 vendas feitas sem internet (só dinheiro/maquininha); resultado e avisos por venda | sim |
| POST | `/marceneiro/painel/{workshop}/pdv/tabelas` | Nova tabela de preço | sim |
| PUT | `/marceneiro/painel/{workshop}/pdv/tabelas/{id}` | Edita tabela de preço | sim |
| PUT | `/marceneiro/painel/{workshop}/pdv/tabelas/{id}/precos` | Preços da tabela (prices.edit; null volta ao preço do produto) | sim |
| GET | `/marceneiro/painel/{workshop}/pdv/turnos` | Turnos e relatório por operador e caixa (cash.close ou finance.view) | sim |
| GET | `/marceneiro/painel/{workshop}/pdv/turnos/{id}` | Turno com movimentos | sim |
| POST | `/marceneiro/painel/{workshop}/pdv/turnos/{id}/fechar` | Fecha turno com contagem por cédula; diferença exige justificativa | sim |
| POST | `/marceneiro/painel/{workshop}/pdv/turnos/{id}/movimento` | Suprimento, sangria ou transferência (motivo obrigatório para sangria e transferência) | sim |
| GET | `/marceneiro/painel/{workshop}/pdv/vales/{code}` | Saldo e validade do vale-compra | sim |
| GET | `/marceneiro/painel/{workshop}/pdv/vendas` | Vendas do balcão (quem só vende vê as próprias) | sim |
| POST | `/marceneiro/painel/{workshop}/pdv/vendas` | Fecha venda (idempotente por client_uuid; servidor recalcula preços e totais) | sim |
| POST | `/marceneiro/painel/{workshop}/pdv/vendas/suspender` | Suspende venda para retomar depois | sim |
| DELETE | `/marceneiro/painel/{workshop}/pdv/vendas/{id}` | Descarta venda suspensa | sim |
| GET | `/marceneiro/painel/{workshop}/pdv/vendas/{id}` | Venda com itens, pagamentos e dados do cupom (sem valor fiscal) | sim |
| POST | `/marceneiro/painel/{workshop}/pdv/vendas/{id}/cancelar` | Cancela venda (pos.cancel; devolve estoque, caixa e financeiro) | sim |
| POST | `/marceneiro/painel/{workshop}/pdv/vendas/{id}/devolver` | Troca/devolução parcial em dinheiro, crédito do cliente ou vale-compra | sim |
| POST | `/marceneiro/painel/{workshop}/pdv/vendas/{id}/email` | Envia o cupom (sem valor fiscal) por e-mail | sim |
| GET | `/marceneiro/painel/{workshop}/pedidos` | Pedidos recebidos (funil) | sim |
| POST | `/marceneiro/painel/{workshop}/pedidos/{id}/situacao` | Muda situação do pedido | sim |
| GET | `/marceneiro/painel/{workshop}/pessoas` | Colaboradores (people.view) com horas pendentes e alertas de validade | sim |
| POST | `/marceneiro/painel/{workshop}/pessoas` | Novo colaborador (people.manage) | sim |
| POST | `/marceneiro/painel/{workshop}/pessoas/bonificacoes/{bonus}/cancelar` | Cancela bonificação ainda não lançada | sim |
| POST | `/marceneiro/painel/{workshop}/pessoas/bonificacoes/{bonus}/lancar` | Lança bonificação como conta a pagar (finance.manage) | sim |
| GET | `/marceneiro/painel/{workshop}/pessoas/despesas` | Despesas (sem people.view: só as próprias) | sim |
| POST | `/marceneiro/painel/{workshop}/pessoas/despesas` | Despesa com comprovante (multipart) | sim |
| GET | `/marceneiro/painel/{workshop}/pessoas/despesas/{id}/comprovante` | Comprovante privado | sim |
| POST | `/marceneiro/painel/{workshop}/pessoas/despesas/{id}/decisao` | Aprova ou recusa despesa | sim |
| POST | `/marceneiro/painel/{workshop}/pessoas/despesas/{id}/lancar` | Lança reembolso como conta a pagar (finance.manage) | sim |
| DELETE | `/marceneiro/painel/{workshop}/pessoas/documentos/{doc}` | Apaga documento | sim |
| GET | `/marceneiro/painel/{workshop}/pessoas/documentos/{doc}` | Documento privado do colaborador | sim |
| GET | `/marceneiro/painel/{workshop}/pessoas/folha` | Conferência do mês para a folha (json ou csv); nada é enviado a sistema externo | sim |
| GET | `/marceneiro/painel/{workshop}/pessoas/horas` | Apontamentos (sem people.view: só os próprios) | sim |
| POST | `/marceneiro/painel/{workshop}/pessoas/horas` | Aponta horas por projeto e etapa (início/fim ou duração; sem sobreposição) | sim |
| POST | `/marceneiro/painel/{workshop}/pessoas/horas/decisao` | Aprova ou recusa (com motivo) apontamentos; ninguém aprova as próprias horas | sim |
| DELETE | `/marceneiro/painel/{workshop}/pessoas/horas/{id}` | Apaga apontamento pendente | sim |
| POST | `/marceneiro/painel/{workshop}/pessoas/importar-equipe` | Cria fichas para quem já tem acesso ao painel | sim |
| GET | `/marceneiro/painel/{workshop}/pessoas/meta` | Funções, etapas, categorias, minha ficha, permissões e projetos | sim |
| GET | `/marceneiro/painel/{workshop}/pessoas/produtividade` | Horas aprovadas, ocupação, PCP, entregas, chamados e vendas por pessoa | sim |
| DELETE | `/marceneiro/painel/{workshop}/pessoas/treinamentos/{training}` | Apaga treinamento | sim |
| GET | `/marceneiro/painel/{workshop}/pessoas/{id}` | Ficha: horas, agenda, bonificações, despesas, documentos, treinamentos e histórico | sim |
| PUT | `/marceneiro/painel/{workshop}/pessoas/{id}` | Edita ficha (custo/hora só com costs.view) | sim |
| POST | `/marceneiro/painel/{workshop}/pessoas/{id}/bonificacoes` | Nova bonificação/comissão | sim |
| POST | `/marceneiro/painel/{workshop}/pessoas/{id}/documentos` | Anexa documento com validade (multipart) | sim |
| POST | `/marceneiro/painel/{workshop}/pessoas/{id}/treinamentos` | Registra treinamento | sim |
| GET | `/marceneiro/painel/{workshop}/plano` | Plano atual, planos e histórico | sim |
| POST | `/marceneiro/painel/{workshop}/plano/pagar` | Compra/renovação de plano pelo site | sim |
| POST | `/marceneiro/painel/{workshop}/plano/pedido` | Pede plano pago (equipe ativa após receber) | sim |
| GET | `/marceneiro/painel/{workshop}/portfolio` | Portfólio | sim |
| POST | `/marceneiro/painel/{workshop}/portfolio` | Cria/edita trabalho do portfólio | sim |
| DELETE | `/marceneiro/painel/{workshop}/portfolio/{id}` | Exclui trabalho e mídias | sim |
| PUT | `/marceneiro/painel/{workshop}/portfolio/{id}` | Cria/edita trabalho do portfólio | sim |
| POST | `/marceneiro/painel/{workshop}/portfolio/{id}/midia` | Foto (WebP em fila) ou vídeo por link | sim |
| GET | `/marceneiro/painel/{workshop}/producao` | Quadro de produção (Kanban) | sim |
| PUT | `/marceneiro/painel/{workshop}/producao/{id}` | Move etapa, responsável, prazo | sim |
| GET | `/marceneiro/painel/{workshop}/projetos` | Projetos da marcenaria (projects.view) | sim |
| POST | `/marceneiro/painel/{workshop}/projetos` | Cria projeto (avulso ou a partir de pedido) | sim |
| GET | `/marceneiro/painel/{workshop}/projetos-digitais` | Projetos digitais da marcenaria | sim |
| POST | `/marceneiro/painel/{workshop}/projetos-digitais` | Cria a partir de projeto validado (rights_confirmed) | sim |
| PUT | `/marceneiro/painel/{workshop}/projetos-digitais/{id}` | Atualiza preço, textos ou pacote | sim |
| POST | `/marceneiro/painel/{workshop}/projetos-digitais/{id}/arquivos` | Envia arquivo de fabricação (privado) | sim |
| DELETE | `/marceneiro/painel/{workshop}/projetos-digitais/{id}/arquivos/{fileId}` | Remove arquivo (compradores anteriores mantêm acesso) | sim |
| POST | `/marceneiro/painel/{workshop}/projetos-digitais/{id}/capa` | Capa pública | sim |
| POST | `/marceneiro/painel/{workshop}/projetos-digitais/{id}/publicar` | Publica ou tira da loja | sim |
| GET | `/marceneiro/painel/{workshop}/projetos/{id}` | Projeto com versão atual, requisitos, resultado e transições | sim |
| PUT | `/marceneiro/painel/{workshop}/projetos/{id}` | Edita título, tipo ou descrição | sim |
| GET | `/marceneiro/painel/{workshop}/projetos/{id}/documentos` | Documentos técnicos liberados | sim |
| POST | `/marceneiro/painel/{workshop}/projetos/{id}/documentos` | Libera documento (manual, plano, etiquetas, lista) com checksum — exige projeto validado | sim |
| GET | `/marceneiro/painel/{workshop}/projetos/{id}/etiquetas` | Etiquetas por peça cortada com URL para QR | sim |
| POST | `/marceneiro/painel/{workshop}/projetos/{id}/etiquetas/impressas` | Marca etiquetas do plano final como impressas | sim |
| POST | `/marceneiro/painel/{workshop}/projetos/{id}/gerar` | Roda o motor paramétrico e grava versão nova (peças/ferragens/ligações só sem erro) | sim |
| POST | `/marceneiro/painel/{workshop}/projetos/{id}/interpretar` | Interpreta a descrição (regras; ai=true usa o Gemini da pessoa com trava anti-invenção) e cria versão nova | sim |
| GET | `/marceneiro/painel/{workshop}/projetos/{id}/lista-materiais` | Lista de materiais com custo pelo catálogo (itens sem preço listados à parte) | sim |
| GET | `/marceneiro/painel/{workshop}/projetos/{id}/materiais` | Usos de chapa/fita do projeto, escolhas e catálogo | sim |
| PUT | `/marceneiro/painel/{workshop}/projetos/{id}/materiais` | Escolhe chapa por uso e fita por espessura (espessura conferida) | sim |
| GET | `/marceneiro/painel/{workshop}/projetos/{id}/montagem` | Manual de montagem gerado do grafo de ligações | sim |
| POST | `/marceneiro/painel/{workshop}/projetos/{id}/orcamentos` | Grava orçamento (rascunho) com retrato dos preços | sim |
| POST | `/marceneiro/painel/{workshop}/projetos/{id}/orcamentos/previa` | Calcula o orçamento sem gravar | sim |
| GET | `/marceneiro/painel/{workshop}/projetos/{id}/plano-corte` | Plano de corte mais recente da versão atual (final primeiro) | sim |
| POST | `/marceneiro/painel/{workshop}/projetos/{id}/plano-corte` | Gera plano (maxrects/guillotine, serra, refilo, retalhos); substitui rascunhos | sim |
| POST | `/marceneiro/painel/{workshop}/projetos/{id}/plano-corte/{planId}/finalizar` | Finaliza o plano (projects.validate): exige validação da mesma versão; baixa retalhos usados e cadastra sobras | sim |
| POST | `/marceneiro/painel/{workshop}/projetos/{id}/requisitos` | Inclui requisito do projetista (confirmado) | sim |
| PUT | `/marceneiro/painel/{workshop}/projetos/{id}/requisitos/{rid}` | Confirma, rejeita ou corrige requisito (corrigir derruba a validação) | sim |
| POST | `/marceneiro/painel/{workshop}/projetos/{id}/situacao` | Muda a situação (só transições permitidas nesta fase) | sim |
| POST | `/marceneiro/painel/{workshop}/projetos/{id}/validar` | Validação técnica (projects.validate): versão sem erro, nenhum requisito pendente e conferência completa | sim |
| GET | `/marceneiro/painel/{workshop}/projetos/{id}/versoes/{number}` | Versão antiga com entrada, resultado e requisitos | sim |
| GET | `/marceneiro/painel/{workshop}/propostas` | Propostas com decisões, visualizações e pedido | sim |
| POST | `/marceneiro/painel/{workshop}/propostas/links/{link}/revogar` | Revoga link | sim |
| GET | `/marceneiro/painel/{workshop}/propostas/{id}` | Proposta: condições, links, decisões, pedido, etapas e contratos | sim |
| PUT | `/marceneiro/painel/{workshop}/propostas/{id}/condicoes` | Prazo, garantia, condições, formas e cronograma de pagamento (só rascunho) | sim |
| POST | `/marceneiro/painel/{workshop}/propostas/{id}/converter/{what}` | aceite-presencial, ordem-de-producao, reserva, compras ou contas-a-receber | sim |
| POST | `/marceneiro/painel/{workshop}/propostas/{id}/link` | Gera link público (token mostrado uma vez) | sim |
| POST | `/marceneiro/painel/{workshop}/publicar` | Envia para publicação (checklist completo) | sim |
| GET | `/marceneiro/painel/{workshop}/qualidade/checklists` | Checklists de qualidade (cria os 10 tipos no 1º uso) | sim |
| PUT | `/marceneiro/painel/{workshop}/qualidade/checklists/{id}` | Edita itens do checklist | sim |
| GET | `/marceneiro/painel/{workshop}/qualidade/nao-conformidades` | Não conformidades (custo só com costs.view) | sim |
| POST | `/marceneiro/painel/{workshop}/qualidade/nao-conformidades` | Abre não conformidade | sim |
| PUT | `/marceneiro/painel/{workshop}/qualidade/nao-conformidades/{id}` | Causa, gravidade, peça perdida, extras | sim |
| POST | `/marceneiro/painel/{workshop}/qualidade/nao-conformidades/{id}/encerrar` | Encerra com a solução (retrabalho concluído) | sim |
| POST | `/marceneiro/painel/{workshop}/qualidade/nao-conformidades/{id}/fotos` | Foto do defeito | sim |
| POST | `/marceneiro/painel/{workshop}/qualidade/nao-conformidades/{id}/retrabalho` | Abre retrabalho como etapa da ordem | sim |
| POST | `/marceneiro/painel/{workshop}/qualidade/ordens/{po}/inspecoes` | Registra inspeção; reprovada abre não conformidade | sim |
| GET | `/marceneiro/painel/{workshop}/qualidade/relatorio` | Pareto das causas, custo dos erros e aprovação das inspeções | sim |
| GET | `/marceneiro/painel/{workshop}/regras-construtivas` | Regras construtivas da marcenaria | sim |
| PUT | `/marceneiro/painel/{workshop}/regras-construtivas` | Salva regras construtivas (catalog.manage; validadas pelo motor) | sim |
| GET | `/marceneiro/painel/{workshop}/relatorios` | Rentabilidade por pedido e desperdício | sim |
| GET | `/marceneiro/painel/{workshop}/relatorios-erp` | Relatórios gerenciais permitidos (29, por grupo) | sim |
| GET | `/marceneiro/painel/{workshop}/relatorios-erp/{key}` | Relatório (from, to; format=json/csv/xlsx). Custos só com costs.view; exportação auditada | sim |
| GET | `/marceneiro/painel/{workshop}/retalhos` | Retalhos (status=available/used/discarded) | sim |
| POST | `/marceneiro/painel/{workshop}/retalhos` | Cadastra retalho ou muda situação (production.manage) | sim |
| PUT | `/marceneiro/painel/{workshop}/retalhos/{id}` | Cadastra retalho ou muda situação (production.manage) | sim |
| POST | `/marceneiro/painel/{workshop}/servicos` | Cria/edita serviço | sim |
| DELETE | `/marceneiro/painel/{workshop}/servicos/{id}` | Exclui serviço | sim |
| PUT | `/marceneiro/painel/{workshop}/servicos/{id}` | Cria/edita serviço | sim |
| GET | `/marceneiro/painel/{workshop}/suporte` | Chamados de suporte da marcenaria (quem edita a empresa vê todos; os demais, os próprios) | sim |
| POST | `/marceneiro/painel/{workshop}/suporte` | Abre chamado de suporte | sim |
| GET | `/marceneiro/painel/{workshop}/suporte/{id}` | Chamado com mensagens | sim |
| POST | `/marceneiro/painel/{workshop}/suporte/{id}` | Responde ou encerra (close) | sim |
| GET | `/marceneiro/painel/{workshop}/vendas` | Vendas da marcenaria por situação | sim |
| GET | `/marceneiro/painel/{workshop}/vendas/{orderId}` | Venda com itens, endereço e pagamentos | sim |
| POST | `/marceneiro/painel/{workshop}/vendas/{orderId}/baixa-manual` | Baixa manual de pagamento (se a plataforma permitir; comissão a faturar) | sim |
| POST | `/marceneiro/painel/{workshop}/vendas/{orderId}/estorno` | Estorno total pelo Mercado Pago (só o dono) | sim |
| POST | `/marceneiro/painel/{workshop}/vendas/{orderId}/situacao` | Muda a situação (produção exige projeto validado e plano final) | sim |
| GET | `/marceneiro/painel/{workshop}/visitas` | Visitas e horários | sim |
| POST | `/marceneiro/painel/{workshop}/visitas/{id}/{action}` | Confirma, conclui ou cancela visita | sim |
| POST | `/marceneiro/pedidos/{id}/avaliar` | Avalia pedido concluído | sim |
| GET | `/marceneiro/profissionais/{slug}` | Vitrine pública (dados legais mascarados; checkout desligado até a fase 4) | não |
| GET | `/marceneiro/profissionais/{slug}/avaliacoes` | Avaliações | não |
| POST | `/marceneiro/profissionais/{slug}/conversa` | Abre conversa com a marcenaria | sim |
| GET | `/marceneiro/profissionais/{slug}/horarios` | Horários livres para visita técnica (próximos 14 dias) | não |
| POST | `/marceneiro/profissionais/{slug}/orcamento` | Pedido de orçamento (limite diário configurável; cria cliente no CRM e conversa) | sim |
| GET | `/marceneiro/profissionais/{slug}/portfolio` | Portfólio | não |
| GET | `/marceneiro/profissionais/{slug}/sobras` | Sobras anunciadas da vitrine (sem custo) | não |
| POST | `/marceneiro/profissionais/{slug}/visitas` | Pede visita técnica (endereço criptografado) | sim |
| GET | `/marceneiro/projetos-digitais` | Loja de projetos digitais (público, ?q=) | não |
| GET | `/marceneiro/projetos-digitais/download/{order}/{file}` | Download por link assinado com validade (?expires&signature&u) | não |
| GET | `/marceneiro/projetos-digitais/{slug}` | Projeto digital (prévia 3D, sem arquivos) | não |
| POST | `/marceneiro/projetos-digitais/{slug}/comprar` | Cria pedido digital (aguardando pagamento) | sim |
| GET | `/marceneiro/proposta/{token}` | Proposta pelo link (sem login; sem custos/margem) | não |
| POST | `/marceneiro/proposta/{token}/decisao` | Aprovar, pedir alteração ou recusar (registra identidade, IP e hash) | não |
| DELETE | `/marceneiro/tutoriais` | Mostrar todos os tutoriais de novo | sim |
| GET | `/marceneiro/tutoriais` | Tutoriais já vistos/pulados | sim |
| POST | `/marceneiro/tutoriais` | Marca tutoriais (items: tour, status done/skipped, version) | sim |
| POST | `/marceneiro/vitrines` | Cria vitrine (rascunho; até 3 por pessoa) | sim |

## Marketplace

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/admin/marketplace` | Configuração da integração | sim |
| PUT | `/admin/marketplace` | Salva URL, chave (criptografada) e destaques | sim |
| GET | `/marketplace` | Lojas da Quebrada: destaques, lojas próximas, ofertas e cupons locais | não |
| POST | `/marketplace/click` | Conta acesso ao Marketplace (agregado) | não |

## Mecânicos

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/admin/mecanicos` | admin overview | sim |
| POST | `/admin/mecanicos/administradores` | admin admins store | sim |
| DELETE | `/admin/mecanicos/administradores/{id}` | admin admins destroy | sim |
| GET | `/admin/mecanicos/agendamentos` | admin bookings | sim |
| GET | `/admin/mecanicos/auditoria` | admin audit | sim |
| GET | `/admin/mecanicos/categorias` | admin categories | sim |
| POST | `/admin/mecanicos/categorias` | admin categories store | sim |
| PUT | `/admin/mecanicos/categorias/ordem` | admin categories order | sim |
| DELETE | `/admin/mecanicos/categorias/{id}` | admin categories destroy | sim |
| PUT | `/admin/mecanicos/categorias/{id}` | admin categories update | sim |
| GET | `/admin/mecanicos/cidades` | admin cities | sim |
| POST | `/admin/mecanicos/cidades` | admin cities store | sim |
| PUT | `/admin/mecanicos/cidades/{id}` | admin cities update | sim |
| GET | `/admin/mecanicos/conteudo/{type}` | admin content | sim |
| POST | `/admin/mecanicos/conteudo/{type}/{id}/ocultar` | admin content hide | sim |
| GET | `/admin/mecanicos/denuncias` | admin reports | sim |
| POST | `/admin/mecanicos/denuncias/{id}` | admin reports decide | sim |
| GET | `/admin/mecanicos/integracoes` | admin integrations | sim |
| GET | `/admin/mecanicos/oficinas` | admin workshops | sim |
| POST | `/admin/mecanicos/oficinas` | admin workshops store | sim |
| DELETE | `/admin/mecanicos/oficinas/{id}` | admin workshops destroy | sim |
| GET | `/admin/mecanicos/oficinas/{id}` | admin workshops show | sim |
| POST | `/admin/mecanicos/oficinas/{id}/decidir` | admin workshops decide | sim |
| POST | `/admin/mecanicos/oficinas/{id}/destaque` | admin workshops feature | sim |
| POST | `/admin/mecanicos/oficinas/{id}/propriedade` | admin workshops ownership | sim |
| GET | `/admin/mecanicos/relatorio.csv` | admin report | sim |
| GET | `/admin/mecanicos/usuarios` | admin people | sim |
| GET | `/mecanicos/agendamentos/{token}` | bookings show | não |
| POST | `/mecanicos/agendamentos/{token}/cancelar` | bookings cancel | não |
| DELETE | `/mecanicos/agendamentos/{token}/dados` | bookings erase | não |
| POST | `/mecanicos/agendamentos/{token}/guardar` | account bookings attach | sim |
| GET | `/mecanicos/agendamentos/{token}/horarios` | bookings times | não |
| POST | `/mecanicos/agendamentos/{token}/remarcar` | bookings reschedule | não |
| GET | `/mecanicos/avisos` | account notices | sim |
| POST | `/mecanicos/avisos/lidos` | account notices read | sim |
| GET | `/mecanicos/bairros` | neighborhoods | não |
| GET | `/mecanicos/catalogo` | catalog | não |
| GET | `/mecanicos/cidades/{slug}` | cities show | não |
| POST | `/mecanicos/convites/{id}` | invites answer | sim |
| GET | `/mecanicos/inicio` | home | não |
| GET | `/mecanicos/mapa` | map | não |
| GET | `/mecanicos/minha-conta` | account show | sim |
| GET | `/mecanicos/oficinas` | workshops index | não |
| GET | `/mecanicos/oficinas/{slug}` | workshops show | não |
| POST | `/mecanicos/oficinas/{slug}/agendamentos` | bookings store | não |
| GET | `/mecanicos/oficinas/{slug}/avaliacoes` | workshops reviews | não |
| POST | `/mecanicos/oficinas/{slug}/denuncias` | account reports store | sim |
| GET | `/mecanicos/oficinas/{slug}/google` | workshops google | não |
| GET | `/mecanicos/oficinas/{slug}/horarios` | bookings availability | não |
| GET | `/mecanicos/oficinas/{slug}/ir/{target}` | workshops go | não |
| DELETE | `/mecanicos/oficinas/{slug}/minha-avaliacao` | account reviews destroy | sim |
| PUT | `/mecanicos/oficinas/{slug}/minha-avaliacao` | account reviews save | sim |
| POST | `/mecanicos/oficinas/{slug}/toque` | workshops touch | não |
| GET | `/mecanicos/og/cidade/{slug}` | og city | não |
| GET | `/mecanicos/og/especialidade/{slug}` | og category | não |
| GET | `/mecanicos/og/oficina/{slug}` | og workshop | não |
| GET | `/mecanicos/painel` | panel mine | sim |
| POST | `/mecanicos/painel` | panel store | sim |
| DELETE | `/mecanicos/painel/{workshop}` | panel destroy | sim |
| GET | `/mecanicos/painel/{workshop}` | panel show | sim |
| PATCH | `/mecanicos/painel/{workshop}` | panel update | sim |
| GET | `/mecanicos/painel/{workshop}/agenda/bloqueios` | panel agenda blocks | sim |
| POST | `/mecanicos/painel/{workshop}/agenda/bloqueios` | panel agenda blocks store | sim |
| DELETE | `/mecanicos/painel/{workshop}/agenda/bloqueios/{id}` | panel agenda blocks destroy | sim |
| POST | `/mecanicos/painel/{workshop}/agenda/recursos` | panel agenda resources store | sim |
| DELETE | `/mecanicos/painel/{workshop}/agenda/recursos/{id}` | panel agenda resources destroy | sim |
| PUT | `/mecanicos/painel/{workshop}/agenda/recursos/{id}` | panel agenda resources update | sim |
| PUT | `/mecanicos/painel/{workshop}/agenda/regras` | panel agenda rules | sim |
| POST | `/mecanicos/painel/{workshop}/agenda/sincronizar` | panel agenda sync | sim |
| GET | `/mecanicos/painel/{workshop}/agendamentos` | panel agenda bookings | sim |
| POST | `/mecanicos/painel/{workshop}/agendamentos` | panel agenda bookings store | sim |
| GET | `/mecanicos/painel/{workshop}/agendamentos/horarios` | panel agenda bookings times | sim |
| GET | `/mecanicos/painel/{workshop}/agendamentos/{id}` | panel agenda bookings show | sim |
| POST | `/mecanicos/painel/{workshop}/agendamentos/{id}/google` | panel agenda bookings resolve | sim |
| POST | `/mecanicos/painel/{workshop}/agendamentos/{id}/remarcar` | panel agenda bookings reschedule | sim |
| POST | `/mecanicos/painel/{workshop}/agendamentos/{id}/{action}` | panel agenda bookings act | sim |
| GET | `/mecanicos/painel/{workshop}/avaliacoes` | panel reviews | sim |
| PUT | `/mecanicos/painel/{workshop}/avaliacoes/{id}/resposta` | panel reviews reply | sim |
| POST | `/mecanicos/painel/{workshop}/enviar` | panel submit | sim |
| GET | `/mecanicos/painel/{workshop}/equipe` | panel team | sim |
| POST | `/mecanicos/painel/{workshop}/equipe` | panel team invite | sim |
| DELETE | `/mecanicos/painel/{workshop}/equipe/{id}` | panel team destroy | sim |
| POST | `/mecanicos/painel/{workshop}/fotos` | panel photos store | sim |
| DELETE | `/mecanicos/painel/{workshop}/fotos/{id}` | panel photos destroy | sim |
| PATCH | `/mecanicos/painel/{workshop}/fotos/{id}` | panel photos update | sim |
| POST | `/mecanicos/painel/{workshop}/fotos/{id}/trocar` | panel photos replace | sim |
| GET | `/mecanicos/painel/{workshop}/google` | panel google | sim |
| GET | `/mecanicos/painel/{workshop}/google/agendas` | panel google calendars | sim |
| PUT | `/mecanicos/painel/{workshop}/google/agendas` | panel google calendars choose | sim |
| GET | `/mecanicos/painel/{workshop}/google/buscar` | panel google search | sim |
| POST | `/mecanicos/painel/{workshop}/google/concluir` | panel google finish | sim |
| POST | `/mecanicos/painel/{workshop}/google/conectar` | panel google connect | sim |
| GET | `/mecanicos/painel/{workshop}/google/local` | panel google place | sim |
| PUT | `/mecanicos/painel/{workshop}/google/local` | panel google place save | sim |
| POST | `/mecanicos/painel/{workshop}/google/reivindicar` | panel google claim | sim |
| POST | `/mecanicos/painel/{workshop}/google/verificar` | panel google verify | sim |
| DELETE | `/mecanicos/painel/{workshop}/google/{purpose}` | panel google disconnect | sim |
| POST | `/mecanicos/painel/{workshop}/logo` | panel logo | sim |
| GET | `/mecanicos/painel/{workshop}/numeros` | panel metrics | sim |
| PUT | `/mecanicos/painel/{workshop}/ordem/{what}` | panel reorder | sim |
| POST | `/mecanicos/painel/{workshop}/pausar` | panel pause | sim |
| POST | `/mecanicos/painel/{workshop}/servicos` | panel services store | sim |
| DELETE | `/mecanicos/painel/{workshop}/servicos/{id}` | panel services destroy | sim |
| PUT | `/mecanicos/painel/{workshop}/servicos/{id}` | panel services update | sim |
| POST | `/mecanicos/painel/{workshop}/servicos/{id}/foto` | panel services photo | sim |
| POST | `/mecanicos/painel/{workshop}/videos` | panel videos store | sim |
| DELETE | `/mecanicos/painel/{workshop}/videos/{id}` | panel videos destroy | sim |
| PUT | `/mecanicos/painel/{workshop}/videos/{id}` | panel videos update | sim |
| GET | `/mecanicos/sitemap.xml` | sitemap | não |

## Messenger

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/messenger/blocks` | Messenger: bloqueados | sim |
| DELETE | `/messenger/blocks/{userId}` | Messenger: desbloqueia | sim |
| POST | `/messenger/blocks/{userId}` | Messenger: bloqueia | sim |
| GET | `/messenger/connections` | Messenger: conexões com presença | sim |
| DELETE | `/messenger/connections/{userId}` | Messenger: remove conexão | sim |
| GET | `/messenger/conversations` | Messenger: conversas | sim |
| POST | `/messenger/conversations` | Messenger: abre conversa com uma conexão | sim |
| PATCH | `/messenger/conversations/{conversation}` | Messenger: arquivar, silenciar, limpar | sim |
| GET | `/messenger/conversations/{conversation}/messages` | Messenger: mensagens (paginadas) | sim |
| POST | `/messenger/conversations/{conversation}/messages` | Messenger: envia mensagem | sim |
| POST | `/messenger/conversations/{conversation}/read` | Messenger: marca como lida | sim |
| POST | `/messenger/conversations/{conversation}/report` | Messenger: denuncia | sim |
| POST | `/messenger/conversations/{conversation}/typing` | Messenger: digitando | sim |
| GET | `/messenger/invitations` | Messenger: convites recebidos e enviados | sim |
| POST | `/messenger/invitations` | Messenger: envia convite | sim |
| DELETE | `/messenger/invitations/{connection}` | Messenger: cancela convite | sim |
| POST | `/messenger/invitations/{connection}/respond` | Messenger: aceita ou recusa convite | sim |
| GET | `/messenger/me` | Messenger: meu perfil | sim |
| PUT | `/messenger/me` | Messenger: ativa/atualiza perfil e privacidade | sim |
| DELETE | `/messenger/messages/{message}` | Messenger: apaga | sim |
| PATCH | `/messenger/messages/{message}` | Messenger: edita (até 15 min) | sim |
| GET | `/messenger/people` | Messenger: busca de pessoas (só adultos que aparecem na busca) | sim |
| GET | `/messenger/people/{userId}` | Messenger: perfil com presença (só conexões) | sim |
| DELETE | `/messenger/presence` | Messenger: ficar offline | sim |
| POST | `/messenger/presence` | Messenger: presença (app de origem e se a rádio está tocando) | sim |
| GET | `/messenger/summary` | Messenger: não lidas e convites | sim |

## Motorista

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/admin/motorista` | Números e filas | sim |
| GET | `/admin/motorista/corridas` | Corridas (status, code) | sim |
| GET | `/admin/motorista/documentos/{id}` | Arquivo do documento (disco privado, auditado) | sim |
| POST | `/admin/motorista/documentos/{id}` | Aprova ou recusa documento | sim |
| GET | `/admin/motorista/motoristas` | Lista (status, q por nome ou placa) | sim |
| GET | `/admin/motorista/motoristas/{id}` | Cadastro completo (auditado) | sim |
| POST | `/admin/motorista/motoristas/{id}/decidir` | Aprova, recusa ou suspende | sim |
| GET | `/admin/motorista/promocoes` | Promoções com lojistas | sim |
| POST | `/admin/motorista/promocoes` | Nova promoção (store_coupon ou ride_discount) | sim |
| DELETE | `/admin/motorista/promocoes/{id}` | Desliga promoção | sim |
| PUT | `/admin/motorista/promocoes/{id}` | Altera promoção | sim |
| GET | `/admin/motorista/radar` | Posição exata dos disponíveis (auditado) | sim |
| POST | `/admin/motorista/veiculos/{id}` | Aprova ou recusa veículo | sim |
| GET | `/motorista/catalog` | Categorias, tipos de veículo, documentos, formas de pagamento, motivos de cancelamento, Google ligado? | não |
| GET | `/motorista/corridas` | Histórico do passageiro | sim |
| POST | `/motorista/corridas` | Pede a corrida ao motorista escolhido (preço recalculado no servidor) | sim |
| GET | `/motorista/corridas/atual` | Corrida em andamento do passageiro | sim |
| GET | `/motorista/corridas/{id}` | Detalhe com mensagens, PIN e Pix (quando em viagem) | sim |
| POST | `/motorista/corridas/{id}/avaliar` | Passageiro avalia o motorista | sim |
| POST | `/motorista/corridas/{id}/cancelar` | Passageiro cancela | sim |
| POST | `/motorista/corridas/{id}/mensagens` | Mensagem no chat da corrida | sim |
| POST | `/motorista/cotacao` | Rota e lista de motoristas disponíveis com o preço de cada um (category, origem, destino, helpers) | sim |
| GET | `/motorista/cupons` | Cupons de lojas liberados ao passageiro | sim |
| POST | `/motorista/cupons/{id}/usado` | Marca cupom como usado | sim |
| GET | `/motorista/eu` | Usuário tem cadastro de motorista? | sim |
| GET | `/motorista/geo/autocomplete` | Sugestões de endereço (Google Places pelo backend; vazio sem chave) | não |
| GET | `/motorista/geo/place/{id}` | Coordenadas e endereço de uma sugestão | não |
| GET | `/motorista/geo/reverse` | Endereço de um ponto do mapa | não |
| GET | `/motorista/mercadopago/callback` | Retorno do OAuth do Mercado Pago (redireciona ao painel) | não |
| GET | `/motorista/painel` | Cadastro do motorista (veículos, tarifas, documentos, checklist) | sim |
| PUT | `/motorista/painel` | Cria ou altera dados (nome, celular, cidade IBGE) | sim |
| GET | `/motorista/painel/corridas` | Histórico do motorista | sim |
| GET | `/motorista/painel/corridas/{id}` | Detalhe com mensagens | sim |
| POST | `/motorista/painel/corridas/{id}/avaliar` | Motorista avalia o passageiro | sim |
| POST | `/motorista/painel/corridas/{id}/mensagens` | Mensagem no chat da corrida | sim |
| POST | `/motorista/painel/corridas/{id}/{action}` | aceitar / recusar / cheguei / iniciar (pin) / concluir (final_cents opcional, só para baixo) / cancelar (reason) | sim |
| GET | `/motorista/painel/demanda/{category}` | Contagem de corridas pedidas na última hora e de motoristas disponíveis perto (só para quem está disponível) | sim |
| POST | `/motorista/painel/documentos` | Envia documento (cnh, crlv, criminal, selfie) para o disco privado | sim |
| POST | `/motorista/painel/enviar` | Manda o cadastro para a equipe | sim |
| GET | `/motorista/painel/ganhos` | Soma recebida por dia e por forma de pagamento (days) | sim |
| DELETE | `/motorista/painel/mercadopago` | Desliga a conta Mercado Pago | sim |
| GET | `/motorista/painel/mercadopago` | Situação da conta Mercado Pago do motorista | sim |
| POST | `/motorista/painel/mercadopago/conectar` | URL de autorização OAuth do Mercado Pago | sim |
| POST | `/motorista/painel/offline` | Fica indisponível (apaga a posição) | sim |
| POST | `/motorista/painel/online` | Fica disponível (vehicle_id, lat, lng) | sim |
| PUT | `/motorista/painel/pagamentos` | Formas de pagamento e chave Pix | sim |
| POST | `/motorista/painel/posicao` | Posição com o app aberto; devolve a corrida atual | sim |
| GET | `/motorista/painel/promocoes` | Promoções da região com adesão | sim |
| POST | `/motorista/painel/promocoes/{id}` | Adere ou sai de desconto na corrida (join) | sim |
| POST | `/motorista/painel/tarifas/simular` | Simula corridas de exemplo com a tabela | sim |
| PUT | `/motorista/painel/tarifas/{category}` | Tabela de preço da categoria (centavos) | sim |
| PATCH | `/motorista/painel/tarifas/{category}/km` | Muda só o valor do km (per_km_cents), pelo botão deslizante | sim |
| POST | `/motorista/painel/veiculos` | Novo veículo | sim |
| DELETE | `/motorista/painel/veiculos/{id}` | Remove veículo | sim |
| PUT | `/motorista/painel/veiculos/{id}` | Altera veículo (placa/tipo voltam para conferência) | sim |
| GET | `/motorista/promocoes` | Promoções de lojistas na cidade/UF | não |
| GET | `/motorista/radar` | Motoristas disponíveis perto (lat, lng, category): contagem por categoria e posição aproximada sem identificação | não |
| GET | `/motorista/viagem/{token}` | Acompanhamento compartilhado (ativo e até 1 h depois) | não |

## News

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/news/places` | Onde há matérias (12 meses): por UF, ou por município com ?uf=. Aceita ?portal=noticias/politica | não |

## Notícias

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/news/articles` | Lista publicada (category, municipality_id, tag, q, format=article/video, page) | não |
| GET | `/news/articles/{slug}` | Matéria publicada com relacionadas | não |
| POST | `/news/articles/{slug}/view` | Conta leitura (agregada por dia, 1 por IP a cada 6 h) | não |
| GET | `/news/categories` | Editorias ativas | não |
| GET | `/news/feed.xml` | RSS 2.0 das últimas 30 matérias | não |
| GET | `/news/home` | Capa: carrossel, vídeos, urgente, destaques, últimas, editorias e mais lidas | não |
| GET | `/news/og/pagina/estado/{uf}/{id}` | Página Open Graph de estado ou município (lista do IBGE; id opcional) | não |
| GET | `/news/og/pagina/{page}` | Página Open Graph das listas do portal (videos, ultimas, estados, nacional, busca, expediente, envie-sua-pauta, privacidade); portal=politica | não |
| GET | `/news/og/{slug}` | Página Open Graph para prévias em redes sociais | não |
| POST | `/news/tips` | Envia pauta à redação (login; 5 por hora) | sim |

## Notícias: redação

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| PUT | `/admin/ai/api-key` | Salva e testa a chave de API própria do jornalista | sim |
| DELETE | `/admin/ai/credentials` | Desconecta o Gemini (revoga no Google) | sim |
| POST | `/admin/ai/draft` | Rascunho estruturado (título, linha fina, corpo, tags) | sim |
| POST | `/admin/ai/factcheck` | Checagem de fatos com busca do Google | sim |
| POST | `/admin/ai/google/connect` | Endereço de autorização do Google para conectar o Gemini | sim |
| POST | `/admin/ai/headlines` | Sugestões de títulos e linhas finas | sim |
| POST | `/admin/ai/research` | Pesquisa a pauta com busca do Google (briefing, fontes, sugestões) | sim |
| POST | `/admin/ai/review` | Revisão de texto sem mudar fatos | sim |
| GET | `/admin/ai/status` | Situação da conexão com o Gemini e uso do dia | sim |
| GET | `/admin/news/articles` | Matérias (status, mine, q) | sim |
| POST | `/admin/news/articles` | Cria rascunho | sim |
| DELETE | `/admin/news/articles/{article}` | Exclui (não publicada; só editor) | sim |
| GET | `/admin/news/articles/{article}` | Matéria para edição | sim |
| PUT | `/admin/news/articles/{article}` | Atualiza (repórter só rascunho/revisão próprios) | sim |
| POST | `/admin/news/articles/{article}/cover` | Envia capa (multipart image, até 5 MB) | sim |
| POST | `/admin/news/articles/{article}/publish` | Publica agora ou agenda (at) | sim |
| POST | `/admin/news/articles/{article}/submit` | Envia para revisão | sim |
| POST | `/admin/news/articles/{article}/unpublish` | Devolve ao repórter ou arquiva | sim |
| GET | `/admin/news/categories` | Editorias | sim |
| POST | `/admin/news/categories` | Cria editoria (editor) | sim |
| PUT | `/admin/news/categories/{category}` | Atualiza editoria (editor) | sim |
| POST | `/admin/news/images` | Envia imagem para o corpo e devolve a URL | sim |
| GET | `/admin/news/tips` | Pautas dos leitores | sim |
| PATCH | `/admin/news/tips/{tip}` | Muda situação da pauta | sim |
| GET | `/ai/google/callback` | Retorno do Google ao conectar o Gemini (state de uso único; mesma conta do login) | não |

## Ocorrências

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| POST | `/operational/occurrences/{occurrence}/photos` | Foto da ocorrência (até 5; só parado) | sim |

## Operação

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/operational/context` | Empresas | sim |
| POST | `/operational/conversations/{conversation}/read` | Marca mensagens da central como lidas | sim |
| GET | `/operational/messages` | Conversas do profissional com cada empresa + respostas prontas | sim |
| POST | `/operational/messages/{company}` | Envia mensagem à central (somente parado) | sim |
| POST | `/operational/occurrences` | Registra ocorrência (somente com o veículo parado, ≤ 5 km/h). Relato igual próximo vira confirmação | sim |
| POST | `/operational/occurrences/{occurrence}/vote` | Confirma ("ainda está lá") ou descarta ("não está mais") — somente parado | sim |
| POST | `/operational/sessions` | Iniciar operação | sim |
| GET | `/operational/sessions/current` | Sessão ativa do usuário | sim |
| POST | `/operational/sessions/{session}/end` | Encerrar operação | sim |
| GET | `/operational/sessions/{session}/overview` | Tela do motorista — rota, linhas da empresa, pontos com passageiros aguardando (agregado), ônibus da empresa ao vivo e ocorrências a até 400 m da rota | sim |
| POST | `/operational/sessions/{session}/positions` | Envia lote de posições (máx. 120); limite de 30 lotes/min | sim |
| POST | `/operational/vehicles` | Solicita cadastro de veículo (fica pendente) | sim |

## Profissionais

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/profissionais/by-place` | Profissionais: busca por estado (uf) ou cidade (municipality_id IBGE) em blocos online → em atendimento → off-line (meta.counts; filtros category, q, verified, presence, page) | não |
| GET | `/profissionais/favorites` | Profissionais: favoritos | sim |
| GET | `/profissionais/me` | Profissionais: meu perfil, plano e contadores | sim |
| GET | `/profissionais/me/agenda` | Profissionais: agenda (PUT troca as janelas semanais) | sim |
| POST | `/profissionais/me/available` | Profissionais: ficar disponível (posição do aparelho obrigatória) | sim |
| POST | `/profissionais/me/available/ping` | Profissionais: posição enquanto disponível | sim |
| GET | `/profissionais/me/billing` | Profissionais: plano, créditos, extrato e ofertas (valores do banco) | sim |
| POST | `/profissionais/me/busy` | Profissionais: Em atendimento {on, order_id?} (só quem está disponível) | sim |
| POST | `/profissionais/me/credentials` | Profissionais: novo certificado (multipart, foto opcional); POST /{id} edita, DELETE /{id} apaga | sim |
| POST | `/profissionais/me/document` | Profissionais: CPF/CNPJ + foto para o selo (disco privado) | sim |
| POST | `/profissionais/me/experiences` | Profissionais: nova experiência; PUT/DELETE /{id} | sim |
| GET | `/profissionais/me/leads` | Profissionais: pedidos abertos na minha área | sim |
| POST | `/profissionais/me/leads/{id}/quote` | Profissionais: mandar proposta (usa plano/créditos se a cobrança estiver ligada) | sim |
| POST | `/profissionais/me/licenses` | Profissionais: registro em conselho | sim |
| GET | `/profissionais/me/orders` | Profissionais: minhas contratações (como profissional) | sim |
| POST | `/profissionais/me/orders/{id}/history` | Profissionais: mostrar/ocultar serviço feito na linha do tempo pública {show} | sim |
| POST | `/profissionais/me/orders/{id}/{action}` | Profissionais: aceitar, recusar, cancelar ou marcar feito | sim |
| POST | `/profissionais/me/photo` | Profissionais: foto (avatar, capa, portfólio) | sim |
| PUT | `/profissionais/me/profile` | Profissionais: criar/editar perfil (18+) | sim |
| GET | `/profissionais/me/quotes` | Profissionais: minhas propostas | sim |
| GET | `/profissionais/me/resume` | Profissionais: meus certificados e experiências | sim |
| GET | `/profissionais/me/reviews` | Profissionais: avaliações recebidas | sim |
| POST | `/profissionais/me/reviews/{id}/reply` | Profissionais: responder avaliação | sim |
| GET | `/profissionais/me/services` | Profissionais: meus serviços com preço (POST cria) | sim |
| POST | `/profissionais/me/time-off` | Profissionais: folga/bloqueio | sim |
| GET | `/profissionais/me/timeline` | Profissionais: minha linha do tempo (inclui serviços ocultos) | sim |
| POST | `/profissionais/me/unavailable` | Profissionais: ficar indisponível (apaga a posição ao vivo) | sim |
| GET | `/profissionais/online` | Profissionais: mapa/lista pública por situação (status=online,busy,offline; online/indisponível ~1 km ao vivo, off-line grade ~2 km do cadastro ou centro do município; filtros category, uf, municipality_id, q, verified, near_lat/near_lng/radius_km, bbox; meta.counts) | não |
| GET | `/profissionais/orders` | Profissionais: serviços que contratei | sim |
| POST | `/profissionais/orders/{id}/review` | Profissionais: avaliar (só contratação concluída) | sim |
| POST | `/profissionais/orders/{id}/{action}` | Profissionais: cancelar ou confirmar serviço feito | sim |
| POST | `/profissionais/p/{slug}/contact` | Profissionais: mandar mensagem pelo perfil | sim |
| POST | `/profissionais/p/{slug}/favorite` | Profissionais: favoritar | sim |
| POST | `/profissionais/p/{slug}/hire` | Profissionais: contratar direto (serviço com preço ou horário) | sim |
| GET | `/profissionais/p/{slug}/timeline` | Profissionais: linha do tempo pública (filter=all/platform/career/credentials, page) | não |
| GET | `/profissionais/p/{slug}/whatsapp` | Profissionais: botão do WhatsApp (público; 302 para wa.me com mensagem pronta; conta cliques) | não |
| POST | `/profissionais/quotes/{id}/accept` | Profissionais: contratar proposta | sim |
| POST | `/profissionais/quotes/{id}/decline` | Profissionais: recusar proposta | sim |
| POST | `/profissionais/reports` | Profissionais: denunciar | sim |
| POST | `/profissionais/requests` | Profissionais: pedir orçamento (GET lista os meus) | sim |
| GET | `/profissionais/requests/{id}` | Profissionais: pedido e propostas para comparar | sim |
| POST | `/profissionais/requests/{id}/close` | Profissionais: parar de receber propostas ou cancelar | sim |
| POST | `/profissionais/requests/{id}/photos` | Profissionais: foto do pedido | sim |
| GET | `/profissionais/threads` | Profissionais: conversas | sim |
| GET | `/profissionais/threads/{id}` | Profissionais: mensagens (POST envia) | sim |

## Public

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/brand` | Logo atual do site central (logo_url nulo = padrão) e se mostra o nome | não |
| GET | `/presentation` | Vídeos do YouTube da página de apresentação, por espaço (só os preenchidos) | não |

## Publicidade

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/ads` | Anúncio para um espaço (próprio ou AdSense) — parâmetros placement, municipality_id, line_id | não |
| GET | `/ads/list` | Vitrine de ofertas e cupons | não |
| GET | `/ads/{creative}/click` | Conta clique e redireciona | não |
| POST | `/ads/{creative}/impression` | Conta exibição (agregada por dia) | não |
| POST | `/payments/webhook` | Webhook do provedor de pagamento (asaas-access-token) | não |

## Público

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/config` | Configurações públicas do PWA | não |
| GET | `/geo/nearest` | Município do IBGE mais próximo de um ponto GPS (sugestão para o formulário) | não |
| GET | `/geo/states` | Estados do IBGE (sigla, nome, código, região) | não |
| GET | `/geo/states/{uf}/municipalities` | Todos os municípios da UF (IBGE: código, centro, regiões administrativas) | não |
| GET | `/health` | Saúde dos serviços | não |
| GET | `/lines` | Catálogo de linhas (com procedência) | não |
| GET | `/lines/{line}` | Detalhe da linha, sentidos e horários por calendário | não |
| GET | `/live/vehicles` | Instantâneo das posições ao vivo (atualizações via WebSocket nos canais tracking.live e tracking.line.{id}) | não |
| GET | `/marketing/tags/{site}` | IDs públicos das tags de marketing do site, por categoria de consentimento (ADR-089) | não |
| GET | `/marketing/verification/{file}` | Arquivo de verificação do Search Console (google….html) ou BingSiteAuth.xml | não |
| GET | `/municipalities` | Municípios e regiões administrativas | não |
| GET | `/occurrences` | Ocorrências ativas (oficiais e colaborativas identificadas; sem quem relatou). Tempo real no canal público `occurrences` | não |
| GET | `/profissionais/catalog` | Profissionais: áreas, serviços, conselhos e listas | não |
| GET | `/profissionais/home` | Profissionais: destaques, serviços com preço, avaliações e números | não |
| GET | `/profissionais/og/{slug}` | Profissionais: Open Graph do perfil (cartão JPEG 1200×630) | não |
| GET | `/profissionais/p/{slug}` | Profissionais: perfil público | não |
| GET | `/profissionais/p/{slug}/reviews` | Profissionais: avaliações do perfil | não |
| GET | `/profissionais/p/{slug}/slots` | Profissionais: horários livres de um serviço com agenda | não |
| GET | `/profissionais/search` | Profissionais: busca (área/serviço, cidade, região, selos, nota, preços, agenda; patrocinado marcado) | não |
| GET | `/radio` | Rádio: estação, programação e programa no ar | não |
| POST | `/radio/listen` | Audiência da rádio: início de audição (anônima; lat/lng só com consentimento, arredondados no aparelho) | não |
| POST | `/radio/listen/{id}/beat` | Audiência da rádio: ainda ouvindo (tempo calculado no servidor) | não |
| POST | `/radio/listen/{id}/end` | Audiência da rádio: fim (sem corpo, compatível com sendBeacon) | não |
| DELETE | `/stops/waiting` | Cancela o aviso ("já embarquei") | não |
| GET | `/stops/{stop}/arrivals` | Previsão de chegada ao ponto (estimativa com faixa) e próximas partidas programadas | não |
| POST | `/stops/{stop}/waiting` | "Estou no ponto" — anônimo, expira em 20 min; um por aparelho (limite 6/min por IP) | não |
| GET | `/terminals` | Terminais/rodoviárias com linhas que partem e chegam | não |
| GET | `/vehicles` | Todos os ônibus cadastrados (sem placa), com situação ao vivo e usuários do app a bordo | não |
| GET | `/vehicles/filters` | Empresas e destinos para os filtros | não |
| DELETE | `/vehicles/onboard` | "Desci" | não |
| GET | `/vehicles/{vehicle}/onboard` | Usuários do app a bordo (agregado) | não |
| POST | `/vehicles/{vehicle}/onboard` | "Estou neste ônibus" — confere uma vez a proximidade (≤150 m + precisão); posição não é guardada | não |

## Rastreadores

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| DELETE | `/admin/trackers/{tracker}` | Desativa rastreador | sim |
| POST | `/admin/trackers/{tracker}/rotate` | Gera novo token (invalida o anterior) | sim |
| GET | `/admin/vehicles/{vehicle}/trackers` | Rastreadores do veículo | sim |
| POST | `/admin/vehicles/{vehicle}/trackers` | Cadastra rastreador (token exibido uma vez) | sim |
| POST | `/trackers/positions` | Lote de posições de rastreador físico (Bearer odqt_…); só entra em operação ativa do veículo | não |

## Rede

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/media/{attachment}` | Arquivo privado (URL assinada temporária) | sim |
| DELETE | `/network/blocks/{user}` | Desbloqueia usuário | sim |
| POST | `/network/blocks/{user}` | Bloqueia usuário | sim |
| POST | `/network/direct/{user}` | Abre conversa direta (respeita bloqueios) | sim |
| GET | `/network/directory` | Diretório de profissionais verificados | sim |
| GET | `/network/groups` | Grupos disponíveis: empresa, canal oficial, linha, terminal, cidade | sim |
| POST | `/network/groups/join` | Entra em um grupo | sim |
| POST | `/network/messages/{message}/report` | Denuncia mensagem | sim |
| GET | `/network/rooms` | Conversas e grupos do profissional verificado (com não lidas) | sim |
| DELETE | `/network/rooms/{room}/membership` | Sai do grupo | sim |
| GET | `/network/rooms/{room}/messages` | Mensagens da sala | sim |
| POST | `/network/rooms/{room}/messages` | Envia texto/anexo (multipart; motorista só parado) | sim |
| PATCH | `/network/rooms/{room}/mute` | Silencia/reativa notificações da sala | sim |
| POST | `/network/rooms/{room}/read` | Marca como lida | sim |
| GET | `/network/rtc-config` | Servidores STUN/TURN para chamadas WebRTC | sim |
| GET | `/network/search` | Busca nas mensagens das salas do usuário | sim |

## Reuniões

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/admin/meetings` | Reuniões da redação (scope=upcoming/past) | sim |
| POST | `/admin/meetings` | Cria reunião com Google Meet (ou instant=true) | sim |
| DELETE | `/admin/meetings/google` | Desconecta e revoga a conta Google | sim |
| GET | `/admin/meetings/google` | Situação da conta Google (Agenda) conectada | sim |
| POST | `/admin/meetings/google/connect` | Endereço de autorização do Google Agenda | sim |
| GET | `/admin/meetings/people` | Pessoas da redação que podem ser convidadas | sim |
| GET | `/admin/meetings/soon` | Reuniões começando ou em andamento (aviso no painel) | sim |
| DELETE | `/admin/meetings/tasks/{task}` | Exclui tarefa | sim |
| PATCH | `/admin/meetings/tasks/{task}` | Atualiza tarefa | sim |
| GET | `/admin/meetings/{meeting}` | Detalhe: Meet, pauta, ata, tarefas, participantes | sim |
| PUT | `/admin/meetings/{meeting}` | Altera reunião (só organizador; avisa no Google Agenda) | sim |
| POST | `/admin/meetings/{meeting}/cancel` | Cancela (só organizador) | sim |
| POST | `/admin/meetings/{meeting}/join` | Link do Meet e registro de entrada | sim |
| PUT | `/admin/meetings/{meeting}/notes` | Salva a ata (com version; 409 em conflito) | sim |
| POST | `/admin/meetings/{meeting}/respond` | Resposta do convidado (yes, no, maybe) | sim |
| POST | `/admin/meetings/{meeting}/summary` | Resumo, decisões e tarefas sugeridas pelo Gemini | sim |
| POST | `/admin/meetings/{meeting}/tasks` | Nova tarefa | sim |

## Rádio

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/radio-web/now` | No ar agora: música, capa, ao vivo, ouvintes, próxima, histórico (AzuraCast ou dados do painel) | não |
| GET | `/radio-web/og/sala/{slug}` | Página Open Graph de uma sala ativa (nome e descrição, nunca mensagens) | não |
| GET | `/radio-web/og/{page}` | Página Open Graph para robôs (início, programacao, pedidos, salas, regras, privacidade); sem tocando agora | não |
| GET | `/radio-web/requests` | Músicas que podem ser pedidas (search, page) | não |
| POST | `/radio-web/requests/{requestId}` | Pede uma música (4 por hora por pessoa) | sim |
| GET | `/radio-web/schedule` | Agenda do AzuraCast + grade editorial | não |

## Rádio: administração

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/admin/radio/azuracast` | Conexão (sem a chave), saúde e eventos | sim |
| PUT | `/admin/radio/azuracast` | Salva e testa conexão com o AzuraCast | sim |
| POST | `/admin/radio/azuracast/control` | restart, skip, start, stop, reload, disconnect | sim |
| GET | `/admin/radio/azuracast/files` | Biblioteca (directory, search) | sim |
| POST | `/admin/radio/azuracast/files` | Envia música (multipart, até 50 MB) | sim |
| GET | `/admin/radio/azuracast/overview` | Tocando agora, ouvintes e fila | sim |
| GET | `/admin/radio/azuracast/playlists` | Playlists | sim |
| POST | `/admin/radio/azuracast/playlists` | Cria playlist com agenda | sim |
| DELETE | `/admin/radio/azuracast/playlists/{playlist}` | Exclui playlist | sim |
| PUT | `/admin/radio/azuracast/playlists/{playlist}` | Atualiza playlist | sim |
| PUT | `/admin/radio/azuracast/playlists/{playlist}/toggle` | Ativa/desativa playlist | sim |
| GET | `/admin/radio/azuracast/streamers` | Locutores (sem senha) | sim |
| POST | `/admin/radio/azuracast/streamers` | Cria locutor | sim |
| DELETE | `/admin/radio/azuracast/streamers/{streamer}` | Exclui locutor | sim |
| PUT | `/admin/radio/azuracast/streamers/{streamer}` | Atualiza locutor | sim |
| GET | `/admin/radio/chat-rooms` | Salas de bate-papo | sim |
| POST | `/admin/radio/chat-rooms` | Cria sala | sim |
| DELETE | `/admin/radio/chat-rooms/{room}` | Desativa sala | sim |
| PUT | `/admin/radio/chat-rooms/{room}` | Atualiza sala | sim |

## Rádio: salas

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/radio-web/chat/me` | Perfil do chat do usuário, se é moderador, idade mínima e cores | sim |
| PUT | `/radio-web/chat/me` | Salva apelido, cor, aceite das regras e declaração de idade | sim |
| POST | `/radio-web/chat/messages/{message}/report` | Denuncia mensagem | sim |
| POST | `/radio-web/chat/moderation/messages/{message}` | Ocultar, restaurar, silenciar, banir, desbanir ou arquivar | sim |
| GET | `/radio-web/chat/moderation/reports` | Fila de denúncias (menor em risco primeiro) | sim |
| GET | `/radio-web/chat/rooms` | Salas ativas e movimento recente; meta.min_age | não |
| GET | `/radio-web/chat/rooms/{room}/messages` | Últimas mensagens (leitura pública; before= para paginar) | não |
| POST | `/radio-web/chat/rooms/{room}/messages` | Envia mensagem (apelido, regras e idade exigidos; filtros e modo lento) | sim |

## Saude

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/admin/system-health/database` | Último resultado da auditoria do banco (superadmin) | sim |
| POST | `/admin/system-health/database/run` | Roda a auditoria do banco agora (superadmin, auditado, 6 por minuto) | sim |

## TV

| Método | Caminho | Para que serve | Login |
|---|---|---|---|
| GET | `/admin/tv` | admin tv overview | sim |
| GET | `/admin/tv/audiencia` | admin tv stats | sim |
| GET | `/admin/tv/audiencia.csv` | admin tv stats csv | sim |
| GET | `/admin/tv/auditoria` | admin tv audit | sim |
| GET | `/admin/tv/banners` | admin tv banners | sim |
| POST | `/admin/tv/banners` | admin tv banners store | sim |
| PUT | `/admin/tv/banners/ordem` | admin tv banners order | sim |
| DELETE | `/admin/tv/banners/{id}` | admin tv banners destroy | sim |
| PUT | `/admin/tv/banners/{id}` | admin tv banners update | sim |
| GET | `/admin/tv/blocos` | admin tv blocks | sim |
| POST | `/admin/tv/blocos` | admin tv blocks store | sim |
| PUT | `/admin/tv/blocos/ordem` | admin tv blocks order | sim |
| DELETE | `/admin/tv/blocos/{id}` | admin tv blocks destroy | sim |
| PUT | `/admin/tv/blocos/{id}` | admin tv blocks update | sim |
| GET | `/admin/tv/canais` | admin tv categories | sim |
| POST | `/admin/tv/canais` | admin tv categories store | sim |
| PUT | `/admin/tv/canais/ordem` | admin tv categories order | sim |
| DELETE | `/admin/tv/canais/{id}` | admin tv categories destroy | sim |
| PUT | `/admin/tv/canais/{id}` | admin tv categories update | sim |
| GET | `/admin/tv/configuracoes` | admin tv settings | sim |
| PUT | `/admin/tv/configuracoes` | admin tv settings update | sim |
| GET | `/admin/tv/denuncias` | admin tv reports | sim |
| POST | `/admin/tv/denuncias/{id}` | admin tv reports decide | sim |
| GET | `/admin/tv/envios` | admin tv uploads | sim |
| POST | `/admin/tv/envios` | admin tv uploads store | sim |
| DELETE | `/admin/tv/envios/{id}` | admin tv uploads destroy | sim |
| GET | `/admin/tv/envios/{id}` | admin tv uploads show | sim |
| GET | `/admin/tv/equipe` | admin tv team | sim |
| POST | `/admin/tv/equipe` | admin tv team store | sim |
| DELETE | `/admin/tv/equipe/{id}` | admin tv team destroy | sim |
| GET | `/admin/tv/grade` | admin tv grid | sim |
| POST | `/admin/tv/grade` | admin tv grid store | sim |
| POST | `/admin/tv/grade/copiar` | admin tv grid copy | sim |
| DELETE | `/admin/tv/grade/{id}` | admin tv grid destroy | sim |
| PUT | `/admin/tv/grade/{id}` | admin tv grid update | sim |
| DELETE | `/admin/tv/imagens/{type}/{id}` | admin tv images destroy | sim |
| POST | `/admin/tv/imagens/{type}/{id}` | admin tv images store | sim |
| GET | `/admin/tv/pessoas` | admin tv people | sim |
| POST | `/admin/tv/pessoas` | admin tv people store | sim |
| DELETE | `/admin/tv/pessoas/{id}` | admin tv people destroy | sim |
| PUT | `/admin/tv/pessoas/{id}` | admin tv people update | sim |
| GET | `/admin/tv/programas` | admin tv programs | sim |
| POST | `/admin/tv/programas` | admin tv programs store | sim |
| PUT | `/admin/tv/programas/ordem` | admin tv programs order | sim |
| DELETE | `/admin/tv/programas/{id}` | admin tv programs destroy | sim |
| GET | `/admin/tv/programas/{id}` | admin tv programs show | sim |
| PUT | `/admin/tv/programas/{id}` | admin tv programs update | sim |
| POST | `/admin/tv/programas/{id}/acao` | admin tv programs act | sim |
| POST | `/admin/tv/programas/{id}/duplicar` | admin tv programs duplicate | sim |
| POST | `/admin/tv/programas/{id}/episodios` | admin tv programs episodes store | sim |
| PUT | `/admin/tv/programas/{id}/episodios/ordem` | admin tv programs episodes order | sim |
| DELETE | `/admin/tv/programas/{id}/episodios/{episode}` | admin tv programs episodes destroy | sim |
| PUT | `/admin/tv/programas/{id}/episodios/{episode}` | admin tv programs episodes update | sim |
| POST | `/admin/tv/programas/{id}/episodios/{episode}/acao` | admin tv programs episodes act | sim |
| GET | `/admin/tv/servico-de-video` | admin tv video service | sim |
| PUT | `/admin/tv/servico-de-video` | admin tv video service update | sim |
| GET | `/admin/tv/transmissoes` | admin tv streams | sim |
| POST | `/admin/tv/transmissoes` | admin tv streams store | sim |
| DELETE | `/admin/tv/transmissoes/{id}` | admin tv streams destroy | sim |
| PUT | `/admin/tv/transmissoes/{id}` | admin tv streams update | sim |
| POST | `/admin/tv/transmissoes/{id}/acao` | admin tv streams act | sim |
| GET | `/tv/agora` | tv now | não |
| GET | `/tv/ao-vivo/{id}` | tv streams show | não |
| POST | `/tv/assistir` | tv play | não |
| POST | `/tv/assistir/{token}` | tv beat | não |
| GET | `/tv/busca` | tv search | não |
| GET | `/tv/canais/{slug}` | tv channels show | não |
| GET | `/tv/cartoes` | tv cards | não |
| GET | `/tv/catalogo` | tv catalog | não |
| POST | `/tv/denuncias` | tv reports store | não |
| POST | `/tv/envios/aviso` | tv uploads notice | não |
| GET | `/tv/inicio` | tv home | não |
| GET | `/tv/minha-tv` | tv mine show | sim |
| PUT | `/tv/minha-tv/historico` | tv mine history save | sim |
| DELETE | `/tv/minha-tv/historico/{episode}` | tv mine history clear | sim |
| DELETE | `/tv/minha-tv/lista/{slug}` | tv mine list destroy | sim |
| PUT | `/tv/minha-tv/lista/{slug}` | tv mine list save | sim |
| GET | `/tv/og/canal/{slug}` | tv og channel | não |
| GET | `/tv/og/programa/{slug}/{episode}` | tv og program | não |
| GET | `/tv/programacao` | tv guide | não |
| GET | `/tv/programas/{slug}` | tv programs show | não |
| GET | `/tv/sitemap.xml` | tv sitemap | não |
| POST | `/tv/visitas` | tv visit | não |

