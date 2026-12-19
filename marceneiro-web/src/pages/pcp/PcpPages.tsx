import { Comments } from '@/components/Comments'
import { useMemo, useState } from 'react'
import { Link } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { AlertTriangle, CalendarClock, Camera, Check, ChevronLeft, ChevronRight, ClipboardCheck, Lock, Pause, Play, Plus, RotateCcw, SkipForward, Tag, Unlock } from 'lucide-react'
import { api, apiUpload } from '@/services/api'
import { brl, can } from '@/lib'
import { Box, Empty, ErrorNote, Field } from '@/components/Bits'
import { usePanel } from '@/pages/PanelPages'
import { InspectForm } from './QualityPages'
import { day, isoDay, mins, OP_TONE, type Op, type OpType, type Piece, PieceLabels, type PoRow, PRIO, PrivatePhoto, Side, usePcpMeta, when } from './common'

type Tab = 'prioridades' | 'quadro' | 'calendario' | 'gantt' | 'capacidade' | 'config'
const TABS: [Tab, string][] = [['prioridades', 'Prioridades'], ['quadro', 'Quadro de etapas'], ['calendario', 'Calendário'], ['gantt', 'Cronograma'], ['capacidade', 'Capacidade'], ['config', 'Etapas e expediente']]

/** PCP (ADR-077, seção 20). */
export function PanelPcp() {
  const { perms } = usePanel()
  const [tab, setTab] = useState<Tab>('prioridades')
  const [open, setOpen] = useState<number | null>(null)
  if (!can(perms, 'production.view')) return <Empty title="Seu acesso não inclui a produção." />
  return (
    <>
      <div className="flex flex-wrap items-center gap-2"><h2 className="text-xl font-black">Planejamento da produção (PCP)</h2>
        <Link to="../chao-de-fabrica" relative="path" className="btn-ghost ml-auto min-h-10 text-sm"><Tag size={16} /> Chão de fábrica (QR)</Link></div>
      <div role="tablist" className="-mx-1 flex gap-1 overflow-x-auto px-1 pb-1">{TABS.filter(([t]) => t !== 'config' || can(perms, 'production.manage')).map(([t, l]) => (
        <button key={t} role="tab" aria-selected={tab === t} onClick={() => setTab(t)} className={`chip shrink-0 ${tab === t ? 'chip-active' : ''}`}>{l}</button>))}</div>
      {tab === 'prioridades' ? <Priorities onOpen={setOpen} /> : tab === 'quadro' ? <OpBoard onOpen={setOpen} /> : tab === 'calendario' ? <CalendarTab onOpen={setOpen} />
        : tab === 'gantt' ? <GanttTab onOpen={setOpen} /> : tab === 'capacidade' ? <CapacityTab /> : <ConfigTab />}
      {open && <OrderSide poId={open} onClose={() => setOpen(null)} />}
    </>
  )
}

function Priorities({ onOpen }: { onOpen: (id: number) => void }) {
  const { id, perms } = usePanel()
  const [plan, setPlan] = useState(false)
  const r = useQuery({ queryKey: ['mc-pcp-orders', id], queryFn: () => api<{ data: PoRow[] }>(`/marceneiro/painel/${id}/pcp/ordens`) })
  const list = r.data?.data ?? []
  return (
    <>
      <div className="flex flex-wrap items-center gap-2"><p className="text-sm muted">{list.length} ordem(ns) em aberto · ordenadas por prioridade e prazo</p>
        {can(perms, 'production.manage') && <button type="button" onClick={() => setPlan(true)} className="btn-primary ml-auto min-h-10 text-sm"><CalendarClock size={16} /> Programar produção</button>}</div>
      <ErrorNote error={r.error} />
      {r.data && !list.length && <Empty title="Nenhuma ordem de produção aberta.">As ordens nascem quando o pedido entra em produção.</Empty>}
      <ul className="space-y-2">{list.map((o) => (
        <li key={o.id}><button type="button" onClick={() => onOpen(o.id)} className="surface flex w-full flex-wrap items-center gap-x-3 gap-y-1 p-3 text-left hover:ring-2 hover:ring-wood/40">
          <span className={`chip ${PRIO[o.priority]?.[1] ?? ''}`}>{PRIO[o.priority]?.[0]}</span>
          <b>{o.code}</b>
          <span className="min-w-0 flex-1 text-sm">{o.project?.title ?? 'Sem projeto'}{o.order?.customer ? ` · ${o.order.customer}` : ''}</span>
          {o.open_ncs > 0 && <span className="chip border-alert text-alert"><AlertTriangle size={14} /> {o.open_ncs} NC</span>}
          {!o.released_at ? <span className={`chip ${o.validated ? '' : 'border-alert text-alert'}`}><Lock size={14} /> {o.validated ? 'Aguardando liberação' : 'Sem validação técnica'}</span> : null}
          <span className="w-full text-sm muted sm:w-auto">{o.current ? `Agora: ${o.current.name}` : o.operations ? 'Etapas concluídas' : 'Sem etapas'}</span>
          <span className="flex w-full items-center gap-2 sm:w-48"><span className="h-2 flex-1 overflow-hidden rounded bg-black/10 dark:bg-white/10"><span className="block h-full bg-ok" style={{ width: `${o.operations ? (o.done * 100) / o.operations : 0}%` }} /></span>
            <span className="text-xs tabular-nums">{o.done}/{o.operations}</span></span>
          <span className={`text-sm ${o.late ? 'font-bold text-alert' : 'muted'}`}>{o.due_on ? `prazo ${day(o.due_on)}` : 'sem prazo'}{o.planned_end ? ` · fim previsto ${day(o.planned_end)}` : ''}</span>
        </button></li>))}</ul>
      {plan && <ScheduleSide onClose={() => setPlan(false)} />}
    </>
  )
}

