# Auditoria — ERP/PDV Marceneiros × ERP PROMPT MASTER

Data: 18/12/2026, fim da Fase 8. Conferência seção a seção do ERP PROMPT MASTER (47 seções) contra o código entregue.

Legenda: ✅ implementado e coberto por teste escrito · ◐ parcial ou dependente de credencial/contrato · ✗ não implementado · ⚙ decisão tomada com o responsável.

> **Importante:** os testes Laravel foram escritos para todas as fases, mas **não rodaram neste ambiente** (o Packagist é bloqueado aqui). Aqui rodaram: motores (`marcenaria-selftest.php`, 94 casos), auditorias estáticas (isolamento, banco, imports, preço do PDV) e os builds. A aprovação de cada ✅ depende da bateria no servidor — `bash scripts/erp-bateria.sh` (ver `HOMOLOGACAO_ERP.md`).

## Resumo

| | Seções |
|---|---|
| ✅ | 1–4, 6–10, 13–26, 28–32, 34–43, 45 |
| ◐ | 11–12 (Mercado Pago sem credenciais testadas), 33 (aprovações genéricas, WhatsApp), 44 (testes escritos, a executar), 46 (alguns entregáveis por convenção do projeto) |
| ⚙ | 27 (fiscal preparado e desligado), 5 (identidade dos Marceneiros, não nova) |
| ✗ | nenhuma seção inteira; itens pontuais listados abaixo |

## Seção a seção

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

## Achados desta auditoria (corrigidos)

- Superadmin sem uso por empresa, log de segurança e suporte → implementados (ADR-085).
- Importação de Excel pendente desde a Fase 2 (dependia de biblioteca) → leitor próprio com travas (ADR-085).

- Faltavam comentários internos em projetos e ordens de produção (seção 33) → implementados (`mc_comments`, ADR-084).
- A conferência de rotas da auditoria de isolamento confundia grupos aninhados → corrigida (agora acompanha a pilha de grupos); 0 rotas quebradas.

## Pendências que dependem de terceiros

Emissão fiscal (certificado, CSC, homologação), Mercado Pago real (credenciais, webhook público, Point), WhatsApp (provedor e modelos), folha de pagamento e rotas com trânsito (fornecedor e contrato). Ver `PENDENCIAS.md`.
