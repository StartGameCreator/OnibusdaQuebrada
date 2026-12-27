import {
  Activity, AudioLines, BadgePercent, Beer, BellRing, Bike, Building, Building2, Bus, BusFront, CalendarClock, Camera, CarFront,
  CarTaxiFront, ChartColumn, ChartNoAxesCombined, ClipboardList, Clock, Cog, Container, CreditCard, Database, Disc3,
  FileText, FileUp, FolderUp, Gavel, Globe, GraduationCap, Hammer, Headphones, HeartPulse, History, IdCard, Image,
  ImageOff, KeyRound, Landmark, LayoutDashboard, LayoutTemplate, LifeBuoy, Lightbulb, ListChecks, ListMusic,
  ListOrdered, Lock, MapPin, MapPinned, Megaphone, MessageCircle, MessageSquare, MessagesSquare, Mic, Music,
  Newspaper, PartyPopper, Podcast, Radar, Radio, Receipt, Repeat2, Route, Rss, Scale, Scissors, ScrollText, Server,
  Settings, ShieldAlert, ShoppingBag, Star, Store, Tags, TriangleAlert, Trophy, Truck, Tv, Users, Video, Volume2, Wrench, type LucideIcon, Upload } from 'lucide-react'
import { ECOSYSTEM } from '@/ecosystem'

/**
 * Mapa único do painel de controle (ADR-091): todos os setores, telas e abas do ecossistema.
 * O menu lateral, a página inicial do painel e a busca saem daqui. Tela nova em /admin entra aqui
 * (tests/adminCatalog.test.ts falha se faltar). `roles` repete a regra do controller e só decide o que
 * aparece: quem autoriza é sempre o servidor. O superadministrador vê tudo.
 */
export interface Tab { aba: string; label: string; icon: LucideIcon; words?: string; roles?: string[] }
export interface Screen { to: string; label: string; icon: LucideIcon; roles?: string[]; words?: string; tabs?: Tab[] }
export interface Sector { key: string; group: string; label: string; short: string; icon: LucideIcon; site?: string; screens: Screen[] }

const FLEET = ['regional_admin', 'transport_company', 'fleet_manager', 'inspector']
const MANAGERS = ['regional_admin', 'transport_company', 'fleet_manager']
const REGIONAL = ['regional_admin']
const MARKET = ['moderator', 'commercial_manager']
const MONEY = ['commercial_manager']
const RADIO = ['radio_admin']
const NEWS = ['news_editor', 'news_reporter']
const WOOD = ['woodwork_admin']
const MECANICO = ['mechanic_admin']
const DELIVERY = ['delivery_admin']
const DELIVERY_ADS = ['delivery_admin', 'commercial_manager']
const DELIVERY_MOD = ['delivery_admin', 'moderator']
const TV = ['tv_editor', 'tv_contributor']
const TV_EDIT = ['tv_editor']
const BOTECO = ['boteco_admin']
const BOTECO_CITY = ['boteco_admin', 'boteco_coordinator']
const SUPER: string[] = []

const LOJAS = ECOSYSTEM.lojas.url

export const GROUPS = ['Plataforma', 'Transporte', 'Comunicação e cultura', 'Vendas e anúncios', 'Serviços e cursos'] as const

