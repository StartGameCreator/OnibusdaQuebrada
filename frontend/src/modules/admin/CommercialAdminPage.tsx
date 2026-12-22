import { useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api, ApiError } from '@/services/api'
import { Loading } from '@/components/States'
import { brl, dateBR, PLACEMENT_LABEL, STATUS_LABEL } from '@/modules/advertising/AdvertiserPage'
import { useTab } from '@/modules/admin/useTab'

interface Summary { revenue_month_cents: number; revenue_total_cents: number; open_invoices: number; advertisers_active: number; advertisers_pending: number; campaigns_active: number; campaigns_pending_review: number; impressions_30d: number; clicks_30d: number }
interface Plan { id: number; name: string; tier: string; price_cents: number; duration_days: number; max_regions: number; priority: number; placements: string[]; description: string | null; is_active: boolean }
interface Placement { id: number; key: string; name: string; is_enabled: boolean; programmatic_enabled: boolean; adsense_slot_id: string | null; frequency_cap_per_hour: number }
interface Advertiser { id: number; business_name: string; document: string; category: string; status: string; phone: string | null; user: { name: string; email: string } | null }
interface Creative { id: number; format: string; title: string; body: string | null; link_url: string | null; coupon_code: string | null; image_url: string | null }
interface Campaign { id: number; name: string; status: string; starts_on: string; ends_on: string; placements: string[]; advertiser: { business_name: string } | null; plan: { name: string } | null; creatives: Creative[] }
interface Invoice { id: number; amount_cents: number; status: string; due_on: string; description: string; advertiser: { business_name: string } | null; payments: { id: number; provider: string; method: string; status: string }[] }

const btn = 'btn min-h-10 bg-mist px-3 text-sm dark:bg-neutral-700'

/** Gestão comercial: planos e preços, espaços, anunciantes, análise de campanhas e faturas. */
export function CommercialAdminPage() {
  const [tab, setTab] = useTab<'resumo' | 'planos' | 'espacos' | 'anunciantes' | 'campanhas' | 'faturas'>('resumo', ['resumo', 'planos', 'espacos', 'anunciantes', 'campanhas', 'faturas'])
  return (
    <div className="space-y-4">
      <h1 className="text-2xl font-extrabold">Comercial e publicidade</h1>
      <nav className="flex gap-2 overflow-x-auto" aria-label="Seções comerciais">
        {(['resumo', 'planos', 'espacos', 'anunciantes', 'campanhas', 'faturas'] as const).map((t) => (
          <button key={t} onClick={() => setTab(t)} className={`chip ${tab === t ? 'chip-active' : ''}`}>
            {{ resumo: 'Resumo', planos: 'Planos e preços', espacos: 'Espaços e AdSense', anunciantes: 'Anunciantes', campanhas: 'Campanhas', faturas: 'Faturas' }[t]}
          </button>
        ))}
      </nav>
      {tab === 'resumo' && <SummaryView />}
      {tab === 'planos' && <Plans />}
      {tab === 'espacos' && <Placements />}
      {tab === 'anunciantes' && <Advertisers />}
      {tab === 'campanhas' && <Campaigns />}
      {tab === 'faturas' && <Invoices />}
    </div>
  )
}

function SummaryView() {
  const q = useQuery({ queryKey: ['commercial', 'summary'], queryFn: () => api<{ data: Summary }>('/admin/commercial/summary') })
  if (q.isLoading) return <Loading />
  const s = q.data?.data
  if (!s) return null
  const ctr = s.impressions_30d ? ((s.clicks_30d / s.impressions_30d) * 100).toFixed(2).replace('.', ',') : '0'
  const cards: [string, string][] = [
    ['Receita no mês', brl(s.revenue_month_cents)], ['Receita total', brl(s.revenue_total_cents)], ['Faturas em aberto', String(s.open_invoices)],
    ['Anunciantes ativos', String(s.advertisers_active)], ['Anunciantes aguardando', String(s.advertisers_pending)],
    ['Campanhas no ar', String(s.campaigns_active)], ['Campanhas para analisar', String(s.campaigns_pending_review)],
    ['Exibições (30 dias)', s.impressions_30d.toLocaleString('pt-BR')], ['Taxa de clique (30 dias)', `${ctr}%`],
  ]
  return (
    <dl className="grid grid-cols-2 gap-3 md:grid-cols-3">
      {cards.map(([k, v]) => <div key={k} className="surface p-4"><dt className="text-xs text-neutral-500">{k}</dt><dd className="text-xl font-extrabold">{v}</dd></div>)}
    </dl>
  )
}

