import { useEffect, useRef, useState } from 'react'
import { Link, useParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { AlertTriangle, Camera, Check, ChevronLeft, ChevronRight, ExternalLink, MapPin, Navigation, PackageCheck, Pencil, Phone, Plus, Route, Truck, Users } from 'lucide-react'
import { api, apiUpload } from '@/services/api'
import { can } from '@/lib'
import { Box, Empty, ErrorNote, Field } from '@/components/Bits'
import { usePanel } from '@/pages/PanelPages'
import type { OrderV } from '@/types'
import { isoDay, PrivatePhoto, Qr, Side, when } from '@/pages/pcp/common'
import { type Crew, D_TONE, type DeliveryRow, type Job, mapsLink, toLocalInput, useLogMeta, type Vehicle } from './common'

const addDays = (s: string, n: number) => { const [y, m, d] = s.split('-').map(Number); return isoDay(new Date(y, m - 1, d + n)) }

/** Entregas e montagens (ADR-080, seção 29): agenda do dia, roteiro, veículos e equipes. */
export function PanelDeliveries() {
  const { perms } = usePanel()
  const [tab, setTab] = useState<'agenda' | 'cadastros'>('agenda')
  if (!can(perms, 'logistics.view') && !can(perms, 'logistics.execute')) return <Empty title="Seu acesso não inclui entregas e montagens." />
  return (
    <>
      <h2 className="text-xl font-black">Entregas e montagens</h2>
      {can(perms, 'logistics.manage') && <div role="tablist" className="flex flex-wrap gap-1">{([['agenda', 'Agenda e roteiro'], ['cadastros', 'Veículos e equipes']] as const).map(([t, l]) => (
        <button key={t} role="tab" aria-selected={tab === t} onClick={() => setTab(t)} className={`chip ${tab === t ? 'chip-active' : ''}`}>{l}</button>))}</div>}
      {tab === 'agenda' ? <Agenda /> : <Registry />}
    </>
  )
}

function Agenda() {
  const { id, perms } = usePanel()
  const qc = useQueryClient()
  const [date, setDate] = useState(isoDay(new Date()))
  const [open, setOpen] = useState<number | null>(null)
  const [creating, setCreating] = useState(false)
  const manage = can(perms, 'logistics.manage')
  const key = ['mc-deliveries', id, date]
  const r = useQuery({ queryKey: key, queryFn: () => api<{ data: DeliveryRow[] }>(`/marceneiro/painel/${id}/entregas?from=${date}&to=${date}`) })
  const route = useMutation({ mutationFn: (apply: boolean) => api<{ data: { order: number[]; legs_km: number[]; total_km: number; unlocated: number[]; applied: boolean } }>(`/marceneiro/painel/${id}/entregas/roteiro`, { method: 'POST', body: { date, apply } }),
    onSuccess: (x) => { if (x.data.applied) void qc.invalidateQueries({ queryKey: ['mc-deliveries', id] }) } })
  const list = r.data?.data ?? []
  const unscheduled = list.filter((x) => !x.scheduled_start)
  const day_ = list.filter((x) => x.scheduled_start)
  return (
    <>
      <div className="flex flex-wrap items-center gap-2">
        <button type="button" aria-label="Dia anterior" onClick={() => setDate(addDays(date, -1))} className="chip"><ChevronLeft size={16} /></button>
        <input type="date" value={date} onChange={(e) => e.target.value && setDate(e.target.value)} className="field w-auto" aria-label="Dia" />
        <button type="button" aria-label="Próximo dia" onClick={() => setDate(addDays(date, 1))} className="chip"><ChevronRight size={16} /></button>
        {manage && <button type="button" onClick={() => route.mutate(true)} disabled={route.isPending || day_.length < 2} className="chip" data-tour="log-route"><Route size={16} /> Montar roteiro do dia</button>}
        {manage && <button type="button" onClick={() => setCreating(true)} className="btn-primary ml-auto"><Plus size={16} /> Agendar</button>}
      </div>
      <ErrorNote error={r.error ?? route.error} />
      {route.data && <p className="text-sm">Roteiro {route.data.data.applied ? 'aplicado' : 'sugerido'}: {route.data.data.order.length} parada(s), cerca de <b>{route.data.data.total_km.toLocaleString('pt-BR')} km</b> em linha reta a partir da marcenaria
        {route.data.data.unlocated.length > 0 && <> · {route.data.data.unlocated.length} sem localização (vão para o fim)</>}. Confira no mapa antes de sair.</p>}
      {r.data && !list.length && <Empty title="Nada agendado para este dia.">{manage ? 'Agende a entrega ou a montagem a partir de um pedido pronto.' : 'Quando a gestão escalar sua equipe, o trabalho aparece aqui.'}</Empty>}
      <ul className="space-y-2">{[...day_, ...unscheduled].map((x) => <li key={x.id}><DeliveryCard x={x} onOpen={() => setOpen(x.id)} /></li>)}</ul>
      {open && <Side title="Trabalho" onClose={() => setOpen(null)} wide><JobView jobId={open} onChange={() => qc.invalidateQueries({ queryKey: ['mc-deliveries', id] })} /></Side>}
      {creating && <Side title="Agendar entrega ou montagem" onClose={() => setCreating(false)}><ScheduleForm date={date} onDone={() => { setCreating(false); void qc.invalidateQueries({ queryKey: ['mc-deliveries', id] }) }} /></Side>}
    </>
  )
}

function DeliveryCard({ x, onOpen }: { x: DeliveryRow; onOpen: () => void }) {
  return (
    <button type="button" onClick={onOpen} className="surface flex w-full min-w-0 flex-wrap items-center gap-2 p-3 text-left hover:ring-2 hover:ring-wood/40">
      {x.route_position && <span className="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-ink text-xs font-black text-paper dark:bg-brand dark:text-ink">{x.route_position}</span>}
      <div className="min-w-0 flex-1">
        <p className="truncate font-bold">{x.order?.customer ?? x.contact_name ?? '—'} <span className="text-xs font-normal opacity-70">{x.code} · {x.kind_label}</span></p>
        <p className="truncate text-xs opacity-70">{x.scheduled_start ? when(x.scheduled_start) : 'Sem horário'}{x.crew ? ` · ${x.crew}` : ''}{x.vehicle ? ` · ${x.vehicle}` : ''}{x.order?.project ? ` · ${x.order.project}` : ''}</p>
      </div>
      {!!x.open_occurrences && <span className="chip border-alert text-alert"><AlertTriangle size={14} /> {x.open_occurrences}</span>}
      <span className={`chip ${D_TONE[x.status] ?? ''}`}>{x.status_label}</span>
    </button>
  )
}

function ScheduleForm({ date, onDone }: { date: string; onDone: () => void }) {
  const { id } = usePanel()
  const meta = useLogMeta()
  const orders = useQuery({ queryKey: ['mcq-sales', id], queryFn: () => api<{ data: OrderV[] }>(`/marceneiro/painel/${id}/vendas`) })
  const [f, setF] = useState({ order_id: '', kind: 'both', start: `${date}T09:00`, end: `${date}T12:00`, crew_id: '', vehicle_id: '', driver_user_id: '', address: '', lat: '', lng: '', contact_name: '', contact_phone: '', instructions: '' })
  const [vols, setVols] = useState<string[]>(['Volume 1'])
  const save = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/entregas`, { method: 'POST', body: {
    order_id: Number(f.order_id), kind: f.kind, scheduled_start: f.start || null, scheduled_end: f.end || null, crew_id: f.crew_id ? Number(f.crew_id) : null, vehicle_id: f.vehicle_id ? Number(f.vehicle_id) : null,
    driver_user_id: f.driver_user_id ? Number(f.driver_user_id) : null, address: f.address || null, lat: f.lat ? Number(f.lat.replace(',', '.')) : null, lng: f.lng ? Number(f.lng.replace(',', '.')) : null,
    contact_name: f.contact_name || null, contact_phone: f.contact_phone || null, instructions: f.instructions || null,
    volumes: f.kind === 'installation' ? [] : vols.filter((v) => v.trim()).map((description) => ({ description })) } }), onSuccess: onDone })
  const eligible = (orders.data?.data ?? []).filter((o) => ['in_production', 'finishing', 'ready', 'in_transit', 'assembling'].includes(o.status))
  const m = meta.data?.data
  return (
    <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="space-y-3">
      <Field label="Pedido"><select required value={f.order_id} onChange={(e) => setF({ ...f, order_id: e.target.value })} className="field"><option value="">Escolha…</option>
        {eligible.map((o) => <option key={o.id} value={o.id}>{o.code} · {o.customer?.name ?? ''} · {o.status_label}</option>)}</select></Field>
      <Field label="O que vai ser feito"><select value={f.kind} onChange={(e) => setF({ ...f, kind: e.target.value })} className="field">{Object.entries(m?.kinds ?? {}).filter(([k]) => k !== 'assistance').map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field>
      <div className="grid gap-2 sm:grid-cols-2"><Field label="Início" className="min-w-0"><input type="datetime-local" value={f.start} onChange={(e) => setF({ ...f, start: e.target.value })} className="field" /></Field>
        <Field label="Fim previsto" className="min-w-0"><input type="datetime-local" value={f.end} onChange={(e) => setF({ ...f, end: e.target.value })} className="field" /></Field></div>
      <div className="grid gap-2 sm:grid-cols-3">
        <Field label="Equipe" className="min-w-0"><select value={f.crew_id} onChange={(e) => setF({ ...f, crew_id: e.target.value })} className="field"><option value="">—</option>{m?.crews.filter((c) => c.active).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select></Field>
        <Field label="Veículo" className="min-w-0"><select value={f.vehicle_id} onChange={(e) => setF({ ...f, vehicle_id: e.target.value })} className="field"><option value="">—</option>{m?.vehicles.filter((v) => v.status === 'active').map((v) => <option key={v.id} value={v.id}>{v.name}</option>)}</select></Field>
        <Field label="Motorista" className="min-w-0"><select value={f.driver_user_id} onChange={(e) => setF({ ...f, driver_user_id: e.target.value })} className="field"><option value="">—</option>{m?.people.map((p) => <option key={p.user_id} value={p.user_id}>{p.name}</option>)}</select></Field>
      </div>
      <Field label="Endereço" hint="Vazio = endereço de entrega do pedido."><input value={f.address} maxLength={300} onChange={(e) => setF({ ...f, address: e.target.value })} className="field" /></Field>
      <div className="grid grid-cols-2 gap-2"><Field label="Latitude" className="min-w-0" hint="Para o roteiro."><input inputMode="decimal" value={f.lat} onChange={(e) => setF({ ...f, lat: e.target.value })} className="field" /></Field>
        <Field label="Longitude" className="min-w-0"><input inputMode="decimal" value={f.lng} onChange={(e) => setF({ ...f, lng: e.target.value })} className="field" /></Field></div>
      <div className="grid gap-2 sm:grid-cols-2"><Field label="Contato no local" className="min-w-0"><input value={f.contact_name} maxLength={120} onChange={(e) => setF({ ...f, contact_name: e.target.value })} className="field" placeholder="Vazio = cliente do pedido" /></Field>
        <Field label="Telefone" className="min-w-0"><input value={f.contact_phone} maxLength={30} inputMode="tel" onChange={(e) => setF({ ...f, contact_phone: e.target.value })} className="field" /></Field></div>
      <Field label="Instruções para a equipe"><textarea value={f.instructions} maxLength={2000} rows={3} onChange={(e) => setF({ ...f, instructions: e.target.value })} className="field py-2" placeholder="Portaria, elevador de serviço, horário do condomínio…" /></Field>
      {f.kind !== 'installation' && <Field label="Volumes (cada um ganha etiqueta VOL-)">
        <ul className="space-y-1">{vols.map((v, i) => <li key={i} className="flex gap-1"><input value={v} maxLength={160} onChange={(e) => setVols(vols.map((x, j) => (j === i ? e.target.value : x)))} className="field" />
          <button type="button" onClick={() => setVols(vols.filter((_, j) => j !== i))} className="chip" aria-label="Remover volume">×</button></li>)}</ul>
        <button type="button" onClick={() => setVols([...vols, `Volume ${vols.length + 1}`])} className="chip mt-1"><Plus size={14} /> Volume</button></Field>}
      <ErrorNote error={save.error} />
      <button disabled={save.isPending || !f.order_id} className="btn-primary w-full">Agendar</button>
    </form>
  )
}

// ------------------------------------------------------------------ trabalho (painel e celular do montador)

const ACTIONS: Record<string, [string, string][]> = { scheduled: [['load', 'Iniciar carregamento'], ['arrive', 'Cheguei no local']], loading: [['depart', 'Saí para a entrega']], in_transit: [['arrive', 'Cheguei no local']], on_site: [] }

export function JobView({ jobId, onChange }: { jobId: number; onChange?: () => void }) {
  const { id } = usePanel()
  const qc = useQueryClient()
  const meta = useLogMeta()
  const key = ['mc-job', id, jobId]
  const r = useQuery({ queryKey: key, queryFn: () => api<{ data: Job }>(`/marceneiro/painel/${id}/entregas/${jobId}`) })
  const refresh = () => { void qc.invalidateQueries({ queryKey: key }); onChange?.() }
  const act = useMutation({ mutationFn: ({ a, body }: { a: string; body?: object }) => api<{ data: { status: string; warning: string | null } }>(`/marceneiro/painel/${id}/entregas/${jobId}/${a}`, { method: 'POST', body: body ?? {} }), onSuccess: refresh })
  const check = useMutation({ mutationFn: (b: { which: string; index: number; done: boolean }) => api(`/marceneiro/painel/${id}/entregas/${jobId}/checklist`, { method: 'PUT', body: b }), onSuccess: refresh })
  const [scan, setScan] = useState('')
  const read = useMutation({ mutationFn: (code: string) => api<{ data: { code: string; remaining: number } }>(`/marceneiro/painel/${id}/entregas/${jobId}/volumes/ler`, { method: 'POST', body: { code } }), onSuccess: () => { setScan(''); refresh() } })
  const [fail, setFail] = useState('')
  const [editing, setEditing] = useState(false)
  if (!r.data) return <ErrorNote error={r.error} />
  const j = r.data.data
  const open = !['completed', 'failed', 'cancelled'].includes(j.status)
  const nav = mapsLink(j)
  return (
    <div className="space-y-3">
      <div className="flex flex-wrap items-center gap-2"><b className="text-lg">{j.code}</b><span className="chip">{j.kind_label}</span><span className={`chip ${D_TONE[j.status] ?? ''}`}>{j.status_label}</span>
        {j.can_manage && open && <button type="button" onClick={() => setEditing(!editing)} className="chip ml-auto"><Pencil size={14} /> Editar</button>}</div>
      {editing && <EditSchedule j={j} onDone={() => { setEditing(false); refresh() }} />}
      <Box className="space-y-1 text-sm">
        <p className="font-bold">{j.order?.customer ?? j.contact_name}{j.order && <span className="font-normal opacity-70"> · pedido {j.order.code}</span>}</p>
        {j.scheduled_start && <p>{when(j.scheduled_start)}{j.scheduled_end ? ` até ${when(j.scheduled_end)}` : ''}</p>}
        {j.address && <p className="flex items-start gap-1"><MapPin size={16} className="mt-0.5 shrink-0" /> <span className="min-w-0 break-words">{j.address}</span></p>}
        <div className="flex flex-wrap gap-2 pt-1">{nav && <a href={nav} target="_blank" rel="noreferrer" className="chip"><Navigation size={14} /> Abrir rota no mapa</a>}
          {j.contact_phone && <a href={`tel:${j.contact_phone.replace(/[^\d+]/g, '')}`} className="chip"><Phone size={14} /> {j.contact_name ?? 'Ligar'}</a>}
          {j.project && <Link to={`/painel/${id}/projetos/${j.project.id}`} className="chip"><ExternalLink size={14} /> Projeto 3D</Link>}</div>
        {(j.crew || j.vehicle || j.driver) && <p className="text-xs opacity-70">{[j.crew, j.vehicle, j.driver && `Motorista ${j.driver}`].filter(Boolean).join(' · ')}</p>}
        {j.instructions && <p className="whitespace-pre-line rounded-lg bg-amber-500/10 p-2">{j.instructions}</p>}
      </Box>
      {act.data?.data.warning && <p className="rounded-lg border border-amber-500 p-2 text-sm text-amber-700 dark:text-amber-300">{act.data.data.warning}</p>}
      <ErrorNote error={act.error ?? check.error ?? read.error} />
      {open && <div className="flex flex-wrap gap-2">{(ACTIONS[j.status] ?? []).map(([a, l]) => <button key={a} type="button" disabled={act.isPending} onClick={() => act.mutate({ a })} className="btn-primary">{l}</button>)}</div>}

      {j.loading_checklist.length > 0 && <Checklist title="Carregamento" items={j.loading_checklist} disabled={!open || !['scheduled', 'loading'].includes(j.status)} onToggle={(i, done) => check.mutate({ which: 'loading', index: i, done })} />}
      {j.volumes.length > 0 && <Box>
        <h3 className="flex items-center gap-2 font-black"><PackageCheck size={18} /> Volumes</h3>
        <ul className="mt-2 space-y-1 text-sm">{j.volumes.map((v) => <li key={v.code} className="flex items-center gap-2"><Qr text={`mc:vol:${v.code}`} size="12mm" />
          <span className="min-w-0 flex-1 truncate"><b>{v.code}</b> {v.description}{v.pieces ? ` · ${v.pieces} peça(s)` : ''}</span>
          <span className={`chip ${v.delivered ? 'border-ok text-ok' : v.loaded ? 'border-sky-500 text-sky-700 dark:text-sky-300' : ''}`}>{v.delivered ? 'Entregue' : v.loaded ? 'Carregado' : 'Falta'}</span></li>)}</ul>
        {open && <form onSubmit={(e) => { e.preventDefault(); if (scan.trim()) read.mutate(scan.trim().replace(/^mc:vol:/i, '')) }} className="mt-2 flex gap-1">
          <input value={scan} onChange={(e) => setScan(e.target.value)} placeholder="Leia a etiqueta (leitor ou digite VOL-…)" className="field" aria-label="Código do volume" /><button className="chip">Conferir</button></form>}
      </Box>}
      {j.tools_checklist.length > 0 && <Checklist title="Ferramentas" items={j.tools_checklist} disabled={!open} onToggle={(i, done) => check.mutate({ which: 'tools', index: i, done })} />}
      {(j.manual?.steps?.length ?? 0) > 0 && <details className="surface p-4"><summary className="cursor-pointer font-black">Manual de montagem ({j.manual!.steps!.length} etapas)</summary>
        {j.manual?.safety?.length ? <ul className="mt-2 list-disc pl-5 text-xs text-alert">{j.manual.safety.map((s) => <li key={s}>{s}</li>)}</ul> : null}
        <ol className="mt-2 space-y-2 text-sm">{j.manual!.steps!.map((s) => <li key={s.number} className="rounded-lg border border-black/10 p-2 dark:border-white/10"><b>{s.number}. {s.title}</b> <span className="text-xs opacity-70">{s.module_label}</span>
          <p>{s.description}</p>{s.hardware.length > 0 && <p className="text-xs opacity-80">Ferragens: {s.hardware.map((h) => `${h.quantity}× ${h.name}`).join(', ')}</p>}</li>)}</ol></details>}
      {j.hardware.length > 0 && <details className="surface p-4"><summary className="cursor-pointer font-black">Ferragens ({j.hardware.length})</summary>
        <ul className="mt-2 text-sm">{j.hardware.map((h) => <li key={h.name}>{h.quantity}× {h.name}</li>)}</ul></details>}
      {j.pieces.length > 0 && <details className="surface p-4"><summary className="cursor-pointer font-black">Peças ({j.pieces.length})</summary>
        <ul className="mt-2 space-y-0.5 text-sm">{j.pieces.map((p) => <li key={p.uid} className="flex gap-2"><b className="tabular-nums">{p.uid}</b><span className="min-w-0 truncate">{p.name} {p.length_mm}×{p.width_mm}{p.thickness_mm ? `×${p.thickness_mm}` : ''}</span></li>)}</ul></details>}

      <Occurrences j={j} kinds={meta.data?.data.occurrence_kinds ?? {}} open={open} onChange={refresh} />
      <Photos j={j} open={open} onChange={refresh} />
      {j.status === 'on_site' && <CompleteForm jobId={jobId} onDone={refresh} pending={j.occurrences.filter((o) => o.status === 'open').length} />}
      {j.completion_term && <Box><h3 className="font-black">Termo de conclusão</h3><p className="mt-1 whitespace-pre-line text-sm">{j.completion_term}</p>
        <p className="mt-2 break-all text-xs opacity-70">Código de conferência: {j.completion_hash}</p>{j.customer_comment && <p className="mt-1 text-sm italic">“{j.customer_comment}”</p>}</Box>}
      {j.failure_reason && <p className="text-sm text-alert">Motivo: {j.failure_reason}</p>}
      {open && <details className="text-sm"><summary className="cursor-pointer opacity-80">Não deu certo?</summary>
        <div className="mt-2 flex gap-1"><input value={fail} onChange={(e) => setFail(e.target.value)} maxLength={300} placeholder="Motivo (cliente ausente, acesso…)" className="field" />
          <button type="button" disabled={!fail.trim()} onClick={() => act.mutate({ a: 'fail', body: { reason: fail } })} className="chip border-alert text-alert">Registrar falha</button>
          {j.can_manage && ['scheduled', 'loading'].includes(j.status) && <button type="button" disabled={!fail.trim()} onClick={() => act.mutate({ a: 'cancel', body: { reason: fail } })} className="chip">Cancelar</button>}</div></details>}
    </div>
  )
}

function Checklist({ title, items, disabled, onToggle }: { title: string; items: { label: string; done: boolean }[]; disabled: boolean; onToggle: (i: number, done: boolean) => void }) {
  const done = items.filter((i) => i.done).length
  return (
    <Box><h3 className="font-black">{title} <span className="text-xs font-normal opacity-70">{done}/{items.length}</span></h3>
      <ul className="mt-2 space-y-1">{items.map((it, i) => <li key={i}><label className="flex items-start gap-2 text-sm"><input type="checkbox" checked={it.done} disabled={disabled} onChange={(e) => onToggle(i, e.target.checked)} className="mt-0.5 h-5 w-5" /><span>{it.label}</span></label></li>)}</ul>
    </Box>
  )
}

function EditSchedule({ j, onDone }: { j: Job; onDone: () => void }) {
  const { id } = usePanel()
  const meta = useLogMeta()
  const [f, setF] = useState({ start: toLocalInput(j.scheduled_start), end: toLocalInput(j.scheduled_end), crew_id: String(j.crew_id ?? ''), vehicle_id: String(j.vehicle_id ?? ''), lat: j.lat != null ? String(j.lat) : '', lng: j.lng != null ? String(j.lng) : '', instructions: j.instructions ?? '' })
  const save = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/entregas/${j.id}`, { method: 'PUT', body: { scheduled_start: f.start || null, scheduled_end: f.end || null, crew_id: f.crew_id ? Number(f.crew_id) : null,
    vehicle_id: f.vehicle_id ? Number(f.vehicle_id) : null, lat: f.lat ? Number(f.lat.replace(',', '.')) : null, lng: f.lng ? Number(f.lng.replace(',', '.')) : null, instructions: f.instructions || null } }), onSuccess: onDone })
  const m = meta.data?.data
  return (
    <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="surface space-y-2 p-3">
      <div className="grid gap-2 sm:grid-cols-2"><Field label="Início" className="min-w-0"><input type="datetime-local" value={f.start} onChange={(e) => setF({ ...f, start: e.target.value })} className="field" /></Field>
        <Field label="Fim" className="min-w-0"><input type="datetime-local" value={f.end} onChange={(e) => setF({ ...f, end: e.target.value })} className="field" /></Field>
        <Field label="Equipe" className="min-w-0"><select value={f.crew_id} onChange={(e) => setF({ ...f, crew_id: e.target.value })} className="field"><option value="">—</option>{m?.crews.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select></Field>
        <Field label="Veículo" className="min-w-0"><select value={f.vehicle_id} onChange={(e) => setF({ ...f, vehicle_id: e.target.value })} className="field"><option value="">—</option>{m?.vehicles.map((v) => <option key={v.id} value={v.id}>{v.name}</option>)}</select></Field>
        <Field label="Latitude" className="min-w-0"><input value={f.lat} inputMode="decimal" onChange={(e) => setF({ ...f, lat: e.target.value })} className="field" /></Field>
        <Field label="Longitude" className="min-w-0"><input value={f.lng} inputMode="decimal" onChange={(e) => setF({ ...f, lng: e.target.value })} className="field" /></Field></div>
      <Field label="Instruções"><textarea value={f.instructions} rows={2} maxLength={2000} onChange={(e) => setF({ ...f, instructions: e.target.value })} className="field py-2" /></Field>
      <ErrorNote error={save.error} /><button disabled={save.isPending} className="btn-primary">Salvar</button>
    </form>
  )
}

