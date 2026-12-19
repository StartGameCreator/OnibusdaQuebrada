import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { BadgeCheck, ExternalLink, ShieldAlert } from 'lucide-react'
import { api } from '@/services/api'
import { ErrorState, Loading, PageHeader } from '@/components/States'
import { ECOSYSTEM } from '@/ecosystem'
import { hasRole, useAuthStore } from '@/stores/authStore'

const money = (c: number | null) => (c !== null && c !== undefined ? (c / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }) : '—')

interface Rep { id: number; target_type: string; target_id: number; reason: string; reason_label: string; details: string | null; snapshot: Record<string, string | number | null>; created_at: string; reported_user_id: number | null; same_target: number }
interface Prof { id: number; name: string; slug: string; url_path: string; kind_label: string; verified: boolean; status: string; age_band: string | null; member_banned: boolean; user_id: number; followers_count: number }

/** Moderação da Cultura da Quebrada: denúncias (com cópia do conteúdo), ocultar, suspender, verificar perfil. */
export function CulturaModerationPage() {
  const qc = useQueryClient()
  const reports = useQuery({ queryKey: ['cul-reports'], queryFn: () => api<{ data: Rep[] }>('/admin/cultura/reports') })
  const [q, setQ] = useState('')
  const profiles = useQuery({ queryKey: ['cul-profiles', q], queryFn: () => api<{ data: Prof[] }>(`/admin/cultura/profiles?q=${encodeURIComponent(q)}`) })
  const [why, setWhy] = useState<Record<number, string>>({})
  const refresh = () => { void qc.invalidateQueries({ queryKey: ['cul-reports'] }); void qc.invalidateQueries({ queryKey: ['cul-profiles'] }) }
  const resolve = useMutation({ mutationFn: ({ id, action }: { id: number; action: string }) => api(`/admin/cultura/reports/${id}/resolve`, { method: 'POST', body: { action, reason: why[id] || null } }), onSuccess: refresh })
  const ban = useMutation({ mutationFn: ({ userId, banned, reason }: { userId: number; banned: boolean; reason?: string }) => api(`/admin/cultura/members/${userId}/ban`, { method: 'POST', body: { banned, reason } }), onSuccess: refresh })
  const verify = useMutation({ mutationFn: ({ id, verified }: { id: number; verified: boolean }) => api(`/admin/cultura/profiles/${id}/verify`, { method: 'POST', body: { verified } }), onSuccess: refresh })
  const restore = useMutation({ mutationFn: ({ type, id }: { type: string; id: number }) => api(`/admin/cultura/restore/${type}/${id}`, { method: 'POST' }), onSuccess: refresh })
  const err = (resolve.error || ban.error || verify.error || restore.error) as Error | null
  return (
    <div className="space-y-6">
      <PageHeader title="Cultura: moderação" subtitle="Ódio, assédio, exposição de menor e golpe primeiro. A denúncia guarda a cópia do conteúdo. Cada decisão fica na auditoria." />
      {err && <p role="alert" className="rounded bg-red-50 p-2 text-sm text-red-800">{err.message}</p>}
      <section>
        <h2 className="mb-2 text-lg font-bold">Denúncias ({reports.data?.data.length ?? 0})</h2>
        {reports.isLoading ? <Loading /> : reports.error ? <ErrorState error={reports.error} /> : reports.data?.data.length === 0 ? <p className="surface p-4 text-neutral-500">Nada na fila.</p> : reports.data?.data.map((r) => (
          <article key={r.id} className="surface mb-3 space-y-2 p-4">
            <p className="flex flex-wrap items-center gap-2">{['hate', 'harassment', 'minor', 'sexual', 'violence'].includes(r.reason) && <ShieldAlert size={16} className="text-red-600" />}<b>{r.reason_label}</b><span className="text-sm text-neutral-500">{r.target_type} #{r.target_id} · {new Date(r.created_at).toLocaleString('pt-BR')} · {r.same_target} denúncia(s)</span></p>
            {r.details && <p className="text-sm">“{r.details}”</p>}
            <pre className="max-h-48 overflow-auto whitespace-pre-wrap rounded-xl bg-black/5 p-2 text-sm dark:bg-white/5">{Object.entries(r.snapshot).filter(([k]) => k !== 'user_id').map(([k, v]) => `${k}: ${v ?? ''}`).join('\n')}</pre>
            <div className="flex flex-wrap items-center gap-2">
              <input className="field max-w-sm" placeholder="Motivo (fica registrado)" value={why[r.id] ?? ''} onChange={(e) => setWhy({ ...why, [r.id]: e.target.value })} />
              <button className="btn-danger min-h-10" onClick={() => resolve.mutate({ id: r.id, action: 'hide' })}>{r.target_type === 'profile' ? 'Suspender perfil' : r.target_type === 'group' ? 'Suspender grupo' : 'Ocultar'}</button>
              <button className="btn-ghost min-h-10" onClick={() => resolve.mutate({ id: r.id, action: 'dismiss' })}>Improcedente</button>
              {r.reported_user_id && <button className="btn-ghost min-h-10 text-red-700" onClick={() => { const reason = prompt('Motivo da suspensão da conta na rede:'); if (reason) ban.mutate({ userId: r.reported_user_id!, banned: true, reason }) }}>Suspender conta</button>}
            </div>
          </article>
        ))}
      </section>
      <section>
        <h2 className="mb-2 text-lg font-bold">Perfis</h2>
        <input className="field mb-2 max-w-sm" placeholder="Buscar perfil pelo nome" value={q} onChange={(e) => setQ(e.target.value)} />
        <ul className="space-y-2">{profiles.data?.data.map((p) => (
          <li key={p.id} className="surface flex flex-wrap items-center gap-2 p-3 text-sm">
            <span className="mr-auto"><b>{p.name}</b> · {p.kind_label} · {p.followers_count} seguidores · {p.age_band}{p.status !== 'active' && <span className="ml-1 rounded bg-red-100 px-1 text-xs text-red-800">suspenso</span>}{p.member_banned && <span className="ml-1 rounded bg-red-100 px-1 text-xs text-red-800">conta suspensa</span>}</span>
            <a href={`${ECOSYSTEM.cultura.url}${p.url_path}`} target="_blank" rel="noopener noreferrer" className="underline"><ExternalLink size={14} className="inline" /> abrir</a>
            <button className="btn-ghost min-h-9" onClick={() => verify.mutate({ id: p.id, verified: !p.verified })}><BadgeCheck size={16} /> {p.verified ? 'Tirar verificação' : 'Verificar'}</button>
            {p.status !== 'active' && <button className="btn-ghost min-h-9" onClick={() => restore.mutate({ type: 'profile', id: p.id })}>Reativar perfil</button>}
            {p.member_banned && <button className="btn-ghost min-h-9" onClick={() => ban.mutate({ userId: p.user_id, banned: false })}>Reativar conta</button>}
            <details className="w-full"><summary className="cursor-pointer text-sm underline">Formação e prêmios (conferir documentos)</summary><CredentialReview profileId={p.id} /></details>
          </li>
        ))}</ul>
      </section>
    </div>
  )
}

