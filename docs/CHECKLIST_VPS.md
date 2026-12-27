# Checklist da VPS — credenciais e ajustes finais

Lista do que falta e depende de credencial, conta externa ou ação no servidor. Siga na ordem: cada bloco libera o seguinte.
Marque `[x]` conforme for fazendo. Nenhum segredo vai para o repositório (só no `.env` do servidor).

> **Situação em 26/12/2026:** o servidor está no ar com todos os sites (commit `cc6d1fe`). A montagem real é diferente da deste checklist em dois pontos: o TLS e as portas 80/443 são do **Caddy do ERP** (não do Nginx nem do certbot), e o Nginx do host escuta na **8095**. Como está montado, como publicar e o que já foi publicado: `docs/PRODUCAO_VPS.md`. Os itens marcados abaixo foram conferidos no servidor; os desmarcados ainda dependem de credencial, conta externa ou teste.

Legenda: 🔴 obrigatório para subir · 🟡 necessário para a função citada · ⚪ opcional / futuro

---

## 1. Servidor e DNS 🔴

- [x] DNS (registro A) apontando para o IP da VPS: a raiz `daquebrada.app.br` e `www` (site central, ADR-087), `api`, `onibus`, `radio`, `noticias`, `imoveis`, `gambiras`, `carangos`, `cultura`, `profissionais`, `cursos`, `eventos`, `politica`, `motorista`, `marceneiro`, `barbeiros`, `botecos`, `mecanicos`, `tv` (`.daquebrada.app.br`)
- [x] Pacotes: PHP (no servidor, 8.4 + `pgsql`, `redis`, `gd`/`imagick`, `intl`, `zip`), PostgreSQL 17, Redis, Nginx, Supervisor, Composer
- [x] Banco: criar usuário e base `onibus_da_quebrada` com senha forte
- [x] Nginx: `infrastructure/nginx/production.conf` (+ `infrastructure/azuracast/nginx-radio.conf` para a rádio) — **no servidor, adaptado para a porta 8095 atrás do Caddy** (`docs/PRODUCAO_VPS.md`, seção 2)
- [x] TLS: no servidor quem emite é o Caddy do ERP (domínio novo entra na linha do Caddyfile); o certbot não é usado
- [x] Supervisor: `infrastructure/supervisor/onibus.conf` (horizon, reverb, scheduler) e `onibus-whatsapp-crm`

## 2. Segredos gerados no próprio servidor 🔴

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

## 3. Contas externas essenciais 🔴

### Google Cloud — login de todos os sites
- [ ] Criar cliente OAuth (Web) → `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` (podem ser coladas pelo superadmin em Admin → Chaves do Google, que vale por cima do .env)
- [ ] URIs de retorno autorizados:
  - `https://api.daquebrada.app.br/api/v1/auth/google/callback` (login)
  - `https://api.daquebrada.app.br/api/v1/ai/google/callback` (Gemini e Google Meet)
- [ ] Tela de consentimento publicada (domínio, política de privacidade `/privacidade`)
- [ ] `ONIBUS_SUPERADMIN_EMAIL` = seu e-mail Google (o seeder cria o superadmin)
- [ ] ⚪ `GEMINI_QUOTA_PROJECT` (se o projeto do OAuth for o que conta a cota)

### Google Maps Platform
- [ ] `GOOGLE_MAPS_SERVER_KEY` (Routes, Places, Geocoding) restrita pelo IP da VPS 🟡 Motorista e endereços
- [ ] Chave de navegador (restrita a motorista.daquebrada.app.br) e Map ID: em Admin → Chaves do Google (vai ao `motorista-web` pela API, sem novo build); `VITE_GOOGLE_MAPS_BROWSER_KEY` só como alternativa 🟡
- [ ] `motorista-app`: `GOOGLE_MAPS_ANDROID_KEY` / `GOOGLE_MAPS_IOS_KEY` e `EAS_PROJECT_ID` 🟡 só para gerar o APK/IPA

### Mapas (tiles)
- [ ] 🟡 Escolher provedor de tiles e preencher `VITE_MAP_STYLE_URL` nos sites que usam mapa (`frontend`, `imoveis-web`, `gambiras-web`, `carangos-web`, `cultura-web`, `motorista-web`, `botecos-web`, `mecanicos-web`). Sem isso usam o estilo de demonstração (não serve para produção)

## 4. `.env.production` de cada site 🔴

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

## 5. Primeira implantação 🔴

