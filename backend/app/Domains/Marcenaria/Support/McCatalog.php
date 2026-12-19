<?php

namespace App\Domains\Marcenaria\Support;

/** Listas fixas do Marceneiros da Quebrada (ADR-063). Valores comerciais NÃO ficam aqui (mc_settings). */
final class McCatalog
{
    public const WORKSHOP_KINDS = [
        'autonomo' => 'Marceneiro autônomo',
        'empresa' => 'Empresa de marcenaria',
        'projetista' => 'Projetista',
        'montador' => 'Montador de móveis',
    ];

    public const SUPPLIER_KINDS = [
        'chapas' => 'Chapas MDF e MDP', 'ferragens' => 'Ferragens', 'maquinas' => 'Máquinas', 'ferramentas' => 'Ferramentas', 'acessorios' => 'Acessórios',
        'corte' => 'Serviço de corte', 'cnc' => 'Serviço CNC', 'fitas' => 'Fitas de borda', 'transporte' => 'Transporte',
    ];

    /** Papéis dentro da marcenaria e o que cada um pode fazer no painel (RBAC do tenant). */
    public const MEMBER_ROLES = [
        'owner' => 'Dono', 'manager' => 'Gerente', 'designer' => 'Projetista', 'cutting_operator' => 'Operador de plano de corte',
        'assembler' => 'Montador', 'collaborator' => 'Colaborador',
        // ERP (ADR-073)
        'salesperson' => 'Vendedor', 'cashier' => 'Operador de caixa', 'finance' => 'Financeiro', 'purchasing' => 'Compras', 'driver' => 'Motorista',
    ];

    public const PERMISSIONS = [
        'owner' => ['*'],
        'manager' => ['workshop.edit', 'portfolio.manage', 'services.manage', 'leads.view', 'leads.manage', 'customers.view', 'customers.manage', 'visits.manage', 'chat', 'members.view', 'members.manage', 'projects.view', 'projects.manage', 'projects.validate', 'quotes.manage', 'production.manage', 'catalog.manage', 'finance.view', 'finance.manage',
            'dashboard.view', 'branches.manage', 'profiles.manage', 'pos.sell', 'pos.discount', 'pos.cancel', 'prices.edit', 'cash.operate', 'cash.withdraw', 'cash.close',
            'stock.adjust', 'costs.view', 'refunds.manage', 'fiscal.emit', 'customers.export', 'purchasing.manage', 'products.manage', 'purchasing.approve', 'quality.manage', 'machines.manage', 'logistics.manage', 'logistics.execute', 'service.manage', 'people.manage'],
        'designer' => ['portfolio.manage', 'leads.view', 'customers.view', 'visits.manage', 'chat', 'members.view', 'projects.view', 'projects.manage', 'projects.validate', 'quotes.manage', 'catalog.manage'],
        'cutting_operator' => ['members.view', 'projects.view', 'production.manage', 'quality.manage'],
        'assembler' => ['members.view', 'visits.view', 'projects.view', 'production.view', 'logistics.execute'],
        'collaborator' => ['members.view', 'leads.view', 'customers.view', 'chat'],
        // ERP (ADR-073): papéis prontos; cada marcenaria pode criar perfis próprios (mc_role_profiles)
        'salesperson' => ['members.view', 'leads.view', 'leads.manage', 'customers.view', 'customers.manage', 'chat', 'projects.view', 'quotes.manage', 'visits.manage', 'pos.sell', 'dashboard.view', 'logistics.view', 'service.view'],
        'cashier' => ['members.view', 'customers.view', 'pos.sell', 'cash.operate'],
        'finance' => ['members.view', 'customers.view', 'finance.view', 'finance.manage', 'costs.view', 'cash.close', 'refunds.manage', 'dashboard.view'],
        'purchasing' => ['members.view', 'catalog.manage', 'production.view', 'stock.adjust', 'purchasing.manage', 'costs.view', 'products.manage'],
        'driver' => ['members.view', 'visits.view', 'logistics.execute'],
    ];