export const SECTORS: Sector[] = [
  {
    key: 'sistema', group: 'Plataforma', label: 'Sistema e ajustes', short: 'Sistema', icon: Settings, site: 'https://daquebrada.app.br', screens: [
      { to: '/admin/saude', icon: HeartPulse, label: 'Saúde do Sistema', roles: SUPER, words: 'vps servidor erro cpu memória', tabs: [
        { aba: 'Visão geral', icon: Activity, label: 'Visão geral' }, { aba: 'Servidor', icon: Server, label: 'Servidor', words: 'cpu memória disco' }, { aba: 'Containers', icon: Container, label: 'Containers', words: 'docker' },
        { aba: 'Banco de dados', icon: Database, label: 'Banco de dados', words: 'postgresql auditoria' }, { aba: 'Logs', icon: ScrollText, label: 'Logs', words: 'erros laravel' }, { aba: 'Fila', icon: ListOrdered, label: 'Fila', words: 'horizon jobs falhas' }, { aba: 'Eventos', icon: History, label: 'Eventos do sistema' },
      ] },
      { to: '/admin/logo', icon: Image, label: 'Logo do site', roles: SUPER, words: 'marca imagem' },
      { to: '/admin/apresentacao', icon: Video, label: 'Vídeos da apresentação', roles: SUPER, words: 'youtube conheça site central página ecossistema depoimentos' },
      { to: '/admin/google', icon: KeyRound, label: 'Chaves do Google', roles: SUPER, words: 'login mapas maps oauth api' },
      { to: '/admin/moderacao-previa', icon: Gavel, label: 'Ligar e desligar moderação', roles: SUPER, words: 'aprovação análise anúncios liberar carangos gambiras' },
      { to: '/admin/marketing', icon: ChartNoAxesCombined, label: 'Integrações de marketing', roles: SUPER, words: 'pixel analytics meta facebook tiktok tags ads', tabs: [{ aba: 'sites', icon: Globe, label: 'Sites e verificação', words: 'search console bing' }] },
    ],
  },
  {
    key: 'atendimento', group: 'Plataforma', label: 'Atendimento e rede', short: 'Atendimento', icon: MessagesSquare, screens: [
      { to: '/atendimento', icon: MessageCircle, label: 'Atendimento WhatsApp', roles: SUPER, words: 'crm robô conversas funil vendas negócios tarefas clientes contatos atendentes' },
      { to: '/admin/messenger', icon: ShieldAlert, label: 'Messenger: denúncias', roles: ['moderator'], words: 'moderação chat banir' },
      { to: '/admin/rede', icon: MessagesSquare, label: 'Rede de profissionais do transporte', roles: ['moderator', 'regional_admin', 'transport_company', 'fleet_manager', 'inspector'], words: 'conversas motoristas cobradores' },
      { to: '/admin/moderacao', icon: Gavel, label: 'Moderação da rede', roles: ['moderator', 'regional_admin', 'inspector'], words: 'denúncias mensagens' },
    ],
  },
  {
    key: 'onibus', group: 'Transporte', label: 'Ônibus', short: 'Ônibus', icon: BusFront, site: ECOSYSTEM.onibus.url, screens: [
      { to: '/admin/painel', icon: LayoutDashboard, label: 'Indicadores do Ônibus', roles: ['regional_admin', 'commercial_manager', 'woodwork_admin'], words: 'dashboard números usuários' },
      { to: '/admin/operacao', icon: Radar, label: 'Central de operação', roles: FLEET, words: 'tempo real', tabs: [
        { aba: 'frota', icon: MapPinned, label: 'Frota e mapa' }, { aba: 'mensagens', icon: MessageSquare, label: 'Mensagens aos motoristas' }, { aba: 'avisos', icon: BellRing, label: 'Avisos automáticos', words: 'alertas' },
        { aba: 'terminais', icon: Bus, label: 'Rodoviárias' }, { aba: 'tempos', icon: Clock, label: 'Tempo de percurso' }, { aba: 'ocorrencias', icon: TriangleAlert, label: 'Ocorrências da empresa' },
      ] },
      { to: '/admin/empresas', icon: Building2, label: 'Empresas e vínculos', roles: MANAGERS, words: 'aprovar motorista cobrador convite' },
      { to: '/admin/veiculos', icon: BusFront, label: 'Veículos', roles: FLEET, words: 'rastreadores placa prefixo gps' },
      { to: '/admin/linhas', icon: Route, label: 'Linhas', roles: REGIONAL, words: 'itinerário tarifa validar' },
      { to: '/admin/pontos', icon: MapPin, label: 'Terminais e pontos', roles: REGIONAL, words: 'paradas rodoviária', tabs: [
        { aba: 'terminais', icon: Building, label: 'Terminais e rodoviárias' }, { aba: 'pontos', icon: MapPin, label: 'Pontos de ônibus' }, { aba: 'sequencia', icon: ListOrdered, label: 'Sequência de paradas' },
      ] },
      { to: '/admin/horarios', icon: CalendarClock, label: 'Horários e feriados', roles: REGIONAL, words: 'grade calendário' },
      { to: '/admin/importacoes', icon: FileUp, label: 'Importar GTFS', roles: REGIONAL, words: 'dados oficiais semob arquivo' },
      { to: '/admin/ocorrencias', icon: TriangleAlert, label: 'Ocorrências na via', roles: ['regional_admin', 'inspector', 'moderator'], words: 'acidente trânsito relatos' },
    ],
  },
  {
    key: 'motorista', group: 'Transporte', label: 'Motorista', short: 'Motorista', icon: CarTaxiFront, site: ECOSYSTEM.motorista.url, screens: [
      { to: '/admin/motorista', icon: CarTaxiFront, label: 'Corridas e motoristas', roles: ['moderator', 'regional_admin', 'commercial_manager'], words: 'cnh documentos aprovar mototáxi entregas fretes', tabs: [
        { aba: 'fila', icon: IdCard, label: 'Motoristas e documentos', roles: ['moderator', 'regional_admin'] }, { aba: 'radar', icon: Radar, label: 'Radar ao vivo', roles: ['moderator', 'regional_admin'] },
        { aba: 'corridas', icon: Route, label: 'Corridas', roles: ['moderator', 'regional_admin'] }, { aba: 'promocoes', icon: BadgePercent, label: 'Promoções com lojistas' },
      ] },
    ],
  },
  {
    key: 'radio', group: 'Comunicação e cultura', label: 'Rádio', short: 'Rádio', icon: Radio, site: ECOSYSTEM.radio.url, screens: [
      { to: '/admin/radio', icon: Radio, label: 'Rádio web e programação', roles: RADIO, words: 'streaming grade cidades estações vídeo locutor' },
      { to: '/admin/radio/motor', icon: AudioLines, label: 'AzuraCast e salas', roles: RADIO, words: 'motor servidor', tabs: [
        { aba: 'motor', icon: HeartPulse, label: 'AzuraCast e saúde' }, { aba: 'playlists', icon: ListMusic, label: 'Playlists e agenda' }, { aba: 'locutores', icon: Mic, label: 'Locutores ao vivo', words: 'dj senha' }, { aba: 'musicas', icon: Music, label: 'Músicas', words: 'enviar arquivos biblioteca' },
        { aba: 'fila', icon: ListOrdered, label: 'Fila de músicas' }, { aba: 'saidas', icon: Volume2, label: 'Saídas de áudio', words: 'mount hls relay' }, { aba: 'salas', icon: MessagesSquare, label: 'Salas de bate-papo', words: 'chat' },
      ] },
      { to: '/admin/radio/servicos', icon: ClipboardList, label: 'Relatórios e serviços', roles: RADIO, tabs: [
        { aba: 'ouvintes', icon: Headphones, label: 'Ouvintes agora' }, { aba: 'historico', icon: History, label: 'Músicas que tocaram' }, { aba: 'pedidos', icon: Music, label: 'Pedidos de música' }, { aba: 'gravacoes', icon: Disc3, label: 'Gravações' },
        { aba: 'webhooks', icon: BellRing, label: 'Avisos automáticos (webhooks)' }, { aba: 'podcasts', icon: Podcast, label: 'Podcasts' }, { aba: 'sftp', icon: FolderUp, label: 'Acesso SFTP' }, { aba: 'logs', icon: ScrollText, label: 'Logs da rádio' },
      ] },
      { to: '/admin/radio/audiencia', icon: Headphones, label: 'Audiência', roles: ['radio_admin', 'commercial_manager'], words: 'ouvintes gráfico' },
      { to: `${ECOSYSTEM.radio.url}/moderacao`, icon: ShieldAlert, label: 'Moderação do bate-papo', roles: ['moderator', 'radio_admin'], words: 'chat denúncias salas' },
    ],
  },
  {
    key: 'tv', group: 'Comunicação e cultura', label: 'TV da Quebrada', short: 'TV', icon: Tv, site: ECOSYSTEM.tv.url, screens: [
      { to: '/admin/tv', icon: Tv, label: 'TV da Quebrada', roles: [...TV, 'moderator'], words: 'televisão programas vídeos', tabs: [
        { aba: 'resumo', icon: ChartColumn, label: 'Resumo da TV' }, { aba: 'programas', icon: Video, label: 'Programas e episódios', roles: TV, words: 'vídeo youtube série publicar aprovar agendar destaque direitos' },
        { aba: 'envios', icon: Upload, label: 'Vídeos enviados da TV', roles: TV, words: 'arquivo mp4 upload bunny apagar espaço' },
        { aba: 'grade', icon: CalendarClock, label: 'Programação da TV', roles: TV_EDIT, words: 'grade horários' }, { aba: 'transmissoes', icon: Radio, label: 'Transmissões ao vivo', roles: SUPER, words: 'live hls youtube sinal' },
        { aba: 'canais', icon: Tags, label: 'Canais e categorias da TV', roles: SUPER, words: 'menu noticiários cultura lazer turismo gastronomia moda' }, { aba: 'banners', icon: Image, label: 'Banners da TV', roles: SUPER, words: 'destaque topo' },
        { aba: 'inicio', icon: LayoutTemplate, label: 'Página inicial da TV', roles: SUPER, words: 'fileiras blocos' }, { aba: 'pessoas', icon: Mic, label: 'Apresentadores e participantes', roles: TV },
        { aba: 'audiencia', icon: ChartNoAxesCombined, label: 'Audiência da TV', roles: TV_EDIT, words: 'estatísticas visualizações mais assistidos relatório' }, { aba: 'denuncias', icon: ShieldAlert, label: 'Denúncias e remoções da TV', roles: ['moderator'], words: 'direito autoral moderação' },
        { aba: 'equipe', icon: Users, label: 'Equipe da TV', roles: SUPER, words: 'editor colaborador' }, { aba: 'configuracoes', icon: Settings, label: 'Configurações da TV', roles: SUPER, words: 'aprovação fuso domínios mp4 bunny chave serviço vídeo' }, { aba: 'auditoria', icon: ScrollText, label: 'Auditoria da TV', roles: SUPER, words: 'registro ações' },
      ] },
    ],
  },
  {
    key: 'noticias', group: 'Comunicação e cultura', label: 'Notícias e Política', short: 'Notícias', icon: Newspaper, site: ECOSYSTEM.noticias.url, screens: [
      { to: '/admin/noticias', icon: Newspaper, label: 'Redação', roles: [...NEWS, 'boteco_coordinator'], words: 'política jornal gemini publicar', tabs: [{ aba: 'materias', icon: Newspaper, label: 'Matérias' }, { aba: 'editorias', icon: Tags, label: 'Editorias', roles: NEWS }, { aba: 'pautas', icon: Lightbulb, label: 'Pautas dos leitores', roles: NEWS }] },
      { to: '/admin/reunioes', icon: Video, label: 'Reuniões (Google Meet)', roles: NEWS, words: 'ata pauta tarefas' },
      { to: ECOSYSTEM.politica.url, icon: Landmark, label: 'Abrir o portal de Política', roles: NEWS },
    ],
  },
  {
    key: 'eventos', group: 'Comunicação e cultura', label: 'Eventos', short: 'Eventos', icon: PartyPopper, site: ECOSYSTEM.eventos.url, screens: [
      { to: '/admin/eventos', icon: ImageOff, label: 'Revisão e remoção de fotos', roles: ['news_editor', 'moderator'], words: 'coberturas agenda parceiros fotógrafos comentários lgpd' },
      { to: `${ECOSYSTEM.eventos.url}/painel`, icon: Camera, label: 'Publicar coberturas e eventos', roles: [...NEWS, 'boteco_coordinator'], words: 'fotos galeria flyer' },
    ],
  },
  {
    key: 'cultura', group: 'Comunicação e cultura', label: 'Cultura', short: 'Cultura', icon: Music, site: ECOSYSTEM.cultura.url, screens: [
      { to: '/admin/cultura', icon: ShieldAlert, label: 'Denúncias e perfis', roles: ['moderator'], words: 'moderação artistas verificar currículo selo' },
      { to: '/admin/cultura/assessoria', icon: FileText, label: 'Assessoria de projetos', roles: ['culture_advisor'], words: 'edital incentivo planos preços' },
      { to: '/admin/cultura/mapa', icon: MapPinned, label: 'Mapa dos agentes culturais', roles: ['moderator', 'culture_advisor', 'regional_admin'], words: 'planilha csv' },
      { to: '/admin/cultura/noticias', icon: Rss, label: 'Notícias da cultura (RSS)', roles: ['moderator', 'culture_advisor', 'news_editor'], words: 'fontes feed' },
    ],
  },
  {
    key: 'botecos', group: 'Comunicação e cultura', label: 'Botecos', short: 'Botecos', icon: Beer, site: ECOSYSTEM.botecos.url, screens: [
      { to: '/admin/botecos', icon: Beer, label: 'Guia de bares e restaurantes', roles: ['boteco_admin', 'boteco_coordinator', 'moderator', 'commercial_manager'], words: 'gastronomia comida lanchonete município', tabs: [
        { aba: 'resumo', icon: ChartColumn, label: 'Indicadores do Botecos' }, { aba: 'estabelecimentos', icon: Store, label: 'Estabelecimentos', words: 'aprovar cadastro fotos suspender' },
        { aba: 'regiao', icon: MapPinned, label: 'Cidades e coordenadores', roles: BOTECO, words: 'municípios luziânia valparaíso ocidental novo gama região' },
        { aba: 'categorias', icon: Tags, label: 'Categorias e bairros', roles: BOTECO, words: 'regiões' }, { aba: 'patrocinadores', icon: BadgePercent, label: 'Patrocinadores e planos', roles: ['boteco_admin', 'commercial_manager'], words: 'destaque preço cotas' },
        { aba: 'relatorios', icon: FileText, label: 'Relatórios do Botecos', roles: ['boteco_admin', 'commercial_manager'], words: 'planilha csv' },
      ] },
      { to: '/admin/botecos/concurso', icon: Trophy, label: 'Concurso Comida de Boteco', roles: BOTECO_CITY, tabs: [
        { aba: 'edicao', icon: Settings, label: 'Edição e regulamento', roles: BOTECO }, { aba: 'inscricoes', icon: ClipboardList, label: 'Inscrições do concurso', words: 'participantes aprovar' }, { aba: 'visitas', icon: Users, label: 'Jurados e visitas', words: 'convidar distribuir' },
        { aba: 'notas', icon: Star, label: 'Notas e classificação', roles: BOTECO, words: 'fichas ranking resultado vencedores' }, { aba: 'premios', icon: Trophy, label: 'Prêmios e vencedores', roles: BOTECO, words: 'entrega certificado' },
      ] },
    ],
  },
  {
    key: 'lojas', group: 'Vendas e anúncios', label: 'Lojas da Quebrada', short: 'Lojas', icon: ShoppingBag, site: LOJAS, screens: [
      { to: '/admin/marketplace', icon: Star, label: 'Destaques e integração', roles: ['commercial_manager', 'regional_admin'], words: 'marketplace cupom oferta' },
      { to: `${LOJAS}/admin`, icon: LayoutDashboard, label: 'Painel da Lojas', roles: SUPER, words: 'administração marketplace' },
      { to: `${LOJAS}/admin/stores`, icon: Store, label: 'Lojas cadastradas', roles: SUPER, words: 'lojistas' },
      { to: `${LOJAS}/admin/users`, icon: Users, label: 'Usuários da Lojas', roles: SUPER },
      { to: `${LOJAS}/admin/analytics`, icon: ChartColumn, label: 'Análises da Lojas', roles: SUPER, words: 'relatórios vendas' },
    ],
  },
  {
    key: 'delivery', group: 'Vendas e anúncios', label: 'Delivery Food', short: 'Delivery', icon: Bike, site: ECOSYSTEM.delivery.url, screens: [
      { to: '/admin/delivery', icon: Bike, label: 'Lojas, pedidos e entregas', roles: ['delivery_admin', 'moderator', 'commercial_manager'], words: 'ifood comida restaurante farmácia mercado motoboy', tabs: [
        { aba: 'resumo', icon: ChartColumn, label: 'Indicadores do Delivery' }, { aba: 'lojas', icon: Store, label: 'Lojas do Delivery', words: 'aprovar suspender licença destaque restaurante' },
        { aba: 'entregadores', icon: IdCard, label: 'Entregadores e documentos', roles: DELIVERY_MOD, words: 'motoboy cnh aprovar bloquear' }, { aba: 'pedidos', icon: ClipboardList, label: 'Pedidos do Delivery', roles: DELIVERY, words: 'cancelar histórico' },
        { aba: 'atendimento', icon: MessageCircle, label: 'Atendimento de pedidos', roles: DELIVERY_MOD, words: 'ajuda reclamação' }, { aba: 'avaliacoes', icon: Star, label: 'Avaliações de lojas', roles: DELIVERY_MOD, words: 'nota comentário ocultar' }, { aba: 'denuncias', icon: ShieldAlert, label: 'Denúncias do Delivery', roles: DELIVERY_MOD, words: 'moderação' },
        { aba: 'categorias', icon: Tags, label: 'Categorias e cidades do Delivery', roles: DELIVERY, words: 'municípios luziânia ocidental valparaíso novo gama rede entregadores taxa' }, { aba: 'pagamentos', icon: CreditCard, label: 'Pagamentos do Delivery', roles: DELIVERY, words: 'mercado pago reembolso contestação conciliação' },
        { aba: 'comercial', icon: Scale, label: 'Comissão, planos e acerto', roles: DELIVERY, words: 'mensalidade porcentagem taxa' }, { aba: 'divulgacao', icon: BadgePercent, label: 'Cupons e banners do Delivery', roles: DELIVERY_ADS, words: 'promoção desconto' }, { aba: 'relatorios', icon: FileText, label: 'Relatórios do Delivery', roles: DELIVERY_ADS, words: 'planilha csv vendas' },
        { aba: 'usuarios', icon: Users, label: 'Lojistas, clientes e administradores', roles: DELIVERY }, { aba: 'integracoes', icon: KeyRound, label: 'Integrações do Delivery', roles: DELIVERY, words: 'mercado pago whatsapp uber push e-mail' }, { aba: 'configuracoes', icon: Settings, label: 'Configurações do Delivery', roles: SUPER, words: 'prazos split' }, { aba: 'auditoria', icon: ScrollText, label: 'Auditoria do Delivery', roles: SUPER, words: 'registro ações' },
      ] },
    ],
  },
  {
    key: 'comercial', group: 'Vendas e anúncios', label: 'Comercial e publicidade', short: 'Comercial', icon: Megaphone, site: ECOSYSTEM.anuncie.url, screens: [
      { to: '/admin/comercial', icon: Megaphone, label: 'Anúncios e faturamento', roles: MONEY, words: 'publicidade patrocinado receita', tabs: [
        { aba: 'resumo', icon: ChartColumn, label: 'Resumo comercial' }, { aba: 'planos', icon: CreditCard, label: 'Planos e preços de anúncio' }, { aba: 'espacos', icon: LayoutTemplate, label: 'Espaços e AdSense', words: 'banner' },
        { aba: 'anunciantes', icon: Users, label: 'Anunciantes' }, { aba: 'campanhas', icon: Megaphone, label: 'Campanhas', words: 'aprovar' }, { aba: 'faturas', icon: Receipt, label: 'Faturas', words: 'pagamento cobrança' },
      ] },
    ],
  },
  { key: 'imoveis', group: 'Vendas e anúncios', label: 'Imóveis', short: 'Imóveis', icon: Building2, site: ECOSYSTEM.imoveis.url, screens: [{ to: '/admin/imoveis', icon: Building2, label: 'Anúncios e denúncias de imóveis', roles: MARKET, words: 'moderação creci casa aluguel destaque' }] },
  { key: 'gambiras', group: 'Vendas e anúncios', label: 'Gambiras', short: 'Gambiras', icon: Repeat2, site: ECOSYSTEM.gambiras.url, screens: [{ to: '/admin/gambiras', icon: Repeat2, label: 'Classificados e denúncias', roles: MARKET, words: 'moderação troca desapego banir' }] },
  { key: 'carangos', group: 'Vendas e anúncios', label: 'Carangos', short: 'Carangos', icon: CarFront, site: ECOSYSTEM.carangos.url, screens: [{ to: '/admin/carangos', icon: CarFront, label: 'Veículos, revendas e agenda', roles: MARKET, words: 'moderação carro moto cnpj denúncias antigos' }] },
  {
    key: 'mecanicos', group: 'Serviços e cursos', label: 'Mecânicos', short: 'Mecânicos', icon: Cog, site: ECOSYSTEM.mecanicos.url, screens: [
      { to: '/admin/mecanicos', icon: Cog, label: 'Oficinas mecânicas', roles: ['mechanic_admin', 'moderator', 'commercial_manager'], words: 'carro moto conserto revisão borracharia', tabs: [
        { aba: 'resumo', icon: ChartColumn, label: 'Indicadores do Mecânicos' }, { aba: 'oficinas', icon: Store, label: 'Oficinas', words: 'aprovar suspender rejeitar cadastro destaque verificada' },
        { aba: 'conteudo', icon: Image, label: 'Fotos, vídeos, serviços e avaliações', roles: ['mechanic_admin', 'moderator'], words: 'moderar ocultar youtube nota comentário' },
        { aba: 'denuncias', icon: ShieldAlert, label: 'Denúncias de oficinas', roles: ['mechanic_admin', 'moderator'], words: 'moderação' },
        { aba: 'agendamentos', icon: CalendarClock, label: 'Agendamentos das oficinas', roles: MECANICO, words: 'agenda horários' },
        { aba: 'categorias', icon: Tags, label: 'Especialidades e cidades', roles: MECANICO, words: 'categorias municípios luziânia ocidental valparaíso novo gama' },
        { aba: 'usuarios', icon: Users, label: 'Mecânicos, clientes e administradores', roles: MECANICO, words: 'usuários pessoas' },
        { aba: 'publicidade', icon: BadgePercent, label: 'Publicidade do Mecânicos', roles: ['mechanic_admin', 'commercial_manager'], words: 'destaque patrocinado banner' },
        { aba: 'integracoes', icon: KeyRound, label: 'Integrações do Mecânicos', roles: MECANICO, words: 'google agenda calendar places perfil da empresa' },
        { aba: 'auditoria', icon: ScrollText, label: 'Auditoria do Mecânicos', roles: SUPER, words: 'registro ações' },
      ] },
    ],
  },
  {
    key: 'profissionais', group: 'Serviços e cursos', label: 'Profissionais', short: 'Profissionais', icon: Wrench, site: ECOSYSTEM.profissionais.url, screens: [
      { to: '/admin/profissionais', icon: ShieldAlert, label: 'Documentos e denúncias', roles: MARKET, words: 'moderação verificar conselho certificados avaliações' },
      { to: '/admin/profissionais/online', icon: MapPinned, label: 'Online agora (mapa)', roles: ['moderator', 'regional_admin', 'commercial_manager'] },
      { to: '/admin/profissionais/cobranca', icon: CreditCard, label: 'Planos, créditos e cobrança', roles: MONEY, words: 'preço patrocinado destaque' },
      { to: '/admin/profissionais/areas', icon: Wrench, label: 'Áreas e serviços', roles: MARKET, words: 'categorias' },
    ],
  },
  {
    key: 'marceneiros', group: 'Serviços e cursos', label: 'Marceneiros', short: 'Marceneiros', icon: Hammer, site: ECOSYSTEM.marceneiro.url, screens: [
      { to: '/admin/marcenaria', icon: Hammer, label: 'Marcenarias e regras', roles: WOOD, words: 'erp móveis', tabs: [
        { aba: 'kpi', icon: ChartColumn, label: 'Indicadores das marcenarias' }, { aba: 'prontidao', icon: ListChecks, label: 'Prontidão das integrações' }, { aba: 'vitrines', icon: Store, label: 'Vitrines', words: 'aprovar marcenaria' }, { aba: 'cobrancas', icon: CreditCard, label: 'Cobranças' },
        { aba: 'assinaturas', icon: CalendarClock, label: 'Assinaturas' }, { aba: 'fornecedores', icon: Truck, label: 'Fornecedores' }, { aba: 'digitais', icon: FileText, label: 'Projetos digitais' }, { aba: 'regras', icon: Scale, label: 'Regras comerciais', words: 'comissão' },
        { aba: 'planos', icon: Tags, label: 'Planos do ERP', words: 'preço' }, { aba: 'especialidades', icon: Wrench, label: 'Especialidades' }, { aba: 'uso', icon: Building2, label: 'Uso por empresa' }, { aba: 'seguranca', icon: Lock, label: 'Segurança', words: 'auditoria' }, { aba: 'suporte', icon: LifeBuoy, label: 'Suporte às marcenarias', words: 'chamados' },
      ] },
      { to: `${ECOSYSTEM.marceneiro.url}/painel`, icon: Hammer, label: 'Painel da marcenaria (ERP)', roles: WOOD, words: 'pdv estoque financeiro' },
    ],
  },
  {
    key: 'barbeiros', group: 'Serviços e cursos', label: 'Barbeiros', short: 'Barbeiros', icon: Scissors, site: ECOSYSTEM.barbeiros.url, screens: [
      { to: '/admin/barbeiros', icon: Scissors, label: 'Barbearias, feed e loja', roles: ['moderator'], tabs: [
        { aba: 'kpi', icon: ChartColumn, label: 'Indicadores das barbearias', roles: SUPER }, { aba: 'barbearias', icon: Store, label: 'Barbearias cadastradas', roles: SUPER, words: 'suspender' },
        { aba: 'moderacao', icon: ShieldAlert, label: 'Moderação do feed', words: 'denúncias' }, { aba: 'loja', icon: ShoppingBag, label: 'Loja (Nuvemshop)', roles: SUPER, words: 'produtos' },
      ] },
      { to: `${ECOSYSTEM.barbeiros.url}/painel`, icon: Scissors, label: 'Painel da barbearia', roles: SUPER, words: 'agenda fila caixa vitrine dados' },
    ],
  },
  { key: 'cursos', group: 'Serviços e cursos', label: 'Cursos', short: 'Cursos', icon: GraduationCap, site: ECOSYSTEM.cursos.url, screens: [{ to: '/admin/cursos', icon: GraduationCap, label: 'Cursos, vídeos e aulas', roles: ['news_editor'], words: 'youtube conteúdo' }] },
]

