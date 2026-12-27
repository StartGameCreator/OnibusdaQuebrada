# Relatório de auditoria — Fase 1

Data: 09/12/2026 · Ambiente: Ubuntu 24.04, PHP 8.3.6, Node 22.23, Redis 7.0 (MySQL ausente) · **Sem `vendor/` e sem `node_modules/`** (decisão do responsável).

## 27/12/2026 — Delivery Food da Quebrada (ADR-107)

- Rotas: 167 rotas `api.v1[.admin].delivery.*`, todas com controller. `audit-imports` e `audit-tenant` (que passou a conferir também as lojas, 474 métodos) sem achado do módulo. O `audit-db` confundia models de mesmo nome em domínios diferentes; corrigido, sem erro do módulo.
- Testes: 24 de API (também no PostgreSQL 16) e 36 contas feitas à mão; 28 do painel.
- Navegador (computador e celular): sacola, endereço com mapa, pedido, aceite, preparo, escolha do entregador, retirada, código e conclusão; todas as abas da loja e da equipe, sem rolagem lateral nem erro no console.
- Corrigido na conferência: painel da loja quebrava com pedido em andamento; produto com preço só nas opções aparecia por R$ 0,00; vitrine e avisos do Mercado Pago caíam no limite geral da API (120 por minuto por IP).
- Segurança: loja só enxerga o que é dela; tokens, documentos, contato e endereço criptografados e fora da API; valor sempre recalculado no servidor; pagamento só pela API do Mercado Pago após aviso assinado.
- Não testado: Mercado Pago real, login Google no domínio novo, aviso no aparelho, e-mail, GPS e celular físicos e servidor de produção.

## 26/12/2026 — Página de apresentação do ecossistema (ADR-106)

- 3 rotas novas (1 pública e 2 do painel), com controller e 3 testes no SQLite; 28 testes do painel; `audit-imports` sem achado.
- Navegador, com miniatura e player simulados: página com e sem vídeos em 1366, 390 e 320 px, abas pelo teclado, player só depois do toque, título e endereço da página, e o painel colando, recusando e salvando links.
- Segurança: só superadministrador; só vídeo do YouTube, guardado como código; troca registrada na auditoria.
- Nginx: bloco do site central rodado localmente; `/conheca` responde com título próprio e CSP com `frame-src` do YouTube. Achado antigo, não alterado: em `/index.html` o `add_header` do cache apaga a CSP e os outros cabeçalhos herdados nas demais páginas do site central.
- Não testado: player real do YouTube, prévia real no WhatsApp e servidor de produção.

## 26/12/2026 — Envio de vídeo da TV (ADR-105)

- 7 rotas novas (6 do painel e o aviso público assinado), todas com controller e teste; 24 testes de API da TV no SQLite e no PostgreSQL 16.
- Navegador, com o serviço simulado: envio com queda de conexão que continua sozinho, botão Salvar travado durante o envio, situação até "pronto", duração preenchida, lista, chaves e telas em 1366 e 390 px.
- Segurança: chave só no servidor; endereço do serviço só entra se o vídeo foi enviado por aqui; aviso sem assinatura correta é recusado; colaborador só vê o próprio e só envia se a regra permitir; segredo mascarado no painel.
- Não testado: conta real do Bunny Stream.

## 26/12/2026 — App da TV para Roku (ADR-104)

- Backend: nenhuma rota nova; `?aparelho=roku` filtra o conteúdo nas rotas públicas da TV. 21 testes de API da TV no SQLite e no PostgreSQL 16; backend inteiro com 581 testes; `audit-imports` e `audit-tenant` sem achado; `audit-db` sem achado do módulo.
- App: compilador sem erros; pacote de 0,3 MB (limite de 4 MB). Simulador de Roku no navegador: todas as telas, MP4, HLS ao vivo, continuar, próximo episódio, 18 anos, lista, pesquisa, links diretos válidos e inválidos na abertura, sem internet e saída pelo botão Voltar.
- Corrigido na conferência: foco invisível na grade e na programação; dois avisos de carregando juntos; ponto do vídeo perdido ao abrir outro link; canais que não voltavam ao menu depois de abrir sem internet; início remontado sem necessidade ao voltar.
- Não testado: aparelho Roku físico, voz, link direto com o app aberto, memória baixa, análise e certificação da Roku.

