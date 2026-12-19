import { useState } from 'react'
import { Link } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { Accessibility, MapPinned } from 'lucide-react'
import { api } from '@/services/api'
import { DemoBadge, FreshnessBadge } from '@/components/Badges'
import { Empty, ErrorState, Loading, PageHeader } from '@/components/States'
import type { CatalogVehicle, OnboardInfo } from '@/types/api'
import { FilterBar, type FleetFilter } from './FilterBar'
import { OnboardLabel } from './OnboardButton'

/** Todos os ônibus cadastrados, em operação ou não, com filtros por empresa e destino. */
export function VehiclesCatalogPage() {
  const [filter, setFilter] = useState<FleetFilter>({ companyId: '', destination: '' })
  const [onlyLive, setOnlyLive] = useState(false)
  const [prefix, setPrefix] = useState('')

  const q = useQuery({
    queryKey: ['vehicles', filter, onlyLive, prefix],
    queryFn: () => {
      const p = new URLSearchParams()
      if (filter.companyId) p.set('company_id', filter.companyId)
      if (filter.destination) p.set('destination', filter.destination)
      if (onlyLive) p.set('live', '1')
      if (prefix.trim()) p.set('q', prefix.trim())
      return api<{ data: CatalogVehicle[]; meta: { total: number } }>(`/vehicles?${p}`)
    },
    refetchInterval: 30_000,
  })

  return (
    <>
      <PageHeader title="Ônibus" subtitle={q.data ? `${q.data.meta.total} ônibus encontrados` : 'Frota cadastrada no app'} />
      <div className="space-y-2 px-4">
        <FilterBar value={filter} onChange={setFilter} />
        <div className="flex gap-2">
          <input className="field min-h-11 flex-1 text-sm" placeholder="Prefixo do ônibus" value={prefix} onChange={(e) => setPrefix(e.target.value)} aria-label="Prefixo" />
          <label className="flex min-h-11 items-center gap-2 rounded-xl bg-white px-3 text-sm dark:bg-neutral-800">
            <input type="checkbox" checked={onlyLive} onChange={(e) => setOnlyLive(e.target.checked)} /> Em operação
          </label>
        </div>
      </div>

      {q.isLoading && <Loading />}
      {q.error && <ErrorState error={q.error} />}
      {q.data?.data.length === 0 && <Empty title="Nenhum ônibus com esses filtros" />}

      <ul className="mt-3 space-y-2 px-4">
        {q.data?.data.map((v) => (
          <li key={v.id} className="surface p-3">
            <div className="flex items-start justify-between gap-2">
              <div className="min-w-0">
                <p className="font-bold">
                  Ônibus {v.prefix} {v.is_accessible && <Accessibility size={14} className="inline" aria-label="Acessível" />} {v.is_demo && <DemoBadge />}
                </p>
                <p className="text-xs text-neutral-500">{v.company}{v.model ? ` · ${v.model}` : ''}{v.capacity ? ` · ${v.capacity} lugares` : ''}</p>
              </div>
              {v.live ? <FreshnessBadge value={v.live.freshness} /> : <span className="rounded-full bg-black/5 px-2.5 py-0.5 text-xs dark:bg-white/10">Fora de operação</span>}
            </div>

            {v.live ? (
              <div className="mt-2 text-sm">
                <p><strong>{v.live.line_code}</strong> {v.live.origin} → {v.live.destination}</p>
                <OccupancyBar info={v.live.onboard} />
                <Link to={`/mapa?linha=${v.live.line_id}&onibus=${v.id}`} className="btn-ghost mt-1 min-h-10 px-2 text-sm"><MapPinned size={16} /> Ver no mapa</Link>
              </div>
            ) : v.default_line ? (
              <p className="mt-2 text-sm text-neutral-500">Linha habitual: <Link className="underline" to={`/linhas/${v.default_line.id}`}>{v.default_line.code} — {v.default_line.name}</Link></p>
            ) : null}
          </li>
        ))}
      </ul>
    </>
  )
}

/** Barra de usuários do app a bordo em relação à capacidade (indicativo, não é lotação real). */
export function OccupancyBar({ info }: { info: OnboardInfo }) {
  const pct = info.percent_of_capacity
  return (
    <div className="mt-1">
      <p className="text-xs text-neutral-600 dark:text-neutral-300"><OnboardLabel info={info} /></p>
      {pct != null && (
        <div className="mt-1 h-1.5 overflow-hidden rounded-full bg-black/10 dark:bg-white/15" role="meter" aria-valuemin={0} aria-valuemax={100} aria-valuenow={pct} aria-label="Usuários do app a bordo em relação à capacidade">
          <div className="h-full rounded-full bg-brand" style={{ width: `${Math.max(pct, info.min > 0 ? 3 : 0)}%` }} />
        </div>
      )}
    </div>
  )
}
