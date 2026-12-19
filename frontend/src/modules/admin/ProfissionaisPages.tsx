import { useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { BadgeCheck, Check, ExternalLink, Eye, Pencil, Plus, ShieldAlert, X } from 'lucide-react'
import { api, API_URL } from '@/services/api'
import { ErrorState, Loading, PageHeader } from '@/components/States'
import { ECOSYSTEM } from '@/ecosystem'
import { useAuthStore } from '@/stores/authStore'

const money = (c: number | null | undefined) => (c != null ? (c / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }) : '—')
const parseMoney = (v: string) => { const n = Number(v.replace(/[^\d,]/g, '').replace(',', '.')); return Number.isFinite(n) ? Math.round(n * 100) : 0 }
const box = 'rounded-xl bg-white p-4 ring-1 ring-black/5 dark:bg-neutral-900'
const input = 'rounded-lg border border-neutral-300 bg-white px-2 py-1.5 text-sm dark:border-neutral-700 dark:bg-neutral-900'

interface Overview { pros: number; active: number; verified: number; pending_documents: number; pending_licenses: number; open_reports: number; requests_30d: number; quotes_30d: number; orders_30d: number; done_30d: number; requests_without_quote: number; top_categories: { category: string | null; requests: number }[]; billing_enabled: boolean; active_subscriptions: number; running_sponsorships: number }
interface Rep { id: number; target_type: string; target_id: number; reason_label: string; details: string | null; snapshot: Record<string, string | number | null>; created_at: string }
interface Prof { id: number; name: string; slug: string; url_path: string; category: string | null; municipality: string | null; status: string; document_status: string; verified: boolean; credits: number; plan: string | null; plan_expires_at: string | null; email: string | null; suspended_reason: string | null; rating: number; reviews: number; jobs_done: number }
interface Ver { kind: 'document' | 'license'; profile_id: number; license_id?: number; name: string; slug: string; account_name?: string; type?: string; last?: string; council?: string; council_label?: string; number?: string; uf?: string; file_id: number | null; since: string }

/** Abre o arquivo de conferência (disco privado) com o token, sem expor link público. */
async function openFile(id: number) {
  const token = useAuthStore.getState().token
  const res = await fetch(`${API_URL}/admin/profissionais/verification-files/${id}`, { headers: token ? { Authorization: `Bearer ${token}` } : {} })
  if (!res.ok) { alert('Não foi possível abrir o arquivo.'); return }
  const url = URL.createObjectURL(await res.blob())
  window.open(url, '_blank', 'noopener')
  setTimeout(() => URL.revokeObjectURL(url), 60_000)
}

