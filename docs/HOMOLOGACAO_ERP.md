# Homologação do ERP/PDV Marceneiros (Fase 8)

O que precisa rodar e ser conferido **no servidor** antes de abrir o ERP para marcenarias reais. Aqui no ambiente de desenvolvimento só rodam os motores, as auditorias estáticas e os builds — os testes Laravel não rodam aqui (o Packagist é bloqueado), então **nada abaixo está marcado como aprovado até ser executado no servidor**.

## 1. Bateria automática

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

## 2. Auditorias estáticas (também rodam aqui)

- `python3 scripts/audit-tenant.py` — todo método do painel que recebe a marcenaria passa por `access->member` (isolamento) e toda rota aponta para um método que existe.
- `python3 scripts/audit-db.py` — colunas e tabelas usadas pelo código existem nas migrações.
- `node scripts/audit-imports.mjs` — imports, namespaces e rotas.
- `php scripts/marcenaria-selftest.php` — motores com casos calculados à mão.

## 3. Roteiro manual com a empresa demo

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

## 4. Fica para depois de credenciais e contratos (não declarar pronto)

- Emissão fiscal (NF-e/NFC-e/NFS-e): preparada e **desligada**; só com certificado, CSC e homologação na SEFAZ/prefeitura.
- Pix e cartão reais: credenciais do Mercado Pago, webhook público e maquininha Point.
- WhatsApp: provedor contratado e modelos aprovados.
- Integração com folha e com rotas/trânsito: dependem de fornecedor e contrato.
