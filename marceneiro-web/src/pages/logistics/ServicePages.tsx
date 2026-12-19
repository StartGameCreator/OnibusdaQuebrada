import { useState } from 'react'
import { useSearchParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Camera, Factory, LifeBuoy, Plus, ShieldCheck, Star } from 'lucide-react'
import { api, apiUpload } from '@/services/api'
import { brl, can, moneyInput, parseMoney } from '@/lib'
import { Box, Empty, ErrorNote, Field } from '@/components/Bits'
import { usePanel } from '@/pages/PanelPages'
import type { OrderV } from '@/types'
import { isoDay, PrivatePhoto, Side, when } from '@/pages/pcp/common'
import { useLogMeta } from './common'

type Part = { name: string; quantity: number; ref?: string | null; unit_cents: number | null }
type TicketRow = { id: number; code: string; status: string; status_label: string; category: string; category_label: string; priority: string; channel: string; description: string
  order: { id: number; code: string } | null; customer: string | null; under_warranty: boolean | null; warranty_note: string | null; total_cents?: number; total_cost_cents: number | null; cost_complete: boolean | null
  charged_to: string | null; customer_rating: number | null; created_at: string | null; resolved_at: string | null }
type Ticket = TicketRow & { parts: Part[]; labor_minutes: number | null; parts_cost_cents: number | null; labor_cost_cents: number | null; travel_cost_cents: number | null; extra_cost_cents: number | null
  receivable_id: number | null; resolution: string | null; customer_comment: string | null; production_order: { id: number; code: string; stage: string } | null
  warranty: { starts_on: string; ends_on: string; status: string; terms: string | null } | null; events: { kind: string; body: string | null; by_customer: boolean; user: string | null; at: string }[]
  visits: { id: number; code: string; status: string; scheduled_start: string | null }[]; photos: { id: number; kind: string; by_customer: boolean }[] }
type Specs = { project: { id: number; title: string } | null; materials: { name: string; quantity: number; unit: string }[]; hardware: { name: string; quantity: number }[]
  pieces: { uid: string; name: string; length_mm: number; width_mm: number; thickness_mm: number | null; sheet: string | null; lot: string | null }[] }

const T_TONE: Record<string, string> = { open: 'border-alert text-alert', scheduled: 'border-sky-500 text-sky-700 dark:text-sky-300', in_service: 'border-sky-500 text-sky-700 dark:text-sky-300',
  waiting_parts: 'border-amber-500 text-amber-700 dark:text-amber-300', resolved: 'border-ok text-ok', closed: 'opacity-70', rejected: 'opacity-60' }
const PRIO: Record<string, string> = { low: 'Baixa', normal: 'Normal', high: 'Alta', urgent: 'Urgente' }