- [ ] `bash scripts/deploy-producao.sh --ibge` (faz backup, `composer install`, migrações, builds dos sites, reinicia processos; `--ibge` importa estados e municípios)
- [ ] `php artisan db:seed` (papéis, superadmin, catálogos — inclusive Marceneiros e espaços de anúncio)
- [ ] `php artisan storage:link`
- [x] `php artisan horizon:install` (se ainda não publicado)
- [x] Cron do agendador ativo (o Supervisor roda `onibus-scheduler`) — confere com `php artisan schedule:list` (deve listar `marceneiro:expire-plans`, `marceneiro:whatsapp-outbox`, `barbeiros:expire-pending` e `barbeiros:loja-sync`)
- [ ] **Ainda não ligado no servidor (26/12):** backup diário: seguir `infrastructure/backup/README.md` (`/etc/daquebrada/backup.env` + `systemctl enable --now daquebrada-backup.timer`) e **testar uma restauração**
- [ ] ⚪ Cópia do backup para fora da VPS: `BACKUP_RCLONE_REMOTE`

## 6. Bateria de testes no servidor 🔴

> O deploy instala sem pacotes de desenvolvimento (`composer install --no-dev`), então o PHPUnit não vem junto. Para testar: `composer install` (com dev) numa cópia do projeto ou antes de abrir ao público, rodar os testes e voltar com `composer install --no-dev`. Os testes rodam em SQLite na memória (`phpunit.xml`), sem tocar no PostgreSQL de produção — precisa do pacote `php8.3-sqlite3`.


- [ ] `cd backend && php artisan test` (tudo)
- [ ] `php artisan test --filter=Marcenaria` (motores + `MarcenariaFlowTest`: isolamento, papéis, orçamento, webhook, montagem, anexos, financeiro, cotações, projetos digitais, planos, WhatsApp, anúncios, cobranças)
- [ ] `php scripts/marcenaria-selftest.php` → 55 ok
- [ ] `python3 scripts/audit-db.py` e `php artisan db:audit` (Saúde do Sistema)
- [ ] Me mandar a saída do que falhar para corrigir

## 7. Testes manuais que só funcionam com as credenciais 🔴

- [ ] Login Google em cada site (inclusive `marceneiro.` e o painel admin)
- [ ] Tempo real (Reverb): conversa abre e recebe mensagem sem recarregar
- [ ] Push no celular (com VAPID)
- [ ] Upload de foto/áudio na conversa do Marceneiros (áudio no iPhone)
- [ ] Download de projeto digital pelo link assinado (confere `APP_URL` https)

## 8. Pagamentos 🟡

### Página de apresentação (ADR-106), nesta ordem

- [ ] API: código novo e `php artisan route:cache` (sem migração e sem variável nova).
- [ ] Nginx, no bloco de `daquebrada.app.br`: `location = /conheca { expires -1; try_files /conheca.html /index.html; }` e, na CSP, `frame-src https://www.youtube-nocookie.com;`. Depois `nginx -t` e `reload`.
- [ ] Build de `hub-web` e de `frontend`.
- [ ] Conferir `https://daquebrada.app.br/conheca`, a prévia do link no WhatsApp e, com o primeiro vídeo colado no painel, o player.

### TV da Quebrada (ADR-103), nesta ordem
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

### Delivery Food da Quebrada (ADR-107)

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

### Mecânicos da Quebrada (ADR-102), nesta ordem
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

### Botecos da Quebrada (ADR-100), nesta ordem
- [x] DNS de `botecos.daquebrada.app.br` e certificado com o novo domínio (no servidor: linha do Caddyfile, 25/12)
- [x] `BOTECOS_FRONTEND_URL=https://botecos.daquebrada.app.br` no `backend/.env` e `VITE_API_URL` no `botecos-web/.env.production`
- [x] `php artisan migrate --force` (000083) e `php artisan db:seed --class=RolesAndPermissionsSeeder --force`
- [x] Build do `botecos-web` e, só depois, dos outros sites (o link do Botecos já aparece neles); `nginx -t` e recarregar
- [ ] Dar o papel Administrador do Botecos a quem vai aprovar cadastros e organizar o concurso
- [ ] Entrar com Google no site, cadastrar um estabelecimento de teste, aprovar, abrir a página e mandar o link no WhatsApp para ver a prévia