    /**
     * Rótulos das permissões, por grupo — usados no editor de perfis de acesso (ADR-073).
     * Permissões de risco (seção 41 do prompt do ERP) ficam separadas para o dono enxergar.
     */
    public const PERMISSION_GROUPS = [
        'Geral' => ['dashboard.view' => 'Ver indicadores da empresa', 'workshop.edit' => 'Editar dados da empresa e vitrine', 'branches.manage' => 'Filiais e depósitos',
            'members.view' => 'Ver equipe', 'members.manage' => 'Convidar e gerenciar equipe', 'profiles.manage' => 'Perfis de acesso'],
        'Comercial' => ['leads.view' => 'Ver pedidos de orçamento', 'leads.manage' => 'Responder pedidos de orçamento', 'customers.view' => 'Ver clientes',
            'customers.manage' => 'Cadastrar e editar clientes', 'quotes.manage' => 'Orçamentos e vendas', 'chat' => 'Conversar com clientes', 'visits.view' => 'Ver agenda',
            'visits.manage' => 'Gerenciar agenda', 'portfolio.manage' => 'Portfólio', 'services.manage' => 'Serviços da vitrine',
            'products.manage' => 'Produtos e tabelas de preço'],
        'PDV e caixa' => ['pos.sell' => 'Vender no PDV', 'cash.operate' => 'Abrir caixa, receber e suprir', 'pos.discount' => 'Conceder desconto acima do limite',
            'pos.cancel' => 'Cancelar venda', 'cash.withdraw' => 'Fazer sangria', 'cash.close' => 'Fechar e conferir caixa'],
        'Engenharia e produção' => ['projects.view' => 'Ver projetos', 'projects.manage' => 'Criar e editar projetos', 'projects.validate' => 'Validação técnica',
            'production.view' => 'Ver produção e estoque', 'production.manage' => 'Mover produção e lançar estoque', 'catalog.manage' => 'Catálogo técnico, materiais e cotações',
            'quality.manage' => 'Inspeções e não conformidades', 'machines.manage' => 'Máquinas e manutenção'],
        'Entregas e pós-venda' => ['logistics.view' => 'Ver agenda de entregas e roteiros', 'logistics.manage' => 'Agendar entregas e montagens, veículos e equipes', 'logistics.execute' => 'Executar entregas e montagens (app do montador)',
            'service.view' => 'Ver chamados de assistência', 'service.manage' => 'Assistência técnica e garantia'],
        'Pessoas' => ['people.view' => 'Ver colaboradores, horas e produtividade', 'people.manage' => 'Cadastrar colaboradores, aprovar horas, bonificações e reembolsos'],
        'Estoque e compras' => ['stock.adjust' => 'Ajustar estoque (inventário)', 'purchasing.manage' => 'Compras e fornecedores', 'purchasing.approve' => 'Aprovar pedidos de compra'],
        'Financeiro e fiscal' => ['finance.view' => 'Ver financeiro', 'finance.manage' => 'Lançar e baixar contas', 'costs.view' => 'Ver custos e margens',
            'prices.edit' => 'Alterar preços', 'refunds.manage' => 'Estornar', 'fiscal.emit' => 'Emitir documentos fiscais', 'customers.export' => 'Exportar dados de clientes'],
    ];

    /** Máquinas e estações (ADR-077, seção 22). */
    public const MACHINE_TYPES = ['panel_saw' => 'Esquadrejadeira', 'beam_saw' => 'Seccionadora', 'saw' => 'Serra', 'edge_bander' => 'Coladeira de borda', 'drill' => 'Furadeira',
        'router' => 'Tupia', 'machining_center' => 'Centro de usinagem', 'cnc' => 'Máquina CNC', 'compressor' => 'Compressor', 'sander' => 'Lixadeira', 'auxiliary' => 'Equipamento auxiliar',
        'bench' => 'Bancada (estação)', 'finishing_booth' => 'Cabine de acabamento', 'packing' => 'Embalagem', 'vehicle' => 'Veículo'];

    /** Passos de rastreio da peça pelo QR (seção 24). */
    public const PIECE_STEPS = ['start' => 'Início da fabricação', 'cut' => 'Corte concluído', 'edge' => 'Fita de borda aplicada', 'drill' => 'Furação', 'inspect' => 'Inspeção',
        'pack' => 'Embalagem', 'ship' => 'Expedição', 'assemble' => 'Montagem'];

