import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Check, X } from 'lucide-react'
import { api, ApiError } from '@/services/api'
import { hasRole, useAuthStore } from '@/stores/authStore'
import type { Municipality } from '@/types/api'
import { DemoBadge } from '@/components/Badges'
import { Empty, ErrorState, Loading } from '@/components/States'

interface CompanyRow {
  id: number
  trade_name: string
  legal_name: string
  cnpj: string | null
  operational_status: string
  is_demo: boolean
  vehicles_count: number
  lines_count: number
  members_count: number // pendentes
  invite_code: string | null
}

interface MemberRow {
  id: number
  position: string
  status: string
  employee_code: string | null
  created_at: string
  user: { id: number; name: string; email: string }
}

const POSITION: Record<string, string> = { owner: 'Responsável', fleet_manager: 'Gestor de frota', inspector: 'Fiscal', driver: 'Motorista', conductor: 'Cobrador' }

export function CompaniesPage() {
  const [open, setOpen] = useState<number | null>(null)
  const q = useQuery({ queryKey: ['admin', 'companies'], queryFn: () => api<{ data: CompanyRow[] }>('/admin/companies') })
  const qc = useQueryClient()
  const me = useAuthStore((s) => s.me)
  const regen = useMutation({
    mutationFn: (id: number) => api(`/admin/companies/${id}/invite-code`, { method: 'POST' }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['admin', 'companies'] }),
  })

  if (q.isLoading) return <Loading />
  if (q.error) return <ErrorState error={q.error} />

  return (
    <div className="space-y-4">
      <h1 className="text-2xl font-extrabold">Empresas de transporte</h1>
      <p className="text-sm text-neutral-500">Passe o <strong>código de convite</strong> aos motoristas e cobradores: eles informam no Perfil e o pedido chega aqui para aprovação.</p>
      {hasRole(me, 'super_admin', 'regional_admin') && <NewCompanyForm />}
      {q.data?.data.length === 0 && <Empty title="Nenhuma empresa cadastrada" />}
      <ul className="space-y-2">
        {q.data?.data.map((c) => (
          <li key={c.id} className="surface p-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <div>
                <p className="font-bold">{c.trade_name} {c.is_demo && <DemoBadge />}</p>
                <p className="text-xs text-neutral-500">
                  Convite <strong className="font-mono text-ink dark:text-brand">{c.invite_code ?? '—'}</strong> · {c.legal_name}{c.cnpj ? ` · CNPJ ${c.cnpj}` : ''} · {c.vehicles_count} ônibus · {c.lines_count} linhas
                </p>
              </div>
              <button className="btn-ghost min-h-10 text-sm" onClick={() => setOpen(open === c.id ? null : c.id)}>
                Vínculos {c.members_count > 0 && <span className="rounded-full bg-brand px-2 text-ink">{c.members_count}</span>}
              </button>
            </div>
            {open === c.id && <>
              <button className="btn-ghost mt-2 min-h-9 px-2 text-xs" onClick={() => regen.mutate(c.id)}>Gerar novo código de convite</button>
              <Members companyId={c.id} />
            </>}
          </li>
        ))}
      </ul>
    </div>
  )
}