/** Profissionais da Quebrada: visão geral, verificação de documentos e registros, denúncias e perfis. */
export function ProfissionaisModerationPage() {
  const qc = useQueryClient()
  const ov = useQuery({ queryKey: ['pros-ov'], queryFn: () => api<{ data: Overview }>('/admin/profissionais/overview') })
  const ver = useQuery({ queryKey: ['pros-ver'], queryFn: () => api<{ data: Ver[] }>('/admin/profissionais/verifications') })
  const reports = useQuery({ queryKey: ['pros-reports'], queryFn: () => api<{ data: Rep[] }>('/admin/profissionais/reports') })
  const [q, setQ] = useState('')
  const profiles = useQuery({ queryKey: ['pros-profiles', q], queryFn: () => api<{ data: Prof[] }>(`/admin/profissionais/profiles?q=${encodeURIComponent(q)}`) })
  const [note, setNote] = useState<Record<string, string>>({})
  const refresh = () => { ['pros-ov', 'pros-ver', 'pros-reports', 'pros-profiles'].forEach((k) => void qc.invalidateQueries({ queryKey: [k] })) }
  const decide = useMutation({ mutationFn: (b: { kind: string; id: number; approve: boolean; note?: string }) => api('/admin/profissionais/verifications', { method: 'POST', body: b }), onSuccess: refresh })
  const resolve = useMutation({ mutationFn: ({ id, action }: { id: number; action: string }) => api(`/admin/profissionais/reports/${id}/resolve`, { method: 'POST', body: { action, note: note[`r${id}`] || null } }), onSuccess: refresh })
  const status = useMutation({ mutationFn: ({ id, s }: { id: number; s: string }) => api(`/admin/profissionais/profiles/${id}/status`, { method: 'POST', body: { status: s, reason: note[`p${id}`] || null } }), onSuccess: refresh })
  const err = (decide.error || resolve.error || status.error) as Error | null
  const o = ov.data?.data
  const site = ECOSYSTEM.profissionais.url
  return (
    <div className="space-y-6">
      <PageHeader title="Profissionais: moderação" subtitle="Marketplace de serviços. A plataforma não intermedia pagamento. Documentos ficam em disco privado e são apagados depois da decisão; cada abertura fica na auditoria." />
      {err && <p role="alert" className="rounded bg-red-50 p-2 text-sm text-red-800">{err.message}</p>}
      {o && (
        <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
          {[['Profissionais ativos', `${o.active} de ${o.pros}`], ['Documento conferido', o.verified], ['Conferências pendentes', o.pending_documents + o.pending_licenses], ['Denúncias abertas', o.open_reports],
            ['Pedidos (30 dias)', o.requests_30d], ['Propostas (30 dias)', o.quotes_30d], ['Contratações (30 dias)', `${o.orders_30d} · ${o.done_30d} concluídas`], ['Pedidos sem proposta', o.requests_without_quote]].map(([l, v]) => (
            <div key={l as string} className={box}><p className="text-xs font-semibold text-neutral-500">{l}</p><p className="text-2xl font-black tabular-nums">{v}</p></div>
          ))}
        </div>
      )}
      {o && o.top_categories.length > 0 && <section className={box}><h2 className="mb-2 font-bold">Serviços mais pedidos (30 dias)</h2><p className="text-sm">{o.top_categories.map((c) => `${c.category} (${c.requests})`).join(' · ')}</p><p className="mt-1 text-xs text-neutral-500">"Pedidos sem proposta" altos mostram onde faltam profissionais: bom alvo para divulgação.</p></section>}

      <section className={box}>
        <h2 className="mb-2 font-bold">Conferir documentos e registros</h2>
        {ver.isLoading ? <Loading /> : ver.isError ? <ErrorState error={ver.error} /> : !ver.data?.data.length ? <p className="text-sm text-neutral-500">Nada pendente.</p> : (
          <ul className="divide-y divide-neutral-100 dark:divide-neutral-800">{ver.data.data.map((v) => {
            const key = `${v.kind}${v.license_id ?? v.profile_id}`
            const id = v.kind === 'license' ? v.license_id! : v.profile_id
            return (
              <li key={key} className="flex flex-wrap items-center gap-2 py-3 text-sm">
                <span className="min-w-0 flex-1"><b>{v.name}</b> <a href={`${site}/p/${v.slug}`} target="_blank" rel="noopener noreferrer" className="text-xs underline">perfil</a><br />
                  {v.kind === 'document' ? <>{v.type?.toUpperCase()} final {v.last} · conta: {v.account_name}</> : <>{v.council_label} nº {v.number}/{v.uf} <span className="text-xs text-neutral-500">(confira no site oficial do conselho)</span></>}
                  <span className="text-xs text-neutral-500"> · desde {new Date(v.since).toLocaleDateString('pt-BR')}</span></span>
                {v.file_id ? <button onClick={() => void openFile(v.file_id!)} className="inline-flex items-center gap-1 underline"><Eye size={14} /> Ver arquivo</button> : <span className="text-xs text-neutral-500">sem arquivo</span>}
                <input className={`${input} w-48`} placeholder="Motivo se recusar" value={note[key] ?? ''} onChange={(e) => setNote({ ...note, [key]: e.target.value })} />
                <button onClick={() => decide.mutate({ kind: v.kind, id, approve: true })} className="inline-flex items-center gap-1 rounded-lg bg-green-700 px-3 py-1.5 font-semibold text-white"><Check size={14} /> Aprovar</button>
                <button onClick={() => decide.mutate({ kind: v.kind, id, approve: false, note: note[key] })} disabled={!note[key]} className="inline-flex items-center gap-1 rounded-lg border border-red-300 px-3 py-1.5 font-semibold text-red-700 disabled:opacity-40"><X size={14} /> Recusar</button>
              </li>
            )
          })}</ul>
        )}
      </section>

      <CredentialsReview site={site} />

      <section className={box}>
        <h2 className="mb-2 flex items-center gap-2 font-bold"><ShieldAlert size={18} /> Denúncias</h2>
        {reports.isLoading ? <Loading /> : !reports.data?.data.length ? <p className="text-sm text-neutral-500">Nenhuma denúncia aberta.</p> : (
          <ul className="divide-y divide-neutral-100 dark:divide-neutral-800">{reports.data.data.map((r) => (
            <li key={r.id} className="space-y-1 py-3 text-sm">
              <p><b>{r.reason_label}</b> · {r.target_type} #{r.target_id} · {new Date(r.created_at).toLocaleString('pt-BR')}</p>
              {r.details && <p className="text-neutral-600">"{r.details}"</p>}
              <pre className="max-h-32 overflow-auto whitespace-pre-wrap rounded bg-neutral-50 p-2 text-xs dark:bg-neutral-800">{Object.entries(r.snapshot).filter(([k]) => k !== 'user_id').map(([k, v]) => `${k}: ${v ?? ''}`).join('\n')}</pre>
              <div className="flex flex-wrap items-center gap-2">
                <input className={`${input} w-64`} placeholder="Nota (motivo)" value={note[`r${r.id}`] ?? ''} onChange={(e) => setNote({ ...note, [`r${r.id}`]: e.target.value })} />
                <button onClick={() => resolve.mutate({ id: r.id, action: 'dismiss' })} className="rounded-lg border px-3 py-1.5">Arquivar</button>
                <button onClick={() => resolve.mutate({ id: r.id, action: 'hide' })} className="rounded-lg bg-amber-600 px-3 py-1.5 text-white">Ocultar conteúdo</button>
                <button onClick={() => { if (confirm('Ocultar e suspender o perfil de quem publicou?')) resolve.mutate({ id: r.id, action: 'suspend' }) }} className="rounded-lg bg-red-700 px-3 py-1.5 text-white">Ocultar e suspender</button>
              </div>
            </li>
          ))}</ul>
        )}
      </section>

      <section className={box}>
        <h2 className="mb-2 font-bold">Perfis</h2>
        <input className={`${input} mb-2 w-full max-w-sm`} placeholder="Buscar pelo nome" value={q} onChange={(e) => setQ(e.target.value)} />
        <ul className="divide-y divide-neutral-100 dark:divide-neutral-800">{profiles.data?.data.map((p) => (
          <li key={p.id} className="flex flex-wrap items-center gap-2 py-2 text-sm">
            <span className="min-w-0 flex-1"><b>{p.name}</b> · {p.category} · {p.municipality} · {p.reviews ? `${p.rating}★ (${p.reviews})` : 'sem avaliações'} · {p.jobs_done} feitos
              {p.verified && <BadgeCheck size={14} className="ml-1 inline text-green-700" />}{p.status !== 'active' && <span className="ml-1 rounded bg-red-100 px-1 text-xs text-red-800">{p.status}{p.suspended_reason ? `: ${p.suspended_reason}` : ''}</span>}</span>
            <a href={`${site}${p.url_path}`} target="_blank" rel="noopener noreferrer" className="underline"><ExternalLink size={14} className="inline" /> abrir</a>
            <input className={`${input} w-48`} placeholder="Motivo" value={note[`p${p.id}`] ?? ''} onChange={(e) => setNote({ ...note, [`p${p.id}`]: e.target.value })} />
            {p.status === 'suspended' ? <button onClick={() => status.mutate({ id: p.id, s: 'active' })} className="rounded-lg border px-3 py-1.5">Reativar</button>
              : <button onClick={() => status.mutate({ id: p.id, s: 'suspended' })} disabled={!note[`p${p.id}`]} className="rounded-lg border border-red-300 px-3 py-1.5 text-red-700 disabled:opacity-40">Suspender</button>}
          </li>
        ))}</ul>
      </section>
    </div>
  )
}