interface Adv { id: number; status: string; stage: string | null; stage_label: string | null; quote_cents: number | null; plan: { name: string; price_cents: number | null } | null; advisor: string | null; request_message: string | null; created_at: string
  project: { id: number; title: string; program_label: string; call_name: string | null; call_deadline: string | null; area_label: string; total_cents: number; status_label: string; missing: string[] } | null }
interface Note { id: number; body: string; internal: boolean; from_team: boolean; author: string | null; created_at: string }
interface Plan { id: number; name: string; description: string; price_cents: number | null; is_active: boolean; sort: number }
const STAGES: Record<string, string> = { diagnosis: 'Diagnóstico e escolha do edital', writing: 'Escrita do projeto', budget: 'Orçamento e cronograma', documents: 'Documentos e cadastro', review: 'Revisão final', submission: 'Inscrição', execution: 'Execução', accountability: 'Prestação de contas' }

function ProjectNotes({ id }: { id: number }) {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['cul-project', id], queryFn: () => api<{ data: { summary: string | null; objectives: string | null; justification: string | null; accessibility: string | null; notes: Note[]; budget: { description: string; qty: number; unit_cents: number }[] } }>(`/cultura/me/projects/${id}`) })
  const [body, setBody] = useState('')
  const [internal, setInternal] = useState(false)
  const send = useMutation({ mutationFn: () => api(`/cultura/me/projects/${id}/notes`, { method: 'POST', body: { body, internal } }), onSuccess: () => { setBody(''); void qc.invalidateQueries({ queryKey: ['cul-project', id] }) } })
  const p = q.data?.data
  if (!p) return <Loading />
  return (
    <div className="space-y-2 rounded-xl bg-black/5 p-3 text-sm dark:bg-white/5">
      {(['summary', 'objectives', 'justification', 'accessibility'] as const).map((k) => p[k] && <details key={k}><summary className="cursor-pointer font-semibold">{{ summary: 'Resumo', objectives: 'Objetivos', justification: 'Justificativa', accessibility: 'Acessibilidade' }[k]}</summary><p className="whitespace-pre-line">{p[k]}</p></details>)}
      <details><summary className="cursor-pointer font-semibold">Orçamento ({p.budget.length} itens)</summary><ul>{p.budget.map((b, i) => <li key={i}>{b.description} · {b.qty} × {money(b.unit_cents)}</li>)}</ul></details>
      <ol className="space-y-1">{p.notes.map((n) => <li key={n.id} className={`rounded p-2 ${n.internal ? 'bg-amber-100 dark:bg-amber-900/30' : n.from_team ? 'bg-brand/30' : 'bg-white dark:bg-neutral-800'}`}><b>{n.internal ? 'Interna · ' : ''}{n.from_team ? n.author : 'Artista'}</b> · {new Date(n.created_at).toLocaleString('pt-BR')}<p className="whitespace-pre-line">{n.body}</p></li>)}</ol>
      <textarea className="field min-h-16 py-2" rows={2} value={body} onChange={(e) => setBody(e.target.value)} placeholder="Mensagem para o artista ou nota interna" />
      <div className="flex items-center gap-3"><label className="flex items-center gap-2"><input type="checkbox" checked={internal} onChange={(e) => setInternal(e.target.checked)} /> Nota interna (artista não vê)</label><button className="btn-primary min-h-10" disabled={!body.trim()} onClick={() => send.mutate()}>Enviar</button></div>
    </div>
  )
}

