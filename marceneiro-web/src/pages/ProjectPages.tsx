import { Comments } from '@/components/Comments'
import { useEffect, useMemo, useState } from 'react'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowDown, ArrowUp, Bot, Check, Copy, Hammer, Plus, ShieldCheck, Sparkles, Trash2, Wand2, X } from 'lucide-react'
import { api } from '@/services/api'
import { can, dateTime, day, useCatalog } from '@/lib'
import { Box, Empty, ErrorNote, Field, StatusPill } from '@/components/Bits'
import { ProjectResult } from '@/components/ProjectResult'
import { ProductionPanel } from '@/components/ProductionPanel'
import { usePanel } from './PanelPages'
import { REQ_LABEL } from '@/labels'
import type { Library, ModuleInput, ProjectCard, ProjectView, QuoteRequest, Requirement } from '@/types'

const ORIGIN: Record<string, string> = { customer_text: 'Texto do cliente', ai_inferred: 'IA', engineer: 'Projetista', default: 'Padrão', voice: 'Voz', photo: 'Foto', sketch: 'Croqui', floor_plan: 'Planta', pdf: 'PDF' }
const PSTATUS_TONE: Record<string, string> = { preliminary: 'quoted', awaiting_info: 'pending', awaiting_validation: 'visit_scheduled', cancelled: 'cancelled', draft: 'draft' }

export function useLibrary() {
  return useQuery({ queryKey: ['mcq-library'], queryFn: () => api<{ data: Library }>('/marceneiro/biblioteca'), staleTime: 30 * 60_000 }).data?.data
}

const fmtValue = (r: Requirement) => (typeof r.value === 'number' && r.unit === 'mm' ? `${r.value.toLocaleString('pt-BR')} mm` : String(r.value))