## 26/12/2026 — TV da Quebrada (ADR-103)

- Rotas: 76 rotas `api.v1[.admin].tv.*`, todas com controller. `audit-imports`, `audit-db` e `audit-tenant` sem achado do módulo.
- Testes: 34 do módulo (20 de API, também no PostgreSQL 16, e 14 dos motores); backend inteiro com 580 testes; 28 do painel; os 18 sites compilam, incluindo o central.
- Navegador (computador, celular, 320 px, 1920 e 4K): início com e sem conteúdo, canal, programa, episódios, programação, pesquisa, Minha TV, MP4, HLS com troca de qualidade, transmissão HLS, controle por setas, tela cheia, volta para o mesmo cartão, 18 anos, pedido de remoção; no painel: criar, enviar capa, publicar, pôr na grade, repetir o dia, criar canal e mudar a ordem do início.
- Corrigido na conferência: o limite geral da API (120 por minuto por IP) valia também para a TV e derrubaria quem assiste pela rede de celular; rolagem lateral no celular; foco perdido ao carregar o vídeo e em tela cheia; fileira que voltava ao começo; ícones pequenos em 4K; aba do painel fora da vista; mensagem de limite em inglês.
- Segurança: só endereço de vídeo conferido no servidor, sem HTML; sonda de sinal só em domínio liberado; texto e contato de denúncia criptografados; colaborador só vê e muda o próprio conteúdo.
- Nginx: `nginx -t` e uso local do bloco (redirecionamento, noindex, sitemap, prévia para robôs) e CSP conferida no navegador com MP4, HLS e YouTube simulado, sem bloqueio.
- Não testado: YouTube real (rede bloqueada no ambiente), `YOUTUBE_API_KEY`, fontes de terceiros, televisor, controle remoto e iPhone físicos e servidor de produção.

## 26/12/2026 — Mecânicos da Quebrada (ADR-102)

- Rotas: 109 rotas `api.v1[.admin].mecanicos.*`, todas com controller. `audit-imports`, `audit-db` e `audit-tenant` (que passou a conferir também as oficinas, 423 métodos) sem achado do módulo.
- Testes: 21 do módulo no SQLite, e os 20 primeiros também no PostgreSQL 16; backend inteiro com 546 testes verdes; os 17 sites e o site central compilam.
- Concorrência no PostgreSQL: 12 processos pedindo o mesmo horário ao mesmo tempo geraram 1 agendamento e 11 recusas.
- Navegador (computador e celular): agendar, confirmar, remarcar, iniciar, concluir, avaliar, responder, marcar pela oficina, bloquear dia, vídeo, dados, números, aprovar e tirar foto do ar.
- Corrigido na conferência: limites por minuto dividiam o mesmo contador entre rotas; confirmação automática confirmava com o Google Agenda fora do ar (agora fica pendente); dias sobrepostos e barra quebrada no celular; aviso de agenda externa sem haver conexão.
- Nginx: `nginx -t` e uso local do bloco (redirecionamento, noindex, sitemap, prévia para robôs, CSP).
- Não testado: Google (login, mapa, Places, Agenda e Perfil da Empresa) com credenciais reais, tiles do mapa e player do YouTube (rede bloqueada no ambiente), envio real de e-mail, aparelho físico e servidor de produção.

## 25/12/2026 — Botecos, expansão regional (ADR-101)