interface Plan { id: number; name: string; price_cents: number; period_days: number; monthly_quotes: number | null; credits_included: number; max_services: number; max_portfolio: number; search_boost: boolean; badge: string | null; description: string | null; is_default: boolean; is_active: boolean; sort: number }
interface Pack { id: number; name: string; credits: number; price_cents: number; is_active: boolean; sort: number }
interface Settings { billing_enabled: boolean; max_quotes: number; request_days: number; sponsored_slots: number; refund_unviewed: boolean; support_contact: string | null }
interface Sponsor { id: number; pro_profile_id: number; profile: { name: string; slug: string } | null; category: string | null; municipality_id: number | null; starts_at: string; ends_at: string; price_cents: number; impressions: number; clicks: number; status: string; running: boolean; note: string | null }

const emptyPlan = { id: 0, name: '', price: '', period_days: '30', monthly_quotes: '', credits_included: '0', max_services: '10', max_portfolio: '20', search_boost: false, badge: '', description: '', is_default: false, is_active: true }

/** Cobrança do Profissionais: ligar/desligar, planos, créditos, ativação manual e destaque pago (valores só no banco). */
export function ProfissionaisBillingPage() {
  const qc = useQueryClient()
  const st = useQuery({ queryKey: ['pros-settings'], queryFn: () => api<{ data: Settings }>('/admin/profissionais/settings') })
  const plans = useQuery({ queryKey: ['pros-plans'], queryFn: () => api<{ data: Plan[]; packages: Pack[] }>('/admin/profissionais/plans') })
  const sp = useQuery({ queryKey: ['pros-sponsors'], queryFn: () => api<{ data: Sponsor[] }>('/admin/profissionais/sponsorships') })
  const [q, setQ] = useState('')
  const profiles = useQuery({ queryKey: ['pros-profiles', q], queryFn: () => api<{ data: Prof[] }>(`/admin/profissionais/profiles?q=${encodeURIComponent(q)}`), enabled: q.length >= 2 })
  const [pf, setPf] = useState(emptyPlan)
  const [pk, setPk] = useState({ id: 0, name: '', credits: '', price: '', is_active: true })
  const [sel, setSel] = useState<Prof | null>(null)
  const [act, setAct] = useState({ plan_id: '', days: '', price: '', note: '', delta: '', reason: 'purchase', cnote: '' })
  const [spf, setSpf] = useState({ category_id: '', municipality_id: '', starts_at: '', ends_at: '', price: '', note: '' })
  const inv = (...k: string[]) => k.forEach((x) => void qc.invalidateQueries({ queryKey: [x] }))
  const saveSt = useMutation({ mutationFn: (b: Partial<Settings>) => api('/admin/profissionais/settings', { method: 'PUT', body: b }), onSuccess: () => inv('pros-settings') })
  const savePlan = useMutation({
    mutationFn: () => { const body = { name: pf.name, price_cents: parseMoney(pf.price), period_days: Number(pf.period_days), monthly_quotes: pf.monthly_quotes === '' ? null : Number(pf.monthly_quotes), credits_included: Number(pf.credits_included || 0), max_services: Number(pf.max_services), max_portfolio: Number(pf.max_portfolio), search_boost: pf.search_boost, badge: pf.badge || null, description: pf.description || null, is_default: pf.is_default, is_active: pf.is_active }
      return pf.id ? api(`/admin/profissionais/plans/${pf.id}`, { method: 'PUT', body }) : api('/admin/profissionais/plans', { method: 'POST', body }) },
    onSuccess: () => { setPf(emptyPlan); inv('pros-plans') },
  })
  const savePack = useMutation({ mutationFn: () => { const body = { name: pk.name, credits: Number(pk.credits), price_cents: parseMoney(pk.price), is_active: pk.is_active }; return pk.id ? api(`/admin/profissionais/packages/${pk.id}`, { method: 'PUT', body }) : api('/admin/profissionais/packages', { method: 'POST', body }) }, onSuccess: () => { setPk({ id: 0, name: '', credits: '', price: '', is_active: true }); inv('pros-plans') } })
  const activate = useMutation({ mutationFn: () => api(`/admin/profissionais/profiles/${sel!.id}/plan`, { method: 'POST', body: { plan_id: Number(act.plan_id), days: act.days ? Number(act.days) : null, price_cents: act.price ? parseMoney(act.price) : null, note: act.note } }), onSuccess: () => inv('pros-profiles') })
  const credits = useMutation({ mutationFn: () => api(`/admin/profissionais/profiles/${sel!.id}/credits`, { method: 'POST', body: { delta: Number(act.delta), reason: act.reason, note: act.cnote } }), onSuccess: () => inv('pros-profiles') })
  const sponsor = useMutation({ mutationFn: () => api('/admin/profissionais/sponsorships', { method: 'POST', body: { pro_profile_id: sel!.id, pro_category_id: spf.category_id ? Number(spf.category_id) : null, municipality_id: spf.municipality_id ? Number(spf.municipality_id) : null, starts_at: spf.starts_at.replace('T', ' '), ends_at: spf.ends_at.replace('T', ' '), price_cents: parseMoney(spf.price), note: spf.note || null } }), onSuccess: () => inv('pros-sponsors') })
  const cancelSp = useMutation({ mutationFn: (s: Sponsor) => api(`/admin/profissionais/sponsorships/${s.id}`, { method: 'PUT', body: { pro_profile_id: s.pro_profile_id, starts_at: s.starts_at, ends_at: s.ends_at, price_cents: s.price_cents, status: 'cancelled', note: s.note } }), onSuccess: () => inv('pros-sponsors') })
  const err = (saveSt.error || savePlan.error || savePack.error || activate.error || credits.error || sponsor.error || cancelSp.error) as Error | null
  const s = st.data?.data
  return (
    <div className="space-y-6">
      <PageHeader title="Profissionais: planos e cobrança" subtitle="Não há pagamento online: o profissional paga direto à equipe e você ativa aqui (fica no extrato e na auditoria). Valores ficam só no banco." />
      {err && <p role="alert" className="rounded bg-red-50 p-2 text-sm text-red-800">{err.message}</p>}
      {s && (
        <section className={box}>
          <h2 className="mb-2 font-bold">Configuração</h2>
          <label className="flex items-center gap-2 text-sm font-semibold"><input type="checkbox" checked={s.billing_enabled} onChange={(e) => { if (confirm(e.target.checked ? 'Ligar a cobrança? Propostas passam a usar o plano e os créditos.' : 'Desligar a cobrança? Tudo volta a ser grátis.')) saveSt.mutate({ billing_enabled: e.target.checked }) }} /> Cobrança ligada {s.billing_enabled ? '(propostas usam plano/créditos)' : '(gratuito por enquanto)'}</label>
          <div className="mt-3 flex flex-wrap gap-3 text-sm">
            <label>Propostas por pedido <input type="number" min={1} max={20} defaultValue={s.max_quotes} onBlur={(e) => saveSt.mutate({ max_quotes: Number(e.target.value) })} className={`${input} w-16`} /></label>
            <label>Validade do pedido (dias) <input type="number" min={1} max={60} defaultValue={s.request_days} onBlur={(e) => saveSt.mutate({ request_days: Number(e.target.value) })} className={`${input} w-16`} /></label>
            <label>Vagas de patrocinado na busca <input type="number" min={0} max={5} defaultValue={s.sponsored_slots} onBlur={(e) => saveSt.mutate({ sponsored_slots: Number(e.target.value) })} className={`${input} w-16`} /></label>
            <label className="flex items-center gap-1"><input type="checkbox" checked={s.refund_unviewed} onChange={(e) => saveSt.mutate({ refund_unviewed: e.target.checked })} /> Devolver crédito de proposta não vista</label>
            <label className="w-full">Contato para pagar plano/créditos (aparece ao profissional) <input defaultValue={s.support_contact ?? ''} onBlur={(e) => saveSt.mutate({ support_contact: e.target.value || null })} className={`${input} w-full max-w-lg`} placeholder="Ex.: WhatsApp oficial da Daquebrada ou e-mail do comercial" /></label>
          </div>
        </section>
      )}

      <section className={box}>
        <h2 className="mb-2 font-bold">Planos</h2>
        {plans.isLoading ? <Loading /> : <table className="w-full text-sm"><thead><tr className="text-left text-neutral-500"><th>Plano</th><th>Preço</th><th>Propostas</th><th>Créditos</th><th>Limites</th><th /></tr></thead><tbody>
          {plans.data?.data.map((p) => <tr key={p.id} className={`border-t border-neutral-100 dark:border-neutral-800 ${p.is_active ? '' : 'opacity-50'}`}><td className="py-1.5"><b>{p.name}</b>{p.is_default && ' (padrão)'}{p.badge && ` · ${p.badge}`}{p.search_boost && ' · destaque'}</td><td>{money(p.price_cents)} / {p.period_days} d</td><td>{p.monthly_quotes ?? 'sem limite'}</td><td>{p.credits_included}</td><td>{p.max_services} serviços · {p.max_portfolio} fotos</td>
            <td><button onClick={() => setPf({ id: p.id, name: p.name, price: (p.price_cents / 100).toString().replace('.', ','), period_days: String(p.period_days), monthly_quotes: p.monthly_quotes == null ? '' : String(p.monthly_quotes), credits_included: String(p.credits_included), max_services: String(p.max_services), max_portfolio: String(p.max_portfolio), search_boost: p.search_boost, badge: p.badge ?? '', description: p.description ?? '', is_default: p.is_default, is_active: p.is_active })} aria-label="Editar"><Pencil size={14} /></button></td></tr>)}
        </tbody></table>}
        <form onSubmit={(e: FormEvent) => { e.preventDefault(); savePlan.mutate() }} className="mt-3 flex flex-wrap items-end gap-2 text-sm">
          <input required placeholder="Nome" value={pf.name} onChange={(e) => setPf({ ...pf, name: e.target.value })} className={input} />
          <input required placeholder="Preço R$" value={pf.price} onChange={(e) => setPf({ ...pf, price: e.target.value })} className={`${input} w-24`} />
          <input required type="number" title="Dias" value={pf.period_days} onChange={(e) => setPf({ ...pf, period_days: e.target.value })} className={`${input} w-16`} />
          <input type="number" placeholder="Propostas (vazio = sem limite)" value={pf.monthly_quotes} onChange={(e) => setPf({ ...pf, monthly_quotes: e.target.value })} className={`${input} w-52`} />
          <input type="number" title="Créditos incluídos" value={pf.credits_included} onChange={(e) => setPf({ ...pf, credits_included: e.target.value })} className={`${input} w-16`} />
          <input type="number" title="Máx. serviços" value={pf.max_services} onChange={(e) => setPf({ ...pf, max_services: e.target.value })} className={`${input} w-16`} />
          <input type="number" title="Máx. fotos" value={pf.max_portfolio} onChange={(e) => setPf({ ...pf, max_portfolio: e.target.value })} className={`${input} w-16`} />
          <input placeholder="Selo (ex.: PRO)" value={pf.badge} onChange={(e) => setPf({ ...pf, badge: e.target.value })} className={`${input} w-28`} />
          <label className="flex items-center gap-1"><input type="checkbox" checked={pf.search_boost} onChange={(e) => setPf({ ...pf, search_boost: e.target.checked })} /> destaque</label>
          <label className="flex items-center gap-1"><input type="checkbox" checked={pf.is_default} onChange={(e) => setPf({ ...pf, is_default: e.target.checked })} /> padrão</label>
          <label className="flex items-center gap-1"><input type="checkbox" checked={pf.is_active} onChange={(e) => setPf({ ...pf, is_active: e.target.checked })} /> ativo</label>
          <input placeholder="Descrição" value={pf.description} onChange={(e) => setPf({ ...pf, description: e.target.value })} className={`${input} w-64`} />
          <button className="inline-flex items-center gap-1 rounded-lg bg-neutral-900 px-3 py-1.5 font-semibold text-white dark:bg-white dark:text-neutral-900">{pf.id ? 'Salvar' : <><Plus size={14} /> Novo plano</>}</button>
          {pf.id > 0 && <button type="button" onClick={() => setPf(emptyPlan)} className="underline">cancelar</button>}
        </form>
      </section>

      <section className={box}>
        <h2 className="mb-2 font-bold">Pacotes de créditos</h2>
        <ul className="text-sm">{plans.data?.packages.map((k) => <li key={k.id} className={k.is_active ? '' : 'opacity-50'}>{k.name}: {k.credits} créditos · {money(k.price_cents)} <button onClick={() => setPk({ id: k.id, name: k.name, credits: String(k.credits), price: (k.price_cents / 100).toString().replace('.', ','), is_active: k.is_active })} aria-label="Editar"><Pencil size={12} /></button></li>)}</ul>
        <form onSubmit={(e: FormEvent) => { e.preventDefault(); savePack.mutate() }} className="mt-2 flex flex-wrap items-end gap-2 text-sm">
          <input required placeholder="Nome" value={pk.name} onChange={(e) => setPk({ ...pk, name: e.target.value })} className={input} />
          <input required type="number" placeholder="Créditos" value={pk.credits} onChange={(e) => setPk({ ...pk, credits: e.target.value })} className={`${input} w-24`} />
          <input required placeholder="Preço R$" value={pk.price} onChange={(e) => setPk({ ...pk, price: e.target.value })} className={`${input} w-24`} />
          <label className="flex items-center gap-1"><input type="checkbox" checked={pk.is_active} onChange={(e) => setPk({ ...pk, is_active: e.target.checked })} /> ativo</label>
          <button className="rounded-lg bg-neutral-900 px-3 py-1.5 font-semibold text-white dark:bg-white dark:text-neutral-900">{pk.id ? 'Salvar' : 'Novo pacote'}</button>
        </form>
      </section>

      <section className={box}>
        <h2 className="mb-2 font-bold">Ativar plano, créditos ou destaque para um profissional</h2>
        <input className={`${input} w-full max-w-sm`} placeholder="Buscar profissional pelo nome" value={q} onChange={(e) => setQ(e.target.value)} />
        {!sel && <ul className="mt-2 text-sm">{profiles.data?.data.map((p) => <li key={p.id}><button onClick={() => setSel(p)} className="underline">{p.name}</button> · {p.plan ?? '—'} · {p.credits} créditos</li>)}</ul>}
        {sel && (
          <div className="mt-3 space-y-3 text-sm">
            <p><b>{sel.name}</b> · plano {sel.plan ?? '—'}{sel.plan_expires_at ? ` até ${new Date(sel.plan_expires_at).toLocaleDateString('pt-BR')}` : ''} · {sel.credits} créditos <button onClick={() => setSel(null)} className="ml-2 underline">trocar</button></p>
            <form onSubmit={(e: FormEvent) => { e.preventDefault(); activate.mutate() }} className="flex flex-wrap items-end gap-2">
              <select required value={act.plan_id} onChange={(e) => setAct({ ...act, plan_id: e.target.value })} className={input}><option value="">Plano</option>{plans.data?.data.filter((p) => p.is_active).map((p) => <option key={p.id} value={p.id}>{p.name} · {money(p.price_cents)}</option>)}</select>
              <input type="number" placeholder="Dias (padrão do plano)" value={act.days} onChange={(e) => setAct({ ...act, days: e.target.value })} className={`${input} w-44`} />
              <input placeholder="Valor recebido R$" value={act.price} onChange={(e) => setAct({ ...act, price: e.target.value })} className={`${input} w-36`} />
              <input required placeholder="Como foi pago (comprovante)" value={act.note} onChange={(e) => setAct({ ...act, note: e.target.value })} className={`${input} w-72`} />
              <button className="rounded-lg bg-neutral-900 px-3 py-1.5 font-semibold text-white dark:bg-white dark:text-neutral-900">Ativar plano</button>
            </form>
            <form onSubmit={(e: FormEvent) => { e.preventDefault(); credits.mutate() }} className="flex flex-wrap items-end gap-2">
              <input required type="number" placeholder="Créditos (+/−)" value={act.delta} onChange={(e) => setAct({ ...act, delta: e.target.value })} className={`${input} w-32`} />
              <select value={act.reason} onChange={(e) => setAct({ ...act, reason: e.target.value })} className={input}><option value="purchase">Compra</option><option value="grant">Bônus</option><option value="adjust">Ajuste</option></select>
              <input required placeholder="Nota (comprovante / motivo)" value={act.cnote} onChange={(e) => setAct({ ...act, cnote: e.target.value })} className={`${input} w-72`} />
              <button className="rounded-lg bg-neutral-900 px-3 py-1.5 font-semibold text-white dark:bg-white dark:text-neutral-900">Lançar créditos</button>
            </form>
            <form onSubmit={(e: FormEvent) => { e.preventDefault(); sponsor.mutate() }} className="flex flex-wrap items-end gap-2">
              <input type="number" placeholder="ID do serviço/área (vazio = todos)" value={spf.category_id} onChange={(e) => setSpf({ ...spf, category_id: e.target.value })} className={`${input} w-56`} />
              <input type="number" placeholder="ID do município (vazio = todos)" value={spf.municipality_id} onChange={(e) => setSpf({ ...spf, municipality_id: e.target.value })} className={`${input} w-52`} />
              <input required type="datetime-local" value={spf.starts_at} onChange={(e) => setSpf({ ...spf, starts_at: e.target.value })} className={input} />
              <input required type="datetime-local" value={spf.ends_at} onChange={(e) => setSpf({ ...spf, ends_at: e.target.value })} className={input} />
              <input required placeholder="Valor R$" value={spf.price} onChange={(e) => setSpf({ ...spf, price: e.target.value })} className={`${input} w-24`} />
              <input placeholder="Nota" value={spf.note} onChange={(e) => setSpf({ ...spf, note: e.target.value })} className={`${input} w-48`} />
              <button className="rounded-lg bg-neutral-900 px-3 py-1.5 font-semibold text-white dark:bg-white dark:text-neutral-900">Criar destaque pago</button>
            </form>
            {(activate.isSuccess || credits.isSuccess || sponsor.isSuccess) && <p className="font-semibold text-green-700">Feito e registrado.</p>}
          </div>
        )}
      </section>

      <section className={box}>
        <h2 className="mb-2 font-bold">Destaques pagos (aparecem como "Patrocinado")</h2>
        {!sp.data?.data.length ? <p className="text-sm text-neutral-500">Nenhum.</p> : <ul className="text-sm">{sp.data.data.map((x) => <li key={x.id} className="flex flex-wrap items-center gap-2 border-t border-neutral-100 py-1.5 dark:border-neutral-800"><b>{x.profile?.name}</b> · {x.category ?? 'todas as áreas'} · {new Date(x.starts_at).toLocaleDateString('pt-BR')} → {new Date(x.ends_at).toLocaleDateString('pt-BR')} · {money(x.price_cents)} · {x.impressions} exibições · {x.clicks} cliques · {x.running ? 'no ar' : x.status}{x.status === 'active' && <button onClick={() => cancelSp.mutate(x)} className="text-red-700 underline">cancelar</button>}</li>)}</ul>}
      </section>
    </div>
  )
}