const emptyPlan = { name: '', tier: 'bronze', price: '', duration_days: '30', max_regions: '1', priority: '1', placements: [] as string[], description: '', is_active: true }

function Plans() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['commercial', 'plans'], queryFn: () => api<{ data: Plan[]; tiers: string[]; placements: Placement[] }>('/admin/commercial/plans') })
  const [editing, setEditing] = useState<number | null>(null)
  const [f, setF] = useState(emptyPlan)
  const save = useMutation({
    mutationFn: () => {
      const body = { ...f, price_cents: Math.round(Number(f.price.replace(',', '.')) * 100), duration_days: Number(f.duration_days), max_regions: Number(f.max_regions), priority: Number(f.priority), description: f.description || null }
      return editing ? api(`/admin/commercial/plans/${editing}`, { method: 'PUT', body }) : api('/admin/commercial/plans', { method: 'POST', body })
    },
    onSuccess: () => { setEditing(null); setF(emptyPlan); qc.invalidateQueries({ queryKey: ['commercial'] }) },
  })
  if (q.isLoading) return <Loading />
  const edit = (p: Plan) => { setEditing(p.id); setF({ name: p.name, tier: p.tier, price: (p.price_cents / 100).toFixed(2).replace('.', ','), duration_days: String(p.duration_days), max_regions: String(p.max_regions), priority: String(p.priority), placements: p.placements, description: p.description ?? '', is_active: p.is_active }) }

  return (
    <div className="grid gap-4 lg:grid-cols-2">
      <ul className="space-y-2">
        {q.data?.data.length === 0 && <li className="surface p-4 text-sm">Nenhum plano cadastrado. Os preços são definidos aqui pela equipe comercial — o sistema não cria valores automaticamente.</li>}
        {q.data?.data.map((p) => (
          <li key={p.id} className="surface flex items-start justify-between gap-2 p-3 text-sm">
            <span>
              <b>{p.name}</b> <span className="text-xs uppercase text-neutral-500">{p.tier}{!p.is_active && ' · inativo'}</span>
              <span className="block">{brl(p.price_cents)} · {p.duration_days} dias · {p.max_regions} cidade(s) · prioridade {p.priority}</span>
              <span className="block text-xs text-neutral-500">{p.placements.map((k) => PLACEMENT_LABEL[k] ?? k).join(' · ')}</span>
            </span>
            <button className={btn} onClick={() => edit(p)}>Editar</button>
          </li>
        ))}
      </ul>
      <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate() }} className="surface space-y-3 p-4">
        <h2 className="font-bold">{editing ? 'Editar plano' : 'Novo plano'}</h2>
        <input className="field" required placeholder="Nome (ex.: Bairro, Cidade, Região)" value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} />
        <div className="grid grid-cols-2 gap-2">
          <label className="label">Nível<select className="field" value={f.tier} onChange={(e) => setF({ ...f, tier: e.target.value })}>{q.data?.tiers.map((t) => <option key={t}>{t}</option>)}</select></label>
          <label className="label">Preço (R$)<input className="field" required inputMode="decimal" placeholder="0,00" value={f.price} onChange={(e) => setF({ ...f, price: e.target.value })} /></label>
          <label className="label">Duração (dias)<input className="field" type="number" min={1} max={366} value={f.duration_days} onChange={(e) => setF({ ...f, duration_days: e.target.value })} /></label>
          <label className="label">Máx. de cidades<input className="field" type="number" min={1} max={50} value={f.max_regions} onChange={(e) => setF({ ...f, max_regions: e.target.value })} /></label>
          <label className="label">Prioridade (1–10)<input className="field" type="number" min={1} max={10} value={f.priority} onChange={(e) => setF({ ...f, priority: e.target.value })} /></label>
          <label className="mt-6 flex items-center gap-2 text-sm"><input type="checkbox" checked={f.is_active} onChange={(e) => setF({ ...f, is_active: e.target.checked })} /> Ativo</label>
        </div>
        <fieldset className="space-y-1 text-sm">
          <legend className="font-semibold">Espaços incluídos</legend>
          {q.data?.placements.map((pl) => (
            <label key={pl.key} className="flex items-center gap-2">
              <input type="checkbox" checked={f.placements.includes(pl.key)} onChange={(e) => setF({ ...f, placements: e.target.checked ? [...f.placements, pl.key] : f.placements.filter((x) => x !== pl.key) })} />
              {PLACEMENT_LABEL[pl.key] ?? pl.name}
            </label>
          ))}
        </fieldset>
        <textarea className="field" placeholder="Descrição para o anunciante" value={f.description} onChange={(e) => setF({ ...f, description: e.target.value })} />
        {save.error && <p role="alert" className="text-sm text-red-600">{(save.error as ApiError).message}</p>}
        <div className="flex gap-2">
          <button className="btn-primary flex-1" disabled={save.isPending || f.placements.length === 0}>Salvar plano</button>
          {editing && <button type="button" className={btn} onClick={() => { setEditing(null); setF(emptyPlan) }}>Cancelar</button>}
        </div>
      </form>
    </div>
  )
}

