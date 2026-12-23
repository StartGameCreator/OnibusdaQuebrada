import { useDeferredValue, useState, type FormEvent } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api, ApiError } from '@/services/api'
import { DemoBadge } from '@/components/Badges'
import { LineVariantsEditor } from './LineVariantsEditor'
import { Empty, ErrorState, Loading } from '@/components/States'

interface LineRow {
  id: number
  code: string
  name: string
  service_type: string
  source: string
  validation_status: 'pending' | 'validated' | 'rejected'
  is_active: boolean
  is_demo: boolean
  company: { trade_name: string } | null
  variants: Array<{ id: number; direction: number; origin: string; destination: string }>
}

const VALIDATION = { pending: 'Aguardando validação', validated: 'Validada', rejected: 'Rejeitada' }

/**
 * Linhas só entram com fonte identificada (SEMOB-DF, ANTT, operadora…). A validação é um passo
 * separado, feito por quem conferiu os dados na fonte.
 */
export function LinesAdminPage() {
  const qc = useQueryClient()
  const [search, setSearch] = useState('')
  const [page, setPage] = useState(1)
  const term = useDeferredValue(search.trim())
  const q = useQuery({
    queryKey: ['admin', 'lines', 'page', term, page],
    queryFn: () => api<{ data: LineRow[]; last_page: number; total: number }>(`/admin/lines?${new URLSearchParams({ q: term, page: String(page) })}`),
    placeholderData: keepPreviousData,
  })
  const validate = useMutation({
    mutationFn: ({ line, status }: { line: LineRow; status: string }) =>
      api(`/admin/lines/${line.id}`, {
        method: 'PUT',
        body: { code: line.code, name: line.name, service_type: line.service_type, source: line.source, validation_status: status, ...(status === 'validated' ? { is_active: true } : {}) },
      }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['admin', 'lines'] }),
  })

  return (
    <div className="space-y-4">
      <h1 className="text-2xl font-extrabold">Linhas</h1>
      <NewLineForm />
      <input className="field" aria-label="Buscar linha" placeholder="Buscar por número ou nome" value={search} onChange={(e) => { setSearch(e.target.value); setPage(1) }} />
      {q.isLoading && <Loading />}
      {q.error && <ErrorState error={q.error} />}
      {q.data?.data.length === 0 && <Empty title={term ? 'Nenhuma linha encontrada' : 'Nenhuma linha cadastrada'}>{term ? 'Tente outro número ou nome.' : 'Cadastre uma linha acima ou use Importar GTFS.'}</Empty>}
      <ul className="space-y-2">
        {q.data?.data.map((l) => (
          <li key={l.id} className="surface flex flex-wrap items-center justify-between gap-2 p-3">
            <span>
              <strong>{l.code}</strong> — {l.name} {l.is_demo && <DemoBadge />}
              <span className="block text-xs text-neutral-500">
                {l.company?.trade_name ?? 'Sem operadora'} · fonte: {l.source} · {l.variants.length} sentido(s) · {VALIDATION[l.validation_status]}{!l.is_active && ' · fora do ar'}
              </span>
            </span>
            {l.validation_status === 'pending' && (
              <span className="flex gap-1">
                <button className="btn min-h-9 bg-live px-3 text-sm text-white" onClick={() => validate.mutate({ line: l, status: 'validated' })}>Validar</button>
                <button className="btn min-h-9 bg-alert px-3 text-sm text-white" onClick={() => validate.mutate({ line: l, status: 'rejected' })}>Rejeitar</button>
              </span>
            )}
            <LineVariantsEditor line={l} />
          </li>
        ))}
      </ul>
      {!!q.data && q.data.last_page > 1 && (
        <nav aria-label="Páginas" className="flex items-center justify-between gap-2 text-sm">
          <button className="btn-ghost min-h-10 px-3" disabled={page <= 1} onClick={() => setPage(page - 1)}>Anterior</button>
          <span>Página {page} de {q.data.last_page} · {q.data.total} linhas</span>
          <button className="btn-ghost min-h-10 px-3" disabled={page >= q.data.last_page} onClick={() => setPage(page + 1)}>Próxima</button>
        </nav>
      )}
    </div>
  )
}

function NewLineForm() {
  const qc = useQueryClient()
  const [form, setForm] = useState({ code: '', name: '', service_type: 'urban', source: '', source_reference: '', company_id: '' })
  const create = useMutation({
    mutationFn: () => api('/admin/lines', { method: 'POST', body: { ...form, company_id: form.company_id ? Number(form.company_id) : null } }),
    onSuccess: () => {
      setForm({ code: '', name: '', service_type: 'urban', source: '', source_reference: '', company_id: '' })
      qc.invalidateQueries({ queryKey: ['admin', 'lines'] })
    },
  })
  const submit = (e: FormEvent) => {
    e.preventDefault()
    create.mutate()
  }
  const err = create.error as ApiError | null

  return (
    <details className="surface p-4">
      <summary className="cursor-pointer font-semibold">Cadastrar linha manualmente</summary>
      <form onSubmit={submit} className="mt-3 grid gap-3 sm:grid-cols-2">
        <label><span className="label">Número</span><input className="field" required value={form.code} onChange={(e) => setForm({ ...form, code: e.target.value })} /></label>
        <label><span className="label">Nome</span><input className="field" required value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} /></label>
        <label>
          <span className="label">Tipo de serviço</span>
          <select className="field" value={form.service_type} onChange={(e) => setForm({ ...form, service_type: e.target.value })}>
            <option value="urban">Urbano</option><option value="metropolitan">Metropolitano</option><option value="interstate">Interestadual</option>
            <option value="express">Expresso</option><option value="rural">Rural</option>
          </select>
        </label>
        <label><span className="label">Código da empresa operadora</span><input className="field" inputMode="numeric" value={form.company_id} onChange={(e) => setForm({ ...form, company_id: e.target.value.replace(/\D/g, '') })} /></label>
        <label><span className="label">Fonte oficial (obrigatória)</span><input className="field" required placeholder="ex.: SEMOB-DF" value={form.source} onChange={(e) => setForm({ ...form, source: e.target.value })} /></label>
        <label><span className="label">Referência na fonte</span><input className="field" placeholder="URL ou documento" value={form.source_reference} onChange={(e) => setForm({ ...form, source_reference: e.target.value })} /></label>
        {err && <p role="alert" className="text-sm text-alert sm:col-span-2">{err.message}</p>}
        <button className="btn-primary sm:col-span-2" disabled={create.isPending}>Cadastrar (ficará aguardando validação)</button>
      </form>
    </details>
  )
}