    /** Checklists de qualidade (seção 23): itens iniciais, editáveis pela marcenaria. */
    public const QUALITY_KINDS = [
        'dimensional' => ['Conferência dimensional', ['Medidas das peças conferem com a lista de corte (tolerância da marcenaria)', 'Esquadro conferido', 'Espessura conferida']],
        'cut' => ['Qualidade do corte', ['Sem lascas na face aparente', 'Sentido do veio correto', 'Bordas retas, sem rebarba']],
        'edge' => ['Aplicação de fita de borda', ['Fita no lado certo de cada peça', 'Sem descolamento nas pontas', 'Refilo e acabamento sem sobras de cola']],
        'drilling' => ['Furação', ['Posição dos furos confere com o projeto', 'Profundidade correta, sem atravessar a face', 'Furos de dobradiça e corrediça no lugar']],
        'finishing' => ['Acabamento', ['Cor e textura conforme o pedido', 'Sem riscos, manchas ou bolhas', 'Superfície limpa']],
        'integrity' => ['Integridade das peças', ['Sem trincas ou quebras', 'Sem umidade ou empenamento', 'Etiqueta legível em cada peça']],
        'hardware' => ['Compatibilidade de ferragens', ['Ferragens conferem com a lista do projeto', 'Modelo compatível com a espessura e a furação', 'Quantidade completa por módulo']],
        'assembly' => ['Montagem', ['Portas alinhadas e reguladas', 'Gavetas correm sem travar', 'Fixação na parede conforme a validação técnica']],
        'packing' => ['Embalagem', ['Peças protegidas nas quinas', 'Volumes identificados com etiqueta', 'Ferragens embaladas e identificadas por módulo']],
        'delivery' => ['Entrega', ['Volumes conferidos com a lista', 'Sem avaria no transporte', 'Cliente conferiu e assinou o recebimento']],
    ];

    /** Causas de não conformidade (seção 23). */
    public const NC_CAUSES = ['measure_error' => 'Erro de medida', 'cut_error' => 'Erro de corte', 'edge_failure' => 'Falha na fita de borda', 'drilling_error' => 'Furação errada',
        'material_defect' => 'Defeito do material', 'handling_damage' => 'Avaria no manuseio', 'design_error' => 'Erro de projeto', 'hardware_mismatch' => 'Ferragem incompatível',
        'finishing_defect' => 'Defeito de acabamento', 'transport_damage' => 'Avaria no transporte', 'other' => 'Outra'];

    /**
     * Etapas padrão do PCP (seção 20): [nome, etapa do Kanban, passo da peça, inspeção exigida, ligada por padrão, checklist].
     * Tempo estimado e máquina ficam vazios: cada marcenaria informa os seus.
     */
    public const DEFAULT_OPERATIONS = [
        'measure_check' => ['Conferência de medidas', 'backlog', null, null, true, ['Medidas do ambiente conferidas na visita', 'Interferências (tomadas, canos, rodapé) anotadas']],
        'tech_approval' => ['Aprovação técnica', 'backlog', null, null, true, ['Projeto validado pelo responsável técnico']],
        'material_pick' => ['Separação de materiais', 'backlog', null, null, true, ['Chapas reservadas para o projeto', 'Ferragens separadas']],
        'cut_plan' => ['Plano de corte', 'backlog', null, null, true, ['Plano de corte final gerado', 'Etiquetas impressas']],
        'cutting' => ['Corte', 'cutting', 'cut', 'cut', true, []],
        'edging' => ['Aplicação de fita de borda', 'edging', 'edge', 'edge', true, []],
        'drilling' => ['Furação', 'drilling', 'drill', 'drilling', true, []],
        'machining' => ['Usinagem', 'drilling', null, null, false, []],
        'pre_assembly' => ['Pré-montagem', 'assembly_prep', null, null, true, []],
        'finishing' => ['Acabamento', 'finishing', null, 'finishing', false, []],
        'inspection' => ['Inspeção de qualidade', 'finishing', 'inspect', 'dimensional', true, []],
        'packing' => ['Embalagem', 'ready', 'pack', 'packing', true, []],
        'shipping' => ['Expedição', 'ready', 'ship', null, true, ['Volumes conferidos com a lista']],
        'delivery' => ['Entrega', 'ready', null, 'delivery', true, []],
        'assembly' => ['Montagem', 'ready', 'assemble', 'assembly', true, []],
        'acceptance' => ['Aceite do cliente', 'ready', null, null, true, ['Cliente conferiu o móvel montado']],
    ];

    /** Entregas e montagens (ADR-080, seção 29). */
    public const DELIVERY_KINDS = ['delivery' => 'Entrega', 'installation' => 'Montagem/instalação', 'both' => 'Entrega e montagem', 'assistance' => 'Assistência técnica'];

    public const DELIVERY_STATUSES = ['scheduled' => 'Agendada', 'loading' => 'Carregando', 'in_transit' => 'A caminho', 'on_site' => 'No local', 'completed' => 'Concluída', 'failed' => 'Não realizada', 'cancelled' => 'Cancelada'];

    public const OCCURRENCE_KINDS = ['damage' => 'Avaria', 'missing_part' => 'Peça faltando', 'wrong_part' => 'Peça errada', 'measure' => 'Medida do ambiente diferente', 'access' => 'Acesso ao local',
        'customer_absent' => 'Cliente ausente', 'wall' => 'Parede/fixação', 'other' => 'Outra'];

