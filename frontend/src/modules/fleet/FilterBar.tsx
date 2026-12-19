import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import type { VehicleFilters } from '@/types/api'

export interface FleetFilter {
  companyId: string
  destination: string
}

/** Filtros de empresa e destino (compartilhados pelo mapa e pelo catálogo de ônibus). */
export function FilterBar({ value, onChange, className = '' }: { value: FleetFilter; onChange: (f: FleetFilter) => void; className?: string }) {
  const q = useQuery({ queryKey: ['vehicles', 'filters'], queryFn: () => api<VehicleFilters>('/vehicles/filters'), staleTime: 5 * 60_000 })

  return (
    <div className={`grid grid-cols-2 gap-2 ${className}`}>
      <select className="field min-h-11 text-sm" aria-label="Filtrar por empresa" value={value.companyId} onChange={(e) => onChange({ ...value, companyId: e.target.value })}>
        <option value="">Todas as empresas</option>
        {q.data?.companies.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
      </select>
      <select className="field min-h-11 text-sm" aria-label="Filtrar por destino" value={value.destination} onChange={(e) => onChange({ ...value, destination: e.target.value })}>
        <option value="">Todos os destinos</option>
        {q.data?.destinations.map((d) => <option key={d} value={d}>{d}</option>)}
      </select>
    </div>
  )
}

/** Nome da empresa a partir do id selecionado (o payload ao vivo traz o nome). */
export function useCompanyName(companyId: string) {
  const q = useQuery({ queryKey: ['vehicles', 'filters'], queryFn: () => api<VehicleFilters>('/vehicles/filters'), staleTime: 5 * 60_000 })
  return q.data?.companies.find((c) => String(c.id) === companyId)?.name ?? null
}
