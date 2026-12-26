import { useEffect, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { ChevronLeft, ChevronRight } from 'lucide-react'
import { api } from '@/services/api'
import { addDays, longDay, shortDay, today, weekDay } from '@/services/format'
import { ErrorNote, Spinner } from './Ui'

export interface Slot { date: string; time: string }
interface Answer { data: Record<string, string[]>; meta: { timezone: string; calendar_ok: boolean | null; max_days?: number; needs_confirmation?: boolean } }
const SPAN = 7

/** Dias e horários livres. `path(from, days)` monta o endereço da API; quem decide se o horário vale é o servidor, no envio. */
export function SlotPicker({ id, path, value, onChange, tz }: { id: string; path: (from: string, days: number) => string; value: Slot | null; onChange: (s: Slot | null) => void; tz?: string }) {
  const start = today(tz)
  const [from, setFrom] = useState(start)
  const [day, setDay] = useState<string | null>(null)
  const [jumped, setJumped] = useState(false)
  const q = useQuery({ queryKey: ['slots', id, from], queryFn: () => api<Answer>(path(from, SPAN)), staleTime: 20_000, gcTime: 60_000 })
  const days = Array.from({ length: SPAN }, (_, i) => addDays(from, i))
  const data = q.data?.data
  const free = data ? days.find((d) => data[d]?.length) : undefined
  const last = addDays(start, q.data?.meta.max_days ?? 180)
  const current = day && days.includes(day) ? day : free ?? null
  const move = (n: number) => { setJumped(true); setDay(null); setFrom(addDays(from, n * SPAN)) }
  // Semana cheia ou fechada: anda sozinho até achar vaga, uma semana por vez, sem passar do limite da oficina
  useEffect(() => { if (data && !free && !jumped && addDays(from, SPAN) <= last && addDays(start, 28) > from) setFrom(addDays(from, SPAN)) }, [data, free, jumped, from, last, start])
  return (
    <div>
      <div className="-mx-2 flex items-center sm:mx-0 sm:gap-2">
        <button type="button" aria-label="Semana anterior" disabled={from <= start} onClick={() => move(-1)} className="grid size-10 shrink-0 place-items-center rounded-full hover:bg-black/5 disabled:opacity-30"><ChevronLeft /></button>
        <ul className="no-bar grid min-w-0 flex-1 grid-cols-7 gap-1 sm:gap-2">{days.map((d) => { const n = data?.[d]?.length ?? 0; const on = d === current; return (
          <li key={d}><button type="button" disabled={!n} aria-pressed={on} aria-label={`${longDay(d)}${data ? (n ? `, ${n} horários` : ', sem horário') : ''}`} onClick={() => { setDay(d); onChange(null) }} className={`flex min-h-16 w-full flex-col items-center justify-center rounded-xl text-sm ${on ? 'bg-ink text-paper' : n ? 'bg-white ring-1 ring-black/10 hover:ring-ink' : 'text-muted/60'}`}><span className="text-xs">{weekDay(d)}</span><b className="text-base tabular-nums sm:hidden">{Number(d.slice(8))}</b><b className="tabular-nums max-sm:hidden">{shortDay(d).slice(0, 5)}</b></button></li>
        ) })}</ul>
        <button type="button" aria-label="Próxima semana" disabled={addDays(from, SPAN) > last} onClick={() => move(1)} className="grid size-10 shrink-0 place-items-center rounded-full hover:bg-black/5 disabled:opacity-30"><ChevronRight /></button>
      </div>
      <div className="mt-4 min-h-24" aria-live="polite">
        {q.isLoading ? <Spinner label="Vendo os horários…" /> : q.error ? <ErrorNote error={q.error} /> : !current ? <p className="py-6 text-center text-sm text-muted">Sem horário livre nesta semana. Veja a próxima.</p> : <>
          <p className="mb-2 text-sm font-bold first-letter:uppercase">{longDay(current)}</p>
          <ul className="grid grid-cols-4 gap-2 sm:grid-cols-6">{data![current]!.map((t) => { const on = value?.date === current && value.time === t; return <li key={t}><button type="button" aria-pressed={on} onClick={() => onChange({ date: current, time: t })} className={`min-h-11 w-full rounded-xl font-bold tabular-nums ${on ? 'bg-brand ring-2 ring-ink' : 'bg-white ring-1 ring-black/10 hover:ring-ink'}`}>{t}</button></li> })}</ul>
          {q.data && q.data.meta.calendar_ok === false && <p className="mt-3 text-sm text-muted">Não conseguimos conferir a agenda externa da oficina agora. A oficina confirma o horário com você.</p>}</>}
      </div>
    </div>
  )
}
