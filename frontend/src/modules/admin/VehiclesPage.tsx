import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Accessibility } from 'lucide-react'
import { api, ApiError } from '@/services/api'
import { DemoBadge } from '@/components/Badges'
import { Empty, ErrorState, Loading } from '@/components/States'
import { TrackersDialog } from './TrackersDialog'

interface VehicleRow {
  id: number
  company_id: number
  prefix: string
  fleet_number: string
  plate: string
  model: string | null
  status: string
  is_accessible: boolean
  is_demo: boolean
  company: { id: number; trade_name: string }
  default_line: { id: number; code: string } | null
}

const STATUS: Record<string, string> = { pending_approval: 'Aguardando aprovação', active: 'Ativo', maintenance: 'Manutenção', inactive: 'Inativo' }

export function VehiclesPage() {
  const qc = useQueryClient()
  const [filter, setFilter] = useState('')
  const [trackersFor, setTrackersFor] = useState<{ id: number; prefix: string } | null>(null)
  const q = useQuery({
    queryKey: ['admin', 'vehicles', filter],
    queryFn: () => api<{ data: VehicleRow[] }>(`/admin/vehicles${filter ? `?status=${filter}` : ''}`),
  })
  const setStatus = useMutation({
    mutationFn: (v: VehicleRow & { next: string }) =>
      api(`/admin/vehicles/${v.id}`, {
        method: 'PUT',
        body: { company_id: v.company_id, prefix: v.prefix, fleet_number: v.fleet_number, plate: v.plate, is_accessible: v.is_accessible, status: v.next },
      }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['admin', 'vehicles'] }),
  })

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-end justify-between gap-2">
        <h1 className="text-2xl font-extrabold">Veículos</h1>
        <NewVehicleForm />
        <select className="field w-auto" value={filter} onChange={(e) => setFilter(e.target.value)} aria-label="Filtrar por situação">
          <option value="">Todos</option>
          {Object.entries(STATUS).map(([k, l]) => <option key={k} value={k}>{l}</option>)}
        </select>
      </div>
      {q.isLoading && <Loading />}
      {q.error && <ErrorState error={q.error} />}
      {setStatus.error && <p role="alert" className="text-sm text-alert">{(setStatus.error as Error).message}</p>}
      {q.data?.data.length === 0 && <Empty title="Nenhum veículo" />}
      <div className="overflow-x-auto">
        <table className="w-full min-w-[640px] text-left text-sm">
          <thead className="text-xs uppercase text-neutral-500">
            <tr><th className="p-2">Prefixo</th><th className="p-2">Placa</th><th className="p-2">Empresa</th><th className="p-2">Linha</th><th className="p-2">Situação</th><th className="p-2" /></tr>
          </thead>
          <tbody>
            {q.data?.data.map((v) => (
              <tr key={v.id} className="border-t border-black/5 dark:border-white/10">
                <td className="p-2 font-semibold">
                  {v.prefix} {v.is_accessible && <Accessibility size={14} className="inline" aria-label="Acessível" />} {v.is_demo && <DemoBadge />}
                </td>
                <td className="p-2 font-mono">{v.plate}</td>
                <td className="p-2">{v.company.trade_name}</td>
                <td className="p-2">{v.default_line?.code ?? '—'}</td>
                <td className="p-2">{STATUS[v.status] ?? v.status}</td>
                <td className="p-2 text-right">
                  {v.status === 'pending_approval' && (
                    <button className="btn min-h-9 bg-live px-3 text-sm text-white" onClick={() => setStatus.mutate({ ...v, next: 'active' })}>Aprovar</button>
                  )}
                  {v.status === 'active' && (
                    <button className="btn-ghost min-h-9 px-3 text-sm" onClick={() => setStatus.mutate({ ...v, next: 'maintenance' })}>Manutenção</button>
                  )}
                  {v.status === 'maintenance' && (
                    <button className="btn-ghost min-h-9 px-3 text-sm" onClick={() => setStatus.mutate({ ...v, next: 'active' })}>Reativar</button>
                  )}
                  {v.status !== 'pending_approval' && (
                    <button className="btn-ghost min-h-9 px-3 text-sm" onClick={() => setTrackersFor(v)}>Rastreadores</button>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {trackersFor && <TrackersDialog vehicle={trackersFor} onClose={() => setTrackersFor(null)} />}
    </div>
  )
}

function NewVehicleForm() {
  const qc = useQueryClient()
  const companies = useQuery({ queryKey: ['admin', 'companies'], queryFn: () => api<{ data: Array<{ id: number; trade_name: string }> }>('/admin/companies') })
  const [open, setOpen] = useState(false)
  const [f, setF] = useState({ company_id: '', prefix: '', fleet_number: '', plate: '', model: '', manufacturer: '', year: '', capacity: '', is_accessible: true })
  const create = useMutation({
    mutationFn: () => api('/admin/vehicles', { method: 'POST', body: {
      ...f, company_id: Number(f.company_id), year: f.year ? Number(f.year) : null, capacity: f.capacity ? Number(f.capacity) : null,
      model: f.model || null, manufacturer: f.manufacturer || null,
    } }),
    onSuccess: () => { setF({ ...f, prefix: '', fleet_number: '', plate: '' }); qc.invalidateQueries({ queryKey: ['admin', 'vehicles'] }) },
  })
  if (!open) return <button className="btn-primary min-h-10 text-sm" onClick={() => setOpen(true)}>Cadastrar veículo</button>
  return (
    <form onSubmit={(e) => { e.preventDefault(); create.mutate() }} className="surface grid w-full gap-2 p-4 sm:grid-cols-3">
      <select className="field sm:col-span-3" required value={f.company_id} onChange={(e) => setF({ ...f, company_id: e.target.value })}>
        <option value="">Empresa</option>
        {companies.data?.data.map((c) => <option key={c.id} value={c.id}>{c.trade_name}</option>)}
      </select>
      <input className="field" required placeholder="Prefixo" value={f.prefix} onChange={(e) => setF({ ...f, prefix: e.target.value })} />
      <input className="field" required placeholder="Nº de frota" value={f.fleet_number} onChange={(e) => setF({ ...f, fleet_number: e.target.value })} />
      <input className="field uppercase" required placeholder="Placa (ABC1D23)" value={f.plate} onChange={(e) => setF({ ...f, plate: e.target.value.toUpperCase() })} />
      <input className="field" placeholder="Modelo" value={f.model} onChange={(e) => setF({ ...f, model: e.target.value })} />
      <input className="field" placeholder="Fabricante" value={f.manufacturer} onChange={(e) => setF({ ...f, manufacturer: e.target.value })} />
      <input className="field" inputMode="numeric" placeholder="Ano" value={f.year} onChange={(e) => setF({ ...f, year: e.target.value.replace(/\D/g, '') })} />
      <input className="field" inputMode="numeric" placeholder="Capacidade" value={f.capacity} onChange={(e) => setF({ ...f, capacity: e.target.value.replace(/\D/g, '') })} />
      <label className="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" checked={f.is_accessible} onChange={(e) => setF({ ...f, is_accessible: e.target.checked })} /> Acessível (elevador/rampa)</label>
      {create.error && <p role="alert" className="text-sm text-alert sm:col-span-3">{(create.error as ApiError).message}</p>}
      <div className="flex gap-2 sm:col-span-3">
        <button type="button" className="btn-ghost" onClick={() => setOpen(false)}>Fechar</button>
        <button className="btn-primary flex-1" disabled={create.isPending}>Salvar veículo</button>
      </div>
    </form>
  )
}
