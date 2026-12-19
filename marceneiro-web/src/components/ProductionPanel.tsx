import { useState } from 'react'
import { Link } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { FileCheck2, Lock, Printer, Scissors } from 'lucide-react'
import { api } from '@/services/api'
import { brl, dateTime } from '@/lib'
import { ErrorNote, Field } from './Bits'
import { SheetSvg } from './SheetSvg'
import { USAGE } from './ProjectResult'
import { QuoteEditor } from './QuoteEditor'
import type { AssemblyView, BomView, MaterialsView, PlanView, ProjectView, TechDoc } from '@/types'

const usageLabel = (k: string) => { const m = k.match(/^(.*)_(\d+)$/); return m ? `${USAGE[m[1]] ?? m[1]} ${m[2]} mm` : k }
const DOCS: Record<string, string> = { assembly_manual: 'Manual de montagem', cutting_plan: 'Plano de corte', labels: 'Etiquetas', bom: 'Lista de materiais' }

/** Produção do projeto (fase 3): materiais, plano de corte, lista de materiais, montagem e liberação de documentos. */
export function ProductionPanel({ w, p }: { w: number; p: ProjectView }) {
  const [tab, setTab] = useState<'materiais' | 'corte' | 'bom' | 'montagem' | 'docs' | 'orcamento'>('materiais')
  const base = `/marceneiro/painel/${w}/projetos/${p.id}`
  const manage = !!p.can?.manage
  const tabs = { materiais: 'Materiais', corte: 'Plano de corte', bom: 'Lista de materiais', montagem: 'Montagem', docs: 'Liberação', orcamento: 'Orçamento' } as const
  return (
    <div className="space-y-3">
      <h3 className="flex items-center gap-2 text-lg font-black"><Scissors size={18} /> Produção e orçamento</h3>
      {p.is_preliminary && <p className="flex gap-2 rounded-xl bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-200"><Lock size={16} className="mt-0.5 shrink-0" /> Projeto preliminar: dá para simular materiais e plano de corte, mas finalizar o plano e liberar documentos exige a validação técnica.</p>}
      <div role="tablist" className="flex gap-1 overflow-x-auto">{(Object.keys(tabs) as (keyof typeof tabs)[]).map((k) => <button key={k} role="tab" aria-selected={tab === k} onClick={() => setTab(k)} className={`chip ${tab === k ? 'chip-active' : ''}`}>{tabs[k]}</button>)}</div>
      {tab === 'materiais' && <Materials base={base} manage={manage} w={w} />}
      {tab === 'corte' && <Cutting base={base} manage={manage} canFinal={!!p.can?.validate} w={w} pid={p.id} />}
      {tab === 'bom' && <BomTab base={base} w={w} pid={p.id} />}
      {tab === 'montagem' && <AssemblyTab base={base} w={w} pid={p.id} />}
      {tab === 'orcamento' && <QuoteEditor w={w} p={p} />}
      {tab === 'docs' && <Docs base={base} can={!!p.can?.validate} preliminary={p.is_preliminary} />}
    </div>
  )
}