/** Filas de trabalho. As chaves são as de App\Domains\Administration\Services\PendingWork. */
export const PENDING: Record<string, { sector: string; label: string; to: string }> = {
  members: { sector: 'onibus', label: 'Vínculos aguardando aprovação', to: '/admin/empresas' },
  vehicles: { sector: 'onibus', label: 'Ônibus aguardando aprovação', to: '/admin/veiculos' },
  lines: { sector: 'onibus', label: 'Linhas aguardando validação', to: '/admin/linhas' },
  occurrences: { sector: 'onibus', label: 'Ocorrências para conferir', to: '/admin/ocorrencias' },
  network_reports: { sector: 'atendimento', label: 'Denúncias na rede do transporte', to: '/admin/moderacao' },
  messenger_reports: { sector: 'atendimento', label: 'Denúncias no Messenger', to: '/admin/messenger' },
  ride_drivers: { sector: 'motorista', label: 'Cadastros de motoristas', to: '/admin/motorista?aba=fila' },
  ride_docs: { sector: 'motorista', label: 'Documentos e veículos de motoristas', to: '/admin/motorista?aba=fila' },
  news_review: { sector: 'noticias', label: 'Matérias para revisar', to: '/admin/noticias?aba=materias' },
  news_tips: { sector: 'noticias', label: 'Pautas novas dos leitores', to: '/admin/noticias?aba=pautas' },
  event_removals: { sector: 'eventos', label: 'Pedidos de remoção de foto', to: '/admin/eventos' },
  event_reviews: { sector: 'eventos', label: 'Coberturas, eventos e parceiros para revisar', to: '/admin/eventos' },
  culture_reports: { sector: 'cultura', label: 'Denúncias na Cultura', to: '/admin/cultura' },
  culture_advisories: { sector: 'cultura', label: 'Pedidos de assessoria', to: '/admin/cultura/assessoria' },
  advertisers: { sector: 'comercial', label: 'Anunciantes para aprovar', to: '/admin/comercial?aba=anunciantes' },
  campaigns: { sector: 'comercial', label: 'Campanhas para analisar', to: '/admin/comercial?aba=campanhas' },
  property_listings: { sector: 'imoveis', label: 'Imóveis em análise', to: '/admin/imoveis' },
  property_reports: { sector: 'imoveis', label: 'Denúncias de imóveis', to: '/admin/imoveis' },
  gambira_listings: { sector: 'gambiras', label: 'Classificados em análise', to: '/admin/gambiras' },
  gambira_reports: { sector: 'gambiras', label: 'Denúncias no Gambiras', to: '/admin/gambiras' },
  car_listings: { sector: 'carangos', label: 'Veículos à venda em análise', to: '/admin/carangos' },
  car_dealers: { sector: 'carangos', label: 'Revendas aguardando CNPJ', to: '/admin/carangos' },
  car_events: { sector: 'carangos', label: 'Encontros de antigos em análise', to: '/admin/carangos' },
  car_reports: { sector: 'carangos', label: 'Denúncias no Carangos', to: '/admin/carangos' },
  pros_verifications: { sector: 'profissionais', label: 'Documentos de profissionais', to: '/admin/profissionais' },
  pros_reports: { sector: 'profissionais', label: 'Denúncias de profissionais', to: '/admin/profissionais' },
  workshops: { sector: 'marceneiros', label: 'Marcenarias aguardando análise', to: '/admin/marcenaria?aba=vitrines' },
  wood_suppliers: { sector: 'marceneiros', label: 'Fornecedores aguardando análise', to: '/admin/marcenaria?aba=fornecedores' },
  wood_support: { sector: 'marceneiros', label: 'Chamados de suporte abertos', to: '/admin/marcenaria?aba=suporte' },
  delivery_stores: { sector: 'delivery', label: 'Lojas do Delivery para aprovar', to: '/admin/delivery?aba=lojas' },
  delivery_couriers: { sector: 'delivery', label: 'Entregadores para aprovar', to: '/admin/delivery?aba=entregadores' },
  delivery_reports: { sector: 'delivery', label: 'Denúncias no Delivery', to: '/admin/delivery?aba=denuncias' },
  delivery_payments: { sector: 'delivery', label: 'Pagamentos do Delivery com problema', to: '/admin/delivery?aba=pagamentos' },
  mechanic_workshops: { sector: 'mecanicos', label: 'Oficinas mecânicas para aprovar', to: '/admin/mecanicos?aba=oficinas' },
  mechanic_reports: { sector: 'mecanicos', label: 'Denúncias no Mecânicos', to: '/admin/mecanicos?aba=denuncias' },
  tv_review: { sector: 'tv', label: 'Programas da TV para aprovar', to: '/admin/tv?aba=programas' },
  tv_reports: { sector: 'tv', label: 'Denúncias e remoções na TV', to: '/admin/tv?aba=denuncias' },
  boteco_places: { sector: 'botecos', label: 'Estabelecimentos para aprovar', to: '/admin/botecos?aba=estabelecimentos' },
  boteco_entries: { sector: 'botecos', label: 'Inscrições no concurso', to: '/admin/botecos/concurso?aba=inscricoes' },
  barber_reports: { sector: 'barbeiros', label: 'Denúncias no feed das barbearias', to: '/admin/barbeiros?aba=moderacao' },
}