/** Assistência técnica e garantia (ADR-080, seção 25). */
export function PanelServiceDesk() {
  const { id, perms } = usePanel()
  const qc = useQueryClient()
  const [sp, setSp] = useSearchParams()
  const [status, setStatus] = useState('open,scheduled,in_service,waiting_parts')
  const [creating, setCreating] = useState(false)
  const open = Number(sp.get('t')) || null
  const r = useQuery({ queryKey: ['mc-tickets', id, status], queryFn: () => api<{ data: TicketRow[] }>(`/marceneiro/painel/${id}/assistencia${status ? `?status=${status}` : ''}`), enabled: can(perms, 'service.view') })
  if (!can(perms, 'service.view')) return <Empty title="Seu acesso não inclui a assistência técnica." />
  const refresh = () => qc.invalidateQueries({ queryKey: ['mc-tickets', id] })
  return (
    <>
      <div className="flex flex-wrap items-center gap-2"><h2 className="text-xl font-black">Assistência técnica</h2>
        {can(perms, 'service.manage') && <button type="button" onClick={() => setCreating(true)} className="btn-primary ml-auto"><Plus size={16} /> Abrir chamado</button>}</div>
      <div className="flex flex-wrap gap-1">{[['open,scheduled,in_service,waiting_parts', 'Em andamento'], ['resolved', 'Resolvidos'], ['closed,rejected', 'Encerrados'], ['', 'Todos']].map(([k, l]) => <button key={k} type="button" onClick={() => setStatus(k)} className={`chip ${status === k ? 'chip-active' : ''}`}>{l}</button>)}</div>
      <ErrorNote error={r.error} />
      {r.data && !r.data.data.length && <Empty title="Nenhum chamado aqui.">Chamados chegam do cliente (Minhas compras), de ocorrências na montagem ou abertos por aqui.</Empty>}
      <ul className="space-y-2">{r.data?.data.map((t) => <li key={t.id}><button type="button" onClick={() => setSp({ t: String(t.id) })} className="surface flex w-full min-w-0 flex-wrap items-center gap-2 p-3 text-left hover:ring-2 hover:ring-wood/40">
        <div className="min-w-0 flex-1"><p className="truncate font-bold">{t.customer ?? '—'} <span className="text-xs font-normal opacity-70">{t.code} · {t.category_label}{t.order ? ` · ${t.order.code}` : ''}</span></p>
          <p className="truncate text-xs opacity-70">{t.description}</p></div>
        {['high', 'urgent'].includes(t.priority) && <span className="chip border-alert text-alert">{PRIO[t.priority]}</span>}
        {t.under_warranty === true && <span className="chip border-ok text-ok"><ShieldCheck size={14} /> Garantia</span>}
        <span className={`chip ${T_TONE[t.status] ?? ''}`}>{t.status_label}</span></button></li>)}</ul>
      {open && <Side title="Chamado" wide onClose={() => setSp({})}><TicketView tid={open} onChange={refresh} /></Side>}
      {creating && <Side title="Abrir chamado" onClose={() => setCreating(false)}><NewTicket onDone={(tid) => { setCreating(false); void refresh(); setSp({ t: String(tid) }) }} /></Side>}
    </>
  )
}

