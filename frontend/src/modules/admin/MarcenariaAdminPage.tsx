import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { BadgeCheck, Check, ExternalLink, Plus, X } from 'lucide-react'
import { api } from '@/services/api'
import { ErrorState, Loading, PageHeader } from '@/components/States'
import { ECOSYSTEM } from '@/ecosystem'

interface Overview {
  workshops: Record<string, number>; workshops_by_kind: Record<string, number>; customers: number; quote_requests: { total: number; last_30d: number; won: number }; conversion_rate: number | null
  visits: Record<string, number>; conversations: number; reviews: { count: number; avg: number }; projects: number; orders: number; volume_cents: number; commission_cents: number
  subscriptions: number; ai_cost_micros: number; suppliers: number; geo: Record<string, number>
}
interface Row { id: number; slug: string; trade_name: string; kind_label: string; status: string; review_note: string | null; city: { name: string; uf: string } | null; owner: { name: string | null; email: string | null }
  document_masked: string | null; document_type: string | null; plan_slug: string; featured_until: string | null; verified: boolean; created_at: string | null; rating: number; ratings: number }
interface Detail extends Row { about: string | null; tagline: string | null; checklist: Record<string, boolean>; specialty_slugs: string[]; phone: string | null; whatsapp: string | null; public_email: string | null; website: string | null; instagram: string | null; legal_name: string | null; views: number }
interface Setting { key: string; label: string; type: 'int' | 'bool'; min: number | null; max: number | null; value: number | boolean | null }
interface Plan { id: number; slug: string; name: string; description: string | null; price_cents: number; interval: string; features: string[] | null; limits: Record<string, number> | null; active: boolean; position: number; modules?: string[] | null }
interface Specialty { id: number; slug: string; name: string; icon: string | null; position: number }

const box = 'rounded-xl bg-white p-4 ring-1 ring-black/5 dark:bg-neutral-900'
const btn = 'inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-semibold'
const inp = 'w-full rounded-lg border border-neutral-300 px-2 py-1.5 text-sm dark:border-neutral-700 dark:bg-neutral-900'
const STATUS: Record<string, string> = { draft: 'Rascunho', pending: 'Em análise', active: 'Publicada', suspended: 'Suspensa' }
const brl = (c: number) => (c / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })
const dt = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString('pt-BR') : '—')
const SITE = ECOSYSTEM.marceneiro.url

/** Marceneiros da Quebrada (ADR-063): indicadores, moderação de vitrines e regras comerciais. Nenhum valor comercial fica no código. */
export function MarcenariaAdminPage() {
  const [tab, setTab] = useState<'kpi' | 'prontidao' | 'vitrines' | 'cobrancas' | 'assinaturas' | 'fornecedores' | 'digitais' | 'regras' | 'planos' | 'especialidades' | 'uso' | 'seguranca' | 'suporte'>('kpi')
  const tabs = { kpi: 'Indicadores', prontidao: 'Prontidão', vitrines: 'Vitrines', cobrancas: 'Cobranças', assinaturas: 'Assinaturas', fornecedores: 'Fornecedores', digitais: 'Projetos digitais', regras: 'Regras comerciais', planos: 'Planos', especialidades: 'Especialidades', uso: 'Uso por empresa', seguranca: 'Segurança', suporte: 'Suporte' } as const
  return (
    <div className="space-y-4">
      <PageHeader title="Marceneiros da Quebrada" subtitle="Marketplace de marcenaria: vitrines, pedidos e regras da plataforma." action={<a href={SITE} target="_blank" rel="noopener" className={`${btn} bg-neutral-100 dark:bg-neutral-800`}><ExternalLink size={14} /> Abrir site</a>} />
      <div role="tablist" className="flex gap-1 overflow-x-auto">
        {(Object.keys(tabs) as (keyof typeof tabs)[]).map((k) => <button key={k} role="tab" aria-selected={tab === k} onClick={() => setTab(k)} className={`${btn} px-3 py-2 text-sm ${tab === k ? 'bg-neutral-900 text-white dark:bg-yellow-400 dark:text-black' : 'bg-white ring-1 ring-black/5 dark:bg-neutral-900'}`}>{tabs[k]}</button>)}
      </div>
      {tab === 'kpi' && <Kpis />}
      {tab === 'prontidao' && <Readiness />}
      {tab === 'vitrines' && <Workshops />}
      {tab === 'cobrancas' && <Charges />}
      {tab === 'assinaturas' && <Subscriptions />}
      {tab === 'fornecedores' && <Suppliers />}
      {tab === 'digitais' && <DigitalProducts />}
      {tab === 'regras' && <Settings />}
      {tab === 'planos' && <Plans />}
      {tab === 'especialidades' && <Specialties />}
      {tab === 'uso' && <Usage />}
      {tab === 'seguranca' && <Security />}
      {tab === 'suporte' && <Support />}
    </div>
  )
}

function Kpis() {
  const r = useQuery({ queryKey: ['mc-admin-overview'], queryFn: () => api<{ data: Overview }>('/admin/marcenaria') })
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  const o = r.data!.data
  const n = (x: Record<string, number>, k: string) => x[k] ?? 0
  const cards: [string, string | number][] = [
    ['Vitrines publicadas', n(o.workshops, 'active')], ['Aguardando análise', n(o.workshops, 'pending')], ['Rascunhos', n(o.workshops, 'draft')], ['Suspensas', n(o.workshops, 'suspended')],
    ['Clientes que pediram orçamento', o.customers], ['Pedidos (30 dias)', o.quote_requests.last_30d], ['Pedidos fechados', o.quote_requests.won], ['Conversão (encerrados)', o.conversion_rate == null ? '—' : `${o.conversion_rate.toLocaleString('pt-BR')}%`],
    ['Visitas confirmadas', n(o.visits, 'confirmed')], ['Conversas', o.conversations], ['Avaliações', `${o.reviews.count} · média ${o.reviews.avg.toLocaleString('pt-BR')}`], ['Fornecedores', o.suppliers],
    ['Projetos (fase 2)', o.projects], ['Pedidos pagos (fase 4)', o.orders], ['Volume aprovado', brl(o.volume_cents)], ['Comissões', brl(o.commission_cents)],
    ['Assinaturas ativas', o.subscriptions], ['Custo de IA no mês', `US$ ${(o.ai_cost_micros / 1_000_000).toFixed(2)}`],
  ]
  return (
    <>
      <div className="grid grid-cols-2 gap-3 md:grid-cols-4">{cards.map(([l, v]) => <div key={l} className={box}><p className="text-2xl font-black tabular-nums">{v}</p><p className="text-xs text-neutral-500">{l}</p></div>)}</div>
      <div className="grid gap-3 md:grid-cols-2">
        <div className={box}><h3 className="mb-2 font-bold">Publicadas por tipo</h3><ul className="text-sm">{Object.entries(o.workshops_by_kind).map(([k, v]) => <li key={k} className="flex justify-between py-0.5"><span>{k}</span><b>{v}</b></li>)}</ul></div>
        <div className={box}><h3 className="mb-2 font-bold">Publicadas por UF</h3><ul className="text-sm">{Object.entries(o.geo).map(([k, v]) => <li key={k} className="flex justify-between py-0.5"><span>{k}</span><b>{v}</b></li>)}</ul></div>
      </div>
      <p className="text-xs text-neutral-500">Projetos, pedidos pagos, comissões, assinaturas e IA ficam zerados até as fases 2 a 5 entrarem no ar.</p>
    </>
  )
}

