import { useEffect, useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Trash2 } from 'lucide-react'
import { api, ApiError } from '@/services/api'
import { Empty } from '@/components/States'

interface LineRow { id: number; code: string; variants: Array<{ id: number; origin: string; destination: string }> }
interface Calendar { id: number; code: string; name: string }
interface ScheduleRow { id: number; departure_time: string; service_calendar_id: number; source: string; validation_status: string }
interface HolidayRow { id: number; date: string; name: string; scope: string; source: string | null }

/** Grade de horários por sentido e calendário + feriados. */
export function SchedulesAdminPage() {
  return (
    <div className="space-y-6">
      <h1 className="text-2xl font-extrabold">Horários e feriados</h1>
      <ScheduleEditor />
      <Holidays />
    </div>
  )
}

function ScheduleEditor() {
  const qc = useQueryClient()
  const lines = useQuery({ queryKey: ['admin', 'lines', 'all'], queryFn: () => api<{ data: LineRow[] }>('/admin/lines?per_page=3000') })
  const calendars = useQuery({ queryKey: ['admin', 'calendars'], queryFn: () => api<{ data: Calendar[] }>('/admin/calendars') })
  const [variantId, setVariantId] = useState('')
  const [calendarId, setCalendarId] = useState('')
  const [text, setText] = useState('')
  const [source, setSource] = useState('')

  const current = useQuery({
    queryKey: ['admin', 'schedules', variantId],
    enabled: !!variantId,
    queryFn: () => api<{ data: ScheduleRow[] }>(`/admin/variants/${variantId}/schedules`),
  })
  useEffect(() => {
    if (!current.data || !calendarId) return
    const rows = current.data.data.filter((s) => String(s.service_calendar_id) === calendarId)
    setText(rows.map((s) => s.departure_time.slice(0, 5)).join(' '))
    if (rows[0]) setSource(rows[0].source)
  }, [current.data, calendarId])

  // Aceita "05:10 05:40, 6:15" — normaliza para HH:MM, ordena e remove repetidos
  const parsed: string[] = [...new Set<string>((text.match(/\b\d{1,2}:\d{2}\b/g) ?? []).map((t: string) => t.padStart(5, '0')))].filter((t) => Number(t.slice(0, 2)) < 24).sort()

  const save = useMutation({
    mutationFn: () => api(`/admin/variants/${variantId}/schedules`, { method: 'PUT', body: { service_calendar_id: Number(calendarId), departures: parsed, source } }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['admin', 'schedules', variantId] }),
  })
  const submit = (e: FormEvent) => { e.preventDefault(); save.mutate() }

  return (
    <form onSubmit={submit} className="surface space-y-3 p-4">
      <h2 className="font-bold">Grade de horários</h2>
      <div className="grid gap-2 sm:grid-cols-2">
        <select className="field" required value={variantId} onChange={(e) => setVariantId(e.target.value)}>
          <option value="">Linha e sentido</option>
          {lines.data?.data.flatMap((l) => l.variants.map((v) => <option key={v.id} value={v.id}>{l.code} · {v.origin} → {v.destination}</option>))}
        </select>
        <select className="field" required value={calendarId} onChange={(e) => setCalendarId(e.target.value)}>
          <option value="">Calendário</option>
          {calendars.data?.data.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
        </select>
      </div>
      <label className="block"><span className="label">Partidas (HH:MM separadas por espaço, vírgula ou linha)</span>
        <textarea className="field min-h-32 py-3 font-mono" value={text} onChange={(e) => setText(e.target.value)} placeholder="05:10 05:40 06:10 …" />
      </label>
      <p className="text-xs text-neutral-500">{parsed.length} horário(s) reconhecido(s){parsed.length ? `: ${parsed.slice(0, 8).join(' · ')}${parsed.length > 8 ? '…' : ''}` : ''}</p>
      <input className="field" required placeholder="Fonte oficial (ex.: Quadro de horários SEMOB-DF de 01/12/2026)" value={source} onChange={(e) => setSource(e.target.value)} />
      {save.error && <p role="alert" className="text-sm text-alert">{(save.error as ApiError).message}</p>}
      {save.isSuccess && <p role="status" className="text-sm text-live">Grade salva — aguardando validação.</p>}
      <button className="btn-primary w-full" disabled={!variantId || !calendarId || save.isPending}>Salvar grade (substitui a deste calendário)</button>
    </form>
  )
}

function Holidays() {
  const qc = useQueryClient()
  const [year, setYear] = useState(new Date().getFullYear())
  const list = useQuery({ queryKey: ['admin', 'holidays', year], queryFn: () => api<{ data: HolidayRow[] }>(`/admin/holidays?year=${year}`) })
  const [form, setForm] = useState({ date: '', name: '', scope: 'state', source: '' })
  const add = useMutation({
    mutationFn: () => api('/admin/holidays', { method: 'POST', body: form }),
    onSuccess: () => { setForm({ ...form, date: '', name: '' }); qc.invalidateQueries({ queryKey: ['admin', 'holidays'] }) },
  })
  const remove = useMutation({
    mutationFn: (id: number) => api(`/admin/holidays/${id}`, { method: 'DELETE' }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['admin', 'holidays'] }),
  })

  return (
    <section className="surface space-y-3 p-4">
      <div className="flex items-center justify-between">
        <h2 className="font-bold">Feriados</h2>
        <select className="field w-auto min-h-10" value={year} onChange={(e) => setYear(Number(e.target.value))}>
          {[year - 1, year, year + 1].map((y) => <option key={y}>{y}</option>)}
        </select>
      </div>
      <p className="text-xs text-neutral-500">Em feriado, as "próximas partidas" usam o calendário de feriados (ou o de domingo, se não houver). Os nacionais de data fixa já vêm cadastrados; inclua móveis, distritais e municipais a partir de fonte oficial.</p>
      <form onSubmit={(e) => { e.preventDefault(); add.mutate() }} className="grid gap-2 sm:grid-cols-5">
        <input type="date" className="field" required value={form.date} onChange={(e) => setForm({ ...form, date: e.target.value })} />
        <input className="field sm:col-span-2" required placeholder="Nome" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} />
        <select className="field" value={form.scope} onChange={(e) => setForm({ ...form, scope: e.target.value })}>
          <option value="national">Nacional</option><option value="state">Distrital / estadual</option>
        </select>
        <input className="field" required placeholder="Fonte (lei/decreto)" value={form.source} onChange={(e) => setForm({ ...form, source: e.target.value })} />
        <button className="btn-dark sm:col-span-5" disabled={add.isPending}>Adicionar feriado</button>
      </form>
      {add.error && <p role="alert" className="text-sm text-alert">{(add.error as ApiError).message}</p>}
      {list.data?.data.length === 0 && <Empty title="Nenhum feriado neste ano" />}
      <ul className="divide-y divide-black/5 text-sm dark:divide-white/10">
        {list.data?.data.map((h) => (
          <li key={h.id} className="flex items-center justify-between py-2">
            <span><strong>{new Date(h.date.slice(0, 10) + 'T12:00:00').toLocaleDateString('pt-BR')}</strong> · {h.name} <span className="text-xs text-neutral-500">({h.scope}{h.source ? ` · ${h.source}` : ''})</span></span>
            <button className="btn-ghost min-h-9 px-2 text-alert" onClick={() => remove.mutate(h.id)} aria-label="Remover feriado"><Trash2 size={16} /></button>
          </li>
        ))}
      </ul>
    </section>
  )
}