function Placements() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['commercial', 'plans'], queryFn: () => api<{ data: Plan[]; tiers: string[]; placements: Placement[] }>('/admin/commercial/plans') })
  const save = useMutation({
    mutationFn: (p: Placement) => api(`/admin/commercial/placements/${p.key}`, { method: 'PUT', body: { is_enabled: p.is_enabled, programmatic_enabled: p.programmatic_enabled, adsense_slot_id: p.adsense_slot_id || null, frequency_cap_per_hour: p.frequency_cap_per_hour } }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['commercial', 'plans'] }),
  })
  if (q.isLoading) return <Loading />
  return (
    <div className="space-y-3">
      <p className="text-sm text-neutral-600 dark:text-neutral-300">O AdSense só preenche um espaço quando não há anúncio próprio, o ID do cliente (<code>ADSENSE_CLIENT_ID</code>) está no servidor e o passageiro aceitou os cookies de publicidade. A tela de operação dos motoristas nunca exibe anúncios.</p>
      {q.data?.placements.map((p) => <PlacementRow key={p.key} p={p} onSave={(v) => save.mutate(v)} />)}
      {save.error && <p role="alert" className="text-sm text-red-600">{(save.error as ApiError).message}</p>}
    </div>
  )
}

function PlacementRow({ p, onSave }: { p: Placement; onSave: (p: Placement) => void }) {
  const [v, setV] = useState(p)
  return (
    <form onSubmit={(e: FormEvent) => { e.preventDefault(); onSave(v) }} className="surface grid items-end gap-2 p-3 text-sm md:grid-cols-6">
      <b className="md:col-span-2">{PLACEMENT_LABEL[p.key] ?? p.name}</b>
      <label className="flex items-center gap-2"><input type="checkbox" checked={v.is_enabled} onChange={(e) => setV({ ...v, is_enabled: e.target.checked })} /> Ativo</label>
      <label className="flex items-center gap-2"><input type="checkbox" checked={v.programmatic_enabled} onChange={(e) => setV({ ...v, programmatic_enabled: e.target.checked })} /> AdSense</label>
      <input className="field min-h-10" placeholder="Slot AdSense" value={v.adsense_slot_id ?? ''} onChange={(e) => setV({ ...v, adsense_slot_id: e.target.value })} />
      <span className="flex gap-2">
        <input className="field min-h-10 w-20" type="number" min={1} max={60} title="Exibições por hora por aparelho" value={v.frequency_cap_per_hour} onChange={(e) => setV({ ...v, frequency_cap_per_hour: Number(e.target.value) })} />
        <button className="btn-primary min-h-10 px-3">Salvar</button>
      </span>
    </form>
  )
}