function Workshops() {
  const qc = useQueryClient()
  const [status, setStatus] = useState('pending')
  const [q, setQ] = useState('')
  const [open, setOpen] = useState<number | null>(null)
  const list = useQuery({ queryKey: ['mc-admin-ws', status, q], queryFn: () => api<{ data: Row[]; meta: { total: number } }>(`/admin/marcenaria/vitrines?status=${status}&q=${encodeURIComponent(q)}`) })
  return (
    <div className="grid gap-4 lg:grid-cols-[1fr_1.2fr]">
      <div className="space-y-2">
        <div className="flex gap-2"><select value={status} onChange={(e) => setStatus(e.target.value)} className={inp}><option value="">Todas</option>{Object.entries(STATUS).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select>
          <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Buscar nome" className={inp} aria-label="Buscar vitrine" /></div>
        {list.isLoading && <Loading />}{list.error && <ErrorState error={list.error} />}
        {list.data && <p className="text-xs text-neutral-500">{list.data.meta.total} vitrine(s)</p>}
        <ul className="space-y-1">{list.data?.data.map((w) => (
          <li key={w.id}><button onClick={() => setOpen(w.id)} className={`${box} w-full text-left ${open === w.id ? 'ring-2 ring-yellow-400' : ''}`}>
            <p className="flex items-center gap-1 font-bold">{w.trade_name}{w.verified && <BadgeCheck size={14} className="text-green-700" />}</p>
            <p className="text-xs text-neutral-500">{w.kind_label} · {w.city ? `${w.city.name}/${w.city.uf}` : '—'} · {STATUS[w.status] ?? w.status} · {w.owner.email}</p>
          </button></li>
        ))}</ul>
      </div>
      {open && <WorkshopDetail id={open} onDone={() => { void qc.invalidateQueries({ queryKey: ['mc-admin-ws'] }); void qc.invalidateQueries({ queryKey: ['mc-admin-overview'] }) }} />}
    </div>
  )
}

function WorkshopDetail({ id, onDone }: { id: number; onDone: () => void }) {
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['mc-admin-w', id], queryFn: () => api<{ data: Detail }>(`/admin/marcenaria/vitrines/${id}`) })
  const plans = useQuery({ queryKey: ['mc-admin-plans'], queryFn: () => api<{ data: Plan[] }>('/admin/marcenaria/planos') })
  const [note, setNote] = useState('')
  const [featured, setFeatured] = useState('')
  const decide = useMutation({ mutationFn: (body: Record<string, unknown>) => api(`/admin/marcenaria/vitrines/${id}/decidir`, { method: 'POST', body }), onSuccess: () => { setNote(''); void qc.invalidateQueries({ queryKey: ['mc-admin-w', id] }); onDone() } })
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  const w = r.data!.data
  return (
    <div className={`${box} space-y-3`}>
      <div className="flex items-start justify-between gap-2"><div><h3 className="text-lg font-black">{w.trade_name}</h3><p className="text-xs text-neutral-500">{w.kind_label} · {STATUS[w.status]} · criada {dt(w.created_at)} · {w.views} visualizações</p></div>
        {w.status === 'active' && <a href={`${SITE}/profissionais/${w.slug}`} target="_blank" rel="noopener" className={`${btn} bg-neutral-100 dark:bg-neutral-800`}><ExternalLink size={12} /> Vitrine</a>}</div>
      {w.review_note && <p className="rounded-lg bg-amber-50 p-2 text-sm text-amber-900">Último recado: {w.review_note}</p>}
      <dl className="grid grid-cols-2 gap-x-4 gap-y-1 text-sm">
        <dt className="text-neutral-500">Dono</dt><dd>{w.owner.name} · {w.owner.email}</dd>
        <dt className="text-neutral-500">Documento</dt><dd>{w.document_type ? `${w.document_type.toUpperCase()} ${w.document_masked}` : 'não informado'}</dd>
        <dt className="text-neutral-500">Razão social</dt><dd>{w.legal_name ?? '—'}</dd>
        <dt className="text-neutral-500">Contato</dt><dd>{[w.whatsapp, w.phone, w.public_email].filter(Boolean).join(' · ') || '—'}</dd>
        <dt className="text-neutral-500">Redes</dt><dd>{[w.instagram && `@${w.instagram}`, w.website].filter(Boolean).join(' · ') || '—'}</dd>
        <dt className="text-neutral-500">Especialidades</dt><dd>{w.specialty_slugs.join(', ') || '—'}</dd>
      </dl>
      {w.about && <p className="whitespace-pre-line rounded-lg bg-neutral-50 p-2 text-sm dark:bg-neutral-800">{w.about}</p>}
      <ul className="grid grid-cols-2 gap-1 text-xs">{Object.entries(w.checklist).map(([k, ok]) => <li key={k} className="flex items-center gap-1">{ok ? <Check size={12} className="text-green-700" /> : <X size={12} className="text-red-600" />}{k}</li>)}</ul>
      <label className="block text-sm">Recado para o profissional (obrigatório para suspender ou devolver)<textarea value={note} onChange={(e) => setNote(e.target.value)} maxLength={300} rows={2} className={inp} /></label>
      <div className="flex flex-wrap gap-2">
        {w.status !== 'active' && <button onClick={() => decide.mutate({ status: 'active', note: note || null })} className={`${btn} bg-green-700 text-white`}><Check size={14} /> Publicar</button>}
        {w.status !== 'draft' && <button onClick={() => decide.mutate({ status: 'draft', note })} className={`${btn} bg-neutral-200 dark:bg-neutral-700`}>Devolver para ajustes</button>}
        {w.status !== 'suspended' && <button onClick={() => decide.mutate({ status: 'suspended', note })} className={`${btn} bg-red-600 text-white`}>Suspender</button>}
        <button onClick={() => decide.mutate({ verified: !w.verified })} className={`${btn} bg-neutral-100 dark:bg-neutral-800`}><BadgeCheck size={14} /> {w.verified ? 'Tirar selo de verificada' : 'Marcar como verificada'}</button>
      </div>
      <div className="flex flex-wrap items-end gap-2 border-t border-black/5 pt-3 dark:border-white/10">
        <label className="text-sm">Destaque até<input type="date" value={featured} onChange={(e) => setFeatured(e.target.value)} className={inp} /></label>
        <button onClick={() => decide.mutate({ featured_until: featured || null })} className={`${btn} bg-yellow-400 text-black`}>{featured ? 'Destacar' : 'Tirar destaque'}</button>
        <span className="text-xs text-neutral-500">Atual: {w.featured_until ? dt(w.featured_until) : 'sem destaque'}</span>
        <label className="ml-auto text-sm">Plano<select value={w.plan_slug} onChange={(e) => decide.mutate({ plan_slug: e.target.value })} className={inp}>{plans.data?.data.map((p) => <option key={p.slug} value={p.slug}>{p.name}{p.active ? '' : ' (inativo)'}</option>)}</select></label>
      </div>
      {decide.error && <ErrorState error={decide.error} />}
    </div>
  )
}