/** Assessoria de projetos de incentivo: fila, etapa, orçamento do serviço e conversa. Planos: comercial define nome e preço (no banco). */
export function CulturaAssessoriaPage() {
  const me = useAuthStore((s) => s.me)
  const staff = hasRole(me, 'culture_advisor', 'super_admin')
  const commercial = hasRole(me, 'commercial_manager', 'super_admin')
  const qc = useQueryClient()
  const [status, setStatus] = useState('')
  const list = useQuery({ queryKey: ['cul-adv', status], queryFn: () => api<{ data: Adv[] }>(`/admin/cultura/advisories${status ? `?status=${status}` : ''}`), enabled: staff })
  const plans = useQuery({ queryKey: ['cul-plans'], queryFn: () => api<{ data: Plan[] }>('/admin/cultura/plans') })
  const [open, setOpen] = useState<number | null>(null)
  const [quote, setQuote] = useState<Record<number, string>>({})
  const upd = useMutation({ mutationFn: ({ id, body }: { id: number; body: Record<string, unknown> }) => api(`/admin/cultura/advisories/${id}`, { method: 'PATCH', body }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['cul-adv'] }) })
  const [plan, setPlan] = useState({ id: 0, name: '', description: '', price: '', is_active: true, sort: '0' })
  const savePlan = useMutation({ mutationFn: () => api(plan.id ? `/admin/cultura/plans/${plan.id}` : '/admin/cultura/plans', { method: plan.id ? 'PUT' : 'POST', body: { name: plan.name, description: plan.description, price_cents: plan.price.trim() ? Math.round(Number(plan.price.replace(/\./g, '').replace(',', '.')) * 100) : null, is_active: plan.is_active, sort: Number(plan.sort) || 0 } }),
    onSuccess: () => { setPlan({ id: 0, name: '', description: '', price: '', is_active: true, sort: '0' }); void qc.invalidateQueries({ queryKey: ['cul-plans'] }) } })
  return (
    <div className="space-y-6">
      <PageHeader title="Cultura: assessoria de projetos" subtitle="Projetos para PNAB, FAC-DF, LIC-DF, Rouanet e editais do Entorno. Confira sempre o edital vigente." />
      {staff && <section>
        <div className="mb-2 flex flex-wrap gap-2">{[['', 'Abertos'], ['requested', 'Novos pedidos'], ['in_progress', 'Em andamento'], ['done', 'Concluídos'], ['cancelled', 'Cancelados']].map(([k, v]) => <button key={k} onClick={() => setStatus(k)} aria-pressed={status === k} className={`chip ${status === k ? 'chip-active' : ''}`}>{v}</button>)}</div>
        {upd.error && <p role="alert" className="mb-2 rounded bg-red-50 p-2 text-sm text-red-800">{(upd.error as Error).message}</p>}
        {list.isLoading ? <Loading /> : list.data?.data.length === 0 ? <p className="surface p-4 text-neutral-500">Nenhum projeto aqui.</p> : list.data?.data.map((a) => a.project && (
          <article key={a.id} className="surface mb-3 space-y-2 p-4">
            <p className="flex flex-wrap items-center gap-2"><b>{a.project.title}</b><span className="text-sm text-neutral-500">{a.project.program_label}{a.project.call_name && ` · ${a.project.call_name}`} · {a.project.area_label} · {money(a.project.total_cents)}{a.project.call_deadline && ` · prazo ${new Date(`${a.project.call_deadline}T12:00:00`).toLocaleDateString('pt-BR')}`}</span></p>
            <p className="text-sm">Status: <b>{a.status}</b>{a.stage_label && ` · ${a.stage_label}`}{a.advisor && ` · com ${a.advisor}`}{a.plan && ` · plano ${a.plan.name} (${money(a.plan.price_cents)})`}</p>
            {a.request_message && <p className="text-sm">“{a.request_message}”</p>}
            {a.project.missing.length > 0 && <p className="text-sm text-amber-800">Falta: {a.project.missing.join(', ')}</p>}
            <div className="flex flex-wrap items-center gap-2">
              {!a.advisor && <button className="btn-primary min-h-10" onClick={() => upd.mutate({ id: a.id, body: { assign_me: true, status: 'accepted' } })}>Assumir</button>}
              <select className="field w-auto" value={a.stage ?? ''} onChange={(e) => upd.mutate({ id: a.id, body: { stage: e.target.value, status: 'in_progress' } })} aria-label="Etapa">{Object.entries(STAGES).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select>
              <input className="field w-36" inputMode="decimal" placeholder="Orçamento R$" value={quote[a.id] ?? (a.quote_cents !== null ? String(a.quote_cents / 100) : '')} onChange={(e) => setQuote({ ...quote, [a.id]: e.target.value })} aria-label="Orçamento do serviço" />
              <button className="btn-ghost min-h-10" onClick={() => upd.mutate({ id: a.id, body: { quote_cents: Math.round(Number((quote[a.id] ?? '0').replace(/\./g, '').replace(',', '.')) * 100) } })}>Salvar orçamento</button>
              <button className="btn-ghost min-h-10" onClick={() => upd.mutate({ id: a.id, body: { status: 'done' } })}>Concluir</button>
              <button className="btn-ghost min-h-10 text-red-700" onClick={() => { if (confirm('Cancelar a assessoria deste projeto?')) upd.mutate({ id: a.id, body: { status: 'cancelled' } }) }}>Cancelar</button>
              <button className="btn-ghost min-h-10" onClick={() => setOpen(open === a.project!.id ? null : a.project!.id)}>{open === a.project.id ? 'Fechar projeto' : 'Abrir projeto e conversa'}</button>
            </div>
            {open === a.project.id && <ProjectNotes id={a.project.id} />}
          </article>
        ))}
      </section>}
      <section>
        <h2 className="mb-2 text-lg font-bold">Planos de assessoria</h2>
        <p className="mb-2 text-sm text-neutral-500">Nome, descrição e preço ficam no banco. Sem preço = "sob consulta".</p>
        <ul className="mb-3 space-y-2">{plans.data?.data.map((p) => <li key={p.id} className="surface flex flex-wrap items-center gap-2 p-3 text-sm"><b className="mr-auto">{p.name}{!p.is_active && ' (inativo)'}</b><span>{p.price_cents !== null ? money(p.price_cents) : 'sob consulta'}</span>{commercial && <button className="btn-ghost min-h-9" onClick={() => setPlan({ id: p.id, name: p.name, description: p.description, price: p.price_cents !== null ? String(p.price_cents / 100) : '', is_active: p.is_active, sort: String(p.sort) })}>Editar</button>}</li>)}</ul>
        {commercial && <form onSubmit={(e) => { e.preventDefault(); savePlan.mutate() }} className="surface grid gap-2 p-4 sm:grid-cols-2">
          <input className="field" required minLength={3} maxLength={80} placeholder="Nome do plano" value={plan.name} onChange={(e) => setPlan({ ...plan, name: e.target.value })} />
          <input className="field" inputMode="decimal" placeholder="Preço R$ (vazio = sob consulta)" value={plan.price} onChange={(e) => setPlan({ ...plan, price: e.target.value })} />
          <textarea className="field min-h-20 py-2 sm:col-span-2" required maxLength={600} placeholder="O que inclui" value={plan.description} onChange={(e) => setPlan({ ...plan, description: e.target.value })} />
          <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={plan.is_active} onChange={(e) => setPlan({ ...plan, is_active: e.target.checked })} /> Ativo no site</label>
          <button className="btn-primary min-h-10" disabled={savePlan.isPending}>{plan.id ? 'Salvar plano' : 'Criar plano'}</button>
          {savePlan.error && <p role="alert" className="text-sm text-red-700 sm:col-span-2">{(savePlan.error as Error).message}</p>}
        </form>}
      </section>
    </div>
  )
}