- Suíte completa do backend verde (508 testes), 28 testes do painel, tipos dos 16 frontends, `audit-imports` e `audit-tenant` sem achado; `audit-db` só com os avisos antigos da Marcenaria.
- Acesso: coordenador testado contra cadastro, visita, evento e planilha de outra cidade, contra notas, regras, resultado, prêmios, e-mail de jurado e pautas dos leitores (com contato), e contra o próprio estabelecimento.
- Banco: 000084 aplicada, desfeita e reaplicada no PostgreSQL 16; fluxo do lojista, do jurado e do visitante percorrido no navegador.
- Corrigido: os limites de acesso do mapa e do contador de visitas dividiam o mesmo contador, e poucas páginas por minuto na mesma rede bloqueavam o mapa. Agora cada um tem o seu.
- Nginx: bloco do Botecos exercitado localmente com robô e com pessoa nas páginas das cidades; endereço inexistente devolve 404 ao robô.
- Não testado: login real do Google, tiles do mapa e aparelho físico.

## 25/12/2026 — Botecos da Quebrada (ADR-100)

- Nomes e rotas: 85 rotas `api.v1[.admin].botecos.*`, todas com controller e chamadas por teste de comportamento. `audit-imports`, `audit-db` e `audit-tenant` sem achado novo do Botecos (três relações `visits()` são falso positivo por nome curto repetido, registradas no script).
- Acesso: dono só vê o próprio cadastro (404 para o resto), jurado só as próprias visitas, moderador não vê notas nem dinheiro.
- Privacidade: a API pública não devolve WhatsApp, responsável, e-mail, notas individuais nem comentários (testado).
- Banco: rodado em SQLite (testes) e PostgreSQL 16 (migração, carga de exemplo e uso pelo navegador).
- Nginx: configuração validada com `nginx -t` e o bloco do Botecos exercitado localmente (prévia para robôs, sitemap, noindex, CSP).
- Não testado: login real do Google, tiles do mapa (rede bloqueada no ambiente) e aparelho físico.

## O que foi verificado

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

## O que NÃO pôde ser verificado (exige dependências)
- `php artisan test` — 11 suítes escritas (GTFS, feriados, favoritos, alerta de chegada, convite, LGPD, rádio; alertas de terminal da empresa e do passageiro; central de operação: frota, mensagens, rodoviárias, tempo de percurso, ocorrências entre empresas; app do passageiro: catálogo/a bordo/horários/previsão; Geo, PositionValidator, acesso público, troca de código Google, fluxo de rastreamento, isolamento entre empresas, tela do motorista: frota/pontos/ocorrências).
- `npm run typecheck`, `npm test` (Vitest) e `npm run build`.
- Migrations em PostgreSQL real (padrão do projeto, ADR-061).
- Resolução de classes do framework (Illuminate, Sanctum, Socialite) — só checadas por leitura.

## Segurança — revisão manual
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

## Fases 3 a 6 (09/12/2026)
- Rede dos profissionais: só vínculos aprovados participam (testado); salas privadas por canal `chat.room.{id}` com checagem de membro; motorista só envia parado (testado); anexos com tipo detectado pelo conteúdo, limites por tipo, disco privado e URL assinada temporária (testado); bloqueio impede conversa direta (testado); suspensão bloqueia envio.
- Fotos de ocorrência: até 5, só parado, nunca expostas na API pública.
- Publicidade: fluxo completo cadastro → aprovação → campanha → cobrança → análise → veiculação → relatório (testado); segmentação por cidade (testado); AdSense só como complemento (testado); permissões comerciais (testado); webhook sem token correto retorna 401 (testado); contagens agregadas sem identificar usuário; links de anúncio com `rel="sponsored noopener"`; anúncios ausentes da tela operacional (nenhum `AdSlot` em `OperatorLayout`).
- Pagamentos: modo de testes bloqueado em produção (provider binding + `simulatePayment` com `abort_if`); webhook idempotente; valor sempre do plano.
- Marketplace: chave criptografada e oculta na resposta (`$hidden`, `has_api_key`); saneamento de URLs (somente https).
- Rastreadores: token com hash SHA-256 e `hash_equals`; rotação invalida o anterior (testado); empresa não cadastra rastreador em veículo de outra (testado); sem operação ativa nada é publicado (testado); limite por aparelho.
- Verificação: `php -l` 217 arquivos sem erro; `audit-imports` OK (217 PHP, 93 TS, 277 imports); `tsc` sem erros atribuíveis ao código.

