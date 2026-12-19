import { useEffect, useMemo, useState } from 'react'
import { Link, useParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowDown, ArrowUp, CalendarClock, Check, Download, GripVertical, Plus, Settings2, Trash2, X } from 'lucide-react'
import { api } from '@/services/api'
import { brl, can, moneyInput, parseMoney } from '@/lib'
import { Box, Empty, ErrorNote, Field } from '@/components/Bits'
import { CityPicker } from '@/components/CityPicker'
import { usePanel } from '@/pages/PanelPages'

type Stage = { id: number; name: string; kind: 'open' | 'won' | 'lost'; position?: number }
type Pipeline = { id: number; name: string; is_default: boolean; stages: Stage[] }
type Deal = { id: number; title: string; value_cents: number | null; source: string; source_label: string; customer: { id: number; name: string } | null; owner: string | null; owner_user_id: number | null
  stage_id: number; pipeline_id: number; expected_close_on: string | null; lost_reason: string | null; quote_request_id: number | null; project_id: number | null; closed_at: string | null
  next_activity: { kind: string; body: string; due_at: string | null; late: boolean } | null; created_at: string | null }
type Board = { pipeline: { id: number; name: string }; stages: (Stage & { value_cents: number; count: number; deals: Deal[] })[]; sources: Record<string, string> }
type Meta = { sources: Record<string, string>; activity_kinds: Record<string, string> }
type Activity = { id: number; kind: string; kind_label: string; body: string; due_at: string | null; done_at: string | null; user: string | null; at: string | null }

const ST: Record<string, string> = { draft: 'rascunho', quoted: 'orçado', approved: 'aprovado', in_production: 'em produção', completed: 'concluído', cancelled: 'cancelado', new: 'novo',
  contacted: 'em contato', visit_scheduled: 'visita marcada', requested: 'pedida', confirmed: 'confirmada', done: 'feita', active: 'em vigor', expired: 'vencida', paid: 'pago', ready: 'pronto' }
