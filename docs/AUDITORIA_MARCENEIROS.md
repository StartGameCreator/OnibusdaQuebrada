# Auditoria — Marceneiros da Quebrada × PROMPT MASTER

Data: 13/12/2026. Objeto: o `onibus-da-quebrada.zip` entregue ao fim da fase 4, conferido contra (a) a pasta de trabalho e (b) o PROMPT MASTER enviado (`4db358bd-attachment.txt`, 1.003 linhas, 30 seções).

Legenda: ✅ implementado · ◐ parcial · ✗ não implementado · ⚙ decisão tomada com o responsável (desvio consciente do prompt).

## 1. Resultado em uma linha

O zip é **idêntico** à pasta de trabalho (nenhum arquivo a mais, a menos ou diferente, fora as pastas excluídas de propósito) e **tudo que foi declarado nas entregas das fases 1 a 4 está nele**. Em relação ao PROMPT MASTER, as fases 1 a 4 estão implementadas com lacunas listadas abaixo; as fases 5 e 6 têm só o modelo de dados. A auditoria achou **2 defeitos reais**, já corrigidos (seção 4).

## 2. Fidelidade do zip

| Conferência | Método | Resultado |
|---|---|---|
| Conteúdo igual à pasta de trabalho | zip extraído em pasta limpa e comparado arquivo a arquivo (`diff -rq`) | **0 diferenças** |
| Exclusões | procura de `node_modules`, `vendor`, `dist`, `.expo`, `.run` e `.env` reais no zip | nenhum incluído |
| Segredos | busca por chaves reais (APP_KEY preenchida, tokens do Mercado Pago, chaves privadas) | nenhum; só `.env.example` com campos vazios |
| Tamanho | — | 4,8 MB compactado, 17 MB extraído |

## 3. Verificações executadas a partir do zip extraído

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

## 4. Defeitos encontrados e corrigidos nesta auditoria

1. **Cadastro de vitrine falhava se a pessoa não tocasse no tipo:** a tela “Seja profissional” começava com o tipo `marcenaria`, que não existe na lista do backend (`empresa`, `autonomo`, `projetista`, `montador`) → erro 422. Corrigido para `empresa`; o texto de “Como funciona” também citava “fornecedor” como tipo de vitrine e foi ajustado.
2. **Variável sobrando:** `marceneiro-web/.env.example` e `vite-env.d.ts` tinham `VITE_MAP_STYLE_URL`, herdada do site do Motorista e não usada. Removida.

## 5. Cobertura do PROMPT MASTER, seção por seção

### 2. Arquitetura tecnológica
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

### 3. Identidade visual — ✅
Amarelo/preto/grafite + tons de madeira, Fluent (superfícies acrílicas), claro/escuro, responsivo (`styles/index.css`, `useTheme`). A identidade do Lojas da Quebrada não estava disponível; foi usada a do ecossistema.

### 4. Perfis
| Perfil | Situação |
|---|---|
| Superadministrador, administrador da plataforma (`woodwork_admin`) | ✅ |
| Cliente final | ✅ |
| Marceneiro autônomo, empresa, projetista, montador (tipos de vitrine) | ✅ |
| Projetista, montador, operador de plano de corte, colaborador (papéis na equipe) | ✅ |
| Fornecedor de materiais e de ferragens | ✗ (só tabela `mc_suppliers`; fase 5) |
| Ambiente isolado por marcenaria, permissões e configurações próprias | ✅ `WorkshopAccess` + `McCatalog::PERMISSIONS` |

### 5. Marketplace de marceneiros
| Item | Situação |
|---|---|
| Vitrine `/profissionais/{slug}` com nome, logo, fotos, vídeos, portfólio por categoria, região, especialidades, avaliações, prazo, serviços, orçamento, chat, agenda de visitas, garantia, dados legais | ✅ |
| Projetos prontos à venda na vitrine | ✗ (projetos digitais não feitos) |
| Checkout individual | ◐ por pedido, desligado até o teste do Mercado Pago |
| Busca por cidade, bairro, distância, especialidade, preço, avaliação, disponibilidade | ✅ |
| Reputação só de serviço contratado | ✅ (avaliação exige pedido concluído) |

