export const brl = (c: number | null | undefined) => (c == null ? '' : (c / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }))
export const one = (v: number | null | undefined) => (v == null ? '' : v.toLocaleString('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 }))
export const plural = (n: number, a: string, b: string) => `${n.toLocaleString('pt-BR')} ${n === 1 ? a : b}`
export const pct = (bp: number | null | undefined) => (bp == null ? '–' : `${(bp / 100).toLocaleString('pt-BR', { maximumFractionDigits: 1 })}%`)
export const km = (v: number) => (v < 1 ? `${Math.max(50, Math.round((v * 1000) / 50) * 50)} m` : `${v.toLocaleString('pt-BR', { maximumFractionDigits: 1 })} km`)
export const DAYS: [string, string][] = [['mon', 'Segunda'], ['tue', 'Terça'], ['wed', 'Quarta'], ['thu', 'Quinta'], ['fri', 'Sexta'], ['sat', 'Sábado'], ['sun', 'Domingo']]
const SHORT = Object.fromEntries(DAYS.map(([k, l]) => [k, l.toLowerCase()]))
export const todayKey = () => ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'][new Date().getDay()]!
/** As lojas ficam em Goiás: a hora é sempre a de Brasília, mesmo em aparelho com outro fuso. */
const TZ = { timeZone: 'America/Sao_Paulo' }
export const when = (iso: string) => new Date(iso).toLocaleString('pt-BR', { ...TZ, dateStyle: 'short', timeStyle: 'short' })
export const date = (iso: string) => new Date(iso).toLocaleDateString('pt-BR', TZ)
export const hour = (iso: string) => new Date(iso).toLocaleTimeString('pt-BR', { ...TZ, hour: '2-digit', minute: '2-digit' })
export const eta = (e: { min: number; max: number }) => (e.min === e.max ? `${e.max} min` : `${e.min}–${e.max} min`)

/** "12,50" → 1250; vazio → null; texto inválido → undefined. */
export function cents(v: string): number | null | undefined {
  const t = v.replace(/R\$/, '').trim()
  if (!t) return null
  const n = Number(t.replace(/\./g, '').replace(',', '.'))
  return Number.isFinite(n) && n >= 0 ? Math.round(n * 100) : undefined
}
export const priceInput = (c: number | null | undefined) => (c == null ? '' : (c / 100).toFixed(2).replace('.', ','))

export function openText(o: { ok: boolean; label: string; reason: string | null; next_day: string | null; next_at: string | null }): string {
  if (o.ok || o.reason !== 'closed' || !o.next_day) return o.label
  return `Fechada · abre ${o.next_day === todayKey() ? 'hoje' : SHORT[o.next_day]} às ${o.next_at}`
}

/** (61) 99999-9999 */
export const phone = (n: string) => n.replace(/^(\d{2})(\d{4,5})(\d{4})$/, '($1) $2-$3')
export const cityName = (c: { name: string; uf: string }) => `${c.name}/${c.uf}`

/** Data e hora do campo do navegador (hora do aparelho) ⇄ ISO da API. */
export const toLocal = (iso: string | null | undefined) => { if (!iso) return ''; const d = new Date(iso); return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16) }
export const fromLocal = (v: string) => (v ? new Date(v).toISOString() : null)