    /** Itens iniciais (editáveis em cada agendamento). */
    public const LOADING_CHECKLIST = ['Volumes conferidos com a lista', 'Ferragens embaladas por módulo', 'Peças protegidas nas quinas', 'Manual e etiquetas junto'];

    public const TOOLS_CHECKLIST = ['Furadeira/parafusadeira e brocas', 'Nível e trena', 'Esquadro', 'Buchas e parafusos de fixação', 'Gabarito de furação', 'Lona/proteção do piso'];

    /** Assistência técnica (ADR-080, seção 31). */
    /** Funções dos colaboradores (seção 28). */
    public const JOB_ROLES = ['woodworker' => 'Marceneiro', 'designer' => 'Projetista', 'salesperson' => 'Vendedor', 'machine_operator' => 'Operador de máquinas', 'helper' => 'Auxiliar',
        'assembler' => 'Montador', 'driver' => 'Motorista', 'admin' => 'Administrativo', 'cashier' => 'Operador de caixa', 'outsourced' => 'Prestador terceirizado'];

    /** Etapas para apontamento de horas. Produção de fábrica já é apontada no PCP (não entra de novo no custeio). */
    public const WORK_STAGES = ['measure' => 'Medição/visita técnica', 'design' => 'Projeto', 'production' => 'Produção (fábrica)', 'finishing' => 'Acabamento', 'assembly' => 'Montagem',
        'delivery' => 'Entrega', 'service' => 'Assistência', 'sales' => 'Atendimento/vendas', 'admin' => 'Administrativo', 'training' => 'Treinamento', 'other' => 'Outro'];

    public const EXPENSE_CATEGORIES = ['fuel' => 'Combustível', 'toll' => 'Pedágio/estacionamento', 'meal' => 'Alimentação', 'material' => 'Material comprado na rua', 'tool' => 'Ferramenta',
        'transport' => 'Transporte/aplicativo', 'other' => 'Outra'];

    /**
     * Avisos automáticos (seção 33): chave => [rótulo, para quem, permissão de quem recebe na marcenaria ou null = cliente].
     * Cada marcenaria liga/desliga (padrão: ligado) e escolhe a antecedência dos avisos por data.
     */
    public const AUTOMATIONS = [
        'quote_sent' => ['Orçamento enviado', 'Cliente', null],
        'quote_approved' => ['Orçamento aprovado', 'Equipe de vendas', 'quotes.manage'],
        'payment_confirmed' => ['Pagamento confirmado', 'Cliente e financeiro', 'finance.view'],
        'installment_due' => ['Parcela perto do vencimento', 'Cliente', null],
        'material_short' => ['Material em falta (MRP)', 'Compras', 'purchasing.manage'],
        'production_started' => ['Produção iniciada', 'Cliente', null],
        'production_finished' => ['Produção concluída', 'Cliente', null],
        'delivery_scheduled' => ['Entrega agendada', 'Cliente', null],
        'assembly_scheduled' => ['Montagem agendada', 'Cliente', null],
        'warranty_expiring' => ['Garantia perto do fim', 'Cliente', null],
        'documents_expiring' => ['Documento ou treinamento vencendo', 'Gestão de pessoas', 'people.manage'],
    ];

    /** Assuntos do suporte da plataforma (ADR-085). */
    public const SUPPORT_CATEGORIES = ['access' => 'Acesso e equipe', 'pos' => 'PDV e caixa', 'payments' => 'Pagamentos e Mercado Pago', 'projects' => 'Projetos e plano de corte',
        'production' => 'Produção e estoque', 'finance' => 'Financeiro e relatórios', 'plan' => 'Plano e cobrança', 'bug' => 'Algo não funciona', 'other' => 'Outro'];

    public const SERVICE_CATEGORIES = ['hinge' => 'Dobradiça', 'slide' => 'Corrediça', 'alignment' => 'Porta desalinhada', 'edge' => 'Fita de borda soltando', 'surface' => 'Avaria na superfície',
        'moisture' => 'Umidade/inchaço', 'structure' => 'Estrutura/fixação', 'missing' => 'Peça faltando', 'installation' => 'Montagem/instalação', 'other' => 'Outro'];

    public const TICKET_STATUSES = ['open' => 'Aberto', 'scheduled' => 'Visita agendada', 'in_service' => 'Em atendimento', 'waiting_parts' => 'Aguardando peças', 'resolved' => 'Resolvido',
        'closed' => 'Encerrado', 'rejected' => 'Não procedente'];