function Advertisers() {
  const qc = useQueryClient()
  const [status, setStatus] = useState('pending')
  const q = useQuery({ queryKey: ['commercial', 'advertisers', status], queryFn: () => api<{ data: Advertiser[] }>(`/admin/commercial/advertisers${status ? `?status=${status}` : ''}`) })
  const review = useMutation({
    mutationFn: ({ id, s }: { id: number; s: string }) => api(`/admin/commercial/advertisers/${id}`, { method: 'PATCH', body: { status: s } }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['commercial'] }),
  })
  return (
    <div className="space-y-3">
      <select className="field max-w-xs" value={status} onChange={(e) => setStatus(e.target.value)}>
        <option value="pending">Aguardando análise</option><option value="approved">Aprovados</option><option value="suspended">Suspensos</option><option value="rejected">Recusados</option><option value="">Todos</option>
      </select>
      {q.isLoading ? <Loading /> : q.data?.data.length === 0 ? <p className="text-sm text-neutral-500">Nenhum anunciante.</p> : (
        <ul className="space-y-2">
          {q.data?.data.map((a) => (
            <li key={a.id} className="surface flex flex-wrap items-center justify-between gap-2 p-3 text-sm">
              <span><b>{a.business_name}</b> <span className="text-xs text-neutral-500">({a.category} · doc. {a.document} · {STATUS_LABEL[a.status] ?? a.status})</span>
                <span className="block text-xs">{a.user?.name} · {a.user?.email}{a.phone && ` · ${a.phone}`}</span></span>
              <span className="flex gap-2">
                {a.status !== 'approved' && <button className="btn min-h-10 bg-live px-3 text-white" onClick={() => review.mutate({ id: a.id, s: 'approved' })}>Aprovar</button>}
                {a.status === 'pending' && <button className="btn min-h-10 bg-alert px-3 text-white" onClick={() => review.mutate({ id: a.id, s: 'rejected' })}>Recusar</button>}
                {a.status === 'approved' && <button className={btn} onClick={() => review.mutate({ id: a.id, s: 'suspended' })}>Suspender</button>}
              </span>
            </li>
          ))}
        </ul>
      )}
    </div>
  )
}