## Rádio da Quebrada (10/12/2026)
- AzuraCast: chave criptografada e oculta (`$hidden`, `has_api_key`, testado); senhas de locutores nunca devolvidas ao navegador (testado); só *Administrador da rádio* ou *Superadministrador* administram (testado); upload com tipo de áudio validado e nome de arquivo saneado (sem `..`).
- Reinício automático só depois do limite e com espera mínima (testado com HTTP simulado).
- Salas: leitura pública sem identidade real (testado: nome e e-mail ausentes); escrita exige apelido, regras e idade (testado); links, telefone e convite para app bloqueados (testado); modo lento (testado); 3 denúncias ocultam e "menor em risco" oculta na hora (testado); usuário comum não modera (testado); silenciado não escreve (testado).
- Pedidos de música exigem login e limite por pessoa (testado o login).
- Verificação: `php -l` 235 arquivos sem erro; `audit-imports` cobre os dois frontends (119 TS, 344 imports, OK); `tsc` sem erros atribuíveis ao código.

## Notícias da Quebrada (10/12/2026)
- Público só vê matérias publicadas com data alcançada (testado: rascunho e agendada dão 404; agendada aparece após o horário).
- Repórter não publica, não destaca e não altera matéria publicada (testado); editor corrige com errata datada e o endereço não muda (testado); publicada não pode ser excluída (testado).
- HTML removido do corpo ao salvar (testado) e o site não usa `innerHTML`; links e imagens só `https`.
- Assinatura pública sem e-mail do autor (testado); pauta de leitor visível só à redação e e-mail só com autorização (testado).
- Vídeos: HTML de `<iframe>` colado nunca é salvo nem publicado; só ID/URL extraídos e player montado a partir de `youtube-nocookie.com` e do plugin oficial do Facebook (testado com `onload` malicioso e domínio falso `youtube.com.evil.com`); o site confere de novo o domínio antes de exibir; iframe só carrega após o clique.
- Reuniões: só a redação usa e só convidados (ou editores) veem a reunião (testado); só o organizador edita/cancela no Google Agenda (testado); convites só para perfis da redação; ata com controle de versão (testado); falha na criação do Meet não deixa reunião órfã (testado); conexão do Google Agenda exige a mesma conta do login (testado).
- Gemini: conta Google autorizada precisa ser a do login (testado, inclusive e-mail com maiúsculas); `state` de uso único (testado); tokens e chave criptografados e nunca devolvidos (testado); renovação automática do token (testado); limite diário (testado); só perfis da redação (testado); dados do leitor da pauta nunca enviados; resposta passa por `strip_tags`; sugestões do Google em iframe `sandbox` sem scripts.
- Leituras contadas 1 vez por IP a cada 6 h, só total diário (testado). RSS e páginas Open Graph com escape de HTML/XML; tags de artigo, imagem padrão e prévia de editoria testadas. Os três `index.html` têm exatamente as mesmas tags (conferido por script).

## Auditoria de rotas da API (20/12/2026)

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

### Erros corrigidos
1. **`GET /eventos/og-img/{id}.jpg` respondia 500 sempre.** `EvMedia::visible()` chamava estaticamente o método de instância `visible()` (o model também tem `scopeVisible`, e o nome igual faz o PHP chamar o método comum). Trocado por `EvMedia::query()->visible()`. A prévia de compartilhamento (og:image) dos eventos e coberturas nunca funcionava.
2. **`POST /messenger/blocks/{userId}` com pessoa inexistente respondia 500** (violação de chave estrangeira). Agora responde 404 "Pessoa não encontrada.".