    /** Módulos do ERP (ADR-073): habilitados por plano e por marcenaria pelo superadmin. Controle desligado por padrão (tudo liberado). */
    public const ERP_MODULES = [
        'dashboard' => 'Indicadores', 'crm' => 'CRM e clientes', 'sales' => 'Orçamentos e pedidos', 'pos' => 'PDV', 'cash' => 'Caixa', 'contracts' => 'Contratos',
        'engineering' => 'Projetos inteligentes', 'cutting' => 'Plano de corte', 'stock' => 'Estoque', 'sheets' => 'Chapas e sobras', 'purchasing' => 'Compras',
        'production' => 'Produção (PCP)', 'mrp' => 'MRP', 'machines' => 'Máquinas e manutenção', 'quality' => 'Qualidade', 'finance' => 'Financeiro',
        'fiscal' => 'Fiscal', 'logistics' => 'Entregas e montagens', 'workforce' => 'Funcionários', 'warranty' => 'Garantia e assistência',
        'marketplace' => 'Marketplace', 'reports' => 'Relatórios', 'ai' => 'Assistente de IA', 'multi_branch' => 'Várias filiais', 'multi_warehouse' => 'Vários depósitos',
        'multi_cash' => 'Vários caixas', 'mercadopago' => 'Mercado Pago',
    ];

    /** PDV (ADR-074): unidades de venda (seção 8 do prompt do ERP). */
    public const SALE_UNITS = ['un' => 'Unidade', 'chapa' => 'Chapa', 'm' => 'Metro linear', 'm2' => 'Metro quadrado', 'm3' => 'Metro cúbico', 'kg' => 'Quilograma',
        'kit' => 'Kit', 'hora' => 'Hora técnica', 'diaria' => 'Diária', 'corte' => 'Corte', 'furo' => 'Furo', 'peca' => 'Peça'];

    /** Tipos de produto: mercadoria, serviço, chapa (vende inteira ou cortada) e móvel pronto. */
    public const PRODUCT_KINDS = ['good' => 'Mercadoria', 'service' => 'Serviço', 'sheet' => 'Chapa (inteira ou cortada)', 'furniture' => 'Móvel pronto', 'digital' => 'Projeto digital'];

    public const PRICE_TABLE_KINDS = ['retail' => 'Varejo', 'wholesale' => 'Atacado', 'resale' => 'Revenda', 'partner' => 'Marceneiros parceiros', 'consumer' => 'Consumidor final',
        'marketplace' => 'Marketplace', 'promo' => 'Promoção', 'other' => 'Outra'];

    /**
     * Formas de pagamento do PDV. confirm: operator = conferido pelo operador (dinheiro na gaveta, comprovante da maquininha, extrato do banco);
     * receivable = vira conta a receber; api = só a API do provedor confirma (Mercado Pago — Fase 2B). Comprovante enviado pelo cliente nunca confirma nada.
     */
    public const PAYMENT_METHODS = [
        'cash' => ['label' => 'Dinheiro', 'confirm' => 'operator', 'offline' => true],
        'debit' => ['label' => 'Cartão de débito (maquininha)', 'confirm' => 'operator', 'offline' => true],
        'credit' => ['label' => 'Cartão de crédito (maquininha)', 'confirm' => 'operator', 'offline' => true],
        'pix' => ['label' => 'Pix (conferido no banco)', 'confirm' => 'operator', 'offline' => false],
        'transfer' => ['label' => 'Transferência (conferida no banco)', 'confirm' => 'operator', 'offline' => false],
        'boleto' => ['label' => 'Boleto', 'confirm' => 'receivable', 'offline' => false],
        'term' => ['label' => 'A prazo (crediário)', 'confirm' => 'receivable', 'offline' => false],
        // ADR-075: confirmados SÓ pela API do Mercado Pago (aparecem quando a integração estiver ligada e a conta conectada)
        'pix_mp' => ['label' => 'Pix Mercado Pago (QR)', 'confirm' => 'api', 'offline' => false],
        'point' => ['label' => 'Maquininha Mercado Pago (Point)', 'confirm' => 'api', 'offline' => false],
        // ADR-075: saldo da própria marcenaria (crédito do cliente e vale-compra)
        'store_credit' => ['label' => 'Crédito do cliente', 'confirm' => 'internal', 'offline' => false],
        'voucher' => ['label' => 'Vale-compra', 'confirm' => 'internal', 'offline' => false],
    ];