function Campaigns() {
  const qc = useQueryClient()
  const [status, setStatus] = useState('pending_review')
  const [notes, setNotes] = useState<Record<number, string>>({})
  const q = useQuery({ queryKey: ['commercial', 'campaigns', status], queryFn: () => api<{ data: Campaign[] }>(`/admin/commercial/campaigns${status ? `?status=${status}` : ''}`) })
  const review = useMutation({
    mutationFn: ({ id, decision }: { id: number; decision: 'approve' | 'reject' }) => api(`/admin/commercial/campaigns/${id}`, { method: 'PATCH', body: { decision, note: notes[id] || null } }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['commercial'] }),
  })
  return (
    <div className="space-y-3">
      <select className="field max-w-xs" value={status} onChange={(e) => setStatus(e.target.value)}>
        {['pending_review', 'pending_payment', 'scheduled', 'active', 'paused', 'ended', 'rejected', 'draft'].map((s) => <option key={s} value={s}>{STATUS_LABEL[s]}</option>)}
        <option value="">Todas</option>
      </select>
      {review.error && <p role="alert" className="text-sm text-red-600">{(review.error as ApiError).message}</p>}
      {q.isLoading ? <Loading /> : q.data?.data.length === 0 ? <p className="text-sm text-neutral-500">Nenhuma campanha.</p> : (
        <ul className="space-y-3">
          {q.data?.data.map((c) => (
            <li key={c.id} className="surface space-y-2 p-4 text-sm">
              <p><b>{c.name}</b> — {c.advertiser?.business_name} · {c.plan?.name} · {dateBR(c.starts_on)} a {dateBR(c.ends_on)} <span className="chip">{STATUS_LABEL[c.status] ?? c.status}</span></p>
              <p className="text-xs text-neutral-500">{c.placements.map((k) => PLACEMENT_LABEL[k] ?? k).join(' · ')}</p>
              <ul className="grid gap-2 md:grid-cols-2">
                {c.creatives.map((cr) => (
                  <li key={cr.id} className="flex gap-2 rounded-xl border border-black/10 p-2">
                    {cr.image_url && <img src={cr.image_url} alt="" className="size-20 rounded object-cover" />}
                    <span><b>{cr.title}</b> <span className="text-xs">({cr.format})</span>{cr.body && <span className="block">{cr.body}</span>}
                      {cr.coupon_code && <span className="block font-mono text-xs">Cupom {cr.coupon_code}</span>}
                      {cr.link_url && <a className="block break-all text-xs underline" href={cr.link_url} target="_blank" rel="noopener noreferrer nofollow">{cr.link_url}</a>}</span>
                  </li>
                ))}
              </ul>
              {c.status === 'pending_review' && (
                <div className="flex flex-wrap gap-2">
                  <input className="field min-h-10 flex-1" placeholder="Observação (obrigatória ao recusar)" value={notes[c.id] ?? ''} onChange={(e) => setNotes({ ...notes, [c.id]: e.target.value })} />
                  <button className="btn min-h-10 bg-live px-3 text-white" onClick={() => review.mutate({ id: c.id, decision: 'approve' })}>Aprovar</button>
                  <button className="btn min-h-10 bg-alert px-3 text-white" disabled={!notes[c.id]} onClick={() => review.mutate({ id: c.id, decision: 'reject' })}>Recusar</button>
                </div>
              )}
            </li>
          ))}
        </ul>
      )}
    </div>
  )
}

function Invoices() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['commercial', 'invoices'], queryFn: () => api<{ data: Invoice[] }>('/admin/commercial/invoices') })
  const simulate = useMutation({ mutationFn: (paymentId: number) => api(`/admin/commercial/payments/${paymentId}/simulate`, { method: 'POST' }), onSuccess: () => qc.invalidateQueries({ queryKey: ['commercial'] }) })
  if (q.isLoading) return <Loading />
  return (
    <ul className="space-y-2">
      {simulate.error && <li role="alert" className="text-sm text-red-600">{(simulate.error as ApiError).message}</li>}
      {q.data?.data.length === 0 && <li className="text-sm text-neutral-500">Nenhuma fatura.</li>}
      {q.data?.data.map((i) => {
        const sandbox = i.payments.find((p) => p.provider === 'sandbox' && p.status === 'pending')
        return (
          <li key={i.id} className="surface flex flex-wrap items-center justify-between gap-2 p-3 text-sm">
            <span><b>{brl(i.amount_cents)}</b> — {i.advertiser?.business_name}<span className="block text-xs text-neutral-500">{i.description} · vence {dateBR(i.due_on)} · {i.payments.map((p) => `${p.method}/${p.provider}: ${p.status}`).join(', ') || 'sem cobrança'}</span></span>
            <span className="flex items-center gap-2">
              <span className="chip">{STATUS_LABEL[i.status] ?? i.status}</span>
              {sandbox && <button className={btn} title="Disponível só no ambiente de testes" onClick={() => simulate.mutate(sandbox.id)}>Simular pagamento</button>}
            </span>
          </li>
        )
      })}
    </ul>
  )
}
