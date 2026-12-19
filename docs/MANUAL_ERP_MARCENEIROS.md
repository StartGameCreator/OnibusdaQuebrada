# Manual do ERP/PDV — Marceneiros da Quebrada

Guia de uso por função. Cada pessoa vê no menu só o que o papel e o perfil dela permitem (Equipe › papéis e perfis). O ERP mora dentro do painel da marcenaria (`/painel/{id}`); o cliente usa o próprio site com a conta única do ecossistema.

> Para treinar sem mexer em dados reais, use a **Marcenaria Exemplo (demo)** — veja “Empresa demonstrativa” no fim.

## Primeiros passos (dono ou gerente)

1. **Empresa**: *Minha marcenaria › Editar* — nome, endereço, localização no mapa (usada no roteiro de entregas), dias de produção e garantia.
2. **Equipe**: *Equipe* — convide cada pessoa pelo e-mail da conta do ecossistema e escolha o papel (Gerente, Vendedor, Caixa, Projetista, Operador de corte, Montador, Motorista, Financeiro, Compras). Ajuste perfis se precisar de algo sob medida.
3. **Módulos**: *Configurações › Módulos* — ligue só o que a marcenaria usa.
4. **Catálogo e preços**: *Catálogo* — chapas, fitas e ferragens com o **seu** preço; *Produtos e preços* — itens do balcão, código de barras e tabelas de preço (dá para importar uma planilha **Excel** ou CSV).
5. **Máquinas**: *Máquinas* — cada máquina/posto com custo por hora e intervalo de preventiva (alimenta PCP, custeio e relatórios).
6. **Financeiro**: *Financeiro › Cadastros* — contas bancárias/caixa com saldo inicial, plano de contas e centros de custo.
7. **Pessoas**: *Pessoas › Criar fichas da equipe* e informe o custo/hora de cada um.
8. **Avisos**: *Avisos automáticos* — ligue/desligue e escolha a antecedência.

## Vendedor

- **Pedidos de orçamento** e **Funil (CRM)**: responda o cliente, marque visita técnica, registre cada contato.
- **Clientes**: um cadastro só por cliente (o mesmo do marketplace).
- **Projetos**: descreva, gere pelo motor (módulos e medidas), escolha as chapas, gere o plano de corte e peça a validação técnica.
- **Propostas e contratos**: monte a proposta com etapas de pagamento, envie pelo link ou pela conta do cliente; acompanhe aceite, pedido de alteração ou recusa; gere o contrato pelo modelo.
- **Vendas e orçamentos**: acompanhe cada pedido pelas etapas (aguardando pagamento → pago → produção → pronto → a caminho → montagem → concluído).

## Caixa (PDV de balcão)

- **Abrir o caixa** com o valor de troco, **vender** pelo leitor de código de barras, balança ou busca; desconto acima do limite pede autorização.
- **Pagamento**: dinheiro (troco calculado), Pix e cartão na maquininha — a venda só é “paga” com confirmação (nunca pela tela do cliente).
- **Sem internet**: o PDV continua vendendo e guarda tudo; ao voltar, sincroniza sem duplicar. Pagamento eletrônico feito offline fica “a confirmar”.
- **Sangria, suprimento e fechamento** com conferência por forma de pagamento; diferença precisa de justificativa.
- Comprovante do balcão é **sem valor fiscal** (a emissão fiscal está preparada e desligada).

## Produção (PCP, chão de fábrica, qualidade, máquinas)

- **PCP**: cada pedido pago vira uma ordem de produção; *Gerar etapas* cria corte, fita, furação, montagem e conferência com tempo previsto; programe pela capacidade das máquinas.
- **Chão de fábrica** (celular/tablet): leia a etiqueta da peça (PC-) ou da ordem, *Iniciar / Pausar / Concluir* — o tempo real alimenta custo e relatórios.
- **Chapas e sobras**: cada chapa e sobra tem etiqueta (CH-/SB-), lote e local; reserve para o projeto; sobras voltam a ser usadas no próximo plano.
- **MRP**: mostra o que falta comprar para os pedidos em carteira e até quando pedir.
- **Qualidade**: inspeções por etapa e não conformidades com causa, retrabalho e custo.
- **Máquinas**: manutenção preventiva e corretiva, horas de uso, máquina parada.

## Montador e motorista (celular)

