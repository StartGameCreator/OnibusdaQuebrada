/** Todos os horários saem no fuso da TV (configurado no painel), não no do aparelho. */
export const time = (iso: string, tz: string) => new Date(iso).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit', timeZone: tz })
export const dayOf = (iso: string, tz: string) => new Intl.DateTimeFormat('en-CA', { timeZone: tz, year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date(iso))

// Dias "AAAA-MM-DD": ao meio-dia UTC, nenhuma conta muda o dia
const noon = (d: string) => new Date(`${d}T12:00:00Z`)
export const addDays = (d: string, n: number) => new Date(noon(d).getTime() + n * 86_400_000).toISOString().slice(0, 10)
export const longDay = (d: string) => noon(d).toLocaleDateString('pt-BR', { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'UTC' })
export const shortDay = (d: string) => noon(d).toLocaleDateString('pt-BR', { weekday: 'short', day: '2-digit', month: '2-digit', timeZone: 'UTC' }).replace('.', '')
export const date = (iso: string, tz: string) => new Date(iso).toLocaleDateString('pt-BR', { day: 'numeric', month: 'long', year: 'numeric', timeZone: tz })

/** "hoje às 20:00", "amanhã às 9:30", "sáb, 10/01 às 20:00" */
export function when(iso: string, tz: string, now = new Date()) {
  const d = dayOf(iso, tz), today = dayOf(now.toISOString(), tz)
  return `${d === today ? 'hoje' : d === addDays(today, 1) ? 'amanhã' : shortDay(d)} às ${time(iso, tz)}`
}

/** 754 → "12:34"; 3754 → "1:02:34" */
export function clock(s: number) {
  const t = Math.max(0, Math.floor(s)), h = Math.floor(t / 3600), m = Math.floor((t % 3600) / 60), ss = String(t % 60).padStart(2, '0')
  return h ? `${h}:${String(m).padStart(2, '0')}:${ss}` : `${m}:${ss}`
}
/** Duração para ler: "12 min", "1 h 5 min" */
export function length(s: number) {
  const m = Math.max(1, Math.round(s / 60))
  return m < 60 ? `${m} min` : `${Math.floor(m / 60)} h${m % 60 ? ` ${m % 60} min` : ''}`
}
export const plural = (n: number, a: string, b: string) => `${n.toLocaleString('pt-BR')} ${n === 1 ? a : b}`