### Nomes padronizados
22 nomes de rota que fugiam da convenção do Laravel usada no resto da API foram renomeados (só o nome; URI e comportamento iguais, e nenhum código chamava esses nomes): `create` → `store`, `delete`/`remove` → `destroy`, `list` → `index`. Afeta `barbeiros.*` (feed, painel, fotos, serviços, produtos, bloqueios, campanhas), `marceneiro.*` (pessoas, entregas, propostas, títulos, máquinas, perfis do ERP, arquivos digitais, equipe) e `ads.list` → `ads.index`.

### Novo teste permanente
`tests/Feature/RouteSmokeTest.php`: (a) toda rota de `/api/v1` tem nome no padrão, sem repetição, e aponta para método existente; (b) nenhuma rota responde 500 a corpo vazio ou id inexistente, para visitante, usuário e superadmin (rede externa simulada fora do ar; 503 de integração desligada é aceito). Rota nova entra automaticamente.

### Pendências (não corrigidas aqui)
- **691 das 1.274 rotas não são chamadas por nenhum teste** de comportamento; a lista completa por área está em `docs/ROTAS_SEM_TESTE.md`. As maiores lacunas: Marceneiro (207), Admin (183), Profissionais (67, sem nenhum teste), Motorista (43, sem nenhum teste), Eventos (41, sem nenhum teste), Barbeiros (38). O `RouteSmokeTest` só garante que não há 500 na entrada inválida.
- **Idioma dos caminhos misturado:** Ônibus, Admin, Cultura, Gambiras, Carangos e Imóveis usam caminhos em inglês (`/me/listings`), enquanto Barbeiros, Marceneiro, Motorista e Eventos usam português (`/painel/servicos`, `/coberturas`). Não foi alterado porque mudar URI quebra os apps publicados; manter a escolha de cada módulo e decidir o padrão para módulos novos.
- Nomes de ação fora do CRUD (`save` para gravação única, `toggle`, `decide`, etc.) foram mantidos por descreverem a ação.

## Auditoria da produção: banco e erros registrados (27/12/2026)

Fontes: `laravel.log` dos últimos 7 dias, `error.log`/`access.log` do nginx, log do PostgreSQL, `php artisan db:audit`, `migrate:status`, `failed_jobs`, Supervisor e timers do systemd. Academias sem nenhum erro registrado.

| Verificação | Resultado |
|---|---|
| Serviços (Supervisor, nginx, PHP-FPM, PostgreSQL, Redis) | ✓ todos rodando |
| Migrações pendentes / filas que falharam | ✓ 0 / ✓ 0 |
| Conexões, consultas demoradas, autovacuum, cache | ✓ 9 de 100, nenhuma, em dia, 100% |
| Disco e memória | ✓ 20% do disco, 5 GB livres |

### Erros corrigidos
1. **Backup noturno do banco parou em 27/12** (`daquebrada-backup.service` falhou): `infrastructure/backup/backup-banco.sh` estava no Git sem permissão de execução e a publicação de 27/12 apagou o `chmod +x` feito à mão. O arquivo agora vai executável no Git.
2. **`GET /news/places` (mapa de notícias por estado) respondia 500 no PostgreSQL** (44 vezes em 7 dias): o agrupamento mudava a consulta antes da contagem do nacional, que herdava `ORDER BY total`. No SQLite dos testes passava porque `"total"` desconhecido vira texto. A contagem agora vem antes.
3. **Cadastro pelo Google barrado com foto de perfil longa** (`users.avatar_url` com 500 caracteres): a foto passa a ser guardada só se for https e couber; senão a conta é criada sem foto.
4. **API sem sessão respondia 500 "Route [login] not defined"** quando o pedido não mandava `Accept: application/json`: visitante na API agora recebe 401 em JSON (`redirectGuestsTo`).
5. **`db:audit` crítico:** `Delivery\Models\Push` herdava o cast de `last_used_at`, coluna que `dl_push` não tem.
6. **4 chaves estrangeiras sem índice** (`bb_follows.user_id`, `bb_post_likes.user_id`, `integration_settings.updated_by`, `mc_cutting_plans.finalized_by_user_id`): migração `000089_fk_indexes`.