function Materials({ base, manage, w }: { base: string; manage: boolean; w: number }) {
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['mcq-pmat', base], queryFn: () => api<{ data: MaterialsView }>(`${base}/materiais`) })
  const [ch, setCh] = useState<Record<string, number | Record<string, number>> | null>(null)
  const save = useMutation({ mutationFn: () => api<{ data: MaterialsView }>(`${base}/materiais`, { method: 'PUT', body: { choices: ch } }), onSuccess: (x) => { setCh(null); qc.setQueryData(['mcq-pmat', base], x) } })
  const v = r.data?.data
  if (!v) return <p className="muted">Carregando…</p>
  const cur = ch ?? (v.choices as Record<string, number | Record<string, number>>)
  const edge = (cur.edge as Record<string, number> | undefined) ?? {}
  const sheetsFor = (k: string) => { const th = Number(k.split('_').pop()); return v.materials.filter((m) => m.category !== 'fita' && m.thickness_mm === th && m.sheet_length_mm) }
  return (
    <div className="space-y-3">
      {!v.needs.sheets.length && <p className="muted">Gere o projeto sem erros primeiro.</p>}
      <div className="grid gap-3 sm:grid-cols-2">
        {v.needs.sheets.map((k) => (
          <Field key={k} label={usageLabel(k)} hint={sheetsFor(k).length ? undefined : 'Nenhuma chapa desta espessura no catálogo.'}>
            <select value={String(cur[k] ?? '')} disabled={!manage} onChange={(e) => setCh({ ...cur, [k]: Number(e.target.value) })} className="field">
              <option value="">Escolha a chapa</option>{sheetsFor(k).map((m) => <option key={m.id} value={m.id}>{m.name} — {m.sheet_length_mm}×{m.sheet_width_mm}{m.grain !== 'none' ? ' · com veio' : ''}{m.price?.sheet_cents != null ? ` · ${brl(m.price.sheet_cents)}` : ''}</option>)}
            </select></Field>
        ))}
        {v.needs.edges.map((th) => (
          <Field key={th} label={`Fita ${Number(th).toLocaleString('pt-BR')} mm`}>
            <select value={String(edge[th] ?? '')} disabled={!manage} onChange={(e) => setCh({ ...cur, edge: { ...edge, [th]: Number(e.target.value) } })} className="field">
              <option value="">Escolha a fita</option>{v.materials.filter((m) => m.category === 'fita').map((m) => <option key={m.id} value={m.id}>{m.name}{m.price?.m_cents != null ? ` · ${brl(m.price.m_cents)}/m` : ''}</option>)}
            </select></Field>
        ))}
      </div>
      <ErrorNote error={save.error} />
      {manage && ch && <button onClick={() => save.mutate()} className="btn-primary" disabled={save.isPending}>Salvar materiais</button>}
      <p className="text-xs muted">Chapas, fitas e preços vêm do <Link to={`/painel/${w}/catalogo`} className="underline">catálogo da marcenaria</Link>. A espessura da chapa precisa ser a mesma usada no cálculo.</p>
    </div>
  )
}