type SchedResult = { operations: { id: number; name: string; order: string; start: string; end: string; late: boolean }[]; late_orders: string[]; without_time: { id: number; name: string; order: string }[]
  unscheduled: number[]; applied: boolean; waiting_release: string[] }

function ScheduleSide({ onClose }: { onClose: () => void }) {
  const { id } = usePanel()
  const qc = useQueryClient()
  const run = useMutation({ mutationFn: (apply: boolean) => api<{ data: SchedResult }>(`/marceneiro/painel/${id}/pcp/programar`, { method: 'POST', body: { apply } }),
    onSuccess: (r) => { if (r.data.applied) void qc.invalidateQueries({ predicate: (q) => String(q.queryKey[0]).startsWith('mc-pcp') }) } })
  const d = run.data?.data
  return (
    <Side title="Programar produção" onClose={onClose} wide>
      <p className="text-sm">Calcula início e fim de cada etapa aberta das ordens <b>liberadas</b>, respeitando prioridade, prazo, dependências, a capacidade diária de cada máquina e o expediente. Uma máquina faz uma etapa por vez.</p>
      <div className="mt-3 flex gap-2"><button type="button" onClick={() => run.mutate(false)} disabled={run.isPending} className="btn-ghost min-h-10 text-sm">Ver prévia</button>
        <button type="button" onClick={() => run.mutate(true)} disabled={run.isPending} className="btn-primary min-h-10 text-sm">Programar e gravar datas</button></div>
      <ErrorNote error={run.error} />
      {d && <div className="mt-4 space-y-3">
        {d.applied && <p className="text-sm text-ok">Datas gravadas em {d.operations.length} etapa(s).</p>}
        {!!d.late_orders.length && <p className="rounded-xl border border-alert p-3 text-sm text-alert"><AlertTriangle size={14} className="inline" /> Passam do prazo: {d.late_orders.join(', ')}. Suba a prioridade, mude máquinas ou combine novo prazo.</p>}
        {!!d.without_time.length && <p className="rounded-xl border border-amber-500 p-3 text-sm">Sem tempo estimado (contadas como 0 min): {d.without_time.map((o) => `${o.order} · ${o.name}`).join('; ')}. Informe o tempo em <i>Etapas e expediente</i> ou na própria etapa.</p>}
        {!!d.waiting_release.length && <p className="text-sm muted">Fora da programação (não liberadas): {d.waiting_release.join(', ')}.</p>}
        {!!d.unscheduled.length && <p className="text-sm text-alert">{d.unscheduled.length} etapa(s) com dependência circular ficaram de fora.</p>}
        <table className="w-full text-sm"><thead><tr className="text-left muted"><th>Ordem</th><th>Etapa</th><th>Início</th><th>Fim</th></tr></thead>
          <tbody>{d.operations.slice().sort((a, b) => a.start.localeCompare(b.start)).map((o) => <tr key={o.id} className={`border-t border-black/5 dark:border-white/10 ${o.late ? 'text-alert' : ''}`}>
            <td className="py-1">{o.order}</td><td>{o.name}</td><td>{when(o.start)}</td><td>{when(o.end)}</td></tr>)}</tbody></table>
      </div>}
    </Side>
  )
}

type OrderView = { id: number; code: string; stage: string; priority: number; due_on: string | null; notes: string | null; planned_start: string | null; planned_end: string | null
  released_at: string | null; release_block: string | null; order: { id: number; code: string; status: string; customer: string | null } | null
  project: { id: number; title: string; code: string; validated: boolean } | null; operations: Op[]; pieces: { total: number; by_step: Record<string, number> }
  labor: { cents: number; complete: boolean } | null; inspections: { id: number; kind: string; kind_label: string; passed: boolean; operation_id: number | null; user: string | null; at: string | null }[]
  nonconformities: { id: number; code: string; cause_label: string; status: string; severity: string }[]; members: Record<string, string | null>; centers: Record<string, string> }

