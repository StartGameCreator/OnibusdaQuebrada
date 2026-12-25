export interface WaMe {
  user: { id: number; name: string; email: string }
  is_admin: boolean
  agent: { id: number; name: string; online: boolean } | null
  max_agents: number
  connector: string
  stages: Record<string, string>
  topics: Record<string, string>
  sources: Record<string, string>
  task_kinds: Record<string, string>
}

export interface WaContact {
  id: number; name: string; push_name: string; display_name: string; phone: string | null
  topic: string; tags: string[]; opted_out: boolean; blocked: boolean
  company: string; city: string; source: string; source_label: string; owner_id: number | null
  news: { since: string; origin: string } | null
}

export interface WaDeal {
  id: number; title: string; value_cents: number | null; status: 'open' | 'won' | 'lost'; stage: string; stage_label: string
  topic: string; topic_label: string; agent: { id: number; name: string } | null; expected_close: string | null; lost_reason: string
  created_at: string; stage_at: string; closed_at: string | null
  contact: { id: number; name: string; phone: string | null }; conversation_id: number | null; next_task_at: string | null
}

export interface WaTask {
  id: number; title: string; kind: string; kind_label: string; due_at: string; done_at: string | null; overdue: boolean
  agent: { id: number; name: string } | null; contact: { id: number; name: string } | null; deal: { id: number; title: string } | null
  conversation_id: number | null
}

export interface WaTimeline { kind: string; body: string; author: string; at: string; conversation_id?: number }

export interface WaContactFull extends WaContact {
  email: string; created_at: string; wrote: boolean; conversation_id: number | null
  deals: WaDeal[]; tasks: WaTask[]; timeline: WaTimeline[]
}

export interface WaConv {
  id: number; status: 'bot' | 'queue' | 'assigned' | 'closed'; topic: string; topic_label: string
  agent: { id: number; name: string } | null; unread: number; opened_at: string; last_message_at: string
  queued_at: string | null; closed_at: string | null; close_reason: string; survey_score: number | null
  contact: WaContact
  last: { body: string; direction: string; author: string } | null
}

export interface WaMedia { state: 'pending' | 'ready' | 'failed' | 'too_big' | 'once'; mime: string; name: string; size: number }

export interface WaMsg {
  id: number; direction: 'in' | 'out'; author: 'contact' | 'bot' | 'agent' | 'system' | 'phone'; agent: string | null
  body: string; kind: string; status: string; error: string; intent: string; at: string
  media: WaMedia | null
}

export interface WaConvDetail extends WaConv {
  messages: WaMsg[]
  can_reply: boolean
  can_survey: boolean
}

export interface WaGoal { goal_cents: number | null; won_cents: number; won: number; won_without_value: number; pct: number | null }
export interface WaGoals { month: string; days_left: number; team: WaGoal; agents: (WaGoal & { id: number; name: string })[] }

export interface WaEco {
  accounts: { first_name: string; since: string | null }[]
  orders: { code: string; status_label: string; workshop: string | null; updated_at: string | null }[]
  campaigns: { name: string; plan: string | null; status_label: string; starts_on: string; ends_on: string }[]
  listings: { site: string; title: string; status_label: string; price_cents: number | null; expires_at: string | null; url: string | null }[]
}

export interface WaAgent { id: number; name: string; email: string; linked: boolean; active: boolean; online: boolean; max_open: number; open: number; last_seen_at: string | null }

export const STATUS_LABEL: Record<string, string> = { bot: 'Com o robô', queue: 'Na fila', assigned: 'Em atendimento', closed: 'Encerrada' }
export const CONN_LABEL: Record<string, string> = {
  connected: 'WhatsApp conectado', connecting: 'Conectando…', qr: 'Falta ler o QR code', disconnected: 'WhatsApp desconectado',
  logged_out: 'Aparelho desconectado', error: 'Erro na conexão',
}

export const box = 'rounded-xl bg-white p-4 ring-1 ring-black/5 dark:bg-neutral-900'
export const btn = 'inline-flex items-center justify-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-semibold disabled:opacity-50'
export const btnDark = `${btn} bg-neutral-900 text-white dark:bg-emerald-500 dark:text-black`
export const btnLine = `${btn} ring-1 ring-black/10 dark:ring-white/15`
/** Sem largura: use com w-… (no Tailwind, w-full vence w-28 na mesma classe). */
export const inpBase = 'rounded-lg border border-neutral-300 px-2 py-1.5 text-sm dark:border-neutral-700 dark:bg-neutral-900 dark:[color-scheme:dark]'
export const inp = `w-full ${inpBase}`
export const chip = (on: boolean) => `shrink-0 rounded-full px-3 py-1.5 text-xs font-semibold ${on ? 'bg-emerald-600 text-white' : 'bg-white ring-1 ring-black/10 dark:bg-neutral-800 dark:ring-white/10'}`

export const hhmm = (iso: string) => new Date(iso).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })
export function when(iso: string | null) {
  if (!iso) return ''
  const d = new Date(iso)
  const today = new Date()
  return d.toDateString() === today.toDateString() ? hhmm(iso) : d.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' })
}
export function phoneFmt(p: string | null) {
  if (!p) return 'Número oculto pelo WhatsApp'
  const m = p.match(/^55(\d{2})(\d{4,5})(\d{4})$/)
  return m ? `(${m[1]}) ${m[2]}-${m[3]}` : `+${p}`
}