function NewTicket({ onDone }: { onDone: (id: number) => void }) {
  const { id } = usePanel()
  const meta = useLogMeta()
  const orders = useQuery({ queryKey: ['mcq-sales', id], queryFn: () => api<{ data: OrderV[] }>(`/marceneiro/painel/${id}/vendas`) })
  const [f, setF] = useState({ order_id: '', category: 'hinge', priority: 'normal', channel: 'phone', description: '' })
  const save = useMutation({ mutationFn: () => api<{ data: { id: number } }>(`/marceneiro/painel/${id}/assistencia`, { method: 'POST', body: { ...f, order_id: Number(f.order_id) } }), onSuccess: (x) => onDone(x.data.id) })
  return (
    <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="space-y-3">
      <Field label="Pedido"><select required value={f.order_id} onChange={(e) => setF({ ...f, order_id: e.target.value })} className="field"><option value="">Escolha…</option>
        {orders.data?.data.filter((o) => !['awaiting_payment', 'cancelled', 'refunded'].includes(o.status)).map((o) => <option key={o.id} value={o.id}>{o.code} · {o.customer?.name ?? ''}</option>)}</select></Field>
      <div className="grid gap-2 sm:grid-cols-3">
        <Field label="Problema" className="min-w-0"><select value={f.category} onChange={(e) => setF({ ...f, category: e.target.value })} className="field">{Object.entries(meta.data?.data.service_categories ?? {}).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field>
        <Field label="Prioridade" className="min-w-0"><select value={f.priority} onChange={(e) => setF({ ...f, priority: e.target.value })} className="field">{Object.entries(PRIO).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field>
        <Field label="Canal" className="min-w-0"><select value={f.channel} onChange={(e) => setF({ ...f, channel: e.target.value })} className="field"><option value="phone">Telefone</option><option value="whatsapp">WhatsApp</option><option value="email">E-mail</option><option value="visit">Visita</option><option value="panel">Painel</option></select></Field>
      </div>
      <Field label="Descrição"><textarea required minLength={5} value={f.description} onChange={(e) => setF({ ...f, description: e.target.value })} rows={4} maxLength={2000} className="field py-2" /></Field>
      <ErrorNote error={save.error} /><button disabled={save.isPending} className="btn-primary w-full">Abrir</button>
    </form>
  )
}

function TicketView({ tid, onChange }: { tid: number; onChange: () => void }) {
  const { id, perms } = usePanel()
  const qc = useQueryClient()
  const meta = useLogMeta()
  const key = ['mc-ticket', id, tid]
  const r = useQuery({ queryKey: key, queryFn: () => api<{ data: Ticket }>(`/marceneiro/painel/${id}/assistencia/${tid}`) })
  const refresh = () => { void qc.invalidateQueries({ queryKey: key }); onChange() }
  const upd = useMutation({ mutationFn: (body: object) => api(`/marceneiro/painel/${id}/assistencia/${tid}`, { method: 'PUT', body }), onSuccess: refresh })
  const [note, setNote] = useState('')
  const [specs, setSpecs] = useState(false)
  const manage = can(perms, 'service.manage')
  if (!r.data) return <ErrorNote error={r.error} />
  const t = r.data.data
  const closed = ['closed', 'rejected'].includes(t.status)
  return (
    <div className="space-y-3">
      <div className="flex flex-wrap items-center gap-2"><b className="text-lg">{t.code}</b><span className={`chip ${T_TONE[t.status] ?? ''}`}>{t.status_label}</span><span className="chip">{t.category_label}</span>{t.order && <span className="chip">{t.order.code}</span>}</div>
      <Box className="space-y-1 text-sm"><p className="font-bold">{t.customer}</p><p className="whitespace-pre-line">{t.description}</p></Box>
      <Box className="space-y-2 text-sm">
        <h3 className="flex items-center gap-2 font-black"><ShieldCheck size={18} /> Garantia</h3>
        <p>{t.warranty_note}{t.warranty && <span className="opacity-70"> (de {t.warranty.starts_on.split('-').reverse().join('/')} a {t.warranty.ends_on.split('-').reverse().join('/')})</span>}</p>
        <p className="text-xs opacity-70">A sugestão vem das datas; a decisão é de quem atende (mau uso, umidade e alterações podem não ser cobertos).</p>
        {manage && !closed && <div className="flex flex-wrap gap-1">{[[true, 'Coberto pela garantia'], [false, 'Fora da garantia']].map(([v, l]) => <button key={String(v)} type="button" aria-pressed={t.under_warranty === v} disabled={upd.isPending}
          onClick={() => upd.mutate({ under_warranty: v })} className={`chip ${t.under_warranty === v ? 'chip-active' : ''}`}>{l as string}</button>)}</div>}
      </Box>
      {manage && !closed && <Box className="space-y-2">
        <div className="flex flex-wrap gap-2">
          <Field label="Situação" className="min-w-0 flex-1"><select value={t.status} onChange={(e) => { const s = e.target.value; if (s === 'resolved') { const res = window.prompt('Descreva a solução'); if (res?.trim()) upd.mutate({ status: s, resolution: res.trim() }) } else if (s === 'rejected') { const why = window.prompt('Por que não procede?'); if (why?.trim()) upd.mutate({ status: s, note: why.trim() }) } else upd.mutate({ status: s }) }} className="field">
            {Object.entries(meta.data?.data.ticket_statuses ?? {}).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field>
          <Field label="Prioridade" className="min-w-0 flex-1"><select value={t.priority} onChange={(e) => upd.mutate({ priority: e.target.value })} className="field">{Object.entries(PRIO).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field>
        </div>
        <ErrorNote error={upd.error} />
      </Box>}
      <PartsBox t={t} manage={manage && !closed} onChange={refresh} />
      {manage && <button type="button" onClick={() => setSpecs(true)} className="chip"><Factory size={14} /> Especificação original e reposição</button>}
      {manage && !closed && <CostsBox t={t} onChange={refresh} />}
      {manage && !closed && <VisitBox t={t} onChange={refresh} />}
      {t.resolution && <Box className="text-sm"><b>Solução:</b> {t.resolution}</Box>}
      {t.customer_rating && <p className="flex items-center gap-1 text-sm"><Star size={16} className="fill-star text-star" /> {t.customer_rating}/5 {t.customer_comment && `— “${t.customer_comment}”`}</p>}
      <TicketPhotos t={t} manage={manage && !closed} onChange={refresh} />
      <Box>
        <h3 className="font-black">Histórico</h3>
        <ol className="mt-2 space-y-1 text-sm">{t.events.map((e, i) => <li key={i} className="border-l-2 border-black/10 pl-2 dark:border-white/10"><span className="text-xs opacity-70">{when(e.at)} · {e.by_customer ? 'Cliente' : e.user ?? 'Sistema'}</span><p>{e.body}</p></li>)}</ol>
        {manage && !closed && <form onSubmit={(e) => { e.preventDefault(); if (note.trim()) upd.mutate({ note }, { onSuccess: () => setNote('') }) }} className="mt-2 flex gap-1"><input value={note} onChange={(e) => setNote(e.target.value)} maxLength={2000} placeholder="Anotação interna" className="field" /><button className="chip">Anotar</button></form>}
      </Box>
      {specs && <Side title={`Especificação · ${t.code}`} wide onClose={() => setSpecs(false)}><SpecsView t={t} onDone={() => { setSpecs(false); refresh() }} /></Side>}
    </div>
  )
}

function PartsBox({ t, manage, onChange }: { t: Ticket; manage: boolean; onChange: () => void }) {
  const { id } = usePanel()
  const [rows, setRows] = useState<{ name: string; quantity: string; price: string }[] | null>(null)
  const save = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/assistencia/${t.id}`, { method: 'PUT', body: { parts: rows!.filter((p) => p.name.trim()).map((p) => ({ name: p.name.trim(), quantity: Number(p.quantity) || 1, unit_cents: p.price.trim() ? parseMoney(p.price) : null })) } }),
    onSuccess: () => { setRows(null); onChange() } })
  return (
    <Box>
      <div className="flex items-center gap-2"><h3 className="font-black">Peças e ferragens</h3>{manage && !rows && <button type="button" onClick={() => setRows(t.parts.length ? t.parts.map((p) => ({ name: p.name, quantity: String(p.quantity), price: p.unit_cents != null ? moneyInput(p.unit_cents) : '' })) : [{ name: '', quantity: '1', price: '' }])} className="chip ml-auto">Editar</button>}</div>
      {!rows && (t.parts.length ? <ul className="mt-1 text-sm">{t.parts.map((p, i) => <li key={i}>{p.quantity}× {p.name} · {p.unit_cents != null ? brl(p.unit_cents * p.quantity) : <span className="text-amber-700 dark:text-amber-300">sem preço</span>}</li>)}</ul> : <p className="mt-1 text-sm opacity-70">Nenhuma.</p>)}
      {rows && <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="mt-2 space-y-1">
        {rows.map((p, i) => <div key={i} className="flex gap-1"><input value={p.name} onChange={(e) => setRows(rows.map((x, j) => (j === i ? { ...x, name: e.target.value } : x)))} maxLength={120} placeholder="Peça" className="field min-w-0" />
          <input value={p.quantity} onChange={(e) => setRows(rows.map((x, j) => (j === i ? { ...x, quantity: e.target.value } : x)))} inputMode="numeric" className="field w-14" aria-label="Quantidade" />
          <input value={p.price} onChange={(e) => setRows(rows.map((x, j) => (j === i ? { ...x, price: e.target.value } : x)))} inputMode="decimal" placeholder="R$ un." className="field w-24" aria-label="Preço unitário" /></div>)}
        <div className="flex gap-2"><button type="button" onClick={() => setRows([...rows, { name: '', quantity: '1', price: '' }])} className="chip"><Plus size={14} /> Linha</button><button disabled={save.isPending} className="btn-primary">Salvar</button><button type="button" onClick={() => setRows(null)} className="chip">Cancelar</button></div>
        <ErrorNote error={save.error} /></form>}
    </Box>
  )
}

function CostsBox({ t, onChange }: { t: Ticket; onChange: () => void }) {
  const { id, perms } = usePanel()
  const meta = useLogMeta()
  const [f, setF] = useState({ labor_minutes: String(t.labor_minutes ?? ''), work_center_id: '', travel: t.travel_cost_cents ? moneyInput(t.travel_cost_cents) : '', extra: t.extra_cost_cents ? moneyInput(t.extra_cost_cents) : '' })
  const [charge, setCharge] = useState({ amount: '', due: isoDay(new Date(Date.now() + 7 * 864e5)) })
  const save = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/assistencia/${t.id}/custos`, { method: 'PUT', body: { labor_minutes: Number(f.labor_minutes) || 0, work_center_id: f.work_center_id ? Number(f.work_center_id) : null,
    travel_cost_cents: f.travel ? parseMoney(f.travel) : 0, extra_cost_cents: f.extra ? parseMoney(f.extra) : 0 } }), onSuccess: onChange })
  const bill = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/assistencia/${t.id}/cobrar`, { method: 'POST', body: { amount_cents: parseMoney(charge.amount), due_on: charge.due } }), onSuccess: onChange })
  return (
    <Box className="space-y-2">
      <h3 className="font-black">Custos do atendimento</h3>
      <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="grid gap-2 sm:grid-cols-4">
        <Field label="Minutos" className="min-w-0"><input value={f.labor_minutes} inputMode="numeric" onChange={(e) => setF({ ...f, labor_minutes: e.target.value })} className="field" /></Field>
        <Field label="Custo/hora de" className="min-w-0"><select value={f.work_center_id} onChange={(e) => setF({ ...f, work_center_id: e.target.value })} className="field"><option value="">—</option>{meta.data?.data.work_centers.map((c) => <option key={c.id} value={c.id}>{c.name}{c.has_rate ? '' : ' (sem custo)'}</option>)}</select></Field>
        <Field label="Deslocamento" className="min-w-0"><input value={f.travel} inputMode="decimal" onChange={(e) => setF({ ...f, travel: e.target.value })} className="field" /></Field>
        <Field label="Outros" className="min-w-0"><input value={f.extra} inputMode="decimal" onChange={(e) => setF({ ...f, extra: e.target.value })} className="field" /></Field>
        <button disabled={save.isPending} className="chip sm:col-span-4 w-fit">Calcular</button>
      </form>
      {t.total_cost_cents != null && <p className="text-sm">Total: <b>{brl(t.total_cost_cents)}</b> (peças {brl(t.parts_cost_cents ?? 0)} · mão de obra {brl(t.labor_cost_cents ?? 0)} · deslocamento {brl(t.travel_cost_cents ?? 0)} · outros {brl(t.extra_cost_cents ?? 0)})
        {!t.cost_complete && <span className="block text-amber-700 dark:text-amber-300">Incompleto: há peça sem preço ou mão de obra sem custo/hora. Nada foi estimado.</span>}</p>}
      <ErrorNote error={save.error} />
      {t.receivable_id ? <p className="text-sm text-ok">Cobrança lançada no financeiro (contas a receber).</p>
        : t.under_warranty === false && can(perms, 'finance.manage') && <form onSubmit={(e) => { e.preventDefault(); bill.mutate() }} className="flex flex-wrap items-end gap-2 border-t border-black/10 pt-2 dark:border-white/10">
          <Field label="Cobrar do cliente (R$)" className="min-w-0"><input required value={charge.amount} inputMode="decimal" onChange={(e) => setCharge({ ...charge, amount: e.target.value })} className="field w-32" /></Field>
          <Field label="Vencimento" className="min-w-0"><input type="date" value={charge.due} onChange={(e) => setCharge({ ...charge, due: e.target.value })} className="field" /></Field>
          <button disabled={bill.isPending} className="btn-primary">Lançar cobrança</button><ErrorNote error={bill.error} /></form>}
    </Box>
  )
}

function VisitBox({ t, onChange }: { t: Ticket; onChange: () => void }) {
  const { id, perms } = usePanel()
  const meta = useLogMeta()
  const [f, setF] = useState({ start: '', crew_id: '' })
  const save = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/assistencia/${t.id}/visita`, { method: 'POST', body: { scheduled_start: f.start || null, crew_id: f.crew_id ? Number(f.crew_id) : null } }), onSuccess: onChange })
  return (
    <Box className="space-y-2">
      <h3 className="font-black">Visita técnica</h3>
      {t.visits.map((v) => <p key={v.id} className="text-sm">{v.code} · {v.scheduled_start ? when(v.scheduled_start) : 'sem horário'} · {meta.data?.data.statuses[v.status] ?? v.status}</p>)}
      {can(perms, 'logistics.manage') ? <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="flex flex-wrap items-end gap-2">
        <Field label="Quando" className="min-w-0"><input type="datetime-local" value={f.start} onChange={(e) => setF({ ...f, start: e.target.value })} className="field" /></Field>
        <Field label="Equipe" className="min-w-0"><select value={f.crew_id} onChange={(e) => setF({ ...f, crew_id: e.target.value })} className="field"><option value="">—</option>{meta.data?.data.crews.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select></Field>
        <button disabled={save.isPending} className="btn-primary">Agendar visita</button></form> : <p className="text-xs opacity-70">Agendar visita exige permissão de entregas e montagens.</p>}
      <ErrorNote error={save.error} />
    </Box>
  )
}

