# ERP/PDV Marceneiros da Quebrada — arquitetura e plano de integração

Documento exigido pela seção 47 do PROMPT MASTER do ERP/PDV (recebido em 14/12/2026): auditoria do que já existe, decisões, mapa das 47 seções e fases. O ERP é um **módulo nativo do Marceneiros** (`marceneiro.daquebrada.app.br`, painel em `/painel/{marcenaria}`), usando a mesma base de dados, o mesmo motor de engenharia e a mesma integração Mercado Pago.

## 1. O que já existe (auditoria de 14/12/2026)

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

## 2. Decisões (onde o prompt e o projeto divergem)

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

## 3. Mapa das 47 seções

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

## 4. Fases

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