function Settings() {
  const r = useQuery({ queryKey: ['mc-admin-settings'], queryFn: () => api<{ data: Setting[] }>('/admin/marcenaria/regras') })
  const [vals, setVals] = useState<Record<string, number | boolean | null>>({})
  const save = useMutation({ mutationFn: () => api('/admin/marcenaria/regras', { method: 'PUT', body: { values: vals } }), onSuccess: () => { setVals({}); void r.refetch() } })
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  return (
    <div className={`${box} space-y-3`}>
      <p className="text-sm text-neutral-600 dark:text-neutral-400">Todos os valores comerciais vêm daqui (nada fica fixo no código). Campo vazio = recurso desligado ou sem cobrança. Toda alteração fica no log de auditoria.</p>
      <ul className="divide-y divide-black/5 dark:divide-white/10">{r.data!.data.map((s) => {
        const v = s.key in vals ? vals[s.key] : s.value
        return (
          <li key={s.key} className="flex flex-wrap items-center justify-between gap-2 py-2">
            <span className="text-sm">{s.label}{s.key.endsWith('_bp') && typeof v === 'number' && <span className="ml-1 text-xs text-neutral-500">= {(v / 100).toLocaleString('pt-BR')}%</span>}{s.key.endsWith('_cents') && typeof v === 'number' && <span className="ml-1 text-xs text-neutral-500">= {brl(v)}</span>}</span>
            {s.type === 'bool' ? <input type="checkbox" checked={!!v} onChange={(e) => setVals({ ...vals, [s.key]: e.target.checked })} className="size-5" aria-label={s.label} />
              : <input type="number" min={s.min ?? undefined} max={s.max ?? undefined} value={v == null ? '' : String(v)} onChange={(e) => setVals({ ...vals, [s.key]: e.target.value === '' ? null : Number(e.target.value) })} className={`${inp} w-40`} aria-label={s.label} />}
          </li>
        )
      })}</ul>
      <button onClick={() => save.mutate()} disabled={!Object.keys(vals).length || save.isPending} className={`${btn} bg-neutral-900 px-4 py-2 text-sm text-white disabled:opacity-40 dark:bg-yellow-400 dark:text-black`}>Salvar regras</button>
      {save.error && <ErrorState error={save.error} />}
    </div>
  )
}

function Plans() {
  const r = useQuery({ queryKey: ['mc-admin-plans'], queryFn: () => api<{ data: Plan[]; meta?: { erp_modules: Record<string, string> } }>('/admin/marcenaria/planos') })
  const mods = r.data?.meta?.erp_modules ?? {}
  const blank = { slug: '', name: '', description: '', price: '', interval: 'month', features: '', portfolio_media: '', members: '', active: false, position: 0, modules: [] as string[] }
  const [edit, setEdit] = useState<({ id?: number } & typeof blank) | null>(null)
  const save = useMutation({
    mutationFn: () => {
      const e = edit!
      const limits: Record<string, number> = {}
      if (e.portfolio_media) limits.portfolio_media = Number(e.portfolio_media)
      if (e.members) limits.members = Number(e.members)
      return api(`/admin/marcenaria/planos${e.id ? `/${e.id}` : ''}`, { method: e.id ? 'PUT' : 'POST', body: { slug: e.slug, name: e.name, description: e.description || null, price_cents: Math.round(Number(e.price.replace(',', '.') || 0) * 100), interval: e.interval,
        features: e.features.split('\n').map((x) => x.trim()).filter(Boolean), limits, active: e.active, position: e.position, modules: e.modules } })
    },
    onSuccess: () => { setEdit(null); void r.refetch() },
  })
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  return (
    <div className="space-y-3">
      <button onClick={() => setEdit({ ...blank })} className={`${btn} bg-neutral-900 text-white dark:bg-yellow-400 dark:text-black`}><Plus size={14} /> Novo plano</button>
      <p className="text-xs text-neutral-500">A cobrança das assinaturas pelo Mercado Pago entra na fase 4. Até lá, o plano só define limites (fotos no portfólio, membros da equipe).</p>
      <div className="grid gap-3 md:grid-cols-2">{r.data!.data.map((p) => (
        <div key={p.id} className={box}><div className="flex justify-between"><b>{p.name}</b><span className={p.active ? 'text-green-700' : 'text-neutral-500'}>{p.active ? 'Ativo' : 'Inativo'}</span></div>
          <p className="text-sm">{brl(p.price_cents)} / {p.interval === 'year' ? 'ano' : 'mês'}</p><p className="text-xs text-neutral-500">{p.slug} · limites: {JSON.stringify(p.limits ?? {})}</p>
          <button onClick={() => setEdit({ id: p.id, slug: p.slug, name: p.name, description: p.description ?? '', price: (p.price_cents / 100).toFixed(2).replace('.', ','), interval: p.interval, features: (p.features ?? []).join('\n'),
            portfolio_media: p.limits?.portfolio_media?.toString() ?? '', members: p.limits?.members?.toString() ?? '', active: p.active, position: p.position, modules: p.modules ?? [] })} className={`${btn} mt-2 bg-neutral-100 dark:bg-neutral-800`}>Editar</button></div>
      ))}</div>
      {edit && <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className={`${box} grid gap-2 md:grid-cols-2`}>
        <label className="text-sm">Código<input value={edit.slug} onChange={(e) => setEdit({ ...edit, slug: e.target.value })} required className={inp} /></label>
        <label className="text-sm">Nome<input value={edit.name} onChange={(e) => setEdit({ ...edit, name: e.target.value })} required className={inp} /></label>
        <label className="text-sm md:col-span-2">Descrição<input value={edit.description} onChange={(e) => setEdit({ ...edit, description: e.target.value })} className={inp} /></label>
        <label className="text-sm">Preço (R$)<input value={edit.price} onChange={(e) => setEdit({ ...edit, price: e.target.value })} inputMode="decimal" className={inp} /></label>
        <label className="text-sm">Período<select value={edit.interval} onChange={(e) => setEdit({ ...edit, interval: e.target.value })} className={inp}><option value="month">Mensal</option><option value="year">Anual</option></select></label>
        <label className="text-sm">Fotos/vídeos no portfólio<input type="number" min={0} value={edit.portfolio_media} onChange={(e) => setEdit({ ...edit, portfolio_media: e.target.value })} className={inp} /></label>
        <label className="text-sm">Membros da equipe<input type="number" min={0} value={edit.members} onChange={(e) => setEdit({ ...edit, members: e.target.value })} className={inp} /></label>
        <label className="text-sm md:col-span-2">Recursos (um por linha)<textarea value={edit.features} onChange={(e) => setEdit({ ...edit, features: e.target.value })} rows={3} className={inp} /></label>
        <fieldset className="text-sm md:col-span-2"><legend className="font-semibold">Módulos do ERP neste plano</legend>
          <p className="text-xs text-neutral-500">Só valem com a regra “ERP: limitar módulos pelo plano” ligada (hoje: desligada = tudo liberado).</p>
          <div className="mt-1 grid gap-1 sm:grid-cols-3">{Object.entries(mods).map(([k, v]) => <label key={k} className="flex items-center gap-2"><input type="checkbox" checked={edit.modules.includes(k)} onChange={() => setEdit({ ...edit, modules: edit.modules.includes(k) ? edit.modules.filter((x) => x !== k) : [...edit.modules, k] })} /> {v}</label>)}</div>
        </fieldset>
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={edit.active} onChange={(e) => setEdit({ ...edit, active: e.target.checked })} /> Ativo</label>
        <div className="flex gap-2 md:col-span-2"><button className={`${btn} bg-neutral-900 text-white dark:bg-yellow-400 dark:text-black`} disabled={save.isPending}>Salvar</button><button type="button" onClick={() => setEdit(null)} className={`${btn} bg-neutral-100 dark:bg-neutral-800`}>Cancelar</button></div>
        {save.error && <div className="md:col-span-2"><ErrorState error={save.error} /></div>}
      </form>}
    </div>
  )
}