### Pendências (não corrigidas aqui)
- `wa_messages.agent_id` e `wa_notes.agent_id` sem índice: as tabelas são do WhatsApp CRM (dono `wacrm`), o índice entra pelo esquema do CRM.
- Erros só durante publicações (502 momentâneo do Reverb e do CRM ao reiniciar, "storage sem escrita" na troca de pastas, `view:cache` sem `resources/views`) não afetam o uso.

## Auditoria geral de ponta a ponta (27/12/2026)

Alcance: API, banco, rotinas, 19 sites, app Roku, app do motorista, robô do WhatsApp, painel, mais os repositórios Academias e Lojas (só leitura). Tudo rodou em PostgreSQL 17, como na produção, e não só no SQLite dos testes. O que a auditoria do mesmo dia já tinha conferido dentro do servidor (seção acima) não foi repetido.

| Verificação | Resultado |
|---|---|
| Suíte do servidor em SQLite e em PostgreSQL | ✓ 658 testes em cada um |
| Compilação e testes dos 19 sites, `npm audit` | ✓ sem falha, 0 avisos (7 sites não têm teste próprio) |
| 46 rotinas agendadas no PostgreSQL (rede simulada) | ✓ sem erro |
| 1.821 rotas: acesso de visitante, usuário e administrador | ✓ nenhuma área restrita aberta |
| Isolamento do ERP (`audit-tenant.py`), motores (`*-selftest.php`) | ✓ 474 métodos, 0 achados / ✓ 173 casos |
| 10.920 pedidos com dado quebrado | ✓ 0 respostas 500 depois da correção |
| 19 sites no navegador em 390 px (visitante, usuário, administrador) | ✓ sem erro de JavaScript nem tela cortada nas páginas abertas |
| Segredos nos três repositórios, cópias idênticas, regras permanentes | ✓ |
| Academias: 653 testes, site e gateway | ✓ |

### Erros corrigidos
1. **Excluir a conta deixava quase tudo para trás.** `onibus:process-deletions` só limpava Mecânicos, Delivery e TV. Nos outros sites ficavam telefone, CPF, placa, fotos, documentos enviados (CNH, selfie), chaves do Google e do Mercado Pago, e os anúncios de Imóveis, Carangos e Gambiras seguiam no ar. Agora `Identity/Services/EcosystemPrivacy` cobre todos. O registro que também é de outra pessoa (corrida, venda, avaliação) fica sem identificar quem saiu. `AccountDeletionTest` semeia dados marcados em todas as áreas e varre o banco inteiro atrás deles. **Contas já excluídas antes disto precisam de um repasse: `php artisan onibus:process-deletions --again`** (conferir antes com `--dry-run`).
2. **Aviso de pagamento perdido** (Marceneiros e Barbeiros): se o Mercado Pago ficasse fora do ar na consulta, a API respondia 200 e, no Marceneiros, ainda ignorava a repetição. O pedido pago ficaria em "aguardando pagamento". Agora a falha passageira responde 500 e é processada quando o aviso volta; recusa definitiva (valor diferente) continua em 200. O pagamento pela internet vem desligado de fábrica; não conferi no servidor se algum foi ligado.
3. **Endereço com id fora do formato respondia 500 no PostgreSQL** (texto no lugar de número, número longo demais, UUID inválido em operação e ocorrência). O `RejectMalformedInput` responde 404, ou 422 para texto com byte inválido. No SQLite isso não aparecia.
4. **Lista no lugar de texto** (`?q[]=1`) respondia 500: agora 422. Dez validações `exists` ganharam `integer` antes.
5. **Recusa normal de regra de negócio era gravada como ERROR** no `laravel.log`, escondendo erro de verdade.
6. **Cabeçalhos de segurança:** a página inicial do site central e do Barbeiros perdia todos, e oito sites não tinham `X-Frame-Options`. Corrigido em `production.conf` e `nginx-radio.conf`; **no servidor o Nginx é adaptado à mão, então a publicação precisa levar isso para lá**.
7. **Bibliotecas do `composer.lock`** atualizadas dentro da mesma versão maior: `commonmark`, `phpseclib`, `pki-framework` e `carbon`. `composer audit` sem avisos.
8. **Telas no celular:** conteúdo passando da largura em Imóveis, site central, rádio, Profissionais e Cultura; botões sem nome para leitor de tela no Marceneiros.
9. **CI:** a suíte passa a rodar também em PostgreSQL, com os motores, o robô do WhatsApp e os 12 sites que não eram conferidos.

