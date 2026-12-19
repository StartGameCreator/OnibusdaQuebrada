/**
 * Roteiros do tutorial com balões (ADR-072). Cada roteiro vale para uma tela; aparece sozinho na primeira visita
 * e pode ser revisto pelo botão "?". `target` é o valor de data-tour (a lista vale como alternativas: usa o primeiro
 * visível). Passo `optional` some se o alvo não estiver na tela (ex.: aba sem permissão). Sem alvo = balão no centro.
 * Mudou bastante um roteiro? Suba `version` para ele aparecer de novo para todos.
 */
export interface TourStep { target?: string | string[]; title: string; body: string; optional?: boolean }
export interface Tour { id: string; version: number; label: string; audience: 'cliente' | 'marceneiro' | 'fornecedor'; match: (path: string) => boolean; login?: boolean; steps: TourStep[] }

const re = (r: RegExp) => (p: string) => r.test(p)

export const TOURS: Tour[] = [
  {
    id: 'inicio', version: 1, label: 'Conhecer o site', audience: 'cliente', match: (p) => p === '/',
    steps: [
      { title: 'Bem-vindo ao Marceneiros da Quebrada! 👋', body: 'Em menos de um minuto a gente mostra como achar um marceneiro perto de você e tirar o móvel do papel. Pode pular quando quiser.' },
      { target: 'home-search', title: 'Encontre quem faz', body: 'Busque pelo nome da marcenaria, pelo móvel (guarda-roupa, cozinha, painel de TV…) ou pela especialidade.' },
      { target: 'home-assistant', title: 'Não sabe as medidas?', body: 'Conte no Assistente como é o móvel e o espaço. Ele organiza o pedido e mostra uma prévia em 3D. As medidas certas são conferidas pelo marceneiro na visita: nada é inventado.' },
      { target: ['nav-prontos', 'header-menu'], title: 'Projetos prontos', body: 'Prefere fazer você mesmo? Compre um projeto validado por um marceneiro, com plano de corte, lista de materiais e manual de montagem.' },
      { target: 'header-menu', title: 'Tudo no menu', body: 'Aqui ficam seus pedidos, projetos, compras, conversas e os avisos por WhatsApp.' },
      { target: 'header-account', title: 'Entre com sua conta Google', body: 'Para pedir orçamento, conversar com a marcenaria e acompanhar a compra, entre com o Google. Seu endereço só é pedido se você marcar uma visita.' },
      { title: 'Como funciona, em resumo', body: '1) Peça orçamento ou marque uma visita técnica. 2) A marcenaria valida as medidas e monta o projeto. 3) Você recebe o orçamento definitivo e aprova. 4) Pagamento, produção, entrega e montagem — acompanhando tudo por aqui. Garantia e avaliação no final.' },
    ],
  },
  {
    id: 'busca', version: 1, label: 'Como buscar', audience: 'cliente', match: (p) => p === '/busca',
    steps: [
      { target: 'search-input', title: 'Busca', body: 'Digite o nome, o móvel ou a especialidade.' },
      { target: ['search-filters', 'search-filters-toggle'], title: 'Filtros', body: 'Escolha cidade e bairro, nota mínima, faixa de preço ou toque em “Perto de mim” (sua localização é usada uma vez e não fica guardada).' },
      { target: 'search-results', title: 'Vitrines', body: 'Toque numa vitrine para ver portfólio, avaliações, área atendida e pedir orçamento.', optional: true },
    ],
  },
  {
    id: 'vitrine', version: 1, label: 'Como pedir orçamento', audience: 'cliente', match: re(/^\/profissionais\/[^/]+$/),
    steps: [
      { target: 'ws-portfolio', title: 'Veja o trabalho', body: 'Fotos e vídeos de móveis que a marcenaria já entregou.', optional: true },
      { target: 'ws-reviews', title: 'Avaliações de verdade', body: 'Só quem concluiu uma compra pode avaliar.', optional: true },
      { target: 'ws-quote', title: 'Pedir orçamento', body: 'Descreva o que precisa com medidas aproximadas. Não precisa ser exato: a medida certa é tirada na visita técnica.' },
      { target: 'ws-visit', title: 'Visita técnica', body: 'Escolha um horário livre na agenda. O endereço fica guardado criptografado e só você e a marcenaria veem.', optional: true },
      { target: 'ws-chat', title: 'Converse direto', body: 'Tire dúvidas, mande fotos do ambiente e áudios para a marcenaria.' },
    ],
  },
  {
    id: 'conversa_cliente', version: 1, label: 'Usar a conversa', audience: 'cliente', match: re(/^\/conversas\/\d+$/), login: true,
    steps: [
      { target: 'chat-input', title: 'Mensagens', body: 'Escreva aqui; a marcenaria recebe na hora.' },
      { target: 'chat-attach', title: 'Fotos, vídeos e PDF', body: 'Mande fotos do ambiente, vídeos curtos ou PDF com medidas. Só vocês dois veem.' },
      { target: 'chat-audio', title: 'Áudio', body: 'Prefere falar? Grave um áudio de até 3 minutos.', optional: true },
      { target: 'chat-call', title: 'Chamada de voz ou vídeo', body: 'Ligue direto daqui. Nada é gravado.', optional: true },
      { title: 'Aprovação de mudanças', body: 'Quando a marcenaria propuser uma mudança (medida, cor, prazo, preço), aparece um cartão nesta conversa para você aprovar ou recusar. Fica tudo registrado.' },
    ],
  },
  {
    id: 'portal', version: 1, label: 'Usar o portal', audience: 'cliente', match: (p) => p === '/meu-portal', login: true,
    steps: [
      { title: 'Tudo dos seus móveis aqui', body: 'Pagamentos, contratos, fabricação, entrega, manual e garantia de cada pedido, com os mesmos dados que a marcenaria vê.' },
      { target: 'portal-next', title: 'O que falta você fazer', body: 'Orçamento para responder, contrato para aceitar ou pagamento pendente aparecem primeiro.', optional: true },
      { target: 'portal-order', title: 'Cada pedido', body: 'A barra mostra a etapa. Toque no contrato para ler e aceitar; o manual aparece quando o móvel fica pronto.', optional: true },
    ],
  },
  {
    id: 'compra', version: 1, label: 'Acompanhar a compra', audience: 'cliente', match: re(/^\/minhas-compras\/\d+$/), login: true,
    steps: [
      { target: 'buy-steps', title: 'Em que pé está', body: 'Pagamento, produção, acabamento, entrega e montagem. Você recebe aviso a cada mudança.', optional: true },
      { target: 'buy-pay', title: 'Pagamento seguro', body: 'Quando o pagamento pelo site estiver ligado, você paga no Mercado Pago (Pix, cartão ou boleto). A compra só é marcada como paga quando o Mercado Pago confirma.', optional: true },
      { target: 'buy-assembly', title: 'Montagem', body: 'Com o móvel pronto, escolha aqui um horário para a montagem.', optional: true },
      { title: 'Garantia e avaliação', body: 'Ao concluir, a garantia começa a contar e você pode avaliar a marcenaria — isso ajuda outros clientes da quebrada.' },
    ],
  },
  {
    id: 'painel', version: 10, label: 'Conhecer o painel', audience: 'marceneiro', match: re(/^\/painel\/\d+$/), login: true,
    steps: [
      { title: 'Este é o painel da sua marcenaria 🪚', body: 'Daqui você cuida da vitrine, dos clientes, dos projetos e da produção. Vamos passar pelo principal — leva um minuto.' },
      { target: 'panel-checklist', title: 'Publique sua vitrine', body: 'Complete os itens desta lista (logo, sobre, cidade, especialidades, contato e um trabalho no portfólio) e envie para publicar.', optional: true },
      { target: 'nav-vitrine', title: 'Vitrine', body: 'Nome, logo, capa, região atendida, horários e formas de contato. É o que o cliente vê primeiro.', optional: true },
      { target: 'nav-portfolio', title: 'Portfólio', body: 'Fotos e vídeos dos móveis que você já fez. É o que mais convence o cliente.', optional: true },
      { target: 'nav-indicadores', title: 'Painel executivo', body: 'Faturamento, ticket médio, produção e estoque do período, comparados com o período anterior. Baixe em planilha ou imprima.', optional: true },
      { target: 'nav-relatorios', title: 'Relatórios', body: 'Vendas, financeiro, estoque, chapas, produção e pós-venda, com período e exportação em Excel, CSV ou PDF.', optional: true },
      { target: 'nav-assistente', title: 'Assistente', body: 'Pergunte do seu jeito: "quanto faturei este mês?", "quais projetos estão atrasados?". A resposta vem dos dados do sistema, com o seu acesso.', optional: true },
      { target: 'nav-pdv', title: 'PDV de balcão', body: 'Venda chapas inteiras, peças cortadas com fita, ferragens e sobras. Funciona com leitor de código, balança e sem internet (só dinheiro e maquininha).', optional: true },
      { target: 'nav-produtos', title: 'Produtos e preços', body: 'Cadastre o que vende no balcão, com código de barras e tabelas de preço (varejo, atacado, parceiros). Importa de planilha CSV.', optional: true },
      { target: 'nav-caixa', title: 'Caixa', body: 'Abertura, sangria, suprimento e fechamento com contagem das notas. Diferença precisa de justificativa.', optional: true },
      { target: 'nav-pedidos', title: 'Pedidos', body: 'Os pedidos de orçamento chegam aqui. Responder rápido faz diferença.', optional: true },
      { target: 'nav-projetos', title: 'Projetos', body: 'Descreva o móvel, gere as peças no motor paramétrico, veja em 2D e 3D e valide as medidas na visita. Do projeto validado saem plano de corte, lista de materiais, manual, etiquetas e orçamento.', optional: true },
      { target: 'nav-vendas', title: 'Vendas', body: 'Orçamentos enviados e pedidos fechados, do pagamento à entrega. Mude a etapa e o cliente é avisado.', optional: true },
      { target: 'nav-producao', title: 'Produção, estoque e financeiro', body: 'Quadro da produção por etapa, estoque de chapas e ferragens (baixa automática), contas a pagar e receber, fluxo de caixa e relatórios.', optional: true },
      { target: 'nav-pcp', title: 'Planejamento da produção', body: 'Etapas de cada ordem com responsável, máquina e tempo; programação pela capacidade das máquinas, cronograma e calendário. Só libera fabricação de projeto com validação técnica.', optional: true },
      { target: 'nav-qualidade', title: 'Qualidade', body: 'Inspeções por etapa, não conformidades com retrabalho e o custo de cada erro, e as causas que mais se repetem.', optional: true },
      { target: 'nav-propostas', title: 'Propostas e contratos', body: 'Mande o link da proposta para o cliente aprovar pelo celular, defina o cronograma de pagamento e gere o contrato a partir de modelos revisados pelo seu advogado.', optional: true },
      { target: 'nav-financeiro', title: 'Financeiro', body: 'Contas a pagar e receber com baixa parcial e estorno, saldos por conta, conciliação do extrato (OFX, CSV e Mercado Pago), fluxo projetado e DRE.', optional: true },
      { target: 'nav-custeio', title: 'Custeio', body: 'Custo previsto × realizado de cada projeto e quais móveis e materiais dão mais lucro.', optional: true },
      { target: 'nav-chapas', title: 'Chapas e sobras', body: 'Cada chapa com etiqueta e código, reservada para o projeto certo. As sobras ganham custo, local e podem ser vendidas no balcão ou anunciadas na vitrine.', optional: true },
      { target: 'nav-compras', title: 'Compras', body: 'Pedidos de compra com aprovação, recebimento pelo XML da nota e sugestão do que está acabando, já separada por fornecedor.', optional: true },
      { target: 'nav-cotacoes', title: 'Cotações com fornecedores', body: 'Peça preço de chapas e ferragens a partir da lista de materiais e compare preço e prazo.', optional: true },
      { target: 'nav-entregas', title: 'Entregas e montagens', body: 'Agende entregas e montagens com equipe e veículo, monte o roteiro do dia, confira os volumes pela etiqueta e feche com foto, assinatura e termo de conclusão. O montador vê tudo pelo celular.', optional: true },
      { target: 'nav-assistencia', title: 'Assistência técnica', body: 'Chamados do cliente e das montagens, com sugestão de garantia, especificação original das peças, ordem de reposição, visita técnica e custo de cada atendimento.', optional: true },
      { target: 'nav-pessoas', title: 'Pessoas', body: 'Ficha de cada colaborador (inclusive terceirizados), horas por projeto e etapa com aprovação, produtividade, bônus, reembolsos, documentos e treinamentos com validade. Cada um aponta as próprias horas em "Minhas horas".', optional: true },
      { target: 'nav-agenda', title: 'Agenda', body: 'Visitas técnicas e montagens pedidas pelos clientes. Confirme ou remarque.', optional: true },
      { target: 'nav-conversas', title: 'Conversas', body: 'Fale com os clientes, receba fotos e áudios, faça chamadas e peça aprovação de mudanças.', optional: true },
      { target: 'nav-equipe', title: 'Equipe', body: 'Convide projetista, vendedor, caixa, montador… cada um vê só o que precisa. Para acesso sob medida, crie um perfil.', optional: true },
      { title: 'Atalho', body: 'No computador, aperte Ctrl+K (ou /) para ir direto a qualquer tela.' },
      { target: 'help-button', title: 'Dicas sempre à mão', body: 'Toque neste botão para rever as dicas da tela em que você estiver.' },
    ],
  },
  {
    id: 'projeto', version: 1, label: 'Montar um projeto', audience: 'marceneiro', match: re(/^\/painel\/\d+\/projetos\/\d+$/), login: true,
    steps: [
      { target: 'proj-desc', title: '1. Descrição e requisitos', body: 'Cole o que o cliente contou. As regras (ou a IA, se você conectar o Gemini) separam medidas e detalhes. Cada item mostra de onde veio e precisa da sua confirmação.' },
      { target: 'proj-modules', title: '2. Módulos', body: 'Escolha o tipo (balcão, aéreo, guarda-roupa, estante), informe as medidas em milímetros e toque em “Gerar projeto”.' },
      { target: 'proj-result', title: '3. Peças, 2D e 3D', body: 'Confira a lista de peças com fita de borda, as ferragens e as vistas. Avisos técnicos aparecem aqui.', optional: true },
      { target: 'proj-validation', title: '4. Validação técnica', body: 'Depois de medir no local, marque o checklist e valide. Antes disso o projeto fica PRELIMINAR e nada vai para a produção.' },
      { target: 'proj-production', title: '5. Produção e orçamento', body: 'Escolha as chapas, gere o plano de corte, a lista de materiais, o manual e as etiquetas, e monte o orçamento com a sua tabela de preços.', optional: true },
    ],
  },
  {
    id: 'conversa_marcenaria', version: 1, label: 'Atender na conversa', audience: 'marceneiro', match: re(/^\/painel\/\d+\/conversas\/\d+$/), login: true,
    steps: [
      { target: 'chat-input', title: 'Atenda por aqui', body: 'O cliente recebe na hora. O histórico fica guardado para a equipe.' },
      { target: 'chat-attach', title: 'Arquivos', body: 'Mande fotos, vídeos e PDF (projeto, catálogo de cores). Tudo privado.' },
      { target: 'chat-approval', title: 'Peça aprovação', body: 'Mudou medida, cor, prazo ou preço? Peça a aprovação formal: o cliente aprova ou recusa e fica registrado.' },
      { target: 'chat-call', title: 'Chamada', body: 'Ligue por voz ou vídeo para tirar dúvidas na hora.', optional: true },
    ],
  },
  {
    id: 'fornecedor', version: 1, label: 'Área do fornecedor', audience: 'fornecedor', match: (p) => p === '/fornecedor', login: true,
    steps: [
      { target: ['sup-form', 'sup-status'], title: 'Seu cadastro', body: 'Informe o que você fornece e os estados que atende. A equipe aprova o cadastro antes das cotações começarem a chegar.' },
      { target: 'sup-rfqs', title: 'Cotações', body: 'As marcenarias da sua área e região pedem preço item a item. Preencha o que você tem, o prazo e a validade; o total é calculado pela plataforma.', optional: true },
    ],
  },
]

export const tourFor = (path: string) => TOURS.find((t) => t.match(path))