function Specialties() {
  const r = useQuery({ queryKey: ['mc-admin-specs'], queryFn: () => api<{ data: { specialties: Specialty[] } }>('/marceneiro/catalog') })
  const [edit, setEdit] = useState<{ id?: number; slug: string; name: string; icon: string; position: number } | null>(null)
  const save = useMutation({ mutationFn: () => api(`/admin/marcenaria/especialidades${edit?.id ? `/${edit.id}` : ''}`, { method: edit?.id ? 'PUT' : 'POST', body: { ...edit, icon: edit?.icon || null } }), onSuccess: () => { setEdit(null); void r.refetch() } })
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  return (
    <div className="space-y-3">
      <button onClick={() => setEdit({ slug: '', name: '', icon: '', position: r.data!.data.specialties.length })} className={`${btn} bg-neutral-900 text-white dark:bg-yellow-400 dark:text-black`}><Plus size={14} /> Nova especialidade</button>
      <p className="text-xs text-neutral-500">A lista pública é guardada em cache por até 10 minutos.</p>
      <ul className={`${box} divide-y divide-black/5 dark:divide-white/10`}>{r.data!.data.specialties.map((s) => (
        <li key={s.id} className="flex items-center justify-between py-1.5 text-sm"><span>{s.name} <span className="text-xs text-neutral-500">{s.slug}</span></span><button onClick={() => setEdit({ id: s.id, slug: s.slug, name: s.name, icon: s.icon ?? '', position: s.position })} className={`${btn} bg-neutral-100 dark:bg-neutral-800`}>Editar</button></li>
      ))}</ul>
      {edit && <form onSubmit={(e) => { e.preventDefault(); save.mutate() }} className={`${box} grid gap-2 md:grid-cols-4`}>
        <input value={edit.slug} onChange={(e) => setEdit({ ...edit, slug: e.target.value })} placeholder="codigo" required className={inp} aria-label="Código" />
        <input value={edit.name} onChange={(e) => setEdit({ ...edit, name: e.target.value })} placeholder="Nome" required className={inp} aria-label="Nome" />
        <input value={edit.icon} onChange={(e) => setEdit({ ...edit, icon: e.target.value })} placeholder="ícone (lucide)" className={inp} aria-label="Ícone" />
        <input type="number" value={edit.position} onChange={(e) => setEdit({ ...edit, position: Number(e.target.value) })} className={inp} aria-label="Ordem" />
        <div className="flex gap-2 md:col-span-4"><button className={`${btn} bg-neutral-900 text-white dark:bg-yellow-400 dark:text-black`} disabled={save.isPending}>Salvar</button><button type="button" onClick={() => setEdit(null)} className={`${btn} bg-neutral-100 dark:bg-neutral-800`}>Cancelar</button></div>
        {save.error && <div className="md:col-span-4"><ErrorState error={save.error} /></div>}
      </form>}
    </div>
  )
}

// ------------------------------------------------------------------ ADR-068

interface SubRequest { id: number; trade_name: string; slug: string; plan_slug: string; plan_expires_at: string | null; plan_requested_slug: string }
interface SubActive { id: number; workshop_id: number; workshop: string | null; plan: string | null; price_cents: number; started_at: string | null; ends_at: string | null; note: string | null }