// ------------------------------------------------------------------ lista
export function PanelProjects() {
  const { id, perms } = usePanel()
  const [sp] = useSearchParams()
  const navigate = useNavigate()
  const catalog = useCatalog()
  const qc = useQueryClient()
  const [status, setStatus] = useState('')
  const r = useQuery({ queryKey: ['mcq-projects', id, status], queryFn: () => api<{ data: ProjectCard[] }>(`/marceneiro/painel/${id}/projetos${status ? `?status=${status}` : ''}`) })
  const leads = useQuery({ queryKey: ['mcq-panel-leads', id, ''], queryFn: () => api<{ data: QuoteRequest[] }>(`/marceneiro/painel/${id}/pedidos`), enabled: can(perms, 'leads.view') })
  const [f, setF] = useState({ title: '', category: '', narrative: '', quote_request_id: sp.get('pedido') ?? '' })
  const [open, setOpen] = useState(!!sp.get('pedido'))
  useEffect(() => {
    const qid = Number(f.quote_request_id)
    const lead = leads.data?.data.find((l) => l.id === qid)
    if (lead && !f.title) setF((x) => ({ ...x, title: lead.title, category: lead.category ?? '' }))
  }, [f.quote_request_id, leads.data]) // eslint-disable-line react-hooks/exhaustive-deps
  const create = useMutation({
    mutationFn: () => api<{ data: ProjectView }>(`/marceneiro/painel/${id}/projetos`, { method: 'POST', body: { title: f.title, category: f.category || null, narrative: f.narrative || null, quote_request_id: f.quote_request_id ? Number(f.quote_request_id) : null } }),
    onSuccess: (x) => { void qc.invalidateQueries({ queryKey: ['mcq-projects', id] }); navigate(`/painel/${id}/projetos/${x.data.id}`) },
  })
  return (
    <>
      <div className="flex flex-wrap items-center justify-between gap-2"><h2 className="text-xl font-black">Projetos</h2>
        <div className="flex gap-2"><Link to={`/painel/${id}/catalogo`} className="btn-ghost min-h-10 text-sm">Catálogo</Link><Link to={`/painel/${id}/regras`} className="btn-ghost min-h-10 text-sm">Regras construtivas</Link>{can(perms, 'projects.manage') && <button onClick={() => setOpen((v) => !v)} className="btn-primary min-h-10"><Plus size={16} /> Novo projeto</button>}</div></div>
      {open && <Box><form onSubmit={(e) => { e.preventDefault(); create.mutate() }} className="grid gap-3 sm:grid-cols-2">
        {!!leads.data?.data.length && <Field label="A partir de um pedido (opcional)" className="sm:col-span-2"><select value={f.quote_request_id} onChange={(e) => setF({ ...f, quote_request_id: e.target.value, title: '' })} className="field"><option value="">Projeto avulso</option>{leads.data.data.filter((l) => l.status !== 'cancelled').map((l) => <option key={l.id} value={l.id}>{l.title} — {l.customer?.name}</option>)}</select></Field>}
        <Field label="Título *"><input value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} required minLength={3} maxLength={120} className="field" /></Field>
        <Field label="Tipo de móvel"><select value={f.category} onChange={(e) => setF({ ...f, category: e.target.value })} className="field"><option value="">—</option>{catalog && Object.entries(catalog.furniture).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></Field>
        {!f.quote_request_id && <Field label="Descrição do cliente" hint="Cole a mensagem do cliente: o sistema extrai requisitos sem inventar medidas." className="sm:col-span-2"><textarea value={f.narrative} onChange={(e) => setF({ ...f, narrative: e.target.value })} rows={4} maxLength={6000} className="field py-3" /></Field>}
        <div className="sm:col-span-2"><ErrorNote error={create.error} /><button className="btn-primary" disabled={create.isPending}>Criar projeto</button></div>
      </form></Box>}
      <div className="flex gap-2 overflow-x-auto pb-1">
        <button onClick={() => setStatus('')} className={`chip ${!status ? 'chip-active' : ''}`}>Todos</button>
        {['draft', 'awaiting_info', 'preliminary', 'awaiting_validation', 'cancelled'].map((k) => <button key={k} onClick={() => setStatus(k)} className={`chip ${status === k ? 'chip-active' : ''}`}>{catalog?.project_status[k] ?? k}</button>)}
      </div>
      {r.data && !r.data.data.length && <Empty title="Nenhum projeto ainda.">Crie a partir de um pedido de orçamento ou do zero.</Empty>}
      <ul className="grid gap-3 md:grid-cols-2">{r.data?.data.map((p) => (
        <li key={p.id}><Link to={`/painel/${id}/projetos/${p.id}`} className="surface block p-4 hover:-translate-y-0.5">
          <div className="flex items-start justify-between gap-2"><b>{p.title}</b><StatusPill status={PSTATUS_TONE[p.status] ?? p.status} labels={{ [PSTATUS_TONE[p.status] ?? p.status]: p.status_label }} /></div>
          <p className="text-sm muted">{p.code} · {p.customer?.name}{p.category_label ? ` · ${p.category_label}` : ''} · {day(p.updated_at)}</p>
          <p className="mt-1 text-xs font-semibold">{p.is_preliminary ? 'Preliminar' : <span className="text-ok">Validado tecnicamente</span>}</p>
        </Link></li>
      ))}</ul>
    </>
  )
}

