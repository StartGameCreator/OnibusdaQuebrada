import type { Open } from './types'

export const brl = (c: number | null | undefined) => (c == null ? '' : (c / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }))
export const score = (c: number | null | undefined) => (c == null ? '' : (c / 100).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }))
export const day = (ymd: string) => ymd.slice(0, 10).split('-').reverse().join('/')
export const shortDay = (ymd: string) => new Date(`${ymd.slice(0, 10)}T12:00:00`).toLocaleDateString('pt-BR', { day: 'numeric', month: 'short' }).replace('.', '')
export const km = (v: number) => (v < 1 ? `${Math.max(50, Math.round((v * 1000) / 50) * 50)} m` : `${v.toLocaleString('pt-BR', { maximumFractionDigits: 1 })} km`)
export const DAYS: [string, string][] = [['mon', 'Segunda'], ['tue', 'Terça'], ['wed', 'Quarta'], ['thu', 'Quinta'], ['fri', 'Sexta'], ['sat', 'Sábado'], ['sun', 'Domingo']]
const SHORT = Object.fromEntries(DAYS.map(([k, l]) => [k, l.toLowerCase()]))
export const todayKey = () => ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'][new Date().getDay()]!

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
  if (o.open) return o.until === '24:00' ? 'Aberto agora' : `Aberto até ${o.until}`
  if (!o.next_day) return 'Fechado'
  return `Fechado · abre ${o.next_day === todayKey() ? 'hoje' : SHORT[o.next_day]} às ${o.next_at}`
}

/** (61) 99999-9999 */
export const phone = (n: string) => n.replace(/^(\d{2})(\d{4,5})(\d{4})$/, '($1) $2-$3')
export const shareUrl = (text: string, url: string) => `https://wa.me/?text=${encodeURIComponent(`${text}\n${url}`)}`
