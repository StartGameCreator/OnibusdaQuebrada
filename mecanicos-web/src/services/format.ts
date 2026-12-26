import type { Open } from './types'

export const brl = (c: number | null | undefined) => (c == null ? '' : (c / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }))
export const one = (v: number | null | undefined) => (v == null ? '' : v.toLocaleString('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 }))
export const plural = (n: number, a: string, b: string) => `${n.toLocaleString('pt-BR')} ${n === 1 ? a : b}`
export const km = (v: number) => (v < 1 ? `${Math.max(50, Math.round((v * 1000) / 50) * 50)} m` : `${v.toLocaleString('pt-BR', { maximumFractionDigits: 1 })} km`)
export const DAYS: [string, string][] = [['mon', 'Segunda'], ['tue', 'Terça'], ['wed', 'Quarta'], ['thu', 'Quinta'], ['fri', 'Sexta'], ['sat', 'Sábado'], ['sun', 'Domingo']]
const SHORT = Object.fromEntries(DAYS.map(([k, l]) => [k, l.toLowerCase()]))
export const todayKey = () => ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'][new Date().getDay()]!

// Datas "AAAA-MM-DD" são sempre da agenda da oficina: ao meio-dia, o fuso do aparelho não muda o dia
const noon = (ymd: string) => new Date(`${ymd.slice(0, 10)}T12:00:00`)
export const ymd = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
export const addDays = (day: string, n: number) => { const d = noon(day); d.setDate(d.getDate() + n); return ymd(d) }
/** Hoje no fuso da oficina, não no do aparelho. */
export const today = (tz = 'America/Sao_Paulo') => new Intl.DateTimeFormat('en-CA', { timeZone: tz, year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date())
export const longDay = (day: string) => noon(day).toLocaleDateString('pt-BR', { weekday: 'long', day: 'numeric', month: 'long' })
export const shortDay = (day: string) => noon(day).toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' })
export const weekDay = (day: string) => noon(day).toLocaleDateString('pt-BR', { weekday: 'short' }).replace('.', '')
export const monthName = (day: string) => noon(day).toLocaleDateString('pt-BR', { month: 'long', year: 'numeric' })
/** Segunda-feira da semana. */
export const weekStart = (day: string) => addDays(day, -((noon(day).getDay() + 6) % 7))
export const when = (iso: string) => new Date(iso).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' })
export const date = (iso: string) => new Date(iso).toLocaleDateString('pt-BR')
export const duration = (m: number | null) => (!m ? '' : m < 60 ? `${m} min` : `${Math.floor(m / 60)} h${m % 60 ? ` ${m % 60}` : ''}`)

/** "12,50" → 1250; vazio → null; texto inválido → undefined. */
export function cents(v: string): number | null | undefined {
  const t = v.replace(/R\$/, '').trim()
  if (!t) return null
  const n = Number(t.replace(/\./g, '').replace(',', '.'))
  return Number.isFinite(n) && n >= 0 ? Math.round(n * 100) : undefined
}
export const priceInput = (c: number | null) => (c == null ? '' : (c / 100).toFixed(2).replace('.', ','))

export function openText(o: Open | null): string | null {
  if (!o) return null
  if (o.open) return o.until === '24:00' ? 'Aberta agora' : `Aberta até ${o.until}`
  if (!o.next_day) return 'Fechada'
  return `Fechada · abre ${o.next_day === todayKey() ? 'hoje' : SHORT[o.next_day]} às ${o.next_at}`
}

/** (61) 99999-9999 */
export const phone = (n: string) => n.replace(/^(\d{2})(\d{4,5})(\d{4})$/, '($1) $2-$3')
export const zip = (n: string) => n.replace(/^(\d{5})(\d{3})$/, '$1-$2')
export const cityName = (c: { name: string; uf: string }) => `${c.name}/${c.uf}`