/** Setor de uma tela só, sem abas: o mosaico abre direto nela. */
export const directScreen = (s: Sector) => (s.screens.length === 1 && !s.screens[0]!.tabs?.length ? s.screens[0]! : null)

export const isExternal = (to: string) => to.startsWith('http')
export const tabUrl = (s: Screen, t: Tab) => `${s.to}?aba=${encodeURIComponent(t.aba)}`

const can = (roles: string[], need?: string[]) => !need || roles.includes('super_admin') || need.some((r) => roles.includes(r))

/** Setores, telas e abas que os papéis da pessoa alcançam. */
export function sectorsFor(roles: string[]): Sector[] {
  return SECTORS.map((sec) => ({
    ...sec,
    screens: sec.screens.filter((s) => can(roles, s.roles)).map((s) => ({ ...s, tabs: s.tabs?.filter((t) => can(roles, t.roles)) })),
  })).filter((sec) => sec.screens.length > 0)
}

export interface Hit { to: string; label: string; where: string }

const plain = (v: string) => v.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()

/** Busca por função em todos os setores: ignora acento e maiúscula, e todas as palavras precisam aparecer. */
export function searchCatalog(sectors: Sector[], query: string): Hit[] {
  const terms = plain(query).split(/\s+/).filter(Boolean)
  if (!terms.length) return []
  const hits: Array<Hit & { score: number }> = []
  const add = (to: string, label: string, where: string, extra: string) => {
    const name = plain(label)
    const all = plain(`${label} ${where} ${extra}`)
    if (terms.every((t) => all.includes(t))) hits.push({ to, label, where, score: terms.filter((t) => name.includes(t)).length })
  }
  for (const sec of sectors) {
    for (const s of sec.screens) {
      add(s.to, s.label, sec.label, s.words ?? '')
      for (const t of s.tabs ?? []) add(tabUrl(s, t), t.label, `${sec.label} › ${s.label}`, t.words ?? '')
    }
  }
  return hits.sort((a, b) => b.score - a.score).map(({ to, label, where }) => ({ to, label, where }))
}