function Occurrences({ j, kinds, open, onChange }: { j: Job; kinds: Record<string, string>; open: boolean; onChange: () => void }) {
  const { id } = usePanel()
  const [f, setF] = useState({ kind: 'damage', description: '', part: '', qty: '1' })
  const [adding, setAdding] = useState(false)
  const add = useMutation({ mutationFn: () => api<{ data: { ticket_id: number | null } }>(`/marceneiro/painel/${id}/entregas/${j.id}/ocorrencias`, { method: 'POST', body: { kind: f.kind, description: f.description,
    parts_needed: f.part.trim() ? [{ name: f.part.trim(), quantity: Number(f.qty) || 1 }] : [] } }), onSuccess: () => { setAdding(false); setF({ kind: 'damage', description: '', part: '', qty: '1' }); onChange() } })
  const solve = useMutation({ mutationFn: ({ occ, resolution }: { occ: number; resolution: string }) => api(`/marceneiro/painel/${id}/entregas/ocorrencias/${occ}/resolver`, { method: 'POST', body: { resolution } }), onSuccess: onChange })
  return (
    <Box>
      <div className="flex items-center gap-2"><h3 className="flex items-center gap-2 font-black"><AlertTriangle size={18} /> Ocorrências</h3>{open && <button type="button" onClick={() => setAdding(!adding)} className="chip ml-auto"><Plus size={14} /> Registrar</button>}</div>
      {adding && <form onSubmit={(e) => { e.preventDefault(); add.mutate() }} className="mt-2 space-y-2">
        <select value={f.kind} onChange={(e) => setF({ ...f, kind: e.target.value })} className="field" aria-label="Tipo">{Object.entries(kinds).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select>
        <textarea required minLength={3} value={f.description} onChange={(e) => setF({ ...f, description: e.target.value })} rows={2} maxLength={1000} className="field py-2" placeholder="O que aconteceu?" />
        <div className="flex gap-1"><input value={f.part} onChange={(e) => setF({ ...f, part: e.target.value })} maxLength={120} placeholder="Peça necessária (opcional)" className="field" />
          <input value={f.qty} onChange={(e) => setF({ ...f, qty: e.target.value })} inputMode="numeric" className="field w-16" aria-label="Quantidade" /></div>
        {f.part.trim() && <p className="text-xs opacity-80">Pedido de peça abre um chamado de assistência para a fábrica.</p>}
        <ErrorNote error={add.error} /><button disabled={add.isPending} className="btn-primary">Salvar ocorrência</button></form>}
      {!j.occurrences.length && !adding && <p className="mt-1 text-sm opacity-70">Nenhuma.</p>}
      <ul className="mt-2 space-y-2 text-sm">{j.occurrences.map((o) => <li key={o.id} className="rounded-lg border border-black/10 p-2 dark:border-white/10">
        <p><b>{o.kind_label}</b> · {o.description}</p>{o.parts_needed.length > 0 && <p className="text-xs">Peças: {o.parts_needed.map((p) => `${p.quantity}× ${p.name}`).join(', ')}</p>}
        <div className="mt-1 flex flex-wrap items-center gap-2"><span className={`chip ${o.status === 'open' ? 'border-alert text-alert' : 'border-ok text-ok'}`}>{o.status === 'open' ? 'Aberta' : 'Resolvida'}</span>
          {o.ticket_id && <Link to={`/painel/${id}/assistencia?t=${o.ticket_id}`} className="chip">Chamado</Link>}
          {o.status === 'open' && open && <button type="button" onClick={() => { const r = window.prompt('Como foi resolvida?'); if (r && r.trim().length >= 3) solve.mutate({ occ: o.id, resolution: r.trim() }) }} className="chip"><Check size={14} /> Resolver</button>}</div></li>)}</ul>
    </Box>
  )
}

function Photos({ j, open, onChange }: { j: Job; open: boolean; onChange: () => void }) {
  const { id } = usePanel()
  const [kind, setKind] = useState('delivery')
  const up = useMutation({ mutationFn: (file: File) => { const fd = new FormData(); fd.append('kind', kind); fd.append('file', file); return apiUpload(`/marceneiro/painel/${id}/entregas/${j.id}/fotos`, fd) }, onSuccess: onChange })
  return (
    <Box>
      <h3 className="flex items-center gap-2 font-black"><Camera size={18} /> Fotos</h3>
      {open && <div className="mt-2 flex flex-wrap items-center gap-2"><select value={kind} onChange={(e) => setKind(e.target.value)} className="field w-auto" aria-label="Tipo de foto">
        <option value="site">Local antes</option><option value="delivery">Entrega</option><option value="installed">Montado</option><option value="damage">Avaria</option></select>
        <label className="chip cursor-pointer"><Camera size={14} /> {up.isPending ? 'Enviando…' : 'Tirar foto'}<input type="file" accept="image/*" capture="environment" className="sr-only" onChange={(e) => { const f = e.target.files?.[0]; if (f) up.mutate(f); e.target.value = '' }} /></label></div>}
      <ErrorNote error={up.error} />
      <div className="mt-2 grid grid-cols-3 gap-2 sm:grid-cols-4">{j.photos.map((p) => <div key={p.id} className="min-w-0"><PrivatePhoto path={`/marceneiro/painel/${id}/entregas/fotos/${p.id}`} className="aspect-square w-full" />
        <p className="text-center text-[10px] opacity-70">{({ signature: 'Assinatura', site: 'Antes', delivery: 'Entrega', installed: 'Montado', damage: 'Avaria' } as Record<string, string>)[p.kind] ?? p.kind}</p></div>)}</div>
    </Box>
  )
}

/** Assinatura desenhada no celular (vira foto privada do comprovante). */
function SignaturePad({ onChange }: { onChange: (blob: Blob | null) => void }) {
  const ref = useRef<HTMLCanvasElement>(null)
  const drawing = useRef(false)
  const [has, setHas] = useState(false)
  useEffect(() => { const c = ref.current!; const ctx = c.getContext('2d')!; ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height); ctx.lineWidth = 3; ctx.lineCap = 'round'; ctx.strokeStyle = '#111' }, [])
  const pos = (e: React.PointerEvent) => { const c = ref.current!; const b = c.getBoundingClientRect(); return [(e.clientX - b.left) * (c.width / b.width), (e.clientY - b.top) * (c.height / b.height)] as const }
  const end = () => { if (!drawing.current) return; drawing.current = false; ref.current!.toBlob((b) => onChange(b), 'image/png') }
  const clear = () => { const c = ref.current!; const ctx = c.getContext('2d')!; ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height); setHas(false); onChange(null) }
  return (
    <div>
      <canvas ref={ref} width={600} height={220} aria-label="Assinatura de quem recebeu" className="w-full touch-none rounded-xl border border-black/20 bg-white"
        onPointerDown={(e) => { drawing.current = true; setHas(true); const [x, y] = pos(e); const ctx = ref.current!.getContext('2d')!; ctx.beginPath(); ctx.moveTo(x, y); (e.target as HTMLElement).setPointerCapture(e.pointerId) }}
        onPointerMove={(e) => { if (!drawing.current) return; const [x, y] = pos(e); const ctx = ref.current!.getContext('2d')!; ctx.lineTo(x, y); ctx.stroke() }} onPointerUp={end} onPointerLeave={end} />
      {has && <button type="button" onClick={clear} className="chip mt-1">Limpar assinatura</button>}
    </div>
  )
}

