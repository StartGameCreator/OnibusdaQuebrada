# PROJECT_STATUS — Ônibus da Quebrada

Atualizado em 27/12/2026.

> **27/12/2026 — Academias no menu dos sites:** o Academias da Quebrada, já publicado, entra no mosaico de todos os sites e no site central. Publicar: build de todos os sites com o mosaico e do `hub-web`. Sem mudança no backend.

> **27/12/2026 — entrada do Academias da Quebrada pela conta central (ADR-108):** novo cliente `academias` na conta central. Sem migração e sem mudança nos sites. Só passa a valer com `CONNECT_ACADEMIAS_SECRET` e `CONNECT_ACADEMIAS_REDIRECT_URI` no `backend/.env` e `config:cache`.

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

## Situação: fases 1 a 6 + Rádio e Notícias da Quebrada com código escrito — **dependências não instaladas, nada executado**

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

## Verificação do frontend sem dependências
O `tsc` 7 já presente no ambiente foi usado para checar o frontend: **nenhum erro de sintaxe** e nenhum erro de tipo atribuível ao nosso código, além dos causados pela ausência de `node_modules`. Dois ajustes reais foram corrigidos.

## Próximos passos imediatos
1. `composer install` e `npm install` (Packagist estava **bloqueado** pela rede deste ambiente; npm acessível).
2. `php artisan test`, `npm run typecheck`, `npm test`, `npm run build` — corrigir o que aparecer.
3. ~~Validar migrations em PostgreSQL~~ — feito em 19/12/2026 no PostgreSQL 16: `migrate --seed`, `migrate:fresh --seed` e `migrate:rollback` sem erro. A suíte rodada contra o PostgreSQL mostrou 14 testes que só falhavam lá, corrigidos: `FOR UPDATE` junto com `max()` (versão do projeto e do orçamento agora travam a linha do projeto), colunas de situação curtas demais (migração 000071) e sentidos da linha sem `ORDER BY`. As 32 falhas que restam acontecem igual no SQLite e não têm relação com o banco.
4. Configurar Google OAuth e Reverb; testar login e WebSocket de ponta a ponta.

## Adiantado da Fase 2 (pedido em 09/12/2026)
Pontos de parada e sequência por sentido, contagem anônima de passageiros aguardando, Central de Ocorrências (motoristas, cobradores e fiscais; registro e confirmação só com o veículo parado; alerta sonoro na rota; moderação; expiração automática).

Central de operação da empresa (pedido em 09/12/2026): frota, mensagens com motoristas, rodoviárias, tempos de percurso e ocorrências de todas as empresas.

Também adiantados (pedido em 09/12/2026): catálogo público de ônibus, "Estou neste ônibus", próximas partidas e previsão de chegada (modelo inicial por distância no itinerário).

## Decisões tomadas
Ver `docs/ARQUITETURA.md` (ADR-001 a ADR-006).

## Pendências
Ver `docs/PENDENCIAS.md`.

## Ainda não construído
- **Chamadas de voz/vídeo WebRTC**: só a configuração STUN/TURN existe; falta a sinalização e a interface (exige servidor TURN próprio).
- **Login unificado com o Marketplace**: depende de o Marketplace oferecer OAuth/OpenID.
- **Google Ad Manager** (além do AdSense) e relatórios de faturamento por região.
- Aviso por horário programado (exige escala de viagens); polígono de terminal; ETA com histórico.
- Projetos `android/` e `ios/` gerados, ícones nativos e publicação nas lojas.

## Verificação feita nesta entrega
`php -l` em 245 arquivos PHP (0 erros), auditoria de imports/rotas (`scripts/audit-imports.mjs`: 245 PHP, 140 TS nos três sites, 384 imports, OK) e `tsc` sem erros atribuíveis ao código (só os causados pela falta de `node_modules`). **Nenhum teste foi executado.**

