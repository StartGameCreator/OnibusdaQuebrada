import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { AlertTriangle, Camera, Check, Plus, Wrench, X } from 'lucide-react'
import { api, apiUpload } from '@/services/api'
import { brl, can, moneyInput, parseMoney } from '@/lib'
import { Box, Empty, ErrorNote, Field } from '@/components/Bits'
import { usePanel } from '@/pages/PanelPages'
import { day, isoDay, mins, type Op, Side } from './common'

type Checklist = { id: number; kind: string; name: string; items: string[]; active: boolean }
type Nc = { id: number; code: string; production_order_id: number; order: string | null; cause: string; cause_label: string; severity: string; description: string; status: string; scrap_piece: boolean
  piece: { id: number; uid: string; name: string } | null; operation: string | null; rework: { id: number; status: string } | null; resolution: string | null; created_at: string | null; closed_at: string | null
  labor_minutes: number; material_cost_cents?: number; labor_cost_cents?: number; extra_cost_cents?: number; total_cost_cents?: number; cost_complete?: boolean }

function useChecklists() {
  const { id } = usePanel()
  return useQuery({ queryKey: ['mc-quality-cl', id], queryFn: () => api<{ data: Checklist[]; meta: { causes: Record<string, string> } }>(`/marceneiro/painel/${id}/qualidade/checklists`) })
}