function OrderSide({ poId, onClose }: { poId: number; onClose: () => void }) {
  const { id, perms } = usePanel()
  const qc = useQueryClient()
  const meta = usePcpMeta()
  const manage = can(perms, 'production.manage')
  const key = ['mc-pcp-order', id, poId]
  const r = useQuery({ queryKey: key, queryFn: () => api<{ data: OrderView }>(`/marceneiro/painel/${id}/pcp/ordens/${poId}`) })
  const refresh = () => { void qc.invalidateQueries({ predicate: (q) => String(q.queryKey[0]).startsWith('mc-pcp') }) }
  const base = `/marceneiro/painel/${id}/pcp`
  const [pick, setPick] = useState<number[] | null>(null)
  const [labels, setLabels] = useState<{ pieces: Piece[]; customer: string | null } | null>(null)
  const [inspect, setInspect] = useState<Op | null>(null)
  const [addName, setAddName] = useState('')
  const gen = useMutation({ mutationFn: () => api(`${base}/ordens/${poId}/gerar-etapas`, { method: 'POST', body: { type_ids: pick } }), onSuccess: refresh })
  const release = useMutation({ mutationFn: () => api(`${base}/ordens/${poId}/liberar`, { method: 'POST' }), onSuccess: refresh })
  const upd = useMutation({ mutationFn: (b: Record<string, unknown>) => api(`${base}/ordens/${poId}`, { method: 'PUT', body: b }), onSuccess: refresh })
  const add = useMutation({ mutationFn: () => api(`${base}/ordens/${poId}/etapas`, { method: 'POST', body: { name: addName } }), onSuccess: () => { setAddName(''); refresh() } })
  const genPieces = useMutation({ mutationFn: () => api<{ data: { created: number } }>(`${base}/ordens/${poId}/pecas/gerar`, { method: 'POST' }), onSuccess: refresh })
  const loadLabels = useMutation({ mutationFn: () => api<{ data: { order: { customer: string | null }; pieces: Piece[] } }>(`${base}/ordens/${poId}/pecas`),
    onSuccess: (x) => setLabels({ pieces: x.data.pieces.filter((p) => p.status !== 'scrapped'), customer: x.data.order.customer }) })
  const o = r.data?.data
  const types = (meta.data?.data.types ?? []).filter((t) => t.active)
  const sel = pick ?? types.filter((t) => t.default_on).map((t) => t.id)
  return (
    <Side title={o ? `Ordem ${o.code}` : 'Ordem de produção'} onClose={onClose} wide>
      <ErrorNote error={r.error} />
      {o && <div className="space-y-4">
        <p className="text-sm">{o.project ? <Link className="underline" to={`../projetos/${o.project.id}`} relative="path">{o.project.title}</Link> : 'Sem projeto'}{o.order ? ` · pedido ${o.order.code}` : ''}{o.order?.customer ? ` · ${o.order.customer}` : ''}</p>
        <div className="flex flex-wrap items-end gap-2">
          <Field label="Prioridade"><select disabled={!manage} value={o.priority} onChange={(e) => upd.mutate({ priority: Number(e.target.value) })} className="field w-auto">{[1, 2, 3, 4, 5].map((p) => <option key={p} value={p}>{PRIO[p][0]}</option>)}</select></Field>
          <Field label="Prazo"><input type="date" disabled={!manage} defaultValue={o.due_on ?? ''} onBlur={(e) => e.target.value !== (o.due_on ?? '') && upd.mutate({ due_on: e.target.value || null })} className="field w-auto" /></Field>
          <p className="pb-2 text-sm muted">{o.planned_start ? `Programada ${day(o.planned_start)} → ${day(o.planned_end)}` : 'Ainda não programada'}</p>
        </div>
        {o.released_at ? <p className="flex items-center gap-1 text-sm text-ok"><Unlock size={14} /> Liberada para fabricação em {when(o.released_at)}</p>
          : <div className="rounded-xl border border-black/10 p-3 dark:border-white/10"><p className="flex items-center gap-1 text-sm font-bold"><Lock size={14} /> Fabricação não liberada</p>
            {o.release_block ? <p className="text-sm text-alert">{o.release_block}</p> : <p className="text-sm muted">Tudo pronto para liberar.</p>}
            {manage && <button type="button" disabled={!!o.release_block || release.isPending} onClick={() => release.mutate()} className="btn-primary mt-2 min-h-10 text-sm"><Unlock size={16} /> Liberar fabricação</button>}
            <ErrorNote error={release.error} /></div>}
        {o.labor && <p className="text-sm">Mão de obra apontada: <b>{brl(o.labor.cents)}</b>{!o.labor.complete && <span className="muted"> (há máquina sem custo/hora ou etapa sem máquina)</span>}</p>}
        <ErrorNote error={upd.error} />

        {!o.operations.length ? <Box><h4 className="font-black">Etapas desta ordem</h4><p className="text-sm muted">Escolha as etapas; cada uma começa quando a anterior termina (dá para ajustar depois).</p>
          <ul className="mt-2 grid gap-1 sm:grid-cols-2">{types.map((t) => <li key={t.id}><label className="flex items-center gap-2 text-sm"><input type="checkbox" disabled={!manage} checked={sel.includes(t.id)}
            onChange={(e) => setPick(e.target.checked ? [...sel, t.id] : sel.filter((x) => x !== t.id))} /> {t.name}{t.default_minutes == null && <span className="text-xs muted">· sem tempo</span>}</label></li>)}</ul>
          {manage && <button type="button" onClick={() => gen.mutate()} disabled={!sel.length || gen.isPending} className="btn-primary mt-3 min-h-10 text-sm">Criar {sel.length} etapa(s)</button>}
          <ErrorNote error={gen.error} /></Box>
          : <ol className="space-y-2">{o.operations.map((op) => <OpCard key={op.id} op={op} all={o.operations} members={o.members} centers={o.centers} released={!!o.released_at} onChanged={refresh} onInspect={() => setInspect(op)}
            inspections={o.inspections.filter((i) => i.operation_id === op.id)} />)}</ol>}
        {manage && !!o.operations.length && <form onSubmit={(e) => { e.preventDefault(); add.mutate() }} className="flex gap-2"><input value={addName} onChange={(e) => setAddName(e.target.value)} required maxLength={60} placeholder="Nova etapa (ex.: Pintura externa)" className="field" />
          <button className="btn-ghost min-h-10 shrink-0 text-sm"><Plus size={16} /> Etapa</button></form>}

        <Box><div className="flex flex-wrap items-center gap-2"><h4 className="font-black">Peças rastreáveis</h4><span className="text-sm muted">{o.pieces.total} peça(s)</span>
          {manage && <button type="button" onClick={() => genPieces.mutate()} className="btn-ghost ml-auto min-h-9 text-sm">Buscar peças do plano final</button>}
          {o.pieces.total > 0 && <button type="button" onClick={() => loadLabels.mutate()} className="btn-ghost min-h-9 text-sm"><Tag size={16} /> Etiquetas com QR</button>}</div>
          {genPieces.data && <p className="text-sm">{genPieces.data.data.created ? `${genPieces.data.data.created} peça(s) criada(s).` : 'Nenhuma peça nova (precisa do plano de corte final).'}</p>}
          {o.pieces.total > 0 && <p className="mt-1 text-sm muted">{Object.entries(o.pieces.by_step).map(([s, n]) => `${s === 'none' ? 'sem leitura' : meta.data?.data.piece_steps[s] ?? s}: ${n}`).join(' · ')}</p>}
          <ErrorNote error={genPieces.error ?? loadLabels.error} /></Box>

        {(!!o.inspections.length || !!o.nonconformities.length) && <Box><h4 className="font-black">Qualidade</h4>
          <ul className="mt-1 text-sm">{o.inspections.map((i) => <li key={i.id}>{i.passed ? '✓' : '✗'} {i.kind_label} · {i.user} · {when(i.at)}</li>)}</ul>
          {!!o.nonconformities.length && <p className="mt-2 text-sm">Não conformidades: {o.nonconformities.map((n) => `${n.code} (${n.cause_label}, ${n.status === 'closed' ? 'encerrada' : n.status === 'rework' ? 'em retrabalho' : 'aberta'})`).join('; ')} — <Link to="../qualidade" relative="path" className="underline">tratar em Qualidade</Link></p>}</Box>}
        <Box><Comments w={id} type="production_order" id={o.id} /></Box>
      </div>}
      {labels && o && <PieceLabels pieces={labels.pieces} order={o.code} customer={labels.customer} onClose={() => setLabels(null)} />}
      {inspect && o && <Side title={`Inspeção — ${inspect.name}`} onClose={() => setInspect(null)}><InspectForm poId={o.id} op={inspect} onDone={() => { setInspect(null); refresh() }} /></Side>}
    </Side>
  )
}