- Em *Entregas e montagens* aparece só o trabalho da sua equipe. Abra o trabalho: endereço e rota no mapa, ligação para o cliente, instruções, projeto 3D, manual de montagem, peças e ferragens.
- **Antes de sair**: marque o checklist de carregamento e leia a etiqueta de cada volume (VOL-). *Saí para a entrega*.
- **No local**: *Cheguei*, fotos do antes/depois, ocorrências (avaria, peça faltando — pedir peça abre chamado para a fábrica).
- **Conclusão**: nome de quem recebeu, CPF/CNPJ (guardado mascarado), assinatura no celular e nota. Sai o **termo de conclusão** com código de conferência. Com ocorrência aberta, o pedido não conclui.
- **Horas e despesas**: em *Minhas horas e despesas*, aponte as horas por projeto e mande despesas com foto do comprovante.

## Financeiro

- **Contas a pagar e a receber**, parcelas, baixa (com juros/desconto), estorno e renegociação; conciliação pelo extrato (OFX/CSV).
- **Cronograma de cobrança** da proposta vira contas a receber na etapa certa do pedido.
- **Fluxo de caixa** realizado e previsto, **DRE** por competência ou caixa, **inadimplência** por idade.
- **Custeio**: custo real de cada projeto (chapas, fitas, ferragens, horas de máquina e de pessoas, terceiros, retrabalho, frete, comissões, impostos, indiretos). “Incompleto” = faltou preço ou custo/hora — o sistema não estima.
- **Comissões, bonificações e reembolsos**: aprovados em Pessoas, viram contas a pagar com um clique (quem lança precisa de permissão do financeiro).
- **Fiscal**: preparado e **desligado** — nada é emitido; documentos aparecem como rascunho sem valor fiscal.

## Gestão (dono e gerente)

- **Painel executivo**: vendas, margem, produção, estoque, financeiro e metas.
- **Assistente**: pergunte “quanto faturei este mês?”, “quais projetos estão atrasados?”, “qual o custo real do guarda-roupa da Carla?”. As respostas vêm dos dados, com o seu acesso; o assistente nunca altera nada.
- **Relatórios**: 29 relatórios (vendas, financeiro, estoque, chapas, produção, pós-venda), por período, em Excel, CSV ou PDF.
- **Pessoas**: fichas, horas com aprovação, produtividade, documentos e treinamentos com validade, conferência da folha para o contador.
- **Assistência técnica**: chamados com sugestão de garantia (a decisão é sua), especificação original das peças, reposição (RP-) no PCP, visita técnica, custo e cobrança fora da garantia.
- **Auditoria**: toda ação importante fica registrada (quem, quando, o quê).
- **Suporte da plataforma**: dúvida ou problema no sistema? *Suporte da plataforma* abre um chamado com a equipe do Marceneiros da Quebrada; a resposta chega no sino.

## Cliente (site, com a conta do ecossistema)

- **Meu portal**: o que falta fazer (orçamento, contrato, pagamento), cada pedido com parcelas, fabricação, entrega, contrato (ler e aceitar), manual de montagem, garantia e assistência; orçamentos, projetos em 3D e visitas.
- **Minhas compras › Assistência**: pedir assistência com fotos, acompanhar e avaliar.
- **Avisos** (sino): orçamento recebido, pagamento confirmado, produção iniciada/concluída, entrega e montagem marcadas, parcela perto do vencimento, garantia acabando.

## Empresa demonstrativa

No servidor: `php artisan marceneiro:demo --member=seu@email:owner --customer=outro@email`

- Cria a **Marcenaria Exemplo (demo)** com equipe, clientes, catálogo e preços fictícios, 5 projetos gerados pelo motor (cozinha, guarda-roupa, estante, lavanderia, rack), orçamentos, pedidos em várias etapas, produção com tempos, 24 vendas de balcão, despesas fixas, entrega concluída com termo, montagem agendada, chamado de assistência e horas da equipe.
- As pessoas fictícias não entram no sistema: `--member=email:papel` liga **contas reais** (dono, gerente, vendedor, caixa, montador…) e `--customer=email` faz uma conta real virar a cliente da cozinha (para ver o portal). Para ligar depois: `--attach`.
- Fica em rascunho, fora do marketplace; nenhum pagamento real, nenhum documento fiscal. Em produção só com `--allow-production`.
- Apagar tudo: `php artisan marceneiro:demo --remove` (contas reais ligadas não são apagadas).