interface Cat { id: number; parent_id: number | null; slug: string; name: string; icon: string | null; council: string | null; quote_credits: number; sort: number; is_active: boolean }

/** Áreas e serviços do marketplace (conselho exigido e custo em créditos por pedido). */
export function ProfissionaisCategoriesPage() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['pros-cats'], queryFn: () => api<{ data: Cat[]; meta: { councils: Record<string, string> } }>('/admin/profissionais/categories') })
  const [f, setF] = useState({ id: 0, name: '', parent_id: '', icon: '', council: '', quote_credits: '1', sort: '0', is_active: true })
  const save = useMutation({ mutationFn: () => { const body = { name: f.name, parent_id: f.parent_id ? Number(f.parent_id) : null, icon: f.icon || null, council: f.council || null, quote_credits: Number(f.quote_credits), sort: Number(f.sort), is_active: f.is_active }; return f.id ? api(`/admin/profissionais/categories/${f.id}`, { method: 'PUT', body }) : api('/admin/profissionais/categories', { method: 'POST', body }) }, onSuccess: () => { setF({ id: 0, name: '', parent_id: '', icon: '', council: '', quote_credits: '1', sort: '0', is_active: true }); void qc.invalidateQueries({ queryKey: ['pros-cats'] }) } })
  const areas = q.data?.data.filter((c) => !c.parent_id) ?? []
  const councils = q.data?.meta.councils ?? {}
  return (
    <div className="space-y-6">
      <PageHeader title="Profissionais: áreas e serviços" subtitle="Serviço com conselho só aparece para quem tem o registro conferido. Créditos por pedido só valem com a cobrança ligada." />
      {save.error && <p role="alert" className="rounded bg-red-50 p-2 text-sm text-red-800">{(save.error as Error).message}</p>}
      <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate() }} className={`${box} flex flex-wrap items-end gap-2 text-sm`}>
        <input required placeholder="Nome" value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} className={input} />
        <select value={f.parent_id} onChange={(e) => setF({ ...f, parent_id: e.target.value })} className={input}><option value="">(é uma área)</option>{areas.map((a) => <option key={a.id} value={a.id}>{a.name}</option>)}</select>
        <select value={f.council} onChange={(e) => setF({ ...f, council: e.target.value })} className={input}><option value="">Sem conselho</option>{(Object.entries(councils) as [string, string][]).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select>
        <label>Créditos/pedido <input type="number" min={0} max={100} value={f.quote_credits} onChange={(e) => setF({ ...f, quote_credits: e.target.value })} className={`${input} w-16`} /></label>
        <label>Ordem <input type="number" value={f.sort} onChange={(e) => setF({ ...f, sort: e.target.value })} className={`${input} w-16`} /></label>
        {!f.parent_id && <input placeholder="Ícone (ex.: hammer)" value={f.icon} onChange={(e) => setF({ ...f, icon: e.target.value })} className={`${input} w-36`} />}
        <label className="flex items-center gap-1"><input type="checkbox" checked={f.is_active} onChange={(e) => setF({ ...f, is_active: e.target.checked })} /> ativo</label>
        <button className="rounded-lg bg-neutral-900 px-3 py-1.5 font-semibold text-white dark:bg-white dark:text-neutral-900">{f.id ? 'Salvar' : 'Adicionar'}</button>
      </form>
      {q.isLoading ? <Loading /> : q.isError ? <ErrorState error={q.error} /> : (
        <div className="grid gap-3 md:grid-cols-2">{areas.map((a) => (
          <section key={a.id} className={box}>
            <h2 className="flex items-center gap-2 font-bold">{a.name} <button onClick={() => setF({ id: a.id, name: a.name, parent_id: '', icon: a.icon ?? '', council: a.council ?? '', quote_credits: String(a.quote_credits), sort: String(a.sort), is_active: a.is_active })} aria-label="Editar"><Pencil size={13} /></button>{!a.is_active && <span className="text-xs text-neutral-500">(inativa)</span>}</h2>
            <ul className="mt-1 text-sm">{q.data!.data.filter((c) => c.parent_id === a.id).map((c) => <li key={c.id} className={c.is_active ? '' : 'opacity-50'}>{c.name}{c.council && <span className="ml-1 rounded bg-neutral-900 px-1 text-[10px] text-yellow-300">{c.council}</span>} <span className="text-xs text-neutral-500">· {c.quote_credits} cr</span> <button onClick={() => setF({ id: c.id, name: c.name, parent_id: String(a.id), icon: '', council: c.council ?? '', quote_credits: String(c.quote_credits), sort: String(c.sort), is_active: c.is_active })} aria-label="Editar"><Pencil size={11} /></button></li>)}</ul>
          </section>
        ))}</div>
      )}
    </div>
  )
}

