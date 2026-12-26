import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link } from 'react-router'
import { Trash2 } from 'lucide-react'
import { api } from '@/services/api'
import { useCatalog } from '@/services/catalog'
import { duration, shortDay, today } from '@/services/format'
import type { Managed, Resource, Rules } from '@/services/types'
import { ErrorNote, Field } from '@/components/Ui'
import { WeekEditor } from '@/components/WeekEditor'
import { base, Check, Group, SaveBar, useSaved } from './shared'

export function AgendaSetup({ w }: { w: Managed }) {
  return <div className="space-y-5"><RulesForm key={w.id} w={w} /><Resources w={w} /><Blocks w={w} /></div>
}

function RulesForm({ w }: { w: Managed }) {
  const saved = useSaved(w.id)
  const [on, setOn] = useState(w.booking_enabled); const [r, setR] = useState<Rules>(w.rules); const [dirty, setDirty] = useState(false)
  const set = (v: Partial<Rules>) => { setR((x) => ({ ...x, ...v })); setDirty(true) }
  const save = useMutation({ mutationFn: () => api<{ data: { booking_enabled: boolean; rules: Rules } }>(`${base(w.id)}/agenda/regras`, { method: 'PUT', body: { enabled: on, rules: r } }), onSuccess: (x) => { setR(x.data.rules); setDirty(false); saved() } })
  const pick = (k: 'step_min' | 'buffer_min' | 'min_notice_hours' | 'max_days' | 'cancel_hours', options: [number, string][]) => <select value={r[k]} onChange={(e) => set({ [k]: Number(e.target.value) })} className="field">{(options.some(([v]) => v === r[k]) ? options : [...options, [r[k], String(r[k])] as [number, string]]).map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select>
  const bookable = w.services.some((s) => s.bookable && s.active)
  return (
    <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="space-y-5">
      <Group title="Agendamento pelo site">
        <div className="sm:col-span-2"><Check checked={on} onChange={(v) => { setOn(v); setDirty(true) }}>Receber agendamentos pelo site</Check>{!bookable && <p className="mt-1 text-sm text-muted">Antes de ligar, marque pelo menos um serviço como agendável em <Link to="?aba=servicos" className="font-semibold underline">Serviços</Link>.</p>}
          <Check checked={r.auto_confirm} onChange={(auto_confirm) => set({ auto_confirm })}>Confirmar sozinho quando o horário estiver livre</Check><p className="text-sm text-muted">Desligado, cada pedido espera a sua confirmação e segura o horário enquanto isso.</p></div>
        <Field label="Veículos ao mesmo tempo" hint="Quantos atendimentos cabem no mesmo horário."><input type="number" required min={1} max={50} value={r.capacity} onChange={(e) => set({ capacity: Number(e.target.value) })} className="field" /></Field>
        <Field label="Limite por dia" hint="Vazio: sem limite."><input type="number" min={1} max={200} value={r.daily_limit ?? ''} onChange={(e) => set({ daily_limit: e.target.value ? Number(e.target.value) : null })} className="field" /></Field>
        <Field label="Oferecer horários a cada">{pick('step_min', [15, 30, 60, 120].map((n) => [n, duration(n)]))}</Field>
        <Field label="Intervalo entre atendimentos">{pick('buffer_min', [[0, 'Sem intervalo'], ...[10, 15, 30, 45, 60].map((n) => [n, duration(n)] as [number, string])])}</Field>
        <Field label="Antecedência mínima">{pick('min_notice_hours', [[0, 'Na hora'], [2, '2 horas'], [4, '4 horas'], [12, '12 horas'], [24, '1 dia'], [48, '2 dias'], [72, '3 dias']])}</Field>
        <Field label="Agenda aberta para os próximos">{pick('max_days', [[7, '7 dias'], [14, '14 dias'], [30, '30 dias'], [60, '60 dias'], [90, '90 dias'], [180, '180 dias']])}</Field>
        <Field label="Cliente cancela ou muda pelo site até">{pick('cancel_hours', [[0, 'A hora marcada'], [2, '2 horas antes'], [6, '6 horas antes'], [12, '12 horas antes'], [24, '1 dia antes'], [48, '2 dias antes']])}</Field>
        <div className="sm:col-span-2"><Check checked={!!r.lunch} onChange={(v) => set({ lunch: v ? ['12:00', '13:00'] : null })}>Parar para o almoço</Check>{r.lunch && <div className="mt-1 flex items-center gap-2"><input type="time" required aria-label="Almoço, começo" value={r.lunch[0]} onChange={(e) => set({ lunch: [e.target.value, r.lunch![1]] })} className="field w-auto" />às<input type="time" required aria-label="Almoço, fim" value={r.lunch[1]} onChange={(e) => set({ lunch: [r.lunch![0], e.target.value] })} className="field w-auto" /></div>}</div>
        <div className="sm:col-span-2"><Check checked={!!r.week} onChange={(v) => set({ week: v ? { ...(w.hours ?? {}) } : null })}>Agendar em horário diferente do funcionamento</Check>{r.week && <WeekEditor value={r.week} onChange={(week) => set({ week })} />}</div>
      </Group>
      <SaveBar busy={save.isPending} ok={save.isSuccess} error={save.error} dirty={dirty} />
    </form>
  )
}

function Resources({ w }: { w: Managed }) {
  const saved = useSaved(w.id); const kinds = Object.entries(useCatalog()?.resource_kinds ?? {})
  const [kind, setKind] = useState('lift'); const [name, setName] = useState('')
  const u = `${base(w.id)}/agenda/recursos`
  const act = useMutation({ mutationFn: (v: { method: string; id?: number; body?: Partial<Resource> }) => api(`${u}${v.id ? `/${v.id}` : ''}`, { method: v.method, body: v.body }), onSuccess: (_, v) => { saved(); if (v.method === 'POST') setName('') } })
  return (
    <section className="surface p-5"><h2 className="display text-xl">Mecânicos, elevadores e boxes</h2><p className="mt-1 max-w-prose text-sm text-muted">Opcional. Cadastre se um serviço depende de algo que pode estar ocupado. Depois, em Serviços, diga o que cada um ocupa: com um elevador só, dois alinhamentos nunca caem no mesmo horário.</p>
      <ul className="mt-3 divide-y divide-line">{w.resources.map((x) => <li key={x.id} className="flex flex-wrap items-center gap-3 py-2"><span className={`min-w-0 flex-1 ${x.active ? '' : 'text-muted line-through'}`}><b>{x.name}</b> <span className="text-sm text-muted">{kinds.find(([k]) => k === x.kind)?.[1]}</span></span><button type="button" disabled={act.isPending} onClick={() => act.mutate({ method: 'PUT', id: x.id, body: { kind: x.kind, name: x.name, active: !x.active } })} className="btn-line btn-sm">{x.active ? 'Desativar' : 'Ativar'}</button><button type="button" aria-label={`Apagar ${x.name}`} disabled={act.isPending} onClick={() => window.confirm(`Apagar ${x.name}?`) && act.mutate({ method: 'DELETE', id: x.id })} className="grid size-10 place-items-center rounded-lg hover:bg-black/5"><Trash2 className="size-4" /></button></li>)}</ul>
      {act.error && <div className="mt-2"><ErrorNote error={act.error} /></div>}
      <form onSubmit={(e) => { e.preventDefault(); act.mutate({ method: 'POST', body: { kind, name } }) }} className="mt-3 grid gap-3 sm:grid-cols-[12rem_1fr_auto] sm:items-end"><Field label="Tipo"><select value={kind} onChange={(e) => setKind(e.target.value)} className="field">{kinds.map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field><Field label="Nome"><input required maxLength={60} value={name} onChange={(e) => setName(e.target.value)} placeholder="Elevador 1" className="field" /></Field><button disabled={act.isPending} className="btn-dark">Adicionar</button></form>
    </section>
  )
}

interface Block { id: number; kind: string; kind_label: string; reason: string | null; resource: string | null; starts: string; ends: string }
function Blocks({ w }: { w: Managed }) {
  const qc = useQueryClient(); const kinds = Object.entries(useCatalog()?.block_kinds ?? {})
  const key = ['blocks', w.id], u = `${base(w.id)}/agenda/bloqueios`
  const q = useQuery({ queryKey: key, queryFn: () => api<{ data: Block[] }>(u) })
  const t = today(w.timezone)
  const [f, setF] = useState({ kind: 'dayoff', reason: '', resource_id: '', d1: t, h1: '00:00', d2: t, h2: '23:59' })
  const done = (r: { data: Block[] }) => { qc.setQueryData(key, r); void qc.invalidateQueries({ queryKey: ['slots'] }) }
  const add = useMutation({ mutationFn: () => api<{ data: Block[]; meta: { bookings_inside: number } }>(u, { method: 'POST', body: { kind: f.kind, reason: f.reason || null, resource_id: Number(f.resource_id) || null, starts: `${f.d1}T${f.h1}`, ends: `${f.d2}T${f.h2}` } }), onSuccess: done })
  const del = useMutation({ mutationFn: (id: number) => api<{ data: Block[] }>(`${u}/${id}`, { method: 'DELETE' }), onSuccess: done })
  const inside = add.data?.meta.bookings_inside
  const at = (s: string) => `${shortDay(s)} ${s.slice(11)}`
  return (
    <section className="surface p-5"><h2 className="display text-xl">Folgas, feriados, férias e bloqueios</h2>
      <ul className="mt-3 divide-y divide-line">{q.data?.data.map((b) => <li key={b.id} className="flex items-center gap-3 py-2"><span className="min-w-0 flex-1"><b>{b.kind_label}</b>{b.reason && `: ${b.reason}`} <span className="block text-sm text-muted">{at(b.starts)} até {at(b.ends)}{b.resource && ` · só ${b.resource}`}</span></span><button type="button" aria-label="Tirar bloqueio" disabled={del.isPending} onClick={() => del.mutate(b.id)} className="grid size-10 place-items-center rounded-lg hover:bg-black/5"><Trash2 className="size-4" /></button></li>)}</ul>
      {q.data && !q.data.data.length && <p className="text-sm text-muted">Nenhum bloqueio de hoje em diante.</p>}
      {(q.error ?? add.error ?? del.error) && <div className="mt-2"><ErrorNote error={q.error ?? add.error ?? del.error} /></div>}
      {!!inside && <p role="status" className="mt-2 rounded-xl bg-brand p-3 text-sm font-semibold">Bloqueado. Já existem {inside} agendamentos nesse período: eles continuam valendo até você remarcar ou cancelar.</p>}
      <form onSubmit={(e) => { e.preventDefault(); add.mutate() }} className="mt-4 grid gap-3 sm:grid-cols-2">
        <Field label="Tipo"><select value={f.kind} onChange={(e) => setF({ ...f, kind: e.target.value })} className="field">{kinds.map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field>
        <Field label="Vale para"><select value={f.resource_id} onChange={(e) => setF({ ...f, resource_id: e.target.value })} className="field"><option value="">A oficina toda</option>{w.resources.map((r) => <option key={r.id} value={r.id}>Só {r.name}</option>)}</select></Field>
        <Field label="De"><span className="flex gap-2"><input type="date" required min={t} value={f.d1} onChange={(e) => setF({ ...f, d1: e.target.value, d2: f.d2 < e.target.value ? e.target.value : f.d2 })} className="field min-w-0" /><input type="time" required aria-label="Hora de começo" value={f.h1} onChange={(e) => setF({ ...f, h1: e.target.value })} className="field w-28 px-2" /></span></Field>
        <Field label="Até"><span className="flex gap-2"><input type="date" required min={f.d1} value={f.d2} onChange={(e) => setF({ ...f, d2: e.target.value })} className="field min-w-0" /><input type="time" required aria-label="Hora de fim" value={f.h2} onChange={(e) => setF({ ...f, h2: e.target.value })} className="field w-28 px-2" /></span></Field>
        <Field label="Motivo" hint="Opcional. Só a equipe vê."><input maxLength={120} value={f.reason} onChange={(e) => setF({ ...f, reason: e.target.value })} className="field" /></Field>
        <div className="self-end"><button disabled={add.isPending} className="btn-dark w-full">Bloquear</button></div>
      </form>
    </section>
  )
}