function Cutting({ base, manage, canFinal, w, pid }: { base: string; manage: boolean; canFinal: boolean; w: number; pid: number }) {
  const qc = useQueryClient()
  const key = ['mcq-plan', base]
  const r = useQuery({ queryKey: key, queryFn: () => api<{ data: PlanView | null }>(`${base}/plano-corte`) })
  const [o, setO] = useState({ algorithm: 'maxrects', kerf: 4, trim: 10, use_offcuts: true })
  const [sel, setSel] = useState(0)
  const gen = useMutation({ mutationFn: () => api<{ data: PlanView }>(`${base}/plano-corte`, { method: 'POST', body: o }), onSuccess: (x) => { setSel(0); qc.setQueryData(key, x) } })
  const fin = useMutation({ mutationFn: (id: number) => api<{ data: PlanView }>(`${base}/plano-corte/${id}/finalizar`, { method: 'POST' }), onSuccess: (x) => qc.setQueryData(key, x) })
  const plan = r.data?.data
  const s = plan?.sheets[sel]
  return (
    <div className="space-y-3">
      {manage && <div className="flex flex-wrap items-end gap-2">
        <Field label="Algoritmo"><select value={o.algorithm} onChange={(e) => setO({ ...o, algorithm: e.target.value })} className="field min-h-10"><option value="maxrects">MaxRects (melhor aproveitamento, CNC)</option><option value="guillotine">Guilhotina (esquadrejadeira, com sequência)</option></select></Field>
        <Field label="Serra (mm)"><input type="number" min={0} max={10} value={o.kerf} onChange={(e) => setO({ ...o, kerf: Number(e.target.value) })} className="field min-h-10 w-24" /></Field>
        <Field label="Refilo (mm)"><input type="number" min={0} max={30} value={o.trim} onChange={(e) => setO({ ...o, trim: Number(e.target.value) })} className="field min-h-10 w-24" /></Field>
        <label className="flex min-h-10 items-center gap-2 text-sm font-semibold"><input type="checkbox" checked={o.use_offcuts} onChange={(e) => setO({ ...o, use_offcuts: e.target.checked })} className="size-4" /> Usar retalhos</label>
        <button onClick={() => gen.mutate()} disabled={gen.isPending} className="btn-primary min-h-10">{gen.isPending ? 'Calculando…' : 'Gerar plano'}</button>
      </div>}
      <ErrorNote error={gen.error ?? fin.error} />
      {!plan && <p className="muted">Nenhum plano ainda. Escolha os materiais e gere.</p>}
      {plan && <>
        <div className="flex flex-wrap items-center gap-3 text-sm">
          <span className={`rounded-full px-2 py-0.5 text-xs font-black ${plan.status === 'final' ? 'bg-[#e6f4ea] text-ok' : 'bg-amber-100 text-amber-900'}`}>{plan.status === 'final' ? `FINAL · ${dateTime(plan.finalized_at)}` : 'RASCUNHO'}</span>
          <span><b>{plan.sheets_count}</b> chapa(s) nova(s)</span><span>aproveitamento <b>{plan.utilization.toLocaleString('pt-BR')}%</b></span><span className="muted">{plan.algorithm} · serra {plan.kerf_mm} · refilo {plan.trim_mm}</span>
          <Link to={`/imprimir/${w}/${pid}/plano`} target="_blank" className="btn-ghost ml-auto min-h-9 text-sm"><Printer size={14} /> Imprimir plano</Link>
          <Link to={`/imprimir/${w}/${pid}/etiquetas`} target="_blank" className="btn-ghost min-h-9 text-sm"><Printer size={14} /> Etiquetas</Link>
        </div>
        {plan.summary.errors.map((e, i) => <p key={i} role="alert" className="rounded-xl bg-red-50 p-3 text-sm text-red-800">{e.message}</p>)}
        <ul className="grid gap-1 text-sm sm:grid-cols-2">{plan.summary.groups.map((g) => <li key={g.usage}><b>{usageLabel(g.usage)}</b>: {g.material} — {g.sheets} chapa(s){g.offcuts_used ? ` + ${g.offcuts_used} retalho(s)` : ''}, {g.utilization.toLocaleString('pt-BR')}%</li>)}</ul>
        <div className="flex gap-1 overflow-x-auto">{plan.sheets.map((x, i) => <button key={x.index} onClick={() => setSel(i)} className={`chip ${sel === i ? 'chip-active' : ''}`}>{x.offcut_id ? 'Retalho' : 'Chapa'} {x.index}</button>)}</div>
        {s && <><SheetSvg sheet={s} showCuts={plan.algorithm === 'guillotine'} /><p className="text-xs muted">{s.material} · {s.length_mm} × {s.width_mm} mm · {s.pieces.length} peças · uso {(s.used_area_mm2 / (s.length_mm * s.width_mm) * 100).toFixed(1).replace('.', ',')}% · sobras tracejadas em verde{plan.algorithm === 'guillotine' ? ' · cortes numerados em vermelho' : ''}</p></>}
        {canFinal && plan.status === 'draft' && <button onClick={() => { if (confirm('Finalizar o plano? Retalhos usados saem do estoque e as sobras novas entram.')) fin.mutate(plan.id) }} className="btn-dark" disabled={fin.isPending}><Lock size={16} /> Finalizar plano (liberar para corte)</button>}
      </>}
    </div>
  )
}