### 6. IA para interpretação
| Item | Situação |
|---|---|
| Texto: tipo de móvel, medidas e unidades, requisitos, materiais/acabamentos, ausências, perguntas, dados estruturados, envio ao motor, proposta visual | ✅ (regras + Gemini opcional; prévia 3D no assistente) |
| Calcular componentes e materiais / orçamento preliminar a partir da narrativa | ◐ componentes sim; orçamento só depois que a marcenaria monta (o assistente público não mostra preço) |
| Voz, fotos, esboços, plantas, PDF, desenhos técnicos | ✗ |
| Não inventar medidas; origem, confiança e validação | ✅ trava `numberAppearsIn` + `MarcenariaAi::guard` (testadas) |

### 7. Motor paramétrico
| Item | Situação |
|---|---|
| mm; laterais, bases, tampos, divisórias, prateleiras, portas, gavetas, fundos, travessas, rodapés, recuos, folgas, sobreposições, consumo | ✅ |
| Nichos | ◐ (estante com colunas; sem módulo “nicho” próprio) |
| Encaixes / posicionamento de ferragens / furação | ◐ ligações com quantidades; sem coordenadas de furação |
| Regras: construção, espessura, veio, fita, folgas, limites estruturais (vão de prateleira) | ✅ |
| Tipo de dobradiça/corrediça por modelo, capacidade de carga, especificação do fabricante | ◐ regras práticas genéricas marcadas para conferência; a marcenaria liga sua ferragem à chave do motor, mas o motor não lê regras por modelo |
| Biblioteca de módulos reutilizáveis | ✅ 4 módulos |

### 8. Biblioteca de móveis
✅ balcão, aéreo, guarda-roupa, estante (cobre cozinha por composição de módulos). ✗ closet em L, painel de TV, rack, escrivaninha, mesa, bancada, criado-mudo, cômoda, sapateira, gabinete, comercial, escritório, lavanderia. ✗ marcenaria cadastrar o próprio modelo paramétrico (só regras construtivas).

### 9. Editor 2D/3D
✅ frontal, 3D com rotação 360° e zoom, cotas gerais, alterar dimensões, portas, gavetas, divisórias/vãos, prateleiras, mesma geometria do motor, sem imagem de IA. ◐ esconder frentes (não é simulação de abertura). ✗ vista lateral e superior, vista explodida, cor/material/puxador no editor, simulação de abertura, colisões, ambiente virtual, recálculo automático (exige “Gerar”), edição pelo cliente (o cliente só visualiza).

### 10–11. Materiais, cores e acabamentos
✅ catálogo central + próprio, preço por chapa/m²/m, espessura, formato, veio, SKU, fabricante, categoria, unidade, data do preço. ◐ campos de cor, textura, foto, peso, fornecedor e estoque existem no banco mas não têm tela. ✗ importação CSV/Excel. ✗ biblioteca visual de cores (`mc_material_colors` sem API/tela). ◐ combinar materiais por uso (caixa, frentes, fundo) sim; tampos/detalhes não; recálculo do orçamento em tempo real não.

### 12. Plano de corte
✅ chapa real, espessura, serra, refilo, veio, rotação, quantidades, sobras, separação por material, guilhotina com sequência, várias heurísticas comparadas, chapas, áreas, aproveitamento, sobras, identificação e medidas das peças, PDF (pelo navegador). ◐ restrições de máquina (só serra/refilo/algoritmo). ✗ exportação CSV, Excel, SVG (arquivo), DXF; camada CNC.

### 13. BOM
✅ chapas, peças, fitas, dobradiças, corrediças, puxadores, parafusos, cavilhas, minifix, suportes de prateleira, pés, acessórios (suporte de aéreo, cabideiro). ✗ confirmat, cantoneiras, trilhos, pistões, colas, adesivos, LED (o motor não aplica). ◐ ficha da ferragem: fabricante, modelo, SKU e preço com tela; dimensões, carga, instalação, compatibilidade e fornecedor só no banco.