/** Formatação do WhatsApp (*negrito*, _itálico_, ~riscado~) em pedaços seguros, sem HTML. */
export function waParts(text: string): { t: string; b?: boolean; i?: boolean; s?: boolean }[] {
  const out: { t: string; b?: boolean; i?: boolean; s?: boolean }[] = []
  const re = /([*_~])(\S(?:[^\n]*?\S)?)\1/g
  let last = 0
  for (const m of text.matchAll(re)) {
    if (m.index! > last) out.push({ t: text.slice(last, m.index) })
    out.push({ t: m[2], b: m[1] === '*', i: m[1] === '_', s: m[1] === '~' })
    last = m.index! + m[0].length
  }
  if (last < text.length) out.push({ t: text.slice(last) })
  return out
}

export const money = (cents: number | null) => cents == null ? 'Sem valor' : (cents / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })

/** "1.234,56", "1234.5" ou "R$ 80" em centavos; vazio = null (não informado); texto inválido = undefined. */
export function parseMoney(raw: string): number | null | undefined {
  const s = raw.replace(/R\$|\s/g, '')
  if (!s) return null
  if (!/^\d[\d.,]*$/.test(s)) return undefined
  const comma = s.includes(',')
  // sem vírgula, ponto seguido de 3 algarismos é milhar (1.500 = mil e quinhentos)
  const n = comma ? s.replace(/\./g, '').replace(',', '.') : /^\d{1,3}(\.\d{3})+$/.test(s) ? s.replace(/\./g, '') : s
  return /^\d+(\.\d{0,2})?$/.test(n) ? Math.round(Number(n) * 100) : undefined
}
export const moneyInput = (cents: number | null) => cents == null ? '' : (cents / 100).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })

const p2 = (n: number) => String(n).padStart(2, '0')
export const localDate = (d: Date) => `${d.getFullYear()}-${p2(d.getMonth() + 1)}-${p2(d.getDate())}`
export const localInput = (d: Date) => `${localDate(d)}T${p2(d.getHours())}:${p2(d.getMinutes())}`

/** Atalhos de prazo: daqui a 1 hora, amanhã às 9h, próxima segunda às 9h. */
export function dueIn(kind: 'hour' | 'tomorrow' | 'monday', from = new Date()): string {
  const d = new Date(from)
  if (kind === 'hour') { d.setHours(d.getHours() + 1, d.getMinutes(), 0, 0); return localInput(d) }
  d.setDate(d.getDate() + (kind === 'tomorrow' ? 1 : ((8 - d.getDay()) % 7) || 7))
  d.setHours(9, 0, 0, 0)
  return localInput(d)
}

export function dueLabel(iso: string, now = new Date()): string {
  const d = new Date(iso)
  const days = Math.round((new Date(d.getFullYear(), d.getMonth(), d.getDate()).getTime() - new Date(now.getFullYear(), now.getMonth(), now.getDate()).getTime()) / 864e5)
  const t = `${p2(d.getHours())}:${p2(d.getMinutes())}`
  if (days === 0) return `hoje ${t}`
  if (days === 1) return `amanhã ${t}`
  if (days === -1) return `ontem ${t}`
  return `${p2(d.getDate())}/${p2(d.getMonth() + 1)} ${t}`
}

export function ago(iso: string, now = Date.now()): string {
  const m = Math.max(0, Math.round((now - new Date(iso).getTime()) / 60000))
  if (m < 1) return 'agora'
  if (m < 60) return `há ${m} min`
  if (m < 1440) return `há ${Math.floor(m / 60)} h`
  const d = Math.floor(m / 1440)
  return `há ${d} ${d === 1 ? 'dia' : 'dias'}`
}
/** Data sem hora (AAAA-MM-DD) sem escorregar um dia por causa do fuso. */
export const dayLabel = (ymd: string) => ymd.split('-').reverse().join('/')

const INTENT: Record<string, string> = { greeting: 'Saudação', menu: 'Menu', onibus: 'Ônibus', anunciar: 'Quer anunciar', marceneiros_pedido: 'Pedido de móveis', marceneiros_orcamento: 'Orçamento de móveis',
  marceneiros_menu: 'Menu Marceneiros', jornal: 'Notícias', faq: 'Dúvida frequente', faq_list: 'Lista de dúvidas', humano: 'Pediu atendente', optout: 'Saiu do robô',
  optin: 'Voltou ao robô', thanks: 'Agradecimento', unknown: 'Não entendeu', midia: 'Arquivo ou áudio', pesquisa: 'Nota da pesquisa' }
const NEWS_INTENT: Record<string, string> = { 'novidades:join': 'Entrou nas novidades', 'novidades:leave': 'Saiu das novidades' }
/** "regras:onibus" vira "Ônibus"; o código interno nunca aparece na tela. */
export const intentLabel = (x: string) => { if (NEWS_INTENT[x]) return NEWS_INTENT[x]; const [src, i] = x.includes(':') ? x.split(':') : ['regras', x]; return `${INTENT[i] ?? i}${src === 'ia' ? ' (IA)' : ''}` }

export const fileSize = (b: number) => b < 1024 * 1024 ? `${Math.max(1, Math.round(b / 1024))} KB` : `${(b / 1024 / 1024).toLocaleString('pt-BR', { maximumFractionDigits: 1 })} MB`
export const plural = (n: number, one: string, many: string) => `${n.toLocaleString('pt-BR')} ${n === 1 ? one : many}`

/** Quanto falta para a meta do mês, em uma frase. */
export function goalText(g: Pick<WaGoal, 'goal_cents' | 'won_cents' | 'won' | 'pct'>, daysLeft: number): string {
  if (!g.goal_cents) return plural(g.won, 'venda no mês, sem meta definida', 'vendas no mês, sem meta definida')
  if (g.won_cents >= g.goal_cents) return `Meta batida: ${g.pct}%`
  return `${g.pct}% da meta. Faltam ${money(g.goal_cents - g.won_cents)} e ${daysLeft === 1 ? 'hoje é o último dia' : `${daysLeft} dias`}`
}