// ------------------------------------------------------------------ editor de módulos
function ModuleEditor({ lib, modules, onChange, readOnly }: { lib: Library; modules: ModuleInput[]; onChange: (m: ModuleInput[]) => void; readOnly: boolean }) {
  const set = (i: number, m: ModuleInput) => onChange(modules.map((x, j) => (j === i ? m : x)))
  const move = (i: number, d: number) => { const n = [...modules]; const [x] = n.splice(i, 1); n.splice(i + d, 0, x); onChange(n) }
  return (
    <div className="space-y-3">
      {modules.map((m, i) => {
        const t = lib.templates.find((x) => x.engine_key === m.template)
        return (
          <div key={i} className="rounded-2xl border border-black/10 p-4 dark:border-white/15">
            <div className="flex flex-wrap items-center gap-2">
              <span className="grid size-8 place-items-center rounded-lg bg-ink text-sm font-black text-brand">{i + 1}</span>
              <select aria-label="Modelo" value={m.template} disabled={readOnly} onChange={(e) => set(i, { template: e.target.value, label: m.label, params: { width: m.params.width ?? null, height: m.params.height ?? null, depth: m.params.depth ?? null } })} className="field min-h-10 w-auto">
                {lib.templates.map((x) => <option key={x.engine_key} value={x.engine_key}>{x.name}</option>)}</select>
              <input aria-label="Nome do módulo" value={m.label ?? ''} disabled={readOnly} onChange={(e) => set(i, { ...m, label: e.target.value })} placeholder="Nome (opcional)" maxLength={80} className="field min-h-10 w-48" />
              {!readOnly && <div className="ml-auto flex gap-1">
                <button type="button" disabled={i === 0} onClick={() => move(i, -1)} aria-label="Mover para a esquerda" className="rounded-lg p-2 hover:bg-black/5 disabled:opacity-30"><ArrowUp size={16} /></button>
                <button type="button" disabled={i === modules.length - 1} onClick={() => move(i, 1)} aria-label="Mover para a direita" className="rounded-lg p-2 hover:bg-black/5 disabled:opacity-30"><ArrowDown size={16} /></button>
                <button type="button" onClick={() => onChange([...modules.slice(0, i + 1), JSON.parse(JSON.stringify(m)), ...modules.slice(i + 1)])} aria-label="Duplicar" className="rounded-lg p-2 hover:bg-black/5"><Copy size={16} /></button>
                <button type="button" onClick={() => onChange(modules.filter((_, j) => j !== i))} aria-label="Remover módulo" className="rounded-lg p-2 hover:bg-black/5"><Trash2 size={16} /></button>
              </div>}
            </div>
            {t && <div className="mt-3 grid gap-3 sm:grid-cols-3 lg:grid-cols-4">
              {Object.entries(t.parameters).map(([k, s]) => (
                <Field key={k} label={`${s.label}${s.dimension ? ' *' : ''}`} hint={s.type === 'int' ? `${s.min}–${s.max}${s.unit ? ` ${s.unit}` : ''}${s.default != null ? ` · padrão ${s.default}` : ''}` : undefined}>
                  {s.type === 'enum'
                    ? <select value={String(m.params[k] ?? s.default ?? '')} disabled={readOnly} onChange={(e) => set(i, { ...m, params: { ...m.params, [k]: e.target.value } })} className="field min-h-10">{s.options?.map((o) => <option key={o} value={o}>{({ overlay: 'Pregado atrás', groove: 'Em canal', none: 'Sem fundo' } as Record<string, string>)[o] ?? o}</option>)}</select>
                    : <input type="number" inputMode="numeric" min={s.min} max={s.max} step={1} required={!!s.dimension} disabled={readOnly} value={m.params[k] == null ? '' : String(m.params[k])}
                      placeholder={s.default != null ? String(s.default) : 'informe'} onChange={(e) => set(i, { ...m, params: { ...m.params, [k]: e.target.value === '' ? null : Number(e.target.value) } })} className={`field min-h-10 ${s.dimension && m.params[k] == null ? 'border-alert' : ''}`} />}
                </Field>
              ))}
            </div>}
          </div>
        )
      })}
      {!readOnly && <button type="button" onClick={() => onChange([...modules, { template: modules.at(-1)?.template ?? lib.templates[0].engine_key, label: null, params: {} }])} className="btn-ghost min-h-10 text-sm"><Plus size={16} /> Adicionar módulo (à direita)</button>}
    </div>
  )
}