function OpCard({ op, all, members, centers, released, onChanged, onInspect, inspections }: { op: Op; all: Op[]; members: Record<string, string | null>; centers: Record<string, string>; released: boolean
  onChanged: () => void; onInspect: () => void; inspections: { passed: boolean }[] }) {
  const { id, perms } = usePanel()
  const manage = can(perms, 'production.manage')
  const meta = usePcpMeta()
  const [open, setOpen] = useState(op.status === 'in_progress' || op.status === 'paused')
  const base = `/marceneiro/painel/${id}/pcp/etapas/${op.id}`
  const act = useMutation({ mutationFn: (v: { a: string; note?: string }) => api(`${base}/${v.a}`, { method: 'POST', body: { note: v.note ?? null } }), onSuccess: onChanged })
  const upd = useMutation({ mutationFn: (b: Record<string, unknown>) => api(base, { method: 'PUT', body: b }), onSuccess: onChanged })
  const check = useMutation({ mutationFn: (v: { index: number; done: boolean }) => api(`${base}/checklist`, { method: 'PUT', body: v }), onSuccess: onChanged })
  const photo = useMutation({ mutationFn: (f: File) => { const fd = new FormData(); fd.append('photo', f); return apiUpload(`${base}/fotos`, fd) }, onSuccess: onChanged })
  const deps = all.filter((x) => op.depends_on.includes(x.id))
  const blocked = deps.some((x) => x.status !== 'done' && x.status !== 'skipped')
  const askNote = (a: string, q: string) => { const n = window.prompt(q); if (n && n.trim()) act.mutate({ a, note: n.trim() }) }
  const lastInsp = inspections[0]
  return (
    <li className={`surface p-3 ${op.status === 'done' || op.status === 'skipped' ? 'opacity-80' : ''}`}>
      <button type="button" onClick={() => setOpen(!open)} className="flex w-full flex-wrap items-center gap-2 text-left">
        <b className="min-w-0 flex-1">{op.is_rework && <span className="text-alert">↻ </span>}{op.name}</b>
        <span className={`chip ${OP_TONE[op.status]}`}>{op.status_label}</span>
        <span className="w-full text-xs muted sm:w-auto">{[op.assigned, op.work_center, op.estimated_minutes != null ? `prev. ${mins(op.estimated_minutes)}` : 'sem tempo', op.actual_minutes ? `feito ${mins(op.actual_minutes)}` : null,
          op.planned_start ? `${when(op.planned_start)}→${when(op.planned_end)}` : null].filter(Boolean).join(' · ')}</span>
      </button>
      {open && <div className="mt-3 space-y-3 border-t border-black/5 pt-3 dark:border-white/10">
        {deps.length > 0 && <p className="text-xs muted">Depois de: {deps.map((d) => `${d.name}${d.status === 'done' || d.status === 'skipped' ? ' ✓' : ''}`).join(', ')}</p>}
        {manage && <div className="grid gap-2 sm:grid-cols-3">
          <Field label="Responsável"><select value={op.assigned_user_id ?? ''} onChange={(e) => upd.mutate({ assigned_user_id: e.target.value ? Number(e.target.value) : null })} className="field">
            <option value="">—</option>{Object.entries(members).map(([u, n]) => <option key={u} value={u}>{n}</option>)}</select></Field>
          <Field label="Máquina ou estação"><select value={op.work_center_id ?? ''} onChange={(e) => upd.mutate({ work_center_id: e.target.value ? Number(e.target.value) : null })} className="field">
            <option value="">—</option>{Object.entries(centers).map(([c, n]) => <option key={c} value={c}>{n}</option>)}</select></Field>
          <Field label="Tempo estimado (min)"><input inputMode="numeric" defaultValue={op.estimated_minutes ?? ''} onBlur={(e) => { const v = e.target.value.replace(/\D/g, ''); if (v !== String(op.estimated_minutes ?? '')) upd.mutate({ estimated_minutes: v ? Number(v) : null }) }} className="field" /></Field>
        </div>}
        {!!op.checklist.length && <ul className="space-y-1">{op.checklist.map((c, i) => <li key={i}><label className="flex items-start gap-2 text-sm"><input type="checkbox" className="mt-1" disabled={!manage || op.status === 'done'} checked={c.done}
          onChange={(e) => check.mutate({ index: i, done: e.target.checked })} /> {c.label}</label></li>)}</ul>}
        {op.quality_kind && <p className="flex flex-wrap items-center gap-2 text-sm"><ClipboardCheck size={14} /> Exige inspeção “{meta.data?.data.quality_kinds[op.quality_kind] ?? op.quality_kind}”:
          {lastInsp ? <b className={lastInsp.passed ? 'text-ok' : 'text-alert'}>{lastInsp.passed ? 'aprovada' : 'reprovada'}</b> : <span className="muted">pendente</span>}
          {can(perms, 'quality.manage') && op.status !== 'done' && <button type="button" onClick={onInspect} className="btn-ghost min-h-9 text-sm">Inspecionar</button>}</p>}
        {manage && <Field label="Observações"><textarea defaultValue={op.notes ?? ''} maxLength={2000} rows={2} onBlur={(e) => e.target.value !== (op.notes ?? '') && upd.mutate({ notes: e.target.value || null })} className="field" /></Field>}
        {!!op.photos?.length && <div className="flex flex-wrap gap-2">{op.photos.map((p) => <PrivatePhoto key={p} path={`/marceneiro/painel/${id}/pcp/fotos/${p}`} className="size-20" />)}</div>}
        {manage && <div className="flex flex-wrap gap-2">
          {op.status === 'pending' && <button type="button" disabled={!released || blocked || act.isPending} onClick={() => act.mutate({ a: 'iniciar' })} className="btn-primary min-h-10 text-sm"><Play size={16} /> Iniciar</button>}
          {op.status === 'paused' && <button type="button" onClick={() => act.mutate({ a: 'retomar' })} className="btn-primary min-h-10 text-sm"><Play size={16} /> Retomar</button>}
          {op.status === 'in_progress' && <button type="button" onClick={() => act.mutate({ a: 'pausar' })} className="btn-ghost min-h-10 text-sm"><Pause size={16} /> Pausar</button>}
          {(op.status === 'in_progress' || op.status === 'paused') && <button type="button" onClick={() => act.mutate({ a: 'concluir' })} className="btn-primary min-h-10 text-sm"><Check size={16} /> Concluir</button>}
          {op.status === 'pending' && <button type="button" onClick={() => askNote('dispensar', 'Por que esta etapa não será feita?')} className="btn-ghost min-h-10 text-sm"><SkipForward size={16} /> Dispensar</button>}
          {(op.status === 'done' || op.status === 'skipped') && <button type="button" onClick={() => askNote('reabrir', 'Motivo para reabrir:')} className="btn-ghost min-h-10 text-sm"><RotateCcw size={16} /> Reabrir</button>}
          <label className="btn-ghost min-h-10 cursor-pointer text-sm"><Camera size={16} /> Foto<input type="file" accept="image/*" capture="environment" className="sr-only" onChange={(e) => { const f = e.target.files?.[0]; if (f) photo.mutate(f); e.target.value = '' }} /></label>
        </div>}
        {!released && op.status === 'pending' && <p className="text-xs muted">A ordem precisa ser liberada para iniciar.</p>}
        <ErrorNote error={act.error ?? upd.error ?? check.error ?? photo.error} />
      </div>}
    </li>
  )
}