10. **Mensagem de formulário sem tradução** (achado ao conferir os sites depois da publicação): `APP_LOCALE=pt_BR` sem a pasta `lang/`, então a pessoa lia `validation.required`. Criados `lang/pt_BR/validation.php` e `lang/pt_BR.json`; o `ValidationLanguageTest` confere que toda regra tem frase. Campo novo de tela pública entra em `attributes`.

### Pendências (não corrigidas aqui)
- **Baixar meus dados (`GET /me/export`)** traz só perfil, vínculos, sistemas ligados e operações. Falta o que a pessoa tem nos outros sites (LGPD, direito de acesso).
- **Lojas da Quebrada** (repositório separado, regra 10, só leitura): 75 avisos de segurança em bibliotecas, 10 de gravidade alta, com versões corrigidas disponíveis. Pela leitura do código: cancelar pedido pago não devolve nem avisa se a loja desligou a conta de recebimento; o raio de entrega não é conferido ao fechar o pedido; trocar a senha pelo painel não derruba as entradas abertas. Só 1 arquivo de teste.
- `Pillow` 13.0.0 do robô do WhatsApp tem o CVE-2026-137940, ainda sem versão corrigida publicada. Atualizar assim que sair.
- App do motorista: 3 avisos moderados em ferramentas de compilação do Expo; a correção muda a versão maior.
- `GET /admin/calendars` (calendários de serviço, sem dado pessoal) responde a qualquer pessoa com conta.

### O que não foi conferido
- Por dentro do servidor (já conferido no mesmo dia, seção acima) e, de fora, os endereços que a rede daqui não alcança: notícias, imóveis, gambiras, carangos, cultura, profissionais, cursos, eventos, política, marceneiro, barbeiros, botecos, tv e deliveryfood. O código deles foi compilado e aberto aqui.
- Ações de quem está com a conta aberta (publicar, comprar, agendar) clicando no navegador: foram conferidas pelos testes da API.
- Integrações com credencial real (Mercado Pago, Google, WhatsApp, YouTube), aparelhos e a maioria das rotas listadas em `docs/ROTAS_SEM_TESTE.md`, que segue sem teste de comportamento.

## Pontos de atenção
1. `php artisan install:broadcasting` pode tentar reescrever `bootstrap/app.php` e `routes/channels.php`: recusar a sobrescrita.
2. As versões das dependências foram fixadas em majors conhecidas e estáveis (ex.: React Router 7, Vite 7, TypeScript 5.9), não nas mais recentes do registro npm (React Router 8, Vite 8, TypeScript 7). Atualizar depois de rodar os testes.
3. Placas `DMO0A..` do seed demo são sintéticas; a coluna é única — se colidirem com veículo real, trocar o padrão do DemoSeeder.
5. A contagem de passageiros pode ser inflada por quem gera vários identificadores; o limite por IP reduz, mas não elimina. Tratar como indicativa.
4. Código da empresa usado no pedido de vínculo é o `id` numérico; avaliar código de convite próprio na Fase 2.
6. Anexos da rede não passam por antivírus; recomenda-se ClamAV antes de abrir para todos os profissionais.
7. A integração com o Asaas foi escrita a partir da documentação pública da API v3 e **não foi testada**; homologar em sandbox.
8. Filtros de texto do chat reduzem, mas não substituem, a moderação humana. O site da rádio fala com jovens: a equipe deve acompanhar as salas, principalmente à noite.