const st = (v: string) => ST[v] ?? v.replace(/_/g, ' ')
const dt = (iso: string | null) => (iso ? new Date(iso).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' }) : '')
const crmCan = (perms: string[], manage: boolean) => (manage ? can(perms, 'leads.manage') || can(perms, 'customers.manage') : can(perms, 'leads.view') || can(perms, 'customers.view'))

/** Funil de vendas (CRM, seção 13): quadro Kanban por etapa, arrastar para mover, origem do lead, próximas atividades. */
export function PanelCrm() {
  const { id, perms } = usePanel()
  const qc = useQueryClient()
  const pipes = useQuery({ queryKey: ['mc-crm-pipes', id], queryFn: () => api<{ data: Pipeline[]; meta: Meta }>(`/marceneiro/painel/${id}/crm/funis`) })
  const [pid, setPid] = useState<number | null>(null)
  const [source, setSource] = useState('')
  const [q, setQ] = useState('')
  const pipeline = pipes.data?.data.find((p) => p.id === pid) ?? pipes.data?.data[0]
  const board = useQuery({ queryKey: ['mc-crm-board', id, pipeline?.id, source, q], enabled: !!pipeline, placeholderData: (p) => p,
    queryFn: () => api<{ data: Board }>(`/marceneiro/painel/${id}/crm/funis/${pipeline!.id}/quadro?${new URLSearchParams({ ...(source ? { source } : {}), ...(q ? { q } : {}) })}`) })
  const [open, setOpen] = useState<Deal | 'new' | null>(null)
  const [editPipe, setEditPipe] = useState<Pipeline | 'new' | null>(null)
  const [drag, setDrag] = useState<number | null>(null)
  const refresh = () => { void qc.invalidateQueries({ queryKey: ['mc-crm-board', id] }); void qc.invalidateQueries({ queryKey: ['mc-crm-pipes', id] }) }
  const move = useMutation({ mutationFn: (v: { deal: number; stage: number; lost_reason?: string }) => api(`/marceneiro/painel/${id}/crm/negocios/${v.deal}/mover`, { method: 'POST', body: { stage_id: v.stage, position: 0, lost_reason: v.lost_reason } }), onSuccess: refresh })
  const imp = useMutation({ mutationFn: () => api<{ data: { imported: number } }>(`/marceneiro/painel/${id}/crm/importar-pedidos`, { method: 'POST' }), onSuccess: refresh })
  const manage = crmCan(perms, true)
  if (!crmCan(perms, false)) return <Empty title="Seu acesso não inclui o CRM." />
  const doMove = (deal: number, stage: Stage) => {
    let reason: string | undefined
    if (stage.kind === 'lost') { reason = prompt('Por que o cliente foi perdido?') ?? undefined; if (!reason?.trim()) return }
    move.mutate({ deal, stage: stage.id, lost_reason: reason })
  }
  const b = board.data?.data
  return (
    <>
      <div className="flex flex-wrap items-center gap-2">
        <h2 className="text-xl font-black">Funil de vendas</h2>
        {(pipes.data?.data.length ?? 0) > 1 && <select aria-label="Funil" value={pipeline?.id ?? ''} onChange={(e) => setPid(Number(e.target.value))} className="field min-h-10 w-auto py-1">
          {pipes.data?.data.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select>}
        {manage && <div className="ml-auto flex flex-wrap gap-2">
          <button type="button" onClick={() => imp.mutate()} disabled={imp.isPending} className="btn-ghost min-h-10 text-sm" title="Traz os pedidos de orçamento do marketplace que ainda não estão no funil"><Download size={16} /> Trazer pedidos do marketplace</button>
          <button type="button" onClick={() => pipeline && setEditPipe(pipeline)} className="btn-ghost min-h-10 text-sm"><Settings2 size={16} /> Etapas</button>
          <button type="button" onClick={() => setEditPipe('new')} className="btn-ghost min-h-10 text-sm"><Plus size={16} /> Funil</button>
          <button type="button" onClick={() => setOpen('new')} className="btn-primary min-h-10 text-sm"><Plus size={16} /> Novo negócio</button>
        </div>}
      </div>
      {imp.data && <p className="text-sm">{imp.data.data.imported} pedido(s) trazido(s) para o funil.</p>}
      <div className="flex flex-wrap gap-2">
        <input aria-label="Buscar negócio" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Buscar pelo título" className="field max-w-xs" />
        <select aria-label="Origem" value={source} onChange={(e) => setSource(e.target.value)} className="field w-auto"><option value="">Todas as origens</option>
          {Object.entries(pipes.data?.meta.sources ?? {}).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select>
      </div>
      <ErrorNote error={pipes.error ?? board.error ?? move.error ?? imp.error} />
      {b && <div className="-mx-4 flex gap-3 overflow-x-auto px-4 pb-3" aria-label="Quadro do funil">
        {b.stages.map((s) => (
          <section key={s.id} aria-label={s.name} onDragOver={(e) => { if (manage) e.preventDefault() }} onDrop={() => { if (drag) doMove(drag, s); setDrag(null) }}
            className={`flex w-72 shrink-0 flex-col rounded-2xl p-2 ${s.kind === 'won' ? 'bg-green-50 dark:bg-green-950/40' : s.kind === 'lost' ? 'bg-red-50 dark:bg-red-950/30' : 'bg-black/[0.04] dark:bg-white/[0.04]'}`}>
            <header className="px-2 py-1"><p className="font-bold">{s.name}</p><p className="text-xs muted">{s.count} · {brl(s.value_cents)}</p></header>
            <ul className="mt-1 flex min-h-16 flex-col gap-2">{s.deals.map((d) => (
              <li key={d.id} draggable={manage} onDragStart={() => setDrag(d.id)} onDragEnd={() => setDrag(null)}
                className={`surface cursor-pointer p-3 ${drag === d.id ? 'opacity-50' : ''}`} onClick={() => setOpen(d)}>
                <div className="flex items-start gap-1">{manage && <GripVertical size={14} className="mt-0.5 shrink-0 muted" aria-hidden />}<p className="font-semibold leading-snug">{d.title}</p></div>
                <p className="text-sm muted">{d.customer?.name ?? 'Sem cliente'}{d.value_cents != null ? ` · ${brl(d.value_cents)}` : ''}</p>
                <div className="mt-1 flex flex-wrap items-center gap-1"><span className="chip min-h-6 px-2 text-xs">{d.source_label}</span>{d.owner && <span className="text-xs muted">{d.owner}</span>}</div>
                {d.next_activity && <p className={`mt-1 flex items-center gap-1 text-xs ${d.next_activity.late ? 'font-bold text-alert' : 'muted'}`}><CalendarClock size={12} /> {dt(d.next_activity.due_at)} — {d.next_activity.body}</p>}
                {manage && <select aria-label={`Mover ${d.title}`} value={d.stage_id} onClick={(e) => e.stopPropagation()} onChange={(e) => { const st = b.stages.find((x) => x.id === Number(e.target.value)); if (st) doMove(d.id, st) }}
                  className="mt-2 w-full rounded-lg border border-black/10 bg-transparent px-2 py-1 text-xs lg:hidden dark:border-white/15">{b.stages.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}</select>}
              </li>
            ))}</ul>
          </section>
        ))}
      </div>}
      {open && pipes.data && <DealDrawer deal={open === 'new' ? null : open} pipeline={pipeline!} meta={pipes.data.meta} onClose={() => setOpen(null)} onSaved={refresh} />}
      {editPipe && <PipelineEditor pipe={editPipe === 'new' ? null : editPipe} onClose={() => setEditPipe(null)} onSaved={(nid) => { setEditPipe(null); setPid(nid); refresh() }} />}
    </>
  )
}

function Sheet({ title, onClose, children }: { title: string; onClose: () => void; children: React.ReactNode }) {
  useEffect(() => { const k = (e: KeyboardEvent) => { if (e.key === 'Escape') onClose() }; window.addEventListener('keydown', k); return () => window.removeEventListener('keydown', k) }, [onClose])
  return (
    <div className="fixed inset-0 z-50 flex justify-end bg-black/40" onClick={onClose}>
      <div role="dialog" aria-modal="true" aria-label={title} onClick={(e) => e.stopPropagation()} className="h-full w-full max-w-lg overflow-y-auto bg-mist p-5 shadow-2xl dark:bg-[#141210]">
        <div className="mb-3 flex items-center gap-2"><h3 className="text-lg font-black">{title}</h3><button type="button" onClick={onClose} aria-label="Fechar" className="ml-auto rounded-lg p-2 hover:bg-black/5 dark:hover:bg-white/10"><X size={18} /></button></div>
        {children}
      </div>
    </div>
  )
}

function CustomerPick({ value, onChange }: { value: { id: number; name: string } | null; onChange: (c: { id: number; name: string } | null) => void }) {
  const { id } = usePanel()
  const [q, setQ] = useState('')
  const r = useQuery({ queryKey: ['mc-crm-cust', id, q], enabled: q.trim().length >= 2, queryFn: () => api<{ data: { id: number; name: string; phone: string | null }[] }>(`/marceneiro/painel/${id}/clientes?q=${encodeURIComponent(q)}`) })
  if (value) return <div className="flex items-center gap-2"><Link to={`/painel/${id}/clientes/${value.id}`} className="font-semibold underline">{value.name}</Link><button type="button" onClick={() => onChange(null)} className="text-xs underline">trocar</button></div>
  return <div><input aria-label="Buscar cliente" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Nome do cliente" className="field" />
    {!!r.data?.data.length && <ul className="mt-1 rounded-xl border border-black/10 dark:border-white/15">{r.data.data.slice(0, 8).map((c) => <li key={c.id}><button type="button" onClick={() => onChange({ id: c.id, name: c.name })} className="w-full px-3 py-2 text-left hover:bg-black/5 dark:hover:bg-white/10">{c.name}</button></li>)}</ul>}</div>
}

function DealDrawer({ deal, pipeline, meta, onClose, onSaved }: { deal: Deal | null; pipeline: Pipeline; meta: Meta; onClose: () => void; onSaved: () => void }) {
  const { id, perms } = usePanel()
  const manage = crmCan(perms, true)
  const [f, setF] = useState(() => ({ title: deal?.title ?? '', value: moneyInput(deal?.value_cents ?? null), source: deal?.source ?? 'presencial', customer: deal?.customer ?? null,
    stage_id: deal?.stage_id ?? pipeline.stages[0]?.id, expected_close_on: deal?.expected_close_on ?? '', lost_reason: deal?.lost_reason ?? '' }))
  const save = useMutation({ mutationFn: () => api<{ data: { id: number } }>(`/marceneiro/painel/${id}/crm/negocios${deal ? `/${deal.id}` : ''}`, { method: deal ? 'PUT' : 'POST', body: {
    title: f.title, value_cents: f.value ? parseMoney(f.value) : null, source: f.source, customer_id: f.customer?.id ?? null, pipeline_id: pipeline.id, stage_id: f.stage_id,
    expected_close_on: f.expected_close_on || null, lost_reason: f.lost_reason || null } }), onSuccess: () => { onSaved(); onClose() } })
  const stage = pipeline.stages.find((s) => s.id === f.stage_id)
  return (
    <Sheet title={deal ? 'Negócio' : 'Novo negócio'} onClose={onClose}>
      <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="space-y-3">
        <Field label="Título"><input required minLength={2} maxLength={160} disabled={!manage} value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} placeholder="Ex.: Cozinha planejada — apto 302" className="field" /></Field>
        <Field label="Cliente"><CustomerPick value={f.customer} onChange={(c) => setF({ ...f, customer: c })} /></Field>
        <div className="grid grid-cols-2 gap-3">
          <Field label="Valor estimado (R$)"><input inputMode="decimal" disabled={!manage} value={f.value} onChange={(e) => setF({ ...f, value: e.target.value.replace(/[^\d,]/g, '') })} className="field" /></Field>
          <Field label="Previsão de fechamento"><input type="date" disabled={!manage} value={f.expected_close_on} onChange={(e) => setF({ ...f, expected_close_on: e.target.value })} className="field" /></Field>
          <Field label="Origem"><select disabled={!manage} value={f.source} onChange={(e) => setF({ ...f, source: e.target.value })} className="field">{Object.entries(meta.sources).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></Field>
          <Field label="Etapa"><select disabled={!manage} value={f.stage_id} onChange={(e) => setF({ ...f, stage_id: Number(e.target.value) })} className="field">{pipeline.stages.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</select></Field>
        </div>
        {stage?.kind === 'lost' && <Field label="Motivo da perda"><input required maxLength={300} value={f.lost_reason} onChange={(e) => setF({ ...f, lost_reason: e.target.value })} className="field" /></Field>}
        {deal?.quote_request_id && <p className="text-sm"><Link to={`/painel/${id}/pedidos`} className="underline">Pedido de orçamento do marketplace</Link></p>}
        {deal?.project_id && <p className="text-sm"><Link to={`/painel/${id}/projetos/${deal.project_id}`} className="underline">Abrir projeto</Link></p>}
        <ErrorNote error={save.error} />
        {manage && <button className="btn-primary w-full" disabled={save.isPending}>Salvar</button>}
      </form>
      {deal && <Activities dealId={deal.id} customerId={deal.customer?.id ?? null} kinds={meta.activity_kinds} />}
    </Sheet>
  )
}

function Activities({ dealId, customerId, kinds }: { dealId: number | null; customerId: number | null; kinds: Record<string, string> }) {
  const { id, perms } = usePanel()
  const key = ['mc-crm-acts', id, dealId, customerId]
  const r = useQuery({ queryKey: key, queryFn: () => api<{ data: Activity[] }>(`/marceneiro/painel/${id}/crm/atividades?${new URLSearchParams(dealId ? { deal_id: String(dealId) } : { customer_id: String(customerId) })}`) })
  const [f, setF] = useState({ kind: 'note', body: '', due_at: '' })
  const add = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/crm/atividades`, { method: 'POST', body: { deal_id: dealId, customer_id: customerId, kind: f.kind, body: f.body, due_at: f.due_at || null } }),
    onSuccess: () => { setF({ kind: 'note', body: '', due_at: '' }); void r.refetch() } })
  const done = useMutation({ mutationFn: (aid: number) => api(`/marceneiro/painel/${id}/crm/atividades/${aid}/feita`, { method: 'POST' }), onSuccess: () => { void r.refetch() } })
  return (
    <div className="mt-6">
      <h4 className="font-black">Histórico e próximas ações</h4>
      {crmCan(perms, true) && <form onSubmit={(e) => { e.preventDefault(); add.mutate() }} className="mt-2 space-y-2">
        <div className="flex flex-wrap gap-1">{Object.entries(kinds).map(([k, v]) => <button key={k} type="button" aria-pressed={f.kind === k} onClick={() => setF({ ...f, kind: k })} className={`chip ${f.kind === k ? 'chip-active' : ''}`}>{v}</button>)}</div>
        <textarea required minLength={2} maxLength={3000} rows={2} value={f.body} onChange={(e) => setF({ ...f, body: e.target.value })} placeholder="O que foi conversado ou o que fazer" className="field py-2" />
        <div className="flex flex-wrap items-center gap-2"><label className="text-sm muted">Lembrar em <input type="datetime-local" value={f.due_at} onChange={(e) => setF({ ...f, due_at: e.target.value })} className="field mt-0.5 w-auto" /></label>
          <button className="btn-primary ml-auto" disabled={add.isPending}>{f.due_at ? 'Agendar' : 'Registrar'}</button></div>
        <ErrorNote error={add.error} />
      </form>}
      <ul className="mt-3 space-y-2">{r.data?.data.map((a) => (
        <li key={a.id} className={`rounded-xl p-3 text-sm ${a.done_at ? 'bg-black/[0.03] dark:bg-white/[0.04]' : 'border border-brand bg-brand/10'}`}>
          <p className="flex items-center gap-2"><b>{a.kind_label}</b><span className="text-xs muted">{a.user} · {dt(a.at)}</span>
            {!a.done_at && crmCan(perms, true) && <button type="button" onClick={() => done.mutate(a.id)} className="ml-auto flex items-center gap-1 text-xs underline"><Check size={12} /> feita</button>}</p>
          <p className="mt-1 whitespace-pre-line">{a.body}</p>
          {a.due_at && !a.done_at && <p className={`mt-1 text-xs ${new Date(a.due_at) < new Date() ? 'font-bold text-alert' : 'muted'}`}>Para {dt(a.due_at)}</p>}
        </li>
      ))}{r.data && !r.data.data.length && <li className="text-sm muted">Nada registrado ainda.</li>}</ul>
    </div>
  )
}

function PipelineEditor({ pipe, onClose, onSaved }: { pipe: Pipeline | null; onClose: () => void; onSaved: (id: number) => void }) {
  const { id } = usePanel()
  const [name, setName] = useState(pipe?.name ?? '')
  const [stages, setStages] = useState<{ id?: number; name: string; kind: Stage['kind'] }[]>(() => pipe?.stages.map((s) => ({ id: s.id, name: s.name, kind: s.kind })) ?? [{ name: 'Novo lead', kind: 'open' }, { name: 'Negociação', kind: 'open' }, { name: 'Venda realizada', kind: 'won' }, { name: 'Perdido', kind: 'lost' }])
  const save = useMutation({ mutationFn: () => api<{ data: { id: number } }>(`/marceneiro/painel/${id}/crm/funis${pipe ? `/${pipe.id}` : ''}`, { method: pipe ? 'PUT' : 'POST', body: { name, stages } }), onSuccess: (r) => onSaved(r.data.id) })
  const mv = (i: number, d: number) => { const n = [...stages]; const [x] = n.splice(i, 1); n.splice(i + d, 0, x); setStages(n) }
  return (
    <Sheet title={pipe ? `Etapas de “${pipe.name}”` : 'Novo funil'} onClose={onClose}>
      <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="space-y-3">
        <Field label="Nome do funil"><input required minLength={2} maxLength={60} value={name} onChange={(e) => setName(e.target.value)} className="field" /></Field>
        <ul className="space-y-2">{stages.map((s, i) => (
          <li key={i} className="flex items-center gap-1">
            <input aria-label={`Etapa ${i + 1}`} required minLength={2} maxLength={60} value={s.name} onChange={(e) => setStages(stages.map((x, n) => (n === i ? { ...x, name: e.target.value } : x)))} className="field min-h-10" />
            <select aria-label="Tipo da etapa" value={s.kind} onChange={(e) => setStages(stages.map((x, n) => (n === i ? { ...x, kind: e.target.value as Stage['kind'] } : x)))} className="field min-h-10 w-28"><option value="open">Em aberto</option><option value="won">Ganho</option><option value="lost">Perdido</option></select>
            <button type="button" onClick={() => mv(i, -1)} disabled={i === 0} aria-label="Subir" className="rounded p-1.5 disabled:opacity-30"><ArrowUp size={16} /></button>
            <button type="button" onClick={() => mv(i, 1)} disabled={i === stages.length - 1} aria-label="Descer" className="rounded p-1.5 disabled:opacity-30"><ArrowDown size={16} /></button>
            <button type="button" onClick={() => setStages(stages.filter((_, n) => n !== i))} aria-label="Apagar etapa" className="rounded p-1.5"><Trash2 size={16} /></button>
          </li>))}</ul>
        <button type="button" onClick={() => setStages([...stages, { name: '', kind: 'open' }])} className="btn-ghost w-full"><Plus size={16} /> Etapa</button>
        <p className="text-xs muted">Etapa com negócios não pode ser apagada — mova os negócios antes.</p>
        <ErrorNote error={save.error} />
        <button className="btn-primary w-full" disabled={save.isPending}>Salvar</button>
      </form>
    </Sheet>
  )
}

// ------------------------------------------------------------------ cliente 360°

type C360 = {
  customer: { id: number; name: string; person_type: 'pf' | 'pj'; document_masked: string | null; email: string | null; phone: string | null; address: string | null; contact_name: string | null; city: string | null
    municipality_id: number | null; neighborhood: string | null; source: string; source_label: string; tags: string[]; notes: string | null; preferences: { materials?: string[]; finishes?: string[]; notes?: string | null }; marketplace_user: boolean }
  credit_cents: number | null; pos_sales: { id: number; code: string; status: string; total_cents: number; at: string | null }[]; orders: { id: number; code: string; status: string; total_cents: number; at: string | null }[]
  projects: { id: number; title: string; status: string; at: string | null }[]; requests: { id: number; title: string; status: string; at: string | null }[]; visits: { id: number; kind: string; status: string; at: string | null }[]
  warranties: { id: number; order_id: number; ends_on: string | null; status: string }[]; deals: Deal[]; activities: Activity[]
}

/** Ficha do cliente (seção 13): cadastro PF/PJ, crédito, compras, projetos, pedidos, visitas, garantias, negócios e histórico. */
export function PanelCustomer360() {
  const { id, perms } = usePanel()
  const { cid } = useParams()
  const r = useQuery({ queryKey: ['mc-c360', id, cid], queryFn: () => api<{ data: C360 }>(`/marceneiro/painel/${id}/crm/clientes/${cid}`) })
  const meta = useQuery({ queryKey: ['mc-crm-pipes', id], queryFn: () => api<{ data: Pipeline[]; meta: Meta }>(`/marceneiro/painel/${id}/crm/funis`) })
  const [edit, setEdit] = useState(false)
  const c = r.data?.data
  if (r.error) return <ErrorNote error={r.error} />
  if (!c) return <p className="muted">Carregando…</p>
  const k = c.customer
  const sections: [string, number, React.ReactNode][] = [
    ['Compras no balcão', c.pos_sales.length, c.pos_sales.map((s) => <li key={s.id} className="flex justify-between"><span>{s.code} · {dt(s.at)}{s.status === 'cancelled' ? ' (cancelada)' : ''}</span><b>{brl(s.total_cents)}</b></li>)],
    ['Pedidos do marketplace', c.orders.length, c.orders.map((o) => <li key={o.id} className="flex justify-between"><Link to={`/painel/${id}/vendas`} className="underline">{o.code}</Link><span>{st(o.status)}</span><b>{brl(o.total_cents)}</b></li>)],
    ['Projetos', c.projects.length, c.projects.map((p) => <li key={p.id}><Link to={`/painel/${id}/projetos/${p.id}`} className="underline">{p.title}</Link> <span className="muted">· {st(p.status)}</span></li>)],
    ['Pedidos de orçamento', c.requests.length, c.requests.map((x) => <li key={x.id}>{x.title} <span className="muted">· {st(x.status)} · {dt(x.at)}</span></li>)],
    ['Visitas e montagens', c.visits.length, c.visits.map((v) => <li key={v.id}>{v.kind === 'assembly' ? 'Montagem' : 'Visita técnica'} · {dt(v.at)} <span className="muted">· {st(v.status)}</span></li>)],
    ['Garantias', c.warranties.length, c.warranties.map((w) => <li key={w.id}>Pedido #{w.order_id} · até {w.ends_on?.split('-').reverse().join('/')} <span className="muted">· {st(w.status)}</span></li>)],
    ['Negócios no funil', c.deals.length, c.deals.map((d) => <li key={d.id} className="flex justify-between"><span>{d.title}{d.closed_at ? ' (fechado)' : ''}</span>{d.value_cents != null && <b>{brl(d.value_cents)}</b>}</li>)],
  ]
  return (
    <>
      <div className="flex flex-wrap items-center gap-2">
        <Link to={`/painel/${id}/clientes`} className="text-sm underline">Clientes</Link>
        <h2 className="w-full text-2xl font-black">{k.name}</h2>
        <span className="chip">{k.person_type === 'pj' ? 'Pessoa jurídica' : 'Pessoa física'}</span>{k.document_masked && <span className="chip">{k.document_masked}</span>}
        <span className="chip">{k.source_label}</span>{k.marketplace_user && <span className="chip">Conta no marketplace</span>}
        {can(perms, 'customers.manage') && <button type="button" onClick={() => setEdit(!edit)} className="btn-ghost ml-auto min-h-10 text-sm">{edit ? 'Fechar edição' : 'Editar cadastro'}</button>}
      </div>
      {edit ? <CustomerForm c={c} onSaved={() => { setEdit(false); void r.refetch() }} /> : (
        <div className="grid gap-3 md:grid-cols-3">
          <Box><p className="text-sm muted">Contato</p><p>{k.phone ?? '—'}</p><p className="break-all">{k.email ?? '—'}</p>{k.contact_name && <p className="text-sm">Responsável: {k.contact_name}</p>}</Box>
          <Box><p className="text-sm muted">Endereço</p><p>{k.address ?? '—'}</p><p className="text-sm muted">{[k.neighborhood, k.city].filter(Boolean).join(' · ')}</p></Box>
          <Box><p className="text-sm muted">Crédito na loja</p><p className="text-2xl font-black">{c.credit_cents == null ? '—' : brl(c.credit_cents)}</p>
            {(k.preferences.materials?.length || k.preferences.finishes?.length) ? <p className="mt-1 text-sm">Gosta de: {[...(k.preferences.materials ?? []), ...(k.preferences.finishes ?? [])].join(', ')}</p> : null}</Box>
        </div>
      )}
      {k.notes && !edit && <Box><p className="whitespace-pre-line text-sm">{k.notes}</p></Box>}
      <div className="grid gap-3 lg:grid-cols-2">{sections.filter(([, n]) => n > 0).map(([t, n, items]) => (
        <Box key={t}><h3 className="font-black">{t} <span className="text-sm font-normal muted">({n})</span></h3><ul className="mt-2 space-y-1 text-sm">{items}</ul></Box>
      ))}</div>
      {meta.data && <Box><Activities dealId={null} customerId={k.id} kinds={meta.data.meta.activity_kinds} /></Box>}
    </>
  )
}

function CustomerForm({ c, onSaved }: { c: C360; onSaved: () => void }) {
  const { id } = usePanel()
  const k = c.customer
  const meta = useQuery({ queryKey: ['mc-crm-pipes', id], queryFn: () => api<{ data: Pipeline[]; meta: Meta }>(`/marceneiro/painel/${id}/crm/funis`) })
  const [f, setF] = useState({ name: k.name, person_type: k.person_type, document: '', email: k.email ?? '', phone: k.phone ?? '', address: k.address ?? '', contact_name: k.contact_name ?? '',
    municipality_id: k.municipality_id, neighborhood: k.neighborhood ?? '', source: k.source, tags: k.tags.join(', '), notes: k.notes ?? '',
    materials: (k.preferences.materials ?? []).join(', '), finishes: (k.preferences.finishes ?? []).join(', '), pref_notes: k.preferences.notes ?? '' })
  const list = (v: string) => v.split(',').map((x) => x.trim()).filter(Boolean).slice(0, 20)
  const save = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/clientes/${k.id}`, { method: 'PUT', body: {
    name: f.name, person_type: f.person_type, ...(f.document ? { document: f.document } : {}), email: f.email || null, phone: f.phone || null, address: f.address || null, contact_name: f.contact_name || null,
    municipality_id: f.municipality_id, neighborhood: f.neighborhood || null, source: f.source, tags: list(f.tags).slice(0, 10), notes: f.notes || null,
    preferences: { materials: list(f.materials), finishes: list(f.finishes), notes: f.pref_notes || null } } }), onSuccess: onSaved })
  const sources = useMemo(() => meta.data?.meta.sources ?? {}, [meta.data])
  return (
    <Box>
      <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="grid gap-3 md:grid-cols-2">
        <Field label="Nome ou razão social"><input required maxLength={120} value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} className="field" /></Field>
        <Field label="Tipo"><select value={f.person_type} onChange={(e) => setF({ ...f, person_type: e.target.value as 'pf' | 'pj' })} className="field"><option value="pf">Pessoa física</option><option value="pj">Pessoa jurídica</option></select></Field>
        <Field label={f.person_type === 'pj' ? 'CNPJ' : 'CPF'} hint={k.document_masked ? `Atual: ${k.document_masked}. Vazio = manter.` : 'Guardado criptografado; aparece mascarado.'}><input inputMode="numeric" value={f.document} onChange={(e) => setF({ ...f, document: e.target.value })} className="field" /></Field>
        {f.person_type === 'pj' && <Field label="Contato responsável"><input maxLength={120} value={f.contact_name} onChange={(e) => setF({ ...f, contact_name: e.target.value })} className="field" /></Field>}
        <Field label="Telefone"><input inputMode="tel" value={f.phone} onChange={(e) => setF({ ...f, phone: e.target.value })} className="field" /></Field>
        <Field label="E-mail"><input type="email" value={f.email} onChange={(e) => setF({ ...f, email: e.target.value })} className="field" /></Field>
        <Field label="Endereço" className="md:col-span-2"><input maxLength={300} value={f.address} onChange={(e) => setF({ ...f, address: e.target.value })} className="field" /></Field>
        <div><CityPicker value={f.municipality_id} current={k.city ? { name: k.city.split('/')[0], uf: k.city.split('/')[1] ?? '' } : null} onChange={(v) => setF({ ...f, municipality_id: v })} /></div>
        <Field label="Bairro"><input maxLength={80} value={f.neighborhood} onChange={(e) => setF({ ...f, neighborhood: e.target.value })} className="field" /></Field>
        <Field label="Origem"><select value={f.source} onChange={(e) => setF({ ...f, source: e.target.value })} className="field">{Object.entries(sources).map(([kk, v]) => <option key={kk} value={kk}>{v}</option>)}</select></Field>
        <Field label="Etiquetas (vírgula)"><input value={f.tags} onChange={(e) => setF({ ...f, tags: e.target.value })} className="field" /></Field>
        <Field label="Materiais preferidos (vírgula)"><input value={f.materials} onChange={(e) => setF({ ...f, materials: e.target.value })} placeholder="MDF branco TX, freijó" className="field" /></Field>
        <Field label="Acabamentos preferidos (vírgula)"><input value={f.finishes} onChange={(e) => setF({ ...f, finishes: e.target.value })} placeholder="laca fosca, puxador cava" className="field" /></Field>
        <Field label="Observações" className="md:col-span-2"><textarea maxLength={3000} rows={3} value={f.notes} onChange={(e) => setF({ ...f, notes: e.target.value })} className="field py-2" /></Field>
        <ErrorNote error={save.error} />
        <div className="md:col-span-2"><button className="btn-primary" disabled={save.isPending}>Salvar cadastro</button></div>
      </form>
    </Box>
  )
}