function SpecsView({ t, onDone }: { t: Ticket; onDone: () => void }) {
  const { id } = usePanel()
  const r = useQuery({ queryKey: ['mc-ticket-specs', id, t.id], queryFn: () => api<{ data: Specs }>(`/marceneiro/painel/${id}/assistencia/${t.id}/especificacao`) })
  const [pick, setPick] = useState<string[]>([])
  const rp = useMutation({ mutationFn: () => api<{ data: { code: string } }>(`/marceneiro/painel/${id}/assistencia/${t.id}/reposicao`, { method: 'POST', body: { piece_uids: pick } }), onSuccess: onDone })
  if (!r.data) return <ErrorNote error={r.error} />
  const s = r.data.data
  return (
    <div className="space-y-3 text-sm">
      {s.project ? <p>Projeto: <b>{s.project.title}</b></p> : <p className="opacity-70">Pedido sem projeto vinculado.</p>}
      {s.materials.length > 0 && <Box><h3 className="font-black">Materiais</h3><ul className="mt-1">{s.materials.map((m, i) => <li key={i}>{m.name} · {m.quantity.toLocaleString('pt-BR')} {m.unit}</li>)}</ul></Box>}
      {s.hardware.length > 0 && <Box><h3 className="font-black">Ferragens</h3><ul className="mt-1">{s.hardware.map((h, i) => <li key={i}>{h.quantity}× {h.name}</li>)}</ul></Box>}
      <Box>
        <h3 className="font-black">Peças produzidas</h3>
        {!s.pieces.length && <p className="mt-1 opacity-70">Sem peças rastreadas para este pedido.</p>}
        <ul className="mt-1 space-y-1">{s.pieces.map((p) => { const on = pick.includes(p.uid); return <li key={p.uid}><label className="flex items-start gap-2"><input type="checkbox" checked={on} disabled={!!t.production_order} onChange={() => setPick(on ? pick.filter((x) => x !== p.uid) : [...pick, p.uid])} className="mt-0.5" />
          <span className="min-w-0"><b>{p.uid}</b> {p.name} {p.length_mm}×{p.width_mm}{p.thickness_mm ? `×${p.thickness_mm}` : ''}{p.sheet && <span className="opacity-70"> · chapa {p.sheet}{p.lot ? ` lote ${p.lot}` : ''}</span>}</span></label></li> })}</ul>
      </Box>
      {t.production_order ? <p className="text-ok">Reposição em produção: {t.production_order.code}.</p>
        : <><button type="button" disabled={rp.isPending} onClick={() => rp.mutate()} className="btn-primary w-full">Abrir ordem de reposição{pick.length ? ` (${pick.length} peça(s))` : ''}</button>
          <p className="text-xs opacity-70">Vai para o PCP com prioridade alta (código RP-). Ferragens faltando: lance uma compra em Compras.</p><ErrorNote error={rp.error} /></>}
    </div>
  )
}

