import { Plus, X } from 'lucide-react'
import { DAYS } from '@/services/format'
import type { Week } from '@/services/types'

/** Horário da semana, até três turnos por dia. */
export function WeekEditor({ value: w, onChange }: { value: Week; onChange: (w: Week) => void }) {
  const set = (k: string, r: [string, string][]) => onChange({ ...w, [k]: r })
  const last = DAYS.map(([k]) => w[k]).find((r) => r?.length)
  return (
    <ul className="divide-y divide-line">{DAYS.map(([k, l]) => { const r = w[k] ?? []; return (
      <li key={k} className="flex flex-wrap items-center gap-x-4 gap-y-2 py-3"><label className="flex min-h-10 w-32 items-center gap-2 font-bold"><input type="checkbox" checked={r.length > 0} onChange={(e) => set(k, e.target.checked ? (last ?? [['08:00', '18:00']]) : [])} className="size-5 accent-ink" />{l}</label>
        {!r.length ? <span className="text-sm text-muted">Fechado</span> : <div className="space-y-2">{r.map(([a, b], i) => <div key={i} className="flex items-center gap-2"><input type="time" required aria-label={`${l}, abre`} value={a} onChange={(e) => set(k, r.map((y, j) => (j === i ? [e.target.value, y[1]] : y)))} className="field w-auto px-2" />às<input type="time" required aria-label={`${l}, fecha`} value={b === '24:00' ? '00:00' : b} onChange={(e) => set(k, r.map((y, j) => (j === i ? [y[0], e.target.value === '00:00' ? '24:00' : e.target.value] : y)))} className="field w-auto px-2" />{r.length > 1 && <button type="button" aria-label="Tirar turno" onClick={() => set(k, r.filter((_, j) => j !== i))} className="grid size-10 place-items-center"><X className="size-4" /></button>}</div>)}</div>}
        {r.length > 0 && r.length < 3 && <button type="button" onClick={() => set(k, [...r, [r[r.length - 1]![1] < '19:00' ? '19:00' : '22:00', '23:00']])} className="inline-flex min-h-10 items-center gap-1 text-sm font-semibold underline"><Plus className="size-4" aria-hidden />outro turno</button>}</li>
    ) })}</ul>
  )
}