interface Cred { id: number; type_label: string; title: string; issuer: string | null; year: number | null; level: string | null; credential_code: string | null; url: string | null; verified: boolean; verified_at: string | null; image: { url: string } | null }

/** Selo "conferido": a equipe só marca depois de ver o documento (foto), o código na instituição ou o link oficial. */
function CredentialReview({ profileId }: { profileId: number }) {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['cul-creds', profileId], queryFn: () => api<{ data: Cred[] }>(`/admin/cultura/profiles/${profileId}/credentials`) })
  const set = useMutation({ mutationFn: ({ id, verified }: { id: number; verified: boolean }) => api(`/admin/cultura/credentials/${id}/verify`, { method: 'POST', body: { verified } }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['cul-creds', profileId] }) })
  if (q.isLoading) return <Loading />
  if (!q.data?.data.length) return <p className="mt-2 text-sm text-neutral-500">Nenhum item cadastrado.</p>
  return (
    <ul className="mt-2 space-y-1">
      {q.data.data.map((c) => (
        <li key={c.id} className="flex flex-wrap items-center gap-2 rounded bg-neutral-50 p-2 text-sm dark:bg-neutral-800">
          <span className="mr-auto"><b>{c.title}</b> · {c.type_label}{c.issuer && ` · ${c.issuer}`}{c.level && ` · ${c.level}`}{c.year && ` · ${c.year}`}{c.credential_code && <> · código <code>{c.credential_code}</code></>}</span>
          {c.image && <a href={c.image.url} target="_blank" rel="noopener noreferrer" className="underline">foto</a>}
          {c.url && <a href={c.url} target="_blank" rel="noopener noreferrer nofollow" className="underline">link</a>}
          <button className="btn-ghost min-h-8" onClick={() => set.mutate({ id: c.id, verified: !c.verified })}><BadgeCheck size={14} /> {c.verified ? 'Tirar selo' : 'Marcar conferido'}</button>
        </li>
      ))}
    </ul>
  )
}