/** Planos pagos: a equipe ativa depois de receber (sem cobrança online). Valor e período vêm do plano cadastrado. */
function Subscriptions() {
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['mc-admin-subs'], queryFn: () => api<{ data: { requests: SubRequest[]; active: SubActive[] } }>('/admin/marcenaria/assinaturas') })
  const plans = useQuery({ queryKey: ['mc-admin-plans'], queryFn: () => api<{ data: Plan[] }>('/admin/marcenaria/planos') })
  const [form, setForm] = useState<{ id: number; name: string; plan_slug: string; periods: number; note: string } | null>(null)
  const done = () => { setForm(null); void qc.invalidateQueries({ queryKey: ['mc-admin-subs'] }); void qc.invalidateQueries({ queryKey: ['mc-admin-overview'] }) }
  const activate = useMutation({ mutationFn: () => api(`/admin/marcenaria/vitrines/${form!.id}/plano`, { method: 'POST', body: { plan_slug: form!.plan_slug, periods: form!.periods, note: form!.note } }), onSuccess: done })
  const cancel = useMutation({ mutationFn: ({ id, note }: { id: number; note: string }) => api(`/admin/marcenaria/vitrines/${id}/plano/cancelar`, { method: 'POST', body: { note } }), onSuccess: done })
  const paid = plans.data?.data.filter((p) => p.price_cents > 0) ?? []
  const plan = paid.find((p) => p.slug === form?.plan_slug)
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  return (
    <div className="space-y-4">
      <p className="text-sm text-neutral-600 dark:text-neutral-400">Ative só depois de receber. O valor lançado é o preço do plano × períodos, e entra como despesa paga no financeiro da marcenaria. Renovar o mesmo plano soma ao período que resta.</p>
      {form && <form onSubmit={(e) => { e.preventDefault(); activate.mutate() }} className={`${box} grid gap-2 sm:grid-cols-4`}>
        <p className="font-bold sm:col-span-4">Ativar plano — {form.name}</p>
        <select value={form.plan_slug} onChange={(e) => setForm({ ...form, plan_slug: e.target.value })} className={inp} aria-label="Plano">{paid.map((p) => <option key={p.slug} value={p.slug}>{p.name} · {brl(p.price_cents)}/{p.interval === 'year' ? 'ano' : 'mês'}</option>)}</select>
        <input type="number" min={1} max={24} value={form.periods} onChange={(e) => setForm({ ...form, periods: Number(e.target.value) })} className={inp} aria-label="Períodos" />
        <input required maxLength={300} value={form.note} onChange={(e) => setForm({ ...form, note: e.target.value })} className={`${inp} sm:col-span-2`} placeholder="Como recebeu (ex.: Pix 12/12, comprovante nº)" aria-label="Observação" />
        <p className="text-sm sm:col-span-3">Total: <b>{plan ? brl(plan.price_cents * form.periods) : '—'}</b></p>
        <div className="flex gap-2"><button className={`${btn} bg-green-700 text-white`} disabled={activate.isPending || !plan}><Check size={14} /> Ativar</button><button type="button" onClick={() => setForm(null)} className={`${btn} bg-neutral-100 dark:bg-neutral-800`}>Fechar</button></div>
        {activate.error && <p className="text-sm text-red-700 sm:col-span-4">{(activate.error as Error).message}</p>}
      </form>}
      <section><h3 className="mb-1 font-bold">Pedidos de plano ({r.data?.data.requests.length ?? 0})</h3>
        <ul className="space-y-1">{r.data?.data.requests.map((w) => <li key={w.id} className={`${box} flex flex-wrap items-center gap-2`}>
          <span className="flex-1"><b>{w.trade_name}</b> <span className="text-xs text-neutral-500">pediu {w.plan_requested_slug} · hoje {w.plan_slug}{w.plan_expires_at ? ` até ${dt(w.plan_expires_at)}` : ''}</span></span>
          <button onClick={() => setForm({ id: w.id, name: w.trade_name, plan_slug: w.plan_requested_slug, periods: 1, note: '' })} className={`${btn} bg-neutral-900 text-white dark:bg-yellow-400 dark:text-black`}>Ativar</button>
        </li>)}</ul>{!r.data?.data.requests.length && <p className="text-sm text-neutral-500">Nenhum pedido.</p>}</section>
      <section><h3 className="mb-1 font-bold">Assinaturas ativas ({r.data?.data.active.length ?? 0})</h3>
        <ul className="space-y-1">{r.data?.data.active.map((s) => <li key={s.id} className={`${box} flex flex-wrap items-center gap-2 text-sm`}>
          <span className="flex-1"><b>{s.workshop}</b> · {s.plan} · {brl(s.price_cents)} · até {dt(s.ends_at)}{s.note ? <span className="block text-xs text-neutral-500">{s.note}</span> : null}</span>
          <button onClick={() => setForm({ id: s.workshop_id, name: s.workshop ?? '', plan_slug: paid[0]?.slug ?? '', periods: 1, note: '' })} className={`${btn} bg-neutral-100 dark:bg-neutral-800`}>Renovar</button>
          <button onClick={() => { const note = prompt('Motivo do cancelamento'); if (note) cancel.mutate({ id: s.workshop_id, note }) }} className={`${btn} bg-red-50 text-red-700 dark:bg-red-950`}><X size={14} /> Cancelar</button>
        </li>)}</ul></section>
    </div>
  )
}

interface SupplierRow { id: number; name: string; kinds_label: string[]; city: string | null; coverage: string[]; status: string; document_masked: string | null; contact_phone?: string | null; contact_email?: string | null; website: string | null; review_note?: string | null; about: string | null; created_at: string | null }

function Suppliers() {
  const qc = useQueryClient()
  const [status, setStatus] = useState('pending')
  const r = useQuery({ queryKey: ['mc-admin-sup', status], queryFn: () => api<{ data: SupplierRow[] }>(`/admin/marcenaria/fornecedores${status ? `?status=${status}` : ''}`) })
  const decide = useMutation({ mutationFn: ({ id, st, note }: { id: number; st: string; note?: string }) => api(`/admin/marcenaria/fornecedores/${id}/decidir`, { method: 'POST', body: { status: st, note: note ?? null } }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['mc-admin-sup'] }) })
  return (
    <div className="space-y-2">
      <select value={status} onChange={(e) => setStatus(e.target.value)} className={`${inp} max-w-xs`} aria-label="Situação"><option value="">Todos</option><option value="pending">Em análise</option><option value="active">Ativos</option><option value="suspended">Suspensos</option></select>
      {r.isLoading && <Loading />}{r.error && <ErrorState error={r.error} />}
      {decide.error && <p className="text-sm text-red-700">{(decide.error as Error).message}</p>}
      <ul className="space-y-1">{r.data?.data.map((s) => <li key={s.id} className={box}>
        <p className="font-bold">{s.name} <span className="text-xs font-normal text-neutral-500">{STATUS[s.status] ?? s.status} · desde {dt(s.created_at)}</span></p>
        <p className="text-xs text-neutral-500">{s.kinds_label.join(', ')} · {s.city ?? 'sem cidade'} · atende {s.coverage.length ? s.coverage.join(', ') : 'Brasil'} · doc. {s.document_masked ?? '—'} · {s.contact_phone ?? ''} {s.contact_email ?? ''} {s.website ?? ''}</p>
        {s.about && <p className="mt-1 text-sm">{s.about}</p>}
        <div className="mt-2 flex gap-2">
          {s.status !== 'active' && <button onClick={() => decide.mutate({ id: s.id, st: 'active' })} className={`${btn} bg-green-700 text-white`}><Check size={14} /> Aprovar</button>}
          {s.status !== 'suspended' && <button onClick={() => { const note = prompt('Motivo (o fornecedor vê)'); if (note) decide.mutate({ id: s.id, st: 'suspended', note }) }} className={`${btn} bg-red-50 text-red-700 dark:bg-red-950`}><X size={14} /> Suspender</button>}
        </div>
      </li>)}</ul>
      {r.data && !r.data.data.length && <p className="text-sm text-neutral-500">Nenhum fornecedor nesta situação.</p>}
    </div>
  )
}

interface DigitalRow { id: number; slug: string; title: string; price_cents: number; status: string; sales_count: number; license: string; workshop: { trade_name: string } | null }