## Imóveis da Quebrada (imoveis.daquebrada.app.br) — estrutura pronta, não executada
- Backend: migração 000026, domínio `RealEstate` (anúncios, moderação, busca com filtros/facetas/mapa, contatos, favoritos, denúncias), conversão de fotos para WebP (GD nativo, 480/960/1600 px, sem metadados, original descartado), comandos `imoveis:webp` e `media:webp`, testes `RealEstateTest`.
- Frontend novo `imoveis-web/`: capa com busca, resultados lista + mapa, página do imóvel com galeria, painel do anunciante com envio de fotos, favoritos, Messenger e menu do ecossistema. Moderação em Administração → Imóveis.
- Documentação: `docs/IMOVEIS_DA_QUEBRADA.md`.

## Gambiras da Quebrada (gambiras.daquebrada.app.br) — estrutura pronta, não executada
- Backend: migração 000027, domínio `Gambiras` (anúncios com regras de conteúdo, análise por risco, fotos WebP, chat por anúncio com proposta e troca, avaliações, denúncias, moderação), seed de categorias, testes `GambirasTest`.
- Frontend novo `gambiras-web/`. Moderação em Administração → Gambiras. Documentação: `docs/GAMBIRAS_DA_QUEBRADA.md`.

## Carangos da Quebrada (carangos.daquebrada.app.br) — estrutura pronta, não executada
- Backend: migração 000028, domínio `Carangos` (particulares e revendas com CNPJ conferido, anúncios com ficha técnica, histórico declarado, regras de conteúdo, análise por risco com mediana de preço do próprio portal e placa repetida, fotos WebP, contatos com proposta/troca/financiamento, WhatsApp sem expor número, comparação, FIPE opcional não testada, moderação), seed de marcas, testes `CarangosTest`.
- Frontend novo `carangos-web/`. Moderação em Administração → Carangos. Documentação: `docs/CARANGOS_DA_QUEBRADA.md`.
- Agenda dos Antigos (migração 000029): feed de eventos de carros antigos com moderação, "Vou", novidades com aviso em tempo real, cancelamento visível, .ics e Open Graph; testes `CarangosEventsTest`.

## Cultura da Quebrada (cultura.daquebrada.app.br) — estrutura pronta, não executada
- Backend: migração 000030, domínio `Culture` (participante 16+, perfil de artista, links e players, posts, curtidas, comentários, seguir, feed, grupos com moderação própria, agenda de shows, pedidos de orçamento, denúncias com cópia, projetos de incentivo com assessoria e planos no banco), papel `culture_advisor`, testes `CulturaTest`.
- Frontend novo `cultura-web/`. Moderação e assessoria em Administração → Cultura. Documentação: `docs/CULTURA_DA_QUEBRADA.md`.
- IBGE e mapa (migração 000032): comando `geo:ibge` (estados, municípios e centros pela API oficial; **não testado contra a API real**), endpoints `/geo/states`, seletor Estado › Cidade com todos os municípios, localização do agente com consentimento e painel `/admin/cultura/mapa` (cluster, indicadores, CSV sem contato). Testes `IbgeImportTest` e novo caso em `CulturaTest`.
- Notícias da cultura (migração 000033): fontes RSS/Atom de sites oficiais cadastradas no painel `/admin/cultura/noticias` (testar antes de salvar, filtros por palavra, moderação), coleta `cultura:news` com proteção contra SSRF, página `/noticias` e bloco na home. Testes `CulturaNewsTest` (feeds simulados; **nenhum site real testado**).
- Currículo estilo LinkedIn e compartilhamento (migração 000034): trajetória, formação, cursos/certificados, prêmios/reconhecimentos e editais com selo "conferido" pela equipe; editor `/painel/curriculo`; cartão Open Graph JPEG 1200×630 por perfil, prévias de post e grupo, botões WhatsApp/Facebook. Testes `CulturaResumeTest`. **Não testado nas redes reais.**

## Profissionais da Quebrada (profissionais.daquebrada.app.br)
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
- **Auditoria geral de ponta a ponta** (27/12/2026): exclusão de conta completa em todos os sites, aviso de pagamento repetido após falha, entrada quebrada sem erro 500, cabeçalhos de segurança e CI em PostgreSQL. Detalhes e pendências em `docs/AUDITORIA.md`.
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