function BomTab({ base, w, pid }: { base: string; w: number; pid: number }) {
  const r = useQuery({ queryKey: ['mcq-bom', base], queryFn: () => api<{ data: BomView }>(`${base}/lista-materiais`) })
  const b = r.data?.data
  if (r.error) return <ErrorNote error={r.error} />
  if (!b) return <p className="muted">Carregando…</p>
  return (
    <div className="space-y-2">
      <p className="text-sm muted">{b.note}</p>
      <table className="w-full text-sm"><thead><tr className="text-left text-xs uppercase muted"><th className="p-2">Item</th><th className="p-2 text-right">Qtd.</th><th className="p-2 text-right">Custo</th></tr></thead>
        <tbody>{b.lines.map((l, i) => <tr key={i} className="border-t border-black/5 dark:border-white/10"><td className="p-2">{l.name}{l.note && <span className="block text-xs muted">{l.note}</span>}</td><td className="p-2 text-right tabular-nums">{l.quantity.toLocaleString('pt-BR')} {l.unit}</td><td className="p-2 text-right tabular-nums">{l.total_cents != null ? brl(l.total_cents) : <span className="text-amber-700">sem preço</span>}</td></tr>)}</tbody>
        <tfoot><tr className="border-t-2 border-black/20 font-black"><td className="p-2">Custo de material conhecido</td><td /><td className="p-2 text-right">{brl(b.known_total_cents)}</td></tr></tfoot></table>
      {!b.complete && <p className="text-xs text-amber-700">Sem preço no catálogo: {b.missing_prices.join(', ')}. O total não inclui esses itens.</p>}
      <Link to={`/imprimir/${w}/${pid}/materiais`} target="_blank" className="btn-ghost min-h-9 text-sm"><Printer size={14} /> Imprimir lista</Link>
    </div>
  )
}

function AssemblyTab({ base, w, pid }: { base: string; w: number; pid: number }) {
  const r = useQuery({ queryKey: ['mcq-asm', base], queryFn: () => api<{ data: AssemblyView }>(`${base}/montagem`) })
  const a = r.data?.data
  if (r.error) return <ErrorNote error={r.error} />
  if (!a) return <p className="muted">Carregando…</p>
  return (
    <div className="space-y-2">
      {a.safety.map((s) => <p key={s} className="rounded-xl bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-200">{s}</p>)}
      <ol className="space-y-2">{a.steps.map((s) => (
        <li key={s.number} className="rounded-xl border border-black/10 p-3 text-sm dark:border-white/15"><b>{s.number}. {s.title}</b> <span className="muted">— {s.module_label}</span><p>{s.description}</p>
          {s.component_codes.length > 0 && <p className="text-xs"><b>Peças:</b> {s.component_codes.join(', ')}</p>}
          {s.hardware.length > 0 && <p className="text-xs"><b>Ferragens:</b> {s.hardware.map((h) => `${h.quantity} × ${h.name}`).join('; ')}</p>}
          {s.tools.length > 0 && <p className="text-xs muted"><b>Ferramentas:</b> {s.tools.join('; ')}</p>}</li>
      ))}</ol>
      <Link to={`/imprimir/${w}/${pid}/manual`} target="_blank" className="btn-ghost min-h-9 text-sm"><Printer size={14} /> Imprimir manual (salvar em PDF)</Link>
    </div>
  )
}

function Docs({ base, can, preliminary }: { base: string; can: boolean; preliminary: boolean }) {
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['mcq-docs', base], queryFn: () => api<{ data: TechDoc[] }>(`${base}/documentos`) })
  const rel = useMutation({ mutationFn: (kind: string) => api(`${base}/documentos`, { method: 'POST', body: { kind } }), onSuccess: () => qc.invalidateQueries({ queryKey: ['mcq-docs', base] }) })
  return (
    <div className="space-y-3">
      <p className="text-sm muted">Liberar registra a versão do documento com uma assinatura (checksum) do conteúdo. Exige projeto validado; plano de corte e etiquetas exigem plano finalizado.</p>
      {can && <div className="flex flex-wrap gap-2">{Object.entries(DOCS).map(([k, v]) => <button key={k} onClick={() => rel.mutate(k)} disabled={preliminary || rel.isPending} className="btn-ghost min-h-9 text-sm"><FileCheck2 size={14} /> Liberar {v.toLowerCase()}</button>)}</div>}
      <ErrorNote error={rel.error} />
      <ul className="divide-y divide-black/5 text-sm dark:divide-white/10">{r.data?.data.map((d) => <li key={d.id} className="py-2"><b>{DOCS[d.kind] ?? d.kind}</b> v{d.version} · {dateTime(d.approved_at)} <span className="font-mono text-xs muted">{d.checksum.slice(0, 16)}</span></li>)}</ul>
      {r.data && !r.data.data.length && <p className="text-sm muted">Nada liberado ainda.</p>}
    </div>
  )
}
