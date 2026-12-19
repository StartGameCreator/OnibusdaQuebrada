import { useEffect, useMemo, useRef, useState } from 'react'
import { NavLink, useNavigate } from 'react-router'
import {
  BarChart3, Boxes, Building2, CalendarClock, ChevronDown, ClipboardList, Crown, DraftingCompass, Factory, FileBox, Gauge, Image as ImageIcon, KeyRound, LayoutDashboard,
  MessageSquare, Package, Receipt, Search, ShoppingCart, ReceiptText, Tag, Scissors, Banknote, Kanban, Layers, ShoppingBasket, ShieldCheck, CalendarRange, ScanLine, ListChecks, Cog, Calculator, FileSignature, Landmark, LifeBuoy, Route, Clock, IdCard, Bot, Zap, Headset, Star, Store, Truck, UserSquare2, Users, Wallet, type LucideIcon,
} from 'lucide-react'
import { can } from '@/lib'

/** Um item do menu: só aparece se a pessoa tiver a permissão e o módulo estiver liberado (ADR-073). */
export type NavItem = { path: string; label: string; icon: LucideIcon; perm: string | string[] | null; module: string | null; keywords?: string }
export type NavGroup = { key: string; label: string; items: NavItem[] }

/** Menu agrupado do ERP (§37 do PROMPT MASTER). Só entram telas que já existem. */
export const NAV: NavGroup[] = [
  { key: 'inicio', label: 'Início', items: [
    { path: '', label: 'Visão geral', icon: LayoutDashboard, perm: null, module: null },
    { path: 'indicadores', label: 'Painel executivo', icon: Gauge, perm: 'dashboard.view', module: 'dashboard', keywords: 'dashboard kpi faturamento metas indicadores' },
    { path: 'assistente', label: 'Assistente', icon: Bot, perm: null, module: 'ai', keywords: 'ia pergunta quanto faturei atrasados lucro inteligência artificial' },
    { path: 'suporte', label: 'Suporte da plataforma', icon: Headset, perm: null, module: null, keywords: 'ajuda chamado problema dúvida' },
    { path: 'automacoes', label: 'Avisos automáticos', icon: Zap, perm: 'workshop.edit', module: null, keywords: 'notificações automação lembrete parcela garantia' },
  ] },
  { key: 'comercial', label: 'Comercial', items: [
    { path: 'pdv', label: 'PDV (balcão)', icon: ShoppingCart, perm: 'pos.sell', module: 'pos', keywords: 'caixa venda balcão frente de loja' },
    { path: 'vendas-balcao', label: 'Vendas do balcão', icon: ReceiptText, perm: 'pos.sell', module: 'pos', keywords: 'cupom cancelar reimprimir' },
    { path: 'produtos', label: 'Produtos e preços', icon: Tag, perm: ['products.manage', 'pos.sell'], module: 'pos', keywords: 'sku código de barras tabela de preço' },
    { path: 'funil', label: 'Funil de vendas (CRM)', icon: Kanban, perm: ['leads.view', 'customers.view'], module: 'crm', keywords: 'crm kanban leads oportunidades negociação' },
    { path: 'pedidos', label: 'Pedidos de orçamento', icon: ClipboardList, perm: 'leads.view', module: 'crm', keywords: 'leads oportunidades' },
    { path: 'clientes', label: 'Clientes', icon: UserSquare2, perm: 'customers.view', module: 'crm', keywords: 'crm cadastro' },
    { path: 'vendas', label: 'Vendas e orçamentos', icon: Receipt, perm: 'quotes.manage', module: 'sales', keywords: 'pedidos fechados propostas' },
    { path: 'propostas', label: 'Propostas e contratos', icon: FileSignature, perm: 'quotes.manage', module: 'sales', keywords: 'orçamento link aprovação contrato assinatura cronograma de pagamento' },
  ] },
  { key: 'engenharia', label: 'Engenharia', items: [
    { path: 'projetos', label: 'Projetos', icon: DraftingCompass, perm: 'projects.view', module: 'engineering', keywords: 'motor paramétrico corte 3d' },
    { path: 'catalogo', label: 'Catálogo e retalhos', icon: Package, perm: 'projects.view', module: 'engineering', keywords: 'materiais ferragens chapas' },
    { path: 'projetos-digitais', label: 'Projetos digitais', icon: FileBox, perm: 'quotes.manage', module: 'marketplace' },
  ] },
  { key: 'operacao', label: 'Produção e estoque', items: [
    { path: 'producao', label: 'Produção', icon: Factory, perm: 'production.view', module: 'production', keywords: 'kanban ordens' },
    { path: 'pcp', label: 'Planejamento (PCP)', icon: CalendarRange, perm: 'production.view', module: 'production', keywords: 'gantt cronograma capacidade programação ordens etapas' },
    { path: 'chao-de-fabrica', label: 'Chão de fábrica (QR)', icon: ScanLine, perm: 'production.view', module: 'production', keywords: 'leitura etiqueta peça rastreio apontamento' },
    { path: 'mrp', label: 'Necessidade de materiais (MRP)', icon: ListChecks, perm: 'production.view', module: 'mrp', keywords: 'falta compra planejamento materiais' },
    { path: 'qualidade', label: 'Qualidade', icon: ShieldCheck, perm: 'production.view', module: 'quality', keywords: 'inspeção não conformidade retrabalho checklist' },
    { path: 'maquinas', label: 'Máquinas e manutenção', icon: Cog, perm: 'production.view', module: 'machines', keywords: 'seccionadora coladeira preventiva corretiva cnc' },
    { path: 'estoque', label: 'Estoque', icon: Boxes, perm: 'production.view', module: 'stock', keywords: 'inventário chapas' },
    { path: 'fila-corte', label: 'Fila de corte do balcão', icon: Scissors, perm: ['pos.sell', 'production.view'], module: 'pos', keywords: 'serra peças cortadas' },
    { path: 'chapas', label: 'Chapas, sobras e inventário', icon: Layers, perm: 'production.view', module: 'sheets', keywords: 'retalhos chapa individual etiqueta inventário contagem' },
    { path: 'compras', label: 'Compras', icon: ShoppingBasket, perm: 'purchasing.manage', module: 'purchasing', keywords: 'pedido de compra recebimento nota fiscal xml nfe' },
    { path: 'fornecedores', label: 'Fornecedores', icon: Factory, perm: 'purchasing.manage', module: 'purchasing', keywords: 'madeireira distribuidor' },
    { path: 'cotacoes', label: 'Cotações (plataforma)', icon: Truck, perm: 'catalog.manage', module: 'purchasing', keywords: 'fornecedores rfq' },
  ] },
  { key: 'financeiro', label: 'Financeiro', items: [
    { path: 'caixa', label: 'Caixa', icon: Banknote, perm: ['cash.operate', 'cash.close', 'pos.sell'], module: 'cash', keywords: 'sangria suprimento fechamento turno' },
    { path: 'financeiro', label: 'Financeiro', icon: Wallet, perm: 'finance.view', module: 'finance', keywords: 'pagar receber fluxo caixa dre conciliação ofx extrato banco inadimplência comissões plano de contas' },
    { path: 'fiscal', label: 'Fiscal', icon: Landmark, perm: 'fiscal.emit', module: 'fiscal', keywords: 'nota fiscal nf-e nfc-e nfs-e certificado cfop ncm contador' },
    { path: 'custeio', label: 'Custeio e rentabilidade', icon: Calculator, perm: 'costs.view', module: 'finance', keywords: 'custo margem markup lucro projeto' },
    { path: 'relatorios', label: 'Relatórios', icon: BarChart3, perm: null, module: 'reports', keywords: 'vendas faturamento lucratividade estoque giro curva abc consumo chapas desperdício produção entregas garantias comissões fiscal excel csv pdf' },
  ] },
  { key: 'pessoas', label: 'Pessoas', items: [
    { path: 'pessoas', label: 'Colaboradores', icon: IdCard, perm: 'people.view', module: 'workforce', keywords: 'funcionários equipe horas produtividade bonificação comissão reembolso despesa documentos treinamento folha' },
    { path: 'minhas-horas', label: 'Minhas horas e despesas', icon: Clock, perm: null, module: 'workforce', keywords: 'apontamento ponto reembolso' },
  ] },
  { key: 'atendimento', label: 'Atendimento', items: [
    { path: 'agenda', label: 'Agenda', icon: CalendarClock, perm: 'visits.view', module: null, keywords: 'visitas montagem' },
    { path: 'conversas', label: 'Conversas', icon: MessageSquare, perm: 'chat', module: null, keywords: 'chat mensagens' },
    { path: 'entregas', label: 'Entregas e montagens', icon: Route, perm: ['logistics.view', 'logistics.execute'], module: 'logistics', keywords: 'agenda roteiro rota montador equipe veículo volumes comprovante termo' },
    { path: 'assistencia', label: 'Assistência técnica', icon: LifeBuoy, perm: 'service.view', module: 'warranty', keywords: 'chamado pós-venda reposição peça garantia visita técnica' },
    { path: 'garantias', label: 'Garantias', icon: ShieldCheck, perm: 'quotes.manage', module: 'warranty', keywords: 'prazo cobertura' },
  ] },
  { key: 'marketplace', label: 'Marketplace', items: [
    { path: 'vitrine', label: 'Vitrine', icon: Store, perm: 'workshop.edit', module: null },
    { path: 'portfolio', label: 'Portfólio', icon: ImageIcon, perm: 'portfolio.view', module: null },
    { path: 'avaliacoes', label: 'Avaliações', icon: Star, perm: null, module: null },
  ] },
  { key: 'config', label: 'Configurações', items: [
    { path: 'equipe', label: 'Equipe', icon: Users, perm: 'members.view', module: null },
    { path: 'perfis', label: 'Perfis de acesso', icon: KeyRound, perm: 'members.view', module: null, keywords: 'permissões papéis' },
    { path: 'filiais', label: 'Filiais e depósitos', icon: Building2, perm: 'members.view', module: null, keywords: 'lojas almoxarifado' },
    { path: 'plano', label: 'Plano', icon: Crown, perm: 'workshop.edit', module: null },
  ] },
]