// ------------------------------------------------------------------ projeto
export function PanelProject() {
  const { id } = usePanel()
  const { pid } = useParams()
  const lib = useLibrary()
  const qc = useQueryClient()
  const key = ['mcq-project', id, pid]
  const r = useQuery({ queryKey: key, queryFn: () => api<{ data: ProjectView }>(`/marceneiro/painel/${id}/projetos/${pid}`) })
  const p = r.data?.data
  const setData = (x: { data: ProjectView }) => { qc.setQueryData(key, x); void qc.invalidateQueries({ queryKey: ['mcq-projects', id] }) }
  const [modules, setModules] = useState<ModuleInput[] | null>(null)
  const [narr, setNarr] = useState<string | null>(null)
  const [interp, setInterp] = useState<ProjectView['interpretation'] | null>(null)
  const [check, setCheck] = useState<Record<string, boolean>>({})
  const mods = modules ?? p?.modules ?? []
  const manage = !!p?.can?.manage && !['cancelled', 'completed'].includes(p?.status ?? '')
  const STATUS = useCatalogStatus()

  const saveNarr = useMutation({ mutationFn: () => api<{ data: ProjectView }>(`/marceneiro/painel/${id}/projetos/${pid}`, { method: 'PUT', body: { narrative: narr } }), onSuccess: (x) => { setNarr(null); setData(x) } })
  const interpret = useMutation({ mutationFn: (ai: boolean) => api<{ data: ProjectView }>(`/marceneiro/painel/${id}/projetos/${pid}/interpretar`, { method: 'POST', body: { ai } }), onSuccess: (x) => { setInterp(x.data.interpretation ?? null); setModules(null); setData(x) } })
  const setReq = useMutation({ mutationFn: ({ rid, validation, value }: { rid: number; validation: string; value?: unknown }) => api<{ data: ProjectView }>(`/marceneiro/painel/${id}/projetos/${pid}/requisitos/${rid}`, { method: 'PUT', body: { validation, value } }), onSuccess: setData })
  const generate = useMutation({ mutationFn: () => api<{ data: ProjectView }>(`/marceneiro/painel/${id}/projetos/${pid}/gerar`, { method: 'POST', body: { modules: mods.map((m) => ({ ...m, params: Object.fromEntries(Object.entries(m.params).filter(([, v]) => v !== null && v !== '')) })) } }), onSuccess: (x) => { setModules(null); setData(x) } })
  const transition = useMutation({ mutationFn: (status: string) => api<{ data: ProjectView }>(`/marceneiro/painel/${id}/projetos/${pid}/situacao`, { method: 'POST', body: { status } }), onSuccess: setData })
  const validate = useMutation({ mutationFn: () => api<{ data: ProjectView }>(`/marceneiro/painel/${id}/projetos/${pid}/validar`, { method: 'POST', body: { checklist: check } }), onSuccess: setData })

  /** Copia as medidas CONFIRMADAS (largura/altura/profundidade) para o módulo 1. */
  const applyConfirmed = () => {
    if (!p) return
    const conf = Object.fromEntries(p.requirements.filter((x) => x.validation === 'confirmed' && ['width', 'height', 'depth'].includes(x.key) && typeof x.value === 'number').map((x) => [x.key, x.value as number]))
    const base = mods.length ? mods : [{ template: lib?.templates[0].engine_key ?? 'base_cabinet', label: null, params: {} }]
    setModules(base.map((m, i) => (i === 0 ? { ...m, params: { ...m.params, ...conf } } : m)))
  }

  if (r.isLoading || !lib) return <p className="muted">Carregando…</p>
  if (r.error) return <ErrorNote error={r.error} />
  if (!p) return null
  const pending = p.requirements.filter((x) => x.validation === 'pending').length
  const dirty = modules !== null
  return (
    <>
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div><Link to={`/painel/${id}/projetos`} className="text-sm underline">← Projetos</Link><h2 className="text-2xl font-black">{p.title}</h2>
          <p className="text-sm muted">{p.code} · {p.customer?.name} · {p.status_label} · versão {p.version?.number}{p.version?.hash ? ` · ${p.version.hash.slice(0, 10)}` : ''}</p></div>
        <span className={`rounded-full px-3 py-1 text-sm font-black ${p.is_preliminary ? 'bg-amber-100 text-amber-900' : 'bg-[#e6f4ea] text-ok'}`}>{p.is_preliminary ? 'PRELIMINAR' : `Validado em ${dateTime(p.validated_at)}`}</span>
      </div>
      {[transition.error, generate.error, validate.error, setReq.error, interpret.error, saveNarr.error].map((e, i) => <ErrorNote key={i} error={e} />)}

      <Box tour="proj-desc">
        <h3 className="flex items-center gap-2 text-lg font-black"><Sparkles size={18} /> Descrição e requisitos</h3>
        <textarea aria-label="Descrição do cliente" value={narr ?? p.narrative ?? ''} onChange={(e) => setNarr(e.target.value)} disabled={!manage} rows={4} maxLength={6000} className="field mt-3 py-3" placeholder="Cole aqui o que o cliente pediu." />
        {manage && <div className="mt-2 flex flex-wrap gap-2">
          {narr !== null && <button onClick={() => saveNarr.mutate()} className="btn-dark min-h-10 text-sm" disabled={saveNarr.isPending}>Salvar descrição</button>}
          <button onClick={() => interpret.mutate(false)} disabled={interpret.isPending || narr !== null} className="btn-primary min-h-10 text-sm"><Wand2 size={16} /> Interpretar (regras, grátis)</button>
          <button onClick={() => interpret.mutate(true)} disabled={interpret.isPending || narr !== null} className="btn-ghost min-h-10 text-sm"><Bot size={16} /> Interpretar com IA (Gemini)</button>
        </div>}
        {interp && <div className="mt-3 space-y-2 text-sm">
          {interp.questions.length > 0 && <div className="rounded-xl bg-sky-50 p-3 text-sky-900 dark:bg-sky-950 dark:text-sky-100"><b>Perguntar ao cliente:</b><ul className="ml-5 list-disc">{interp.questions.map((q) => <li key={q}>{q}</li>)}</ul></div>}
          {interp.discarded.length > 0 && <div className="rounded-xl bg-neutral-100 p-3 dark:bg-neutral-800"><b>Descartado pela trava anti-invenção:</b><ul className="ml-5 list-disc">{interp.discarded.map((d, i) => <li key={i}>{REQ_LABEL[d.key] ?? d.key}: {String(d.value)} — {d.reason}</li>)}</ul></div>}
        </div>}
        {p.requirements.length > 0 && <div className="mt-4 overflow-x-auto">
          <table className="w-full min-w-[640px] text-sm">
            <thead><tr className="text-left text-xs uppercase muted"><th className="p-2">Requisito</th><th className="p-2">Valor</th><th className="p-2">Origem</th><th className="p-2">Confiança</th><th className="p-2">Situação</th><th className="p-2" /></tr></thead>
            <tbody>{p.requirements.map((q) => (
              <tr key={q.id} className="border-t border-black/5 align-top dark:border-white/10">
                <td className="p-2 font-semibold">{REQ_LABEL[q.key] ?? q.key}{q.notes && <p className="text-xs font-normal muted">{q.notes}</p>}</td>
                <td className="p-2">{fmtValue(q)}</td>
                <td className="p-2">{ORIGIN[q.origin] ?? q.origin}</td>
                <td className="p-2 tabular-nums">{q.confidence != null ? `${Math.round(q.confidence * 100)}%` : '—'}</td>
                <td className="p-2">{q.validation === 'confirmed' ? <span className="font-bold text-ok">Confirmado</span> : q.validation === 'rejected' ? <span className="font-bold text-alert">Rejeitado</span> : <span className="font-bold text-amber-700">Pendente</span>}</td>
                <td className="p-2">{manage && <div className="flex gap-1">
                  <button onClick={() => setReq.mutate({ rid: q.id, validation: 'confirmed' })} aria-label="Confirmar" className="rounded-lg p-1.5 hover:bg-black/5"><Check size={16} /></button>
                  <button onClick={() => setReq.mutate({ rid: q.id, validation: 'rejected' })} aria-label="Rejeitar" className="rounded-lg p-1.5 hover:bg-black/5"><X size={16} /></button>
                  {q.unit === 'mm' && <button onClick={() => { const v = prompt('Medida correta em mm:', String(q.value)); if (v && /^\d+$/.test(v)) setReq.mutate({ rid: q.id, validation: 'confirmed', value: Number(v) }) }} className="rounded-lg px-2 text-xs underline">corrigir</button>}
                </div>}</td>
              </tr>
            ))}</tbody>
          </table>
          {pending > 0 && <p className="mt-2 text-xs muted">{pending} pendente(s): nada da descrição ou da IA vale sem confirmação do projetista.</p>}
        </div>}
      </Box>

      <Box tour="proj-modules">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <h3 className="flex items-center gap-2 text-lg font-black"><Hammer size={18} /> Módulos</h3>
          {manage && p.requirements.some((x) => x.validation === 'confirmed' && ['width', 'height', 'depth'].includes(x.key)) && <button onClick={applyConfirmed} className="btn-ghost min-h-9 text-sm">Usar medidas confirmadas no módulo 1</button>}
        </div>
        <p className="mt-1 text-sm muted">Módulos lado a lado, da esquerda para a direita. Medidas em milímetros; profundidade da caixa sem portas. O motor nunca completa medidas.</p>
        <div className="mt-3"><ModuleEditor lib={lib} modules={mods} onChange={setModules} readOnly={!manage} /></div>
        {manage && <div className="mt-4 flex flex-wrap items-center gap-2">
          <button onClick={() => generate.mutate()} disabled={generate.isPending || !mods.length} className="btn-primary">{generate.isPending ? 'Calculando…' : 'Gerar projeto'}</button>
          {dirty && <button onClick={() => setModules(null)} className="btn-ghost">Descartar alterações</button>}
          {dirty && <span className="text-sm text-amber-700">Alterações não geradas.</span>}
        </div>}
      </Box>

      {p.result && !dirty && <Box tour="proj-result"><ProjectResult result={p.result} /></Box>}
      {p.result?.ok && !dirty && <Box tour="proj-production"><ProductionPanel w={id} p={p} /></Box>}
      <Box><Comments w={id} type="project" id={p.id} /></Box>

      <Box tour="proj-validation">
        <h3 className="flex items-center gap-2 text-lg font-black"><ShieldCheck size={18} /> Situação e validação técnica</h3>
        {manage && p.transitions.length > 0 && <div className="mt-3 flex flex-wrap gap-2">{p.transitions.map((t) => (
          <button key={t} onClick={() => { if (t !== 'cancelled' || confirm('Cancelar o projeto?')) transition.mutate(t) }} className={t === 'cancelled' ? 'btn-ghost min-h-10 text-sm' : 'btn-dark min-h-10 text-sm'}>{t === 'awaiting_validation' ? 'Pedir validação técnica' : `Mover para: ${STATUS[t] ?? t}`}</button>
        ))}</div>}
        {p.can?.validate && ['preliminary', 'awaiting_validation'].includes(p.status) && p.is_preliminary && <div className="mt-4">
          <p className="text-sm muted">Confira no local antes de validar. Qualquer mudança depois disso volta o projeto para preliminar.</p>
          <ul className="mt-2 space-y-1">{Object.entries(lib.checklist).map(([k, v]) => (
            <li key={k}><label className="flex items-start gap-2 text-sm"><input type="checkbox" checked={!!check[k]} onChange={(e) => setCheck({ ...check, [k]: e.target.checked })} className="mt-0.5 size-4" />{v}</label></li>
          ))}</ul>
          <button onClick={() => validate.mutate()} disabled={validate.isPending || Object.keys(lib.checklist).some((k) => !check[k]) || pending > 0 || !p.result?.ok} className="btn-primary mt-3">Validar tecnicamente</button>
          {pending > 0 && <p className="mt-1 text-xs text-alert">Resolva os {pending} requisito(s) pendente(s) antes.</p>}
          {!p.result?.ok && <p className="mt-1 text-xs text-alert">Gere a versão atual sem erros antes.</p>}
        </div>}
        {!p.is_preliminary && <p className="mt-3 rounded-xl bg-[#e6f4ea] p-3 text-sm text-ok">Validado tecnicamente (versão {String(p.validation_checklist?.version ?? '')}). Orçamento, plano de corte e produção chegam nas próximas fases.</p>}
      </Box>

      {p.versions.length > 0 && <details className="surface p-4"><summary className="cursor-pointer font-bold">Versões ({p.versions.length})</summary>
        <ul className="mt-2 divide-y divide-black/5 text-sm dark:divide-white/10">{p.versions.map((v) => (
          <li key={v.id} className="flex flex-wrap justify-between gap-2 py-1.5"><span>v{v.number} · {v.notes ?? v.source}{v.ok === false ? ' · com erros' : ''}</span><span className="muted">{v.pieces ? `${v.pieces} peças · ` : ''}{dateTime(v.created_at)}{v.hash ? ` · ${v.hash.slice(0, 8)}` : ''}</span></li>
        ))}</ul></details>}
    </>
  )
}

