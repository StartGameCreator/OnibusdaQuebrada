export interface WaMe {
  user: { id: number; name: string; email: string }
  is_admin: boolean
  agent: { id: number; name: string; online: boolean } | null
  max_agents: number
  connector: string
  stages: Record<string, string>
  topics: Record<string, string>
}

export interface WaContact {
  id: number; name: string; push_name: string; display_name: string; phone: string | null
  stage: string; stage_label: string; topic: string; tags: string[]; opted_out: boolean; blocked: boolean
}

export interface WaConv {
  id: number; status: 'bot' | 'queue' | 'assigned' | 'closed'; topic: string; topic_label: string
  agent: { id: number; name: string } | null; unread: number; opened_at: string; last_message_at: string
  queued_at: string | null; closed_at: string | null; close_reason: string
  contact: WaContact
  last: { body: string; direction: string; author: string } | null
}

export interface WaMsg {
  id: number; direction: 'in' | 'out'; author: 'contact' | 'bot' | 'agent' | 'system' | 'phone'; agent: string | null
  body: string; kind: string; status: string; error: string; intent: string; at: string
}

export interface WaConvDetail extends WaConv {
  messages: WaMsg[]
  notes: { id: number; author: string; body: string; at: string }[]
  history: { id: number; status: string; topic: string; opened_at: string; close_reason: string }[]
  can_reply: boolean
}

export interface WaAgent { id: number; name: string; email: string; linked: boolean; active: boolean; online: boolean; max_open: number; open: number; last_seen_at: string | null }

export const STATUS_LABEL: Record<string, string> = { bot: 'Com o robô', queue: 'Na fila', assigned: 'Em atendimento', closed: 'Encerrada' }
export const CONN_LABEL: Record<string, string> = {
  connected: 'WhatsApp conectado', connecting: 'Conectando…', qr: 'Aguardando leitura do QR code', disconnected: 'WhatsApp desconectado',
  logged_out: 'Aparelho desconectado', error: 'Erro na conexão',
}

export const box = 'rounded-xl bg-white p-4 ring-1 ring-black/5 dark:bg-neutral-900'
export const btn = 'inline-flex items-center justify-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-semibold disabled:opacity-50'
export const btnDark = `${btn} bg-neutral-900 text-white dark:bg-emerald-500 dark:text-black`
export const btnLine = `${btn} ring-1 ring-black/10 dark:ring-white/15`
export const inp = 'w-full rounded-lg border border-neutral-300 px-2 py-1.5 text-sm dark:border-neutral-700 dark:bg-neutral-900'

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