interface Cred { id: number; type_label: string; title: string; issuer: string | null; year: number; month: number | null; hours: number | null; valid_until: string | null; expired: boolean; credential_code: string | null; verified: boolean; photo: { url: string | null; thumb: string | null; status: string } | null; profile: { id: number; slug: string; name: string } | null; created_at: string }

/** Certificados enviados pelos profissionais, para marcar como conferidos (auditado). */
function CredentialsReview({ site }: { site: string }) {
  const qc = useQueryClient()
  const [pending, setPending] = useState(true)
  const q = useQuery({ queryKey: ['pros-creds', pending], queryFn: () => api<{ data: Cred[] }>(`/admin/profissionais/credentials?pending=${pending ? 1 : 0}`) })
  const verify = useMutation({ mutationFn: ({ id, ok }: { id: number; ok: boolean }) => api(`/admin/profissionais/credentials/${id}/verify`, { method: 'POST', body: { verified: ok } }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['pros-creds'] }) })
  const list = q.data?.data ?? []
  return (
    <section className={box}>
      <div className="mb-2 flex flex-wrap items-center gap-2">
        <h2 className="font-bold">Certificados e cursos</h2>
        <label className="ml-auto flex items-center gap-2 text-sm"><input type="checkbox" checked={pending} onChange={(e) => setPending(e.target.checked)} /> Só os não conferidos</label>
      </div>
      <p className="mb-2 text-xs text-neutral-500">Confira pela foto e, se houver, pelo código de validação no site da instituição. "Conferido" aparece no perfil. Se o profissional mudar nome, instituição ou foto, volta para esta lista.</p>
      {q.isLoading ? <Loading /> : q.isError ? <ErrorState error={q.error} /> : !list.length ? <p className="text-sm text-neutral-500">Nada para conferir.</p> : (
        <ul className="divide-y divide-neutral-100 dark:divide-neutral-800">{list.map((c) => (
          <li key={c.id} className="flex flex-wrap items-start gap-3 py-2 text-sm">
            {c.photo?.url ? <a href={c.photo.url} target="_blank" rel="noreferrer" className="block size-16 shrink-0 overflow-hidden rounded ring-1 ring-black/10"><img src={c.photo.thumb ?? c.photo.url} alt={`Certificado ${c.title}`} className="size-full object-cover" /></a> : <span className="grid size-16 shrink-0 place-items-center rounded bg-neutral-100 text-[10px] text-neutral-500 dark:bg-neutral-800">sem foto</span>}
            <div className="min-w-0 flex-1">
              <p className="font-semibold">{c.title} <span className="font-normal text-neutral-500">· {c.type_label}</span></p>
              <p className="text-xs text-neutral-600 dark:text-neutral-400">{[c.issuer, `${c.month ? `${String(c.month).padStart(2, '0')}/` : ''}${c.year}`, c.hours && `${c.hours} h`, c.valid_until && `${c.expired ? 'venceu' : 'válido até'} ${new Date(c.valid_until + 'T12:00').toLocaleDateString('pt-BR')}`, c.credential_code && `código ${c.credential_code}`].filter(Boolean).join(' · ')}</p>
              {c.profile && <a href={`${site}/p/${c.profile.slug}`} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-xs font-semibold text-blue-700 hover:underline">{c.profile.name} <ExternalLink size={11} /></a>}
            </div>
            {c.verified
              ? <button onClick={() => verify.mutate({ id: c.id, ok: false })} className="rounded-lg border border-neutral-300 px-2 py-1 text-xs font-semibold">Tirar "conferido"</button>
              : <button onClick={() => verify.mutate({ id: c.id, ok: true })} className="inline-flex items-center gap-1 rounded-lg bg-green-700 px-2 py-1 text-xs font-semibold text-white"><BadgeCheck size={14} /> Conferido</button>}
          </li>
        ))}</ul>
      )}
      {verify.error && <p role="alert" className="mt-2 text-sm text-red-700">{(verify.error as Error).message}</p>}
    </section>
  )
}