### 14. Orçamento
✅ chapas efetivas (sem contar desperdício duas vezes), materiais, ferragens, fita, serviços (corte, furação, usinagem, acabamento, mão de obra, projeto, montagem, transporte, deslocamento), custos indiretos, imposto, comissão, margem, desconto, centavos inteiros, 3 modalidades, versionado com validade e retrato de preços. ◐ taxa de pagamento só informada (não entra no preço); ◐ tabela de preços própria: a marcenaria lança os serviços a cada orçamento (não há tabela salva).

### 15. Manual de montagem
✅ identificação do projeto e da marcenaria, dimensões, lista de peças e ferragens, ferramentas, numeração, sequência pelo grafo de ligações (testada), segurança, versão e liberação com checksum. ◐ capa simples. ✗ imagem 3D no PDF (usa vista frontal), vista explodida, instruções ilustradas, posição de ferragens, pontos de fixação, diagramas de furação, acabamento e manutenção, QR para a versão digital.

### 16. Etiquetas
✅ código do projeto e da peça, nome, medidas, material, fita, veio, QR, A4. ✗ cor separada, cliente, marcenaria, impressora térmica.

### 17. Mercado Pago
✅ (escrito, **não testado**) OAuth oficial sem pedir senha, renovação de token, criptografia, checkout por marcenaria, split com `marketplace_fee`, pedido por vendedor, webhook com assinatura, idempotência, validação de valor/moeda, consulta oficial do pagamento, notificação duplicada ignorada, estorno, auditoria, sandbox/produção pelo `live_mode`, nunca aprova pelo navegador, documentação oficial consultada antes. ◐ histórico de transações e estornos por pedido. ✗ relatórios financeiros e conciliação.

### 18. Fluxo de contratação
✅ descrever, medidas, proposta visual, escolher marceneiro, validação técnica, orçamento definitivo, aprovar, pagar (desligado), acompanhar fabricação e entrega, documentação (marcenaria imprime), avaliar. ◐ personalizar e escolher materiais (feito pela marcenaria, não pelo cliente); estimativa de preço para o cliente antes do orçamento. ✅ agendar a montagem (dez/2026). Estados: 15 de 15 usados — “Aguardando aprovação” quando o cliente abre o orçamento e “Em acabamento” entre produção e pronto.

### 19. Projetos digitais — ✅ (dez/2026, ADR-068): pacote do projeto validado, arquivos privados, link temporário, licença; personalização pelo contato com a marcenaria.
### 20. Fornecedores — ✅ (dez/2026, ADR-068): cadastro com aprovação, cotação a partir da lista de materiais, comparação de preço e prazo, compra → conta a pagar → estoque.
### 21. ERP
✅ CRM, leads, projetos, orçamentos, pedidos, sobras, colaboradores, histórico de atendimento (conversas), Kanban de vendas. ✅ (dez/2026, ADR-067/068) Kanban de produção, garantias com gestão, agenda de montagem, contas a pagar/receber, fluxo de caixa, estoque de chapas e ferragens com baixa automática, rentabilidade por pedido, indicador de desperdício, gestão de fornecedores e cotações.

### 22. Comunicação
✅ texto, notificações em tempo real, histórico. ✅ (dez/2026) áudio gravado no navegador, foto, vídeo e PDF como anexos privados; aprovação formal de alterações; preparo para WhatsApp (consentimento, fila, conector não configurado — ADR-069).

### 23. Monetização
✅ comissão, planos grátis/profissional (limites), destaque, tudo configurável pelo superadmin sem percentual no código. ◐ preço de crédito de IA e publicidade de fornecedor só como regra (sem venda/veiculação). ✅ (dez/2026) venda de projetos digitais com comissão própria; assinatura mensal com ativação pela equipe e vencimento automático. ✅ (dez/2026, ADR-069) publicidade patrocinada e de fornecedores pelo sistema de anúncios do ecossistema. ✗ cobrança online de assinaturas, venda de créditos de IA (hoje a IA usa a conta Gemini da própria pessoa: não há crédito da plataforma para vender), serviços premium de engenharia e otimização avançada de corte.