    public const CASH_MOVEMENT_KINDS = ['opening' => 'Abertura', 'sale' => 'Venda', 'change' => 'Troco', 'supply' => 'Suprimento', 'withdrawal' => 'Sangria',
        'transfer_out' => 'Transferência enviada', 'transfer_in' => 'Transferência recebida', 'refund' => 'Devolução', 'receipt' => 'Recebimento', 'payment' => 'Pagamento'];

    /** CRM (seção 13): origem do lead e funil padrão. kind: open | won | lost. */
    public const LEAD_SOURCES = ['marketplace' => 'Marketplace', 'pdv' => 'PDV', 'whatsapp' => 'WhatsApp', 'instagram' => 'Instagram', 'google' => 'Google', 'indicacao' => 'Indicação',
        'site' => 'Site próprio', 'presencial' => 'Atendimento presencial', 'manual' => 'Cadastro manual', 'redes' => 'Outras redes sociais'];

    public const CRM_DEFAULT_STAGES = [['Novo lead', 'open'], ['Primeiro contato', 'open'], ['Visita técnica', 'open'], ['Levantamento de medidas', 'open'], ['Projeto em elaboração', 'open'],
        ['Orçamento enviado', 'open'], ['Negociação', 'open'], ['Projeto aprovado', 'open'], ['Aguardando pagamento', 'open'], ['Venda realizada', 'won'], ['Pós-venda', 'won'], ['Cliente perdido', 'lost']];

    public const CRM_ACTIVITY_KINDS = ['note' => 'Anotação', 'call' => 'Ligação', 'whatsapp' => 'WhatsApp', 'visit' => 'Visita', 'email' => 'E-mail', 'task' => 'Tarefa'];

    /** Canais de venda (pedidos e PDV). */
    public const SALES_CHANNELS = ['marketplace' => 'Marketplace', 'pos' => 'PDV (balcão)', 'phone' => 'Telefone', 'whatsapp' => 'WhatsApp', 'instagram' => 'Instagram',
        'in_person' => 'Atendimento presencial', 'site' => 'Site próprio', 'other' => 'Outro'];

    /** Biblioteca de móveis (seção 8): categorias usadas no portfólio, nos pedidos e nos modelos paramétricos. */
    public const FURNITURE = [
        'cozinha' => 'Cozinha planejada', 'aereo' => 'Armário aéreo', 'balcao' => 'Balcão', 'guarda_roupa' => 'Guarda-roupa', 'closet' => 'Closet',
        'painel_tv' => 'Painel de TV', 'rack' => 'Rack', 'escrivaninha' => 'Escrivaninha', 'mesa' => 'Mesa', 'bancada' => 'Bancada', 'estante' => 'Estante',
        'nicho' => 'Nicho', 'criado_mudo' => 'Criado-mudo', 'comoda' => 'Cômoda', 'sapateira' => 'Sapateira', 'gabinete_banheiro' => 'Gabinete de banheiro',
        'comercial' => 'Móvel comercial', 'escritorio' => 'Móvel de escritório', 'lavanderia' => 'Móvel de lavanderia', 'personalizado' => 'Projeto personalizado',
    ];

    public const BUDGET_RANGES = [
        'ate_2k' => 'Até R$ 2 mil', '2k_5k' => 'R$ 2 mil a 5 mil', '5k_10k' => 'R$ 5 mil a 10 mil', '10k_20k' => 'R$ 10 mil a 20 mil', 'acima_20k' => 'Acima de R$ 20 mil', 'nao_sei' => 'Ainda não sei',
    ];

    public const SERVICE_UNITS = ['projeto' => 'por projeto', 'm2' => 'por m²', 'm' => 'por metro linear', 'hora' => 'por hora', 'visita' => 'por visita', 'peca' => 'por peça'];

    public const LEAD_STATUS = [
        'new' => 'Novo', 'contacted' => 'Em contato', 'visit_scheduled' => 'Visita marcada', 'quoted' => 'Orçamento enviado', 'won' => 'Fechado', 'lost' => 'Perdido', 'cancelled' => 'Cancelado pelo cliente',
    ];

    /** Etapas do quadro de produção (Kanban). */
    public const PRODUCTION_STAGES = ['backlog' => 'A fazer', 'cutting' => 'Corte', 'edging' => 'Fita de borda', 'drilling' => 'Furação e usinagem', 'assembly_prep' => 'Pré-montagem', 'finishing' => 'Acabamento', 'ready' => 'Pronto', 'delivered' => 'Entregue'];

