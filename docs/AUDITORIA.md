# Relatório de auditoria — Fase 1

Data: 09/12/2026 · Ambiente: Ubuntu 24.04, PHP 8.3.6, Node 22.23, Redis 7.0 (MySQL ausente) · **Sem `vendor/` e sem `node_modules/`** (decisão do responsável).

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

## Pontos de atenção
1. `php artisan install:broadcasting` pode tentar reescrever `bootstrap/app.php` e `routes/channels.php`: recusar a sobrescrita.
2. As versões das dependências foram fixadas em majors conhecidas e estáveis (ex.: React Router 7, Vite 7, TypeScript 5.9), não nas mais recentes do registro npm (React Router 8, Vite 8, TypeScript 7). Atualizar depois de rodar os testes.
3. Placas `DMO0A..` do seed demo são sintéticas; a coluna é única — se colidirem com veículo real, trocar o padrão do DemoSeeder.
5. A contagem de passageiros pode ser inflada por quem gera vários identificadores; o limite por IP reduz, mas não elimina. Tratar como indicativa.
4. Código da empresa usado no pedido de vínculo é o `id` numérico; avaliar código de convite próprio na Fase 2.
6. Anexos da rede não passam por antivírus; recomenda-se ClamAV antes de abrir para todos os profissionais.
7. A integração com o Asaas foi escrita a partir da documentação pública da API v3 e **não foi testada**; homologar em sandbox.
8. Filtros de texto do chat reduzem, mas não substituem, a moderação humana. O site da rádio fala com jovens: a equipe deve acompanhar as salas, principalmente à noite.