/** Grupos com os itens que esta pessoa pode ver. */
export function visibleNav(perms: string[], modules: string[] | undefined): NavGroup[] {
  const mods = modules ? new Set(modules) : null // sem lista = painel antigo: tudo liberado
  return NAV.map((g) => ({ ...g, items: g.items.filter((i) => (!i.perm || (Array.isArray(i.perm) ? i.perm.some((p) => can(perms, p)) : can(perms, i.perm))) && (!i.module || !mods || mods.has(i.module))) })).filter((g) => g.items.length)
}

const KEY = 'mc-nav-closed'
function readClosed(): string[] { try { return JSON.parse(localStorage.getItem(KEY) ?? '[]') as string[] } catch { return [] } }

const linkCls = ({ isActive }: { isActive: boolean }) => `flex min-h-10 items-center gap-2 rounded-xl px-3 text-sm font-semibold ${isActive ? 'bg-ink text-paper dark:bg-brand dark:text-ink' : 'hover:bg-black/5 dark:hover:bg-white/10'}`

/** Menu lateral em acordeão (tela grande). Os grupos começam abertos; a escolha fica guardada neste navegador. */
export function ErpSidebar({ id, groups, badge, onSearch }: { id: number; groups: NavGroup[]; badge: Record<string, number>; onSearch: () => void }) {
  const [closed, setClosed] = useState<string[]>(readClosed)
  const toggle = (k: string) => setClosed((c) => {
    const n = c.includes(k) ? c.filter((x) => x !== k) : [...c, k]
    try { localStorage.setItem(KEY, JSON.stringify(n)) } catch { /* modo privado */ }
    return n
  })
  return (
    <nav aria-label="Painel" className="hidden lg:block">
      <button type="button" onClick={onSearch} className="mb-3 flex min-h-10 w-full items-center gap-2 rounded-xl border border-black/10 px-3 text-sm muted hover:bg-black/5 dark:border-white/15 dark:hover:bg-white/10">
        <Search size={16} /> Ir para… <kbd className="ml-auto rounded border border-black/15 px-1.5 text-[11px] dark:border-white/20">Ctrl K</kbd>
      </button>
      <div className="space-y-1">
        {groups.map((g) => {
          const open = !closed.includes(g.key) || g.items.length === 1
          return (
            <div key={g.key}>
              {g.key !== 'inicio' && (
                <button type="button" onClick={() => toggle(g.key)} aria-expanded={open} className="flex min-h-9 w-full items-center px-3 text-xs font-black uppercase tracking-wide muted">
                  {g.label}<ChevronDown size={14} className={`ml-auto transition-transform ${open ? '' : '-rotate-90'}`} />
                </button>
              )}
              {open && <div className="space-y-0.5">{g.items.map((i) => (
                <NavLink key={i.path} data-tour={`nav-${i.path || 'inicio'}`} to={`/painel/${id}${i.path ? `/${i.path}` : ''}`} end={!i.path} className={linkCls}>
                  <i.icon size={17} /> {i.label}{!!badge[i.path] && <span className="ml-auto rounded-full bg-brand px-2 text-xs font-black text-ink">{badge[i.path]}</span>}
                </NavLink>
              ))}</div>}
            </div>
          )
        })}
      </div>
    </nav>
  )
}