function TicketPhotos({ t, manage, onChange }: { t: Ticket; manage: boolean; onChange: () => void }) {
  const { id } = usePanel()
  const up = useMutation({ mutationFn: (file: File) => { const fd = new FormData(); fd.append('file', file); return apiUpload(`/marceneiro/painel/${id}/assistencia/${t.id}/fotos`, fd) }, onSuccess: onChange })
  if (!t.photos.length && !manage) return null
  return (
    <Box>
      <div className="flex items-center gap-2"><h3 className="font-black">Fotos</h3>{manage && <label className="chip ml-auto cursor-pointer"><Camera size={14} /> {up.isPending ? 'Enviando…' : 'Adicionar'}<input type="file" accept="image/*" capture="environment" className="sr-only" onChange={(e) => { const f = e.target.files?.[0]; if (f) up.mutate(f); e.target.value = '' }} /></label>}</div>
      <ErrorNote error={up.error} />
      <div className="mt-2 grid grid-cols-3 gap-2 sm:grid-cols-4">{t.photos.map((p) => <div key={p.id} className="min-w-0"><PrivatePhoto path={`/marceneiro/painel/${id}/entregas/fotos/${p.id}`} className="aspect-square w-full" />
        {p.by_customer && <p className="text-center text-[10px] opacity-70">do cliente</p>}</div>)}</div>
    </Box>
  )
}