function CompleteForm({ jobId, pending, onDone }: { jobId: number; pending: number; onDone: () => void }) {
  const { id } = usePanel()
  const [f, setF] = useState({ name: '', doc: '', rating: 0, comment: '' })
  const [sig, setSig] = useState<Blob | null>(null)
  const done = useMutation({ mutationFn: async () => {
    if (sig) { const fd = new FormData(); fd.append('kind', 'signature'); fd.append('file', new File([sig], 'assinatura.png', { type: 'image/png' })); await apiUpload(`/marceneiro/painel/${id}/entregas/${jobId}/fotos`, fd) }
    return api(`/marceneiro/painel/${id}/entregas/${jobId}/complete`, { method: 'POST', body: { received_by_name: f.name, received_by_document: f.doc || null, rating: f.rating || null, comment: f.comment || null } })
  }, onSuccess: onDone })
  return (
    <Box className="space-y-2">
      <h3 className="font-black">Conclusão e aceite</h3>
      {pending > 0 && <p className="text-sm text-amber-700 dark:text-amber-300">{pending} ocorrência(s) aberta(s): entram no termo como pendência e o pedido não é concluído.</p>}
      <Field label="Quem recebeu"><input value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} maxLength={120} className="field" /></Field>
      <Field label="CPF ou CNPJ (opcional)" hint="Guardamos só mascarado."><input value={f.doc} onChange={(e) => setF({ ...f, doc: e.target.value })} inputMode="numeric" maxLength={20} className="field" /></Field>
      <Field label="Assinatura"><SignaturePad onChange={setSig} /></Field>
      <div className="flex gap-1" role="group" aria-label="Nota do cliente">{[1, 2, 3, 4, 5].map((n) => <button key={n} type="button" aria-pressed={f.rating === n} onClick={() => setF({ ...f, rating: n })} className={`chip ${f.rating >= n ? 'chip-active' : ''}`}>{n}</button>)}</div>
      <textarea value={f.comment} onChange={(e) => setF({ ...f, comment: e.target.value })} maxLength={500} rows={2} className="field py-2" placeholder="Comentário do cliente (opcional)" />
      <ErrorNote error={done.error} />
      <button type="button" disabled={done.isPending || f.name.trim().length < 3} onClick={() => done.mutate()} className="btn-primary w-full"><Check size={18} /> Concluir e gerar termo</button>
    </Box>
  )
}