/** Faixa rolável (celular): mesmos itens, na ordem dos grupos, com busca no começo. */
export function ErpMobileStrip({ id, groups, badge, onSearch }: { id: number; groups: NavGroup[]; badge: Record<string, number>; onSearch: () => void }) {
  return (
    <nav aria-label="Painel" className="-mx-4 flex gap-1 overflow-x-auto px-4 pb-1 lg:hidden">
      <button type="button" onClick={onSearch} aria-label="Buscar tela do painel" className="flex min-h-11 shrink-0 items-center rounded-xl px-3 hover:bg-black/5 dark:hover:bg-white/10"><Search size={18} /></button>
      {groups.flatMap((g) => g.items).map((i) => (
        <NavLink key={i.path} data-tour={`nav-${i.path || 'inicio'}`} to={`/painel/${id}${i.path ? `/${i.path}` : ''}`} end={!i.path} className={(a) => `${linkCls(a)} min-h-11 shrink-0`}>
          <i.icon size={18} /> {i.label}{!!badge[i.path] && <span className="rounded-full bg-brand px-2 text-xs font-black text-ink">{badge[i.path]}</span>}
        </NavLink>
      ))}
    </nav>
  )
}

const norm = (s: string) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()

/** Paleta de comandos (Ctrl+K ou "/"): busca e abre qualquer tela permitida. */
export function CommandPalette({ id, groups, open, setOpen }: { id: number; groups: NavGroup[]; open: boolean; setOpen: (v: boolean) => void }) {
  const nav = useNavigate()
  const [q, setQ] = useState('')
  const [sel, setSel] = useState(0)
  const input = useRef<HTMLInputElement>(null)
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      const typing = e.target instanceof HTMLElement && (e.target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(e.target.tagName))
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); setOpen(!open) }
      else if (e.key === '/' && !typing && !open) { e.preventDefault(); setOpen(true) }
    }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [open, setOpen])
  useEffect(() => { if (open) { setQ(''); setSel(0); setTimeout(() => input.current?.focus(), 0) } }, [open])
  const items = useMemo(() => {
    const all = groups.flatMap((g) => g.items.map((i) => ({ ...i, group: g.label })))
    const t = norm(q.trim())
    return t ? all.filter((i) => norm(`${i.label} ${i.group} ${i.keywords ?? ''}`).includes(t)) : all
  }, [groups, q])
  if (!open) return null
  const go = (i: NavItem) => { setOpen(false); void nav(`/painel/${id}${i.path ? `/${i.path}` : ''}`) }
  return (
    <div className="fixed inset-0 z-50 flex items-start justify-center bg-black/40 p-4 pt-[12vh]" onClick={() => setOpen(false)}>
      <div role="dialog" aria-modal="true" aria-label="Ir para tela do painel" className="surface w-full max-w-lg overflow-hidden p-0" onClick={(e) => e.stopPropagation()}>
        <div className="flex items-center gap-2 border-b border-black/10 px-4 dark:border-white/10">
          <Search size={18} className="muted" />
          <input ref={input} value={q} onChange={(e) => { setQ(e.target.value); setSel(0) }} placeholder="Digite: estoque, vendas, filiais…" aria-label="Buscar tela"
            onKeyDown={(e) => {
              if (e.key === 'Escape') setOpen(false)
              else if (e.key === 'ArrowDown') { e.preventDefault(); setSel((s) => Math.min(s + 1, items.length - 1)) }
              else if (e.key === 'ArrowUp') { e.preventDefault(); setSel((s) => Math.max(s - 1, 0)) }
              else if (e.key === 'Enter' && items[sel]) go(items[sel])
            }} className="min-h-14 w-full bg-transparent outline-none" />
        </div>
        <ul className="max-h-[50vh] overflow-y-auto p-2">
          {items.map((i, n) => (
            <li key={i.path}><button type="button" onMouseEnter={() => setSel(n)} onClick={() => go(i)} className={`flex min-h-11 w-full items-center gap-3 rounded-xl px-3 text-left ${n === sel ? 'bg-black/5 dark:bg-white/10' : ''}`}>
              <i.icon size={18} /><span className="font-semibold">{i.label}</span><span className="ml-auto text-xs muted">{i.group}</span>
            </button></li>
          ))}
          {!items.length && <li className="p-4 text-center text-sm muted">Nada encontrado.</li>}
        </ul>
        <p className="border-t border-black/10 px-4 py-2 text-xs muted dark:border-white/10">↑ ↓ para escolher · Enter abre · Esc fecha · “/” abre esta busca</p>
      </div>
    </div>
  )
}