### 24. Banco de dados
✅ todas as entidades da lista existem (prefixo `mc_`; `users`, `roles`, `permissions`, `notifications` e `audit_logs` do ecossistema; o tenant é `mc_workshops`), com FKs, índices (inclusive das FKs no PostgreSQL), transações e isolamento por `workshop_id`. ✗ factories do domínio Marcenaria.

### 25. Estrutura de pastas — ⚙
Integrado ao ecossistema (escolha “Dentro do ecossistema”): um domínio `Marcenaria` com `Engine`, `Models`, `Services`, `Payments`, `Jobs`, `Support` e site `marceneiro-web/`, em vez da árvore de 18 domínios do prompt.

### 26. Segurança
✅ RBAC, isolamento, proteção a IDOR (consulta sempre filtrada pelo tenant), SQL parametrizado, rate limiting, criptografia de credenciais e dados pessoais, auditoria, validação de upload, preço calculado no servidor, limite diário de IA, projeto preliminar marcado, trava de fabricação (validação da mesma versão por número e hash). ◐ backup só antes de cada deploy (`pg_dump`), sem rotina agendada. ✗ remoção de dados pessoais antes de enviar a narrativa ao Gemini.

### 27. Painel do superadmin
✅ marceneiros, clientes, projetos, pedidos, volume, comissões, assinaturas, IA, conversão, geografia, avaliações, fornecedores, planos, regras, especialidades. ✗ reclamações e disputas; custo operacional real (o custo de IA fica 0 porque usa a conta da pessoa).

### 28. Testes obrigatórios
| Teste | Situação |
|---|---|
| Interpretação, conversão de unidades, cálculo dimensional, geometria, plano de corte, sobreposição, veio, desperdício, orçamento, manual, webhook (assinatura), projetos de referência | ✅ executados aqui (41 casos) |
| Versionamento | ◐ determinismo do hash; versões no banco não testadas |
| Compatibilidade de ferragens, colisões | ✗ |
| Isolamento multi-tenant, checkout, idempotência de pagamentos, permissões | ✗ (precisam de testes Feature com banco; nenhum escrito) |

### 29. Fases
| Fase | Situação |
|---|---|
| 1 Fundação | ✅ |
| 2 Engenharia | ✅ com lacunas do editor e da IA multimodal |
| 3 Planejamento industrial | ✅ com lacunas de exportação e do manual ilustrado |
| 4 Comercialização | ◐ sem projetos digitais; Mercado Pago não testado |
| 5 Gestão empresarial | ✗ |
| 6 Homologação | ✗ |

### 30. Entregas
✅ backend, frontend, migrações, seeders, demonstração (4 vitrines fictícias), `.env.example`, OpenAPI, scripts Windows e Linux, deploy, subdomínio (nginx + certbot), manuais, relatório de testes, funcionalidades e pendências (`docs/MARCENEIROS_DA_QUEBRADA.md`, `docs/PENDENCIAS.md`). ◐ Docker: o do ecossistema sobe API, fila, Reverb e banco; os sites (inclusive o Marceneiros) são servidos pelo nginx do servidor, como os demais. ◐ demonstração sem projetos, orçamentos ou pedidos de exemplo.

## 6. Alterações em aplicações existentes (transparência)

O prompt pede “não altere aplicações existentes sem autorização”. A integração ao ecossistema (opção escolhida) mexeu, de forma aditiva, em:

