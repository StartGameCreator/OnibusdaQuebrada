import {
  Briefcase, Building2, BusFront, Car, CarTaxiFront, Drama, GraduationCap, Hammer, Megaphone, MessagesSquare,
  Newspaper, PartyPopper, Radio, Recycle, Scissors, Settings, ShoppingBag, type LucideIcon,
} from 'lucide-react'
import { ECOSYSTEM } from '@/ecosystem'

/**
 * Mapa único do painel de controle (ADR-091): todos os setores, telas e abas do ecossistema.
 * O menu lateral, a página inicial do painel e a busca saem daqui. Tela nova em /admin entra aqui
 * (tests/adminCatalog.test.ts falha se faltar). `roles` repete a regra do controller e só decide o que
 * aparece: quem autoriza é sempre o servidor. O superadministrador vê tudo.
 */
export interface Tab { aba: string; label: string; words?: string; roles?: string[] }
export interface Screen { to: string; label: string; roles?: string[]; words?: string; tabs?: Tab[] }
export interface Sector { key: string; group: string; label: string; icon: LucideIcon; site?: string; screens: Screen[] }

const FLEET = ['regional_admin', 'transport_company', 'fleet_manager', 'inspector']
const MANAGERS = ['regional_admin', 'transport_company', 'fleet_manager']
const REGIONAL = ['regional_admin']
const MARKET = ['moderator', 'commercial_manager']
const MONEY = ['commercial_manager']
const RADIO = ['radio_admin']
const NEWS = ['news_editor', 'news_reporter']
const WOOD = ['woodwork_admin']
const SUPER: string[] = []

const LOJAS = ECOSYSTEM.lojas.url

export const GROUPS = ['Plataforma', 'Transporte', 'Comunicação e cultura', 'Vendas e anúncios', 'Serviços e cursos'] as const