/** Página cheia do trabalho, pensada para o celular do montador (link do QR/agenda). */
export function PanelJob() {
  const { jobId } = useParams()
  const { id } = usePanel()
  return (
    <>
      <Link to={`/painel/${id}/entregas`} className="chip w-fit"><ChevronLeft size={14} /> Agenda</Link>
      <JobView jobId={Number(jobId)} />
    </>
  )
}

// ------------------------------------------------------------------ cadastros

function Registry() {
  const { id } = usePanel()
  const qc = useQueryClient()
  const meta = useLogMeta()
  const refresh = () => qc.invalidateQueries({ queryKey: ['mc-log-meta', id] })
  const [veh, setVeh] = useState<Partial<Vehicle> | null>(null)
  const [crew, setCrew] = useState<Partial<Crew> | null>(null)
  const saveV = useMutation({ mutationFn: (v: Partial<Vehicle>) => api(`/marceneiro/painel/${id}/entregas/veiculos${v.id ? `/${v.id}` : ''}`, { method: v.id ? 'PUT' : 'POST', body: { name: v.name, plate: v.plate || null, capacity_kg: v.capacity_kg || null, capacity_m3: v.capacity_m3 || null, status: v.status ?? 'active', notes: v.notes || null } }),
    onSuccess: () => { setVeh(null); void refresh() } })
  const saveC = useMutation({ mutationFn: (c: Partial<Crew>) => api(`/marceneiro/painel/${id}/entregas/equipes${c.id ? `/${c.id}` : ''}`, { method: c.id ? 'PUT' : 'POST', body: { name: c.name, kind: c.kind ?? 'both', leader_user_id: c.leader_user_id || null,
    member_ids: c.member_ids ?? [], external_members: c.external_members || null, active: c.active ?? true } }), onSuccess: () => { setCrew(null); void refresh() } })
  const m = meta.data?.data
  if (!m) return <ErrorNote error={meta.error} />
  return (
    <div className="grid gap-3 lg:grid-cols-2">
      <Box className="min-w-0">
        <div className="flex items-center gap-2"><h3 className="flex items-center gap-2 font-black"><Truck size={18} /> Veículos</h3><button type="button" onClick={() => setVeh({ status: 'active' })} className="chip ml-auto"><Plus size={14} /> Veículo</button></div>
        <ul className="mt-2 space-y-1 text-sm">{m.vehicles.map((v) => <li key={v.id}><button type="button" onClick={() => setVeh(v)} className="flex w-full items-center gap-2 rounded-lg p-1 text-left hover:bg-black/5 dark:hover:bg-white/10">
          <b>{v.name}</b><span className="opacity-70">{v.plate}</span><span className="ml-auto text-xs">{({ active: 'Ativo', maintenance: 'Manutenção', inactive: 'Inativo' } as Record<string, string>)[v.status]}</span></button></li>)}</ul>
        {!m.vehicles.length && <p className="mt-1 text-sm opacity-70">Cadastre a van ou o caminhão para escalar nas entregas.</p>}
        {veh && <form onSubmit={(e) => { e.preventDefault(); saveV.mutate(veh) }} className="mt-3 space-y-2 border-t border-black/10 pt-3 dark:border-white/10">
          <div className="grid grid-cols-2 gap-2"><Field label="Nome" className="min-w-0"><input required value={veh.name ?? ''} maxLength={60} onChange={(e) => setVeh({ ...veh, name: e.target.value })} className="field" /></Field>
            <Field label="Placa" className="min-w-0"><input value={veh.plate ?? ''} maxLength={10} onChange={(e) => setVeh({ ...veh, plate: e.target.value })} className="field" /></Field>
            <Field label="Carga (kg)" className="min-w-0"><input value={veh.capacity_kg ?? ''} inputMode="numeric" onChange={(e) => setVeh({ ...veh, capacity_kg: Number(e.target.value) || null })} className="field" /></Field>
            <Field label="Situação" className="min-w-0"><select value={veh.status} onChange={(e) => setVeh({ ...veh, status: e.target.value })} className="field"><option value="active">Ativo</option><option value="maintenance">Manutenção</option><option value="inactive">Inativo</option></select></Field></div>
          <ErrorNote error={saveV.error} /><div className="flex gap-2"><button disabled={saveV.isPending} className="btn-primary">Salvar</button><button type="button" onClick={() => setVeh(null)} className="chip">Cancelar</button></div></form>}
      </Box>
      <Box className="min-w-0">
        <div className="flex items-center gap-2"><h3 className="flex items-center gap-2 font-black"><Users size={18} /> Equipes</h3><button type="button" onClick={() => setCrew({ kind: 'both', member_ids: [], active: true })} className="chip ml-auto"><Plus size={14} /> Equipe</button></div>
        <ul className="mt-2 space-y-1 text-sm">{m.crews.map((c) => <li key={c.id}><button type="button" onClick={() => setCrew(c)} className="w-full rounded-lg p-1 text-left hover:bg-black/5 dark:hover:bg-white/10">
          <b>{c.name}</b> {!c.active && <span className="text-xs opacity-60">(inativa)</span>}<p className="text-xs opacity-70">{[c.leader && `Líder: ${c.leader}`, c.members.length ? c.members.join(', ') : null, c.external_members].filter(Boolean).join(' · ') || 'Sem pessoas'}</p></button></li>)}</ul>
        {!m.crews.length && <p className="mt-1 text-sm opacity-70">Monte as equipes de entrega e montagem; cada montador vê só os trabalhos da sua equipe.</p>}
        {crew && <form onSubmit={(e) => { e.preventDefault(); saveC.mutate(crew) }} className="mt-3 space-y-2 border-t border-black/10 pt-3 dark:border-white/10">
          <Field label="Nome"><input required value={crew.name ?? ''} maxLength={60} onChange={(e) => setCrew({ ...crew, name: e.target.value })} className="field" /></Field>
          <div className="grid grid-cols-2 gap-2"><Field label="Faz" className="min-w-0"><select value={crew.kind} onChange={(e) => setCrew({ ...crew, kind: e.target.value })} className="field"><option value="both">Entrega e montagem</option><option value="delivery">Só entrega</option><option value="assembly">Só montagem</option></select></Field>
            <Field label="Líder" className="min-w-0"><select value={crew.leader_user_id ?? ''} onChange={(e) => setCrew({ ...crew, leader_user_id: Number(e.target.value) || null })} className="field"><option value="">—</option>{m.people.map((p) => <option key={p.user_id} value={p.user_id}>{p.name}</option>)}</select></Field></div>
          <fieldset><legend className="text-sm font-bold">Pessoas</legend><div className="mt-1 flex flex-wrap gap-1">{m.people.map((p) => { const on = crew.member_ids?.includes(p.user_id); return <button key={p.user_id} type="button" aria-pressed={on}
            onClick={() => setCrew({ ...crew, member_ids: on ? crew.member_ids!.filter((x) => x !== p.user_id) : [...(crew.member_ids ?? []), p.user_id] })} className={`chip ${on ? 'chip-active' : ''}`}>{p.name}</button> })}</div></fieldset>
          <Field label="Terceirizados" hint="Nomes de quem não tem acesso ao painel."><input value={crew.external_members ?? ''} maxLength={300} onChange={(e) => setCrew({ ...crew, external_members: e.target.value })} className="field" /></Field>
          <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={crew.active ?? true} onChange={(e) => setCrew({ ...crew, active: e.target.checked })} /> Ativa</label>
          <ErrorNote error={saveC.error} /><div className="flex gap-2"><button disabled={saveC.isPending} className="btn-primary">Salvar</button><button type="button" onClick={() => setCrew(null)} className="chip">Cancelar</button></div></form>}
      </Box>
      <p className="text-xs opacity-70 lg:col-span-2">Para o roteiro do dia, informe a localização da marcenaria na vitrine e a latitude/longitude de cada parada. A distância é em linha reta; confirme o trajeto no mapa.</p>
    </div>
  )
}