### Botecos — expansão regional (ADR-101), depois do bloco acima
- [x] `php artisan migrate --force` (000084) e `php artisan db:seed --class=RolesAndPermissionsSeeder --force`
- [x] Em `/admin/botecos`, aba Cidades e coordenadores, conferir as quatro cidades. Se vierem vazias, os municípios ainda não estavam no banco: `php artisan db:seed --class=BotecosRegionSeeder --force`
- [x] Atualizar o nginx com o `production.conf` (prévia das páginas das cidades), `nginx -t` e recarregar
- [x] Build do `botecos-web`, do `frontend` e dos outros sites (o atalho do painel passou a reconhecer o coordenador)
- [x] Abrir `/luziania`, `/cidade-ocidental`, `/valparaiso-de-goias` e `/novo-gama` e mandar um dos links no WhatsApp para ver a prévia
- [ ] Dar acesso a cada coordenador municipal pelo painel

### Nuvemshop — loja do Barbeiros da Quebrada
- [ ] Criar o app no portal de parceiros Nuvemshop com permissão `read_products` e redirect `https://api.daquebrada.app.br/api/v1/barbeiros/nuvemshop/retorno` → `NUVEMSHOP_APP_ID`, `NUVEMSHOP_CLIENT_SECRET`, `NUVEMSHOP_USER_AGENT` (nome do app + e-mail de contato)
- [ ] Superadmin → Barbeiros → Loja: Conectar loja e Sincronizar agora; conferir os produtos em `barbeiros.daquebrada.app.br/loja`

### Mercado Pago — Marceneiros (marketplace com split) e Motorista
- [ ] Criar aplicação no painel de desenvolvedores do Mercado Pago (modo marketplace) → `MERCADOPAGO_CLIENT_ID`, `MERCADOPAGO_CLIENT_SECRET`
- [ ] Redirect URIs cadastradas na aplicação:
  - Marceneiros: `https://api.daquebrada.app.br/api/v1/marceneiro/mercadopago/retorno` → `MARCENARIA_MP_REDIRECT_URI`
  - Motorista: `https://api.daquebrada.app.br/api/v1/motorista/mercadopago/callback` → `MERCADOPAGO_REDIRECT_URI`
  - Barbeiros: `https://api.daquebrada.app.br/api/v1/barbeiros/mercadopago/retorno` → `BARBEARIA_MP_REDIRECT_URI` (webhook: `…/api/v1/barbeiros/mercadopago/webhook`; testar em sandbox antes de `BARBEARIA_CHECKOUT_ENABLED=true`)
- [ ] Webhook: `https://api.daquebrada.app.br/api/v1/marceneiro/mercadopago/webhook` (evento *payments*) → copiar a assinatura secreta para `MERCADOPAGO_WEBHOOK_SECRET`
- [ ] **Teste em sandbox** com contas de teste (vendedor + comprador): conectar a marcenaria, pagar, conferir webhook aprovado, comissão, estorno
- [ ] Só depois: `MARCENARIA_CHECKOUT_ENABLED=true`
- [ ] Conferir na prática se `marketplace_fee` é valor ou percentual (a documentação é ambígua; o código envia valor em reais)

### Asaas — anúncios (e futura cobrança de planos/carteira)
- [ ] Conta Asaas (sandbox primeiro) → `PAYMENTS_PROVIDER=asaas`, `ASAAS_API_KEY`, `ASAAS_BASE_URL` (sandbox → produção)
- [ ] Webhook: `https://api.daquebrada.app.br/api/v1/payments/webhook` com token → `ASAAS_WEBHOOK_TOKEN`
- [ ] Teste: anunciante compra campanha e o pagamento confirma sozinho

## 9. Configurações no painel do superadmin (sem credencial, mas antes de abrir) 🟡

> **Admin → Marceneiros → Prontidão** confere tudo isto ao vivo (e as credenciais dos blocos 2, 3, 8 e 10) e diz o que falta.

Admin → Marceneiros:
- [ ] **Regras comerciais**: comissão (pontos-base), comissão mínima, comissão de projetos digitais, aprovação de novas vitrines, validade de orçamento, baixa manual permitida, publicidade de fornecedores
- [ ] **Planos**: preço e limites do plano pago (criado inativo)
- [ ] **Cobranças**: deixar tudo liberado (já vem assim) — decidir depois
- [ ] Admin → Comercial: incluir os espaços `marceneiro_banner` e `marceneiro_fornecedores` nos planos de anúncio
- [ ] Rádio: cadastrar URL, estação e chave do AzuraCast no painel (ficam criptografadas)

## 10. Opcionais (código pronto, ligam com a credencial) ⚪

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