export const SECTORS: Sector[] = [
  {
    key: 'sistema', group: 'Plataforma', label: 'Sistema e ajustes', icon: Settings, site: 'https://daquebrada.app.br', screens: [
      { to: '/admin/saude', label: 'Saúde do Sistema', roles: SUPER, words: 'vps servidor erro cpu memória', tabs: [
        { aba: 'Visão geral', label: 'Visão geral' }, { aba: 'Servidor', label: 'Servidor', words: 'cpu memória disco' }, { aba: 'Containers', label: 'Containers', words: 'docker' },
        { aba: 'Banco de dados', label: 'Banco de dados', words: 'postgresql auditoria' }, { aba: 'Logs', label: 'Logs', words: 'erros laravel' }, { aba: 'Fila', label: 'Fila', words: 'horizon jobs falhas' }, { aba: 'Eventos', label: 'Eventos do sistema' },
      ] },
      { to: '/admin/logo', label: 'Logo do site', roles: SUPER, words: 'marca imagem' },
      { to: '/admin/google', label: 'Chaves do Google', roles: SUPER, words: 'login mapas maps oauth api' },
      { to: '/admin/marketing', label: 'Integrações de marketing', roles: SUPER, words: 'pixel analytics meta facebook tiktok tags ads', tabs: [{ aba: 'sites', label: 'Sites e verificação', words: 'search console bing' }] },
    ],
  },
  {
    key: 'atendimento', group: 'Plataforma', label: 'Atendimento e rede', icon: MessagesSquare, screens: [
      { to: '/atendimento', label: 'Atendimento WhatsApp', roles: SUPER, words: 'crm robô conversas funil atendentes' },
      { to: '/admin/messenger', label: 'Messenger: denúncias', roles: ['moderator'], words: 'moderação chat banir' },
      { to: '/admin/rede', label: 'Rede de profissionais do transporte', roles: ['moderator', 'regional_admin', 'transport_company', 'fleet_manager', 'inspector'], words: 'conversas motoristas cobradores' },
      { to: '/admin/moderacao', label: 'Moderação da rede', roles: ['moderator', 'regional_admin', 'inspector'], words: 'denúncias mensagens' },
    ],
  },
  {
    key: 'onibus', group: 'Transporte', label: 'Ônibus', icon: BusFront, site: ECOSYSTEM.onibus.url, screens: [
      { to: '/admin/painel', label: 'Indicadores do Ônibus', roles: ['regional_admin', 'commercial_manager', 'woodwork_admin'], words: 'dashboard números usuários' },
      { to: '/admin/operacao', label: 'Central de operação', roles: FLEET, words: 'tempo real', tabs: [
        { aba: 'frota', label: 'Frota e mapa' }, { aba: 'mensagens', label: 'Mensagens aos motoristas' }, { aba: 'avisos', label: 'Avisos automáticos', words: 'alertas' },
        { aba: 'terminais', label: 'Rodoviárias' }, { aba: 'tempos', label: 'Tempo de percurso' }, { aba: 'ocorrencias', label: 'Ocorrências da empresa' },
      ] },
      { to: '/admin/empresas', label: 'Empresas e vínculos', roles: MANAGERS, words: 'aprovar motorista cobrador convite' },
      { to: '/admin/veiculos', label: 'Veículos', roles: FLEET, words: 'rastreadores placa prefixo gps' },
      { to: '/admin/linhas', label: 'Linhas', roles: REGIONAL, words: 'itinerário tarifa validar' },
      { to: '/admin/pontos', label: 'Terminais e pontos', roles: REGIONAL, words: 'paradas rodoviária', tabs: [
        { aba: 'terminais', label: 'Terminais e rodoviárias' }, { aba: 'pontos', label: 'Pontos de ônibus' }, { aba: 'sequencia', label: 'Sequência de paradas' },
      ] },
      { to: '/admin/horarios', label: 'Horários e feriados', roles: REGIONAL, words: 'grade calendário' },
      { to: '/admin/importacoes', label: 'Importar GTFS', roles: REGIONAL, words: 'dados oficiais semob arquivo' },
      { to: '/admin/ocorrencias', label: 'Ocorrências na via', roles: ['regional_admin', 'inspector', 'moderator'], words: 'acidente trânsito relatos' },
    ],
  },
  {
    key: 'motorista', group: 'Transporte', label: 'Motorista', icon: CarTaxiFront, site: ECOSYSTEM.motorista.url, screens: [
      { to: '/admin/motorista', label: 'Corridas e motoristas', roles: ['moderator', 'regional_admin', 'commercial_manager'], words: 'cnh documentos aprovar mototáxi entregas fretes', tabs: [
        { aba: 'fila', label: 'Motoristas e documentos', roles: ['moderator', 'regional_admin'] }, { aba: 'radar', label: 'Radar ao vivo', roles: ['moderator', 'regional_admin'] },
        { aba: 'corridas', label: 'Corridas', roles: ['moderator', 'regional_admin'] }, { aba: 'promocoes', label: 'Promoções com lojistas' },
      ] },
    ],
  },
  {
    key: 'radio', group: 'Comunicação e cultura', label: 'Rádio', icon: Radio, site: ECOSYSTEM.radio.url, screens: [
      { to: '/admin/radio', label: 'Rádio web e programação', roles: RADIO, words: 'streaming grade cidades estações vídeo locutor' },
      { to: '/admin/radio/motor', label: 'AzuraCast e salas', roles: RADIO, words: 'motor servidor', tabs: [
        { aba: 'motor', label: 'AzuraCast e saúde' }, { aba: 'playlists', label: 'Playlists e agenda' }, { aba: 'locutores', label: 'Locutores ao vivo', words: 'dj senha' }, { aba: 'musicas', label: 'Músicas', words: 'enviar arquivos biblioteca' },
        { aba: 'fila', label: 'Fila de músicas' }, { aba: 'saidas', label: 'Saídas de áudio', words: 'mount hls relay' }, { aba: 'salas', label: 'Salas de bate-papo', words: 'chat' },
      ] },
      { to: '/admin/radio/servicos', label: 'Relatórios e serviços', roles: RADIO, tabs: [
        { aba: 'ouvintes', label: 'Ouvintes agora' }, { aba: 'historico', label: 'Músicas que tocaram' }, { aba: 'pedidos', label: 'Pedidos de música' }, { aba: 'gravacoes', label: 'Gravações' },
        { aba: 'webhooks', label: 'Avisos automáticos (webhooks)' }, { aba: 'podcasts', label: 'Podcasts' }, { aba: 'sftp', label: 'Acesso SFTP' }, { aba: 'logs', label: 'Logs da rádio' },
      ] },
      { to: '/admin/radio/audiencia', label: 'Audiência', roles: ['radio_admin', 'commercial_manager'], words: 'ouvintes gráfico' },
      { to: `${ECOSYSTEM.radio.url}/moderacao`, label: 'Moderação do bate-papo', roles: ['moderator', 'radio_admin'], words: 'chat denúncias salas' },
    ],
  },
  {
    key: 'noticias', group: 'Comunicação e cultura', label: 'Notícias e Política', icon: Newspaper, site: ECOSYSTEM.noticias.url, screens: [
      { to: '/admin/noticias', label: 'Redação', roles: NEWS, words: 'política jornal gemini publicar', tabs: [{ aba: 'materias', label: 'Matérias' }, { aba: 'editorias', label: 'Editorias' }, { aba: 'pautas', label: 'Pautas dos leitores' }] },
      { to: '/admin/reunioes', label: 'Reuniões (Google Meet)', roles: NEWS, words: 'ata pauta tarefas' },
      { to: ECOSYSTEM.politica.url, label: 'Abrir o portal de Política', roles: NEWS },
    ],
  },
  {
    key: 'eventos', group: 'Comunicação e cultura', label: 'Eventos', icon: PartyPopper, site: ECOSYSTEM.eventos.url, screens: [
      { to: '/admin/eventos', label: 'Revisão e remoção de fotos', roles: ['news_editor', 'moderator'], words: 'coberturas agenda parceiros fotógrafos comentários lgpd' },
      { to: `${ECOSYSTEM.eventos.url}/painel`, label: 'Publicar coberturas e eventos', roles: NEWS, words: 'fotos galeria flyer' },
    ],
  },
  {
    key: 'cultura', group: 'Comunicação e cultura', label: 'Cultura', icon: Drama, site: ECOSYSTEM.cultura.url, screens: [
      { to: '/admin/cultura', label: 'Denúncias e perfis', roles: ['moderator'], words: 'moderação artistas verificar currículo selo' },
      { to: '/admin/cultura/assessoria', label: 'Assessoria de projetos', roles: ['culture_advisor'], words: 'edital incentivo planos preços' },
      { to: '/admin/cultura/mapa', label: 'Mapa dos agentes culturais', roles: ['moderator', 'culture_advisor', 'regional_admin'], words: 'planilha csv' },
      { to: '/admin/cultura/noticias', label: 'Notícias da cultura (RSS)', roles: ['moderator', 'culture_advisor', 'news_editor'], words: 'fontes feed' },
    ],
  },
  {
    key: 'lojas', group: 'Vendas e anúncios', label: 'Lojas da Quebrada', icon: ShoppingBag, site: LOJAS, screens: [
      { to: '/admin/marketplace', label: 'Destaques e integração', roles: ['commercial_manager', 'regional_admin'], words: 'marketplace cupom oferta' },
      { to: `${LOJAS}/admin`, label: 'Painel da Lojas', roles: SUPER, words: 'administração marketplace' },
      { to: `${LOJAS}/admin/stores`, label: 'Lojas cadastradas', roles: SUPER, words: 'lojistas' },
      { to: `${LOJAS}/admin/users`, label: 'Usuários da Lojas', roles: SUPER },
      { to: `${LOJAS}/admin/analytics`, label: 'Análises da Lojas', roles: SUPER, words: 'relatórios vendas' },
    ],
  },
  {
    key: 'comercial', group: 'Vendas e anúncios', label: 'Comercial e publicidade', icon: Megaphone, site: ECOSYSTEM.anuncie.url, screens: [
      { to: '/admin/comercial', label: 'Anúncios e faturamento', roles: MONEY, words: 'publicidade patrocinado receita', tabs: [
        { aba: 'resumo', label: 'Resumo comercial' }, { aba: 'planos', label: 'Planos e preços de anúncio' }, { aba: 'espacos', label: 'Espaços e AdSense', words: 'banner' },
        { aba: 'anunciantes', label: 'Anunciantes' }, { aba: 'campanhas', label: 'Campanhas', words: 'aprovar' }, { aba: 'faturas', label: 'Faturas', words: 'pagamento cobrança' },
      ] },
    ],
  },
  { key: 'imoveis', group: 'Vendas e anúncios', label: 'Imóveis', icon: Building2, site: ECOSYSTEM.imoveis.url, screens: [{ to: '/admin/imoveis', label: 'Anúncios e denúncias de imóveis', roles: MARKET, words: 'moderação creci casa aluguel destaque' }] },
  { key: 'gambiras', group: 'Vendas e anúncios', label: 'Gambiras', icon: Recycle, site: ECOSYSTEM.gambiras.url, screens: [{ to: '/admin/gambiras', label: 'Classificados e denúncias', roles: MARKET, words: 'moderação troca desapego banir' }] },
  { key: 'carangos', group: 'Vendas e anúncios', label: 'Carangos', icon: Car, site: ECOSYSTEM.carangos.url, screens: [{ to: '/admin/carangos', label: 'Veículos, revendas e agenda', roles: MARKET, words: 'moderação carro moto cnpj denúncias antigos' }] },
  {
    key: 'profissionais', group: 'Serviços e cursos', label: 'Profissionais', icon: Briefcase, site: ECOSYSTEM.profissionais.url, screens: [
      { to: '/admin/profissionais', label: 'Documentos e denúncias', roles: MARKET, words: 'moderação verificar conselho certificados avaliações' },
      { to: '/admin/profissionais/online', label: 'Online agora (mapa)', roles: ['moderator', 'regional_admin', 'commercial_manager'] },
      { to: '/admin/profissionais/cobranca', label: 'Planos, créditos e cobrança', roles: MONEY, words: 'preço patrocinado destaque' },
      { to: '/admin/profissionais/areas', label: 'Áreas e serviços', roles: MARKET, words: 'categorias' },
    ],
  },
  {
    key: 'marceneiros', group: 'Serviços e cursos', label: 'Marceneiros', icon: Hammer, site: ECOSYSTEM.marceneiro.url, screens: [
      { to: '/admin/marcenaria', label: 'Marcenarias e regras', roles: WOOD, words: 'erp móveis', tabs: [
        { aba: 'kpi', label: 'Indicadores das marcenarias' }, { aba: 'prontidao', label: 'Prontidão das integrações' }, { aba: 'vitrines', label: 'Vitrines', words: 'aprovar marcenaria' }, { aba: 'cobrancas', label: 'Cobranças' },
        { aba: 'assinaturas', label: 'Assinaturas' }, { aba: 'fornecedores', label: 'Fornecedores' }, { aba: 'digitais', label: 'Projetos digitais' }, { aba: 'regras', label: 'Regras comerciais', words: 'comissão' },
        { aba: 'planos', label: 'Planos do ERP', words: 'preço' }, { aba: 'especialidades', label: 'Especialidades' }, { aba: 'uso', label: 'Uso por empresa' }, { aba: 'seguranca', label: 'Segurança', words: 'auditoria' }, { aba: 'suporte', label: 'Suporte às marcenarias', words: 'chamados' },
      ] },
      { to: `${ECOSYSTEM.marceneiro.url}/painel`, label: 'Painel da marcenaria (ERP)', roles: WOOD, words: 'pdv estoque financeiro' },
    ],
  },
  {
    key: 'barbeiros', group: 'Serviços e cursos', label: 'Barbeiros', icon: Scissors, site: ECOSYSTEM.barbeiros.url, screens: [
      { to: '/admin/barbeiros', label: 'Barbearias, feed e loja', roles: ['moderator'], tabs: [
        { aba: 'kpi', label: 'Indicadores das barbearias', roles: SUPER }, { aba: 'barbearias', label: 'Barbearias cadastradas', roles: SUPER, words: 'suspender' },
        { aba: 'moderacao', label: 'Moderação do feed', words: 'denúncias' }, { aba: 'loja', label: 'Loja (Nuvemshop)', roles: SUPER, words: 'produtos' },
      ] },
      { to: `${ECOSYSTEM.barbeiros.url}/painel`, label: 'Painel da barbearia', roles: SUPER, words: 'agenda fila caixa vitrine dados' },
    ],
  },
  { key: 'cursos', group: 'Serviços e cursos', label: 'Cursos', icon: GraduationCap, site: ECOSYSTEM.cursos.url, screens: [{ to: '/admin/cursos', label: 'Cursos, vídeos e aulas', roles: ['news_editor'], words: 'youtube conteúdo' }] },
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
  barber_reports: { sector: 'barbeiros', label: 'Denúncias no feed das barbearias', to: '/admin/barbeiros?aba=moderacao' },
}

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