- **Todos os sites** (`frontend` e os 12 sites, mais `motorista-app`): entrada `marceneiro` no `ecosystem.ts`; link no menu e no rodapé; tipo `marceneiro_site` no Messenger.
- **Backend compartilhado:** `RoleSlug` (papel `woodwork_admin`), `RolesAndPermissionsSeeder`, `DatabaseSeeder`, `GoogleAuthController` (app `marceneiro`), `PresenceService`, `config/cors.php`, `config/onibus.php`, `config/services.php`, `.env.example` e `routes/api.php`.
- **Painel administrativo** (`frontend/`): página `/admin/marcenaria`, item no menu, papel no `authStore`.
- **Infra e scripts:**
  - `nginx/production.conf` e `deploy-producao.sh`; o deploy agora roda o self-test antes das migrações e para se ele falhar;
  - `dev-start`/`dev-status` passaram a iniciar e mostrar todos os sites;
  - `generate-og-images.py`, `audit-db.py` e `audit-imports.mjs`.

Nenhuma regra de negócio de outro produto foi alterada; o Lojas da Quebrada não foi tocado.

## 7. Prioridades sugeridas

1. Rodar no servidor: `composer install`, `migrate --seed` e testes Feature de isolamento, permissões, versionamento e idempotência (hoje inexistentes).
2. Testar o Mercado Pago no sandbox (incluindo confirmar se `marketplace_fee` é valor) antes de ligar.
3. Fechar os fluxos do cliente que faltam: agendar montagem, estados “Aguardando aprovação” e “Em acabamento”.
4. Fase 5 (fornecedores, estoque, financeiro, Kanban de produção) e projetos digitais.
5. Lacunas de engenharia: mais modelos, vistas lateral/superior e explodida, exportação DXF/CSV, manual ilustrado com furação, IA multimodal.

## 6. Atualização de 14/12/2026 (ADR-067)
Implementado: testes de integração em `backend/tests/Feature/MarcenariaFlowTest.php` (rodar no servidor), backup diário (`infrastructure/backup`), remoção de dados pessoais antes da IA (`Engine/Redactor`), fluxo do cliente (montagem, anexos, aprovações, estados que faltavam) e gestão (produção, estoque, financeiro, relatórios, garantias). Continua faltando: fornecedores/cotações (seção 20), projetos digitais (19), cobrança de assinaturas e serviços premium (23), factories do domínio e o teste real do Mercado Pago no sandbox.

## 7. Atualização de 14/12/2026 (ADR-068)
Implementado: fornecedores e cotações (seção 20), projetos digitais (19), vigência de planos pagos (23, sem cobrança online). Também corrigida a página "O que vem por aí", que ainda listava como futuras funções já prontas. Continua faltando: cobrança online (assinaturas e créditos de IA), publicidade de fornecedores, serviços premium, WhatsApp, factories do domínio e o teste real do Mercado Pago.

## 8. Atualização de 14/12/2026 (ADR-069)
Implementado: espaços de publicidade no Marceneiros e preparação do WhatsApp. Continua faltando (depende de decisão do dono): cobrança online, créditos de IA da plataforma, serviços premium; provedor de WhatsApp; teste real do Mercado Pago.

## 9. Atualização de 14/12/2026 (ADR-070)
Estrutura de cobrança de segundo nível pronta e **toda liberada**: regras por serviço desligadas, uso medido, carteira pré-paga e repasse ao cliente pelo orçamento. Seção 23: “cobrança por serviços premium de engenharia” e “otimização avançada de corte” agora têm onde ser configuradas (plano de corte, documentos, IA, orçamento), sem valor definido. Continua faltando: recarga online da carteira e cobrança online de planos (dependem da escolha do provedor).

## 10. Atualização de 14/12/2026 (ADR-071)
Itens 9 e 10 do checklist da VPS: prontidão no superadmin, antivírus, S3 nos arquivos privados, conector WhatsApp Cloud API, recarga/planos pelo site, AdSense com consentimento, chamadas de voz e vídeo com TURN temporário. Tudo desligado até a credencial; nada disso foi testado contra os serviços reais.

## 11. Atualização de 14/12/2026 (ADR-072)
Tutorial com balões para cliente, marceneiro e fornecedor. Também corrigido o texto da Visão geral do painel, que ainda dizia que plano de corte, orçamento e pagamento estavam “em desenvolvimento”.