    /**
     * Serviços de segundo nível que podem ser cobrados (ADR-070). Todos começam liberados.
     * trigger: quem aciona; payers: quem pode pagar (cliente = entra no orçamento do projeto ou carteira do cliente).
     */
    public const PAID_FEATURES = [
        'project_generate' => ['label' => 'Gerar versão do projeto (motor paramétrico)', 'trigger' => 'workshop', 'payers' => ['workshop', 'customer']],
        'ai_interpret' => ['label' => 'Interpretação da descrição por IA', 'trigger' => 'workshop', 'payers' => ['workshop', 'customer']],
        'cutting_plan' => ['label' => 'Plano de corte otimizado', 'trigger' => 'workshop', 'payers' => ['workshop', 'customer']],
        'documents_release' => ['label' => 'Liberação de documentos técnicos', 'trigger' => 'workshop', 'payers' => ['workshop', 'customer']],
        'quote_create' => ['label' => 'Orçamento automático', 'trigger' => 'workshop', 'payers' => ['workshop', 'customer']],
        'rfq_create' => ['label' => 'Cotação com fornecedores', 'trigger' => 'workshop', 'payers' => ['workshop']],
        'digital_publish' => ['label' => 'Publicar projeto digital na loja', 'trigger' => 'workshop', 'payers' => ['workshop']],
        'public_assistant' => ['label' => 'Assistente de projeto para o cliente', 'trigger' => 'customer', 'payers' => ['customer']],
        'erp_assistant_ai' => ['label' => 'Assistente do ERP com IA', 'trigger' => 'workshop', 'payers' => ['workshop']],
    ];

    /** Categorias do financeiro. */
    public const FINANCE_CATEGORIES = ['venda' => 'Venda', 'materiais' => 'Materiais', 'ferragens' => 'Ferragens', 'mao_de_obra' => 'Mão de obra', 'aluguel' => 'Aluguel', 'energia' => 'Energia', 'transporte' => 'Transporte', 'impostos' => 'Impostos', 'tarifas' => 'Tarifas de pagamento', 'comissao_plataforma' => 'Comissão da plataforma', 'equipamentos' => 'Equipamentos', 'estorno' => 'Estorno', 'assinatura_plataforma' => 'Plano da plataforma', 'servicos_plataforma' => 'Serviços da plataforma', 'outros' => 'Outros'];

    /**
     * Plano de contas gerencial inicial (ADR-078): [código, nome, grupo do DRE, categoria antiga]. Editável pela marcenaria
     * e pelo contador; não traz alíquota nem classificação tributária. Grupo "off" fica fora do DRE.
     */
    public const DEFAULT_CHART = [
        ['1.01', 'Venda de móveis sob encomenda', 'revenue', 'venda'], ['1.02', 'Venda de balcão (PDV)', 'revenue', 'venda_pdv'], ['1.03', 'Montagem e instalação', 'revenue', null],
        ['1.04', 'Projetos digitais', 'revenue', null], ['1.09', 'Outras receitas', 'revenue', null],
        ['2.01', 'Impostos sobre vendas', 'deductions', 'impostos'], ['2.02', 'Devoluções e cancelamentos', 'deductions', 'estorno'], ['2.03', 'Devoluções do balcão', 'deductions', 'estorno_pdv'],
        ['2.04', 'Trocas do balcão', 'deductions', 'devolucao_pdv'],
        ['3.01', 'Chapas e materiais', 'cost', 'materiais'], ['3.02', 'Compras de mercadorias', 'cost', 'compra'], ['3.03', 'Ferragens', 'cost', 'ferragens'], ['3.04', 'Mão de obra direta', 'cost', 'mao_de_obra'],
        ['3.05', 'Serviços terceirizados', 'cost', null], ['3.06', 'Fretes e transporte', 'cost', 'transporte'], ['3.07', 'Embalagem, colas e consumíveis', 'cost', null],
        ['3.08', 'Montagem terceirizada', 'cost', null], ['3.09', 'Devoluções a fornecedores', 'cost', 'devolucao_fornecedor'],
        ['4.01', 'Aluguel', 'expense', 'aluguel'], ['4.02', 'Energia elétrica', 'expense', 'energia'], ['4.03', 'Tarifas de pagamento', 'expense', 'tarifas'],
        ['4.04', 'Comissões da plataforma', 'expense', 'comissao_plataforma'], ['4.05', 'Comissões de vendedores', 'expense', null], ['4.06', 'Plano e serviços da plataforma', 'expense', 'assinatura_plataforma'],
        ['4.07', 'Serviços da plataforma', 'expense', 'servicos_plataforma'], ['4.08', 'Manutenção de máquinas', 'expense', null], ['4.09', 'Equipamentos', 'expense', 'equipamentos'],
        ['4.10', 'Salários e encargos administrativos', 'expense', null], ['4.99', 'Outras despesas', 'expense', 'outros'],
        ['5.01', 'Juros e rendimentos recebidos', 'financial', null], ['5.02', 'Juros, multas e tarifas bancárias', 'financial', null],
        ['6.01', 'Adiantamentos de clientes', 'off', null], ['6.02', 'Reembolsos', 'off', null], ['6.03', 'Aportes e retiradas dos sócios', 'off', null],
    ];