function useCatalogStatus(): Record<string, string> {
  const c = useCatalog()
  return useMemo(() => c?.project_status ?? {}, [c])
}

// ------------------------------------------------------------------ regras construtivas da marcenaria
const RULE_LABEL: Record<string, string> = {
  carcass_t: 'Espessura da caixa (mm)', front_t: 'Espessura das portas/frentes (mm)', back_t: 'Espessura do fundo (mm)', groove_depth: 'Profundidade do canal do fundo (mm)',
  back_clearance: 'Folga do fundo no canal, por lado (mm)', back_setback: 'Distância do canal à borda traseira (mm)', back_overlay_inset: 'Recuo do fundo pregado (mm)',
  door_gap: 'Folga entre portas (mm)', shelf_clearance: 'Folga total da prateleira (mm)', shelf_front_recess: 'Recuo frontal da prateleira (mm)', rail_width: 'Largura das travessas (mm)',
  slide_side_clearance: 'Folga lateral da corrediça, por lado (mm)', drawer_side_t: 'Espessura da lateral da gaveta (mm)', drawer_bottom_t: 'Espessura do fundo da gaveta (mm)',
  drawer_box_reduction: 'Caixa da gaveta menor que a frente (mm)', drawer_rear_clearance: 'Folga atrás da gaveta (mm)', drawer_front_height: 'Frente de gaveta sobre portas (mm)',
  door_max_width: 'Aviso: porta mais larga que (mm)', door_min_width: 'Porta mais estreita permitida (mm)', grain: 'Padrão com veio (0 = não, 1 = sim)',
  band_carcass: 'Fita da caixa (mm)', band_front: 'Fita das frentes (mm)', sheet_length: 'Chapa padrão — comprimento (mm)', sheet_width: 'Chapa padrão — largura (mm)',
}
export function PanelRules() {
  const { id, perms } = usePanel()
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['mcq-rules', id], queryFn: () => api<{ data: { defaults: Record<string, number>; values: Record<string, number> } }>(`/marceneiro/painel/${id}/regras-construtivas`) })
  const [vals, setVals] = useState<Record<string, number | null>>({})
  const save = useMutation({ mutationFn: () => api(`/marceneiro/painel/${id}/regras-construtivas`, { method: 'PUT', body: { values: vals } }), onSuccess: () => { setVals({}); void qc.invalidateQueries({ queryKey: ['mcq-rules', id] }) } })
  const edit = can(perms, 'catalog.manage')
  if (!r.data) return <p className="muted">Carregando…</p>
  const { defaults, values } = r.data.data
  return (
    <>
      <Link to={`/painel/${id}/projetos`} className="text-sm underline">← Projetos</Link>
      <h2 className="text-xl font-black">Regras construtivas</h2>
      <p className="text-sm muted">Como a sua marcenaria fabrica. Vazio = padrão do motor. Valem para as próximas gerações; projetos já gerados guardam as regras da versão.</p>
      <Box><ul className="divide-y divide-black/5 dark:divide-white/10">{Object.entries(defaults).map(([k, d]) => {
        const v = k in vals ? vals[k] : values[k] ?? null
        return (
          <li key={k} className="flex flex-wrap items-center justify-between gap-2 py-2"><span className="text-sm">{RULE_LABEL[k] ?? k}</span>
            <input type="number" step="any" aria-label={RULE_LABEL[k] ?? k} disabled={!edit} value={v ?? ''} placeholder={String(d)} onChange={(e) => setVals({ ...vals, [k]: e.target.value === '' ? null : Number(e.target.value) })} className="field min-h-10 w-32" /></li>
        )
      })}</ul>
        {edit && <button onClick={() => save.mutate()} disabled={!Object.keys(vals).length || save.isPending} className="btn-primary mt-3">Salvar regras</button>}
        <ErrorNote error={save.error} />
      </Box>
    </>
  )
}