function DigitalProducts() {
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['mc-admin-digital'], queryFn: () => api<{ data: DigitalRow[] }>('/admin/marcenaria/projetos-digitais') })
  const act = useMutation({ mutationFn: ({ id, suspended, note }: { id: number; suspended: boolean; note?: string }) => api(`/admin/marcenaria/projetos-digitais/${id}/suspender`, { method: 'POST', body: { suspended, note: note ?? null } }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['mc-admin-digital'] }) })
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  return (
    <ul className="space-y-1">{r.data?.data.map((d) => <li key={d.id} className={`${box} flex flex-wrap items-center gap-2 text-sm`}>
      <span className="flex-1"><a href={`${SITE}/projetos-prontos/${d.slug}`} target="_blank" rel="noopener" className="font-bold underline">{d.title}</a> <span className="text-xs text-neutral-500">{d.workshop?.trade_name} · {brl(d.price_cents)} · {d.sales_count} venda(s) · licença {d.license}</span></span>
      {d.status === 'suspended' ? <button onClick={() => act.mutate({ id: d.id, suspended: false })} className={`${btn} bg-neutral-100 dark:bg-neutral-800`}>Liberar (volta a rascunho)</button>
        : <button onClick={() => { const note = prompt('Motivo da suspensão'); if (note) act.mutate({ id: d.id, suspended: true, note }) }} className={`${btn} bg-red-50 text-red-700 dark:bg-red-950`}><X size={14} /> Suspender</button>}
    </li>)}{!r.data?.data.length && <p className="text-sm text-neutral-500">Nenhum projeto digital publicado.</p>}</ul>
  )
}

// ------------------------------------------------------------------ cobranças de segundo nível (ADR-070)

interface ChargeRow { feature: string; label: string; trigger: 'workshop' | 'customer'; payers: string[]; enabled: boolean; payer: string; price_cents: number | null; free_quota_month: number | null
  notes: string | null; updated_at: string | null; last30: { uses: number; workshops: number; users: number; charged_cents: number } }
interface ChargeOverview { features: ChargeRow[]; wallets: { owner_type: string; owner_id: number; name: string | null; balance_cents: number }[]; pending_order_cents: number }
const PAYER: Record<string, string> = { workshop: 'Marceneiro', customer: 'Cliente' }

/** Tudo liberado por padrão. O uso é medido para decidir com números quanto e de quem cobrar. */
function Charges() {
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['mc-admin-charges'], queryFn: () => api<{ data: ChargeOverview }>('/admin/marcenaria/cobrancas') })
  const [w, setW] = useState({ owner_type: 'workshop', owner: '', amount: '', reason: 'topup', note: '' })
  const wallet = useMutation({ mutationFn: () => api('/admin/marcenaria/carteiras', { method: 'POST', body: { ...w, amount_cents: Math.round(Number(w.amount.replace(',', '.')) * 100) } }),
    onSuccess: () => { setW({ ...w, owner: '', amount: '', note: '' }); void qc.invalidateQueries({ queryKey: ['mc-admin-charges'] }) } })
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  const d = r.data!.data
  const on = d.features.filter((f) => f.enabled && (f.price_cents ?? 0) > 0).length
  return (
    <div className="space-y-4">
      <p className={`${box} text-sm`}>{on === 0 ? <><b>Tudo liberado.</b> Nenhum serviço é cobrado hoje; cada uso é apenas contado.</> : <><b>{on} serviço(s) com cobrança ligada.</b></>} Quando ligar: franquia grátis do mês primeiro (a do plano da marcenaria vale se for maior — chave <code>free_&lt;serviço&gt;</code> nos limites do plano); depois, se paga o marceneiro, sai da carteira dele (sem saldo, o serviço fica bloqueado); se paga o cliente, entra no próximo orçamento do projeto como “Serviços da plataforma” e vai para a plataforma no repasse do pagamento.</p>
      <div className="space-y-2">{d.features.map((f) => <ChargeRuleRow key={f.feature} f={f} />)}</div>
      {d.pending_order_cents > 0 && <p className="text-sm">A cobrar em orçamentos ainda não pagos: <b>{brl(d.pending_order_cents)}</b></p>}
      <section className={box}>
        <h3 className="font-bold">Carteiras (crédito pré-pago)</h3>
        <p className="text-xs text-neutral-500">Lance só depois de receber. Valor negativo para ajuste.</p>
        <form onSubmit={(e) => { e.preventDefault(); wallet.mutate() }} className="mt-2 grid gap-2 sm:grid-cols-6">
          <select value={w.owner_type} onChange={(e) => setW({ ...w, owner_type: e.target.value })} className={inp} aria-label="Dono"><option value="workshop">Marcenaria</option><option value="user">Cliente</option></select>
          <input required value={w.owner} onChange={(e) => setW({ ...w, owner: e.target.value })} className={`${inp} sm:col-span-2`} placeholder={w.owner_type === 'workshop' ? 'Nº ou endereço da vitrine' : 'E-mail do cliente'} aria-label="Quem" />
          <input required value={w.amount} onChange={(e) => setW({ ...w, amount: e.target.value })} inputMode="decimal" className={inp} placeholder="R$" aria-label="Valor" />
          <select value={w.reason} onChange={(e) => setW({ ...w, reason: e.target.value })} className={inp} aria-label="Tipo"><option value="topup">Recarga</option><option value="adjust">Ajuste</option></select>
          <input required maxLength={300} value={w.note} onChange={(e) => setW({ ...w, note: e.target.value })} className={inp} placeholder="Como recebeu" aria-label="Observação" />
          <button className={`${btn} bg-neutral-900 text-white sm:col-span-6 sm:w-fit dark:bg-yellow-400 dark:text-black`} disabled={wallet.isPending}><Plus size={14} /> Lançar</button>
        </form>
        {wallet.error && <p className="mt-1 text-sm text-red-700">{(wallet.error as Error).message}</p>}
        <ul className="mt-3 text-sm">{d.wallets.map((x) => <li key={`${x.owner_type}${x.owner_id}`} className="flex justify-between border-t border-black/5 py-1 dark:border-white/10"><span>{x.name ?? '—'} <span className="text-xs text-neutral-500">({x.owner_type === 'workshop' ? 'marcenaria' : 'cliente'})</span></span><b>{brl(x.balance_cents)}</b></li>)}</ul>
        {!d.wallets.length && <p className="mt-2 text-sm text-neutral-500">Nenhuma carteira com saldo.</p>}
      </section>
    </div>
  )
}