/** Inspeção de uma etapa: cada item aprovado ou reprovado; reprovação abre não conformidade. */
export function InspectForm({ poId, op, onDone }: { poId: number; op: Op; onDone: () => void }) {
  const { id } = usePanel()
  const cl = useChecklists()
  const kind = op.quality_kind ?? 'dimensional'
  const list = cl.data?.data.find((c) => c.kind === kind)
  const [res, setRes] = useState<Record<number, { ok: boolean | null; note: string }>>({})
  const [cause, setCause] = useState('other')
  const save = useMutation({ mutationFn: () => api<{ data: { passed: boolean; nonconformity_id: number | null } }>(`/marceneiro/painel/${id}/qualidade/ordens/${poId}/inspecoes`, { method: 'POST', body: {
    kind, operation_id: op.id, cause, results: (list?.items ?? []).map((label, i) => ({ label, ok: !!res[i]?.ok, note: res[i]?.note || null })) } }) })
  if (!list) return <ErrorNote error={cl.error} />
  const all = list.items.every((_, i) => res[i]?.ok != null)
  const fail = list.items.some((_, i) => res[i]?.ok === false)
  if (save.data) return <div className="space-y-3"><p className={`text-lg font-black ${save.data.data.passed ? 'text-ok' : 'text-alert'}`}>{save.data.data.passed ? 'Inspeção aprovada.' : 'Inspeção reprovada.'}</p>
    {!save.data.data.passed && <p className="text-sm">Abrimos a não conformidade automaticamente. Trate em <b>Qualidade</b> (retrabalho ou descarte da peça).</p>}
    <button type="button" onClick={onDone} className="btn-primary w-full">Fechar</button></div>
  return (
    <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className="space-y-3">
      <p className="text-sm font-bold">{list.name}</p>
      <ul className="space-y-2">{list.items.map((it, i) => <li key={i} className="rounded-xl border border-black/10 p-2 dark:border-white/10"><p className="text-sm">{it}</p>
        <div className="mt-1 flex gap-2"><button type="button" aria-pressed={res[i]?.ok === true} onClick={() => setRes({ ...res, [i]: { ok: true, note: res[i]?.note ?? '' } })} className={`chip ${res[i]?.ok === true ? 'border-ok bg-ok/15 text-ok' : ''}`}><Check size={14} /> Conforme</button>
          <button type="button" aria-pressed={res[i]?.ok === false} onClick={() => setRes({ ...res, [i]: { ok: false, note: res[i]?.note ?? '' } })} className={`chip ${res[i]?.ok === false ? 'border-alert bg-alert/15 text-alert' : ''}`}><X size={14} /> Não conforme</button></div>
        {res[i]?.ok === false && <input value={res[i].note} maxLength={300} onChange={(e) => setRes({ ...res, [i]: { ok: false, note: e.target.value } })} placeholder="O que está errado?" className="field mt-2" />}</li>)}</ul>
      {fail && <Field label="Causa provável"><select value={cause} onChange={(e) => setCause(e.target.value)} className="field">{Object.entries(cl.data!.meta.causes).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field>}
      <button disabled={!all || save.isPending} className="btn-primary w-full">{all ? 'Registrar inspeção' : 'Avalie todos os itens'}</button>
      <ErrorNote error={save.error} />
    </form>
  )
}

/** Qualidade (ADR-077, seção 23). */
export function PanelQuality() {
  const { perms } = usePanel()
  const [tab, setTab] = useState<'ncs' | 'relatorio' | 'checklists'>('ncs')
  if (!can(perms, 'production.view')) return <Empty title="Seu acesso não inclui a produção." />
  return (
    <>
      <h2 className="text-xl font-black">Qualidade</h2>
      <div role="tablist" className="flex flex-wrap gap-1">{([['ncs', 'Não conformidades'], ['relatorio', 'Causas e custos'], ['checklists', 'Checklists']] as const).map(([t, l]) => (
        <button key={t} role="tab" aria-selected={tab === t} onClick={() => setTab(t)} className={`chip ${tab === t ? 'chip-active' : ''}`}>{l}</button>))}</div>
      {tab === 'ncs' ? <NcTab /> : tab === 'relatorio' ? <ReportTab /> : <ChecklistsTab />}
    </>
  )
}

const ST: Record<string, [string, string]> = { open: ['Aberta', 'border-alert text-alert'], rework: ['Em retrabalho', 'border-amber-500 text-amber-700 dark:text-amber-300'], closed: ['Encerrada', 'border-ok text-ok'] }
const SEV: Record<string, string> = { low: 'Leve', medium: 'Média', high: 'Grave' }

function NcTab() {
  const { id, perms } = usePanel()
  const qc = useQueryClient()
  const [status, setStatus] = useState('open')
  const [open, setOpen] = useState<Nc | null>(null)
  const r = useQuery({ queryKey: ['mc-ncs', id, status], queryFn: () => api<{ data: Nc[] }>(`/marceneiro/painel/${id}/qualidade/nao-conformidades${status ? `?status=${status}` : ''}`) })
  const refresh = () => { void qc.invalidateQueries({ queryKey: ['mc-ncs', id] }); void qc.invalidateQueries({ predicate: (q) => String(q.queryKey[0]).startsWith('mc-pcp') }) }
  return (
    <>
      <div className="flex flex-wrap gap-1">{[['open', 'Abertas'], ['rework', 'Em retrabalho'], ['closed', 'Encerradas'], ['', 'Todas']].map(([k, l]) => <button key={k} type="button" onClick={() => setStatus(k)} className={`chip ${status === k ? 'chip-active' : ''}`}>{l}</button>)}</div>
      <ErrorNote error={r.error} />
      {r.data && !r.data.data.length && <Empty title="Nenhuma não conformidade aqui.">Elas nascem de uma inspeção reprovada ou são abertas na ordem de produção.</Empty>}
      <ul className="space-y-2">{r.data?.data.map((n) => <li key={n.id}><button type="button" onClick={() => setOpen(n)} className="surface flex w-full flex-wrap items-center gap-2 p-3 text-left hover:ring-2 hover:ring-wood/40">
        <b>{n.code}</b><span className={`chip ${ST[n.status][1]}`}>{ST[n.status][0]}</span><span className="text-sm">{n.cause_label}</span><span className="text-sm muted">· {SEV[n.severity]} · {n.order}{n.piece ? ` · ${n.piece.uid}` : ''}</span>
        {n.total_cost_cents != null && <b className="ml-auto text-sm">{brl(n.total_cost_cents)}{n.cost_complete === false && <span className="font-normal muted"> + sem preço</span>}</b>}
        <span className="w-full truncate text-sm muted">{n.description}</span></button></li>)}</ul>
      {open && <NcSide nc={open} manage={can(perms, 'quality.manage')} onClose={() => setOpen(null)} onChanged={() => { refresh(); setOpen(null) }} />}
    </>
  )
}

function NcSide({ nc, manage, onClose, onChanged }: { nc: Nc; manage: boolean; onClose: () => void; onChanged: () => void }) {
  const { id } = usePanel()
  const base = `/marceneiro/painel/${id}/qualidade/nao-conformidades/${nc.id}`
  const [f, setF] = useState({ severity: nc.severity, scrap: nc.scrap_piece, extra: moneyInput(nc.extra_cost_cents ?? 0), minutes: '', resolution: '' })
  const upd = useMutation({ mutationFn: () => api(base, { method: 'PUT', body: { severity: f.severity, scrap_piece: f.scrap, ...(nc.extra_cost_cents !== undefined ? { extra_cost_cents: parseMoney(f.extra) ?? 0 } : {}) } }), onSuccess: onChanged })
  const rework = useMutation({ mutationFn: () => api(`${base}/retrabalho`, { method: 'POST', body: { estimated_minutes: f.minutes ? Number(f.minutes) : null } }), onSuccess: onChanged })
  const close = useMutation({ mutationFn: () => api(`${base}/encerrar`, { method: 'POST', body: { resolution: f.resolution } }), onSuccess: onChanged })
  const photo = useMutation({ mutationFn: (file: File) => { const fd = new FormData(); fd.append('photo', file); return apiUpload(`${base}/fotos`, fd) } })
  const editable = manage && nc.status !== 'closed'
  return (
    <Side title={`${nc.code} — ${nc.cause_label}`} onClose={onClose}>
      <div className="space-y-3 text-sm">
        <p>{nc.description}</p>
        <p className="muted">Ordem {nc.order}{nc.operation ? ` · etapa ${nc.operation}` : ''}{nc.piece ? ` · peça ${nc.piece.uid} (${nc.piece.name})` : ''} · aberta em {day(nc.created_at)}</p>
        {nc.total_cost_cents != null && <div className="grid grid-cols-2 gap-2 rounded-xl bg-black/5 p-3 dark:bg-white/5">
          <span>Material perdido</span><b className="text-right">{brl(nc.material_cost_cents ?? 0)}</b><span>Mão de obra ({mins(nc.labor_minutes)})</span><b className="text-right">{brl(nc.labor_cost_cents ?? 0)}</b>
          <span>Extras</span><b className="text-right">{brl(nc.extra_cost_cents ?? 0)}</b><span className="font-black">Custo do erro</span><b className="text-right">{brl(nc.total_cost_cents)}</b>
          {nc.cost_complete === false && <p className="col-span-2 text-xs muted">Falta preço do material ou custo/hora da máquina para completar a conta.</p>}</div>}
        {nc.rework && <p>Retrabalho: {nc.rework.status === 'done' ? 'concluído' : 'em andamento na ordem de produção'}.</p>}
        {nc.resolution && <p><b>Solução:</b> {nc.resolution}</p>}
        {editable && <>
          <div className="grid gap-2 sm:grid-cols-2">
            <Field label="Gravidade"><select value={f.severity} onChange={(e) => setF({ ...f, severity: e.target.value })} className="field">{Object.entries(SEV).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field>
            {nc.extra_cost_cents !== undefined && <Field label="Gastos extras (R$)"><input inputMode="decimal" value={f.extra} onChange={(e) => setF({ ...f, extra: e.target.value })} className="field" /></Field>}
          </div>
          {nc.piece && <label className="flex items-center gap-2"><input type="checkbox" checked={f.scrap} onChange={(e) => setF({ ...f, scrap: e.target.checked })} /> Peça perdida (descartar e contar o material)</label>}
          <button type="button" onClick={() => upd.mutate()} disabled={upd.isPending} className="btn-ghost min-h-10">Salvar</button>
          <label className="btn-ghost min-h-10 cursor-pointer"><Camera size={16} /> Foto do defeito<input type="file" accept="image/*" capture="environment" className="sr-only" onChange={(e) => { const x = e.target.files?.[0]; if (x) photo.mutate(x); e.target.value = '' }} /></label>
          {photo.isSuccess && <span className="ml-2 text-ok">Foto guardada.</span>}
          {nc.status === 'open' && <div className="rounded-xl border border-black/10 p-3 dark:border-white/10"><p className="font-bold"><Wrench size={14} className="inline" /> Abrir retrabalho</p>
            <p className="muted">Entra como nova etapa na mesma ordem; o tempo apontado vira custo do erro.</p>
            <div className="mt-2 flex gap-2"><input inputMode="numeric" value={f.minutes} onChange={(e) => setF({ ...f, minutes: e.target.value.replace(/\D/g, '') })} placeholder="Tempo previsto (min)" className="field" />
              <button type="button" onClick={() => rework.mutate()} disabled={rework.isPending} className="btn-primary min-h-10 shrink-0"><Plus size={16} /> Retrabalho</button></div></div>}
          <Field label="Solução (para encerrar)"><textarea rows={2} value={f.resolution} maxLength={1000} onChange={(e) => setF({ ...f, resolution: e.target.value })} className="field" /></Field>
          <button type="button" onClick={() => close.mutate()} disabled={f.resolution.trim().length < 5 || close.isPending} className="btn-primary w-full">Encerrar não conformidade</button>
        </>}
        <ErrorNote error={upd.error ?? rework.error ?? close.error ?? photo.error} />
      </div>
    </Side>
  )
}

type Report = { count: number; open: number; scrapped: number; total_cost_cents: number | null; cost_incomplete: number | null
  pareto: { cause: string; label: string; count: number; cost_cents?: number; share_pct: number; cumulative_pct: number }[]; inspections: { kind: string; label: string; count: number; passed: number; pass_pct: number | null }[] }

function ReportTab() {
  const { id } = usePanel()
  const [from, setFrom] = useState(() => isoDay(new Date(Date.now() - 90 * 864e5)))
  const [to, setTo] = useState(() => isoDay(new Date()))
  const r = useQuery({ queryKey: ['mc-quality-rep', id, from, to], queryFn: () => api<{ data: Report }>(`/marceneiro/painel/${id}/qualidade/relatorio?from=${from}&to=${to}`) })
  const d = r.data?.data
  const max = Math.max(1, ...(d?.pareto.map((p) => p.count) ?? [1]))
  return (
    <>
      <div className="flex flex-wrap items-end gap-2"><Field label="De"><input type="date" value={from} onChange={(e) => setFrom(e.target.value)} className="field w-auto" /></Field>
        <Field label="Até"><input type="date" value={to} onChange={(e) => setTo(e.target.value)} className="field w-auto" /></Field></div>
      <ErrorNote error={r.error} />
      {d && <>
        <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
          <div className="surface p-4"><p className="text-sm muted">Não conformidades</p><p className="text-2xl font-black">{d.count}</p></div>
          <div className="surface p-4"><p className="text-sm muted">Ainda abertas</p><p className="text-2xl font-black">{d.open}</p></div>
          <div className="surface p-4"><p className="text-sm muted">Peças perdidas</p><p className="text-2xl font-black">{d.scrapped}</p></div>
          {d.total_cost_cents != null && <div className="surface p-4"><p className="text-sm muted">Custo dos erros</p><p className="text-2xl font-black">{brl(d.total_cost_cents)}</p>{!!d.cost_incomplete && <p className="text-xs muted">{d.cost_incomplete} sem preço completo</p>}</div>}
        </div>
        <Box><h3 className="font-black">Causas que mais se repetem</h3>
          {!d.pareto.length ? <p className="mt-2 text-sm muted">Nenhuma não conformidade no período.</p> : <ul className="mt-2 space-y-2">{d.pareto.map((p) => <li key={p.cause} className="text-sm">
            <div className="flex justify-between gap-2"><span>{p.label}</span><span className="tabular-nums">{p.count} · {p.share_pct.toLocaleString('pt-BR')}%{p.cost_cents != null ? ` · ${brl(p.cost_cents)}` : ''}</span></div>
            <div className="mt-1 h-2 rounded bg-black/10 dark:bg-white/10"><div className="h-full rounded bg-alert/70" style={{ width: `${(p.count * 100) / max}%` }} /></div></li>)}</ul>}
          {d.pareto.length > 1 && <p className="mt-2 text-xs muted"><AlertTriangle size={12} className="inline" /> Ataque primeiro as causas do topo: juntas elas somam {d.pareto[Math.min(1, d.pareto.length - 1)].cumulative_pct.toLocaleString('pt-BR')}% dos casos.</p>}</Box>
        <Box><h3 className="font-black">Inspeções</h3>{!d.inspections.length ? <p className="mt-2 text-sm muted">Nenhuma inspeção no período.</p> :
          <table className="mt-2 w-full text-sm"><thead><tr className="text-left muted"><th>Tipo</th><th className="text-right">Feitas</th><th className="text-right">Aprovadas</th></tr></thead>
            <tbody>{d.inspections.map((i) => <tr key={i.kind} className="border-t border-black/5 dark:border-white/10"><td className="py-1">{i.label}</td><td className="text-right">{i.count}</td><td className="text-right">{i.passed} ({i.pass_pct?.toLocaleString('pt-BR')}%)</td></tr>)}</tbody></table>}</Box>
      </>}
    </>
  )
}

function ChecklistsTab() {
  const { id, perms } = usePanel()
  const qc = useQueryClient()
  const cl = useChecklists()
  const [edit, setEdit] = useState<Record<number, string>>({})
  const save = useMutation({ mutationFn: (c: Checklist) => api(`/marceneiro/painel/${id}/qualidade/checklists/${c.id}`, { method: 'PUT', body: { items: (edit[c.id] ?? c.items.join('\n')).split('\n').map((x) => x.trim()).filter(Boolean) } }),
    onSuccess: (_, c) => { const n = { ...edit }; delete n[c.id]; setEdit(n); void qc.invalidateQueries({ queryKey: ['mc-quality-cl', id] }) } })
  const manage = can(perms, 'quality.manage')
  return (
    <>
      <p className="text-sm muted">Itens iniciais sugeridos; ajuste para o padrão da sua marcenaria (tolerâncias, marcas, ferragens que usa).</p>
      <ErrorNote error={cl.error ?? save.error} />
      <div className="grid gap-3 md:grid-cols-2">{cl.data?.data.map((c) => <Box key={c.id}><h3 className="font-black">{c.name}</h3>
        <textarea rows={Math.max(3, c.items.length + 1)} disabled={!manage} value={edit[c.id] ?? c.items.join('\n')} onChange={(e) => setEdit({ ...edit, [c.id]: e.target.value })} className="field mt-2 text-sm" aria-label={`Itens de ${c.name}`} />
        {manage && edit[c.id] !== undefined && <button type="button" onClick={() => save.mutate(c)} className="btn-primary mt-2 min-h-9 text-sm">Salvar</button>}</Box>)}</div>
    </>
  )
}