function Members({ companyId }: { companyId: number }) {
  const qc = useQueryClient()
  const q = useQuery({
    queryKey: ['admin', 'members', companyId],
    queryFn: () => api<{ data: MemberRow[] }>(`/admin/companies/${companyId}/members`),
  })
  const review = useMutation({
    mutationFn: ({ id, status }: { id: number; status: string }) =>
      api(`/admin/companies/${companyId}/members/${id}`, { method: 'PATCH', body: { status } }),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['admin', 'members', companyId] })
      qc.invalidateQueries({ queryKey: ['admin', 'companies'] })
    },
  })

  if (q.isLoading) return <Loading />
  if (q.error) return <ErrorState error={q.error} />

  return (
    <div className="mt-3 border-t border-black/5 pt-3 dark:border-white/10">
      {review.error && <p role="alert" className="mb-2 text-sm text-alert">{(review.error as Error).message}</p>}
      {q.data?.data.length === 0 && <p className="text-sm text-neutral-500">Nenhum vínculo.</p>}
      <ul className="divide-y divide-black/5 dark:divide-white/10">
        {q.data?.data.map((m) => (
          <li key={m.id} className="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
            <span>
              <strong>{m.user.name}</strong> · {POSITION[m.position] ?? m.position}
              {m.employee_code && ` · matrícula ${m.employee_code}`}
              <span className="block text-xs text-neutral-500">{m.user.email} · {m.status}</span>
            </span>
            {m.status === 'pending' ? (
              <span className="flex gap-1">
                <button className="btn min-h-10 bg-live px-3 text-white" onClick={() => review.mutate({ id: m.id, status: 'approved' })}><Check size={16} /> Aprovar</button>
                <button className="btn min-h-10 bg-alert px-3 text-white" onClick={() => review.mutate({ id: m.id, status: 'rejected' })}><X size={16} /> Recusar</button>
              </span>
            ) : m.status === 'approved' ? (
              <button className="btn-ghost min-h-10 px-3 text-alert" onClick={() => review.mutate({ id: m.id, status: 'revoked' })}>Revogar</button>
            ) : null}
          </li>
        ))}
      </ul>
    </div>
  )
}

function NewCompanyForm() {
  const qc = useQueryClient()
  const municipalities = useQuery({ queryKey: ['municipalities'], queryFn: () => api<{ data: Municipality[] }>('/municipalities'), staleTime: 86_400_000 })
  const [f, setF] = useState({ legal_name: '', trade_name: '', cnpj: '', phone: '', email: '', municipality_ids: [] as number[] })
  const create = useMutation({
    mutationFn: () => api('/admin/companies', { method: 'POST', body: { ...f, cnpj: f.cnpj || null, phone: f.phone || null, email: f.email || null } }),
    onSuccess: () => { setF({ legal_name: '', trade_name: '', cnpj: '', phone: '', email: '', municipality_ids: [] }); qc.invalidateQueries({ queryKey: ['admin', 'companies'] }) },
  })
  return (
    <details className="surface p-4">
      <summary className="cursor-pointer font-semibold">Cadastrar empresa</summary>
      <form onSubmit={(e) => { e.preventDefault(); create.mutate() }} className="mt-3 grid gap-2 sm:grid-cols-2">
        <input className="field" required placeholder="Razão social" value={f.legal_name} onChange={(e) => setF({ ...f, legal_name: e.target.value })} />
        <input className="field" required placeholder="Nome fantasia" value={f.trade_name} onChange={(e) => setF({ ...f, trade_name: e.target.value })} />
        <input className="field" inputMode="numeric" placeholder="CNPJ" value={f.cnpj} onChange={(e) => setF({ ...f, cnpj: e.target.value })} />
        <input className="field" placeholder="Telefone" value={f.phone} onChange={(e) => setF({ ...f, phone: e.target.value })} />
        <input className="field sm:col-span-2" type="email" placeholder="E-mail" value={f.email} onChange={(e) => setF({ ...f, email: e.target.value })} />
        <select multiple className="field min-h-28 py-2 sm:col-span-2" aria-label="Municípios atendidos" value={f.municipality_ids.map(String)}
          onChange={(e) => setF({ ...f, municipality_ids: [...e.target.selectedOptions].map((o) => Number(o.value)) })}>
          {municipalities.data?.data.map((m) => <option key={m.id} value={m.id}>{m.name} ({m.uf})</option>)}
        </select>
        {create.error && <p role="alert" className="text-sm text-alert sm:col-span-2">{(create.error as ApiError).message}</p>}
        <button className="btn-primary sm:col-span-2" disabled={create.isPending}>Cadastrar empresa</button>
      </form>
    </details>
  )
}
