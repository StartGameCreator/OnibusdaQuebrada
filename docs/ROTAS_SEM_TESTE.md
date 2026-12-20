# Rotas da API sem teste de comportamento

Levantamento de 20/12/2026 (ver `docs/AUDITORIA.md`, seção "Auditoria de rotas da API"). Rotas de `/api/v1` que nenhum teste de `backend/tests` chamou ao rodar a suíte completa (358 testes), medido por um ouvinte de `RouteMatched`. Desde 20/12 todas passam pelo `RouteSmokeTest` (sem 500 com corpo vazio e id inexistente), mas isso não testa o comportamento: cada uma ainda precisa de teste próprio (regra "toda rota criada tem controller implementado e teste").

Total: **691 de 1.274 rotas**.

## marceneiro (207)

| Método | URI | Nome | Ação |
|---|---|---|---|
| GET | `/api/v1/marceneiro/busca` | `api.v1.marceneiro.search` | `MarceneiroPublicController@search` |
| GET | `/api/v1/marceneiro/destaques` | `api.v1.marceneiro.highlights` | `MarceneiroPublicController@highlights` |
| GET | `/api/v1/marceneiro/profissionais/{slug}` | `api.v1.marceneiro.show` | `MarceneiroPublicController@show` |
| GET | `/api/v1/marceneiro/profissionais/{slug}/portfolio` | `api.v1.marceneiro.portfolio` | `MarceneiroPublicController@portfolio` |
| GET | `/api/v1/marceneiro/profissionais/{slug}/avaliacoes` | `api.v1.marceneiro.reviews` | `MarceneiroPublicController@reviews` |
| GET | `/api/v1/marceneiro/profissionais/{slug}/horarios` | `api.v1.marceneiro.slots` | `MarceneiroPublicController@slots` |
| GET | `/api/v1/marceneiro/projetos-digitais` | `api.v1.marceneiro.digital.catalog` | `MarceneiroDigitalController@catalog` |
| GET | `/api/v1/marceneiro/biblioteca` | `api.v1.marceneiro.library` | `MarceneiroProjectController@library` |
| GET | `/api/v1/marceneiro/mercadopago/retorno` | `api.v1.marceneiro.mp.return` | `MarceneiroCommerceController@oauthReturn` |
| GET | `/api/v1/marceneiro/eu` | `api.v1.marceneiro.me` | `MarceneiroMeController@me` |
| POST | `/api/v1/marceneiro/convites/{token}` | `api.v1.marceneiro.invites.accept` | `MarceneiroMeController@acceptInvite` |
| POST | `/api/v1/marceneiro/profissionais/{slug}/orcamento` | `api.v1.marceneiro.quote` | `MarceneiroMeController@requestQuote` |
| POST | `/api/v1/marceneiro/profissionais/{slug}/visitas` | `api.v1.marceneiro.visit` | `MarceneiroMeController@requestVisit` |
| GET | `/api/v1/marceneiro/meus-pedidos` | `api.v1.marceneiro.requests` | `MarceneiroMeController@myRequests` |
| POST | `/api/v1/marceneiro/meus-pedidos/{id}/cancelar` | `api.v1.marceneiro.requests.cancel` | `MarceneiroMeController@cancelRequest` |
| GET | `/api/v1/marceneiro/minhas-visitas` | `api.v1.marceneiro.visits` | `MarceneiroMeController@myVisits` |
| POST | `/api/v1/marceneiro/minhas-visitas/{id}/cancelar` | `api.v1.marceneiro.visits.cancel` | `MarceneiroMeController@cancelVisit` |
| GET | `/api/v1/marceneiro/conversas` | `api.v1.marceneiro.conversations` | `MarceneiroMeController@conversations` |
| GET | `/api/v1/marceneiro/conversas/{id}` | `api.v1.marceneiro.conversations.show` | `MarceneiroMeController@conversation` |
| POST | `/api/v1/marceneiro/conversas/{id}` | `api.v1.marceneiro.conversations.send` | `MarceneiroMeController@send` |
| POST | `/api/v1/marceneiro/pedidos/{id}/avaliar` | `api.v1.marceneiro.orders.review` | `MarceneiroMeController@review` |
| GET | `/api/v1/marceneiro/meus-projetos` | `api.v1.marceneiro.my-projects` | `MarceneiroProjectController@myProjects` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/projetos/{id}` | `api.v1.marceneiro.panel.projects.update` | `MarceneiroProjectController@update` |
| POST | `/api/v1/marceneiro/painel/{workshop}/projetos/{id}/interpretar` | `api.v1.marceneiro.panel.projects.interpret` | `MarceneiroProjectController@interpret` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/projetos/{id}/requisitos/{rid}` | `api.v1.marceneiro.panel.projects.requirements.update` | `MarceneiroProjectController@setRequirement` |
| POST | `/api/v1/marceneiro/painel/{workshop}/projetos/{id}/situacao` | `api.v1.marceneiro.panel.projects.status` | `MarceneiroProjectController@transition` |
| GET | `/api/v1/marceneiro/painel/{workshop}/projetos/{id}/versoes/{number}` | `api.v1.marceneiro.panel.projects.version` | `MarceneiroProjectController@version` |
| GET | `/api/v1/marceneiro/painel/{workshop}/regras-construtivas` | `api.v1.marceneiro.panel.rules` | `MarceneiroProjectController@rules` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/regras-construtivas` | `api.v1.marceneiro.panel.rules.save` | `MarceneiroProjectController@saveRules` |
| GET | `/api/v1/marceneiro/meus-projetos/{id}/orcamentos` | `api.v1.marceneiro.my-projects.quotes` | `MarceneiroCommerceController@myProjectQuotes` |
| POST | `/api/v1/marceneiro/orcamentos/{quoteId}/recusar` | `api.v1.marceneiro.quotes.reject` | `MarceneiroCommerceController@rejectQuote` |
| GET | `/api/v1/marceneiro/minhas-compras` | `api.v1.marceneiro.orders` | `MarceneiroCommerceController@myOrders` |
| GET | `/api/v1/marceneiro/minhas-compras/{orderId}` | `api.v1.marceneiro.orders.show` | `MarceneiroCommerceController@myOrder` |
| GET | `/api/v1/marceneiro/meus-projetos-digitais` | `api.v1.marceneiro.digital.mine` | `MarceneiroDigitalController@mine` |
| GET | `/api/v1/marceneiro/carteira` | `api.v1.marceneiro.wallet` | `MarceneiroDigitalController@myWallet` |
| POST | `/api/v1/marceneiro/carteira/recarga` | `api.v1.marceneiro.wallet.topup` | `MarceneiroDigitalController@topUpMine` |
| GET | `/api/v1/marceneiro/painel/{workshop}/automacoes` | `api.v1.marceneiro.assistant.automations` | `MarceneiroAssistantController@automations` |
| GET | `/api/v1/marceneiro/painel/{workshop}/pessoas/despesas` | `api.v1.marceneiro.people.claims` | `MarceneiroPeopleController@claims` |
| GET | `/api/v1/marceneiro/painel/{workshop}/pessoas/documentos/{doc}` | `api.v1.marceneiro.people.documents.show` | `MarceneiroPeopleController@document` |
| DELETE | `/api/v1/marceneiro/painel/{workshop}/pessoas/documentos/{doc}` | `api.v1.marceneiro.people.documents.destroy` | `MarceneiroPeopleController@deleteDocument` |
| DELETE | `/api/v1/marceneiro/painel/{workshop}/pessoas/treinamentos/{training}` | `api.v1.marceneiro.people.trainings.destroy` | `MarceneiroPeopleController@deleteTraining` |
| POST | `/api/v1/marceneiro/painel/{workshop}/pessoas/{id}/treinamentos` | `api.v1.marceneiro.people.trainings.store` | `MarceneiroPeopleController@addTraining` |
| GET | `/api/v1/marceneiro/painel/{workshop}/entregas/meta` | `api.v1.marceneiro.logistics.meta` | `MarceneiroLogisticsController@meta` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/entregas/veiculos/{id}` | `api.v1.marceneiro.logistics.vehicles.update` | `MarceneiroLogisticsController@saveVehicle` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/entregas/equipes/{id}` | `api.v1.marceneiro.logistics.crews.update` | `MarceneiroLogisticsController@saveCrew` |
| GET | `/api/v1/marceneiro/painel/{workshop}/entregas/roteiro` | `api.v1.marceneiro.logistics.route` | `MarceneiroLogisticsController@route` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/entregas/{id}` | `api.v1.marceneiro.logistics.update` | `MarceneiroLogisticsController@update` |
| POST | `/api/v1/marceneiro/painel/{workshop}/entregas/{id}/volumes` | `api.v1.marceneiro.logistics.volumes` | `MarceneiroLogisticsController@volume` |
| POST | `/api/v1/marceneiro/painel/{workshop}/entregas/ocorrencias/{occ}/resolver` | `api.v1.marceneiro.logistics.occurrences.resolve` | `MarceneiroLogisticsController@resolveOccurrence` |
| POST | `/api/v1/marceneiro/painel/{workshop}/entregas/{id}/fotos` | `api.v1.marceneiro.logistics.photos` | `MarceneiroLogisticsController@photo` |
| GET | `/api/v1/marceneiro/painel/{workshop}/entregas/fotos/{photo}` | `api.v1.marceneiro.logistics.photos.file` | `MarceneiroLogisticsController@photoFile` |
| GET | `/api/v1/marceneiro/painel/{workshop}/assistencia` | `api.v1.marceneiro.logistics.tickets` | `MarceneiroLogisticsController@tickets` |
| POST | `/api/v1/marceneiro/painel/{workshop}/assistencia` | `api.v1.marceneiro.logistics.tickets.store` | `MarceneiroLogisticsController@openTicket` |
| POST | `/api/v1/marceneiro/painel/{workshop}/assistencia/{id}/fotos` | `api.v1.marceneiro.logistics.tickets.photos` | `MarceneiroLogisticsController@ticketPhoto` |
| POST | `/api/v1/marceneiro/assistencia/{ticketId}/fotos` | `api.v1.marceneiro.service.mine.photos` | `MarceneiroLogisticsController@myPhoto` |
| GET | `/api/v1/marceneiro/assistencia/{ticketId}/fotos/{photo}` | `api.v1.marceneiro.service.mine.photos.file` | `MarceneiroLogisticsController@myPhotoFile` |
| GET | `/api/v1/marceneiro/painel/{workshop}/propostas` | `api.v1.marceneiro.proposals.index` | `MarceneiroProposalController@list` |
| POST | `/api/v1/marceneiro/painel/{workshop}/contratos/modelos` | `api.v1.marceneiro.proposals.templates.store` | `MarceneiroProposalController@saveTemplate` |
| GET | `/api/v1/marceneiro/painel/{workshop}/contratos` | `api.v1.marceneiro.proposals.contracts` | `MarceneiroProposalController@contracts` |
| POST | `/api/v1/marceneiro/painel/{workshop}/contratos/{id}/cancelar` | `api.v1.marceneiro.proposals.contracts.cancel` | `MarceneiroProposalController@cancelContract` |
| POST | `/api/v1/marceneiro/painel/{workshop}/financeiro-erp/plano-de-contas` | `api.v1.marceneiro.fin.chart.store` | `MarceneiroFinanceController@saveChart` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/financeiro-erp/plano-de-contas/{id}` | `api.v1.marceneiro.fin.chart.update` | `MarceneiroFinanceController@saveChart` |
| POST | `/api/v1/marceneiro/painel/{workshop}/financeiro-erp/centros-de-custo` | `api.v1.marceneiro.fin.centers.store` | `MarceneiroFinanceController@saveCenter` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/financeiro-erp/centros-de-custo/{id}` | `api.v1.marceneiro.fin.centers.update` | `MarceneiroFinanceController@saveCenter` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/financeiro-erp/contas/{id}` | `api.v1.marceneiro.fin.accounts.update` | `MarceneiroFinanceController@saveAccount` |
| GET | `/api/v1/marceneiro/painel/{workshop}/financeiro-erp/contas/{id}/extrato` | `api.v1.marceneiro.fin.accounts.statement` | `MarceneiroFinanceController@statement` |
| GET | `/api/v1/marceneiro/painel/{workshop}/financeiro-erp/contas/{id}/importacoes` | `api.v1.marceneiro.fin.accounts.imports` | `MarceneiroFinanceController@statements` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/financeiro-erp/recorrencias/{id}` | `api.v1.marceneiro.fin.recurrences.update` | `MarceneiroFinanceController@saveRecurrence` |
| GET | `/api/v1/marceneiro/painel/{workshop}/financeiro-erp/fluxo` | `api.v1.marceneiro.fin.cashflow` | `MarceneiroFinanceController@cashflow` |
| GET | `/api/v1/marceneiro/painel/{workshop}/financeiro-erp/comissoes` | `api.v1.marceneiro.fin.commissions` | `MarceneiroFinanceController@commissions` |
| POST | `/api/v1/marceneiro/painel/{workshop}/financeiro-erp/comissoes` | `api.v1.marceneiro.fin.commissions.pay` | `MarceneiroFinanceController@payCommissions` |
| GET | `/api/v1/marceneiro/painel/{workshop}/financeiro-erp/custeio/rentabilidade` | `api.v1.marceneiro.fin.profitability` | `MarceneiroFinanceController@profitability` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/pcp/config/calendario` | `api.v1.marceneiro.pcp.settings` | `MarceneiroPcpController@saveSettings` |
| POST | `/api/v1/marceneiro/painel/{workshop}/pcp/config/etapas` | `api.v1.marceneiro.pcp.types.store` | `MarceneiroPcpController@saveType` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/pcp/config/etapas/{id}` | `api.v1.marceneiro.pcp.types.update` | `MarceneiroPcpController@saveType` |
| GET | `/api/v1/marceneiro/painel/{workshop}/pcp/ordens/{id}` | `api.v1.marceneiro.pcp.orders.show` | `MarceneiroPcpController@order` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/pcp/ordens/{id}` | `api.v1.marceneiro.pcp.orders.update` | `MarceneiroPcpController@updateOrder` |
| POST | `/api/v1/marceneiro/painel/{workshop}/pcp/ordens/{id}/etapas` | `api.v1.marceneiro.pcp.orders.add_op` | `MarceneiroPcpController@addOperation` |
| GET | `/api/v1/marceneiro/painel/{workshop}/pcp/ordens/{id}/pecas` | `api.v1.marceneiro.pcp.orders.pieces` | `MarceneiroPcpController@pieces` |
| POST | `/api/v1/marceneiro/painel/{workshop}/pcp/ordens/{id}/pecas/gerar` | `api.v1.marceneiro.pcp.orders.pieces.generate` | `MarceneiroPcpController@generatePieces` |
| GET | `/api/v1/marceneiro/painel/{workshop}/pcp/etapas` | `api.v1.marceneiro.pcp.ops` | `MarceneiroPcpController@operations` |
| POST | `/api/v1/marceneiro/painel/{workshop}/pcp/etapas/{id}/fotos` | `api.v1.marceneiro.pcp.ops.photo` | `MarceneiroPcpController@addPhoto` |
| GET | `/api/v1/marceneiro/painel/{workshop}/pcp/fotos/{id}` | `api.v1.marceneiro.pcp.photo` | `MarceneiroPcpController@photo` |
| GET | `/api/v1/marceneiro/painel/{workshop}/qualidade/checklists` | `api.v1.marceneiro.quality.checklists` | `MarceneiroQualityController@checklists` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/qualidade/checklists/{id}` | `api.v1.marceneiro.quality.checklists.update` | `MarceneiroQualityController@saveChecklist` |
| GET | `/api/v1/marceneiro/painel/{workshop}/qualidade/nao-conformidades` | `api.v1.marceneiro.quality.ncs` | `MarceneiroQualityController@list` |
| POST | `/api/v1/marceneiro/painel/{workshop}/qualidade/nao-conformidades` | `api.v1.marceneiro.quality.ncs.store` | `MarceneiroQualityController@create` |
| POST | `/api/v1/marceneiro/painel/{workshop}/qualidade/nao-conformidades/{id}/fotos` | `api.v1.marceneiro.quality.ncs.photo` | `MarceneiroQualityController@addPhoto` |
| GET | `/api/v1/marceneiro/painel/{workshop}/maquinas` | `api.v1.marceneiro.machines.index` | `MarceneiroMachineController@list` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/maquinas/{id}` | `api.v1.marceneiro.machines.update` | `MarceneiroMachineController@save` |
| GET | `/api/v1/marceneiro/painel/{workshop}/manutencoes` | `api.v1.marceneiro.machines.maintenances` | `MarceneiroMachineController@maintenances` |
| POST | `/api/v1/marceneiro/painel/{workshop}/mrp/compras` | `api.v1.marceneiro.machines.mrp.purchase` | `MarceneiroMachineController@mrpPurchase` |
| POST | `/api/v1/marceneiro/painel/{workshop}/estoque-erp/transferir` | `api.v1.marceneiro.stock.transfer` | `MarceneiroStockController@transfer` |
| POST | `/api/v1/marceneiro/painel/{workshop}/estoque-erp/projetos/{project}/corte-concluido` | `api.v1.marceneiro.stock.finish_cutting` | `MarceneiroStockController@finishCutting` |
| GET | `/api/v1/marceneiro/painel/{workshop}/estoque-erp/sobras` | `api.v1.marceneiro.stock.offcuts` | `MarceneiroStockController@offcuts` |
| GET | `/api/v1/marceneiro/painel/{workshop}/estoque-erp/inventarios` | `api.v1.marceneiro.stock.counts` | `MarceneiroStockController@counts` |
| GET | `/api/v1/marceneiro/painel/{workshop}/estoque-erp/inventarios/{id}` | `api.v1.marceneiro.stock.counts.show` | `MarceneiroStockController@count` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/compras/fornecedores/{id}` | `api.v1.marceneiro.purchasing.vendors.update` | `MarceneiroPurchasingController@saveVendor` |
| GET | `/api/v1/marceneiro/painel/{workshop}/compras/pedidos` | `api.v1.marceneiro.purchasing.orders` | `MarceneiroPurchasingController@orders` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/compras/pedidos/{id}` | `api.v1.marceneiro.purchasing.orders.update` | `MarceneiroPurchasingController@saveOrder` |
| POST | `/api/v1/marceneiro/painel/{workshop}/crm/funis` | `api.v1.marceneiro.crm.pipelines.store` | `MarceneiroCrmController@savePipeline` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/crm/funis/{id}` | `api.v1.marceneiro.crm.pipelines.update` | `MarceneiroCrmController@savePipeline` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/crm/negocios/{id}` | `api.v1.marceneiro.crm.deals.update` | `MarceneiroCrmController@saveDeal` |
| POST | `/api/v1/marceneiro/painel/{workshop}/crm/importar-pedidos` | `api.v1.marceneiro.crm.import` | `MarceneiroCrmController@importLeads` |
| GET | `/api/v1/marceneiro/painel/{workshop}/crm/atividades` | `api.v1.marceneiro.crm.activities` | `MarceneiroCrmController@activities` |
| POST | `/api/v1/marceneiro/painel/{workshop}/crm/atividades/{id}/feita` | `api.v1.marceneiro.crm.activities.done` | `MarceneiroCrmController@doneActivity` |
| GET | `/api/v1/marceneiro/painel/{workshop}/pdv/codigo` | `api.v1.marceneiro.pos.lookup` | `MarceneiroPosController@lookup` |
| GET | `/api/v1/marceneiro/painel/{workshop}/pdv/clientes` | `api.v1.marceneiro.pos.customers` | `MarceneiroPosController@customers` |
| GET | `/api/v1/marceneiro/painel/{workshop}/pdv/vendas` | `api.v1.marceneiro.pos.sales` | `MarceneiroPosController@sales` |
| POST | `/api/v1/marceneiro/painel/{workshop}/pdv/vendas/suspender` | `api.v1.marceneiro.pos.sales.suspend` | `MarceneiroPosController@suspend` |
| GET | `/api/v1/marceneiro/painel/{workshop}/pdv/vendas/{id}` | `api.v1.marceneiro.pos.sales.show` | `MarceneiroPosController@sale` |
| DELETE | `/api/v1/marceneiro/painel/{workshop}/pdv/vendas/{id}` | `api.v1.marceneiro.pos.sales.discard` | `MarceneiroPosController@discard` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/pdv/produtos/{id}` | `api.v1.marceneiro.pos.products.update` | `MarceneiroPosController@saveProduct` |
| POST | `/api/v1/marceneiro/painel/{workshop}/pdv/produtos/importar` | `api.v1.marceneiro.pos.products.import` | `MarceneiroPosController@importProducts` |
| POST | `/api/v1/marceneiro/painel/{workshop}/pdv/tabelas` | `api.v1.marceneiro.pos.tables.store` | `MarceneiroPosController@saveTable` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/pdv/tabelas/{id}` | `api.v1.marceneiro.pos.tables.update` | `MarceneiroPosController@saveTable` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/pdv/tabelas/{id}/precos` | `api.v1.marceneiro.pos.tables.prices` | `MarceneiroPosController@tablePrices` |
| POST | `/api/v1/marceneiro/painel/{workshop}/pdv/caixas` | `api.v1.marceneiro.pos.registers.store` | `MarceneiroPosController@saveRegister` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/pdv/caixas/{id}` | `api.v1.marceneiro.pos.registers.update` | `MarceneiroPosController@saveRegister` |
| GET | `/api/v1/marceneiro/painel/{workshop}/pdv/turnos` | `api.v1.marceneiro.pos.sessions` | `MarceneiroPosController@sessions` |
| GET | `/api/v1/marceneiro/painel/{workshop}/pdv/turnos/{id}` | `api.v1.marceneiro.pos.sessions.show` | `MarceneiroPosController@session` |
| GET | `/api/v1/marceneiro/painel/{workshop}/pdv/cobrancas/pendentes` | `api.v1.marceneiro.pos.charges.orphans` | `MarceneiroPosController@orphanCharges` |
| GET | `/api/v1/marceneiro/painel/{workshop}/pdv/cobrancas/{id}` | `api.v1.marceneiro.pos.charges.show` | `MarceneiroPosController@charge` |
| POST | `/api/v1/marceneiro/painel/{workshop}/pdv/cobrancas/{id}/cancelar` | `api.v1.marceneiro.pos.charges.cancel` | `MarceneiroPosController@cancelCharge` |
| GET | `/api/v1/marceneiro/painel/{workshop}/pdv/maquininhas` | `api.v1.marceneiro.pos.terminals` | `MarceneiroPosController@terminals` |
| POST | `/api/v1/marceneiro/painel/{workshop}/pdv/maquininhas/modo-pdv` | `api.v1.marceneiro.pos.terminals.pdv` | `MarceneiroPosController@terminalPdvMode` |
| POST | `/api/v1/marceneiro/painel/{workshop}/pdv/vendas/{id}/email` | `api.v1.marceneiro.pos.sales.email` | `MarceneiroPosController@emailReceipt` |
| GET | `/api/v1/marceneiro/painel/{workshop}/erp/meta` | `api.v1.marceneiro.erp.meta` | `MarceneiroErpController@meta` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/erp/filiais/{id}` | `api.v1.marceneiro.erp.branches.update` | `MarceneiroErpController@saveBranch` |
| POST | `/api/v1/marceneiro/painel/{workshop}/erp/depositos` | `api.v1.marceneiro.erp.warehouses.store` | `MarceneiroErpController@saveWarehouse` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/erp/depositos/{id}` | `api.v1.marceneiro.erp.warehouses.update` | `MarceneiroErpController@saveWarehouse` |
| GET | `/api/v1/marceneiro/painel/{workshop}/erp/perfis` | `api.v1.marceneiro.erp.profiles` | `MarceneiroErpController@profiles` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/erp/perfis/{id}` | `api.v1.marceneiro.erp.profiles.update` | `MarceneiroErpController@saveProfile` |
| DELETE | `/api/v1/marceneiro/painel/{workshop}/erp/perfis/{id}` | `api.v1.marceneiro.erp.profiles.destroy` | `MarceneiroErpController@deleteProfile` |
| GET | `/api/v1/marceneiro/fornecedor` | `api.v1.marceneiro.supplier.me` | `MarceneiroSupplyController@me` |
| DELETE | `/api/v1/marceneiro/fornecedor/cotacoes/{id}/resposta` | `api.v1.marceneiro.supplier.rfqs.withdraw` | `MarceneiroSupplyController@withdraw` |
| GET | `/api/v1/marceneiro/painel/{workshop}/fornecedores` | `api.v1.marceneiro.panel.suppliers` | `MarceneiroSupplyController@directory` |
| GET | `/api/v1/marceneiro/painel/{workshop}/cotacoes` | `api.v1.marceneiro.panel.rfqs` | `MarceneiroSupplyController@index` |
| POST | `/api/v1/marceneiro/painel/{workshop}/cotacoes/{id}/receber` | `api.v1.marceneiro.panel.rfqs.receive` | `MarceneiroSupplyController@receive` |
| POST | `/api/v1/marceneiro/painel/{workshop}/cotacoes/{id}/cancelar` | `api.v1.marceneiro.panel.rfqs.cancel` | `MarceneiroSupplyController@cancel` |
| GET | `/api/v1/marceneiro/painel/{workshop}/projetos-digitais` | `api.v1.marceneiro.panel.digital` | `MarceneiroDigitalController@panelIndex` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/projetos-digitais/{id}` | `api.v1.marceneiro.panel.digital.update` | `MarceneiroDigitalController@panelUpdate` |
| DELETE | `/api/v1/marceneiro/painel/{workshop}/projetos-digitais/{id}/arquivos/{fileId}` | `api.v1.marceneiro.panel.digital.files.destroy` | `MarceneiroDigitalController@panelFileDelete` |
| POST | `/api/v1/marceneiro/painel/{workshop}/projetos-digitais/{id}/capa` | `api.v1.marceneiro.panel.digital.cover` | `MarceneiroDigitalController@panelCover` |
| GET | `/api/v1/marceneiro/painel/{workshop}/plano` | `api.v1.marceneiro.panel.plan` | `MarceneiroDigitalController@plan` |
| POST | `/api/v1/marceneiro/painel/{workshop}/carteira/recarga` | `api.v1.marceneiro.panel.wallet.topup` | `MarceneiroDigitalController@topUpWorkshop` |
| POST | `/api/v1/marceneiro/painel/{workshop}/plano/pagar` | `api.v1.marceneiro.panel.plan.pay` | `MarceneiroDigitalController@payPlan` |
| POST | `/api/v1/marceneiro/conversas/{id}/aprovacoes/{mid}` | `api.v1.marceneiro.conversations.approval` | `MarceneiroOpsController@customerApproval` |
| POST | `/api/v1/marceneiro/painel/{workshop}/conversas/{id}/anexo` | `api.v1.marceneiro.panel.conversations.attach` | `MarceneiroOpsController@panelAttach` |
| POST | `/api/v1/marceneiro/painel/{workshop}/conversas/{id}/aprovacao` | `api.v1.marceneiro.panel.conversations.approval` | `MarceneiroOpsController@panelApproval` |
| POST | `/api/v1/marceneiro/painel/{workshop}/conversas/{id}/chamada` | `api.v1.marceneiro.panel.conversations.call` | `MarceneiroOpsController@panelCall` |
| GET | `/api/v1/marceneiro/painel/{workshop}/producao` | `api.v1.marceneiro.panel.production` | `MarceneiroOpsController@board` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/producao/{id}` | `api.v1.marceneiro.panel.production.move` | `MarceneiroOpsController@moveCard` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/estoque/{id}` | `api.v1.marceneiro.panel.stock.item` | `MarceneiroOpsController@stockItem` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/financeiro/{id}` | `api.v1.marceneiro.panel.finance.update` | `MarceneiroOpsController@financeSave` |
| GET | `/api/v1/marceneiro/painel/{workshop}/financeiro/fluxo` | `api.v1.marceneiro.panel.finance.cashflow` | `MarceneiroOpsController@cashflow` |
| GET | `/api/v1/marceneiro/painel/{workshop}/relatorios` | `api.v1.marceneiro.panel.reports` | `MarceneiroOpsController@reports` |
| GET | `/api/v1/marceneiro/painel/{workshop}/garantias` | `api.v1.marceneiro.panel.warranties` | `MarceneiroOpsController@warranties` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/garantias/{id}` | `api.v1.marceneiro.panel.warranties.update` | `MarceneiroOpsController@warrantyStatus` |
| GET | `/api/v1/marceneiro/painel/{workshop}/projetos/{id}/orcamentos` | `api.v1.marceneiro.panel.projects.quotes` | `MarceneiroCommerceController@quotes` |
| POST | `/api/v1/marceneiro/painel/{workshop}/projetos/{id}/orcamentos/previa` | `api.v1.marceneiro.panel.projects.quotes.preview` | `MarceneiroCommerceController@previewQuote` |
| GET | `/api/v1/marceneiro/painel/{workshop}/vendas/{orderId}` | `api.v1.marceneiro.panel.orders.show` | `MarceneiroCommerceController@order` |
| POST | `/api/v1/marceneiro/painel/{workshop}/vendas/{orderId}/baixa-manual` | `api.v1.marceneiro.panel.orders.offline` | `MarceneiroCommerceController@offlinePayment` |
| POST | `/api/v1/marceneiro/painel/{workshop}/vendas/{orderId}/estorno` | `api.v1.marceneiro.panel.orders.refund` | `MarceneiroCommerceController@refund` |
| GET | `/api/v1/marceneiro/painel/{workshop}/pagamentos/conta` | `api.v1.marceneiro.panel.payments.account` | `MarceneiroCommerceController@account` |
| DELETE | `/api/v1/marceneiro/painel/{workshop}/pagamentos/conta` | `api.v1.marceneiro.panel.payments.disconnect` | `MarceneiroCommerceController@disconnect` |
| GET | `/api/v1/marceneiro/painel/{workshop}/catalogo/materiais` | `api.v1.marceneiro.panel.catalog.materials` | `MarceneiroProductionController@materials` |
| POST | `/api/v1/marceneiro/painel/{workshop}/catalogo/materiais` | `api.v1.marceneiro.panel.catalog.materials.store` | `MarceneiroProductionController@saveMaterial` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/catalogo/materiais/{id}` | `api.v1.marceneiro.panel.catalog.materials.update` | `MarceneiroProductionController@saveMaterial` |
| GET | `/api/v1/marceneiro/painel/{workshop}/catalogo/ferragens` | `api.v1.marceneiro.panel.catalog.hardware` | `MarceneiroProductionController@hardware` |
| POST | `/api/v1/marceneiro/painel/{workshop}/catalogo/ferragens` | `api.v1.marceneiro.panel.catalog.hardware.store` | `MarceneiroProductionController@saveHardware` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/catalogo/ferragens/{id}` | `api.v1.marceneiro.panel.catalog.hardware.update` | `MarceneiroProductionController@saveHardware` |
| GET | `/api/v1/marceneiro/painel/{workshop}/retalhos` | `api.v1.marceneiro.panel.offcuts` | `MarceneiroProductionController@offcuts` |
| POST | `/api/v1/marceneiro/painel/{workshop}/retalhos` | `api.v1.marceneiro.panel.offcuts.store` | `MarceneiroProductionController@saveOffcut` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/retalhos/{id}` | `api.v1.marceneiro.panel.offcuts.update` | `MarceneiroProductionController@saveOffcut` |
| GET | `/api/v1/marceneiro/painel/{workshop}/projetos/{id}/materiais` | `api.v1.marceneiro.panel.projects.materials` | `MarceneiroProductionController@projectMaterials` |
| GET | `/api/v1/marceneiro/painel/{workshop}/projetos/{id}/plano-corte` | `api.v1.marceneiro.panel.projects.plan` | `MarceneiroProductionController@cuttingPlan` |
| GET | `/api/v1/marceneiro/painel/{workshop}/projetos/{id}/lista-materiais` | `api.v1.marceneiro.panel.projects.bom` | `MarceneiroProductionController@bom` |
| GET | `/api/v1/marceneiro/painel/{workshop}/projetos/{id}/montagem` | `api.v1.marceneiro.panel.projects.assembly` | `MarceneiroProductionController@assembly` |
| GET | `/api/v1/marceneiro/painel/{workshop}/projetos/{id}/etiquetas` | `api.v1.marceneiro.panel.projects.labels` | `MarceneiroProductionController@labels` |
| POST | `/api/v1/marceneiro/painel/{workshop}/projetos/{id}/etiquetas/impressas` | `api.v1.marceneiro.panel.projects.labels.printed` | `MarceneiroProductionController@labelsPrinted` |
| GET | `/api/v1/marceneiro/painel/{workshop}/projetos/{id}/documentos` | `api.v1.marceneiro.panel.projects.documents` | `MarceneiroProductionController@documents` |
| POST | `/api/v1/marceneiro/painel/{workshop}/publicar` | `api.v1.marceneiro.panel.submit` | `MarceneiroPanelController@submit` |
| POST | `/api/v1/marceneiro/painel/{workshop}/imagem` | `api.v1.marceneiro.panel.image` | `MarceneiroPanelController@image` |
| POST | `/api/v1/marceneiro/painel/{workshop}/servicos` | `api.v1.marceneiro.panel.offerings.store` | `MarceneiroPanelController@offeringSave` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/servicos/{id}` | `api.v1.marceneiro.panel.offerings.update` | `MarceneiroPanelController@offeringSave` |
| DELETE | `/api/v1/marceneiro/painel/{workshop}/servicos/{id}` | `api.v1.marceneiro.panel.offerings.destroy` | `MarceneiroPanelController@offeringDelete` |
| GET | `/api/v1/marceneiro/painel/{workshop}/portfolio` | `api.v1.marceneiro.panel.portfolio` | `MarceneiroPanelController@portfolio` |
| POST | `/api/v1/marceneiro/painel/{workshop}/portfolio` | `api.v1.marceneiro.panel.portfolio.store` | `MarceneiroPanelController@portfolioSave` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/portfolio/{id}` | `api.v1.marceneiro.panel.portfolio.update` | `MarceneiroPanelController@portfolioSave` |
| DELETE | `/api/v1/marceneiro/painel/{workshop}/portfolio/{id}` | `api.v1.marceneiro.panel.portfolio.destroy` | `MarceneiroPanelController@portfolioDelete` |
| POST | `/api/v1/marceneiro/painel/{workshop}/portfolio/{id}/midia` | `api.v1.marceneiro.panel.portfolio.media` | `MarceneiroPanelController@portfolioMedia` |
| DELETE | `/api/v1/marceneiro/painel/{workshop}/midia/{mediaId}` | `api.v1.marceneiro.panel.media.destroy` | `MarceneiroPanelController@mediaDelete` |
| POST | `/api/v1/marceneiro/painel/{workshop}/pedidos/{id}/situacao` | `api.v1.marceneiro.panel.leads.status` | `MarceneiroPanelController@leadStatus` |
| GET | `/api/v1/marceneiro/painel/{workshop}/clientes` | `api.v1.marceneiro.panel.customers` | `MarceneiroPanelController@customers` |
| POST | `/api/v1/marceneiro/painel/{workshop}/clientes` | `api.v1.marceneiro.panel.customers.store` | `MarceneiroPanelController@customerSave` |
| GET | `/api/v1/marceneiro/painel/{workshop}/visitas` | `api.v1.marceneiro.panel.visits` | `MarceneiroPanelController@visits` |
| POST | `/api/v1/marceneiro/painel/{workshop}/visitas/{id}/{action}` | `api.v1.marceneiro.panel.visits.action` | `MarceneiroPanelController@visitAction` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/agenda` | `api.v1.marceneiro.panel.availability` | `MarceneiroPanelController@availability` |
| GET | `/api/v1/marceneiro/painel/{workshop}/conversas` | `api.v1.marceneiro.panel.conversations` | `MarceneiroPanelController@conversations` |
| GET | `/api/v1/marceneiro/painel/{workshop}/conversas/{id}` | `api.v1.marceneiro.panel.conversations.show` | `MarceneiroPanelController@conversation` |
| POST | `/api/v1/marceneiro/painel/{workshop}/conversas/{id}` | `api.v1.marceneiro.panel.conversations.send` | `MarceneiroPanelController@send` |
| GET | `/api/v1/marceneiro/painel/{workshop}/equipe` | `api.v1.marceneiro.panel.members` | `MarceneiroPanelController@members` |
| PUT | `/api/v1/marceneiro/painel/{workshop}/equipe/{id}` | `api.v1.marceneiro.panel.members.role` | `MarceneiroPanelController@memberRole` |
| DELETE | `/api/v1/marceneiro/painel/{workshop}/equipe/{id}` | `api.v1.marceneiro.panel.members.destroy` | `MarceneiroPanelController@memberRemove` |
| GET | `/api/v1/marceneiro/painel/{workshop}/avaliacoes` | `api.v1.marceneiro.panel.reviews` | `MarceneiroPanelController@reviews` |
| POST | `/api/v1/marceneiro/painel/{workshop}/avaliacoes/{id}/resposta` | `api.v1.marceneiro.panel.reviews.reply` | `MarceneiroPanelController@reviewReply` |

## admin (183)

| Método | URI | Nome | Ação |
|---|---|---|---|
| GET | `/api/v1/admin/barbearia` | `api.v1.admin.barbearia.overview` | `BarbeariaAdminController@overview` |
| GET | `/api/v1/admin/barbearia/barbearias` | `api.v1.admin.barbearia.shops` | `BarbeariaAdminController@shops` |
| POST | `/api/v1/admin/barbearia/barbearias/{id}/suspender` | `api.v1.admin.barbearia.suspend` | `BarbeariaAdminController@suspend` |
| POST | `/api/v1/admin/barbearia/loja/ligar` | `api.v1.admin.barbearia.store.connect` | `BarbeariaAdminController@storeConnect` |
| GET | `/api/v1/admin/barbearia/loja/produtos` | `api.v1.admin.barbearia.store.products` | `BarbeariaAdminController@storeProducts` |
| POST | `/api/v1/admin/barbearia/loja/produtos/{id}/destaque` | `api.v1.admin.barbearia.store.feature` | `BarbeariaAdminController@feature` |
| GET | `/api/v1/admin/marcenaria` | `api.v1.admin.marcenaria.overview` | `MarcenariaAdminController@overview` |
| GET | `/api/v1/admin/marcenaria/vitrines` | `api.v1.admin.marcenaria.workshops` | `MarcenariaAdminController@workshops` |
| GET | `/api/v1/admin/marcenaria/vitrines/{id}` | `api.v1.admin.marcenaria.workshops.show` | `MarcenariaAdminController@workshop` |
| POST | `/api/v1/admin/marcenaria/vitrines/{id}/decidir` | `api.v1.admin.marcenaria.workshops.decide` | `MarcenariaAdminController@decide` |
| GET | `/api/v1/admin/marcenaria/regras` | `api.v1.admin.marcenaria.settings` | `MarcenariaAdminController@settings` |
| PUT | `/api/v1/admin/marcenaria/regras` | `api.v1.admin.marcenaria.settings.save` | `MarcenariaAdminController@saveSettings` |
| GET | `/api/v1/admin/marcenaria/planos` | `api.v1.admin.marcenaria.plans` | `MarcenariaAdminController@plans` |
| POST | `/api/v1/admin/marcenaria/planos` | `api.v1.admin.marcenaria.plans.store` | `MarcenariaAdminController@savePlan` |
| PUT | `/api/v1/admin/marcenaria/planos/{id}` | `api.v1.admin.marcenaria.plans.update` | `MarcenariaAdminController@savePlan` |
| POST | `/api/v1/admin/marcenaria/especialidades` | `api.v1.admin.marcenaria.specialties.store` | `MarcenariaAdminController@saveSpecialty` |
| PUT | `/api/v1/admin/marcenaria/especialidades/{id}` | `api.v1.admin.marcenaria.specialties.update` | `MarcenariaAdminController@saveSpecialty` |
| GET | `/api/v1/admin/marcenaria/fornecedores` | `api.v1.admin.marcenaria.suppliers` | `MarcenariaAdminController@suppliers` |
| POST | `/api/v1/admin/marcenaria/fornecedores/{id}/decidir` | `api.v1.admin.marcenaria.suppliers.decide` | `MarcenariaAdminController@decideSupplier` |
| GET | `/api/v1/admin/marcenaria/projetos-digitais` | `api.v1.admin.marcenaria.digital` | `MarcenariaAdminController@digital` |
| POST | `/api/v1/admin/marcenaria/projetos-digitais/{id}/suspender` | `api.v1.admin.marcenaria.digital.suspend` | `MarcenariaAdminController@suspendDigital` |
| GET | `/api/v1/admin/marcenaria/assinaturas` | `api.v1.admin.marcenaria.subscriptions` | `MarcenariaAdminController@subscriptions` |
| POST | `/api/v1/admin/marcenaria/vitrines/{id}/plano/cancelar` | `api.v1.admin.marcenaria.plans.cancel` | `MarcenariaAdminController@cancelPlan` |
| PUT | `/api/v1/admin/marcenaria/vitrines/{id}/modulos` | `api.v1.admin.marcenaria.workshops.modules` | `MarcenariaAdminController@workshopModules` |
| GET | `/api/v1/admin/marcenaria/cobrancas` | `api.v1.admin.marcenaria.charges` | `MarcenariaAdminController@charges` |
| PUT | `/api/v1/admin/marcenaria/cobrancas/{feature}` | `api.v1.admin.marcenaria.charges.save` | `MarcenariaAdminController@saveCharge` |
| POST | `/api/v1/admin/marcenaria/carteiras` | `api.v1.admin.marcenaria.wallets.entry` | `MarcenariaAdminController@walletEntry` |
| GET | `/api/v1/admin/marcenaria/suporte/{id}` | `api.v1.admin.marcenaria.support.show` | `MarcenariaAdminController@supportShow` |
| GET | `/api/v1/admin/motorista` | `api.v1.admin.motorista.overview` | `MotoristaAdminController@overview` |
| GET | `/api/v1/admin/motorista/motoristas` | `api.v1.admin.motorista.drivers` | `MotoristaAdminController@index` |
| GET | `/api/v1/admin/motorista/motoristas/{id}` | `api.v1.admin.motorista.drivers.show` | `MotoristaAdminController@show` |
| POST | `/api/v1/admin/motorista/motoristas/{id}/decidir` | `api.v1.admin.motorista.drivers.decide` | `MotoristaAdminController@decide` |
| GET | `/api/v1/admin/motorista/documentos/{id}` | `api.v1.admin.motorista.docs.file` | `MotoristaAdminController@docFile` |
| POST | `/api/v1/admin/motorista/documentos/{id}` | `api.v1.admin.motorista.docs.decide` | `MotoristaAdminController@docDecide` |
| POST | `/api/v1/admin/motorista/veiculos/{id}` | `api.v1.admin.motorista.vehicles.decide` | `MotoristaAdminController@vehicleDecide` |
| GET | `/api/v1/admin/motorista/radar` | `api.v1.admin.motorista.radar` | `MotoristaAdminController@radar` |
| GET | `/api/v1/admin/motorista/corridas` | `api.v1.admin.motorista.rides` | `MotoristaAdminController@rides` |
| GET | `/api/v1/admin/motorista/promocoes` | `api.v1.admin.motorista.promos` | `MotoristaAdminController@promos` |
| POST | `/api/v1/admin/motorista/promocoes` | `api.v1.admin.motorista.promos.store` | `MotoristaAdminController@promoStore` |
| PUT | `/api/v1/admin/motorista/promocoes/{id}` | `api.v1.admin.motorista.promos.update` | `MotoristaAdminController@promoUpdate` |
| DELETE | `/api/v1/admin/motorista/promocoes/{id}` | `api.v1.admin.motorista.promos.destroy` | `MotoristaAdminController@promoDelete` |
| GET | `/api/v1/admin/eventos` | `api.v1.admin.eventos.overview` | `EventosAdminController@overview` |
| POST | `/api/v1/admin/eventos/{type}/{id}/decidir` | `api.v1.admin.eventos.review` | `EventosAdminController@review` |
| POST | `/api/v1/admin/eventos/remocoes/{id}` | `api.v1.admin.eventos.removal` | `EventosAdminController@removal` |
| POST | `/api/v1/admin/eventos/comentarios/{id}` | `api.v1.admin.eventos.comment` | `EventosAdminController@comment` |
| POST | `/api/v1/admin/eventos/fotos/{id}/ocultar` | `api.v1.admin.eventos.photo` | `EventosAdminController@hidePhoto` |
| GET | `/api/v1/admin/cursos` | `api.v1.admin.cursos.index` | `CoursesAdminController@index` |
| POST | `/api/v1/admin/cursos` | `api.v1.admin.cursos.store` | `CoursesAdminController@store` |
| POST | `/api/v1/admin/cursos/video-preview` | `api.v1.admin.cursos.preview` | `CoursesAdminController@preview` |
| POST | `/api/v1/admin/cursos/content-preview` | `api.v1.admin.cursos.content-preview` | `CoursesAdminController@contentPreview` |
| GET | `/api/v1/admin/cursos/{course}` | `api.v1.admin.cursos.show` | `CoursesAdminController@show` |
| PUT | `/api/v1/admin/cursos/{course}` | `api.v1.admin.cursos.update` | `CoursesAdminController@update` |
| POST | `/api/v1/admin/cursos/{course}/status` | `api.v1.admin.cursos.status` | `CoursesAdminController@status` |
| DELETE | `/api/v1/admin/cursos/{course}` | `api.v1.admin.cursos.destroy` | `CoursesAdminController@destroy` |
| POST | `/api/v1/admin/cursos/{course}/aulas` | `api.v1.admin.cursos.lessons.store` | `CoursesAdminController@lessonStore` |
| POST | `/api/v1/admin/cursos/{course}/aulas/ordem` | `api.v1.admin.cursos.lessons.order` | `CoursesAdminController@reorder` |
| PUT | `/api/v1/admin/cursos/aulas/{lesson}` | `api.v1.admin.cursos.lessons.update` | `CoursesAdminController@lessonUpdate` |
| DELETE | `/api/v1/admin/cursos/aulas/{lesson}` | `api.v1.admin.cursos.lessons.destroy` | `CoursesAdminController@lessonDestroy` |
| POST | `/api/v1/admin/companies` | `api.v1.admin.companies.store` | `CompanyController@store` |
| PUT | `/api/v1/admin/companies/{company}` | `api.v1.admin.companies.update` | `CompanyController@update` |
| GET | `/api/v1/admin/companies/{company}/alert-rules` | `api.v1.admin.companies.alert-rules.index` | `CompanyAlertRuleController@index` |
| PUT | `/api/v1/admin/companies/{company}/alert-rules/{rule}` | `api.v1.admin.companies.alert-rules.update` | `CompanyAlertRuleController@update` |
| DELETE | `/api/v1/admin/companies/{company}/alert-rules/{rule}` | `api.v1.admin.companies.alert-rules.destroy` | `CompanyAlertRuleController@destroy` |
| POST | `/api/v1/admin/companies/{company}/notifications/read` | `api.v1.admin.companies.notifications.read` | `CompanyAlertRuleController@markRead` |
| POST | `/api/v1/admin/vehicles` | `api.v1.admin.vehicles.store` | `VehicleController@store` |
| DELETE | `/api/v1/admin/trackers/{tracker}` | `api.v1.admin.trackers.destroy` | `TrackerDeviceController@destroy` |
| GET | `/api/v1/admin/lines` | `api.v1.admin.lines.index` | `TransitLineController@index` |
| POST | `/api/v1/admin/lines` | `api.v1.admin.lines.store` | `TransitLineController@store` |
| PUT | `/api/v1/admin/lines/{line}` | `api.v1.admin.lines.update` | `TransitLineController@update` |
| POST | `/api/v1/admin/lines/{line}/variants` | `api.v1.admin.lines.variants.store` | `TransitLineController@storeVariant` |
| PUT | `/api/v1/admin/variants/{variant}` | `api.v1.admin.variants.update` | `TransitLineController@updateVariant` |
| GET | `/api/v1/admin/calendars` | `api.v1.admin.calendars.index` | `ScheduleController@calendars` |
| GET | `/api/v1/admin/variants/{variant}/schedules` | `api.v1.admin.variants.schedules.index` | `ScheduleController@index` |
| PUT | `/api/v1/admin/variants/{variant}/schedules` | `api.v1.admin.variants.schedules.replace` | `ScheduleController@replace` |
| POST | `/api/v1/admin/stops` | `api.v1.admin.stops.store` | `BusStopController@store` |
| GET | `/api/v1/admin/stops` | `api.v1.admin.stops.index` | `DataManagementController@stops` |
| PUT | `/api/v1/admin/stops/{stop}` | `api.v1.admin.stops.update` | `DataManagementController@updateStop` |
| GET | `/api/v1/admin/terminals` | `api.v1.admin.terminals.index` | `DataManagementController@terminals` |
| POST | `/api/v1/admin/terminals` | `api.v1.admin.terminals.store` | `DataManagementController@storeTerminal` |
| PUT | `/api/v1/admin/terminals/{terminal}` | `api.v1.admin.terminals.update` | `DataManagementController@updateTerminal` |
| GET | `/api/v1/admin/holidays` | `api.v1.admin.holidays.index` | `DataManagementController@holidays` |
| POST | `/api/v1/admin/holidays` | `api.v1.admin.holidays.store` | `DataManagementController@storeHoliday` |
| DELETE | `/api/v1/admin/holidays/{holiday}` | `api.v1.admin.holidays.destroy` | `DataManagementController@destroyHoliday` |
| POST | `/api/v1/admin/cultura/restore/{type}/{id}` | `api.v1.admin.cultura.restore` | `CulturaAdminController@restore` |
| GET | `/api/v1/admin/cultura/profiles` | `api.v1.admin.cultura.profiles.index` | `CulturaAdminController@profiles` |
| GET | `/api/v1/admin/cultura/profiles/{profileId}/credentials` | `api.v1.admin.cultura.credentials.index` | `CulturaAdminController@credentials` |
| PUT | `/api/v1/admin/cultura/news/sources/{source}` | `api.v1.admin.cultura.news.sources.update` | `CulturaNewsAdminController@update` |
| DELETE | `/api/v1/admin/cultura/news/sources/{source}` | `api.v1.admin.cultura.news.sources.destroy` | `CulturaNewsAdminController@destroy` |
| GET | `/api/v1/admin/cultura/news/items` | `api.v1.admin.cultura.news.items.index` | `CulturaNewsAdminController@items` |
| GET | `/api/v1/admin/cultura/plans` | `api.v1.admin.cultura.plans.index` | `CulturaAdminController@plans` |
| PUT | `/api/v1/admin/cultura/plans/{plan}` | `api.v1.admin.cultura.plans.update` | `CulturaAdminController@savePlan` |
| GET | `/api/v1/admin/profissionais/overview` | `api.v1.admin.profissionais.overview` | `ProsAdminController@overview` |
| GET | `/api/v1/admin/profissionais/online` | `api.v1.admin.profissionais.online` | `ProsAdminController@online` |
| GET | `/api/v1/admin/profissionais/reports` | `api.v1.admin.profissionais.reports.index` | `ProsAdminController@reports` |
| POST | `/api/v1/admin/profissionais/reports/{id}/resolve` | `api.v1.admin.profissionais.reports.resolve` | `ProsAdminController@resolve` |
| GET | `/api/v1/admin/profissionais/profiles` | `api.v1.admin.profissionais.profiles.index` | `ProsAdminController@profiles` |
| POST | `/api/v1/admin/profissionais/profiles/{id}/status` | `api.v1.admin.profissionais.profiles.status` | `ProsAdminController@profileStatus` |
| POST | `/api/v1/admin/profissionais/profiles/{id}/plan` | `api.v1.admin.profissionais.profiles.plan` | `ProsAdminController@activatePlan` |
| POST | `/api/v1/admin/profissionais/profiles/{id}/plan/cancel` | `api.v1.admin.profissionais.profiles.plan.cancel` | `ProsAdminController@cancelPlan` |
| POST | `/api/v1/admin/profissionais/profiles/{id}/credits` | `api.v1.admin.profissionais.profiles.credits` | `ProsAdminController@credits` |
| GET | `/api/v1/admin/profissionais/profiles/{id}/ledger` | `api.v1.admin.profissionais.profiles.ledger` | `ProsAdminController@ledger` |
| POST | `/api/v1/admin/profissionais/reviews/{id}/visibility` | `api.v1.admin.profissionais.reviews.visibility` | `ProsAdminController@reviewVisibility` |
| GET | `/api/v1/admin/profissionais/verifications` | `api.v1.admin.profissionais.verifications.index` | `ProsAdminController@verifications` |
| GET | `/api/v1/admin/profissionais/credentials` | `api.v1.admin.profissionais.credentials.index` | `ProsAdminController@credentials` |
| POST | `/api/v1/admin/profissionais/credentials/{id}/verify` | `api.v1.admin.profissionais.credentials.verify` | `ProsAdminController@verifyCredential` |
| POST | `/api/v1/admin/profissionais/verifications` | `api.v1.admin.profissionais.verifications.decide` | `ProsAdminController@decide` |
| GET | `/api/v1/admin/profissionais/verification-files/{id}` | `api.v1.admin.profissionais.verification-files.show` | `ProsAdminController@verificationFile` |
| GET | `/api/v1/admin/profissionais/categories` | `api.v1.admin.profissionais.categories.index` | `ProsAdminController@categories` |
| POST | `/api/v1/admin/profissionais/categories` | `api.v1.admin.profissionais.categories.store` | `ProsAdminController@saveCategory` |
| PUT | `/api/v1/admin/profissionais/categories/{id}` | `api.v1.admin.profissionais.categories.update` | `ProsAdminController@saveCategory` |
| GET | `/api/v1/admin/profissionais/settings` | `api.v1.admin.profissionais.settings` | `ProsAdminController@settings` |
| PUT | `/api/v1/admin/profissionais/settings` | `api.v1.admin.profissionais.settings.save` | `ProsAdminController@saveSettings` |
| GET | `/api/v1/admin/profissionais/plans` | `api.v1.admin.profissionais.plans.index` | `ProsAdminController@plans` |
| POST | `/api/v1/admin/profissionais/plans` | `api.v1.admin.profissionais.plans.store` | `ProsAdminController@savePlan` |
| PUT | `/api/v1/admin/profissionais/plans/{id}` | `api.v1.admin.profissionais.plans.update` | `ProsAdminController@savePlan` |
| POST | `/api/v1/admin/profissionais/packages` | `api.v1.admin.profissionais.packages.store` | `ProsAdminController@savePackage` |
| PUT | `/api/v1/admin/profissionais/packages/{id}` | `api.v1.admin.profissionais.packages.update` | `ProsAdminController@savePackage` |
| GET | `/api/v1/admin/profissionais/sponsorships` | `api.v1.admin.profissionais.sponsorships.index` | `ProsAdminController@sponsorships` |
| POST | `/api/v1/admin/profissionais/sponsorships` | `api.v1.admin.profissionais.sponsorships.store` | `ProsAdminController@saveSponsorship` |
| PUT | `/api/v1/admin/profissionais/sponsorships/{id}` | `api.v1.admin.profissionais.sponsorships.update` | `ProsAdminController@saveSponsorship` |
| POST | `/api/v1/admin/carangos/reports/{report}/resolve` | `api.v1.admin.carangos.reports.resolve` | `CarangosModerationController@resolveReport` |
| GET | `/api/v1/admin/carangos/dealers` | `api.v1.admin.carangos.dealers.index` | `CarangosModerationController@dealers` |
| POST | `/api/v1/admin/carangos/event-reports/{report}/resolve` | `api.v1.admin.carangos.event-reports.resolve` | `CarangosModerationController@resolveEventReport` |
| GET | `/api/v1/admin/gambiras/queue` | `api.v1.admin.gambiras.queue` | `GambirasModerationController@queue` |
| POST | `/api/v1/admin/gambiras/listings/{listing}/decide` | `api.v1.admin.gambiras.listings.decide` | `GambirasModerationController@decide` |
| POST | `/api/v1/admin/gambiras/reports/{report}/resolve` | `api.v1.admin.gambiras.reports.resolve` | `GambirasModerationController@resolveReport` |
| GET | `/api/v1/admin/imoveis/listings` | `api.v1.admin.imoveis.listings.index` | `RealEstateModerationController@index` |
| GET | `/api/v1/admin/imoveis/reports` | `api.v1.admin.imoveis.reports.index` | `RealEstateModerationController@reports` |
| POST | `/api/v1/admin/imoveis/reports/{report}/resolve` | `api.v1.admin.imoveis.reports.resolve` | `RealEstateModerationController@resolveReport` |
| PATCH | `/api/v1/admin/imoveis/advertisers/{userId}` | `api.v1.admin.imoveis.advertisers.update` | `RealEstateModerationController@advertiser` |
| POST | `/api/v1/admin/messenger/users/{userId}/unban` | `api.v1.admin.messenger.users.unban` | `MessengerModerationController@unban` |
| GET | `/api/v1/admin/system-health/events` | `api.v1.admin.system-health.events` | `SystemHealthController@events` |
| GET | `/api/v1/admin/system-health/database` | `api.v1.admin.system-health.database` | `SystemHealthController@database` |
| POST | `/api/v1/admin/system-health/database/run` | `api.v1.admin.system-health.database.run` | `SystemHealthController@databaseRun` |
| GET | `/api/v1/admin/system-health/failed-jobs` | `api.v1.admin.system-health.failed-jobs.index` | `SystemHealthController@failedJobs` |
| POST | `/api/v1/admin/system-health/failed-jobs/{uuid}/retry` | `api.v1.admin.system-health.failed-jobs.retry` | `SystemHealthController@retryJob` |
| DELETE | `/api/v1/admin/system-health/failed-jobs/{uuid}` | `api.v1.admin.system-health.failed-jobs.forget` | `SystemHealthController@forgetJob` |
| GET | `/api/v1/admin/radio/audience/live` | `api.v1.admin.radio.audience.live` | `RadioAudienceController@live` |
| DELETE | `/api/v1/admin/radio/programs/{program}` | `api.v1.admin.radio.programs.destroy` | `RadioController@destroyProgram` |
| PUT | `/api/v1/admin/radio/azuracast` | `api.v1.admin.radio.azuracast.update` | `RadioAzuraCastController@update` |
| GET | `/api/v1/admin/radio/azuracast/overview` | `api.v1.admin.radio.azuracast.overview` | `RadioAzuraCastController@overview` |
| POST | `/api/v1/admin/radio/azuracast/control` | `api.v1.admin.radio.azuracast.control` | `RadioAzuraCastController@control` |
| GET | `/api/v1/admin/radio/azuracast/playlists` | `api.v1.admin.radio.azuracast.playlists.index` | `RadioAzuraCastController@playlists` |
| POST | `/api/v1/admin/radio/azuracast/playlists` | `api.v1.admin.radio.azuracast.playlists.store` | `RadioAzuraCastController@storePlaylist` |
| PUT | `/api/v1/admin/radio/azuracast/playlists/{playlist}` | `api.v1.admin.radio.azuracast.playlists.update` | `RadioAzuraCastController@updatePlaylist` |
| PUT | `/api/v1/admin/radio/azuracast/playlists/{playlist}/toggle` | `api.v1.admin.radio.azuracast.playlists.toggle` | `RadioAzuraCastController@togglePlaylist` |
| DELETE | `/api/v1/admin/radio/azuracast/playlists/{playlist}` | `api.v1.admin.radio.azuracast.playlists.destroy` | `RadioAzuraCastController@destroyPlaylist` |
| POST | `/api/v1/admin/radio/azuracast/streamers` | `api.v1.admin.radio.azuracast.streamers.store` | `RadioAzuraCastController@storeStreamer` |
| PUT | `/api/v1/admin/radio/azuracast/streamers/{streamer}` | `api.v1.admin.radio.azuracast.streamers.update` | `RadioAzuraCastController@updateStreamer` |
| DELETE | `/api/v1/admin/radio/azuracast/streamers/{streamer}` | `api.v1.admin.radio.azuracast.streamers.destroy` | `RadioAzuraCastController@destroyStreamer` |
| GET | `/api/v1/admin/radio/azuracast/files` | `api.v1.admin.radio.azuracast.files.index` | `RadioAzuraCastController@files` |
| POST | `/api/v1/admin/radio/azuracast/files` | `api.v1.admin.radio.azuracast.files.upload` | `RadioAzuraCastController@upload` |
| GET | `/api/v1/admin/meetings/people` | `api.v1.admin.meetings.people` | `MeetingController@people` |
| DELETE | `/api/v1/admin/meetings/google` | `api.v1.admin.meetings.google.disconnect` | `MeetingController@disconnectGoogle` |
| PUT | `/api/v1/admin/meetings/{meeting}` | `api.v1.admin.meetings.update` | `MeetingController@update` |
| POST | `/api/v1/admin/meetings/{meeting}/summary` | `api.v1.admin.meetings.summary` | `MeetingController@summary` |
| PATCH | `/api/v1/admin/meetings/tasks/{task}` | `api.v1.admin.meetings.tasks.update` | `MeetingController@updateTask` |
| DELETE | `/api/v1/admin/meetings/tasks/{task}` | `api.v1.admin.meetings.tasks.destroy` | `MeetingController@destroyTask` |
| PUT | `/api/v1/admin/ai/api-key` | `api.v1.admin.ai.api-key` | `NewsAiController@saveApiKey` |
| DELETE | `/api/v1/admin/ai/credentials` | `api.v1.admin.ai.credentials.destroy` | `NewsAiController@disconnect` |
| POST | `/api/v1/admin/ai/factcheck` | `api.v1.admin.ai.factcheck` | `NewsAiController@factcheck` |
| GET | `/api/v1/admin/news/articles` | `api.v1.admin.news.articles.index` | `NewsAdminController@index` |
| GET | `/api/v1/admin/news/articles/{article}` | `api.v1.admin.news.articles.show` | `NewsAdminController@show` |
| POST | `/api/v1/admin/news/articles/{article}/cover` | `api.v1.admin.news.articles.cover` | `NewsAdminController@cover` |
| POST | `/api/v1/admin/news/images` | `api.v1.admin.news.images.store` | `NewsAdminController@image` |
| GET | `/api/v1/admin/news/categories` | `api.v1.admin.news.categories.index` | `NewsAdminController@categories` |
| POST | `/api/v1/admin/news/categories` | `api.v1.admin.news.categories.store` | `NewsAdminController@storeCategory` |
| PUT | `/api/v1/admin/news/categories/{category}` | `api.v1.admin.news.categories.update` | `NewsAdminController@updateCategory` |
| PATCH | `/api/v1/admin/news/tips/{tip}` | `api.v1.admin.news.tips.update` | `NewsAdminController@updateTip` |
| GET | `/api/v1/admin/radio/chat-rooms` | `api.v1.admin.radio.chat-rooms.index` | `RadioChatController@adminRooms` |
| POST | `/api/v1/admin/radio/chat-rooms` | `api.v1.admin.radio.chat-rooms.store` | `RadioChatController@storeRoom` |
| PUT | `/api/v1/admin/radio/chat-rooms/{room}` | `api.v1.admin.radio.chat-rooms.update` | `RadioChatController@updateRoom` |
| DELETE | `/api/v1/admin/radio/chat-rooms/{room}` | `api.v1.admin.radio.chat-rooms.destroy` | `RadioChatController@destroyRoom` |
| PUT | `/api/v1/admin/variants/{variant}/stops` | `api.v1.admin.variants.stops.sync` | `BusStopController@sync` |
| GET | `/api/v1/admin/commercial/plans` | `api.v1.admin.commercial.plans.index` | `CommercialAdminController@plans` |
| PUT | `/api/v1/admin/commercial/plans/{planId}` | `api.v1.admin.commercial.plans.update` | `CommercialAdminController@savePlan` |
| PUT | `/api/v1/admin/commercial/placements/{key}` | `api.v1.admin.commercial.placements.update` | `CommercialAdminController@savePlacement` |
| GET | `/api/v1/admin/commercial/advertisers` | `api.v1.admin.commercial.advertisers.index` | `CommercialAdminController@advertisers` |
| GET | `/api/v1/admin/commercial/campaigns` | `api.v1.admin.commercial.campaigns.index` | `CommercialAdminController@campaigns` |
| GET | `/api/v1/admin/commercial/invoices` | `api.v1.admin.commercial.invoices.index` | `CommercialAdminController@invoices` |
| GET | `/api/v1/admin/marketplace` | `api.v1.admin.marketplace.show` | `MarketplaceController@config` |
| PUT | `/api/v1/admin/marketplace` | `api.v1.admin.marketplace.update` | `MarketplaceController@config` |
| GET | `/api/v1/admin/occurrences` | `api.v1.admin.occurrences.index` | `OccurrenceModerationController@index` |

## profissionais (67)

| Método | URI | Nome | Ação |
|---|---|---|---|
| GET | `/api/v1/profissionais/catalog` | `api.v1.profissionais.catalog` | `ProsPublicController@catalog` |
| GET | `/api/v1/profissionais/home` | `api.v1.profissionais.home` | `ProsPublicController@home` |
| GET | `/api/v1/profissionais/search` | `api.v1.profissionais.search` | `ProsPublicController@searchPros` |
| GET | `/api/v1/profissionais/p/{slug}` | `api.v1.profissionais.profile` | `ProsPublicController@profile` |
| GET | `/api/v1/profissionais/p/{slug}/reviews` | `api.v1.profissionais.profile.reviews` | `ProsPublicController@reviews` |
| GET | `/api/v1/profissionais/p/{slug}/slots` | `api.v1.profissionais.profile.slots` | `ProsPublicController@slots` |
| GET | `/api/v1/profissionais/p/{slug}/timeline` | `api.v1.profissionais.profile.timeline` | `ProsPublicController@timeline` |
| GET | `/api/v1/profissionais/p/{slug}/whatsapp` | `api.v1.profissionais.profile.whatsapp` | `ProsPublicController@whatsapp` |
| GET | `/api/v1/profissionais/og/{slug}` | `api.v1.profissionais.og` | `ProsPublicController@og` |
| GET | `/api/v1/profissionais/online` | `api.v1.profissionais.online` | `ProsPublicController@online` |
| GET | `/api/v1/profissionais/by-place` | `api.v1.profissionais.by-place` | `ProsPublicController@byPlace` |
| GET | `/api/v1/profissionais/me` | `api.v1.profissionais.me.show` | `ProsMeController@me` |
| PUT | `/api/v1/profissionais/me/profile` | `api.v1.profissionais.me.profile.save` | `ProsMeController@saveProfile` |
| POST | `/api/v1/profissionais/me/photo` | `api.v1.profissionais.me.photo` | `ProsMeController@photo` |
| DELETE | `/api/v1/profissionais/me/portfolio/{id}` | `api.v1.profissionais.me.portfolio.destroy` | `ProsMeController@deletePortfolio` |
| PUT | `/api/v1/profissionais/me/portfolio/order` | `api.v1.profissionais.me.portfolio.order` | `ProsMeController@orderPortfolio` |
| POST | `/api/v1/profissionais/me/document` | `api.v1.profissionais.me.document` | `ProsMeController@document` |
| POST | `/api/v1/profissionais/me/licenses` | `api.v1.profissionais.me.licenses.store` | `ProsMeController@addLicense` |
| DELETE | `/api/v1/profissionais/me/licenses/{id}` | `api.v1.profissionais.me.licenses.destroy` | `ProsMeController@deleteLicense` |
| GET | `/api/v1/profissionais/me/services` | `api.v1.profissionais.me.services.index` | `ProsMeController@services` |
| POST | `/api/v1/profissionais/me/services` | `api.v1.profissionais.me.services.store` | `ProsMeController@saveService` |
| PUT | `/api/v1/profissionais/me/services/{id}` | `api.v1.profissionais.me.services.update` | `ProsMeController@saveService` |
| DELETE | `/api/v1/profissionais/me/services/{id}` | `api.v1.profissionais.me.services.destroy` | `ProsMeController@deleteService` |
| GET | `/api/v1/profissionais/me/agenda` | `api.v1.profissionais.me.agenda` | `ProsMeController@agenda` |
| PUT | `/api/v1/profissionais/me/agenda` | `api.v1.profissionais.me.agenda.save` | `ProsMeController@saveAgenda` |
| POST | `/api/v1/profissionais/me/time-off` | `api.v1.profissionais.me.time-off.store` | `ProsMeController@addTimeOff` |
| DELETE | `/api/v1/profissionais/me/time-off/{id}` | `api.v1.profissionais.me.time-off.destroy` | `ProsMeController@deleteTimeOff` |
| GET | `/api/v1/profissionais/me/leads` | `api.v1.profissionais.me.leads` | `ProsMeController@leads` |
| POST | `/api/v1/profissionais/me/leads/{id}/quote` | `api.v1.profissionais.me.leads.quote` | `ProsMeController@quote` |
| GET | `/api/v1/profissionais/me/quotes` | `api.v1.profissionais.me.quotes` | `ProsMeController@quotes` |
| POST | `/api/v1/profissionais/me/quotes/{id}/withdraw` | `api.v1.profissionais.me.quotes.withdraw` | `ProsMeController@withdraw` |
| GET | `/api/v1/profissionais/me/orders` | `api.v1.profissionais.me.orders` | `ProsMeController@orders` |
| POST | `/api/v1/profissionais/me/orders/{id}/{action}` | `api.v1.profissionais.me.orders.action` | `ProsMeController@orderAction` |
| GET | `/api/v1/profissionais/me/reviews` | `api.v1.profissionais.me.reviews` | `ProsMeController@reviews` |
| POST | `/api/v1/profissionais/me/reviews/{id}/reply` | `api.v1.profissionais.me.reviews.reply` | `ProsMeController@reply` |
| GET | `/api/v1/profissionais/me/billing` | `api.v1.profissionais.me.billing` | `ProsMeController@billing` |
| POST | `/api/v1/profissionais/me/available` | `api.v1.profissionais.me.available` | `ProsMeController@available` |
| POST | `/api/v1/profissionais/me/available/ping` | `api.v1.profissionais.me.available.ping` | `ProsMeController@availablePing` |
| POST | `/api/v1/profissionais/me/unavailable` | `api.v1.profissionais.me.unavailable` | `ProsMeController@unavailable` |
| POST | `/api/v1/profissionais/me/busy` | `api.v1.profissionais.me.busy` | `ProsMeController@busy` |
| GET | `/api/v1/profissionais/me/resume` | `api.v1.profissionais.me.resume` | `ProsMeController@resume` |
| POST | `/api/v1/profissionais/me/credentials` | `api.v1.profissionais.me.credentials.store` | `ProsMeController@credentialStore` |
| POST | `/api/v1/profissionais/me/credentials/{id}` | `api.v1.profissionais.me.credentials.update` | `ProsMeController@credentialUpdate` |
| DELETE | `/api/v1/profissionais/me/credentials/{id}` | `api.v1.profissionais.me.credentials.destroy` | `ProsMeController@credentialDelete` |
| POST | `/api/v1/profissionais/me/experiences` | `api.v1.profissionais.me.experiences.store` | `ProsMeController@experienceStore` |
| PUT | `/api/v1/profissionais/me/experiences/{id}` | `api.v1.profissionais.me.experiences.update` | `ProsMeController@experienceUpdate` |
| DELETE | `/api/v1/profissionais/me/experiences/{id}` | `api.v1.profissionais.me.experiences.destroy` | `ProsMeController@experienceDelete` |
| GET | `/api/v1/profissionais/me/timeline` | `api.v1.profissionais.me.timeline` | `ProsMeController@timeline` |
| POST | `/api/v1/profissionais/me/orders/{id}/history` | `api.v1.profissionais.me.orders.history` | `ProsMeController@orderHistory` |
| POST | `/api/v1/profissionais/requests` | `api.v1.profissionais.requests.store` | `ProsClientController@createRequest` |
| GET | `/api/v1/profissionais/requests` | `api.v1.profissionais.requests.index` | `ProsClientController@myRequests` |
| GET | `/api/v1/profissionais/requests/{id}` | `api.v1.profissionais.requests.show` | `ProsClientController@showRequest` |
| POST | `/api/v1/profissionais/requests/{id}/photos` | `api.v1.profissionais.requests.photos` | `ProsClientController@requestPhoto` |
| POST | `/api/v1/profissionais/requests/{id}/close` | `api.v1.profissionais.requests.close` | `ProsClientController@closeRequest` |
| POST | `/api/v1/profissionais/quotes/{id}/accept` | `api.v1.profissionais.quotes.accept` | `ProsClientController@acceptQuote` |
| POST | `/api/v1/profissionais/quotes/{id}/decline` | `api.v1.profissionais.quotes.decline` | `ProsClientController@declineQuote` |
| POST | `/api/v1/profissionais/p/{slug}/hire` | `api.v1.profissionais.hire` | `ProsClientController@hire` |
| POST | `/api/v1/profissionais/p/{slug}/contact` | `api.v1.profissionais.contact` | `ProsClientController@contact` |
| POST | `/api/v1/profissionais/p/{slug}/favorite` | `api.v1.profissionais.favorite` | `ProsClientController@favorite` |
| GET | `/api/v1/profissionais/orders` | `api.v1.profissionais.orders.index` | `ProsClientController@myOrders` |
| POST | `/api/v1/profissionais/orders/{id}/review` | `api.v1.profissionais.orders.review` | `ProsClientController@review` |
| POST | `/api/v1/profissionais/orders/{id}/{action}` | `api.v1.profissionais.orders.action` | `ProsClientController@orderAction` |
| GET | `/api/v1/profissionais/threads` | `api.v1.profissionais.threads.index` | `ProsClientController@inbox` |
| GET | `/api/v1/profissionais/threads/{id}` | `api.v1.profissionais.threads.show` | `ProsClientController@thread` |
| POST | `/api/v1/profissionais/threads/{id}` | `api.v1.profissionais.threads.send` | `ProsClientController@send` |
| GET | `/api/v1/profissionais/favorites` | `api.v1.profissionais.favorites` | `ProsClientController@favorites` |
| POST | `/api/v1/profissionais/reports` | `api.v1.profissionais.reports.store` | `ProsClientController@report` |

## motorista (43)

| Método | URI | Nome | Ação |
|---|---|---|---|
| GET | `/api/v1/motorista/catalog` | `api.v1.motorista.catalog` | `MotoristaPublicController@catalog` |
| GET | `/api/v1/motorista/radar` | `api.v1.motorista.radar` | `MotoristaPublicController@radar` |
| GET | `/api/v1/motorista/geo/autocomplete` | `api.v1.motorista.geo.autocomplete` | `MotoristaPublicController@autocomplete` |
| GET | `/api/v1/motorista/geo/place/{id}` | `api.v1.motorista.geo.place` | `MotoristaPublicController@place` |
| GET | `/api/v1/motorista/geo/reverse` | `api.v1.motorista.geo.reverse` | `MotoristaPublicController@reverse` |
| GET | `/api/v1/motorista/viagem/{token}` | `api.v1.motorista.shared` | `MotoristaPublicController@shared` |
| GET | `/api/v1/motorista/promocoes` | `api.v1.motorista.promos` | `MotoristaPublicController@promos` |
| GET | `/api/v1/motorista/mercadopago/callback` | `api.v1.motorista.mp.callback` | `MotoristaPublicController@mpCallback` |
| GET | `/api/v1/motorista/eu` | `api.v1.motorista.me` | `MotoristaRideController@me` |
| POST | `/api/v1/motorista/cotacao` | `api.v1.motorista.quote` | `MotoristaRideController@quote` |
| GET | `/api/v1/motorista/corridas` | `api.v1.motorista.rides` | `MotoristaRideController@index` |
| POST | `/api/v1/motorista/corridas` | `api.v1.motorista.rides.store` | `MotoristaRideController@store` |
| GET | `/api/v1/motorista/corridas/atual` | `api.v1.motorista.rides.current` | `MotoristaRideController@current` |
| GET | `/api/v1/motorista/corridas/{id}` | `api.v1.motorista.rides.show` | `MotoristaRideController@show` |
| POST | `/api/v1/motorista/corridas/{id}/cancelar` | `api.v1.motorista.rides.cancel` | `MotoristaRideController@cancel` |
| POST | `/api/v1/motorista/corridas/{id}/mensagens` | `api.v1.motorista.rides.message` | `MotoristaRideController@message` |
| POST | `/api/v1/motorista/corridas/{id}/avaliar` | `api.v1.motorista.rides.rate` | `MotoristaRideController@rate` |
| GET | `/api/v1/motorista/cupons` | `api.v1.motorista.coupons` | `MotoristaRideController@coupons` |
| POST | `/api/v1/motorista/cupons/{id}/usado` | `api.v1.motorista.coupons.used` | `MotoristaRideController@couponUsed` |
| GET | `/api/v1/motorista/painel` | `api.v1.motorista.driver.show` | `MotoristaDriverController@show` |
| PUT | `/api/v1/motorista/painel` | `api.v1.motorista.driver.save` | `MotoristaDriverController@save` |
| PUT | `/api/v1/motorista/painel/pagamentos` | `api.v1.motorista.driver.payments` | `MotoristaDriverController@payments` |
| POST | `/api/v1/motorista/painel/veiculos` | `api.v1.motorista.driver.vehicles.store` | `MotoristaDriverController@vehicleStore` |
| PUT | `/api/v1/motorista/painel/veiculos/{id}` | `api.v1.motorista.driver.vehicles.update` | `MotoristaDriverController@vehicleUpdate` |
| DELETE | `/api/v1/motorista/painel/veiculos/{id}` | `api.v1.motorista.driver.vehicles.destroy` | `MotoristaDriverController@vehicleDelete` |
| POST | `/api/v1/motorista/painel/documentos` | `api.v1.motorista.driver.docs` | `MotoristaDriverController@doc` |
| PUT | `/api/v1/motorista/painel/tarifas/{category}` | `api.v1.motorista.driver.tariff` | `MotoristaDriverController@tariff` |
| POST | `/api/v1/motorista/painel/tarifas/simular` | `api.v1.motorista.driver.tariff.simulate` | `MotoristaDriverController@simulate` |
| POST | `/api/v1/motorista/painel/enviar` | `api.v1.motorista.driver.submit` | `MotoristaDriverController@submit` |
| POST | `/api/v1/motorista/painel/online` | `api.v1.motorista.driver.online` | `MotoristaDriverController@online` |
| POST | `/api/v1/motorista/painel/offline` | `api.v1.motorista.driver.offline` | `MotoristaDriverController@offline` |
| POST | `/api/v1/motorista/painel/posicao` | `api.v1.motorista.driver.ping` | `MotoristaDriverController@ping` |
| GET | `/api/v1/motorista/painel/corridas` | `api.v1.motorista.driver.rides` | `MotoristaDriverController@rides` |
| GET | `/api/v1/motorista/painel/corridas/{id}` | `api.v1.motorista.driver.rides.show` | `MotoristaDriverController@rideShow` |
| POST | `/api/v1/motorista/painel/corridas/{id}/mensagens` | `api.v1.motorista.driver.rides.message` | `MotoristaDriverController@message` |
| POST | `/api/v1/motorista/painel/corridas/{id}/avaliar` | `api.v1.motorista.driver.rides.rate` | `MotoristaDriverController@rate` |
| POST | `/api/v1/motorista/painel/corridas/{id}/{action}` | `api.v1.motorista.driver.rides.action` | `MotoristaDriverController@rideAction` |
| GET | `/api/v1/motorista/painel/ganhos` | `api.v1.motorista.driver.earnings` | `MotoristaDriverController@earnings` |
| GET | `/api/v1/motorista/painel/promocoes` | `api.v1.motorista.driver.promos` | `MotoristaDriverController@promos` |
| POST | `/api/v1/motorista/painel/promocoes/{id}` | `api.v1.motorista.driver.promos.join` | `MotoristaDriverController@promoJoin` |
| GET | `/api/v1/motorista/painel/mercadopago` | `api.v1.motorista.driver.mp` | `MotoristaDriverController@mp` |
| POST | `/api/v1/motorista/painel/mercadopago/conectar` | `api.v1.motorista.driver.mp.connect` | `MotoristaDriverController@mpConnect` |
| DELETE | `/api/v1/motorista/painel/mercadopago` | `api.v1.motorista.driver.mp.disconnect` | `MotoristaDriverController@mpDisconnect` |

## eventos (41)

| Método | URI | Nome | Ação |
|---|---|---|---|
| GET | `/api/v1/eventos/catalog` | `api.v1.eventos.catalog` | `EventosPublicController@catalog` |
| GET | `/api/v1/eventos/home` | `api.v1.eventos.home` | `EventosPublicController@home` |
| GET | `/api/v1/eventos/coberturas` | `api.v1.eventos.coverages` | `EventosPublicController@coverages` |
| GET | `/api/v1/eventos/coberturas/{slug}` | `api.v1.eventos.coverage` | `EventosPublicController@coverage` |
| GET | `/api/v1/eventos/coberturas/{slug}/fotos` | `api.v1.eventos.photos` | `EventosPublicController@photos` |
| GET | `/api/v1/eventos/coberturas/{slug}/comentarios` | `api.v1.eventos.comments` | `EventosPublicController@comments` |
| GET | `/api/v1/eventos/agenda` | `api.v1.eventos.agenda` | `EventosPublicController@agenda` |
| GET | `/api/v1/eventos/agenda/{slug}` | `api.v1.eventos.event` | `EventosPublicController@event` |
| GET | `/api/v1/eventos/parceiros/{slug}` | `api.v1.eventos.partner` | `EventosPublicController@partner` |
| GET | `/api/v1/eventos/fotos/{id}/baixar` | `api.v1.eventos.download` | `EventosPublicController@download` |
| POST | `/api/v1/eventos/remocao` | `api.v1.eventos.removal` | `EventosPublicController@removal` |
| GET | `/api/v1/eventos/og/{type}/{slug}` | `api.v1.eventos.og` | `EventosPublicController@og` |
| GET | `/api/v1/eventos/og-img/{id}.jpg` | `api.v1.eventos.og-img` | `EventosPublicController@ogImage` |
| GET | `/api/v1/eventos/me` | `api.v1.eventos.me` | `EventosMeController@me` |
| POST | `/api/v1/eventos/me/parceiro` | `api.v1.eventos.apply` | `EventosMeController@apply` |
| POST | `/api/v1/eventos/me/parceiro/avatar` | `api.v1.eventos.avatar` | `EventosMeController@avatar` |
| GET | `/api/v1/eventos/me/coberturas` | `api.v1.eventos.my.coverages` | `EventosMeController@coverages` |
| POST | `/api/v1/eventos/me/coberturas` | `api.v1.eventos.my.coverages.store` | `EventosMeController@coverageStore` |
| GET | `/api/v1/eventos/me/coberturas/{id}` | `api.v1.eventos.my.coverages.show` | `EventosMeController@coverageShow` |
| PUT | `/api/v1/eventos/me/coberturas/{id}` | `api.v1.eventos.my.coverages.update` | `EventosMeController@coverageUpdate` |
| DELETE | `/api/v1/eventos/me/coberturas/{id}` | `api.v1.eventos.my.coverages.destroy` | `EventosMeController@coverageDelete` |
| POST | `/api/v1/eventos/me/coberturas/{id}/enviar` | `api.v1.eventos.my.coverages.submit` | `EventosMeController@coverageSubmit` |
| GET | `/api/v1/eventos/me/coberturas/{id}/fotos` | `api.v1.eventos.my.photos` | `EventosMeController@photos` |
| POST | `/api/v1/eventos/me/coberturas/{id}/fotos` | `api.v1.eventos.my.photos.upload` | `EventosMeController@photoUpload` |
| POST | `/api/v1/eventos/me/coberturas/{id}/capa` | `api.v1.eventos.my.cover` | `EventosMeController@cover` |
| POST | `/api/v1/eventos/me/coberturas/{id}/fotos/ordem` | `api.v1.eventos.my.photos.order` | `EventosMeController@order` |
| PUT | `/api/v1/eventos/me/fotos/{id}` | `api.v1.eventos.my.photos.update` | `EventosMeController@photoUpdate` |
| DELETE | `/api/v1/eventos/me/fotos/{id}` | `api.v1.eventos.my.photos.destroy` | `EventosMeController@photoDelete` |
| GET | `/api/v1/eventos/me/eventos` | `api.v1.eventos.my.events` | `EventosMeController@events` |
| POST | `/api/v1/eventos/me/eventos` | `api.v1.eventos.my.events.store` | `EventosMeController@eventStore` |
| GET | `/api/v1/eventos/me/eventos/{id}` | `api.v1.eventos.my.events.show` | `EventosMeController@eventShow` |
| PUT | `/api/v1/eventos/me/eventos/{id}` | `api.v1.eventos.my.events.update` | `EventosMeController@eventUpdate` |
| DELETE | `/api/v1/eventos/me/eventos/{id}` | `api.v1.eventos.my.events.destroy` | `EventosMeController@eventDelete` |
| POST | `/api/v1/eventos/me/eventos/{id}/cancelar` | `api.v1.eventos.my.events.cancel` | `EventosMeController@eventCancel` |
| POST | `/api/v1/eventos/me/eventos/{id}/flyer` | `api.v1.eventos.my.events.flyer` | `EventosMeController@flyer` |
| POST | `/api/v1/eventos/curtir` | `api.v1.eventos.like` | `EventosMeController@like` |
| POST | `/api/v1/eventos/coberturas/{id}/comentarios` | `api.v1.eventos.comment` | `EventosMeController@comment` |
| DELETE | `/api/v1/eventos/comentarios/{id}` | `api.v1.eventos.comment.destroy` | `EventosMeController@commentDelete` |
| POST | `/api/v1/eventos/comentarios/{id}/denunciar` | `api.v1.eventos.comment.report` | `EventosMeController@commentReport` |
| POST | `/api/v1/eventos/fotos/{id}/me-achei` | `api.v1.eventos.tag` | `EventosMeController@tag` |
| GET | `/api/v1/eventos/minhas-fotos` | `api.v1.eventos.my-photos` | `EventosMeController@myPhotos` |

## barbeiros (38)

| Método | URI | Nome | Ação |
|---|---|---|---|
| GET | `/api/v1/barbeiros/inicio` | `api.v1.barbeiros.home` | `BarbeirosController@home` |
| GET | `/api/v1/barbeiros/barbearias` | `api.v1.barbeiros.search` | `BarbeirosController@search` |
| GET | `/api/v1/barbeiros/barbearias/{slug}/avaliacoes` | `api.v1.barbeiros.reviews` | `BarbeirosController@reviews` |
| POST | `/api/v1/barbeiros/fila/{token}/sair` | `api.v1.barbeiros.queue.leave` | `BarbeirosController@queueLeave` |
| GET | `/api/v1/barbeiros/feed/{id}/comentarios` | `api.v1.barbeiros.feed.comments` | `BarbeirosController@comments` |
| GET | `/api/v1/barbeiros/loja/{id}` | `api.v1.barbeiros.store.product` | `BarbeirosController@product` |
| GET | `/api/v1/barbeiros/mercadopago/retorno` | `api.v1.barbeiros.mp.return` | `BarbeirosHooksController@mpReturn` |
| GET | `/api/v1/barbeiros/nuvemshop/retorno` | `api.v1.barbeiros.nuvemshop.return` | `BarbeirosHooksController@nuvemshopReturn` |
| DELETE | `/api/v1/barbeiros/barbearias/{slug}/seguir` | `api.v1.barbeiros.unfollow` | `BarbeirosController@unfollow` |
| POST | `/api/v1/barbeiros/meus-horarios/{id}/pagar` | `api.v1.barbeiros.pay` | `BarbeirosController@pay` |
| POST | `/api/v1/barbeiros/avisos/lidos` | `api.v1.barbeiros.notices.read` | `BarbeirosController@readNotices` |
| DELETE | `/api/v1/barbeiros/feed/{id}` | `api.v1.barbeiros.feed.destroy` | `BarbeirosController@deletePost` |
| POST | `/api/v1/barbeiros/feed/{id}/comentarios` | `api.v1.barbeiros.feed.comment` | `BarbeirosController@comment` |
| DELETE | `/api/v1/barbeiros/comentarios/{id}` | `api.v1.barbeiros.feed.comment.destroy` | `BarbeirosController@deleteComment` |
| GET | `/api/v1/barbeiros/painel` | `api.v1.barbeiros.panel.mine` | `BarbeirosPanelController@mine` |
| POST | `/api/v1/barbeiros/painel/{shop}/imagem/{role}` | `api.v1.barbeiros.panel.image` | `BarbeirosPanelController@image` |
| POST | `/api/v1/barbeiros/painel/{shop}/fotos` | `api.v1.barbeiros.panel.photos.add` | `BarbeirosPanelController@addPhoto` |
| DELETE | `/api/v1/barbeiros/painel/{shop}/fotos/{photo}` | `api.v1.barbeiros.panel.photos.destroy` | `BarbeirosPanelController@deletePhoto` |
| GET | `/api/v1/barbeiros/painel/{shop}/equipe` | `api.v1.barbeiros.panel.team` | `BarbeirosPanelController@team` |
| PATCH | `/api/v1/barbeiros/painel/{shop}/equipe/{member}` | `api.v1.barbeiros.panel.team.update` | `BarbeirosPanelController@updateMember` |
| POST | `/api/v1/barbeiros/painel/{shop}/equipe/{member}/foto` | `api.v1.barbeiros.panel.team.photo` | `BarbeirosPanelController@memberPhoto` |
| GET | `/api/v1/barbeiros/painel/{shop}/servicos` | `api.v1.barbeiros.panel.services` | `BarbeirosPanelController@services` |
| PATCH | `/api/v1/barbeiros/painel/{shop}/servicos/{id}` | `api.v1.barbeiros.panel.services.update` | `BarbeirosPanelController@saveService` |
| GET | `/api/v1/barbeiros/painel/{shop}/produtos` | `api.v1.barbeiros.panel.products` | `BarbeirosPanelController@products` |
| POST | `/api/v1/barbeiros/painel/{shop}/produtos` | `api.v1.barbeiros.panel.products.store` | `BarbeirosPanelController@saveProduct` |
| PATCH | `/api/v1/barbeiros/painel/{shop}/produtos/{id}` | `api.v1.barbeiros.panel.products.update` | `BarbeirosPanelController@saveProduct` |
| GET | `/api/v1/barbeiros/painel/{shop}/agenda/horarios` | `api.v1.barbeiros.panel.agenda.availability` | `BarbeirosPanelController@staffAvailability` |
| POST | `/api/v1/barbeiros/painel/{shop}/agenda` | `api.v1.barbeiros.panel.agenda.book` | `BarbeirosPanelController@staffBook` |
| POST | `/api/v1/barbeiros/painel/{shop}/agenda/{id}/situacao` | `api.v1.barbeiros.panel.agenda.status` | `BarbeirosPanelController@setStatus` |
| POST | `/api/v1/barbeiros/painel/{shop}/bloqueios` | `api.v1.barbeiros.panel.blocks.store` | `BarbeirosPanelController@block` |
| DELETE | `/api/v1/barbeiros/painel/{shop}/bloqueios/{id}` | `api.v1.barbeiros.panel.blocks.destroy` | `BarbeirosPanelController@unblock` |
| GET | `/api/v1/barbeiros/painel/{shop}/campanhas` | `api.v1.barbeiros.panel.campaigns` | `BarbeirosPanelController@campaigns` |
| PATCH | `/api/v1/barbeiros/painel/{shop}/campanhas/{id}` | `api.v1.barbeiros.panel.campaigns.update` | `BarbeirosPanelController@saveCampaign` |
| GET | `/api/v1/barbeiros/painel/{shop}/avaliacoes` | `api.v1.barbeiros.panel.reviews` | `BarbeirosPanelController@reviews` |
| POST | `/api/v1/barbeiros/painel/{shop}/avaliacoes/{id}/responder` | `api.v1.barbeiros.panel.reviews.reply` | `BarbeirosPanelController@reply` |
| GET | `/api/v1/barbeiros/painel/{shop}/posts` | `api.v1.barbeiros.panel.posts` | `BarbeirosPanelController@posts` |
| POST | `/api/v1/barbeiros/painel/{shop}/posts/{post}/desmarcar` | `api.v1.barbeiros.panel.posts.untag` | `BarbeirosPanelController@untag` |
| POST | `/api/v1/barbeiros/painel/{shop}/pagamentos/ligar` | `api.v1.barbeiros.panel.payments.connect` | `BarbeirosPanelController@connectPayments` |

## cultura (22)

| Método | URI | Nome | Ação |
|---|---|---|---|
| GET | `/api/v1/cultura/home` | `api.v1.cultura.home` | `CulturaPublicController@home` |
| GET | `/api/v1/cultura/shows/{id}` | `api.v1.cultura.shows.show` | `CulturaPublicController@show` |
| GET | `/api/v1/cultura/groups` | `api.v1.cultura.groups.index` | `CulturaPublicController@groups` |
| GET | `/api/v1/cultura/groups/{slug}` | `api.v1.cultura.groups.show` | `CulturaPublicController@group` |
| GET | `/api/v1/cultura/og/grupo/{slug}` | `api.v1.cultura.og.group` | `CulturaPublicController@ogGroup` |
| GET | `/api/v1/cultura/me/resume` | `api.v1.cultura.me.resume` | `CulturaMeController@resume` |
| POST | `/api/v1/cultura/me/credentials/order` | `api.v1.cultura.me.credentials.order` | `CulturaMeController@reorderCredentials` |
| POST | `/api/v1/cultura/me/credentials/{id}/photo` | `api.v1.cultura.me.credentials.photo` | `CulturaMeController@credentialPhoto` |
| PUT | `/api/v1/cultura/me/activities/{id}` | `api.v1.cultura.me.activities.update` | `CulturaMeController@saveActivity` |
| DELETE | `/api/v1/cultura/me/activities/{id}` | `api.v1.cultura.me.activities.destroy` | `CulturaMeController@deleteActivity` |
| GET | `/api/v1/cultura/me/media/{id}` | `api.v1.cultura.me.media.show` | `CulturaMeController@mediaStatus` |
| GET | `/api/v1/cultura/me/following` | `api.v1.cultura.me.following` | `CulturaMeController@following` |
| POST | `/api/v1/cultura/me/posts/{id}/photos` | `api.v1.cultura.me.posts.photos` | `CulturaMeController@postPhoto` |
| GET | `/api/v1/cultura/me/groups` | `api.v1.cultura.me.groups.index` | `CulturaMeController@myGroups` |
| PATCH | `/api/v1/cultura/me/groups/{id}` | `api.v1.cultura.me.groups.update` | `CulturaMeController@updateGroup` |
| GET | `/api/v1/cultura/me/shows` | `api.v1.cultura.me.shows.index` | `CulturaMeController@myShows` |
| PUT | `/api/v1/cultura/me/shows/{id}` | `api.v1.cultura.me.shows.update` | `CulturaMeController@updateShow` |
| POST | `/api/v1/cultura/me/bookings/{id}/read` | `api.v1.cultura.me.bookings.read` | `CulturaMeController@readBooking` |
| POST | `/api/v1/cultura/me/bookings/{id}/cancel` | `api.v1.cultura.me.bookings.cancel` | `CulturaMeController@cancelBooking` |
| GET | `/api/v1/cultura/me/projects` | `api.v1.cultura.me.projects.index` | `CulturaProjectsController@index` |
| PATCH | `/api/v1/cultura/me/projects/{id}` | `api.v1.cultura.me.projects.update` | `CulturaProjectsController@update` |
| DELETE | `/api/v1/cultura/me/projects/{id}` | `api.v1.cultura.me.projects.destroy` | `CulturaProjectsController@destroy` |

## carangos (16)

| Método | URI | Nome | Ação |
|---|---|---|---|
| GET | `/api/v1/carangos/home` | `api.v1.carangos.home` | `CarangosPublicController@home` |
| GET | `/api/v1/carangos/fipe/{type}/brands/{brand}/models` | `api.v1.carangos.fipe.models` | `CarangosPublicController@fipeModels` |
| GET | `/api/v1/carangos/fipe/{type}/brands/{brand}/models/{model}/years` | `api.v1.carangos.fipe.years` | `CarangosPublicController@fipeYears` |
| GET | `/api/v1/carangos/fipe/{type}/brands/{brand}/models/{model}/years/{year}` | `api.v1.carangos.fipe.price` | `CarangosPublicController@fipePrice` |
| GET | `/api/v1/carangos/me/events/{id}` | `api.v1.carangos.me.events.show` | `CarEventsController@mineShow` |
| PUT | `/api/v1/carangos/me/events/{id}/photos/order` | `api.v1.carangos.me.events.photos.order` | `CarEventsController@reorderPhotos` |
| DELETE | `/api/v1/carangos/me/events/{id}/photos/{photoId}` | `api.v1.carangos.me.events.photos.destroy` | `CarEventsController@deletePhoto` |
| GET | `/api/v1/carangos/me/listings` | `api.v1.carangos.me.listings.index` | `CarangosMeController@index` |
| GET | `/api/v1/carangos/me/listings/{id}` | `api.v1.carangos.me.listings.show` | `CarangosMeController@show` |
| PATCH | `/api/v1/carangos/me/listings/{id}` | `api.v1.carangos.me.listings.update` | `CarangosMeController@update` |
| DELETE | `/api/v1/carangos/me/listings/{id}` | `api.v1.carangos.me.listings.destroy` | `CarangosMeController@destroy` |
| PUT | `/api/v1/carangos/me/listings/{id}/photos/order` | `api.v1.carangos.me.photos.order` | `CarangosMeController@reorderPhotos` |
| DELETE | `/api/v1/carangos/me/listings/{id}/photos/{photoId}` | `api.v1.carangos.me.photos.destroy` | `CarangosMeController@deletePhoto` |
| POST | `/api/v1/carangos/me/leads/{lead}/read` | `api.v1.carangos.me.leads.read` | `CarangosMeController@readLead` |
| GET | `/api/v1/carangos/me/favorites` | `api.v1.carangos.me.favorites.index` | `CarangosMeController@favorites` |
| POST | `/api/v1/carangos/me/favorites/{id}` | `api.v1.carangos.me.favorites.toggle` | `CarangosMeController@toggleFavorite` |

## imoveis (15)

| Método | URI | Nome | Ação |
|---|---|---|---|
| GET | `/api/v1/imoveis/catalog` | `api.v1.imoveis.catalog` | `PropertyPublicController@catalog` |
| GET | `/api/v1/imoveis/home` | `api.v1.imoveis.home` | `PropertyPublicController@home` |
| GET | `/api/v1/imoveis/map` | `api.v1.imoveis.map` | `PropertyPublicController@map` |
| POST | `/api/v1/imoveis/{id}/report` | `api.v1.imoveis.report` | `PropertyPublicController@report` |
| GET | `/api/v1/imoveis/me/advertiser` | `api.v1.imoveis.me.advertiser.show` | `PropertyOwnerController@advertiser` |
| GET | `/api/v1/imoveis/me/listings` | `api.v1.imoveis.me.listings.index` | `PropertyOwnerController@index` |
| GET | `/api/v1/imoveis/me/listings/{id}` | `api.v1.imoveis.me.listings.show` | `PropertyOwnerController@show` |
| DELETE | `/api/v1/imoveis/me/listings/{id}` | `api.v1.imoveis.me.listings.destroy` | `PropertyOwnerController@destroy` |
| PUT | `/api/v1/imoveis/me/listings/{id}/photos/order` | `api.v1.imoveis.me.photos.order` | `PropertyOwnerController@reorderPhotos` |
| GET | `/api/v1/imoveis/me/listings/{id}/photos/{photoId}` | `api.v1.imoveis.me.photos.show` | `PropertyOwnerController@photo` |
| PATCH | `/api/v1/imoveis/me/listings/{id}/photos/{photoId}` | `api.v1.imoveis.me.photos.update` | `PropertyOwnerController@updatePhoto` |
| DELETE | `/api/v1/imoveis/me/listings/{id}/photos/{photoId}` | `api.v1.imoveis.me.photos.destroy` | `PropertyOwnerController@deletePhoto` |
| POST | `/api/v1/imoveis/me/leads/{lead}/read` | `api.v1.imoveis.me.leads.read` | `PropertyOwnerController@readLead` |
| GET | `/api/v1/imoveis/me/favorites` | `api.v1.imoveis.me.favorites.index` | `PropertyOwnerController@favorites` |
| POST | `/api/v1/imoveis/me/favorites/{id}` | `api.v1.imoveis.me.favorites.toggle` | `PropertyOwnerController@toggleFavorite` |

## gambiras (14)

| Método | URI | Nome | Ação |
|---|---|---|---|
| GET | `/api/v1/gambiras/catalog` | `api.v1.gambiras.catalog` | `GambirasPublicController@catalog` |
| GET | `/api/v1/gambiras/home` | `api.v1.gambiras.home` | `GambirasPublicController@home` |
| POST | `/api/v1/gambiras/{id}/report` | `api.v1.gambiras.report` | `GambirasPublicController@report` |
| GET | `/api/v1/gambiras/me/profile` | `api.v1.gambiras.me.profile.show` | `GambirasMeController@profile` |
| GET | `/api/v1/gambiras/me/listings/tradeable` | `api.v1.gambiras.me.listings.tradeable` | `GambirasMeController@tradeable` |
| GET | `/api/v1/gambiras/me/listings/{id}` | `api.v1.gambiras.me.listings.show` | `GambirasMeController@listing` |
| PATCH | `/api/v1/gambiras/me/listings/{id}` | `api.v1.gambiras.me.listings.update` | `GambirasMeController@update` |
| PUT | `/api/v1/gambiras/me/listings/{id}/photos/order` | `api.v1.gambiras.me.photos.order` | `GambirasMeController@reorderPhotos` |
| DELETE | `/api/v1/gambiras/me/listings/{id}/photos/{photoId}` | `api.v1.gambiras.me.photos.destroy` | `GambirasMeController@deletePhoto` |
| GET | `/api/v1/gambiras/me/chats` | `api.v1.gambiras.me.chats.index` | `GambirasMeController@chats` |
| POST | `/api/v1/gambiras/me/chats/{chat}/archive` | `api.v1.gambiras.me.chats.archive` | `GambirasMeController@archive` |
| DELETE | `/api/v1/gambiras/me/blocks/{userId}` | `api.v1.gambiras.me.blocks.destroy` | `GambirasMeController@unblock` |
| GET | `/api/v1/gambiras/me/favorites` | `api.v1.gambiras.me.favorites.index` | `GambirasMeController@favorites` |
| POST | `/api/v1/gambiras/me/favorites/{id}` | `api.v1.gambiras.me.favorites.toggle` | `GambirasMeController@toggleFavorite` |

## messenger (9)

| Método | URI | Nome | Ação |
|---|---|---|---|
| POST | `/api/v1/messenger/presence` | `api.v1.messenger.presence` | `MessengerController@presence` |
| DELETE | `/api/v1/messenger/presence` | `api.v1.messenger.offline` | `MessengerController@offline` |
| GET | `/api/v1/messenger/summary` | `api.v1.messenger.summary` | `MessengerController@summary` |
| GET | `/api/v1/messenger/connections` | `api.v1.messenger.connections.index` | `MessengerController@connections` |
| DELETE | `/api/v1/messenger/invitations/{connection}` | `api.v1.messenger.invitations.withdraw` | `MessengerController@withdraw` |
| GET | `/api/v1/messenger/blocks` | `api.v1.messenger.blocks.index` | `MessengerController@blocked` |
| DELETE | `/api/v1/messenger/blocks/{userId}` | `api.v1.messenger.blocks.destroy` | `MessengerController@unblock` |
| POST | `/api/v1/messenger/conversations/{conversation}/typing` | `api.v1.messenger.conversations.typing` | `MessengerController@typing` |
| PATCH | `/api/v1/messenger/conversations/{conversation}` | `api.v1.messenger.conversations.state` | `MessengerController@state` |

## advertiser (6)

| Método | URI | Nome | Ação |
|---|---|---|---|
| GET | `/api/v1/advertiser/profile` | `api.v1.advertiser.profile` | `AdvertiserController@profile` |
| GET | `/api/v1/advertiser/plans` | `api.v1.advertiser.plans` | `AdvertiserController@plans` |
| GET | `/api/v1/advertiser/campaigns` | `api.v1.advertiser.campaigns.index` | `AdvertiserController@campaigns` |
| DELETE | `/api/v1/advertiser/creatives/{creative}` | `api.v1.advertiser.creatives.destroy` | `AdvertiserController@destroyCreative` |
| PATCH | `/api/v1/advertiser/campaigns/{campaign}/pause` | `api.v1.advertiser.campaigns.pause` | `AdvertiserController@pause` |
| POST | `/api/v1/advertiser/campaigns/{campaign}/renew` | `api.v1.advertiser.campaigns.renew` | `AdvertiserController@renew` |

## cursos (5)

| Método | URI | Nome | Ação |
|---|---|---|---|
| GET | `/api/v1/cursos` | `api.v1.cursos.index` | `CoursesController@index` |
| GET | `/api/v1/cursos/og/{slug}` | `api.v1.cursos.og` | `CoursesController@og` |
| GET | `/api/v1/cursos/{slug}` | `api.v1.cursos.show` | `CoursesController@show` |
| GET | `/api/v1/cursos/meus` | `api.v1.cursos.mine` | `CoursesController@mine` |
| POST | `/api/v1/cursos/aulas/{id}/progresso` | `api.v1.cursos.progress` | `CoursesController@progress` |

## network (5)

| Método | URI | Nome | Ação |
|---|---|---|---|
| DELETE | `/api/v1/network/rooms/{room}/membership` | `api.v1.network.rooms.leave` | `NetworkController@leave` |
| POST | `/api/v1/network/rooms/{room}/read` | `api.v1.network.rooms.read` | `NetworkController@read` |
| PATCH | `/api/v1/network/rooms/{room}/mute` | `api.v1.network.rooms.mute` | `NetworkController@mute` |
| DELETE | `/api/v1/network/blocks/{user}` | `api.v1.network.blocks.destroy` | `NetworkController@block` |
| GET | `/api/v1/network/rtc-config` | `api.v1.network.rtc-config` | `NetworkController@rtcConfig` |

## me (3)

| Método | URI | Nome | Ação |
|---|---|---|---|
| DELETE | `/api/v1/me` | `api.v1.me.destroy` | `AccountController@requestDeletion` |
| PUT | `/api/v1/me/profile` | `api.v1.me.profile` | `AccountController@updateProfile` |
| GET | `/api/v1/me/export` | `api.v1.me.export` | `AccountController@export` |

## operational (3)

| Método | URI | Nome | Ação |
|---|---|---|---|
| GET | `/api/v1/operational/context` | `api.v1.operational.context` | `OperatorContextController` |
| GET | `/api/v1/operational/sessions/current` | `api.v1.operational.sessions.current` | `OperationalSessionController@current` |
| POST | `/api/v1/operational/occurrences/{occurrence}/photos` | `api.v1.operational.occurrences.photos` | `OccurrenceReportController@photo` |

## radio-web (2)

| Método | URI | Nome | Ação |
|---|---|---|---|
| GET | `/api/v1/radio-web/schedule` | `api.v1.radio-web.schedule` | `RadioPublicController@schedule` |
| GET | `/api/v1/radio-web/chat/me` | `api.v1.radio-web.chat.me` | `RadioChatController@me` |

## news (2)

| Método | URI | Nome | Ação |
|---|---|---|---|
| GET | `/api/v1/news/categories` | `api.v1.news.categories` | `NewsPublicController@categories` |
| GET | `/api/v1/news/places` | `api.v1.news.places` | `NewsPublicController@places` |

## marketplace (2)

| Método | URI | Nome | Ação |
|---|---|---|---|
| GET | `/api/v1/marketplace` | `api.v1.marketplace.show` | `MarketplaceController@show` |
| POST | `/api/v1/marketplace/click` | `api.v1.marketplace.click` | `MarketplaceController@click` |

## auth (2)

| Método | URI | Nome | Ação |
|---|---|---|---|
| GET | `/api/v1/auth/google/callback` | `api.v1.auth.google.callback` | `GoogleAuthController@callback` |
| POST | `/api/v1/auth/logout` | `api.v1.auth.logout` | `AccountController@logout` |

## health (1)

| Método | URI | Nome | Ação |
|---|---|---|---|
| GET | `/api/v1/health` | `api.v1.health` | `HealthController` |

## config (1)

| Método | URI | Nome | Ação |
|---|---|---|---|
| GET | `/api/v1/config` | `api.v1.config` | `PublicConfigController` |

## geo (1)

| Método | URI | Nome | Ação |
|---|---|---|---|
| GET | `/api/v1/geo/nearest` | `api.v1.geo.nearest` | `GeographyController@nearest` |

## push-subscriptions (1)

| Método | URI | Nome | Ação |
|---|---|---|---|
| POST | `/api/v1/push-subscriptions` | `api.v1.push-subscriptions.store` | `PassengerAlertController@subscribePush` |

## favorites (1)

| Método | URI | Nome | Ação |
|---|---|---|---|
| DELETE | `/api/v1/favorites/{favorite}` | `api.v1.favorites.destroy` | `FavoriteController@destroy` |

## broadcasting (1)

| Método | URI | Nome | Ação |
|---|---|---|---|
| GET|POST | `/api/v1/broadcasting/auth` | `—` | `BroadcastController@authenticate` |