// ------------------------------------------------------------------ cliente (Minhas compras)

type MyTickets = { warranty: { ends_on: string; status: string } | null; tickets: { id: number; code: string; status: string; status_label: string; category_label: string; description: string; resolution: string | null
  customer_rating: number | null; created_at: string; events: { kind: string; body: string | null; created_at: string; by_customer: boolean }[] }[] }

const CUSTOMER_CATS: Record<string, string> = { hinge: 'Dobradiça', slide: 'Corrediça', alignment: 'Porta desalinhada', edge: 'Fita de borda soltando', surface: 'Avaria na superfície', moisture: 'Umidade/inchaço',
  structure: 'Estrutura/fixação', missing: 'Peça faltando', installation: 'Montagem/instalação', other: 'Outro' }

/** Pedido de assistência do cliente, com fotos e acompanhamento. */
export function AssistanceBox({ orderId }: { orderId: number }) {
  const qc = useQueryClient()
  const key = ['mcq-assist', orderId]
  const r = useQuery({ queryKey: key, queryFn: () => api<{ data: MyTickets }>(`/marceneiro/minhas-compras/${orderId}/assistencia`) })
  const [f, setF] = useState<{ category: string; description: string; files: File[] } | null>(null)
  const open = useMutation({ mutationFn: async () => {
    const x = await api<{ data: { id: number } }>(`/marceneiro/minhas-compras/${orderId}/assistencia`, { method: 'POST', body: { category: f!.category, description: f!.description } })
    for (const file of f!.files.slice(0, 8)) { const fd = new FormData(); fd.append('file', file); await apiUpload(`/marceneiro/assistencia/${x.data.id}/fotos`, fd) }
  }, onSuccess: () => { setF(null); void qc.invalidateQueries({ queryKey: key }) } })
  const rate = useMutation({ mutationFn: ({ tid, rating }: { tid: number; rating: number }) => api(`/marceneiro/assistencia/${tid}`, { method: 'POST', body: { rating } }), onSuccess: () => qc.invalidateQueries({ queryKey: key }) })
  const list = r.data?.data.tickets ?? []
  return (
    <Box tour="buy-assist">
      <div className="flex flex-wrap items-center gap-2"><h2 className="flex items-center gap-2 font-black"><LifeBuoy size={18} /> Assistência técnica</h2>
        {!f && <button type="button" onClick={() => setF({ category: 'hinge', description: '', files: [] })} className="chip ml-auto"><Plus size={14} /> Pedir assistência</button>}</div>
      {r.data?.data.warranty && <p className="mt-1 text-xs opacity-80">Garantia {r.data.data.warranty.status === 'active' ? `até ${r.data.data.warranty.ends_on.split('-').reverse().join('/')}` : 'encerrada'}. A marcenaria avalia cada caso.</p>}
      {f && <form onSubmit={(e) => { e.preventDefault(); open.mutate() }} className="mt-2 space-y-2">
        <select value={f.category} onChange={(e) => setF({ ...f, category: e.target.value })} className="field" aria-label="Tipo de problema">{Object.entries(CUSTOMER_CATS).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select>
        <textarea required minLength={10} value={f.description} onChange={(e) => setF({ ...f, description: e.target.value })} rows={3} maxLength={2000} className="field py-2" placeholder="Conte o que aconteceu, em qual móvel e desde quando." />
        <label className="chip w-fit cursor-pointer"><Camera size={14} /> Fotos ({f.files.length}/8)<input type="file" accept="image/*" multiple className="sr-only" onChange={(e) => setF({ ...f, files: [...f.files, ...Array.from(e.target.files ?? [])].slice(0, 8) })} /></label>
        <ErrorNote error={open.error} />
        <div className="flex gap-2"><button disabled={open.isPending} className="btn-primary">{open.isPending ? 'Enviando…' : 'Enviar pedido'}</button><button type="button" onClick={() => setF(null)} className="chip">Cancelar</button></div></form>}
      <ErrorNote error={r.error} />
      <ul className="mt-2 space-y-2">{list.map((t) => <li key={t.id} className="rounded-xl border border-black/10 p-3 text-sm dark:border-white/10">
        <p className="flex flex-wrap items-center gap-2"><b>{t.code}</b> {t.category_label}<span className={`chip ml-auto ${T_TONE[t.status] ?? ''}`}>{t.status_label}</span></p>
        <p className="mt-1">{t.description}</p>
        <ol className="mt-1 space-y-0.5 text-xs opacity-80">{t.events.filter((e) => e.kind !== 'opened').map((e, i) => <li key={i}>{when(e.created_at)} · {e.body}</li>)}</ol>
        {t.resolution && <p className="mt-1"><b>Solução:</b> {t.resolution}</p>}
        {['resolved', 'closed'].includes(t.status) && !t.customer_rating && <div className="mt-2 flex items-center gap-1"><span className="text-xs">Como foi?</span>{[1, 2, 3, 4, 5].map((n) => <button key={n} type="button" aria-label={`${n} estrelas`} onClick={() => rate.mutate({ tid: t.id, rating: n })}><Star size={20} className="text-neutral-300 hover:fill-star hover:text-star" /></button>)}</div>}
        {t.customer_rating && <p className="mt-1 text-xs">Sua nota: {t.customer_rating}/5</p>}
      </li>)}</ul>
    </Box>
  )
}