function ChargeRuleRow({ f }: { f: ChargeRow }) {
  const qc = useQueryClient()
  const [v, setV] = useState({ enabled: f.enabled, payer: f.payer, price: f.price_cents != null ? (f.price_cents / 100).toFixed(2).replace('.', ',') : '', quota: f.free_quota_month?.toString() ?? '', notes: f.notes ?? '' })
  const save = useMutation({ mutationFn: () => api(`/admin/marcenaria/cobrancas/${f.feature}`, { method: 'PUT', body: { enabled: v.enabled, payer: v.payer,
    price_cents: v.price ? Math.round(Number(v.price.replace(',', '.')) * 100) : null, free_quota_month: v.quota ? Number(v.quota) : null, notes: v.notes || null } }),
  onSuccess: () => void qc.invalidateQueries({ queryKey: ['mc-admin-charges'] }) })
  return (
    <form onSubmit={(e) => { e.preventDefault(); if (!v.enabled || confirm(`Ligar a cobrança de "${f.label}"? Passa a valer no próximo uso.`)) save.mutate() }} className={`${box} grid items-end gap-2 md:grid-cols-[1.6fr_repeat(4,1fr)_auto]`}>
      <div><p className="font-bold">{f.label}</p><p className="text-xs text-neutral-500">Últimos 30 dias: {f.last30.uses} uso(s) · {f.last30.workshops} marcenaria(s) · {f.last30.users} pessoa(s){f.last30.charged_cents ? ` · cobrado ${brl(f.last30.charged_cents)}` : ''}</p></div>
      <label className="text-xs">Quem paga<select value={v.payer} onChange={(e) => setV({ ...v, payer: e.target.value })} className={inp} disabled={f.payers.length < 2}>{f.payers.map((p) => <option key={p} value={p}>{PAYER[p]}</option>)}</select></label>
      <label className="text-xs">Preço por uso (R$)<input value={v.price} onChange={(e) => setV({ ...v, price: e.target.value })} inputMode="decimal" className={inp} placeholder="não definido" /></label>
      <label className="text-xs">Grátis por mês<input value={v.quota} onChange={(e) => setV({ ...v, quota: e.target.value.replace(/\D/g, '') })} inputMode="numeric" className={inp} placeholder="0" /></label>
      <label className="flex items-center gap-2 text-xs font-semibold"><input type="checkbox" checked={v.enabled} onChange={(e) => setV({ ...v, enabled: e.target.checked })} /> {v.enabled ? 'Cobrando' : 'Liberado'}</label>
      <button className={`${btn} bg-neutral-900 text-white dark:bg-yellow-400 dark:text-black`} disabled={save.isPending}><Check size={14} /> Salvar</button>
      <input value={v.notes} onChange={(e) => setV({ ...v, notes: e.target.value })} maxLength={300} className={`${inp} md:col-span-6`} placeholder="Anotação interna (ex.: ideia de preço, motivo)" aria-label="Anotação" />
      {save.error && <p className="text-sm text-red-700 md:col-span-6">{(save.error as Error).message}</p>}
    </form>
  )
}

// ------------------------------------------------------------------ prontidão (ADR-071)

interface ReadyItem { group: string; label: string; ok: boolean; level: 'required' | 'recommended' | 'optional'; hint: string; detail: string | null }
const LEVEL: Record<string, string> = { required: 'Obrigatório', recommended: 'Recomendado', optional: 'Opcional' }

/** Conferência ao vivo do que falta configurar no servidor e no painel (sem mostrar segredo). */
function Readiness() {
  const r = useQuery({ queryKey: ['mc-admin-ready'], queryFn: () => api<{ data: { ready: boolean; items: ReadyItem[]; checked_at: string } }>('/admin/marcenaria/prontidao') })
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  const d = r.data!.data
  const groups = [...new Set(d.items.map((i) => i.group))]
  const pending = d.items.filter((i) => !i.ok)
  return (
    <div className="space-y-4">
      <div className={`${box} flex flex-wrap items-center gap-2`}>
        <b className={d.ready ? 'text-green-700' : 'text-red-700'}>{d.ready ? 'Itens obrigatórios em ordem.' : 'Há itens obrigatórios pendentes.'}</b>
        <span className="text-sm text-neutral-500">{pending.length} pendência(s) · conferido {new Date(d.checked_at).toLocaleString('pt-BR')}</span>
        <button onClick={() => void r.refetch()} className={`${btn} ml-auto bg-neutral-100 dark:bg-neutral-800`}>Conferir de novo</button>
      </div>
      {groups.map((g) => <section key={g} className={box}>
        <h3 className="mb-2 font-bold">{g}</h3>
        <ul className="space-y-2">{d.items.filter((i) => i.group === g).map((i) => <li key={i.label} className="flex gap-2 text-sm">
          {i.ok ? <Check size={16} className="mt-0.5 shrink-0 text-green-700" /> : <X size={16} className={`mt-0.5 shrink-0 ${i.level === 'required' ? 'text-red-700' : 'text-amber-600'}`} />}
          <span className="min-w-0"><b>{i.label}</b> <span className="text-xs text-neutral-500">{LEVEL[i.level]}{i.detail ? ` · ${i.detail}` : ''}</span>
            {!i.ok && <span className="block text-xs text-neutral-600 dark:text-neutral-400">{i.hint}</span>}</span>
        </li>)}</ul>
      </section>)}
    </div>
  )
}

// ------------------------------------------------------------------ uso, segurança e suporte (ADR-085)

interface UsageRow { id: number; name: string; status: string; plan: string; modules: number; users: number; projects: number; orders_30d: number; pos_sales_30d: number; ai_requests_30d: number
  private_storage_bytes: number; open_support: number; last_activity: string | null }
const mb = (b: number) => (b / 1048576).toLocaleString('pt-BR', { maximumFractionDigits: 1 })

function Usage() {
  const r = useQuery({ queryKey: ['mc-admin-usage'], queryFn: () => api<{ data: UsageRow[]; note: string }>('/admin/marcenaria/uso') })
  if (r.isLoading) return <Loading />
  if (r.error) return <ErrorState error={r.error} />
  return (
    <div className={`${box} overflow-x-auto`}>
      <table className="w-full min-w-[900px] text-sm [&_td]:px-2 [&_td]:py-1.5 [&_th]:px-2 [&_th]:py-1.5">
        <thead><tr className="text-left text-xs text-neutral-500"><th>Empresa</th><th>Situação</th><th>Plano</th><th className="text-right">Módulos</th><th className="text-right">Usuários</th><th className="text-right">Projetos</th>
          <th className="text-right">Pedidos 30d</th><th className="text-right">Balcão 30d</th><th className="text-right">IA 30d</th><th className="text-right">Arquivos (MB)</th><th className="text-right">Suporte</th><th>Última atividade</th></tr></thead>
        <tbody>{r.data!.data.map((w) => <tr key={w.id} className="border-t border-black/5 dark:border-white/10 tabular-nums"><td className="font-semibold">{w.name}</td><td>{STATUS[w.status] ?? w.status}</td><td>{w.plan}</td>
          <td className="text-right">{w.modules}</td><td className="text-right">{w.users}</td><td className="text-right">{w.projects}</td><td className="text-right">{w.orders_30d}</td><td className="text-right">{w.pos_sales_30d}</td>
          <td className="text-right">{w.ai_requests_30d}</td><td className="text-right">{mb(w.private_storage_bytes)}</td><td className="text-right">{w.open_support || ''}</td><td>{dt(w.last_activity)}</td></tr>)}</tbody>
      </table>
      <p className="mt-2 text-xs text-neutral-500">{r.data!.note} Só contagens: o superadmin não abre dados privados das marcenarias.</p>
    </div>
  )
}