    public const DRE_GROUPS = ['revenue' => 'Receita', 'deductions' => 'Deduções', 'cost' => 'Custos', 'expense' => 'Despesas operacionais', 'financial' => 'Resultado financeiro', 'off' => 'Fora do DRE'];

    /** Modalidades comerciais do orçamento (seção 18 do prompt). */
    public const COMMERCIAL_MODES = ['full' => 'Móvel fabricado e montado', 'kit' => 'Kit para montar (peças cortadas e fitadas)', 'project_only' => 'Só o projeto'];

    /** Validação técnica (seção 6): tudo precisa estar conferido antes de o projeto deixar de ser preliminar. */
    public const VALIDATION_CHECKLIST = [
        'site_measured' => 'Medidas conferidas no local (trena/laser)',
        'square_plumb' => 'Prumo, nível e esquadro das paredes e do piso conferidos',
        'interferences' => 'Interferências conferidas (tomadas, janelas, rodapé, encanamento, rodameio)',
        'wall_fixing' => 'Tipo de parede e fixação definidos',
        'loads' => 'Cargas das prateleiras e gavetas conferidas',
        'access' => 'Acesso para entrega e montagem conferido (portas, elevador, escada)',
        'materials' => 'Materiais e ferragens disponíveis confirmados',
    ];

    /** Estados do projeto (seção 18) — usados a partir da fase 2. */
    public const PROJECT_STATUS = [
        'draft' => 'Rascunho', 'awaiting_info' => 'Aguardando informações', 'preliminary' => 'Projeto preliminar', 'awaiting_validation' => 'Aguardando validação técnica',
        'quote_sent' => 'Orçamento enviado', 'awaiting_approval' => 'Aguardando aprovação', 'awaiting_payment' => 'Aguardando pagamento', 'payment_approved' => 'Pagamento aprovado',
        'in_production' => 'Em produção', 'finishing' => 'Em acabamento', 'ready_for_delivery' => 'Pronto para entrega', 'in_transit' => 'Em transporte',
        'assembling' => 'Em montagem', 'completed' => 'Concluído', 'cancelled' => 'Cancelado',
    ];

    /** Slugs que não podem virar vitrine (colidem com rotas). */
    public const RESERVED_SLUGS = ['busca', 'painel', 'entrar', 'conta', 'admin', 'api', 'novo', 'cadastro', 'profissionais', 'fornecedores', 'projetos', 'planos', 'ajuda', 'auth'];

    public static function km(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * 6371.0 * asin(min(1, sqrt($a)));
    }

    public static function validCpf(string $cpf): bool
    {
        $c = preg_replace('/\D/', '', $cpf) ?? '';
        if (strlen($c) !== 11 || preg_match('/^(\d)\1{10}$/', $c)) {
            return false;
        }
        for ($t = 9; $t < 11; $t++) {
            $d = 0;
            for ($i = 0; $i < $t; $i++) {
                $d += (int) $c[$i] * (($t + 1) - $i);
            }
            $d = ((10 * $d) % 11) % 10;
            if ((int) $c[$t] !== $d) {
                return false;
            }
        }

        return true;
    }

    public static function validCnpj(string $cnpj): bool
    {
        $c = preg_replace('/\D/', '', $cnpj) ?? '';
        if (strlen($c) !== 14 || preg_match('/^(\d)\1{13}$/', $c)) {
            return false;
        }
        foreach ([12, 13] as $len) {
            $w = $len === 12 ? [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2] : [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
            $sum = 0;
            for ($i = 0; $i < $len; $i++) {
                $sum += (int) $c[$i] * $w[$i];
            }
            $r = $sum % 11;
            if ((int) $c[$len] !== ($r < 2 ? 0 : 11 - $r)) {
                return false;
            }
        }

        return true;
    }

    public static function maskDocument(string $type, string $digits): string
    {
        return $type === 'cnpj'
            ? substr($digits, 0, 2).'.'.substr($digits, 2, 3).'.'.substr($digits, 5, 3).'/'.substr($digits, 8, 4).'-'.substr($digits, 12, 2)
            : '***.'.substr($digits, 3, 3).'.'.substr($digits, 6, 3).'-**';
    }
}