function useOps(params: string) {
  const { id } = usePanel()
  return useQuery({ queryKey: ['mc-pcp-ops', id, params], queryFn: () => api<{ data: Op[] }>(`/marceneiro/painel/${id}/pcp/etapas?${params}`) })
}

function OpBoard({ onOpen }: { onOpen: (id: number) => void }) {
  const [center, setCenter] = useState('')
  const r = useOps(`status=pending,in_progress,paused,done${center ? `&work_center_id=${center}` : ''}`)
  const list = r.data?.data ?? []
  const centers = useMemo(() => [...new Map(list.filter((o) => o.work_center_id).map((o) => [o.work_center_id!, o.work_center!])).entries()], [list])
  const cols: [string, string][] = [['pending', 'A fazer'], ['in_progress', 'Em andamento'], ['paused', 'Pausadas'], ['done', 'Concluídas (7 dias)']]
  return (
    <>
      <div className="flex flex-wrap gap-2"><select aria-label="Máquina" value={center} onChange={(e) => setCenter(e.target.value)} className="field w-auto"><option value="">Todas as máquinas</option>{centers.map(([c, n]) => <option key={c} value={c}>{n}</option>)}</select></div>
      <ErrorNote error={r.error} />
      <div className="-mx-1 flex gap-3 overflow-x-auto px-1 pb-2">{cols.map(([s, l]) => {
        const items = list.filter((o) => o.status === s && (s !== 'done' || (o.finished_at && Date.now() - new Date(o.finished_at).getTime() < 7 * 864e5)))
        return <section key={s} className="w-72 shrink-0 rounded-2xl bg-black/5 p-2 dark:bg-white/5"><h3 className="px-1 pb-2 text-sm font-black">{l} <span className="muted">{items.length}</span></h3>
          <ul className="space-y-2">{items.map((o) => <li key={o.id}><button type="button" onClick={() => o.order && onOpen(o.order.id)} className="surface block w-full p-2 text-left text-sm hover:ring-2 hover:ring-wood/40">
            <span className="flex items-center gap-1"><b>{o.order?.code}</b>{o.order && o.order.priority <= 2 && <span className={`chip px-1.5 py-0 text-xs ${PRIO[o.order.priority][1]}`}>{PRIO[o.order.priority][0]}</span>}</span>
            <span className="block">{o.is_rework ? '↻ ' : ''}{o.name}</span>
            <span className="block text-xs muted">{[o.assigned, o.work_center, o.planned_start ? when(o.planned_start) : null].filter(Boolean).join(' · ') || '—'}</span></button></li>)}</ul></section>
      })}</div>
    </>
  )
}