interface Sec { id: number; action: string; target: string | null; user: string | null; email: string | null; ip: string | null; at: string }

function Security() {
  const [f, setF] = useState({ acao: '', de: '', ate: '' })
  const qs = new URLSearchParams(Object.entries(f).filter(([, v]) => v)).toString()
  const r = useQuery({ queryKey: ['mc-admin-security', qs], queryFn: () => api<{ data: Sec[] }>(`/admin/marcenaria/seguranca${qs ? `?${qs}` : ''}`) })
  return (
    <div className="space-y-3">
      <div className="flex flex-wrap gap-2"><input value={f.acao} onChange={(e) => setF({ ...f, acao: e.target.value })} placeholder="Ação (ex.: marcenaria.member)" className={`${inp} max-w-xs`} aria-label="Ação" />
        <input type="date" value={f.de} onChange={(e) => setF({ ...f, de: e.target.value })} className={`${inp} max-w-[10rem]`} aria-label="De" />
        <input type="date" value={f.ate} onChange={(e) => setF({ ...f, ate: e.target.value })} className={`${inp} max-w-[10rem]`} aria-label="Até" /></div>
      {r.isLoading ? <Loading /> : r.error ? <ErrorState error={r.error} /> : <div className={`${box} overflow-x-auto`}>
        <table className="w-full min-w-[760px] text-sm [&_td]:px-2 [&_td]:py-1 [&_th]:px-2"><thead><tr className="text-left text-xs text-neutral-500"><th>Quando</th><th>Ação</th><th>Quem</th><th>Alvo</th><th>IP</th></tr></thead>
          <tbody>{r.data!.data.map((x) => <tr key={x.id} className="border-t border-black/5 dark:border-white/10"><td className="whitespace-nowrap">{new Date(x.at).toLocaleString('pt-BR')}</td><td className="font-mono text-xs">{x.action}</td>
            <td>{x.user ?? '—'}<span className="block text-xs text-neutral-500">{x.email}</span></td><td>{x.target}</td><td className="font-mono text-xs">{x.ip}</td></tr>)}</tbody></table>
        {!r.data!.data.length && <p className="text-sm text-neutral-500">Nada no período.</p>}
        <p className="mt-2 text-xs text-neutral-500">Ações sensíveis: equipe e perfis, módulos, exportações, cancelamentos, estornos, descontos, fechamento de caixa, contratos, preços. A consulta também fica registrada.</p></div>}
    </div>
  )
}

interface Ticket { id: number; code: string; workshop: string | null; category_label: string; subject: string; status: string; priority: string; last_message_at: string; messages?: { body: string; from_platform: boolean; user: string; at: string }[] }
const SUP: Record<string, string> = { open: 'Aguardando resposta', answered: 'Respondido', waiting: 'Aguardando a marcenaria', closed: 'Encerrado' }

function Support() {
  const qc = useQueryClient()
  const [st, setSt] = useState('open,waiting')
  const [open, setOpen] = useState<number | null>(null)
  const [body, setBody] = useState('')
  const list = useQuery({ queryKey: ['mc-admin-support', st], queryFn: () => api<{ data: Ticket[] }>(`/admin/marcenaria/suporte?status=${st}`) })
  const one = useQuery({ queryKey: ['mc-admin-support-t', open], queryFn: () => api<{ data: Ticket }>(`/admin/marcenaria/suporte/${open}`), enabled: !!open })
  const reply = useMutation({ mutationFn: (b: object) => api(`/admin/marcenaria/suporte/${open}`, { method: 'POST', body: b }), onSuccess: () => { setBody(''); void qc.invalidateQueries({ queryKey: ['mc-admin-support'] }); void qc.invalidateQueries({ queryKey: ['mc-admin-support-t', open] }) } })
  return (
    <div className="grid gap-3 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)]">
      <div className="space-y-2">
        <div className="flex gap-1">{[['open,waiting', 'Em aberto'], ['answered', 'Respondidos'], ['closed', 'Encerrados'], ['all', 'Todos']].map(([k, l]) => <button key={k} type="button" onClick={() => setSt(k)} className={`${btn} ${st === k ? 'bg-neutral-900 text-white dark:bg-yellow-400 dark:text-black' : 'bg-white ring-1 ring-black/5 dark:bg-neutral-900'}`}>{l}</button>)}</div>
        {list.isLoading ? <Loading /> : list.error ? <ErrorState error={list.error} /> : list.data!.data.map((t) => <button key={t.id} type="button" onClick={() => setOpen(t.id)} className={`${box} block w-full text-left ${open === t.id ? 'ring-2 ring-yellow-400' : ''}`}>
          <p className="font-semibold">{t.subject}</p><p className="text-xs text-neutral-500">{t.code} · {t.workshop} · {t.category_label} · {SUP[t.status] ?? t.status} · {dt(t.last_message_at)}</p></button>)}
        {list.data && !list.data.data.length && <p className="text-sm text-neutral-500">Nenhum chamado.</p>}
      </div>
      {open && <div className={`${box} space-y-2`}>{one.data ? <>
        <p className="font-black">{one.data.data.subject} <span className="text-xs font-normal text-neutral-500">{one.data.data.code} · {one.data.data.workshop}</span></p>
        <ol className="space-y-2">{one.data.data.messages?.map((m, i) => <li key={i} className={`rounded-lg p-2 text-sm ${m.from_platform ? 'bg-yellow-100 dark:bg-yellow-900/30' : 'bg-neutral-100 dark:bg-neutral-800'}`}>
          <p className="text-xs text-neutral-500">{m.user} · {new Date(m.at).toLocaleString('pt-BR')}</p><p className="whitespace-pre-line">{m.body}</p></li>)}</ol>
        {one.data.data.status !== 'closed' && <><textarea value={body} onChange={(e) => setBody(e.target.value)} rows={3} maxLength={4000} className={inp} placeholder="Resposta da plataforma" aria-label="Resposta" />
          <div className="flex flex-wrap gap-2"><button type="button" disabled={!body.trim() || reply.isPending} onClick={() => reply.mutate({ body })} className={`${btn} bg-neutral-900 text-white dark:bg-yellow-400 dark:text-black`}>Responder</button>
            <button type="button" disabled={!body.trim() || reply.isPending} onClick={() => reply.mutate({ body, status: 'waiting' })} className={`${btn} ring-1 ring-black/10`}>Responder e aguardar a marcenaria</button>
            <button type="button" onClick={() => reply.mutate({ status: 'closed' })} className={`${btn} ring-1 ring-black/10`}>Encerrar</button></div></>}
        {reply.error && <ErrorState error={reply.error} />}</> : <Loading />}</div>}
    </div>
  )
}