const monday = (d: Date) => { const x = new Date(d); x.setHours(0, 0, 0, 0); x.setDate(x.getDate() - ((x.getDay() + 6) % 7)); return x }
const addDays = (d: Date, n: number) => { const x = new Date(d); x.setDate(x.getDate() + n); return x }
const WD = ['seg', 'ter', 'qua', 'qui', 'sex', 'sáb', 'dom']

function WeekNav({ start, setStart, span }: { start: Date; setStart: (d: Date) => void; span: number }) {
  return <div className="flex items-center gap-2"><button type="button" aria-label="Anterior" onClick={() => setStart(addDays(start, -span))} className="btn-ghost min-h-9 px-2"><ChevronLeft size={18} /></button>
    <b className="text-sm">{start.toLocaleDateString('pt-BR')} – {addDays(start, span - 1).toLocaleDateString('pt-BR')}</b>
    <button type="button" aria-label="Próximo" onClick={() => setStart(addDays(start, span))} className="btn-ghost min-h-9 px-2"><ChevronRight size={18} /></button>
    <button type="button" onClick={() => setStart(monday(new Date()))} className="btn-ghost min-h-9 text-sm">Hoje</button></div>
}

function CalendarTab({ onOpen }: { onOpen: (id: number) => void }) {
  const [start, setStart] = useState(() => monday(new Date()))
  const r = useOps(`from=${isoDay(start)}&to=${isoDay(addDays(start, 6))}&status=pending,in_progress,paused,done`)
  const days = Array.from({ length: 7 }, (_, i) => addDays(start, i))
  const list = (r.data?.data ?? []).filter((o) => o.planned_start)
  return (
    <>
      <WeekNav start={start} setStart={setStart} span={7} />
      <ErrorNote error={r.error} />
      <div className="grid gap-2 md:grid-cols-7">{days.map((d, i) => {
        const items = list.filter((o) => isoDay(new Date(o.planned_start!)) <= isoDay(d) && isoDay(new Date(o.planned_end ?? o.planned_start!)) >= isoDay(d))
        return <section key={i} className={`min-w-0 rounded-2xl p-2 ${isoDay(d) === isoDay(new Date()) ? 'bg-wood/10 ring-2 ring-wood/40' : 'bg-black/5 dark:bg-white/5'}`}>
          <h3 className="pb-1 text-xs font-black uppercase">{WD[i]} {d.getDate()}/{d.getMonth() + 1}</h3>
          <ul className="space-y-1">{items.map((o) => <li key={o.id}><button type="button" onClick={() => o.order && onOpen(o.order.id)} className={`chip block w-full truncate text-left text-xs ${OP_TONE[o.status]}`} title={`${o.order?.code} · ${o.name}`}>
            {new Date(o.planned_start!).toDateString() === d.toDateString() ? new Date(o.planned_start!).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' }) + ' ' : '… '}{o.order?.code} · {o.name}</button></li>)}
            {!items.length && <li className="text-xs muted">—</li>}</ul></section>
      })}</div>
      {r.data && !list.length && <p className="text-sm muted">Nada programado nesta semana. Use <b>Programar produção</b> na aba Prioridades.</p>}
    </>
  )
}

function GanttTab({ onOpen }: { onOpen: (id: number) => void }) {
  const [start, setStart] = useState(() => monday(new Date()))
  const span = 14
  const end = addDays(start, span)
  const r = useOps(`from=${isoDay(start)}&to=${isoDay(addDays(start, span - 1))}&status=pending,in_progress,paused,done,skipped`)
  const rows = useMemo(() => {
    const by = new Map<number, { code: string; prio: number; due: string | null; ops: Op[] }>()
    for (const o of r.data?.data ?? []) {
      if (!o.order || !o.planned_start || !o.planned_end) continue
      const g = by.get(o.order.id) ?? { code: o.order.code, prio: o.order.priority, due: o.order.due_on, ops: [] }
      g.ops.push(o); by.set(o.order.id, g)
    }
    return [...by.entries()].sort((a, b) => a[1].prio - b[1].prio || a[1].code.localeCompare(b[1].code))
  }, [r.data])
  const pct = (iso: string) => Math.min(100, Math.max(0, ((new Date(iso).getTime() - start.getTime()) * 100) / (end.getTime() - start.getTime())))
  const tone: Record<string, string> = { pending: 'bg-neutral-400', in_progress: 'bg-sky-500', paused: 'bg-amber-500', done: 'bg-ok', skipped: 'bg-neutral-300' }
  return (
    <>
      <WeekNav start={start} setStart={setStart} span={span} />
      <ErrorNote error={r.error} />
      <div className="surface overflow-x-auto p-3"><div className="min-w-[720px]">
        <div className="ml-28 grid text-center text-[10px] muted" style={{ gridTemplateColumns: `repeat(${span}, 1fr)` }}>{Array.from({ length: span }, (_, i) => { const d = addDays(start, i); return <span key={i} className={d.getDay() % 6 === 0 ? 'opacity-50' : ''}>{WD[(d.getDay() + 6) % 7]} {d.getDate()}</span> })}</div>
        {rows.map(([poId, g]) => <div key={poId} className="flex items-center border-t border-black/5 py-1 dark:border-white/10">
          <button type="button" onClick={() => onOpen(poId)} className="w-28 shrink-0 truncate text-left text-sm font-bold underline-offset-2 hover:underline">{g.code}</button>
          <div className="relative h-7 flex-1 rounded bg-black/5 dark:bg-white/5">
            {g.due && pct(g.due + 'T23:59:59') < 100 && <span className="absolute top-0 h-full w-0.5 bg-alert" style={{ left: `${pct(g.due + 'T23:59:59')}%` }} title={`Prazo ${day(g.due)}`} />}
            {g.ops.map((o) => <span key={o.id} title={`${o.name}: ${when(o.planned_start)} → ${when(o.planned_end)} (${o.status_label})`} className={`absolute top-1 h-5 rounded ${tone[o.status]}`}
              style={{ left: `${pct(o.planned_start!)}%`, width: `${Math.max(0.6, pct(o.planned_end!) - pct(o.planned_start!))}%` }} />)}
          </div></div>)}
        {r.data && !rows.length && <p className="py-4 text-sm muted">Nenhuma etapa programada neste período.</p>}
      </div></div>
      <p className="text-xs muted">Cada barra é uma etapa (cinza a fazer, azul em andamento, amarelo pausada, verde concluída); a linha vermelha é o prazo.</p>
    </>
  )
}

type Cap = { days: { date: string; workday: boolean }[]; centers: { id: number; name: string; status: string; daily_minutes: number; load: number[] }[]; users: { id: number; name: string | null; load: number[] }[]
  unassigned: number; without_center: number }

function CapacityTab() {
  const { id } = usePanel()
  const [start, setStart] = useState(() => monday(new Date()))
  const span = 14
  const r = useQuery({ queryKey: ['mc-pcp-cap', id, isoDay(start)], queryFn: () => api<{ data: Cap }>(`/marceneiro/painel/${id}/pcp/capacidade?from=${isoDay(start)}&to=${isoDay(addDays(start, span - 1))}`) })
  const c = r.data?.data
  return (
    <>
      <WeekNav start={start} setStart={setStart} span={span} />
      <ErrorNote error={r.error} />
      {c && <div className="surface overflow-x-auto p-3"><table className="w-full min-w-[760px] text-xs">
        <thead><tr className="muted"><th className="text-left">Máquina / pessoa</th>{c.days.map((d) => <th key={d.date} className={`px-1 ${d.workday ? '' : 'opacity-50'}`}>{d.date.slice(8)}/{d.date.slice(5, 7)}</th>)}</tr></thead>
        <tbody>
          <tr><td colSpan={c.days.length + 1} className="pt-2 font-black">Máquinas e estações (uso da capacidade diária)</td></tr>
          {c.centers.map((x) => <tr key={x.id} className="border-t border-black/5 dark:border-white/10"><td className="pr-2">{x.name}<span className="block muted">{mins(x.daily_minutes)}/dia{x.status !== 'active' ? ' · em manutenção' : ''}</span></td>{x.load.map((v, i) => <CapCell key={i} v={v} cap={x.daily_minutes} work={c.days[i].workday} />)}</tr>)}
          {!c.centers.length && <tr><td colSpan={c.days.length + 1} className="muted">Nenhuma máquina cadastrada.</td></tr>}
          <tr><td colSpan={c.days.length + 1} className="pt-3 font-black">Pessoas (minutos programados)</td></tr>
          {c.users.map((x) => <tr key={x.id} className="border-t border-black/5 dark:border-white/10"><td className="pr-2">{x.name}</td>{x.load.map((v, i) => <CapCell key={i} v={v} cap={null} work={c.days[i].workday} />)}</tr>)}
          {!c.users.length && <tr><td colSpan={c.days.length + 1} className="muted">Nenhuma etapa programada com responsável.</td></tr>}
        </tbody></table>
        {(c.unassigned > 0 || c.without_center > 0) && <p className="mt-2 text-xs muted">{c.unassigned} etapa(s) sem responsável e {c.without_center} sem máquina no período.</p>}
      </div>}
      <p className="text-xs muted">Verde: folga · amarelo: acima de 85% · vermelho: acima da capacidade. A jornada de cada pessoa entra com o módulo de funcionários; por enquanto mostramos só os minutos.</p>
    </>
  )
}
function CapCell({ v, cap, work }: { v: number; cap: number | null; work: boolean }) {
  const p = cap ? v / cap : 0
  const bg = !work ? 'bg-black/5 dark:bg-white/5' : cap == null ? (v ? 'bg-sky-500/20' : '') : p > 1 ? 'bg-alert/30 font-bold text-alert' : p > 0.85 ? 'bg-amber-500/30' : v ? 'bg-ok/20' : ''
  return <td className={`px-1 py-1 text-center tabular-nums ${bg}`}>{v ? (cap ? `${Math.round(p * 100)}%` : mins(v)) : ''}</td>
}

function ConfigTab() {
  const { id } = usePanel()
  const qc = useQueryClient()
  const meta = usePcpMeta()
  const centers = useQuery({ queryKey: ['mc-machines', id], retry: false, queryFn: () => api<{ data: { id: number; name: string }[] }>(`/marceneiro/painel/${id}/maquinas`) })
  const m = meta.data?.data
  const [cal, setCal] = useState<{ workdays: number[]; day_start: string; day_minutes: string } | null>(null)
  const c = cal ?? (m ? { ...m.settings, day_minutes: String(m.settings.day_minutes) } : null)
  const refresh = () => { void qc.invalidateQueries({ queryKey: ['mc-pcp-meta', id] }) }
  const saveCal = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/pcp/config/calendario`, { method: 'PUT', body: { ...c, day_minutes: Number(c!.day_minutes) } }), onSuccess: () => { setCal(null); refresh() } })
  const saveType = useMutation({ mutationFn: (v: { id?: number; body: Record<string, unknown> }) => api(`/marceneiro/painel/${id}/pcp/config/etapas${v.id ? `/${v.id}` : ''}`, { method: v.id ? 'PUT' : 'POST', body: v.body }), onSuccess: refresh })
  const [edit, setEdit] = useState<OpType | 'new' | null>(null)
  if (!m || !c) return <ErrorNote error={meta.error} />
  return (
    <>
      <Box><h3 className="font-black">Expediente</h3><p className="text-sm muted">Usado na programação: dias úteis, início do dia e jornada de quem trabalha sem máquina definida.</p>
        <div className="mt-2 flex flex-wrap items-end gap-3">
          <div className="flex flex-wrap gap-1">{['seg', 'ter', 'qua', 'qui', 'sex', 'sáb', 'dom'].map((l, i) => <label key={l} className={`chip cursor-pointer ${c.workdays.includes(i + 1) ? 'chip-active' : ''}`}>
            <input type="checkbox" className="sr-only" checked={c.workdays.includes(i + 1)} onChange={(e) => setCal({ ...c, workdays: e.target.checked ? [...c.workdays, i + 1].sort() : c.workdays.filter((x) => x !== i + 1) })} />{l}</label>)}</div>
          <Field label="Início"><input type="time" value={c.day_start} onChange={(e) => setCal({ ...c, day_start: e.target.value })} className="field w-auto" /></Field>
          <Field label="Jornada (min)"><input inputMode="numeric" value={c.day_minutes} onChange={(e) => setCal({ ...c, day_minutes: e.target.value.replace(/\D/g, '') })} className="field w-24" /></Field>
          <button type="button" disabled={!cal || saveCal.isPending} onClick={() => saveCal.mutate()} className="btn-primary min-h-10 text-sm">Salvar</button></div>
        <ErrorNote error={saveCal.error} /></Box>
      <Box><div className="flex items-center gap-2"><h3 className="font-black">Etapas de fabricação</h3><button type="button" onClick={() => setEdit('new')} className="btn-ghost ml-auto min-h-9 text-sm"><Plus size={16} /> Nova etapa</button></div>
        <p className="text-sm muted">O tempo padrão vem em branco: informe o tempo médio de cada etapa na sua marcenaria para a programação ficar real.</p>
        <table className="mt-2 w-full text-sm"><thead><tr className="text-left muted"><th>Etapa</th><th>Tempo</th><th className="hidden sm:table-cell">Máquina</th><th className="hidden sm:table-cell">Inspeção</th><th>Padrão</th><th /></tr></thead>
          <tbody>{m.types.map((t) => <tr key={t.id} className={`border-t border-black/5 dark:border-white/10 ${t.active ? '' : 'opacity-50'}`}><td className="py-1.5">{t.name}</td><td>{mins(t.default_minutes)}</td>
            <td className="hidden sm:table-cell">{centers.data?.data.find((x) => x.id === t.default_work_center_id)?.name ?? '—'}</td><td className="hidden sm:table-cell">{t.quality_kind ? m.quality_kinds[t.quality_kind] : '—'}</td>
            <td>{t.default_on ? 'sim' : 'não'}</td><td className="text-right"><button type="button" onClick={() => setEdit(t)} className="text-xs underline">editar</button></td></tr>)}</tbody></table>
        <ErrorNote error={saveType.error} /></Box>
      {edit && <TypeSide t={edit === 'new' ? null : edit} centers={centers.data?.data ?? []} kinds={m.quality_kinds} onClose={() => setEdit(null)} onSave={(body) => saveType.mutate({ id: edit === 'new' ? undefined : edit.id, body }, { onSuccess: () => setEdit(null) })} />}
    </>
  )
}

function TypeSide({ t, centers, kinds, onClose, onSave }: { t: OpType | null; centers: { id: number; name: string }[]; kinds: Record<string, string>; onClose: () => void; onSave: (b: Record<string, unknown>) => void }) {
  const [f, setF] = useState({ name: t?.name ?? '', minutes: t?.default_minutes?.toString() ?? '', center: t?.default_work_center_id?.toString() ?? '', quality: t?.quality_kind ?? '', on: t?.default_on ?? true, active: t?.active ?? true, checklist: (t?.checklist ?? []).join('\n') })
  return (
    <Side title={t ? `Etapa: ${t.name}` : 'Nova etapa'} onClose={onClose}>
      <form onSubmit={(e) => { e.preventDefault(); onSave({ name: f.name, default_minutes: f.minutes ? Number(f.minutes) : null, default_work_center_id: f.center ? Number(f.center) : null, quality_kind: f.quality || null,
        default_on: f.on, active: f.active, checklist: f.checklist.split('\n').map((x) => x.trim()).filter(Boolean) }) }} className="space-y-3">
        <Field label="Nome"><input required maxLength={60} value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} className="field" /></Field>
        <Field label="Tempo padrão (min)" hint="Vazio = ainda não medido"><input inputMode="numeric" value={f.minutes} onChange={(e) => setF({ ...f, minutes: e.target.value.replace(/\D/g, '') })} className="field" /></Field>
        <Field label="Máquina padrão"><select value={f.center} onChange={(e) => setF({ ...f, center: e.target.value })} className="field"><option value="">—</option>{centers.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select></Field>
        <Field label="Inspeção obrigatória para concluir"><select value={f.quality} onChange={(e) => setF({ ...f, quality: e.target.value })} className="field"><option value="">Nenhuma</option>{Object.entries(kinds).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field>
        <Field label="Checklist (um item por linha)"><textarea rows={4} value={f.checklist} onChange={(e) => setF({ ...f, checklist: e.target.value })} className="field" /></Field>
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.on} onChange={(e) => setF({ ...f, on: e.target.checked })} /> Entra por padrão nas novas ordens</label>
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.active} onChange={(e) => setF({ ...f, active: e.target.checked })} /> Ativa</label>
        <button className="btn-primary w-full">Salvar</button>
      </form>
    </Side>
  )
}
